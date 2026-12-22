<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\PlanNode;
use App\Models\Question;
use App\Services\Prompts\PlanPromptResolver;
use App\Services\Prompts\PlanPrompts;

class AnswerValidationService
{
    private const COHERENCE_MAX_CHARS = 4000;

    public function __construct(
        protected PromptService $promptService,
        protected OpenAIService $openAIService,
        protected ThesisContextService $thesisContextService,
        protected ConversationService $conversationService,
        protected PlanPromptResolver $planPromptResolver,
        protected CalculationService $calculationService,
    ) {}

    /**
     * @param array $data
     * @return array{
     *     valid: bool,
     *     inconsistent: bool,
     *     result: array,
     *     plan_prompts: PlanPrompts,
     *     section_node: ?PlanNode,
     *     parent_node: ?PlanNode,
     *     objective: ?string,
     *     history: array
     * }
     */
    // $sourcesText: fuentes que el tesista agregó con "Agregar fuentes" (respaldan sus datos externos; no son adjuntos)
    public function validate(Conversation $conversation, array $data, string $documentContent = '', string $imageContent = '', string $sourcesText = ''): array
    {
        $planPrompts = $this->planPromptResolver->forConversation($conversation);

        $sectionNode = PlanNode::find(Question::find($data['idQuestion'])?->plan_node_id);
        $parentNode = $sectionNode;
        while ($parentNode && $parentNode->parent_id !== null) {
            $parentNode = $parentNode->parent;
        }

        $objective = $parentNode?->objective ?? $sectionNode?->objective;
        // El capítulo en curso: el resumen de cada respuesta anterior y las 2 últimas completas
        // (en el capítulo 1, también el diagnóstico)
        $history = $this->conversationService->chapterHistory($conversation->id, (int) $data['idQuestion']);

        // 0. ¿Las operaciones que escribió el estudiante están bien calculadas? (sin IA)
        $mistakes = $this->calculationService->checkStatedResults((string) ($data['response'] ?? ''));

        if (!empty($mistakes)) {
            $feedback = $this->calculationFeedback($mistakes);

            return [
                'valid' => false,
                'inconsistent' => false,
                'result' => ['is_valid' => false, 'score' => 0, 'feedback' => $feedback, 'message' => $feedback],
                'plan_prompts' => $planPrompts,
                'section_node' => $sectionNode,
                'parent_node' => $parentNode,
                'objective' => $objective,
                'history' => $history,
            ];
        }
        // 1. ¿Responde a la pregunta?
        $prompt = $this->promptService->buildValidationPrompt($planPrompts, [
            ...$data,
            'file_content' => $documentContent,
            'image_content' => $imageContent,
            'sources' => $sourcesText,
            'objective' => $objective,
            'history' => $history,
            'structure' => $this->thesisContextService->structureText($conversation->id),
            // Indicación de la pregunta: dice qué se pide y si la respuesta puede ser una propuesta del sistema
            'detail' => (string) Question::whereKey((int) $data['idQuestion'])->value('question_detail'),
            // Valores de referencia del cálculo (tasas, régimen…): un "no sé" en un dato técnico es una directiva válida
            'references' => $this->references($conversation->id, (int) $data['idQuestion']),
            // Sus cifras entran al cálculo financiero: un rango o un "a veces" no se pueden calcular
            'feeds_engine' => !empty(Question::find((int) $data['idQuestion'])?->financial_role['extrae']),
            // Lo que se responde en otra pregunta del mismo apartado no se exige en esta
            'sibling_questions' => Question::where('plan_node_id', $sectionNode?->id)
                ->where('id', '!=', (int) $data['idQuestion'])
                ->orderBy('id')
                ->pluck('question_text')
                ->all(),
        ]);

        $result = $this->openAIService->json($prompt, ['model' => config('services.openai.validation_model')]) ?? [];

        // Un adjunto que no corresponde al proyecto invalida la respuesta aunque el texto esté bien
        $hasAttachments = trim($documentContent) !== '' || trim($imageContent) !== '';
        if ($hasAttachments && ($result['attachments_relevant'] ?? true) === false) {
            $result['is_valid'] = false;
            $result['feedback'] = trim($result['attachments_feedback'] ?? '') !== ''
                ? $result['attachments_feedback']
                : 'Revisa los archivos adjuntos: no corresponden a tu proyecto.';
        }

        // 2. ¿Contradice lo registrado antes?
        //    Se revisa también el texto extraído de la imagen y del documento adjuntos
        //    Solo si la respuesta pasó el paso 1: si no, el estudiante debe corregirla igual y la coherencia se
        //    revisa cuando la vuelva a validar (evita una llamada a la IA en cada respuesta rechazada)
        $context = empty($result['is_valid']) ? ['is_inconsistent' => false] : $this->thesisContextService->validateResponseAgainstContext(
            $conversation->id,
            $this->textForCoherence($data['response'] ?? '', $documentContent, $imageContent),
            (int) $data['idQuestion']
        );
        $inconsistent = (bool) ($context['is_inconsistent'] ?? false);
        $result['coherence_reason'] = $inconsistent ? (string) ($context['motivo'] ?? '') : '';

        return [
            'valid' => !empty($result['is_valid']) && !$inconsistent,
            'inconsistent' => $inconsistent,
            'result' => $result,
            'plan_prompts' => $planPrompts,
            'section_node' => $sectionNode,
            'parent_node' => $parentNode,
            'objective' => $objective,
            'history' => $history,
        ];
    }

    // Valores de referencia del cálculo financiero para una pregunta que le aporta datos (null si no hay)
    private function references(int $conversationId, int $questionId): ?string
    {
        $extracts = (array) (Question::find($questionId)?->financial_role['extrae'] ?? []);
        if (!$extracts) {
            return null;
        }
        try {
            return app(\App\Services\Finance\FinancialResultsService::class)->assistantGuidance($conversationId, $extracts);
        } catch (\Throwable $e) {
            return null;
        }
    }

    // "Revisa el cálculo de tu respuesta: 6 × 22 da 132, no 140."
    private function calculationFeedback(array $mistakes): string
    {
        $items = array_map(fn ($m) => "{$m['operation']} da {$m['correct']}, no {$m['stated']}", $mistakes);
        $title = count($items) === 1 ? 'Revisa el cálculo de tu respuesta: ' : 'Revisa los cálculos de tu respuesta: ';

        return $title . implode('; ', $items) . '.';
    }
    // Texto del tesista y de sus adjuntos, con etiquetas, recortado para no exceder el prompt
    private function textForCoherence(string $response, string $documentContent, string $imageContent): string
    {
        $parts = [];

        if (trim($response) !== '') {
            $parts[] = ConversationService::LABEL_RESPUESTA . "\n" . trim($response);
        }

        if (trim($imageContent) !== '') {
            $parts[] = ConversationService::LABEL_IMAGEN . "\n" . trim($imageContent);
        }

        if (trim($documentContent) !== '') {
            $parts[] = ConversationService::LABEL_DOCUMENTO . "\n" . trim($documentContent);
        }

        return mb_substr(implode("\n\n", $parts), 0, self::COHERENCE_MAX_CHARS);
    }
}
