<?php

namespace Tests\Unit\Finance;

use App\Models\FinancialData;
use App\Services\CalculationService;
use App\Services\Finance\BusinessFinancialModel;
use App\Services\Finance\FinancialEngineService;
use App\Services\Finance\FinancialResultsService;
use App\Services\OpenAIService;
use PHPUnit\Framework\TestCase;

/**
 * Tablas, cifras y textos de respaldo de las preguntas de resultado, con el caso Fruta Viva en Iquitos
 * (exonerado del IGV, garantía aparte, WACC calculado). Sin IA.
 */
class FinancialResultsServiceTest extends TestCase
{
    private const RESULTADOS = ['clasificacion_costos', 'punto_equilibrio', 'estado_resultados', 'flujo_caja', 'rentabilidad', 'viabilidad', 'balance_general', 'ratios', 'escenarios'];

    private function service(): FinancialResultsService
    {
        return new FinancialResultsService(new FinancialEngineService(), $this->createMock(OpenAIService::class), new CalculationService());
    }

    private function iquitos(): array
    {
        $data = (new \ReflectionMethod(BusinessFinancialModelTest::class, 'frutaVivaIquitos'))->invoke(new BusinessFinancialModelTest('x'));

        return (new BusinessFinancialModel())->compute($data);
    }

    private function fixedCostRows(): \Illuminate\Support\Collection
    {
        return collect([
            new FinancialData(['grupo' => 'costo_fijo', 'concepto' => 'Alquiler', 'valor' => 800, 'frecuencia' => 'mensual']),
            new FinancialData(['grupo' => 'costo_fijo', 'concepto' => 'Seguro', 'valor' => 1200, 'frecuencia' => 'anual']),
        ]);
    }

    public function test_formato_de_cifras_como_en_la_tesis(): void
    {
        $s = $this->service();

        $this->assertSame('16 380.00', $s->n(16380));
        $this->assertSame('14 156.96', $s->n(14156.964));
        $this->assertSame('1 069', $s->n(1069, 0));
        $this->assertSame('-3 407.76', $s->n(-3407.76));
        // Con 4 decimales pedidos: un monto exacto al céntimo va con 2; uno que no, con 4
        $this->assertSame('600.00', $s->n(600, 4));
        $this->assertSame('5.0847', $s->n(5.084746, 4));
    }

    public function test_sin_ventas_afectas_el_igv_no_se_recupera(): void
    {
        $facts = $this->service()->facts('clasificacion_costos', $this->iquitos(), $this->fixedCostRows());

        $this->assertStringContainsString('Supuesto sobre el IGV', $facts);
        $this->assertStringContainsString('no se recupera', $facts);
        $this->assertStringNotContainsString('se suman sin el IGV que se recupera', $facts);
        $this->assertStringNotContainsString('comisiones', $this->service()->facts('estado_resultados', $this->iquitos(), collect()));
    }

    public function test_tabla_del_punto_de_equilibrio(): void
    {
        $table = $this->service()->table('punto_equilibrio', $this->iquitos(), collect());

        $this->assertSame('Punto de equilibrio mensual', $table['title']);
        $this->assertContains(['Punto de equilibrio (vasos al mes)', '1 160'], $table['rows']);
        $this->assertContains(['Precio de venta no afecto al IGV (S/ por vaso)', '6.00'], $table['rows']);
    }

    public function test_tabla_del_estado_de_resultados_por_anio(): void
    {
        $table = $this->service()->table('estado_resultados', $this->iquitos(), collect());

        $this->assertSame(['Concepto', 'Año 1', 'Año 2', 'Año 3'], $table['columns']);
        $this->assertContains(['Utilidad operativa', '10 957.43', '11 515.64', '12 646.95'], $table['rows']);
        $this->assertContains(['(–) Amortización de gastos preoperativos', '626.67', '626.67', '626.67'], $table['rows']);
        // Sin pérdidas, no aparece la fila de compensación
        $this->assertNotContains('Pérdida de años anteriores compensada', array_column($table['rows'], 0));
    }

    public function test_tabla_de_rentabilidad_con_wacc(): void
    {
        $table = $this->service()->table('rentabilidad', $this->iquitos(), collect());

        // Evaluación económica (WACC) y financiera (costo del capital propio), y la relación beneficio/costo
        $this->assertContains(['Tasa de descuento del flujo económico (WACC)', '23.13 %'], $table['rows']);
        $this->assertContains(['Valor actual neto económico (VANE)', 'S/ 14 340.75'], $table['rows']);
        $this->assertContains(['Tasa interna de retorno económica (TIRE)', '71.21 %'], $table['rows']);
        $this->assertContains('Valor actual neto financiero (VANF)', array_column($table['rows'], 0));
        $this->assertContains('Relación beneficio/costo (B/C)', array_column($table['rows'], 0));
    }

    public function test_clasificacion_de_costos_lleva_los_costos_anuales_a_mensual(): void
    {
        $table = $this->service()->table('clasificacion_costos', $this->iquitos(), $this->fixedCostRows());

        $this->assertContains(['Seguro', 'Fijo', '100.00', 'Mensual'], $table['rows']);
        $this->assertContains('Variable', array_column($table['rows'], 1));
    }

    public function test_viabilidad_muestra_cada_criterio(): void
    {
        $table = $this->service()->table('viabilidad', $this->iquitos(), collect());

        $this->assertCount(5, $table['rows']);
        $this->assertSame(['Sí', 'Sí', 'Sí', 'Sí', 'Sí'], array_column($table['rows'], 2));
    }

    public function test_cada_resultado_tiene_tabla_y_cifras(): void
    {
        $r = $this->iquitos();

        foreach (self::RESULTADOS as $result) {
            $table = $this->service()->table($result, $r, $this->fixedCostRows());
            $this->assertNotEmpty($table['rows'] ?? null, "Sin tabla: {$result}");
            $this->assertNotSame('', trim($this->service()->facts($result, $r, $this->fixedCostRows())), "Sin cifras: {$result}");
        }
    }

    public function test_los_textos_de_respaldo_solo_usan_cifras_de_los_resultados(): void
    {
        $r = $this->iquitos();
        $calculator = new CalculationService();

        foreach (self::RESULTADOS as $result) {
            $text = $this->service()->fallback($result, $r);
            $facts = $this->service()->facts($result, $r, $this->fixedCostRows());

            $this->assertSame([], $calculator->untracedFigures($text, $facts), "Cifras ajenas en el texto de {$result}: {$text}");
        }
    }

    public function test_la_caja_disponible_cuenta_el_aporte_y_el_prestamo(): void
    {
        // Iquitos: los meses de vacaciones tienen salida neta, pero la caja acumulada los cubre
        $facts = $this->service()->facts('flujo_caja', $this->iquitos(), collect());

        $this->assertStringContainsString('Meses del año 1 con salida neta de caja: 10, 11, 12 (en los meses 10, 11 y 12 las ventas no cubren los costos del mes, aun antes de pagar la cuota del préstamo)', $facts);
        // La caja más baja es la de un mes de operación, no el saldo inicial (S/ 7 420)
        $this->assertStringContainsString('Caja disponible más baja durante los meses de operación del año 1: S/ 8 489.23', $facts);
        $this->assertStringContainsString('(la caja acumulada los cubre)', $facts);
        $this->assertStringContainsString('Periodos del flujo: años 0, 1, 2, 3', $facts);
    }

    public function test_figuras_con_titulo_y_nota_apa(): void
    {
        $r = $this->iquitos();
        $s = $this->service();

        $pe = $s->chart('punto_equilibrio', $r);
        $this->assertSame('Punto de equilibrio mensual', $pe['titulo']);
        // Las marcas del gráfico ("Equilibrio" y "Meta") quedan escritas en la nota
        $this->assertStringContainsString('1 160 vasos al mes', $pe['nota']);
        $this->assertStringContainsString('1 365 vasos al mes', $pe['nota']);
        $this->assertStringEndsWith('Elaboración propia con base en los datos financieros del plan.', $pe['nota']);

        $flujo = $s->chart('flujo_caja', $r);
        $this->assertSame('Flujo de caja económico neto y acumulado por año', $flujo['titulo']);
        $this->assertStringContainsString('1.33 años', $flujo['nota']);

        $this->assertNotNull($s->chart('estado_resultados', $r));
        // Rentabilidad, viabilidad y ratios: solo tabla
        $this->assertNull($s->chart('rentabilidad', $r));
        $this->assertNull($s->chart('viabilidad', $r));
        $this->assertNull($s->chart('ratios', $r));

        $this->assertSame('balance_general', $s->chart('balance_general', $r)['tipo']);
        // Sin supuestos del estudiante, la nota dice cuáles se usaron
        $this->assertStringContainsString('ventas −20 % y +20 %', $s->chart('escenarios', $r)['nota']);
    }

    public function test_tablas_del_balance_los_ratios_y_los_escenarios(): void
    {
        $r = $this->iquitos();
        $s = $this->service();

        $balance = $s->table('balance_general', $r, collect());
        $this->assertSame(['Concepto', 'Inicio', 'Año 1', 'Año 2', 'Año 3'], $balance['columns']);
        $this->assertSame(['Total activo', '15 500.00', '18 724.21', '22 396.12', '33 654.60'], collect($balance['rows'])->firstWhere(0, 'Total activo'));
        $this->assertSame(['Total pasivo y patrimonio', '15 500.00', '18 724.21', '22 396.12', '33 654.60'], collect($balance['rows'])->firstWhere(0, 'Total pasivo y patrimonio'));

        $ratios = $s->table('ratios', $r, collect());
        $this->assertSame(['Liquidez corriente', '2.05 veces', '212.44 veces', 'Sin deuda'], $ratios['rows'][0]);

        $scenarios = $s->table('escenarios', $r, collect());
        $this->assertSame(['Concepto', 'Pesimista', 'Probable', 'Optimista'], $scenarios['columns']);
        $this->assertSame(['Variación de las ventas', '-20.00 %', 'sin cambio', '+20.00 %'], $scenarios['rows'][0]);
        $this->assertSame('14 340.75', collect($scenarios['rows'])->firstWhere(0, 'VAN (S/)')[2]);
    }

    public function test_el_texto_de_respaldo_dice_si_no_cubre_costos(): void
    {
        // Negocio afecto al IGV con precio de S/ 5: la meta no alcanza el punto de equilibrio y el VAN es negativo
        $data = (new \ReflectionMethod(BusinessFinancialModelTest::class, 'frutaViva'))->invoke(new BusinessFinancialModelTest('x'));
        $data['productos'][0]['precio'] = 5;
        $r = (new BusinessFinancialModel())->compute($data);

        $this->assertStringContainsString('no alcanza el punto de equilibrio', $this->service()->fallback('punto_equilibrio', $r));
        $this->assertStringContainsString('no es viable', $this->service()->fallback('viabilidad', $r));
    }
}
