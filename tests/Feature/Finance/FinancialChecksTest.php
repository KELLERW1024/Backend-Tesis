<?php

namespace Tests\Feature\Finance;

use App\Services\Finance\FinancialChecksService;
use Tests\TestCase;

/**
 * Revisión por código de la coherencia del cálculo: con un resultado que cuadra no hay fallas,
 * y cada descuadre se reporta con su tipo (sistema, negocio o revisar).
 */
class FinancialChecksTest extends TestCase
{
    private function sample(): array
    {
        return [
            'estado_resultados' => [
                ['anio' => 1, 'unidades' => 1000, 'utilidad_antes_impuestos' => 1000, 'participacion_trabajadores' => 0, 'impuesto_renta' => 100, 'utilidad_neta' => 900],
                ['anio' => 2, 'unidades' => 1100, 'utilidad_antes_impuestos' => 2000, 'participacion_trabajadores' => 0, 'impuesto_renta' => 200, 'utilidad_neta' => 1800],
            ],
            'balance' => [
                ['anio' => 1, 'activo_total' => 5000, 'pasivo_patrimonio' => 5000, 'caja' => 1000, 'deuda_corriente' => 500],
                ['anio' => 2, 'activo_total' => 6000, 'pasivo_patrimonio' => 6000, 'caja' => 2000, 'deuda_corriente' => 0],
            ],
            'ratios' => [['anio' => 1, 'liquidez_corriente' => 2.0], ['anio' => 2, 'liquidez_corriente' => null]],
            'inversion' => ['total' => 10000, 'activos_total' => 8000, 'capital_trabajo' => 2000, 'capital_trabajo_requerido' => 1500],
            'financiamiento' => [
                'aportes' => 6000,
                'prestamos' => [['concepto' => 'Banco', 'anio' => 1, 'monto' => 4000, 'cronograma' => [['saldo_final' => 2000], ['saldo_final' => 0]]]],
            ],
            'rentabilidad' => ['capm' => ['deuda' => 4000, 'aporte' => 6000], 'wacc' => ['deuda' => 4000, 'aporte' => 6000], 'tir' => 0.35],
            'productos' => [['concepto' => 'Bidón', 'precio_sin_igv' => 10, 'cvu' => 4]],
            'capacidad' => ['anios_excedidos' => []],
        ];
    }

    private function check(array $r, ?array $market = null): array
    {
        return app(FinancialChecksService::class)->check($r, collect(), $market);
    }

    private function failed(array $checks): array
    {
        return array_column($checks['fallas'], 'tipo', 'clave');
    }

    public function test_un_calculo_coherente_no_tiene_fallas(): void
    {
        $checks = $this->check($this->sample(), ['demanda' => ['anios' => [['unidades' => 1000], ['unidades' => 1050]]]]);

        $this->assertSame([], $checks['fallas']);
        $this->assertSame(100, $checks['puntaje']);
    }

    public function test_reporta_los_errores_del_sistema(): void
    {
        $r = $this->sample();
        $r['balance'][1]['pasivo_patrimonio'] = 5800;
        $r['estado_resultados'][0]['utilidad_neta'] = 950;
        $r['financiamiento']['prestamos'][0]['cronograma'][1]['saldo_final'] = 300;
        $r['balance'][0]['deuda_corriente'] = -2000;
        $r['ratios'][0]['liquidez_corriente'] = -2.07;
        $r['rentabilidad']['capm']['deuda'] = 8000;

        $failed = $this->failed($this->check($r));

        foreach (['balance_cuadra', 'utilidad_neta', 'prestamos_se_pagan', 'deuda_corriente_positiva', 'liquidez_positiva', 'capm_wacc_misma_base'] as $key) {
            $this->assertSame('sistema', $failed[$key] ?? null, $key);
        }
    }

    public function test_reporta_las_incoherencias_del_negocio_y_lo_dudoso(): void
    {
        $r = $this->sample();
        $r['inversion']['capital_trabajo_requerido'] = 3000;
        $r['financiamiento']['aportes'] = 5000;
        $r['balance'][1]['caja'] = -100;
        $r['productos'][0]['cvu'] = 12;
        $r['capacidad']['anios_excedidos'] = [['anio' => 2]];
        $r['rentabilidad']['tir'] = 1.6;

        $checks = $this->check($r, ['demanda' => ['anios' => [['unidades' => 1000], ['unidades' => 2000]]]]);
        $failed = $this->failed($checks);

        foreach (['capital_trabajo_financiado', 'financiamiento_inversion', 'caja_positiva', 'margen_unitario', 'ventas_capacidad', 'ventas_demanda'] as $key) {
            $this->assertSame('negocio', $failed[$key] ?? null, $key);
        }
        $this->assertSame('revisar', $failed['tir_razonable']);
        $this->assertStringContainsString('el año 2', collect($checks['fallas'])->firstWhere('clave', 'ventas_capacidad')['mensaje']);
    }

    public function test_los_aportes_que_sobran_no_son_un_error(): void
    {
        $r = $this->sample();
        $r['financiamiento']['aportes'] = 9000;

        $this->assertArrayNotHasKey('financiamiento_inversion', $this->failed($this->check($r)));
    }
}
