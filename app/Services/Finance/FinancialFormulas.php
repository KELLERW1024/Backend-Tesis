<?php

namespace App\Services\Finance;

/**
 * Fórmulas financieras comunes a todos los planes.
*/
class FinancialFormulas
{
    public const IGV = 0.18;
    public const ESSALUD = 0.09;

    // Valor de referencia (no es de ley) para quien no sabe qué inflación usar: la meta de inflación del Banco Central
    // de Reserva del Perú, 2 % anual dentro de un rango de 1 % a 3 %. Se propone como supuesto, con su fuente
    public const INFLACION_REFERENCIA = 2.0;

    public const LEY = [
        'uit' => 5500.0,
        'rmv' => 1230.0,
        'igv' => 18.0,
        'essalud' => 9.0,
        'sis_microempresa' => 15.0,
        'ir_mype_tramo1' => 10.0,
        'ir_general' => 29.5,
        'rer_tasa' => 1.5,
        'nrus_cuota1' => 20.0,
        'nrus_cuota2' => 50.0,
        'nrus_tope_anual' => 96000.0,
        'nrus_tope_mensual' => 8000.0,
        'rer_tope_anual' => 525000.0,
        'mype_tope_uit' => 1700.0,
        // Seguro Vida Ley: obligatorio desde el primer día para todo trabajador en planilla. La prima la fija cada
        // aseguradora; esta es una tasa referencial sobre las remuneraciones (el estudiante puede poner la de su cotización)
        'vida_ley' => 0.5,
        // Retención del impuesto a la renta sobre los dividendos que reciben los socios (personas naturales)
        'dividendos' => 5.0,
    ];
    public const LEY_EN_PORCENTAJE = ['igv', 'essalud', 'ir_mype_tramo1', 'ir_general', 'rer_tasa', 'vida_ley', 'dividendos'];

    // Valores de ley del plan que se calcula (decimales: 0.18); sin fijar, los de LEY
    private static array $law = [];

    public static function useLaw(array $values): void
    {
        self::$law = $values;
    }

    // Valores de ley del plan (en las unidades del modal: porcentajes como 18) completados con los vigentes, en decimal
    public static function lawFrom(array $given): array
    {
        $law = [];
        foreach (self::LEY as $key => $default) {
            $value = isset($given[$key]) ? (float) $given[$key] : $default;
            $law[$key] = in_array($key, self::LEY_EN_PORCENTAJE, true) ? $value / 100 : $value;
        }

        return $law;
    }

    // Valor de ley en el cálculo: los porcentajes como decimal (igv → 0.18)
    public static function law(string $key): float
    {
        if (isset(self::$law[$key])) {
            return (float) self::$law[$key];
        }

        return in_array($key, self::LEY_EN_PORCENTAJE, true) ? self::LEY[$key] / 100 : self::LEY[$key];
    }

    // Tasa mensual equivalente a una tasa efectiva anual (TEA): (1 + TEA)^(1/12) − 1
    public static function monthlyRate(float $tea): float
    {
        return (1 + $tea) ** (1 / 12) - 1;
    }

    // Cuota fija (sistema francés) de un préstamo
    public static function loanPayment(float $amount, float $tea, int $months): float
    {
        if ($amount <= 0 || $months <= 0) {
            return 0.0;
        }

        $i = self::monthlyRate($tea);

        return $i == 0.0 ? $amount / $months : $amount * $i / (1 - (1 + $i) ** -$months);
    }

    /**
     * Cronograma mensual del préstamo. En los meses de gracia solo se pagan intereses (gracia parcial).
     *
     * @return array<int, array{mes: int, saldo_inicial: float, interes: float, amortizacion: float, cuota: float, saldo_final: float}>
     */
    public static function loanSchedule(float $amount, float $tea, int $months, int $graceMonths = 0): array
    {
        $i = self::monthlyRate($tea);
        $payment = self::loanPayment($amount, $tea, $months);
        $balance = $amount;
        $rows = [];

        for ($month = 1; $month <= $graceMonths + $months; $month++) {
            $interest = $balance * $i;
            $inGrace = $month <= $graceMonths;
            $amortization = $inGrace ? 0.0 : $payment - $interest;
            $start = $balance;
            $balance = max($balance - $amortization, 0.0);

            $rows[] = [
                'mes' => $month,
                'saldo_inicial' => $start,
                'interes' => $interest,
                'amortizacion' => $amortization,
                'cuota' => $inGrace ? $interest : $payment,
                'saldo_final' => $balance,
            ];
        }

        return $rows;
    }

    /**
     * Vida útil por defecto: la que corresponde a la tasa máxima de depreciación de SUNAT para ese tipo de bien
     * (cómputo 4 años, vehículos 5, edificaciones 20, maquinaria, muebles y demás bienes 10).
     */
    // Meses que cubre cada pago de un costo fijo: mensual 1, bimestral 2, trimestral 3, semestral 6, anual 12
    public static function monthsPerPayment(?string $frequency): int
    {
        return ['bimestral' => 2, 'trimestral' => 3, 'semestral' => 6, 'anual' => 12][$frequency ?? ''] ?? 1;
    }

    // Cómo se lee la frecuencia de un costo fijo
    public static function paymentLabel(?string $frequency): string
    {
        return ['bimestral' => 'cada 2 meses', 'trimestral' => 'cada 3 meses', 'semestral' => 'cada 6 meses', 'anual' => 'al año'][$frequency ?? ''] ?? 'al mes';
    }

    public static function defaultUsefulLife(string $concept): float
    {
        return round(1 / self::taxDepreciationRate($concept), 2);
    }

    public static function straightLineDepreciation(float $cost, float $usefulLifeYears): float
    {
        return $usefulLifeYears > 0 ? $cost / $usefulLifeYears : 0.0;
    }

    public static function priceWithoutIgv(float $price, bool $includesIgv): float
    {
        return $includesIgv ? $price / (1 + self::law('igv')) : $price;
    }

    // Valor actual neto: el flujo 0 no se descuenta
    /**
     * Función de un puesto en el estado de resultados por función: administrativo, de ventas o de producción
     * (mano de obra directa: quien elabora el producto o presta el servicio). Se deduce del nombre del puesto
     */
    public static function staffFunction(string $concept): string
    {
        $c = mb_strtolower($concept);
        if (preg_match('/vended|venta|cajer|repartid|delivery|marketing|community|promotor|comercial|atenci[oó]n al cliente|recepcion/u', $c)) {
            return 'ventas';
        }
        if (preg_match('/administra|gerente|gesti[oó]n|contad|secretari|asistente|jefe|due[nñ]o|titular|supervis|log[ií]stic/u', $c)) {
            return 'administrativo';
        }

        return 'produccion';
    }

    /** Función de un costo fijo: de ventas (publicidad, promoción, reparto) o administrativo (lo demás) */
    public static function costFunction(string $concept, ?string $subgroup = null): string
    {
        if ($subgroup === 'ventas' || preg_match('/publicidad|marketing|redes sociales|promoci|delivery|reparto|flyer|volante|anuncio|comisi/u', mb_strtolower($concept))) {
            return 'ventas';
        }

        return 'administrativo';
    }

    public static function npv(float $rate, array $flows): float
    {
        $total = 0.0;

        foreach (array_values($flows) as $t => $flow) {
            $total += $flow / (1 + $rate) ** $t;
        }

        return $total;
    }

    // Tasa interna de retorno por bisección. Null si los flujos no cambian de signo (no existe)
    public static function irr(array $flows): ?float
    {
        $flows = array_values($flows);
        $hasPositive = count(array_filter($flows, fn ($f) => $f > 0)) > 0;
        $hasNegative = count(array_filter($flows, fn ($f) => $f < 0)) > 0;

        if (!$hasPositive || !$hasNegative) {
            return null;
        }

        $low = -0.99;
        $high = 10.0;

        // Con una inversión muy pequeña la TIR puede pasar del 1 000 %: el tope se duplica hasta encontrar el cambio de
        // signo del VAN (hasta un límite muy alto, para no buscar sin fin)
        while (self::npv($low, $flows) * self::npv($high, $flows) > 0 && $high < 1e6) {
            $high *= 2;
        }
        if (self::npv($low, $flows) * self::npv($high, $flows) > 0) {
            return null;
        }

        for ($k = 0; $k < 300; $k++) {
            $mid = ($low + $high) / 2;

            if (self::npv($low, $flows) * self::npv($mid, $flows) <= 0) {
                $high = $mid;
            } else {
                $low = $mid;
            }
        }

        return ($low + $high) / 2;
    }

    // Periodo de recuperación (en periodos, con fracción). Con tasa, descontado. Null si no se recupera
    public static function payback(array $flows, ?float $rate = null): ?float
    {
        $accumulated = 0.0;

        foreach (array_values($flows) as $t => $flow) {
            $value = $rate === null ? $flow : $flow / (1 + $rate) ** $t;
            $previous = $accumulated;
            $accumulated += $value;

            if ($t > 0 && $previous < 0 && $accumulated >= 0) {
                return $t - 1 + (-$previous / $value);
            }
        }

        return null;
    }

    /**
     * Tasa de los pagos a cuenta mensuales del impuesto a la renta, sobre los ingresos netos del mes.
     * Régimen MYPE Tributario: 1 % mientras los ingresos del año no superen 300 UIT. Si los superan, y en el
     * Régimen General: 1.5 % (el mínimo; con un coeficiente de años anteriores podría ser otro).
     */
    public static function advanceTaxRate(string $regime, float $annualSales, float $uit): float
    {
        return strtoupper($regime) === 'MYPE' && $annualSales <= 300 * $uit ? 0.01 : 0.015;
    }

    // Topes de los regímenes (S/ y UIT)
    public const NRUS_TOPE_ANUAL = 96000.0;
    public const NRUS_TOPE_MENSUAL = 8000.0;
    public const RER_TOPE_ANUAL = 525000.0;
    public const MYPE_TOPE_UIT = 1700;

    // Nuevo RUS y RER: el impuesto sale de los ingresos (no de la utilidad), se paga cada mes y es definitivo
    public static function isRevenueRegime(string $regime): bool
    {
        // Sin RUC no hay impuesto: se trata igual (sin base imponible ni pagos a cuenta)
        return in_array(strtoupper($regime), ['RER', 'NRUS', 'SIN_RUC'], true);
    }

    // Cuota mensual del Nuevo RUS según los ingresos del mes: categoría 1 (hasta S/ 5 000) S/ 20; categoría 2 (hasta S/ 8 000) S/ 50
    public static function nrusFee(float $monthlySales): float
    {
        return $monthlySales <= 5000 ? self::law('nrus_cuota1') : self::law('nrus_cuota2');
    }

    /**
     * Impuesto a la renta de un año en cualquier régimen. MYPE y General, sobre la utilidad ($profit);
     * RER (1.5 % de los ingresos) y Nuevo RUS (cuota de cada mes), sobre las ventas ($monthlySales: las de cada mes).
     */
    public static function regimeTax(string $regime, float $profit, array $monthlySales, float $uit): float
    {
        return match (strtoupper($regime)) {
            'RER' => self::law('rer_tasa') * array_sum($monthlySales),
            'NRUS' => array_sum(array_map(fn ($sales) => self::nrusFee((float) $sales), $monthlySales)),
            'SIN_RUC' => 0.0,
            default => self::incomeTax($regime, $profit, $uit),
        };
    }

    /**
     * Si el negocio puede acogerse al régimen con sus ventas: null si puede; si no, el motivo.
     * Nuevo RUS: hasta S/ 96 000 al año y S/ 8 000 en un mes; RER: hasta S/ 525 000 al año; MYPE: hasta 1 700 UIT.
     */
    public static function regimeIneligibility(string $regime, float $maxAnnualSales, float $maxMonthlySales, float $uit): ?string
    {
        $n = fn (float $v) => number_format($v, 2, '.', ' ');

        return match (strtoupper($regime)) {
            'NRUS' => $maxAnnualSales > self::law('nrus_tope_anual')
                ? "las ventas anuales (S/ {$n($maxAnnualSales)}) superan el tope de S/ {$n(self::law('nrus_tope_anual'))}"
                : ($maxMonthlySales > self::law('nrus_tope_mensual') ? "las ventas de un mes (S/ {$n($maxMonthlySales)}) superan el tope de S/ {$n(self::law('nrus_tope_mensual'))}" : null),
            'RER' => $maxAnnualSales > self::law('rer_tope_anual') ? "las ventas anuales (S/ {$n($maxAnnualSales)}) superan el tope de S/ {$n(self::law('rer_tope_anual'))}" : null,
            'MYPE' => $maxAnnualSales > self::law('mype_tope_uit') * $uit ? 'las ventas anuales superan las ' . number_format(self::law('mype_tope_uit'), 0, '.', ' ') . ' UIT' : null,
            default => null,
        };
    }

    /**
     * Si una compra lleva IGV (y, en un negocio afecto, da crédito fiscal), según su nombre. No lo llevan la planilla
     * y sus aportes, los honorarios (contador), los tributos y tasas (licencias, arbitrios, trámites municipales y registrales),
     * los intereses ni el alquiler (en una pequeña empresa, el arrendador suele ser una persona natural)
     */
    // Supuesto sobre el IGV de las compras que no lo indicaron, redactado como lo escribiría el estudiante.
    // $assumed = ['incluido' => [conceptos], 'no' => [conceptos]]; null si no hay nada que declarar
    public static function igvAssumption(array $assumed, bool $salesAffected): ?string
    {
        $clauses = [];
        if (!empty($assumed['incluido'])) {
            $clauses[] = $salesAffected
                ? 'los precios de compra de los insumos, equipos y servicios incluyen el IGV, que se recupera como crédito fiscal'
                : 'los precios de compra de los insumos, equipos y servicios incluyen el IGV, que forma parte del costo porque las ventas no están afectas a este impuesto';
        }
        $reasons = [
            '/alquiler|arrendamiento|arriendo/u' => 'el alquiler no está afecto al IGV porque el arrendador es una persona natural',
            '/honorario|contador|contabilidad/u' => 'el servicio de contabilidad se paga con recibo por honorarios, sin IGV',
            '/licencia|tasa|tr[aá]mite|derecho|registro|sunarp|municipal|tributo|impuesto|arbitrio|carn[eé]|sanidad/u' => 'las licencias, tasas y trámites no llevan IGV',
        ];
        foreach ($reasons as $pattern => $clause) {
            foreach ($assumed['no'] ?? [] as $concept) {
                if (preg_match($pattern, mb_strtolower($concept))) {
                    $clauses[] = $clause;
                    break;
                }
            }
        }
        if (!$clauses) {
            return null;
        }

        return mb_strtoupper(mb_substr($clauses[0], 0, 1)) . mb_substr(implode('; ', $clauses), 1) . '.';
    }

    public static function bearsIgv(string $concept): bool
    {
        return !preg_match('/sueldo|salario|planilla|remuneraci|essalud|gratificaci|\bcts\b|honorario|contador|contabilidad|carn[eé]|sanidad|tributo|impuesto|arbitrio|licencia|tasa|tr[aá]mite|derecho|registro|sunarp|municipal|inter[eé]s|alquiler|arrendamiento|arriendo|garant[ií]a/u', mb_strtolower($concept));
    }

    /**
     * Tasa máxima de depreciación que acepta SUNAT (Reglamento de la Ley del Impuesto a la Renta, art. 22),
     * según el tipo de bien, deducido de su nombre: equipos de cómputo 25 %, vehículos 20 %, edificaciones 5 %,
     * maquinaria, equipo y otros bienes 10 %.
     */
    public static function taxDepreciationRate(string $concept): float
    {
        $c = mb_strtolower($concept);
        if (preg_match('/comput|laptop|notebook|impresora|servidor|tablet|cpu|monitor|procesamiento de datos/u', $c)) {
            return 0.25;
        }
        if (preg_match('/veh[ií]culo|motocicleta|motocarro|mototaxi|trimoto|\bmoto\b|camioneta|cami[oó]n|furg[oó]n|autom[oó]vil|\bauto\b|\bbus\b/u', $c)) {
            return 0.20;
        }
        if (preg_match('/edific|construcci[oó]n|inmueble|local propio/u', $c)) {
            return 0.05;
        }

        return 0.10;
    }

    /**
     * Impuesto a la renta anual. MYPE: 10 % hasta 15 UIT y 29.5 % sobre el exceso. GENERAL: 29.5 %. Sin utilidad, 0.
     */
    public static function incomeTax(string $regime, float $profit, float $uit): float
    {
        if ($profit <= 0) {
            return 0.0;
        }

        if (strtoupper($regime) === 'MYPE') {
            $bracket = 15 * $uit;

            return self::law('ir_mype_tramo1') * min($profit, $bracket) + self::law('ir_general') * max($profit - $bracket, 0);
        }

        return self::law('ir_general') * $profit;
    }

    // Tasa del impuesto a la renta para el escudo fiscal de la deuda: General 29.5 %; MYPE, su primer tramo (10 %);
    // RER y Nuevo RUS, 0 (el impuesto sale de los ingresos: los intereses no lo reducen)
    public static function shieldTaxRate(string $regime): float
    {
        return match (strtoupper($regime)) {
            'MYPE' => self::law('ir_mype_tramo1'),
            'RER', 'NRUS', 'SIN_RUC' => 0.0,
            default => self::law('ir_general'),
        };
    }

    /**
     * Costo promedio ponderado de capital: (E × Ke + D × Kd × (1 − t)) ÷ (E + D).
     * E = aporte propio, D = deuda, Ke = costo del capital propio, Kd = costo de la deuda (TEA), t = impuesto a la renta.
     * Sin deuda, el WACC es el costo del capital propio.
     */
    public static function wacc(float $equity, float $debt, float $costOfEquity, float $costOfDebt, float $taxRate): float
    {
        $total = $equity + $debt;

        if ($total <= 0 || $debt <= 0) {
            return $costOfEquity;
        }

        return ($equity * $costOfEquity + $debt * $costOfDebt * (1 - $taxRate)) / $total;
    }

    /**
     * Compensación de pérdidas (sistema A): la pérdida de un año se descuenta de las utilidades de los 4 años
     * siguientes; lo que no se compensa en ese plazo se pierde. Recibe la utilidad antes de impuestos de cada año y
     * devuelve, por año, la pérdida compensada y la base sobre la que se calcula el impuesto.
     *
     * @return array<int, array{compensada: float, base: float}>
     */
    public static function lossCarryforward(array $profits, int $years = 4): array
    {
        $losses = []; // año de origen => pérdida pendiente
        $result = [];

        foreach (array_values($profits) as $i => $profit) {
            // Vencen las pérdidas con más de $years años
            foreach (array_keys($losses) as $origin) {
                if ($i - $origin > $years) {
                    unset($losses[$origin]);
                }
            }

            if ($profit <= 0) {
                if ($profit < 0) {
                    $losses[$i] = -$profit;
                }
                $result[] = ['compensada' => 0.0, 'base' => 0.0];
                continue;
            }

            // Se compensan primero las pérdidas más antiguas
            $remaining = $profit;
            $used = 0.0;
            foreach ($losses as $origin => $pending) {
                $take = min($pending, $remaining);
                $losses[$origin] -= $take;
                $remaining -= $take;
                $used += $take;
                if ($losses[$origin] <= 0) {
                    unset($losses[$origin]);
                }
                if ($remaining <= 0) {
                    break;
                }
            }

            $result[] = ['compensada' => $used, 'base' => $remaining];
        }

        return $result;
    }

    /**
     * Costo anual de la planilla de un puesto según el régimen laboral.
     * MICRO: 12 sueldos + EsSalud. PEQUENA: además medias gratificaciones (1 sueldo al año) con su
     * bonificación extraordinaria del 9 % y media CTS (0.5 sueldo al año).
     *
     * @return array{sueldos: float, essalud: float, gratificaciones: float, bonificacion: float, cts: float, vida_ley: float, total: float}
     */
    // Días de trabajo al mes si no se indican (seis días a la semana)
    public const DIAS_TRABAJO_MES = 26.0;

    /**
     * Pago mensual de un trabajador: por mes (el monto), por día (monto × días al mes) o por hora
     * (monto × horas al día × días al mes). Sin horas, un pago por hora no se puede calcular (null).
     */
    public static function monthlyPay(float $amount, ?string $frequency, ?float $hoursPerDay, ?float $daysPerMonth): ?float
    {
        $days = $daysPerMonth ?: self::DIAS_TRABAJO_MES;

        return match ($frequency) {
            'dia' => $amount * $days,
            'hora' => $hoursPerDay ? $amount * $hoursPerDay * $days : null,
            default => $amount,
        };
    }

    // Aporte mensual del empleador al SIS semicontributivo de la microempresa, por trabajador
    public const SIS_MICROEMPRESA = 15.0;

    /**
     * Costo anual de un puesto según el régimen laboral:
     * - SIN_PLANILLA: solo el pago acordado.
     * - MICRO: 12 sueldos y EsSalud 9 % (MICRO_SIS: el SIS semicontributivo en lugar de EsSalud).
     * - PEQUENA: además, medias gratificaciones (con su bonificación del 9 %) y media CTS.
     * - GENERAL: dos gratificaciones (con su bonificación del 9 %) y CTS completa (un sueldo más 1/6 de gratificación).
     * Medio tiempo (menos de 4 horas al día): sin CTS.
     */
    public static function annualPayroll(float $salary, float $workers, string $regime, ?float $hoursPerDay = null): array
    {
        $regime = strtoupper($regime);
        $formal = $regime !== 'SIN_PLANILLA';
        $partTime = $hoursPerDay !== null && $hoursPerDay > 0 && $hoursPerDay < 4;
        $bonusesPerYear = match ($regime) { 'PEQUENA' => 1.0, 'GENERAL' => 2.0, default => 0.0 };
        $ctsPerYear = $partTime ? 0.0 : match ($regime) { 'PEQUENA' => 0.5, 'GENERAL' => 7 / 6, default => 0.0 };

        $wages = 12 * $salary * $workers;
        $essalud = match (true) {
            !$formal => 0.0,
            $regime === 'MICRO_SIS' => 12 * self::law('sis_microempresa') * $workers,
            default => self::law('essalud') * $wages,
        };
        $bonuses = $bonusesPerYear * $salary * $workers;
        $bonusExtra = self::law('essalud') * $bonuses;
        $cts = $ctsPerYear * $salary * $workers;
        $lifeInsurance = $formal ? self::law('vida_ley') * $wages : 0.0;

        return [
            'sueldos' => $wages,
            'essalud' => $essalud,
            'gratificaciones' => $bonuses,
            'bonificacion' => $bonusExtra,
            'cts' => $cts,
            'vida_ley' => $lifeInsurance,
            'total' => $wages + $essalud + $bonuses + $bonusExtra + $cts + $lifeInsurance,
        ];
    }

    /**
     * Punto de equilibrio mensual en unidades. Con varios productos se pondera el margen de contribución
     * por la participación de cada uno en las unidades vendidas.
     *
     * @param array<int, array{precio: float, cvu: float, participacion: float}> $products
     * @return array{existe: bool, unidades: ?float, por_producto: array<int, ?float>, margen_ponderado: float}
     */
    public static function breakEven(float $monthlyFixedCosts, array $products): array
    {
        $shareTotal = array_sum(array_column($products, 'participacion'));
        $margin = 0.0;

        foreach ($products as $product) {
            $share = $shareTotal > 0 ? $product['participacion'] / $shareTotal : 0.0;
            $margin += $share * ($product['precio'] - $product['cvu']);
        }

        if ($margin <= 0) {
            return ['existe' => false, 'unidades' => null, 'por_producto' => array_fill(0, count($products), null), 'margen_ponderado' => $margin];
        }

        $units = $monthlyFixedCosts / $margin;

        return [
            'existe' => true,
            'unidades' => $units,
            'por_producto' => array_map(
                fn ($product) => $units * ($shareTotal > 0 ? $product['participacion'] / $shareTotal : 0.0),
                $products
            ),
            'margen_ponderado' => $margin,
        ];
    }
}
