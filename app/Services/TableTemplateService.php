<?php

namespace App\Services;

use App\Models\Question;
use App\Models\Tabla;
use App\Models\UserAnswers;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class TableTemplateService
{
    public const PLANTILLAS = ['foda_cruzada', ...self::DE_DATOS];

    // Tablas que salen de los datos ya extraídos y verificados (financial_data): sin IA
    public const DE_DATOS = ['pronostico_ventas', 'inversion_activos', 'planilla'];

    private const TITULO = [
        'foda_cruzada' => 'Matriz FODA cruzada',
        'pronostico_ventas' => 'Pronóstico de ventas del primer año por mes',
        'inversion_activos' => 'Inversión en activos fijos',
        'planilla' => 'Presupuesto anual de remuneraciones',
    ];

    private const FUENTES = [
        'foda_cruzada' => 'Elaboración propia con base en el análisis FODA del plan.',
        'pronostico_ventas' => 'Elaboración propia con base en la meta de ventas del plan.',
        'inversion_activos' => 'Elaboración propia con base en las cotizaciones y costos indicados en el plan.',
        'planilla' => 'Elaboración propia con base en las remuneraciones del plan y el régimen laboral indicado.',
    ];

    private const CUADRANTES = ['fortalezas', 'debilidades', 'oportunidades', 'amenazas', 'FO', 'FA', 'DO', 'DA'];

    // Proporción de las palabras con contenido de un elemento que deben estar en las respuestas
    private const COINCIDENCIA_MINIMA = 0.7;

    private const PALABRAS_COMUNES = ['para', 'como', 'esta', 'este', 'estos', 'estas', 'sobre', 'entre', 'desde', 'hasta', 'cada', 'mediante', 'usar', 'aprovechar'];

    public function __construct(private OpenAIService $openAI)
    {
    }

    // Después de guardar una respuesta: rearma las tablas de plantilla de su apartado
    public function refreshForNode(int $conversationId, int $questionId): void
    {
        try {
            $nodeId = Question::whereKey($questionId)->value('plan_node_id');
            if (!$nodeId) {
                return;
            }

            $owners = Question::where('plan_node_id', $nodeId)->whereNotNull('financial_role')->get()
                ->filter(fn ($q) => in_array($q->financial_role['tabla'] ?? null, self::PLANTILLAS, true));

            foreach ($owners as $owner) {
                $this->build($conversationId, $owner);
            }
        } catch (\Throwable $e) {
            Log::warning('No se pudo armar la tabla de plantilla: ' . $e->getMessage(), ['conversation_id' => $conversationId, 'question_id' => $questionId]);
        }
    }

    /**
     * Vista previa al validar: la tabla de plantilla que se agregará al guardar esta respuesta, armada con el texto
     * que se está validando y sin guardar nada. Las de datos unen las cifras leídas en una transacción que se deshace;
     * la lectura queda en caché, así que al guardar no se paga otra vez. Null si la pregunta no tiene tabla de
     * plantilla o aún no hay con qué armarla.
     */
    public function preview(int $conversationId, int $questionId, string $studentText, string $redacted): ?array
    {
        try {
            $owner = Question::find($questionId);
            $template = $owner?->financial_role['tabla'] ?? null;
            if (!in_array($template, self::PLANTILLAS, true) || trim($studentText . $redacted) === '') {
                return null;
            }

            if ($template === 'foda_cruzada') {
                // Las respuestas del apartado en el mismo orden que al guardar, con la que se valida en su lugar
                $saved = UserAnswers::where('conversation_id', $conversationId)->pluck('answer_text', 'question_id');
                $texts = Question::where('plan_node_id', $owner->plan_node_id)->orderBy('order_index')->orderBy('id')->get()
                    ->map(fn ($q) => (object) [
                        'question_text' => $q->question_text,
                        'answer_text' => $q->id === $questionId ? $redacted : (string) ($saved[$q->id] ?? ''),
                    ])
                    ->filter(fn ($t) => trim($t->answer_text) !== '')
                    ->values();

                return $this->crossedTable($template, $texts);
            }

            $extraction = app(\App\Services\Finance\FinancialExtractionService::class);
            $rows = $extraction->extractRows($conversationId, $questionId, $studentText);
            if ($rows === null) {
                return null;
            }

            DB::beginTransaction();
            try {
                $extraction->merge($conversationId, $questionId, (array) $owner->financial_role['extrae'], $rows);
                $data = \App\Models\FinancialData::where('conversation_id', $conversationId)->orderBy('orden')->orderBy('id')->get();

                return $this->dataTable($template, $data);
            } finally {
                DB::rollBack();
            }
        } catch (\Throwable $e) {
            Log::warning('No se pudo armar la vista previa de la tabla: ' . $e->getMessage(), ['conversation_id' => $conversationId, 'question_id' => $questionId]);

            return null;
        }
    }

    // FODA cruzada con las respuestas del apartado. La lectura queda en caché por el texto: la vista previa al
    // validar y la tabla que se guarda después usan la misma llamada
    private function crossedTable(string $template, $texts): ?array
    {
        $prompt = $this->prompt($texts);
        $result = \Illuminate\Support\Facades\Cache::remember('foda_cruzada:' . sha1($prompt), now()->addHours(2),
            fn () => $this->openAI->json($prompt, ['model' => config('services.openai.table_template_model', 'gpt-4.1-mini'), 'temperature' => 0]) ?? []);
        $source = collect($texts)->pluck('answer_text')->implode("\n");

        return $this->table($template, $this->verify((array) $result, $source));
    }

    // Al confirmar o cambiar los datos financieros: rearma las tablas que salen de ellos
    public function refreshDataTables(int $conversationId): void
    {
        try {
            $owners = Question::query()
                ->join('user_answers', 'user_answers.question_id', '=', 'questions.id')
                ->where('user_answers.conversation_id', $conversationId)
                ->whereNotNull('questions.financial_role')
                ->get(['questions.*'])
                ->filter(fn ($q) => in_array($q->financial_role['tabla'] ?? null, self::DE_DATOS, true));

            foreach ($owners as $owner) {
                $this->build($conversationId, $owner);
            }
        } catch (\Throwable $e) {
            Log::warning('No se pudieron rearmar las tablas de datos: ' . $e->getMessage(), ['conversation_id' => $conversationId]);
        }
    }

    private function build(int $conversationId, Question $owner): void
    {
        $answer = UserAnswers::where('conversation_id', $conversationId)->where('question_id', $owner->id)->first();
        if (!$answer || trim((string) $answer->answer_text) === '') {
            return;
        }

        $template = $owner->financial_role['tabla'];
        if (in_array($template, self::DE_DATOS, true)) {
            $rows = \App\Models\FinancialData::where('conversation_id', $conversationId)->orderBy('orden')->orderBy('id')->get();
            $this->save($answer->id, $template, $this->dataTable($template, $rows));

            return;
        }

        // Respuestas del apartado, en orden (la FODA y sus estrategias)
        $texts = UserAnswers::query()
            ->join('questions', 'questions.id', '=', 'user_answers.question_id')
            ->where('user_answers.conversation_id', $conversationId)
            ->where('questions.plan_node_id', $owner->plan_node_id)
            ->orderBy('questions.order_index')->orderBy('questions.id')
            ->get(['questions.question_text', 'user_answers.answer_text']);

        $this->save($answer->id, $template, $this->crossedTable($template, $texts));
    }

    private function prompt($texts): string
    {
        $answers = $texts->map(fn ($t) => "PREGUNTA: {$t->question_text}\nRESPUESTA: {$t->answer_text}")->implode("\n\n");

        return <<<PROMPT
Reparte en la matriz FODA cruzada lo que el estudiante escribió en sus respuestas. No agregues, no completes ni inventes nada: cada elemento debe copiar las palabras de la respuesta (puedes acortarlo quitando palabras, sin cambiar las que quedan).

{$answers}

Devuelve solo este JSON, con listas de textos (vacías si la respuesta no da ese elemento):
{"fortalezas": [], "debilidades": [], "oportunidades": [], "amenazas": [], "FO": [], "FA": [], "DO": [], "DA": []}
- fortalezas, debilidades, oportunidades y amenazas: cada factor que menciona la respuesta, uno por elemento.
- FO, FA, DO y DA: cada estrategia que la respuesta asigna a ese cuadrante (o que dice que combina esos factores), una por elemento, sin la sigla.
PROMPT;
    }

    // Cada elemento debe salir de las respuestas: la mayoría de sus palabras con contenido deben estar en ellas
    public function verify(array $result, string $source): array
    {
        $sourceWords = array_flip($this->words($source));
        $quadrants = [];

        foreach (self::CUADRANTES as $key) {
            $quadrants[$key] = [];
            foreach ((array) ($result[$key] ?? []) as $item) {
                $item = trim(preg_replace('/\s+/u', ' ', (string) $item), " .;");
                $words = $this->words($item);
                if ($item === '' || !$words) {
                    continue;
                }
                $found = count(array_filter($words, fn ($w) => isset($sourceWords[$w])));
                if ($found / count($words) >= self::COINCIDENCIA_MINIMA) {
                    $quadrants[$key][] = mb_strtoupper(mb_substr($item, 0, 1)) . mb_substr($item, 1);
                }
            }
        }

        return $quadrants;
    }

    /**
     * Matriz FODA cruzada: fortalezas y debilidades en las columnas, oportunidades y amenazas en las filas, y en cada
     * cruce sus estrategias. Null si faltan los factores.
     */
    public function table(string $template, array $q): ?array
    {
        if (!$q['fortalezas'] && !$q['debilidades'] && !$q['oportunidades'] && !$q['amenazas']) {
            return null;
        }

        $list = fn (array $items, string $prefix) => $items
            ? implode("\n", array_map(fn ($item, $i) => $prefix . ($i + 1) . '. ' . $item, $items, array_keys($items)))
            : '—';

        return [
            'title' => self::TITULO[$template],
            'columns' => ['', 'Fortalezas (F)', 'Debilidades (D)'],
            'rows' => [
                ['', $list($q['fortalezas'], 'F'), $list($q['debilidades'], 'D')],
                ["Oportunidades (O)\n" . $list($q['oportunidades'], 'O'), "Estrategias FO\n" . $list($q['FO'], 'FO'), "Estrategias DO\n" . $list($q['DO'], 'DO')],
                ["Amenazas (A)\n" . $list($q['amenazas'], 'A'), "Estrategias FA\n" . $list($q['FA'], 'FA'), "Estrategias DA\n" . $list($q['DA'], 'DA')],
            ],
        ];
    }

    /**
     * Tablas con los datos del plan. Las cifras salen del motor financiero (una sola fuente): las ventas de cada mes,
     * de la entrada del motor (con el reparto de las ventas totales entre productos), y los costos sin IGV de los activos
     * y la planilla, de sus resultados. Mientras el cálculo no esté completo, activos y planilla se arman con los datos
     * y las mismas reglas. Null si aún no hay datos.
     */
    public function dataTable(string $template, \Illuminate\Support\Collection $rows): ?array
    {
        if (!in_array($template, self::DE_DATOS, true)) {
            return null;
        }
        // Un activo o un puesto con 0 (bien propio sin valorizar, titular sin sueldo) no va en la tabla: se declara en
        // los supuestos del cálculo, igual que en el motor. Una fila "Titular S/ 0" no dice nada
        $rows = $rows->reject(fn ($r) => in_array($r->grupo, ['activo', 'puesto'], true)
            && $r->valor !== null && abs((float) $r->valor) < 0.005)->values();
        $engine = new \App\Services\Finance\FinancialEngineService();
        [$input] = $engine->buildInput($rows);
        $results = null;
        if ($template !== 'pronostico_ventas') {
            try {
                $results = $engine->compute($rows)['resultados'];
            } catch (\Throwable) {
                $results = null;
            }
        }

        return match ($template) {
            'pronostico_ventas' => $this->salesTable($input),
            'inversion_activos' => $this->assetsTable($rows, $input, $results),
            'planilla' => $this->payrollTable($rows, $results),
        };
    }

    private function money(?float $v, int $d = 2): string
    {
        return $v === null ? '—' : number_format($v, $d, '.', ' ');
    }

    private function quantity(?float $v): string
    {
        return $v === null ? '—' : $this->money($v, abs($v - round($v)) < 1e-9 ? 0 : 2);
    }

    // Unidades de cada mes del año 1 por producto (las que usa el motor)
    private function salesTable(array $input): ?array
    {
        $products = array_values(array_filter($input['productos'] ?? [], fn ($p) => array_sum($p['ventas'] ?? []) > 0));
        if (!$products) {
            return null;
        }
        $several = count($products) > 1;
        $line = fn (string $label, array $units) => [
            $label, ...array_map(fn ($u) => $this->quantity($u), $units), ...($several ? [$this->quantity(array_sum($units))] : []),
        ];
        $table = [];
        foreach (range(0, 11) as $i) {
            $table[] = $line('Mes ' . ($i + 1), array_map(fn ($p) => (float) ($p['ventas'][$i] ?? 0), $products));
        }
        $table[] = $line('Total del año', array_map(fn ($p) => (float) array_sum($p['ventas']), $products));

        return [
            'title' => self::TITULO['pronostico_ventas'],
            'columns' => ['Mes', ...array_map(fn ($p) => $p['concepto'] . ' (' . ($p['unidad'] ?: 'unidades') . ')', $products), ...($several ? ['Total'] : [])],
            'rows' => $table,
        ];
    }

    private function assetsTable(\Illuminate\Support\Collection $rows, array $input, ?array $results): ?array
    {
        $assets = $input['activos'] ?? [];
        if (!$assets) {
            return null;
        }
        $engineAssets = $results['inversion']['activos'] ?? null;
        if ($engineAssets !== null && count($engineAssets) !== count($assets)) {
            $engineAssets = null;
        }
        // Sin el cálculo completo, un activo aún sin costo no se muestra con S/ 0
        if ($engineAssets === null) {
            $assets = array_values(array_filter($assets, fn ($a) => $a['valor'] * $a['cantidad'] > 0));
            if (!$assets) {
                return null;
            }
        }

        // Costo sin IGV: el del motor; sin cálculo completo, con las mismas reglas (crédito fiscal según el régimen;
        // un aporte en bienes no da crédito fiscal porque no se compra con factura)
        $param = fn (string $key) => $rows->first(fn ($r) => $r->grupo === 'parametro' && $r->concepto === $key);
        $credit = in_array(strtoupper((string) $param('regimen_tributario')?->texto), ['RER', 'MYPE', 'GENERAL'], true)
            && (float) ($param('ventas_afectas_igv')?->valor ?? 1) !== 0.0;
        $value = fn (array $a) => $a['valor'] * $a['cantidad'];
        $net = function (array $a, int $i) use ($engineAssets, $credit, $value): float {
            if ($engineAssets !== null) {
                return (float) $engineAssets[$i]['costo'];
            }
            $bearsIgv = $a['igv'] === 'si' || ($a['igv'] === null && \App\Services\Finance\FinancialFormulas::bearsIgv((string) $a['concepto']));

            return !$credit || $a['aporte'] || !$bearsIgv ? $value($a) : $value($a) / (1 + \App\Services\Finance\FinancialFormulas::law('igv'));
        };
        $nets = array_map($net, $assets, array_keys($assets));
        $showNet = $credit || $engineAssets !== null && array_filter($assets, fn ($a, $i) => abs($value($a) - $nets[$i]) > 0.005, ARRAY_FILTER_USE_BOTH);

        $line = fn (array $a, int $i, string $name) => [
            $name,
            $this->quantity($a['cantidad']),
            $this->money($a['valor']),
            $this->money($value($a)),
            ...($showNet ? [$this->money($nets[$i])] : []),
            $this->quantity($a['vida_util']) . ($a['vida_util_propuesta'] ? ' (SUNAT)' : ''),
        ];
        $name = fn (array $a) => $a['concepto'] . ($a['aporte'] ? ' (aporte de un socio)' : '');
        // Inversión inicial primero; lo que se compra en un año posterior va aparte y no suma a la inversión inicial
        $table = [];
        $initialGross = $initialNet = 0.0;
        foreach ($assets as $i => $a) {
            if ($a['anio_compra'] <= 1) {
                $table[] = $line($a, $i, $name($a));
                $initialGross += $value($a);
                $initialNet += $nets[$i];
            }
        }
        $table[] = ['Total de la inversión inicial', '', '', $this->money($initialGross), ...($showNet ? [$this->money($initialNet)] : []), ''];
        foreach ($assets as $i => $a) {
            if ($a['anio_compra'] > 1) {
                $table[] = $line($a, $i, $name($a) . ' (compra para el año ' . $a['anio_compra'] . ')');
            }
        }

        return [
            'title' => self::TITULO['inversion_activos'],
            'columns' => ['Activo', 'Cantidad', 'Costo unitario (S/)', $showNet ? 'Costo total con IGV (S/)' : 'Costo total (S/)', ...($showNet ? ['Costo total sin IGV (S/)'] : []), 'Vida útil (años)'],
            'rows' => $table,
        ];
    }

    private function payrollTable(\Illuminate\Support\Collection $rows, ?array $results): ?array
    {
        $regime = $rows->first(fn ($r) => $r->grupo === 'parametro' && $r->concepto === 'regimen_laboral')?->texto;
        // Sin régimen indicado, se paga solo lo acordado
        $regime = strtoupper((string) $regime) ?: 'SIN_PLANILLA';
        $formal = $regime !== 'SIN_PLANILLA';
        $small = in_array($regime, ['PEQUENA', 'GENERAL'], true);

        if ($results !== null) {
            // Del motor: el personal del año 1 y, aparte, el que se contrata después
            $first = $results['planilla'] ?? [];
            $later = $results['planilla_posterior'] ?? [];
        } else {
            [$first, $later] = $this->payrollFromRows($rows, $regime);
        }
        if (!$first && !$later) {
            return null;
        }

        $line = fn (string $name, ?float $workers, ?float $salary, array $d) => [
            $name, $workers === null ? '' : $this->quantity($workers), $salary === null ? '' : $this->money($salary),
            $this->money($d['sueldos']), ...($formal ? [$this->money($d['essalud'])] : []),
            ...($small ? [$this->money($d['gratificaciones'] + $d['bonificacion']), $this->money($d['cts'])] : []),
            ...($formal ? [$this->money($d['vida_ley'] ?? 0)] : []), $this->money($d['total']),
        ];
        $table = array_map(fn ($p) => $line($p['concepto'], (float) $p['cantidad'], (float) $p['sueldo_mensual'], $p), $first);
        // El total es el del año 1; el personal que entra después se muestra debajo, con el año en que empieza
        $sum = fn (string $key) => array_sum(array_map(fn ($p) => (float) ($p[$key] ?? 0), $first));
        $table[] = $line($later ? 'Total del año 1' : 'Total', null, null, array_combine(
            ['sueldos', 'essalud', 'gratificaciones', 'bonificacion', 'cts', 'vida_ley', 'total'],
            array_map($sum, ['sueldos', 'essalud', 'gratificaciones', 'bonificacion', 'cts', 'vida_ley', 'total'])
        ));
        foreach ($later as $p) {
            $table[] = $line($p['concepto'] . ' (desde el año ' . $p['desde_anio'] . ')', (float) $p['cantidad'], (float) $p['sueldo_mensual'], $p);
        }

        return [
            'title' => self::TITULO['planilla'],
            'columns' => ['Puesto', 'N.º', 'Sueldo mensual (S/)', 'Sueldos al año (S/)', ...($formal ? [$regime === 'MICRO_SIS' ? 'SIS (S/)' : 'EsSalud ' . (\App\Services\Finance\FinancialFormulas::law('essalud') * 100) . ' % (S/)'] : []), ...($small ? ['Gratificaciones (S/)', 'CTS (S/)'] : []), ...($formal ? ['Seguro Vida Ley (S/)'] : []), 'Total anual (S/)'],
            'rows' => $table,
        ];
    }

    // Planilla con los datos, mientras el cálculo no esté completo: [personal del año 1, personal que entra después]
    private function payrollFromRows(\Illuminate\Support\Collection $rows, string $regime): array
    {
        $positions = $rows->where('grupo', 'puesto')->filter(fn ($p) => $p->valor !== null)->values();
        // Sueldo del mes: por mes, por día o por hora (con los días que atiende el negocio, o 26)
        $openDays = $rows->first(fn ($r) => $r->grupo === 'parametro' && $r->concepto === 'dias_atencion_mes')?->valor;
        $salaryOf = fn ($p) => (float) (\App\Services\Finance\FinancialFormulas::monthlyPay((float) $p->valor, $p->frecuencia, $p->horas_dia,
            $p->dias_mes ?: (in_array($p->frecuencia, ['dia', 'hora'], true) ? $openDays : null)) ?? 0);
        // Valores de ley del plan (EsSalud, SIS, Vida Ley), si el estudiante cambió alguno
        \App\Services\Finance\FinancialFormulas::useLaw(\App\Services\Finance\FinancialFormulas::lawFrom($rows
            ->filter(fn ($r) => $r->grupo === 'parametro' && $r->periodo === null && $r->valor !== null && array_key_exists($r->concepto, \App\Services\Finance\FinancialFormulas::LEY))
            ->mapWithKeys(fn ($r) => [$r->concepto => (float) $r->valor])->all()));
        $detail = fn ($p) => [
            'concepto' => $p->concepto,
            'cantidad' => (float) ($p->cantidad ?? 1),
            'sueldo_mensual' => $salaryOf($p),
            'desde_anio' => (int) ($p->periodo ?: 1),
            ...\App\Services\Finance\FinancialFormulas::annualPayroll($salaryOf($p), (float) ($p->cantidad ?? 1), $regime, $p->horas_dia),
        ];
        [$first, $later] = $positions->partition(fn ($p) => (int) ($p->periodo ?: 1) <= 1);

        return [$first->map($detail)->values()->all(), $later->map($detail)->values()->all()];
    }

    // Reemplaza la tabla anterior de la plantilla (o la quita si ya no hay con qué armarla)
    private function save(int $answerId, string $template, ?array $table): void
    {
        $title = self::TITULO[$template];
        $source = self::FUENTES[$template];

        DB::transaction(function () use ($answerId, $title, $table, $source) {
            Tabla::where('answer_id', $answerId)->where('nombre', $title)->delete();
            DB::table('answer_files')->where('answer_id', $answerId)->where('file_type', 'document')->where('file_path', $title)->delete();

            if (!$table) {
                return;
            }

            Tabla::create(['nombre' => $title, 'fuente' => $source, 'answer_id' => $answerId, 'data' => json_encode($table, JSON_UNESCAPED_UNICODE)]);
            DB::table('answer_files')->insert([
                'answer_id' => $answerId,
                'file_path' => $title,
                'file_type' => 'document',
                'description' => $title,
                'fuente' => $source,
                'created_at' => now(),
            ]);
        });
    }

    private function words(string $text): array
    {
        $plain = mb_strtolower(strtr($text, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u']));
        preg_match_all('/[a-zñ]{4,}/u', $plain, $match);

        return array_values(array_unique(array_diff($match[0], self::PALABRAS_COMUNES)));
    }
}
