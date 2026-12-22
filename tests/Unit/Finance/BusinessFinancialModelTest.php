<?php

namespace Tests\Unit\Finance;

use App\Services\Finance\BusinessFinancialModel;
use App\Services\Finance\FinancialFormulas;
use PHPUnit\Framework\TestCase;

class BusinessFinancialModelTest extends TestCase
{
    private const DELTA = 0.01;

    private function frutaViva(): array
    {
        return [
            'productos' => [[
                'concepto' => 'Vaso de jugo natural 500 ml',
                'unidad' => 'vaso',
                'precio' => 6.00,
                'ventas' => [1560, 1560, 1560, 1560, 1560, 1560, 1560, 1560, 1560, 780, 780, 780],
                'costos_variables_mensuales' => [
                    ['concepto' => 'Fruta fresca', 'valor' => 3120],
                    ['concepto' => 'Vasos y sorbetes', 'valor' => 624],
                    ['concepto' => 'Azúcar', 'valor' => 125],
                ],
                'unidades_referencia' => 1560,
            ]],
            'costos_fijos' => [
                ['concepto' => 'Alquiler', 'valor' => 800, 'frecuencia' => 'mensual'],
                ['concepto' => 'Contador', 'valor' => 100, 'frecuencia' => 'mensual'],
                ['concepto' => 'Internet y teléfono', 'valor' => 40, 'frecuencia' => 'mensual'],
                ['concepto' => 'Publicidad en Instagram', 'valor' => 100, 'frecuencia' => 'mensual'],
                ['concepto' => 'Electricidad', 'valor' => 120, 'frecuencia' => 'mensual'],
                ['concepto' => 'Agua', 'valor' => 40, 'frecuencia' => 'mensual'],
                ['concepto' => 'Mantenimiento', 'valor' => 20, 'frecuencia' => 'mensual'],
            ],
            'puestos' => [
                ['concepto' => 'Titular', 'sueldo' => 1200, 'cantidad' => 1],
                ['concepto' => 'Atención y caja', 'sueldo' => 1130, 'cantidad' => 1],
            ],
            'activos' => [
                ['concepto' => 'Licuadora industrial', 'valor' => 1200, 'vida_util' => 3],
                ['concepto' => 'Refrigeradora', 'valor' => 1800, 'vida_util' => 8],
                ['concepto' => 'Mesa de acero', 'valor' => 600, 'vida_util' => 10],
                ['concepto' => 'Mostrador', 'valor' => 800, 'vida_util' => 10],
                ['concepto' => 'Bancos', 'valor' => 100, 'vida_util' => 10],
                ['concepto' => 'Letrero', 'valor' => 300, 'vida_util' => 10],
                ['concepto' => 'Celular', 'valor' => 600, 'vida_util' => 4],
            ],
            'preoperativos' => [
                ['concepto' => 'Constitución EIRL', 'valor' => 600],
                ['concepto' => 'Licencia de funcionamiento', 'valor' => 250],
                ['concepto' => 'Carnés de sanidad', 'valor' => 60],
                ['concepto' => 'Garantía del local', 'valor' => 800],
                ['concepto' => 'Acondicionamiento menor', 'valor' => 500],
                ['concepto' => 'Marketing de lanzamiento', 'valor' => 470],
            ],
            'aportes' => [['concepto' => 'Titular', 'valor' => 5000]],
            'prestamos' => [['concepto' => 'Caja Maynas', 'monto' => 10500, 'tea' => 0.30, 'plazo_meses' => 24]],
            'parametros' => [
                // Cifras de referencia verificadas sin el Seguro Vida Ley
                'ley' => ['vida_ley' => 0],
                'ventas_afectas_igv' => true,
                'precio_incluye_igv' => true,
                'regimen_tributario' => 'MYPE',
                'regimen_laboral' => 'MICRO',
                'tipo_tasa' => 'WACC',
                'tasa_descuento' => 0.2516,
                'horizonte_anios' => 3,
                'meses_capital_trabajo' => 1,
                'crecimiento_ventas' => [0.04, 0.05],
                'inflacion_costos' => 0.02,
                'recuperar_residual' => true,
                'uit' => 5350,
            ],
        ];
    }

    private function frutaVivaIquitos(): array
    {
        $data = $this->frutaViva();
        $data['parametros']['ventas_afectas_igv'] = false;
        unset($data['parametros']['tasa_descuento']);
        $data['parametros']['costo_capital_propio'] = 0.15;
        $data['preoperativos'] = array_values(array_filter($data['preoperativos'], fn ($item) => $item['concepto'] !== 'Garantía del local'));
        $data['garantias'] = [['concepto' => 'Garantía del local', 'valor' => 800]];

        return $data;
    }

    public function test_iquitos_sin_igv_cubre_sus_costos(): void
    {
        $r = (new BusinessFinancialModel())->compute($this->frutaVivaIquitos());

        $this->assertTrue($r['completo']);
        // Exonerado: el precio de S/ 6 no se divide entre 1.18
        $this->assertEqualsWithDelta(6.00, $r['productos'][0]['precio_sin_igv'], 0.0001);
        // Costos fijos del equilibrio: operación + depreciación + amortización de preoperativos + intereses del año 1
        $c = $r['punto_equilibrio']['costos'];
        $this->assertEqualsWithDelta($c['operacion'] + $c['depreciacion'] + $c['amortizacion_preoperativos'] + $c['intereses'], $c['total'], 0.0001);
        $this->assertEqualsWithDelta(1159.00, $r['punto_equilibrio']['unidades'], self::DELTA);
        $this->assertSame(1160, $r['punto_equilibrio']['unidades_redondeadas']);
        // Las ventas en soles son las de las unidades redondeadas
        $this->assertEqualsWithDelta(1160 * 6.00, $r['punto_equilibrio']['ventas'], self::DELTA);
        $this->assertTrue($r['punto_equilibrio']['cubre_costos']);
        // Meses de vacaciones (780 vasos) por debajo del equilibrio
        $this->assertSame([10, 11, 12], $r['punto_equilibrio']['meses_bajo_equilibrio']);
    }

    public function test_iquitos_garantia_como_activo_recuperable(): void
    {
        $r = (new BusinessFinancialModel())->compute($this->frutaVivaIquitos());

        $this->assertEqualsWithDelta(1880.00, $r['inversion']['preoperativos'], self::DELTA);
        $this->assertEqualsWithDelta(800.00, $r['inversion']['garantias'], self::DELTA);
        // El aporte y el préstamo (S/ 15 500) cubren la inversión fija (S/ 8 080) y dejan S/ 7 420 de capital de trabajo,
        // menos que el de un mes (S/ 7 628.70): la inversión es la que se financia
        $this->assertEqualsWithDelta(7628.70, $r['inversion']['capital_trabajo_requerido'], self::DELTA);
        $this->assertEqualsWithDelta(7420.00, $r['inversion']['capital_trabajo'], self::DELTA);
        $this->assertEqualsWithDelta(15500.00, $r['inversion']['total'], self::DELTA);
        // Año 3: capital de trabajo + valor residual + garantía
        $this->assertEqualsWithDelta(23506.46, $r['flujo_economico'][3], self::DELTA);
    }

    public function test_iquitos_impuesto_y_flujos(): void
    {
        $r = (new BusinessFinancialModel())->compute($this->frutaVivaIquitos());
        $years = $r['estado_resultados'];

        $this->assertEqualsWithDelta(98280.00, $years[0]['ventas'], self::DELTA);
        // Los preoperativos (S/ 1 880) se amortizan en los 3 años: S/ 626.67 de gasto cada año
        $this->assertEqualsWithDelta(626.67, $years[0]['amortizacion_preoperativos'], self::DELTA);
        $this->assertEqualsWithDelta(10957.43, $years[0]['utilidad_operativa'], self::DELTA);
        $this->assertEqualsWithDelta(11515.64, $years[1]['utilidad_operativa'], self::DELTA);
        $this->assertEqualsWithDelta(12646.95, $years[2]['utilidad_operativa'], self::DELTA);
        $this->assertEqualsWithDelta(11556.30, $r['flujo_economico'][1], self::DELTA);
        $this->assertEqualsWithDelta(11920.77, $r['flujo_economico'][2], self::DELTA);
    }

    public function test_iquitos_wacc_calculado_y_rentabilidad(): void
    {
        $r = (new BusinessFinancialModel())->compute($this->frutaVivaIquitos());
        $rent = $r['rentabilidad'];

        $this->assertEqualsWithDelta(23.129, $rent['tasa'] * 100, 0.001);
        $this->assertNotNull($rent['wacc']);
        $this->assertEqualsWithDelta(0.10, $rent['wacc']['impuesto'], 0.0001);
        $this->assertEqualsWithDelta(14340.75, $rent['van'], self::DELTA);
        $this->assertEqualsWithDelta(71.21, $rent['tir'] * 100, self::DELTA);
        $this->assertEqualsWithDelta(1.3308, $rent['recuperacion_simple'], 0.001);
        $this->assertEqualsWithDelta(1.7776, $rent['recuperacion_descontada'], 0.001);
    }

    public function test_alerta_si_el_capital_propio_cuesta_menos_que_la_deuda(): void
    {
        $r = (new BusinessFinancialModel())->compute($this->frutaVivaIquitos());
        $this->assertContains('capital_propio_menor_que_deuda', array_column($r['alertas'], 'clave'));

        $data = $this->frutaVivaIquitos();
        $data['parametros']['costo_capital_propio'] = 0.35;
        $r = (new BusinessFinancialModel())->compute($data);
        $this->assertNotContains('capital_propio_menor_que_deuda', array_column($r['alertas'], 'clave'));
    }

    // ===================== Balance general, ratios y escenarios (Fruta Viva en Iquitos) =====================

    public function test_el_balance_cuadra_cada_anio(): void
    {
        $r = (new BusinessFinancialModel())->compute($this->frutaVivaIquitos());

        $this->assertCount(4, $r['balance']);
        foreach ($r['balance'] as $year) {
            $this->assertEqualsWithDelta($year['activo_total'], $year['pasivo_patrimonio'], 0.001, "Año {$year['anio']}");
        }

        [$start, $year1, , $year3] = $r['balance'];
        // Caja inicial: S/ 15 500 de financiamiento − S/ 5 400 de activos − S/ 1 880 de preoperativos − S/ 800 de garantía
        $this->assertEqualsWithDelta(7420.00, $start['caja'], self::DELTA);
        $this->assertEqualsWithDelta(10500.00, $start['deuda'], self::DELTA);
        $this->assertEqualsWithDelta(5934.78, $year1['deuda'], self::DELTA);
        $this->assertEqualsWithDelta(5000 + 7789.42, $year1['patrimonio'], self::DELTA);
        // Preoperativos por amortizar: S/ 1 880 − S/ 626.67
        $this->assertEqualsWithDelta(1253.33, $year1['preoperativos'], self::DELTA);
        $this->assertEqualsWithDelta(0.0, $year3['preoperativos'], self::DELTA);
        $this->assertEqualsWithDelta(4445.00, $year1['activos_fijos_netos'], self::DELTA);
        // El préstamo de 24 meses ya se pagó
        $this->assertEqualsWithDelta(0.0, $year3['deuda'], self::DELTA);
    }

    public function test_ratios_con_el_balance_y_el_estado_de_resultados(): void
    {
        $r = (new BusinessFinancialModel())->compute($this->frutaVivaIquitos());
        [$year1, $year2] = $r['ratios'];

        $this->assertEqualsWithDelta(12154.67 / 5934.78, $year1['liquidez_corriente'], 0.001);
        $this->assertEqualsWithDelta(5934.78 / 18724.21, $year1['endeudamiento'], 0.0001);
        $this->assertEqualsWithDelta(7789.42 / 98280, $year1['margen_neto'], 0.0001);
        $this->assertEqualsWithDelta(7789.42 / 12789.42, $year1['roe'], 0.0001);
        // Año 2: sin préstamo, pero con el saldo del impuesto por pagar en el pasivo corriente
        $this->assertEqualsWithDelta(212.44, $year2['liquidez_corriente'], 0.01);
        $this->assertEqualsWithDelta(0.0, $year2['endeudamiento'], 0.0001);
        // Año 3: no queda nada por pagar el año siguiente
        $this->assertNull($r['ratios'][2]['liquidez_corriente']);
    }

    public function test_escenarios_con_los_supuestos_del_estudiante_o_por_defecto(): void
    {
        $data = $this->frutaVivaIquitos();
        $r = (new BusinessFinancialModel())->compute($data);
        $s = $r['escenarios'];

        // El probable es el cálculo con los datos registrados
        $this->assertEqualsWithDelta($r['rentabilidad']['van'], $s['probable']['van'], 0.001);
        $this->assertTrue($s['pesimista']['por_defecto']);
        $this->assertEqualsWithDelta(16380 * 0.8, $s['pesimista']['unidades_anio1'], 0.001);
        $this->assertLessThan($s['probable']['van'], $s['pesimista']['van']);
        $this->assertGreaterThan($s['probable']['van'], $s['optimista']['van']);
        $this->assertContains('escenario_pesimista_negativo', array_column($r['alertas'], 'clave'));

        // Con los supuestos del estudiante: ventas −10 % en el pesimista (sin cambio de costos)
        $data['escenarios'] = ['pesimista' => ['ventas' => -0.10]];
        $s = (new BusinessFinancialModel())->compute($data)['escenarios'];
        $this->assertFalse($s['pesimista']['por_defecto']);
        $this->assertEqualsWithDelta(0.0, $s['pesimista']['costo_variable_pct'], 0.0001);
        $this->assertEqualsWithDelta(16380 * 0.9, $s['pesimista']['unidades_anio1'], 0.001);
    }

    public function test_alerta_si_el_financiamiento_no_cubre_la_inversion_fija(): void
    {
        $data = $this->frutaVivaIquitos();
        $data['aportes'][0]['valor'] = 1000;
        $data['prestamos'] = [];

        $alerts = array_column((new BusinessFinancialModel())->compute($data)['alertas'], 'clave');

        $this->assertContains('financiamiento_insuficiente', $alerts);
    }

    public function test_con_cok_la_tasa_es_el_costo_del_capital_propio(): void
    {
        $data = $this->frutaVivaIquitos();
        $data['parametros']['tipo_tasa'] = 'COK';

        $r = (new BusinessFinancialModel())->compute($data);

        $this->assertEqualsWithDelta(0.15, $r['rentabilidad']['tasa'], 0.0001);
        $this->assertNull($r['rentabilidad']['wacc']);
        $this->assertSame('financiero', $r['rentabilidad']['flujo_usado']);
    }

    public function test_la_perdida_del_anio_1_se_compensa_despues(): void
    {
        // Negocio afecto al IGV, con precio de S/ 5 y fuerte crecimiento: pierde el año 1 y gana después
        $data = $this->frutaViva();
        $data['productos'][0]['precio'] = 5;
        $data['parametros']['crecimiento_ventas'] = [0.60, 0.20];

        $r = (new BusinessFinancialModel())->compute($data);
        $years = $r['estado_resultados'];

        $this->assertLessThan(0, $years[0]['utilidad_antes_impuestos']);
        $this->assertGreaterThan(0, $years[1]['utilidad_antes_impuestos']);
        // La pérdida tributaria y la base del año 2 incluyen la depreciación que SUNAT no acepta
        $loss = -($years[0]['utilidad_antes_impuestos'] + $years[0]['ajuste_depreciacion']);
        $base2 = $years[1]['utilidad_antes_impuestos'] + $years[1]['ajuste_depreciacion'];
        $compensated = min($loss, $base2);
        $this->assertEqualsWithDelta($compensated, $years[1]['perdida_compensada'], self::DELTA);
        $this->assertEqualsWithDelta(
            \App\Services\Finance\FinancialFormulas::incomeTax('MYPE', $base2 - $compensated, 5350),
            $years[1]['impuesto_renta'],
            self::DELTA
        );
    }

    public function test_sin_igv_no_se_pide_si_el_precio_lo_incluye(): void
    {
        $data = $this->frutaVivaIquitos();
        unset($data['parametros']['precio_incluye_igv']);

        $r = (new BusinessFinancialModel())->compute($data);

        $this->assertTrue($r['completo']);
    }

    public function test_sin_tasa_se_propone_el_costo_del_capital_propio(): void
    {
        $data = $this->frutaVivaIquitos();
        unset($data['parametros']['costo_capital_propio'], $data['parametros']['tipo_tasa']);

        $r = (new BusinessFinancialModel())->compute($data);

        // Con préstamo al 30 %: el capital propio no se espera que rinda menos que la deuda, y se usa el WACC
        $this->assertTrue($r['completo']);
        $this->assertEqualsWithDelta(30.0, $r['supuestos']['por_defecto']['costo_capital_propio'], 0.0001);
        $this->assertSame('WACC', $r['supuestos']['por_defecto']['tipo_tasa']);
        $this->assertEqualsWithDelta(0.30, $r['rentabilidad']['wacc']['costo_capital_propio'], 0.0001);

        // Sin préstamo: 15 % con el COK
        $data['prestamos'] = [];
        $r = (new BusinessFinancialModel())->compute($data);
        $this->assertEqualsWithDelta(0.15, $r['rentabilidad']['tasa'], 0.0001);
        $this->assertSame('COK', $r['supuestos']['por_defecto']['tipo_tasa']);
    }

    public function test_sin_horizonte_se_evalua_a_cinco_anios(): void
    {
        $data = $this->frutaVivaIquitos();
        unset($data['parametros']['horizonte_anios']);
        $r = (new BusinessFinancialModel())->compute($data);

        $this->assertCount(5, $r['estado_resultados']);
        $this->assertSame(5, $r['supuestos']['por_defecto']['horizonte_anios']);
    }

    public function test_sin_ruc_no_hay_impuesto_ni_igv(): void
    {
        $data = $this->frutaViva();
        unset($data['parametros']['regimen_tributario'], $data['parametros']['ventas_afectas_igv'], $data['parametros']['precio_incluye_igv']);
        $r = (new BusinessFinancialModel())->compute($data);

        $this->assertTrue($r['completo']);
        $this->assertSame('SIN_RUC', $r['supuestos']['por_defecto']['regimen_tributario']);
        $this->assertSame(0.0, array_sum(array_column($r['estado_resultados'], 'impuesto_renta')));
        $this->assertSame(0.0, array_sum(array_column($r['estado_resultados'], 'pagos_a_cuenta')));
        $this->assertEqualsWithDelta(0.0, $r['inversion']['igv'], 0.0001);
        $this->assertEqualsWithDelta(6.00, $r['productos'][0]['precio_sin_igv'], 0.0001);
        $alert = array_values(array_filter($r['alertas'], fn ($a) => $a['clave'] === 'sin_ruc'))[0];
        $this->assertTrue($alert['solo_modal']);

        // Con régimen y sin decir si el precio incluye IGV: se supone que sí (precio al consumidor final)
        $data['parametros']['regimen_tributario'] = 'MYPE';
        $r = (new BusinessFinancialModel())->compute($data);
        $this->assertEqualsWithDelta(6 / 1.18, $r['productos'][0]['precio_sin_igv'], 0.0001);
        $this->assertArrayHasKey('precio_incluye_igv', $r['supuestos']['por_defecto']);
    }

    public function test_comision_sobre_la_venta(): void
    {
        $model = new BusinessFinancialModel();
        $base = $model->compute($this->frutaVivaIquitos());
        $data = $this->frutaVivaIquitos();
        // POS de 4 % en la mitad de las ventas: 4 % × 50 % × S/ 6 = S/ 0.12 por vaso
        $data['comisiones'] = [['concepto' => 'Comisión POS', 'tasa' => 0.04, 'participacion' => 0.5]];
        $r = $model->compute($data);

        $this->assertEqualsWithDelta(0.12, $r['productos'][0]['comision'], 0.0001);
        $this->assertEqualsWithDelta($base['productos'][0]['cvu'] + 0.12, $r['productos'][0]['cvu'], 0.0001);
        $this->assertEqualsWithDelta($base['estado_resultados'][0]['costo_variable'] + 0.12 * $r['estado_resultados'][0]['unidades'], $r['estado_resultados'][0]['costo_variable'], 0.001);
        $this->assertGreaterThan($base['punto_equilibrio']['unidades'], $r['punto_equilibrio']['unidades']);
    }

    public function test_aumento_del_precio_desde_el_anio_2(): void
    {
        $model = new BusinessFinancialModel();
        $base = $model->compute($this->frutaVivaIquitos());
        $data = $this->frutaVivaIquitos();
        $data['parametros']['aumento_precio'] = 0.05;
        $data['comisiones'] = [['concepto' => 'Comisión POS', 'tasa' => 0.04]];
        $r = $model->compute($data);

        $this->assertEqualsWithDelta($base['estado_resultados'][0]['ventas'], $r['estado_resultados'][0]['ventas'], 0.001);
        $this->assertEqualsWithDelta($base['estado_resultados'][1]['ventas'] * 1.05, $r['estado_resultados'][1]['ventas'], 0.001);
        $this->assertEqualsWithDelta($base['estado_resultados'][2]['ventas'] * 1.05 ** 2, $r['estado_resultados'][2]['ventas'], 0.001);
        // La comisión sigue al precio; los insumos, a la inflación
        $year2 = $r['estado_resultados'][1];
        $p = $r['productos'][0];
        $this->assertEqualsWithDelta($year2['unidades'] * ($p['cvu_insumos'] * 1.02 + $p['comision'] * 1.05), $year2['costo_variable'], 0.001);
    }

    public function test_un_activo_sin_costo_se_informa_como_faltante(): void
    {
        // La vida útil llegó de 5.5 con otro nombre y el costo de 7.2 en otra fila
        $data = $this->frutaVivaIquitos();
        $data['activos'][] = ['concepto' => 'Teléfono móvil', 'valor' => 0, 'vida_util' => 4];

        $r = (new BusinessFinancialModel())->compute($data);

        $this->assertFalse($r['completo']);
        $this->assertContains('activos.7.costo', $r['faltantes']);
    }

    public function test_fruta_viva_datos_base_y_punto_de_equilibrio(): void
    {
        $r = (new BusinessFinancialModel())->compute($this->frutaViva());

        $this->assertTrue($r['completo']);
        $this->assertEqualsWithDelta(5.0847, $r['productos'][0]['precio_sin_igv'], 0.0001);
        // Afecto al IGV: el costo variable (S/ 2.4801 con IGV) se registra sin él; el IGV es crédito fiscal
        $this->assertEqualsWithDelta(2.4801 / 1.18, $r['productos'][0]['cvu'], 0.0001);
        $this->assertEqualsWithDelta(2.4801 - 2.4801 / 1.18, $r['productos'][0]['cvu_igv'], 0.0001);
        // Costos fijos: sin IGV los que lo llevan (internet, publicidad, luz, agua, mantenimiento: S/ 320 → 271.19);
        // el alquiler y el contador no llevan IGV
        $this->assertEqualsWithDelta(800 + 100 + 320 / 1.18 + 2539.70, $r['costos_fijos_mensuales']['total'], self::DELTA);

        $this->assertTrue($r['punto_equilibrio']['existe']);
        $this->assertEqualsWithDelta(1352.41, $r['punto_equilibrio']['unidades'], self::DELTA);
        $this->assertSame(1353, $r['punto_equilibrio']['unidades_redondeadas']);
        // La meta (1 365 vasos al mes en promedio) alcanza el punto de equilibrio
        $this->assertEqualsWithDelta(1365, $r['punto_equilibrio']['meta_mensual_promedio'], self::DELTA);
        $this->assertTrue($r['punto_equilibrio']['cubre_costos']);
    }

    public function test_fruta_viva_inversion(): void
    {
        $r = (new BusinessFinancialModel())->compute($this->frutaViva());

        // Activos sin IGV (S/ 5 400 ÷ 1.18); su IGV es crédito fiscal
        $this->assertEqualsWithDelta(5400 / 1.18, $r['inversion']['activos_total'], self::DELTA);
        // Preoperativos: la licencia, los carnés de sanidad y la garantía no llevan IGV
        $this->assertEqualsWithDelta(250 + 60 + 800 + (600 + 500 + 470) / 1.18, $r['inversion']['preoperativos'], self::DELTA);
        $this->assertEqualsWithDelta((5400 + 600 + 500 + 470) * 0.18 / 1.18, $r['inversion']['igv'], self::DELTA);
        // Con los costos sin IGV, el financiamiento alcanza para el capital de trabajo de un mes
        $this->assertEqualsWithDelta(6989.70, $r['inversion']['capital_trabajo_requerido'], self::DELTA);
        $this->assertEqualsWithDelta(6989.70, $r['inversion']['capital_trabajo'], self::DELTA);
        $this->assertEqualsWithDelta(15069.70, $r['inversion']['total'], self::DELTA);
        $this->assertEqualsWithDelta(568.47, $r['financiamiento']['prestamos'][0]['cuota'], self::DELTA);
    }

    public function test_fruta_viva_estado_de_resultados(): void
    {
        $r = (new BusinessFinancialModel())->compute($this->frutaViva());
        $years = $r['estado_resultados'];

        $this->assertCount(3, $years);
        $this->assertEqualsWithDelta(83288.14, $years[0]['ventas'], self::DELTA);
        $this->assertEqualsWithDelta(40624.50 / 1.18, $years[0]['costo_variable'], self::DELTA);
        $this->assertEqualsWithDelta(44530.64, $years[0]['costos_fijos'], self::DELTA);
        $this->assertEqualsWithDelta(955.00 / 1.18, $years[0]['depreciacion'], self::DELTA);
        $this->assertEqualsWithDelta(2707.13, $years[0]['utilidad_operativa'], self::DELTA);
        $this->assertEqualsWithDelta(3054.26, $years[1]['utilidad_operativa'], self::DELTA);
        $this->assertEqualsWithDelta(3884.55, $years[2]['utilidad_operativa'], self::DELTA);
        $this->assertEqualsWithDelta(2256.41, $years[0]['intereses'], self::DELTA);

        // MYPE: 10 % de la base imponible
        foreach ($years as $year) {
            $this->assertEqualsWithDelta(0.10 * $year['base_imponible'], $year['impuesto_renta'], self::DELTA);
        }

        // Los 12 meses del año 1 suman lo mismo que el año 1
        $this->assertEqualsWithDelta($years[0]['ventas'], array_sum(array_column($r['estado_resultados_mensual'], 'ventas')), self::DELTA);
        $this->assertEqualsWithDelta($years[0]['utilidad_operativa'], array_sum(array_column($r['estado_resultados_mensual'], 'utilidad_operativa')), self::DELTA);
    }

    public function test_fruta_viva_flujo_y_rentabilidad(): void
    {
        $r = (new BusinessFinancialModel())->compute($this->frutaViva());

        // La inversión incluye el IGV de las compras (S/ 1 063.22)
        $this->assertEqualsWithDelta(-15069.70, $r['flujo_economico'][0], self::DELTA);
        // Año 1: el IGV de la inversión se recupera con el IGV de las ventas
        $this->assertEqualsWithDelta(1063.22, $r['estado_resultados'][0]['igv_recuperado'], self::DELTA);
        $this->assertEqualsWithDelta(4560.29, $r['flujo_economico'][1], self::DELTA);
        $this->assertEqualsWithDelta(4337.90, $r['flujo_economico'][2], self::DELTA);
        // Año 3: incluye la recuperación del capital de trabajo y el valor residual (sin IGV)
        $this->assertEqualsWithDelta(2535.00 / 1.18, $r['valor_residual'], self::DELTA);
        $this->assertEqualsWithDelta(14747.35, $r['flujo_economico'][3], self::DELTA);

        $this->assertSame('economico', $r['rentabilidad']['flujo_usado']);
        $this->assertEqualsWithDelta(-1135.25, $r['rentabilidad']['van'], self::DELTA);
        $this->assertEqualsWithDelta(20.95, $r['rentabilidad']['tir'] * 100, self::DELTA);
        $this->assertEqualsWithDelta(2.4185, $r['rentabilidad']['recuperacion_simple'], 0.001);
        $this->assertNull($r['rentabilidad']['recuperacion_descontada']);
    }

    public function test_con_cok_se_usa_el_flujo_financiero(): void
    {
        $data = $this->frutaViva();
        $data['parametros']['tipo_tasa'] = 'COK';

        $r = (new BusinessFinancialModel())->compute($data);

        $this->assertSame('financiero', $r['rentabilidad']['flujo_usado']);
        // El flujo financiero recibe el préstamo en el periodo 0: inversión (S/ 15 069.70) − préstamo (S/ 10 500)
        $this->assertEqualsWithDelta(-4569.70, $r['flujo_financiero'][0], self::DELTA);
    }

    public function test_sin_prestamo_el_flujo_financiero_es_igual_al_economico(): void
    {
        $data = $this->frutaViva();
        $data['prestamos'] = [];

        $r = (new BusinessFinancialModel())->compute($data);

        foreach ($r['flujo_economico'] as $t => $flow) {
            $this->assertEqualsWithDelta($flow, $r['flujo_financiero'][$t], self::DELTA);
        }
        $this->assertEqualsWithDelta(0.0, $r['estado_resultados'][0]['intereses'], self::DELTA);
    }

    public function test_horizonte_de_cinco_anios(): void
    {
        $data = $this->frutaViva();
        $data['parametros']['horizonte_anios'] = 5;

        $r = (new BusinessFinancialModel())->compute($data);

        $this->assertCount(5, $r['estado_resultados']);
        $this->assertCount(6, $r['flujo_economico']);
        // Desde el año 3 se repite el último crecimiento de la lista (5 %)
        // (en vasos enteros: no se vende una fracción de vaso)
        $this->assertEqualsWithDelta(round($r['estado_resultados'][2]['unidades'] * 1.05), $r['estado_resultados'][3]['unidades'], self::DELTA);
        // La licuadora (3 años) se repone al cierre del año 3 y el celular (4 años) al cierre del año 4,
        // al costo con la inflación (2 % al año)
        $this->assertSame([[3, 'Licuadora industrial'], [4, 'Celular']], array_map(fn ($x) => [$x['anio'], $x['concepto']], $r['inversion']['reposiciones']));
        $this->assertEqualsWithDelta(1200 * 1.02 ** 3, $r['inversion']['reposiciones'][0]['costo'], self::DELTA);
        $this->assertEqualsWithDelta(1200 * 1.02 ** 3, $r['estado_resultados'][2]['reposicion_activos'], self::DELTA);
        // Año 4: la licuadora nueva sigue depreciándose (sin IGV, en 3 años)
        $this->assertEqualsWithDelta((955.00 - 400.00 + 1200 * 1.02 ** 3 / 3) / 1.18, $r['estado_resultados'][3]['depreciacion'], self::DELTA);
        foreach ($r['balance'] as $b) {
            $this->assertEqualsWithDelta($b['activo_total'], $b['pasivo_patrimonio'], 0.001);
        }
    }

    public function test_un_producto_sin_ventas_se_informa_como_faltante(): void
    {
        $data = $this->frutaViva();
        $data['productos'][] = ['concepto' => 'Ensalada de frutas', 'precio' => 8, 'ventas' => array_fill(0, 12, 0), 'cvu' => 3];

        $r = (new BusinessFinancialModel())->compute($data);

        // El segundo producto no tiene ventas: se informa como faltante y no se calcula con datos incompletos
        $this->assertFalse($r['completo']);
        $this->assertContains('productos.1.ventas', $r['faltantes']);
    }

    public function test_precio_menor_al_costo_variable(): void
    {
        $data = $this->frutaViva();
        $data['productos'][0]['precio'] = 2.00;

        $r = (new BusinessFinancialModel())->compute($data);

        $this->assertTrue($r['completo']);
        $this->assertFalse($r['punto_equilibrio']['existe']);
        $this->assertNull($r['punto_equilibrio']['unidades_redondeadas']);
        $this->assertFalse($r['punto_equilibrio']['cubre_costos']);
    }

    public function test_un_producto_sin_costo_variable_se_informa_como_faltante(): void
    {
        $data = $this->frutaViva();
        unset($data['productos'][0]['costos_variables_mensuales'], $data['productos'][0]['unidades_referencia']);

        $r = (new BusinessFinancialModel())->compute($data);

        $this->assertFalse($r['completo']);
        $this->assertContains('productos.0.costo_variable', $r['faltantes']);
    }

    public function test_faltan_datos_obligatorios(): void
    {
        $data = $this->frutaViva();
        unset($data['productos'][0]['precio']);
        $data['activos'][0]['vida_util'] = null;

        $r = (new BusinessFinancialModel())->compute($data);

        $this->assertFalse($r['completo']);
        $this->assertContains('productos.0.precio', $r['faltantes']);
        $this->assertContains('activos.0.vida_util', $r['faltantes']);
    }

    // ===================== Impuesto: pagos a cuenta y saldo; caja coherente con el flujo =====================

    public function test_si_se_recupera_en_el_anio_1_se_cuenta_mes_a_mes(): void
    {
        $data = $this->frutaVivaIquitos();
        $data['productos'][0]['precio'] = 15;
        $r = (new BusinessFinancialModel())->compute($data);
        $rent = $r['rentabilidad'];

        $this->assertSame('mensual', $rent['recuperacion_simple_base']);
        $this->assertLessThan(1, $rent['recuperacion_simple']);
        // Mismo resultado que acumular el flujo de cada mes
        $months = FinancialFormulas::payback(array_column($r['flujo_mensual_anio1'], 'economico'));
        $this->assertEqualsWithDelta($months / 12, $rent['recuperacion_simple'], 0.0001);
        $this->assertGreaterThanOrEqual($rent['recuperacion_simple'], $rent['recuperacion_descontada']);

        // Iquitos con S/ 6 no se recupera en el año 1: se cuenta por años
        $this->assertSame('anual', (new BusinessFinancialModel())->compute($this->frutaVivaIquitos())['rentabilidad']['recuperacion_simple_base']);
    }

    public function test_depreciacion_tributaria_y_comparacion_de_regimenes(): void
    {
        $r = (new BusinessFinancialModel())->compute($this->frutaVivaIquitos());
        $y1 = $r['estado_resultados'][0];

        // SUNAT acepta como máximo 10 % al año en maquinaria y equipo: la contable (S/ 955) supera a la tributaria (S/ 540)
        $this->assertEqualsWithDelta(0.10, FinancialFormulas::taxDepreciationRate('Licuadora industrial'), 0.0001);
        $this->assertEqualsWithDelta(0.25, FinancialFormulas::taxDepreciationRate('Laptop'), 0.0001);
        $this->assertEqualsWithDelta(0.20, FinancialFormulas::taxDepreciationRate('Motocarro de reparto'), 0.0001);
        $this->assertEqualsWithDelta(0.10, FinancialFormulas::taxDepreciationRate('Motor eléctrico'), 0.0001);
        $this->assertEqualsWithDelta(540.00, $y1['depreciacion_tributaria'], self::DELTA);
        $this->assertEqualsWithDelta(415.00, $y1['ajuste_depreciacion'], self::DELTA);
        $this->assertEqualsWithDelta(0.10 * ($y1['utilidad_antes_impuestos'] + 415.00), $y1['impuesto_renta'], self::DELTA);

        // Comparación: con S/ 98 280 al año no califica al Nuevo RUS; el RER cobra el 1.5 % de los ingresos
        $regimes = $r['regimenes'];
        $this->assertFalse($regimes['NRUS']['califica']);
        $this->assertStringContainsString('96 000.00', $regimes['NRUS']['motivo']);
        $this->assertEqualsWithDelta(0.015 * 98280, $regimes['RER']['impuesto_anio1'], self::DELTA);
        $this->assertEqualsWithDelta($y1['impuesto_renta'], $regimes['MYPE']['impuesto_anio1'], self::DELTA);
        $this->assertTrue($regimes['MYPE']['elegido']);
    }

    public function test_en_el_rer_el_impuesto_sale_de_los_ingresos(): void
    {
        $data = $this->frutaVivaIquitos();
        $data['parametros']['regimen_tributario'] = 'RER';
        $r = (new BusinessFinancialModel())->compute($data);

        foreach ($r['estado_resultados'] as $y) {
            $this->assertEqualsWithDelta(0.015 * $y['ventas'], $y['impuesto_renta'], self::DELTA);
            // Se paga cada mes y es definitivo: no queda saldo
            $this->assertEqualsWithDelta(0.0, $y['impuesto_por_pagar'], self::DELTA);
        }
        // Los intereses no reducen el impuesto: sin escudo fiscal en el WACC
        $this->assertEqualsWithDelta(0.0, $r['rentabilidad']['wacc']['impuesto'], 0.0001);
        // El balance cuadra
        foreach ($r['balance'] as $b) {
            $this->assertEqualsWithDelta($b['activo_total'], $b['pasivo_patrimonio'], 0.01);
        }
    }

    public function test_pagos_a_cuenta_y_saldo_del_impuesto(): void
    {
        $r = (new BusinessFinancialModel())->compute($this->frutaVivaIquitos());
        [$y1, $y2, $y3] = $r['estado_resultados'];

        // Régimen MYPE con ingresos menores a 300 UIT: 1 % de los ingresos de cada mes
        $this->assertEqualsWithDelta(0.01, $y1['tasa_pagos_a_cuenta'], 0.00001);
        $this->assertEqualsWithDelta(982.80, $y1['pagos_a_cuenta'], self::DELTA);
        $this->assertEqualsWithDelta(0.01 * $r['estado_resultados_mensual'][0]['ventas'], $r['flujo_mensual_anio1'][1]['pago_a_cuenta'], self::DELTA);

        // Año 1: se pagó más que el impuesto (S/ 911.60): queda a favor en el balance
        $this->assertEqualsWithDelta(911.60, $y1['impuesto_renta'], self::DELTA);
        $this->assertEqualsWithDelta(71.20, $r['balance'][1]['impuesto_a_favor'], self::DELTA);
        // Año 2: el saldo se paga al año siguiente: queda por pagar
        $this->assertEqualsWithDelta(82.28, $r['balance'][2]['impuesto_por_pagar'], self::DELTA);
        // Último año: se liquida dentro del horizonte
        $this->assertEqualsWithDelta(0.0, $r['balance'][3]['impuesto_por_pagar'], self::DELTA);
        $this->assertEqualsWithDelta(0.0, $y3['impuesto_por_pagar'], self::DELTA);

        // En el horizonte se paga todo el impuesto, ni más ni menos
        $this->assertEqualsWithDelta(
            array_sum(array_column($r['estado_resultados'], 'impuesto_renta')),
            array_sum(array_column($r['estado_resultados'], 'impuesto_pagado')),
            0.001
        );
    }

    public function test_la_caja_del_balance_sigue_al_flujo_financiero(): void
    {
        foreach ([$this->frutaVivaIquitos(), $this->frutaViva()] as $data) {
            $r = (new BusinessFinancialModel())->compute($data);
            $years = count($r['estado_resultados']);

            // Año 0: la caja es el financiamiento menos la inversión fija (con el IGV de las compras)
            $inv = $r['inversion'];
            $this->assertEqualsWithDelta(
                $r['financiamiento']['aportes'] + $r['financiamiento']['prestamos_total'] - $inv['activos_total'] - $inv['preoperativos'] - $inv['garantias'] - $inv['igv'],
                $r['balance'][0]['caja'],
                0.001
            );

            // Cada año, lo que cambia la caja es el flujo financiero (el último, sin la recuperación del cierre)
            for ($y = 1; $y < $years; $y++) {
                $this->assertEqualsWithDelta($r['flujo_financiero'][$y], $r['balance'][$y]['caja'] - $r['balance'][$y - 1]['caja'], 0.001, "Año {$y}");
            }

            foreach ($r['balance'] as $b) {
                $this->assertEqualsWithDelta($b['activo_total'], $b['pasivo_patrimonio'], 0.001, "Balance año {$b['anio']}");
            }
        }
    }

    public function test_sin_igv_las_compras_se_registran_con_su_igv(): void
    {
        // Iquitos (exonerado): el IGV de las compras no se recupera y forma parte del costo
        $r = (new BusinessFinancialModel())->compute($this->frutaVivaIquitos());
        $this->assertEqualsWithDelta(0.0, $r['inversion']['igv'], 0.0001);
        $this->assertEqualsWithDelta(0.0, $r['productos'][0]['cvu_igv'], 0.0001);
        $this->assertEqualsWithDelta(5400.00, $r['inversion']['activos_total'], self::DELTA);

        // Nuevo RUS: la cuota ya incluye el IGV, así que las ventas no se tratan como afectas
        $data = $this->frutaViva();
        $data['parametros']['regimen_tributario'] = 'NRUS';
        $r = (new BusinessFinancialModel())->compute($data);
        $this->assertEqualsWithDelta(6.00, $r['productos'][0]['precio_sin_igv'], 0.0001);
        $this->assertEqualsWithDelta(0.0, $r['inversion']['igv'], 0.0001);
    }

    public function test_el_igv_de_cada_compra_se_puede_indicar(): void
    {
        $model = new BusinessFinancialModel();
        $base = $model->compute($this->frutaViva());

        // Sin indicación se deduce del concepto, y queda como supuesto
        $this->assertContains('Fruta fresca', $base['supuestos']['igv_compras']['incluido']);
        $this->assertContains('Licuadora industrial', $base['supuestos']['igv_compras']['incluido']);
        $this->assertContains('Alquiler', $base['supuestos']['igv_compras']['no']);
        $this->assertContains('Contador', $base['supuestos']['igv_compras']['no']);

        $data = $this->frutaViva();
        $data['costos_fijos'][0]['igv'] = 'incluido';                     // alquiler a una empresa
        $data['activos'][0]['igv'] = 'aparte';                            // licuadora S/ 1 200 + IGV
        $data['productos'][0]['costos_variables_mensuales'][0]['igv'] = 'no'; // fruta comprada sin IGV
        $r = $model->compute($data);

        // Alquiler: S/ 800 con IGV incluido da S/ 122.03 de crédito fiscal al mes
        $this->assertEqualsWithDelta(800 - 800 / 1.18, $r['estado_resultados_mensual'][0]['igv_compras'] - $base['estado_resultados_mensual'][0]['igv_compras'] + 3120 * 0.18 / 1.18, 0.0001);
        // Licuadora: costo S/ 1 200 y crédito S/ 216 (antes 1 016.95 y 183.05)
        $this->assertEqualsWithDelta($base['inversion']['activos_total'] + 1200 - 1200 / 1.18, $r['inversion']['activos_total'], 0.0001);
        $this->assertEqualsWithDelta($base['inversion']['igv'] + 216 - (1200 - 1200 / 1.18), $r['inversion']['igv'], 0.0001);
        // Fruta sin IGV: su monto completo es costo
        $this->assertEqualsWithDelta($base['productos'][0]['cvu'] + (3120 - 3120 / 1.18) / 1560, $r['productos'][0]['cvu'], 0.0001);
        // Lo indicado ya no se declara como supuesto
        $this->assertNotContains('Alquiler', $r['supuestos']['igv_compras']['no']);
        $this->assertNotContains('Licuadora industrial', $r['supuestos']['igv_compras']['incluido']);

        // Si las ventas no están afectas, el IGV aparte se suma al costo
        $data = $this->frutaVivaIquitos();
        $data['activos'][0]['igv'] = 'aparte';
        $this->assertEqualsWithDelta(5400.00 + 216, $model->compute($data)['inversion']['activos_total'], 0.0001);
    }

    public function test_el_supuesto_del_igv_se_redacta_como_el_estudiante(): void
    {
        $r = (new BusinessFinancialModel())->compute($this->frutaViva());
        $this->assertSame(
            'Los precios de compra de los insumos, equipos y servicios incluyen el IGV, que se recupera como crédito fiscal; el alquiler no está afecto al IGV porque el arrendador es una persona natural; el servicio de contabilidad se paga con recibo por honorarios, sin IGV; las licencias, tasas y trámites no llevan IGV.',
            FinancialFormulas::igvAssumption($r['supuestos']['igv_compras'], true)
        );
        $this->assertNull(FinancialFormulas::igvAssumption(['incluido' => [], 'no' => ['Sueldo']], true));
    }

    public function test_sin_planilla_se_paga_solo_lo_acordado(): void
    {
        $data = $this->frutaViva();
        unset($data['parametros']['regimen_laboral']);
        $r = (new BusinessFinancialModel())->compute($data);

        // 1 200 + 1 130 al mes, 12 pagos, sin EsSalud
        $this->assertEqualsWithDelta(27960.00, array_sum(array_column($r['planilla'], 'total')), 0.0001);
        $this->assertSame(0.0, array_sum(array_column($r['planilla'], 'essalud')));
        $alert = array_values(array_filter($r['alertas'], fn ($a) => $a['clave'] === 'sin_planilla'))[0];
        $this->assertTrue($alert['solo_modal']);
        $this->assertStringContainsString('S/ 2 516.40', $alert['mensaje']);

        // Con planilla, el aviso desaparece
        $formal = (new BusinessFinancialModel())->compute($this->frutaViva());
        $this->assertNotContains('sin_planilla', array_column($formal['alertas'], 'clave'));
    }

    public function test_merma_de_insumos(): void
    {
        $data = $this->frutaVivaIquitos();
        unset($data['productos'][0]['costos_variables_mensuales'], $data['productos'][0]['unidades_referencia']);
        $data['productos'][0]['insumos'] = [['concepto' => 'Fruta fresca', 'valor' => 4.00, 'cantidad' => 0.5]];
        $model = new BusinessFinancialModel();
        $this->assertEqualsWithDelta(2.00, $model->compute($data)['productos'][0]['cvu'], 0.0001);

        // Se pierde el 20 %: por cada vaso hay que comprar 2.00 ÷ 0.8 = 2.50 de fruta
        $data['parametros']['merma'] = 0.20;
        $this->assertEqualsWithDelta(2.50, $model->compute($data)['productos'][0]['cvu'], 0.0001);

        // Con un costo mensual (lo que ya se compra), la merma no se suma otra vez
        $base = $this->frutaVivaIquitos();
        $withWaste = $base;
        $withWaste['parametros']['merma'] = 0.20;
        $this->assertEqualsWithDelta($model->compute($base)['productos'][0]['cvu'], $model->compute($withWaste)['productos'][0]['cvu'], 0.0001);
    }

    public function test_ventas_al_credito(): void
    {
        $model = new BusinessFinancialModel();
        $base = $model->compute($this->frutaVivaIquitos());
        $data = $this->frutaVivaIquitos();
        // La mitad de las ventas se cobra a 30 días
        $data['parametros']['ventas_credito'] = 0.5;
        $data['parametros']['dias_cobro'] = 30;
        $r = $model->compute($data);

        // Al cierre del año 1 queda por cobrar la mitad de las ventas del mes 12
        $this->assertEqualsWithDelta(0.5 * $r['estado_resultados_mensual'][11]['ventas'], $r['estado_resultados'][0]['cuentas_por_cobrar'], 0.001);
        // La utilidad no cambia; la caja del año 1 recibe menos y lo recupera al final
        $this->assertEqualsWithDelta($base['estado_resultados'][0]['utilidad_neta'], $r['estado_resultados'][0]['utilidad_neta'], 0.001);
        $this->assertEqualsWithDelta($base['flujo_economico'][1] - $r['estado_resultados'][0]['cuentas_por_cobrar'], $r['flujo_economico'][1], 0.001);
        $this->assertEqualsWithDelta(array_sum($base['flujo_economico']), array_sum($r['flujo_economico']), 0.001);
        // En el mes 1 entra solo la mitad de lo vendido
        $this->assertEqualsWithDelta($base['flujo_mensual_anio1'][1]['economico'] - 0.5 * $r['estado_resultados_mensual'][0]['ventas'], $r['flujo_mensual_anio1'][1]['economico'], 0.001);
        // El balance sigue cuadrando, con las cuentas por cobrar como activo
        foreach ($r['balance'] as $year) {
            $this->assertEqualsWithDelta($year['activo_total'], $year['pasivo_patrimonio'], 0.001, "Año {$year['anio']}");
        }
        $this->assertEqualsWithDelta($r['estado_resultados'][0]['cuentas_por_cobrar'], $r['balance'][1]['cuentas_por_cobrar'], 0.001);
    }

    public function test_promociones_bajan_el_precio_efectivo(): void
    {
        $data = $this->frutaVivaIquitos();
        // 10 % de descuento a la mitad de las ventas y 1 vaso gratis cada 10 al 20 % de las ventas
        $data['promociones'] = [
            ['concepto' => 'Descuento estudiantes', 'descuento' => 0.10, 'participacion' => 0.5],
            ['concepto' => 'Tarjeta de cliente frecuente', 'descuento' => 1 / 11, 'participacion' => 0.2],
        ];
        $r = (new BusinessFinancialModel())->compute($data);

        $discount = 0.10 * 0.5 + 0.2 / 11;
        $this->assertEqualsWithDelta($discount, $r['supuestos']['descuento_promociones'], 0.0001);
        $this->assertEqualsWithDelta(6 * (1 - $discount), $r['productos'][0]['precio_sin_igv'], 0.0001);
        $this->assertEqualsWithDelta(6.00, $r['productos'][0]['precio_lista_sin_igv'], 0.0001);
        $base = (new BusinessFinancialModel())->compute($this->frutaVivaIquitos());
        $this->assertGreaterThan($base['punto_equilibrio']['unidades'], $r['punto_equilibrio']['unidades']);
    }

    public function test_regimenes_laborales_y_medio_tiempo(): void
    {
        // S/ 1 200 al mes, un trabajador
        $general = FinancialFormulas::annualPayroll(1200, 1, 'GENERAL');
        $this->assertEqualsWithDelta(2400, $general['gratificaciones'], 0.001);
        $this->assertEqualsWithDelta(216, $general['bonificacion'], 0.001);
        $this->assertEqualsWithDelta(1400, $general['cts'], 0.001);
        $this->assertEqualsWithDelta(14400 + 1296 + 2400 + 216 + 1400, $general['total'], 0.001);

        // Medio tiempo (menos de 4 horas al día): sin CTS
        $this->assertSame(0.0, FinancialFormulas::annualPayroll(600, 1, 'GENERAL', 3)['cts']);
        $this->assertSame(0.0, FinancialFormulas::annualPayroll(600, 1, 'PEQUENA', 3)['cts']);

        // Microempresa con SIS: S/ 15 al mes por trabajador en lugar del 9 %
        $this->assertEqualsWithDelta(2 * 15 * 12, FinancialFormulas::annualPayroll(1200, 2, 'MICRO_SIS')['essalud'], 0.001);

        // Pago por hora y por día
        $this->assertEqualsWithDelta(10 * 4 * 26, FinancialFormulas::monthlyPay(10, 'hora', 4, null), 0.001);
        $this->assertEqualsWithDelta(50 * 22, FinancialFormulas::monthlyPay(50, 'dia', null, 22), 0.001);
        $this->assertNull(FinancialFormulas::monthlyPay(10, 'hora', null, null));
    }

    public function test_avisa_si_el_sueldo_en_planilla_es_menor_al_minimo(): void
    {
        $data = $this->frutaVivaIquitos();
        // Microempresa en planilla: S/ 1 000 a tiempo completo no llega al mínimo; S/ 650 por 4 horas sí (mínimo S/ 615)
        $data['puestos'] = [
            ['concepto' => 'Cajero', 'sueldo' => 1000, 'cantidad' => 1],
            ['concepto' => 'Ayudante', 'sueldo' => 650, 'cantidad' => 1, 'horas_dia' => 4],
        ];
        $r = (new BusinessFinancialModel())->compute($data);
        $alert = array_values(array_filter($r['alertas'], fn ($a) => $a['clave'] === 'sueldo_bajo_minimo'))[0];
        $this->assertTrue($alert['solo_modal']);
        $this->assertStringContainsString('Cajero', $alert['mensaje']);
        $this->assertStringNotContainsString('Ayudante', $alert['mensaje']);

        // Sin planilla no se avisa
        $data['parametros']['regimen_laboral'] = 'SIN_PLANILLA';
        $this->assertNotContains('sueldo_bajo_minimo', array_column((new BusinessFinancialModel())->compute($data)['alertas'], 'clave'));
    }

    public function test_compras_al_credito(): void
    {
        $model = new BusinessFinancialModel();
        $base = $model->compute($this->frutaVivaIquitos());
        $data = $this->frutaVivaIquitos();
        $data['parametros']['compras_credito'] = 1.0;
        $data['parametros']['dias_pago'] = 15;
        $r = $model->compute($data);

        // Al cierre del año 1 se debe la mitad de las compras de insumos del mes 12
        $this->assertEqualsWithDelta(0.5 * $r['estado_resultados_mensual'][11]['costo_insumos'], $r['estado_resultados'][0]['cuentas_por_pagar'], 0.001);
        $this->assertEqualsWithDelta($base['flujo_economico'][1] + $r['estado_resultados'][0]['cuentas_por_pagar'], $r['flujo_economico'][1], 0.001);
        $this->assertEqualsWithDelta(array_sum($base['flujo_economico']), array_sum($r['flujo_economico']), 0.001);
        foreach ($r['balance'] as $year) {
            $this->assertEqualsWithDelta($year['activo_total'], $year['pasivo_patrimonio'], 0.001, "Año {$year['anio']}");
        }
    }

    public function test_inventario_inicial(): void
    {
        $model = new BusinessFinancialModel();
        $base = $model->compute($this->frutaVivaIquitos());
        $data = $this->frutaVivaIquitos();
        $data['inventarios'] = [['concepto' => 'Stock inicial de fruta', 'valor' => 500]];
        $r = $model->compute($data);

        $this->assertEqualsWithDelta(500, $r['inversion']['inventario'], 0.001);
        // Sin gasto: la utilidad no cambia; se invierte al inicio y se recupera al final
        $this->assertEqualsWithDelta($base['estado_resultados'][0]['utilidad_neta'], $r['estado_resultados'][0]['utilidad_neta'], 0.001);
        $this->assertEqualsWithDelta(500, $r['balance'][1]['inventario'], 0.001);
        foreach ($r['balance'] as $year) {
            $this->assertEqualsWithDelta($year['activo_total'], $year['pasivo_patrimonio'], 0.001, "Año {$year['anio']}");
        }
    }

    public function test_compra_de_un_activo_en_un_anio_futuro(): void
    {
        $model = new BusinessFinancialModel();
        $base = $model->compute($this->frutaVivaIquitos());
        $data = $this->frutaVivaIquitos();
        // Una segunda refrigeradora para el año 3 (se paga al cierre del año 2)
        $data['activos'][] = ['concepto' => 'Segunda refrigeradora', 'valor' => 1800, 'vida_util' => 8, 'anio_compra' => 3];
        $r = $model->compute($data);

        $this->assertEqualsWithDelta($base['inversion']['activos_total'], $r['inversion']['activos_total'], 0.001);
        $this->assertEqualsWithDelta($base['estado_resultados'][2]['depreciacion'] + 225, $r['estado_resultados'][2]['depreciacion'], 0.001);
        $this->assertEqualsWithDelta($base['estado_resultados'][1]['reposicion_activos'] + 1800, $r['estado_resultados'][1]['reposicion_activos'], 0.001);
        $purchase = array_values(array_filter($r['inversion']['reposiciones'], fn ($x) => $x['nueva']))[0];
        $this->assertSame(2, $purchase['anio']);
        foreach ($r['balance'] as $year) {
            $this->assertEqualsWithDelta($year['activo_total'], $year['pasivo_patrimonio'], 0.001, "Año {$year['anio']}");
        }
    }

    public function test_avisa_si_las_ventas_de_los_anios_siguientes_superan_la_capacidad(): void
    {
        $data = $this->frutaVivaIquitos();
        // 1 560 vasos en el mes de mayor venta; crecen 4 % y 5 %: el año 3 llega a unos 1 704
        $data['capacidad_mensual'] = 1650;
        $r = (new BusinessFinancialModel())->compute($data);

        $this->assertSame([3], array_column($r['capacidad']['anios_excedidos'], 'anio'));
        $this->assertContains('ventas_sobre_capacidad', array_column($r['alertas'], 'clave'));

        // Sin el dato de la capacidad, no se revisa
        $this->assertNull((new BusinessFinancialModel())->compute($this->frutaVivaIquitos())['capacidad']);
    }

    public function test_si_el_financiamiento_alcanza_el_capital_de_trabajo_es_el_requerido(): void
    {
        $data = $this->frutaVivaIquitos();
        $data['aportes'][0]['valor'] = 6000;

        $r = (new BusinessFinancialModel())->compute($data);

        $this->assertEqualsWithDelta(7628.70, $r['inversion']['capital_trabajo'], self::DELTA);
        $this->assertEqualsWithDelta(15708.70, $r['inversion']['total'], self::DELTA);
    }
    public function test_las_ventas_no_superan_la_capacidad_del_mes(): void
    {
        $model = new BusinessFinancialModel();
        $free = $model->compute($this->frutaViva());
        $capped = $model->compute([...$this->frutaViva(), 'capacidad_mensual' => 1600]);

        // Año 1 sin exceso; año 2: demanda 17 035 vasos, se atienden 9 × 1 600 + 3 × 811.2
        $this->assertEquals(16380, $capped['estado_resultados'][0]['unidades']);
        $this->assertEquals(17035, $capped['estado_resultados'][1]['unidades_demanda']);
        $this->assertEquals(16834, $capped['estado_resultados'][1]['unidades']);
        $this->assertEquals(201, $capped['estado_resultados'][1]['unidades_no_atendidas']);
        $this->assertLessThan($free['rentabilidad']['van'], $capped['rentabilidad']['van']);
        $this->assertContains('ventas_sobre_capacidad', array_column($capped['alertas'], 'clave'));
        $this->assertGreaterThan(0, $capped['escenarios']['optimista']['no_atendidas']);
    }

    public function test_el_tope_del_anio_1_se_aplica_mes_a_mes(): void
    {
        $r = (new BusinessFinancialModel())->compute([...$this->frutaViva(), 'capacidad_mensual' => 1500]);

        $this->assertEqualsWithDelta(1500, $r['estado_resultados_mensual'][0]['unidades'], 1e-6);
        $this->assertEqualsWithDelta(780, $r['estado_resultados_mensual'][11]['unidades'], 1e-6);
        $this->assertEqualsWithDelta(15840, $r['estado_resultados'][0]['unidades'], 1e-6);
        $this->assertEqualsWithDelta(540, $r['estado_resultados'][0]['unidades_no_atendidas'], 1e-6);
    }

    public function test_lo_almacenable_tiene_tope_anual(): void
    {
        $input = $this->frutaViva();
        $input['parametros']['ventas_almacenables'] = true;
        $model = new BusinessFinancialModel();

        // 12 × 1 600 = 19 200 al año: la demanda de los 3 años cabe
        $r = $model->compute([...$input, 'capacidad_mensual' => 1600]);
        $this->assertEquals(0, $r['capacidad']['no_atendidas_total']);
        $this->assertEqualsWithDelta($model->compute($input)['rentabilidad']['van'], $r['rentabilidad']['van'], 1e-6);
        $this->assertNotContains('ventas_sobre_capacidad', array_column($r['alertas'], 'clave'));
    }

    public function test_en_el_nuevo_rus_cada_mes_se_paga_la_cuota_fija(): void
    {
        $input = $this->frutaViva();
        $input['parametros']['regimen_tributario'] = 'NRUS';

        $r = (new BusinessFinancialModel())->compute($input);
        $months = array_values(array_filter($r['flujo_mensual_anio1'], fn ($m) => $m['mes'] >= 1));

        // La cuota no se reparte según las ventas: es la de la categoría de cada mes
        foreach ($months as $i => $m) {
            $sales = $r['estado_resultados_mensual'][$i]['ventas'];
            $this->assertEqualsWithDelta(\App\Services\Finance\FinancialFormulas::nrusFee($sales), $m['pago_a_cuenta'], 0.001);
        }
        // Y suman lo mismo que el impuesto del año
        $this->assertEqualsWithDelta($r['estado_resultados'][0]['impuesto_renta'], array_sum(array_column($months, 'pago_a_cuenta')), 0.01);
    }

    public function test_en_zona_exonerada_de_la_amazonia_se_propone_que_las_ventas_no_llevan_igv(): void
    {
        $input = $this->frutaViva();
        unset($input['parametros']['ventas_afectas_igv']);
        $input['parametros']['zona_exonerada_igv'] = true;

        $r = (new BusinessFinancialModel())->compute($input);

        $this->assertFalse($r['supuestos']['ventas_afectas_igv']);
        $this->assertTrue($r['supuestos']['zona_exonerada_igv']);
        // Queda como supuesto propuesto, que el estudiante puede cambiar
        $this->assertSame(0, $r['supuestos']['por_defecto']['ventas_afectas_igv']);
        $this->assertEqualsWithDelta(6.00, $r['productos'][0]['precio_sin_igv'], 0.0001);

        // Si dijo que sus ventas sí están afectas, manda lo que dijo
        $input['parametros']['ventas_afectas_igv'] = true;
        $this->assertTrue((new BusinessFinancialModel())->compute($input)['supuestos']['ventas_afectas_igv']);
    }

    public function test_punto_de_equilibrio_de_caja(): void
    {
        $pe = (new BusinessFinancialModel())->compute($this->frutaViva())['punto_equilibrio'];

        // Sin depreciación ni amortización (no son salida de dinero) y con la devolución del capital del préstamo (sí lo es)
        $this->assertGreaterThan(0, $pe['caja']['capital_prestamos']);
        $this->assertEqualsWithDelta(($pe['costos']['total'] - $pe['costos']['depreciacion'] - $pe['costos']['amortizacion_preoperativos'] + $pe['caja']['capital_prestamos']) / $pe['margen_ponderado'], $pe['caja']['unidades'], 1e-9);
        // Sin préstamo, el de caja queda por debajo del contable
        $input = $this->frutaViva();
        $input['prestamos'] = [];
        $peSinPrestamo = (new BusinessFinancialModel())->compute($input)['punto_equilibrio'];
        $this->assertSame(0.0, (float) $peSinPrestamo['caja']['capital_prestamos']);
        $this->assertLessThan($peSinPrestamo['unidades_redondeadas'], $peSinPrestamo['caja']['unidades_redondeadas'] - 0.5);
    }
    public function test_ampliacion_de_capacidad_y_contratacion_posterior(): void
    {
        $model = new BusinessFinancialModel();
        $base = $model->compute([...$this->frutaViva(), 'capacidad_mensual' => 1600]);
        $input = [...$this->frutaViva(), 'capacidad_mensual' => 1600, 'capacidad_ampliada' => [2 => 1800]];
        $input['puestos'][] = ['concepto' => 'Ayudante', 'sueldo' => 1130, 'cantidad' => 1, 'desde_anio' => 2];
        $r = $model->compute($input);

        // Con 1 800 al mes desde el año 2 se atiende toda la demanda
        $this->assertEquals(0, $r['capacidad']['no_atendidas_total']);
        $this->assertEquals(17035, $r['estado_resultados'][1]['unidades']);
        // El ayudante no está en el año 1 (ni en el punto de equilibrio); desde el año 2 se suma con la inflación
        $this->assertEqualsWithDelta($base['estado_resultados'][0]['costos_fijos'], $r['estado_resultados'][0]['costos_fijos'], 1e-6);
        $this->assertEqualsWithDelta($base['punto_equilibrio']['unidades'], $r['punto_equilibrio']['unidades'], 1e-9);
        $extra = FinancialFormulas::annualPayroll(1130, 1, 'MICRO', null)['total'] * 1.02;
        $this->assertEqualsWithDelta($base['estado_resultados'][1]['costos_fijos'] + $extra, $r['estado_resultados'][1]['costos_fijos'], 1e-6);
        $this->assertSame(2, $r['planilla_posterior'][0]['desde_anio']);
        $this->assertCount(2, $r['planilla']);
    }
    public function test_sensibilidad_del_van(): void
    {
        $model = new BusinessFinancialModel();
        $input = $this->frutaViva();
        $sens = $model->compute($input)['sensibilidad'];

        // Cada columna es el plan con una sola variable cambiada
        $this->assertEqualsWithDelta($model->compute([...$input, 'ajuste' => ['ventas' => 0.10]])['rentabilidad']['van'], $sens['variables']['ventas']['van'][2], 1e-6);
        $this->assertEqualsWithDelta($model->compute([...$input, 'ajuste' => ['costo_variable' => -0.20]])['rentabilidad']['van'], $sens['variables']['costo_variable']['van'][0], 1e-6);
        // El precio sube el VAN y los costos lo bajan
        $this->assertGreaterThan($sens['variables']['precio']['van'][2], $sens['variables']['precio']['van'][3]);
        $this->assertLessThan($sens['variables']['costos_fijos']['van'][2], $sens['variables']['costos_fijos']['van'][3]);

        // En el valor crítico el VAN es casi cero
        foreach ($sens['variables'] as $key => $v) {
            if ($v['critico'] === null) {
                continue;
            }
            $f = $v['critico'];
            $changed = match ($key) {
                'precio' => [...$input, 'productos' => array_map(fn ($x) => [...$x, 'precio' => $x['precio'] * (1 + $f)], $input['productos']), 'ajuste' => ['ventas' => 0.0]],
                'ventas' => [...$input, 'ajuste' => ['ventas' => $f]],
                'costo_variable' => [...$input, 'ajuste' => ['costo_variable' => $f]],
                'costos_fijos' => [...$input, 'costos_fijos' => array_map(fn ($x) => [...$x, 'valor' => $x['valor'] * (1 + $f)], $input['costos_fijos']),
                    'puestos' => array_map(fn ($x) => [...$x, 'sueldo' => $x['sueldo'] * (1 + $f)], $input['puestos']), 'ajuste' => ['ventas' => 0.0]],
            };
            $this->assertEqualsWithDelta(0, $model->compute($changed)['rentabilidad']['van'], 5, $key);
        }
    }
    public function test_valores_de_ley_del_plan(): void
    {
        $model = new BusinessFinancialModel();
        $base = $model->compute($this->frutaViva());
        $input = $this->frutaViva();
        $input['parametros']['ley'] = ['igv' => 16, 'essalud' => 10, 'rmv' => 1300];
        $r = $model->compute($input);

        // Precio sin IGV con el 16 %, EsSalud al 10 % y la remuneración mínima del plan
        $this->assertEqualsWithDelta(6 / 1.16, $r['productos'][0]['precio_lista_sin_igv'], 1e-9);
        $this->assertEqualsWithDelta(0.10 * 1200 * 12, $r['planilla'][0]['essalud'], 1e-6);
        $this->assertStringContainsString('S/ 1 300.00', collect($r['alertas'])->firstWhere('clave', 'sueldo_bajo_minimo')['mensaje'] ?? implode(' ', array_column($r['alertas'], 'mensaje')));
        $this->assertNotEqualsWithDelta($base['rentabilidad']['van'], $r['rentabilidad']['van'], 1);
        // Sin valores del plan, los vigentes
        $this->assertEqualsWithDelta(6 / 1.18, $base['productos'][0]['precio_lista_sin_igv'], 1e-9);
    }

    public function test_capital_de_trabajo_por_deficit_acumulado(): void
    {
        $input = $this->frutaViva();
        $input['parametros']['meses_capital_trabajo'] = 0;
        $input['parametros']['ventas_credito'] = 1;
        $input['parametros']['dias_cobro'] = 60;
        $r = (new BusinessFinancialModel())->compute($input);

        // Todo se cobra a los 2 meses: los meses 1 y 2 solo tienen costos; desde el mes 3 lo cobrado los cubre
        $m1 = $r['estado_resultados_mensual'][0];
        $methods = $r['inversion']['capital_trabajo_metodos'];
        $this->assertSame('deficit', $methods['usado']);
        $this->assertSame(2, $methods['mes_deficit']);
        $this->assertEqualsWithDelta(2 * ($m1['costo_variable'] + $m1['costos_fijos']), $methods['deficit'], 0.01);
        $this->assertEqualsWithDelta($methods['deficit'], $r['inversion']['capital_trabajo_requerido'], 0.01);

        // Con un mes de costos y cobro al contado, manda el método de meses (sin déficit)
        $base = (new BusinessFinancialModel())->compute($this->frutaViva());
        $this->assertSame('meses', $base['inversion']['capital_trabajo_metodos']['usado']);
    }

    public function test_cambia_de_regimen_cuando_las_ventas_superan_el_tope(): void
    {
        $input = $this->frutaViva();
        $input['productos'][0]['precio'] = 30;
        $input['parametros']['regimen_tributario'] = 'RER';
        $input['parametros']['crecimiento_ventas'] = [0.30, 0.05];
        $r = (new BusinessFinancialModel())->compute($input);

        $years = $r['estado_resultados'];
        $this->assertLessThanOrEqual(525000, $years[0]['ventas']);
        $this->assertGreaterThan(525000, $years[1]['ventas']);
        $this->assertSame([['anio' => 2, 'de' => 'RER', 'a' => 'MYPE']], $r['cambios_regimen']);
        $this->assertSame(['RER', 'MYPE', 'MYPE'], array_column($years, 'regimen'));
        // Año 1: 1.5 % de los ingresos; año 2: sobre la utilidad (MYPE)
        $this->assertEqualsWithDelta(0.015 * $years[0]['ventas'], $years[0]['impuesto_renta'], 0.01);
        $this->assertNotNull($years[1]['base_imponible']);
        $this->assertContains('cambio_regimen', array_column($r['alertas'], 'clave'));
        $this->assertNotContains('regimen_no_califica', array_column($r['alertas'], 'clave'));
    }

    public function test_seguro_vida_ley_en_la_planilla(): void
    {
        $input = $this->frutaViva();
        unset($input['parametros']['ley']);
        $r = (new BusinessFinancialModel())->compute($input);

        // 0.5 % referencial de los sueldos, para todo trabajador en planilla
        $position = $r['planilla'][0];
        $this->assertEqualsWithDelta(0.005 * $position['sueldos'], $position['vida_ley'], 1e-6);
        $this->assertEqualsWithDelta($position['sueldos'] + $position['essalud'] + $position['gratificaciones'] + $position['bonificacion'] + $position['cts'] + $position['vida_ley'], $position['total'], 1e-6);

        $informal = $input;
        $informal['parametros']['regimen_laboral'] = 'SIN_PLANILLA';
        $this->assertEquals(0.0, (new BusinessFinancialModel())->compute($informal)['planilla'][0]['vida_ley']);
    }

    public function test_costo_del_capital_propio_con_capm(): void
    {
        $input = $this->frutaViva();
        unset($input['parametros']['tasa_descuento'], $input['parametros']['costo_capital_propio']);
        $input['parametros']['tipo_tasa'] = 'WACC';
        $input['parametros']['capm'] = ['tasa_libre' => 0.045, 'beta' => 0.80, 'prima_mercado' => 0.05, 'riesgo_pais' => 0.015];
        $r = (new BusinessFinancialModel())->compute($input);

        $capm = $r['rentabilidad']['capm'];
        $equity = array_sum(array_column($input['aportes'], 'valor'));
        $debt = array_sum(array_column($input['prestamos'], 'monto'));
        // MYPE: escudo con el 10 %; beta apalancada = 0.80 × (1 + 0.90 × D/E)
        $beta = 0.80 * (1 + 0.90 * $debt / $equity);
        $this->assertEqualsWithDelta($beta, $capm['beta_apalancada'], 1e-9);
        $this->assertEqualsWithDelta(0.045 + $beta * 0.05 + 0.015, $capm['costo'], 1e-9);
        $this->assertEqualsWithDelta($capm['costo'], $r['rentabilidad']['wacc']['costo_capital_propio'], 1e-9);
        $this->assertArrayNotHasKey('costo_capital_propio', $r['supuestos']['por_defecto']);

        // Si el estudiante da el costo directamente, no se usa el CAPM
        $input['parametros']['costo_capital_propio'] = 0.20;
        $this->assertNull((new BusinessFinancialModel())->compute($input)['rentabilidad']['capm']);
    }

    public function test_prestamo_posterior(): void
    {
        $model = new BusinessFinancialModel();
        $base = $model->compute($this->frutaViva());
        $input = $this->frutaViva();
        $input['prestamos'][] = ['concepto' => 'Ampliación', 'monto' => 6000, 'tea' => 0.25, 'plazo_meses' => 12, 'anio' => 2];
        $r = $model->compute($input);

        // No cambia la inversión inicial ni el año 1; entra al cierre del año 1 y se paga en el año 2
        $this->assertEqualsWithDelta($base['financiamiento']['prestamos_total'], $r['financiamiento']['prestamos_total'], 1e-6);
        $this->assertEqualsWithDelta($base['estado_resultados'][0]['intereses'], $r['estado_resultados'][0]['intereses'], 1e-6);
        $later = $r['financiamiento']['prestamos'][1];
        $interest2 = array_sum(array_column($later['cronograma'], 'interes'));
        $this->assertEqualsWithDelta($base['estado_resultados'][1]['intereses'] + $interest2, $r['estado_resultados'][1]['intereses'], 1e-6);
        $this->assertEqualsWithDelta($base['estado_resultados'][1]['amortizacion'] + 6000, $r['estado_resultados'][1]['amortizacion'], 1e-6);
        $this->assertEqualsWithDelta($base['flujo_financiero'][0], $r['flujo_financiero'][0], 1e-6);
        $this->assertEqualsWithDelta($base['economico_flujo'] ?? $base['flujo_economico'], $r['flujo_economico'], 1e-6);
        // El balance cuadra con la deuda nueva al cierre del año 1
        foreach ($r['balance'] as $b) {
            $this->assertEqualsWithDelta($b['activo_total'], $b['pasivo_patrimonio'], 0.01);
        }
        $this->assertEqualsWithDelta($base['balance'][1]['deuda'] + 6000, $r['balance'][1]['deuda'], 0.01);
    }

    public function test_un_prestamo_que_llega_despues_no_es_deuda_corriente_antes(): void
    {
        $model = new BusinessFinancialModel();
        $base = $model->compute($this->frutaViva());
        $input = $this->frutaViva();
        $input['prestamos'][] = ['concepto' => 'Ampliación', 'monto' => 6000, 'tea' => 0.25, 'plazo_meses' => 12, 'anio' => 3];
        $r = $model->compute($input);

        // Al cierre del año 1 el préstamo del año 3 aún no se recibe: la parte corriente es la del préstamo inicial
        $this->assertEqualsWithDelta($base['balance'][1]['deuda_corriente'], $r['balance'][1]['deuda_corriente'], 0.01);
        foreach ($r['balance'] as $b) {
            $this->assertGreaterThanOrEqual(-0.01, $b['deuda_corriente']);
        }
    }

    public function test_credito_solo_de_un_producto(): void
    {
        $input = $this->frutaViva();
        // Segundo producto (para empresas), más barato y todo al crédito a 30 días; el jugo se vende al contado
        $input['productos'][] = [...$input['productos'][0], 'concepto' => 'Jugo para empresas', 'precio' => 4.00, 'ventas_credito' => 1.0];
        $input['parametros']['dias_cobro'] = 30;
        $r = (new BusinessFinancialModel())->compute($input);

        $company = $r['productos'][1];
        $december = $company['ventas'][11] * $company['precio_sin_igv'];
        // El cliente debe su compra de diciembre con IGV
        $this->assertEqualsWithDelta($december * 1.18, $r['estado_resultados'][0]['cuentas_por_cobrar'], 0.01);
        // Parte del ingreso al crédito: la de ese producto (menos que su parte de las unidades, que es la mitad)
        $this->assertEqualsWithDelta(4 / (6 + 4), $r['supuestos']['ventas_credito'], 0.001);
        $this->assertSame([['concepto' => 'Jugo para empresas', 'parte' => 1.0]], $r['supuestos']['productos_credito']);
        foreach ($r['balance'] as $b) {
            $this->assertEqualsWithDelta($b['activo_total'], $b['pasivo_patrimonio'], 0.01);
        }
    }

    public function test_capm_con_la_misma_base_que_el_wacc(): void
    {
        $input = $this->frutaViva();
        unset($input['parametros']['tasa_descuento'], $input['parametros']['costo_capital_propio']);
        $input['parametros']['tipo_tasa'] = 'WACC';
        $input['parametros']['capm'] = ['tasa_libre' => 0.045, 'beta' => 0.80, 'prima_mercado' => 0.05];
        // Un bien aportado por un socio y un préstamo posterior
        $input['activos'][] = ['concepto' => 'Moto', 'valor' => 3000, 'cantidad' => 1, 'vida_util' => 5, 'aporte' => true];
        $input['prestamos'][] = ['concepto' => 'Ampliación', 'monto' => 6000, 'tea' => 0.25, 'plazo_meses' => 12, 'anio' => 3];
        $r = (new BusinessFinancialModel())->compute($input);

        $capm = $r['rentabilidad']['capm'];
        $wacc = $r['rentabilidad']['wacc'];
        $this->assertEqualsWithDelta($wacc['deuda'], $capm['deuda'], 0.01);
        $this->assertEqualsWithDelta($wacc['aporte'], $capm['aporte'], 0.01);
    }

    public function test_aporte_en_bienes(): void
    {
        $model = new BusinessFinancialModel();
        $input = $this->frutaViva();
        $input['activos'][1]['aporte'] = true;
        $r = $model->compute($input);
        $base = $model->compute($this->frutaViva());

        // La refrigeradora (S/ 1 800) la entrega el titular: sin IGV, y suma al aporte propio
        $this->assertEqualsWithDelta(1800, $r['financiamiento']['aportes_bienes'], 1e-6);
        $this->assertEqualsWithDelta($base['financiamiento']['aportes'] + 1800, $r['financiamiento']['aportes'], 1e-6);
        $this->assertEqualsWithDelta(1800, $r['inversion']['activos'][1]['costo'], 1e-6);
        $this->assertEquals(0.0, $r['inversion']['activos'][1]['igv']);
        $this->assertEqualsWithDelta($base['inversion']['igv'] - $base['inversion']['activos'][1]['igv'], $r['inversion']['igv'], 1e-6);
        foreach ($r['balance'] as $b) {
            $this->assertEqualsWithDelta($b['activo_total'], $b['pasivo_patrimonio'], 0.01);
        }
    }

    public function test_detracciones_inmovilizan_caja(): void
    {
        $model = new BusinessFinancialModel();
        $base = $model->compute($this->frutaViva());
        $input = $this->frutaViva();
        $input['parametros']['detraccion_tasa'] = 0.12;
        $r = $model->compute($input);

        // La utilidad no cambia; el saldo no usado reduce la caja y se libera al final
        $this->assertEqualsWithDelta($base['estado_resultados'][0]['utilidad_neta'], $r['estado_resultados'][0]['utilidad_neta'], 1e-6);
        $held = $r['estado_resultados'][0]['saldo_detracciones'];
        $this->assertGreaterThan(0, $held);
        $this->assertEqualsWithDelta($base['flujo_economico'][1] - $held, $r['flujo_economico'][1], 0.01);
        $this->assertEqualsWithDelta(array_sum($base['flujo_economico']), array_sum($r['flujo_economico']), 0.01);
        $this->assertLessThan($base['rentabilidad']['van'], $r['rentabilidad']['van']);
        foreach ($r['balance'] as $b) {
            $this->assertEqualsWithDelta($b['activo_total'], $b['pasivo_patrimonio'], 0.01);
        }
        $this->assertEqualsWithDelta($held, $r['balance'][1]['detracciones'], 1e-6);
    }

    public function test_tipo_de_cambio_en_ventas_e_insumos(): void
    {
        $model = new BusinessFinancialModel();
        $base = $model->compute($this->frutaViva());
        $input = $this->frutaViva();
        $input['parametros']['compras_dolares'] = 0.5;
        $input['parametros']['variacion_tipo_cambio'] = 0.04;
        $r = $model->compute($input);

        // Año 1 igual; año 2: la mitad de los insumos sube 4 % en soles
        $this->assertEqualsWithDelta($base['estado_resultados'][0]['costo_insumos'], $r['estado_resultados'][0]['costo_insumos'], 1e-6);
        $this->assertEqualsWithDelta($base['estado_resultados'][1]['costo_insumos'] * 1.02, $r['estado_resultados'][1]['costo_insumos'], 1e-6);
        $this->assertEqualsWithDelta($base['estado_resultados'][1]['ventas'], $r['estado_resultados'][1]['ventas'], 1e-6);

        $input['parametros']['ventas_dolares'] = 1;
        $r = $model->compute($input);
        $this->assertEqualsWithDelta($base['estado_resultados'][2]['ventas'] * 1.04 ** 2, $r['estado_resultados'][2]['ventas'], 1e-6);
    }

    public function test_exportacion_sin_igv_y_con_devolucion(): void
    {
        $model = new BusinessFinancialModel();
        $base = $model->compute($this->frutaViva());
        $input = $this->frutaViva();
        $input['parametros']['ventas_exportacion'] = 1;
        $r = $model->compute($input);

        $this->assertEquals(0.0, $r['estado_resultados'][0]['igv_ventas']);
        $this->assertEqualsWithDelta($base['estado_resultados'][0]['ventas'], $r['estado_resultados'][0]['ventas'], 1e-6);
        // El IGV de las compras se devuelve: no queda saldo a favor acumulado más allá del tope
        $this->assertGreaterThan(0, $r['estado_resultados'][0]['igv_devuelto_exportacion']);
        foreach ($r['balance'] as $b) {
            $this->assertEqualsWithDelta($b['activo_total'], $b['pasivo_patrimonio'], 0.01);
        }
        // Año 1: lo recuperado neto es el IGV de la inversión; luego no queda saldo a favor
        $this->assertEqualsWithDelta($r['inversion']['igv'], $r['estado_resultados'][0]['igv_recuperado'], 0.01);
        $this->assertEqualsWithDelta(0.0, end($r['estado_resultados'])['igv_saldo_a_favor'], 0.01);
    }

    public function test_participacion_de_los_trabajadores(): void
    {
        $model = new BusinessFinancialModel();
        $input = $this->frutaViva();
        $input['productos'][0]['precio'] = 40;
        $input['puestos'][1]['cantidad'] = 20;
        $input['parametros']['participacion_trabajadores'] = 0.10;
        $r = $model->compute($input);
        $y = $r['estado_resultados'][2];

        // 10 % de la base antes del impuesto; el impuesto se calcula sobre lo que queda
        $this->assertGreaterThan(0, $y['participacion_trabajadores']);
        $this->assertEqualsWithDelta($y['utilidad_antes_impuestos'] - $y['participacion_trabajadores'] - $y['impuesto_renta'], $y['utilidad_neta'], 1e-6);
        $this->assertEqualsWithDelta(0.10 * ($y['base_imponible'] + $y['participacion_trabajadores']), $y['participacion_trabajadores'], 1e-6);
        foreach ($r['balance'] as $b) {
            $this->assertEqualsWithDelta($b['activo_total'], $b['pasivo_patrimonio'], 0.01);
        }

        // Con 20 trabajadores o menos no aplica; sin el dato, se propone el 5 %
        $this->assertEquals(0.0, $model->compute($this->frutaViva())['estado_resultados'][2]['participacion_trabajadores']);
        unset($input['parametros']['participacion_trabajadores']);
        $this->assertEquals(5, $model->compute($input)['supuestos']['por_defecto']['participacion_trabajadores']);
    }

    public function test_reserva_legal_y_dividendos(): void
    {
        $model = new BusinessFinancialModel();
        $base = $model->compute($this->frutaViva());
        $input = $this->frutaViva();
        $input['parametros']['tipo_empresa'] = 'SAC';
        $input['parametros']['reparto_utilidades'] = 0.5;
        $r = $model->compute($input);

        // El VAN no cambia (los dividendos son reparto, no flujo del proyecto); el balance sí, y cuadra
        $this->assertEqualsWithDelta($base['rentabilidad']['van'], $r['rentabilidad']['van'], 1e-6);
        $d = $r['dividendos'];
        $capital = $r['financiamiento']['aportes'];
        $this->assertEqualsWithDelta(min(0.10 * $r['estado_resultados'][0]['utilidad_neta'], 0.20 * $capital), $d[0]['reserva_legal'], 1e-6);
        $this->assertLessThanOrEqual(0.20 * $capital + 1e-6, end($r['balance'])['reserva_legal']);
        $this->assertEquals(0.0, $d[0]['dividendo_pagado']);
        $this->assertEqualsWithDelta($d[0]['dividendo_acordado'], $d[1]['dividendo_pagado'], 1e-6);
        $this->assertEqualsWithDelta(0.05 * $d[1]['dividendo_pagado'], $d[1]['retencion'], 1e-6);
        foreach ($r['balance'] as $b) {
            $this->assertEqualsWithDelta($b['activo_total'], $b['pasivo_patrimonio'], 0.01);
            $this->assertGreaterThanOrEqual(-0.01, $b['caja']);
        }

        // Persona natural: sin reserva ni dividendos
        $input['parametros']['tipo_empresa'] = 'PERSONA_NATURAL';
        $this->assertSame([], $model->compute($input)['dividendos']);
    }

    public function test_participacion_se_paga_al_anio_siguiente_y_segun_la_actividad(): void
    {
        $model = new BusinessFinancialModel();
        $input = $this->frutaViva();
        $input['productos'][0]['precio'] = 40;
        $input['puestos'][1]['cantidad'] = 20;
        $input['parametros']['actividad'] = 'INDUSTRIA';
        $r = $model->compute($input);
        [$y1, $y2, $y3] = $r['estado_resultados'];

        // Industria: 10 %, sin supuesto propuesto
        $this->assertEqualsWithDelta(0.10, $r['supuestos']['parametros']['participacion_trabajadores'], 1e-9);
        $this->assertArrayNotHasKey('participacion_trabajadores', $r['supuestos']['por_defecto']);
        // La del año 1 se paga en el año 2; la del último año, en el mismo año
        $this->assertEquals(0.0, $y1['participacion_pagada']);
        $this->assertEqualsWithDelta($y1['participacion_trabajadores'], $y2['participacion_pagada'], 1e-6);
        $this->assertEqualsWithDelta($y2['participacion_trabajadores'] + $y3['participacion_trabajadores'], $y3['participacion_pagada'], 1e-6);
        $this->assertEqualsWithDelta($y1['participacion_trabajadores'], $r['balance'][1]['participacion_por_pagar'], 1e-6);
        $this->assertEquals(0.0, $r['balance'][3]['participacion_por_pagar']);
        foreach ($r['balance'] as $b) {
            $this->assertEqualsWithDelta($b['activo_total'], $b['pasivo_patrimonio'], 0.01);
        }

        $input['parametros']['actividad'] = 'COMERCIO';
        $this->assertEqualsWithDelta(0.08, $model->compute($input)['supuestos']['parametros']['participacion_trabajadores'], 1e-9);
    }

    public function test_detraccion_sin_exportacion_y_con_essalud(): void
    {
        $model = new BusinessFinancialModel();
        $input = $this->frutaViva();
        $input['parametros']['detraccion_tasa'] = 0.12;
        $withEssalud = $model->compute($input);

        // EsSalud se paga con el fondo: queda menos retenido que si solo pagara IGV e impuesto a la renta
        $informal = $input;
        $informal['parametros']['regimen_laboral'] = 'MICRO_SIS';
        $this->assertLessThan(
            $model->compute($informal)['estado_resultados'][0]['saldo_detracciones'],
            $withEssalud['estado_resultados'][0]['saldo_detracciones']
        );

        // Todo exportado: no hay detracción
        $input['parametros']['ventas_exportacion'] = 1;
        $this->assertEquals(0.0, $model->compute($input)['estado_resultados'][0]['detracciones']);
    }
}
