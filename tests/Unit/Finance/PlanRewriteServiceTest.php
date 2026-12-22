<?php

namespace Tests\Unit\Finance;

use App\Services\CalculationService;
use App\Services\Modification\PlanChangeService;
use App\Services\Modification\PlanRewriteService;
use App\Services\OpenAIService;
use PHPUnit\Framework\TestCase;

/**
 * Modificar respuesta, paso 2 (la parte de código): oraciones y verificación de cada corrección.
 */
class PlanRewriteServiceTest extends TestCase
{
    private function service(): PlanRewriteService
    {
        $change = (new \ReflectionClass(PlanChangeService::class))->newInstanceWithoutConstructor();
        // mentions() usa la calculadora del servicio de cambios
        (new \ReflectionProperty(PlanChangeService::class, 'calculator'))->setValue($change, new CalculationService());

        return new PlanRewriteService($this->createMock(OpenAIService::class), new CalculationService(), $change);
    }

    public function test_parte_en_oraciones_y_vuelve_a_unir_igual(): void
    {
        $text = "El precio es de S/ 6.50 por vaso. Se atiende de 8 a. m. a 6 p. m. en el local.\n\nLa meta es de 1 560 vasos (Pérez, 2023). ¿Es suficiente? Sí.";
        $s = $this->service();
        $parts = $s->split($text);

        $this->assertSame($text, $s->join($parts, []));
        $this->assertSame([
            1 => 'El precio es de S/ 6.50 por vaso.',
            2 => 'Se atiende de 8 a. m. a 6 p. m. en el local.',
            3 => 'La meta es de 1 560 vasos (Pérez, 2023).',
            4 => '¿Es suficiente?',
            5 => 'Sí.',
        ], $s->numbered($parts));

        // Solo cambia la oración 1; los saltos de párrafo y lo demás quedan igual
        $this->assertSame(str_replace('S/ 6.50', 'S/ 7.00', $text), $s->join($parts, [1 => 'El precio es de S/ 7.00 por vaso.']));
    }

    private function check(string $old, string $new): array
    {
        $search = ['cifras' => [6.0, 1069.0], 'textos' => []];
        $now = "- Vaso de jugo, precio: 7\n- Punto de equilibrio: 832 vasos al mes (S/ 5 824.00 en ventas al mes).";

        return $this->service()->check(['oraciones' => [['n' => 1, 'nueva' => $new]]], [1], [1 => $old], $now, $search, $now);
    }

    public function test_acepta_una_correccion_correcta(): void
    {
        [$ok, $problems] = $this->check(
            'Se necesitan 1 069 vasos al mes a S/ 6 cada uno, según Pérez (2023).',
            'Se necesitan 832 vasos al mes a S/ 7 cada uno, según Pérez (2023).'
        );

        $this->assertSame([], $problems);
        $this->assertSame([1 => 'Se necesitan 832 vasos al mes a S/ 7 cada uno, según Pérez (2023).'], $ok);
    }

    public function test_rechaza_cita_perdida_cifra_inventada_y_valor_anterior(): void
    {
        [, $p1] = $this->check('El precio de S/ 6 es competitivo (Pérez, 2023).', 'El precio de S/ 7 es competitivo.');
        $this->assertStringContainsString('se perdió la cita (Pérez, 2023)', $p1[0]);

        [, $p2] = $this->check('Se necesitan 1 069 vasos al mes.', 'Se necesitan 845 vasos al mes.');
        $this->assertStringContainsString('cifras que no están', $p2[0]);

        [, $p3] = $this->check('Se necesitan 1 069 vasos a S/ 6.', 'Se necesitan 832 vasos a S/ 6.');
        $this->assertStringContainsString('valor anterior (6)', $p3[0]);

        // Un dato que no cambió (la encuesta: entre S/ 5 y S/ 7) no se puede tocar para que cuadre
        [, $p4] = $this->check('El 64 % pagaría entre S/ 5 y S/ 7, y el precio de S/ 6 está dentro.', 'El 64 % pagaría hasta S/ 7, y el precio de S/ 7 está dentro.');
        $this->assertStringContainsString('cambió o quitó datos que no cambiaron (5)', $p4[0]);

        // No delata el cambio
        [, $p5] = $this->check('El precio de S/ 6 es accesible.', 'El nuevo precio de S/ 7 es accesible.');
        $this->assertStringContainsString('menciona que hubo un cambio («nuevo»)', $p5[0]);

        // "6 meses" no es el precio anterior
        [$ok] = $this->check('Durante 6 meses se venden vasos a S/ 6.', 'Durante 6 meses se venden vasos a S/ 7.');
        $this->assertCount(1, $ok);

        // Si la IA no devuelve una oración que escribe un valor anterior, es un problema (no se cambia)
        $search = ['cifras' => [6.0], 'textos' => []];
        $res = $this->service()->check(['oraciones' => []], [1], [1 => 'El vaso cuesta S/ 6.'], '', $search, '');
        $this->assertSame([], $res[0]);
        $this->assertCount(1, $res[1]);

        // Si no escribe ningún valor anterior, no necesitaba cambio: ni se cambia ni queda "para revisar"
        $res = $this->service()->check(['oraciones' => []], [1], [1 => 'La meta anual es de 16 380 vasos.'], '', $search, '');
        $this->assertSame([[], []], $res);
    }

    // Mercado potencial 12 000 → 15 000, con la población de estudio también en 12 000 (no cambió)
    public function test_una_cifra_que_tambien_es_un_dato_que_no_cambio_no_se_corrige_sola(): void
    {
        $same = [['dato' => 'poblacion', 'valor' => 12000.0]];
        $s = $this->service();

        $this->assertSame($same[0], $s->ambiguousLost('La población asciende a 12 000 estudiantes.', 'La población asciende a 15 000 estudiantes.', $same));
        $this->assertNull($s->ambiguousLost('La población asciende a 12 000 estudiantes.', 'La población asciende a 12 000 estudiantes matriculados.', $same));
    }
}
