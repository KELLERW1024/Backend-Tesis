<?php

namespace App\Services\Finance;

use App\Models\FinancialData;
use App\Models\ThesisContext;
use Illuminate\Support\Collection;

class FinancialEngineService
{
    public const GRUPOS = [
        'producto', 'venta', 'insumo', 'costo_variable', 'costo_fijo', 'puesto',
        'activo', 'preoperativo', 'garantia', 'aporte', 'prestamo', 'parametro', 'factor', 'comision', 'promocion', 'inventario',
    ];

    // Grupos que pertenecen a un producto (parent_id)
    public const GRUPOS_DE_PRODUCTO = ['venta', 'insumo', 'costo_variable'];

    // Parámetros de texto y sus valores permitidos; los demás son numéricos
    public const PARAMETROS_TEXTO = [
        'regimen_tributario' => ['SIN_RUC', 'NRUS', 'RER', 'MYPE', 'GENERAL'],
        'regimen_laboral' => ['SIN_PLANILLA', 'MICRO', 'MICRO_SIS', 'PEQUENA', 'GENERAL'],
        'tipo_tasa' => ['WACC', 'COK'],
        'tipo_empresa' => ['PERSONA_NATURAL', 'EIRL', 'SRL', 'SAC', 'SA'],
        'actividad' => ['INDUSTRIA', 'PESCA', 'TELECOMUNICACIONES', 'COMERCIO', 'RESTAURANTE', 'MINERIA', 'OTRA'],
    ];

    public const PARAMETROS_NUMERO = [
        'ventas_afectas_igv', 'precio_incluye_igv', 'costo_capital_propio', 'tasa_descuento', 'horizonte_anios', 'meses_capital_trabajo',
        'crecimiento_ventas', 'aumento_precio', 'inflacion_costos', 'recuperar_residual', 'ventas_almacenables', 'capacidad_ampliada', 'merma', 'ventas_credito', 'detraccion_tasa', 'ventas_detraccion', 'ventas_dolares', 'compras_dolares', 'variacion_tipo_cambio', 'ventas_exportacion', 'participacion_trabajadores', 'reparto_utilidades', 'dias_cobro', 'compras_credito', 'dias_pago',
        ...self::PARAMETROS_ESCENARIO,
        ...MarketResultsService::PARAMETROS,
        'uit', 'rmv', 'igv', 'essalud', 'sis_microempresa', 'ir_mype_tramo1', 'ir_general', 'rer_tasa',
        'nrus_cuota1', 'nrus_cuota2', 'nrus_tope_anual', 'nrus_tope_mensual', 'rer_tope_anual', 'mype_tope_uit', 'vida_ley', 'dividendos',
        'capm_tasa_libre', 'capm_beta', 'capm_prima_mercado', 'capm_riesgo_pais',
    ];

    // Supuestos de los escenarios: variación en porcentaje, con signo (−20 = las ventas bajan 20 %). Opcionales
    public const PARAMETROS_ESCENARIO = [
        'escenario_pesimista_ventas', 'escenario_pesimista_costos', 'escenario_optimista_ventas', 'escenario_optimista_costos',
    ];

    // Nombres de los parámetros para los mensajes de faltantes
    private const ETIQUETAS = [
        'ventas_afectas_igv' => 'si tus ventas están afectas al IGV',
        'precio_incluye_igv' => 'si el precio incluye IGV',
        'costo_capital_propio' => 'el costo del capital propio (con él se calcula la tasa de descuento)',
        'regimen_tributario' => 'el régimen tributario',
        'regimen_laboral' => 'el régimen laboral',
        'tipo_tasa' => 'el tipo de tasa de descuento (WACC o COK)',
        'tasa_descuento' => 'la tasa de descuento',
        'horizonte_anios' => 'el horizonte de evaluación',
    ];

    public function __construct(private BusinessFinancialModel $model = new BusinessFinancialModel())
    {
    }

    public function rows(int $conversationId): Collection
    {
        return FinancialData::where('conversation_id', $conversationId)
            ->orderBy('grupo')->orderBy('orden')->orderBy('id')
            ->get();
    }

    /**
     * Calcula con las filas de la tesis. $overrides permite la vista previa sin guardar: [id de fila => [campo => valor]].
     *
     * @return array{completo: bool, faltantes: array, resultados: ?array}
     */
    public function compute(Collection $rows, array $overrides = []): array
    {
        $rows = $rows->map(function (FinancialData $row) use ($overrides) {
            if (!isset($overrides[$row->id])) {
                return $row;
            }
            $copy = clone $row;
            $copy->fill(array_intersect_key($overrides[$row->id], array_flip($row->getFillable())));

            return $copy;
        });

        // Un activo o un puesto con 0 escrito por el estudiante (un bien propio que no valoriza, el titular sin
        // sueldo) no es un dato faltante: no entra al cálculo y se declara, porque la rentabilidad sale más alta
        [$zero, $rows] = $rows->partition(fn ($row) => in_array($row->grupo, ['activo', 'puesto'], true)
            && $row->valor !== null && abs((float) $row->valor) < 0.005);

        [$input, $map] = $this->buildInput($rows);
        $result = $this->model->compute($input);

        // Un dato sin su monto (o una cifra descartada al verificar la extracción) no se calcula como 0: se pide
        $missingAmounts = $this->missingAmounts($rows);
        $complete = $result['completo'] && !$missingAmounts;
        if ($complete) {
            $result['alertas'] = [
                ...($result['alertas'] ?? []),
                ...$this->zeroValueAlerts($zero),
                ...$this->marketConsistencyAlerts($input, $this->lastMarket),
            ];
        }

        return [
            'completo' => $complete,
            'faltantes' => [...$this->translateMissing($result['faltantes'], $map), ...$missingAmounts],
            'resultados' => $complete ? $result : null,
        ];
    }

    // Resultados del estudio de mercado del último buildInput (para comparar con las ventas del plan)
    private ?array $lastMarket = null;

    /**
     * Una sola fuente de cada cifra: si la meta de ventas y el crecimiento del plan no son los de la demanda del
     * estudio de mercado, el texto debe presentarlos como cifras distintas y explicar la diferencia (no mezclarlas)
     */
    private function marketConsistencyAlerts(array $input, ?array $market): array
    {
        $alerts = [];
        $n = fn (float $v, int $d = 0) => number_format($v, $d, '.', ' ');
        $unit = (string) ($market['unidad'] ?? 'unidades');

        // Meta del año 1 menor que la demanda objetivo (la mayor ya la avisa el estudio de mercado)
        $sales = (float) ($market['ventas_anio1'] ?? 0);
        $demand = (float) ($market['demanda']['anios'][0]['unidades'] ?? $market['demanda']['anios'][0]['clientes'] ?? 0);
        if ($sales > 0 && $demand > 0 && $sales < $demand * 0.98) {
            $alerts[] = [
                'clave' => 'meta_bajo_demanda',
                'mensaje' => sprintf(
                    'La meta de ventas del año 1 (%s %s) es el %s %% de la demanda objetivo del estudio de mercado (%s %s). Son cifras distintas: la demanda es lo que el negocio podría captar y la meta, lo que planea vender; cada una se cita con su nombre.',
                    $n($sales), $unit, $n(100 * $sales / $demand, 1), $n($demand), $unit
                ),
            ];
        }

        // Crecimiento de las ventas indicado por el estudiante distinto del de la demanda proyectada
        $params = $input['parametros'] ?? [];
        $demandGrowth = $market ? $this->demandGrowth($market) : null;
        if (empty($params['crecimiento_segun_demanda']) && array_key_exists('crecimiento_ventas', $params) && $demandGrowth) {
            $given = $params['crecimiento_ventas'];
            $givenAvg = is_array($given) ? (count($given) ? array_sum(array_map('floatval', $given)) / count($given) : 0.0) : (float) $given;
            $demandAvg = array_sum($demandGrowth) / count($demandGrowth);
            if (abs($givenAvg - $demandAvg) >= 0.005) {
                $alerts[] = [
                    'clave' => 'crecimiento_distinto_demanda',
                    'mensaje' => sprintf(
                        'Las ventas del plan crecen %s %% al año, pero la demanda proyectada del estudio de mercado crece en promedio %s %% al año. La diferencia debe explicarse (por ejemplo, por la capacidad del negocio o por prudencia), o usar el mismo ritmo.',
                        $n(100 * $givenAvg, 1), $n(100 * $demandAvg, 1)
                    ),
                ];
            }
        }

        return $alerts;
    }

    // Avisos de lo que quedó fuera del cálculo por valer 0 (van al texto de resultados, no solo a la ventana)
    private function zeroValueAlerts(Collection $zero): array
    {
        $names = fn (string $group) => $zero->where('grupo', $group)->pluck('concepto')->map(fn ($c) => trim((string) $c))->filter()->unique()->values()->all();
        $list = fn (array $items) => count($items) > 1 ? implode(', ', array_slice($items, 0, -1)) . ' y ' . end($items) : ($items[0] ?? '');
        $alerts = [];

        if ($assets = $names('activo')) {
            $alerts[] = [
                'clave' => 'bienes_sin_valor',
                'mensaje' => sprintf(
                    'Los bienes propios que usa el negocio (%s) no se valorizaron: la inversión no incluye su valor ni su depreciación, por eso la rentabilidad (VAN, TIR y recuperación) sale más alta de lo que sería si se contara lo que valen o lo que costaría alquilarlos.',
                    $list($assets)
                ),
            ];
        }
        if ($people = $names('puesto')) {
            $alerts[] = [
                'clave' => 'trabajo_sin_pago',
                'mensaje' => sprintf(
                    '%s no tendrá remuneración: la utilidad incluye el pago por su trabajo, que el plan no descuenta como costo.',
                    $list($people)
                ),
            ];
        }

        return $alerts;
    }

    // Filas sin el monto, la tasa o el plazo que necesitan para calcular (los activos y productos ya los revisa el modelo)
    private function missingAmounts(Collection $rows): array
    {
        $missing = [];
        foreach ($rows as $row) {
            $needs = match ($row->grupo) {
                'costo_fijo', 'preoperativo', 'garantia', 'aporte', 'costo_variable' => ['valor' => 'Falta el monto.'],
                'comision' => ['valor' => 'Falta el porcentaje de la comisión.'],
                'promocion' => $row->periodo ? [] : ['valor' => 'Falta el porcentaje de descuento de la promoción.'],
                'puesto' => ['valor' => 'Falta la remuneración.'] + ($row->frecuencia === 'hora' ? ['horas_dia' => 'Faltan las horas de trabajo al día.'] : []),
                'inventario' => ['valor' => 'Falta el monto del inventario inicial.'],
                // Sin plazo se propone uno (se declara); un préstamo sin intereses lleva tasa 0
                'prestamo' => ['valor' => 'Falta el monto del préstamo.', 'tasa' => 'Falta la tasa (TEA) del préstamo; si no cobra intereses, escribe 0.'],
                default => [],
            };

            foreach ($needs as $field => $message) {
                if ($row->{$field} === null) {
                    $missing[] = ['clave' => "{$row->grupo}.{$row->id}.{$field}", 'fila' => $row->id, 'campo' => $field, 'mensaje' => $message];
                }
            }
        }

        return $missing;
    }

    /**
     * Filas de la tabla → datos de entrada del modelo. También devuelve qué fila corresponde a cada posición,
     * para señalar en la pantalla la fila de un dato faltante.
     *
     * @return array{0: array, 1: array}
     */
    public function buildInput(Collection $rows): array
    {
        $byGroup = $rows->groupBy('grupo');
        $children = $rows->whereNotNull('parent_id')->groupBy('parent_id');
        $map = ['productos' => [], 'activos' => []];

        $productRows = $byGroup->get('producto', collect())->values();
        $shares = $this->salesShares($productRows, $children, $byGroup->get('venta', collect())->whereNull('parent_id'));

        $credit = $this->productCredit($rows, $productRows);

        $products = [];
        foreach ($productRows as $i => $product) {
            $own = $children->get($product->id, collect());

            $sales = array_fill(0, 12, 0.0);
            foreach ($own->where('grupo', 'venta') as $sale) {
                if ($sale->periodo >= 1 && $sale->periodo <= 12) {
                    $sales[$sale->periodo - 1] += (float) $sale->cantidad;
                }
            }
            // Sin ventas propias: su parte de las ventas totales del negocio
            $share = $shares['partes'][$product->id] ?? null;
            if ($share !== null) {
                $sales = array_map(fn ($month) => round($month * $share, 2), $shares['totales']);
            }

            $entry = [
                'concepto' => $product->concepto,
                'unidad' => $product->unidad ?: 'unidad',
                'precio' => (float) $product->valor,
                'ventas' => $sales,
                // Hay ventas totales, pero falta qué parte de ellas es de este producto
                'falta_reparto' => in_array($product->id, $shares['sin_parte'], true),
            ];
            // Crédito solo para un producto o tipo de cliente ("las empresas pagan a 30 días"): su parte al crédito
            if ($credit && $credit['producto'] === $product->id) {
                $entry['ventas_credito'] = $credit['valor'];
            }

            // Costo variable por unidad: por insumos o por costos mensuales. Un insumo sin cantidad es su costo
            // por unidad de producto ("shampoo S/ 0.50 por corte"): cuenta una vez
            $inputs = $own->where('grupo', 'insumo')->filter(fn ($row) => $row->valor !== null);
            $monthly = $own->where('grupo', 'costo_variable')->filter(fn ($row) => $row->valor !== null);

            if ($inputs->isNotEmpty()) {
                $entry['insumos'] = $inputs->map(fn ($row) => ['concepto' => $row->concepto, 'valor' => (float) $row->valor, 'cantidad' => (float) ($row->cantidad ?? 1), 'igv' => $row->igv])->values()->all();
            } elseif ($monthly->isNotEmpty()) {
                $entry['costos_variables_mensuales'] = $monthly->map(fn ($row) => ['concepto' => $row->concepto, 'valor' => (float) $row->valor, 'igv' => $row->igv])->values()->all();
                // Unidades a las que corresponde ese costo mensual; si no se indicó, las del mes de mayor venta
                $entry['unidades_referencia'] = (float) ($monthly->max('cantidad') ?: max($sales));
            }

            $products[] = $entry;
            $map['productos'][$i] = $product->id;
        }

        $fixed = $byGroup->get('costo_fijo', collect())->map(fn ($row) => [
            'concepto' => $row->concepto,
            'valor' => (float) $row->valor,
            'frecuencia' => $row->frecuencia ?: 'mensual',
            'subgrupo' => $row->subgrupo,
            'igv' => $row->igv,
        ])->values()->all();

        // Pago por mes, por día o por hora; sin días al mes, los días que atiende el negocio (o 26)
        $openDays = $byGroup->get('parametro', collect())->firstWhere('concepto', 'dias_atencion_mes')?->valor;
        $positions = $byGroup->get('puesto', collect())->map(function ($row) use ($openDays) {
            $byTime = in_array($row->frecuencia, ['dia', 'hora'], true);
            $days = $row->dias_mes ?: ($byTime ? ($openDays ?: FinancialFormulas::DIAS_TRABAJO_MES) : null);

            return [
                'concepto' => $row->concepto,
                'sueldo' => (float) (FinancialFormulas::monthlyPay((float) $row->valor, $row->frecuencia, $row->horas_dia, $days) ?? 0),
                'cantidad' => (float) ($row->cantidad ?: 1),
                'horas_dia' => $row->horas_dia,
                // Año desde el que se contrata (periodo): vacío = desde el inicio
                'desde_anio' => (int) ($row->periodo ?: 1) ?: 1,
                'pago' => $byTime ? [
                    'tarifa' => (float) $row->valor,
                    'frecuencia' => $row->frecuencia,
                    'horas_dia' => $row->horas_dia,
                    'dias_mes' => (float) $days,
                    'dias_propuestos' => !$row->dias_mes,
                ] : null,
            ];
        })->values()->all();

        $assets = [];
        foreach ($byGroup->get('activo', collect())->values() as $i => $row) {
            $assets[] = [
                'concepto' => $row->concepto,
                'valor' => (float) $row->valor,
                'cantidad' => (float) ($row->cantidad ?: 1),
                // Sin vida útil se toma la de su tipo de bien (tabla de SUNAT) y se declara como supuesto
                'vida_util' => $row->vida_util_anios ?: FinancialFormulas::defaultUsefulLife($row->concepto),
                'vida_util_propuesta' => !$row->vida_util_anios,
                'igv' => $row->igv,
                // Año en que se compra (periodo): vacío = antes de empezar
                'anio_compra' => $row->periodo ?: 1,
                // Aporte en bienes: el activo lo entrega un socio (texto "aporte")
                'aporte' => $row->texto === 'aporte',
            ];
            $map['activos'][$i] = $row->id;
        }

        $simple = fn (string $group) => $byGroup->get($group, collect())
            ->map(fn ($row) => ['concepto' => $row->concepto, 'valor' => (float) $row->valor])->values()->all();

        $loans = $byGroup->get('prestamo', collect())->map(fn ($row) => [
            'concepto' => $row->concepto,
            'monto' => (float) $row->valor,
            'tea' => (float) $row->tasa / 100,
            'plazo_meses' => (int) ($row->plazo_meses ?: BusinessFinancialModel::DEFAULT_PLAZO_MESES),
            'plazo_propuesto' => !$row->plazo_meses,
            'gracia_meses' => (int) $row->gracia_meses,
            // Año en que se recibe y se usa (periodo): vacío = al empezar
            'anio' => (int) ($row->periodo ?: 1) ?: 1,
        ])->values()->all();

        $market = (new MarketResultsService())->compute($rows);
        $this->lastMarket = $market;
        $parameters = $this->parameters($byGroup->get('parametro', collect()), $credit !== null);
        // Negocio en una zona de la Amazonía exonerada del IGV (Ley 27037): si el estudiante no dijo nada del IGV, el
        // valor propuesto es "ventas no afectas" (queda como supuesto, que puede cambiar)
        $conversationId = (int) ($rows->first()?->conversation_id ?? 0);
        if ($conversationId && !isset($parameters['ventas_afectas_igv']) && $this->inExemptZone($conversationId)) {
            $parameters['zona_exonerada_igv'] = true;
        }
        // Sin una tasa de crecimiento de las ventas ("crecerán según la proyección de demanda", o no la dio): las
        // ventas crecen al mismo ritmo que la demanda proyectada del estudio de mercado, no se quedan planas
        $hasGrowth = $byGroup->get('parametro', collect())->contains(fn ($row) => $row->concepto === 'crecimiento_ventas' && $row->valor !== null);
        if (!$hasGrowth && ($fromDemand = $this->demandGrowth($market)) !== null) {
            $parameters['crecimiento_ventas'] = $fromDemand;
            $parameters['crecimiento_segun_demanda'] = true;
        }

        return [[
            'productos' => $products,
            'costos_fijos' => $fixed,
            'puestos' => $positions,
            'activos' => $assets,
            'preoperativos' => $byGroup->get('preoperativo', collect())
                ->map(fn ($row) => ['concepto' => $row->concepto, 'valor' => (float) $row->valor, 'igv' => $row->igv])->values()->all(),
            'garantias' => $simple('garantia'),
            'aportes' => $simple('aporte'),
            'prestamos' => $loans,
            // Comisiones sobre la venta: porcentaje (valor) y parte de las ventas que la paga (cantidad, 100 si no se indica)
            'comisiones' => $byGroup->get('comision', collect())->filter(fn ($row) => $row->valor !== null)->map(fn ($row) => [
                'concepto' => $row->concepto,
                'tasa' => (float) $row->valor / 100,
                'participacion' => $row->cantidad === null ? 1.0 : min(1.0, (float) $row->cantidad / 100),
                'igv' => $row->igv,
            ])->values()->all(),
            // Promociones: descuento (valor, %) y parte de las ventas que lo recibe (cantidad, 100 si no se indica)
            // "1 gratis cada N" (periodo = N): de cada N + 1 unidades se cobran N, un descuento de 1 ÷ (N + 1)
            'promociones' => $byGroup->get('promocion', collect())->filter(fn ($row) => $row->valor !== null || $row->periodo)->map(fn ($row) => [
                'concepto' => $row->concepto,
                'descuento' => $row->valor !== null ? min(1.0, (float) $row->valor / 100) : 1 / ((int) $row->periodo + 1),
                'gratis_cada' => $row->valor === null ? (int) $row->periodo : null,
                'participacion' => $row->cantidad === null ? 1.0 : min(1.0, (float) $row->cantidad / 100),
            ])->values()->all(),
            'inventarios' => $byGroup->get('inventario', collect())->filter(fn ($row) => $row->valor !== null)
                ->map(fn ($row) => ['concepto' => $row->concepto, 'valor' => (float) $row->valor, 'igv' => $row->igv])->values()->all(),
            'parametros' => $parameters,
            'escenarios' => $this->scenarioAssumptions($byGroup->get('parametro', collect())),
            // Capacidad mensual del negocio (de Operaciones), para avisar si las ventas de los años siguientes la superan
            'capacidad_mensual' => $market['capacidad']['capacidad_mensual'] ?? null,
            // Ampliaciones de la capacidad: [año desde el que rige => capacidad mensual total]
            'capacidad_ampliada' => $byGroup->get('parametro', collect())
                ->filter(fn ($row) => $row->concepto === 'capacidad_ampliada' && $row->valor !== null && (int) $row->periodo > 1)
                ->mapWithKeys(fn ($row) => [(int) $row->periodo => (float) $row->valor])->sortKeys()->all(),
        ], $map];
    }

    // Parámetros de la tabla → parámetros del modelo (porcentajes a decimal, 1/0 a sí/no)
    private function parameters(Collection $rows, bool $productCredit = false): array
    {
        $byKey = $rows->groupBy('concepto');
        $number = fn (string $key) => $byKey->get($key)?->first()?->valor;
        $text = fn (string $key) => $byKey->get($key)?->first()?->texto;

        $params = [
            'ventas_afectas_igv' => $number('ventas_afectas_igv') === null ? null : (bool) $number('ventas_afectas_igv'),
            'precio_incluye_igv' => $number('precio_incluye_igv') === null ? null : (bool) $number('precio_incluye_igv'),
            'costo_capital_propio' => $number('costo_capital_propio') === null ? null : $number('costo_capital_propio') / 100,
            // CAPM: tasa libre de riesgo, prima de mercado y riesgo país en %; beta desapalancada del sector
            'capm' => array_filter([
                'tasa_libre' => $number('capm_tasa_libre') === null ? null : $number('capm_tasa_libre') / 100,
                'beta' => $number('capm_beta'),
                'prima_mercado' => $number('capm_prima_mercado') === null ? null : $number('capm_prima_mercado') / 100,
                'riesgo_pais' => $number('capm_riesgo_pais') === null ? null : $number('capm_riesgo_pais') / 100,
            ], fn ($v) => $v !== null),
            'regimen_tributario' => $text('regimen_tributario'),
            'regimen_laboral' => $text('regimen_laboral'),
            'tipo_tasa' => $text('tipo_tasa'),
            'tasa_descuento' => $number('tasa_descuento') === null ? null : $number('tasa_descuento') / 100,
            'horizonte_anios' => $number('horizonte_anios') === null ? null : (int) $number('horizonte_anios'),
            'meses_capital_trabajo' => (float) ($number('meses_capital_trabajo') ?? 0),
            'inflacion_costos' => (float) ($number('inflacion_costos') ?? 0) / 100,
            'recuperar_residual' => $number('recuperar_residual') === null ? true : (bool) $number('recuperar_residual'),
            'ventas_almacenables' => $number('ventas_almacenables') === null ? null : (bool) $number('ventas_almacenables'),
            'merma' => (float) ($number('merma') ?? 0) / 100,
            // Si el crédito es de un producto, va en ese producto y no en todas las ventas
            'ventas_credito' => $productCredit ? 0.0 : (float) ($number('ventas_credito') ?? 0) / 100,
            'detraccion_tasa' => (float) ($number('detraccion_tasa') ?? 0) / 100,
            'ventas_detraccion' => $number('ventas_detraccion') === null ? 1.0 : (float) $number('ventas_detraccion') / 100,
            'ventas_dolares' => (float) ($number('ventas_dolares') ?? 0) / 100,
            'compras_dolares' => (float) ($number('compras_dolares') ?? 0) / 100,
            'variacion_tipo_cambio' => (float) ($number('variacion_tipo_cambio') ?? 0) / 100,
            'ventas_exportacion' => (float) ($number('ventas_exportacion') ?? 0) / 100,
            'participacion_trabajadores' => $number('participacion_trabajadores') === null ? null : (float) $number('participacion_trabajadores') / 100,
            'reparto_utilidades' => (float) ($number('reparto_utilidades') ?? 0) / 100,
            'tipo_empresa' => $text('tipo_empresa'),
            'actividad' => $text('actividad'),
            'dias_cobro' => (float) ($number('dias_cobro') ?? 0),
            'compras_credito' => (float) ($number('compras_credito') ?? 0) / 100,
            'dias_pago' => (float) ($number('dias_pago') ?? 0),
            // Valores de ley guardados en el plan (al confirmar o cambiados por el estudiante); los demás, los vigentes
            'ley' => collect(FinancialFormulas::LEY)->keys()->mapWithKeys(fn ($key) => [$key => $number($key)])->filter(fn ($value) => $value !== null)->all(),
        ];

        // Crecimiento de las ventas y aumento del precio: una fila por año (periodo = 2, 3…) o una sola para todos
        foreach (['crecimiento_ventas', 'aumento_precio'] as $key) {
            $growth = $byKey->get($key, collect());
            $perYear = $growth->whereNotNull('periodo')->sortBy('periodo');
            $values = $perYear->map(fn ($row) => (float) $row->valor / 100)->values()->all();
            // El último valor sigue en los años siguientes: si todos son iguales ("3 % desde el año 2"), es una sola tasa anual
            $params[$key] = $values && count(array_unique($values)) > 1
                ? $values
                : ($values[0] ?? (float) ($growth->first()?->valor ?? 0) / 100);
        }

        // Sin valor, el modelo lo informa como faltante
        return array_filter($params, fn ($value) => $value !== null);
    }

    // Departamentos de la Amazonía donde la venta de bienes y servicios está exonerada del IGV (Ley 27037)
    private const ZONA_EXONERADA = '/(?<![a-z])(loreto|iquitos|nauta|yurimaguas|requena|contamana|caballococha|ucayali|pucallpa|aguaytia|madre de dios|puerto maldonado|amazonas|chachapoyas|bagua|rodriguez de mendoza)(?![a-z])/';

    public function inExemptZone(int $conversationId): bool
    {
        try {
            $text = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii(app(\App\Services\ConversationService::class)->studentWritings($conversationId)));
        } catch (\Throwable $e) {
            return false;
        }

        return (bool) preg_match(self::ZONA_EXONERADA, $text);
    }

    // Crecimiento de cada año (año 2, 3…) según la demanda proyectada: unidades, o clientes si no hay consumo
    private function demandGrowth(array $market): ?array
    {
        $years = $market['demanda']['anios'] ?? [];
        $values = array_map(fn ($y) => (float) ($y['unidades'] ?? $y['clientes'] ?? 0), $years);
        if (count($values) < 2 || in_array(0.0, $values, true)) {
            return null;
        }
        $growth = [];
        for ($i = 1; $i < count($values); $i++) {
            $growth[] = $values[$i] / $values[$i - 1] - 1;
        }

        return $growth;
    }

    /**
     * Ventas al crédito de un solo producto: el parámetro ventas_credito con el nombre del producto en "texto".
     * Devuelve el producto y la parte de SUS ventas que se cobra después (0 a 1), o null si el crédito es general.
     */
    private function productCredit(Collection $rows, Collection $productRows): ?array
    {
        $row = $rows->first(fn ($r) => $r->grupo === 'parametro' && $r->concepto === 'ventas_credito' && $r->valor !== null);
        $name = $this->plain((string) $row?->texto);
        if ($name === '') {
            return null;
        }
        $product = $productRows->first(fn ($p) => $this->plain((string) $p->concepto) === $name)
            ?? $productRows->first(fn ($p) => str_contains($this->plain((string) $p->concepto), $name) || str_contains($name, $this->plain((string) $p->concepto)));

        return $product ? ['producto' => $product->id, 'valor' => max(0.0, min(1.0, (float) $row->valor / 100))] : null;
    }

    private function plain(string $text): string
    {
        // El texto de un parámetro se guarda con guiones bajos ("BIDON_PARA_EMPRESAS")
        return trim(preg_replace('/[\s_]+/', ' ', mb_strtolower(\Illuminate\Support\Str::ascii($text))));
    }

    // Supuestos de los escenarios que dio el estudiante (los que falten, el modelo los toma por defecto)
    private function scenarioAssumptions(Collection $rows): array
    {
        $assumptions = [];
        foreach (['pesimista', 'optimista'] as $name) {
            foreach (['ventas' => 'ventas', 'costos' => 'costo_variable'] as $suffix => $field) {
                $value = $rows->firstWhere('concepto', "escenario_{$name}_{$suffix}")?->valor;
                if ($value !== null) {
                    $assumptions[$name][$field] = (float) $value / 100;
                }
            }
        }

        return $assumptions;
    }

    /**
     * Reparto de las ventas totales del negocio (ventas sin producto) entre los productos que no tienen ventas propias,
     * según la parte de las ventas de cada uno ("cantidad" del producto, en %). Si a uno solo le falta su parte, recibe
     * lo que queda; si falta en más, se piden.
     *
     * @return array{totales: float[], partes: array<int, float>, sin_parte: int[]}
     */
    private function salesShares(Collection $products, Collection $children, Collection $totalSales): array
    {
        $totals = array_fill(0, 12, 0.0);
        foreach ($totalSales as $sale) {
            if ($sale->periodo >= 1 && $sale->periodo <= 12) {
                $totals[$sale->periodo - 1] += (float) $sale->cantidad;
            }
        }
        $result = ['totales' => $totals, 'partes' => [], 'sin_parte' => []];
        if (array_sum($totals) <= 0) {
            return $result;
        }

        $pending = $products->filter(fn ($product) => $children->get($product->id, collect())->where('grupo', 'venta')->isEmpty());
        if ($pending->count() === 1) {
            $result['partes'][$pending->first()->id] = 1.0;

            return $result;
        }

        $given = $pending->filter(fn ($product) => (float) $product->cantidad > 0);
        $without = $pending->reject(fn ($product) => (float) $product->cantidad > 0);
        $sum = $given->sum(fn ($product) => (float) $product->cantidad);
        $parts = $given->mapWithKeys(fn ($product) => [$product->id => (float) $product->cantidad])->all();

        if ($without->count() === 1 && $sum < 100) {
            $parts[$without->first()->id] = 100 - $sum;
        } elseif ($without->isNotEmpty()) {
            $result['sin_parte'] = $without->pluck('id')->all();

            return $result;
        }

        $total = array_sum($parts);
        foreach ($parts as $id => $part) {
            $result['partes'][$id] = $part / $total;
        }

        return $result;
    }

    // Claves del modelo ("productos.0.precio") → mensajes con la fila a completar
    private function translateMissing(array $missing, array $map): array
    {
        return array_map(function (string $key) use ($map) {
            $parts = explode('.', $key);

            if ($parts[0] === 'parametros') {
                return ['clave' => $key, 'fila' => null, 'campo' => $parts[1], 'mensaje' => 'Falta ' . (self::ETIQUETAS[$parts[1]] ?? $parts[1]) . '.'];
            }

            if ($key === 'productos') {
                return ['clave' => $key, 'fila' => null, 'campo' => null, 'mensaje' => 'Falta al menos un producto o servicio con su precio.'];
            }

            $row = $map[$parts[0]][(int) $parts[1]] ?? null;
            $messages = [
                'precio' => 'Falta el precio de este producto.',
                'ventas' => 'Faltan las ventas por mes de este producto.',
                'reparto' => 'Falta qué porcentaje de las ventas totales es de este producto.',
                'costo_variable' => 'Falta el costo variable de este producto (sus insumos o su costo mensual).',
                'vida_util' => 'Falta la vida útil de este activo.',
                'costo' => 'Falta el costo de este activo (si es un bien propio que no quieres valorizar, escribe 0).',
            ];

            // Campo de la fila que se llena en la ventana (ventas y costo variable se agregan como filas del producto)
            $fields = ['precio' => 'valor', 'vida_util' => 'vida_util_anios', 'costo' => 'valor', 'ventas' => 'ventas', 'costo_variable' => 'costo_variable', 'reparto' => 'cantidad'];

            return ['clave' => $key, 'fila' => $row, 'campo' => $fields[$parts[2] ?? ''] ?? null, 'mensaje' => $messages[$parts[2] ?? ''] ?? 'Falta un dato.'];
        }, $missing);
    }

    // Cuántas cifras hay por revisar, cuántas cambiaron en su respuesta y si la tabla está confirmada
    public function status(Collection $rows, int $missingCount): array
    {
        $pending = $rows->where('estado', FinancialData::PROPUESTO)->count();
        $changed = $rows->where('estado', FinancialData::CAMBIO_RESPUESTA)->count();

        return [
            'por_revisar' => $pending,
            'cambios_respuesta' => $changed,
            'faltan' => $missingCount,
            'confirmable' => $rows->isNotEmpty() && $changed === 0 && $missingCount === 0,
        ];
    }

    /**
     * Confirma todas las cifras y guarda el resumen de resultados para la Fase 2 (plan_context.finanzas).
     * Devuelve el cálculo; si falta un dato o hay cambios sin resolver, no confirma.
     */
    public function confirm(int $conversationId): array
    {
        $rows = $this->rows($conversationId);
        $calculation = $this->compute($rows);
        $status = $this->status($rows, count($calculation['faltantes']));

        if (!$status['confirmable']) {
            return ['confirmado' => false, 'calculo' => $calculation, 'estado' => $status];
        }

        FinancialData::where('conversation_id', $conversationId)
            ->where('estado', FinancialData::PROPUESTO)
            ->update(['estado' => FinancialData::CONFIRMADO]);
        $this->freezeLaw($conversationId, $rows);

        $context = ThesisContext::where('conversation_id', $conversationId)->first();
        if ($context) {
            $planContext = $context->plan_context ?? [];
            $planContext['finanzas'] = [
                'confirmado_en' => now()->toDateTimeString(),
                'resumen' => $this->summary($calculation['resultados']),
            ];
            $context->plan_context = $planContext;
            $context->save();
        }

        return ['confirmado' => true, 'calculo' => $calculation, 'estado' => $this->status($this->rows($conversationId), 0)];
    }

    // Marca de las filas de valores de ley que guardó el sistema al confirmar (si el estudiante las cambia, se quita)
    public const FUENTE_LEY = 'Valor de ley';

    // El plan guarda los valores de ley con los que se calculó: si después se actualizan en el código (otro año),
    // este plan no cambia. Los que el estudiante ya indicó se quedan como están
    private function freezeLaw(int $conversationId, Collection $rows): void
    {
        foreach (FinancialFormulas::LEY as $key => $value) {
            if ($rows->contains(fn ($row) => $row->grupo === 'parametro' && $row->concepto === $key && $row->periodo === null)) {
                continue;
            }
            FinancialData::create([
                'conversation_id' => $conversationId,
                'grupo' => 'parametro',
                'concepto' => $key,
                'valor' => $value,
                'valor_propuesto' => $value,
                'fuente' => self::FUENTE_LEY,
                'question_id' => null,
                'estado' => FinancialData::CONFIRMADO,
            ]);
        }
    }

    // Resultados principales, redondeados, para los prompts de la Fase 2
    public function summary(array $results): array
    {
        $round = fn (?float $value, int $decimals = 2) => $value === null ? null : round($value, $decimals);

        return [
            'punto_equilibrio_unidades' => $results['punto_equilibrio']['unidades_redondeadas'],
            'meta_mensual_promedio' => $round($results['punto_equilibrio']['meta_mensual_promedio'], 0),
            'cubre_costos' => $results['punto_equilibrio']['cubre_costos'],
            'inversion_total' => $round($results['inversion']['total']),
            'utilidad_neta_por_anio' => array_map(fn ($year) => $round($year['utilidad_neta']), $results['estado_resultados']),
            'van' => $round($results['rentabilidad']['van']),
            'tir_porcentaje' => $results['rentabilidad']['tir'] === null ? null : $round($results['rentabilidad']['tir'] * 100),
            'recuperacion_simple_anios' => $round($results['rentabilidad']['recuperacion_simple']),
            'recuperacion_descontada_anios' => $round($results['rentabilidad']['recuperacion_descontada']),
            'tasa_descuento_porcentaje' => $round($results['rentabilidad']['tasa'] * 100),
            'wacc_calculado' => $results['rentabilidad']['wacc'] !== null,
            'alertas' => array_column(array_filter($results['alertas'], fn ($alert) => empty($alert['solo_modal'])), 'mensaje'),
            'flujo_usado' => $results['rentabilidad']['flujo_usado'],
            'van_por_escenario' => array_map(fn ($scenario) => $scenario ? $round($scenario['van']) : null, $results['escenarios'] ?? []),
        ];
    }
}
