<?php

namespace App\Services\Finance;

use Illuminate\Support\Collection;

class StrategicMatrixService
{
    public const RESULTADOS = ['mefi', 'mefe'];

    public const TIPOS = ['mefi' => ['fortaleza', 'debilidad'], 'mefe' => ['oportunidad', 'amenaza']];

    private const PROMEDIO = 2.5;

    private const TOLERANCIA_PESOS = 0.005;

    private const NOMBRE = ['fortaleza' => 'Fortalezas', 'debilidad' => 'Debilidades', 'oportunidad' => 'Oportunidades', 'amenaza' => 'Amenazas'];

    private const FUENTE = 'Elaboración propia con base en el análisis estratégico del plan.';

    /** @return array{mefi: ?array, mefe: ?array, faltantes: array, alertas: array} */
    public function compute(Collection $rows): array
    {
        $result = ['mefi' => null, 'mefe' => null, 'faltantes' => [], 'alertas' => []];
        $factors = $rows->where('grupo', 'factor');

        foreach (self::TIPOS as $matrix => $types) {
            $own = $factors->filter(fn ($row) => in_array($this->type($row->subgrupo), $types, true))->values();
            if ($own->isEmpty()) {
                $result['faltantes'][$matrix][] = 'Faltan los factores de la matriz con su peso.';
                continue;
            }

            $missing = [];
            foreach ($own as $row) {
                if ($row->valor === null) {
                    $missing[] = "Falta el peso de «{$row->concepto}».";
                }
                if ($row->cantidad === null) {
                    $missing[] = "Falta la calificación de «{$row->concepto}».";
                }
            }
            if ($missing) {
                $result['faltantes'][$matrix] = $missing;
                continue;
            }

            // Primero las fortalezas (u oportunidades) y luego las debilidades (o amenazas), en el orden de la respuesta
            $list = [];
            foreach ($types as $type) {
                foreach ($own->filter(fn ($row) => $this->type($row->subgrupo) === $type) as $row) {
                    $list[] = [
                        'concepto' => mb_strtoupper(mb_substr($row->concepto, 0, 1)) . mb_substr($row->concepto, 1),
                        'tipo' => $type,
                        'peso' => (float) $row->valor,
                        'calificacion' => (float) $row->cantidad,
                        'ponderado' => (float) $row->valor * (float) $row->cantidad,
                    ];
                }
            }

            $weights = array_sum(array_column($list, 'peso'));
            $total = array_sum(array_column($list, 'ponderado'));
            $subtotals = [];
            foreach ($types as $type) {
                $subtotals[$type] = array_sum(array_column(array_filter($list, fn ($f) => $f['tipo'] === $type), 'ponderado'));
            }

            $result[$matrix] = [
                'factores' => $list,
                'suma_pesos' => $weights,
                'subtotales' => $subtotals,
                'total' => $total,
                'sobre_promedio' => $total > self::PROMEDIO,
            ];

            if (abs($weights - 1) > self::TOLERANCIA_PESOS) {
                $result['alertas'][] = ['clave' => "{$matrix}_pesos", 'resultado' => $matrix, 'mensaje' => sprintf('Los pesos de la matriz %s suman %s; deben sumar 1. Corrígelos con «Modificar respuesta».', strtoupper($matrix), $this->n($weights))];
            }
            foreach ($list as $f) {
                if ($f['calificacion'] < 1 || $f['calificacion'] > 4) {
                    $result['alertas'][] = ['clave' => "{$matrix}_escala", 'resultado' => $matrix, 'mensaje' => "La calificación de «{$f['concepto']}» debe estar entre 1 y 4."];
                } elseif ($matrix === 'mefi' && (($f['tipo'] === 'fortaleza' && $f['calificacion'] < 3) || ($f['tipo'] === 'debilidad' && $f['calificacion'] > 2))) {
                    $result['alertas'][] = ['clave' => 'mefi_calificacion', 'resultado' => 'mefi', 'mensaje' => "«{$f['concepto']}» es una {$f['tipo']} y tiene calificación {$this->n($f['calificacion'], 0)}: las fortalezas se califican con 3 o 4 y las debilidades con 1 o 2."];
                }
            }
        }

        return $result;
    }

    public function facts(string $matrix, array $m): string
    {
        $data = $m[$matrix];
        $lines = [];
        foreach ($data['factores'] as $f) {
            $lines[] = ucfirst($f['tipo']) . " «{$f['concepto']}»: peso {$this->n($f['peso'])} × calificación {$this->n($f['calificacion'], 0)} = {$this->n($f['ponderado'])}";
        }
        $lines[] = 'Suma de los pesos: ' . $this->n($data['suma_pesos']);
        foreach ($data['subtotales'] as $type => $subtotal) {
            $lines[] = 'Subtotal de ' . mb_strtolower(self::NOMBRE[$type]) . ': ' . $this->n($subtotal);
        }
        $lines[] = 'Total ponderado: ' . $this->n($data['total']) . ' (el promedio de la escala es 2.50; ' . ($data['sobre_promedio'] ? 'está por encima' : 'no supera el promedio') . ')';
        $lines[] = $matrix === 'mefi'
            ? 'Interpretación: un total mayor que 2.50 indica una posición interna fuerte; menor o igual, una posición interna débil.'
            : 'Interpretación: un total mayor que 2.50 indica que el negocio responde bien a las oportunidades y amenazas del entorno; menor o igual, que su respuesta es débil.';

        return implode("\n", $lines);
    }

    public function table(string $matrix, array $m): array
    {
        $data = $m[$matrix];
        $rows = [];
        foreach ($data['subtotales'] as $type => $subtotal) {
            $rows[] = [self::NOMBRE[$type], '', '', ''];
            foreach (array_filter($data['factores'], fn ($f) => $f['tipo'] === $type) as $f) {
                $rows[] = [$f['concepto'], $this->n($f['peso']), $this->n($f['calificacion'], 0), $this->n($f['ponderado'])];
            }
            $rows[] = ['Subtotal de ' . mb_strtolower(self::NOMBRE[$type]), '', '', $this->n($subtotal)];
        }
        $rows[] = ['Total', $this->n($data['suma_pesos']), '', $this->n($data['total'])];

        return [
            'title' => $matrix === 'mefi' ? 'Matriz de evaluación de factores internos (MEFI)' : 'Matriz de evaluación de factores externos (MEFE)',
            'columns' => ['Factor', 'Peso', 'Calificación', 'Peso ponderado'],
            'rows' => $rows,
            'source' => self::FUENTE,
        ];
    }

    public function fallback(string $matrix, array $m): string
    {
        $data = $m[$matrix];
        [$first, $second] = array_keys($data['subtotales']);

        return $matrix === 'mefi'
            ? "La matriz MEFI da un total ponderado de {$this->n($data['total'])}: las fortalezas aportan {$this->n($data['subtotales'][$first])} y las debilidades {$this->n($data['subtotales'][$second])}. " . ($data['sobre_promedio'] ? 'Al superar el promedio de 2.50, la posición interna del negocio es fuerte.' : 'Al no superar el promedio de 2.50, la posición interna del negocio es débil y conviene atender las debilidades.')
            : "La matriz MEFE da un total ponderado de {$this->n($data['total'])}: las oportunidades aportan {$this->n($data['subtotales'][$first])} y las amenazas {$this->n($data['subtotales'][$second])}. " . ($data['sobre_promedio'] ? 'Al superar el promedio de 2.50, el negocio responde bien a su entorno.' : 'Al no superar el promedio de 2.50, la respuesta del negocio a su entorno es débil.');
    }

    // "Fortalezas", "F" o "fortaleza" → fortaleza
    private function type(?string $subgroup): ?string
    {
        $key = mb_strtolower(trim((string) $subgroup));
        foreach (['fortaleza', 'debilidad', 'oportunidad', 'amenaza'] as $type) {
            if ($key === mb_substr($type, 0, 1) || str_starts_with($key, mb_substr($type, 0, 5))) {
                return $type;
            }
        }

        return null;
    }

    private function n(float $value, int $decimals = 2): string
    {
        return number_format($value, $decimals, '.', ' ');
    }
}
