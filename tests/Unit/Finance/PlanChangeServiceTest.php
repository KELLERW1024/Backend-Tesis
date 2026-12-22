<?php

namespace Tests\Unit\Finance;

use App\Services\CalculationService;
use App\Services\Finance\FinancialEngineService;
use App\Services\Finance\FinancialResultsService;
use App\Services\Finance\MarketResultsService;
use App\Services\Modification\PlanChangeService;
use App\Services\OpenAIService;
use App\Services\TableTemplateService;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

/**
 * Modificar respuesta, paso 1: con Fruta Viva, el precio pasa de S/ 6 a S/ 7.
 */
class PlanChangeServiceTest extends TestCase
{
    private function service(): PlanChangeService
    {
        $engine = new FinancialEngineService();

        return new PlanChangeService(
            $engine,
            new FinancialResultsService($engine, $this->createMock(OpenAIService::class), new CalculationService()),
            new MarketResultsService(),
            new TableTemplateService($this->createMock(OpenAIService::class)),
            new CalculationService(),
        );
    }

    // Fruta Viva en Iquitos: ventas exoneradas del IGV (como en la conversación de prueba)
    private function rows(): Collection
    {
        $rows = (new \ReflectionMethod(FinancialEngineServiceTest::class, 'frutaViva'))->invoke(new FinancialEngineServiceTest('x'));
        foreach ($rows->whereIn('concepto', ['ventas_afectas_igv', 'precio_incluye_igv']) as $row) {
            $row->valor = 0;
        }

        return $rows;
    }

    // Mismas filas (mismos id) con el precio cambiado: así queda la tabla cuando la extracción actualiza el dato
    private function withPrice(Collection $rows, float $price): Collection
    {
        return $rows->map(function ($row) use ($price) {
            $copy = clone $row;
            if ($copy->grupo === 'producto') {
                $copy->valor = $price;
            }

            return $copy;
        });
    }

    private function priceChange(): array
    {
        $service = $this->service();
        $rows = $this->rows();

        return $service->compare($service->snapshot($rows), $service->snapshot($this->withPrice($rows, 7)));
    }

    public function test_detecta_el_dato_cambiado(): void
    {
        $changes = $this->priceChange();

        $this->assertCount(1, $changes['datos']);
        $this->assertSame(['tipo' => 'cambiado', 'campo' => 'valor', 'antes' => 6.0, 'despues' => 7.0], array_intersect_key($changes['datos'][0], array_flip(['tipo', 'campo', 'antes', 'despues'])));
        $this->assertSame('Vaso de jugo natural 500 ml', $changes['datos'][0]['dato']);
        $this->assertTrue($changes['completo']);
    }

    public function test_detecta_los_resultados_que_cambian_y_los_que_no(): void
    {
        $changes = $this->priceChange();
        $changed = array_column($changes['resultados'], null, 'resultado');

        // El precio mueve el equilibrio (1 166 → 908 vasos), la rentabilidad y la viabilidad
        $this->assertArrayHasKey('punto_equilibrio', $changed);
        $this->assertStringContainsString('1 166', $changed['punto_equilibrio']['antes']);
        $this->assertStringContainsString('908', $changed['punto_equilibrio']['despues']);
        $this->assertContains('1 166', $changed['punto_equilibrio']['cifras_anteriores']);
        $this->assertArrayHasKey('rentabilidad', $changed);
        $this->assertArrayHasKey('estado_resultados', $changed);

        // No dependen del precio: los costos (fijos y variable por vaso) y la capacidad
        $this->assertArrayNotHasKey('clasificacion_costos', $changed);
        $this->assertArrayNotHasKey('capacidad', $changed);

        // Las tablas de datos están en vasos o en costos: no cambian
        $this->assertSame([], $changes['tablas']);
    }

    public function test_impacto_en_lo_desarrollado(): void
    {
        $answers = [
            ['question_id' => 75, 'role' => ['extrae' => ['producto']], 'text' => 'El vaso costará S/ 6 por unidad.'],
            ['question_id' => 86, 'role' => ['tabla' => 'pronostico_ventas'], 'text' => 'La meta es de 16 380 vasos a S/ 6.00 cada uno, durante 6 meses de clases.'],
            ['question_id' => 87, 'role' => null, 'text' => 'Se requieren 1 166 vasos al mes para cubrir los costos.'],
            ['question_id' => 88, 'role' => null, 'text' => 'La utilidad operativa del año 1 es S/ 10 690.77 y se atiende 6 días.'],
            ['question_id' => 132, 'role' => ['calcula' => 'punto_equilibrio'], 'text' => 'Se necesitan 1 166 vasos.'],
            ['question_id' => 393, 'role' => ['calcula' => 'mefi'], 'text' => 'La MEFI es 2.90.'],
        ];

        $impact = $this->service()->impact($this->priceChange(), $answers, 75);

        // Calculadas cuyo resultado cambió (la MEFI no)
        $this->assertSame([132], $impact['calculadas']);
        $this->assertSame([], $impact['tablas']);

        // Menciones: el precio escrito como monto y el equilibrio anterior; no la modificada ni "6 meses" ni el inicio de "S/ 10 690.77"
        $this->assertArrayNotHasKey(75, $impact['menciones']);
        $this->assertSame(['6'], $impact['menciones'][86]);
        $this->assertContains('1166', $impact['menciones'][87]);
        $this->assertArrayNotHasKey(132, $impact['menciones']);
        $this->assertSame(['10690.77'], $impact['menciones'][88] ?? null);
    }

    // La Fase 2 redondea las cifras: "S/ 10 691" también es el valor anterior de S/ 10 690.77
    public function test_detecta_la_cifra_anterior_redondeada(): void
    {
        $service = $this->service();
        $changes = $this->priceChange();
        $answers = [['question_id' => 500, 'role' => null, 'text' => 'La utilidad operativa ronda los S/ 10 691.']];

        $this->assertContains(10691.0, $service->oldValues($changes)['cifras']);
        $this->assertSame(['10691'], $service->impact($changes, $answers, 75)['menciones'][500] ?? null);
    }

    public function test_un_dato_quitado_que_hacia_falta_deja_el_calculo_incompleto(): void
    {
        $service = $this->service();
        $rows = $this->rows();
        $without = $rows->reject(fn ($r) => $r->grupo === 'prestamo')->values();
        $withoutPrice = $this->withPrice($rows, 0)->map(function ($r) {
            if ($r->grupo === 'producto') {
                $r->valor = null;
            }

            return $r;
        });

        // Quitar el préstamo es un cambio válido (se financia solo con aporte); quitar el precio no se puede calcular
        $this->assertTrue($service->compare($service->snapshot($rows), $service->snapshot($without))['completo']);
        $this->assertFalse($service->compare($service->snapshot($rows), $service->snapshot($withoutPrice))['completo']);
    }
}
