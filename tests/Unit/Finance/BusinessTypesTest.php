<?php

namespace Tests\Unit\Finance;

use App\Models\FinancialData;
use App\Services\CalculationService;
use App\Services\Finance\FinancialAnnexService;
use App\Services\Finance\FinancialEngineService;
use App\Services\Finance\FinancialFormulas;
use App\Services\Finance\FinancialResultsService;
use App\Services\OpenAIService;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class BusinessTypesTest extends TestCase
{
    private int $nextId = 1;

    private function row(string $grupo, string $concepto, array $fields = []): FinancialData
    {
        $row = new FinancialData(['grupo' => $grupo, 'concepto' => $concepto, 'estado' => FinancialData::PROPUESTO, ...$fields]);
        $row->id = $this->nextId++;

        return $row;
    }

    private function product(Collection $rows, string $name, float $price, string $unit, array $monthlySales): FinancialData
    {
        $product = $this->row('producto', $name, ['valor' => $price, 'unidad' => $unit]);
        $rows->push($product);
        foreach (array_values($monthlySales) as $i => $units) {
            $rows->push($this->row('venta', 'Ventas', ['parent_id' => $product->id, 'periodo' => $i + 1, 'cantidad' => $units]));
        }

        return $product;
    }

    private function params(Collection $rows, array $params): void
    {
        foreach ($params as $key => $value) {
            $rows->push($this->row('parametro', $key, is_string($value) ? ['texto' => $value] : ['valor' => $value]));
        }
    }

    // ======================================================================
    // Los cuatro negocios
    // ======================================================================

    // Peluquería (Nuevo RUS): estilista por hora, ayudante a medio tiempo, microempresa con SIS
    private function peluqueria(): Collection
    {
        $rows = collect();
        $corte = $this->product($rows, 'Corte de cabello', 25, 'servicio', array_fill(0, 12, 180));
        $tinte = $this->product($rows, 'Tinte', 80, 'servicio', [30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 40, 50]);
        $rows->push($this->row('insumo', 'Shampoo y acondicionador', ['parent_id' => $corte->id, 'valor' => 0.03, 'cantidad' => 20]));
        $rows->push($this->row('insumo', 'Tinte en crema', ['parent_id' => $tinte->id, 'valor' => 18, 'cantidad' => 1]));
        $rows->push($this->row('insumo', 'Oxidante', ['parent_id' => $tinte->id, 'valor' => 0.05, 'cantidad' => 60]));

        foreach (['Alquiler del local' => 900, 'Luz y agua' => 180, 'Internet' => 60] as $concept => $value) {
            $rows->push($this->row('costo_fijo', $concept, ['valor' => $value, 'frecuencia' => 'mensual']));
        }
        $rows->push($this->row('puesto', 'Estilista', ['valor' => 12, 'frecuencia' => 'hora', 'horas_dia' => 6, 'dias_mes' => 24, 'cantidad' => 2]));
        $rows->push($this->row('puesto', 'Ayudante', ['valor' => 10, 'frecuencia' => 'hora', 'horas_dia' => 3, 'dias_mes' => 24]));

        foreach ([['Sillón de barbería', 1500, 2, 8], ['Secadora profesional', 450, 2, 4], ['Espejos y muebles', 2500, 1, 10]] as [$concept, $value, $qty, $life]) {
            $rows->push($this->row('activo', $concept, ['valor' => $value, 'cantidad' => $qty, 'vida_util_anios' => $life]));
        }
        $rows->push($this->row('preoperativo', 'Licencia municipal', ['valor' => 300]));
        $rows->push($this->row('garantia', 'Garantía del local', ['valor' => 1800]));
        $rows->push($this->row('aporte', 'Titular', ['valor' => 12000]));

        $this->params($rows, [
            'regimen_tributario' => 'NRUS', 'regimen_laboral' => 'MICRO_SIS', 'tipo_tasa' => 'COK', 'costo_capital_propio' => 18,
            'horizonte_anios' => 5, 'meses_capital_trabajo' => 2, 'crecimiento_ventas' => 5, 'inflacion_costos' => 2,
        ]);

        return $rows;
    }

    // Minimarket (MYPE, afecto al IGV): inventario inicial, proveedor a 30 días, POS con tarjeta
    private function minimarket(): Collection
    {
        $rows = collect();
        $ticket = $this->product($rows, 'Compra promedio por cliente', 18, 'ticket', [2400, 2400, 2500, 2500, 2600, 2600, 2800, 2600, 2500, 2600, 2800, 3200]);
        $rows->push($this->row('insumo', 'Mercadería (costo de compra)', ['parent_id' => $ticket->id, 'valor' => 13.5, 'cantidad' => 1]));

        foreach (['Alquiler' => 1500, 'Luz' => 350, 'Contador' => 250, 'Bolsas y útiles' => 120] as $concept => $value) {
            $rows->push($this->row('costo_fijo', $concept, ['valor' => $value, 'frecuencia' => 'mensual']));
        }
        $rows->push($this->row('puesto', 'Cajero', ['valor' => 1230, 'cantidad' => 2]));
        $rows->push($this->row('puesto', 'Reponedor', ['valor' => 1230]));

        foreach ([['Estantería metálica', 450, 8, 10], ['Congeladora', 2200, 1, 8], ['Computadora y POS', 2800, 1, 4]] as [$concept, $value, $qty, $life]) {
            $rows->push($this->row('activo', $concept, ['valor' => $value, 'cantidad' => $qty, 'vida_util_anios' => $life]));
        }
        $rows->push($this->row('preoperativo', 'Constitución de la empresa', ['valor' => 900]));
        $rows->push($this->row('inventario', 'Stock inicial de mercadería', ['valor' => 15000]));
        $rows->push($this->row('comision', 'Comisión POS', ['valor' => 3.5, 'cantidad' => 40]));
        $rows->push($this->row('aporte', 'Socios', ['valor' => 25000]));
        $rows->push($this->row('prestamo', 'Caja Arequipa', ['valor' => 15000, 'tasa' => 28, 'plazo_meses' => 36]));

        $this->params($rows, [
            'regimen_tributario' => 'MYPE', 'ventas_afectas_igv' => 1, 'precio_incluye_igv' => 1, 'regimen_laboral' => 'MICRO',
            'tipo_tasa' => 'WACC', 'costo_capital_propio' => 20, 'horizonte_anios' => 5, 'meses_capital_trabajo' => 1,
            'crecimiento_ventas' => 4, 'inflacion_costos' => 2.5, 'compras_credito' => 60, 'dias_pago' => 30,
        ]);

        return $rows;
    }

    // Panadería (RER, afecta al IGV): dos productos con receta, merma, segundo horno en el año 3, precio que sube
    private function panaderia(): Collection
    {
        $rows = collect();
        $pan = $this->product($rows, 'Pan francés', 0.30, 'unidad', array_fill(0, 12, 30000));
        $torta = $this->product($rows, 'Torta de chocolate', 45, 'torta', [60, 70, 60, 60, 90, 60, 60, 60, 60, 60, 70, 140]);
        $rows->push($this->row('insumo', 'Harina', ['parent_id' => $pan->id, 'valor' => 3.2, 'cantidad' => 0.04]));
        $rows->push($this->row('insumo', 'Levadura, sal y manteca', ['parent_id' => $pan->id, 'valor' => 0.02, 'cantidad' => 1]));
        $rows->push($this->row('insumo', 'Harina', ['parent_id' => $torta->id, 'valor' => 3.2, 'cantidad' => 0.8]));
        $rows->push($this->row('insumo', 'Chocolate, huevos y azúcar', ['parent_id' => $torta->id, 'valor' => 14, 'cantidad' => 1]));

        foreach (['Alquiler' => 1200, 'Gas' => 600, 'Luz' => 400] as $concept => $value) {
            $rows->push($this->row('costo_fijo', $concept, ['valor' => $value, 'frecuencia' => 'mensual']));
        }
        $rows->push($this->row('puesto', 'Maestro panadero', ['valor' => 1800]));
        $rows->push($this->row('puesto', 'Ayudante de panadería', ['valor' => 70, 'frecuencia' => 'dia', 'dias_mes' => 26]));
        $rows->push($this->row('puesto', 'Vendedora', ['valor' => 1300]));

        $rows->push($this->row('activo', 'Horno rotativo', ['valor' => 18000, 'vida_util_anios' => 10]));
        $rows->push($this->row('activo', 'Amasadora', ['valor' => 6500, 'vida_util_anios' => 10]));
        $rows->push($this->row('activo', 'Vitrina refrigerada', ['valor' => 3500, 'vida_util_anios' => 8]));
        $rows->push($this->row('activo', 'Segundo horno', ['valor' => 15000, 'vida_util_anios' => 10, 'periodo' => 3]));
        $rows->push($this->row('preoperativo', 'Licencias y defensa civil', ['valor' => 800]));
        $rows->push($this->row('aporte', 'Titular', ['valor' => 20000]));
        $rows->push($this->row('prestamo', 'Mibanco', ['valor' => 15000, 'tasa' => 32, 'plazo_meses' => 24, 'gracia_meses' => 2]));

        $this->params($rows, [
            'regimen_tributario' => 'RER', 'ventas_afectas_igv' => 1, 'precio_incluye_igv' => 1, 'regimen_laboral' => 'GENERAL',
            'tipo_tasa' => 'WACC', 'costo_capital_propio' => 22, 'horizonte_anios' => 5, 'meses_capital_trabajo' => 1,
            'crecimiento_ventas' => 3, 'inflacion_costos' => 2, 'aumento_precio' => 3, 'merma' => 8,
        ]);

        return $rows;
    }

    // Catering para empresas (Régimen General): ventas al crédito, descuento corporativo, préstamo familiar sin plazo
    // ni intereses y sin tasa de descuento indicada
    private function catering(): Collection
    {
        $rows = collect();
        $menu = $this->product($rows, 'Menú corporativo', 14, 'menú', [1800, 1800, 2000, 2000, 2200, 2200, 2200, 2200, 2400, 2400, 2400, 1500]);
        $rows->push($this->row('costo_variable', 'Insumos de cocina', ['parent_id' => $menu->id, 'valor' => 11000, 'cantidad' => 2000]));
        $rows->push($this->row('costo_variable', 'Envases descartables', ['parent_id' => $menu->id, 'valor' => 1200, 'cantidad' => 2000]));

        foreach (['Alquiler de cocina' => 1600, 'Gas y luz' => 700, 'Movilidad para reparto' => 800] as $concept => $value) {
            $rows->push($this->row('costo_fijo', $concept, ['valor' => $value, 'frecuencia' => 'mensual']));
        }
        $rows->push($this->row('costo_fijo', 'SOAT y revisión', ['valor' => 600, 'frecuencia' => 'anual']));
        $rows->push($this->row('puesto', 'Cocinero', ['valor' => 2000]));
        $rows->push($this->row('puesto', 'Ayudante de cocina', ['valor' => 1300, 'cantidad' => 2]));

        foreach ([['Cocina industrial', 4500, 10], ['Utensilios y ollas', 2500, 3], ['Conservadora', 3000, 8]] as [$concept, $value, $life]) {
            $rows->push($this->row('activo', $concept, ['valor' => $value, 'vida_util_anios' => $life]));
        }
        $rows->push($this->row('preoperativo', 'Registro sanitario y licencias', ['valor' => 1200]));
        $rows->push($this->row('promocion', 'Descuento por contrato anual', ['valor' => 5, 'cantidad' => 30]));
        $rows->push($this->row('aporte', 'Titular', ['valor' => 15000]));
        $rows->push($this->row('prestamo', 'Préstamo familiar', ['valor' => 8000, 'tasa' => 0]));

        $this->params($rows, [
            'regimen_tributario' => 'GENERAL', 'ventas_afectas_igv' => 1, 'precio_incluye_igv' => 0, 'regimen_laboral' => 'PEQUENA',
            'horizonte_anios' => 4, 'meses_capital_trabajo' => 2, 'crecimiento_ventas' => 6, 'inflacion_costos' => 2,
            'ventas_credito' => 70, 'dias_cobro' => 30,
        ]);

        return $rows;
    }

    // ======================================================================
    // Revisión común: cálculo completo, balance, meses vs año, caja y textos
    // ======================================================================

    private function check(Collection $rows): array
    {
        $engine = new FinancialEngineService();
        $out = $engine->compute($rows);
        $this->assertTrue($out['completo'], 'Faltan: ' . json_encode($out['faltantes'] ?? [], JSON_UNESCAPED_UNICODE));
        $r = $out['resultados'];

        // Balance: activo = pasivo + patrimonio cada año
        foreach ($r['balance'] as $year) {
            $this->assertEqualsWithDelta($year['activo_total'], $year['pasivo_patrimonio'], 0.01, "Balance del año {$year['anio']}");
        }

        // Los 12 meses suman el año 1 (la reposición o compra al cierre del año 1 solo está en el anual)
        $months = array_slice($r['flujo_mensual_anio1'], 1);
        $closing = $r['estado_resultados'][0]['reposicion_activos'];
        if (count($r['estado_resultados']) > 1) {
            $this->assertEqualsWithDelta($r['flujo_economico'][1] + $closing, array_sum(array_column($months, 'economico')), 0.01, 'Flujo económico: meses vs año');
            // La caja del balance al cierre del año 1 = caja inicial + flujo financiero de cada mes
            $this->assertEqualsWithDelta($r['balance'][0]['caja'] + array_sum(array_column($months, 'financiero')) - $closing, $r['balance'][1]['caja'], 0.01, 'Caja: meses vs balance');
        }
        $this->assertEqualsWithDelta(array_sum(array_column($r['estado_resultados_mensual'], 'ventas')), $r['estado_resultados'][0]['ventas'], 0.01, 'Ventas: meses vs año');

        // Estado de resultados por función: llega a la misma utilidad operativa
        foreach ([...$r['estado_resultados'], ...$r['estado_resultados_mensual']] as $y) {
            $this->assertEqualsWithDelta($y['utilidad_operativa'], $y['utilidad_bruta'] - $y['gastos_administrativos'] - $y['gastos_ventas'] - $y['depreciacion'] - $y['amortizacion_preoperativos'], 0.01, 'Utilidad bruta − gastos = utilidad operativa');
            $this->assertEqualsWithDelta($y['costo_variable'] + $y['costos_fijos'], $y['costo_ventas'] + $y['gastos_administrativos'] + $y['gastos_ventas'], 0.01, 'Por función = por comportamiento');
        }

        // Evaluación económica y financiera; B/C coherente con el VANE (ingresos − egresos = VANE; B/C > 1 si VANE > 0)
        $rent = $r['rentabilidad'];
        $this->assertEqualsWithDelta(FinancialFormulas::npv($rent['economico']['tasa'], $r['flujo_economico']), $rent['economico']['van'], 0.01);
        $this->assertEqualsWithDelta(FinancialFormulas::npv($rent['financiero']['tasa'], $r['flujo_financiero']), $rent['financiero']['van'], 0.01);
        $this->assertEqualsWithDelta($rent['economico']['van'], $rent['beneficio_costo']['ingresos'] - $rent['beneficio_costo']['egresos'], 0.01, 'B/C vs VANE');
        $this->assertSame($rent['economico']['van'] > 0, $rent['beneficio_costo']['valor'] > 1);
        if ($rent['flujo_usado'] === 'economico') {
            $this->assertEqualsWithDelta($rent['van'], $rent['economico']['van'], 0.01);
        }

        // Cifras válidas
        array_walk_recursive($r, fn ($value, $key) => is_float($value) && $this->assertTrue(is_finite($value), "Cifra no válida en {$key}"));

        // Textos de respaldo, tablas y anexo sin errores ni cifras vacías
        $results = new FinancialResultsService($engine, $this->createMock(OpenAIService::class), new CalculationService());
        foreach (['clasificacion_costos', 'punto_equilibrio', 'estado_resultados', 'flujo_caja', 'rentabilidad', 'balance_general', 'ratios', 'escenarios', 'viabilidad'] as $key) {
            $facts = $results->facts($key, $r, $rows);
            $this->assertDoesNotMatchRegularExpression('/\b(NAN|INF)\b/', $facts, $key);
            $results->table($key, $r, $rows);
        }
        [$input] = $engine->buildInput($rows);
        $annex = (new FinancialAnnexService($engine, $results))->build($r, $input, $rows);
        $this->assertNotEmpty($annex['partes']);

        return [$r, $results, $annex];
    }

    private function annexRows(array $annex): string
    {
        $text = '';
        array_walk_recursive($annex, function ($value) use (&$text) {
            if (is_string($value)) {
                $text .= $value . "\n";
            }
        });

        return $text;
    }

    // ======================================================================

    public function test_peluqueria_con_personal_por_horas(): void
    {
        $rows = $this->peluqueria();
        [$r, $results] = $this->check($rows);
        $staff = collect($r['planilla'])->keyBy('concepto');

        // Estilista: S/ 12 × 6 h × 24 días = S/ 1 728 al mes; ayudante: S/ 10 × 3 h × 24 = S/ 720, medio tiempo
        $this->assertEqualsWithDelta(1728, $staff['Estilista']['sueldo_mensual'], 0.001);
        $this->assertEqualsWithDelta(720, $staff['Ayudante']['sueldo_mensual'], 0.001);
        $this->assertTrue($staff['Ayudante']['medio_tiempo']);
        // SIS: S/ 15 al mes por cada uno de los 3 trabajadores
        $this->assertEqualsWithDelta(15 * 12 * 2, $staff['Estilista']['essalud'], 0.001);
        $this->assertEqualsWithDelta(15 * 12, $staff['Ayudante']['essalud'], 0.001);

        // Nuevo RUS: sin IGV y cuota mensual según lo que se vende en el mes
        $this->assertEqualsWithDelta(25, $r['productos'][0]['precio_sin_igv'], 0.001);
        $this->assertEqualsWithDelta(0, $r['inversion']['igv'], 0.001);
        $sales = array_column($r['estado_resultados_mensual'], 'ventas');
        $this->assertEqualsWithDelta(array_sum(array_map(fn ($s) => FinancialFormulas::nrusFee($s), $sales)), $r['estado_resultados'][0]['impuesto_renta'], 0.001);

        // Costo variable del corte: 20 ml × S/ 0.03
        $this->assertEqualsWithDelta(0.60, $r['productos'][0]['cvu'], 0.001);
        $this->assertStringContainsString('S/ 12.00 por hora × 6.0 horas al día × 24 días', $results->facts('clasificacion_costos', $r, $rows));
        $this->assertStringContainsString('medio tiempo', $results->facts('clasificacion_costos', $r, $rows));

        // Vende más de S/ 96 000 al año: el Nuevo RUS no le corresponde y se avisa solo en el modal
        $alert = collect($r['alertas'])->firstWhere('clave', 'regimen_no_califica');
        $this->assertNotNull($alert);
        $this->assertTrue($alert['solo_modal']);
        $this->assertStringContainsString('no califica para el Nuevo RUS', $alert['mensaje']);
    }

    public function test_minimarket_con_inventario_y_proveedor_a_credito(): void
    {
        $rows = $this->minimarket();
        [$r, $results, $annex] = $this->check($rows);
        $product = $r['productos'][0];

        // Inventario inicial: S/ 15 000 con IGV; se registra sin él y su IGV es crédito fiscal
        $this->assertEqualsWithDelta(15000 / 1.18, $r['inversion']['inventario'], 0.01);
        $this->assertEqualsWithDelta($r['inversion']['inventario'], $r['balance'][3]['inventario'], 0.01);

        // Mercadería S/ 13.50 con IGV → S/ 11.4407; POS 3.5 % sobre el 40 % de los tickets de S/ 18, sin su IGV
        $this->assertEqualsWithDelta(13.5 / 1.18, $product['cvu_insumos'], 0.0001);
        $this->assertEqualsWithDelta(0.035 * 0.4 * 18 / 1.18, $product['comision'], 0.0001);

        // Proveedor a 30 días por el 60 %: al cierre se debe el 60 % de las compras de diciembre
        $this->assertEqualsWithDelta(0.6 * $r['estado_resultados_mensual'][11]['costo_insumos'], $r['estado_resultados'][0]['cuentas_por_pagar'], 0.01);
        $this->assertEqualsWithDelta($r['estado_resultados'][0]['cuentas_por_pagar'], $r['balance'][1]['cuentas_por_pagar'], 0.01);

        // El cajero y el reponedor ganan el mínimo: sin aviso
        $this->assertNotContains('sueldo_bajo_minimo', array_column($r['alertas'], 'clave'));
        $this->assertStringContainsString('Stock inicial de mercadería', $this->annexRows($annex));
        $this->assertStringContainsString('cuentas por pagar a proveedores', $results->facts('balance_general', $r, $rows));
    }

    public function test_panaderia_con_varios_productos_merma_y_compra_futura(): void
    {
        $rows = $this->panaderia();
        [$r, $results] = $this->check($rows);
        [$pan, $torta] = $r['productos'];

        // Receta del pan: 0.04 kg × S/ 3.20 + S/ 0.02, sin IGV, más 8 % de merma
        $this->assertEqualsWithDelta((0.04 * 3.2 + 0.02) / 1.18 / 0.92, $pan['cvu_insumos'], 0.00001);
        $this->assertEqualsWithDelta((0.8 * 3.2 + 14) / 1.18 / 0.92, $torta['cvu_insumos'], 0.00001);

        // Precio +3 % al año: las ventas del año 2 = unidades × precio × 1.03
        $year2 = $r['estado_resultados'][1];
        $units2 = fn (array $p) => round($p['unidades_anio1'] * 1.03);
        $this->assertEqualsWithDelta(($units2($pan) * $pan['precio_sin_igv'] + $units2($torta) * $torta['precio_sin_igv']) * 1.03, $year2['ventas'], 0.01);

        // Segundo horno: se paga al cierre del año 2 y se deprecia desde el año 3 (S/ 15 000 sin IGV ÷ 10)
        $this->assertEqualsWithDelta(15000, $r['estado_resultados'][1]['reposicion_activos'], 0.01);
        $this->assertEqualsWithDelta($r['estado_resultados'][1]['depreciacion'] + 15000 / 1.18 / 10, $r['estado_resultados'][2]['depreciacion'], 0.01);

        // Régimen laboral general: dos gratificaciones y CTS completa; ayudante S/ 70 × 26 días
        $staff = collect($r['planilla'])->keyBy('concepto');
        $this->assertEqualsWithDelta(1820, $staff['Ayudante de panadería']['sueldo_mensual'], 0.001);
        $this->assertEqualsWithDelta(2 * 1800, $staff['Maestro panadero']['gratificaciones'], 0.001);
        $this->assertEqualsWithDelta(1800 * 7 / 6, $staff['Maestro panadero']['cts'], 0.001);

        // RER: 1.5 % de los ingresos
        $this->assertEqualsWithDelta(0.015 * $r['estado_resultados'][0]['ventas'], $r['estado_resultados'][0]['impuesto_renta'], 0.01);
        $this->assertStringContainsString('Compra al cierre del año 2: Segundo horno', $results->facts('flujo_caja', $r, $rows));
        $this->assertStringContainsString('Merma', $results->facts('clasificacion_costos', $r, $rows));
    }

    public function test_catering_con_ventas_al_credito_y_supuestos_propuestos(): void
    {
        $rows = $this->catering();
        [$r, $results] = $this->check($rows);
        $product = $r['productos'][0];

        // Precio sin IGV (S/ 14 no lo incluye) con 5 % de descuento al 30 % de las ventas
        $this->assertEqualsWithDelta(14 * (1 - 0.05 * 0.3), $product['precio_sin_igv'], 0.0001);
        // Costo variable: (11 000 + 1 200) ÷ 2 000 menús, sin IGV
        $this->assertEqualsWithDelta(12200 / 2000 / 1.18, $product['cvu'], 0.0001);

        // 70 % al crédito a 30 días: al cierre se cobra después el 70 % de diciembre
        // El cliente debe la venta con su IGV
        $december = $r['estado_resultados_mensual'][11];
        $this->assertEqualsWithDelta(0.7 * ($december['ventas'] + $december['igv_ventas']), $r['estado_resultados'][0]['cuentas_por_cobrar'], 0.01);

        // Préstamo familiar sin plazo ni intereses: 12 cuotas de S/ 666.67
        $this->assertSame(['Préstamo familiar'], $r['supuestos']['plazos_propuestos']);
        $this->assertEqualsWithDelta(8000 / 12, $r['financiamiento']['prestamos'][0]['cuota'], 0.01);

        // Sin tasa de descuento: COK propuesto de 15 % (el préstamo no cobra intereses) con el WACC
        $this->assertEqualsWithDelta(15, $r['supuestos']['por_defecto']['costo_capital_propio'], 0.001);
        $this->assertSame('WACC', $r['supuestos']['por_defecto']['tipo_tasa']);
        $this->assertStringContainsString('costo de oportunidad del capital propio de 15.00 %', $results->facts('rentabilidad', $r, $rows));

        // Pequeña empresa: media gratificación anual y media CTS; costo fijo anual llevado a mensual
        $staff = collect($r['planilla'])->keyBy('concepto');
        $this->assertEqualsWithDelta(2000, $staff['Cocinero']['gratificaciones'], 0.001);
        $this->assertEqualsWithDelta(1000, $staff['Cocinero']['cts'], 0.001);
        $this->assertStringContainsString('Ventas al crédito', $results->facts('flujo_caja', $r, $rows));
        $this->assertStringContainsString('Descuento por contrato anual', $results->facts('estado_resultados', $r, $rows));
    }
}
