<?php

namespace App\Services\Modification;

use App\Models\FinancialData;
use App\Models\UserAnswers;
use App\Services\CalculationService;
use App\Services\Finance\FinancialEngineService;
use App\Services\Finance\FinancialResultsService;
use App\Services\Finance\MarketResultsService;
use App\Services\TableTemplateService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class PlanChangeService
{
    // Resultados financieros que tienen pregunta calculada (los de mercado están en MarketResultsService::RESULTADOS)
    public const RESULTADOS_FINANCIEROS = [
        'clasificacion_costos', 'punto_equilibrio', 'estado_resultados', 'balance_general',
        'flujo_caja', 'rentabilidad', 'ratios', 'escenarios', 'sensibilidad', 'viabilidad',
    ];

    // Campos de una fila que son el dato (no su estado, orden ni origen)
    private const CAMPOS = [
        'subgrupo', 'concepto', 'valor', 'texto', 'cantidad', 'unidad', 'frecuencia',
        'periodo', 'vida_util_anios', 'tasa', 'plazo_meses', 'gracia_meses',
    ];

    // Cifras demasiado comunes para buscarlas en los textos ("año 1", "2 personas"): solo cuentan si son montos
    private const CIFRA_MINIMA = 10;

    public function __construct(
        private FinancialEngineService $engine,
        private FinancialResultsService $results,
        private MarketResultsService $market,
        private TableTemplateService $tables,
        private CalculationService $calculator,
    ) {
    }

    /**
     * Foto del plan con unas filas: sus datos, las cifras de cada resultado y las tablas que salen de los datos.
     * Se toma antes y después del cambio.
     */
    public function snapshot(Collection $rows): array
    {
        $calculation = $this->engine->compute($rows);
        $r = $calculation['resultados'];
        $m = $this->market->compute($rows);

        $results = [];
        foreach (self::RESULTADOS_FINANCIEROS as $key) {
            $results[$key] = $r ? $this->results->facts($key, $r, $rows) : null;
        }
        foreach (MarketResultsService::RESULTADOS as $key) {
            $results[$key] = empty($m[$key]) ? null : $this->market->facts($key, $m);
        }

        $tables = [];
        foreach (TableTemplateService::DE_DATOS as $template) {
            $tables[$template] = $this->tables->dataTable($template, $rows);
        }

        return [
            'datos' => $this->dataOf($rows),
            'resultados' => $results,
            'tablas' => $tables,
            'completo' => $calculation['completo'],
        ];
    }

    /**
     * Diferencias entre dos fotos.
     *
     * @return array{datos: array, coinciden: array, resultados: array, tablas: string[], completo: bool}
     */
    public function compare(array $before, array $after): array
    {
        $data = $this->dataChanges($before['datos'], $after['datos']);

        return [
            'datos' => $data,
            'coinciden' => $this->sameValueData($data, $after['datos']),
            'resultados' => $this->resultChanges($before['resultados'], $after['resultados']),
            'tablas' => array_values(array_filter(
                TableTemplateService::DE_DATOS,
                fn ($template) => ($before['tablas'][$template] ?? null) != ($after['tablas'][$template] ?? null)
            )),
            // Si el cambio deja el cálculo incompleto (se borró un dato que hacía falta), no se puede propagar
            'completo' => $after['completo'] || !$before['completo'],
        ];
    }

    /**
     * Partes ya desarrolladas que dependen de los cambios.
     *
     * @param array $answers [['question_id' => int, 'role' => ?array, 'text' => string], ...] respuestas guardadas
     * @return array{calculadas: int[], tablas: int[], menciones: array<int, string[]>}
     */
    public function impact(array $changes, array $answers, int $modifiedQuestionId): array
    {
        $changedResults = array_column($changes['resultados'], 'resultado');
        $searches = $this->oldValues($changes);
        $impact = ['calculadas' => [], 'tablas' => [], 'menciones' => []];

        foreach ($answers as $answer) {
            $id = (int) $answer['question_id'];
            $role = $answer['role'] ?? [];

            if (in_array($role['calcula'] ?? null, $changedResults, true)) {
                $impact['calculadas'][] = $id;
            }
            if (in_array($role['tabla'] ?? null, $changes['tablas'], true)) {
                $impact['tablas'][] = $id;
            }

            // Textos que escriben un valor anterior. Las calculadas se rehacen completas y la modificada ya tiene el nuevo
            if ($id === $modifiedQuestionId || isset($role['calcula'])) {
                continue;
            }
            $found = $this->mentions((string) $answer['text'], $searches);
            if ($found) {
                $impact['menciones'][$id] = $found;
            }
        }

        return $impact;
    }

    // Respuestas guardadas de la conversación con su rol, en el formato de impact()
    public function answers(int $conversationId): array
    {
        return UserAnswers::query()
            ->join('questions', 'questions.id', '=', 'user_answers.question_id')
            ->where('user_answers.conversation_id', $conversationId)
            ->whereNotNull('user_answers.answer_text')
            ->where('user_answers.answer_text', '!=', '')
            ->get(['user_answers.question_id', 'user_answers.answer_text', 'questions.financial_role', 'questions.question_text'])
            ->map(fn ($row) => [
                'question_id' => (int) $row->question_id,
                'role' => is_array($row->financial_role) ? $row->financial_role : json_decode((string) $row->financial_role, true),
                'text' => (string) $row->answer_text,
                'question' => (string) $row->question_text,
            ])
            ->all();
    }

    // ======================================================================

    // Datos por fila (la extracción conserva el id de la fila cuando actualiza un dato)
    private function dataOf(Collection $rows): array
    {
        $products = $rows->where('grupo', 'producto')->pluck('concepto', 'id');
        $data = [];

        foreach ($rows as $row) {
            $fields = [];
            foreach (self::CAMPOS as $field) {
                $value = $row->{$field};
                if ($value === null || $value === '') {
                    continue;
                }
                $fields[$field] = is_numeric($value) && $field !== 'concepto' ? round((float) $value, 4) : (string) $value;
            }

            $data[$row->id] = [
                'grupo' => $row->grupo,
                'etiqueta' => $this->label($row, $products[$row->parent_id] ?? null),
                'campos' => $fields,
            ];
        }

        return $data;
    }

    // "Vaso de jugo 500 ml", "Ventas de Vaso de jugo 500 ml (mes 3)", "participacion (año 2)"
    private function label(FinancialData $row, ?string $product): string
    {
        $label = $row->grupo === 'venta' && $product ? "Ventas de {$product}" : (string) $row->concepto;
        if ($row->grupo !== 'venta' && $product) {
            $label .= " de {$product}";
        }
        if ($row->periodo) {
            $label .= $row->grupo === 'venta' ? " (mes {$row->periodo})" : " (año {$row->periodo})";
        }

        return $label;
    }

    private function dataChanges(array $before, array $after): array
    {
        $changes = [];

        foreach ($before + $after as $id => $row) {
            $old = $before[$id]['campos'] ?? null;
            $new = $after[$id]['campos'] ?? null;

            if ($old === null || $new === null) {
                $changes[] = [
                    'fila' => $id, 'grupo' => $row['grupo'], 'dato' => $row['etiqueta'],
                    'tipo' => $old === null ? 'agregado' : 'quitado', 'antes' => $old, 'despues' => $new,
                ];
                continue;
            }

            foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $field) {
                if (($old[$field] ?? null) !== ($new[$field] ?? null)) {
                    $changes[] = [
                        'fila' => $id, 'grupo' => $row['grupo'], 'dato' => $after[$id]['etiqueta'], 'tipo' => 'cambiado',
                        'campo' => $field, 'antes' => $old[$field] ?? null, 'despues' => $new[$field] ?? null,
                    ];
                }
            }
        }

        return $changes;
    }

    // Datos que no cambiaron y valen lo mismo que el valor anterior de un dato cambiado (población 12 000 y
    // mercado potencial 12 000): en un texto, esa cifra puede referirse a cualquiera de los dos
    private function sameValueData(array $changes, array $after): array
    {
        $old = [];
        $changedRows = [];
        foreach ($changes as $change) {
            $changedRows[$change['fila']] = true;
            if ($change['tipo'] === 'cambiado' && (is_float($change['antes']) || is_int($change['antes'])) && $change['antes'] != 0) {
                $old[] = (float) $change['antes'];
            }
        }

        $same = [];
        foreach ($after as $id => $row) {
            $value = $row['campos']['valor'] ?? null;
            if (isset($changedRows[$id]) || !is_numeric($value)) {
                continue;
            }
            foreach ($old as $number) {
                if (abs((float) $value - $number) < 0.005) {
                    $same[] = ['dato' => $row['etiqueta'], 'valor' => (float) $value];
                    break;
                }
            }
        }

        return $same;
    }

    // Resultados con alguna cifra distinta, y las cifras que dejaron de estar (para buscarlas en los textos)
    private function resultChanges(array $before, array $after): array
    {
        $changes = [];

        foreach ($before + $after as $key => $_) {
            $old = $before[$key] ?? null;
            $new = $after[$key] ?? null;
            if ($old === $new) {
                continue;
            }

            $changes[] = [
                'resultado' => $key,
                'antes' => $old,
                'despues' => $new,
                'cifras_anteriores' => array_values(array_diff($this->figures((string) $old), $this->figures((string) $new))),
            ];
        }

        return $changes;
    }

    // Cifras tal como las escribe el sistema: "1 069", "6 408.81", "23.13"
    private function figures(string $text): array
    {
        preg_match_all('/(?<![\d.])\d{1,3}(?: \d{3})*(?:\.\d+)?(?![\d])/u', $text, $matches);

        return array_values(array_unique($matches[0]));
    }

    // Valores anteriores que se buscan en los textos: cifras y textos de los datos cambiados, y cifras de resultados
    public function oldValues(array $changes): array
    {
        $numbers = [];
        $texts = [];

        foreach ($changes['datos'] as $change) {
            $values = $change['tipo'] === 'cambiado' ? [$change['campo'] => $change['antes']] : ($change['antes'] ?? []);
            foreach ($values as $field => $value) {
                if (is_float($value) || is_int($value)) {
                    $numbers[] = (float) $value;
                } elseif (is_string($value) && in_array($field, ['concepto', 'texto'], true) && mb_strlen($value) >= 4) {
                    $texts[] = $value;
                }
            }
        }
        foreach ($changes['resultados'] as $change) {
            foreach ($change['cifras_anteriores'] as $figure) {
                $numbers[] = (float) str_replace(' ', '', $figure);
            }
        }

        // Los textos (sobre todo los de la Fase 2) suelen redondear: "S/ 44 866" es también el VAN anterior de 44 866.28
        foreach ($numbers as $number) {
            if (abs($number) >= self::CIFRA_MINIMA && floor($number) != $number) {
                $numbers[] = round($number);
            }
        }

        return [
            'cifras' => array_values(array_unique(array_filter($numbers, fn ($n) => $n != 0))),
            'textos' => array_values(array_unique($texts)),
        ];
    }

    public function mentions(string $text, array $searches): array
    {
        $found = [];
        $plain = Str::lower(Str::ascii($text));

        foreach ($searches['cifras'] as $number) {
            // Una cifra chica solo cuenta como monto o porcentaje ("S/ 6", "4 %"), no como "6 meses" o "año 2";
            // y "S/ 6" no es el inicio de "S/ 6 408.81"
            $n = preg_quote($this->plainNumber($number), '/');
            $hit = abs($number) >= self::CIFRA_MINIMA
                ? $this->calculator->appearsIn($number, $text)
                : (bool) preg_match('/S\/\.?\s*' . $n . '(?:\.0+)?(?![\d]|[.,]\d|\s\d{3})|(?<![\d.,])' . $n . '(?:\.0+)?\s*%/u', $text);
            if ($hit) {
                $found[] = $this->plainNumber($number);
            }
        }
        foreach ($searches['textos'] as $value) {
            if (str_contains($plain, Str::lower(Str::ascii($value)))) {
                $found[] = $value;
            }
        }

        return array_values(array_unique($found));
    }

    private function plainNumber(float $value): string
    {
        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }
}
