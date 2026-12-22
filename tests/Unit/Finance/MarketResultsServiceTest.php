<?php

namespace Tests\Unit\Finance;

use App\Models\FinancialData;
use App\Services\CalculationService;
use App\Services\Finance\MarketModel;
use App\Services\Finance\MarketResultsService;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class MarketResultsServiceTest extends TestCase
{
    private function param(string $concept, float $value, array $fields = []): FinancialData
    {
        return new FinancialData(['grupo' => 'parametro', 'concepto' => $concept, 'valor' => $value, ...$fields]);
    }

    private function rows(array $sales = []): Collection
    {
        $rows = collect([
            new FinancialData(['grupo' => 'producto', 'concepto' => 'Torta para 20 personas', 'valor' => 90, 'unidad' => 'torta']),
            $this->param('poblacion', 8500),
            $this->param('nivel_confianza', 95),
            $this->param('margen_error', 5),
            $this->param('mercado_potencial', 8500),
            $this->param('pct_disponible', 72),
            $this->param('pct_efectivo', 58),
            $this->param('pct_objetivo', 10),
            $this->param('consumo_por_cliente', 3, ['frecuencia' => 'anual']),
            $this->param('crecimiento_demanda', 2),
            $this->param('participacion', 10, ['periodo' => 1]),
            $this->param('participacion', 12, ['periodo' => 2]),
            $this->param('participacion', 15, ['periodo' => 3]),
            $this->param('horizonte_anios', 3),
            $this->param('capacidad', 6, ['frecuencia' => 'diaria']),
            $this->param('dias_atencion_mes', 26),
        ]);
        foreach ($sales ?: array_fill(0, 12, 88) as $i => $units) {
            $rows->push(new FinancialData(['grupo' => 'venta', 'concepto' => 'Ventas', 'periodo' => $i + 1, 'cantidad' => $units]));
        }

        return $rows;
    }

    public function test_tamano_de_muestra_para_poblacion_finita(): void
    {
        $m = (new MarketResultsService())->compute($this->rows());

        $this->assertEqualsWithDelta(367.59, $m['muestra']['muestra'], 0.01);
        $this->assertSame(368, $m['muestra']['muestra_redondeada']);
        $this->assertTrue($m['muestra']['proporcion_por_defecto']);
        // Un nivel que no está en la tabla se aproxima
        $this->assertEqualsWithDelta(1.881, (new MarketModel())->z(0.94), 0.002);
    }

    public function test_embudo_y_demanda_en_unidades(): void
    {
        $m = (new MarketResultsService())->compute($this->rows());

        // Clientes enteros en cada etapa (6 120 × 58 % = 3 549.6 → 3 550; 3 550 × 10 % = 355)
        $this->assertSame([8500.0, 6120.0, 3550.0, 355.0], array_map(fn ($e) => $e['clientes'], $m['mercado']['etapas']));
        $this->assertEqualsWithDelta(355 * 3, $m['mercado']['demanda_unidades'], 0.001);

        $years = $m['demanda']['anios'];
        $this->assertCount(3, $years);
        // Año 2: 3 550 × 1.02 = 3 621 clientes del mercado efectivo × 12 % = 435
        $this->assertEqualsWithDelta(435, $years[1]['clientes'], 0.001);
        // Año 3: 3 550 × 1.02² = 3 693 × 15 % = 554 clientes × 3 tortas, con los clientes redondeados
        $this->assertEqualsWithDelta(554 * 3, $years[2]['unidades'], 0.001);
    }

    public function test_uso_de_la_capacidad_y_alertas_de_coherencia(): void
    {
        $m = (new MarketResultsService())->compute($this->rows());

        $this->assertEqualsWithDelta(156, $m['capacidad']['capacidad_mensual'], 0.001);
        $this->assertEqualsWithDelta(88 / 156, $m['capacidad']['uso_promedio'], 0.0001);
        // 88 × 12 = 1 056 tortas: dentro de la demanda (1 065) y de la capacidad
        $this->assertSame([], $m['alertas']);

        $busy = (new MarketResultsService())->compute($this->rows([...array_fill(0, 11, 88), 200]));
        $this->assertSame(['ventas_sobre_demanda', 'ventas_sobre_capacidad'], array_column($busy['alertas'], 'clave'));
        $this->assertSame(12, $busy['capacidad']['mes_maximo']);
    }

    public function test_sin_datos_se_informa_lo_que_falta(): void
    {
        $rows = $this->rows()->reject(fn ($row) => in_array($row->concepto, ['margen_error', 'dias_atencion_mes'], true))->values();
        $m = (new MarketResultsService())->compute($rows);

        $this->assertNull($m['muestra']);
        $this->assertSame(['Falta el margen de error.'], $m['faltantes']['muestra']);
        $this->assertNull($m['capacidad']);
        $this->assertSame(['Falta cuántos días al mes atiende el negocio.'], $m['faltantes']['capacidad']);
        $this->assertNotNull($m['mercado']);
    }

    public function test_tablas_y_textos_de_respaldo_solo_con_cifras_calculadas(): void
    {
        $service = new MarketResultsService();
        $m = $service->compute($this->rows());
        $calculator = new CalculationService();

        foreach (['muestra', 'mercado', 'demanda', 'capacidad'] as $result) {
            $this->assertNotEmpty($service->table($result, $m)['rows'], "Sin tabla: {$result}");
            $text = $service->fallback($result, $m);
            $this->assertSame([], $calculator->untracedFigures($text, $service->facts($result, $m)), "Cifras ajenas en {$result}: {$text}");
        }

        $this->assertContains(['Tamaño de la muestra (n)', '368'], $service->table('muestra', $m)['rows']);
        $this->assertContains(['Mercado objetivo', '10.00 %', '355'], $service->table('mercado', $m)['rows']);
        $this->assertNull($service->chart('muestra', $m));

        // La capacidad se compara con la demanda y la meta de ventas
        $facts = $service->facts('capacidad', $m);
        $this->assertStringContainsString('Capacidad anual del negocio: 1 872', $facts);
        $this->assertStringContainsString('Meta de ventas del año 1: 1 056', $facts);
        $this->assertSame('mercado', $service->chart('mercado', $m)['tipo']);
    }
}
