<?php

namespace App\Services\Finance;

use App\Models\FinancialData;
use App\Models\Question;
use App\Models\UserAnswers;
use App\Services\CalculationService;
use App\Services\OpenAIService;
use App\Services\Prompts\PlanPromptResolver;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class FinancialExtractionService
{
    // Campos que la IA puede devolver por grupo (además de "grupo" y "concepto")
    private const CAMPOS = [
        'producto' => ['valor', 'unidad', 'fuente'],
        'venta' => ['producto', 'periodo', 'cantidad'],
        'insumo' => ['producto', 'valor', 'cantidad', 'unidad', 'igv', 'fuente'],
        'costo_variable' => ['producto', 'valor', 'cantidad', 'igv', 'fuente'],
        'costo_fijo' => ['valor', 'frecuencia', 'subgrupo', 'igv', 'fuente'],
        'puesto' => ['valor', 'cantidad', 'frecuencia', 'horas_dia', 'dias_mes', 'periodo'],
        'activo' => ['valor', 'cantidad', 'vida_util_anios', 'periodo', 'igv', 'texto', 'fuente'],
        'preoperativo' => ['valor', 'igv', 'fuente'],
        'garantia' => ['valor', 'fuente'],
        'aporte' => ['valor'],
        'prestamo' => ['valor', 'tasa', 'plazo_meses', 'gracia_meses', 'periodo', 'fuente'],
        'parametro' => ['valor', 'texto', 'periodo', 'frecuencia'],
        'factor' => ['subgrupo', 'valor', 'cantidad'],
        'comision' => ['valor', 'cantidad', 'igv', 'fuente'],
        'promocion' => ['valor', 'periodo', 'cantidad', 'fuente'],
        'inventario' => ['valor', 'igv', 'fuente'],
        // Parte de las ventas totales que corresponde a un producto ya registrado (se guarda en su "cantidad")
        'reparto' => ['producto', 'valor'],
    ];

    public function __construct(
        private OpenAIService $openAI,
        private PlanPromptResolver $planPromptResolver,
    ) {
    }

    // Lee la respuesta aprobada de la pregunta y une sus cifras con la tabla. No interrumpe nunca el guardado
    public function extractFromAnswer(int $conversationId, int $questionId): void
    {
        try {
            $question = Question::find($questionId);
            $groups = $question?->financial_role['extrae'] ?? [];
            if (!$groups) {
                return;
            }

            $saved = trim((string) UserAnswers::where('conversation_id', $conversationId)->where('question_id', $questionId)->value('answer_text'));
            if ($saved === '') {
                return;
            }
            // Las cifras se leen de lo que escribió el estudiante, no de la respuesta redactada
            $answer = $this->sourceText($conversationId, $questionId, $saved);

            $rows = $this->extractRows($conversationId, $questionId, $answer);
            if ($rows === null) {
                return;
            }
            $this->merge($conversationId, $questionId, $groups, $rows);
        } catch (\Throwable $e) {
            Log::warning('No se pudieron extraer los datos financieros de la respuesta: ' . $e->getMessage(), [
                'conversation_id' => $conversationId, 'question_id' => $questionId,
            ]);
        }
    }

    /**
     * Filas que la IA lee en el texto del estudiante, ya verificadas, listas para merge(). Se guardan en caché por el
     * texto: la vista previa de la tabla al validar y la extracción al guardar leen lo mismo una sola vez.
     * Null si la pregunta no aporta datos financieros.
     */
    public function extractRows(int $conversationId, int $questionId, string $answer): ?array
    {
        $question = Question::find($questionId);
        $groups = $question?->financial_role['extrae'] ?? [];
        if (!$groups || trim($answer) === '') {
            return null;
        }

        $key = "extraccion_financiera:{$conversationId}:{$questionId}:" . sha1($answer . '|' . json_encode($this->products($conversationId)));
        $cached = \Illuminate\Support\Facades\Cache::get($key);
        if (is_array($cached)) {
            // La cobertura (lo que no quedó registrado) se vuelve a guardar: no cuesta otra llamada
            $this->storeCoverage($conversationId, $questionId, $cached['anios'], $cached['montos']);

            return $cached['filas'];
        }

        $result = $this->readRows($conversationId, $question, $groups, $answer);
        \Illuminate\Support\Facades\Cache::put($key, $result, now()->addHours(2));
        $this->storeCoverage($conversationId, $questionId, $result['anios'], $result['montos']);

        return $result['filas'];
    }

    // Lectura con la IA, verificación y reintento (sin escribir en la tabla)
    private function readRows(int $conversationId, Question $question, array $groups, string $answer): array
    {
        $questionId = $question->id;
        {
            $plan = $this->planPromptResolver->forConversation($conversationId);
            $prompt = $this->prompt($question->question_text, $answer, $groups, $this->products($conversationId), $this->registered($conversationId, $questionId, $groups));
            $plan->log('extraccion_financiera', $prompt, ['question_id' => $questionId]);

            $options = ['model' => config('services.openai.financial_model', 'gpt-4.1'), 'temperature' => 0];
            $result = $this->openAI->json($prompt, $options);

            // Cada cifra debe estar escrita en la respuesta, junto a su concepto (en la cita que devuelve la IA).
            // Si alguna no cuadra se repite una vez, diciendo cuál; lo que siga sin cuadrar no se guarda: queda como faltante
            $products = $this->products($conversationId);
            [$rows, $problems] = $this->verify($answer, (array) ($result['filas'] ?? []));
            $problems = [...$problems, ...$this->inconsistencies($answer, $rows, $products), ...$this->coverageProblems($answer, $rows, $groups)];
            if ($problems) {
                $retry = $this->openAI->json($prompt . "\n\nTU RESPUESTA ANTERIOR TUVO ESTOS PROBLEMAS. Corrígelos y devuelve otra vez todas las filas:\n- " . implode("\n- ", $problems), $options);
                [$rows, $problems] = $this->verify($answer, (array) ($retry['filas'] ?? []));
                $rows = $this->dropProductAssets($rows, $products);

                if ($problems) {
                    Log::warning('Cifras financieras descartadas: no están en la respuesta', [
                        'conversation_id' => $conversationId, 'question_id' => $questionId, 'problemas' => $problems,
                    ]);
                }
            }

            // Factores de la MEFI o la MEFE sin su tipo: se toma del encabezado de la respuesta bajo el que están
            // ("Fortalezas: …; Debilidades: …")
            $rows = $this->inferFactorTypes($answer, $rows);

            // Lo que la respuesta dice de un año posterior y no quedó registrado: se avisa al estudiante (no se adivina)
            return [
                'filas' => $this->totalSales($answer, $rows, $products),
                'anios' => $this->uncoveredYears($answer, $rows, $groups),
                'montos' => $this->uncoveredAmounts($answer, $rows, $groups),
            ];
        }
    }

    /**
     * Une las filas que devolvió la IA con la tabla. Solo acepta los grupos de la pregunta
     * ("parametro:clave" acepta solo ese parámetro).
     *
     * @return array{creadas: int, actualizadas: int, cambios: int, quitadas: int}
     */
    public function merge(int $conversationId, int $questionId, array $groups, array $extracted): array
    {
        $stats = ['creadas' => 0, 'actualizadas' => 0, 'cambios' => 0, 'quitadas' => 0];
        [$allowedGroups, $allowedParams] = $this->allowed($groups);
        $touched = [];

        // El reparto de las ventas entre productos se acepta donde se registran productos o ventas
        if (array_intersect(['producto', 'venta'], $allowedGroups) && !in_array('reparto', $allowedGroups, true)) {
            $allowedGroups[] = 'reparto';
        }

        // Productos primero: ventas, insumos y costos variables se cuelgan de ellos
        usort($extracted, fn ($a, $b) => (($b['grupo'] ?? '') === 'producto') <=> (($a['grupo'] ?? '') === 'producto'));

        foreach ($extracted as $item) {
            $group = (string) ($item['grupo'] ?? '');
            $concept = trim((string) ($item['concepto'] ?? ''));

            if (!isset(self::CAMPOS[$group]) || !in_array($group, $allowedGroups, true)) {
                continue;
            }
            if ($group === 'parametro' && !in_array($concept, $allowedParams, true)) {
                continue;
            }
            if ($concept === '' && $group !== 'venta' && $group !== 'reparto') {
                continue;
            }

            if ($group === 'reparto') {
                $this->share($conversationId, (string) ($item['producto'] ?? ''), $item['valor'] ?? null, $stats, $touched);
                continue;
            }

            // Un parámetro de opciones que la IA puso en "valor" ("SAC") va en "texto"
            if ($group === 'parametro' && isset(FinancialEngineService::PARAMETROS_TEXTO[$concept])
                && !isset($item['texto']) && isset($item['valor']) && !is_numeric($item['valor'])) {
                $item['texto'] = $item['valor'];
                unset($item['valor']);
            }

            $fields = $this->fields($group, $item);

            // Un parámetro de texto solo admite sus opciones; uno numérico sin cifra ("varios años") no es un dato
            if ($group === 'parametro') {
                $options = FinancialEngineService::PARAMETROS_TEXTO[$concept] ?? null;
                // (en ventas_credito, el texto es el producto al que se le da crédito)
                if (isset($fields['texto']) && $concept !== 'ventas_credito' && !($options && in_array($fields['texto'], $options, true))) {
                    unset($fields['texto']);
                }
                if (!isset($fields['valor']) && !isset($fields['texto'])) {
                    continue;
                }
            }

            // Un factor de la MEFE solo puede ser oportunidad o amenaza, y uno de la MEFI fortaleza o debilidad:
            // si la IA lo clasificó en la otra matriz, se corrige conservando su sentido (positivo o negativo)
            // Sin tipo en esta respuesta (las calificaciones no dicen "Fortalezas:"), se conserva el que ya tenía la fila:
            // vacío lo borraba y la matriz quedaba sin calcular
            if ($group === 'factor') {
                $type = $this->factorType($questionId, (string) ($fields['subgrupo'] ?? ''));
                if ($type !== '') {
                    $fields['subgrupo'] = $type;
                } else {
                    unset($fields['subgrupo']);
                }
            }

            // Ventas, insumos y costos variables pertenecen a un producto (por su nombre); si no existe, se crea
            // Las ventas sin producto, con varios productos, son las ventas totales del negocio (sin parent_id): el motor
            // las reparte según la parte de las ventas de cada producto
            $totalSales = $group === 'venta' && trim((string) ($item['producto'] ?? '')) === ''
                && FinancialData::where('conversation_id', $conversationId)->where('grupo', 'producto')->count() > 1;
            if (in_array($group, FinancialEngineService::GRUPOS_DE_PRODUCTO, true) && !$totalSales) {
                $product = $this->product($conversationId, $questionId, (string) ($item['producto'] ?? ''), $stats, $touched);
                if (!$product) {
                    continue;
                }
                $fields['parent_id'] = $product->id;
            }

            // El total de los insumos ("en total 2.50", "los mismos que puse: unos 2.50") no es otro insumo: duplicaría
            // el costo de cada unidad. Se reconoce porque vale lo mismo que la suma de los insumos del producto
            if ($group === 'insumo' && $this->isInputsTotal($conversationId, $questionId, $concept, $fields, $item, $extracted)) {
                continue;
            }

            if ($group === 'venta') {
                if (empty($fields['periodo'])) {
                    continue;
                }
                $concept = 'Ventas';
            }

            // Una fila ya usada en esta respuesta no se vuelve a asociar: dos cifras no pueden pisar la misma fila
            $row = $this->match($conversationId, $group, $concept, $fields, $touched);

            // Un costo que otra pregunta ya registró en otro grupo ("Energía eléctrica y agua" como insumo, y luego
            // "energía y agua extra por alquiler" como costo variable, la misma cifra) es una nueva mención, no otro costo
            if (!$row && $this->alreadyCosted($conversationId, $questionId, $group, $concept, $fields)) {
                continue;
            }
            $row = $row
                ? $this->update($row, $questionId, $fields, $stats)
                : $this->create($conversationId, $questionId, $group, $concept, $fields, $stats);
            $touched[] = $row->id;
        }

        // Lo que el estudiante quitó de su respuesta: se borra si aún estaba solo propuesto
        $stats['quitadas'] = $this->removeMissing($conversationId, $questionId, $allowedGroups, $allowedParams, $touched);

        return $stats;
    }

    /**
     * ¿Este insumo es el total de los demás insumos del producto? Se compara su costo por unidad con la suma de los
     * otros insumos con precio: los ya registrados desde otras preguntas, o los de esta misma respuesta. Hacen falta
     * al menos dos para que haya una suma.
     */
    private function isInputsTotal(int $conversationId, int $questionId, string $concept, array $fields, array $item, array $extracted): bool
    {
        if (!isset($fields['valor'])) {
            return false;
        }
        $mine = (float) $fields['valor'] * (float) ($fields['cantidad'] ?? 1);
        $same = fn (float $sum, int $count) => $count >= 2 && abs($sum - $mine) <= max(0.01, $sum * 0.01);

        $registered = FinancialData::where('conversation_id', $conversationId)->where('grupo', 'insumo')
            ->where('parent_id', $fields['parent_id'] ?? null)->where('question_id', '!=', $questionId)
            ->whereNotNull('valor')->where('concepto', '!=', $concept)->get();
        if ($same($registered->sum(fn ($r) => (float) $r->valor * (float) ($r->cantidad ?? 1)), $registered->count())) {
            return true;
        }

        // En la misma respuesta, un insumo real puede valer lo que suman otros (A 1, B 1, C 2): solo se toma como
        // total si además su nombre es genérico ("Insumo", "Total", "Costo de los insumos")
        if (!preg_match('/^(insumos?|total|costo|materiales|materia prima)\b|total|por unidad|por bid/u', $this->plainName($concept))) {
            return false;
        }
        $product = $this->plainName((string) ($item['producto'] ?? ''));
        $siblings = array_filter($extracted, fn ($other) => ($other['grupo'] ?? '') === 'insumo' && isset($other['valor'])
            && trim((string) ($other['concepto'] ?? '')) !== $concept && $this->plainName((string) ($other['producto'] ?? '')) === $product);

        return $same(array_sum(array_map(fn ($o) => (float) $o['valor'] * (float) ($o['cantidad'] ?? 1), $siblings)), count($siblings));
    }

    private function plainName(string $text): string
    {
        return trim(mb_strtolower(\Illuminate\Support\Str::ascii($text)));
    }

    // Opción de texto escrita con su nombre completo → su clave (sobre el texto ya en mayúsculas y con guion bajo)
    private const ALIAS_TEXTO = [
        '/ANONIMA_CERRADA/' => 'SAC',
        '/^SOCIEDAD_ANONIMA$/' => 'SA',
        '/INDIVIDUAL_DE_RESPONSABILIDAD/' => 'EIRL',
        '/COMERCIAL_DE_RESPONSABILIDAD|^SOCIEDAD_DE_RESPONSABILIDAD/' => 'SRL',
        '/^PERSONA_NATURAL/' => 'PERSONA_NATURAL',
        '/REGIMEN_MYPE|^MYPE_TRIBUTARIO/' => 'MYPE',
        '/REGIMEN_ESPECIAL/' => 'RER',
        '/NUEVO_RUS|^RUS$/' => 'NRUS',
        '/REGIMEN_GENERAL/' => 'GENERAL',
    ];

    // Campos con cifras que se comprueban contra la respuesta
    private const CIFRAS = ['valor', 'cantidad', 'tasa', 'plazo_meses', 'gracia_meses', 'vida_util_anios', 'horas_dia', 'dias_mes'];

    // Parámetros de sí o no (1 o 0): su valor sale del sentido de la respuesta, no de una cifra escrita
    private const PARAMETROS_SI_NO = ['precio_incluye_igv', 'ventas_afectas_igv', 'recuperar_residual', 'ventas_almacenables'];

    /**
     * Comprueba en código (sin IA) que cada cifra extraída esté escrita en la respuesta, dentro de la cita que la IA
     * copió para esa fila (así se comprueba también que la cifra es de ese concepto y no de otro).
     * Devuelve las filas sin las cifras que no cuadran, y la lista de problemas.
     *
     * @return array{0: array, 1: string[]}
     */
    public function verify(string $answer, array $rows): array
    {
        $calculator = new CalculationService();
        $answerKey = $this->plain($answer);
        $problems = [];

        foreach ($rows as $i => $row) {
            if (!is_array($row)) {
                unset($rows[$i]);
                continue;
            }

            $concept = (string) ($row['concepto'] ?? $row['producto'] ?? $row['grupo'] ?? '');
            $quotes = array_values(array_filter(array_map('strval', (array) ($row['cita'] ?? [])), fn ($q) => trim($q) !== ''));
            // Una cita que no está tal cual (la IA escribió "agua potable S/ 40" y la respuesta dice "agua S/ 40") se cambia
            // por los tramos de la respuesta que comparten una palabra clave con ella; la cifra debe estar en esos tramos
            $hasQuotes = (bool) $quotes;
            $resolved = array_map(fn ($q) => str_contains($answerKey, $this->plain($q)) ? [$q] : $this->matchingClauses($answerKey, $this->plain($q)), $quotes);
            $quotesOk = $hasQuotes && !in_array(null, $resolved, true);
            $quotes = array_merge([], ...array_filter($resolved));

            foreach (self::CIFRAS as $field) {
                if (!isset($row[$field]) || !is_numeric($row[$field])) {
                    continue;
                }
                $value = (float) $row[$field];

                // 0 ("sin periodo de gracia"), una sola unidad o trabajador, y los parámetros de sí o no
                if ($value == 0 || ($field === 'cantidad' && $value == 1)
                    || (($row['grupo'] ?? '') === 'parametro' && in_array($concept, self::PARAMETROS_SI_NO, true))) {
                    continue;
                }

                // Una variación con signo se escribe sin él: "las ventas bajan 20 %" es -20
                $inQuote = fn (string $text) => $calculator->appearsIn($value, $text) || ($value < 0 && $calculator->appearsIn(-$value, $text));

                if ($quotesOk && $inQuote(implode("\n", $quotes))) {
                    continue;
                }

                // Un plazo dado en años ("a tres años") se registra en meses (36)
                if ($quotesOk && $field === 'plazo_meses' && fmod($value, 12) == 0
                    && $calculator->appearsIn($value / 12, implode("\n", array_map(fn ($q) => $this->sentenceOf($answerKey, $this->plain($q)), $quotes)))) {
                    continue;
                }

                // Un porcentaje dicho como fracción: "la mitad" es 50, "la cuarta parte" 25, "la totalidad" 100
                $fractions = ['mitad' => 50, 'cuarta parte' => 25, 'totalidad' => 100, 'todas las utilidades' => 100];
                if ($quotesOk && isset(array_flip($fractions)[(int) $value]) && abs($value - (int) $value) < 1e-9
                    && collect(array_keys($fractions, (int) $value, true))->contains(fn ($word) => str_contains(implode("\n", array_map(fn ($q) => $this->sentenceOf($answerKey, $this->plain($q)), $quotes)), $word))) {
                    continue;
                }

                // Un costo que no ocurre en todas las unidades: "en la mitad de los alquileres" es una cantidad de 0.5
                $shares = ['mitad' => 0.5, 'una de cada dos' => 0.5, 'cuarta parte' => 0.25, 'una de cada cuatro' => 0.25, 'tercera parte' => 1 / 3, 'una de cada tres' => 1 / 3, 'tres de cada cuatro' => 0.75];
                if ($quotesOk && $field === 'cantidad' && $value < 1) {
                    $sentences = implode("\n", array_map(fn ($q) => $this->sentenceOf($answerKey, $this->plain($q)), $quotes));
                    if (collect($shares)->contains(fn ($share, $words) => abs($share - $value) < 0.005 && str_contains($sentences, $words))) {
                        continue;
                    }
                }

                // Crédito de un solo producto: "las empresas pagan a 30 días" son todas sus ventas (100)
                if ($quotesOk && $concept === 'ventas_credito' && $value == 100 && trim((string) ($row['texto'] ?? '')) !== '') {
                    continue;
                }

                // La misma cifra del mismo concepto, ya escrita en otra fila de la respuesta: "dos repartidores: 1 230 cada
                // uno… desde el año 3 entran dos repartidores más" (el sueldo de los nuevos es el de su puesto)
                if ($quotesOk && $this->inheritedFigure($rows, $i, $field, $value, $answerKey, $calculator)) {
                    continue;
                }

                // El monto debe estar en su cita (así es de ese concepto). Los datos de contexto (cantidad, tasa, plazo,
                // vida útil) pueden estar en la misma oración: "Para los 1 560 vasos del mes: fruta fresca S/ 3 120"
                if ($quotesOk && $field !== 'valor'
                    && $inQuote(implode("\n", array_map(fn ($q) => $this->sentenceOf($answerKey, $this->plain($q)), $quotes)))) {
                    continue;
                }

                $problems[] = "«{$concept}», {$field} = {$row[$field]}: " . match (true) {
                    !$hasQuotes => 'falta la cita de la respuesta donde está esa cifra',
                    !$quotesOk => 'la cita no está copiada tal cual de la respuesta',
                    default => 'esa cifra no está en la cita «' . implode(' … ', $quotes) . '»',
                };
                unset($rows[$i][$field]);
            }
        }

        return [array_values($rows), $problems];
    }

    /**
     * Montos en soles que la respuesta menciona y que ninguna fila registra (un costo que la IA dejó fuera, como "le
     * pago 60 soles a una señora"). Solo en preguntas de costos, compras, sueldos, aportes y préstamos; no cuentan los
     * totales ("en total", "suman") ni las cifras de otros negocios o de referencia ("entre 500 y 800 soles cobran").
     *
     * @return array<string, string> monto => frase
     */
    public function uncoveredAmounts(string $answer, array $rows, array $groups): array
    {
        $withAmount = ['insumo', 'costo_variable', 'costo_fijo', 'activo', 'preoperativo', 'garantia', 'puesto', 'aporte', 'prestamo', 'comision', 'inventario'];
        // Preguntas que registran porcentajes (parámetros, reparto de las ventas, comisiones, promociones)
        $withPercent = ['parametro', 'producto', 'reparto', 'comision', 'promocion'];
        $allowed = array_map(fn ($g) => explode(':', $g)[0], $groups);
        $amounts = (bool) array_intersect($withAmount, $allowed);
        $percents = (bool) array_intersect($withPercent, $allowed);
        if (!$amounts && !$percents) {
            return [];
        }
        $registered = [];
        foreach ($rows as $row) {
            foreach (['valor', 'cantidad'] as $field) {
                if (isset($row[$field]) && is_numeric($row[$field])) {
                    $registered[] = (float) $row[$field];
                }
            }
            if (isset($row['valor'], $row['cantidad']) && is_numeric($row['valor']) && is_numeric($row['cantidad'])) {
                $registered[] = (float) $row['valor'] * (float) $row['cantidad'];
            }
        }
        // Sin signo: una variación se dice sin él ("las ventas bajan 15 %" se registra como -15)
        $registered = array_map('abs', $registered);
        $isRegistered = fn (float $v, bool $percent) => collect($registered)->contains(fn ($x) => abs($x - $v) < 0.01 || ($percent && (abs($x * 100 - $v) < 0.01 || abs($x - $v / 100) < 0.0001)));

        $plain = $this->plain($answer);
        // Atómico: "36 meses" no se puede leer como "3" para esquivar la exclusión de los plazos
        $number = '((?>\d[\d ,]*(?:\.\d+)?))';
        $patterns = [];
        if ($amounts) {
            // Montos con su moneda ("S/ 60", "60 soles") y cifras de una lista "concepto: cifra" ("tapa: 0.50")
            $patterns[] = ['/(?:s\/\.?\s*' . $number . '|' . $number . '\s*(?:soles|nuevos soles))/u', false];
            $patterns[] = ['/[a-z][a-z ]{2,40}:\s*' . $number . '(?!\s*(?:%|soles|anos|meses|dias|horas))/u', false];
        }
        if ($percents) {
            $patterns[] = ['/' . $number . '\s*(?:%|por ciento)/u', true];
        }
        // No cuentan los totales ni las cifras de otros negocios, del mercado o de la encuesta
        $ignore = '/\b(en total|total|suman?\b|sumando|en conjunto|entre \d|cobran|competencia|otr[oa]s (casas|negocios|locales|empresas)|encuest|respond|prefier|segun|fuente|inei|bcrp|mercad|poblacion|essalud|cts\b|gratificac|vacacion|igv\b|impuesto|renta\b|uit\b|ley\b|remype|regimen)/u';

        $missing = [];
        foreach ($patterns as [$pattern, $percent]) {
            preg_match_all($pattern, $plain, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($matches as $m) {
                $literal = '';
                foreach (array_slice($m, 1) as $group) {
                    if (($group[0] ?? '') !== '') {
                        $literal = trim($group[0]);
                        break;
                    }
                }
                $value = (float) str_replace([' ', ','], '', $literal);
                // Un 100 % ("todo al contado", "el total") no es un dato que falte
                if ($value <= 0 || ($percent && abs($value - 100) < 0.001)) {
                    continue;
                }
                $sentence = $this->sentenceOf($plain, $m[0][0]);
                if (preg_match($ignore, $sentence) || $isRegistered($value, $percent)) {
                    continue;
                }
                $missing[$percent ? "{$literal} %" : $literal] = $sentence;
            }
        }

        return $missing;
    }

    // Cómo se nombra cada grupo en el texto (con sus sinónimos), para reconocer de qué es una cifra
    private const NOMBRES_GRUPO = [
        'aporte' => 'Aporte de capital de', 'prestamo' => 'Préstamo o crédito o financiamiento de', 'puesto' => 'Sueldo o remuneración de',
        'insumo' => 'Insumo o costo por unidad', 'costo_variable' => 'Costo variable por unidad', 'costo_fijo' => 'Costo o gasto mensual',
        'activo' => 'Activo o equipo o compra', 'preoperativo' => 'Gasto preoperativo o trámite', 'garantia' => 'Garantía',
        'producto' => 'Precio de venta de', 'comision' => 'Comisión', 'promocion' => 'Promoción o descuento', 'inventario' => 'Inventario o stock',
        'venta' => 'Ventas en unidades',
    ];

    /**
     * Los datos registrados del plan como una lista "concepto: cifra" (como los resultados del cálculo), para comprobar
     * que una redacción ponga cada cifra junto a su concepto: "aporte propio de S/ 40 000" no, si 40 000 es un préstamo.
     */
    public function registeredConceptsText(int $conversationId): string
    {
        $lines = [];
        foreach (FinancialData::where('conversation_id', $conversationId)->whereNotNull('question_id')->get() as $row) {
            $label = $row->grupo === 'parametro'
                ? str_replace('_', ' ', (string) $row->concepto)
                : (self::NOMBRES_GRUPO[$row->grupo] ?? null);
            if ($label === null) {
                continue;
            }
            $label = trim($label . ($row->grupo === 'parametro' ? '' : ' ' . $row->concepto));
            $figures = array_filter([
                $row->valor !== null ? (string) (float) $row->valor : null,
                $row->grupo !== 'producto' && $row->cantidad !== null && (float) $row->cantidad != 1.0 ? (string) (float) $row->cantidad : null,
                $row->tasa !== null ? (string) (float) $row->tasa : null,
            ]);
            // Una línea por cifra, con su concepto junto a ella (sin dos puntos, que separan tramos)
            foreach ($figures as $figure) {
                $lines[] = "- {$label} " . str_replace('.', '.', $figure);
            }
        }

        return implode("\n", $lines);
    }

    // Años que la respuesta menciona y que ninguna fila registra: se le piden a la IA en el reintento
    private function coverageProblems(string $answer, array $rows, array $groups): array
    {
        $years = array_map(
            fn ($year, $sentence) => "La respuesta habla del año {$year} («{$sentence}») y ninguna fila tiene \"periodo\": {$year}. Si en ese año se contrata, se compra, se recibe un préstamo o cambia una cifra, regístralo como otra fila con \"periodo\": {$year} (con su monto: si es el mismo de otra fila del mismo concepto, repítelo).",
            array_keys($this->uncoveredYears($answer, $rows, $groups)),
            $this->uncoveredYears($answer, $rows, $groups),
        );
        $amounts = array_map(
            fn ($amount, $sentence) => "La respuesta menciona " . (str_ends_with((string) $amount, '%') ? "el {$amount}" : "S/ {$amount}") . " («{$sentence}») y ninguna fila registra esa cifra. Si es un costo, una compra, un sueldo o un pago del negocio, regístralo (si no ocurre en todas las unidades, \"cantidad\" es la parte en que ocurre: la mitad = 0.5).",
            array_keys($this->uncoveredAmounts($answer, $rows, $groups)),
            $this->uncoveredAmounts($answer, $rows, $groups),
        );

        // Factores de la MEFI o la MEFE: cada peso de la respuesta ("lluvias, 0.15") es un factor. Si se registraron
        // menos, faltan factores y la matriz no suma 1
        $factors = [];
        if (in_array('factor', $groups, true)) {
            $weights = preg_match_all('/(?<![\d.,])0[.,]\d{1,3}(?![\d%])/u', $answer);
            $withWeight = count(array_filter($rows, fn ($row) => ($row['grupo'] ?? '') === 'factor' && isset($row['valor']) && is_numeric($row['valor'])));
            if ($weights > $withWeight) {
                $factors[] = "La respuesta da {$weights} pesos y solo registraste {$withWeight} factores con peso. Registra una fila por cada factor con su peso, con su tipo (fortaleza, debilidad, oportunidad o amenaza) según el encabezado bajo el que está.";
            }
        }

        return [...$years, ...$amounts, ...$factors];
    }

    // Avisos de cobertura de la pregunta (se reemplazan en cada lectura): [{anio, frase}] o [{monto, frase}]
    private function storeCoverage(int $conversationId, int $questionId, array $uncovered, array $amounts = []): void
    {
        $context = \App\Models\ThesisContext::where('conversation_id', $conversationId)->first();
        if (!$context) {
            return;
        }
        $plan = (array) ($context->plan_context ?? []);
        $current = $plan['cobertura'][$questionId] ?? null;
        $notes = [
            ...array_map(fn ($year, $sentence) => ['anio' => $year, 'frase' => $sentence], array_keys($uncovered), $uncovered),
            ...array_map(fn ($amount, $sentence) => ['monto' => (string) $amount, 'frase' => $sentence], array_keys($amounts), $amounts),
        ];
        if ($notes === ($current ?? [])) {
            return;
        }
        if ($notes) {
            $plan['cobertura'][$questionId] = $notes;
            Log::warning('Cobertura: la respuesta menciona años o montos que no se registraron', ['conversation_id' => $conversationId, 'question_id' => $questionId, 'notas' => $notes]);
        } else {
            unset($plan['cobertura'][$questionId]);
        }
        $context->plan_context = $plan;
        $context->save();
    }

    // Otra fila del mismo grupo y concepto tiene esa misma cifra, escrita en su propia cita
    private function inheritedFigure(array $rows, int $index, string $field, float $value, string $answerKey, CalculationService $calculator): bool
    {
        $row = $rows[$index];
        $key = $this->normalize((string) ($row['concepto'] ?? ''));
        foreach ($rows as $j => $other) {
            if ($j === $index || !is_array($other) || ($other['grupo'] ?? '') !== ($row['grupo'] ?? '')
                || $this->normalize((string) ($other['concepto'] ?? '')) !== $key
                || !isset($other[$field]) || abs((float) $other[$field] - $value) > 1e-9) {
                continue;
            }
            foreach ((array) ($other['cita'] ?? []) as $quote) {
                $plain = $this->plain((string) $quote);
                if ($plain !== '' && str_contains($answerKey, $plain) && $calculator->appearsIn($value, $plain)) {
                    return true;
                }
            }
        }

        return false;
    }

    private const ORDINALES = ['segundo' => 2, 'tercer' => 3, 'tercero' => 3, 'cuarto' => 4, 'quinto' => 5, 'sexto' => 6, 'septimo' => 7, 'octavo' => 8, 'noveno' => 9, 'decimo' => 10];

    /**
     * Años posteriores al primero que menciona la respuesta ("desde el año 3", "en el tercer año"), con su frase.
     * Lo que ocurre en un año posterior (una contratación, una compra, un préstamo, un cambio de precio) debe quedar
     * registrado con ese año.
     *
     * @return array<int, string> año => frase
     */
    public function yearsMentioned(string $answer): array
    {
        $plain = $this->plain($answer);
        $years = [];
        if (preg_match_all('/\banos?\s+(\d{1,2})\b|\b(segundo|tercer|tercero|cuarto|quinto|sexto|septimo|octavo|noveno|decimo)\s+ano\b/u', $plain, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) {
            foreach ($matches as $m) {
                $year = isset($m[1]) && $m[1][0] !== '' ? (int) $m[1][0] : (self::ORDINALES[$m[2][0]] ?? 0);
                if ($year >= 2 && $year <= 10 && !isset($years[$year])) {
                    $years[$year] = $this->sentenceOf($plain, $m[0][0]);
                }
            }
        }

        return $years;
    }

    /**
     * Años mencionados que no quedaron en ninguna fila (en grupos que registran el año: puestos, activos, préstamos y
     * parámetros por año). Las ventas usan "periodo" para el mes, así que no cuentan.
     *
     * @return array<int, string> año => frase
     */
    public function uncoveredYears(string $answer, array $rows, array $groups): array
    {
        $withYear = ['puesto', 'activo', 'prestamo', 'parametro', 'promocion'];
        $allowed = array_map(fn ($g) => explode(':', $g)[0], $groups);
        if (!array_intersect($withYear, $allowed)) {
            return [];
        }
        $covered = collect($rows)->filter(fn ($r) => in_array($r['grupo'] ?? '', $withYear, true))
            ->map(fn ($r) => (int) ($r['periodo'] ?? 0))->filter()->unique()->all();
        // Un crecimiento o participación dado para todos los años cubre cualquier año que se nombre
        $everyYear = collect($rows)->contains(fn ($r) => ($r['grupo'] ?? '') === 'parametro' && empty($r['periodo'])
            && in_array($r['concepto'] ?? '', ['crecimiento_ventas', 'aumento_precio', 'inflacion_costos', 'crecimiento_demanda'], true));

        return $everyYear ? [] : array_diff_key($this->yearsMentioned($answer), array_flip($covered));
    }

    /**
     * Revisión en código (sin IA) de errores típicos de la extracción. Lo que encuentra se le pide corregir a la IA
     * en el mismo reintento de la verificación.
     *
     * @return string[]
     */
    public function inconsistencies(string $answer, array $rows, array $products): array
    {
        $problems = [];
        $productKeys = array_map(fn ($name) => $this->normalize($name), $products);
        // La respuesta habla de un plazo ("a 3 años", "en 24 meses", "plazo")
        $mentionsTerm = (bool) preg_match('/\bplazo\b|\b(\d+|un|uno|dos|tres|cuatro|cinco|seis|siete|ocho|nueve|diez|doce|dieciocho|veinticuatro|treinta y seis|cuarenta y ocho)\s+(anos?|meses|mes)\b/u', $this->plain($answer));

        foreach ($rows as $row) {
            $group = $row['grupo'] ?? '';
            $concept = (string) ($row['concepto'] ?? '');

            if ($group === 'prestamo' && empty($row['plazo_meses']) && $mentionsTerm) {
                $problems[] = "«{$concept}»: falta plazo_meses. Si la respuesta da el plazo, regístralo en meses (si lo da en años, multiplica por 12: \"tres años\" = 36).";
            }
            if ($group === 'activo' && in_array($this->normalize($concept), $productKeys, true)) {
                $problems[] = "«{$concept}» es un activo con el nombre de un producto que se vende. Un activo (envase retornable, equipo) se nombra por lo que es (por ejemplo, \"Bidones retornables\") y va en una sola fila; no lo repitas por cada producto.";
            }
            if ($group === 'insumo' && !isset($row['valor']) && isset($row['cantidad'])) {
                $problems[] = "«{$concept}»: tiene cantidad y no precio. Si la cifra es lo que cuesta ese insumo por cada unidad de producto (\"tapa: 0.50\"), registra \"cantidad\": 1 y \"valor\": esa cifra.";
            }
        }

        return array_values(array_unique($problems));
    }

    /**
     * Con varios productos, si la IA puso todas las ventas en uno solo pero la respuesta no habla solo de ese producto
     * (nombra a varios, o a ninguno en particular), son las ventas totales del negocio: se quitan del producto para que
     * el motor las reparta. Si la respuesta da las ventas de cada producto, la IA las reparte entre ellos y no se tocan.
     */
    public function totalSales(string $answer, array $rows, array $products): array
    {
        $sales = array_filter($rows, fn ($row) => ($row['grupo'] ?? '') === 'venta' && trim((string) ($row['producto'] ?? '')) !== '');
        $named = array_unique(array_map(fn ($row) => $this->normalize((string) $row['producto']), $sales));
        if (count($products) < 2 || count($named) !== 1) {
            return $rows;
        }

        // Palabras propias de cada producto (las que no tienen los demás): "hogares", "empresas"
        $words = [];
        foreach ($products as $product) {
            preg_match_all('/\p{L}{4,}/u', $this->plain($product), $found);
            $words[$product] = $found[0];
        }
        $answerKey = $this->plain($answer);
        $mentioned = [];
        foreach ($words as $product => $own) {
            $others = array_merge([], ...array_values(array_diff_key($words, [$product => true])));
            $distinct = array_diff($own, $others);
            if ($distinct && collect($distinct)->contains(fn ($word) => preg_match('/\b' . preg_quote($word, '/') . '\b/u', $answerKey))) {
                $mentioned[] = $this->normalize($product);
            }
        }

        $key = reset($named);
        $target = collect($products)->map(fn ($p) => $this->normalize($p))
            ->first(fn ($p) => $p === $key || str_contains($p, $key) || str_contains($key, $p));
        if ($target !== null && $mentioned === [$target]) {
            return $rows;
        }

        return array_map(function ($row) {
            if (($row['grupo'] ?? '') === 'venta') {
                $row['producto'] = '';
            }

            return $row;
        }, $rows);
    }

    // Si tras el reintento un activo sigue con el nombre de un producto y sin costo, es un duplicado: no se guarda
    private function dropProductAssets(array $rows, array $products): array
    {
        $productKeys = array_map(fn ($name) => $this->normalize($name), $products);

        return array_values(array_filter($rows, fn ($row) => !(($row['grupo'] ?? '') === 'activo'
            && !isset($row['valor'])
            && in_array($this->normalize((string) ($row['concepto'] ?? '')), $productKeys, true))));
    }

    // Parte de las ventas totales (en %) de un producto ya registrado: se guarda en su "cantidad"
    private function share(int $conversationId, string $name, mixed $value, array &$stats, array &$touched): void
    {
        if (!is_numeric($value) || (float) $value <= 0 || (float) $value > 100) {
            return;
        }
        $product = $this->findByConcept(FinancialData::where('conversation_id', $conversationId)->where('grupo', 'producto')->get(), $name);
        if (!$product || (float) $product->cantidad === (float) $value) {
            return;
        }

        $product->cantidad = (float) $value;
        if ($product->estado !== FinancialData::PROPUESTO) {
            $product->estado = FinancialData::PROPUESTO;
            $stats['cambios']++;
        }
        $product->save();
        $stats['actualizadas']++;
        $touched[] = $product->id;
    }

    // Palabras que no identifican un concepto
    private const PALABRAS_COMUNES = ['para', 'cada', 'como', 'unos', 'unas', 'mensual', 'mensuales', 'anual', 'soles', 'total', 'costo', 'costos', 'gasto', 'gastos', 'pago', 'precio', 'ademas', 'segun'];

    // Tramos de la respuesta (entre comas, puntos, "y") que comparten una palabra clave con la cita; null si ninguno
    private function matchingClauses(string $answerKey, string $quoteKey): ?array
    {
        preg_match_all('/\p{L}{4,}/u', $quoteKey, $words);
        $words = array_diff(array_unique($words[0]), self::PALABRAS_COMUNES);
        if (!$words) {
            return null;
        }

        $clauses = preg_split('/[,;:]\s|[.!?](?:\s|$)|\s(?:y|e)\s/u', $answerKey) ?: [];
        $found = array_filter($clauses, fn ($clause) => collect($words)->contains(fn ($word) => preg_match('/\b' . preg_quote($word, '/') . '\b/u', $clause)));

        return $found ? array_values(array_map('trim', $found)) : null;
    }

    // Oración de la respuesta que contiene la cita (hasta el punto anterior y el siguiente; "S/ 3.50" no corta)
    private function sentenceOf(string $answerKey, string $quoteKey): string
    {
        $position = strpos($answerKey, $quoteKey);
        if ($position === false) {
            return $quoteKey;
        }

        $start = preg_match_all('/[.!?]\s/', substr($answerKey, 0, $position), $marks, PREG_OFFSET_CAPTURE)
            ? end($marks[0])[1] + 2
            : 0;
        $end = preg_match('/[.!?](\s|$)/', $answerKey, $mark, PREG_OFFSET_CAPTURE, $position + strlen($quoteKey))
            ? $mark[0][1]
            : strlen($answerKey);

        return substr($answerKey, $start, $end - $start);
    }

    // Texto comparable: sin tildes, mayúsculas, comillas ni espacios de más
    private function plain(string $text): string
    {
        $text = Str::lower(Str::ascii(str_replace(["\u{00A0}", "\u{202F}"], ' ', $text)));
        $text = preg_replace('/["\'«»“”‘’]/u', '', $text) ?? $text;
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text, " .,;:…");
    }

    // ======================================================================

    private const TIPOS_DE_FACTOR = [
        'mefi' => ['oportunidad' => 'fortaleza', 'amenaza' => 'debilidad'],
        'mefe' => ['fortaleza' => 'oportunidad', 'debilidad' => 'amenaza'],
    ];

    // Tipo de factor según la matriz del apartado (la pregunta que calcula "mefi" o "mefe" en el mismo nodo)
    /**
     * Tipo de cada factor (fortaleza, debilidad, oportunidad o amenaza) que la IA dejó vacío: el del último encabezado
     * que aparece antes del factor en la respuesta. Si no se encuentra, queda como estaba.
     */
    public function inferFactorTypes(string $answer, array $rows): array
    {
        $plain = $this->plain($answer);
        preg_match_all('/\b(fortalezas?|debilidad(?:es)?|oportunidad(?:es)?|amenazas?)\b/u', $plain, $headers, PREG_OFFSET_CAPTURE);
        if (!$headers[1]) {
            return $rows;
        }
        $known = ['fortaleza', 'debilidad', 'oportunidad', 'amenaza'];
        foreach ($rows as $i => $row) {
            if (($row['grupo'] ?? '') !== 'factor' || in_array($this->singular((string) ($row['subgrupo'] ?? '')), $known, true)) {
                continue;
            }
            $position = mb_strpos($plain, $this->plain((string) ($row['concepto'] ?? '')));
            if ($position === false) {
                continue;
            }
            $bytes = strlen(mb_substr($plain, 0, $position));
            $type = null;
            foreach ($headers[1] as [$word, $offset]) {
                if ($offset < $bytes) {
                    $type = $this->singular($word);
                }
            }
            if ($type) {
                $rows[$i]['subgrupo'] = $type;
            }
        }

        return $rows;
    }

    // "Fortalezas" → "fortaleza", "debilidades" → "debilidad"
    private function singular(string $word): string
    {
        $word = mb_strtolower(trim($word));

        return match (true) {
            str_starts_with($word, 'fortaleza') => 'fortaleza',
            str_starts_with($word, 'debilidad') => 'debilidad',
            str_starts_with($word, 'oportunidad') => 'oportunidad',
            str_starts_with($word, 'amenaza') => 'amenaza',
            default => $word,
        };
    }

    public function factorType(int $questionId, string $type): string
    {
        $type = mb_strtolower(trim($type));
        $node = Question::whereKey($questionId)->value('plan_node_id');
        $matrix = $node
            ? Question::where('plan_node_id', $node)->get(['financial_role'])
                ->map(fn ($q) => $q->financial_role['calcula'] ?? null)
                ->first(fn ($calc) => isset(self::TIPOS_DE_FACTOR[$calc]))
            : null;

        return $matrix ? (self::TIPOS_DE_FACTOR[$matrix][$type] ?? $type) : $type;
    }

    private function allowed(array $groups): array
    {
        $plain = [];
        $params = [];
        foreach ($groups as $group) {
            if (str_starts_with($group, 'parametro:')) {
                $params[] = substr($group, strlen('parametro:'));
                $plain[] = 'parametro';
            } else {
                $plain[] = $group;
            }
        }

        return [array_values(array_unique($plain)), $params];
    }

    // Solo los campos del grupo, con números como números y porcentajes ya en porcentaje
    private function fields(string $group, array $item): array
    {
        $fields = [];
        foreach (self::CAMPOS[$group] as $field) {
            if (!array_key_exists($field, $item) || $item[$field] === null || $item[$field] === '' || $field === 'producto') {
                continue;
            }
            $value = $item[$field];
            $fields[$field] = in_array($field, ['texto', 'unidad', 'frecuencia', 'subgrupo', 'fuente', 'igv'], true)
                ? mb_substr(trim((string) $value), 0, $field === 'fuente' ? 200 : 100)
                : (is_numeric($value) ? (float) $value : null);
        }

        if (isset($fields['periodo'])) {
            $fields['periodo'] = (int) $fields['periodo'];
        }
        foreach (['plazo_meses', 'gracia_meses'] as $integer) {
            if (isset($fields[$integer])) {
                $fields[$integer] = (int) $fields[$integer];
            }
        }
        // Frecuencia de un costo fijo: cada cuántos meses se paga
        if ($group === 'costo_fijo' && isset($fields['frecuencia'])) {
            $frequency = $this->plain($fields['frecuencia']);
            $fields['frecuencia'] = match (true) {
                str_contains($frequency, 'bimes') => 'bimestral',
                str_contains($frequency, 'trimes') => 'trimestral',
                str_contains($frequency, 'semes') => 'semestral',
                str_contains($frequency, 'anual') || str_contains($frequency, 'ano') => 'anual',
                default => 'mensual',
            };
        }
        // Pago de un puesto: por mes, por día o por hora
        if ($group === 'puesto' && isset($fields['frecuencia'])) {
            $frequency = $this->plain($fields['frecuencia']);
            $fields['frecuencia'] = str_contains($frequency, 'hora') ? 'hora' : (str_contains($frequency, 'dia') ? 'dia' : 'mensual');
        }
        if (isset($fields['igv'])) {
            $fields['igv'] = mb_strtolower($fields['igv']);
            if (!in_array($fields['igv'], ['incluido', 'aparte', 'no'], true)) {
                unset($fields['igv']);
            }
        }
        // Las opciones se escriben sin puntos y con guion bajo: "S.A.C." es SAC, "persona natural" es PERSONA_NATURAL
        if ($group === 'parametro' && isset($fields['texto'])) {
            $fields['texto'] = str_replace([' ', '-'], '_', str_replace('.', '', strtoupper(Str::ascii(trim($fields['texto'])))));
            // Nombres completos de las formas legales y de los regímenes
            foreach (self::ALIAS_TEXTO as $pattern => $option) {
                if (preg_match($pattern, $fields['texto'])) {
                    $fields['texto'] = $option;
                    break;
                }
            }
        }

        return array_filter($fields, fn ($value) => $value !== null);
    }

    private function product(int $conversationId, int $questionId, string $name, array &$stats, array &$touched): ?FinancialData
    {
        $products = FinancialData::where('conversation_id', $conversationId)->where('grupo', 'producto')->get();

        // Un solo producto: las ventas e insumos sin nombre claro son de ese producto
        if (trim($name) === '') {
            return $products->count() === 1 ? $products->first() : null;
        }

        $found = $this->findByConcept($products, $name);
        if ($found) {
            return $found;
        }

        $created = $this->create($conversationId, $questionId, 'producto', $name, [], $stats);
        $touched[] = $created->id;

        return $created;
    }

    // Fila existente del mismo dato: mismo grupo y concepto (y mismo producto y mes en las ventas)
    private function match(int $conversationId, string $group, string $concept, array $fields, array $touched = []): ?FinancialData
    {
        $query = FinancialData::where('conversation_id', $conversationId)->where('grupo', $group)
            ->when($touched && !in_array($group, ['venta', 'parametro'], true), fn ($q) => $q->whereNotIn('id', $touched));

        if (isset($fields['parent_id'])) {
            $query->where('parent_id', $fields['parent_id']);
        }
        if ($group === 'venta') {
            return $query->when(!isset($fields['parent_id']), fn ($q) => $q->whereNull('parent_id'))->where('periodo', $fields['periodo'])->first();
        }
        if ($group === 'parametro') {
            return $query->where('concepto', $concept)
                ->when(isset($fields['periodo']), fn ($q) => $q->where('periodo', $fields['periodo']), fn ($q) => $q->whereNull('periodo'))
                ->first();
        }
        // Un activo que se compra después ("un tercer sillón en el año 3") o un puesto que se contrata después
        // ("otro barbero desde el año 4") es otra fila que el del inicio
        if ($group === 'activo' || $group === 'puesto' || $group === 'prestamo') {
            $year = (int) ($fields['periodo'] ?? 1) ?: 1;

            $candidates = $query->get()->filter(fn ($row) => ((int) ($row->periodo ?? 1) ?: 1) === $year);

            return $this->findByConcept($candidates, $concept, $fields['valor'] ?? null)
                ?? ($group === 'prestamo' ? $this->findByValue($candidates, $fields['valor'] ?? null) : null);
        }
        // Los aportes se nombran de muchas formas ("Titular", "Socio 1", "Yo"): si ninguno coincide por nombre, es el de la misma cifra
        if ($group === 'aporte') {
            $candidates = $query->get();

            $key = $this->normalize($concept);

            return $candidates->first(fn ($row) => $this->normalize($row->concepto) === $key)
                ?? $this->findByValue($candidates, $fields['valor'] ?? null)
                ?? $this->findByConcept($candidates, $concept, $fields['valor'] ?? null);
        }

        return $this->findByConcept($query->get(), $concept, $fields['valor'] ?? null);
    }

    // Grupos de costo entre los que una misma cifra puede quedar registrada dos veces
    private const GRUPOS_COSTO = ['insumo', 'costo_variable', 'costo_fijo'];

    /**
     * ¿Otra pregunta ya registró este costo (mismo monto, nombre que contiene al otro) en otro grupo de costo?
     * Solo se compara con filas de otras preguntas: en la misma respuesta, dos filas iguales son dos costos.
     */
    public function alreadyCosted(int $conversationId, int $questionId, string $group, string $concept, array $fields): bool
    {
        $value = $fields['valor'] ?? null;
        if (!in_array($group, self::GRUPOS_COSTO, true) || $value === null || !is_numeric($value) || (float) $value <= 0) {
            return false;
        }

        $key = $this->normalize($concept);
        $rows = FinancialData::where('conversation_id', $conversationId)
            ->whereIn('grupo', self::GRUPOS_COSTO)
            ->where('grupo', '!=', $group)
            ->where(fn ($q) => $q->where('question_id', '!=', $questionId)->orWhereNull('question_id'))
            ->get();

        return $rows->contains(function ($row) use ($key, $value) {
            $other = $this->normalize((string) $row->concepto);

            return $row->valor !== null && abs((float) $row->valor - (float) $value) < 0.005
                && mb_strlen($key) >= 4 && mb_strlen($other) >= 4
                && (str_contains($other, $key) || str_contains($key, $other));
        });
    }

    // Única fila con esa cifra (si hay varias, no se adivina)
    private function findByValue(Collection $rows, mixed $value): ?FinancialData
    {
        if ($value === null || !is_numeric($value)) {
            return null;
        }
        $same = $rows->filter(fn ($row) => $row->valor !== null && abs((float) $row->valor - (float) $value) < 0.005);

        return $same->count() === 1 ? $same->first() : null;
    }

    // Mismo concepto aunque cambien tildes, mayúsculas o un detalle ("Licuadora" = "Licuadora industrial")
    // Si varias se parecen por nombre ("Socio" y "Socio 2"), se prefiere la de la misma cifra
    private function findByConcept(Collection $rows, string $concept, mixed $value = null): ?FinancialData
    {
        $key = $this->normalize($concept);
        $exact = $rows->first(fn ($row) => $this->normalize($row->concepto) === $key);
        if ($exact) {
            return $exact;
        }
        $similar = $rows->filter(function ($row) use ($key) {
            $other = $this->normalize($row->concepto);

            return mb_strlen($key) >= 4 && mb_strlen($other) >= 4 && (str_contains($other, $key) || str_contains($key, $other));
        });

        return $this->findByValue($similar, $value) ?? $similar->first();
    }

    private function normalize(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', Str::lower(Str::ascii($text))));
    }

    private function create(int $conversationId, int $questionId, string $group, string $concept, array $fields, array &$stats): FinancialData
    {
        $stats['creadas']++;

        return FinancialData::create([
            ...$fields,
            'conversation_id' => $conversationId,
            'grupo' => $group,
            // Los parámetros usan su clave; los demás conceptos, con mayúscula inicial ("titular" → "Titular")
            'concepto' => mb_substr($group === 'parametro' ? $concept : Str::ucfirst($concept), 0, 150),
            'question_id' => $questionId,
            'estado' => FinancialData::PROPUESTO,
        ]);
    }

    private function update(FinancialData $row, int $questionId, array $fields, array &$stats): FinancialData
    {
        unset($fields['parent_id']);

        if ($row->estado === FinancialData::PROPUESTO) {
            // Aún no lo revisó el estudiante: se completa o actualiza con lo que dice su respuesta
            $row->fill($fields);
            $row->question_id ??= $questionId;
            if ($row->isDirty()) {
                $row->save();
                $stats['actualizadas']++;
            }

            return $row;
        }

        // Confirmado: la respuesta es la fuente. Si una cifra cambió, se actualiza y vuelve a revisarse al confirmar
        $row->fill($fields);
        $row->valor_propuesto = null;

        if ($row->isDirty()) {
            $changed = collect(array_keys($row->getDirty()))->contains(fn ($field) => $field !== 'valor_propuesto');
            if ($changed) {
                $row->estado = FinancialData::PROPUESTO;
                $stats['cambios']++;
            }
            $row->save();
            $stats['actualizadas']++;
        }

        return $row;
    }

    private function removeMissing(int $conversationId, int $questionId, array $groups, array $params, array $touched): int
    {
        return FinancialData::where('conversation_id', $conversationId)
            ->where('question_id', $questionId)
            ->whereIn('grupo', $groups)
            ->whereNotIn('id', $touched ?: [0])
            ->where(fn ($q) => $q->where('grupo', '!=', 'parametro')->orWhereIn('concepto', $params ?: ['']))
            ->delete();
    }

    private function products(int $conversationId): array
    {
        return FinancialData::where('conversation_id', $conversationId)->where('grupo', 'producto')->pluck('concepto')->all();
    }

    // Conceptos que otras preguntas ya registraron en los grupos de esta, para que la IA use el mismo nombre
    // ("Celular" en 7.2 y "Teléfono móvil" en 5.5 quedaban en dos filas)
    /**
     * Texto del que se extraen las cifras: el último mensaje del estudiante en esa pregunta (con lo leído de sus
     * adjuntos), no la respuesta redactada. La redacción puede cambiar el sentido de una cifra ("tapa: 0.50" se volvió
     * "0.50 unidades de tapa") o agregar cifras del cálculo, que al extraerse volverían a entrar como datos.
     * Sin mensaje del estudiante (respuesta calculada o automática), la respuesta guardada.
     */
    public function sourceText(int $conversationId, int $questionId, string $saved): string
    {
        $message = trim((string) DB::table('conversation_messages')
            ->where('conversation_id', $conversationId)
            ->where('question_id', $questionId)
            ->where('role', 'user')
            ->orderByDesc('id')
            ->value('message_text'));

        $label = \App\Services\ConversationService::LABEL_RESPUESTA;
        if (str_starts_with($message, $label)) {
            $message = trim(mb_substr($message, mb_strlen($label)));
        }

        return $message === '' || $message === '[El tesista no proporcionó información]' ? $saved : $message;
    }

    private function registered(int $conversationId, int $questionId, array $groups): array
    {
        [$plain] = $this->allowed($groups);
        $plain = array_values(array_diff($plain, ['parametro', 'producto', 'venta']));

        return FinancialData::where('conversation_id', $conversationId)
            ->whereIn('grupo', $plain ?: [''])
            ->where(fn ($q) => $q->whereNull('question_id')->orWhere('question_id', '!=', $questionId))
            ->orderBy('id')
            ->get(['grupo', 'concepto'])
            ->groupBy('grupo')
            ->map(fn ($rows) => $rows->pluck('concepto')->unique()->values()->all())
            ->all();
    }

    // ======================================================================

    private function prompt(string $question, string $answer, array $groups, array $products, array $registered = []): string
    {
        $descriptions = [
            'producto' => '{"grupo": "producto", "concepto": nombre del producto o servicio, "valor": precio de venta por unidad, "unidad": "vaso", "kg", "servicio"…}',
            'venta' => '{"grupo": "venta", "producto": nombre del producto, "periodo": mes de operación del 1 al 12, "cantidad": unidades vendidas ese mes}. Una fila por mes. Si la respuesta da temporadas (por ejemplo, 9 meses con 1 560 y 3 meses con 780), reparte los 12 meses en el orden en que la respuesta las menciona. Si da solo un total anual, no lo repartas. "producto" solo si la respuesta da las ventas de ese producto; si da las ventas de todo el negocio y hay más de un producto registrado, omite "producto" (el sistema las reparte).',
            'reparto' => '{"grupo": "reparto", "producto": nombre de un producto ya registrado, "valor": porcentaje de las ventas totales (en unidades) que corresponde a ese producto}. Solo si la respuesta lo dice; por ejemplo, "las empresas son el 40 % de las ventas" es reparto del producto para empresas con valor 40. Una fila por producto mencionado.',
            'insumo' => '{"grupo": "insumo", "producto": nombre del producto, "concepto": insumo, "cantidad": cantidad por unidad de producto, "unidad": "kg", "ml"…, "valor": precio de compra por unidad del insumo (solo si se indica)}. Materiales que se consumen y pagos por cada unidad o servicio: el tiempo de preparación y el sueldo de un trabajador no son insumos (no los registres), pero un pago a una persona externa por cada servicio (limpieza, delivery, un ayudante por evento) sí es un costo de cada unidad: regístralo como insumo con "cantidad" 1 y su monto en "valor". Si ese costo no ocurre en todas las unidades, "cantidad" es la parte en que ocurre: "en la mitad de los alquileres" o "una de cada dos veces" es 0.5, "la cuarta parte" 0.25. Si solo se da el costo del insumo por unidad de producto ("shampoo S/ 0.50 por corte"), "cantidad": 1 y "valor": ese costo. Si un producto usa "los mismos insumos" que otro, registra también esos insumos para él. En una lista de insumos por unidad, "concepto: cifra" ("tapa: 0.50") es lo que cuesta ese insumo por unidad de producto: "cantidad": 1 y "valor": la cifra, aunque no diga S/. El costo total de los insumos ("en total 2.50 por bidón", "los mismos que puse: unos 2.50") no es otro insumo cuando sus insumos están en esta respuesta o en CONCEPTOS YA REGISTRADOS: no lo registres; regístralo como un insumo ("Insumos", "cantidad": 1) solo si es el único dato de costo.',
            'costo_variable' => '{"grupo": "costo_variable", "producto": nombre del producto, "concepto": costo que aumenta con cada unidad producida (insumos, envases), "valor": monto mensual, "cantidad": unidades del mes a las que corresponde ese monto (si se indica)}',
            'costo_fijo' => '{"grupo": "costo_fijo", "concepto": costo, "valor": monto, "frecuencia": "mensual", "bimestral", "trimestral", "semestral" o "anual" (cada cuánto se paga: "cada tres meses" es "trimestral"; no conviertas el monto), "subgrupo": "operativo", "administrativo" o "ventas"}. Los servicios básicos (luz, agua, internet, teléfono) y el mantenimiento son costos fijos, salvo que la respuesta diga que aumentan con cada unidad producida. La publicidad mensual es un costo fijo de ventas.',
            'puesto' => '{"grupo": "puesto", "concepto": nombre del puesto, "valor": pago (por mes, por día o por hora, como lo dice la respuesta), "frecuencia": "mensual", "dia" o "hora" (según cómo se paga), "horas_dia": horas de trabajo al día (si se indican), "dias_mes": días de trabajo al mes (si se indican; "de lunes a sábado" no es un número, omítelo), "cantidad": número de trabajadores en ese puesto, "periodo": año desde el que se contrata si no es desde el inicio (por ejemplo, 4 si dice "en el cuarto año contrataré otro barbero"; omítelo si trabaja desde el inicio)}. No conviertas el pago a mensual. Un trabajador que se suma después es otra fila, con su "periodo". No es un puesto: el titular o un socio que la respuesta dice que no cobrará sueldo, ni quien cobra por cada servicio, pedido o venta (por ejemplo, "a la señora de limpieza se le paga S/ 60 por cada alquiler": eso es un costo del producto, no un puesto).',
            'inventario' => '{"grupo": "inventario", "concepto": mercadería o stock que se compra antes de empezar a vender, "valor": monto}. Solo si la respuesta da el monto del stock inicial; el stock mínimo en unidades no es un monto.',
            'activo' => '{"grupo": "activo", "concepto": equipo, mueble, acondicionamiento o intangible, "valor": costo unitario, "cantidad": unidades, "vida_util_anios": años de vida útil (solo si se indican), "periodo": año en que se comprará si no es al inicio (por ejemplo, 3 si dice "en el tercer año compraré otra licuadora"; omítelo si se compra antes de empezar), "texto": "aporte" solo si un socio ya tiene el bien y lo entrega al negocio (no se compra)}. Un inmueble propio que se aporta (una casa, un local, un terreno) es una sola fila con "texto": "aporte", y las instalaciones que ya tiene (piscina, baños, parrillas, cochera) van dentro de esa fila, no aparte; su "valor", solo si la respuesta lo da. Un activo se nombra por lo que es, nunca con el nombre de un producto que se vende: los bidones o envases retornables que se compran son un activo ("Bidones retornables de 20 litros"), en una sola fila aunque se usen para varios productos.',
            'preoperativo' => '{"grupo": "preoperativo", "concepto": gasto antes de empezar a vender (constitución, licencias, acondicionamiento menor, capacitación, lanzamiento o publicidad de una sola vez), "valor": monto}. La garantía del local no es un gasto preoperativo.',
            'garantia' => '{"grupo": "garantia", "concepto": "Garantía del local" u otra garantía que se devuelve al terminar el contrato, "valor": monto}',
            'aporte' => '{"grupo": "aporte", "concepto": socio o titular, "valor": monto en dinero (los bienes que entrega un socio no van aquí: van como activo con "texto": "aporte")}',
            'prestamo' => '{"grupo": "prestamo", "concepto": entidad o persona que presta, "valor": monto, "tasa": TEA en porcentaje (30 para 30 %; 0 si dice que no cobra intereses), "plazo_meses": plazo en meses (solo si se indica; si lo da en años, multiplica por 12: "a tres años" es 36), "gracia_meses": meses de gracia (0 si no tiene), "periodo": año en que se pedirá si no es al inicio (por ejemplo, 3 si dice "en el tercer año pediré un préstamo para ampliar"; omítelo si es antes de empezar). Un leasing se registra como préstamo, y el bien, como activo del mismo año}',
            'promocion' => '{"grupo": "promocion", "concepto": la promoción (descuento, 2x1, tarjeta de cliente frecuente), "valor": porcentaje de descuento sobre el precio (solo si la respuesta da un porcentaje), "periodo": N si la promoción regala 1 unidad cada N pagadas ("1 gratis cada 10 compras" es 10; "2x1" es 1; "3x2" es 2), "cantidad": porcentaje de las ventas que reciben esa promoción (omítelo si se aplica a todas)}. Usa "valor" o "periodo", no ambos. Solo promociones que bajan el precio cobrado; la publicidad es un costo fijo.',
            'comision' => '{"grupo": "comision", "concepto": comisión que se cobra sobre cada venta (POS o tarjeta, aplicativo de delivery, comisión del vendedor), "valor": porcentaje de la venta (4 para 4 %), "cantidad": porcentaje de las ventas que pagan esa comisión (por ejemplo, 40 si el 40 % se paga con tarjeta; omítelo si se aplica a todas)}. Solo comisiones en porcentaje; un monto fijo al mes es un costo fijo.',
        ];
        $igv = ' Agrega "igv" solo si la respuesta lo dice: "incluido" si el monto incluye el IGV (con factura, IGV incluido), "aparte" si el IGV se paga además del monto (más IGV, + IGV, sin incluir IGV), "no" si no lleva IGV (sin IGV, boleta de persona natural, recibo por honorarios, alquiler a una persona natural). Si no lo dice, no lo agregues.';
        foreach (['insumo', 'costo_variable', 'costo_fijo', 'activo', 'preoperativo'] as $withIgv) {
            $descriptions[$withIgv] .= $igv;
        }
        $descriptions['factor'] = '{"grupo": "factor", "concepto": el factor tal como lo nombra la respuesta, "subgrupo": "fortaleza", "debilidad", "oportunidad" o "amenaza", "valor": peso del factor (0.20), "cantidad": calificación de 1 a 4}. Una fila por factor. Registra solo lo que la respuesta dice: si da los pesos y no las calificaciones, omite "cantidad"; si da las calificaciones y no los pesos, omite "valor". Si el factor ya está registrado, usa exactamente ese nombre.';
        $parameters = [
            'precio_incluye_igv' => '1 si el precio indicado incluye el IGV; 0 si no lo incluye. Solo si la respuesta lo dice.',
            'ventas_afectas_igv' => '0 si las ventas NO están afectas al IGV (zona exonerada como la Amazonía, Nuevo RUS o producto exonerado); 1 si están afectas. Solo si la respuesta lo dice.',
            'regimen_tributario' => 'en "texto": NRUS (Nuevo RUS), RER (Régimen Especial de Renta), MYPE (Régimen MYPE Tributario), GENERAL (Régimen General) o SIN_RUC (si dice que el negocio no tendrá RUC o no pagará impuestos).',
            'regimen_laboral' => 'en "texto": MICRO (en planilla como microempresa, o si dice planilla, EsSalud o seguro sin indicar el régimen), MICRO_SIS (microempresa con los trabajadores en el SIS), PEQUENA (pequeña empresa), GENERAL (régimen laboral general: dos gratificaciones y CTS completa) o SIN_PLANILLA (si dice que se paga solo el monto acordado, sin planilla ni seguro). Solo si la respuesta lo dice.',
            'horizonte_anios' => 'años de la evaluación.',
            'capacidad_ampliada' => 'capacidad máxima mensual total desde un año posterior, si se amplía (más personal, equipos u horas): una fila por ampliación con "periodo" = año desde el que rige (4 si dice "desde el año 4 podremos atender 1 000 al mes"). Solo si la respuesta da la nueva capacidad.',
            'ventas_almacenables' => '1 si lo que se vende se produce y se puede guardar para venderlo después (muebles, ropa, artesanías, conservas); 0 si es un servicio o un producto perecible (comida, bebidas, pan). Solo si la respuesta deja claro qué se vende.',
            'crecimiento_ventas' => 'crecimiento anual de las ventas en porcentaje. Si cambia por año, una fila por año con "periodo" = año (2, 3…).',
            'merma' => 'porcentaje de los insumos que se pierde o desperdicia (merma). Solo si la respuesta lo dice.',
            'ventas_credito' => 'porcentaje de las ventas que se cobran después (al crédito). Solo si la respuesta lo dice; 0 si dice que todo es al contado. Si solo compra al crédito un tipo de cliente que es uno de los productos del plan ("las empresas pagan a 30 días" y hay un producto para empresas), pon en "texto" el nombre de ese producto y en "valor" el porcentaje de LAS VENTAS DE ESE PRODUCTO que se cobra después (100 si todas), aunque la respuesta diga qué parte del total representan esos clientes.',
            'detraccion_tasa' => 'porcentaje de detracción del IGV que el cliente deposita (por ejemplo, 12 en muchos servicios a empresas). Solo si la respuesta menciona detracciones.',
            'ventas_detraccion' => 'porcentaje de las ventas sujetas a detracción (por ejemplo, las facturas a empresas mayores de S/ 700). Solo si la respuesta lo dice.',
            'ventas_dolares' => 'porcentaje de las ventas que se cobran en dólares (por ejemplo, exportaciones). Solo si la respuesta lo dice.',
            'compras_dolares' => 'porcentaje de los insumos que se compran en dólares (por ejemplo, importados). Solo si la respuesta lo dice.',
            'ventas_exportacion' => 'porcentaje de las ventas que se exportan (venta al exterior). Solo si la respuesta lo dice.',
            'participacion_trabajadores' => 'porcentaje de participación de los trabajadores en las utilidades (10 industria, pesca y telecomunicaciones; 8 comercio, restaurantes y minería; 5 otras). Solo si la respuesta lo dice.',
            'reparto_utilidades' => 'porcentaje de la utilidad que se repartirá cada año a los socios como dividendos. Solo si la respuesta lo dice.',
            'tipo_empresa' => 'en "texto": forma legal: PERSONA_NATURAL, EIRL, SRL, SAC o SA.',
            'actividad' => 'en "texto": actividad del negocio para la participación de los trabajadores: INDUSTRIA, PESCA, TELECOMUNICACIONES, COMERCIO, RESTAURANTE, MINERIA u OTRA.',
            'variacion_tipo_cambio' => 'variación anual esperada del tipo de cambio en porcentaje (positivo si sube el dólar). Solo si la respuesta lo dice.',
            'compras_credito' => 'porcentaje de las compras de insumos que el proveedor da al crédito. Solo si la respuesta lo dice; 0 si todo se paga al contado.',
            'dias_pago' => 'días de plazo que da el proveedor para pagar (30 si dice "a 30 días").',
            'dias_cobro' => 'días que se tarda en cobrar las ventas al crédito (30 si dice "a 30 días").',
            'aumento_precio' => 'aumento anual del precio de venta en porcentaje (desde el año 2). Si cambia por año, una fila por año con "periodo" = año (2, 3…). Solo si la respuesta dice que el precio subirá.',
            'inflacion_costos' => 'aumento anual de los costos (inflación) en porcentaje.',
            'meses_capital_trabajo' => 'meses de gastos que cubrirá el capital de trabajo.',
            'tipo_tasa' => 'en "texto": WACC o COK.',
            'costo_capital_propio' => 'costo del capital propio (rentabilidad que exige el socio) en porcentaje. Si lo calcula con el CAPM, registra los datos del CAPM y no este.',
            'capm_tasa_libre' => 'CAPM: tasa libre de riesgo en porcentaje (por ejemplo, bonos del Tesoro de EE. UU.).',
            'capm_beta' => 'CAPM: beta desapalancada del sector (número, por ejemplo 0.85).',
            'capm_prima_mercado' => 'CAPM: prima de riesgo del mercado en porcentaje.',
            'capm_riesgo_pais' => 'CAPM: riesgo país del Perú en porcentaje.',
            'escenario_pesimista_ventas' => 'en el escenario pesimista, cuánto cambian las ventas (unidades) respecto de lo previsto, en porcentaje con signo: -20 si bajan 20 %. Solo si la respuesta lo dice.',
            'escenario_pesimista_costos' => 'en el escenario pesimista, cuánto cambia el costo variable por unidad (insumos, materia prima), en porcentaje con signo: 10 si sube 10 %. Solo si la respuesta lo dice.',
            'escenario_optimista_ventas' => 'en el escenario optimista, cuánto cambian las ventas (unidades) respecto de lo previsto, en porcentaje con signo: 15 si suben 15 %. Solo si la respuesta lo dice.',
            'escenario_optimista_costos' => 'en el escenario optimista, cuánto cambia el costo variable por unidad, en porcentaje con signo: -5 si baja 5 %. Solo si la respuesta lo dice.',
            'poblacion' => 'número de personas, hogares o empresas que forman la población de estudio.',
            'nivel_confianza' => 'nivel de confianza en porcentaje (95 para 95 %).',
            'margen_error' => 'margen de error en porcentaje (5 para 5 %).',
            'proporcion' => 'proporción esperada (p) en porcentaje (50 para 50 %). Solo si la respuesta la da.',
            'mercado_potencial' => 'número de personas, hogares o empresas del mercado potencial (una sola cifra).',
            'pct_disponible' => 'porcentaje del mercado potencial que forma el mercado disponible (72 para 72 %).',
            'pct_efectivo' => 'porcentaje del mercado disponible que forma el mercado efectivo.',
            'pct_objetivo' => 'porcentaje del mercado efectivo que el negocio atenderá (mercado objetivo).',
            'consumo_por_cliente' => '"valor": unidades que compra cada cliente cada vez, por la frecuencia; "frecuencia": diaria, semanal, quincenal, mensual, bimestral, trimestral, semestral o anual. Por ejemplo, "compra 2 vasos por semana" es valor 2 y frecuencia semanal; "compra tres veces al año" es valor 3 y frecuencia anual. No conviertas la frecuencia.',
            'clientes_por_compra' => 'cuántos clientes del mercado (en la misma unidad de la población: hogares, personas o empresas) reúne una sola compra, cuando la respuesta lo dice; por ejemplo, "cada alquiler lo hacen unas 4 familias juntas" es 4. Solo si la respuesta da la cifra; el número de personas del grupo no es este dato si la población está en hogares.',
            'crecimiento_demanda' => 'crecimiento anual del mercado o de la demanda en porcentaje.',
            'participacion' => 'participación del mercado efectivo que el negocio espera captar, en porcentaje. Si cambia por año, una fila por año con "periodo" = año (1, 2, 3…).',
            'capacidad' => '"valor": cantidad máxima que el negocio puede producir o atender; "frecuencia": diaria, semanal, mensual o anual, según el periodo de esa cantidad. Si la respuesta da la capacidad por día y también por mes, registra la mensual. No calcules.',
            'dias_atencion_mes' => 'días que el negocio atiende o produce al mes.',
        ];

        [$plain, $params] = $this->allowed($groups);
        if (array_intersect(['producto', 'venta'], $plain) && !in_array('reparto', $plain, true)) {
            $plain[] = 'reparto';
        }
        $lines = [];
        foreach ($plain as $group) {
            if ($group === 'parametro') {
                foreach ($params as $param) {
                    $lines[] = "- Parámetro {$param}: {\"grupo\": \"parametro\", \"concepto\": \"{$param}\", \"valor\" o \"texto\"}: " . ($parameters[$param] ?? '');
                }
            } elseif (isset($descriptions[$group])) {
                $lines[] = '- ' . $descriptions[$group];
            }
        }
        $groupsText = implode("\n", $lines);
        $productsText = $products ? implode(', ', $products) : '(ninguno todavía)';
        $registeredText = '';
        foreach ($registered as $group => $concepts) {
            $registeredText .= "\n- {$group}: " . implode(', ', $concepts);
        }
        $registeredText = $registeredText === '' ? '' : "\n\nCONCEPTOS YA REGISTRADOS EN OTRAS PREGUNTAS (si la respuesta habla del mismo bien, gasto o persona, usa exactamente ese nombre aunque la respuesta lo diga de otra forma; por ejemplo, \"Teléfono móvil\" y \"celular para cobrar\" son el mismo activo):{$registeredText}";

        return <<<PROMPT
Extrae las cifras financieras que el estudiante dio en su respuesta, para el cálculo financiero de su plan de negocio.

PREGUNTA: {$question}

RESPUESTA DEL ESTUDIANTE:
{$answer}

PRODUCTOS YA REGISTRADOS (usa el mismo nombre si la respuesta se refiere a uno de ellos): {$productsText}{$registeredText}

QUÉ EXTRAER (solo estos tipos de dato):
{$groupsText}

REGLAS:
- Registra solo lo que la respuesta dice de forma explícita. No calcules, no estimes y no completes lo que falta: si un dato no está, omite ese campo.
- Usa números sin símbolos ni separadores de miles (1560, no "1 560" ni "S/ 1,560").
- Los porcentajes van como porcentaje: 30 para 30 %.
- Un concepto por fila, con un nombre formal y breve, adecuado para una tabla de tesis ("luz" → "Energía eléctrica", "Licuadora industrial"). No cambies lo que es ni lo vuelvas genérico: conserva los datos que lo identifican ("Constitución de la EIRL", no "Constitución de la empresa"; "Titular", no "Socio o titular").
- Si el concepto ya está en CONCEPTOS YA REGISTRADOS EN OTRAS PREGUNTAS, usa exactamente ese nombre, aunque tengas otro más formal.
- Cada fila lleva "cita": el fragmento de la respuesta, copiado tal cual (sin cambiar, resumir ni completar palabras), donde están el concepto y sus cifras; por ejemplo "luz S/ 120". Si sus cifras están en dos lugares, "cita" es una lista con los dos fragmentos. Los parámetros de sí o no también llevan su cita ("exoneradas del IGV").
- Las cifras escritas en palabras ("tres años", "veinte soles", "45 mil") se registran como número.
- Los PRODUCTOS YA REGISTRADOS solo se usan en ventas, insumos, costos variables y reparto; nunca como nombre de un activo.
- Si la respuesta no tiene ninguna cifra de estos tipos, devuelve "filas" vacío.

RESPONDE SOLO CON ESTE JSON:
{"filas": [ ... ]}
PROMPT;
    }
}
