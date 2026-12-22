<?php

namespace Tests\Feature;

use App\Services\ConversationService;
use App\Services\OpenAIService;
use Tests\TestCase;

/**
 * "Modificar respuesta": si el estudiante escribe en sus palabras (primera persona), se guarda redactado en lenguaje
 * académico con las mismas cifras; si la redacción cambia una cifra o falla, se guarda su texto tal cual.
 */
class ModificationAcademicTextTest extends TestCase
{
    private const TEXTO = 'Mis amigos siempre me piden prestada la casa. En la encuesta que hice en noviembre de 2026 a 70 personas, el 80 % dijo que alquilaría una casa de campo.';

    private function withRedaction(?string $redacted): ConversationService
    {
        $ai = $this->createMock(OpenAIService::class);
        $ai->method('json')->willReturnCallback(function () use ($redacted) {
            if ($redacted === null) {
                throw new \RuntimeException('sin saldo');
            }

            return ['resp' => $redacted];
        });
        $this->app->instance(OpenAIService::class, $ai);

        return app(ConversationService::class);
    }

    public function test_un_texto_en_primera_persona_se_guarda_redactado(): void
    {
        $redacted = 'Los conocidos del titular solicitan con frecuencia la casa. En una encuesta aplicada en noviembre de 2026 a 70 personas, el 80 % manifestó que alquilaría una casa de campo.';

        $this->assertSame($redacted, $this->withRedaction($redacted)->academicText(1, 0, self::TEXTO));
    }

    public function test_si_la_redaccion_cambia_una_cifra_o_falla_se_guarda_el_texto_del_estudiante(): void
    {
        // Cambia 70 por 75
        $this->assertSame(self::TEXTO, $this->withRedaction('En una encuesta de noviembre de 2026 a 75 personas, el 80 % alquilaría una casa de campo.')->academicText(1, 0, self::TEXTO));
        // Sin respuesta de la IA (por ejemplo, sin saldo)
        $this->assertSame(self::TEXTO, $this->withRedaction(null)->academicText(1, 0, self::TEXTO));
    }

    public function test_un_texto_ya_redactado_no_se_vuelve_a_redactar(): void
    {
        $academic = 'La evidencia proviene de la demanda observada entre conocidos y en grupos de Facebook de Iquitos.';

        // Si se llamara a la IA, devolvería otra cosa
        $this->assertSame($academic, $this->withRedaction('otro texto')->academicText(1, 0, $academic));
    }
}
