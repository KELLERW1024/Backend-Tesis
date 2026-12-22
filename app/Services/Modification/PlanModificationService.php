<?php

namespace App\Services\Modification;

use App\Models\AnswerModification;
use App\Models\Conversation;
use App\Models\Question;
use App\Models\Tabla;
use App\Models\ThesisContext;
use App\Models\UserAnswers;
use App\Services\ConversationService;
use App\Services\Finance\FinancialEngineService;
use App\Services\Finance\FinancialExtractionService;
use App\Services\Finance\FinancialResultsService;
use App\Services\Prompts\PlanPromptResolver;
use App\Services\ReferenceService;
use App\Services\TableTemplateService;
use App\Services\ThesisContextService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
class PlanModificationService
{
    public function __construct(
        private PlanChangeService $changes,
        private PlanRewriteService $rewriter,
        private FinancialEngineService $engine,
        private FinancialExtractionService $extraction,
        private FinancialResultsService $results,
        private TableTemplateService $tables,
        private PlanPromptResolver $resolver,
    ) {
    }

    // Registra la modificación con el texto nuevo (y bloquea la conversación). El proceso corre después, con run()
    public function start(Conversation $conversation, int $questionId, string $text): AnswerModification
    {
        if (AnswerModification::inProgress($conversation->id)) {
            throw new \DomainException('Ya se está actualizando tu plan. Espera a que termine.');
        }

        if (!UserAnswers::where('conversation_id', $conversation->id)->where('question_id', $questionId)->exists()) {
            throw new \DomainException('Esta pregunta todavía no tiene una respuesta guardada.');
        }

        return AnswerModification::create([
            'conversation_id' => $conversation->id,
            'question_id' => $questionId,
            'estado' => AnswerModification::PROCESANDO,
            'paso' => 'Preparando la modificación…',
            'cambios' => ['texto' => $text],
        ]);
    }

    /**
     * Corre una modificación registrada (una sola vez, aunque llegue dos veces la orden).
     * Devuelve false si ya estaba corriendo o terminada.
     */
    public function runOnce(AnswerModification $modification): bool
    {
        if ($modification->estado !== AnswerModification::PROCESANDO || !Cache::add("modificacion:{$modification->id}:corriendo", true, 3600)) {
            return false;
        }

        $this->run($modification->id, (string) ($modification->cambios['texto'] ?? ''));

        return true;
    }

    public function run(int $modificationId, string $text): void
    {
        @set_time_limit(0);
        ignore_user_abort(true);

        $modification = AnswerModification::findOrFail($modificationId);
        $conversationId = (int) $modification->conversation_id;
        $questionId = (int) $modification->question_id;

        try {
            $outcome = $this->apply($modification, $conversationId, $questionId, $text);
        } catch (\Throwable $e) {
            Log::error('MODIFICACIÓN: falló, el plan queda como estaba', ['modificacion' => $modificationId, 'message' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            $modification->update([
                'estado' => AnswerModification::FALLO,
                'error' => $e instanceof \DomainException ? $e->getMessage() : 'No se pudo actualizar el plan. No se cambió nada; vuelve a intentarlo.',
                'terminado_en' => now(),
            ]);
            Cache::forget($this->stepKey($modificationId));

            return;
        }

        // Los resúmenes de los capítulos tocados tenían los datos anteriores: se quitan ya, para que nada los use.
        // Sin resumen, el contexto usa los textos completos (que ya están actualizados)
        $this->dropChapterSummaries($conversationId, $outcome['cambiadas']);

        $modification->update([
            'estado' => AnswerModification::LISTO,
            'paso' => null,
            'cambios' => $outcome['cambios'],
            'detalle' => $outcome['detalle'],
            'terminado_en' => now(),
        ]);
        Cache::forget($this->stepKey($modificationId));

        // El estudiante ya puede seguir; los resúmenes nuevos se generan a continuación
        $this->refreshSummaries($conversationId, $outcome['cambiadas']);
    }

    // El paso en curso, para la ventana de progreso
    public function currentStep(AnswerModification $modification): ?string
    {
        return Cache::get($this->stepKey($modification->id)) ?? $modification->paso;
    }

    // ======================================================================

    /** @return array{cambios: array, detalle: array, cambiadas: int[]} */
    private function apply(AnswerModification $modification, int $conversationId, int $questionId, string $text): array
    {
        $id = $modification->id;
        $plan = $this->resolver->forConversation($conversationId);
        $question = Question::findOrFail($questionId);
        $wasConfirmed = !empty((ThesisContext::where('conversation_id', $conversationId)->value('plan_context') ?? [])['finanzas']['confirmado_en'] ?? null);

        DB::beginTransaction();

        try {
            // 1. Guardar la respuesta modificada, extraer sus datos y recalcular
            $this->step($id, 'Analizando qué partes del plan afecta el cambio…');
            $before = $this->changes->snapshot($this->engine->rows($conversationId));

            $answer = UserAnswers::where('conversation_id', $conversationId)->where('question_id', $questionId)->firstOrFail();
            $oldText = (string) $answer->answer_text;
            $this->saveText($conversationId, $answer, $text, true);

            $this->extraction->extractFromAnswer($conversationId, $questionId);
            $changes = $this->changes->compare($before, $this->changes->snapshot($this->engine->rows($conversationId)));
            if (!$changes['completo']) {
                throw new \DomainException('Con este cambio falta un dato que el cálculo financiero necesita. Revisa tu respuesta: no se cambió nada del plan.');
            }
            $changes['respuesta'] = ['pregunta' => $question->question_text, 'antes' => $oldText, 'despues' => $text];

            $answers = $this->changes->answers($conversationId);
            $impact = $this->changes->impact($changes, $answers, $questionId);
            $detail = [['question_id' => $questionId, 'tipo' => 'modificada', 'antes' => $oldText, 'despues' => $text, 'estado' => 'actualizada']];
            $changed = [$questionId];

            // 2. Textos: marcar y corregir lo que el cambio dejó desactualizado
            $this->step($id, 'Revisando la coherencia de todo lo desarrollado…');
            $toCheck = array_values(array_filter($answers, fn ($a) => $a['question_id'] !== $questionId && !isset($a['role']['calcula'])));
            foreach ($this->rewriter->rewrite($changes, $toCheck, $impact['menciones'], $plan) as $result) {
                if ($result['despues'] !== $result['antes']) {
                    $this->saveText($conversationId, UserAnswers::where('conversation_id', $conversationId)->where('question_id', $result['question_id'])->first(), $result['despues']);
                    $changed[] = $result['question_id'];
                }
                $detail[] = ['tipo' => 'texto', ...$result];
            }

            // 3. Datos financieros: vuelven a quedar confirmados con las cifras nuevas
            $this->step($id, 'Recalculando cifras, tablas y gráficos…');
            if ($wasConfirmed && $changes['datos']) {
                if (!$this->engine->confirm($conversationId)['confirmado']) {
                    throw new \DomainException('Con este cambio faltan datos financieros para calcular. Complétalos en «Datos financieros» y vuelve a intentarlo: no se cambió nada del plan.');
                }
                $this->results->syncKnownData($conversationId, $plan);
            }

            // 4. Respuestas calculadas: se redactan de nuevo con las cifras del motor, con su tabla; el gráfico lo redibuja la pantalla
            $charts = [];
            foreach ($impact['calculadas'] as $calculated) {
                $this->step($id, 'Actualizando las respuestas calculadas…');
                $row = UserAnswers::where('conversation_id', $conversationId)->where('question_id', $calculated)->first();
                $proposal = $row ? $this->results->proposal($conversationId, Question::find($calculated), $plan) : null;
                if (!$proposal) {
                    continue;
                }

                $previous = (string) $row->answer_text;
                $this->saveText($conversationId, $row, $proposal['text']);
                $this->replaceTable($row->id, $proposal['table']);
                $changed[] = $calculated;
                $detail[] = ['question_id' => $calculated, 'tipo' => 'calculada', 'antes' => $previous, 'despues' => $proposal['text'], 'estado' => 'actualizada'];

                if (!empty($proposal['chart'])) {
                    $charts[] = ['answer_id' => $row->id, 'question_id' => $calculated, 'resultado' => Question::find($calculated)->financial_role['calcula'], ...$proposal['chart']];
                }
            }

            // 5. Tablas que salen de los datos (pronóstico, activos, planilla) y FODA cruzada de los apartados tocados
            if ($changes['tablas']) {
                $this->tables->refreshDataTables($conversationId);
                foreach ($impact['tablas'] as $owner) {
                    $detail[] = ['question_id' => $owner, 'tipo' => 'tabla', 'estado' => 'actualizada'];
                }
            }
            foreach (array_unique($changed) as $changedId) {
                $this->tables->refreshForNode($conversationId, $changedId);
            }

            // 6. Datos conocidos (lo que usa la IA para redactar lo que sigue)
            $context = ThesisContext::where('conversation_id', $conversationId)->first();
            if ($context) {
                app(ThesisContextService::class)->knownDataFromModification($context, $plan, $text, $questionId);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        // Los capítulos ya completos que cambiaron se revisan de nuevo (solo si su texto cambió)
        $touched = array_values(array_unique([$questionId, ...$changed]));
        dispatch(function () use ($conversationId, $touched) {
            foreach ($touched as $touchedId) {
                app(\App\Services\ChapterReviewService::class)->reviewIfComplete($conversationId, $touchedId);
            }
        })->afterResponse();

        return [
            'cambios' => [
                'datos' => $changes['datos'],
                'resultados' => array_column($changes['resultados'], 'resultado'),
                'graficos' => $charts,
            ],
            'detalle' => $detail,
            'cambiadas' => array_values(array_unique($changed)),
        ];
    }

    /**
     * @param  bool  $byStudent  el texto lo escribió el estudiante (su modificación). Las reescrituras del sistema
     *                           (respuestas que se ajustan al cambio, respuestas calculadas) no son lo que él escribió
     */
    private function saveText(int $conversationId, UserAnswers $answer, string $text, bool $byStudent = false): void
    {
        // Lo que escribió el estudiante se guarda redactado (si lo escribió en sus palabras, en primera persona); su
        // texto tal cual queda en su mensaje, de donde se leen las cifras
        $answer->answer_text = $byStudent ? app(\App\Services\ConversationService::class)->academicText($conversationId, (int) $answer->question_id, $text) : $text;
        $answer->answer_summary = null;
        $answer->save();

        if (!$byStudent) {
            app(ReferenceService::class)->pruneUncited($conversationId, $answer->id, $text);

            return;
        }

        // El texto del estudiante queda como lo último que escribió: de él se extraen las cifras (no de la redacción),
        // es el origen válido de las cifras de su redacción y es lo que ve si vuelve a esa pregunta
        DB::table('conversation_messages')->insert([
            'conversation_id' => $conversationId,
            'question_id' => $answer->question_id,
            'role' => 'user',
            'message_text' => \App\Services\ConversationService::LABEL_RESPUESTA . "\n" . $text,
            'image_ia_count' => 0,
            'created_at' => now(),
        ]);

        // Una cita que ya no está en el texto deja de figurar en las referencias
        app(ReferenceService::class)->pruneUncited($conversationId, $answer->id, $answer->answer_text);
    }

    // Tabla de una respuesta calculada: reemplaza la anterior del mismo título
    private function replaceTable(int $answerId, ?array $table): void
    {
        if (!$table || empty($table['title'])) {
            return;
        }

        Tabla::where('answer_id', $answerId)->where('nombre', $table['title'])->delete();
        DB::table('answer_files')->where('answer_id', $answerId)->where('file_type', 'document')->where('file_path', $table['title'])->delete();

        Tabla::create(['nombre' => $table['title'], 'fuente' => 'Elaboración propia', 'answer_id' => $answerId, 'data' => json_encode($table, JSON_UNESCAPED_UNICODE)]);
        DB::table('answer_files')->insert([
            'answer_id' => $answerId,
            'file_path' => $table['title'],
            'file_type' => 'document',
            'description' => $table['title'],
            'fuente' => 'Elaboración propia',
            'created_at' => now(),
        ]);
    }

    private function refreshSummaries(int $conversationId, array $questionIds): void
    {
        $conversations = app(ConversationService::class);
        $chapters = [];

        foreach ($questionIds as $questionId) {
            $conversations->registerAnswerVariables($conversationId, $questionId);
            $conversations->summarizeAnswer($conversationId, $questionId);
            $chapters[$this->chapterOf($questionId)] ??= $questionId;
        }

        // Un capítulo completo se resume de nuevo (con una de sus preguntas basta)
        foreach ($chapters as $questionId) {
            $conversations->checkAndConsolidateChapter($conversationId, $questionId);
        }
    }

    // Quita los resúmenes de los capítulos de esas preguntas y rehace el resumen general con los demás
    private function dropChapterSummaries(int $conversationId, array $questionIds): void
    {
        $context = ThesisContext::where('conversation_id', $conversationId)->first();
        $userPlanId = (int) Conversation::whereKey($conversationId)->value('user_plan_id');
        if (!$context) {
            return;
        }

        $affected = array_unique(array_map(fn ($id) => $this->chapterOf($id), $questionIds));
        $planContext = $context->plan_context ?? [];
        $remaining = [];

        // Mismo orden que ConversationService::checkAndConsolidateChapter (cap_1, cap_2…)
        $roots = \App\Models\PlanNode::where('user_plan_id', $userPlanId)->whereNull('parent_id')->where('execution_phase', 1)
            ->orderBy('orden')->orderBy('id')->get();
        foreach ($roots->values() as $index => $root) {
            $key = 'cap_' . ($index + 1);
            if (in_array($root->id, $affected, true)) {
                $planContext[$key] = null;
            } elseif (!empty($planContext[$key])) {
                $remaining[] = "{$root->titulo}:\n{$planContext[$key]}";
            }
        }

        $planContext['resumen_general'] = $remaining ? implode("\n\n", $remaining) : null;
        $context->plan_context = $planContext;
        $context->save();
    }

    private function chapterOf(int $questionId): int
    {
        $node = \App\Models\PlanNode::find(Question::whereKey($questionId)->value('plan_node_id'));
        while ($node && $node->parent_id) {
            $node = \App\Models\PlanNode::find($node->parent_id);
        }

        return (int) $node?->id;
    }

    private function step(int $modificationId, string $text): void
    {
        Cache::put($this->stepKey($modificationId), $text, 3600);
    }

    private function stepKey(int $modificationId): string
    {
        return "modificacion:{$modificationId}:paso";
    }
}
