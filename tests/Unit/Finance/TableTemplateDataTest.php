<?php

namespace Tests\Unit\Finance;

use App\Models\FinancialData;
use App\Services\OpenAIService;
use App\Services\TableTemplateService;
use PHPUnit\Framework\TestCase;

class TableTemplateDataTest extends TestCase
{
    private function service(): TableTemplateService
    {
        return new TableTemplateService($this->createMock(OpenAIService::class));
    }

    private function rows(): \Illuminate\Support\Collection
    {
        return (new \ReflectionMethod(FinancialEngineServiceTest::class, 'frutaViva'))->invoke(new FinancialEngineServiceTest('x'));
    }

    public function test_pronostico_de_ventas_por_mes(): void
    {
        $table = $this->service()->dataTable('pronostico_ventas', $this->rows());

        $this->assertSame(['Mes', 'Vaso de jugo natural 500 ml (vaso)'], $table['columns']);
        $this->assertSame(['Mes 10', '780'], $table['rows'][9]);
        $this->assertSame(['Total del año', '16 380'], end($table['rows']));
    }

    public function test_inversion_en_activos_con_total(): void
    {
        $table = $this->service()->dataTable('inversion_activos', $this->rows());

        // Con crédito fiscal (MYPE), también el costo sin IGV, que es el que usa el plan
        $this->assertSame(['Activo', 'Cantidad', 'Costo unitario (S/)', 'Costo total con IGV (S/)', 'Costo total sin IGV (S/)', 'Vida útil (años)'], $table['columns']);
        $this->assertSame(['Licuadora industrial', '1', '1 200.00', '1 200.00', '1 016.95', '3'], $table['rows'][0]);
        $this->assertSame(['Total de la inversión inicial', '', '', '5 400.00', '4 576.27', ''], end($table['rows']));
    }

    private function add(\Illuminate\Support\Collection $rows, string $group, string $concept, array $fields): FinancialData
    {
        $row = new FinancialData(['grupo' => $group, 'concepto' => $concept, 'estado' => FinancialData::PROPUESTO, ...$fields]);
        $row->id = 1000 + $rows->count();
        $rows->push($row);

        return $row;
    }

    public function test_las_tablas_muestran_las_cifras_del_motor(): void
    {
        $rows = $this->rows();
        // Un bien aportado por un socio (sin crédito fiscal), un activo y un puesto que llegan en el año 3
        $this->add($rows, 'activo', 'Moto', ['valor' => 3000, 'cantidad' => 1, 'vida_util_anios' => 5, 'texto' => 'aporte']);
        $this->add($rows, 'activo', 'Congeladora', ['valor' => 2000, 'cantidad' => 1, 'periodo' => 3]);
        $this->add($rows, 'puesto', 'Repartidor', ['valor' => 1130, 'cantidad' => 1, 'periodo' => 3]);
        $r = (new \App\Services\Finance\FinancialEngineService())->compute($rows)['resultados'];
        $this->assertNotNull($r);

        $assets = $this->service()->dataTable('inversion_activos', $rows);
        $this->assertContains(['Moto (aporte de un socio)', '1', '3 000.00', '3 000.00', '3 000.00', '5'], $assets['rows']);
        $total = collect($assets['rows'])->firstWhere(0, 'Total de la inversión inicial');
        $this->assertSame(number_format($r['inversion']['activos_total'], 2, '.', ' '), $total[4]);
        $this->assertStringContainsString('(compra para el año 3)', end($assets['rows'])[0]);

        $payroll = $this->service()->dataTable('planilla', $rows);
        $total = collect($payroll['rows'])->firstWhere(0, 'Total del año 1');
        $this->assertSame(number_format(array_sum(array_column($r['planilla'], 'total')), 2, '.', ' '), end($total));
        $this->assertSame('Repartidor (desde el año 3)', end($payroll['rows'])[0]);
    }

    public function test_pronostico_con_ventas_totales_repartidas(): void
    {
        // Ventas del negocio sin producto, repartidas 60/40 entre dos productos
        $rows = $this->rows()->reject(fn ($r) => $r->grupo === 'venta')->values();
        $rows->firstWhere('grupo', 'producto')->cantidad = 60;
        $this->add($rows, 'producto', 'Jugo surtido', ['valor' => 7, 'unidad' => 'vaso', 'cantidad' => 40]);
        foreach (range(1, 12) as $month) {
            $this->add($rows, 'venta', 'Ventas', ['periodo' => $month, 'cantidad' => 1000]);
        }

        $table = $this->service()->dataTable('pronostico_ventas', $rows);
        $this->assertSame(['Mes 1', '600', '400', '1 000'], $table['rows'][0]);
        $this->assertSame(['Total del año', '7 200', '4 800', '12 000'], end($table['rows']));
    }

    public function test_planilla_segun_el_regimen(): void
    {
        $micro = $this->service()->dataTable('planilla', $this->rows());
        $this->assertSame(['Total', '', '', '27 960.00', '2 516.40', '0.00', '30 476.40'], end($micro['rows']));

        // Pequeña empresa: con gratificaciones (y su bonificación) y CTS
        $rows = $this->rows();
        $rows->first(fn ($r) => $r->concepto === 'regimen_laboral')->texto = 'PEQUENA';
        $small = $this->service()->dataTable('planilla', $rows);
        $this->assertContains('CTS (S/)', $small['columns']);
        $this->assertSame(['Titular', '1', '1 200.00', '14 400.00', '1 296.00', '1 308.00', '600.00', '0.00', '17 604.00'], $small['rows'][0]);

        // Sin régimen laboral: solo el pago acordado, sin EsSalud
        $none = $this->rows()->reject(fn ($r) => $r->concepto === 'regimen_laboral')->values();
        $informal = $this->service()->dataTable('planilla', $none);
        $this->assertNotContains('EsSalud 9 % (S/)', $informal['columns']);
        $this->assertSame(['Total', '', '', '27 960.00', '27 960.00'], end($informal['rows']));
    }
}
