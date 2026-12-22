<?php

namespace App\Services\Finance;

use App\Models\FinancialData;
use App\Models\Question;
use App\Models\ThesisContext;
use App\Services\CalculationService;
use App\Services\OpenAIService;
use App\Services\Prompts\PlanPrompts;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

class FinancialResultsService
{
    public function __construct(
        private FinancialEngineService $engine,
        private OpenAIService $openAI,
        private CalculationService $calculator,
        private MarketResultsService $market = new MarketResultsService(),
    ) {
    }

    // Resultados calculados solo si el estudiante ya confirmó sus datos y no falta ninguno
    public function confirmedResults(int $conversationId): ?array
    {
        $finance = (ThesisContext::where('conversation_id', $conversationId)->value('plan_context') ?? [])['finanzas'] ?? null;
        if (empty($finance['confirmado_en'])) {
            return null;
        }

        $calculation = $this->engine->compute($this->engine->rows($conversationId));

        return $calculation['completo'] ? $calculation['resultados'] : null;
    }

    // Bloque con los resultados principales, para el contexto de la redacción y de la Fase 2
    public function factsText(int $conversationId): string
    {
        $r = $this->confirmedResults($conversationId);
        if (!$r) {
            return '';
        }

        return "RESULTADOS DEL CÁLCULO FINANCIERO (calculados por el sistema con los datos confirmados por el estudiante; usa estas cifras tal cual y no las recalcules):\n"
            . $this->facts('viabilidad', $r, collect());
    }

    /**
     * Cifras del cálculo para una pregunta de resultado (las mismas que recibe su respuesta propuesta), para el
     * agente IA. Null si todavía no se pueden calcular (mercado sin sus datos o finanzas sin confirmar).
     */
    public function resultFacts(int $conversationId, string $result): ?string
    {
        if (MarketResultsService::handles($result)) {
            $m = $this->market->compute($this->engine->rows($conversationId));

            return empty($m[$result]) ? null : $this->market->facts($result, $m);
        }

        $r = $this->confirmedResults($conversationId);

        return $r ? $this->facts($result, $r, $this->engine->rows($conversationId)) : null;
    }

    /**
     * Respuesta propuesta y tabla de una pregunta de resultado. Null si los datos no están confirmados.
     *
     * @return array{text: string, table: ?array}|null
     */
    /**
     * @param  string|null  $review  observaciones de la revisión del capítulo sobre el texto anterior de esta
     *                               respuesta: al volver a redactarla se corrigen si las cifras les dan la razón
     */
    public function proposal(int $conversationId, Question $question, PlanPrompts $plan, ?string $review = null): ?array
    {
        $result = $question->financial_role['calcula'] ?? null;

        // Mercado y operaciones: se calculan en cuanto la pregunta tiene sus datos (sin confirmar toda la tabla)
        if (MarketResultsService::handles($result)) {
            $m = $this->market->compute($this->engine->rows($conversationId));
            if (empty($m[$result])) {
                return null;
            }
            $table = $this->market->table($result, $m);

            return [
                'text' => $this->interpretation($question, $this->market->facts($result, $m), $table !== null, $plan, $review) ?? $this->market->fallback($result, $m),
                'table' => $table,
                'chart' => $this->market->chart($result, $m),
            ];
        }

        $r = $result ? $this->confirmedResults($conversationId) : null;
        if (!$r) {
            return null;
        }

        $rows = $this->engine->rows($conversationId);
        $facts = $this->facts($result, $r, $rows);
        $table = $this->table($result, $r, $rows);

        return [
            'text' => $this->interpretation($question, $facts, $table !== null, $plan, $review) ?? $this->fallback($result, $r),
            'table' => $table,
            'chart' => $this->chart($result, $r),
        ];
    }

    /**
     * Figura de la pregunta: el navegador dibuja el mismo gráfico de "Datos financieros" y lo guarda como imagen.
     * Aquí van su clave, el título y la nota APA (las marcas del gráfico, escritas, y la fuente).
     */
    public function chart(string $result, array $r): ?array
    {
        $source = 'Elaboración propia con base en los datos financieros del plan.';
        $u = $this->unit($r);

        switch ($result) {
            case 'punto_equilibrio':
                $pe = $r['punto_equilibrio'];
                $marks = $pe['existe']
                    ? "El punto de equilibrio es de {$this->n($pe['unidades_redondeadas'], 0)} {$u} al mes, donde los ingresos igualan a los costos totales; la meta promedio del año 1 es de {$this->n($pe['meta_mensual_promedio'], 0)} {$u} al mes."
                    : "Los ingresos no llegan a cubrir los costos totales: no existe punto de equilibrio. La meta promedio del año 1 es de {$this->n($pe['meta_mensual_promedio'], 0)} {$u} al mes.";

                return ['tipo' => 'punto_equilibrio', 'titulo' => 'Punto de equilibrio mensual', 'nota' => "{$marks} {$source}"];

            case 'estado_resultados':
                return ['tipo' => 'estado_resultados', 'titulo' => 'Ventas, costos y utilidad neta proyectados por año', 'nota' => "Montos en soles. {$source}"];

            case 'flujo_caja':
                $rent = $r['rentabilidad'];
                $kind = $rent['flujo_usado'] === 'financiero' ? 'financiero' : 'económico';
                $payback = $rent['recuperacion_simple'] === null
                    ? 'El flujo acumulado no llega a cero en el horizonte: la inversión no se recupera.'
                    : "El flujo acumulado pasa a positivo a los {$this->n($rent['recuperacion_simple'])} años, cuando se recupera la inversión.";

                return ['tipo' => 'flujo_caja', 'titulo' => "Flujo de caja {$kind} neto y acumulado por año", 'nota' => "Montos en soles; el año 0 es la inversión inicial. {$payback} {$source}"];

            case 'balance_general':
                return ['tipo' => 'balance_general', 'titulo' => 'Composición del activo, la deuda y el patrimonio por año', 'nota' => "Montos en soles al inicio y al cierre de cada año; en cada año, el activo total es igual a la deuda más el patrimonio. {$source}"];

            case 'escenarios':
                $assumed = collect($r['escenarios'] ?? [])->filter()->contains('por_defecto', true)
                    ? ' Los supuestos del escenario pesimista u optimista que no se indicaron son propuestos: ventas −20 % y +20 %, costo de los insumos +10 % y −5 %' . (array_filter(array_column($r['productos'] ?? [], 'comision')) ? ' (las comisiones siguen a las ventas)' : '') . '.'
                    : '';

                return ['tipo' => 'escenarios', 'titulo' => 'Valor actual neto por escenario', 'nota' => "Montos en soles.{$assumed} {$source}"];

            default:
                return null;
        }
    }

    /**
     * Fuente única: al confirmar, los datos conocidos financieros toman los valores del motor, para que la IA no
     * redacte otras preguntas con cifras anteriores.
     */
    public function syncKnownData(int $conversationId, PlanPrompts $plan): void
    {
        $r = $this->confirmedResults($conversationId);
        $context = ThesisContext::where('conversation_id', $conversationId)->first();
        if (!$r || !$context) {
            return;
        }

        $pe = $r['punto_equilibrio'];
        $inv = $r['inversion'];
        $rent = $r['rentabilidad'];
        $loans = array_map(
            fn ($l) => "préstamo de {$l['concepto']} por S/ {$this->n($l['monto'])} a una TEA de {$this->n($l['tea'] * 100)} % y {$l['plazo_meses']} meses (cuota de S/ {$this->n($l['cuota'])})"
                . (($l['anio'] ?? 1) > 1 ? ", que se recibe al cierre del año " . ($l['anio'] - 1) . " para usarlo desde el año {$l['anio']}" : ''),
            $r['financiamiento']['prestamos']
        );

        $updates = [
            'punto_equilibrio' => $pe['existe']
                ? "{$this->n($pe['unidades_redondeadas'], 0)} {$this->unit($r)} al mes (S/ {$this->n($pe['ventas'])} en ventas al mes)"
                : 'No existe: el precio ' . $this->priceLabel($r, false) . ' no cubre el costo variable por unidad',
            'inversion_inicial' => "Inversión total de S/ {$this->n($inv['total'])}: activos S/ {$this->n($inv['activos_total'])}, preoperativos S/ {$this->n($inv['preoperativos'])}, garantías S/ {$this->n($inv['garantias'])}" . (($inv['inventario'] ?? 0) > 0 ? ", inventario inicial S/ {$this->n($inv['inventario'])}" : '') . (($inv['igv'] ?? 0) > 0 ? ", IGV de la inversión S/ {$this->n($inv['igv'])}" : '') . " y capital de trabajo S/ {$this->n($inv['capital_trabajo'])}",
            'financiamiento' => "Aporte propio de S/ {$this->n($r['financiamiento']['aportes'])}"
                . (($r['financiamiento']['aportes_bienes'] ?? 0) > 0.005 ? " (S/ {$this->n($r['financiamiento']['aportes_dinero'])} en dinero y S/ {$this->n($r['financiamiento']['aportes_bienes'])} en bienes que entregan los socios: " . implode(', ', array_column(array_filter($inv['activos'], fn ($a) => !empty($a['aporte'])), 'concepto')) . ')' : '')
                . ($loans ? '; ' . implode('; ', $loans) : '; sin préstamo')
                . (($surplus = $r['financiamiento']['aportes'] + $r['financiamiento']['prestamos_total'] - $inv['total']) > 0.005 ? "; supera la inversión en S/ {$this->n($surplus)}, que queda en caja" : ''),
            'evaluacion_financiera' => ($rent['wacc'] ? 'WACC' : 'Tasa de descuento') . " de {$this->n($rent['tasa'] * 100)} %; VAN de S/ {$this->n($rent['van'])}; TIR " . ($rent['tir'] === null ? 'no existe' : "de {$this->n($rent['tir'] * 100)} %") . '; recuperación descontada: ' . $this->years($rent['recuperacion_descontada']),
            'costo_unitario' => implode('; ', array_map(fn ($p) => "Costo variable de {$p['concepto']}: S/ {$this->n($p['cvu'], 4)} por {$p['unidad']}", $r['productos'])),
        ];

        try {
            app(\App\Services\ThesisContextService::class)->saveKnownData($context, $plan, $updates, 0, true);
        } catch (\Throwable $e) {
            Log::warning('No se pudieron actualizar los datos conocidos desde el motor financiero: ' . $e->getMessage());
        }
    }

    // Respuestas de resultado ya guardadas (para avisar que usan cifras anteriores si los datos cambiaron)
    public function answeredResultQuestions(int $conversationId): array
    {
        return \App\Models\UserAnswers::query()
            ->join('questions', 'questions.id', '=', 'user_answers.question_id')
            ->join('plan_node', 'plan_node.id', '=', 'questions.plan_node_id')
            ->where('user_answers.conversation_id', $conversationId)
            ->whereNotNull('questions.financial_role')
            ->get(['questions.financial_role', 'plan_node.codigo', 'plan_node.titulo'])
            ->filter(fn ($row) => !empty(json_decode((string) $row->financial_role, true)['calcula'] ?? null))
            ->map(fn ($row) => trim($row->codigo . ' ' . $row->titulo))
            ->unique()
            ->values()
            ->all();
    }

    // ======================================================================
    // CIFRAS (texto para la IA y para el control de cifras)
    // ======================================================================

    public function facts(string $result, array $r, Collection $rows): string
    {
        $u = $this->unit($r);
        $pe = $r['punto_equilibrio'];
        $rent = $r['rentabilidad'];
        $years = $r['estado_resultados'];
        $lines = [];

        $peLine = $pe['existe']
            ? "- Punto de equilibrio: {$this->n($pe['unidades_redondeadas'], 0)} {$u} al mes (S/ {$this->n($pe['ventas'])} en ventas al mes). Meta de ventas promedio del año 1: {$this->n($pe['meta_mensual_promedio'], 0)} {$u} al mes. " . ($pe['cubre_costos'] ? 'La meta supera el punto de equilibrio.' : 'La meta NO alcanza el punto de equilibrio: el negocio no cubre sus costos.')
                . ($pe['meses_bajo_equilibrio'] ? ' Meses del año 1 cuyas ventas quedan por debajo del punto de equilibrio: ' . implode(', ', $pe['meses_bajo_equilibrio']) . ' (' . implode('; ', array_map(fn ($m) => "mes {$m}: {$this->n($r['estado_resultados_mensual'][$m - 1]['unidades'], 0)} {$u}", $pe['meses_bajo_equilibrio'])) . ').' : '')
            : '- Punto de equilibrio: no existe, porque el precio ' . $this->priceLabel($r, false) . ' no cubre el costo variable por unidad.';

        $rateLine = $rent['wacc']
            ? "- Tasa de descuento: WACC de {$this->n($rent['tasa'] * 100)} % (aporte propio S/ {$this->n($rent['wacc']['aporte'])} con un costo de {$this->n($rent['wacc']['costo_capital_propio'] * 100)} %; préstamo S/ {$this->n($rent['wacc']['deuda'])} con una TEA de {$this->n($rent['wacc']['costo_deuda'] * 100)} %; escudo fiscal del {$this->n($rent['wacc']['impuesto'] * 100)} %)."
            : "- Tasa de descuento: " . ($rent['flujo_usado'] === 'financiero' ? 'COK' : 'tasa') . " de {$this->n($rent['tasa'] * 100)} %.";

        if ($capm = $rent['capm'] ?? null) {
            $rateLine .= " El costo del capital propio ({$this->n($capm['costo'] * 100)} %) se calcula con el CAPM: tasa libre de riesgo {$this->n($capm['tasa_libre'] * 100)} % + beta apalancada {$this->n($capm['beta_apalancada'], 4)} (beta desapalancada del sector {$this->n($capm['beta_desapalancada'], 4)}, ajustada por la deuda) × prima de mercado {$this->n($capm['prima_mercado'] * 100)} %"
                . ($capm['riesgo_pais'] > 0 ? " + riesgo país {$this->n($capm['riesgo_pais'] * 100)} %" : '') . '.';
        }
        // Datos que el usuario no indicó: se declaran como supuestos del plan, en su voz
        $defaults = $r['supuestos']['por_defecto'] ?? [];
        $declare = ' Decláralo como supuesto del plan, con la voz del autor (no digas que lo propuso un sistema).';
        if (isset($defaults['costo_capital_propio'])) {
            $rateLine .= " Supuesto: se considera un costo de oportunidad del capital propio de {$this->n($defaults['costo_capital_propio'])} %, como la rentabilidad mínima que se espera del aporte" . (!empty($r['financiamiento']['prestamos']) ? ', no menor que la tasa del préstamo' : '') . ".{$declare}";
        }
        if (isset($defaults['horizonte_anios'])) {
            $rateLine .= " Supuesto: la evaluación se hace a {$defaults['horizonte_anios']} años.{$declare}";
        }

        $profitability = [
            $rateLine,
            "- VAN: S/ {$this->n($rent['van'])} (" . ($rent['van'] >= 0 ? 'positivo' : 'negativo') . ').',
            '- TIR: ' . ($rent['tir'] === null ? 'no existe (los flujos no cambian de signo).' : "{$this->n($rent['tir'] * 100)} %."
                // Una TIR de varios cientos por ciento viene de una inversión muy pequeña frente a los flujos: se explica
                . ($rent['tir'] > 1 ? " Es muy alta porque la inversión inicial (S/ {$this->n($r['inversion']['total'])}) es muy pequeña frente a los flujos de cada año: no es una rentabilidad usual, y el VAN y la relación beneficio/costo describen mejor el resultado. Explícalo así en el texto." : '')),
            '- Periodo de recuperación simple: ' . $this->years($rent['recuperacion_simple']) . '; descontado: ' . $this->years($rent['recuperacion_descontada']) . '.',
            '- Flujo evaluado: ' . ($rent['flujo_usado'] === 'economico' ? 'económico (sin préstamo)' : 'financiero (con préstamo)') . '.',
            ...(isset($rent['economico']) ? [
                "- Evaluación económica (flujo sin préstamo, descontado con " . ($rent['wacc'] ? "el WACC de {$this->n($rent['economico']['tasa'] * 100)} %" : "la tasa de {$this->n($rent['economico']['tasa'] * 100)} %") . "): VANE S/ {$this->n($rent['economico']['van'])}; TIRE " . ($rent['economico']['tir'] === null ? 'no existe' : "{$this->n($rent['economico']['tir'] * 100)} %") . '.',
                "- Evaluación financiera (flujo con préstamo, descontado con el costo del capital propio de {$this->n($rent['financiero']['tasa'] * 100)} %): VANF S/ {$this->n($rent['financiero']['van'])}; TIRF " . ($rent['financiero']['tir'] === null ? 'no existe' : "{$this->n($rent['financiero']['tir'] * 100)} %") . '.',
            ] : []),
            ...(isset($rent['beneficio_costo']['valor']) ? ["- Relación beneficio/costo: {$this->n($rent['beneficio_costo']['valor'])} (valor actual de los ingresos S/ {$this->n($rent['beneficio_costo']['ingresos'])} ÷ valor actual de los egresos, con la inversión, S/ {$this->n($rent['beneficio_costo']['egresos'])}): por cada sol que se invierte y se gasta, ingresan S/ {$this->n($rent['beneficio_costo']['valor'])}. Es compatible con la TIR: la B/C compara los ingresos y egresos brutos de todos los años, mientras la TIR mide el rendimiento del flujo neto sobre la inversión inicial, por eso una B/C cercana a 1 puede ir con una TIR alta. Explícalo en una frase."] : []),
            ...(isset($rent['economico']) ? [$this->flowsGapLine($r)] : []),
        ];

        $yearly = array_map(fn ($y) => "- Año {$y['anio']}: ventas S/ {$this->n($y['ventas'])}" . (isset($y['utilidad_bruta']) ? "; costo de ventas S/ {$this->n($y['costo_ventas'])}; utilidad bruta S/ {$this->n($y['utilidad_bruta'])}; gastos administrativos S/ {$this->n($y['gastos_administrativos'])}; gastos de ventas S/ {$this->n($y['gastos_ventas'])}" : '') . "; utilidad operativa S/ {$this->n($y['utilidad_operativa'])}; utilidad neta S/ {$this->n($y['utilidad_neta'])}.", $years);

        switch ($result) {
            case 'clasificacion_costos':
                $lines[] = "- Costos fijos mensuales: S/ {$this->n($r['costos_fijos_mensuales']['total'])}" . ($this->hasStaff($r)
                    ? ", de los cuales {$this->staff($r)} suma S/ {$this->n($r['costos_fijos_mensuales']['planilla'])}."
                    : '; el plan no tiene pago al personal: no menciones planilla, sueldos ni pago al personal.');
                foreach ($rows->where('grupo', 'costo_fijo') as $cost) {
                    [$paid, $net] = $this->monthlyCost($cost, $r);
                    $lines[] = "- {$cost->concepto} (fijo): S/ {$this->n($paid)} al mes" . (abs($paid - $net) > 0.005 ? " (S/ {$this->n($net)} sin el IGV, que se recupera como crédito fiscal; el total de costos fijos suma los montos sin IGV)" : '') . '.';
                }
                foreach ($r['planilla'] as $position) {
                    $lines[] = ($this->formal($r)
                        ? "- Planilla de {$position['concepto']} (fijo): S/ {$this->n($position['total'] / 12)} al mes con aportes"
                        : "- Pago a {$position['concepto']} (fijo): S/ {$this->n($position['total'] / 12)} al mes") . $this->payDetail($position) . '.';
                }
                foreach ($r['productos'] as $product) {
                    $lines[] = "- Costo variable de {$product['concepto']}: S/ {$this->n($product['cvu'], 4)} por {$product['unidad']}"
                        . ($product['comision'] > 0 ? " (insumos S/ {$this->n($product['cvu_insumos'], 4)} y comisiones sobre la venta S/ {$this->n($product['comision'], 4)})" : '') . '.';
                }
                if (($r['supuestos']['merma'] ?? 0) > 0) {
                    $lines[] = "- Merma: se pierde el {$this->n($r['supuestos']['merma'] * 100)} % de los insumos" . (array_filter(array_column($r['productos'], 'merma'))
                        ? ', por lo que por cada unidad vendida se compra más; el costo de insumos por unidad ya la incluye.'
                        : '; ya está incluida en los costos variables del mes, que son lo que se compra.') . ' Decláralo como supuesto.';
                }
                if ($igvText = FinancialFormulas::igvAssumption($r['supuestos']['igv_compras'] ?? [], (bool) ($r['supuestos']['ventas_afectas_igv'] ?? true))) {
                    $lines[] = "- Supuesto sobre el IGV de los costos: «{$igvText}» Decláralo como supuesto con esas palabras (no digas que lo asumió un sistema)"
                        . (($r['supuestos']['ventas_afectas_igv'] ?? true)
                            ? ', y aclara que los costos fijos se suman sin el IGV que se recupera.'
                            : '. Como las ventas no llevan IGV, el IGV de las compras no se recupera: forma parte del costo y los montos se suman con él; no digas que el IGV se recupera ni que los costos van sin IGV.');
                }
                foreach ($r['supuestos']['comisiones'] ?? [] as $c) {
                    $lines[] = "- {$c['concepto']} (variable): {$this->n($c['tasa'] * 100)} % de la venta" . ($c['participacion'] < 1 ? ", sobre el {$this->n($c['participacion'] * 100)} % de las ventas" : '') . '; sube y baja con lo que se vende.';
                }
                break;

            case 'punto_equilibrio':
                $product = count($r['productos']) === 1 ? $r['productos'][0] : null;
                $lines = [...$lines, ...$this->promotionLines($r)];
                $lines[] = "- Costos fijos mensuales para el equilibrio: S/ {$this->n($pe['costos']['total'])} (costos fijos de operación{$this->withStaff($r)} S/ {$this->n($pe['costos']['operacion'])}; depreciación S/ {$this->n($pe['costos']['depreciacion'])}"
                    . ($pe['costos']['amortizacion_preoperativos'] > 0 ? "; amortización de gastos preoperativos S/ {$this->n($pe['costos']['amortizacion_preoperativos'])}" : '')
                    . ($pe['costos']['intereses'] > 0 ? "; intereses del préstamo S/ {$this->n($pe['costos']['intereses'])}, promedio mensual del año 1" : '')
                    . '). En el punto de equilibrio la utilidad antes de impuestos es cero.';
                if ($product) {
                    $lines[] = "- " . $this->priceLabel($r) . ": S/ {$this->n($product['precio_sin_igv'], 4)} por {$product['unidad']}; costo variable: S/ {$this->n($product['cvu'], 4)} por {$product['unidad']}.";
                }
                $lines[] = "- Margen de contribución por unidad: S/ {$this->n($pe['margen_ponderado'], 4)}.";
                $lines[] = $peLine;
                if ($pe['caja'] ?? null) {
                    $lines[] = "- Punto de equilibrio de caja: {$this->n($pe['caja']['unidades_redondeadas'], 0)} {$u} al mes (S/ {$this->n($pe['caja']['ventas'])} en ventas al mes), con los costos fijos sin la depreciación ni la amortización, que no son salida de dinero" . (!empty($r['financiamiento']['prestamos'])
                        ? ", y con la parte de las cuotas que devuelve el capital de los préstamos (S/ {$this->n($pe['caja']['capital_prestamos'] ?? 0)} al mes), que sí lo es"
                        : ' (el plan no tiene préstamos: no menciones cuotas ni préstamos)') . ": en total S/ {$this->n($pe['caja']['costos'])} al mes. Explica la diferencia con el punto de equilibrio contable: el de caja dice cuánto hay que vender para no quedarse sin dinero; el contable, para no tener pérdida.";
                }
                $lines[] = '- Ventas en equilibrio: en soles, ' . (($r['supuestos']['ventas_afectas_igv'] ?? true) ? 'sin IGV' : 'no afectas al IGV (no digas «sin IGV»)') . (($r['supuestos']['descuento_promociones'] ?? 0) > 0 ? ' y con los descuentos de las promociones' : '') . '; dilo así en el texto.';
                break;

            case 'estado_resultados':
                $lines[] = '- Periodos: años ' . implode(', ', array_column($years, 'anio')) . '.';
                if (array_sum(array_column($years, 'participacion_trabajadores')) > 0.005) {
                    $lines[] = '- Participación de los trabajadores en las utilidades (' . $this->n(($r['supuestos']['parametros']['participacion_trabajadores'] ?? 0) * 100) . ' %, obligatoria con más de 20 trabajadores en planilla): ' . implode('; ', array_map(fn ($y) => "año {$y['anio']}: S/ {$this->n($y['participacion_trabajadores'])}", $years)) . '. Se resta antes del impuesto a la renta, que se calcula sobre lo que queda, y se paga al año siguiente.';
                }
                if (($r['supuestos']['parametros']['ventas_exportacion'] ?? 0) > 0) {
                    $lines[] = "- El {$this->n($r['supuestos']['parametros']['ventas_exportacion'] * 100, 0)} % de las ventas se exporta: esas ventas no llevan IGV, y el IGV de las compras que no se puede descontar se pide en devolución a SUNAT (saldo a favor del exportador): " . implode('; ', array_map(fn ($y) => "año {$y['anio']}: S/ {$this->n($y['igv_devuelto_exportacion'] ?? 0)}", $years)) . '.';
                }
                foreach ($years as $y) {
                    if (($y['ajuste_depreciacion'] ?? 0) >= 0.005) {
                        $lines[] = "- Año {$y['anio']}: la depreciación contable (S/ {$this->n($y['depreciacion'])}) supera la que acepta SUNAT (S/ {$this->n($y['depreciacion_tributaria'])}); la diferencia, S/ {$this->n($y['ajuste_depreciacion'])}, se suma a la base del impuesto a la renta y se deduce en los años siguientes.";
                    }
                }
                $lines = [...$lines, ...$this->regimeLines($r)];
                $lines = [...$lines, ...$this->capacityLines($r)];
                if ($igvText = FinancialFormulas::igvAssumption($r['supuestos']['igv_compras'] ?? [], (bool) ($r['supuestos']['ventas_afectas_igv'] ?? true))) {
                    $lines[] = "- Supuesto sobre el IGV de las compras: «{$igvText}» Decláralo como supuesto con esas palabras, como parte del texto (no digas que lo asumió un sistema).";
                }
                $lines = [...$lines, ...$this->promotionLines($r)];
                if (($r['supuestos']['parametros']['regimen_tributario'] ?? '') === 'SIN_RUC') {
                    $lines[] = '- Impuesto a la renta: no se considera en las proyecciones (S/ 0 en todos los años). No menciones regímenes tributarios ni tasas de impuesto.';
                }
                if (isset($r['supuestos']['por_defecto']['precio_incluye_igv'])) {
                    $lines[] = '- Supuesto: el precio de venta incluye el IGV, por lo que las ventas se registran sin él. Decláralo como supuesto, con la voz del autor.';
                }
                $priceGrowth = $r['supuestos']['aumento_precio'] ?? 0;
                if (count($years) > 1 && $priceGrowth) {
                    $lines[] = '- Supuesto: el precio de venta sube ' . (is_array($priceGrowth)
                        ? implode('; ', array_map(fn ($g, $i) => $this->n($g * 100) . ' % en el año ' . ($i + 2), $priceGrowth, array_keys($priceGrowth)))
                        : $this->n($priceGrowth * 100) . ' % al año desde el año 2') . ($r['supuestos']['inflacion_costos'] > 0 ? ", y los costos {$this->n($r['supuestos']['inflacion_costos'] * 100)} % al año por inflación" : '') . '. Decláralo como supuesto.';
                } elseif (count($years) > 1 && $r['supuestos']['inflacion_costos'] > 0) {
                    $lines[] = "- Supuesto: el precio de venta se mantiene igual en los " . count($years) . " años, mientras los costos suben {$this->n($r['supuestos']['inflacion_costos'] * 100)} % al año por inflación (no se traslada la inflación al precio). Decláralo como supuesto.";
                }
                $direct = array_column(array_filter($r['planilla'], fn ($x) => ($x['funcion'] ?? '') === 'produccion'), 'concepto');
                $salesStaff = array_column(array_filter($r['planilla'], fn ($x) => ($x['funcion'] ?? '') === 'ventas'), 'concepto');
                $lines[] = '- Estado de resultados por función: el costo de ventas es el costo de los insumos' . ($direct ? ' más la mano de obra directa (' . implode(', ', $direct) . ')' : '')
                    . '; los gastos de ventas son ' . (array_filter(array_column($r['productos'], 'comision')) ? 'las comisiones sobre la venta, ' : '') . 'la publicidad' . ($salesStaff ? ' y el personal de ventas (' . implode(', ', $salesStaff) . ')' : '')
                    . '; los gastos administrativos son los demás costos fijos (alquiler, servicios, contabilidad' . (count($direct) < count($r['planilla']) ? ', personal administrativo' : '') . '). La utilidad bruta es ventas menos costo de ventas. Aclara en una frase que el estado de resultados presenta los costos por función (costo de ventas y gastos), mientras que el punto de equilibrio y la clasificación de costos los presentan como fijos y variables: son los mismos costos y el total coincide. El alquiler y los servicios del local se presentan como gastos administrativos (criterio del plan).';
                foreach ($years as $y) {
                    $lines[] = "- Año {$y['anio']}: ventas S/ {$this->n($y['ventas'])}; costo de ventas S/ {$this->n($y['costo_ventas'] ?? $y['costo_variable'])}; utilidad bruta S/ {$this->n($y['utilidad_bruta'] ?? $y['ventas'] - $y['costo_variable'])}; gastos administrativos S/ {$this->n($y['gastos_administrativos'] ?? $y['costos_fijos'])}; gastos de ventas S/ {$this->n($y['gastos_ventas'] ?? 0)}; depreciación S/ {$this->n($y['depreciacion'])}" . ($y['amortizacion_preoperativos'] > 0 ? "; amortización de gastos preoperativos S/ {$this->n($y['amortizacion_preoperativos'])}" : '') . "; utilidad operativa S/ {$this->n($y['utilidad_operativa'])}; intereses S/ {$this->n($y['intereses'])}; impuesto a la renta S/ {$this->n($y['impuesto_renta'])}; utilidad neta S/ {$this->n($y['utilidad_neta'])}"
                        . ($y['perdida_compensada'] > 0 ? "; pérdida de años anteriores compensada S/ {$this->n($y['perdida_compensada'])}" : '') . '.';
                }
                break;

            case 'flujo_caja':
                $flows = $rent['flujo_usado'] === 'financiero' ? $r['flujo_financiero'] : $r['flujo_economico'];
                $igv = $r['inversion']['igv'] ?? 0.0;
                $lines[] = "- Inversión inicial (año 0): S/ {$this->n($r['inversion']['total'])} (activos S/ {$this->n($r['inversion']['activos_total'])}, preoperativos S/ {$this->n($r['inversion']['preoperativos'])}, garantías S/ {$this->n($r['inversion']['garantias'])}"
                    . (($r['inversion']['inventario'] ?? 0) > 0 ? ", inventario inicial S/ {$this->n($r['inversion']['inventario'])}" : '')
                . ($igv > 0 ? ", IGV de la inversión S/ {$this->n($igv)}" : '') . " y capital de trabajo S/ {$this->n($r['inversion']['capital_trabajo'])}).";
                $params = $r['supuestos']['parametros'] ?? [];
                if (($params['detraccion_tasa'] ?? 0) > 0) {
                    $held = array_map(fn ($y) => "año {$y['anio']}: S/ {$this->n($y['saldo_detracciones'])}", $r['estado_resultados']);
                    $lines[] = "- Detracciones: el cliente deposita el {$this->n($params['detraccion_tasa'] * 100)} % del total facturado en la cuenta de detracciones del Banco de la Nación, que solo sirve para pagar impuestos (IGV e impuesto a la renta). Lo que no se usa queda inmovilizado y reduce la caja disponible (saldo al cierre de cada " . 'año: ' . implode('; ', $held) . '); se libera al final del horizonte.';
                }
                if (($params['ventas_dolares'] ?? 0) > 0 || ($params['compras_dolares'] ?? 0) > 0) {
                    $lines[] = '- Tipo de cambio: ' . implode(' y ', array_filter([
                        ($params['ventas_dolares'] ?? 0) > 0 ? "el {$this->n($params['ventas_dolares'] * 100, 0)} % de las ventas se cobra en dólares" : null,
                        ($params['compras_dolares'] ?? 0) > 0 ? "el {$this->n($params['compras_dolares'] * 100, 0)} % de los insumos se paga en dólares" : null,
                    ])) . "; con una variación del tipo de cambio de {$this->n(($params['variacion_tipo_cambio'] ?? 0) * 100)} % al año, esas partes cambian en soles cada año (año 1, al tipo de cambio actual).";
                }
                $wc = $r['inversion']['capital_trabajo_metodos'] ?? null;
                if ($wc && $wc['usado'] === 'deficit') {
                    $lines[] = "- El capital de trabajo se calcula por el déficit acumulado máximo: en el año 1, lo cobrado no alcanza para cubrir los costos y el faltante acumulado llega a su punto más alto en el mes {$wc['mes_deficit']} (S/ {$this->n($wc['deficit'])}), más que los meses de costos indicados (S/ {$this->n($wc['meses'])}).";
                }
                if ($igv > 0) {
                    $lines[] = '- El IGV de la inversión es crédito fiscal: se recupera al descontarlo del IGV de las ventas (' . implode('; ', array_map(fn ($y) => "año {$y['anio']}: S/ {$this->n($y['igv_recuperado'])}", array_filter($years, fn ($y) => abs($y['igv_recuperado']) >= 0.005))) . ').';
                }
                if (($r['supuestos']['ventas_credito'] ?? 0) > 0) {
                    $who = ($r['supuestos']['productos_credito'] ?? [])
                        ? 'las ventas de ' . implode(' y ', array_map(fn ($x) => "«{$x['concepto']}»" . ($x['parte'] < 1 ? " ({$this->n($x['parte'] * 100)} %)" : ''), $r['supuestos']['productos_credito'])) . " ({$this->n($r['supuestos']['ventas_credito'] * 100)} % del ingreso del año 1) se cobran"
                        : "el {$this->n($r['supuestos']['ventas_credito'] * 100)} % de las ventas se cobra";
                    $lines[] = "- Ventas al crédito: {$who} a {$this->n($r['supuestos']['dias_cobro'], 0)} días, así que ese dinero entra a caja después de vender. Cuentas por cobrar al cierre: " . implode('; ', array_map(fn ($y) => "año {$y['anio']}: S/ {$this->n($y['cuentas_por_cobrar'])}", $years)) . '. Lo pendiente se cobra al final del horizonte.';
                }
                // Lo que el financiamiento supera a la inversión: va dentro de la caja inicial (se explica junto con ella)
                $surplus = $r['financiamiento']['aportes'] + $r['financiamiento']['prestamos_total'] - $r['inversion']['total'];
                foreach ($r['supuestos']['vidas_propuestas'] ?? [] as $asset) {
                    $lines[] = "- Supuesto: como no se indicó la vida útil de «{$asset['concepto']}», se deprecia en {$this->n($asset['anios'], 0)} años, según la tasa máxima de depreciación de SUNAT para ese tipo de bien. Decláralo como supuesto, con la voz del autor.";
                }
                foreach ($r['supuestos']['plazos_propuestos'] ?? [] as $loan) {
                    $negative = array_values(array_filter($r['flujo_mensual_anio1'] ?? [], fn ($m) => $m['mes'] > 0 && $m['financiero'] < 0));
                    $lines[] = "- Supuesto: como no se pactó un plazo, el préstamo «{$loan}» se devuelve en " . \App\Services\Finance\BusinessFinancialModel::DEFAULT_PLAZO_MESES . ' cuotas mensuales iguales. Decláralo como supuesto, con la voz del autor'
                        . ($negative ? '; de ese supuesto depende que el flujo financiero sea negativo en ' . (count($negative) === 1 ? 'el mes ' : 'los meses ') . preg_replace('/, (\d+)$/', ' y $1', implode(', ', array_column($negative, 'mes'))) . ' (lo cubre la caja inicial)' : '') . '.';
                }
                $regime = strtoupper((string) ($r['supuestos']['parametros']['regimen_tributario'] ?? 'MYPE'));
                if ($regime === 'NRUS') {
                    $lines[] = '- En el Nuevo RUS se paga una cuota mensual fija (S/ ' . $this->n(FinancialFormulas::nrusFee((float) (($r['estado_resultados_mensual'][0]['ventas'] ?? 0)))) . ' al mes con estas ventas), dentro del mismo mes: no queda impuesto por pagar al año siguiente.';
                } elseif ($regime === 'RER') {
                    $lines[] = '- En el Régimen Especial de Renta el impuesto es un porcentaje de los ingresos de cada mes y se paga dentro del mismo mes: no queda impuesto por pagar al año siguiente.';
                } elseif (count($years) > 1) {
                    $lines[] = '- El impuesto a la renta de cada año se termina de pagar al año siguiente; en el último año del horizonte se paga completo, para cerrar la evaluación sin deudas pendientes.';
                }
                foreach ($r['inversion']['reposiciones'] ?? [] as $replacement) {
                    $lines[] = !empty($replacement['nueva'])
                        ? "- Compra al cierre del año {$replacement['anio']}: {$replacement['concepto']} por S/ {$this->n($replacement['costo'])}, para usarlo desde el año " . ($replacement['anio'] + 1) . '.'
                        : "- Reposición al cierre del año {$replacement['anio']}: {$replacement['concepto']} por S/ {$this->n($replacement['costo'])}, porque su vida útil termina antes del horizonte.";
                }
                if (($r['supuestos']['compras_credito'] ?? 0) > 0) {
                    $lines[] = "- Compras al crédito: el {$this->n($r['supuestos']['compras_credito'] * 100)} % de los insumos se paga al proveedor a {$this->n($r['supuestos']['dias_pago'], 0)} días, así que ese dinero sale de caja después. Cuentas por pagar al cierre: " . implode('; ', array_map(fn ($y) => "año {$y['anio']}: S/ {$this->n($y['cuentas_por_pagar'])}", $years)) . '. Lo pendiente se paga al final del horizonte.';
                }
                foreach ($flows as $t => $flow) {
                    $lines[] = "- Flujo de caja " . ($rent['flujo_usado'] === 'financiero' ? 'financiero' : 'económico') . " del año {$t}: S/ {$this->n($flow)}.";
                }
                $lines[] = '- Periodos del flujo: años ' . implode(', ', array_keys($flows)) . '.';
                // Caja disponible del año 1: parte de lo que queda del aporte y el préstamo después de comprar los
                // activos y pagar los preoperativos y las garantías (el capital de trabajo), y suma el flujo de cada mes
                // después de la cuota. Así se ve si los meses con salida neta de caja se pueden cubrir
                $balance = $r['balance'][0]['caja'];
                $deficits = [];
                $lowSales = [];
                $lowest = INF;
                foreach ($r['flujo_mensual_anio1'] as $month) {
                    if ($month['mes'] === 0) {
                        continue;
                    }
                    $balance += $month['financiero'];
                    $lowest = min($lowest, $balance);
                    if ($month['financiero'] < 0) {
                        $deficits[] = $month['mes'];
                        // Negativo aun sin la cuota del préstamo: las ventas del mes no cubren los costos
                        if ($month['economico'] < 0) {
                            $lowSales[] = $month['mes'];
                        }
                    }
                }
                $byDebt = array_values(array_diff($deficits, $lowSales));
                $cause = array_filter([
                    $lowSales ? 'en ' . $this->months($lowSales) . ' las ventas no cubren los costos del mes, aun antes de pagar la cuota del préstamo' : null,
                    $byDebt ? 'en ' . $this->months($byDebt) . ' la salida se debe a la cuota del préstamo' : null,
                ]);
                // La caja inicial y de qué se forma, en una sola línea: si van por separado, el texto suele sumarlas dos veces
                $cash = $r['balance'][0]['caja'];
                $workingCapital = (float) ($r['inversion']['capital_trabajo'] ?? 0);
                $lines[] = $surplus > 0.005 && abs($cash - $workingCapital - $surplus) < 1
                    ? "- Caja disponible al inicio de la operación: S/ {$this->n($cash)}, formada por el capital de trabajo (S/ {$this->n($workingCapital)}) y lo que el financiamiento supera a la inversión (S/ {$this->n($surplus)}), que queda como reserva. Son partes de esa misma caja: no se suman aparte."
                    : "- Caja disponible al inicio de la operación: S/ {$this->n($cash)}" . ($surplus > 0.005 ? " (incluye S/ {$this->n($surplus)} en que el financiamiento supera a la inversión, que queda como reserva)." : '.');
                $lines[] = $deficits
                    ? '- Meses del año 1 con salida neta de caja: ' . implode(', ', $deficits) . ' (' . implode('; ', $cause) . '). Caja disponible más baja durante los meses de operación del año 1: S/ ' . $this->n($lowest) . ($lowest >= 0 ? ' (la caja acumulada los cubre).' : ' (no alcanza: hay que prever cómo cubrir ese faltante).')
                    : '- No hay meses con salida neta de caja en el año 1.';
                break;

            case 'rentabilidad':
                $lines = $profitability;
                // Lo que deja la rentabilidad más alta de lo real (bienes propios sin valorizar, trabajo sin pago) se dice
                // junto al VAN y la TIR, no solo en la conclusión
                foreach (array_filter($r['alertas'] ?? [], fn ($alert) => in_array($alert['clave'] ?? '', ['bienes_sin_valor', 'trabajo_sin_pago'], true)) as $alert) {
                    $lines[] = "- Advertencia: {$alert['mensaje']}";
                }
                break;

            case 'balance_general':
                foreach ($r['balance'] as $b) {
                    $label = $b['anio'] === 0 ? 'Al inicio (año 0)' : "Al cierre del año {$b['anio']}";
                    $lines[] = "- {$label}: caja S/ {$this->n($b['caja'])}" . (($b['cuentas_por_cobrar'] ?? 0) > 0.005 ? "; cuentas por cobrar S/ {$this->n($b['cuentas_por_cobrar'])}" : '') . (($b['detracciones'] ?? 0) > 0.005 ? "; fondos en la cuenta de detracciones S/ {$this->n($b['detracciones'])}" : '') . "; activos fijos netos S/ {$this->n($b['activos_fijos_netos'])} (costo S/ {$this->n($b['activos_fijos'])} menos depreciación acumulada S/ {$this->n($b['depreciacion_acumulada'])}); gastos preoperativos por amortizar S/ {$this->n($b['preoperativos'])}; garantías S/ {$this->n($b['garantias'])}" . (($b['inventario'] ?? 0) > 0 ? "; inventario S/ {$this->n($b['inventario'])}" : '') . (($b['cuentas_por_pagar'] ?? 0) > 0.005 ? "; cuentas por pagar a proveedores S/ {$this->n($b['cuentas_por_pagar'])}" : '') . ($b['impuesto_a_favor'] > 0 ? "; impuesto a la renta a favor S/ {$this->n($b['impuesto_a_favor'])}" : '') . (($b['igv_a_favor'] ?? 0) > 0.005 ? "; IGV a favor (crédito fiscal) S/ {$this->n($b['igv_a_favor'])}" : '') . "; activo total S/ {$this->n($b['activo_total'])}; deuda S/ {$this->n($b['deuda'])}" . ($b['impuesto_por_pagar'] > 0 ? "; impuesto a la renta por pagar S/ {$this->n($b['impuesto_por_pagar'])}" : '') . "; patrimonio S/ {$this->n($b['patrimonio'])} (aporte S/ {$this->n($b['capital'])} y utilidades acumuladas S/ {$this->n($b['resultados_acumulados'])}).";
                }
                $lines[] = '- En cada año, el activo total es igual al pasivo (deuda, impuesto y cuentas por pagar) más el patrimonio.';
                foreach ($r['dividendos'] ?? [] as $d) {
                    $parts = array_filter([
                        $d['reserva_legal'] > 0.005 ? "reserva legal S/ {$this->n($d['reserva_legal'])} (10 % de la utilidad neta, hasta el 20 % del capital)" : null,
                        $d['dividendo_pagado'] > 0.005 ? "dividendos pagados S/ {$this->n($d['dividendo_pagado'])} (retención de {$this->n(FinancialFormulas::law('dividendos') * 100)} %: S/ {$this->n($d['retencion'])}; los socios reciben S/ {$this->n($d['neto_socios'])})" : null,
                        $d['dividendo_acordado'] > 0.005 ? "se acuerda repartir S/ {$this->n($d['dividendo_acordado'])}, que se pagan el año siguiente" : null,
                    ]);
                    if ($parts) {
                        $lines[] = "- Año {$d['anio']}: " . implode('; ', $parts) . '.';
                    }
                }
                if (!FinancialFormulas::isRevenueRegime($r['supuestos']['parametros']['regimen_tributario'] ?? 'MYPE')) {
                    $lines[] = '- El impuesto a la renta se paga con pagos a cuenta mensuales; el saldo del año se paga con la declaración anual, al año siguiente.';
                }
                $lines[] = '- Periodos del balance: año 0 (inicio) y cierre de los años ' . implode(', ', array_slice(array_column($r['balance'], 'anio'), 1)) . '.';
                break;

            case 'ratios':
                foreach ($r['ratios'] as $x) {
                    $lines[] = "- Año {$x['anio']}: liquidez corriente " . ($x['liquidez_corriente'] === null ? 'sin deuda por pagar el año siguiente' : $this->n($x['liquidez_corriente'])) . "; endeudamiento {$this->pct($x['endeudamiento'])}; deuda sobre patrimonio " . ($x['deuda_patrimonio'] === null ? 'no aplica' : $this->n($x['deuda_patrimonio'])) . "; margen operativo {$this->pct($x['margen_operativo'])}; margen neto {$this->pct($x['margen_neto'])}; ROA {$this->pct($x['roa'])}; ROE {$this->pct($x['roe'])}.";
                }
                $lines[] = '- Liquidez corriente: caja entre lo que se paga en el año siguiente (cuotas de la deuda e impuesto por pagar). Endeudamiento: deuda entre activo total. ROA: utilidad neta entre activo total. ROE: utilidad neta entre patrimonio.';
                break;

            case 'sensibilidad':
                $lines = $this->sensitivityLines($r);
                break;

            case 'escenarios':
                foreach ($r['escenarios'] ?? [] as $name => $s) {
                    if (!$s) {
                        continue;
                    }
                    $assumption = $name === 'probable'
                        ? 'con los datos registrados'
                        : 'ventas ' . $this->signed($s['ventas_pct']) . ' y costo de los insumos por unidad ' . $this->signed($s['costo_variable_pct']) . ($s['por_defecto'] ? ' (supuestos propuestos, porque no se indicaron)' : '');
                    $lines[] = '- Escenario ' . $name . " ({$assumption}): ventas del año 1 S/ {$this->n($s['ventas_anio1'])}; utilidad neta del año 1 S/ {$this->n($s['utilidad_neta_anio1'])}; VAN S/ {$this->n($s['van'])}; TIR " . ($s['tir'] === null ? 'no existe' : $this->n($s['tir'] * 100) . ' %') . '; recuperación descontada: ' . $this->years($s['recuperacion_descontada'])
                        . (($s['no_atendidas'] ?? 0) > 0.5 ? "; por la capacidad, se dejan de atender {$this->n($s['no_atendidas'], 0)} {$u} en el horizonte (las ventas no superan lo que el negocio puede atender)" : '') . '.';
                }
                break;

            default: // viabilidad y contexto general
                $lines[] = $peLine;
                $lines[] = "- Inversión total: S/ {$this->n($r['inversion']['total'])}.";
                $lines = [...$lines, ...$yearly, ...$profitability, ...$this->capacityLines($r), ...array_slice($this->sensitivityLines($r), -1)];
                foreach (['pesimista', 'optimista'] as $name) {
                    if (!empty($r['escenarios'][$name])) {
                        $s = $r['escenarios'][$name];
                        $lines[] = "- VAN en el escenario {$name}: S/ {$this->n($s['van'])}" . ($s['utilidad_neta_anio1'] < 0
                            ? "; pero el año 1 cierra con una pérdida neta de S/ {$this->n(abs($s['utilidad_neta_anio1']))}: menciónalo y no lo presentes como un resultado sin riesgo"
                            : '') . '.';
                    }
                }
                foreach (array_filter($r['alertas'] ?? [], fn ($alert) => empty($alert['solo_modal'])) as $alert) {
                    $lines[] = "- Advertencia: {$alert['mensaje']}";
                }
                // Escenarios y sensibilidad que no son un apartado del plan: sus resultados solo están en el anexo
                $conversationId = (int) ($rows->first()?->conversation_id ?? 0);
                if ($conversationId && $result === 'viabilidad') {
                    $outside = array_filter(['escenarios' => 'los escenarios', 'sensibilidad' => 'el análisis de sensibilidad'],
                        fn ($calc) => !$this->inStructure($conversationId, $calc), ARRAY_FILTER_USE_KEY);
                    if ($outside) {
                        $lines[] = '- ' . ucfirst(implode(' y ', $outside)) . ' no son un apartado de este plan: sus resultados están solo en el anexo. Si los mencionas, di «como se detalla en el anexo»; «la tabla» de esta respuesta es solo la de los criterios de viabilidad, que no los incluye.';
                    }
                }
        }

        return implode("\n", $lines);
    }

    // ======================================================================
    // TABLAS (formato que guarda la respuesta y dibuja el Word)
    // ======================================================================

    public function table(string $result, array $r, Collection $rows): ?array
    {
        $years = $r['estado_resultados'];
        $yearColumns = array_map(fn ($y) => "Año {$y['anio']}", $years);

        switch ($result) {
            case 'clasificacion_costos':
                // Con crédito fiscal, el monto pagado y el que entra al cálculo (sin IGV), para que la tabla sume su total
                $withIgv = (bool) ($r['supuestos']['ventas_afectas_igv'] ?? false);
                $data = [];
                foreach ($rows->where('grupo', 'costo_fijo') as $cost) {
                    [$paid, $net] = $this->monthlyCost($cost, $r);
                    $data[] = [$cost->concepto, 'Fijo', ...($withIgv ? [$this->n($paid), $this->n($net)] : [$this->n($net)]), 'Mensual'];
                }
                foreach ($r['planilla'] as $position) {
                    $amount = $this->n($position['total'] / 12);
                    $data[] = [$this->formal($r) ? "Planilla: {$position['concepto']}" : "Personal: {$position['concepto']}", 'Fijo',
                        ...($withIgv ? [$amount, $amount] : [$amount]), $this->formal($r) ? 'Mensual, con aportes' : 'Mensual'];
                }
                if ($withIgv) {
                    $data[] = ['Total de costos fijos', 'Fijo', '', $this->n($r['costos_fijos_mensuales']['total']), 'Mensual'];
                }
                foreach ($r['productos'] as $product) {
                    $data[] = ["Costo variable de {$product['concepto']}", 'Variable',
                        ...($withIgv ? [$this->n($product['cvu'] + ($product['cvu_igv'] ?? 0), 4), $this->n($product['cvu'], 4)] : [$this->n($product['cvu'], 4)]), "Por {$product['unidad']}"];
                }

                return ['title' => 'Clasificación de los costos', 'columns' => $withIgv
                    ? ['Concepto', 'Tipo', 'Monto pagado (S/)', 'Sin IGV (S/)', 'Base']
                    : ['Concepto', 'Tipo', 'Monto (S/)', 'Base'], 'rows' => $data];

            case 'punto_equilibrio':
                $pe = $r['punto_equilibrio'];
                $u = $this->unit($r);
                $product = count($r['productos']) === 1 ? $r['productos'][0] : null;

                return ['title' => 'Punto de equilibrio mensual', 'columns' => ['Concepto', 'Valor'], 'rows' => array_values(array_filter([
                    ['Costos fijos de operación' . $this->withStaff($r) . ' (S/ al mes)', $this->n($pe['costos']['operacion'])],
                    ['Depreciación (S/ al mes)', $this->n($pe['costos']['depreciacion'])],
                    $pe['costos']['amortizacion_preoperativos'] > 0 ? ['Amortización de gastos preoperativos (S/ al mes)', $this->n($pe['costos']['amortizacion_preoperativos'])] : null,
                    $pe['costos']['intereses'] > 0 ? ['Intereses del préstamo (S/ al mes, promedio del año 1)', $this->n($pe['costos']['intereses'])] : null,
                    ['Total de costos fijos (S/ al mes)', $this->n($pe['costos']['total'])],
                    $product ? [$this->priceLabel($r) . " (S/ por {$product['unidad']})", $this->n($product['precio_sin_igv'], 4)] : null,
                    $product ? ["Costo variable (S/ por {$product['unidad']})", $this->n($product['cvu'], 4)] : null,
                    ['Margen de contribución por unidad (S/)', $this->n($pe['margen_ponderado'], 4)],
                    ["Punto de equilibrio ({$u} al mes)", $pe['existe'] ? $this->n($pe['unidades_redondeadas'], 0) : 'No existe'],
                    ['Ventas en equilibrio, ' . (($r['supuestos']['ventas_afectas_igv'] ?? true) ? 'sin IGV' : 'no afectas al IGV') . (($r['supuestos']['descuento_promociones'] ?? 0) > 0 ? ' y con descuentos' : '') . ' (S/ al mes)', $pe['existe'] ? $this->n($pe['ventas']) : '—'],
                    ($pe['caja'] ?? null) ? ['Punto de equilibrio de caja, sin depreciación ni amortización' . (!empty($r['financiamiento']['prestamos']) ? ' y con la devolución de los préstamos' : '') . " ({$u} al mes)",$this->n($pe['caja']['unidades_redondeadas'], 0)] : null,
                    ["Meta promedio del año 1 ({$u} al mes)", $this->n($pe['meta_mensual_promedio'], 0)],
                ]))];

            case 'estado_resultados':
                $line = fn (string $label, string $key) => [$label, ...array_map(fn ($y) => $this->n($y[$key]), $years)];
                // Por función: costo de ventas (insumos y mano de obra directa), utilidad bruta y gastos operativos
                $data = [
                    $line('Ventas', 'ventas'),
                    $line('(–) Costo de ventas', 'costo_ventas'),
                    $line('Utilidad bruta', 'utilidad_bruta'),
                    $line('(–) Gastos administrativos', 'gastos_administrativos'),
                    $line('(–) Gastos de ventas', 'gastos_ventas'),
                    $line('(–) Depreciación', 'depreciacion'),
                ];
                if (array_sum(array_column($years, 'amortizacion_preoperativos')) > 0) {
                    $data[] = $line('(–) Amortización de gastos preoperativos', 'amortizacion_preoperativos');
                }
                $data = [
                    ...$data,
                    $line('Utilidad operativa', 'utilidad_operativa'),
                    $line('(–) Intereses', 'intereses'),
                    $line('Utilidad antes de impuestos', 'utilidad_antes_impuestos'),
                ];
                if (array_sum(array_column($years, 'perdida_compensada')) > 0) {
                    $data[] = $line('Pérdida de años anteriores compensada', 'perdida_compensada');
                }
                if (array_sum(array_column($years, 'participacion_trabajadores')) > 0.005) {
                    $data[] = $line('(–) Participación de los trabajadores', 'participacion_trabajadores');
                }
                $data[] = $line('(–) Impuesto a la renta', 'impuesto_renta');
                $data[] = $line('Utilidad neta', 'utilidad_neta');

                return ['title' => 'Estado de resultados proyectado (S/)', 'columns' => ['Concepto', ...$yearColumns], 'rows' => $data];

            case 'flujo_caja':
                $periods = array_map(fn ($t) => "Año {$t}", array_keys($r['flujo_economico']));
                $accumulate = function (array $flows) {
                    $sum = 0.0;

                    return array_map(function ($flow) use (&$sum) {
                        $sum += $flow;

                        return $sum;
                    }, $flows);
                };
                $used = $r['rentabilidad']['flujo_usado'] === 'financiero' ? $r['flujo_financiero'] : $r['flujo_economico'];

                return ['title' => 'Flujo de caja proyectado (S/)', 'columns' => ['Concepto', ...$periods], 'rows' => [
                    ['Flujo de caja económico', ...array_map(fn ($f) => $this->n($f), $r['flujo_economico'])],
                    ['Flujo de caja financiero', ...array_map(fn ($f) => $this->n($f), $r['flujo_financiero'])],
                    ['Flujo acumulado (' . ($r['rentabilidad']['flujo_usado'] === 'financiero' ? 'financiero' : 'económico') . ')', ...array_map(fn ($f) => $this->n($f), $accumulate($used))],
                ]];

            case 'rentabilidad':
                $rent = $r['rentabilidad'];

                return ['title' => 'Indicadores de rentabilidad', 'columns' => ['Indicador', 'Resultado'], 'rows' => [
                    ...$this->bothFlowsRows($rent),
                    ['Periodo de recuperación simple', $this->years($rent['recuperacion_simple'])],
                    ['Periodo de recuperación descontado', $this->years($rent['recuperacion_descontada'])],
                ]];

            case 'viabilidad':
                $rent = $r['rentabilidad'];
                $pe = $r['punto_equilibrio'];

                return ['title' => 'Criterios de viabilidad financiera', 'columns' => ['Criterio', 'Resultado', '¿Se cumple?'], 'rows' => [
                    ['Las ventas proyectadas superan el punto de equilibrio', $pe['existe'] ? $this->n($pe['meta_mensual_promedio'], 0) . ' frente a ' . $this->n($pe['unidades_redondeadas'], 0) . ' ' . $this->unit($r) . ' al mes' : 'Sin punto de equilibrio', $pe['cubre_costos'] ? 'Sí' : 'No'],
                    ['VAN mayor que cero', 'S/ ' . $this->n($rent['van']), $rent['van'] > 0 ? 'Sí' : 'No'],
                    ['TIR mayor que la tasa de descuento', ($rent['tir'] === null ? 'No existe' : $this->n($rent['tir'] * 100) . ' %') . ' frente a ' . $this->n($rent['tasa'] * 100) . ' %', $rent['tir'] !== null && $rent['tir'] > $rent['tasa'] ? 'Sí' : 'No'],
                    ...(isset($rent['beneficio_costo']['valor']) ? [['Relación beneficio/costo mayor que 1', $this->n($rent['beneficio_costo']['valor']), $rent['beneficio_costo']['valor'] > 1 ? 'Sí' : 'No']] : []),
                    ['La inversión se recupera en el horizonte', $this->years($rent['recuperacion_descontada']) . ' (descontado)', $rent['recuperacion_descontada'] !== null ? 'Sí' : 'No'],
                ]];

            case 'balance_general':
                $periods = array_map(fn ($b) => $b['anio'] === 0 ? 'Inicio' : "Año {$b['anio']}", $r['balance']);
                $line = fn (string $label, string $key) => [$label, ...array_map(fn ($b) => $this->n($b[$key]), $r['balance'])];
                $data = [$line('Caja', 'caja')];
                if (array_sum(array_column($r['balance'], 'cuentas_por_cobrar')) > 0.005) {
                    $data[] = $line('Cuentas por cobrar (ventas al crédito)', 'cuentas_por_cobrar');
                }
                if (array_sum(array_map(fn ($b) => $b['detracciones'] ?? 0, $r['balance'])) > 0.005) {
                    $data[] = $line('Fondos en la cuenta de detracciones', 'detracciones');
                }
                $data = [
                    ...$data,
                    $line('Activos fijos', 'activos_fijos'),
                    $line('(–) Depreciación acumulada', 'depreciacion_acumulada'),
                    $line('Gastos preoperativos por amortizar', 'preoperativos'),
                ];
                if (($r['balance'][0]['inventario'] ?? 0) > 0) {
                    $data[] = $line('Inventario', 'inventario');
                }
                if ($r['balance'][0]['garantias'] > 0) {
                    $data[] = $line('Garantías', 'garantias');
                }
                if (array_sum(array_column($r['balance'], 'impuesto_a_favor')) > 0) {
                    $data[] = $line('Impuesto a la renta a favor', 'impuesto_a_favor');
                }
                if (array_sum(array_column($r['balance'], 'igv_a_favor')) > 0.005) {
                    $data[] = $line('IGV a favor (crédito fiscal)', 'igv_a_favor');
                }
                $data[] = $line('Total activo', 'activo_total');
                $data[] = $line('Deuda (préstamo)', 'deuda');
                if (array_sum(array_column($r['balance'], 'cuentas_por_pagar')) > 0.005) {
                    $data[] = $line('Cuentas por pagar a proveedores', 'cuentas_por_pagar');
                }
                if (array_sum(array_column($r['balance'], 'impuesto_por_pagar')) > 0) {
                    $data[] = $line('Impuesto a la renta por pagar', 'impuesto_por_pagar');
                }
                if (array_sum(array_map(fn ($b) => $b['participacion_por_pagar'] ?? 0, $r['balance'])) > 0.005) {
                    $data[] = $line('Participación de los trabajadores por pagar', 'participacion_por_pagar');
                }
                $data[] = $line('Capital (aporte)', 'capital');
                if (array_sum(array_map(fn ($b) => $b['reserva_legal'] ?? 0, $r['balance'])) > 0.005) {
                    $data[] = $line('Reserva legal', 'reserva_legal');
                }
                $data[] = $line('Utilidades acumuladas', 'resultados_acumulados');
                $data[] = $line('Total pasivo y patrimonio', 'pasivo_patrimonio');

                return ['title' => 'Balance general proyectado (S/)', 'columns' => ['Concepto', ...$periods], 'rows' => $data];

            case 'ratios':
                $line = fn (string $label, string $key, callable $format) => [$label, ...array_map(fn ($x) => $format($x[$key]), $r['ratios'])];
                $times = fn (?float $v) => $v === null ? 'Sin deuda' : $this->n($v) . ' veces';

                return ['title' => 'Ratios financieros proyectados', 'columns' => ['Ratio', ...$yearColumns], 'rows' => [
                    $line('Liquidez corriente', 'liquidez_corriente', $times),
                    $line('Endeudamiento (deuda / activo)', 'endeudamiento', fn ($v) => $this->pct($v)),
                    $line('Deuda / patrimonio', 'deuda_patrimonio', fn ($v) => $v === null ? 'No aplica' : $this->n($v) . ' veces'),
                    $line('Margen operativo', 'margen_operativo', fn ($v) => $this->pct($v)),
                    $line('Margen neto', 'margen_neto', fn ($v) => $this->pct($v)),
                    $line('Rentabilidad del activo (ROA)', 'roa', fn ($v) => $this->pct($v)),
                    $line('Rentabilidad del patrimonio (ROE)', 'roe', fn ($v) => $this->pct($v)),
                ]];

            case 'sensibilidad':
                $sens = $r['sensibilidad'] ?? null;
                if (!$sens) {
                    return null;
                }
                $headers = array_map(fn ($f) => $this->signed($f), $sens['variaciones']);
                array_splice($headers, intdiv(count($headers), 2), 0, ['Probable']);

                return ['title' => 'Análisis de sensibilidad del VAN', 'columns' => ['Variable', ...$headers, 'Cambio que lleva el VAN a cero'], 'rows' => array_values(array_map(function ($v) use ($sens) {
                    $cells = array_map(fn ($x) => $x === null ? '—' : $this->n($x), $v['van']);
                    array_splice($cells, intdiv(count($cells), 2), 0, [$this->n($sens['van_base'])]);

                    return [$v['nombre'], ...$cells, $v['critico'] === null ? 'No llega a cero' : $this->signed($v['critico'])];
                }, $sens['variables']))];

            case 'escenarios':
                $scenarios = array_filter($r['escenarios'] ?? []);
                $cell = fn (callable $format) => array_values(array_map($format, $scenarios));

                return ['title' => 'Resultados por escenario', 'columns' => ['Concepto', ...array_map('ucfirst', array_keys($scenarios))], 'rows' => [
                    ['Variación de las ventas', ...$cell(fn ($s) => $this->signed($s['ventas_pct']))],
                    ['Variación del costo de los insumos por unidad', ...$cell(fn ($s) => $this->signed($s['costo_variable_pct']))],
                    ['Ventas del año 1 (S/)', ...$cell(fn ($s) => $this->n($s['ventas_anio1']))],
                    ['Utilidad neta del año 1 (S/)', ...$cell(fn ($s) => $this->n($s['utilidad_neta_anio1']))],
                    ['VAN (S/)', ...$cell(fn ($s) => $this->n($s['van']))],
                    ['TIR', ...$cell(fn ($s) => $s['tir'] === null ? 'No existe' : $this->n($s['tir'] * 100) . ' %')],
                    ['Recuperación descontada', ...$cell(fn ($s) => $this->years($s['recuperacion_descontada']))],
                    // Solo si en algún escenario la demanda supera la capacidad
                    ...(array_filter($scenarios, fn ($s) => ($s['no_atendidas'] ?? 0) > 0.5)
                        ? [["No atendidas por capacidad en el horizonte ({$this->unit($r)})", ...$cell(fn ($s) => $this->n($s['no_atendidas'] ?? 0, 0))]]
                        : []),
                ]];
        }

        return null;
    }

    // ======================================================================
    // REDACCIÓN
    // ======================================================================

    private function interpretation(Question $question, string $facts, bool $hasTable, PlanPrompts $plan, ?string $review = null): ?string
    {
        $tableRule = $hasTable ? '- La tabla con el detalle se agrega a la respuesta: menciónala una vez ("como se presenta en la tabla") y no repitas todas sus cifras.' : '';
        if ($review !== null && trim($review) !== '') {
            $tableRule .= "\n- Un revisor observó esto en la redacción anterior de esta respuesta:\n{$review}\n  Corrígelo solo si los RESULTADOS le dan la razón; si no, mantén lo que dicen los RESULTADOS. No agregues cifras que no estén en RESULTADOS.";
        }
        $prompt = <<<PROMPT
Eres un asesor de tesis de plan de negocio. Redacta la respuesta a la pregunta con los RESULTADOS calculados por el sistema.

PREGUNTA: {$question->question_text}

INDICACIÓN: {$question->question_detail}

RESULTADOS (con los datos confirmados por el estudiante):
{$facts}

REGLAS:
- Usa solo las cifras de RESULTADOS, escritas exactamente como aparecen (con el mismo formato: 1 069; S/ 14 156.96; 23.13 %). No calcules, no redondees de otra forma y no agregues ninguna otra cifra.
- Interpreta qué significan los resultados para el negocio. Si un resultado es desfavorable (por ejemplo, un VAN negativo o una meta que no alcanza el punto de equilibrio), dilo con claridad, sin suavizarlo.
- No inventes causas, supuestos, decisiones ni recomendaciones que no estén en los RESULTADOS.
- No menciones "el sistema", "el motor" ni "el estudiante". Lenguaje académico, en tercera persona, entre 90 y 200 palabras.
{$tableRule}

Responde solo con este JSON: {"resp": "..."}
PROMPT;

        try {
            $plan->log('resultado_financiero', $prompt);
            // Modelo menor: las cifras vienen del cálculo y se controlan abajo (si falla, va el texto de respaldo)
            $options = ['model' => config('services.openai.results_text_model', 'gpt-4.1-mini'), 'temperature' => 0];
            $text = trim((string) ($this->openAI->json($prompt, $options)['resp'] ?? ''));

            // Ninguna cifra fuera de los resultados, y cada cifra junto a su propio concepto (no "el precio de S/ 34 800"
            // cuando 34 800 son las ventas): si algo falla, se pide corregir una vez; si vuelve a fallar, va el texto fijo
            $problems = fn (string $text) => $text === '' ? ['La respuesta vino vacía.'] : [
                ...array_map(fn ($f) => "{$f}: no está en RESULTADOS", $this->calculator->untracedFigures($text, $facts . "\n" . $question->question_text)),
                ...array_map(fn ($f, $concept) => "{$f}: en RESULTADOS es «{$concept}», y la oración donde la usas no habla de eso", array_keys($w = $this->calculator->mislabeledFigures($text, $facts)), $w),
            ];
            $found = $problems($text);
            if ($found) {
                Log::info('RESULTADO FINANCIERO CON CIFRAS AJENAS O FUERA DE SU CONCEPTO, SE REGENERA', ['problemas' => $found]);
                $fix = $prompt . "\n\nTu respuesta anterior tenía estos problemas con las cifras:\n- " . implode("\n- ", $found)
                    . "\nVuelve a redactarla: usa solo cifras de RESULTADOS y cada una en una oración que nombre su concepto (el mismo que tiene en RESULTADOS).";
                $text = trim((string) ($this->openAI->json($fix, $options)['resp'] ?? ''));
                $found = $problems($text);
                if ($found) {
                    Log::info('RESULTADO FINANCIERO: SE USA EL TEXTO FIJO', ['problemas' => $found]);
                }
            }

            return $text !== '' && !$found ? $text : null;
        } catch (\Throwable $e) {
            Log::warning('No se pudo redactar el resultado financiero: ' . $e->getMessage());

            return null;
        }
    }

    // Texto fijo con las cifras, si la IA no pudo redactar sin cifras ajenas
    public function fallback(string $result, array $r): string
    {
        $pe = $r['punto_equilibrio'];
        $rent = $r['rentabilidad'];
        $u = $this->unit($r);
        $year1 = $r['estado_resultados'][0];
        $tir = $rent['tir'] === null ? 'no existe' : "es de {$this->n($rent['tir'] * 100)} %";

        return match ($result) {
            'clasificacion_costos' => "Los costos fijos del negocio suman S/ {$this->n($r['costos_fijos_mensuales']['total'])} al mes, " . ($this->formal($r) ? 'incluida la planilla con sus aportes' : 'incluido el pago al personal') . " (S/ {$this->n($r['costos_fijos_mensuales']['planilla'])}); los costos variables dependen de cada unidad vendida, como se presenta en la tabla.",
            'punto_equilibrio' => $pe['existe']
                ? "El negocio necesita vender {$this->n($pe['unidades_redondeadas'], 0)} {$u} al mes para cubrir sus costos, sin ganar ni perder. La meta promedio del primer año es de {$this->n($pe['meta_mensual_promedio'], 0)} {$u} al mes, por lo que " . ($pe['cubre_costos'] ? 'supera el punto de equilibrio.' : 'no alcanza el punto de equilibrio: con esa meta, el negocio no cubre sus costos.')
                : 'El punto de equilibrio no existe: el precio ' . $this->priceLabel($r, false) . ' no cubre el costo variable de cada unidad, por lo que cada venta genera pérdida.',
            'estado_resultados' => "En el primer año, las ventas alcanzan S/ {$this->n($year1['ventas'])} y la utilidad neta es de S/ {$this->n($year1['utilidad_neta'])}, como se detalla por año en la tabla.",
            'flujo_caja' => "La inversión inicial es de S/ {$this->n($r['inversion']['total'])}. "
                . implode(' ', array_map(
                    fn ($t, $flow) => $t === 0 ? '' : "En el año {$t}, el flujo de caja es de S/ {$this->n($flow)}.",
                    array_keys($rent['flujo_usado'] === 'financiero' ? $r['flujo_financiero'] : $r['flujo_economico']),
                    $rent['flujo_usado'] === 'financiero' ? $r['flujo_financiero'] : $r['flujo_economico']
                ))
                . ' El detalle se presenta en la tabla.',
            'rentabilidad' => "Con una tasa de descuento de {$this->n($rent['tasa'] * 100)} %, el VAN es de S/ {$this->n($rent['van'])} y la TIR {$tir}; el periodo de recuperación descontado es " . $this->years($rent['recuperacion_descontada']) . '.',
            'balance_general' => (function () use ($r) {
                $first = $r['balance'][0];
                $last = end($r['balance']);

                return "Al inicio, el negocio cuenta con un activo total de S/ {$this->n($first['activo_total'])}, financiado con una deuda de S/ {$this->n($first['deuda'])} y un patrimonio de S/ {$this->n($first['patrimonio'])}. Al cierre del año {$last['anio']}, el activo total es de S/ {$this->n($last['activo_total'])}, la deuda es de S/ {$this->n($last['deuda'])} y el patrimonio, de S/ {$this->n($last['patrimonio'])}, como se presenta en la tabla.";
            })(),
            'ratios' => (function () use ($r) {
                $first = $r['ratios'][0];

                return "En el primer año, el margen neto es de {$this->pct($first['margen_neto'])}, la rentabilidad del activo (ROA) es de {$this->pct($first['roa'])} y la del patrimonio (ROE), de {$this->pct($first['roe'])}; el endeudamiento es de {$this->pct($first['endeudamiento'])}. La evolución de cada ratio por año se presenta en la tabla.";
            })(),
            'escenarios' => implode(' ', array_map(
                fn ($name, $s) => $s ? "En el escenario {$name}, el VAN es de S/ {$this->n($s['van'])}." : '',
                array_keys($r['escenarios'] ?? []),
                $r['escenarios'] ?? []
            )) . ' El detalle de cada escenario se presenta en la tabla.',
            'sensibilidad' => (function () use ($r) {
                $sens = $r['sensibilidad'] ?? null;
                $critical = $sens && $sens['variable_critica'] ? $sens['variables'][$sens['variable_critica']] : null;

                return $critical
                    ? "Al cambiar una sola variable a la vez, la que más afecta al proyecto es {$this->withArticle($sens['variable_critica'])}: si cambia {$this->signed($critical['critico'])}, el VAN llega a cero. El VAN de cada variación se presenta en la tabla."
                    : 'Al cambiar una sola variable a la vez, el VAN se mantiene positivo en todo el rango analizado, como se presenta en la tabla.';
            })(),
            default => "Con un VAN de S/ {$this->n($rent['van'])}, una TIR que {$tir} y un punto de equilibrio de " . ($pe['existe'] ? "{$this->n($pe['unidades_redondeadas'], 0)} {$u} al mes" : 'inexistente') . ', el proyecto ' . ($rent['van'] > 0 && $pe['cubre_costos'] ? 'es viable financieramente en las condiciones proyectadas.' : 'no es viable financieramente en las condiciones proyectadas.'),
        };
    }

    // ======================================================================

    // Miles con espacio y punto decimal, como en la tesis (16 380; 14 156.96). Con más de 2 decimales pedidos, un
    // monto exacto al céntimo va con 2 (S/ 600.00, no 600.0000): los decimales extra solo cuando aportan
    public function n(?float $value, int $decimals = 2): string
    {
        if ($value === null) {
            return '—';
        }
        if ($decimals > 2 && abs($value * 100 - round($value * 100)) < 0.01) {
            $decimals = 2;
        }

        $formatted = number_format(abs($value), $decimals, '.', ' ');

        return ($value < 0 ? '-' : '') . $formatted;
    }

    // Ratio como porcentaje (0.307 → 30.70 %)
    private function pct(?float $value): string
    {
        return $value === null ? 'no aplica' : $this->n($value * 100) . ' %';
    }

    // Variación de un escenario (−0.2 → -20.00 %; 0 → sin cambio)
    private function signed(float $value): string
    {
        return abs($value) < 0.00005 ? 'sin cambio' : ($value > 0 ? '+' : '') . $this->n($value * 100) . ' %';
    }

    // Por qué el VANF difiere del VANE (tasa de descuento y efecto del préstamo), para que el texto lo explique
    private function flowsGapLine(array $r): string
    {
        $rent = $r['rentabilidad'];
        $econ = $rent['economico'];
        $fin = $rent['financiero'];
        $loans = $r['financiamiento']['prestamos'] ?? [];
        $comparison = $fin['van'] < $econ['van'] ? 'menor' : 'mayor';
        $rates = abs($fin['tasa'] - $econ['tasa']) > 0.00005
            ? "el VANF se descuenta con el costo del capital propio ({$this->n($fin['tasa'] * 100)} %) y el VANE con " . ($rent['wacc'] ? 'el WACC' : 'la tasa de descuento') . " ({$this->n($econ['tasa'] * 100)} %)" . ($fin['tasa'] > $econ['tasa'] ? '; a mayor tasa, menor valor actual' : '')
            : 'ambos se descuentan con la misma tasa';
        $loanEffect = !$loans
            ? 'no hay préstamo, así que los dos flujos son iguales'
            : (array_sum(array_column($loans, 'tea')) == 0
                ? 'el préstamo no cobra intereses, así que la diferencia se debe sobre todo a la tasa de descuento (el flujo financiero recibe el préstamo cuando se desembolsa y lo devuelve en las cuotas)'
                : 'además, el flujo financiero recibe el préstamo cuando se desembolsa y resta las cuotas con sus intereses, que reducen el impuesto (escudo fiscal)');

        return "- Diferencia entre VANE y VANF: el VANF (S/ {$this->n($fin['van'])}) es {$comparison} que el VANE (S/ {$this->n($econ['van'])}) porque {$rates}; {$loanEffect}. Comenta en el texto el VANE, la TIRE, el VANF, la TIRF y la relación beneficio/costo, no solo el VAN y la TIR, y explica esta diferencia.";
    }

    // Indicadores de rentabilidad: económicos (WACC) y financieros (COK); sin ellos, el VAN y la TIR de siempre
    private function bothFlowsRows(array $rent): array
    {
        $tir = fn ($value) => $value === null ? 'No existe' : $this->n($value * 100) . ' %';
        if (!isset($rent['economico'])) {
            return [
                [$rent['wacc'] ? 'Tasa de descuento (WACC)' : 'Tasa de descuento', $this->n($rent['tasa'] * 100) . ' %'],
                ['Valor actual neto (VAN)', 'S/ ' . $this->n($rent['van'])],
                ['Tasa interna de retorno (TIR)', $tir($rent['tir'])],
            ];
        }

        return [
            [$rent['wacc'] ? 'Tasa de descuento del flujo económico (WACC)' : 'Tasa de descuento del flujo económico', $this->n($rent['economico']['tasa'] * 100) . ' %'],
            ['Valor actual neto económico (VANE)', 'S/ ' . $this->n($rent['economico']['van'])],
            ['Tasa interna de retorno económica (TIRE)', $tir($rent['economico']['tir'])],
            ['Tasa de descuento del flujo financiero (costo del capital propio)', $this->n($rent['financiero']['tasa'] * 100) . ' %'],
            ['Valor actual neto financiero (VANF)', 'S/ ' . $this->n($rent['financiero']['van'])],
            ['Tasa interna de retorno financiera (TIRF)', $tir($rent['financiero']['tir'])],
            ...(isset($rent['beneficio_costo']['valor']) ? [['Relación beneficio/costo (B/C)', $this->n($rent['beneficio_costo']['valor'])]] : []),
        ];
    }

    // Costo fijo del mes: lo que se paga y lo que entra al cálculo (sin el IGV que se recupera), con la misma regla del modelo
    private function monthlyCost(FinancialData $cost, array $r): array
    {
        $amount = (float) $cost->valor / FinancialFormulas::monthsPerPayment($cost->frecuencia);
        $flag = in_array($cost->igv, ['incluido', 'aparte', 'no'], true) ? $cost->igv
            : (FinancialFormulas::bearsIgv((string) $cost->concepto) ? 'incluido' : 'no');
        $paid = $flag === 'aparte' ? $amount * (1 + FinancialFormulas::law('igv')) : $amount;
        $withIgv = (bool) ($r['supuestos']['ventas_afectas_igv'] ?? false);

        return [$paid, $withIgv && $flag !== 'no' ? $paid / (1 + FinancialFormulas::law('igv')) : $paid];
    }

    private function years(?float $value): string
    {
        if ($value === null) {
            return 'no se recupera en el horizonte evaluado';
        }

        // Menos de un año: también en meses (se calcula con el flujo de cada mes); más de un año: en años y meses
        if ($value < 1) {
            return $this->n($value) . ' años (' . $this->n($value * 12, 1) . ' meses)';
        }
        $months = (int) round($value * 12);
        $y = intdiv($months, 12);
        $m = $months % 12;

        return $this->n($value) . ' años (' . $y . ($y === 1 ? ' año' : ' años') . ($m ? ' y ' . $m . ($m === 1 ? ' mes' : ' meses') : '') . ')';
    }

    /**
     * Datos para elegir el régimen tributario, calculados con lo que el estudiante ya dio (aunque el plan financiero aún
     * no esté completo): ventas del año 1, el mes de mayor venta, si el negocio está en una zona exonerada del IGV y
     * qué regímenes admiten esas ventas. Null si aún no hay precio y ventas.
     */
    public function regimeInputFacts(int $conversationId): ?string
    {
        $rows = $this->engine->rows($conversationId);
        $prices = $rows->where('grupo', 'producto')->filter(fn ($p) => $p->valor !== null)->mapWithKeys(fn ($p) => [$p->id => (float) $p->valor]);
        $sales = $rows->where('grupo', 'venta')->filter(fn ($v) => $v->cantidad !== null && $v->periodo);
        if ($prices->isEmpty() || $sales->isEmpty()) {
            return null;
        }
        // Ventas sin producto (totales) con un solo producto: son de ese producto
        $single = $prices->count() === 1 ? $prices->first() : null;
        $monthly = [];
        foreach ($sales as $sale) {
            $price = $sale->parent_id ? ($prices[$sale->parent_id] ?? null) : $single;
            if ($price !== null) {
                $monthly[(int) $sale->periodo] = ($monthly[(int) $sale->periodo] ?? 0) + $price * (float) $sale->cantidad;
            }
        }
        if (!$monthly) {
            return null;
        }
        $annual = array_sum($monthly);
        $peak = max($monthly);
        $uit = FinancialFormulas::law('uit');
        // Por la ubicación que dio el estudiante (aunque ya se haya registrado que sus ventas no llevan IGV)
        $exempt = $this->engine->inExemptZone($conversationId);

        $lines = [
            "- Ventas del año 1 según el precio y la meta de ventas ya registrados: S/ {$this->n($annual)} (S/ {$this->n($annual / 12)} al mes en promedio; el mes de mayor venta, S/ {$this->n($peak)}).",
            $exempt
                ? '- El negocio está en una zona de la Amazonía donde la venta de bienes y servicios está exonerada del IGV (Ley 27037): sus ventas no llevan IGV.'
                : '- Ubicación sin exoneración del IGV conocida.',
            '- Regímenes a los que puede acogerse con esas ventas (topes vigentes):',
        ];
        foreach (self::REGIMENES as $key => $name) {
            $why = FinancialFormulas::regimeIneligibility($key, $annual, $peak, $uit);
            $lines[] = "  - {$name}: " . ($why === null ? 'sí puede' : "no puede, porque {$why}") . '.';
        }
        $lines[] = '- El Nuevo RUS es el más simple (una cuota mensual fija, sin libros contables), pero solo emite boletas y tickets, no facturas.';

        return implode("\n", $lines);
    }

    /**
     * Valores de referencia para la pregunta de las tasas de proyección, para quien no sabe cuáles usar: la inflación
     * (meta del BCRP) y el crecimiento de las ventas (el de la demanda proyectada, o 0 % sin estudio de mercado).
     */
    public function projectionRateFacts(int $conversationId): string
    {
        $market = $this->market->compute($this->engine->rows($conversationId));
        $years = $market['demanda']['anios'] ?? [];
        $lines = [
            '- Inflación de referencia para los costos: ' . $this->n(FinancialFormulas::INFLACION_REFERENCIA, 0) . ' % anual, la meta de inflación del Banco Central de Reserva del Perú (BCRP), cuyo rango es de 1 % a 3 %.',
            count($years) > 1
                ? '- Crecimiento de las ventas: el de la demanda proyectada del estudio de mercado del plan (el sistema lo aplica año por año).'
                : '- El plan no tiene un estudio de mercado con demanda proyectada: un supuesto conservador es mantener las ventas del año 1 en los años siguientes (crecimiento de 0 %).',
            '- Si el estudiante dijo que mantendrá el precio, el aumento del precio es de 0 % (el precio se mantiene).',
        ];

        return implode("\n", $lines);
    }

    /**
     * Valores de referencia para la tasa de descuento, para quien no sabe cuál usar: sin préstamo, la tasa es el costo
     * de oportunidad del capital propio, y el sistema propone una rentabilidad mínima de referencia (no menor que la
     * TEA de un préstamo). Es la misma que usa el motor si el estudiante no da otra.
     */
    public function discountRateFacts(int $conversationId): string
    {
        [$input] = $this->engine->buildInput($this->engine->rows($conversationId));
        $loans = array_filter($input['prestamos'] ?? [], fn ($loan) => (float) ($loan['monto'] ?? 0) > 0);
        $maxRate = $loans ? max(array_map(fn ($loan) => (float) ($loan['tea'] ?? 0), $loans)) : 0.0;
        $reference = max(BusinessFinancialModel::DEFAULT_COK, $maxRate);

        return implode("\n", array_filter([
            $loans
                ? '- El plan tiene préstamos (la TEA más alta es ' . $this->n($maxRate * 100) . ' %): la tasa de descuento es el WACC, que el sistema calcula con el aporte propio y el préstamo.'
                : '- El plan no tiene préstamos: la tasa de descuento es el costo de oportunidad del capital propio (lo mínimo que el dueño espera ganar con su dinero).',
            '- Rentabilidad mínima de referencia para el capital propio que usa el plan si no se indica otra: ' . $this->n($reference * 100) . ' % anual (supuesto del plan para un negocio pequeño'
                . ($loans ? ', no menor que la TEA del préstamo' : '') . '). Si el estudiante tiene otra referencia (lo que le rendiría su dinero en otra inversión), se usa la suya.',
            '- También se puede calcular con el modelo CAPM, si el estudiante da la tasa libre de riesgo, la beta del sector y la prima de mercado con sus fuentes.',
        ]));
    }

    /**
     * Para el asistente (Impulsa) en una pregunta que aporta datos al cálculo: lo que el plan ya sabe y el valor que el
     * cálculo usa si el estudiante no lo indica, con su origen, según lo que registra la pregunta. Así puede proponerle
     * un supuesto a quien no sabe, y lo que propone es lo mismo que después calcula el plan. Null si no aplica nada.
     *
     * @param  string[]  $extracts  lo que registra la pregunta (financial_role.extrae)
     */
    public function assistantGuidance(int $conversationId, array $extracts): ?string
    {
        $params = array_map(fn ($e) => str_starts_with($e, 'parametro:') ? substr($e, 10) : null, $extracts);
        $has = fn (string ...$keys) => (bool) array_intersect($keys, $params);
        $groups = array_filter($extracts, fn ($e) => !str_starts_with($e, 'parametro:'));
        $blocks = [];
        $add = function (callable $build) use (&$blocks) {
            try {
                $text = $build();
                if ($text) {
                    $blocks[] = $text;
                }
            } catch (\Throwable $e) {
                Log::warning('Asistente: no se pudo armar una referencia del cálculo', ['message' => $e->getMessage()]);
            }
        };

        if ($has('pct_disponible', 'pct_efectivo', 'pct_objetivo', 'participacion')) {
            $add(fn () => $this->marketInputFacts($conversationId, $has('participacion') && !$has('pct_objetivo')));
        }
        if ($has('inflacion_costos')) {
            $add(fn () => $this->projectionRateFacts($conversationId));
        } elseif ($has('regimen_tributario')) {
            // (la pregunta de las tasas también registra el régimen si se nombra, pero no es la que lo elige)
            $add(fn () => $this->regimeInputFacts($conversationId));
        }
        if ($has('costo_capital_propio', 'tasa_descuento', 'tipo_tasa')) {
            $add(fn () => $this->discountRateFacts($conversationId));
        }
        if ($has('horizonte_anios')) {
            $blocks[] = '- Horizonte: si no lo sabe, el plan usa 5 años, el primero por meses y los demás por años (práctica usual en planes de negocio).';
        }
        if ($has('meses_capital_trabajo')) {
            $blocks[] = '- Meses de gastos a cubrir: si no lo sabe, el plan calcula el dinero que falta en los primeros meses, cuando las ventas aún no alcanzan, y lo cubre con el capital de trabajo; un mes de gastos es una reserva prudente.';
        }
        if ($has('escenario_pesimista_ventas', 'escenario_pesimista_costos', 'escenario_optimista_ventas', 'escenario_optimista_costos')) {
            $blocks[] = '- Escenarios: si no los sabe, el plan usa como supuesto un escenario pesimista con ventas 20 % menores y costo de los insumos 10 % mayor, y uno optimista con ventas 20 % mayores y costo de los insumos 5 % menor.';
        }
        if (in_array('activo', $groups, true)) {
            $blocks[] = '- Vida útil de los equipos: si no la sabe, el plan usa la que corresponde a cada tipo de bien según las tasas de depreciación de la SUNAT; el usuario solo debe decir qué compra y cuánto cuesta.';
        }
        if (in_array('puesto', $groups, true)) {
            $blocks[] = '- Beneficios y aportes de los trabajadores (EsSalud, CTS, gratificaciones, vacaciones): el plan los calcula según la ley y el régimen laboral de la empresa; el usuario solo debe decir los puestos, cuántas personas y el sueldo de cada uno.';
        }
        if ($has('ventas_afectas_igv', 'precio_incluye_igv')) {
            $blocks[] = $this->engine->inExemptZone($conversationId)
                ? '- IGV: el negocio está en una zona de la Amazonía exonerada del IGV (Ley 27037); sus ventas no lo llevan.'
                : '- IGV: si no lo sabe, el plan supone que los precios al público ya incluyen el IGV (o que no lo lleva, si el régimen es el Nuevo RUS).';
        }

        return $blocks ? implode("\n", $blocks) : null;
    }

    /**
     * Impulsa en los porcentajes del mercado: las cifras ya registradas y el método, para que proponga la operación
     * con los datos de la encuesta en lugar de pedirlos. El objetivo no sale de dividir la meta entre el mercado
     * (circular: la meta se justifica después con él)
     */
    private function marketInputFacts(int $conversationId, bool $shareOnly): string
    {
        $params = FinancialData::where('conversation_id', $conversationId)->where('grupo', 'parametro')->whereNull('periodo')
            ->whereIn('concepto', ['mercado_potencial', 'pct_disponible', 'pct_efectivo', 'pct_objetivo'])
            ->pluck('valor', 'concepto');
        $lines = [];
        $potential = $params['mercado_potencial'] ?? null;
        if ($potential !== null) {
            $lines[] = "- Mercado potencial registrado: {$this->n((float) $potential, 0)}.";
            if (isset($params['pct_disponible'], $params['pct_efectivo'])) {
                $effective = round((float) $potential * (float) $params['pct_disponible'] / 100 * (float) $params['pct_efectivo'] / 100);
                $lines[] = "- Porcentajes registrados: disponible {$this->n((float) $params['pct_disponible'])} %, efectivo {$this->n((float) $params['pct_efectivo'])} %; mercado efectivo: {$this->n($effective, 0)}.";
            }
        }
        $lines[] = $shareOnly
            ? '- Participación por año: parte del mercado efectivo que el negocio espera captar cada año. Propón un criterio con los datos del plan (el porcentaje objetivo registrado como punto de partida, y si crecerá con la promoción o la capacidad) y calcula la operación. No la obtengas dividiendo la meta de ventas entre el mercado.'
            : '- Método de los porcentajes: disponible = parte de los encuestados que sí usaría el producto o servicio; efectivo = parte de ellos que acepta el precio o la frecuencia (ambos de los resultados de la encuesta del plan: úsalos y calcula tú el porcentaje, no se los pidas); objetivo = parte del mercado efectivo que el negocio puede captar, estimada con un criterio propio y explicado (por ejemplo, los clientes que puede atender en un año con su capacidad, divididos entre el mercado efectivo; o una parte comparable a la que atiende un competidor directo de tamaño parecido). Si el resultado es mayor que lo que el negocio puede atender, usa el límite de su capacidad. '
                . 'El objetivo NO se obtiene dividiendo la meta de ventas entre el mercado: sería circular, porque la meta se justifica después con este resultado. Propón la operación con las cifras del plan y muéstrala en el borrador.';

        return implode("\n", $lines);
    }

    private const REGIMENES = ['NRUS' => 'Nuevo RUS', 'RER' => 'Régimen Especial de Renta (RER)', 'MYPE' => 'Régimen MYPE Tributario', 'GENERAL' => 'Régimen General'];

    // Impuesto a la renta en cada régimen al que el negocio puede acogerse, para justificar la elección
    private function regimeLines(array $r): array
    {
        $regimes = $r['regimenes'] ?? [];
        if (!$regimes || ($r['supuestos']['parametros']['regimen_tributario'] ?? '') === 'SIN_RUC') {
            return [];
        }

        $chosen = array_key_first(array_filter($regimes, fn ($x) => $x['elegido']));
        $lines = ['- Régimen tributario elegido: ' . (self::REGIMENES[$chosen] ?? $chosen) . '. Impuesto a la renta en cada régimen (año 1; total del horizonte):'];
        foreach ($regimes as $key => $x) {
            $lines[] = '  - ' . self::REGIMENES[$key] . ': ' . ($x['califica']
                ? "S/ {$this->n($x['impuesto_anio1'])}; total S/ {$this->n($x['impuesto_total'])}" . match ($key) {
                    'RER' => " ({$this->n(FinancialFormulas::law('rer_tasa') * 100)} % de los ingresos: se paga aunque haya pérdida)",
                    'NRUS' => ' (cuota mensual fija; también reemplaza al IGV)',
                    default => '',
                }
                : "no califica: {$x['motivo']}") . '.';
        }
        foreach ($r['cambios_regimen'] ?? [] as $change) {
            $lines[] = "- Desde el año {$change['anio']} las ventas superan el tope del " . self::REGIMENES[$change['de']] . ', así que desde ese año el negocio pasa al ' . self::REGIMENES[$change['a']] . ' y el impuesto a la renta se calcula con ese régimen. Explícalo al justificar el régimen.';
        }
        $cheaper = array_filter($regimes, fn ($x, $key) => $x['califica'] && $key !== $chosen && isset($regimes[$chosen]['impuesto_total'])
            && $x['impuesto_total'] < $regimes[$chosen]['impuesto_total'] - 0.005, ARRAY_FILTER_USE_BOTH);
        if ($cheaper) {
            // Con las cifras exactas y aclarando que es el TOTAL del horizonte: en el año 1 puede ser al revés
            $chosenTotal = $regimes[$chosen]['impuesto_total'];
            $lines[] = '- En el TOTAL de los ' . count($r['estado_resultados'] ?? []) . ' años, hay un régimen con menos impuesto a la renta que el elegido: '
                . implode('; ', array_map(fn ($key) => self::REGIMENES[$key] . " (total S/ {$this->n($regimes[$key]['impuesto_total'])} frente a S/ {$this->n($chosenTotal)} del elegido)", array_keys($cheaper)))
                . '. Compara usando estos totales, no las cifras del año 1 (en el año 1 la comparación puede ser al revés), y justifica la elección del régimen (por ejemplo, otros requisitos, el crecimiento esperado o el riesgo de pérdida).';
        }

        return $lines;
    }

    // "Precio sin IGV" solo si las ventas están afectas; si no, el precio es el final
    // Cómo se llega al pago mensual de un puesto pagado por día u hora, y si es a medio tiempo
    private function payDetail(array $position): string
    {
        $pay = $position['pago'] ?? null;
        $detail = '';
        if ($pay) {
            $detail = ' (' . ($pay['frecuencia'] === 'hora'
                ? "S/ {$this->n($pay['tarifa'])} por hora × {$this->n($pay['horas_dia'], 1)} horas al día × {$this->n($pay['dias_mes'], 0)} días"
                : "S/ {$this->n($pay['tarifa'])} por día × {$this->n($pay['dias_mes'], 0)} días") . " = S/ {$this->n($position['sueldo_mensual'])} al mes por trabajador"
                . ($pay['dias_propuestos'] ? '; supuesto: ' . $this->n($pay['dias_mes'], 0) . ' días de trabajo al mes, decláralo' : '') . ')';
        }
        if (!empty($position['medio_tiempo'])) {
            $detail .= '; trabaja menos de 4 horas al día (medio tiempo), por lo que no tiene CTS';
        }

        return $detail;
    }

    // Promociones: qué se regala o descuenta y cuánto baja el precio efectivo
    private function promotionLines(array $r): array
    {
        $promotions = $r['supuestos']['promociones'] ?? [];
        if (!$promotions) {
            return [];
        }
        $lines = array_map(fn ($x) => "- Promoción «{$x['concepto']}»: " . ($x['gratis_cada'] ? "1 unidad gratis cada {$x['gratis_cada']} pagadas (equivale a {$this->n($x['descuento'] * 100)} % de descuento)" : "{$this->n($x['descuento'] * 100)} % de descuento")
            . ($x['participacion'] < 1 ? " para el {$this->n($x['participacion'] * 100)} % de las ventas (si el dato se dio en clientes, se supone que esos clientes generan la misma parte de las ventas; decláralo como supuesto)" : ' en todas las ventas') . '.', $promotions);
        if (array_filter(array_column($promotions, 'gratis_cada'))) {
            $lines[] = "- Las unidades del plan ({$this->unit($r)}) cuentan todo lo que se realiza o entrega, incluido lo que se da gratis por la promoción: el ingreso se reduce con el descuento equivalente y los insumos y la capacidad se cuentan sobre todas las unidades. Dilo en una frase.";
        }
        foreach ($r['productos'] as $product) {
            $lines[] = "- Por las promociones, el precio efectivo de {$product['concepto']} baja de S/ {$this->n($product['precio_lista_sin_igv'], 4)} a S/ {$this->n($product['precio_sin_igv'], 4)} (descuento promedio de {$this->n($r['supuestos']['descuento_promociones'] * 100)} %); las ventas ya lo incluyen.";
        }

        return $lines;
    }

    // Variable de la sensibilidad con su artículo, para una frase
    private function withArticle(string $key): string
    {
        return match ($key) {
            'precio' => 'el precio de venta',
            'ventas' => 'la cantidad vendida',
            'costo_variable' => 'el costo de los insumos por unidad',
            default => 'el monto de los costos fijos',
        };
    }

    // Sensibilidad: VAN con cada variable cambiada por separado y el cambio que lo lleva a cero (la última línea,
    // la variable crítica, también va a la viabilidad)
    // Si la estructura del plan del estudiante tiene la pregunta que calcula ese resultado
    private function inStructure(int $conversationId, string $calc): bool
    {
        static $cache = [];
        $key = "{$conversationId}:{$calc}";
        if (!isset($cache[$key])) {
            $userPlan = \App\Models\Conversation::whereKey($conversationId)->value('user_plan_id');
            $cache[$key] = $userPlan && Question::join('plan_node', 'plan_node.id', '=', 'questions.plan_node_id')
                ->where('plan_node.user_plan_id', $userPlan)->whereNotNull('questions.financial_role')
                ->pluck('questions.financial_role')
                ->contains(fn ($role) => ((is_array($role) ? $role : json_decode((string) $role, true))['calcula'] ?? null) === $calc);
        }

        return $cache[$key];
    }

    private function sensitivityLines(array $r): array
    {
        $sens = $r['sensibilidad'] ?? null;
        if (!$sens) {
            return [];
        }
        $lines = ["- Análisis de sensibilidad: se cambia una sola variable a la vez y las demás quedan como en el escenario probable (VAN S/ {$this->n($sens['van_base'])})."];
        foreach ($sens['variables'] as $v) {
            $values = implode('; ', array_map(fn ($f, $x) => "{$this->signed($f)}: S/ {$this->n($x)}", $sens['variaciones'], $v['van']));
            $lines[] = "- {$v['nombre']}: VAN con {$values}. " . ($v['critico'] === null
                ? 'En el rango analizado el VAN no llega a cero por esta variable.'
                : "El VAN llega a cero si cambia {$this->signed($v['critico'])}.");
        }
        $critical = $sens['variable_critica'] ? $sens['variables'][$sens['variable_critica']] : null;
        $lines[] = $critical
            ? "- Variable crítica: {$critical['nombre']}, porque es la que lleva el VAN a cero con el menor cambio ({$this->signed($critical['critico'])}). Menciónala como el factor que más hay que vigilar."
            : '- Ninguna variable lleva el VAN a cero en el rango analizado.';

        return $lines;
    }

    // Demanda que no se atiende por falta de capacidad: las ventas se limitan a la capacidad
    private function capacityLines(array $r): array
    {
        $c = $r['capacidad'] ?? null;
        $u = $this->unit($r);
        $lines = [];
        foreach ($c['ampliaciones'] ?? [] as $year => $capacity) {
            $lines[] = "- Ampliación de la capacidad: desde el año {$year}, el negocio puede atender {$this->n($capacity, 0)} {$u} al mes (antes, {$this->n($c['mensual'], 0)}).";
        }
        foreach ($r['planilla_posterior'] ?? [] as $x) {
            $lines[] = "- Contratación posterior: desde el año {$x['desde_anio']}, {$x['concepto']}" . ($x['cantidad'] != 1 ? " ({$this->n($x['cantidad'], 0)} personas)" : '') . ", con un costo de S/ {$this->n($x['total'])} al año a precios del año 1 (sube con la inflación de los costos); se suma a los costos fijos desde ese año.";
        }
        if (!$c || empty($c['anios_excedidos'])) {
            return $lines;
        }
        $years = implode('; ', array_map(fn ($y) => "año {$y['anio']}: {$this->n($y['no_atendidas'], 0)}", $c['anios_excedidos']));

        return [...$lines, "- Capacidad: desde el año {$c['anios_excedidos'][0]['anio']} la demanda supera la capacidad del negocio ({$this->n($c['mensual'], 0)} {$u} al mes"
            . ($c['almacenable'] ? ", {$this->n($c['mensual'] * 12, 0)} al año, porque lo que se produce se puede almacenar" : ', en los meses de mayor venta')
            . "). Las ventas se limitan a la capacidad: se dejan de atender {$this->n($c['no_atendidas_total'], 0)} {$u} en el horizonte ({$years}), que no suman ingresos ni costos. Dilo en el texto y menciona que, para atender esa demanda, habría que ampliar la capacidad (más personal, horas o equipos), con su costo."];
    }

    // El personal está en planilla (con EsSalud y beneficios) o se le paga solo lo acordado
    private function formal(array $r): bool
    {
        return ($r['supuestos']['regimen_laboral'] ?? 'MICRO') !== 'SIN_PLANILLA';
    }

    private function hasStaff(array $r): bool
    {
        return (float) ($r['costos_fijos_mensuales']['planilla'] ?? 0) > 0;
    }

    // ", incluida la planilla," o nada si no hay pago al personal ("con el pago al personal S/ 570" se leía como si el
    // personal costara S/ 570)
    private function withStaff(array $r): string
    {
        if (!$this->hasStaff($r)) {
            return '';
        }
        $staff = $this->staff($r, false);

        return (str_starts_with($staff, 'la ') ? ', incluida ' : ', incluido ') . $staff . ',';
    }

    private function staff(array $r, bool $withContributions = true): string
    {
        return $this->formal($r) ? ($withContributions ? 'la planilla con sus aportes' : 'la planilla') : 'el pago al personal';
    }

    private function priceLabel(array $r, bool $capital = true): string
    {
        $label = ($r['supuestos']['ventas_afectas_igv'] ?? true) ? 'sin IGV' : 'de venta no afecto al IGV';

        return $capital ? 'Precio ' . $label : $label;
    }

    // "los meses 10, 11 y 12" / "el mes 4"
    private function months(array $months): string
    {
        if (count($months) === 1) {
            return 'el mes ' . $months[0];
        }
        $last = array_pop($months);

        return 'los meses ' . implode(', ', $months) . ' y ' . $last;
    }

    private function unit(array $r): string
    {
        if (count($r['productos']) !== 1) {
            return 'unidades';
        }

        // Plural de la unidad: vaso → vasos, unidad → unidades; las abreviaturas (kg, ml) no cambian
        $unit = trim((string) $r['productos'][0]['unidad']);
        if (mb_strlen($unit) <= 3) {
            return $unit;
        }

        return preg_match('/[aeiouáéíóú]$/iu', $unit) ? $unit . 's' : $unit . 'es';
    }
}
