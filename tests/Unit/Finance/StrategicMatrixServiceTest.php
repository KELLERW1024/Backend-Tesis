<?php

namespace Tests\Unit\Finance;

use App\Models\FinancialData;
use App\Services\CalculationService;
use App\Services\Finance\MarketResultsService;
use App\Services\OpenAIService;
use App\Services\TableTemplateService;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

/**
 * Matrices MEFI y MEFE con el ejemplo de las preguntas (pastelería) y la tabla FODA cruzada.
 */
class StrategicMatrixServiceTest extends TestCase
{
    private function factor(string $concept, string $type, ?float $weight, ?float $rating): FinancialData
    {
        return new FinancialData(['grupo' => 'factor', 'concepto' => $concept, 'subgrupo' => $type, 'valor' => $weight, 'cantidad' => $rating]);
    }

    private function rows(): Collection
    {
        return collect([
            $this->factor('Experiencia en repostería', 'fortaleza', 0.20, 4),
            $this->factor('Capital limitado', 'debilidad', 0.25, 1),
            $this->factor('Horno propio', 'Fortalezas', 0.15, 3),
            $this->factor('Un solo horno', 'debilidad', 0.15, 2),
            $this->factor('Red de clientes', 'F', 0.15, 3),
            $this->factor('Poca experiencia administrativa', 'debilidad', 0.10, 2),
            $this->factor('Compras por redes sociales', 'oportunidad', 0.25, 3),
            $this->factor('Ausencia de pastelerías personalizadas', 'oportunidad', 0.20, 4),
            $this->factor('Alza de insumos', 'amenaza', 0.30, 2),
            $this->factor('Ingreso de cadenas', 'amenaza', 0.25, 1),
        ]);
    }

    public function test_mefi_y_mefe_con_subtotales_y_total(): void
    {
        $m = (new MarketResultsService())->compute($this->rows());

        $mefi = $m['mefi'];
        $this->assertEqualsWithDelta(1.0, $mefi['suma_pesos'], 1e-9);
        $this->assertEqualsWithDelta(0.80 + 0.45 + 0.45, $mefi['subtotales']['fortaleza'], 1e-9);
        $this->assertEqualsWithDelta(0.25 + 0.30 + 0.20, $mefi['subtotales']['debilidad'], 1e-9);
        $this->assertEqualsWithDelta(2.45, $mefi['total'], 1e-9);
        $this->assertFalse($mefi['sobre_promedio']);
        // Las fortalezas van primero, aunque en la respuesta estén mezcladas
        $this->assertSame(['fortaleza', 'fortaleza', 'fortaleza', 'debilidad', 'debilidad', 'debilidad'], array_column($mefi['factores'], 'tipo'));

        $this->assertEqualsWithDelta(0.75 + 0.80 + 0.60 + 0.25, $m['mefe']['total'], 1e-9);
        $this->assertSame([], $m['alertas']);
    }

    public function test_alertas_de_pesos_y_calificaciones(): void
    {
        $rows = $this->rows();
        $rows->firstWhere('concepto', 'Capital limitado')->valor = 0.30;
        $rows->firstWhere('concepto', 'Horno propio')->cantidad = 2;

        $m = (new MarketResultsService())->compute($rows);

        $this->assertSame(['mefi_pesos', 'mefi_calificacion'], array_column($m['alertas'], 'clave'));
        $this->assertStringContainsString('suman 1.05', $m['alertas'][0]['mensaje']);
        // Las alertas van en las cifras de su matriz, no en las de la otra
        $service = new MarketResultsService();
        $this->assertStringContainsString('suman 1.05', $service->facts('mefi', $m));
        $this->assertStringNotContainsString('suman 1.05', $service->facts('mefe', $m));
    }

    public function test_sin_calificacion_no_se_calcula(): void
    {
        $rows = $this->rows();
        $rows->firstWhere('concepto', 'Alza de insumos')->cantidad = null;

        $m = (new MarketResultsService())->compute($rows);

        $this->assertNull($m['mefe']);
        $this->assertSame(['Falta la calificación de «Alza de insumos».'], $m['faltantes']['mefe']);
        $this->assertNotNull($m['mefi']);
    }

    public function test_tabla_y_texto_de_respaldo(): void
    {
        $service = new MarketResultsService();
        $m = $service->compute($this->rows());
        $table = $service->table('mefi', $m);

        $this->assertSame(['Factor', 'Peso', 'Calificación', 'Peso ponderado'], $table['columns']);
        $this->assertContains(['Experiencia en repostería', '0.20', '4', '0.80'], $table['rows']);
        $this->assertSame(['Total', '1.00', '', '2.45'], end($table['rows']));

        foreach (['mefi', 'mefe'] as $matrix) {
            $text = $service->fallback($matrix, $m);
            $this->assertSame([], (new CalculationService())->untracedFigures($text, $service->facts($matrix, $m)), $text);
        }
    }

    public function test_foda_cruzada_solo_con_lo_que_dicen_las_respuestas(): void
    {
        $service = new TableTemplateService($this->createMock(OpenAIService::class));
        $source = 'Fortalezas: experiencia de cinco años en repostería y horno propio. Debilidades: capital de trabajo limitado. '
            . 'Oportunidades: crecimiento de las compras por redes sociales. Amenazas: alza del precio de los insumos. '
            . 'FO: usar la experiencia en diseño para captar clientes en redes sociales.';

        $q = $service->verify([
            'fortalezas' => ['experiencia de cinco años en repostería', 'Horno propio'],
            'debilidades' => ['capital de trabajo limitado'],
            'oportunidades' => ['crecimiento de las compras por redes sociales'],
            'amenazas' => ['alza del precio de los insumos', 'competencia desleal de ambulantes'],
            'FO' => ['usar la experiencia en diseño para captar clientes en redes sociales'],
        ], $source);

        // Lo que no está en las respuestas no entra
        $this->assertSame(['Alza del precio de los insumos'], $q['amenazas']);
        $this->assertSame([], $q['DA']);

        $table = $service->table('foda_cruzada', $q);
        $this->assertSame(['', 'Fortalezas (F)', 'Debilidades (D)'], $table['columns']);
        $this->assertSame("F1. Experiencia de cinco años en repostería\nF2. Horno propio", $table['rows'][0][1]);
        $this->assertSame("Estrategias FO\nFO1. Usar la experiencia en diseño para captar clientes en redes sociales", $table['rows'][1][1]);
        $this->assertSame("Estrategias DA\n—", $table['rows'][2][2]);
    }
}
