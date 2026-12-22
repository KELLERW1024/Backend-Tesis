<?php

namespace Tests\Unit;

use App\Services\ReferenceService;
use PHPUnit\Framework\TestCase;

/**
 * Referencias: la misma obra escrita de dos formas es una sola, y una cifra atribuida a una institución sin su
 * referencia se avisa (revisión del Word, SP12-09). Sin BD ni IA.
 */
class ReferenceChecksTest extends TestCase
{
    private const INEI = 'Instituto Nacional de Estadística e Informática';

    public function test_misma_obra_con_otro_titulo(): void
    {
        $s = new ReferenceService();
        $censo = ['authors' => [self::INEI], 'year' => '2017', 'title' => 'Censo Nacional de Población y Vivienda 2017'];

        $this->assertTrue($s->sameWork($censo, ['authors' => [self::INEI], 'year' => '2017', 'title' => 'Censo Nacional 2017']));
        $this->assertTrue($s->sameWork($censo, ['authors' => [self::INEI], 'year' => '2017', 'title' => 'Censo Nacional de Población y Vivienda']));
        // Otra obra del mismo autor y año, otro año u otro autor: no
        $this->assertFalse($s->sameWork($censo, ['authors' => [self::INEI], 'year' => '2017', 'title' => 'Perú: Perfil Sociodemográfico']));
        $this->assertFalse($s->sameWork($censo, ['authors' => [self::INEI], 'year' => '2007', 'title' => 'Censo Nacional de Población y Vivienda']));
        $this->assertFalse($s->sameWork($censo, ['authors' => ['MINSA'], 'year' => '2017', 'title' => 'Censo Nacional']));
    }

    public function test_cifra_atribuida_sin_referencia(): void
    {
        $s = new ReferenceService();
        $bcrp = 'Las proyecciones considerarán una inflación anual del 2 %, que corresponde a la meta establecida por el Banco Central de Reserva del Perú (BCRP).';
        $inei = 'La tasa de crecimiento es del 1 % al año, basada en el crecimiento poblacional de Loreto según datos del Instituto Nacional de Estadística e Informática (INEI).';

        $this->assertSame(['BCRP'], $s->unreferencedAttributions($bcrp, []));
        $this->assertSame(['INEI'], $s->unreferencedAttributions($inei, []));
        // Con la referencia registrada, no hay aviso
        $this->assertSame([], $s->unreferencedAttributions($inei, [['authors' => [self::INEI . ' (INEI)'], 'in_text_citation' => '(INEI, 2017)']]));
        // Siglas que no son fuentes, o sin cifra: no hay aviso
        $this->assertSame([], $s->unreferencedAttributions('Según el régimen, el IGV es 18 % y el VAN es S/ 75 038.97.', []));
        $this->assertSame([], $s->unreferencedAttributions('El RUC se tramita en la SUNAT.', []));
    }
}
