<?php

namespace App\Services\Finance;

use App\Models\FinancialData;
use Illuminate\Support\Collection;

class MarketResultsService
{
    public const RESULTADOS = ['muestra', 'mercado', 'demanda', 'capacidad', 'mefi', 'mefe'];

    // Parámetros de mercado y operaciones; los marcados en porcentaje se guardan como 72 (para 72 %)
    public const PARAMETROS = [
        'poblacion', 'nivel_confianza', 'margen_error', 'proporcion', 'mercado_potencial', 'pct_disponible',
        'pct_efectivo', 'pct_objetivo', 'consumo_por_cliente', 'crecimiento_demanda', 'participacion',
        'capacidad', 'dias_atencion_mes', 'clientes_por_compra',
    ];

    private const EN_PORCENTAJE = ['nivel_confianza', 'margen_error', 'proporcion', 'pct_disponible', 'pct_efectivo', 'pct_objetivo', 'crecimiento_demanda', 'participacion'];

    private const FUENTE = 'Elaboración propia con base en los datos de la investigación de mercado y del plan.';

    private const ETAPAS = ['potencial' => 'Mercado potencial', 'disponible' => 'Mercado disponible', 'efectivo' => 'Mercado efectivo', 'objetivo' => 'Mercado objetivo'];

    public function __construct(
        private MarketModel $model = new MarketModel(),
        private StrategicMatrixService $matrices = new StrategicMatrixService(),
    ) {
    }

    public static function handles(?string $result): bool
    {
        return in_array($result, self::RESULTADOS, true);
    }

    public function compute(Collection $rows): array
    {
        [$params, $sales, $unit] = $this->input($rows);
        $market = $this->model->compute($params, $sales, $unit);
        $matrices = $this->matrices->compute($rows);

        return [
            ...$market,
            'mefi' => $matrices['mefi'],
            'mefe' => $matrices['mefe'],
            'faltantes' => [...$market['faltantes'], ...$matrices['faltantes']],
            'alertas' => [...$market['alertas'], ...$matrices['alertas']],
        ];
    }

    /** @return array{0: array, 1: array, 2: string} parámetros del modelo, ventas por mes y unidad */
    public function input(Collection $rows): array
    {
        $params = [];
        $paramRows = $rows->where('grupo', 'parametro');

        foreach (self::PARAMETROS as $key) {
            $own = $paramRows->where('concepto', $key)->filter(fn ($row) => $row->valor !== null);
            if ($own->isEmpty()) {
                continue;
            }
            $scale = in_array($key, self::EN_PORCENTAJE, true) ? 100 : 1;

            if ($key === 'participacion') {
                $byYear = $own->whereNotNull('periodo')->sortBy('periodo');
                $params[$key] = $byYear->isNotEmpty()
                    ? $byYear->mapWithKeys(fn ($row) => [(int) $row->periodo => (float) $row->valor / $scale])->all()
                    : [1 => (float) $own->first()->valor / $scale];
            } elseif (in_array($key, ['consumo_por_cliente', 'capacidad'], true)) {
                $row = $own->first();
                $params[$key === 'consumo_por_cliente' ? 'consumo' : 'capacidad'] = ['valor' => (float) $row->valor, 'frecuencia' => $this->frequency($row->frecuencia, $key === 'consumo_por_cliente' ? 'anual' : 'mensual')];
            } else {
                $params[$key] = (float) $own->first()->valor / $scale;
            }
        }

        $horizon = $paramRows->firstWhere('concepto', 'horizonte_anios')?->valor;
        if ($horizon) {
            $params['horizonte_anios'] = (int) $horizon;
        }

        // Ventas de todos los productos por mes del año 1
        $sales = [];
        foreach ($rows->where('grupo', 'venta')->whereNotNull('periodo') as $row) {
            if ($row->periodo >= 1 && $row->periodo <= 12 && $row->cantidad !== null) {
                $sales[$row->periodo] = ($sales[$row->periodo] ?? 0) + (float) $row->cantidad;
            }
        }
        $sales = count($sales) === 12 ? array_values(array_replace(array_fill(1, 12, 0.0), $sales)) : [];

        $products = $rows->where('grupo', 'producto');
        $unit = $products->count() === 1 ? $this->plural((string) $products->first()->unidad) : 'unidades';

        return [$params, $sales, $unit];
    }

    // ======================================================================
    // CIFRAS, TABLA, FIGURA Y TEXTO DE RESPALDO
    // ======================================================================

    public function facts(string $result, array $m): string
    {
        // Alertas de la pregunta; la de ventas sobre demanda va en las de mercado, demanda y capacidad
        $alerts = array_map(
            fn ($alert) => 'Alerta: ' . $alert['mensaje'],
            array_filter($m['alertas'], fn ($alert) => ($alert['resultado'] ?? null) === $result
                || (($alert['resultado'] ?? null) === 'coherencia' && in_array($result, ['mercado', 'demanda', 'capacidad'], true)))
        );
        if (in_array($result, StrategicMatrixService::RESULTADOS, true)) {
            return implode("\n", [$this->matrices->facts($result, $m), ...$alerts]);
        }

        $u = $m['unidad'];
        $lines = [];

        switch ($result) {
            case 'muestra':
                $s = $m['muestra'];
                $lines[] = "Población (N): {$this->n($s['poblacion'], 0)}";
                $lines[] = "Nivel de confianza: {$this->pct($s['nivel_confianza'])} (Z = {$this->n($s['z'], 2)})";
                $lines[] = "Margen de error (e): {$this->pct($s['margen_error'])}";
                $lines[] = "Proporción esperada: p = {$this->pct($s['p'])} y q = {$this->pct($s['q'])}" . ($s['proporcion_por_defecto'] ? ' (máxima variabilidad, porque no se conoce)' : '');
                $lines[] = 'Fórmula para población finita: n = N·Z²·p·q ÷ (e²·(N − 1) + Z²·p·q)';
                $lines[] = "Tamaño de la muestra: {$this->n($s['muestra'])}, redondeado a {$this->n($s['muestra_redondeada'], 0)} personas o unidades de estudio";
                $lines[] = 'Tipo de muestreo: la fórmula da el tamaño de la muestra, pero no dice cómo se eligió a los encuestados. No escribas que el muestreo es probabilístico ni que la muestra es representativa, salvo que el estudiante lo haya dicho; si la encuesta se difundió por redes sociales, grupos o entre conocidos, es un muestreo no probabilístico por conveniencia y sus resultados son referenciales.';
                break;

            case 'mercado':
                foreach ($m['mercado']['etapas'] as $stage) {
                    $lines[] = self::ETAPAS[$stage['etapa']] . ": {$this->n($stage['clientes'], 0)}" . ($stage['porcentaje'] !== null ? " ({$this->pct($stage['porcentaje'])} del anterior)" : '');
                }
                if ($c = $m['mercado']['consumo']) {
                    $lines[] = "Consumo por cliente: {$this->n($c['valor'])} {$u} con frecuencia {$c['frecuencia']}, es decir, {$this->n($c['anual'])} {$u} al año";
                    $lines[] = "Demanda del mercado objetivo: {$this->n($m['mercado']['demanda_unidades'], 0)} {$u} al año ({$this->n($m['mercado']['clientes_objetivo'], 0)} clientes × {$this->n($c['anual'])} {$u}"
                        . ($c['clientes_por_compra'] > 1 ? " ÷ {$this->n($c['clientes_por_compra'])} clientes por cada compra, porque una compra reúne a varios clientes del mercado" : '') . ')';
                    if ($c['clientes_por_compra'] <= 1) {
                        $lines[] = "Unidad del mercado y de la venta: cada cliente del mercado (la misma unidad de la población) hace su propia compra. Si una compra reúne a varios de ellos (por ejemplo, un alquiler para un grupo de varias familias), la demanda en {$u} está sobrestimada: dilo como limitación y no la presentes como exacta.";
                    }
                }
                $lines = [...$lines, ...$this->coherence($m)];
                break;

            case 'demanda':
                $d = $m['demanda'];
                $lines[] = "Crecimiento anual del mercado: {$this->pct($d['crecimiento'])}";
                $lines[] = 'Periodos de la proyección: años ' . implode(', ', array_column($d['anios'], 'anio'));
                foreach ($d['anios'] as $year) {
                    $lines[] = "Año {$year['anio']}: mercado efectivo {$this->n($year['mercado_efectivo'], 0)}; participación {$this->pct($year['participacion'])}; demanda proyectada {$this->n($year['clientes'], 0)} clientes"
                        . ($year['unidades'] !== null ? " ({$this->n($year['unidades'], 0)} {$u})" : '');
                }
                $lines = [...$lines, ...$this->coherence($m)];
                break;

            case 'capacidad':
                $c = $m['capacidad'];
                $lines[] = "Capacidad máxima: {$this->n($c['capacidad'])} {$u} ({$c['frecuencia']})" . ($c['dias_atencion_mes'] ? ", {$this->n($c['dias_atencion_mes'], 0)} días al mes" : '');
                $lines[] = "Capacidad mensual: {$this->n($c['capacidad_mensual'], 0)} {$u}";
                $lines[] = "Meta de ventas promedio del año 1: {$this->n($c['ventas_promedio_mensual'], 0)} {$u} al mes; mes de mayor venta: mes {$c['mes_maximo']} con {$this->n($c['ventas_maxima_mensual'], 0)} {$u}";
                $lines[] = "Uso de la capacidad: {$this->pct($c['uso_promedio'])} en promedio y {$this->pct($c['uso_maximo'])} en el mes de mayor venta";
                $lines = [...$lines, ...$this->coherence($m)];
                break;
        }

        return implode("\n", [...$lines, ...$alerts]);
    }

    /**
     * Cómo se relacionan la demanda del mercado objetivo, la demanda proyectada, la capacidad y la meta de ventas,
     * para que el texto no las confunda ni afirme coherencias que las cifras no muestran.
     */
    private function coherence(array $m): array
    {
        $u = $m['unidad'];
        $lines = [];
        $marketDemand = $m['mercado']['demanda_unidades'] ?? null;
        $year1 = $m['demanda']['anios'][0] ?? null;
        $projected = $year1['unidades'] ?? null;
        $capacity = $m['capacidad'] ? $m['capacidad']['capacidad_mensual'] * 12 : null;
        $sales = $m['ventas_anio1'] ?? null;

        if ($marketDemand !== null && $projected !== null && abs($marketDemand - $projected) >= 0.5) {
            $lines[] = "Hay dos demandas distintas: la del mercado objetivo ({$this->n($marketDemand, 0)} {$u} al año, con el {$this->pct($m['mercado']['etapas'][3]['porcentaje'])} del mercado efectivo) y la demanda proyectada del año 1 ({$this->n($projected, 0)} {$u}, con una participación de {$this->pct($year1['participacion'])}). Nómbralas así y no las confundas.";
        }
        if ($capacity !== null) {
            $lines[] = "Capacidad anual del negocio: {$this->n($capacity, 0)} {$u} (capacidad mensual × 12).";
            if ($marketDemand !== null && $marketDemand > $capacity + 1e-9) {
                $lines[] = "La demanda del mercado objetivo ({$this->n($marketDemand, 0)} {$u}) supera la capacidad anual ({$this->n($capacity, 0)} {$u}): con su capacidad, el negocio no podría atender todo el mercado objetivo. No digas que el porcentaje del mercado objetivo es lo que el local puede atender.";
            }
            if ($projected !== null && $projected > $capacity + 1e-9) {
                $lines[] = "La demanda proyectada del año 1 ({$this->n($projected, 0)} {$u}) supera la capacidad anual ({$this->n($capacity, 0)} {$u}).";
            }
        }
        if ($sales !== null && $projected !== null && $projected > 0) {
            $lines[] = "Meta de ventas del año 1: {$this->n($sales, 0)} {$u}, el {$this->pct($sales / $projected)} de la demanda proyectada del año 1 ({$this->n($projected, 0)} {$u})."
                . (abs($sales - $projected) >= 0.5 ? ' La meta no sale de la proyección de la demanda: explica cómo se fijó y no digas que coincide con la demanda proyectada.' : '');
            if (!empty($m['ventas_estacionales']) && ($m['mercado']['consumo'] ?? null)) {
                $lines[] = "El consumo por cliente ({$this->n($m['mercado']['consumo']['anual'])} {$u} al año) supone el mismo consumo todo el año; la meta de ventas, en cambio, cambia según el mes (temporada).";
            }
        }

        return $lines;
    }

    public function table(string $result, array $m): ?array
    {
        if (in_array($result, StrategicMatrixService::RESULTADOS, true)) {
            return $this->matrices->table($result, $m);
        }

        $u = $m['unidad'];

        switch ($result) {
            case 'muestra':
                $s = $m['muestra'];

                return [
                    'title' => 'Cálculo del tamaño de la muestra',
                    'columns' => ['Elemento', 'Valor'],
                    'rows' => [
                        ['Población (N)', $this->n($s['poblacion'], 0)],
                        ['Nivel de confianza', $this->pct($s['nivel_confianza'])],
                        ['Valor Z', $this->n($s['z'], 2)],
                        ['Margen de error (e)', $this->pct($s['margen_error'])],
                        ['Proporción esperada (p)', $this->pct($s['p'])],
                        ['Proporción complementaria (q)', $this->pct($s['q'])],
                        ['Tamaño de la muestra (n)', $this->n($s['muestra_redondeada'], 0)],
                    ],
                ];

            case 'mercado':
                $rows = array_map(fn ($stage) => [
                    self::ETAPAS[$stage['etapa']],
                    $stage['porcentaje'] === null ? '—' : $this->pct($stage['porcentaje']),
                    $this->n($stage['clientes'], 0),
                ], $m['mercado']['etapas']);
                if ($m['mercado']['demanda_unidades'] !== null) {
                    $rows[] = ["Demanda del mercado objetivo ({$u} al año)", "{$this->n($m['mercado']['consumo']['anual'])} por cliente", $this->n($m['mercado']['demanda_unidades'], 0)];
                }

                return ['title' => 'Estimación del mercado objetivo', 'columns' => ['Mercado', 'Porcentaje aplicado', 'Cantidad'], 'rows' => $rows];

            case 'demanda':
                $withUnits = $m['demanda']['anios'][0]['unidades'] !== null;

                return [
                    'title' => 'Proyección de la demanda',
                    'columns' => ['Año', 'Mercado efectivo', 'Participación', 'Clientes', ...($withUnits ? [ucfirst($u) . ' (demanda proyectada)'] : [])],
                    'rows' => array_map(fn ($y) => [
                        (string) $y['anio'], $this->n($y['mercado_efectivo'], 0), $this->pct($y['participacion']), $this->n($y['clientes'], 0),
                        ...($withUnits ? [$this->n($y['unidades'], 0)] : []),
                    ], $m['demanda']['anios']),
                ];

            case 'capacidad':
                $c = $m['capacidad'];

                return [
                    'title' => 'Capacidad instalada y utilizada en el año 1',
                    'columns' => ['Concepto', 'Valor'],
                    'rows' => [
                        ["Capacidad máxima mensual ({$u})", $this->n($c['capacidad_mensual'], 0)],
                        ["Meta de ventas promedio mensual ({$u})", $this->n($c['ventas_promedio_mensual'], 0)],
                        ["Meta de ventas del mes de mayor venta ({$u})", $this->n($c['ventas_maxima_mensual'], 0)],
                        ['Uso promedio de la capacidad', $this->pct($c['uso_promedio'])],
                        ['Uso en el mes de mayor venta', $this->pct($c['uso_maximo'])],
                    ],
                ];
        }

        return null;
    }

    public function chart(string $result, array $m): ?array
    {
        $u = $m['unidad'];

        return match ($result) {
            'mercado' => ['tipo' => 'mercado', 'titulo' => 'Embudo del mercado: potencial, disponible, efectivo y objetivo', 'nota' => 'Cada nivel aplica su porcentaje al nivel anterior. ' . self::FUENTE],
            'demanda' => ['tipo' => 'demanda', 'titulo' => 'Demanda proyectada por año', 'nota' => ($m['demanda']['anios'][0]['unidades'] !== null ? "Demanda en {$u} al año. " : 'Demanda en clientes al año. ') . self::FUENTE],
            'capacidad' => ['tipo' => 'capacidad', 'titulo' => 'Meta de ventas mensual del año 1 frente a la capacidad', 'nota' => "La línea marca la capacidad máxima de {$this->n($m['capacidad']['capacidad_mensual'], 0)} {$u} al mes. " . self::FUENTE],
            default => null,
        };
    }

    // Texto si la IA no responde: solo cifras de facts()
    public function fallback(string $result, array $m): string
    {
        if (in_array($result, StrategicMatrixService::RESULTADOS, true)) {
            return $this->matrices->fallback($result, $m);
        }

        $u = $m['unidad'];

        switch ($result) {
            case 'muestra':
                $s = $m['muestra'];

                return "Con una población de {$this->n($s['poblacion'], 0)}, un nivel de confianza de {$this->pct($s['nivel_confianza'])} (Z = {$this->n($s['z'], 2)}), un margen de error de {$this->pct($s['margen_error'])} y una proporción esperada de {$this->pct($s['p'])}, la fórmula para poblaciones finitas da una muestra de {$this->n($s['muestra_redondeada'], 0)} personas o unidades de estudio.";

            case 'mercado':
                $e = $m['mercado']['etapas'];
                $text = "A partir de un mercado potencial de {$this->n($e[0]['clientes'], 0)}, el mercado disponible es de {$this->n($e[1]['clientes'], 0)} ({$this->pct($e[1]['porcentaje'])}), el efectivo de {$this->n($e[2]['clientes'], 0)} ({$this->pct($e[2]['porcentaje'])}) y el mercado objetivo de {$this->n($e[3]['clientes'], 0)} ({$this->pct($e[3]['porcentaje'])}).";

                return $m['mercado']['demanda_unidades'] !== null
                    ? $text . " Con un consumo de {$this->n($m['mercado']['consumo']['anual'])} {$u} al año por cliente, la demanda del mercado objetivo es de {$this->n($m['mercado']['demanda_unidades'], 0)} {$u} al año."
                    : $text;

            case 'demanda':
                $years = $m['demanda']['anios'];
                $first = $years[0];
                $last = end($years);
                $measure = fn ($y) => $y['unidades'] !== null ? "{$this->n($y['unidades'], 0)} {$u}" : "{$this->n($y['clientes'], 0)} clientes";

                return "Con un crecimiento anual del mercado de {$this->pct($m['demanda']['crecimiento'])}, la demanda proyectada pasa de {$measure($first)} en el año 1 a {$measure($last)} en el año {$last['anio']}.";

            case 'capacidad':
                $c = $m['capacidad'];
                $text = "El negocio puede atender hasta {$this->n($c['capacidad_mensual'], 0)} {$u} al mes. Con una meta promedio de {$this->n($c['ventas_promedio_mensual'], 0)} {$u} al mes, usa el {$this->pct($c['uso_promedio'])} de su capacidad, y el {$this->pct($c['uso_maximo'])} en el mes de mayor venta.";

                return $c['uso_maximo'] > 1
                    ? $text . ' La meta supera la capacidad en ese mes, por lo que debe ampliarse la capacidad o ajustarse la meta.'
                    : $text;
        }

        return '';
    }

    // ======================================================================
    // FORMATO
    // ======================================================================

    private function frequency(?string $frequency, string $default): string
    {
        $frequency = mb_strtolower(trim((string) $frequency));
        $aliases = ['dia' => 'diaria', 'día' => 'diaria', 'diario' => 'diaria', 'semana' => 'semanal', 'mes' => 'mensual', 'año' => 'anual', 'anio' => 'anual', 'anual' => 'anual'];

        return isset(MarketModel::VECES_AL_ANIO[$frequency]) ? $frequency : ($aliases[$frequency] ?? $default);
    }

    private function plural(string $unit): string
    {
        $unit = trim($unit) ?: 'unidad';
        if (mb_strlen($unit) <= 3 || preg_match('/s$/u', $unit)) {
            return $unit;
        }

        return preg_match('/[aeiouáéó]$/u', $unit) ? $unit . 's' : $unit . 'es';
    }

    public function n(?float $value, int $decimals = 2): string
    {
        if ($value === null) {
            return '—';
        }

        return ($value < 0 ? '-' : '') . number_format(abs($value), $decimals, '.', ' ');
    }

    private function pct(float $value): string
    {
        return $this->n($value * 100) . ' %';
    }
}
