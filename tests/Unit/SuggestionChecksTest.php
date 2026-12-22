<?php

namespace Tests\Unit;

use App\Services\CalculationService;
use PHPUnit\Framework\TestCase;

class SuggestionChecksTest extends TestCase
{
    private CalculationService $calculator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->calculator = new CalculationService();
    }

    public function test_detecta_informacion_pospuesta(): void
    {
        $this->assertTrue($this->calculator->postponesInformation('Las oportunidades y amenazas serán desarrolladas en el capítulo III, donde se analizarán las condiciones del entorno.'));
        $this->assertTrue($this->calculator->postponesInformation('El mercado objetivo será la fracción del mercado efectivo, definida posteriormente según su capacidad.'));
        $this->assertTrue($this->calculator->postponesInformation('Se paga al contado. El precio definitivo se establecerá en el Plan de Marketing.'));
    }

    public function test_no_marca_respuestas_completas(): void
    {
        $this->assertFalse($this->calculator->postponesInformation('El negocio cobrará al contado, en efectivo o por Yape, el día de la reserva.'));
        $this->assertFalse($this->calculator->postponesInformation('Como se detalló en el capítulo anterior, la casa tiene piscina.'));
        $this->assertFalse($this->calculator->postponesInformation('El precio se definió comparando con otras casas de campo de la carretera.'));
    }

    public function test_quita_la_cifra_repetida_despues_del_calculo(): void
    {
        $result = $this->calculator->resolve('La matriz MEFI arroja un total ponderado de {{0.25*4 + 0.20*4 + 0.15*3 + 0.20*2 + 0.20*1}} = 2.85, superior a 2.50.');
        $this->assertSame('La matriz MEFI arroja un total ponderado de 2.85, superior a 2.50.', $result['text']);
    }

    public function test_no_toca_igualdades_con_otra_cifra(): void
    {
        $result = $this->calculator->resolve('El total es {{2 + 3}} = 5 alquileres; 5 = 50 % de la meta.');
        $this->assertSame('El total es 5 alquileres; 5 = 50 % de la meta.', $result['text']);
    }

    public function test_las_decisiones_del_estudiante_no_se_sugieren(): void
    {
        $plan = new \App\Services\Prompts\BusinessPlanPrompts();

        foreach ([
            '¿Cuáles de esas estrategias son prioritarias y por qué?',
            '¿Cuál es su meta de ventas para el primer año y cómo la distribuirá por mes?',
            '¿Qué supuestos sustentan esa meta de ventas?',
            '¿Quiénes serán los socios o titulares y qué aportará cada uno?',
            '¿En qué orden y en cuánto tiempo realizará cada actividad?',
            '¿Qué tan fácil es que ingresen nuevos competidores al mercado?',
        ] as $question) {
            $this->assertTrue($plan->isFactQuestion($question), $question);
        }
        // Una pregunta que sí puede salir de lo ya dicho
        $this->assertFalse($plan->isFactQuestion('¿Qué recibirá exactamente el cliente?'));
    }

    public function test_la_redaccion_conserva_las_preguntas_del_cuestionario(): void
    {
        $student = '¿Alquilaría una casa de campo para un paseo en grupo? ¿Cuánto pagaría por día? ¿Cada cuánto lo haría?';

        $this->assertCount(3, $this->calculator->missingQuestions($student, 'Este conjunto de preguntas orienta la evaluación de la demanda.'));
        $this->assertSame([], $this->calculator->missingQuestions($student, "El cuestionario incluye: 1. ¿Alquilaría una casa de campo para un paseo en grupo? 2. ¿Cuánto pagaría por día? 3. ¿Cada cuánto lo haría?"));
        // Una sola pregunta es parte de la explicación, no un instrumento
        $this->assertSame([], $this->calculator->missingQuestions('Me pregunté: ¿por qué no hay casas cerca?', 'Texto sin la pregunta.'));
    }

    public function test_quita_frases_pasivas_de_informacion_faltante(): void
    {
        $text = 'Se aplicó una encuesta en Google Forms. No se reporta la realización de una prueba piloto del instrumento.';
        $this->assertSame('Se aplicó una encuesta en Google Forms.', $this->calculator->withoutMissingInfoSentences($text));
        $this->assertSame('El precio es S/ 600.', $this->calculator->withoutMissingInfoSentences('El precio es S/ 600. El horario no ha sido especificado.'));
    }

    public function test_metodo_de_muestreo_no_declarado_es_exageracion(): void
    {
        $student = '90 % de confianza y 10 % de margen de error, con p = 0.5.';
        $this->assertNotEmpty($this->calculator->exaggerations('El proceso se realizará mediante un muestreo probabilístico y una muestra representativa.', $student));
        $this->assertSame([], $this->calculator->exaggerations('El riesgo tiene una probabilidad media.', $student));
        $this->assertSame([], $this->calculator->exaggerations('Se usará un muestreo probabilístico.', 'Haré un muestreo aleatorio por sorteo.'));
    }
}
