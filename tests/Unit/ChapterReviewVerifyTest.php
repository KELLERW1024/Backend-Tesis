<?php

namespace Tests\Unit;

use App\Services\CalculationService;
use App\Services\ChapterReviewService;
use App\Services\Finance\FinancialResultsService;
use App\Services\OpenAIService;
use PHPUnit\Framework\TestCase;

class ChapterReviewVerifyTest extends TestCase
{
    private function service(): ChapterReviewService
    {
        return new ChapterReviewService($this->createMock(OpenAIService::class), $this->createMock(FinancialResultsService::class), new CalculationService());
    }

    private function items(): array
    {
        return [
            ['question_id' => 1, 'answer_id' => 11, 'pregunta' => '¿Cuál es el costo por unidad?', 'tablas' => [], 'graficos' => [], 'calcula' => 'costos_unitarios',
                'respuesta' => 'El costo variable de cada bidón es de S/ 2.50, sin IGV y con la merma incluida.',
                'oficial' => '- Costo variable unitario: S/ 2.16 (sin IGV, con 2 % de merma)'],
            ['question_id' => 2, 'answer_id' => 12, 'pregunta' => '¿A quién venderá?', 'tablas' => [], 'graficos' => [], 'calcula' => null,
                'respuesta' => 'Venderemos a empresas de Arequipa.', 'oficial' => ''],
        ];
    }

    public function test_cifra_mal_escrita_verificada_se_prepara_para_corregir(): void
    {
        $kept = $this->service()->verify([
            ['respuesta' => 'R1', 'cita' => 'El costo variable de cada bidón es de S/ 2.50', 'tipo' => 'cifra', 'problema' => 'El costo es 2.16.', 'cifra_texto' => '2.50', 'cifra_correcta' => '2.16'],
        ], $this->items());

        $this->assertCount(1, $kept);
        $this->assertSame('cifra', $kept[0]['tipo']);
        $this->assertSame('El costo variable de cada bidón es de S/ 2.16', $kept[0]['despues']);
    }

    public function test_descarta_lo_que_no_se_sostiene(): void
    {
        $kept = $this->service()->verify([
            // Cita inventada
            ['respuesta' => 'R1', 'cita' => 'El costo es de S/ 3.00', 'tipo' => 'cifra', 'problema' => 'x', 'cifra_texto' => '3.00', 'cifra_correcta' => '2.16'],
            // Diferencia de redondeo
            ['respuesta' => 'R1', 'cita' => 'S/ 2.50, sin IGV', 'tipo' => 'cifra', 'problema' => 'x', 'cifra_texto' => '2.50', 'cifra_correcta' => '2.505'],
            // Respuesta que no existe
            ['respuesta' => 'R9', 'cita' => 'Venderemos', 'tipo' => 'contradiccion', 'problema' => 'x'],
        ], $this->items());

        $this->assertSame([], $kept);
    }

    public function test_cifra_correcta_que_no_esta_en_las_oficiales_queda_como_dudosa(): void
    {
        $kept = $this->service()->verify([
            ['respuesta' => 'R1', 'cita' => 'es de S/ 2.50', 'tipo' => 'cifra', 'problema' => 'Debería ser 1.90.', 'cifra_texto' => '2.50', 'cifra_correcta' => '1.90'],
        ], $this->items());

        $this->assertSame('dudoso', $kept[0]['tipo']);
        $this->assertArrayNotHasKey('despues', $kept[0]);
    }

    public function test_contradiccion_con_cita_real_se_muestra_al_estudiante(): void
    {
        // Mayúsculas y espacios distintos: se toma la cita tal como está en la respuesta
        $kept = $this->service()->verify([
            ['respuesta' => 'R2', 'cita' => 'venderemos  a empresas', 'tipo' => 'contradiccion', 'problema' => 'En el capítulo 1 el público eran los hogares.',
                'contradice' => 'solo venderemos a hogares'],
        ], $this->items(), ['Capítulo 1: El negocio solo venderemos a hogares de Cerro Colorado.']);

        $this->assertSame('contradiccion', $kept[0]['tipo']);
        $this->assertSame('Venderemos a empresas', $kept[0]['cita']);
        $this->assertSame('solo venderemos a hogares', $kept[0]['contradice']);
        $this->assertSame('pendiente', $kept[0]['estado']);
        $this->assertSame(2, $kept[0]['question_id']);
    }

    public function test_pedir_que_se_agregue_informacion_no_es_una_observacion(): void
    {
        $kept = $this->service()->verify([
            ['respuesta' => 'R2', 'cita' => 'Venderemos a empresas', 'tipo' => 'dudoso', 'problema' => 'El precio debe aclarar si incluye IGV o no.'],
            ['respuesta' => 'R2', 'cita' => 'Venderemos a empresas', 'tipo' => 'interpretacion', 'problema' => 'Falta precisar el tipo de empresas.'],
        ], $this->items());

        $this->assertSame([], $kept);
    }

    public function test_se_quitan_las_oraciones_sobre_lo_que_no_se_dijo(): void
    {
        $calculator = new CalculationService();
        $text = 'El precio es de 600 soles por día. No se especifica si el precio incluye el IGV. Se cobra al contado.' . "

" . 'Tampoco se especifica si habrá descuentos.';

        $this->assertSame('El precio es de 600 soles por día. Se cobra al contado.', $calculator->withoutMissingInfoSentences($text));
        $this->assertNull($calculator->withoutMissingInfoSentences('El precio es de 600 soles por día.'));
    }

    public function test_una_cifra_que_no_se_puede_verificar_no_es_observacion(): void
    {
        $kept = $this->service()->verify([
            ['respuesta' => 'R2', 'cita' => 'Venderemos a empresas', 'tipo' => 'dudoso', 'problema' => 'No se adjuntan ni se presentan las cifras oficiales de la encuesta, por lo que no se puede confirmar que esta cifra sea correcta.'],
            ['respuesta' => 'R2', 'cita' => 'Venderemos a empresas', 'tipo' => 'interpretacion', 'problema' => 'Se menciona un estudio sin respaldo.'],
        ], $this->items());

        $this->assertSame([], $kept);
    }

    public function test_una_observacion_que_dice_que_no_hay_error_se_descarta(): void
    {
        $kept = $this->service()->verify([
            ['respuesta' => 'R2', 'cita' => 'Venderemos a empresas', 'tipo' => 'dudoso', 'problema' => 'La suma coincide. No hay error de cifra aquí, así que no se reporta como tal.'],
        ], $this->items());

        $this->assertSame([], $kept);
    }

    public function test_contradiccion_sin_la_otra_frase_real_se_descarta(): void
    {
        // Deducción de la IA (3 % del mercado → no puede haber 40 % de empresas): no hay frase contraria que exista
        $kept = $this->service()->verify([
            ['respuesta' => 'R2', 'cita' => 'Venderemos a empresas', 'tipo' => 'contradiccion', 'problema' => 'Con el 3 % del mercado no se justifica.'],
            ['respuesta' => 'R2', 'cita' => 'Venderemos a empresas', 'tipo' => 'contradiccion', 'problema' => 'x', 'contradice' => 'el mercado objetivo es solo el 3 % de hogares'],
            // La otra frase no puede ser la misma respuesta
            ['respuesta' => 'R2', 'cita' => 'Venderemos a empresas', 'tipo' => 'contradiccion', 'problema' => 'x', 'contradice' => 'empresas de Arequipa'],
        ], $this->items(), ['Capítulo 1: Se captará el 3 % del mercado efectivo.']);

        $this->assertSame([], $kept);
    }

    public function test_si_la_cifra_del_texto_es_la_oficial_no_es_error(): void
    {
        $items = $this->items();
        $items[0]['respuesta'] = 'La demanda objetivo es de 35 472 bidones al año.';
        $items[0]['oficial'] = '- Demanda del mercado objetivo: 739 hogares × 48 bidones = 35 472 bidones al año';

        $kept = $this->service()->verify([
            ['respuesta' => 'R1', 'cita' => 'La demanda objetivo es de 35 472 bidones al año.', 'tipo' => 'cifra', 'problema' => 'Debería ser mayor.', 'cifra_texto' => '35 472', 'cifra_correcta' => '59 088'],
        ], $items);

        $this->assertSame([], $kept);
    }

    public function test_los_numeros_enteros_conservan_sus_ceros(): void
    {
        $method = new \ReflectionMethod(ChapterReviewService::class, 'plainNumber');
        $service = $this->service();

        $this->assertSame('60', $method->invoke($service, 60.0));
        $this->assertSame('100', $method->invoke($service, 100.0));
        $this->assertSame('0.4', $method->invoke($service, 0.4));
        $this->assertSame('2.1619', $method->invoke($service, 2.1619));
    }
}
