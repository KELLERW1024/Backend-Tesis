<?php

namespace App\Services\Finance;

class MarketModel
{
    // Proporción esperada cuando no se conoce (máxima variabilidad)
    public const PROPORCION_POR_DEFECTO = 0.5;

    public const HORIZONTE_POR_DEFECTO = 5;

    // Veces al año según la frecuencia de compra
    public const VECES_AL_ANIO = [
        'diaria' => 365, 'semanal' => 52, 'quincenal' => 24, 'mensual' => 12, 'bimestral' => 6,
        'trimestral' => 4, 'semestral' => 2, 'anual' => 1,
    ];

    // Valores Z de los niveles de confianza más usados (los demás se aproximan)
    private const Z = ['80' => 1.2816, '85' => 1.4395, '90' => 1.6449, '95' => 1.96, '97' => 2.1701, '98' => 2.3263, '99' => 2.5758];

    /**
     * @param  array  $p  poblacion, nivel_confianza, margen_error, proporcion, mercado_potencial, pct_disponible,
     *                    pct_efectivo, pct_objetivo, crecimiento_demanda, participacion ([año => fracción]),
     *                    consumo (['valor', 'frecuencia']), capacidad (['valor', 'frecuencia']), dias_atencion_mes,
     *                    horizonte_anios
     * @param  array  $monthlySales  unidades vendidas en cada mes del año 1 (todos los productos)
     */
    public function compute(array $p, array $monthlySales = [], string $unit = 'unidades'): array
    {
        $missing = [];
        $alerts = [];

        $sample = $this->sample($p, $missing);
        $market = $this->market($p, $missing);
        $demand = $market ? $this->demand($p, $market, $missing) : null;
        $capacity = $this->capacity($p, $monthlySales, $missing);

        $salesYear1 = array_sum($monthlySales);
        if ($market && $market['demanda_unidades'] !== null && $salesYear1 > 0 && $salesYear1 > $market['demanda_unidades'] + 1e-9) {
            $alerts[] = [
                'clave' => 'ventas_sobre_demanda',
                'resultado' => 'coherencia',
                'mensaje' => sprintf(
                    'La meta de ventas del año 1 (%s %s) supera la demanda objetivo calculada (%s %s): revisa la meta de ventas o los porcentajes del mercado.',
                    $this->n($salesYear1), $unit, $this->n($market['demanda_unidades']), $unit
                ),
            ];
        }
        if ($capacity && $capacity['ventas_maxima_mensual'] > $capacity['capacidad_mensual'] + 1e-9) {
            $alerts[] = [
                'clave' => 'ventas_sobre_capacidad',
                'resultado' => 'capacidad',
                'mensaje' => sprintf(
                    'En el mes %d la meta de ventas (%s %s) supera la capacidad del negocio (%s %s al mes): revisa la meta o la capacidad.',
                    $capacity['mes_maximo'], $this->n($capacity['ventas_maxima_mensual']), $unit, $this->n($capacity['capacidad_mensual']), $unit
                ),
            ];
        }

        return [
            'muestra' => $sample,
            'mercado' => $market,
            'demanda' => $demand,
            'capacidad' => $capacity,
            // Meta de ventas del año 1 y si cambia por mes (estacionalidad), para compararla con la demanda
            'ventas_anio1' => $salesYear1 > 0 ? $salesYear1 : null,
            'ventas_estacionales' => $monthlySales && max($monthlySales) - min($monthlySales) > 1e-9,
            'unidad' => $unit,
            'faltantes' => $missing,
            'alertas' => $alerts,
        ];
    }

    // n = N·Z²·p·q ÷ (e²·(N − 1) + Z²·p·q)
    private function sample(array $p, array &$missing): ?array
    {
        $needs = ['poblacion' => 'Falta la población de estudio.', 'nivel_confianza' => 'Falta el nivel de confianza.', 'margen_error' => 'Falta el margen de error.'];
        if (!$this->has($p, $needs, 'muestra', $missing)) {
            return null;
        }

        $population = (float) $p['poblacion'];
        $confidence = (float) $p['nivel_confianza'];
        $error = (float) $p['margen_error'];
        $proportion = (float) ($p['proporcion'] ?? self::PROPORCION_POR_DEFECTO);
        if ($population < 1 || $confidence <= 0 || $confidence >= 1 || $error <= 0 || $error >= 1 || $proportion <= 0 || $proportion >= 1) {
            $missing['muestra'][] = 'La población, el nivel de confianza o el margen de error no son válidos.';

            return null;
        }

        $z = $this->z($confidence);
        $pq = $proportion * (1 - $proportion);
        $n = $population * $z ** 2 * $pq / ($error ** 2 * ($population - 1) + $z ** 2 * $pq);

        return [
            'poblacion' => $population,
            'nivel_confianza' => $confidence,
            'z' => $z,
            'margen_error' => $error,
            'p' => $proportion,
            'q' => 1 - $proportion,
            'proporcion_por_defecto' => !isset($p['proporcion']),
            'muestra' => $n,
            'muestra_redondeada' => (int) ceil($n - 1e-9),
        ];
    }

    // Potencial → disponible → efectivo → objetivo; con el consumo por cliente, la demanda en unidades
    private function market(array $p, array &$missing): ?array
    {
        $needs = [
            'mercado_potencial' => 'Falta el mercado potencial.',
            'pct_disponible' => 'Falta el porcentaje del mercado disponible.',
            'pct_efectivo' => 'Falta el porcentaje del mercado efectivo.',
            'pct_objetivo' => 'Falta el porcentaje del mercado objetivo.',
        ];
        if (!$this->has($p, $needs, 'mercado', $missing)) {
            return null;
        }
        foreach (['pct_disponible', 'pct_efectivo', 'pct_objetivo'] as $key) {
            if ($p[$key] <= 0 || $p[$key] > 1) {
                $missing['mercado'][] = 'Los porcentajes del mercado deben estar entre 0 % y 100 %.';

                return null;
            }
        }

        // Son personas (o empresas): cada etapa se redondea a un número entero y la siguiente parte de ese número
        $potential = (float) $p['mercado_potencial'];
        $available = round($potential * $p['pct_disponible']);
        $effective = round($available * $p['pct_efectivo']);
        $target = round($effective * $p['pct_objetivo']);
        $perClient = $this->timesPerYear($p['consumo'] ?? null);
        // Una compra puede reunir a varios clientes del mercado (un alquiler para un grupo de varias familias): las
        // unidades vendidas son las compras, no los clientes
        if ($perClient) {
            $perClient['clientes_por_compra'] = max(1.0, (float) ($p['clientes_por_compra'] ?? 1));
        }

        return [
            'etapas' => [
                ['etapa' => 'potencial', 'porcentaje' => null, 'clientes' => $potential],
                ['etapa' => 'disponible', 'porcentaje' => (float) $p['pct_disponible'], 'clientes' => $available],
                ['etapa' => 'efectivo', 'porcentaje' => (float) $p['pct_efectivo'], 'clientes' => $effective],
                ['etapa' => 'objetivo', 'porcentaje' => (float) $p['pct_objetivo'], 'clientes' => $target],
            ],
            'clientes_objetivo' => $target,
            'consumo' => $perClient,
            'demanda_unidades' => $perClient ? round($target * $perClient['anual'] / $perClient['clientes_por_compra']) : null,
        ];
    }

    // Mercado efectivo que crece cada año × participación del año (la del año 1 es el porcentaje objetivo)
    private function demand(array $p, array $market, array &$missing): ?array
    {
        if (!isset($p['crecimiento_demanda'])) {
            $missing['demanda'][] = 'Falta la tasa de crecimiento de la demanda.';

            return null;
        }

        $years = max((int) ($p['horizonte_anios'] ?? self::HORIZONTE_POR_DEFECTO), 1);
        $shares = $p['participacion'] ?? [];
        $effective = $market['etapas'][2]['clientes'];
        $perYear = $market['consumo']['anual'] ?? null;
        $perPurchase = (float) ($market['consumo']['clientes_por_compra'] ?? 1);
        $rows = [];
        $share = (float) $p['pct_objetivo'];

        for ($year = 1; $year <= $years; $year++) {
            // Sin participación para un año, sigue la del año anterior
            $share = isset($shares[$year]) ? (float) $shares[$year] : $share;
            // Clientes enteros; las unidades, con los clientes redondeados
            $effectiveOfYear = round($effective * (1 + $p['crecimiento_demanda']) ** ($year - 1));
            $clients = round($effectiveOfYear * $share);
            $rows[] = [
                'anio' => $year,
                'mercado_efectivo' => $effectiveOfYear,
                'participacion' => $share,
                'clientes' => $clients,
                'unidades' => $perYear ? round($clients * $perYear / $perPurchase) : null,
            ];
        }

        return [
            'crecimiento' => (float) $p['crecimiento_demanda'],
            'participacion_indicada' => !empty($shares),
            'anios' => $rows,
        ];
    }

    // Uso de la capacidad = ventas del mes ÷ capacidad mensual
    private function capacity(array $p, array $monthlySales, array &$missing): ?array
    {
        $capacity = $p['capacidad'] ?? null;
        if (!$capacity || !isset($capacity['valor'])) {
            $missing['capacidad'][] = 'Falta la capacidad máxima del negocio.';

            return null;
        }
        if (!array_filter($monthlySales)) {
            $missing['capacidad'][] = 'Falta la meta de ventas por mes.';

            return null;
        }

        $frequency = $capacity['frecuencia'] ?? 'mensual';
        if ($frequency === 'diaria' && empty($p['dias_atencion_mes'])) {
            $missing['capacidad'][] = 'Falta cuántos días al mes atiende el negocio.';

            return null;
        }

        $monthly = match ($frequency) {
            'diaria' => $capacity['valor'] * $p['dias_atencion_mes'],
            'semanal' => $capacity['valor'] * 52 / 12,
            'anual' => $capacity['valor'] / 12,
            default => (float) $capacity['valor'],
        };
        if ($monthly <= 0) {
            $missing['capacidad'][] = 'La capacidad debe ser mayor que cero.';

            return null;
        }

        $sales = array_values($monthlySales);
        $max = max($sales);
        $average = array_sum($sales) / count($sales);

        return [
            'capacidad' => (float) $capacity['valor'],
            'frecuencia' => $frequency,
            'dias_atencion_mes' => $frequency === 'diaria' ? (float) $p['dias_atencion_mes'] : null,
            'capacidad_mensual' => $monthly,
            'ventas_mensuales' => $sales,
            'ventas_promedio_mensual' => $average,
            'ventas_maxima_mensual' => $max,
            'mes_maximo' => array_search($max, $sales, true) + 1,
            'uso_promedio' => $average / $monthly,
            'uso_maximo' => $max / $monthly,
        ];
    }

    private function has(array $p, array $needs, string $result, array &$missing): bool
    {
        $ok = true;
        foreach ($needs as $key => $message) {
            if (!isset($p[$key])) {
                $missing[$result][] = $message;
                $ok = false;
            }
        }

        return $ok;
    }

    private function timesPerYear(?array $consumption): ?array
    {
        if (!$consumption || !isset($consumption['valor']) || $consumption['valor'] <= 0) {
            return null;
        }
        $frequency = $consumption['frecuencia'] ?? 'anual';
        $times = self::VECES_AL_ANIO[$frequency] ?? 1;

        return ['valor' => (float) $consumption['valor'], 'frecuencia' => $frequency, 'veces' => $times, 'anual' => $consumption['valor'] * $times];
    }

    // Z de dos colas para el nivel de confianza (aproximación de Abramowitz y Stegun si no está en la tabla)
    public function z(float $confidence): float
    {
        $key = (string) round($confidence * 100, 4);
        if (isset(self::Z[$key])) {
            return self::Z[$key];
        }

        $tail = (1 - $confidence) / 2;
        $t = sqrt(-2 * log($tail));

        return $t - (2.515517 + 0.802853 * $t + 0.010328 * $t ** 2) / (1 + 1.432788 * $t + 0.189269 * $t ** 2 + 0.001308 * $t ** 3);
    }

    private function n(float $value): string
    {
        return number_format($value, abs($value - round($value)) < 1e-9 ? 0 : 2, '.', ' ');
    }
}
