<?php

namespace Tests\Unit\Finance;

use App\Services\CalculationService;
use App\Services\Finance\FinancialAnnexService;
use App\Services\Finance\FinancialEngineService;
use App\Services\Finance\FinancialResultsService;
use App\Services\OpenAIService;
use PHPUnit\Framework\TestCase;

class FinancialAnnexServiceTest extends TestCase
{
    private function annex(): array
    {
        $rows = (new \ReflectionMethod(FinancialEngineServiceTest::class, 'frutaViva'))->invoke(new FinancialEngineServiceTest('x'));
        $rows->firstWhere('concepto', 'Alquiler')->question_id = 10;

        $engine = new FinancialEngineService();
        $results = new FinancialResultsService($engine, $this->createMock(OpenAIService::class), new CalculationService());
        $r = $engine->compute($rows)['resultados'];
        [$input] = $engine->buildInput($rows);

        return (new FinancialAnnexService($engine, $results))->build($r, $input, $rows, [10 => '7.3 Costos fijos']);
    }

    private function part(array $annex, string $title): array
    {
        foreach ($annex['partes'] as $part) {
            if (str_starts_with($part['titulo'], $title)) {
                return $part;
            }
        }
        $this->fail("Sin la parte {$title}");
    }

    public function test_partes_del_anexo(): void
    {
        $annex = $this->annex();

        $this->assertSame('Memoria de cálculo financiero', $annex['titulo']);
        $this->assertSame([
            'Datos utilizados y su origen', 'Supuestos del cálculo', 'Fórmulas aplicadas', 'Costo anual de la planilla (año 1)',
            'Depreciación de los activos fijos', 'Cronograma del préstamo: Caja Maynas', 'Flujo de caja mensual del año 1',
            'Análisis de sensibilidad del VAN', 'Escenarios pesimista, probable y optimista',
        ], array_column($annex['partes'], 'titulo'));

        foreach ($annex['partes'] as $part) {
            $this->assertNotEmpty($part['tabla']['rows']);
            $this->assertStringEndsWith('Elaboración propia con base en los datos financieros del plan.', $part['nota']);
        }
    }

    public function test_cada_dato_dice_de_donde_salio(): void
    {
        $rows = collect($this->part($this->annex(), 'Datos utilizados')['tabla']['rows']);

        $this->assertSame(['Alquiler', 'S/ 800.00 al mes', 'Respuesta 7.3 Costos fijos'], $rows->firstWhere(0, 'Alquiler'));
        $this->assertSame('Ingresado en Datos financieros', $rows->firstWhere(0, 'Contador')[2]);
        // Las ventas por mes se resumen por tramos
        $this->assertSame('16 380 vasos: 1 560 (meses 1 a 9) y 780 (meses 10 a 12)', $rows->firstWhere(0, 'Ventas del año 1 de Vaso de jugo natural 500 ml')[1]);
    }

    public function test_formulas_con_las_cifras_del_plan(): void
    {
        $rows = collect($this->part($this->annex(), 'Fórmulas')['tabla']['rows']);

        $this->assertStringEndsWith('= S/ 5.0847', $rows->first(fn ($row) => str_starts_with($row[0], 'Precio sin IGV'))[2]);
        $this->assertStringContainsString('1 353 vasos al mes', $rows->firstWhere(0, 'Punto de equilibrio mensual')[2]);
        // Afecto al IGV: la inversión incluye el IGV de las compras, que es crédito fiscal
        $this->assertStringEndsWith('+ 1 063.22 + 6 989.70 = S/ 15 069.70', $rows->firstWhere(0, 'Inversión total')[2]);
        $this->assertStringStartsWith('S/ 1 063.22', $rows->firstWhere(0, 'IGV de la inversión (crédito fiscal)')[2]);
        $this->assertStringEndsWith('= S/ 813.50 al año', $rows->firstWhere(0, 'Amortización de gastos preoperativos')[2]);
        $this->assertStringEndsWith('= S/ -1 135.25', $rows->firstWhere(0, 'Valor actual neto (VAN)')[2]);

        // Los escenarios sin supuestos del estudiante dicen que son por defecto
        $assumptions = collect($this->part($this->annex(), 'Supuestos')['tabla']['rows']);
        $this->assertSame('Supuesto propuesto', $assumptions->firstWhere(0, 'Escenario pesimista')[2]);
    }

    public function test_supuestos_con_el_plazo_propuesto_del_prestamo(): void
    {
        $rows = (new \ReflectionMethod(FinancialEngineServiceTest::class, 'frutaViva'))->invoke(new FinancialEngineServiceTest('x'));
        $rows->firstWhere('grupo', 'prestamo')->plazo_meses = null;
        $engine = new FinancialEngineService();
        $results = new FinancialResultsService($engine, $this->createMock(OpenAIService::class), new CalculationService());
        [$input] = $engine->buildInput($rows);
        $annex = (new FinancialAnnexService($engine, $results))->build($engine->compute($rows)['resultados'], $input, $rows);

        $row = collect($this->part($annex, 'Supuestos')['tabla']['rows'])->firstWhere(0, 'Plazo del préstamo «Caja Maynas»');
        $this->assertSame('Supuesto propuesto', $row[2]);
        $this->assertStringEndsWith(' meses', $row[1]);
    }

    public function test_valores_de_ley_cambiados_por_el_estudiante(): void
    {
        $rows = (new \ReflectionMethod(FinancialEngineServiceTest::class, 'frutaViva'))->invoke(new FinancialEngineServiceTest('x'));
        // El IGV lo cambió el estudiante; la UIT es la que guardó el plan al confirmar
        $rows->push(new \App\Models\FinancialData(['grupo' => 'parametro', 'concepto' => 'igv', 'valor' => 16]));
        $rows->push(new \App\Models\FinancialData(['grupo' => 'parametro', 'concepto' => 'uit', 'valor' => 5500, 'fuente' => FinancialEngineService::FUENTE_LEY]));
        $engine = new FinancialEngineService();
        $results = new FinancialResultsService($engine, $this->createMock(OpenAIService::class), new CalculationService());
        [$input] = $engine->buildInput($rows);
        $annex = (new FinancialAnnexService($engine, $results))->build($engine->compute($rows)['resultados'], $input, $rows);
        $assumptions = collect($this->part($annex, 'Supuestos')['tabla']['rows']);

        $this->assertSame(['IGV', '16 %', 'Indicado por el estudiante (el valor de ley es 18 %)'], $assumptions->firstWhere(0, 'IGV'));
        $law = $assumptions->firstWhere(0, 'Valores de ley');
        $this->assertStringContainsString('UIT: S/ 5 500.00', $law[1]);
        $this->assertStringNotContainsString('IGV', $law[1]);
        $this->assertSame('Normas vigentes', $law[2]);
        // Solo los valores de ley del régimen del plan (MYPE): ni RER ni Nuevo RUS
        $this->assertStringContainsString('MYPE', $law[1]);
        $this->assertStringNotContainsString('RER', $law[1]);
        $this->assertStringNotContainsString('Nuevo RUS', $law[1]);
    }

    public function test_el_cronograma_termina_en_cero(): void
    {
        $rows = $this->part($this->annex(), 'Cronograma')['tabla']['rows'];

        $this->assertCount(24, $rows);
        $this->assertSame('0.00', end($rows)[5]);
    }
}
