<?php

namespace Tests\Unit;

use App\Services\Document\WordIndexService;
use PHPUnit\Framework\TestCase;

/**
 * Índices de tablas y de figuras: las marcas del documento pasan a ser campos de Word.
 */
class WordIndexServiceTest extends TestCase
{
    // Un párrafo como los que escribe PhpWord
    private function paragraph(string ...$texts): string
    {
        $runs = implode('', array_map(fn ($t) => '<w:r><w:rPr><w:b/></w:rPr><w:t xml:space="preserve">' . $t . '</w:t></w:r>', $texts));

        return '<w:p><w:pPr><w:keepNext/></w:pPr>' . $runs . '</w:p>';
    }

    public function test_las_marcas_pasan_a_ser_campos_tc_y_toc(): void
    {
        $s = new WordIndexService();
        $xml = $this->paragraph('Índice')
            . $this->paragraph($s->listMarker('t'))
            . $this->paragraph($s->listMarker('f'))
            . $this->paragraph('Tabla 1', $s->entryMarker('t', 1))
            . $this->paragraph('Tabla 2', $s->entryMarker('t', 2));

        $out = $s->apply($xml, ['t' => [2 => 'Tabla 2. Flujo de caja', 1 => 'Tabla 1. Costos & "gastos"'], 'f' => []]);

        // Ninguna marca queda a la vista
        $this->assertStringNotContainsString('@@IDX', $out);

        // Cada entrada es un campo TC con su texto (escapado, sin comillas que cierren la instrucción)
        $this->assertStringContainsString(' TC "Tabla 1. Costos &amp; &apos;gastos&apos;" \f t \l 1 ', $out);
        $this->assertStringContainsString(' TC "Tabla 2. Flujo de caja" \f t \l 1 ', $out);
        $this->assertStringContainsString('<w:t xml:space="preserve">Tabla 1</w:t>', $out);

        // Índice de tablas con un solo campo TOC, sus entradas en orden; sin figuras no hay índice de figuras
        $this->assertSame(1, substr_count($out, ' TOC \h \z \f t '));
        $this->assertStringContainsString('Índice de tablas', $out);
        $this->assertStringNotContainsString('Índice de figuras', $out);
        $this->assertLessThan(strpos($out, '>Tabla 2. Flujo de caja<'), strpos($out, '>Tabla 1. Costos &amp;'));

        // Campos balanceados: cada begin tiene su end
        $this->assertSame(substr_count($out, 'w:fldCharType="begin"'), substr_count($out, 'w:fldCharType="end"'));

        // El XML sigue bien formado
        $doc = new \DOMDocument();
        $this->assertTrue($doc->loadXML('<w:body xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">' . $out . '</w:body>'));
    }
}
