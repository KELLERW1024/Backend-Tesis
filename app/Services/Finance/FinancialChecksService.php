<?php

namespace App\Services\Finance;

use App\Services\TableTemplateService;
use Illuminate\Support\Collection;

/**
 * Revisión por código (sin IA) de la coherencia del cálculo financiero completo. Cada regla se cumple o no:
 * - sistema: si falla, el error es del sistema (una cuenta que no cuadra, una tabla que no coincide con el motor);
 * - negocio: incoherencia de los datos del negocio, que decide el estudiante;
 * - revisar: algo dudoso que conviene confirmar.
 * Devuelve todas las reglas revisadas (para medir) y las que fallaron (para mostrar).
 */
class FinancialChecksService
{
    // Diferencia tolerada en soles (redondeos)
    private const TOLERANCIA = 1.0;

    // Diferencia tolerada entre las ventas del plan y la demanda proyectada
    private const DESVIO_DEMANDA = 0.15;

    public function __construct(private TableTemplateService $tables)
    {
    }

    /**
     * @param  array  $r  resultados del motor (BusinessFinancialModel::compute)
     * @param  array|null  $market  resultado de MarketResultsService::compute (demanda proyectada)
     * @return array{puntaje: int, revisadas: int, cumplidas: int, reglas: array, fallas: array}
     */
    public function check(array $r, Collection $rows, ?array $market = null): array
    {
        $rules = [];
        // $question: pregunta donde el estudiante lo corrige (solo en las de negocio y revisar)
        $add = function (string $key, string $type, bool $ok, string $message, ?int $question = null) use (&$rules) {
            $rules[] = ['clave' => $key, 'tipo' => $type, 'ok' => $ok, 'mensaje' => $ok ? null : $message, 'question_id' => $ok ? null : $question];
        };

        $this->accounting($r, $rows, $add);
        $this->consistency($r, $rows, $add);
        $this->tables($r, $rows, $add);
        $this->business($r, $rows, $market, $add);

        $failed = array_values(array_filter($rules, fn ($rule) => !$rule['ok']));
        $total = count($rules);

        return [
            'puntaje' => $total ? (int) round(100 * ($total - count($failed)) / $total) : 100,
            'revisadas' => $total,
            'cumplidas' => $total - count($failed),
            'reglas' => $rules,
            'fallas' => $failed,
        ];
    }

    // Cuentas que siempre deben cuadrar
    private function accounting(array $r, Collection $rows, callable $add): void
    {
        $badBalance = array_filter($r['balance'] ?? [], fn ($y) => abs($y['activo_total'] - $y['pasivo_patrimonio']) > self::TOLERANCIA);
        $add('balance_cuadra', 'sistema', !$badBalance,
            'El balance no cuadra (activo distinto de pasivo + patrimonio) en ' . $this->years(array_column($badBalance, 'anio')) . '.');

        $badProfit = array_filter($r['estado_resultados'] ?? [], fn ($y) => abs(
            $y['utilidad_antes_impuestos'] - ($y['participacion_trabajadores'] ?? 0) - $y['impuesto_renta'] - $y['utilidad_neta']
        ) > self::TOLERANCIA);
        $add('utilidad_neta', 'sistema', !$badProfit,
            'La utilidad neta no es igual a la utilidad antes de impuestos menos la participación y el impuesto en ' . $this->years(array_column($badProfit, 'anio')) . '.');

        $initialLoans = array_sum(array_map(fn ($l) => $l['monto'], array_filter($r['financiamiento']['prestamos'] ?? [], fn ($l) => ($l['anio'] ?? 1) <= 1)));
        $funding = ($r['financiamiento']['aportes'] ?? 0) + $initialLoans;
        // Lo que sobra de los aportes queda en caja; lo que falta es un problema del negocio
        $add('financiamiento_inversion', 'negocio', $funding + self::TOLERANCIA >= ($r['inversion']['total'] ?? 0),
            'Tus aportes y préstamos suman S/ ' . $this->n($funding) . ', pero para empezar necesitas S/ ' . $this->n($r['inversion']['total'] ?? 0)
            . '. Puedes aumentar tu aporte o el préstamo, o reducir lo que vas a comprar.', $this->questionOf($rows, ['prestamo', 'aporte']));

        $unpaid = array_filter($r['financiamiento']['prestamos'] ?? [], function ($loan) {
            $last = end($loan['cronograma']);

            return $last && abs($last['saldo_final']) > self::TOLERANCIA;
        });
        $add('prestamos_se_pagan', 'sistema', !$unpaid,
            'El cronograma de ' . implode(', ', array_map(fn ($l) => '«' . $l['concepto'] . '»', $unpaid)) . ' no termina en saldo cero.');

        $negativeDebt = array_filter($r['balance'] ?? [], fn ($y) => ($y['deuda_corriente'] ?? 0) < -self::TOLERANCIA);
        $add('deuda_corriente_positiva', 'sistema', !$negativeDebt,
            'La deuda de corto plazo sale negativa en ' . $this->years(array_column($negativeDebt, 'anio')) . '.');

        // Con caja negativa la liquidez puede salir negativa (eso lo avisa caja_positiva); sin ella, es un error del cálculo
        $cashOf = array_column($r['balance'] ?? [], 'caja', 'anio');
        $negativeLiquidity = array_filter($r['ratios'] ?? [], fn ($y) => $y['liquidez_corriente'] !== null && $y['liquidez_corriente'] < 0
            && ($cashOf[$y['anio']] ?? 0) >= -self::TOLERANCIA);
        $add('liquidez_positiva', 'sistema', !$negativeLiquidity,
            'La liquidez corriente sale negativa, lo que es imposible, en ' . $this->years(array_column($negativeLiquidity, 'anio')) . '.');
    }

    // Resultados que deben usar las mismas bases
    private function consistency(array $r, Collection $rows, callable $add): void
    {
        $capm = $r['rentabilidad']['capm'] ?? null;
        $wacc = $r['rentabilidad']['wacc'] ?? null;
        if ($capm && $wacc) {
            $same = abs($capm['deuda'] - $wacc['deuda']) <= self::TOLERANCIA && abs($capm['aporte'] - $wacc['aporte']) <= self::TOLERANCIA;
            $add('capm_wacc_misma_base', 'sistema', $same,
                'El CAPM usa deuda S/ ' . $this->n($capm['deuda']) . ' y aporte S/ ' . $this->n($capm['aporte']) . ', pero el WACC usa deuda S/ '
                . $this->n($wacc['deuda']) . ' y aporte S/ ' . $this->n($wacc['aporte']) . '.');
        }

        $required = (float) ($r['inversion']['capital_trabajo_requerido'] ?? 0);
        $covered = (float) ($r['inversion']['capital_trabajo'] ?? 0);
        $months = (float) ($rows->first(fn ($row) => $row->grupo === 'parametro' && $row->concepto === 'meses_capital_trabajo')?->valor ?? 0);
        $period = $months > 0 ? 'tus primeros ' . $this->n($months, $months == floor($months) ? 0 : 1) . ($months == 1 ? ' mes' : ' meses') : 'tus primeros meses';
        $add('capital_trabajo_financiado', 'negocio', $covered + self::TOLERANCIA >= $required,
            'Te faltan S/ ' . $this->n($required - $covered) . ' para cubrir los gastos de ' . $period . '. Necesitas S/ ' . $this->n($required)
            . ', pero después de comprar lo necesario para empezar solo te quedan S/ ' . $this->n($covered) . ' de tus aportes y préstamos. '
            . 'Puedes aumentar tu aporte o el préstamo, o cubrir menos meses.', $this->questionOf($rows, ['prestamo', 'aporte']));

        $negativeCash = array_filter($r['balance'] ?? [], fn ($y) => $y['caja'] < -self::TOLERANCIA);
        $add('caja_positiva', 'negocio', !$negativeCash,
            'En ' . $this->years(array_column($negativeCash, 'anio')) . ' el negocio se quedaría sin dinero para pagar sus gastos. '
            . 'Puedes aumentar tu aporte o el préstamo, o revisar tus gastos.', $this->questionOf($rows, ['prestamo', 'aporte']));
    }

    // Las tablas del documento deben mostrar lo mismo que el motor
    private function tables(array $r, Collection $rows, callable $add): void
    {
        $assets = $this->tables->dataTable('inversion_activos', $rows);
        if ($assets) {
            $total = collect($assets['rows'])->first(fn ($row) => str_starts_with((string) $row[0], 'Total'));
            $shown = $total ? $this->number(collect($total)->filter(fn ($cell) => trim((string) $cell) !== '')->last()) : null;
            $engine = (float) ($r['inversion']['activos_total'] ?? 0);
            $add('tabla_activos', 'sistema', $shown !== null && abs($shown - $engine) <= self::TOLERANCIA,
                'La tabla de inversión en activos suma S/ ' . $this->n($shown ?? 0) . ', pero el cálculo usa S/ ' . $this->n($engine) . '.');
        }

        $payroll = $this->tables->dataTable('planilla', $rows);
        if ($payroll && !empty($r['planilla'])) {
            $total = collect($payroll['rows'])->first(fn ($row) => str_starts_with((string) $row[0], 'Total'));
            $shown = $this->number(end($total));
            $engine = array_sum(array_column($r['planilla'], 'total'));
            $add('tabla_planilla', 'sistema', $shown !== null && abs($shown - $engine) <= self::TOLERANCIA,
                'La tabla de planilla suma S/ ' . $this->n($shown ?? 0) . ' al año, pero la planilla del año 1 es S/ ' . $this->n($engine) . '.');
        }

        $unitsYear1 = (float) ($r['estado_resultados'][0]['unidades'] ?? 0);
        if ($unitsYear1 > 0 && $rows->contains('grupo', 'venta')) {
            $forecast = $this->tables->dataTable('pronostico_ventas', $rows);
            $total = $forecast ? collect($forecast['rows'])->last() : null;
            $shown = $total ? $this->number(end($total)) : null;
            $add('tabla_pronostico', 'sistema', $shown !== null && abs($shown - $unitsYear1) <= self::TOLERANCIA,
                $shown === null
                    ? 'No se genera la tabla de pronóstico de ventas, aunque hay ventas registradas.'
                    : 'La tabla de pronóstico suma ' . $this->n($shown, 0) . ' unidades, pero el cálculo usa ' . $this->n($unitsYear1, 0) . '.');
        }
    }

    // Datos del negocio que no encajan entre sí
    private function business(array $r, Collection $rows, ?array $market, callable $add): void
    {
        $losing = array_filter($r['productos'] ?? [], fn ($p) => $p['cvu'] >= $p['precio_sin_igv']);
        $add('margen_unitario', 'negocio', !$losing,
            'Producir ' . implode(', ', array_map(fn ($p) => '«' . $p['concepto'] . '»', $losing)) . ' cuesta más de lo que cobras por él (sin IGV): '
            . 'pierdes dinero en cada venta. Revisa el precio o el costo de los insumos.', $this->questionOf($rows, ['insumo', 'costo_variable', 'producto']));

        $exceeded = array_column($r['capacidad']['anios_excedidos'] ?? [], 'anio');
        $add('ventas_capacidad', 'negocio', !$exceeded,
            'En ' . $this->years($exceeded) . ' venderías más de lo que puedes producir o atender. Puedes aumentar tu capacidad o bajar la meta de ventas.',
            $this->questionOf($rows, ['parametro'], 'capacidad'));

        // Un insumo sin costo no entra al costo variable ("tapa: 0.50" leído como cantidad, o el precio aún no se dio)
        $unpricedRows = $rows->where('grupo', 'insumo')->filter(fn ($i) => $i->valor === null);
        $unpriced = $unpricedRows->pluck('concepto')->unique()->values()->all();
        $add('insumos_con_costo', 'negocio', !$unpriced,
            'Estos insumos no tienen precio, así que no se suman al costo de cada unidad: ' . implode(', ', array_map(fn ($c) => '«' . $c . '»', $unpriced))
            . '. Indica cuánto cuesta cada uno.', $unpricedRows->first()?->question_id);

        $shares = $rows->where('grupo', 'producto')->sum(fn ($p) => (float) $p->cantidad);
        $add('reparto_100', 'negocio', $shares <= 100 + 1e-9,
            'Los porcentajes de ventas de tus productos suman ' . $this->n($shares) . ' %, y deben sumar 100 %. Ajústalos.', $this->questionOf($rows, ['producto']));

        // Ventas del plan contra la demanda proyectada en la investigación de mercado
        $demand = $market['demanda']['anios'] ?? null;
        if ($demand) {
            $apart = [];
            foreach ($r['estado_resultados'] ?? [] as $i => $year) {
                $expected = (float) ($demand[$i]['unidades'] ?? 0);
                if ($expected > 0 && abs($year['unidades'] - $expected) / $expected > self::DESVIO_DEMANDA) {
                    $apart[] = "en el año {$year['anio']} venderías {$this->n($year['unidades'], 0)} y la demanda es {$this->n($expected, 0)}";
                }
            }
            $add('ventas_demanda', 'negocio', !$apart,
                'Tus ventas se alejan de la demanda que calculaste en el estudio de mercado (' . implode('; ', $apart) . '). '
                . 'Ajusta la meta de ventas o la participación de mercado para que coincidan.', $this->questionOf($rows, ['venta']));
        }

        // Meses que se pidió cubrir con capital de trabajo frente al primer mes en que las ventas ya pagan los gastos del
        // mes (con la cuota del préstamo): "desde el tercer mes las ventas pagan la operación" debe cumplirse
        $months = (int) round((float) ($rows->first(fn ($row) => $row->grupo === 'parametro' && $row->concepto === 'meses_capital_trabajo')?->valor ?? 0));
        $monthly = array_values(array_filter($r['flujo_mensual_anio1'] ?? [], fn ($m) => ($m['mes'] ?? 0) >= 1));
        if ($months > 0 && $monthly) {
            $firstCovered = null;
            foreach ($monthly as $i => $m) {
                // El primer mes desde el que el flujo ya no vuelve a ser negativo en el año
                if (!array_filter(array_slice($monthly, $i), fn ($x) => $x['financiero'] < -self::TOLERANCIA)) {
                    $firstCovered = $m['mes'];
                    break;
                }
            }
            $add('meses_capital_trabajo', 'revisar', $firstCovered !== null && $firstCovered <= $months + 1,
                $firstCovered === null
                    ? "Indicaste cubrir {$months} " . ($months === 1 ? 'mes' : 'meses') . ' de gastos, pero en ningún mes del primer año las ventas alcanzan para pagar los gastos del mes y la cuota del préstamo. Revisa cuántos meses necesitas cubrir.'
                    : "Indicaste cubrir {$months} " . ($months === 1 ? 'mes' : 'meses') . " de gastos, pero con tus ventas el negocio recién paga sus gastos del mes (con la cuota del préstamo) desde el mes {$firstCovered}, no desde el mes " . ($months + 1) . '. Si en tu respuesta dices desde qué mes las ventas cubren la operación, corrígelo; y revisa si te conviene cubrir más meses.',
                $this->questionOf($rows, ['parametro'], 'meses_capital_trabajo'));
        }

        $irr = $r['rentabilidad']['tir'] ?? null;
        // Una TIR muy alta es esperable si la inversión es muy pequeña frente a las ventas (por ejemplo, un local propio
        // que no se valoriza): solo se avisa si la inversión no lo explica
        $smallInvestment = ($r['inversion']['total'] ?? 0) < 0.25 * ($r['estado_resultados'][0]['ventas'] ?? 0);
        $add('tir_razonable', 'revisar', $irr === null || $irr <= 1.0 || $smallInvestment,
            'La TIR sale muy alta (' . $this->n(($irr ?? 0) * 100) . ' %). Revisa que la inversión, los precios y las ventas sean realistas.',
            $this->questionOf($rows, ['venta', 'producto']));
    }

    // Pregunta de la que salió el primer dato de esos grupos (y concepto), para corregirlo ahí
    private function questionOf(Collection $rows, array $groups, ?string $concept = null): ?int
    {
        foreach ($groups as $group) {
            $row = $rows->first(fn ($row) => $row->grupo === $group && $row->question_id && ($concept === null || $row->concepto === $concept));
            if ($row) {
                return (int) $row->question_id;
            }
        }

        return null;
    }

    // "80 677.97" → 80677.97; null si la celda no es una cifra
    private function number(mixed $cell): ?float
    {
        $text = str_replace([' ', ','], '', (string) $cell);

        return is_numeric($text) ? (float) $text : null;
    }

    private function years(array $years): string
    {
        $years = array_values(array_unique($years));

        return (count($years) === 1 ? 'el año ' : 'los años ') . implode(', ', $years);
    }

    private function n(float $value, int $decimals = 2): string
    {
        return number_format($value, $decimals, '.', ' ');
    }
}
