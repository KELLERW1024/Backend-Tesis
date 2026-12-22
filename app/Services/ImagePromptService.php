<?php

namespace App\Services;

use App\Models\PlanNode;
use App\Models\Question;
use App\Models\ThesisContext;

/**
 * Instrucción para el generador de imágenes (FLUX en Replicate), armada en el código sin IA: el tipo de imagen sale
 * de la pregunta (logo, afiche o escena), el contexto de los datos registrados del plan (nombre, producto, ubicación)
 * y el tema solo del núcleo de la respuesta. Antes se enviaba la respuesta académica completa y la imagen salía vaga.
 * En inglés, que es como FLUX entiende mejor; los datos del plan van tal como los escribió el estudiante.
 */
class ImagePromptService
{
    private const SIN_TEXTO = 'No text, no letters, no numbers, no signs, no logos, no watermarks, no captions.';

    public function build(int $conversationId, ?Question $question, string $replyText): string
    {
        $data = (array) (ThesisContext::where('conversation_id', $conversationId)->value('assistant_context') ?? []);
        if (is_string($data)) {
            $data = (array) json_decode($data, true);
        }
        $value = fn (string ...$keys) => collect($keys)->map(fn ($k) => trim((string) ($data[$k] ?? '')))->first(fn ($v) => $v !== '') ?? '';

        $name = $this->short($value('nombre_negocio', 'nombre_empresa'), 60);
        $offer = $this->short($value('producto_servicio', 'rubro_empresa', 'actividad_principal'), 160);
        // Solo el lugar ("carretera Iquitos–Nauta, Iquitos"), sin el alcance que a veces lo acompaña
        $place = $this->short(trim(explode(';', $value('ubicacion_alcance', 'alcance_estudio'))[0]), 80);
        $topic = trim((string) PlanNode::whereKey($question?->plan_node_id)->value('titulo') . ': ' . $question?->question_text, ': ');
        $core = $this->short($this->firstSentences($replyText), 220);
        $business = trim(($offer !== '' ? "a business that offers {$offer}" : 'a small business') . ($place !== '' ? ", located in {$place}" : ''));

        $kind = mb_strtolower(\Illuminate\Support\Str::ascii($topic));

        // Logo: el único caso en que se pide texto (el nombre del negocio, tal cual)
        if ($name !== '' && preg_match('/\blogo|nombre comercial|marca|identidad (corporativa|visual)|identificacion de la empresa/u', $kind)) {
            return "Minimal flat vector logo for {$business}. The logo shows a simple icon related to the business and the name \"{$name}\" written exactly like that, "
                . 'in a clean sans-serif font. Two or three colors, centered on a plain white background, professional and modern. No other text.';
        }

        if (preg_match('/promoci|publicidad|anuncio|afiche|campana|redes sociales/u', $kind)) {
            return "Advertising image for social media for {$business}. It shows: {$core}. "
                . 'Attractive, clean and modern composition, bright natural light, realistic photo style. ' . self::SIN_TEXTO;
        }

        // Escena: el negocio mismo en uso, en su lugar; la respuesta solo orienta qué parte mostrar (en temas
        // abstractos, como la misión, la imagen sigue siendo el negocio y no una ilustración del texto)
        return "Realistic professional photograph of {$business}, showing the place and people using the product or service in a real setting. "
            . "Focus on what this part of the plan describes: {$core} "
            . 'Natural light, documentary style. Not an infographic, not a diagram, not a presentation. ' . self::SIN_TEXTO;
    }

    // Las dos primeras oraciones: el núcleo de la respuesta, sin el desarrollo académico
    private function firstSentences(string $text): string
    {
        $sentences = preg_split('/(?<=[.!?])\s+/u', trim(preg_replace('/\s+/u', ' ', $text)));

        return implode(' ', array_slice(array_filter($sentences), 0, 2));
    }

    private function short(string $text, int $max): string
    {
        $text = trim(preg_replace('/\s+/u', ' ', $text));

        return mb_strlen($text) > $max ? rtrim(mb_substr($text, 0, $max), ' ,;') . '…' : $text;
    }
}
