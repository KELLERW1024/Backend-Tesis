<?php

namespace App\Services;

use App\Models\PlanNode;
use App\Models\Question;
use App\Models\UserAnswers;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Figuras de contenido (organigrama, flujograma, Canvas, PESTEL…) que acompañan a una respuesta. La IA solo reparte en
 * la estructura de la figura lo que dicen las respuestas; el código verifica que cada elemento salga de ellas y el
 * navegador dibuja la figura. Qué figura lleva cada pregunta lo dice la plantilla (financial_role.figura).
 */
class FigureService
{
    public const TIPOS = ['organigrama', 'flujograma', 'canvas', 'pestel', 'porter', 'gantt', 'foda', 'ishikawa', 'mapa_procesos'];

    private const TITULO = [
        'organigrama' => 'Organigrama de la empresa',
        'flujograma' => 'Flujograma del proceso',
        'canvas' => 'Lienzo del modelo de negocio (Canvas)',
        'pestel' => 'Análisis PESTEL',
        'porter' => 'Cinco Fuerzas de Porter',
        'gantt' => 'Cronograma de actividades',
        'foda' => 'Matriz FODA',
        'ishikawa' => 'Diagrama de causa-efecto (Ishikawa)',
        'mapa_procesos' => 'Mapa de procesos',
    ];

    // Qué devuelve la IA para cada figura (listas vacías si la respuesta no da ese elemento)
    private const FORMATO = [
        'organigrama' => '{"puestos": [{"cargo": "", "personas": 1, "reporta_a": ""}]} — cada puesto que mencionan las respuestas, con cuántas personas lo ocupan (1 si no lo dicen) y el cargo exacto al que reporta ("" para el cargo más alto).',
        'flujograma' => '{"pasos": [{"paso": "", "critico": false}]} — cada etapa del proceso en el orden en que la describen las respuestas; "critico": true solo en la etapa que las respuestas señalan como punto crítico.',
        'canvas' => '{"socios": [], "actividades": [], "recursos": [], "propuesta": [], "relaciones": [], "canales": [], "segmentos": [], "costos": [], "ingresos": []} — los elementos de cada bloque del modelo de negocio.',
        'pestel' => '{"politicos": [], "economicos": [], "sociales": [], "tecnologicos": [], "ambientales": [], "legales": []} — los factores de cada tipo.',
        'porter' => '{"rivalidad": [], "clientes": [], "proveedores": [], "sustitutos": [], "nuevos": []} — lo que dicen las respuestas de cada fuerza (rivalidad entre competidores, poder de los clientes, poder de los proveedores, productos sustitutos, ingreso de nuevos competidores).',
        'gantt' => '{"unidad": "semanas", "actividades": [{"actividad": "", "inicio": 1, "duracion": 1}]} — cada actividad con su duración tal como la dan las respuestas, en una sola unidad (días, semanas o meses); "inicio" es el periodo en que empieza (1 = el primero), según el orden o las fechas que dan las respuestas. Si las respuestas dan los meses por nombre ("en enero", "de enero a diciembre", "en octubre y noviembre"), usa "unidad": "meses", "inicio" = número del mes (enero = 1) y "duracion" = cantidad de meses (de enero a diciembre = 12). Omite las actividades sin duración ni meses.',
        'foda' => '{"fortalezas": [], "debilidades": [], "oportunidades": [], "amenazas": []} — cada factor que mencionan las respuestas.',
        'ishikawa' => '{"efecto": "", "categorias": [{"categoria": "", "causas": []}]} — el problema (efecto) y las causas agrupadas en las categorías que usan las respuestas.',
        'mapa_procesos' => '{"estrategicos": [], "operativos": [], "apoyo": []} — los procesos de cada tipo.',
    ];

    // Mínimo de contenido para que la figura sirva
    private const MINIMO = ['organigrama' => 2, 'flujograma' => 3, 'canvas' => 5, 'pestel' => 3, 'porter' => 3, 'gantt' => 2, 'foda' => 3, 'ishikawa' => 2, 'mapa_procesos' => 2];

    // Figuras que reúnen las respuestas de varios apartados hermanos (los bloques del Canvas, los factores PESTEL,
    // las fuerzas de Porter): se toman todas las respuestas del apartado padre
    private const DEL_APARTADO_PADRE = ['canvas' => '/canvas/iu', 'pestel' => '/pestel/iu', 'porter' => '/porter/iu'];

    private const COINCIDENCIA_MINIMA = 0.7;
    private const MAX_ELEMENTOS = 8;
    private const MAX_PALABRAS = 14;

    private const PALABRAS_COMUNES = ['para', 'como', 'esta', 'este', 'estos', 'estas', 'sobre', 'entre', 'desde', 'hasta', 'cada', 'mediante', 'segun', 'tambien', 'donde', 'cual', 'cuales', 'puede', 'pueden'];

    public function __construct(private OpenAIService $openAI)
    {
    }

    /**
     * La figura de la pregunta, con el texto que se va a guardar como su respuesta. Null si la pregunta no lleva
     * figura, si las respuestas no dan contenido suficiente o si algo falla (la respuesta se guarda sin figura).
     *
     * @return array{tipo: string, titulo: string, nota: string, datos: array}|null
     */
    public function build(int $conversationId, ?Question $question, string $currentText): ?array
    {
        $type = $question?->financial_role['figura'] ?? null;
        if (!in_array($type, self::TIPOS, true) || trim($currentText) === '') {
            return null;
        }

        try {
            $texts = $this->sourceTexts($conversationId, $question, $currentText);
            $source = implode("\n", array_column($texts, 'respuesta'));
            $result = $this->openAI->json($this->prompt($type, $texts), ['model' => config('services.openai.figure_model', 'gpt-4.1-mini'), 'temperature' => 0]);
            $data = $this->verify($type, (array) ($result ?? []), $source);
            if ($data === null) {
                Log::info('FIGURA SIN CONTENIDO SUFICIENTE', ['question_id' => $question->id, 'tipo' => $type]);

                return null;
            }

            return [
                'tipo' => $type,
                'titulo' => self::TITULO[$type],
                'nota' => 'Elaboración propia con base en la información del plan.',
                'datos' => $data,
            ];
        } catch (\Throwable $e) {
            Log::warning('No se pudo armar la figura: ' . $e->getMessage(), ['question_id' => $question->id, 'tipo' => $type]);

            return null;
        }
    }

    // Respuestas que alimentan la figura: las del apartado (o del apartado padre), con la de esta pregunta tal como
    // se va a guardar
    private function sourceTexts(int $conversationId, Question $question, string $currentText): array
    {
        $nodeIds = [$question->plan_node_id];
        $type = $question->financial_role['figura'];
        if (isset(self::DEL_APARTADO_PADRE[$type])) {
            $parent = PlanNode::find(PlanNode::whereKey($question->plan_node_id)->value('parent_id'));
            if ($parent && preg_match(self::DEL_APARTADO_PADRE[$type], (string) $parent->titulo)) {
                $nodeIds = $this->descendants($parent->id);
            }
        }

        $questions = Question::whereIn('plan_node_id', $nodeIds)->orderBy('plan_node_id')->orderBy('order_index')->orderBy('id')->get(['id', 'question_text']);
        $answers = UserAnswers::where('conversation_id', $conversationId)->whereIn('question_id', $questions->pluck('id'))->pluck('answer_text', 'question_id');

        $texts = [];
        foreach ($questions as $q) {
            $text = $q->id === $question->id ? $currentText : (string) ($answers[$q->id] ?? '');
            if (trim($text) !== '') {
                $texts[] = ['pregunta' => $q->question_text, 'respuesta' => $text];
            }
        }

        return $texts;
    }

    private function descendants(int $nodeId): array
    {
        $ids = [$nodeId];
        $level = [$nodeId];
        while ($level) {
            $level = PlanNode::whereIn('parent_id', $level)->pluck('id')->all();
            $ids = [...$ids, ...$level];
        }

        return $ids;
    }

    private function prompt(string $type, array $texts): string
    {
        $answers = implode("\n\n", array_map(fn ($t) => "PREGUNTA: {$t['pregunta']}\nRESPUESTA: {$t['respuesta']}", $texts));
        $format = self::FORMATO[$type];
        $title = self::TITULO[$type];

        return <<<PROMPT
Reparte en la figura «{$title}» lo que dicen estas respuestas de una tesis. No agregues, no completes ni inventes nada: cada elemento debe copiar las palabras de las respuestas, acortado a una frase breve (máximo 10 palabras) sin cambiar las palabras que quedan. Si las respuestas no dan un elemento, déjalo vacío.

{$answers}

Devuelve solo este JSON: {$format}
PROMPT;
    }

    /**
     * Deja solo lo que sale de las respuestas (la mayoría de las palabras con contenido de cada elemento están en
     * ellas, y sus cifras también). Null si no queda contenido suficiente para la figura.
     */
    public function verify(string $type, array $result, string $source): ?array
    {
        $words = array_flip($this->words($source));
        $calculator = app(CalculationService::class);
        $clean = function ($item) use ($words, $calculator, $source): ?string {
            $item = trim(preg_replace('/\s+/u', ' ', (string) $item), " .;,-");
            $parts = preg_split('/\s+/u', $item);
            if (count($parts) > self::MAX_PALABRAS) {
                $item = implode(' ', array_slice($parts, 0, self::MAX_PALABRAS)) . '…';
            }
            $content = $this->words($item);
            if ($item === '' || !$content) {
                return null;
            }
            $found = count(array_filter($content, fn ($w) => isset($words[$w])));
            if ($found / count($content) < self::COINCIDENCIA_MINIMA || $calculator->untracedFigures($item, $source)) {
                return null;
            }

            return mb_strtoupper(mb_substr($item, 0, 1)) . mb_substr($item, 1);
        };
        $list = fn ($items) => array_values(array_slice(array_unique(array_filter(array_map($clean, (array) $items))), 0, self::MAX_ELEMENTOS));

        switch ($type) {
            case 'organigrama':
                $posts = [];
                foreach ((array) ($result['puestos'] ?? []) as $post) {
                    $cargo = $clean($post['cargo'] ?? '');
                    if ($cargo !== null && !isset($posts[mb_strtolower($cargo)])) {
                        $people = (int) ($post['personas'] ?? 1);
                        $posts[mb_strtolower($cargo)] = ['cargo' => $cargo, 'personas' => $people >= 1 && $people <= 50 ? $people : 1, 'reporta_a' => (string) ($post['reporta_a'] ?? '')];
                    }
                }
                // El jefe debe ser otro puesto de la lista; si no, el puesto queda arriba
                foreach ($posts as $key => $post) {
                    $boss = mb_strtolower(trim($post['reporta_a']));
                    $posts[$key]['reporta_a'] = isset($posts[$boss]) && $boss !== $key ? $posts[$boss]['cargo'] : '';
                }
                $data = ['puestos' => array_values(array_slice($posts, 0, 12))];
                $count = count($data['puestos']);
                break;

            case 'flujograma':
                $steps = [];
                foreach ((array) ($result['pasos'] ?? []) as $step) {
                    $text = $clean(is_array($step) ? ($step['paso'] ?? '') : $step);
                    if ($text !== null) {
                        $steps[] = ['paso' => $text, 'critico' => is_array($step) && !empty($step['critico'])];
                    }
                }
                $data = ['pasos' => array_slice($steps, 0, 10)];
                $count = count($data['pasos']);
                break;

            case 'gantt':
                $activities = [];
                $unit = mb_strtolower((string) ($result['unidad'] ?? ''));
                foreach ((array) ($result['actividades'] ?? []) as $activity) {
                    $name = $clean($activity['actividad'] ?? '');
                    $start = (int) ($activity['inicio'] ?? 0);
                    $length = (float) ($activity['duracion'] ?? 0);
                    // La duración la da la respuesta; el inicio sale del orden (no se verifica como cifra). Con meses por
                    // nombre ("de enero a diciembre", "en octubre y noviembre"), el mes de inicio y el de fin deben estar
                    // en las respuestas
                    $traced = $calculator->appearsIn($length, $source)
                        || ($unit === 'meses' && $this->monthsInSource($start, (int) $length, $source));
                    if ($name !== null && $start >= 1 && $start <= 60 && $length > 0 && $length <= 60 && $traced) {
                        $activities[] = ['actividad' => $name, 'inicio' => $start, 'duracion' => $length];
                    }
                }
                $data = ['unidad' => in_array($unit, ['dias', 'días', 'semanas', 'meses'], true) ? $unit : 'semanas', 'actividades' => array_slice($activities, 0, 15)];
                $count = count($data['actividades']);
                break;

            case 'ishikawa':
                $categories = [];
                foreach ((array) ($result['categorias'] ?? []) as $category) {
                    $name = trim((string) ($category['categoria'] ?? ''));
                    $causes = $list($category['causas'] ?? []);
                    if ($name !== '' && $causes) {
                        $categories[] = ['categoria' => mb_substr($name, 0, 40), 'causas' => array_slice($causes, 0, 5)];
                    }
                }
                $data = ['efecto' => $clean($result['efecto'] ?? '') ?? '', 'categorias' => array_slice($categories, 0, 6)];
                $count = $data['efecto'] !== '' ? count($data['categorias']) : 0;
                break;

            default:
                $keys = array_keys(json_decode(explode(' — ', self::FORMATO[$type])[0], true));
                $data = [];
                foreach ($keys as $key) {
                    $data[$key] = $list($result[$key] ?? []);
                }
                $count = count(array_filter($data));
        }

        return $count >= self::MINIMO[$type] ? $data : null;
    }

    private const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'setiembre', 'octubre', 'noviembre', 'diciembre'];

    // ¿Las respuestas nombran el mes en que empieza la actividad y el mes en que termina? (inicio 1 = enero)
    private function monthsInSource(int $start, int $length, string $source): bool
    {
        $end = $start + $length - 1;
        if ($start < 1 || $length < 1 || $end > 12) {
            return false;
        }
        $plain = str_replace('septiembre', 'setiembre', mb_strtolower(Str::ascii($source)));
        $named = fn (int $month) => (bool) preg_match('/\b' . self::MESES[$month - 1] . '\b/u', $plain);

        return $named($start) && $named($end);
    }

    private function words(string $text): array
    {
        preg_match_all('/\p{L}{4,}/u', mb_strtolower(Str::ascii($text)), $matches);

        return array_values(array_diff(array_unique($matches[0]), self::PALABRAS_COMUNES));
    }
}
