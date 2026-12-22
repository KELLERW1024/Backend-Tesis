<?php

namespace App\Services\Finance;

use App\Models\FinancialData;
use App\Models\Question;
use Illuminate\Support\Collection;

class FinancialAnnexService
{
    public const TITULO = 'Memoria de cálculo financiero';

    private const NOTA = 'Elaboración propia con base en los datos financieros del plan.';

    // Nombre de cada valor de ley (FinancialFormulas::LEY) en el anexo
    private const LEY_ETIQUETAS = [
        'uit' => 'UIT', 'rmv' => 'Remuneración mínima vital', 'igv' => 'IGV', 'essalud' => 'EsSalud',
        'sis_microempresa' => 'Aporte al SIS por trabajador (al mes)', 'ir_mype_tramo1' => 'Impuesto a la renta MYPE hasta 15 UIT',
        'ir_general' => 'Impuesto a la renta (Régimen General y MYPE sobre 15 UIT)', 'rer_tasa' => 'Impuesto del RER (sobre los ingresos)',
        'nrus_cuota1' => 'Cuota del Nuevo RUS, categoría 1', 'nrus_cuota2' => 'Cuota del Nuevo RUS, categoría 2',
        'nrus_tope_anual' => 'Tope anual del Nuevo RUS', 'nrus_tope_mensual' => 'Tope mensual del Nuevo RUS',
        'rer_tope_anual' => 'Tope anual del RER', 'mype_tope_uit' => 'Tope del Régimen MYPE', 'vida_ley' => 'Seguro Vida Ley (tasa referencial)',
        'dividendos' => 'Retención del impuesto a la renta sobre los dividendos',
    ];

    public function __construct(
        private FinancialEngineService $engine,
        private FinancialResultsService $results,
    ) {
    }

    /**
     * Anexo de la conversación, o null si no corresponde: el plan no tiene preguntas de cálculo financiero
     * respondidas, o los datos no están confirmados y completos.
     *
     * @return array{titulo: string, intro: string, partes: array}|null
     */
    public function forConversation(int $conversationId): ?array
    {
        if (!$this->results->answeredResultQuestions($conversationId)) {
            return null;
        }

        $r = $this->results->confirmedResults($conversationId);
        if (!$r) {
            return null;
        }

        $rows = $this->engine->rows($conversationId);
        [$input] = $this->engine->buildInput($rows);

        return $this->build($r, $input, $rows, $this->origins($rows));
    }

    /**
     * Supuestos del cálculo para el apartado de supuestos financieros del plan (sin la columna de origen
     * detallada): "Dato del plan" o "Supuesto propuesto". Null si los datos no están confirmados.
     */
    public function assumptionsForChapter(int $conversationId): ?array
    {
        $r = $this->results->confirmedResults($conversationId);
        if (!$r) {
            return null;
        }
        $rows = $this->engine->rows($conversationId);
        [$input] = $this->engine->buildInput($rows);
        $table = $this->assumptionsTable($r, $input, $rows, []);
        $table['columns'] = ['Supuesto', 'Valor', 'Sustento'];
        $table['rows'] = array_map(fn ($row) => [$row[0], $row[1], match (true) {
            $row[2] === 'Supuesto propuesto' => 'Supuesto propuesto',
            $row[2] === 'Normas vigentes' => 'Norma vigente',
            default => 'Dato del plan',
        }], $table['rows']);

        return $table;
    }

    // Código y título del apartado de cada pregunta de origen: [question_id => "7.3 Costos fijos"]
    private function origins(Collection $rows): array
    {
        $ids = $rows->pluck('question_id')->filter()->unique()->values();
        if ($ids->isEmpty()) {
            return [];
        }

        return Question::query()
            ->join('plan_node', 'plan_node.id', '=', 'questions.plan_node_id')
            ->whereIn('questions.id', $ids)
            ->get(['questions.id', 'plan_node.codigo', 'plan_node.titulo'])
            ->mapWithKeys(fn ($q) => [$q->id => trim($q->codigo . ' ' . $q->titulo)])
            ->all();
    }

    /**
     * @param  array  $r  resultados del modelo (BusinessFinancialModel::compute)
     * @param  array  $input  datos de entrada del modelo (FinancialEngineService::buildInput)
     * @param  array  $origins  [question_id => "código título"]
     */
    public function build(array $r, array $input, Collection $rows, array $origins = []): array
    {
        $partes = [
            ['titulo' => 'Datos utilizados y su origen', 'tabla' => $this->dataTable($r, $rows, $origins), 'nota' => null],
            ['titulo' => 'Supuestos del cálculo', 'tabla' => $this->assumptionsTable($r, $input, $rows, $origins), 'nota' => null],
            ['titulo' => 'Fórmulas aplicadas', 'tabla' => $this->formulasTable($r, $input, $rows), 'nota' => 'Cifras en soles (S/), redondeadas a dos decimales; los cálculos usan los valores sin redondear.'],
        ];

        if ($r['planilla']) {
            $partes[] = ['titulo' => 'Costo anual de la planilla (año 1)', 'tabla' => $this->payrollTable($r), 'nota' => null];
        }
        if ($r['inversion']['activos']) {
            $partes[] = ['titulo' => 'Depreciación de los activos fijos', 'tabla' => $this->depreciationTable($r, $input), 'nota' => 'Método de línea recta: costo ÷ vida útil, solo mientras dura la vida útil.'];
        }
        foreach ($r['financiamiento']['prestamos'] as $loan) {
            $partes[] = [
                'titulo' => 'Cronograma del préstamo: ' . $loan['concepto'],
                'tabla' => $this->scheduleTable($loan),
                'nota' => $loan['tea'] > 0
                    ? 'Cuota fija (sistema francés) con la tasa mensual equivalente a la TEA.'
                    : 'Préstamo sin intereses: el monto se devuelve en ' . $this->q($loan['plazo_meses'] - $loan['gracia_meses']) . ' cuotas iguales de capital.',
            ];
        }
        $partes[] = [
            'titulo' => 'Flujo de caja mensual del año 1',
            'tabla' => $this->monthlyCashTable($r),
            'nota' => 'Flujo de caja sin depreciación ni amortización (no son salida de dinero): ventas − costo variable − costos fijos − pago a cuenta del impuesto a la renta ± IGV y ajustes de caja (IGV de las ventas menos el de las compras, crédito fiscal de la inversión que se recupera, cobros y pagos pendientes). El saldo anual del impuesto se paga al año siguiente y, en el último año del horizonte, completo. El flujo financiero descuenta además la cuota del préstamo.',
        ];
        if (!empty($r['escenarios'])) {
            if (!empty($r['sensibilidad'])) {
                $partes[] = ['titulo' => 'Análisis de sensibilidad del VAN', 'tabla' => $this->results->table('sensibilidad', $r, $rows),
                    'nota' => 'VAN en soles cambiando una sola variable a la vez; las demás quedan como en el escenario probable. El cambio que lleva el VAN a cero se halla por aproximaciones sucesivas.'];
            }
            $partes[] = ['titulo' => 'Escenarios pesimista, probable y optimista', 'tabla' => $this->scenariosTable($r),
                'nota' => 'Cada escenario recalcula todo el plan con las ventas y el costo de los insumos por unidad ajustados en el porcentaje indicado; las comisiones sobre la venta cambian con las ventas.'];
        }

        return [
            'titulo' => self::TITULO,
            'intro' => 'Este anexo detalla cómo se obtuvieron las cifras financieras del plan: los datos que se usaron y la respuesta de la que provienen, los supuestos, las fórmulas con los valores del plan y las tablas de apoyo. Los resultados de los capítulos se calcularon con estos mismos datos.',
            'partes' => array_map(fn ($parte) => [...$parte, 'nota' => trim(($parte['nota'] ? $parte['nota'] . ' ' : '') . self::NOTA)], $partes),
        ];
    }

    // ======================================================================
    // DATOS Y SUPUESTOS
    // ======================================================================

    private function dataTable(array $r, Collection $rows, array $origins): array
    {
        $products = $rows->where('grupo', 'producto')->keyBy('id');
        $unitOf = fn ($row) => $this->unitName($products->get($row->parent_id)?->unidad);
        $productOf = fn ($row) => $products->get($row->parent_id)?->concepto ?? '';
        $includesIgv = !empty($r['supuestos']['parametros']['precio_incluye_igv']);
        $table = [];

        $add = function (string $concept, string $value, ?FinancialData $row) use (&$table, $origins) {
            $table[] = [$concept, $value, $this->origin($row, $origins)];
        };

        foreach ($products as $product) {
            $add('Precio de ' . $product->concepto, 'S/ ' . $this->n($product->valor) . ' por ' . ($product->unidad ?: 'unidad') . ($includesIgv ? ' (incluye IGV)' : ''), $product);

            $sales = $rows->where('grupo', 'venta')->where('parent_id', $product->id)->sortBy('periodo');
            if ($sales->isNotEmpty()) {
                $add(
                    'Ventas del año 1 de ' . $product->concepto,
                    $this->q($sales->sum('cantidad')) . ' ' . $this->unitName($product->unidad) . ': ' . $this->runs($sales->pluck('cantidad', 'periodo')->all()),
                    $sales->first()
                );
            }
        }

        foreach ($rows->where('grupo', 'insumo')->filter(fn ($row) => $row->valor !== null && $row->cantidad !== null) as $row) {
            $add($row->concepto . ' (' . $productOf($row) . ')', 'S/ ' . $this->n($row->valor, 4) . ' × ' . $this->q($row->cantidad) . ' por ' . rtrim($unitOf($row), 's'), $row);
        }
        foreach ($rows->where('grupo', 'costo_variable') as $row) {
            $add($row->concepto . ' (' . $productOf($row) . ')', 'S/ ' . $this->n($row->valor) . ' al mes' . ($row->cantidad ? ' para ' . $this->q($row->cantidad) . ' ' . $unitOf($row) : ''), $row);
        }
        foreach ($rows->where('grupo', 'costo_fijo') as $row) {
            $add($row->concepto, 'S/ ' . $this->n($row->valor) . ' ' . FinancialFormulas::paymentLabel($row->frecuencia), $row);
        }
        foreach ($rows->where('grupo', 'puesto') as $row) {
            $add('Remuneración: ' . $row->concepto, 'S/ ' . $this->n($row->valor) . match ($row->frecuencia) {
                'hora' => ' por hora × ' . $this->q($row->horas_dia) . ' horas al día' . ($row->dias_mes ? ' × ' . $this->q($row->dias_mes) . ' días al mes' : ''),
                'dia' => ' por día' . ($row->dias_mes ? ' × ' . $this->q($row->dias_mes) . ' días al mes' : ''),
                default => ' al mes' . ($row->horas_dia ? ' (' . $this->q($row->horas_dia) . ' horas al día)' : ''),
            } . (($row->cantidad ?? 1) != 1 ? ' × ' . $this->q($row->cantidad) . ' personas' : ''), $row);
        }
        foreach ($rows->where('grupo', 'activo') as $row) {
            // Sin vida útil, la que usa el cálculo (la de su tipo de bien según SUNAT)
            $life = $row->vida_util_anios
                ? $this->q($row->vida_util_anios) . ' años'
                : $this->q(FinancialFormulas::defaultUsefulLife((string) $row->concepto)) . ' años (propuesta según SUNAT)';
            $add($row->concepto, 'S/ ' . $this->n($row->valor) . (($row->cantidad ?? 1) != 1 ? ' × ' . $this->q($row->cantidad) : '') . '; vida útil de ' . $life
                . ($row->texto === 'aporte' ? '; lo aporta un socio' : '') . ($row->periodo > 1 ? '; se compra para el año ' . $row->periodo : ''), $row);
        }
        foreach (['preoperativo' => 'Gasto preoperativo', 'garantia' => 'Garantía', 'inventario' => 'Inventario inicial', 'aporte' => 'Aporte propio'] as $group => $label) {
            foreach ($rows->where('grupo', $group) as $row) {
                $add($label . ': ' . $row->concepto, 'S/ ' . $this->n($row->valor), $row);
            }
        }
        foreach ($rows->where('grupo', 'prestamo') as $row) {
            $add(
                'Préstamo: ' . $row->concepto,
                'S/ ' . $this->n($row->valor) . '; TEA ' . $this->n($row->tasa) . ' %; '
                . ($row->plazo_meses ? $row->plazo_meses . ' meses' : BusinessFinancialModel::DEFAULT_PLAZO_MESES . ' meses (plazo propuesto)')
                . ($row->gracia_meses ? '; ' . $row->gracia_meses . ' meses de gracia' : ''),
                $row
            );
        }
        foreach ($rows->where('grupo', 'promocion')->filter(fn ($row) => $row->valor !== null || $row->periodo) as $row) {
            $add('Promoción: ' . $row->concepto, ($row->valor !== null ? $this->n($row->valor) . ' % de descuento' : '1 gratis cada ' . $row->periodo . ' pagadas')
                . ($row->cantidad !== null && $row->cantidad < 100 ? ', para el ' . $this->n($row->cantidad) . ' % de las ventas' : ''), $row);
        }
        foreach ($rows->where('grupo', 'comision')->filter(fn ($row) => $row->valor !== null) as $row) {
            $add('Comisión: ' . $row->concepto, $this->n($row->valor) . ' % de la venta' . ($row->cantidad !== null && $row->cantidad < 100 ? ', sobre el ' . $this->n($row->cantidad) . ' % de las ventas' : ''), $row);
        }

        return ['columns' => ['Dato', 'Valor', 'Origen'], 'rows' => $table];
    }

    private function assumptionsTable(array $r, array $input, Collection $rows, array $origins): array
    {
        $p = [...($input['parametros'] ?? []), ...($r['supuestos']['parametros'] ?? [])];
        $param = fn (string $key) => $rows->first(fn ($row) => $row->grupo === 'parametro' && $row->concepto === $key);
        $system = 'Supuesto propuesto';
        $table = [];
        $add = function (string $concept, string $value, ?FinancialData $row) use (&$table, $origins) {
            $table[] = [$concept, $value, $this->origin($row, $origins)];
        };

        $add('Horizonte de evaluación', $this->q($p['horizonte_anios'] ?? count($r['estado_resultados'])) . ' años', $param('horizonte_anios'));
        $this->markDefault($table, $r, ['horizonte_anios']);

        $growth = $p['crecimiento_ventas'] ?? 0;
        $growthText = is_array($growth)
            ? implode('; ', array_map(fn ($g, $i) => 'año ' . ($i + 2) . ': ' . $this->n($g * 100) . ' %', $growth, array_keys($growth)))
            : $this->n($growth * 100) . ' % por año desde el año 2';
        if (!empty($input['parametros']['crecimiento_segun_demanda'])) {
            $growthText = 'Según la proyección de demanda del estudio de mercado (' . $growthText . ')';
        }
        $add('Crecimiento de las ventas (unidades)', $growthText, $param('crecimiento_ventas'));
        $priceGrowth = $p['aumento_precio'] ?? 0;
        $add('Aumento de los costos (inflación)', $this->n(($p['inflacion_costos'] ?? 0) * 100) . ' % por año desde el año 2' . ($priceGrowth ? '' : '; el precio de venta se mantiene'), $param('inflacion_costos'));
        if ($priceGrowth) {
            $add('Aumento del precio de venta', is_array($priceGrowth)
                ? implode('; ', array_map(fn ($g, $i) => 'año ' . ($i + 2) . ': ' . $this->n($g * 100) . ' %', $priceGrowth, array_keys($priceGrowth)))
                : $this->n($priceGrowth * 100) . ' % por año desde el año 2', $param('aumento_precio'));
        }
        if (($r['supuestos']['merma'] ?? 0) > 0) {
            $add('Merma de insumos', $this->n($r['supuestos']['merma'] * 100) . ' % de los insumos se pierde', $param('merma'));
        }
        if (($r['supuestos']['compras_credito'] ?? 0) > 0) {
            $add('Compras al crédito', $this->n($r['supuestos']['compras_credito'] * 100) . ' % de las compras de insumos, pagadas a ' . $this->n($r['supuestos']['dias_pago'], 0) . ' días', $param('compras_credito'));
        }
        if (($p['ventas_exportacion'] ?? 0) > 0) {
            $table[] = ['Exportación', $this->q($p['ventas_exportacion'] * 100) . ' % de las ventas se exporta: sin IGV, al mismo precio sin IGV; el IGV de las compras que no se descuenta se pide en devolución (saldo a favor del exportador), hasta el IGV de lo exportado', $this->origin($param('ventas_exportacion'), $origins)];
        }
        if (array_sum(array_column($r['estado_resultados'], 'participacion_trabajadores')) > 0.005) {
            $table[] = ['Participación de los trabajadores', $this->q(($p['participacion_trabajadores'] ?? 0.05) * 100) . ' % de la renta antes del impuesto (más de 20 trabajadores en planilla' . (!empty($p['actividad']) ? '; actividad: ' . mb_strtolower($p['actividad']) : '') . '); se paga al año siguiente', $this->origin($param('participacion_trabajadores'), $origins)];
            $this->markDefault($table, $r, ['participacion_trabajadores']);
        }
        if (in_array($p['tipo_empresa'] ?? '', ['SAC', 'SA'], true)) {
            $table[] = ['Reserva legal', '10 % de la utilidad neta de cada año, hasta llegar al 20 % del capital (Ley General de Sociedades)', 'Normas vigentes'];
        }
        if (($p['reparto_utilidades'] ?? 0) > 0 && ($p['tipo_empresa'] ?? 'PERSONA_NATURAL') !== 'PERSONA_NATURAL') {
            $table[] = ['Reparto de utilidades', $this->q($p['reparto_utilidades'] * 100) . ' % de la utilidad de cada año (después de la reserva), pagado al año siguiente si la caja alcanza; el socio paga una retención de ' . $this->q(FinancialFormulas::law('dividendos') * 100) . ' %', $this->origin($param('reparto_utilidades'), $origins)];
        }
        if (($p['detraccion_tasa'] ?? 0) > 0) {
            $table[] = ['Detracción del IGV', $this->q($p['detraccion_tasa'] * 100) . ' % del total facturado (con IGV), sobre el ' . $this->q(($p['ventas_detraccion'] ?? 1) * 100) . ' % de las ventas; se usa para pagar el IGV y el impuesto a la renta, y el saldo se libera al final del horizonte', $this->origin($param('detraccion_tasa'), $origins)];
        }
        if (($p['ventas_dolares'] ?? 0) > 0 || ($p['compras_dolares'] ?? 0) > 0) {
            $table[] = ['Tipo de cambio', 'Ventas en dólares: ' . $this->q(($p['ventas_dolares'] ?? 0) * 100) . ' %; insumos en dólares: ' . $this->q(($p['compras_dolares'] ?? 0) * 100) . ' %; variación anual del tipo de cambio: ' . $this->n(($p['variacion_tipo_cambio'] ?? 0) * 100) . ' % (el año 1, al tipo de cambio actual)', $this->origin($param('variacion_tipo_cambio') ?? $param('ventas_dolares') ?? $param('compras_dolares'), $origins)];
        }
        if (($r['supuestos']['ventas_credito'] ?? 0) > 0) {
            $add('Ventas al crédito', $this->creditText($r) . ', cobradas a ' . $this->n($r['supuestos']['dias_cobro'], 0) . ' días', $param('ventas_credito'));
        }
        $add('Capital de trabajo', $this->q($p['meses_capital_trabajo'] ?? 0) . ((float) ($p['meses_capital_trabajo'] ?? 0) == 1 ? ' mes' : ' meses') . ' de costos', $param('meses_capital_trabajo'));
        if (($r['inversion']['capital_trabajo_metodos']['usado'] ?? null) === 'deficit') {
            $table[] = ['Método del capital de trabajo', 'Déficit acumulado máximo del año 1 (S/ ' . $this->n($r['inversion']['capital_trabajo_metodos']['deficit']) . '), porque supera a los meses de costos indicados', $system];
        }

        // Vida útil de los activos que no la indicaron: la de su tipo de bien según SUNAT
        foreach ($r['supuestos']['vidas_propuestas'] ?? [] as $asset) {
            $table[] = ['Vida útil de «' . $asset['concepto'] . '»', $this->q($asset['anios']) . ' años, según la tasa máxima de depreciación de SUNAT para ese tipo de bien', 'Supuesto propuesto'];
        }

        // Plazo de los préstamos que no lo indicaron
        foreach ($r['financiamiento']['prestamos'] ?? [] as $loan) {
            if (in_array($loan['concepto'], $r['supuestos']['plazos_propuestos'] ?? [], true)) {
                $table[] = ['Plazo del préstamo «' . $loan['concepto'] . '»', $this->q($loan['plazo_meses']) . ' meses', 'Supuesto propuesto'];
            }
            if (($loan['anio'] ?? 1) > 1) {
                $table[] = ['Préstamo posterior «' . $loan['concepto'] . '»', 'S/ ' . $this->n($loan['monto']) . ', se recibe al cierre del año ' . ($loan['anio'] - 1) . ' y se paga desde el año ' . $loan['anio'], $this->origin($rows->first(fn ($row) => $row->grupo === 'prestamo' && $row->concepto === $loan['concepto']), $origins)];
            }
        }
        foreach ($r['inversion']['activos'] ?? [] as $asset) {
            if (!empty($asset['aporte'])) {
                $table[] = ['Aporte en bienes: ' . $asset['concepto'], 'Lo entrega un socio, valorizado en S/ ' . $this->n($asset['costo']) . ': entra a la inversión y al aporte propio, sin compra ni IGV', $this->origin($rows->first(fn ($row) => $row->grupo === 'activo' && $row->concepto === $asset['concepto']), $origins)];
            }
        }

        $affected = !empty($p['ventas_afectas_igv']);
        $add('IGV de las ventas', $affected ? ('Afectas al IGV (' . $this->q(FinancialFormulas::law('igv') * 100) . ' %); el precio ' . (!empty($p['precio_incluye_igv']) ? 'lo incluye y se calcula sin él' : 'no lo incluye')) : 'No afectas al IGV: se usa el precio tal cual', $param('ventas_afectas_igv'));
        $this->markDefault($table, $r, ['ventas_afectas_igv', 'precio_incluye_igv']);

        if ($igvText = FinancialFormulas::igvAssumption($r['supuestos']['igv_compras'] ?? [], $affected)) {
            $add('IGV de las compras', $igvText, null);
        }

        $regime = strtoupper((string) ($p['regimen_tributario'] ?? ''));
        $rate = fn (string $key) => $this->q(FinancialFormulas::law($key) * 100) . ' %';
        $add('Régimen tributario', match ($regime) {
            'MYPE' => 'MYPE Tributario: ' . $rate('ir_mype_tramo1') . ' hasta 15 UIT de utilidad y ' . $rate('ir_general') . ' sobre el exceso (UIT S/ ' . $this->n(FinancialFormulas::law('uit')) . ')',
            'RER' => 'Régimen Especial de Renta: ' . $rate('rer_tasa') . ' de los ingresos de cada mes',
            'NRUS' => 'Nuevo RUS: cuota mensual de S/ ' . $this->q(FinancialFormulas::law('nrus_cuota1')) . ' (ingresos del mes hasta S/ 5 000) o S/ ' . $this->q(FinancialFormulas::law('nrus_cuota2')) . ' (hasta S/ ' . $this->q(FinancialFormulas::law('nrus_tope_mensual')) . ')',
            'SIN_RUC' => 'Persona natural sin RUC: no se considera impuesto a la renta',
            default => 'General: ' . $rate('ir_general') . ' de la utilidad',
        }, $param('regimen_tributario'));
        $this->markDefault($table, $r, ['regimen_tributario']);
        foreach ($r['cambios_regimen'] ?? [] as $change) {
            $regimeNames = ['RER' => 'Régimen Especial de Renta', 'MYPE' => 'MYPE Tributario', 'GENERAL' => 'Régimen General'];
            $table[] = ['Cambio de régimen tributario', 'Desde el año ' . $change['anio'] . ' las ventas superan el tope del ' . $regimeNames[$change['de']] . ': pasa al ' . $regimeNames[$change['a']], 'Normas vigentes'];
        }
        $labor = strtoupper((string) ($p['regimen_laboral'] ?? ''));
        $add('Remuneración del personal', match ($labor) {
            'GENERAL' => 'Régimen general: 12 sueldos, EsSalud ' . $rate('essalud') . ', dos gratificaciones con su bonificación del 9 % y CTS completa (sin CTS si trabaja menos de 4 horas al día)',
            'PEQUENA' => 'Pequeña empresa: 12 sueldos, EsSalud ' . $rate('essalud') . ', medias gratificaciones y media CTS (sin CTS si trabaja menos de 4 horas al día)',
            'MICRO' => 'Microempresa: 12 sueldos y EsSalud ' . $rate('essalud') . ', sin gratificaciones ni CTS',
            'MICRO_SIS' => 'Microempresa con SIS: 12 sueldos y aporte al SIS de S/ ' . $this->n(FinancialFormulas::law('sis_microempresa')) . ' al mes por trabajador',
            default => 'Pago mensual acordado con cada trabajador, 12 pagos al año',
        } . (in_array($labor, ['GENERAL', 'PEQUENA', 'MICRO', 'MICRO_SIS'], true) ? '; Seguro Vida Ley de ' . $rate('vida_ley') . ' de los sueldos (tasa referencial; la prima la fija la aseguradora)' : ''), $param('regimen_laboral'));

        $rate = $r['rentabilidad'];
        if ($rate['wacc']) {
            $add('Tasa de descuento', 'WACC calculado con el costo del capital propio de ' . $this->n($rate['wacc']['costo_capital_propio'] * 100) . ' %', $param('costo_capital_propio'));
        } else {
            $add('Tasa de descuento', $this->n($rate['tasa'] * 100) . ' %' . (strtoupper((string) ($p['tipo_tasa'] ?? '')) === 'COK' ? ' (COK)' : ''), $param('tasa_descuento') ?? $param('costo_capital_propio'));
        }
        $this->markDefault($table, $r, ['costo_capital_propio', 'tipo_tasa']);
        if ($capm = $rate['capm'] ?? null) {
            $table[] = ['Costo del capital propio (CAPM)', 'Tasa libre de riesgo ' . $this->n($capm['tasa_libre'] * 100) . ' %; beta desapalancada del sector ' . $this->n($capm['beta_desapalancada'], 4)
                . '; prima de riesgo del mercado ' . $this->n($capm['prima_mercado'] * 100) . ' %; riesgo país ' . $this->n($capm['riesgo_pais'] * 100) . ' %', $this->origin($param('capm_beta'), $origins)];
        }
        $add('Flujo evaluado', isset($rate['economico'])
            ? 'Económico (VANE y TIRE, con ' . ($rate['wacc'] ? 'el WACC' : 'la tasa de descuento') . ') y financiero (VANF y TIRF, con el costo del capital propio)'
            : ($rate['flujo_usado'] === 'financiero' ? 'Flujo de caja financiero (con el COK)' : 'Flujo de caja económico (con el WACC)'), null);
        $table[count($table) - 1][2] = $system;

        // Valores de ley: los vigentes en una fila; cada uno que el estudiante cambió, en su propia fila
        $lawRow = fn (string $key) => $rows->first(fn ($row) => $row->grupo === 'parametro' && $row->concepto === $key && $row->periodo === null);
        $lawText = fn (string $key) => in_array($key, FinancialFormulas::LEY_EN_PORCENTAJE, true)
            ? $this->q(FinancialFormulas::law($key) * 100) . ' %'
            : ($key === 'mype_tope_uit' ? $this->q(FinancialFormulas::law($key)) . ' UIT' : 'S/ ' . $this->n(FinancialFormulas::law($key)));
        $current = [];
        foreach (array_keys(FinancialFormulas::LEY) as $key) {
            $row = $lawRow($key);
            if ($row && $row->fuente !== FinancialEngineService::FUENTE_LEY) {
                $table[] = [self::LEY_ETIQUETAS[$key], $lawText($key), 'Indicado por el estudiante (el valor de ley es ' . (in_array($key, FinancialFormulas::LEY_EN_PORCENTAJE, true) ? $this->q(FinancialFormulas::LEY[$key]) . ' %' : $this->q(FinancialFormulas::LEY[$key])) . ')'];
            } elseif ($this->lawApplies($key, $p, $r)) {
                $current[] = self::LEY_ETIQUETAS[$key] . ': ' . $lawText($key);
            }
        }
        if ($current) {
            $table[] = ['Valores de ley', implode('; ', $current), 'Normas vigentes'];
        }

        // Tope de las ventas por la capacidad del negocio
        if ($capacity = $r['capacidad'] ?? null) {
            $add('Ventas limitadas a la capacidad', ($capacity['almacenable']
                ? 'Lo que se vende se puede almacenar: las unidades de cada año no superan la capacidad del año (' . $this->n($capacity['mensual'] * 12, 0) . ')'
                : 'Las unidades de cada mes no superan la capacidad (' . $this->n($capacity['mensual'], 0) . ' al mes); lo que excede no se atiende')
                . ($capacity['no_atendidas_total'] > 0.5 ? '. No atendidas en el horizonte: ' . $this->n($capacity['no_atendidas_total'], 0) : ''),
                $param('ventas_almacenables'));
            $this->markDefault($table, $r, ['ventas_almacenables']);
            foreach ($capacity['ampliaciones'] ?? [] as $year => $value) {
                $add('Ampliación de la capacidad', 'Desde el año ' . $year . ': ' . $this->n($value, 0) . ' al mes', $rows->first(fn ($row) => $row->grupo === 'parametro' && $row->concepto === 'capacidad_ampliada' && (int) $row->periodo === (int) $year));
            }
        }
        foreach ($r['planilla_posterior'] ?? [] as $x) {
            $add('Contratación desde el año ' . $x['desde_anio'], $x['concepto'] . ': S/ ' . $this->n($x['total']) . ' al año a precios del año 1, con la inflación de los costos',
                $rows->first(fn ($row) => $row->grupo === 'puesto' && $row->concepto === $x['concepto'] && (int) $row->periodo === $x['desde_anio']));
        }

        $add('Recuperación al final del horizonte', ($p['recuperar_residual'] ?? true)
            ? 'Capital de trabajo, valor residual de los activos y garantías'
            : 'Solo las garantías', $param('recuperar_residual'));
        if (!$param('recuperar_residual')) {
            $table[count($table) - 1][2] = $system;
        }

        foreach (['pesimista', 'optimista'] as $name) {
            $scenario = $r['escenarios'][$name] ?? null;
            if (!$scenario) {
                continue;
            }
            $value = 'Ventas ' . $this->signed($scenario['ventas_pct']) . '; costo de los insumos por unidad ' . $this->signed($scenario['costo_variable_pct']) . ' (las comisiones siguen a las ventas)';
            $source = $param("escenario_{$name}_ventas") ?? $param("escenario_{$name}_costos");
            $add('Escenario ' . $name, $value, $source);
            if ($scenario['por_defecto']) {
                $table[count($table) - 1][2] = 'Supuesto propuesto';
            }
        }

        return ['columns' => ['Supuesto', 'Valor', 'Origen'], 'rows' => $table];
    }

    // ======================================================================
    // FÓRMULAS
    // ======================================================================

    private function formulasTable(array $r, array $input, Collection $rows): array
    {
        $table = [];
        $p = [...($input['parametros'] ?? []), ...($r['supuestos']['parametros'] ?? [])];
        $products = $rows->where('grupo', 'producto')->keyBy('id');

        foreach ($r['productos'] as $i => $product) {
            $row = $products->values()->get($i);
            $unit = $product['unidad'] ?: 'unidad';
            if (abs($product['precio'] - ($product['precio_lista_sin_igv'] ?? $product['precio_sin_igv'])) > 1e-9) {
                $table[] = ['Precio sin IGV: ' . $product['concepto'], 'Precio ÷ 1.18', $this->n($product['precio']) . ' ÷ 1.18 = S/ ' . $this->n($product['precio_lista_sin_igv'] ?? $product['precio_sin_igv'], 4)];
            }

            $inputs = $row ? $rows->where('grupo', 'insumo')->where('parent_id', $row->id)->filter(fn ($x) => $x->valor !== null && $x->cantidad !== null) : collect();
            $monthly = $row ? $rows->where('grupo', 'costo_variable')->where('parent_id', $row->id)->filter(fn ($x) => $x->valor !== null) : collect();
            if ($inputs->isNotEmpty()) {
                $table[] = [
                    'Costo variable unitario: ' . $product['concepto'],
                    'Σ (precio del insumo × cantidad por ' . $unit . ')',
                    $inputs->map(fn ($x) => $this->n($x->valor, 4) . ' × ' . $this->q($x->cantidad))->implode(' + ') . ' = S/ ' . $this->n($inputs->sum(fn ($x) => $x->valor * $x->cantidad), 4)
                        . $this->withoutIgv($inputs->sum(fn ($x) => $x->valor * $x->cantidad), $product['cvu_insumos'] * (1 - $product['merma'])),
                ];
            } elseif ($monthly->isNotEmpty()) {
                $reference = (float) ($monthly->max('cantidad') ?: max($product['ventas']));
                $table[] = [
                    'Costo variable unitario: ' . $product['concepto'],
                    'Σ costos variables del mes ÷ ' . $this->unitName($unit) . ' de ese mes',
                    '(' . $monthly->map(fn ($x) => $this->n($x->valor))->implode(' + ') . ') ÷ ' . $this->q($reference) . ' = S/ ' . $this->n($monthly->sum('valor') / $reference, 4)
                        . $this->withoutIgv($monthly->sum('valor') / $reference, $product['cvu_insumos']),
                ];
            }
            if ($product['merma'] > 0) {
                $table[] = [
                    'Costo de insumos con merma: ' . $product['concepto'],
                    'Costo de insumos por ' . $unit . ' ÷ (1 − merma)',
                    $this->n($product['cvu_insumos'] * (1 - $product['merma']), 4) . ' ÷ (1 − ' . $this->n($product['merma'] * 100) . ' %) = S/ ' . $this->n($product['cvu_insumos'], 4),
                ];
            }
            if ($product['precio_sin_igv'] < $product['precio_lista_sin_igv'] - 1e-9) {
                $table[] = [
                    'Precio efectivo con promociones: ' . $product['concepto'],
                    'Precio' . (abs($product['precio'] - $product['precio_lista_sin_igv']) > 1e-9 ? ' sin IGV' : '') . ' × (1 − Σ descuento × parte de las ventas)',
                    $this->n($product['precio_lista_sin_igv'], 4) . ' × (1 − ' . implode(' − ', array_map(fn ($x) => $this->n($x['descuento'] * 100) . ' % × ' . $this->n($x['participacion'] * 100) . ' %', $r['supuestos']['promociones'] ?? [])) . ') = S/ ' . $this->n($product['precio_sin_igv'], 4),
                ];
            }
            if ($product['comision'] > 0) {
                $commissions = $r['supuestos']['comisiones'] ?? [];
                $table[] = [
                    'Comisiones por ' . $unit . ': ' . $product['concepto'],
                    'Σ (% de comisión × parte de las ventas que la paga) × precio cobrado' . ($r['supuestos']['ventas_afectas_igv'] ?? false ? ', sin el IGV de la comisión' : ''),
                    '(' . implode(' + ', array_map(fn ($c) => $this->n($c['tasa'] * 100) . ' % × ' . $this->n($c['participacion'] * 100) . ' %', $commissions)) . ') × '
                        . $this->n($product['precio_sin_igv'] * (($r['supuestos']['ventas_afectas_igv'] ?? false) ? 1.18 : 1), 4) . ' = S/ ' . $this->n($product['comision'], 4)
                        . '; costo variable total: ' . $this->n($product['cvu_insumos'], 4) . ' + ' . $this->n($product['comision'], 4) . ' = S/ ' . $this->n($product['cvu'], 4),
                ];
            }
        }

        $fixed = $r['costos_fijos_mensuales'];
        $table[] = ['Costos fijos mensuales', 'Otros costos fijos + planilla anual ÷ 12', $this->n($fixed['otros']) . ' + ' . $this->n($fixed['planilla']) . ' = S/ ' . $this->n($fixed['total'])];

        $pe = $r['punto_equilibrio'];
        $c = $pe['costos'];
        $table[] = ['Costos fijos para el punto de equilibrio', 'Costos fijos mensuales + depreciación + amortización de preoperativos + intereses del año 1, al mes',
            $this->n($c['operacion']) . ' + ' . $this->n($c['depreciacion']) . ' + ' . $this->n($c['amortizacion_preoperativos']) . ' + ' . $this->n($c['intereses']) . ' = S/ ' . $this->n($c['total'])];
        if ($pe['existe']) {
            $unit = $this->unitName(count($r['productos']) === 1 ? $r['productos'][0]['unidad'] : 'unidad');
            $table[] = count($r['productos']) === 1
                ? ['Punto de equilibrio mensual', 'Costos fijos para el equilibrio ÷ (precio' . (($r['supuestos']['ventas_afectas_igv'] ?? true) ? ' sin IGV' : '') . ' − costo variable unitario)',
                    $this->n($c['total']) . ' ÷ (' . $this->n($r['productos'][0]['precio_sin_igv'], 4) . ' − ' . $this->n($r['productos'][0]['cvu'], 4) . ') = ' . $this->n($pe['unidades']) . ' → ' . $this->q($pe['unidades_redondeadas']) . ' ' . $unit . ' al mes']
                : ['Punto de equilibrio mensual', 'Costos fijos para el equilibrio ÷ margen de contribución ponderado por las ventas',
                    $this->n($c['total']) . ' ÷ ' . $this->n($pe['margen_ponderado'], 4) . ' = ' . $this->n($pe['unidades']) . ' → ' . $this->q($pe['unidades_redondeadas']) . ' ' . $unit . ' al mes'];
            if ($pe['caja'] ?? null) {
                $table[] = ['Punto de equilibrio de caja', '(Costos fijos para el equilibrio − depreciación − amortización) ÷ margen de contribución',
                    '(' . $this->n($c['total']) . ' − ' . $this->n($c['depreciacion']) . ' − ' . $this->n($c['amortizacion_preoperativos']) . ') ÷ ' . $this->n($pe['margen_ponderado'], 4)
                    . ' = ' . $this->n($pe['caja']['unidades']) . ' → ' . $this->q($pe['caja']['unidades_redondeadas']) . ' ' . $unit . ' al mes'];
            }
        }

        $inv = $r['inversion'];
        $months = (float) ($p['meses_capital_trabajo'] ?? 0);
        $month1Fixed = $r['estado_resultados_mensual'][0]['costos_fijos'] ?? $fixed['total'];
        $month1Variable = $r['estado_resultados_mensual'][0]['costo_variable'] ?? 0;
        $required = $inv['capital_trabajo_requerido'] ?? $inv['capital_trabajo'];
        $methods = $inv['capital_trabajo_metodos'] ?? null;
        $byMonths = $this->q($months) . ' × (' . $this->n($month1Variable) . ' + ' . $this->n($month1Fixed) . ') = S/ ' . $this->n($methods['meses'] ?? $required);
        $shortfall = $required - $inv['capital_trabajo'] > 0.005 ? '; el aporte y el préstamo, después de la inversión fija, alcanzan para S/ ' . $this->n($inv['capital_trabajo']) : '';
        if ($methods) {
            $table[] = ['Capital de trabajo (método de meses de costos)', 'Meses de capital de trabajo × (costo variable + costos fijos del mes 1)', $byMonths];
            $table[] = ['Capital de trabajo (método del déficit acumulado máximo)', 'Menor saldo acumulado de (cobros − costos variables − costos fijos) de los meses del año 1, sin IGV, impuestos ni préstamo',
                $methods['deficit'] > 0.005 ? 'S/ ' . $this->n($methods['deficit']) . ' (mes ' . $methods['mes_deficit'] . ')' : 'S/ 0.00 (lo cobrado cubre los costos desde el primer mes)'];
            $table[] = ['Capital de trabajo', 'El mayor de los dos métodos', 'S/ ' . $this->n($required) . ' (' . ($methods['usado'] === 'deficit' ? 'déficit acumulado' : 'meses de costos') . ')' . $shortfall];
        } else {
            $table[] = ['Capital de trabajo', 'Meses de capital de trabajo × (costo variable + costos fijos del mes 1)', $byMonths . $shortfall];
        }
        $igv = (float) ($inv['igv'] ?? 0);
        if ($igv > 0) {
            $table[] = ['IGV de la inversión (crédito fiscal)', 'Compras con IGV − compras ÷ 1.18 (activos y preoperativos que llevan IGV); se recupera al descontarlo del IGV de las ventas',
                'S/ ' . $this->n($igv) . '; los activos, preoperativos y costos se registran sin IGV'];
        }
        foreach ($inv['reposiciones'] ?? [] as $replacement) {
            $table[] = !empty($replacement['nueva'])
                ? ['Compra futura: ' . $replacement['concepto'], 'Costo indicado del activo, pagado al cierre del año anterior a su uso', 'Cierre del año ' . $replacement['anio'] . ': S/ ' . $this->n($replacement['costo'])]
                : ['Reposición: ' . $replacement['concepto'], 'Costo del activo (con la inflación de costos) al terminar su vida útil, dentro del horizonte', 'Cierre del año ' . $replacement['anio'] . ': S/ ' . $this->n($replacement['costo'])];
        }
        $stock = (float) ($inv['inventario'] ?? 0);
        $table[] = ['Inversión total', 'Activos fijos + gastos preoperativos + garantías' . ($stock > 0 ? ' + inventario inicial' : '') . ($igv > 0 ? ' + IGV de la inversión' : '') . ' + capital de trabajo',
            $this->n($inv['activos_total']) . ' + ' . $this->n($inv['preoperativos']) . ' + ' . $this->n($inv['garantias']) . ($stock > 0 ? ' + ' . $this->n($stock) : '') . ($igv > 0 ? ' + ' . $this->n($igv) : '') . ' + ' . $this->n($inv['capital_trabajo']) . ' = S/ ' . $this->n($inv['total'])];
        if (($r['supuestos']['compras_credito'] ?? 0) > 0) {
            $table[] = ['Cuentas por pagar a proveedores al cierre del año 1', '% de compras al crédito × compras de insumos de los últimos ' . $this->n($r['supuestos']['dias_pago'] / 30, 1) . ' meses (días de pago ÷ 30)',
                $this->n($r['supuestos']['compras_credito'] * 100) . ' % × compras de los últimos ' . $this->n($r['supuestos']['dias_pago'] / 30, 1) . ' meses = S/ ' . $this->n($r['estado_resultados'][0]['cuentas_por_pagar']) . '; su aumento de un año a otro se suma al flujo de caja'];
        }

        foreach ($r['financiamiento']['prestamos'] as $loan) {
            $i = FinancialFormulas::monthlyRate($loan['tea']);
            $n = $loan['plazo_meses'] - ($loan['gracia_meses'] ?? 0);
            $table[] = ['Cuota mensual: ' . $loan['concepto'], 'Monto × i ÷ (1 − (1 + i)^−n), con i = (1 + TEA)^(1/12) − 1',
                'i = (1 + ' . $this->n($loan['tea'] * 100) . ' %)^(1/12) − 1 = ' . $this->n($i * 100, 4) . ' %; ' . $this->n($loan['monto']) . ' × ' . $this->n($i, 6) . ' ÷ (1 − ' . $this->n(1 + $i, 6) . '^−' . $n . ') = S/ ' . $this->n($loan['cuota'])];
        }

        $year1 = $r['estado_resultados'][0];
        if ($r['inversion']['activos']) {
            $table[] = ['Depreciación del año 1', 'Σ (costo del activo ÷ vida útil)', 'S/ ' . $this->n($year1['depreciacion'])];
        }
        $amortization = (float) ($year1['amortizacion_preoperativos'] ?? 0);
        if ($amortization > 0) {
            $table[] = ['Amortización de gastos preoperativos', 'Gastos preoperativos ÷ años del horizonte (en partes iguales)',
                $this->n($inv['preoperativos']) . ' ÷ ' . count($r['estado_resultados']) . ' = S/ ' . $this->n($amortization) . ' al año'];
        }
        $table[] = ['Utilidad operativa del año 1', 'Ventas − costo variable − costos fijos − depreciación' . ($amortization > 0 ? ' − amortización de preoperativos' : ''),
            $this->n($year1['ventas']) . ' − ' . $this->n($year1['costo_variable']) . ' − ' . $this->n($year1['costos_fijos']) . ' − ' . $this->n($year1['depreciacion']) . ($amortization > 0 ? ' − ' . $this->n($amortization) : '') . ' = S/ ' . $this->n($year1['utilidad_operativa'])];
        $regimeKey = strtoupper((string) ($p['regimen_tributario'] ?? ''));
        $adjustment = (float) ($year1['ajuste_depreciacion'] ?? 0);
        if (abs($adjustment) >= 0.005) {
            $table[] = ['Depreciación aceptada por SUNAT (año 1)', 'Por bien: costo × tasa máxima (cómputo 25 %, vehículos 20 %, edificaciones 5 %, maquinaria, equipo y otros 10 %), sin pasar la contable acumulada',
                'S/ ' . $this->n($year1['depreciacion_tributaria']) . '; la contable (S/ ' . $this->n($year1['depreciacion']) . ') la supera en S/ ' . $this->n($adjustment) . ', que se suma a la base del impuesto (se deduce en los años siguientes)'];
        }
        if ($regimeKey === 'SIN_RUC') {
            $table[] = ['Impuesto a la renta del año 1', 'Persona natural sin RUC: no se considera', 'S/ 0.00'];
        } elseif (in_array($regimeKey, ['RER', 'NRUS'], true)) {
            $rer = $this->q(FinancialFormulas::law('rer_tasa') * 100) . ' %';
            $table[] = ['Impuesto a la renta del año 1', $regimeKey === 'RER' ? $rer . ' de los ingresos de cada mes (no depende de la utilidad)' : 'Cuota mensual del Nuevo RUS según los ingresos del mes (S/ ' . $this->q(FinancialFormulas::law('nrus_cuota1')) . ' hasta S/ 5 000; S/ ' . $this->q(FinancialFormulas::law('nrus_cuota2')) . ' hasta S/ ' . $this->q(FinancialFormulas::law('nrus_tope_mensual')) . ')',
                ($regimeKey === 'RER' ? $rer . ' × ' . $this->n($year1['ventas']) : 'Suma de las 12 cuotas') . ' = S/ ' . $this->n($year1['impuesto_renta'])];
        } else {
            $taxBase = (float) ($year1['base_imponible'] ?? ($year1['utilidad_antes_impuestos'] - ($year1['perdida_compensada'] ?? 0)));
            $bracket = 15 * FinancialFormulas::law('uit');
            $low = $this->q(FinancialFormulas::law('ir_mype_tramo1') * 100) . ' %';
            $high = $this->q(FinancialFormulas::law('ir_general') * 100) . ' %';
            $taxText = $regimeKey === 'MYPE'
                ? ($taxBase <= $bracket ? $low . ' × ' . $this->n($taxBase) : $low . ' × ' . $this->n($bracket) . ' + ' . $high . ' × ' . $this->n($taxBase - $bracket))
                : $high . ' × ' . $this->n($taxBase);
            $table[] = ['Impuesto a la renta del año 1', ($regimeKey === 'MYPE'
                    ? $low . ' de la base imponible hasta 15 UIT + ' . $high . ' del exceso'
                    : $high . ' de la base imponible') . ' (utilidad antes de impuestos + depreciación no aceptada − pérdidas compensadas)',
                '(' . $this->n($year1['utilidad_operativa']) . ' − ' . $this->n($year1['intereses']) . ' de intereses'
                . (abs($adjustment) >= 0.005 ? ($adjustment > 0 ? ' + ' : ' − ') . $this->n(abs($adjustment)) . ' de depreciación no aceptada' : '')
                . (($year1['perdida_compensada'] ?? 0) > 0 ? ' − ' . $this->n($year1['perdida_compensada']) . ' de pérdida compensada' : '')
                . ') = ' . $this->n($taxBase) . '; ' . ($taxBase > 0 ? $taxText : 'sin utilidad') . ' = S/ ' . $this->n($year1['impuesto_renta'])];
        }
        if (isset($year1['pagos_a_cuenta']) && !in_array($regimeKey, ['RER', 'NRUS', 'SIN_RUC'], true)) {
            $table[] = ['Pagos a cuenta del año 1', 'Tasa × ingresos de cada mes; el saldo del impuesto se paga con la declaración anual, al año siguiente',
                $this->n($year1['tasa_pagos_a_cuenta'] * 100) . ' % × ' . $this->n($year1['ventas']) . ' = S/ ' . $this->n($year1['pagos_a_cuenta'])
                . '; saldo: ' . $this->n($year1['impuesto_renta']) . ' − ' . $this->n($year1['pagos_a_cuenta']) . ' = S/ ' . $this->n($year1['impuesto_renta'] - $year1['pagos_a_cuenta'])
                . ($year1['impuesto_renta'] < $year1['pagos_a_cuenta'] ? ' (a favor)' : '')];
        }
        $share = (float) ($year1['participacion_trabajadores'] ?? 0);
        $table[] = ['Utilidad neta del año 1', 'Utilidad antes de impuestos' . ($share > 0.005 ? ' − participación de los trabajadores' : '') . ' − impuesto a la renta',
            $this->n($year1['utilidad_antes_impuestos']) . ($share > 0.005 ? ' − ' . $this->n($share) : '') . ' − ' . $this->n($year1['impuesto_renta']) . ' = S/ ' . $this->n($year1['utilidad_neta'])];

        if (($r['supuestos']['ventas_credito'] ?? 0) > 0) {
            $months = $r['supuestos']['dias_cobro'] / 30;
            $table[] = ['Cuentas por cobrar al cierre del año 1', '% de ventas al crédito × ventas con IGV de los últimos ' . $this->n($months, 1) . ' meses (días de cobro ÷ 30); el cliente debe el precio con IGV',
                $this->n($r['supuestos']['ventas_credito'] * 100) . ' % × ventas con IGV de los últimos ' . $this->n($months, 1) . ' meses = S/ ' . $this->n($year1['cuentas_por_cobrar'])
                . '; su aumento de un año a otro se resta del flujo de caja'];
        }
        $economic = $r['rentabilidad']['flujo_usado'] !== 'financiero';
        // Ajustes de caja del año 1 que no están en la utilidad: se escriben solo los que tienen monto, para que la suma cuadre
        $adjustments = '';
        foreach ([
            ['igv_recuperado', 1, 'IGV de la inversión recuperado'],
            ['reposicion_activos', -1, 'reposición de activos'],
            ['variacion_cuentas_por_cobrar', -1, 'aumento de cuentas por cobrar'],
            ['variacion_cuentas_por_pagar', 1, 'aumento de cuentas por pagar'],
            ['variacion_detracciones', -1, 'fondos retenidos en la cuenta de detracciones'],
            [$economic ? 'participacion_operativa_pagada' : 'participacion_pagada', -1, 'participación de los trabajadores pagada (la del año anterior)'],
        ] as [$key, $sign, $label]) {
            $amount = $sign * (float) ($year1[$key] ?? 0);
            if (abs($amount) > 0.005) {
                $adjustments .= ($amount > 0 ? ' + ' : ' − ') . $this->n(abs($amount)) . " ({$label})";
            }
        }
        $adjustmentsFormula = ' ± ajustes de caja (IGV de la inversión recuperado, reposición de activos, cuentas por cobrar y por pagar)';
        $table[] = $economic
            ? ['Flujo de caja económico (año t)', 'Utilidad operativa − impuesto pagado en el año + depreciación + amortización de preoperativos' . $adjustmentsFormula . ' (+ recuperación en el último año)', 'Año 1: ' . $this->n($year1['utilidad_operativa']) . ' − ' . $this->n($year1['impuesto_operativo_pagado']) . ' + ' . $this->n($year1['depreciacion']) . ' + ' . $this->n($amortization) . $adjustments . ' = S/ ' . $this->n($r['flujo_economico'][1] ?? null)]
            : ['Flujo de caja financiero (año t)', 'Utilidad antes de impuestos − impuesto pagado en el año + depreciación + amortización de preoperativos − amortización de la deuda' . $adjustmentsFormula . ' (+ recuperación en el último año)', 'Año 1: ' . $this->n($year1['utilidad_antes_impuestos']) . ' − ' . $this->n($year1['impuesto_pagado']) . ' + ' . $this->n($year1['depreciacion']) . ' + ' . $this->n($amortization) . ' − ' . $this->n($year1['amortizacion']) . $adjustments . ' = S/ ' . $this->n($r['flujo_financiero'][1] ?? null)];

        $rent = $r['rentabilidad'];
        if ($capm = $rent['capm'] ?? null) {
            $table[] = ['Beta apalancada', 'βU × (1 + (1 − t) × D ÷ E)',
                $this->n($capm['beta_desapalancada'], 4) . ' × (1 + (1 − ' . $this->n($capm['impuesto'] * 100) . ' %) × ' . $this->n($capm['deuda']) . ' ÷ ' . $this->n($capm['aporte']) . ') = ' . $this->n($capm['beta_apalancada'], 4)];
            $table[] = ['Costo del capital propio (CAPM)', 'Ke = tasa libre de riesgo + beta apalancada × prima de mercado + riesgo país',
                $this->n($capm['tasa_libre'] * 100) . ' % + ' . $this->n($capm['beta_apalancada'], 4) . ' × ' . $this->n($capm['prima_mercado'] * 100) . ' % + ' . $this->n($capm['riesgo_pais'] * 100) . ' % = ' . $this->n($capm['costo'] * 100) . ' %'];
        }
        if ($rent['wacc']) {
            $w = $rent['wacc'];
            $table[] = ['Tasa de descuento (WACC)', '(E × Ke + D × Kd × (1 − t)) ÷ (E + D)',
                '(' . $this->n($w['aporte']) . ' × ' . $this->n($w['costo_capital_propio'] * 100) . ' % + ' . $this->n($w['deuda']) . ' × ' . $this->n($w['costo_deuda'] * 100) . ' % × (1 − ' . $this->n($w['impuesto'] * 100) . ' %)) ÷ ' . $this->n($w['aporte'] + $w['deuda']) . ' = ' . $this->n($w['wacc'] * 100) . ' %'];
        }

        $flows = $economic ? $r['flujo_economico'] : $r['flujo_financiero'];
        $k = 1 + $rent['tasa'];
        $terms = [];
        foreach ($flows as $t => $flow) {
            $terms[] = $t === 0 ? $this->n($flow) : $this->n($flow) . ' ÷ ' . $this->n($k, 4) . ($t > 1 ? '^' . $t : '');
        }
        $table[] = ['Valor actual neto (VAN)', 'Σ flujo del año t ÷ (1 + tasa)^t, desde t = 0', implode(' + ', $terms) . ' = S/ ' . $this->n($rent['van'])];
        $table[] = ['Tasa interna de retorno (TIR)', 'Tasa con la que el VAN es 0', $rent['tir'] === null ? 'No existe con estos flujos' : $this->n($rent['tir'] * 100) . ' %'];
        if (isset($rent['economico'])) {
            $tir = fn ($value) => $value === null ? 'no existe' : $this->n($value * 100) . ' %';
            $table[] = ['VANE y TIRE (evaluación económica)', 'VAN y TIR del flujo económico (sin préstamo), descontado con ' . ($rent['wacc'] ? 'el WACC' : 'la tasa de descuento'),
                'Tasa ' . $this->n($rent['economico']['tasa'] * 100) . ' %: VANE S/ ' . $this->n($rent['economico']['van']) . '; TIRE ' . $tir($rent['economico']['tir'])];
            $table[] = ['VANF y TIRF (evaluación financiera)', 'VAN y TIR del flujo financiero (con préstamo), descontado con el costo del capital propio',
                'Tasa ' . $this->n($rent['financiero']['tasa'] * 100) . ' %: VANF S/ ' . $this->n($rent['financiero']['van']) . '; TIRF ' . $tir($rent['financiero']['tir'])];
        }
        if (isset($rent['beneficio_costo']['valor'])) {
            $bc = $rent['beneficio_costo'];
            $table[] = ['Relación beneficio/costo (B/C)', 'Valor actual de los ingresos (ventas y recuperación final) ÷ valor actual de los egresos (inversión y salidas de cada año), con la tasa del flujo económico',
                $this->n($bc['ingresos']) . ' ÷ ' . $this->n($bc['egresos']) . ' = ' . $this->n($bc['valor'])];
        }
        $monthlyBase = ($rent['recuperacion_descontada_base'] ?? 'anual') === 'mensual';
        $table[] = ['Recuperación descontada', 'Tiempo en que los flujos descontados acumulados cubren la inversión'
            . ($monthlyBase ? ' (se recupera en el año 1: se cuenta mes a mes, con la tasa mensual equivalente (1 + tasa)^(1/12) − 1)' : ''),
            $rent['recuperacion_descontada'] === null ? 'No se recupera en el horizonte evaluado'
                : $this->n($rent['recuperacion_descontada']) . ' años' . ($monthlyBase ? ' (' . $this->n($rent['recuperacion_descontada'] * 12, 1) . ' meses)' : '')];

        return ['columns' => ['Cálculo', 'Fórmula', 'Con los datos del plan'], 'rows' => $table];
    }

    // ======================================================================
    // TABLAS DE APOYO
    // ======================================================================

    private function payrollTable(array $r): array
    {
        $sum = fn ($key) => array_sum(array_column($r['planilla'], $key));
        if (($r['supuestos']['regimen_laboral'] ?? '') === 'SIN_PLANILLA') {
            $rows = array_map(fn ($x) => [$x['concepto'], $this->n($x['total'])], $r['planilla']);
            $rows[] = ['Total', $this->n($sum('total'))];

            return ['columns' => ['Puesto', 'Pago anual'], 'rows' => $rows];
        }
        $rows = array_map(fn ($x) => [$x['concepto'], $this->n($x['sueldos']), $this->n($x['essalud']), $this->n($x['gratificaciones'] + $x['bonificacion']), $this->n($x['cts']), $this->n($x['vida_ley'] ?? 0), $this->n($x['total'])], $r['planilla']);
        $rows[] = ['Total', $this->n($sum('sueldos')), $this->n($sum('essalud')), $this->n($sum('gratificaciones') + $sum('bonificacion')), $this->n($sum('cts')), $this->n($sum('vida_ley')), $this->n($sum('total'))];

        return ['columns' => ['Puesto', 'Sueldos', 'EsSalud', 'Gratificaciones', 'CTS', 'Seguro Vida Ley', 'Total'], 'rows' => $rows];
    }

    private function depreciationTable(array $r, array $input): array
    {
        $years = count($r['estado_resultados']);
        $rows = [];
        $future = (bool) array_filter($r['inversion']['activos'], fn ($asset) => ($asset['compra'] ?? 0) > 0);
        $repositions = array_values(array_filter($r['inversion']['reposiciones'] ?? [], fn ($x) => empty($x['nueva'])));
        $future = $future || $repositions;
        foreach ($r['inversion']['activos'] as $asset) {
            $annual = FinancialFormulas::straightLineDepreciation($asset['costo'], $asset['vida_util']);
            $bought = (int) ($asset['compra'] ?? 0);
            // Reposiciones de este activo (mismo concepto, cada vez que termina su vida útil): cada una es una fila;
            // el valor residual al final es el de la última unidad
            $own = array_values(array_filter($repositions, fn ($x) => $x['concepto'] === $asset['concepto'] && $asset['vida_util'] > 0
                && $x['anio'] > $bought && ($x['anio'] - $bought) % (int) $asset['vida_util'] === 0));
            $residual = $asset['valor_residual'] ?? max($asset['costo'] - $annual * $years, 0);
            $rows[] = [$asset['concepto'], ...($future ? [$bought > 0 ? 'Cierre del año ' . $bought : 'Inicio'] : []),
                $this->n($asset['costo']), $this->q($asset['vida_util']), $this->n($annual), $this->n($own ? 0 : $residual)];
            // Costo de la reposición sin el IGV que se recupera (la misma proporción que el activo original)
            $netCost = $asset['costo_reposicion'] ?? $asset['costo'];
            $netIgv = $asset['igv_reposicion'] ?? ($asset['igv'] ?? 0);
            $netShare = ($netCost + $netIgv) > 0 ? $netCost / ($netCost + $netIgv) : 1;
            foreach ($own as $i => $x) {
                $cost = $x['costo'] * $netShare;
                $rows[] = [$asset['concepto'] . ' (reposición)', 'Cierre del año ' . $x['anio'], $this->n($cost), $this->q($asset['vida_util']),
                    $this->n(FinancialFormulas::straightLineDepreciation($cost, $asset['vida_util'])), $this->n($i === count($own) - 1 ? $residual : 0)];
            }
        }

        return ['columns' => ['Activo', ...($future ? ['Se compra'] : []), 'Costo', 'Vida útil (años)', 'Depreciación anual', 'Valor residual al año ' . $years], 'rows' => $rows];
    }

    private function scheduleTable(array $loan): array
    {
        // Los meses se cuentan desde el inicio del negocio (un préstamo posterior empieza después del mes 12)
        $rows = array_map(fn ($m) => [(string) ($m['mes'] + ($loan['desfase_meses'] ?? 0)), $this->n($m['saldo_inicial']), $this->n($m['interes']), $this->n($m['amortizacion']), $this->n($m['cuota']), $this->n($m['saldo_final'])], $loan['cronograma']);

        return ['columns' => ['Mes', 'Saldo inicial', 'Interés', 'Amortización', 'Cuota', 'Saldo final'], 'rows' => $rows];
    }

    private function monthlyCashTable(array $r): array
    {
        $rows = [];
        foreach ($r['flujo_mensual_anio1'] as $m) {
            $er = $m['mes'] > 0 ? ($r['estado_resultados_mensual'][$m['mes'] - 1] ?? null) : null;
            $tax = (float) ($m['pago_a_cuenta'] ?? 0);
            // Lo que no está en las columnas anteriores (IGV neto, crédito fiscal, cobros y pagos pendientes): así la fila suma
            $adjust = $er ? $m['economico'] - ($er['ventas'] - $er['costo_variable'] - $er['costos_fijos'] - $tax) : null;
            $rows[] = [
                (string) $m['mes'],
                $er ? $this->n($er['ventas']) : '—',
                $er ? $this->n($er['costo_variable']) : '—',
                $er ? $this->n($er['costos_fijos']) : '—',
                $er ? $this->n($tax) : '—',
                $er ? $this->n($adjust) : '—',
                $this->n($m['economico']),
                $this->n($m['financiero']),
            ];
        }

        // En el Nuevo RUS es la cuota mensual; en el RER, el impuesto del mes; en MYPE y General, el pago a cuenta
        $taxLabel = match (strtoupper((string) ($r['estado_resultados'][0]['regimen'] ?? ''))) {
            'NRUS' => 'Cuota mensual del Nuevo RUS',
            'RER' => 'Impuesto del RER',
            'SIN_RUC' => 'Impuesto',
            default => 'Pago a cuenta del impuesto',
        };

        return ['columns' => ['Mes', 'Ventas', 'Costo variable', 'Costos fijos', $taxLabel, 'IGV y ajustes de caja', 'Flujo económico', 'Flujo financiero'], 'rows' => $rows];
    }

    private function scenariosTable(array $r): array
    {
        $rows = [];
        foreach (['pesimista', 'probable', 'optimista'] as $name) {
            $s = $r['escenarios'][$name] ?? null;
            if (!$s) {
                continue;
            }
            $rows[] = [ucfirst($name), $this->signed($s['ventas_pct']), $this->signed($s['costo_variable_pct']), $this->n($s['ventas_anio1']),
                $this->n($s['utilidad_neta_anio1']), $this->n($s['van']), $s['tir'] === null ? 'no existe' : $this->n($s['tir'] * 100) . ' %'];
        }

        return ['columns' => ['Escenario', 'Ventas', 'Costo de los insumos', 'Ventas del año 1', 'Utilidad neta del año 1', 'VAN', 'TIR'], 'rows' => $rows];
    }

    // ======================================================================
    // FORMATO
    // ======================================================================

    // La última fila de la tabla, si su dato no se indicó y se tomó por defecto
    // Valor de ley que usa este plan: los del régimen tributario elegido, los laborales solo con personal y la
    // retención de dividendos solo si se reparten utilidades (los demás no van al anexo, no son de este negocio)
    private function lawApplies(string $key, array $p, array $r): bool
    {
        $regime = strtoupper((string) ($p['regimen_tributario'] ?? 'MYPE'));
        $staff = !empty($r['planilla']);

        return match (true) {
            $key === 'igv' => true,
            $key === 'uit' => in_array($regime, ['MYPE', 'GENERAL'], true),
            in_array($key, ['ir_mype_tramo1', 'mype_tope_uit'], true) => $regime === 'MYPE',
            $key === 'ir_general' => in_array($regime, ['MYPE', 'GENERAL'], true),
            str_starts_with($key, 'rer_') => $regime === 'RER',
            str_starts_with($key, 'nrus_') => $regime === 'NRUS',
            in_array($key, ['rmv', 'essalud', 'sis_microempresa', 'vida_ley'], true) => $staff,
            $key === 'dividendos' => (float) ($p['reparto_utilidades'] ?? 0) > 0,
            default => true,
        };
    }

    private function markDefault(array &$table, array $r, array $keys): void
    {
        if (array_intersect($keys, array_keys($r['supuestos']['por_defecto'] ?? []))) {
            $table[count($table) - 1][2] = 'Supuesto propuesto';
        }
    }

    // "; sin el IGV que se recupera: S/ x" si el costo usado no es el monto pagado
    private function withoutIgv(float $paid, float $used): string
    {
        return abs($paid - $used) > 0.00005 ? '; sin el IGV que se recupera (crédito fiscal): S/ ' . $this->n($used, 4) : '';
    }

    // "40 % de las ventas" o, si el crédito es de algunos productos, "las ventas de «X» (34.78 % del ingreso)"
    private function creditText(array $r): string
    {
        $products = $r['supuestos']['productos_credito'] ?? [];
        if (!$products) {
            return $this->n($r['supuestos']['ventas_credito'] * 100) . ' % de las ventas';
        }

        return implode(' y ', array_map(fn ($x) => ($x['parte'] < 1 ? $this->n($x['parte'] * 100) . ' % de ' : '') . 'las ventas de «' . $x['concepto'] . '»', $products))
            . ' (' . $this->n($r['supuestos']['ventas_credito'] * 100) . ' % del ingreso del año 1)';
    }

    private function origin(?FinancialData $row, array $origins): string
    {
        if (!$row) {
            return 'Supuesto propuesto';
        }
        if ($row->question_id && isset($origins[$row->question_id])) {
            $adjusted = $row->valor_propuesto !== null && $row->valor !== null && abs($row->valor - $row->valor_propuesto) > 1e-9;

            return 'Respuesta ' . $origins[$row->question_id] . ($adjusted ? ' (ajustado en Datos financieros)' : '');
        }

        return 'Ingresado en Datos financieros';
    }

    // Cantidades por mes agrupadas: [1 => 1560, …, 10 => 780, …] → "1 560 (meses 1 a 9) y 780 (meses 10 a 12)"
    private function runs(array $byMonth): string
    {
        $runs = [];
        foreach ($byMonth as $month => $value) {
            $last = array_key_last($runs);
            if ($last !== null && $runs[$last]['valor'] == $value && $runs[$last]['hasta'] === $month - 1) {
                $runs[$last]['hasta'] = $month;
            } else {
                $runs[] = ['valor' => $value, 'desde' => $month, 'hasta' => $month];
            }
        }

        $parts = array_map(fn ($run) => $this->q($run['valor']) . ' ' . ($run['desde'] === $run['hasta'] ? '(mes ' . $run['desde'] . ')' : '(meses ' . $run['desde'] . ' a ' . $run['hasta'] . ')'), $runs);
        $lastPart = array_pop($parts);

        return $parts ? implode(', ', $parts) . ' y ' . $lastPart : $lastPart;
    }

    private function unitName(?string $unit): string
    {
        $unit = trim((string) $unit) ?: 'unidad';
        if (mb_strlen($unit) <= 3 || preg_match('/s$/u', $unit)) {
            return $unit;
        }

        return preg_match('/[aeiouáéó]$/u', $unit) ? $unit . 's' : $unit . 'es';
    }

    private function n(?float $value, int $decimals = 2): string
    {
        return $this->results->n($value, $decimals);
    }

    // Cantidad sin decimales si es entera
    private function q(?float $value): string
    {
        if ($value === null) {
            return '—';
        }

        return $this->n($value, abs($value - round($value)) < 1e-9 ? 0 : 2);
    }

    private function signed(float $value): string
    {
        return abs($value) < 0.00005 ? 'sin cambio' : ($value > 0 ? '+' : '') . $this->n($value * 100) . ' %';
    }
}
