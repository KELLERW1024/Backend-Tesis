<?php

namespace Tests\Unit\Finance;

use App\Models\FinancialData;
use App\Services\Finance\FinancialEngineService;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class FinancialEngineServiceTest extends TestCase
{
    private const DELTA = 0.01;

    private int $nextId = 1;

    private function row(string $grupo, string $concepto, array $fields = []): FinancialData
    {
        $row = new FinancialData(['grupo' => $grupo, 'concepto' => $concepto, 'estado' => FinancialData::PROPUESTO, ...$fields]);
        $row->id = $this->nextId++;

        return $row;
    }

    private function frutaViva(): Collection
    {
        $rows = collect();
        $vaso = $this->row('producto', 'Vaso de jugo natural 500 ml', ['valor' => 6.00, 'unidad' => 'vaso']);
        $rows->push($vaso);

        foreach (range(1, 12) as $month) {
            $rows->push($this->row('venta', 'Ventas', ['parent_id' => $vaso->id, 'periodo' => $month, 'cantidad' => $month <= 9 ? 1560 : 780]));
        }

        foreach (['Fruta fresca' => 3120, 'Vasos y sorbetes' => 624, 'Azúcar' => 125] as $concept => $value) {
            $rows->push($this->row('costo_variable', $concept, ['parent_id' => $vaso->id, 'valor' => $value, 'cantidad' => 1560]));
        }

        foreach (['Alquiler' => 800, 'Contador' => 100, 'Internet y teléfono' => 40, 'Publicidad en Instagram' => 100, 'Electricidad' => 120, 'Agua' => 40, 'Mantenimiento' => 20] as $concept => $value) {
            $rows->push($this->row('costo_fijo', $concept, ['valor' => $value, 'frecuencia' => 'mensual']));
        }

        $rows->push($this->row('puesto', 'Titular', ['valor' => 1200, 'cantidad' => 1]));
        $rows->push($this->row('puesto', 'Atención y caja', ['valor' => 1130, 'cantidad' => 1]));

        foreach ([['Licuadora industrial', 1200, 3], ['Refrigeradora', 1800, 8], ['Mesa de acero', 600, 10], ['Mostrador', 800, 10], ['Bancos', 100, 10], ['Letrero', 300, 10], ['Celular', 600, 4]] as [$concept, $value, $life]) {
            $rows->push($this->row('activo', $concept, ['valor' => $value, 'cantidad' => 1, 'vida_util_anios' => $life]));
        }

        foreach (['Constitución EIRL' => 600, 'Licencia de funcionamiento' => 250, 'Carnés de sanidad' => 60, 'Garantía del local' => 800, 'Acondicionamiento menor' => 500, 'Marketing de lanzamiento' => 470] as $concept => $value) {
            $rows->push($this->row('preoperativo', $concept, ['valor' => $value]));
        }

        $rows->push($this->row('aporte', 'Titular', ['valor' => 5000]));
        $rows->push($this->row('prestamo', 'Caja Maynas', ['valor' => 10500, 'tasa' => 30, 'plazo_meses' => 24, 'gracia_meses' => 0]));

        $rows->push($this->row('parametro', 'ventas_afectas_igv', ['valor' => 1]));
        $rows->push($this->row('parametro', 'precio_incluye_igv', ['valor' => 1]));
        $rows->push($this->row('parametro', 'regimen_tributario', ['texto' => 'MYPE']));
        $rows->push($this->row('parametro', 'regimen_laboral', ['texto' => 'MICRO']));
        // Cifras de referencia verificadas sin el Seguro Vida Ley (se prueba aparte)
        $rows->push($this->row('parametro', 'vida_ley', ['valor' => 0]));
        $rows->push($this->row('parametro', 'tipo_tasa', ['texto' => 'WACC']));
        $rows->push($this->row('parametro', 'tasa_descuento', ['valor' => 25.16]));
        $rows->push($this->row('parametro', 'horizonte_anios', ['valor' => 3]));
        $rows->push($this->row('parametro', 'meses_capital_trabajo', ['valor' => 1]));
        $rows->push($this->row('parametro', 'crecimiento_ventas', ['valor' => 4, 'periodo' => 2]));
        $rows->push($this->row('parametro', 'crecimiento_ventas', ['valor' => 5, 'periodo' => 3]));
        $rows->push($this->row('parametro', 'inflacion_costos', ['valor' => 2]));

        return $rows;
    }

    public function test_las_filas_dan_los_mismos_resultados_que_el_modelo(): void
    {
        $r = (new FinancialEngineService())->compute($this->frutaViva());

        $this->assertTrue($r['completo']);
        $this->assertSame([], $r['faltantes']);
        $results = $r['resultados'];
        // Afecto al IGV: el costo variable se registra sin IGV
        $this->assertEqualsWithDelta(2.4801 / 1.18, $results['productos'][0]['cvu'], 0.0001);
        $this->assertEqualsWithDelta(1352.41, $results['punto_equilibrio']['unidades'], self::DELTA);
        $this->assertEqualsWithDelta(15069.70, $results['inversion']['total'], self::DELTA);
        $this->assertEqualsWithDelta(-1135.25, $results['rentabilidad']['van'], self::DELTA);
        $this->assertEqualsWithDelta(20.95, $results['rentabilidad']['tir'] * 100, self::DELTA);
    }

    public function test_iquitos_desde_las_filas(): void
    {
        // Exonerado del IGV, garantía aparte y tasa calculada con el costo del capital propio (porcentajes en la tabla)
        $rows = $this->frutaViva()
            ->reject(fn ($row) => ($row->grupo === 'parametro' && in_array($row->concepto, ['ventas_afectas_igv', 'tasa_descuento'], true))
                || ($row->grupo === 'preoperativo' && $row->concepto === 'Garantía del local'))
            ->values();
        $rows->push($this->row('parametro', 'ventas_afectas_igv', ['valor' => 0]));
        $rows->push($this->row('parametro', 'costo_capital_propio', ['valor' => 15]));
        $rows->push($this->row('garantia', 'Garantía del local', ['valor' => 800]));

        $r = (new FinancialEngineService())->compute($rows);

        $this->assertTrue($r['completo']);
        $this->assertEqualsWithDelta(800.00, $r['resultados']['inversion']['garantias'], self::DELTA);
        $this->assertEqualsWithDelta(23.129, $r['resultados']['rentabilidad']['tasa'] * 100, 0.001);
        $this->assertEqualsWithDelta(14340.75, $r['resultados']['rentabilidad']['van'], self::DELTA);
        $this->assertNotEmpty($r['resultados']['alertas']);
    }

    public function test_vista_previa_sin_guardar(): void
    {
        $rows = $this->frutaViva();
        $price = $rows->firstWhere('grupo', 'producto');

        // Con precio de S/ 8 el punto de equilibrio baja; las filas originales no cambian
        $r = (new FinancialEngineService())->compute($rows, [$price->id => ['valor' => 8.00]]);

        $this->assertEqualsWithDelta($r['resultados']['punto_equilibrio']['costos']['total'] / (8 / 1.18 - $r['resultados']['productos'][0]['cvu']), $r['resultados']['punto_equilibrio']['unidades'], 0.1);
        $this->assertEqualsWithDelta(6.00, $price->valor, 0.0001);
    }

    public function test_insumos_completos_tienen_prioridad_sobre_el_costo_mensual(): void
    {
        $rows = $this->frutaViva();
        $vaso = $rows->firstWhere('grupo', 'producto');
        $rows->push($this->row('insumo', 'Fruta (porción)', ['parent_id' => $vaso->id, 'valor' => 2.00, 'cantidad' => 1]));
        $rows->push($this->row('insumo', 'Vaso', ['parent_id' => $vaso->id, 'valor' => 0.50, 'cantidad' => 1]));
        // Un insumo sin precio (aún no se respondió 7.5) no se usa
        $rows->push($this->row('insumo', 'Azúcar', ['parent_id' => $vaso->id, 'cantidad' => 0.02]));

        $r = (new FinancialEngineService())->compute($rows);

        // S/ 2.50 con IGV: sin él, porque las ventas están afectas
        $this->assertEqualsWithDelta(2.50 / 1.18, $r['resultados']['productos'][0]['cvu'], 0.0001);
    }

    public function test_credito_de_un_producto_desde_las_filas(): void
    {
        $rows = $this->frutaViva();
        $empresas = $this->row('producto', 'Jugo para empresas', ['valor' => 4.00, 'unidad' => 'vaso']);
        $rows->push($empresas);
        foreach (range(1, 12) as $month) {
            $rows->push($this->row('venta', 'Ventas', ['parent_id' => $empresas->id, 'periodo' => $month, 'cantidad' => 500]));
        }
        $rows->push($this->row('insumo', 'Fruta (porción)', ['parent_id' => $empresas->id, 'valor' => 1.50, 'cantidad' => 1]));
        // El texto se guarda en mayúsculas y con guiones bajos
        $rows->push($this->row('parametro', 'ventas_credito', ['valor' => 100, 'texto' => 'JUGO_PARA_EMPRESAS']));
        $rows->push($this->row('parametro', 'dias_cobro', ['valor' => 30]));

        $r = (new FinancialEngineService())->compute($rows)['resultados'];

        $this->assertSame([['concepto' => 'Jugo para empresas', 'parte' => 1.0]], $r['supuestos']['productos_credito']);
        $company = $r['productos'][1];
        $this->assertEqualsWithDelta(500 * $company['precio_sin_igv'] * 1.18, $r['estado_resultados'][0]['cuentas_por_cobrar'], 0.01);
    }

    public function test_sin_tasa_de_crecimiento_las_ventas_siguen_la_demanda_proyectada(): void
    {
        // "Las ventas crecerán según la proyección de demanda": sin porcentaje, no se quedan planas
        $rows = $this->frutaViva()->reject(fn ($row) => $row->concepto === 'crecimiento_ventas')->values();
        foreach (['mercado_potencial' => 10000, 'pct_disponible' => 50, 'pct_efectivo' => 50, 'pct_objetivo' => 10, 'crecimiento_demanda' => 2, 'consumo_por_cliente' => 4] as $key => $value) {
            $rows->push($this->row('parametro', $key, ['valor' => $value]));
        }
        foreach ([1 => 10, 2 => 11, 3 => 12] as $year => $share) {
            $rows->push($this->row('parametro', 'participacion', ['valor' => $share, 'periodo' => $year]));
        }

        $engine = new FinancialEngineService();
        [$input] = $engine->buildInput($rows);
        $demand = array_column((new \App\Services\Finance\MarketResultsService())->compute($rows)['demanda']['anios'], 'unidades');

        $this->assertTrue($input['parametros']['crecimiento_segun_demanda']);
        $this->assertEqualsWithDelta($demand[1] / $demand[0] - 1, $input['parametros']['crecimiento_ventas'][0], 1e-9);
        $this->assertEqualsWithDelta($demand[2] / $demand[1] - 1, $input['parametros']['crecimiento_ventas'][1], 1e-9);

        // Con una tasa dada por el estudiante, manda la suya
        $rows->push($this->row('parametro', 'crecimiento_ventas', ['valor' => 4]));
        [$input] = $engine->buildInput($rows);
        $this->assertEqualsWithDelta(0.04, $input['parametros']['crecimiento_ventas'], 1e-9);
        $this->assertArrayNotHasKey('crecimiento_segun_demanda', $input['parametros']);
    }

    public function test_puesto_pagado_por_hora(): void
    {
        $rows = $this->frutaViva();
        $rows->push($this->row('puesto', 'Ayudante de fin de semana', ['valor' => 10, 'frecuencia' => 'hora', 'horas_dia' => 4, 'dias_mes' => 8]));

        $r = (new FinancialEngineService())->compute($rows);
        $position = collect($r['resultados']['planilla'])->firstWhere('concepto', 'Ayudante de fin de semana');
        // S/ 10 × 4 horas × 8 días = S/ 320 al mes
        $this->assertEqualsWithDelta(320, $position['sueldo_mensual'], 0.001);
        $this->assertSame(0.0, $position['cts']);

        // Sin las horas no se puede calcular: se piden
        $rows->last()->horas_dia = null;
        $r = (new FinancialEngineService())->compute($rows);
        $this->assertTrue(collect($r['faltantes'])->contains(fn ($m) => $m['campo'] === 'horas_dia'));
    }

    public function test_prestamo_sin_plazo_se_propone(): void
    {
        $rows = $this->frutaViva();
        $rows->firstWhere('grupo', 'prestamo')->plazo_meses = null;

        $r = (new FinancialEngineService())->compute($rows);

        $this->assertTrue($r['completo']);
        $this->assertSame(['Caja Maynas'], $r['resultados']['supuestos']['plazos_propuestos']);
        $this->assertSame(12, $r['resultados']['financiamiento']['prestamos'][0]['plazo_meses']);
    }

    public function test_faltantes_senalan_la_fila(): void
    {
        $rows = $this->frutaViva();
        $licuadora = $rows->firstWhere('concepto', 'Licuadora industrial');
        $licuadora->valor = null;

        $r = (new FinancialEngineService())->compute($rows);

        $this->assertFalse($r['completo']);
        $this->assertNull($r['resultados']);
        $messages = collect($r['faltantes']);
        $this->assertTrue($messages->contains(fn ($m) => $m['clave'] === 'activos.0.costo' && $m['fila'] === $licuadora->id));
    }

    public function test_activo_sin_vida_util_toma_la_de_sunat_como_supuesto(): void
    {
        $rows = $this->frutaViva();
        $rows->firstWhere('concepto', 'Licuadora industrial')->vida_util_anios = null;
        $rows->push($this->row('activo', 'Laptop para pedidos', ['valor' => 2500]));
        $rows->push($this->row('activo', 'Camioneta de reparto', ['valor' => 35000]));

        $r = (new FinancialEngineService())->compute($rows);

        $this->assertTrue($r['completo']);
        $vidas = collect($r['resultados']['supuestos']['vidas_propuestas'])->pluck('anios', 'concepto');
        $this->assertEquals(10, $vidas['Licuadora industrial']);
        $this->assertEquals(4, $vidas['Laptop para pedidos']);
        $this->assertEquals(5, $vidas['Camioneta de reparto']);
    }

    public function test_las_ventas_totales_se_reparten_entre_productos(): void
    {
        $rows = $this->frutaViva();
        $vaso = $rows->firstWhere('grupo', 'producto');
        // Las ventas pasan a ser del negocio (sin producto) y se agrega un segundo producto con el 40 %
        $rows->where('grupo', 'venta')->each(fn ($row) => $row->parent_id = null);
        $empresa = $this->row('producto', 'Jugo para empresas', ['valor' => 5.00, 'unidad' => 'vaso', 'cantidad' => 40]);
        $rows->push($empresa);
        $rows->push($this->row('costo_variable', 'Fruta fresca', ['parent_id' => $empresa->id, 'valor' => 3120, 'cantidad' => 1560]));

        $r = (new FinancialEngineService())->compute($rows);

        $this->assertTrue($r['completo']);
        [$input] = (new FinancialEngineService())->buildInput($rows);
        $this->assertEqualsWithDelta(1560 * 0.6, $input['productos'][0]['ventas'][0], 0.01);
        $this->assertEqualsWithDelta(1560 * 0.4, $input['productos'][1]['ventas'][0], 0.01);
        $this->assertSame($vaso->concepto, $input['productos'][0]['concepto']);
    }

    public function test_sin_reparto_se_pide_el_porcentaje_de_cada_producto(): void
    {
        $rows = $this->frutaViva();
        $rows->where('grupo', 'venta')->each(fn ($row) => $row->parent_id = null);
        $empresa = $this->row('producto', 'Jugo para empresas', ['valor' => 5.00, 'unidad' => 'vaso']);
        $rows->push($empresa);
        $rows->push($this->row('costo_variable', 'Fruta fresca', ['parent_id' => $empresa->id, 'valor' => 3120, 'cantidad' => 1560]));

        $r = (new FinancialEngineService())->compute($rows);

        $this->assertFalse($r['completo']);
        $reparto = collect($r['faltantes'])->where('campo', 'cantidad');
        $this->assertCount(2, $reparto);
        $this->assertTrue($reparto->contains(fn ($m) => $m['fila'] === $empresa->id));
    }

    public function test_un_dato_sin_monto_es_faltante_y_no_se_calcula_como_cero(): void
    {
        $rows = $this->frutaViva();
        $alquiler = $rows->firstWhere('concepto', 'Alquiler');
        $alquiler->valor = null;

        $r = (new FinancialEngineService())->compute($rows);

        $this->assertFalse($r['completo']);
        $this->assertTrue(collect($r['faltantes'])->contains(fn ($m) => $m['fila'] === $alquiler->id && $m['campo'] === 'valor'));
    }

    public function test_los_supuestos_de_escenario_vienen_de_la_tabla_en_porcentaje(): void
    {
        $rows = $this->frutaViva();
        $rows->push($this->row('parametro', 'escenario_pesimista_ventas', ['valor' => -10]));
        $rows->push($this->row('parametro', 'escenario_optimista_ventas', ['valor' => 15]));
        $rows->push($this->row('parametro', 'escenario_optimista_costos', ['valor' => -5]));

        $s = (new FinancialEngineService())->compute($rows)['resultados']['escenarios'];

        $this->assertEqualsWithDelta(-0.10, $s['pesimista']['ventas_pct'], 0.0001);
        $this->assertEqualsWithDelta(0.0, $s['pesimista']['costo_variable_pct'], 0.0001);
        $this->assertFalse($s['pesimista']['por_defecto']);
        $this->assertEqualsWithDelta(0.15, $s['optimista']['ventas_pct'], 0.0001);
        $this->assertEqualsWithDelta(-0.05, $s['optimista']['costo_variable_pct'], 0.0001);
        $this->assertTrue((new FinancialEngineService())->compute($this->frutaViva())['completo']);
    }

    public function test_estado_de_la_tabla(): void
    {
        $service = new FinancialEngineService();
        $rows = $this->frutaViva();
        $rows->first()->estado = FinancialData::CAMBIO_RESPUESTA;

        $status = $service->status($rows, 0);

        $this->assertSame(1, $status['cambios_respuesta']);
        $this->assertFalse($status['confirmable']);
        $this->assertSame($rows->count() - 1, $status['por_revisar']);
    }

    public function test_bien_propio_y_titular_con_cero_no_bloquean_y_se_declaran(): void
    {
        $rows = $this->frutaViva();
        $base = (new FinancialEngineService())->compute($this->frutaViva())['resultados'];
        $rows->push($this->row('activo', 'Local propio', ['valor' => 0, 'texto' => 'aporte']));
        $rows->firstWhere('concepto', 'Titular')->valor = 0;

        $r = (new FinancialEngineService())->compute($rows);

        $this->assertTrue($r['completo']);
        $this->assertSame([], $r['faltantes']);
        $claves = array_column($r['resultados']['alertas'], 'clave');
        $this->assertContains('bienes_sin_valor', $claves);
        $this->assertContains('trabajo_sin_pago', $claves);
        // El bien en 0 no cambia la inversión; el titular sin sueldo sale de la planilla
        $this->assertEqualsWithDelta($base['inversion']['activos_total'], $r['resultados']['inversion']['activos_total'], self::DELTA);
        $this->assertNotContains('Titular', array_column($r['resultados']['planilla'], 'concepto'));
    }

    public function test_activo_sin_monto_sigue_siendo_faltante(): void
    {
        $rows = $this->frutaViva();
        $local = $this->row('activo', 'Local propio', ['texto' => 'aporte']);
        $rows->push($local);

        $r = (new FinancialEngineService())->compute($rows);

        $this->assertFalse($r['completo']);
        $this->assertTrue(collect($r['faltantes'])->contains(fn ($m) => $m['fila'] === $local->id && str_contains($m['mensaje'], 'escribe 0')));
    }
}
