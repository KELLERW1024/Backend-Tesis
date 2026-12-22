<?php

namespace App\Services;

use App\Models\FinancialData;
use App\Models\PlanNode;
use App\Models\Question;
use App\Models\Tabla;
use App\Models\ThesisContext;
use App\Models\UserAnswers;
use App\Services\Finance\FinancialResultsService;
use App\Services\Finance\MarketResultsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ChapterReviewService
{
    // Observaciones como máximo por capítulo (las más importantes)
    private const MAXIMO = 10;

    public function __construct(
        private OpenAIService $openAI,
        private FinancialResultsService $results,
        private CalculationService $calculator,
    ) {
    }

    // Después de guardar una respuesta: si su capítulo ya está completo y cambió desde la última revisión, se revisa
    public function reviewIfComplete(int $conversationId, int $questionId): void
    {
        try {
            // Primero las respuestas automáticas que quedaron con cifras viejas; después, los avisos
            $this->refreshAutomaticAnswers($conversationId);
            $this->refreshBusinessChecks($conversationId);
        } catch (\Throwable $e) {
            Log::warning('Avisos del cálculo financiero: ' . $e->getMessage(), ['conversation_id' => $conversationId]);
        }

        try {
            $chapter = $this->chapterOf($questionId);
            if (!$chapter) {
                return;
            }
            $items = $this->items($conversationId, $chapter['node']);
            if ($items === null) {
                return;
            }

            $key = 'cap_' . $chapter['numero'];
            $content = $this->content($items);
            $print = md5($content);
            $previous = $this->planContext($conversationId)['revisiones'][$key] ?? null;
            if (($previous['huella'] ?? null) === $print) {
                return;
            }

            $this->review($conversationId, $chapter, $items, $content);
        } catch (\Throwable $e) {
            Log::warning('Revisión del capítulo: ' . $e->getMessage(), ['conversation_id' => $conversationId, 'question_id' => $questionId]);
        }
    }

    // Revisa el capítulo y guarda las observaciones verificadas; corrige lo que es error del sistema
    public function review(int $conversationId, array $chapter, array $items, string $content): array
    {
        $context = $this->planContext($conversationId);
        $model = $this->isFinancial($items)
            ? config('services.openai.review_financial_model', 'gpt-4.1')
            : config('services.openai.review_model', 'gpt-4.1');

        // Capítulo financiero: se revisa junto con las respuestas completas de los capítulos anteriores (no solo sus
        // resúmenes), porque sus cifras salen de ellas: así se ven choques como "15 empresas en el segundo semestre"
        // frente a "el 40 % de las ventas son a empresas desde el mes 1". Las anteriores van primero
        $earlier = $this->isFinancial($items) ? $this->earlierItems($conversationId, $chapter) : [];
        $all = [...$earlier, ...$items];
        $from = count($earlier);

        // 1. El capítulo (numerado después de las respuestas anteriores, para que todas compartan la numeración)
        $prompt = $this->prompt($chapter, $earlier ? $this->content(array_slice($all, $from, null, true)) : $content, $context);
        $result = $this->openAI->json($prompt, ['model' => $model, 'temperature' => 0]);
        $raw = (array) ($result['observaciones'] ?? []);

        // 2. Capítulo financiero: los supuestos del cálculo contra lo que dicen todas las respuestas del estudiante.
        // Una tarea corta y dirigida (supuestos en una lista, respuestas sin tablas): con todo el plan junto, la IA se pierde
        $assumptions = null;
        if ($earlier) {
            $assumptions = $this->assumptionsText($conversationId);
            if ($assumptions !== null) {
                $coherence = $this->openAI->json($this->coherencePrompt($assumptions, $all), ['model' => $model, 'temperature' => 0]);
                $raw = [...$raw, ...array_map(fn ($o) => [...(array) $o, 'tipo' => 'contradiccion'], (array) ($coherence['observaciones'] ?? []))];
            }
        }

        return $this->apply($conversationId, $chapter, $all, $raw, $model, $from, $assumptions);
    }

    // Verifica las observaciones de la IA, corrige lo que es error del sistema y guarda la revisión
    /**
     * @param  int  $chapterFrom  posición de la primera respuesta del capítulo en $items (antes van las de capítulos
     *                            anteriores, que se revisaron junto con él)
     */
    public function apply(int $conversationId, array $chapter, array $items, array $raw, string $model, int $chapterFrom = 0, ?string $assumptions = null): array
    {
        // Una contradicción puede chocar con otra respuesta, con un resumen anterior o con un supuesto del cálculo
        $previous = [...$this->previousSummaries($chapter, $this->planContext($conversationId)), ...($assumptions !== null ? [$assumptions] : [])];

        // Oraciones de la redacción sobre lo que el estudiante no dijo ("no se especifica si incluye IGV"): se quitan
        // antes de verificar (una observación que las cita deja de sostenerse)
        foreach ($items as $i => $item) {
            if ($item['calcula']) {
                continue;
            }
            $cleaned = $this->calculator->withoutMissingInfoSentences((string) $item['respuesta']);
            $answer = $cleaned !== null ? UserAnswers::find($item['answer_id']) : null;
            if ($answer) {
                $answer->answer_text = $cleaned;
                $answer->answer_summary = null;
                $answer->save();
                $items[$i]['respuesta'] = $cleaned;
            }
        }

        $observations = $this->verify($raw, $items, $previous);

        // Las respuestas calculadas las escribió el sistema: cualquier observación sobre ellas (una cifra que no es la
        // del cálculo actual, una conclusión o una frase mal planteada) es del sistema. Se vuelven a redactar con las
        // cifras de ahora y la observación como indicación (con su tabla; el gráfico lo redibuja la pantalla). El
        // estudiante no puede corregirlas, así que no se le muestran como pendientes
        $charts = [];
        $regenerated = [];
        $plan = null;
        foreach ($observations as $observation) {
            $index = $observation['respuesta'];
            $item = $items[$index];
            if (!$item['calcula'] || isset($regenerated[$index])) {
                continue;
            }
            $notes = collect($observations)->filter(fn ($o) => $o['respuesta'] === $index)
                ->map(fn ($o) => "  - «{$o['cita']}»: {$o['problema']}")->implode("\n");
            $plan ??= app(\App\Services\Prompts\PlanPromptResolver::class)->forConversation($conversationId);
            $proposal = $this->results->proposal($conversationId, Question::find($item['question_id']), $plan, $notes);
            $answer = UserAnswers::find($item['answer_id']);
            if (!$proposal || !$answer) {
                continue;
            }
            $answer->answer_text = $proposal['text'];
            $answer->answer_summary = null;
            $answer->save();
            $this->replaceTable($answer->id, $proposal['table'] ?? null);
            if (!empty($proposal['chart'])) {
                $charts[] = ['answer_id' => $answer->id, 'question_id' => $item['question_id'], ...$proposal['chart']];
            }
            $items[$index]['respuesta'] = $proposal['text'];
            $items[$index]['tablas'] = $this->tables($answer->id);
            $regenerated[$index] = true;
        }

        foreach ($observations as &$observation) {
            $index = $observation['respuesta'];
            if (isset($regenerated[$index])) {
                $observation['estado'] = 'corregida';
                $observation['correccion'] = ($observation['origen'] ?? null) === 'cifra'
                    ? 'Se volvió a redactar esta respuesta con las cifras actuales del cálculo.'
                    : 'Se volvió a redactar esta respuesta automática teniendo en cuenta esta observación.';
                continue;
            }
            // Respuesta automática que no se pudo rehacer: es del sistema, se registra y no se le muestra al estudiante
            if ($items[$index]['calcula']) {
                Log::warning('Revisión: no se pudo rehacer una respuesta automática', ['conversation_id' => $conversationId, 'question_id' => $items[$index]['question_id'], 'problema' => $observation['problema']]);
                $observation['estado'] = 'descartada';
                continue;
            }
            // En una respuesta del estudiante no se cambia ninguna cifra (puede estar mal el texto o el dato
            // registrado): se le muestra para que decida con «Modificar respuesta»
        }
        unset($observation);

        // Cifras que la redacción agregó a una respuesta del estudiante (no las escribió él): se quitan
        array_push($observations, ...$this->cleanRedaction($conversationId, $items));

        // Capítulo financiero: los datos del negocio que no encajan (falta dinero, ventas sobre la capacidad…) se
        // revisan por código y se muestran aquí, en el mismo lugar, con la pregunta donde se corrigen
        if ($this->isFinancial(array_slice($items, $chapterFrom))) {
            $before = $this->planContext($conversationId)['revisiones']['cap_' . $chapter['numero']]['observaciones'] ?? [];
            $checks = $this->keepDismissed($this->businessChecks($conversationId), $before);
            // Un choque con un supuesto que ya avisa la revisión por código en esa misma pregunta no se repite
            $checked = array_filter(array_column($checks, 'question_id'));
            if ($assumptions !== null && $checked) {
                $observations = array_values(array_filter($observations, fn ($o) => !($o['tipo'] === 'contradiccion'
                    && in_array($o['question_id'], $checked, true) && str_contains($assumptions, (string) ($o['contradice'] ?? '')))));
            }
            array_push($observations, ...$checks);
        }

        $saved = [
            'titulo' => $chapter['titulo'],
            'fecha' => now()->toDateTimeString(),
            'modelo' => $model,
            // Capítulo financiero: sus avisos de negocio se recalculan al guardar cualquier respuesta
            'financiero' => $this->isFinancial(array_slice($items, $chapterFrom)),
            // Huella del capítulo ya corregido: si no cambia, no se vuelve a revisar
            'huella' => md5($this->content(array_values(array_slice($items, $chapterFrom)))),
            'observaciones' => array_values(array_map(fn ($o) => array_diff_key($o, ['respuesta' => 1, 'origen' => 1, 'despues' => 1]), $observations)),
            // Gráficos de las respuestas rehechas, que la pantalla debe redibujar
            'graficos' => $charts,
        ];
        $this->store($conversationId, 'cap_' . $chapter['numero'], $saved);

        return $saved;
    }

    /**
     * Respuestas del estudiante que alimentan el cálculo financiero: toda cifra de la redacción guardada debe estar en lo
     * que él escribió. Una cifra que agregó la redacción (un total mal sumado, un resultado viejo) la puso el sistema, así
     * que se quita la oración que la tiene; si así se perdiera una cifra del estudiante, se le avisa para que la corrija.
     */
    private function cleanRedaction(int $conversationId, array $items): array
    {
        $calculator = $this->calculator;
        $extraction = app(\App\Services\Finance\FinancialExtractionService::class);
        // Origen válido: todo lo que escribió el estudiante en el plan (no los resultados del cálculo ni sumas de la IA)
        $writings = app(ConversationService::class)->studentWritings($conversationId);
        // Concepto de cada monto registrado ("Préstamo … Caja Arequipa 40000"): un monto real puesto en otro concepto
        // ("aporte propio de S/ 40 000") también se corrige
        $concepts = $extraction->registeredConceptsText($conversationId);
        $observations = [];
        foreach ($items as $item) {
            $question = Question::find($item['question_id']);
            if ($item['calcula'] || empty($question?->financial_role['extrae'])) {
                continue;
            }
            $answer = UserAnswers::find($item['answer_id']);
            $text = (string) $answer?->answer_text;
            $student = $extraction->sourceText($conversationId, $question->id, $text);
            // Sin el texto original (respuestas antiguas) no hay con qué comparar
            if (!$answer || trim($student) === trim($text)) {
                continue;
            }
            $origins = $calculator->originsText($student, $writings, $question->question_text);
            $untraced = $calculator->untracedFigures($text, $origins);
            // Montos puestos en un concepto que no es el suyo (si quitar la oración borraría una cifra del estudiante,
            // no se quita: se le avisa)
            $mislabeled = array_keys($calculator->mislabeledFigures($text, $concepts, true));
            if (!$untraced && !$mislabeled) {
                continue;
            }
            $untraced = [...$untraced, ...$mislabeled];
            $cleaned = $calculator->withoutSentencesContaining($text, $untraced, $student);
            $base = ['respuesta' => null, 'question_id' => $question->id, 'pregunta' => $question->question_text, 'tipo' => 'cifra', 'cita' => '', 'regla' => 'redaccion_' . $question->id];
            if ($cleaned !== null) {
                $answer->answer_text = $cleaned;
                $answer->answer_summary = null;
                $answer->save();
                $observations[] = [...$base, 'estado' => 'corregida',
                    'problema' => 'La redacción de tu respuesta incluía cifras que no escribiste o puestas en otro concepto (' . implode(', ', $untraced) . ').',
                    'correccion' => 'Se quitó la oración que las tenía; tus cifras se mantienen igual.'];
            } else {
                $observations[] = [...$base, 'estado' => 'pendiente',
                    'problema' => 'La redacción de tu respuesta incluye cifras que no escribiste o puestas en otro concepto (' . implode(', ', $untraced) . '). Corrígela para que cada cifra diga lo que es.'];
            }
        }

        return $observations;
    }

    // Comprobaciones de negocio del cálculo financiero, como observaciones para el estudiante. Los errores del
    // sistema no se muestran: se registran para corregirlos (FinancialDataController los anota en el log)
    private function businessChecks(int $conversationId): array
    {
        $observations = [];

        // Lo que una respuesta dice de un año posterior y no se pudo registrar (una contratación, una compra, un
        // préstamo): no entra al cálculo, así que el estudiante debe escribirlo con su monto
        foreach ($this->planContext($conversationId)['cobertura'] ?? [] as $questionId => $notes) {
            $question = Question::find($questionId);
            foreach ((array) $notes as $note) {
                $isAmount = isset($note['monto']);
                $observations[] = [
                    'respuesta' => null,
                    'question_id' => $question?->id,
                    'pregunta' => $question?->question_text ?? 'Datos financieros',
                    'tipo' => 'dato',
                    'cita' => (string) ($note['frase'] ?? ''),
                    'problema' => $isAmount
                        ? "El monto de S/ {$note['monto']} que mencionas no se pudo registrar, así que no entra en los cálculos. Escríbelo de forma directa, con qué es y cada cuánto se paga (por ejemplo, «por cada alquiler pago S/ 60 de limpieza, en la mitad de los alquileres»)."
                        : "Lo que dices del año {$note['anio']} no se pudo registrar, así que no entra en los cálculos. Escríbelo con su monto y su año (por ejemplo, «desde el año {$note['anio']} contrataremos a una persona más, con un sueldo de S/ 1 500»).",
                    'estado' => 'pendiente',
                    'regla' => "cobertura_{$questionId}_" . ($isAmount ? 'monto_' . $note['monto'] : $note['anio']),
                ];
            }
        }

        $engine = app(\App\Services\Finance\FinancialEngineService::class);
        $rows = $engine->rows($conversationId);
        $calculation = $engine->compute($rows);
        if (empty($calculation['completo']) || empty($calculation['resultados'])) {
            return $observations;
        }
        $market = app(MarketResultsService::class)->compute($rows);
        $checks = app(\App\Services\Finance\FinancialChecksService::class)->check($calculation['resultados'], $rows, $market);
        foreach ($checks['fallas'] as $rule) {
            if ($rule['tipo'] === 'sistema') {
                Log::warning('Comprobación del sistema fallida: ' . $rule['mensaje'], ['conversation_id' => $conversationId, 'regla' => $rule['clave']]);
                continue;
            }
            $question = $rule['question_id'] ? Question::find($rule['question_id']) : null;
            $observations[] = [
                'respuesta' => null,
                'question_id' => $question?->id,
                'pregunta' => $question?->question_text ?? 'Datos financieros',
                'tipo' => $rule['tipo'] === 'negocio' ? 'dato' : 'dudoso',
                'cita' => '',
                'problema' => $rule['mensaje'],
                'estado' => 'pendiente',
                'regla' => $rule['clave'],
            ];
        }

        return $observations;
    }

    private function replaceTable(int $answerId, ?array $table): void
    {
        if (!$table || empty($table['title'])) {
            return;
        }
        Tabla::where('answer_id', $answerId)->where('nombre', $table['title'])->delete();
        DB::table('answer_files')->where('answer_id', $answerId)->where('file_type', 'document')->where('file_path', $table['title'])->delete();
        Tabla::create(['nombre' => $table['title'], 'fuente' => 'Elaboración propia', 'answer_id' => $answerId, 'data' => json_encode($table, JSON_UNESCAPED_UNICODE)]);
        DB::table('answer_files')->insert([
            'answer_id' => $answerId, 'file_path' => $table['title'], 'file_type' => 'document',
            'description' => $table['title'], 'fuente' => 'Elaboración propia', 'created_at' => now(),
        ]);
    }

    // La pantalla redibujó el gráfico de una respuesta rehecha: se guarda y deja de estar pendiente
    public function saveChart(int $conversationId, string $chapterKey, int $answerId, array $data): bool
    {
        $context = ThesisContext::where('conversation_id', $conversationId)->first();
        $plan = (array) ($context?->plan_context ?? []);
        $pending = $plan['revisiones'][$chapterKey]['graficos'] ?? [];
        if (!collect($pending)->contains(fn ($chart) => (int) $chart['answer_id'] === $answerId)) {
            return false;
        }
        app(ConversationService::class)->saveFinancialChart($answerId, $data);
        $plan['revisiones'][$chapterKey]['graficos'] = array_values(array_filter($pending, fn ($chart) => (int) $chart['answer_id'] !== $answerId));
        $context->plan_context = $plan;
        $context->save();

        return true;
    }

    /**
     * Observaciones de la IA → solo las que se sostienen. La cita debe estar en la respuesta indicada. Una cifra mal
     * escrita debe estar en la cita, y la correcta en las cifras oficiales o datos registrados de esa respuesta: si es
     * así se prepara la corrección; si no, pasa a "dudoso". Diferencias de redondeo no son errores.
     */
    public function verify(array $raw, array $items, array $previous = []): array
    {
        $kept = [];
        $seen = [];
        foreach ($raw as $o) {
            $index = (int) preg_replace('/\D/', '', (string) ($o['respuesta'] ?? '')) - 1;
            $item = $items[$index] ?? null;
            $quote = trim((string) ($o['cita'] ?? ''));
            $problem = trim((string) ($o['problema'] ?? ''));
            if (!$item || $quote === '' || $problem === '') {
                continue;
            }
            // Que falte un dato o una aclaración no es un error: no se le pide al estudiante agregar información
            if (in_array($o['tipo'] ?? '', ['dudoso', 'interpretacion'], true)
                && preg_match('/\b(debe|deber[ií]a|conviene|falta|faltar[ií]a|ser[ií]a (bueno|conveniente|recomendable)) (aclarar|precisar|especificar|indicar|detallar|mencionar|agregar|incluir|explicitar)|no se (especifica|indica|menciona|detalla|precisa|aclara)/iu', (string) ($o['problema'] ?? ''))) {
                continue;
            }
            // Que una cifra del estudiante "no se pueda confirmar" o que falte adjuntar su respaldo no es un error: la
            // encuesta, las fuentes y los cálculos se presentan en su propio capítulo o apartado
            if (in_array($o['tipo'] ?? '', ['dudoso', 'interpretacion'], true)
                && preg_match('/no se (puede|podr[ií]a) (confirmar|verificar|validar|comprobar|corroborar)|no se (adjunta|adjuntan|presenta|presentan|incluye|incluyen|muestra|muestran) (el|la|los|las|ni|un|una|datos|cifras|respaldo|evidencia|sustento)|sin (respaldo|evidencia|sustento|fuente verificable)|(falta|carece de) (respaldo|evidencia|sustento)/iu', (string) ($o['problema'] ?? ''))) {
                continue;
            }
            // La IA a veces reporta algo y en la misma explicación dice que no es un error
            if (preg_match('/no hay (un )?error|no es (un )?error|no se reporta|no hay (ninguna )?(contradicci|incoherenc)|lo cual (es correcto|coincide)|no hay problema/iu', $problem)) {
                continue;
            }
            $exact = $this->findQuote($item['respuesta'], $quote);
            if ($exact === null) {
                continue;
            }

            $type = in_array($o['tipo'] ?? '', ['cifra', 'contradiccion', 'interpretacion', 'tabla', 'dudoso'], true) ? $o['tipo'] : 'dudoso';
            $entry = [
                'respuesta' => $index,
                'question_id' => $item['question_id'],
                'pregunta' => $item['pregunta'],
                'tipo' => $type,
                'cita' => $exact,
                'problema' => $problem,
                'estado' => 'pendiente',
            ];

            if ($type === 'contradiccion') {
                // Una contradicción son dos hechos que no pueden ser ciertos a la vez. No lo son: que una respuesta no
                // repita un detalle ("no menciona julio"), una aproximación ("aproximadamente 30" frente a 30), ni algo que
                // solo "puede generar confusión"
                if (preg_match('/\bno (menciona|especifica|indica|detalla|incluye|nombra)\b|\bomite\b|aunque (la cifra|el dato|el valor) coincide|aproximad|(puede|podr[ií]a) (generar|causar|inducir a) confusi|no genere confusi|para evitar confusi/iu', $problem)) {
                    continue;
                }
                // Una contradicción necesita la otra frase, y debe existir en otra respuesta o en un resumen anterior;
                // si no, es una deducción de la IA y se descarta
                $other = $this->contradictionSource(trim((string) ($o['contradice'] ?? '')), $items, $index, $previous);
                if ($other === null) {
                    continue;
                }
                $entry['contradice'] = $other;
            }

            if ($type === 'cifra') {
                // Para saber si fue una cifra (aunque quede como dudosa): en una respuesta calculada se vuelve a redactar
                $entry['origen'] = 'cifra';
                $fix = $this->figureFix($exact, $o, $item['oficial']);
                if ($fix === false) {
                    continue;
                }
                if ($fix === null) {
                    $entry['tipo'] = 'dudoso';
                } else {
                    $entry['despues'] = $fix;
                }
            }

            // La misma observación en dos respuestas (el mismo problema, o el mismo choque con el mismo supuesto): una sola
            $key = mb_strtolower(preg_replace('/\s+/u', ' ', mb_substr($problem, 0, 120)));
            $clash = isset($entry['contradice']) ? mb_strtolower($entry['contradice']) . '|' . $type : null;
            if (isset($seen[$key]) || ($clash !== null && isset($seen[$clash]))) {
                continue;
            }
            $seen[$key] = true;
            if ($clash !== null) {
                $seen[$clash] = true;
            }

            $kept[] = $entry;
            if (count($kept) >= self::MAXIMO) {
                break;
            }
        }

        return $kept;
    }

    /**
     * Cita con la cifra corregida; null si no se puede verificar (queda como dudoso); false si no es un error
     * (la cifra no está en la cita o la diferencia es de redondeo).
     */
    private function figureFix(string $quote, array $o, string $official): string|false|null
    {
        $wrong = $this->number((string) ($o['cifra_texto'] ?? ''));
        $right = $this->number((string) ($o['cifra_correcta'] ?? ''));
        // Cifras que no se pueden leer (la IA juntó varias): no se corrige sola, queda para que la vea el estudiante
        if ($wrong === null || $right === null) {
            return null;
        }
        // La cifra "mal escrita" debe estar en la cita y NO en las cifras oficiales (si está, el texto dice lo oficial)
        if (!$this->calculator->appearsIn($wrong, $quote) || ($official !== '' && $this->calculator->appearsIn($wrong, $official))) {
            return false;
        }
        if (abs($wrong - $right) <= max(0.005, abs($right) * 0.005)) {
            return false;
        }
        if ($official === '' || !$this->calculator->appearsIn($right, $official)) {
            return null;
        }

        // La cifra tal como está escrita en la cita ("34 200", "2.50") → la correcta, con los mismos decimales
        preg_match_all('/\d{1,3}(?:[ ,]\d{3})+(?:\.\d+)?|\d+(?:\.\d+)?/u', $quote, $matches, PREG_OFFSET_CAPTURE);
        foreach ($matches[0] as [$literal, $offset]) {
            if (abs((float) str_replace([' ', ','], '', $literal) - $wrong) < 1e-9) {
                $decimals = str_contains($literal, '.') ? strlen(substr(strrchr($literal, '.'), 1)) : (abs($right - round($right)) < 1e-9 ? 0 : 2);
                $formatted = number_format($right, $decimals, '.', abs($right) >= 1000 && !str_contains($literal, ',') ? ' ' : ',');

                return substr($quote, 0, $offset) . $formatted . substr($quote, $offset + strlen($literal));
            }
        }

        return null;
    }

    // "S/ 2.16" → 2.16; "34 200" → 34200
    private function number(string $text): ?float
    {
        $clean = str_replace([' ', ','], '', preg_replace('/[^\d., ]/u', '', $text) ?? '');

        return is_numeric($clean) ? (float) $clean : null;
    }

    // La frase contraria tal como está en otra respuesta del capítulo o en un resumen anterior; null si no existe
    private function contradictionSource(string $quote, array $items, int $index, array $previous): ?string
    {
        if (mb_strlen($quote) < 8) {
            return null;
        }
        $sources = $previous;
        foreach ($items as $i => $item) {
            if ($i !== $index) {
                $sources[] = $item['respuesta'];
            }
        }
        foreach ($sources as $source) {
            $found = $this->findQuote((string) $source, $quote);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    // La cita tal como está en la respuesta (sin importar mayúsculas ni espacios repetidos); null si no está
    private function findQuote(string $answer, string $quote): ?string
    {
        if (str_contains($answer, $quote)) {
            return $quote;
        }
        $pattern = '/' . implode('\s+', array_map(fn ($word) => preg_quote($word, '/'), preg_split('/\s+/u', $quote))) . '/iu';

        return preg_match($pattern, $answer, $match) ? $match[0] : null;
    }

    // Capítulo (nodo raíz de la Fase 1) de la pregunta, con su número y título
    public function chapterOf(int $questionId): ?array
    {
        $node = PlanNode::find(Question::find($questionId)?->plan_node_id);
        while ($node && $node->parent_id !== null) {
            $node = PlanNode::find($node->parent_id);
        }
        if (!$node || (int) $node->execution_phase !== 1) {
            return null;
        }
        $roots = PlanNode::where('user_plan_id', $node->user_plan_id)->whereNull('parent_id')->where('execution_phase', 1)
            ->orderBy('orden')->orderBy('id')->pluck('id')->all();
        $index = array_search($node->id, $roots);

        return ['node' => $node, 'numero' => $index === false ? 1 : $index + 1, 'titulo' => (string) ($node->titulo ?? ''), 'raices' => $roots];
    }

    /**
     * Respuestas del capítulo en orden, cada una con sus tablas, gráficos, cifras oficiales (pregunta de resultado)
     * y datos registrados (pregunta que aporta datos). Null si aún falta responder alguna.
     */
    public function items(int $conversationId, PlanNode $root): ?array
    {
        $questions = $this->questionsOf($root);
        $answers = UserAnswers::where('conversation_id', $conversationId)->whereIn('question_id', $questions->pluck('id'))->get()->keyBy('question_id');
        if ($questions->isEmpty() || $questions->contains(fn ($q) => trim((string) ($answers[$q->id]->answer_text ?? '')) === '')) {
            return null;
        }

        $items = [];
        foreach ($questions as $q) {
            $answer = $answers[$q->id];
            $role = (array) ($q->financial_role ?? []);
            $official = !empty($role['calcula']) ? (string) ($this->results->resultFacts($conversationId, $role['calcula']) ?? '') : '';
            $registered = !empty($role['extrae']) ? $this->registered($conversationId, $q->id) : '';
            $items[] = [
                'question_id' => $q->id,
                'answer_id' => $answer->id,
                'pregunta' => (string) $q->question_text,
                'respuesta' => (string) $answer->answer_text,
                'tablas' => $this->tables($answer->id),
                'graficos' => DB::table('answer_files')->where('answer_id', $answer->id)->where('file_type', 'image')
                    ->get(['description', 'fuente'])->map(fn ($f) => trim($f->description . ' — ' . $f->fuente))->all(),
                'calcula' => $role['calcula'] ?? null,
                // Cifras con que se compara el texto: las del sistema o las que dio el estudiante
                'oficial' => trim($official . "\n" . $registered),
            ];
        }

        return $items;
    }

    // Preguntas del capítulo en el orden del plan (nodos por orden, preguntas por order_index)
    private function questionsOf(PlanNode $root): Collection
    {
        $nodes = PlanNode::where('user_plan_id', $root->user_plan_id)->orderBy('orden')->orderBy('id')->get(['id', 'parent_id']);
        $ordered = [];
        $walk = function (int $id) use (&$walk, &$ordered, $nodes) {
            $ordered[] = $id;
            foreach ($nodes->where('parent_id', $id) as $child) {
                $walk($child->id);
            }
        };
        $walk($root->id);

        return Question::whereIn('plan_node_id', $ordered)->orderBy('order_index')->get()
            ->sortBy(fn ($q) => array_search($q->plan_node_id, $ordered) * 10000 + (int) $q->order_index)->values();
    }

    private function registered(int $conversationId, int $questionId): string
    {
        $fields = ['valor', 'cantidad', 'unidad', 'frecuencia', 'tasa', 'plazo_meses', 'periodo', 'vida_util_anios', 'texto'];

        return FinancialData::where('conversation_id', $conversationId)->where('question_id', $questionId)->orderBy('id')->get()
            ->map(fn ($row) => "- {$row->grupo} «{$row->concepto}»: " . collect($fields)
                ->filter(fn ($f) => $row->{$f} !== null && $row->{$f} !== '')
                ->map(fn ($f) => "{$f} " . (is_numeric($row->{$f}) ? $this->plainNumber((float) $row->{$f}) : $row->{$f}))->implode(', '))
            ->implode("\n");
    }

    // 60.0000 → "60"; 0.4000 → "0.4"
    private function plainNumber(float $value): string
    {
        $text = number_format($value, 6, '.', '');

        return str_contains($text, '.') ? rtrim(rtrim($text, '0'), '.') : $text;
    }

    private function tables(int $answerId): array
    {
        return Tabla::where('answer_id', $answerId)->get()->map(function ($tabla) {
            $data = $tabla->data;
            while (is_string($data)) {
                $data = json_decode($data, true);
            }
            if (!is_array($data)) {
                return null;
            }
            $lines = ['Tabla «' . ($data['title'] ?? $tabla->nombre) . '»', implode(' | ', (array) ($data['columns'] ?? []))];
            foreach ((array) ($data['rows'] ?? []) as $row) {
                $lines[] = implode(' | ', array_map(fn ($cell) => str_replace("\n", ' ', (string) $cell), (array) $row));
            }

            return implode("\n", $lines);
        })->filter()->values()->all();
    }

    // Capítulo como texto para la IA, con cada respuesta numerada (R1, R2…)
    public function content(array $items): string
    {
        $blocks = [];
        foreach ($items as $i => $item) {
            $from = isset($item['capitulo']) ? " (del capítulo {$item['capitulo']})" : '';
            $block = '[R' . ($i + 1) . "]{$from} Pregunta: {$item['pregunta']}\nRespuesta:\n{$item['respuesta']}";
            foreach ($item['tablas'] as $table) {
                $block .= "\n{$table}";
            }
            foreach ($item['graficos'] as $chart) {
                $block .= "\nGráfico: {$chart}";
            }
            if ($item['oficial'] !== '') {
                $block .= "\nCIFRAS OFICIALES DE ESTA RESPUESTA (calculadas por el sistema o dadas por el estudiante):\n{$item['oficial']}";
            }
            $blocks[] = $block;
        }

        return implode("\n\n", $blocks);
    }

    // Respuestas de los capítulos anteriores (completas), marcadas con su capítulo
    private function earlierItems(int $conversationId, array $chapter): array
    {
        $earlier = [];
        foreach (array_slice($chapter['raices'], 0, $chapter['numero'] - 1) as $i => $rootId) {
            $root = PlanNode::find($rootId);
            foreach (($root ? $this->items($conversationId, $root) : null) ?? [] as $item) {
                $earlier[] = [...$item, 'capitulo' => $i + 1];
            }
        }

        return $earlier;
    }

    /**
     * Supuestos clave del cálculo financiero, en líneas cortas: lo que el motor da por hecho al calcular (reparto de las
     * ventas, ventas por mes, trabajadores por año, crédito, capacidad, clientes, meses cubiertos). Null sin resultados.
     */
    public function assumptionsText(int $conversationId): ?string
    {
        $engine = app(\App\Services\Finance\FinancialEngineService::class);
        $rows = $engine->rows($conversationId);
        $calculation = $engine->compute($rows);
        $r = $calculation['resultados'] ?? null;
        if (empty($calculation['completo']) || !$r) {
            return null;
        }
        $n = fn (float $v, int $d = 0) => number_format($v, $d, '.', ' ');
        $lines = [];

        $units = array_sum(array_column($r['productos'], 'unidades_anio1')) ?: 1;
        // Con un solo producto no hay reparto que declarar ("100 %" se leía como ventas iguales todos los meses)
        if (count($r['productos']) > 1) {
            $lines[] = '- Parte de cada producto o tipo de cliente en las unidades vendidas del año 1 (esta proporción entre productos se mantiene cada mes; las unidades de cada mes pueden variar): '
                . implode('; ', array_map(fn ($p) => "{$p['concepto']} {$n(100 * $p['unidades_anio1'] / $units)} %", $r['productos'])) . '.';
        }
        $lines[] = '- Unidades vendidas por mes en el año 1: ' . implode(', ', array_map(fn ($m) => "mes {$m['mes']}: {$n($m['unidades'])}", $r['estado_resultados_mensual'])) . '.';
        $lines[] = '- Unidades vendidas por año: ' . implode(', ', array_map(fn ($y) => "año {$y['anio']}: {$n($y['unidades'])}", $r['estado_resultados'])) . '.';
        $staff = array_sum(array_column($r['planilla'], 'cantidad'));
        $lines[] = $staff > 0
            ? "- Trabajadores con remuneración desde el año 1: {$n($staff)} (" . implode(', ', array_map(fn ($p) => "{$n($p['cantidad'])} {$p['concepto']}", $r['planilla'])) . ').'
            : '- Trabajadores con remuneración desde el año 1: ninguno (el plan no tiene pago al personal).';
        // Lo que quedó fuera del cálculo por valer 0 (bienes propios sin valorizar, trabajo sin pago) también es un supuesto
        foreach ($r['alertas'] ?? [] as $alert) {
            if (in_array($alert['clave'] ?? '', ['bienes_sin_valor', 'trabajo_sin_pago', 'meta_bajo_demanda', 'crecimiento_distinto_demanda'], true)) {
                $lines[] = '- ' . $alert['mensaje'];
            }
        }
        // Las ventas empiezan cuando termina la puesta en marcha: el cronograma de implementación es el periodo 0
        $lines[] = '- El mes 1 de ventas empieza al terminar la puesta en marcha (periodo 0, en el que se hacen los trámites, el acondicionamiento y los gastos preoperativos); el cronograma de implementación no ocupa meses de venta.';
        foreach ($r['planilla_posterior'] ?? [] as $p) {
            $lines[] = "- Contratación posterior: {$n($p['cantidad'])} {$p['concepto']} desde el año {$p['desde_anio']}.";
        }
        foreach ($r['supuestos']['productos_credito'] ?? [] as $c) {
            $lines[] = "- Ventas al crédito: {$n(100 * $c['parte'])} % de las ventas de {$c['concepto']}, cobradas a {$n($r['supuestos']['dias_cobro'] ?? 0)} días, desde el mes 1.";
        }
        if (($r['capacidad']['mensual'] ?? null) !== null) {
            $lines[] = "- Capacidad: {$n($r['capacidad']['mensual'])} unidades al mes.";
        }
        $market = app(MarketResultsService::class)->compute($rows);
        if (($market['mercado']['clientes_objetivo'] ?? null) !== null) {
            $lines[] = "- Clientes del mercado objetivo (año 1): {$n($market['mercado']['clientes_objetivo'])}; demanda: {$n((float) ($market['mercado']['demanda_unidades'] ?? 0))} unidades al año.";
        }
        $flows = array_values(array_filter($r['flujo_mensual_anio1'] ?? [], fn ($m) => ($m['mes'] ?? 0) >= 1));
        foreach ($flows as $i => $m) {
            if (!array_filter(array_slice($flows, $i), fn ($x) => $x['financiero'] < -1)) {
                // Solo si hay meses en que no alcanzan: "desde el mes 1" no informa nada y la IA lo confunde con un
                // choque con quien guarda meses de gastos por precaución
                if ($m['mes'] > 1) {
                    $lines[] = "- Las ventas pagan los gastos del mes (con la cuota del préstamo) recién desde el mes {$m['mes']}.";
                }
                break;
            }
        }
        $f = $r['financiamiento'] ?? [];
        if (isset($f['aportes'])) {
            $lines[] = "- Aportes de los socios: S/ {$n($f['aportes'])} en total (S/ {$n($f['aportes_dinero'] ?? 0)} en dinero y S/ {$n($f['aportes_bienes'] ?? 0)} en bienes).";
        }
        foreach ($f['prestamos'] ?? [] as $loan) {
            $lines[] = "- Préstamo «{$loan['concepto']}»: S/ {$n($loan['monto'])} a una TEA de {$n(100 * $loan['tea'], 2)} %, a {$n($loan['plazo_meses'])} meses, " . (($loan['anio'] ?? 1) > 1 ? "para usarlo desde el año {$loan['anio']}." : 'al inicio.');
        }
        if (isset($r['inversion']['total'])) {
            $lines[] = "- Inversión inicial total: S/ {$n($r['inversion']['total'], 2)}.";
        }
        $rate = $r['rentabilidad'] ?? [];
        if (isset($rate['tasa'])) {
            $lines[] = "- Tasa de descuento: {$n(100 * $rate['tasa'], 2)} %" . (isset($rate['wacc']['costo_capital_propio']) ? " (WACC), con un costo del capital propio de {$n(100 * $rate['wacc']['costo_capital_propio'], 2)} %" : '') . '.';
        }
        // Costo por unidad de cada producto y de qué se forma: así se ve un costo que el estudiante mencionó y no entró
        foreach ($r['productos'] as $product) {
            $productId = (int) ($rows->first(fn ($row) => $row->grupo === 'producto' && $row->concepto === $product['concepto'])?->id ?? 0);
            $parts = $rows->filter(fn ($row) => in_array($row->grupo, ['insumo', 'costo_variable'], true) && (int) $row->parent_id === $productId && $row->valor !== null)
                ->map(fn ($row) => "{$row->concepto} S/ {$n((float) $row->valor, 2)}" . ((float) ($row->cantidad ?? 1) != 1.0 ? ' × ' . rtrim(rtrim(number_format((float) $row->cantidad, 4, '.', ''), '0'), '.') : ''))
                ->values()->all();
            $sum = $rows->filter(fn ($row) => in_array($row->grupo, ['insumo', 'costo_variable'], true) && (int) $row->parent_id === $productId && $row->valor !== null)
                ->sum(fn ($row) => (float) $row->valor * (float) ($row->cantidad ?? 1));
            $lines[] = "- Costo variable por unidad de «{$product['concepto']}»: S/ {$n($product['cvu'], 2)}" . ($parts ? ' (' . implode('; ', $parts) . ')' : '')
                // La suma de los insumos (como los dio el estudiante) puede diferir del costo por unidad: no es un error
                . ($parts && abs($sum - $product['cvu']) > 0.01 ? "; los insumos suman S/ {$n($sum, 2)} tal como se dieron, y el costo por unidad es distinto porque " . (($r['supuestos']['ventas_afectas_igv'] ?? true) ? 'va sin el IGV que se recupera o porque ' : '') . "incluye la merma: no es un choque" : '') . '.';
        }
        $fixed = $rows->where('grupo', 'costo_fijo')->pluck('concepto')->unique()->values()->all();
        if ($fixed) {
            $lines[] = '- Costos fijos (no cambian con las unidades vendidas): ' . implode(', ', $fixed) . ', y la planilla. Costos variables: los insumos de cada unidad' . (array_filter(array_column($r['productos'], 'comision')) ? ' y las comisiones' : '') . '.';
        }
        $average = $r['punto_equilibrio']['meta_mensual_promedio'] ?? null;
        $days = (float) ($rows->first(fn ($row) => $row->grupo === 'parametro' && $row->concepto === 'dias_atencion_mes')?->valor ?? 0);
        if ($average && $days > 0) {
            $lines[] = "- Ventas promedio por día de atención en el año 1: {$n($average / $days)} unidades ({$n($average)} al mes ÷ {$n($days)} días).";
        }

        return implode("\n", $lines);
    }

    // Respuestas del estudiante (sin tablas) frente a los supuestos del cálculo: solo choques concretos
    private function coherencePrompt(string $assumptions, array $items): string
    {
        $answers = [];
        foreach ($items as $i => $item) {
            if ($item['calcula']) {
                continue;
            }
            $from = isset($item['capitulo']) ? " (capítulo {$item['capitulo']})" : '';
            $answers[] = '[R' . ($i + 1) . "]{$from} {$item['pregunta']}\n{$item['respuesta']}";
        }
        $answersText = implode("\n\n", $answers);

        return <<<PROMPT
Eres revisor de un plan de negocios de tesis. El plan financiero se calculó con estos SUPUESTOS. Busca frases de las respuestas del estudiante que los contradigan.

SUPUESTOS DEL CÁLCULO:
{$assumptions}

RESPUESTAS DEL ESTUDIANTE:
{$answersText}

Señala solo choques concretos entre una frase y un supuesto: otro reparto de clientes o un momento distinto en que llega un tipo de cliente; otra cantidad de trabajadores; otra explicación de por qué cambian las ventas por mes (por ejemplo, temporadas cuando las ventas solo suben de forma gradual); otra capacidad o cantidad de clientes; un mes distinto desde el que las ventas pagan los gastos; una cantidad descrita como "un día de ventas" que no corresponde a las ventas promedio por día; un monto de aportes, préstamos, inversión o tasa de descuento distinto del supuesto (también si es una cifra real puesta en otro concepto, por ejemplo el monto de un préstamo presentado como aporte); un costo presentado como variable cuando es fijo, o al revés; un costo que la respuesta menciona con su monto (por cada unidad o cada mes) y que no aparece ni en el costo variable por unidad ni en los costos fijos: no entró al cálculo, y en "contradice" copia la línea del costo variable o de los costos fijos. Una frase que solo completa o detalla un supuesto no es choque. No señales estilo ni datos que no estén en los supuestos.

NO SON CHOQUES (no los señales):
- una aproximación de la misma cifra ("unos 30 al mes" o "aproximadamente 30" frente a 30);
- que una respuesta no repita un detalle que el supuesto sí tiene (si dice "julio y diciembre" o los agrupa, no falta nada);
- un servicio pagado por vez (limpieza, reparación, transporte) frente a "0 trabajadores en planilla": no es un trabajador;
- guardar meses de gastos por precaución aunque las ventas alcancen desde el inicio;
- un bien propio que se usa pero no se valoriza (una casa, un local familiar) frente a "S/ 0 en bienes": solo es choque si la respuesta le da un monto.

Por cada choque: "respuesta" (el número R), "cita" (la frase copiada tal cual de esa respuesta), "contradice" (la línea del supuesto copiada tal cual, desde el guion), "problema" (explicación breve para el estudiante: qué no coincide y qué debe ajustar, el texto o el dato). Como máximo 8, los más importantes primero.

Devuelve solo JSON: {"observaciones": [{"respuesta": "R3", "cita": "...", "contradice": "...", "problema": "..."}]}. Si no hay choques, lista vacía.
PROMPT;
    }

    private function isFinancial(array $items): bool
    {
        return collect($items)->contains(fn ($item) => $item['calcula'] && !MarketResultsService::handles($item['calcula']));
    }

    // Resúmenes de los capítulos anteriores al que se revisa
    private function previousSummaries(array $chapter, array $context): array
    {
        $previous = [];
        foreach (array_slice($chapter['raices'], 0, $chapter['numero'] - 1) as $i => $rootId) {
            $summary = trim((string) ($context['cap_' . ($i + 1)] ?? ''));
            if ($summary !== '') {
                $previous[] = 'Capítulo ' . ($i + 1) . ": {$summary}";
            }
        }

        return $previous;
    }

    private function prompt(array $chapter, string $content, array $context): string
    {
        $previous = $this->previousSummaries($chapter, $context);
        $later = PlanNode::whereIn('id', array_slice($chapter['raices'], $chapter['numero']))->orderBy('orden')->orderBy('id')->pluck('titulo')->filter()->all();

        $previousText = $previous ? implode("\n\n", $previous) : '(es el primer capítulo)';
        $laterText = $later ? implode('; ', $later) : '(ninguno)';
        $max = self::MAXIMO;
        $today = now()->locale('es')->isoFormat('D [de] MMMM [de] YYYY');
        return <<<PROMPT
Eres revisor de un plan de negocios de tesis. Revisa el capítulo {$chapter['numero']} («{$chapter['titulo']}»), que el estudiante acaba de terminar, y señala solo los problemas reales.

FECHA DE HOY: {$today}. Las fechas anteriores a hoy ya pasaron; no las señales como futuras.

RESUMEN DE LOS CAPÍTULOS ANTERIORES:
{$previousText}

CAPÍTULOS QUE AÚN NO SE ESCRIBEN (sus datos todavía no se piden; que falten no es un error): {$laterText}

CAPÍTULO A REVISAR (cada respuesta numerada con R; después de algunas van sus tablas, gráficos y CIFRAS OFICIALES):
{$content}

QUÉ REVISAR:
1. "cifra": una cifra del texto o de una tabla que no coincide con las CIFRAS OFICIALES DE ESA MISMA RESPUESTA (precio, cantidad, total, porcentaje, año). Una observación por cada cifra, con una sola cifra en "cifra_texto" y una sola en "cifra_correcta". Una cifra que no está en las cifras oficiales no es error; una diferencia de redondeo tampoco.
2. "contradiccion": algo que contradice de forma expresa a otra respuesta de este capítulo o al resumen de los capítulos anteriores (otro público, otro precio, otra decisión). Debe haber DOS frases que no pueden ser ciertas a la vez: copia la otra tal cual en "contradice". Completar un dato sin negarlo no es contradicción, ni lo es una deducción tuya (por ejemplo, la participación de mercado no dice nada de cómo se reparten las ventas entre tipos de cliente).
3. "interpretacion": una conclusión que no se sigue de las cifras (por ejemplo, "el proyecto es viable" con un VAN negativo, o "la demanda crece" si las cifras bajan).
4. "tabla": una tabla o gráfico que dice algo distinto del texto de su respuesta.
5. "dudoso": algo que parece incorrecto pero no puedes asegurar.

NO señales estilo, redacción, extensión, citas, fechas (salvo que contradigan a otra respuesta), ni datos que aún no se piden. Que falte un dato o una aclaración (por ejemplo, si el precio incluye IGV) no es un problema: no pidas agregar información; señala solo lo que está escrito y está mal. Tampoco señales que una cifra del estudiante no se puede verificar o que falta adjuntar su respaldo: los datos de su encuesta, sus fuentes y sus cálculos se presentan en su propio capítulo. Si no hay problemas, devuelve una lista vacía. Como máximo {$max}, los más importantes primero.

Devuelve solo JSON:
{"observaciones": [{"respuesta": "R3", "cita": "frase copiada tal cual de esa respuesta (o de su tabla) donde está el problema", "tipo": "cifra", "problema": "explicación breve y clara para el estudiante", "cifra_texto": "solo en tipo cifra: la cifra que está mal, como aparece en la cita", "cifra_correcta": "solo en tipo cifra: la cifra de las CIFRAS OFICIALES", "contradice": "solo en tipo contradiccion: la otra frase, copiada tal cual de otra respuesta o del resumen"}]}
PROMPT;
    }

    private function planContext(int $conversationId): array
    {
        return (array) (ThesisContext::where('conversation_id', $conversationId)->value('plan_context') ?? []);
    }

    private function store(int $conversationId, string $key, array $review): void
    {
        $context = ThesisContext::where('conversation_id', $conversationId)->first();
        if (!$context) {
            return;
        }
        $plan = (array) ($context->plan_context ?? []);
        $plan['revisiones'][$key] = $review;
        $context->plan_context = $plan;
        $context->save();
    }

    // Un aviso de negocio que el estudiante ya descartó sigue descartado aunque se vuelva a calcular
    private function keepDismissed(array $fresh, array $before): array
    {
        $dismissed = collect($before)->filter(fn ($o) => !empty($o['regla']) && ($o['estado'] ?? '') === 'descartada')->pluck('regla')->all();

        return array_map(fn ($o) => in_array($o['regla'], $dismissed, true) ? [...$o, 'estado' => 'descartada'] : $o, $fresh);
    }

    /**
     * Respuestas automáticas (las que calcula el plan financiero) que quedaron con cifras viejas: cuando cambia un dato,
     * venga de donde venga (una respuesta, "Datos financieros", una corrección del sistema), se revisa el texto guardado de
     * cada una contra los resultados de ahora. Si tiene una cifra que ya no está en ellos, o una cifra fuera de su concepto,
     * se vuelve a redactar con su tabla (el gráfico lo redibuja la pantalla). Las que están al día no se tocan.
     *
     * @return int[] preguntas cuya respuesta se rehízo
     */
    public function refreshAutomaticAnswers(int $conversationId): array
    {
        $r = $this->results->confirmedResults($conversationId);
        if (!$r) {
            return [];
        }
        $rows = app(\App\Services\Finance\FinancialEngineService::class)->rows($conversationId);
        $plan = null;
        $refreshed = [];
        foreach (UserAnswers::where('conversation_id', $conversationId)->whereNotNull('answer_text')->get() as $answer) {
            $question = Question::find($answer->question_id);
            $calc = $question?->financial_role['calcula'] ?? null;
            if (!$calc || MarketResultsService::handles($calc)) {
                continue;
            }
            $facts = $this->results->facts($calc, $r, $rows);
            $text = (string) $answer->answer_text;
            $stale = $this->calculator->untracedFigures($text, $facts . "\n" . $question->question_text)
                || $this->calculator->mislabeledFigures($text, $facts);
            // Seguro: una respuesta ya rehecha con estos mismos resultados no se vuelve a rehacer, aunque el control
            // marque algo (así un falso aviso no la rehace cada vez que se guarda una respuesta)
            $fingerprint = md5($facts);
            if (!$stale || ($this->planContext($conversationId)['respuestas_calculadas'][$question->id] ?? null) === $fingerprint) {
                continue;
            }
            $plan ??= app(\App\Services\Prompts\PlanPromptResolver::class)->forConversation($conversationId);
            $proposal = $this->results->proposal($conversationId, $question, $plan);
            if (!$proposal) {
                continue;
            }
            $answer->answer_text = $proposal['text'];
            $answer->answer_summary = null;
            $answer->save();
            $this->replaceTable($answer->id, $proposal['table'] ?? null);
            if (!empty($proposal['chart']) && ($chapter = $this->chapterOf($question->id))) {
                $this->addPendingChart($conversationId, 'cap_' . $chapter['numero'], ['answer_id' => $answer->id, 'question_id' => $question->id, ...$proposal['chart']]);
            }
            $this->rememberFingerprint($conversationId, $question->id, $fingerprint);
            $refreshed[] = $question->id;
        }
        if ($refreshed) {
            Log::info('Respuestas automáticas rehechas con las cifras actuales', ['conversation_id' => $conversationId, 'preguntas' => $refreshed]);
        }

        return $refreshed;
    }

    // Huella de los resultados con que se rehízo una respuesta automática
    private function rememberFingerprint(int $conversationId, int $questionId, string $fingerprint): void
    {
        $context = ThesisContext::where('conversation_id', $conversationId)->first();
        if (!$context) {
            return;
        }
        $plan = (array) ($context->plan_context ?? []);
        $plan['respuestas_calculadas'][$questionId] = $fingerprint;
        $context->plan_context = $plan;
        $context->save();
    }

    // Un gráfico de una respuesta rehecha, para que la pantalla lo redibuje (uno por respuesta)
    private function addPendingChart(int $conversationId, string $chapterKey, array $chart): void
    {
        $context = ThesisContext::where('conversation_id', $conversationId)->first();
        if (!$context) {
            return;
        }
        $plan = (array) ($context->plan_context ?? []);
        $charts = collect($plan['revisiones'][$chapterKey]['graficos'] ?? [])->keyBy('answer_id');
        $charts[$chart['answer_id']] = $chart;
        $plan['revisiones'][$chapterKey]['graficos'] = $charts->values()->all();
        $context->plan_context = $plan;
        $context->save();
    }

    /**
     * Al guardar cualquier respuesta: los avisos de negocio de la revisión financiera ya hecha se vuelven a calcular
     * (por código, sin IA), para que desaparezcan si el estudiante los corrigió en otro capítulo.
     */
    public function refreshBusinessChecks(int $conversationId): void
    {
        $reviews = $this->planContext($conversationId)['revisiones'] ?? [];
        foreach ($reviews as $key => $review) {
            $observations = $review['observaciones'] ?? [];
            if (!collect($observations)->contains(fn ($o) => !empty($o['regla'])) && empty($review['financiero'])) {
                continue;
            }
            $others = array_values(array_filter($observations, fn ($o) => empty($o['regla'])));
            $review['observaciones'] = [...$others, ...$this->keepDismissed($this->businessChecks($conversationId), $observations)];
            $this->store($conversationId, $key, $review);
        }
    }

    // Revisiones guardadas, con las observaciones que siguen pendientes
    public function list(int $conversationId): array
    {
        return (array) ($this->planContext($conversationId)['revisiones'] ?? []);
    }

    // El estudiante descarta una observación (o la marca como resuelta)
    public function dismiss(int $conversationId, string $chapterKey, int $index): bool
    {
        $context = ThesisContext::where('conversation_id', $conversationId)->first();
        $plan = (array) ($context?->plan_context ?? []);
        if (!isset($plan['revisiones'][$chapterKey]['observaciones'][$index])) {
            return false;
        }
        $plan['revisiones'][$chapterKey]['observaciones'][$index]['estado'] = 'descartada';
        $context->plan_context = $plan;
        $context->save();

        return true;
    }
}
