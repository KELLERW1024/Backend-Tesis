<?php

namespace App\Services\Document;

class WordIndexService
{
    public const TABLAS = 't';
    public const FIGURAS = 'f';

    private const TITULOS = [self::TABLAS => 'Índice de tablas', self::FIGURAS => 'Índice de figuras'];

    private const TAB_PAGINA = 9026;

    public function entryMarker(string $kind, int $number): string
    {
        return "@@IDX-TC-{$kind}-{$number}@@";
    }

    public function listMarker(string $kind): string
    {
        return "@@IDX-LIST-{$kind}@@";
    }

    /**
     * @param array<string, array<int, string>> $entries [tipo => [número => "Tabla 1. Título"]]
     */
    public function apply(string $xml, array $entries): string
    {
        // Entradas: la marca (su run completo) pasa a ser un campo TC
        $xml = preg_replace_callback(
            '/<w:r>(?:(?!<\/w:r>).)*?@@IDX-TC-([tf])-(\d+)@@(?:(?!<\/w:r>).)*?<\/w:r>/su',
            fn ($m) => isset($entries[$m[1]][(int) $m[2]]) ? $this->tcField($entries[$m[1]][(int) $m[2]], $m[1]) : '',
            $xml
        ) ?? $xml;

        // Índices: el párrafo de la marca pasa a ser el título y la lista (o nada, si no hay entradas)
        return preg_replace_callback(
            '/<w:p[ >](?:(?!<w:p[ >]).)*?@@IDX-LIST-([tf])@@(?:(?!<w:p[ >]).)*?<\/w:p>/su',
            fn ($m) => $this->indexBlock($m[1], $entries[$m[1]] ?? []),
            $xml
        ) ?? $xml;
    }

    // Reemplaza las marcas dentro del .docx ya guardado
    public function applyToFile(string $path, array $entries): void
    {
        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            throw new \RuntimeException('No se pudo abrir el documento para agregar los índices.');
        }

        $xml = $zip->getFromName('word/document.xml');
        if ($xml !== false) {
            $zip->addFromString('word/document.xml', $this->apply($xml, $entries));
        }
        $zip->close();
    }

    private function tcField(string $text, string $kind): string
    {
        // En la instrucción del campo, las comillas del título cerrarían el texto
        $text = $this->xml(str_replace('"', "'", $text));

        return '<w:r><w:fldChar w:fldCharType="begin"/></w:r>'
            . '<w:r><w:instrText xml:space="preserve"> TC "' . $text . '" \f ' . $kind . ' \l 1 </w:instrText></w:r>'
            . '<w:r><w:fldChar w:fldCharType="end"/></w:r>';
    }

    private function indexBlock(string $kind, array $entries): string
    {
        if (!$entries) {
            return '';
        }
        ksort($entries);
        $entries = array_values($entries);

        $font = '<w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:sz w:val="22"/></w:rPr>';
        $title = '<w:p><w:pPr><w:pageBreakBefore/><w:spacing w:after="240"/><w:jc w:val="center"/></w:pPr>'
            . '<w:r><w:rPr><w:rFonts w:ascii="Arial" w:hAnsi="Arial" w:cs="Arial"/><w:b/><w:sz w:val="22"/></w:rPr>'
            . '<w:t xml:space="preserve">' . self::TITULOS[$kind] . '</w:t></w:r></w:p>';

        $paragraphs = '';
        $last = count($entries) - 1;
        foreach ($entries as $i => $entry) {
            $runs = $i === 0
                ? '<w:r><w:fldChar w:fldCharType="begin"/></w:r>'
                    . '<w:r><w:instrText xml:space="preserve"> TOC \h \z \f ' . $kind . ' </w:instrText></w:r>'
                    . '<w:r><w:fldChar w:fldCharType="separate"/></w:r>'
                : '';
            $runs .= '<w:r>' . $font . '<w:t xml:space="preserve">' . $this->xml($entry) . '</w:t></w:r>';
            if ($i === $last) {
                $runs .= '<w:r><w:fldChar w:fldCharType="end"/></w:r>';
            }

            $paragraphs .= '<w:p><w:pPr><w:tabs><w:tab w:val="right" w:leader="dot" w:pos="' . self::TAB_PAGINA . '"/></w:tabs>'
                . '<w:spacing w:after="120"/></w:pPr>' . $runs . '</w:p>';
        }

        return $title . $paragraphs;
    }

    private function xml(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
