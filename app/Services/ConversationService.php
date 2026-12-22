<?php 

namespace App\Services;

use App\Models\UserPlan;
use Illuminate\Support\Facades\DB;
use App\Models\UserSubscription;
use App\Models\Conversation; 
use App\Models\UserAnswers;
use App\Models\Question; 
use App\Models\ConversationSectionProgress; 
use App\Models\Tabla; 
use App\Models\PlanNode;
use App\Models\TablaColumna; 
use App\Models\TablaFila; 
use App\Models\TablaCelda;
use App\Models\ThesisContext;
use App\Models\Annex;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Eloquent\Collection;

class ConversationService
{
    // Etiquetas del mensaje del tesista en la bitácora (conversation_messages).
    public const LABEL_RESPUESTA = 'RESPUESTA DEL TESISTA:';
    public const LABEL_IMAGEN = 'EVIDENCIA VISUAL:';
    public const LABEL_DOCUMENTO = 'DOCUMENTACIÓN:';

    // copias de "Volver a la pregunta anterior", por pregunta
    public const RESTORE_KEY = 'retroceso';
    // historial de cada dato de assistant_context: en qué pregunta cambió y con qué valor
    // (ThesisContextService::saveKnownData / revertKnownData)
    public const ORIGIN_KEY = 'assistant_context_origen';

    public $excelService;

    protected AIService $aiService;

    public function __construct(ExcelService $excelService, AIService   $aiService,
                                private StructureService $structureService)
    {
        $this->excelService = $excelService;
        $this->aiService = $aiService;
    }

    public function registerUserSuscription( $userId, $packageId ){

        return DB::transaction(function () use ($userId, $packageId) {

            $subscription = UserSubscription::create([
                'user_id' => $userId,
                'package_id' => $packageId,
                'status' => 'active',
            ]);

            return [
                'status' => 200,
                'subscription_id' => $subscription->id
            ];
        });

    }
    public function registerUserPlan( $userId, $planId ){

        return DB::transaction(function () use ($userId, $planId) {

            $plan_user = UserPlan::create([
                'user_id' => $userId,
                'plan_id' => $planId
            ]);

            return [
                'status' => 200,
                'plan_user_id' => $plan_user->id
            ];
        });

    }

    public function registerPlanNodesUser(    
        Collection $planNodes, Collection $questions, int $nuevoPlanId, int $userPlanId 
    ) {
        DB::transaction(function () use (
            $planNodes,
            $questions,
            $nuevoPlanId,
            $userPlanId
        ) {
            $nodeIdMap = [];

            // 1. Clonar nodos manteniendo la jerarquía básica
            foreach ($planNodes as $planNode) {
                
            $newPlanNode = $planNode->replicate();
                
                // Asociar al nuevo Plan
                $newPlanNode->plan_id = $nuevoPlanId;
                $newPlanNode->user_plan_id = $userPlanId;
                $newPlanNode->save();

                // Guardar relación original -> nuevo
                $nodeIdMap[$planNode->id] = $newPlanNode->id;
            }

            // 2. Actualizar los parent_id utilizando el mapa de IDs clonados
            foreach ($planNodes as $planNode) {
                if ($planNode->parent_id !== null && isset($nodeIdMap[$planNode->parent_id])) {
                    PlanNode::where('id', $nodeIdMap[$planNode->id])->update([
                        'parent_id' => $nodeIdMap[$planNode->parent_id]
                    ]);
                }
            }
            // 3. RECALCULAR SECUENCIALMENTE CÓDIGOS, TÍTULOS Y NIVELES (todos los niveles)
            $this->structureService->recalculateStructure($nuevoPlanId, $userPlanId);

            // 4. Clonar preguntas asociadas de forma masiva
            $newQuestions = $questions->map(function ($question) use ($nodeIdMap) {
                if (!isset($nodeIdMap[$question->plan_node_id])) {
                    return null;
                }

                return [
                    'plan_node_id'      => $nodeIdMap[$question->plan_node_id],
                    'question_text'     => $question->question_text,
                    'question_detail'   => $question->question_detail,
                    'question_example'  => $question->question_example,
                    'validation_detail' => $question->validation_detail,
                    // Claves de los datos conocidos que llena la pregunta al guardarse
                    'question_variables' => $question->question_variables,
                    // Rol en el motor financiero (de qué datos es fuente o qué resultado muestra).
                    // Inserción masiva: el JSON se escribe tal cual, sin el cast del modelo
                    'financial_role'    => $question->getRawOriginal('financial_role'),
                    'order_index'       => $question->order_index,
                    'created_at'        => now(),
                    'updated_at'        => now(),
                ];
            })->filter()->values()->toArray();

            if (!empty($newQuestions)) {
                Question::insert($newQuestions);
            }
        });
    }
    public function startConversation($userId, $userPlanId, $suscriptionId )
    {
         return DB::transaction(function () use ($userId,  $userPlanId, $suscriptionId) {

            // Crear conversación asociada a esa suscripción
            $conversation = Conversation::create([
                // 'user_id' => $userId,
                'user_plan_id' => $userPlanId,
                'subscription_id' => $suscriptionId ,
                'status' => 'active',
                'title' => 'Nuevo plan',
                'summary' => null,
                'started_at' => now(),
                'last_activity_at' => now(),
            ]);

            // SOLO ARRAY (NO RESPONSE)
            return [
                'status' => 200,
                'conversation_id' => $conversation->id
            ];
        });
    }
    public function getConversation(int $idConversation): array
    {
         return UserAnswers::where('conversation_id', $idConversation)
            ->orderBy('created_at', 'asc')
            ->get()
            ->filter(function ($row) {
                return !empty($row->answer_text);
            })
            ->map(function ($row) {
                return [
                    'role' => 'user',
                    'content' => $row->answer_text,
                ];
        })->values()->toArray();
    }

    // Ya no se usa: el contexto de cada pregunta lo arma chapterHistory (resumen de cada respuesta
    // del capítulo en curso y las 2 últimas completas)
    // public function getHistoryLimit10(int $idConversation): array
    // {
    //      return UserAnswers::where('conversation_id', $idConversation)
    //             ->orderBy('created_at', 'desc')
    //             ->limit(5)
    //             ->get()
    //             ->filter(function ($row) {
    //                 return !empty($row->answer_text);
    //             })
    //             ->reverse()
    //             ->map(function ($row) {
    //                 return [
    //                     'role' => 'user',
    //                     'content' => $row->answer_text,
    //                 ];
    //             })
    //             ->values()
    //             ->toArray();
    // }

    // Respuestas completas que acompañan a los resúmenes en el contexto del capítulo en curso
    private const CHAPTER_FULL_ANSWERS = 2;

    public function hasGeneralSummary(int $conversationId): bool
    {
        $context = ThesisContext::where('conversation_id', $conversationId)->first();

        return trim((string) ($context?->plan_context['resumen_general'] ?? '')) !== '';
    }

    // Contexto del capítulo en curso, el mismo para redactar, validar, sugerir e Impulsa: el resumen de
    /**
     * Todo lo que escribió el estudiante en la conversación (sus mensajes originales, sin la redacción) y el
     * diagnóstico: el origen válido de las cifras de sus respuestas.
     */
    public function studentWritings(int $conversationId): string
    {
        $messages = DB::table('conversation_messages')->where('conversation_id', $conversationId)->where('role', 'user')
            ->orderBy('id')->pluck('message_text')
            ->map(fn ($text) => trim(str_replace(self::LABEL_RESPUESTA, '', (string) $text)))->filter()->all();
        $context = \App\Models\ThesisContext::where('conversation_id', $conversationId)->first();
        $diagnostic = app(ThesisContextService::class)->diagnosticText($context);

        return trim(implode("\n", [...$messages, $diagnostic]));
    }

    // cada respuesta anterior del capítulo (desde la primera) y el texto completo de las 2 últimas.
    // - Siempre va también el diagnóstico (datos base del negocio).
    // - Si el capítulo anterior aún no tiene su resumen consolidado, sus respuestas también entran.
    // - Si el capítulo recién empieza, las últimas respuestas del capítulo anterior completan las 2 completas.
    // Sin $questionId se toma el capítulo de la última respuesta guardada.
    public function chapterHistory(int $conversationId, ?int $questionId = null): array
    {
        $history = [];

        // El diagnóstico va siempre: son los datos base del negocio (quién trabaja, dónde, a quién vende, cómo cobra)
        // y es corto. El resumen general no siempre conserva esos detalles, y sin ellos la IA vuelve a preguntarlos
        $diagnostic = app(ThesisContextService::class)->diagnosticText(
            ThesisContext::where('conversation_id', $conversationId)->first()
        );

        if ($diagnostic !== '') {
            $history[] = ['role' => 'user', 'content' => $diagnostic];
        }

        [$scope, $previous] = $this->chapterScope($conversationId, $questionId);

        $answersIn = fn (?array $questionIds) => UserAnswers::where('conversation_id', $conversationId)
            ->when($questionIds !== null, fn ($query) => $query->whereIn('question_id', $questionIds))
            ->when($questionId, fn ($query) => $query->where('question_id', '!=', $questionId))
            ->whereNotNull('answer_text')
            ->where('answer_text', '!=', '')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['question_id', 'answer_text', 'answer_summary']);

        $answers = $answersIn($scope);
        $older = $answers->slice(0, max(0, $answers->count() - self::CHAPTER_FULL_ANSWERS));
        $recent = $answers->slice($older->count())->values();

        // Inicio de capítulo: las últimas del capítulo anterior completan las respuestas completas
        if ($recent->count() < self::CHAPTER_FULL_ANSWERS && $previous) {
            $recent = $answersIn($previous)->slice(-(self::CHAPTER_FULL_ANSWERS - $recent->count()))->values()->concat($recent);
        }

        // Lo que escribió el estudiante en cada pregunta (su último mensaje): la IA trabaja sobre lo que él dijo, no sobre
        // redacciones o resúmenes que ya lo reinterpretaron (así no se arrastran exageraciones ni datos cambiados de una
        // respuesta a otra). Las respuestas que calcula el sistema van con su texto, que sale del cálculo
        $originals = $this->studentOriginals($conversationId, [...$older->pluck('question_id'), ...$recent->pluck('question_id')]);
        $textOf = fn ($row, bool $summary) => isset($originals[$row->question_id])
            ? 'Lo que escribió el estudiante: ' . $originals[$row->question_id]
            : ($summary && trim((string) $row->answer_summary) !== '' ? $row->answer_summary : $row->answer_text);

        if ($older->isNotEmpty()) {
            $questions = Question::whereIn('id', $older->pluck('question_id'))->pluck('question_text', 'id');

            // Una respuesta sin resumen (aún no se generó o no conservó sus cifras) va completa
            $lines = $older->map(fn ($row) => '- ' . ($questions[$row->question_id] ?? 'Pregunta') . ': ' . $textOf($row, true));

            $history[] = [
                'role' => 'user',
                'content' => "RESPUESTAS ANTERIORES DEL CAPÍTULO EN CURSO (en orden):\n" . $lines->implode("\n"),
            ];
        }

        foreach ($recent as $row) {
            $history[] = ['role' => 'user', 'content' => $textOf($row, false)];
        }

        return $history;
    }

    /**
     * Último texto que escribió el estudiante en cada pregunta (sin la etiqueta), solo en las preguntas que no calcula el
     * sistema. [question_id => texto]
     */
    public function studentOriginals(int $conversationId, array $questionIds): array
    {
        $questionIds = array_values(array_unique(array_filter(array_map('intval', $questionIds))));
        if (!$questionIds) {
            return [];
        }
        $calculated = Question::whereIn('id', $questionIds)->get(['id', 'financial_role'])
            ->filter(fn ($q) => !empty($q->financial_role['calcula']))->pluck('id')->all();

        return DB::table('conversation_messages')->where('conversation_id', $conversationId)->where('role', 'user')
            ->whereIn('question_id', array_diff($questionIds, $calculated))
            ->orderBy('id')->get(['question_id', 'message_text'])
            ->mapWithKeys(fn ($m) => [(int) $m->question_id => trim(str_replace(self::LABEL_RESPUESTA, '', (string) $m->message_text))])
            ->filter(fn ($text) => $text !== '')
            ->all();
    }

    // El mismo contexto como texto (para los prompts que lo reciben en un solo bloque)
    public function chapterHistoryText(int $conversationId, ?int $questionId = null): string
    {
        return implode("\n\n", array_column($this->chapterHistory($conversationId, $questionId), 'content'));
    }

    // [preguntas del capítulo en curso (null = todas), preguntas del capítulo anterior para completar
    // el inicio de capítulo (null si no aplica)]. Si el capítulo anterior no tiene su resumen consolidado,
    // sus preguntas pasan al alcance del capítulo en curso
    private function chapterScope(int $conversationId, ?int $questionId): array
    {
        $questionId ??= UserAnswers::where('conversation_id', $conversationId)
            ->whereNotNull('answer_text')
            ->where('answer_text', '!=', '')
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->value('question_id');

        $question = $questionId ? Question::find($questionId) : null;
        $chapter = $question ? PlanNode::find($question->plan_node_id) : null;

        if (!$chapter || !$chapter->user_plan_id) {
            return [null, null];
        }

        while ($chapter->parent_id !== null && ($parent = PlanNode::find($chapter->parent_id))) {
            $chapter = $parent;
        }

        $questionsOf = fn (int $chapterId) => Question::whereIn('plan_node_id', $this->subtreeNodeIds($chapter->user_plan_id, $chapterId))
            ->pluck('id')
            ->all();

        $scope = $questionsOf($chapter->id);
        $previous = null;

        if ((int) $chapter->execution_phase === 1) {
            $roots = PlanNode::where('user_plan_id', $chapter->user_plan_id)
                ->whereNull('parent_id')
                ->where('execution_phase', 1)
                ->orderBy('orden')
                ->orderBy('id')
                ->pluck('id')
                ->toArray();
            $index = array_search($chapter->id, $roots);

            // El capítulo anterior es el cap_{$index} del resumen
            if ($index !== false && $index > 0) {
                $previousIds = $questionsOf($roots[$index - 1]);
                $planContext = ThesisContext::where('conversation_id', $conversationId)->first()?->plan_context ?? [];

                if (trim((string) ($planContext['cap_' . $index] ?? '')) === '') {
                    $scope = array_merge($previousIds, $scope);
                } else {
                    $previous = $previousIds;
                }
            }
        }

        return [$scope, $previous];
    }

    // Fase 2: respuestas completas de los nodos clave del plan (objetivos y resultados que el resumen
    // general puede haber abreviado) y de las secciones de cierre ya redactadas
    public function phase2Context(int $conversationId, int $userPlanId, array $keyTitles, int $excludeQuestionId): string
    {
        $answersOf = function ($nodes) use ($conversationId, $excludeQuestionId): array {
            $questions = Question::whereIn('plan_node_id', $nodes->pluck('id'))
                ->where('id', '!=', $excludeQuestionId)
                ->orderBy('order_index')
                ->orderBy('id')
                ->get(['id', 'plan_node_id', 'question_text']);

            $answers = UserAnswers::where('conversation_id', $conversationId)
                ->whereIn('question_id', $questions->pluck('id'))
                ->whereNotNull('answer_text')
                ->where('answer_text', '!=', '')
                ->pluck('answer_text', 'question_id');

            $lines = [];
            foreach ($nodes as $node) {
                foreach ($questions->where('plan_node_id', $node->id) as $question) {
                    if (isset($answers[$question->id])) {
                        $lines[] = trim("{$node->codigo} {$node->titulo}") . " — {$question->question_text}\n{$answers[$question->id]}";
                    }
                }
            }

            return $lines;
        };

        // Por título (sin distinguir mayúsculas ni el punto final): los códigos del plan del usuario se renumeran
        $normalize = fn ($title) => mb_strtolower(rtrim(trim((string) $title), '.'));
        $wanted = array_map($normalize, $keyTitles);
        $keyAnswers = $answersOf(
            PlanNode::where('user_plan_id', $userPlanId)->where('execution_phase', 1)->orderBy('id')->get(['id', 'codigo', 'titulo'])
                ->filter(fn ($node) => in_array($normalize($node->titulo), $wanted, true))
        );
        $closingAnswers = $answersOf(
            PlanNode::where('user_plan_id', $userPlanId)->where('execution_phase', 2)->orderBy('id')->get(['id', 'codigo', 'titulo'])
        );

        $blocks = [];
        if ($keyAnswers) {
            $blocks[] = "RESULTADOS CLAVE DEL PLAN (respuestas completas):\n\n" . implode("\n\n", $keyAnswers);
        }
        if ($closingAnswers) {
            $blocks[] = "SECCIONES DE CIERRE YA REDACTADAS:\n\n" . implode("\n\n", $closingAnswers);
        }

        return implode("\n\n", $blocks);
    }

    // Después de guardar una respuesta: su resumen (contexto del capítulo) y las variables que llena en los datos
    // conocidos. Se procesan después de responder al estudiante, para que guardar no tarde más
    private function queueAnswerProcessing(int $conversationId, int $questionId): void
    {
        // Datos de mercado y operaciones: se extraen antes de responder, porque la pregunta calculada que sigue
        // (muestra, mercado, demanda, capacidad) los necesita en cuanto el estudiante avanza
        $extracts = (array) (Question::find($questionId)?->financial_role['extrae'] ?? []);
        $marketKeys = array_map(fn ($key) => 'parametro:' . $key, \App\Services\Finance\MarketResultsService::PARAMETROS);
        $extractNow = (bool) array_intersect($extracts, [...$marketKeys, 'factor']);
        if ($extractNow) {
            app(\App\Services\Finance\FinancialExtractionService::class)->extractFromAnswer($conversationId, $questionId);
        }

        dispatch(function () use ($conversationId, $questionId, $extractNow) {
            $service = app(ConversationService::class);
            $service->registerAnswerVariables($conversationId, $questionId);
            $service->summarizeAnswer($conversationId, $questionId);
            // Motor financiero: si la pregunta aporta datos financieros, sus cifras pasan a la tabla
            if (!$extractNow) {
                app(\App\Services\Finance\FinancialExtractionService::class)->extractFromAnswer($conversationId, $questionId);
            }
            // Tablas de plantilla del apartado (FODA cruzada): se rearman con las respuestas actuales
            app(\App\Services\TableTemplateService::class)->refreshForNode($conversationId, $questionId);
            // Si con esta respuesta el capítulo quedó completo (o cambió uno ya completo), se revisa
            app(ChapterReviewService::class)->reviewIfComplete($conversationId, $questionId);
        })->afterResponse();
    }

    // Variables de la pregunta (question_variables): su respuesta aprobada actualiza los datos conocidos
    public function registerAnswerVariables(int $conversationId, int $questionId): void
    {
        try {
            $question = Question::find($questionId);
            $keys = json_decode((string) $question?->question_variables, true);

            if (!is_array($keys) || empty($keys)) {
                return;
            }

            $answer = (string) UserAnswers::where('conversation_id', $conversationId)->where('question_id', $questionId)->value('answer_text');
            $context = ThesisContext::where('conversation_id', $conversationId)->first();

            if (!$context || trim($answer) === '') {
                return;
            }

            app(ThesisContextService::class)->knownDataFromAnswer(
                $context,
                app(\App\Services\Prompts\PlanPromptResolver::class)->forConversation($conversationId),
                $keys,
                (string) $question->question_text,
                $answer,
                $questionId
            );
        } catch (\Throwable $e) {
            \Log::warning('No se pudieron registrar las variables de la respuesta: ' . $e->getMessage());
        }
    }

    // Resumen de una respuesta, para el contexto del capítulo en curso (chapterHistory). Se descarta si
    // pierde alguna cifra de la respuesta: en ese caso el contexto usa el texto completo
    public function summarizeAnswer(int $conversationId, int $questionId): void
    {
        try {
            $answer = UserAnswers::where('conversation_id', $conversationId)->where('question_id', $questionId)->first();
            $text = trim((string) $answer?->answer_text);

            if ($text === '') {
                return;
            }

            $plan = app(\App\Services\Prompts\PlanPromptResolver::class)->forConversation($conversationId);
            $result = app(OpenAIService::class)->json(
                app(PromptService::class)->promptAnswerSummary($plan, (string) Question::find($questionId)?->question_text, $text)
            );
            $summary = trim((string) ($result['resumen'] ?? ''));
            $missing = $summary === '' ? [] : app(CalculationService::class)->missingFigures($text, $summary);

            if ($summary === '' || !empty($missing)) {
                \Log::info('RESUMEN DE RESPUESTA DESCARTADO', ['question_id' => $questionId, 'cifras_omitidas' => $missing]);
                return;
            }

            // Solo si la respuesta no cambió mientras se generaba el resumen
            UserAnswers::where('id', $answer->id)->where('answer_text', $answer->answer_text)->update(['answer_summary' => $summary]);
        } catch (\Throwable $e) {
            \Log::warning('No se pudo resumir la respuesta: ' . $e->getMessage());
        }
    }

   public function getHistorysentens(int $idConversation): array
{
    return UserAnswers::where('user_answers.conversation_id', $idConversation)

        ->join('questions', 'questions.id', '=', 'user_answers.question_id')
        ->join('plan_node', 'plan_node.id', '=', 'questions.plan_node_id')
        ->select('user_answers.*', 'plan_node.parent_id', 'plan_node.id as node_id')
        ->orderBy('user_answers.created_at', 'asc')
        ->get()

        ->filter(function ($row) {
            return !empty($row->answer_text);
        })

        ->groupBy(function ($row) {
            return $row->parent_id ?? $row->node_id;
        })
        ->flatMap(function ($group) {
            return $group->take(4);
        })

        ->map(function ($row) {
            return [
                'role' => 'user',
                'content' => $row->answer_text,
            ];
        })
        ->values()
        ->toArray();
}

    public function saveMessage(array $data, String $message , String $role )
    {
        return DB::transaction(function () use ($data, $message, $role) {

            $conversationId = $data['idConversation'];
            $questionId = $data['idQuestion'];

            // Agregar image
            if (!empty($data['is_visual']) && $data['is_visual']) {

                $newImageCount = 1;

            } else {
                $newImageCount = 0;
            }

            // Guardar mensaje 
            DB::table('conversation_messages')->insert([
                'conversation_id' => $conversationId,
                // 'section_id' => $sectionId,
                'question_id' => $questionId,
                'role' => $role,
                'message_text' => $message,
                'image_ia_count' => $newImageCount,
                'created_at' => now()
            ]);

            return response()->json([
                'message' => 'Conversation Save'
            ]);
        });
    }
    public function IAimagesXQuestion( array $data ){

        $conversationId = $data['idConversation'];
        $questionId = $data['idQuestion'];
         // Contar imágenes IA usadas para esta pregunta
        $imageCount = DB::table('conversation_messages')
        ->where('conversation_id', $conversationId)
        ->where('question_id', $questionId)
        ->where('role', 'user')
        ->sum('image_ia_count');

        return  $imageCount ;
    }

    public function saveUserAnswerAutomatic($conversationId, $questionId, $reply)
    {
        UserAnswers::updateOrCreate(
            [
                'conversation_id' => $conversationId,
                'question_id' => $questionId,
            ],
            [
                'user_id' => auth()->id(),
                'answer_text' => $reply,
                'answer_summary' => null,
            ]
        );

        $this->clearRestoredAnswer($conversationId, $questionId);

        // Dispara la consolidación si esta respuesta automática completa el capítulo
        $this->checkAndConsolidateChapter($conversationId, $questionId);

        $this->queueAnswerProcessing((int) $conversationId, (int) $questionId);
    }

    public function saveUserAnswer(
        array $data,
        array $files = [],
        array $metadata = [],
        array $references = []
    ) {

        // Mientras una modificación actualiza el plan, no se guardan otras respuestas (evita brechas)
        if (\App\Models\AnswerModification::inProgress((int) ($data['idConversation'] ?? 0))) {
            throw new \DomainException('Se está actualizando tu plan por una modificación. Espera a que termine.');
        }

        // Del Excel solo se usa la primera hoja: con varias, la tabla podría no ser la esperada
        foreach ($files as $file) {
            $extension = strtolower($file->getClientOriginalExtension());

            if (in_array($extension, ['xls', 'xlsx']) && ($sheets = $this->excelService->sheetsCount($file->getRealPath())) > 1) {
                throw new \DomainException(
                    'El archivo tiene más de una hoja. Deja solo la que contiene tu información y vuelve a intentarlo.'
                );
            }
        }

        DB::beginTransaction();

        try {

            $conversationId = $data['idConversation'];
            // $sectionId = $data['idSection'];
            $questionId = $data['idQuestion'];
            $reply = $data['reply'] ?? null;

            /**
             * ============================================
             * GUARDAR / ACTUALIZAR RESPUESTA
             * ============================================
             */
            $userAnswer = UserAnswers::updateOrCreate(
                [
                    'conversation_id' => $conversationId,
                    'question_id' => $questionId,
                ],
                [
                    'user_id' => auth()->id(),
                    // 'section_id' => $sectionId,
                    'answer_text' => $reply,
                    'answer_summary' => null,
                ]
            );

            // Si se había vuelto a esta pregunta, la copia de lo recuperado ya no hace falta
            $this->clearRestoredAnswer($conversationId, $questionId);

            /**
             * ============================================
             * GUARDAR ARCHIVOS
             * ============================================
             */
            $path = '';

            if (!empty($data['url_imagen_ia'])) {

                $imageResponse = Http::get($data['url_imagen_ia']);

                if ($imageResponse->successful()) {

                    $extension = 'webp';

                    $filename = 'imagen_ia_' . time() . '.' . $extension;

                    $path = "answers/{$userAnswer->id}/{$filename}";

                    Storage::disk('public')->put(
                        $path,
                        $imageResponse->body()
                    );
                    $mimeType = 'image/webp';
                    $fileSize = Storage::disk('public')->size($path);

                    DB::table('answer_files')->insert([
                        'answer_id' => $userAnswer->id,

                        'file_type' => 'image',

                        'file_path' => $path,

                        'original_name' => 'imagen_ia.webp',

                        'mime_type' => $mimeType,

                        'size' => $fileSize,
                        
                        'description' => $data['desc_imagen_ia'],
                        'fuente' => 'Elaboración propia',

                        'created_at' => now(),
                    ]);
                }
            }
            foreach ($files as $index => $file) {

                $meta = $metadata[$index] ?? [];

                // Guarda el archivo solo si es imagen
                $path = '';
                if ($file && in_array($file->extension(), ['jpg', 'jpeg', 'png', 'gif', 'webp'])) {
                    $path = $file->store(
                        "answers/{$userAnswer->id}",
                        'public'
                    );
                }
                $extension = strtolower($file->getClientOriginalExtension());

                $parsedData = null;
                 // SOLO documentos procesables
                if (in_array($extension, ['xls', 'xlsx'])) {

                    $parsedData = $this->excelService->extractTable($file->getRealPath());

                    $sheet = $parsedData['sheets'][0] ?? [];

                    $tabla = Tabla::create([
                        // Título legible ("ventas_2024" → "Ventas 2024") y fuente por defecto, como pide APA 7
                        'nombre' => \App\Http\Controllers\Document\DocumentController::readableTitle(
                            pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)
                        ),
                        'fuente' => 'Elaboración propia',
                        'answer_id' => $userAnswer->id ,
                        'data' => json_encode($parsedData)
                    ]);
                }

                DB::table('answer_files')->insert([
                    'answer_id' => $userAnswer->id,

                    'file_type' => str_contains(
                        $file->getMimeType(),
                        'image'
                    ) ? 'image' : 'document',

                    'file_path' => $path,

                    'original_name' => $file->getClientOriginalName(),

                    'mime_type' => $file->getMimeType(),

                    'size' => $file->getSize(),
                    
                    'description' => $meta['description'] ?? null,
                    'fuente' => $meta['fuente'] ?? null,

                    'metadata'=> json_encode([
                        'type' => 'excel',

                        'file_info' => [
                            'rows_total' => $parsedData['rows_total'] ?? 0,
                            'sheets_count' => $parsedData['sheets_count'] ?? 0,
                        ],

                        'data' => $parsedData['sheets'] ?? [],

                        'headers' => $parsedData['sheets'][0][0] ?? null,

                        'ai_ready' => true
                    ]),

                    'created_at' => now(),
                ]);
            }

            // TABLA GENERADA X IA
            $table = null;

            if (!empty($data['table'])) {

                $table = json_decode($data['table'], true);

                if (json_last_error() !== JSON_ERROR_NONE) {
                    \Log::error('Error decodificando tabla', [
                        'table' => $data['table'],
                        'error' => json_last_error_msg()
                    ]);

                    $table = null;
                }
            }

            if (
                is_array($table) &&
                isset($table['title']) &&
                isset($table['columns']) &&
                isset($table['rows'])
            ) {

                Tabla::create([
                    'nombre' => $table['title'],
                    'fuente' => 'Elaboración propia',
                    'answer_id' => $userAnswer->id,
                    'data' => json_encode($table, JSON_UNESCAPED_UNICODE)
                ]);

                DB::table('answer_files')->insert([
                    'answer_id' => $userAnswer->id,
                    'file_path' => $table['title'] ,
                    'file_type' => 'document',
                    
                    'description' => $table['title'] ?? null,
                    'fuente' => 'Elaboración propia',
                    'created_at' => now(),
                ]);
            }

            // GRÁFICO DEL MOTOR FINANCIERO: el mismo de "Datos financieros", como figura de la respuesta
            $this->saveFinancialChart($userAnswer->id, $data);

            /**
             * ============================================
             * GUARDAR REFERENCIAS (solo las que siguen citadas en el texto final)
             * ============================================
             */
            app(ReferenceService::class)->saveForAnswer(
                (int) $conversationId,
                $userAnswer->id,
                $references,
                $reply
            );

            // =========================================================================
            // VERIFICACIÓN DE CAPÍTULO COMPLETADO PARA ACTUALIZAR THESIS_CONTEXT JSON
            // =========================================================================
            $this->checkAndConsolidateChapter($conversationId, $questionId);

            DB::commit();

            $this->queueAnswerProcessing((int) $conversationId, (int) $questionId);

            return [
                'success' => true,
                'answer_id' => $userAnswer->id
            ];

        } catch (\Throwable $e) {

            DB::rollBack();

            \Log::error('saveUserAnswer ERROR', [
                'message' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]); 

            throw $e;
        }
    }

    public const FINANCIAL_CHART_NAME = 'grafico_financiero.png';

    /**
     * Guarda el gráfico del motor financiero (PNG en base64 que dibujó el navegador) como figura de la respuesta.
     * Solo actúa si el guardado trae el campo (respuesta de una pregunta calculada): reemplaza el gráfico anterior,
     * o lo quita si llega vacío (el estudiante no quiso incluirlo).
     */
    public function saveFinancialChart(int $answerId, array $data): void
    {
        if (!array_key_exists('chart_image', $data)) {
            return;
        }

        $previous = DB::table('answer_files')
            ->where('answer_id', $answerId)
            ->where('original_name', self::FINANCIAL_CHART_NAME)
            ->get();

        foreach ($previous as $file) {
            Storage::disk('public')->delete($file->file_path);
        }
        DB::table('answer_files')->whereIn('id', $previous->pluck('id'))->delete();

        $image = (string) ($data['chart_image'] ?? '');
        if (!preg_match('#^data:image/png;base64,(.+)$#s', $image, $match)) {
            return;
        }

        $bytes = base64_decode($match[1], true);
        $info = $bytes ? @getimagesizefromstring($bytes) : false;
        if (!$info || ($info['mime'] ?? '') !== 'image/png') {
            \Log::warning('Gráfico financiero no válido', ['answer_id' => $answerId]);

            return;
        }

        $path = "answers/{$answerId}/grafico_financiero_" . now()->format('YmdHisv') . '.png';
        Storage::disk('public')->put($path, $bytes);

        DB::table('answer_files')->insert([
            'answer_id' => $answerId,
            'file_type' => 'image',
            'file_path' => $path,
            'original_name' => self::FINANCIAL_CHART_NAME,
            'mime_type' => 'image/png',
            'size' => strlen($bytes),
            'description' => trim((string) ($data['chart_title'] ?? '')) ?: 'Gráfico financiero',
            'fuente' => trim((string) ($data['chart_note'] ?? '')) ?: 'Elaboración propia con base en los datos financieros del plan.',
            'created_at' => now(),
        ]);
    }

    public function sectionCompleted( $sectionId, $conversationId){

        $questionIds = Question::where('section_id', $sectionId)->pluck('id');

        $answeredIds = UserAnswers::where('conversation_id', $conversationId)
                                    ->whereIn('question_id', $questionIds)
                                    ->pluck('question_id');

        $allAnswered = $questionIds->diff($answeredIds)->isEmpty();

        return $allAnswered;

    }

    public function checkAndConsolidateChapter(int $conversationId, int $questionId): void
    {
        try {
            $question = Question::find($questionId);
            if (!$question || !$question->plan_node_id) return;

            $currentNode = PlanNode::find($question->plan_node_id);
            if (!$currentNode) return;

            // 1. Determinar el nodo raíz del capítulo
            $chapterNode = $currentNode;
            while ($chapterNode->parent_id !== null) {
                $parent = PlanNode::find($chapterNode->parent_id);
                if (!$parent) break;
                $chapterNode = $parent;
            }

            // Solo se consolidan los capítulos de la Fase 1. Las secciones de la Fase 2
            // (resumen ejecutivo, introducción, conclusiones, recomendaciones) no están en la
            // numeración cap_1, cap_2...: antes se guardaban como cap_1 y lo sobrescribían.
            if ((int) $chapterNode->execution_phase !== 1) return;

            // 2. Obtener los IDs de todos los subnodos del capítulo, en cualquier nivel
            $allNodeIds = $this->subtreeNodeIds($chapterNode->user_plan_id, $chapterNode->id);

            // 3. Obtener todas las preguntas del capítulo
            $chapterQuestions = Question::whereIn('plan_node_id', $allNodeIds)->get();
            if ($chapterQuestions->isEmpty()) return;

            $questionIds = $chapterQuestions->pluck('id');

            // 4. Contar respuestas válidas del usuario en esta conversación
            $answeredList = UserAnswers::where('conversation_id', $conversationId)
                ->whereIn('question_id', $questionIds)
                ->whereNotNull('answer_text')
                ->where('answer_text', '!=', '')
                ->get();

            // 5. Si todas las preguntas del capítulo ya están respondidas
            if ($answeredList->count() >= $questionIds->count()) {

                // Obtenemos solo los capítulos (nivel 1) de este plan ordenados
            $rootNodes = PlanNode::where('user_plan_id', $chapterNode->user_plan_id)
                ->whereNull('parent_id')
                ->where('execution_phase', 1)
                ->orderBy('orden', 'asc')
                ->orderBy('id', 'asc')
                ->pluck('id')
                ->toArray();

            $index = array_search($chapterNode->id, $rootNodes);
            $numeroCapitulo = ($index !== false) ? ($index + 1) : 1;

                // Cada respuesta va con lo que escribió el estudiante: el resumen toma de ahí los datos y la medida
                // de cada afirmación, y de la redacción solo el contexto (las respuestas calculadas no tienen original)
                $originals = $this->studentOriginals($conversationId, $answeredList->pluck('question_id')->all());
                $qaData = [];
                foreach ($chapterQuestions as $q) {
                    $ans = $answeredList->firstWhere('question_id', $q->id);
                    if ($ans) {
                        $qaData[] = [
                            'pregunta' => $q->question_text,
                            'estudiante' => $originals[$q->id] ?? null,
                            'respuesta' => $ans->answer_text,
                        ];
                    }
                }

                // Disparamos la consolidación del plan_context
                $this->aiService->consolidarCapituloPlanContext(
                    $conversationId,
                    $numeroCapitulo,
                    $chapterNode->titulo ?? "Capítulo {$numeroCapitulo}",
                    $qaData
                );
            }
        } catch (\Throwable $e) {
            \Log::error("Error en checkAndConsolidateChapter: " . $e->getMessage());
        }
    }

    /**
     * @throws \DomainException
     */
    public function deleteAnswersFrom(int $conversationId, ?int $startNodeId, ?int $startQuestionId = null): array
    {
        return DB::transaction(function () use ($conversationId, $startNodeId, $startQuestionId) {

            $conversation = Conversation::findOrFail($conversationId);
            $userPlanId = $conversation->user_plan_id;

            // Solo contiene preguntas de la Fase 1 de esta estructura: una pregunta ajena no se encuentra
            $ordered = $this->orderedQuestions($userPlanId, 1);

            // 1. Desde el punto de inicio hasta el final de la Fase 1
            $startIndex = $startQuestionId !== null
                ? $this->questionStartIndex($ordered, $startQuestionId)
                : $this->nodeStartIndex($ordered, $userPlanId, (int) $startNodeId);

            $phase1Items = array_slice($ordered, $startIndex);
            $affectedRootIds = array_unique(array_column($phase1Items, 'root_id'));

            // 2. Más todas las preguntas de la Fase 2
            $questionIds = array_merge(
                array_map(fn ($item) => $item['question']->id, $phase1Items),
                array_map(fn ($item) => $item['question']->id, $this->orderedQuestions($userPlanId, 2))
            );

            $deletedAnswers = UserAnswers::where('conversation_id', $conversationId)
                ->whereIn('question_id', $questionIds)
                ->count();

            // 3. Eliminar las respuestas de esas preguntas y todo lo asociado
            $this->deleteAnswersOf($conversationId, $questionIds);

            // El plan deja de estar completo: los anexos ya no corresponden al contenido
            $this->deleteAnnexesOf($conversationId);

            // 4. Limpiar la memoria del proyecto (thesis_context)
            $this->cleanContextAfterDelete($conversationId, $userPlanId, $affectedRootIds, $questionIds);

            return [
                'deleted_answers_count' => $deletedAnswers,
                'affected_chapters_count' => count($affectedRootIds),
            ];
        });
    }

    // El plan está completo cuando no queda ninguna pregunta sin responder, ni de la Fase 1 ni de la Fase 2
    public function isPlanCompleted(Conversation $conversation): bool
    {
        $answered = array_flip(
            UserAnswers::where('conversation_id', $conversation->id)
                ->whereNotNull('question_id')
                ->pluck('question_id')
                ->all()
        );

        foreach ([1, 2] as $phase) {
            $ordered = $this->orderedQuestions($conversation->user_plan_id, $phase);

            if ($this->firstUnansweredIndex($ordered, $answered) !== null) {
                return false;
            }
        }

        return true;
    }

    // Elimina los anexos de la conversación con sus archivos
    public function deleteAnnexesOf(int $conversationId): void
    {
        $annexes = Annex::where('conversation_id', $conversationId)->get(['id', 'file_path']);

        Storage::disk('public')->delete($annexes->pluck('file_path')->all());
        Annex::whereIn('id', $annexes->pluck('id'))->delete();
    }

    // Posición de esa pregunta en el orden de la Fase 1
    private function questionStartIndex(array $ordered, int $questionId): int
    {
        foreach ($ordered as $index => $item) {
            if ((int) $item['question']->id === $questionId) {
                return $index;
            }
        }

        throw new \DomainException('La pregunta seleccionada no pertenece a la fase de desarrollo de capítulos.');
    }

    // Posición de la primera pregunta del nodo (o de sus subnodos) en el orden de la Fase 1
    private function nodeStartIndex(array $ordered, int $userPlanId, int $nodeId): int
    {
        $startNode = PlanNode::where('id', $nodeId)
            ->where('user_plan_id', $userPlanId)
            ->where('execution_phase', 1)
            ->first();

        if (!$startNode) {
            throw new \DomainException('La sección seleccionada no pertenece a la fase de desarrollo de capítulos.');
        }

        $subtreeIds = array_flip($this->subtreeNodeIds($userPlanId, $startNode->id));

        foreach ($ordered as $index => $item) {
            if (isset($subtreeIds[$item['question']->plan_node_id])) {
                return $index;
            }
        }

        throw new \DomainException('La sección seleccionada no tiene preguntas.');
    }

    // Id del nodo y de todos sus descendientes, en cualquier nivel
    private function subtreeNodeIds(int $userPlanId, int $nodeId): array
    {
        $childrenByParent = PlanNode::where('user_plan_id', $userPlanId)
            ->get(['id', 'parent_id'])
            ->groupBy('parent_id');

        $ids = [];
        $pending = [$nodeId];

        while ($pending) {
            $current = array_pop($pending);
            $ids[] = $current;

            foreach ($childrenByParent->get($current, collect()) as $child) {
                $pending[] = $child->id;
            }
        }

        return $ids;
    }

    // ===== MODIFICAR RESPUESTA: editar una respuesta ya guardada de la Fase 1 =====

    // Preguntas de la Fase 1 ya respondidas, agrupadas por capítulo
    public function answeredForModification(Conversation $conversation): array
    {
        $answered = UserAnswers::where('conversation_id', $conversation->id)
            ->whereNotNull('question_id')
            ->whereNotNull('answer_text')
            ->where('answer_text', '!=', '')
            ->pluck('question_id')
            ->flip();

        $titles = PlanNode::where('user_plan_id', $conversation->user_plan_id)->pluck('titulo', 'id');
        $chapters = [];

        foreach ($this->orderedQuestions($conversation->user_plan_id, 1) as $item) {
            $question = $item['question'];

            if (!isset($answered[$question->id])) {
                continue;
            }

            $rootId = $item['root_id'];
            $chapters[$rootId] ??= ['chapter_id' => $rootId, 'chapter' => (string) ($titles[$rootId] ?? ''), 'questions' => []];
            $chapters[$rootId]['questions'][] = [
                'id' => $question->id,
                'text' => $question->question_text,
                'section' => (string) ($titles[$question->plan_node_id] ?? ''),
            ];
        }

        return array_values($chapters);
    }

    // Respuesta que figura en el plan, para modificarla
    public function modificationData(Conversation $conversation, int $questionId): array
    {
        $ordered = $this->orderedQuestions($conversation->user_plan_id, 1);
        $question = $ordered[$this->questionStartIndex($ordered, $questionId)]['question'];

        $answer = UserAnswers::withCount(['files', 'tables'])
            ->where('conversation_id', $conversation->id)
            ->where('question_id', $questionId)
            ->first();

        if (!$answer || trim((string) $answer->answer_text) === '') {
            throw new \DomainException('Esta pregunta todavía no tiene una respuesta guardada.');
        }

        return [
            'question_id' => $question->id,
            'question' => $question->question_text,
            'section' => (string) PlanNode::where('id', $question->plan_node_id)->value('titulo'),
            'answer_text' => $answer->answer_text,
            'has_table' => $answer->tables_count > 0,
            'has_files' => $answer->files_count > 0,
        ];
    }

    // Guarda la modificación; si es de fondo, borra lo posterior, actualiza los datos conocidos y el resumen
    /**
     * Texto de una respuesta modificada, en lenguaje académico. En "Modificar respuesta" el estudiante suele editar la
     * redacción guardada; si en cambio escribe en sus palabras, en primera persona ("mis amigos me piden…", "la encuesta
     * que hice…"), se redacta como una respuesta normal: mismas cifras y datos, nada agregado. Si la redacción cambia o
     * agrega una cifra, o falla, se guarda el texto tal como lo escribió.
     */
    public function academicText(int $conversationId, int $questionId, string $text): string
    {
        $plain = mb_strtolower(\Illuminate\Support\Str::ascii($text));
        if (!preg_match('/\b(yo|mi|mis|me|nosotros|nuestro|nuestra|nuestros|nuestras|tengo|pongo|quiero|pienso|creo|cobro|cobrare|hice|hare|pedire|vendere|compro|comprare|pago|pagare|contratare|atiendo)\b/u', $plain)) {
            return $text;
        }
        $question = $questionId > 0 ? Question::find($questionId) : null;
        $prompt = <<<PROMPT
Redacta en lenguaje académico, en tercera persona, la respuesta del autor de un plan de negocio de tesis a esta pregunta.

PREGUNTA: {$question?->question_text}
INDICACIÓN: {$question?->question_detail}

TEXTO DEL AUTOR:
{$text}

REGLAS:
- Conserva exactamente todas las cifras, con su unidad, y todos los datos, nombres y condiciones del texto.
- No agregues información, causas, beneficios, promesas, conclusiones ni cifras que el texto no tenga. No escribas lo que no se dijo ("no se especifica…").
- No menciones al autor, al tesista ni al estudiante: el texto es la tesis misma.
- Sigue el formato de la INDICACIÓN si lo tiene; si no, entre 30 y 200 palabras, sin alargar.

Responde solo con este JSON: {"resp": "..."}
PROMPT;
        try {
            $result = app(OpenAIService::class)->json($prompt, ['model' => config('services.openai.generation_model'), 'temperature' => 0]);
            $redacted = trim((string) ($result['resp'] ?? ''));
        } catch (\Throwable $e) {
            \Log::warning('Modificar respuesta: no se pudo redactar el texto: ' . $e->getMessage());

            return $text;
        }
        $calculator = app(CalculationService::class);
        $origins = $calculator->originsText($text, (string) $question?->question_text);
        if ($redacted === '' || $calculator->missingFigures($text, $redacted) || $calculator->untracedFigures($redacted, $origins)) {
            \Log::info('Modificar respuesta: la redacción cambiaba cifras, se guarda el texto del estudiante', ['question_id' => $questionId]);

            return $text;
        }
        // Si la redacción afirma más de lo que dijo el estudiante ("garantiza", "inexistencia de…"), vale más su texto
        try {
            $writings = $this->studentWritings($conversationId) . "\n" . $text;
        } catch (\Throwable $e) {
            $writings = $text;
        }
        if ($calculator->exaggerations($redacted, $writings) || $calculator->periodMismatches($redacted, $text)) {
            \Log::info('Modificar respuesta: la redacción exageraba, se guarda el texto del estudiante', ['question_id' => $questionId]);

            return $text;
        }

        return $calculator->withoutMissingInfoSentences($redacted) ?? $redacted;
    }

    public function applyModification(Conversation $conversation, int $questionId, string $text, bool $deep): array
    {
        // Lo que se guarda como respuesta va redactado; lo que escribió el estudiante queda en su mensaje (de ahí se
        // leen las cifras)
        $stored = $this->academicText($conversation->id, $questionId, $text);
        $ordered = $this->orderedQuestions($conversation->user_plan_id, 1);
        $index = $this->questionStartIndex($ordered, $questionId);

        $answer = UserAnswers::where('conversation_id', $conversation->id)
            ->where('question_id', $questionId)
            ->first();

        if (!$answer) {
            throw new \DomainException('Esta pregunta todavía no tiene una respuesta guardada.');
        }

        $deleted = 0;

        DB::transaction(function () use ($conversation, $questionId, $text, $stored, $deep, $ordered, $index, $answer, &$deleted) {

            if ($deep) {
                $after = array_slice($ordered, $index + 1);
                $deleteIds = array_merge(
                    array_map(fn ($item) => $item['question']->id, $after),
                    array_map(fn ($item) => $item['question']->id, $this->orderedQuestions($conversation->user_plan_id, 2))
                );

                $deleted = UserAnswers::where('conversation_id', $conversation->id)
                    ->whereIn('question_id', $deleteIds)
                    ->count();

                $this->deleteAnswersOf($conversation->id, $deleteIds);
                $this->deleteAnnexesOf($conversation->id);

                // El capítulo de la pregunta modificada también pierde su resumen (tenía el dato
                // anterior), y sus datos conocidos vuelven al valor previo a esa respuesta
                $this->cleanContextAfterDelete(
                    $conversation->id,
                    $conversation->user_plan_id,
                    array_unique([...array_column($after, 'root_id'), $ordered[$index]['root_id']]),
                    [...$deleteIds, $questionId]
                );
            }

            $answer->answer_text = $stored;
            $answer->answer_summary = null;
            $answer->save();

            // El texto nuevo queda como lo último que escribió el estudiante: de él se extraen las cifras
            DB::table('conversation_messages')->insert([
                'conversation_id' => $conversation->id,
                'question_id' => $questionId,
                'role' => 'user',
                'message_text' => self::LABEL_RESPUESTA . "\n" . $text,
                'image_ia_count' => 0,
                'created_at' => now(),
            ]);

            // Una cita que se borró del texto ya no debe figurar en las referencias
            app(ReferenceService::class)->pruneUncited($conversation->id, $answer->id, $stored);
        });

        if ($deep) {
            $context = ThesisContext::where('conversation_id', $conversation->id)->first();

            if ($context) {
                app(ThesisContextService::class)->knownDataFromModification(
                    $context,
                    app(\App\Services\Prompts\PlanPromptResolver::class)->forConversation($conversation),
                    $text,
                    $questionId
                );
            }

            // Si el capítulo sigue completo (la pregunta modificada era la última), se resume de nuevo
            $this->checkAndConsolidateChapter($conversation->id, $questionId);
        }

        $this->queueAnswerProcessing($conversation->id, $questionId);

        return ['deep' => $deep, 'deleted_answers_count' => $deleted];
    }

    private function cleanContextAfterDelete(int $conversationId, int $userPlanId, array $affectedRootIds, array $questionIds): void
    {
        $context = ThesisContext::where('conversation_id', $conversationId)->first();

        if (!$context) {
            return;
        }

        $planContext = $context->plan_context ?? [];

        // Capítulos de la Fase 1 en el mismo orden que usa checkAndConsolidateChapter (cap_1, cap_2...)
        $rootNodes = PlanNode::where('user_plan_id', $userPlanId)
            ->whereNull('parent_id')
            ->where('execution_phase', 1)
            ->orderBy('orden', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $remainingSummaries = [];

        foreach ($rootNodes->values() as $index => $root) {
            $capKey = 'cap_' . ($index + 1);

            if (in_array($root->id, $affectedRootIds)) {
                $planContext[$capKey] = null;
            } elseif (!empty($planContext[$capKey])) {
                $remainingSummaries[] = "{$root->titulo}:\n{$planContext[$capKey]}";
            }
        }

        $planContext['resumen_general'] = $remainingSummaries ? implode("\n\n", $remainingSummaries) : null;

        // Datos de Impulsa cambiados en las preguntas borradas: vuelven al valor que tenían antes
        $assistantData = $context->assistant_context ?? [];
        app(ThesisContextService::class)->revertKnownData($assistantData, $planContext, $questionIds);

        // Copias de "Volver a la pregunta anterior" de las preguntas borradas
        foreach ($questionIds as $questionId) {
            unset($planContext[self::RESTORE_KEY][$questionId]);
        }

        $context->assistant_context = $assistantData;
        $context->plan_context = $planContext;
        $context->save();
    }

    // Elimina las respuestas de esas preguntas con sus archivos, tablas, referencias y mensajes de la bitácora
    /**
     * Datos financieros que salieron de esas respuestas: se borran con ellas (sus ventas y costos por producto
     * caen en cascada). Si ya no queda ninguna cifra de una respuesta, también se borran los supuestos que se
     * agregaron en la ventana, para empezar de cero. La confirmación anterior deja de valer.
     */
    private function deleteFinancialDataOf(int $conversationId, array $questionIds): void
    {
        $deleted = \App\Models\FinancialData::where('conversation_id', $conversationId)
            ->whereIn('question_id', $questionIds)
            ->delete();

        if (!$deleted) {
            return;
        }

        if (!\App\Models\FinancialData::where('conversation_id', $conversationId)->whereNotNull('question_id')->exists()) {
            \App\Models\FinancialData::where('conversation_id', $conversationId)->delete();
        }

        $context = ThesisContext::where('conversation_id', $conversationId)->first();
        if ($context && isset(($context->plan_context ?? [])['finanzas'])) {
            $planContext = $context->plan_context;
            unset($planContext['finanzas']);
            $context->plan_context = $planContext;
            $context->save();
        }
    }

    private function deleteAnswersOf(int $conversationId, array $questionIds): void
    {
        if (empty($questionIds)) {
            return;
        }

        $answerIds = UserAnswers::where('conversation_id', $conversationId)
            ->whereIn('question_id', $questionIds)
            ->pluck('id')
            ->toArray();

        if (!empty($answerIds)) {
            // Eliminar carpetas de archivos físicos en storage
            foreach ($answerIds as $ansId) {
                Storage::disk('public')->deleteDirectory("answers/{$ansId}");
            }

            // Eliminar registros dependientes de las respuestas
            DB::table('answer_files')->whereIn('answer_id', $answerIds)->delete();
            DB::table('answer_reference_rel')->whereIn('answer_id', $answerIds)->delete();
            Tabla::whereIn('answer_id', $answerIds)->delete();

            // Eliminar las respuestas del usuario
            UserAnswers::whereIn('id', $answerIds)->delete();

            // Referencias que ya no cita ninguna respuesta
            app(ReferenceService::class)->deleteOrphans((int) $conversationId);
        }

        $this->deleteFinancialDataOf($conversationId, $questionIds);

        // Eliminar historial de mensajes IA de esas preguntas
        DB::table('conversation_messages')
            ->where('conversation_id', $conversationId)
            ->whereIn('question_id', $questionIds)
            ->delete();
    }

    /**
     * @return array<int, array{question: Question, root_id: int}>
     */
    public function orderedQuestions(int $userPlanId, int $phase): array
    {
        $nodes = PlanNode::with(['questions' => fn ($query) => $query->orderBy('order_index')])
            ->where('user_plan_id', $userPlanId)
            ->where('execution_phase', $phase)
            ->orderBy('orden')
            ->orderBy('id')
            ->get();

        $nodesByParent = $nodes->groupBy('parent_id');
        $ordered = [];

        $walk = function ($parentId, ?int $rootId) use (&$walk, &$ordered, $nodesByParent) {
            $children = $nodesByParent->get($parentId, collect())
                ->sortBy([['orden', 'asc'], ['id', 'asc']]);

            foreach ($children as $node) {
                $chapterId = $rootId ?? $node->id;

                foreach ($node->questions as $question) {
                    $ordered[] = ['question' => $question, 'root_id' => $chapterId];
                }

                $walk($node->id, $chapterId);
            }
        };

        $walk(null, null);

        return $ordered;
    }

    /**
     * Indica si se puede volver desde la pregunta actual
     * @return array{allowed: bool, reason: ?string, previous: ?Question, current: ?Question}
     */
    public function goBackInfo(Conversation $conversation, ?int $questionId = null): array
    {
        $deny = fn (string $reason) => ['allowed' => false, 'reason' => $reason, 'previous' => null, 'current' => null];
        $closedMessage = 'Estás en la primera pregunta de este capítulo. El capítulo anterior ya está cerrado.';

        $answered = array_flip(
            UserAnswers::where('conversation_id', $conversation->id)
                ->whereNotNull('question_id')
                ->pluck('question_id')
                ->all()
        );

        // Misma regla que getConversationPlan: la Fase 2 empieza cuando la Fase 1 está completa
        $phase = 1;
        $ordered = $this->orderedQuestions($conversation->user_plan_id, 1);
        $currentIndex = $this->firstUnansweredIndex($ordered, $answered);

        if ($currentIndex === null) {
            $phase = 2;
            $ordered = $this->orderedQuestions($conversation->user_plan_id, 2);
            $currentIndex = $this->firstUnansweredIndex($ordered, $answered);
        }

        if ($currentIndex === null) {
            return $deny('El plan ya está completo.');
        }

        $current = $ordered[$currentIndex];

        if ($questionId !== null && (int) $current['question']->id !== $questionId) {
            return $deny('La pregunta que estás viendo ya no es la actual. Recarga la página.');
        }

        if ($currentIndex === 0) {
            return $deny($phase === 1 ? 'Estás en la primera pregunta del plan.' : $closedMessage);
        }

        $previous = $ordered[$currentIndex - 1];

        // Solo dentro del capítulo actual: un capítulo cerrado ya está en el resumen general
        if ($previous['root_id'] !== $current['root_id']) {
            return $deny($closedMessage);
        }

        return [
            'allowed'  => true,
            'reason'   => null,
            'previous' => $previous['question'],
            'current'  => $current['question'],
        ];
    }

    /**
     * @throws \DomainException
     */
    public function goBack(Conversation $conversation, int $questionId): array
    {
        return DB::transaction(function () use ($conversation, $questionId) {

            $info = $this->goBackInfo($conversation, $questionId);

            if (!$info['allowed']) {
                throw new \DomainException($info['reason']);
            }

            $previous = $info['previous'];
            $current = $info['current'];

            $answer = UserAnswers::with(['files', 'tables'])
                ->where('conversation_id', $conversation->id)
                ->where('question_id', $previous->id)
                ->first();

            // Respuesta automática de la IA: no hay texto del tesista, se carga la respuesta guardada
            $copy = [
                'user_input' => $this->lastUserInput($conversation->id, $previous->id)
                    ?? (string) ($answer?->answer_text ?? ''),
                'table'      => $this->aiTableOf($answer),
                'files'      => $this->attachedFileNames($answer),
                'created_at' => now()->toDateTimeString(),
            ];

            $this->deleteAnswersOf($conversation->id, [$previous->id]);

            $context = ThesisContext::firstOrCreate(
                ['conversation_id' => $conversation->id],
                ['user_plan_id' => $conversation->user_plan_id, 'confidence' => 0]
            );

            $planContext = $context->plan_context ?? [];
            $assistantData = $context->assistant_context ?? [];

            app(ThesisContextService::class)->revertKnownData(
                $assistantData,
                $planContext,
                [(int) $previous->id, (int) $current->id]
            );
            // Solo la pregunta a la que se vuelve recupera su texto. Las copias anteriores se
            // descartan: si se vuelve de la 4 a la 3, al responder la 3 la 4 aparece vacía.
            $planContext[self::RESTORE_KEY] = [$previous->id => $copy];

            $context->assistant_context = $assistantData;
            $context->plan_context = $planContext;
            $context->save();

            return ['question_id' => $previous->id];
        });
    }

    // Copia guardada al volver a esta pregunta, o null si no hay
    public function restoredAnswer(int $conversationId, int $questionId): ?array
    {
        $planContext = ThesisContext::where('conversation_id', $conversationId)->first()?->plan_context;

        return $planContext[self::RESTORE_KEY][$questionId] ?? null;
    }

    // La pregunta ya se volvió a responder: la copia no hace falta
    private function clearRestoredAnswer(int $conversationId, int $questionId): void
    {
        $context = ThesisContext::where('conversation_id', $conversationId)->first();
        $planContext = $context?->plan_context ?? [];

        if (!isset($planContext[self::RESTORE_KEY][$questionId])) {
            return;
        }

        unset($planContext[self::RESTORE_KEY][$questionId]);
        $context->plan_context = $planContext;
        $context->save();
    }

    private function firstUnansweredIndex(array $ordered, array $answered): ?int
    {
        foreach ($ordered as $index => $item) {
            if (!isset($answered[$item['question']->id])) {
                return $index;
            }
        }

        return null;
    }

    // Lo que escribió el tesista en su última validación de esa pregunta (null si no validó)
    private function lastUserInput(int $conversationId, int $questionId): ?string
    {
        $message = DB::table('conversation_messages')
            ->where('conversation_id', $conversationId)
            ->where('question_id', $questionId)
            ->where('role', 'user')
            ->orderByDesc('id')
            ->value('message_text');

        if ($message === null) {
            return null;
        }

        $message = trim($message);

        if ($message === '[El tesista no proporcionó información]') {
            return '';
        }

        $start = mb_strpos($message, self::LABEL_RESPUESTA);

        if ($start === false) {
            // Solo adjuntó archivos; o es un mensaje anterior a las etiquetas, que se carga completo
            $onlyFiles = str_starts_with($message, self::LABEL_IMAGEN) || str_starts_with($message, self::LABEL_DOCUMENTO);
            return $onlyFiles ? '' : $message;
        }

        $text = mb_substr($message, $start + mb_strlen(self::LABEL_RESPUESTA));

        foreach ([self::LABEL_IMAGEN, self::LABEL_DOCUMENTO] as $label) {
            $end = mb_strpos($text, "\n\n" . $label);
            if ($end !== false) {
                $text = mb_substr($text, 0, $end);
            }
        }

        return trim($text);
    }

    // Tabla generada con "Generar cuadro"
    private function aiTableOf(?UserAnswers $answer): ?array
    {
        foreach ($answer?->tables ?? [] as $tabla) {
            $data = is_string($tabla->data) ? json_decode($tabla->data, true) : $tabla->data;

            if (is_array($data) && isset($data['columns'], $data['rows'])) {
                return [
                    'title'   => $data['title'] ?? $tabla->nombre,
                    'columns' => $data['columns'],
                    'rows'    => $data['rows'],
                ];
            }
        }

        return null;
    }

    // Nombres de los archivos guardados con la respuesta, para avisar que hay que volver a adjuntarlos
    private function attachedFileNames(?UserAnswers $answer): array
    {
        return collect($answer?->files ?? [])
            ->filter(fn ($file) => !empty($file->original_name))
            ->map(fn ($file) => $file->original_name === 'imagen_ia.webp' ? 'Imagen generada por la IA' : $file->original_name)
            ->values()
            ->all();
    }
}