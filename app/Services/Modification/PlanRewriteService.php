<?php

namespace App\Services\Modification;

use App\Services\CalculationService;
use App\Services\OpenAIService;
use App\Services\Prompts\PlanPrompts;
use Illuminate\Support\Facades\Log;

class PlanRewriteService
{
    private const POR_LLAMADA = 5;

    // Fin de oración: punto, signo o puntos suspensivos, espacio y una oración que empieza ("S/ 3.50" y "a. m." no cortan)
    private const CORTE = '/((?<=[.!?…])\s+(?=[\p{Lu}¿¡"«(\d]))/u';

    // Citas APA: "(Pérez, 2023)", "(INEI, 2022, p. 4)", "Pérez (2023)"
    private const CITA = '/\([^()]*?\b(?:19|20)\d{2}[a-z]?\b[^()]*\)/u';

    private const NOMBRES_DE_CAMPO = [
        'valor' => 'valor', 'cantidad' => 'cantidad', 'texto' => 'opción', 'tasa' => 'tasa (%)',
        'plazo_meses' => 'plazo (meses)', 'gracia_meses' => 'gracia (meses)', 'vida_util_anios' => 'vida útil (años)',
        'periodo' => 'periodo', 'frecuencia' => 'frecuencia', 'unidad' => 'unidad', 'subgrupo' => 'tipo', 'concepto' => 'nombre',
    ];

    private const VALOR_POR_GRUPO = [
        'producto' => 'precio', 'costo_fijo' => 'monto', 'costo_variable' => 'monto', 'preoperativo' => 'monto',
        'garantia' => 'monto', 'aporte' => 'monto', 'prestamo' => 'monto', 'activo' => 'costo', 'puesto' => 'remuneración mensual',
        'insumo' => 'precio de compra', 'factor' => 'peso',
    ];

    public function __construct(
        private OpenAIService $openAI,
        private CalculationService $calculator,
        private PlanChangeService $changes,
    ) {
    }

    /**
     * Revisa y corrige los textos.
     *
     * @param array $answers respuestas de PlanChangeService::answers() (sin la modificada ni las calculadas)
     * @param array $hints   [question_id => valores anteriores que menciona] (impacto del paso 1)
     * @return array<int, array{question_id: int, antes: string, despues: string, estado: string, oraciones: array, problemas: string[]}>
     */
    public function rewrite(array $changes, array $answers, array $hints, PlanPrompts $plan): array
    {
        $summary = $this->summary($changes);
        $byId = [];
        foreach ($answers as $answer) {
            $byId[(int) $answer['question_id']] = $answer + ['partes' => $this->split((string) $answer['text'])];
        }

        [$marked, $notices] = $this->mark($summary, $byId, $hints, $plan);

        $prompts = [];
        foreach ($marked as $id => $numbers) {
            $prompts[$id] = $this->correctionPrompt($summary, $byId[$id], $numbers);
            $plan->log('modificacion_corregir', $prompts[$id], ['question_id' => $id]);
        }
        $responses = $this->openAI->jsonMany($prompts, $this->options());

        $search = $this->changes->oldValues($changes);
        $results = [];

        foreach ($marked as $id => $numbers) {
            $answer = $byId[$id];
            $sentences = $this->numbered($answer['partes']);
            $origins = $summary['ahora'] . "\n" . $answer['text'] . "\n" . $answer['question'];

            // Oraciones que para corregirse exigían cambiar una decisión del estudiante: pasan a aviso, no se tocan
            $response = $responses[$id] ?? null;
            foreach ((array) ($response['avisos'] ?? []) as $item) {
                $n = (int) ($item['n'] ?? 0);
                if (in_array($n, $numbers, true)) {
                    if (!$this->isNoOpNotice((string) ($item['motivo'] ?? ''))) {
                        $notices[$id][] = ['n' => [$n], 'motivo' => trim((string) ($item['motivo'] ?? ''))];
                    }
                    $numbers = array_values(array_diff($numbers, [$n]));
                }
            }

            [$accepted, $problems] = $this->check($response, $numbers, $sentences, $origins, $search, $summary['ahora']);

            // Una vez más, diciendo qué falló, solo para las oraciones que no pasaron
            $pending = array_values(array_filter($numbers, fn ($n) => $this->failed($n, $problems)));
            if ($pending) {
                $retry = $this->openAI->json(
                    $this->correctionPrompt($summary, $answer, $pending)
                        . "\n\nTU RESPUESTA ANTERIOR TUVO ESTOS PROBLEMAS. Corrígelos:\n- " . implode("\n- ", $problems),
                    $this->options()
                );
                [$retried, $problems] = $this->check($retry, $pending, $sentences, $origins, $search, $summary['ahora']);
                $accepted += $retried;
            }

            // Una oración que volvió igual no es un cambio (la IA la marcó, pero seguía siendo cierta)
            $accepted = array_filter($accepted, fn ($new, $n) => trim($new) !== trim($sentences[$n]), ARRAY_FILTER_USE_BOTH);

            // Una cifra que también es un dato que no cambió no se corrige sola: el estudiante decide a cuál se refiere
            foreach ($accepted as $n => $new) {
                $ambiguous = $this->ambiguousLost($sentences[$n], $new, $changes['coinciden'] ?? []);
                if ($ambiguous) {
                    unset($accepted[$n]);
                    $notices[$id][] = ['n' => [$n], 'motivo' => "Esta oración escribe {$this->value($ambiguous['valor'])}, que también es el dato «{$this->humanize($ambiguous['dato'])}» y no lo cambiaste. Si ese dato también cambió, actualízalo con «Modificar respuesta»."];
                }
            }
            $numbers = array_values(array_filter($numbers, fn ($n) => isset($accepted[$n]) || $this->failed($n, $problems)));
            if (!$numbers) {
                continue;
            }

            $results[$id] = [
                'question_id' => $id,
                'antes' => $answer['text'],
                'despues' => $this->join($answer['partes'], $accepted),
                'estado' => $problems ? 'revisar' : 'actualizada',
                'oraciones' => array_map(fn ($n) => ['antes' => $sentences[$n], 'despues' => $accepted[$n] ?? null], $numbers),
                'problemas' => $problems,
            ];

            if ($problems) {
                Log::info('MODIFICACIÓN: corrección que no pasó la verificación', ['question_id' => $id, 'problemas' => $problems]);
            }
        }

        // Avisos: decisiones o datos del estudiante que podrían ya no ser coherentes. No se reescriben: decide el estudiante
        foreach ($notices as $id => $items) {
            if (isset($results[$id])) {
                $results[$id]['avisos'] = $items;
                continue;
            }
            $sentences = $this->numbered($byId[$id]['partes']);
            $results[$id] = [
                'question_id' => $id,
                'antes' => $byId[$id]['text'],
                'despues' => $byId[$id]['text'],
                'estado' => 'aviso',
                'oraciones' => [],
                'problemas' => [],
                'avisos' => $items,
            ];
        }
        foreach ($results as &$result) {
            $result['avisos'] = array_map(
                fn ($item) => [
                    'oraciones' => array_map(fn ($n) => $this->numbered($byId[$result['question_id']]['partes'])[$n], $item['n']),
                    'motivo' => $item['motivo'],
                ],
                $result['avisos'] ?? []
            );
        }
        unset($result);

        return $results;
    }

    // ======================================================================
    // RESUMEN DEL CAMBIO (lo que reciben los dos prompts)
    // ======================================================================

    /** @return array{texto: string, ahora: string} */
    public function summary(array $changes): array
    {
        $data = array_map(fn ($c) => '- ' . $this->describe($c), $changes['datos']);
        $now = array_map(fn ($c) => $c['tipo'] === 'quitado' ? '' : '- ' . $this->describe($c, true), $changes['datos']);

        $before = [];
        $after = [];
        foreach ($changes['resultados'] as $c) {
            $name = str_replace('_', ' ', $c['resultado']);
            $before[] = "[{$name}]\n" . ($c['antes'] ?? '(no se podía calcular)');
            $after[] = "[{$name}]\n" . ($c['despues'] ?? '(ya no se puede calcular)');
        }

        // La respuesta modificada: también cubre los cambios que no son cifras del cálculo (nombre, ciudad, estrategia)
        $answer = $changes['respuesta'] ?? null;
        $text = $answer
            ? "RESPUESTA QUE MODIFICÓ EL ESTUDIANTE (pregunta: {$answer['pregunta']})\nANTES:\n{$answer['antes']}\n\nAHORA:\n{$answer['despues']}\n\n"
            : '';

        $text .= "DATOS QUE CAMBIÓ EL ESTUDIANTE:\n" . ($data ? implode("\n", $data) : '(ninguna cifra del cálculo financiero)');

        // Un dato que no cambió con el mismo valor que el anterior: esa cifra en un texto puede ser cualquiera de los dos
        $same = array_map(fn ($d) => "- {$this->humanize($d['dato'])}: {$this->value($d['valor'])}", $changes['coinciden'] ?? []);
        if ($same) {
            $text .= "\n\nDATOS QUE NO CAMBIARON Y TIENEN EL MISMO VALOR QUE UN DATO ANTERIOR (cuando una oración escribe esa cifra para referirse a uno de estos datos, se queda igual; si no está claro a cuál se refiere, va en \"avisos\"):\n" . implode("\n", $same);
        }
        if ($changes['resultados']) {
            $text .= "\n\nRESULTADOS ANTES DEL CAMBIO:\n" . implode("\n", $before)
                . "\n\nRESULTADOS AHORA (recalculados):\n" . implode("\n", $after);
        }

        // Lo vigente: la respuesta modificada, los datos nuevos, los resultados recalculados y los datos de igual valor que no cambiaron
        return ['texto' => $text, 'ahora' => ($answer['despues'] ?? '') . "\n" . implode("\n", array_filter($now)) . "\n" . implode("\n", $after) . "\n" . implode("\n", $same)];
    }

    private function describe(array $c, bool $onlyNew = false): string
    {
        if ($c['tipo'] !== 'cambiado') {
            $fields = $c['tipo'] === 'agregado' ? $c['despues'] : $c['antes'];
            $values = implode(', ', array_map(fn ($f, $v) => ($this->field($c['grupo'], $f)) . ' ' . $v, array_keys($fields), $fields));

            return ($c['tipo'] === 'agregado' ? 'Se agregó ' : 'Se quitó ') . "«{$c['dato']}» ({$values})";
        }

        $field = $this->field($c['grupo'], $c['campo']);

        return $onlyNew
            ? "{$c['dato']}, {$field}: {$this->value($c['despues'])}"
            : "{$c['dato']}, {$field}: antes {$this->value($c['antes'])}, ahora {$this->value($c['despues'])}";
    }

    private function field(string $group, string $field): string
    {
        return $field === 'valor' ? (self::VALOR_POR_GRUPO[$group] ?? 'valor') : (self::NOMBRES_DE_CAMPO[$field] ?? $field);
    }

    private function value(mixed $value): string
    {
        if ($value === null) {
            return '(vacío)';
        }
        if (is_float($value) || is_int($value)) {
            return rtrim(rtrim(number_format((float) $value, 4, '.', ' '), '0'), '.');
        }

        return (string) $value;
    }

    // ======================================================================
    // MARCAR
    // ======================================================================

    /** @return array{0: array<int, int[]>, 1: array<int, array>} oraciones a corregir y avisos [question_id => [['n', 'motivo']]] */
    private function mark(array $summary, array $answers, array $hints, PlanPrompts $plan): array
    {
        $prompts = [];
        foreach (array_chunk($answers, self::POR_LLAMADA, true) as $i => $batch) {
            $prompts[$i] = $this->markPrompt($summary, $batch, $hints);
            $plan->log('modificacion_marcar', $prompts[$i], ['respuestas' => array_keys($batch)]);
        }

        $marked = [];
        $notices = [];
        foreach ($this->openAI->jsonMany($prompts, $this->options()) as $response) {
            foreach (['marcadas', 'avisos'] as $kind) {
                foreach ((array) ($response[$kind] ?? []) as $item) {
                    $id = (int) ($item['respuesta'] ?? 0);
                    if (!isset($answers[$id])) {
                        continue;
                    }
                    $count = count($this->numbered($answers[$id]['partes']));
                    $numbers = array_filter(array_map('intval', (array) ($item['oraciones'] ?? [])), fn ($n) => $n >= 1 && $n <= $count);

                    if ($kind === 'marcadas' && $numbers) {
                        $marked[$id] = array_values(array_unique([...($marked[$id] ?? []), ...$numbers]));
                        sort($marked[$id]);
                    }
                    if ($kind === 'avisos' && $numbers && !$this->isNoOpNotice((string) ($item['motivo'] ?? ''))) {
                        $notices[$id][] = ['n' => array_values($numbers), 'motivo' => trim((string) ($item['motivo'] ?? ''))];
                    }
                }
            }
        }

        // Una oración que se corrige no es además un aviso
        foreach ($notices as $id => $items) {
            foreach ($items as $i => $item) {
                $items[$i]['n'] = array_values(array_diff($item['n'], $marked[$id] ?? []));
            }
            $notices[$id] = array_values(array_filter($items, fn ($item) => $item['n']));
        }

        return [$marked, array_filter($notices)];
    }

    private function markPrompt(array $summary, array $batch, array $hints): string
    {
        $blocks = [];
        foreach ($batch as $id => $answer) {
            $lines = ["=== RESPUESTA {$id} · Pregunta: {$answer['question']}"];
            foreach ($this->numbered($answer['partes']) as $n => $sentence) {
                $lines[] = "[{$n}] {$sentence}";
            }
            if (!empty($hints[$id])) {
                $lines[] = '(Escribe estos valores anteriores: ' . implode(', ', $hints[$id]) . ')';
            }
            $blocks[] = implode("\n", $lines);
        }
        $answersText = implode("\n\n", $blocks);

        return <<<PROMPT
Eres revisor de coherencia de un plan de negocio. El estudiante cambió un dato y el sistema recalculó los resultados. Revisa las RESPUESTAS ya redactadas y separa dos casos: oraciones que se deben CORREGIR y oraciones que el estudiante debe REVISAR.

{$summary['texto']}

RESPUESTAS (cada oración numerada):
{$answersText}

CORREGIR ("marcadas"): la oración se arregla usando solo los valores nuevos, sin tocar ninguna otra información. Márcala si:
- escribe un dato o un resultado anterior (el valor de antes del cambio, o una cifra de RESULTADOS ANTES que en RESULTADOS AHORA es distinta);
- afirma algo que dependía del dato y ya no es cierto, aunque no escriba la cifra: una conclusión, comparación o calificación (por ejemplo, "es el precio más bajo de la zona" o "la meta supera el punto de equilibrio" cuando ya no la supera);
- compara algo con un rango, un límite o el valor de otro (competencia, disposición de pago, capacidad, promedio del mercado) y esa comparación cambia con el valor nuevo. Haz la comparación con el valor nuevo: si antes el dato estaba dentro de un rango y ahora queda fuera (o al revés), si era mayor y ahora es menor, márcala.

REVISAR ("avisos"): la oración contiene una DECISIÓN o un DATO del estudiante que no cambió (cantidades, meses, plazos, resultados de la encuesta, precios de la competencia, estrategias) y que, con los resultados nuevos, podría ya no ser coherente. Esa oración NO se corrige: el estudiante decide. Ejemplo: "el capital de trabajo cubrirá un mes" cuando ahora la meta no cubre los costos.
Solo avisos con una contradicción concreta: algo de RESULTADOS AHORA que choca con la decisión (por ejemplo, la meta ya no cubre el punto de equilibrio, la caja queda negativa, la capacidad no alcanza, el precio queda fuera del rango de la encuesta). La contradicción tiene que deberse al cambio: debe involucrar un dato cambiado o un resultado que en RESULTADOS AHORA es distinto de RESULTADOS ANTES. Si ya existía antes del cambio (por ejemplo, dos cifras del estudiante que no cambiaron y no cuadran entre sí), no es aviso. Si los resultados siguen siendo favorables para esa decisión, no hay aviso; nunca avises "por precaución" ni con "revisa si…" sin una razón concreta. Como máximo un aviso por respuesta, con la oración clave (una o dos), y un motivo concreto.

Los datos del estudiante que no cambiaron (encuestas, competencia, cantidades, plazos) nunca van en "marcadas".

NO incluyas:
- oraciones que siguen siendo ciertas con el cambio;
- cifras que no cambiaron;
- un número igual que significa otra cosa (si cambió un precio de S/ 6, "6 meses" o "6 días" no se marcan).

Responde solo con este JSON: {"marcadas": [{"respuesta": 75, "oraciones": [1, 3], "motivo": "breve"}], "avisos": [{"respuesta": 80, "oraciones": [2], "motivo": "qué revisar y por qué, en una oración dirigida al estudiante"}]}. Si no hay: listas vacías.
PROMPT;
    }

    // ======================================================================
    // CORREGIR Y VERIFICAR
    // ======================================================================

    private function correctionPrompt(array $summary, array $answer, array $numbers): string
    {
        $sentences = $this->numbered($answer['partes']);
        $toFix = implode("\n", array_map(fn ($n) => "[{$n}] {$sentences[$n]}", $numbers));

        return <<<PROMPT
Eres asesor de tesis de plan de negocio. El estudiante cambió un dato del plan. Corrige SOLO las oraciones indicadas de esta respuesta para que sean coherentes con el cambio.

{$summary['texto']}

PREGUNTA: {$answer['question']}

RESPUESTA COMPLETA (solo como contexto; no la reescribas):
{$answer['text']}

ORACIONES A CORREGIR:
{$toFix}

REGLAS:
- Devuelve una oración corregida por cada número. Cambia lo mínimo: conserva el estilo, la extensión y todo lo que sigue siendo cierto.
- Cambia solo lo que depende del dato cambiado. Todo dato o decisión del estudiante que no cambió (resultados de encuestas, rangos, precios de la competencia, cantidades, meses, plazos, estrategias) se queda exactamente igual, aunque ya no cuadre.
- Si para corregir una oración tendrías que cambiar una decisión o un dato del estudiante (por ejemplo, cubrir "un mes" por "varios meses"), NO la corrijas: ponla en "avisos" con un motivo concreto dirigido al estudiante. Él decide. Solo avisos causados por el cambio, no contradicciones que ya existían.
- Usa los valores nuevos (DATOS ahora y RESULTADOS AHORA) escritos exactamente con su formato. No calcules ni agregues cifras que no estén en la oración original o en los valores nuevos.
- Si la oración afirmaba algo que ya no es cierto (una comparación, un rango, una conclusión), ajusta esa afirmación a lo que dicen los valores nuevos y dilo con claridad aunque sea desfavorable; no la elimines ni la dejes vacía.
- Conserva todas las citas tal como están, por ejemplo (Pérez, 2023).
- No cambies el formato de las cifras que no cambiaron (si dice 1,560, déjalo así). Si una oración ya es correcta con el cambio, devuélvela igual.
- No menciones que hubo un cambio, ni el valor anterior, ni "el sistema" o "el estudiante".

Responde solo con este JSON: {"oraciones": [{"n": 2, "nueva": "..."}], "avisos": [{"n": 3, "motivo": "..."}]}
PROMPT;
    }

    /**
     * Comprueba en código cada oración corregida.
     *
     * @return array{0: array<int, string>, 1: string[]} oraciones aceptadas [n => nueva] y problemas
     */
    public function check(?array $response, array $numbers, array $sentences, string $origins, array $search, string $now): array
    {
        $returned = [];
        foreach ((array) ($response['oraciones'] ?? []) as $item) {
            $n = (int) ($item['n'] ?? 0);
            $text = trim((string) ($item['nueva'] ?? ''));
            if (in_array($n, $numbers, true) && $text !== '') {
                $returned[$n] = $text;
            }
        }

        $accepted = [];
        $problems = [];

        foreach ($numbers as $n) {
            $old = $sentences[$n];
            $new = $returned[$n] ?? null;

            if ($new === null) {
                // La IA no la devolvió: si no escribe ningún valor anterior, es que no necesitaba cambio
                if ($this->changes->mentions($old, $search)) {
                    $problems[] = "[{$n}] no se devolvió la oración corregida.";
                }
                continue;
            }

            $sentenceProblems = [];

            // Citas: cada cita de la oración original sigue escrita igual
            preg_match_all(self::CITA, $old, $citations);
            foreach (array_unique($citations[0]) as $citation) {
                if (!str_contains($new, $citation)) {
                    $sentenceProblems[] = "se perdió la cita {$citation}";
                }
            }

            // Cifras: todas vienen de los valores nuevos, de la respuesta o de la pregunta
            $untraced = $this->calculator->untracedFigures($new, $origins . "\n" . $old);
            if ($untraced) {
                $sentenceProblems[] = 'usa cifras que no están en los valores nuevos (' . implode(', ', $untraced) . ')';
            }

            // Datos que no cambiaron: toda cifra de la oración original que no es un valor anterior sigue en la nueva
            $lost = array_filter(
                $this->figuresOf($old),
                fn ($value) => !$this->isOldValue($value, $search) && !$this->calculator->appearsIn($value, $new)
            );
            if ($lost) {
                $sentenceProblems[] = 'cambió o quitó datos que no cambiaron (' . implode(', ', array_map(fn ($v) => $this->value($v), $lost)) . ')';
            }

            // Valores anteriores: no debe quedar ninguno (salvo que siga siendo un valor vigente)
            $stale = array_filter(
                $this->changes->mentions($new, $search),
                fn ($value) => !is_numeric($value) ? !str_contains($now, $value) : !$this->calculator->appearsIn((float) $value, $now)
            );
            if ($stale) {
                $sentenceProblems[] = 'todavía escribe el valor anterior (' . implode(', ', $stale) . ')';
            }

            // El texto no debe delatar el cambio ("con el nuevo precio", "antes era")
            $tells = '/\b(nuev[oa]s?|anterior(?:es|mente)?|antes|ahora|cambi[oó]|modific\w*)\b/iu';
            preg_match_all($tells, $new, $inNew);
            preg_match_all($tells, $old, $inOld);
            $added = array_diff(array_map('mb_strtolower', $inNew[0]), array_map('mb_strtolower', $inOld[0]));
            if ($added) {
                $sentenceProblems[] = 'menciona que hubo un cambio («' . implode('», «', array_unique($added)) . '»); escríbela como si siempre hubiera sido así';
            }

            if (mb_strlen($new) > 2.5 * max(mb_strlen($old), 40)) {
                $sentenceProblems[] = 'la oración nueva es mucho más larga que la original';
            }

            if ($sentenceProblems) {
                $problems[] = "[{$n}] " . implode('; ', $sentenceProblems) . '.';
            } else {
                $accepted[$n] = $new;
            }
        }

        return [$accepted, $problems];
    }

    // ======================================================================
    // ORACIONES
    // ======================================================================

    // Texto partido en oraciones y separadores, en orden: unirlas de nuevo da el texto exacto
    public function split(string $text): array
    {
        return preg_split(self::CORTE, $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];
    }

    // Oraciones numeradas desde 1 (las partes pares)
    public function numbered(array $parts): array
    {
        $sentences = [];
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $sentences[count($sentences) + 1] = $part;
            }
        }

        return $sentences;
    }

    // Une las partes con las oraciones reemplazadas [n => nueva]
    public function join(array $parts, array $replacements): string
    {
        $n = 0;
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $n++;
                if (isset($replacements[$n])) {
                    $parts[$i] = $replacements[$n];
                }
            }
        }

        return implode('', $parts);
    }

    // Cifras escritas en un texto: "1 560", "1,560", "3.50", "23.13 %"
    private function figuresOf(string $text): array
    {
        preg_match_all('/(?<![\d.,])\d{1,3}(?:[ ,]\d{3})+(?:\.\d+)?(?![\d])|(?<![\d.,])\d+(?:\.\d+)?(?![\d])/u', $text, $matches);

        return array_values(array_unique(array_map(fn ($f) => (float) str_replace([' ', ','], '', $f), $matches[0])));
    }

    private function isOldValue(float $value, array $search): bool
    {
        foreach ($search['cifras'] as $old) {
            if (abs($old - $value) < 0.005) {
                return true;
            }
        }

        return false;
    }

    // Dato que no cambió, con el mismo valor que uno anterior, que la oración escribía y la corrección quitó
    public function ambiguousLost(string $old, string $new, array $same): ?array
    {
        foreach ($same as $datum) {
            if ($this->calculator->appearsIn((float) $datum['valor'], $old) && !$this->calculator->appearsIn((float) $datum['valor'], $new)) {
                return $datum;
            }
        }

        return null;
    }

    // "mercado_potencial" → "mercado potencial"
    private function humanize(string $label): string
    {
        return str_replace('_', ' ', $label);
    }

    // ¿La oración n quedó en los problemas? (los problemas empiezan con "[n]")
    private function failed(int $n, array $problems): bool
    {
        foreach ($problems as $problem) {
            if (str_starts_with($problem, "[{$n}]")) {
                return true;
            }
        }

        return false;
    }

    private function options(): array
    {
        return ['model' => config('services.openai.modification_model', 'gpt-4.1-mini'), 'temperature' => 0];
    }

    /**
     * Aviso que en realidad no pide nada ("puede mantenerse igual", "no depende del cambio"): no se muestra al
     * estudiante, solo lo confundiría.
     */
    private function isNoOpNotice(string $reason): bool
    {
        $text = mb_strtolower($reason);

        return $text === '' || (bool) preg_match('/puede mantenerse|se puede mantener|puede quedar igual|puede permanecer|no requiere (cambio|ajuste)|no necesita (cambio|ajuste)|no depende (directamente )?del cambio|no se ve afectad|sigue siendo (correct|coherent|válid)|no hay (contradicci|incoherenc)/u', $text);
    }
}
