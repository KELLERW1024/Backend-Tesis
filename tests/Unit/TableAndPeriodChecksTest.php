<?php

namespace Tests\Unit;

use App\Services\CalculationService;
use PHPUnit\Framework\TestCase;

class TableAndPeriodChecksTest extends TestCase
{
    private const ESTUDIANTE = 'Pago S/ 500 al mes de luz, y el alquiler cuesta S/ 80 por persona. Mantenimiento S/ 1,200 al año.';

    public function test_detecta_monto_con_otro_periodo_o_base(): void
    {
        $c = new CalculationService();
        $wrong = $c->periodMismatches('La luz asciende a S/ 500 anuales y la tarifa es de S/ 80 por grupo. El mantenimiento es de S/ 1,200 al año.', self::ESTUDIANTE);

        $this->assertSame(['S/ 500' => 'por mes', 'S/ 80' => 'por persona'], $wrong);
    }

    public function test_acepta_el_mismo_periodo_con_otras_palabras(): void
    {
        $c = new CalculationService();

        $this->assertSame([], $c->periodMismatches('El gasto mensual de luz es de S/ 500, con una tarifa de S/ 80 por persona.', self::ESTUDIANTE));
        // Si la redacción no dice el período, no se marca
        $this->assertSame([], $c->periodMismatches('La luz cuesta S/ 500.', self::ESTUDIANTE));
    }

    public function test_tabla_corrige_productos_y_total(): void
    {
        $c = new CalculationService();
        $table = ['title' => 'Inversión', 'columns' => ['Concepto', 'Cantidad', 'Costo unitario', 'Costo total'], 'rows' => [
            ['Mesas', '6', 'S/ 150', 'S/ 900'], ['Sillas', '30', 'S/ 25', 'S/ 800'], ['Parrilla', '1', 'S/ 400', 'S/ 400'], ['Total', '—', '—', 'S/ 2,000'],
        ]];
        $checked = $c->checkedTable($table, 'Se comprarán 6 mesas a S/ 150, 30 sillas a S/ 25 y 1 parrilla de S/ 400.');

        $this->assertSame('S/ 750', $checked['table']['rows'][1][3]);
        $this->assertSame('S/ 2,050', $checked['table']['rows'][3][3]);
    }

    public function test_tabla_quita_filas_inventadas_y_recalcula(): void
    {
        $c = new CalculationService();
        $table = ['columns' => ['Concepto', 'Monto'], 'rows' => [['Luz', 'S/ 500'], ['Agua', 'S/ 90'], ['Gas', 'S/ 40'], ['Internet', 'S/ 120'], ['Total', 'S/ 750']]];
        $checked = $c->checkedTable($table, 'Luz S/ 500, agua S/ 90, gas S/ 40');

        $this->assertSame(['Internet'], $checked['quitadas']);
        $this->assertSame(['Total', 'S/ 630'], end($checked['table']['rows']));
    }

    public function test_tabla_mayormente_inventada_se_descarta(): void
    {
        $c = new CalculationService();
        $table = ['columns' => ['Concepto', 'Monto'], 'rows' => [['Luz', 'S/ 500'], ['Agua', 'S/ 90'], ['Internet', 'S/ 120']]];

        $this->assertNull($c->checkedTable($table, 'Luz S/ 500')['table']);
    }

    public function test_tabla_no_cambia_el_total_del_estudiante_ni_suma_anios(): void
    {
        $c = new CalculationService();
        $table = ['columns' => ['Concepto', 'Monto'], 'rows' => [['Luz', 'S/ 500'], ['Agua', 'S/ 90'], ['Total', 'S/ 600']]];
        $this->assertSame('S/ 600', $c->checkedTable($table, 'Luz S/ 500, agua S/ 90, total S/ 600', 'Luz S/ 500, agua S/ 90, total S/ 600')['table']['rows'][2][1]);

        $years = ['columns' => ['Año', 'Ventas'], 'rows' => [['2026', 'S/ 1,000'], ['2027', 'S/ 1,100'], ['Total', 'S/ 2,100']]];
        $this->assertSame($years['rows'], $c->checkedTable($years, 'S/ 1,000 y S/ 1,100, total S/ 2,100')['table']['rows']);
    }
}
