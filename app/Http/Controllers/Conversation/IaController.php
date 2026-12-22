<?php

namespace App\Http\Controllers\Conversation;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\PlanNode;
use App\Models\Question;
use App\Services\AttachmentTextService;
use App\Services\PromptService;
use App\Services\Prompts\PlanPromptResolver;
use App\Services\ThesisContextService;
use App\Services\UploadService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use App\Services\ConversationService;
use App\Services\AnswerValidationService;
use App\Services\OpenAIService;
use App\Services\ReplicateService;
use App\Services\ReferenceService;
use App\Services\CalculationService;
use App\Services\Prompts\PlanPrompts;
use App\Models\Section;
use App\Constants\Prompts;



class IaController extends Controller
{
//
    public function __construct(
    protected ConversationService $conversationService,
    protected OpenAIService $openAIService,
    protected PromptService $promptService,
    protected UploadService $uploadService,
    private ReplicateService $replicateService, 
    protected ThesisContextService $thesisContextService,
    protected PlanPromptResolver $planPromptResolver,
    protected AnswerValidationService $answerValidationService,

    ) {}

    public function validateAnswerResponse(  Request $request, AttachmentTextService $attachmentText ) {

        $data = $request->validate([
            'generate_table' => 'boolean',
            'detail' => 'nullable|string',
            'validation' => 'nullable|string',
            'files' => 'nullable|array',
            'files.*' => 'file|mimes:jpg,jpeg,png,pdf,docx,xlsx|max:5120',
            // 'idPlan' => 'required|integer',
            // 'idSection' => 'required|integer',
            'idConversation' => 'required|integer',
            'idQuestion' => 'required|integer',
            // 'plan' => 'required|string',
            // 'title' => 'required|string',
            'description' => 'required|string',
            'question' => 'required|string',
            'response' => 'nullable|string',
            'is_visual' => 'boolean',
            // Fuentes que agregó el tesista con "Agregar fuente" (JSON)
            'sources' => 'nullable|string|max:30000',
            // 'apa' => 'nullable|string',
        ]);

        //$generateTable = $request->boolean('generate_table');

        // LEE LOS ARCHIVOS ADJUNTOS (documentos e imagen): mismo servicio que el adjunto del asistente
        $extraction = $attachmentText->extract($request->file('files') ?? []);

        if ($extraction['error']) {
            return $extraction['status'] === 503
                ? response()->json(['message' => $extraction['error']], 503)
                : $this->unreadableFile($extraction['error']);
        }

        $documentContent = $extraction['document'];
        $imageContent = $extraction['image'];

        $sourcesText = $this->sourcesText($this->requestSources($request));

        return $this->responseIA( $request, $data, $documentContent, $imageContent, $sourcesText );
   
       
    }

    private function requestSources(Request $request): array
    {
        $raw = json_decode((string) $request->input('sources', ''), true);
        $referenceService = app(ReferenceService::class);
        $sources = [];

        foreach (array_slice(is_array($raw) ? $raw : [], 0, 20) as $item) {
            if (is_array($item) && ($source = $referenceService->normalize($item))) {
                $source['excerpt'] = trim((string) ($item['excerpt'] ?? ''));
                $sources[] = $source;
            }
        }

        return $sources;
    }

    // Texto de las fuentes para los prompts, con todos sus datos para que la referencia salga exacta
    private function sourcesText(array $sources): string
    {
        if (empty($sources)) {
            return '';
        }

        $referenceService = app(ReferenceService::class);
        $lines = ["FUENTES QUE AGREGÓ EL TESISTA (úsalas: cita cada una junto a la afirmación que respalda, incluida la información de contexto del problema, del sector o de la zona; cítala en formato APA 7 e inclúyela en references copiando estos mismos datos. Déjala sin usar solo si no respalda ninguna afirmación de la respuesta):"];

        foreach ($sources as $index => $source) {
            $lines[] = ($index + 1) . '. ' . $referenceService->formatPlain($source);
            $lines[] = '   Datos: ' . json_encode(
                array_filter([
                    'authors' => $source['authors'],
                    'year' => $source['year'],
                    'title' => $source['title'],
                    'source_type' => $source['source_type'],
                    'container_title' => $source['container_title'],
                    'volume' => $source['volume'],
                    'issue' => $source['issue'],
                    'pages' => $source['pages'],
                    'publisher' => $source['publisher'],
                    'url' => $source['url'],
                    'doi' => $source['doi'],
                ]),
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
            );

            if ($source['excerpt'] !== '') {
                $lines[] = '   Dato que aporta: ' . $source['excerpt'];
            }
        }

        return implode("\n", $lines);
    }

    // Las mismas fuentes para "Validar información": solo lo que permite comprobar que respaldan los datos externos
    private function sourcesForValidation(array $sources): string
    {
        $referenceService = app(ReferenceService::class);
        $lines = [];

        foreach ($sources as $index => $source) {
            $lines[] = ($index + 1) . '. ' . $referenceService->formatPlain($source)
                . ($source['excerpt'] !== '' ? "\n   Dato que aporta: " . $source['excerpt'] : '');
        }

        return implode("\n", $lines);
    }

    private function unreadableFile(string $message)
    {
        return response()->json([
            'success' => false,
            'file_error' => true,
            'message' => $message,
        ], 422);
    }

    public function responseIA( Request $request, array $data, string $documentContent, string $imageContent, string $sourcesText = '' ){
            //  $isVisual = $request->boolean('is_visual');
        try {
            $conversation = Conversation::find($data['idConversation']);

            if (!$conversation) {
                return response()->json([
                    'message' => 'Conversación no encontrada'
                ], 404);
            }

            // =====================================================================================
            // INICIO DONDE SE  VALIDA SI LA RESPUESTA CORRESPONDE O TIENE UNA DIRECTIVA VALIDA
            // Las revisiones están en AnswerValidationService, que también valida la
            // respuesta sugerida del modal antes de mostrarla.
            // ======================================================================================

            // La validación también ve las fuentes agregadas: una cifra externa respaldada por una de ellas
            // tiene fuente aunque la cita no esté escrita en el texto
            $validation = $this->answerValidationService->validate(
                $conversation,
                $data,
                $documentContent,
                $imageContent,
                $this->sourcesForValidation($this->requestSources($request))
            );

            $planPrompts = $validation['plan_prompts'];
            $sectionNode = $validation['section_node'];
            $parentNode = $validation['parent_node'];
            $objective = $validation['objective'];
            $result = $validation['result'];

            if (!$validation['valid']) {

                $result['response'] = '';
                $result['images'] = [];

                if ($validation['inconsistent']) {
                     $mensajeError = ($documentContent !== '' || $imageContent !== '')
                        ? 'La respuesta o sus archivos adjuntos no tienen congruencia con la información previamente registrada del proyecto.'
                        : 'La respuesta no tiene congruencia con la información previamente registrada del proyecto.';
                     // El motivo concreto (qué dato contradice qué dato registrado), para que el estudiante sepa qué corregir
                     if (trim((string) ($result['coherence_reason'] ?? '')) !== '') {
                         $mensajeError = rtrim($mensajeError, '.') . ': ' . trim($result['coherence_reason']);
                     }
                     return response()->json([
                        'is_valid' => false,
                        'score' => 0,
                        'feedback' => $mensajeError,
                        'message' => $mensajeError, 
                        'response' => $mensajeError,
                    ]);
                }
               

                // Quien no sabe qué responder (un régimen, una tasa) tiene una salida: que el sistema le proponga una
                // respuesta con los datos de su negocio
                $hint = ' Si no sabes qué responder, usa «💡 Ayúdame a responder»: te propone una respuesta con los datos de tu negocio.';
                foreach (['feedback', 'message'] as $field) {
                    if (trim((string) ($result[$field] ?? '')) !== '' && !str_contains((string) $result[$field], 'Ayúdame a responder')) {
                        $result[$field] = rtrim((string) $result[$field]) . $hint;
                    }
                }

                return response()->json($result);
            }

            //===========
            // FIN
            // ===========

            // Las fuentes agregadas se suman al material del generador (y de la bitácora) después de validar
            if ($sourcesText !== '') {
                $documentContent = trim($documentContent . "\n\n" . $sourcesText);
            }

            // Historial del generador: el capítulo en curso (resumen de cada respuesta anterior y las 2 últimas completas); el resumen general va aparte
            $generatorHistory = $this->conversationService->chapterHistory($conversation->id, (int) $data['idQuestion']);
            $thesisContext = \App\Models\ThesisContext::where('conversation_id', $conversation->id)->first();
            $documentSummary = (string) ($thesisContext?->plan_context['resumen_general'] ?? '');

            // Datos conocidos (valores aprobados): el generador los usa con su valor exacto, aunque
            // vengan de un capítulo anterior que ya no está en el historial
            $knownData = $this->thesisContextService->knownDataText(
                $thesisContext,
                $planPrompts,
                'DATOS CLAVE REGISTRADOS DEL PROYECTO (valores aprobados por el estudiante)'
            );
            // Motor financiero: con los datos confirmados, sus resultados entran al contexto y al control de cifras
            // (las cifras financieras que no coincidan con ellos se tratan como inventadas)
            // (salvo en una pregunta que alimenta ese cálculo: ahí sus resultados aún van a cambiar con esta misma respuesta,
            // y el redactor no debe escribirlos; los da el motor en sus propias preguntas)
            $feedsEngine = !empty(\App\Models\Question::find((int) $data['idQuestion'])?->financial_role['extrae']);
            if (!$feedsEngine) {
                $knownData = trim($knownData . "\n\n" . app(\App\Services\Finance\FinancialResultsService::class)->factsText($conversation->id));
            }
            // Pregunta que aporta datos al cálculo: lo que el plan ya sabe y los valores de referencia (tasas, régimen,
            // tasa de descuento, horizonte…). Si el tesista no sabe un dato técnico, se redacta con el de referencia
            $regimeFacts = null;
            if ($feedsEngine) {
                $extracts = (array) (\App\Models\Question::find((int) $data['idQuestion'])?->financial_role['extrae'] ?? []);
                try {
                    $regimeFacts = app(\App\Services\Finance\FinancialResultsService::class)->assistantGuidance($conversation->id, $extracts);
                } catch (\Throwable $e) {
                    $regimeFacts = null;
                }
                if ($regimeFacts) {
                    $knownData = trim($knownData . "\n\nVALORES DE REFERENCIA DEL PLAN PARA ESTA PREGUNTA (si el tesista no sabe un dato técnico de esta lista o pide el valor usual, redáctalo con este valor como supuesto del plan, con su origen; no digas \"el sistema\"):\n" . $regimeFacts);
                }
            }
            $structure = $this->thesisContextService->structureText($conversation->id);

            $messages = $this->promptService->buildMessagesBitacoraResponseCurrent( $planPrompts,
                                                                                    [  ...$data,    'file_content' => $documentContent,
                                                                                                    'image_content' => $imageContent,
                                                                                                    'objective' => $objective,
                                                                                                    // Indicación de la pregunta: dice qué pide y qué resultado calcula el sistema
                                                                                                    'detail' => (string) \App\Models\Question::whereKey((int) $data['idQuestion'])->value('question_detail'),
                                                                                                    'parent_node' => $parentNode,
                                                                                                    'section_node' => $sectionNode,
                                                                                                    'history' => $generatorHistory,
                                                                                                    // Estructura vigente de la tesis
                                                                                                    'structure' => $structure,
                                                                                                    'summary' => $documentSummary,
                                                                                                    'known_data' => $knownData ],

                                                                                                    $generatorHistory,
                                                                                                    $documentContent,  
                                                                                                    $imageContent, 
                                                                                                    false );

            // Pregunta que alimenta el cálculo financiero: lo que se calcula (totales, tasas, resultados, la clasificación
            // de los costos) lo da el plan financiero en sus propias preguntas; aquí solo se redacta lo que dio el estudiante
            if ($feedsEngine) {
                array_splice($messages, 1, 0, [[
                    'role' => 'system',
                    'content' => "REGLA DE ESTA PREGUNTA (sus cifras entran al cálculo financiero del plan):\n"
                        . "- Escribe solo las cifras que dio el tesista, cada una con su unidad tal como la dio (un monto en soles sigue siendo un monto en soles).\n"
                        . "- No sumes totales, no calcules resultados (tasas, WACC, VAN, rentabilidades, totales de aportes, de inversión o de costos) y no los copies de otras partes: el plan financiero los calcula en sus propias preguntas.\n"
                        . "- No clasifiques los costos en fijos o variables ni agregues para qué se usa cada uno si el tesista no lo dijo: esa clasificación la hace otra pregunta del plan.",
                ]]);
            }

            $rawReply = $this->openAIService->chat($messages, ['model' => config('services.openai.generation_model')]);

            // Las cifras calculadas vienen como {{operación}}: se calculan aquí, antes de la tabla,
            // de la bitácora y de la respuesta, para que todos usen las mismas cifras
            $calculation = $this->resolveCalculations($planPrompts, $rawReply);
            $reply = $calculation['reply'];

            // Cifras de la respuesta que no vienen de lo que recibió la IA (inventadas) y cifras que
            // escribió el tesista y no aparecen en la respuesta (omitidas): se le pide una vez corregirlas
            $origins = app(CalculationService::class)->originsText(
                $data['response'] ?? '', $data['question'] ?? '', $data['description'] ?? '', $data['validation'] ?? '',
                $objective, $documentContent, $imageContent, $generatorHistory, $documentSummary, $structure, $knownData
            );
            $studentText = (string) ($data['response'] ?? '');
            // Pregunta que alimenta el cálculo financiero: sus cifras solo pueden ser las que escribió el estudiante (o
            // las de sus adjuntos y fuentes). Ni resultados del contexto (pueden estar viejos) ni totales que sume la IA:
            // los totales y resultados los da el motor en sus tablas
            $financial = $feedsEngine;
            if ($financial) {
                // (lo que escribió en esta pregunta y en las demás, sin la redacción ni los resultados del cálculo)
                $origins = app(CalculationService::class)->originsText($studentText, $this->conversationService->studentWritings($conversation->id), $data['question'] ?? '', $documentContent, $imageContent, (string) $regimeFacts);
            }
            $allowed = fn (array $calc) => $financial ? ['calculations' => []] : $calc;
            $untraced = $this->untracedFigures($reply, $origins, $allowed($calculation));
            $missing = $this->missingFigures($reply, $studentText);

            if (!empty($untraced) || !empty($missing)) {
                \Log::info('CIFRAS POR CORREGIR EN LA RESPUESTA', ['sin_origen' => $untraced, 'omitidas' => $missing]);

                try {
                    $retryRaw = $this->openAIService->chat([
                        ...$messages,
                        ['role' => 'assistant', 'content' => $rawReply],
                        ['role' => 'user', 'content' => $this->promptService->promptFixFigures($untraced, $missing)],
                    ], ['model' => config('services.openai.generation_model')]);
                    $retryText = trim((string) (json_decode($retryRaw, true)['response'] ?? ''));

                    if ($retryText !== '') {
                        $calculation = $this->resolveCalculations($planPrompts, $retryRaw);
                        $reply = $calculation['reply'];
                        $untraced = $this->untracedFigures($reply, $origins, $allowed($calculation));
                        $missing = $this->missingFigures($reply, $studentText);
                    }
                } catch (\Throwable $e) {
                    \Log::warning('Error al regenerar la respuesta para corregir sus cifras: ' . $e->getMessage());
                }

                // Cifras que siguen sin origen: se quitan las oraciones que las tienen, si así no se pierde ninguna
                // cifra del estudiante. Una cifra inventada no llega nunca al documento
                if (!empty($untraced)) {
                    $cleaned = $this->withoutUntracedSentences($reply, $origins, $allowed($calculation), $studentText);
                    if ($cleaned !== null) {
                        \Log::info('ORACIONES CON CIFRAS SIN ORIGEN QUITADAS', ['sin_origen' => $untraced]);
                        $reply = $cleaned;
                        $untraced = [];
                    }
                }

                if (!empty($untraced) || !empty($missing)) {
                    \Log::info('CIFRAS POR CORREGIR TRAS REGENERAR', ['sin_origen' => $untraced, 'omitidas' => $missing]);
                }
            }
           

            // Montos ya registrados puestos en otro concepto ("aporte propio de S/ 40 000" cuando 40 000 es el préstamo):
            // se pide corregir una vez; si sigue, se quitan esas oraciones (sin perder ninguna cifra del estudiante)
            if ($feedsEngine) {
                $concepts = app(\App\Services\Finance\FinancialExtractionService::class)->registeredConceptsText($conversation->id);
                $mislabeledIn = fn (string $raw) => $concepts === '' ? [] : array_keys(app(CalculationService::class)->mislabeledFigures((string) (json_decode($raw, true)['response'] ?? ''), $concepts, true));
                $mislabeled = $mislabeledIn($reply);
                if ($mislabeled) {
                    \Log::info('MONTOS EN OTRO CONCEPTO EN LA RESPUESTA', ['cifras' => $mislabeled]);
                    try {
                        $retryRaw = $this->openAIService->chat([
                            ...$messages,
                            ['role' => 'assistant', 'content' => $reply],
                            ['role' => 'user', 'content' => 'Estos montos están puestos en un concepto que no es el suyo: ' . implode(', ', $mislabeled)
                                . '. Cada monto debe ir con lo que es según los datos del plan (por ejemplo, el monto de un préstamo no es un aporte). Corrige esas oraciones y devuelve la respuesta completa en el mismo formato JSON.'],
                        ], ['model' => config('services.openai.generation_model')]);
                        if (trim((string) (json_decode($retryRaw, true)['response'] ?? '')) !== '' && count($mislabeledIn($retryRaw)) < count($mislabeled)) {
                            $reply = $retryRaw;
                            $mislabeled = $mislabeledIn($reply);
                        }
                    } catch (\Throwable $e) {
                        \Log::warning('Error al corregir montos en otro concepto: ' . $e->getMessage());
                    }
                    if ($mislabeled) {
                        $replyJson = json_decode($reply, true);
                        $cleaned = is_array($replyJson) ? app(CalculationService::class)->withoutSentencesContaining((string) ($replyJson['response'] ?? ''), $mislabeled, $studentText) : null;
                        if ($cleaned !== null) {
                            $replyJson['response'] = $cleaned;
                            $reply = json_encode($replyJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                        }
                    }
                }
            }

            // Afirmaciones absolutas que el estudiante no hizo ("inexistencia de oferta", "garantiza", "creciente
            // tendencia"): se pide una vez decirlas con la medida del estudiante. No se quitan oraciones: perder
            // contenido es peor que una afirmación fuerte, y el revisor del capítulo la vuelve a mirar
            $calculator = app(CalculationService::class);
            $writings = app(\App\Services\ConversationService::class)->studentWritings($conversation->id) . "\n" . $studentText;
            $exaggerationsIn = fn (string $raw) => $calculator->exaggerations((string) (json_decode($raw, true)['response'] ?? ''), $writings);
            $exaggerations = $exaggerationsIn($reply);
            if ($exaggerations) {
                \Log::info('AFIRMACIONES EXAGERADAS EN LA RESPUESTA', ['expresiones' => $exaggerations]);
                try {
                    $retryRaw = $this->openAIService->chat([
                        ...$messages,
                        ['role' => 'assistant', 'content' => $reply],
                        ['role' => 'user', 'content' => 'Estas expresiones afirman más de lo que dijo el estudiante: «' . implode('», «', $exaggerations)
                            . '». Reescribe solo esas oraciones con la misma medida que usó el estudiante (por ejemplo, "hay poca oferta" en vez de "inexistencia de oferta", "busca" en vez de "garantiza"), sin agregar ni quitar ideas ni cifras, y devuelve la respuesta completa en el mismo formato JSON.'],
                    ], ['model' => config('services.openai.generation_model')]);
                    $retryJson = json_decode($retryRaw, true);
                    $retryText = trim((string) ($retryJson['response'] ?? ''));
                    // Se acepta solo si mejora y no cambia las cifras (ninguna nueva y ninguna del estudiante perdida)
                    $previous = (string) (json_decode($reply, true)['response'] ?? '');
                    if ($retryText !== '' && count($exaggerationsIn($retryRaw)) < count($exaggerations)
                        && empty($calculator->untracedFigures($retryText, $previous))
                        && empty($calculator->untracedFigures($previous, $retryText))) {
                        $reply = $retryRaw;
                    }
                } catch (\Throwable $e) {
                    \Log::warning('Error al moderar afirmaciones exageradas: ' . $e->getMessage());
                }
            }

            // Montos con otro período o base que el que dio el estudiante ("S/ 500 anuales" cuando dijo "al mes", "por
            // grupo" cuando dijo "por persona"): se pide corregir una vez; se acepta si mejora sin cambiar cifras
            $periodsIn = fn (string $raw) => $calculator->periodMismatches((string) (json_decode($raw, true)['response'] ?? ''), $writings);
            $periods = $periodsIn($reply);
            if ($periods) {
                \Log::info('MONTOS CON OTRO PERIODO O BASE EN LA RESPUESTA', ['montos' => $periods]);
                try {
                    $retryRaw = $this->openAIService->chat([
                        ...$messages,
                        ['role' => 'assistant', 'content' => $reply],
                        ['role' => 'user', 'content' => 'Estos montos tienen otro período o base que el que dio el estudiante: '
                            . implode('; ', array_map(fn ($f, $said) => "{$f} (el estudiante lo dio {$said})", array_keys($periods), $periods))
                            . '. Corrige solo eso en esas oraciones, sin cambiar ninguna cifra, y devuelve la respuesta completa en el mismo formato JSON.'],
                    ], ['model' => config('services.openai.generation_model')]);
                    $retryText = trim((string) (json_decode($retryRaw, true)['response'] ?? ''));
                    $previous = (string) (json_decode($reply, true)['response'] ?? '');
                    if ($retryText !== '' && count($periodsIn($retryRaw)) < count($periods)
                        && empty($calculator->untracedFigures($retryText, $previous))
                        && empty($calculator->untracedFigures($previous, $retryText))) {
                        $reply = $retryRaw;
                    }
                } catch (\Throwable $e) {
                    \Log::warning('Error al corregir el período de los montos: ' . $e->getMessage());
                }
            }

            // Relleno: el estudiante escribió poco (una o dos frases) y la redacción pasa con creces el límite del prompt
            // (60 a 120 palabras). Se pide una vez una versión más corta, sin ideas nuevas; se acepta si es más corta y
            // conserva las cifras. No aplica a las preguntas que calculan o llevan tabla, que explican resultados
            $wordsIn = fn (string $text) => preg_match_all('/[\p{L}\p{N}]+/u', $text);
            $lengthQuestion = \App\Models\Question::find((int) ($data['idQuestion'] ?? 0));
            $explainsResults = !empty($lengthQuestion?->financial_role['calcula']) || !empty($lengthQuestion?->financial_role['tabla']);
            $replyWords = $wordsIn((string) (json_decode($reply, true)['response'] ?? ''));
            if (!$explainsResults && trim($studentText) !== '' && $wordsIn($studentText) <= 40 && $replyWords > 150) {
                \Log::info('REDACCIÓN DEMASIADO LARGA PARA LO QUE ESCRIBIÓ EL ESTUDIANTE', ['palabras_estudiante' => $wordsIn($studentText), 'palabras_redaccion' => $replyWords]);
                try {
                    $retryRaw = $this->openAIService->chat([
                        ...$messages,
                        ['role' => 'assistant', 'content' => $reply],
                        ['role' => 'user', 'content' => "El estudiante escribió solo {$wordsIn($studentText)} palabras y tu redacción tiene {$replyWords}. "
                            . 'Redáctala de nuevo en 60 a 120 palabras: solo las ideas y cifras que dio el estudiante, sin implicancias, consecuencias ni detalles que él no planteó. Devuelve la respuesta completa en el mismo formato JSON.'],
                    ], ['model' => config('services.openai.generation_model')]);
                    $retryText = trim((string) (json_decode($retryRaw, true)['response'] ?? ''));
                    $previous = (string) (json_decode($reply, true)['response'] ?? '');
                    if ($retryText !== '' && $wordsIn($retryText) < $replyWords
                        && empty($calculator->untracedFigures($retryText, $previous))
                        && empty($calculator->untracedFigures($previous, $retryText))) {
                        $reply = $retryRaw;
                    }
                } catch (\Throwable $e) {
                    \Log::warning('Error al acortar la redacción: ' . $e->getMessage());
                }
            }

            // Preguntas que escribió el estudiante (las del cuestionario, una guía de entrevista): van tal cual. La
            // redacción las cambiaba por "este conjunto de preguntas" y el instrumento no aparecía en la tesis. Se pide
            // una vez incluirlas; si siguen faltando, se agregan como lista al final
            $lostQuestions = $calculator->missingQuestions($studentText, (string) (json_decode($reply, true)['response'] ?? ''));
            if ($lostQuestions) {
                \Log::info('REDACCIÓN SIN LAS PREGUNTAS DEL ESTUDIANTE', ['faltan' => $lostQuestions]);
                try {
                    $retryRaw = $this->openAIService->chat([
                        ...$messages,
                        ['role' => 'assistant', 'content' => $reply],
                        ['role' => 'user', 'content' => 'Tu redacción omitió estas preguntas que escribió el estudiante: «' . implode('», «', $lostQuestions)
                            . '». Inclúyelas todas, tal cual, como lista numerada dentro de la respuesta, sin cambiar lo demás, y devuelve la respuesta completa en el mismo formato JSON.'],
                    ], ['model' => config('services.openai.generation_model')]);
                    $retryText = trim((string) (json_decode($retryRaw, true)['response'] ?? ''));
                    if ($retryText !== '' && count($calculator->missingQuestions($studentText, $retryText)) < count($lostQuestions)) {
                        $reply = $retryRaw;
                    }
                } catch (\Throwable $e) {
                    \Log::warning('Error al recuperar las preguntas del estudiante: ' . $e->getMessage());
                }
                $replyJson = json_decode($reply, true);
                $stillLost = is_array($replyJson) ? $calculator->missingQuestions($studentText, (string) ($replyJson['response'] ?? '')) : [];
                if ($stillLost) {
                    $list = implode("\n", array_map(fn ($q, $i) => ($i + 1) . '. ' . $q, $calculator->studentQuestions($studentText), array_keys($calculator->studentQuestions($studentText))));
                    $replyJson['response'] = rtrim((string) $replyJson['response']) . "\n\nLas preguntas del instrumento son:\n" . $list;
                    $reply = json_encode($replyJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }

            // Oraciones sobre lo que el estudiante no dijo ("no se especifica si incluye IGV"): no van en la tesis
            $replyJson = json_decode($reply, true);
            if (is_array($replyJson)) {
                $withoutMissing = app(CalculationService::class)->withoutMissingInfoSentences((string) ($replyJson['response'] ?? ''));
                if ($withoutMissing !== null) {
                    $replyJson['response'] = $withoutMissing;
                    $reply = json_encode($replyJson, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
            }

            // OPCION GENERAR TABLA
            $replyTable = null; 
            $studentInput = [];

            if (!empty($data['response'])) {
                $studentInput[] = "RESPUESTA TEXTUAL DEL TESISTA:\n" . $data['response'];
            }

            if (!empty($imageContent)) {
                $studentInput[] = "EVIDENCIA VISUAL:\n" . $imageContent;
            }

            if (!empty($documentContent)) {
                $studentInput[] = "DOCUMENTACIÓN:\n" . $documentContent;
            }

            $response = implode("\n\n", $studentInput);
            if($data['generate_table'] == true ){

                // La tabla se arma desde el texto generado (si viene vacío, desde lo que escribió el tesista)
                $generatedText = trim((string) (json_decode($reply, true)['response'] ?? ''));
                $tableSource = $generatedText !== '' ? $generatedText : $response;

                // Con la pregunta, la sección y el objetivo, para que las columnas sigan lo que se pregunta
                $messageTable = $this->promptService->buildMessageTable(
                    $planPrompts,
                    $tableSource,
                    $data['question'],
                    $sectionNode,
                    $objective
                );

                // Temperatura 0: convertir datos en tabla es una tarea mecánica; con los mismos datos debe salir la misma tabla
                $tableResponse= $this->openAIService->chat( $messageTable, ['temperature' => 0] );

                $replyTable = json_decode($tableResponse, true);

                // JSON inválido, o la IA indicó que no hay datos para una tabla (sin columnas o sin filas)
                if (json_last_error() !== JSON_ERROR_NONE || empty($replyTable['columns']) || empty($replyTable['rows'])) {
                    $replyTable = null;
                }

                // La IA suma y multiplica mal: los productos y la fila de totales los calcula el código, y las filas
                // con cifras que no están en la respuesta se quitan (si eran muchas, la tabla no se pone)
                if ($replyTable !== null) {
                    $checked = app(CalculationService::class)->checkedTable($replyTable, app(CalculationService::class)->originsText($tableSource, $origins, $studentText), $studentText);
                    if ($checked['corregidas'] || $checked['quitadas']) {
                        \Log::info('TABLA REVISADA', ['corregidas' => $checked['corregidas'], 'filas_quitadas' => $checked['quitadas'], 'descartada' => $checked['table'] === null]);
                    }
                    $replyTable = $checked['table'];
                }

            }

            // CONDICIONAL PARA CREAR LA IMAGEN
            $image = null;

            $count_ia_image = $this->conversationService->IAimagesXQuestion( $data  );

            // Imagen a pedido del usuario (check). No en las preguntas con figura automática (organigrama, Canvas…):
            // la figura sale sola con FigureService y no se cruzan
            $imageQuestion = \App\Models\Question::find((int) $data['idQuestion']);
            $hasAutomaticFigure = !empty($imageQuestion?->financial_role['figura']);
            if( !$hasAutomaticFigure && $data['is_visual'] && $count_ia_image < 100  ){

                // Instrucción armada con plantilla según el tipo de imagen (logo, afiche o escena) y los datos del plan
                $datax = json_decode($reply, true);
                $promptImagen = app(\App\Services\ImagePromptService::class)->build(
                    (int) $data['idConversation'],
                    $imageQuestion,
                    (string) ($datax['response'] ?? '')
                );
                 $image = $this->replicateService->generateImage(  $promptImagen  );
            }

            // ADD CONVERSATION A LA BITACORA
            $this->saveBitacoraConversation( $data, $documentContent , $imageContent ,  $reply);
            
           
            $replyData = json_decode($reply, true);
            if (is_array($replyData)) {
                $referenceService = app(ReferenceService::class);
                $sources = $this->requestSources($request);
                $replyText = (string) ($replyData['response'] ?? '');

                // Referencias citadas en el texto, con los datos exactos de las fuentes que agregó el tesista
                $mentioned = array_filter((array) ($replyData['references'] ?? []), 'is_array');
                $complete = $referenceService->withApaText($mentioned);
                $cited = array_values(array_filter($complete, fn ($ref) => $referenceService->isCited($ref, $replyText)));
                $references = $referenceService->mergeWithSources($cited, $sources);

                // Una fuente mencionada que no se pudo registrar no se descarta en silencio (un solo aviso)
                if (empty($replyData['reference_warning'])) {
                    if (count($complete) < count($mentioned)) {
                        $replyData['reference_warning'] = 'Una fuente que mencionas no se pudo registrar: indica su autor (persona o institución).';
                    } elseif (count($cited) < count($complete)) {
                        $replyData['reference_warning'] = 'Una fuente que mencionas no quedó citada en el texto: menciona en tu respuesta el dato que tomas de ella.';
                    }
                }

                // Fuente agregada que sí está citada en el texto, aunque la IA la omitió en sus referencias
                $references = $referenceService->addCitedSources($references, $sources, $replyText);

                $replyData['references'] = $references ?: null;

                // Referencias registradas sin título: se guardan, pero se avisa cuáles completar
                $untitled = array_filter($references, fn ($ref) => ($ref['title'] ?? '') === ReferenceService::NO_TITLE);
                if ($untitled && empty($replyData['reference_warning'])) {
                    $names = array_map(fn ($ref) => '«' . ($ref['authors'][0] ?? '') . ' (' . ($ref['year'] ?? 's.f.') . ')»', $untitled);
                    $replyData['reference_warning'] = 'Falta el título de ' . implode(', ', $names) . '. Puedes completarlo con «Agregar fuente».';
                }

                // Cifra atribuida a una institución ("según el INEI", "meta del BCRP") sin su referencia: no saldría
                // en la lista de referencias
                $unreferenced = $referenceService->unreferencedAttributions($replyText, $references);
                if ($unreferenced && empty($replyData['reference_warning'])) {
                    $replyData['reference_warning'] = 'Atribuyes datos a ' . implode(', ', $unreferenced) . ' sin indicar la fuente: agrégala con «Agregar fuente» (título del documento, año y enlace) para que salga en las referencias.';
                }

                // Fuentes agregadas que no se usaron, con su motivo (para avisar al tesista)
                $replyData['unused_sources'] = $referenceService->unusedSources(
                    $references,
                    $sources,
                    is_array($replyData['unused_sources'] ?? null) ? $replyData['unused_sources'] : []
                );

                // Operaciones que el motor no pudo calcular: quedaron escritas sin resultado
                $replyData['calculation_warning'] = empty($calculation['errors']) ? null
                    : (count($calculation['errors']) === 1
                        ? 'No se pudo calcular una cifra de la respuesta; revísala antes de guardar.'
                        : 'No se pudieron calcular algunas cifras de la respuesta; revísalas antes de guardar.');

                // Cifras que siguen inventadas u omitidas tras regenerar
                $figureWarnings = [];
                if (!empty($untraced)) {
                    $figureWarnings[] = 'La respuesta incluye cifras que no aparecen en tu información (' . implode(', ', $untraced) . ').';
                }
                if (!empty($missing)) {
                    $figureWarnings[] = 'La respuesta no incluye estos datos que escribiste: ' . implode(', ', $missing) . '.';
                }
                $replyData['figure_warning'] = $figureWarnings ? implode(' ', $figureWarnings) . ' Revísala antes de guardar.' : null;
            }

            // Figura de la pregunta (organigrama, flujograma, Canvas…): sale sola con la respuesta redactada; el
            // navegador la dibuja y el estudiante puede quitarla antes de guardar
            $figure = app(\App\Services\FigureService::class)->build(
                (int) $data['idConversation'],
                \App\Models\Question::find((int) $data['idQuestion']),
                (string) (is_array($replyData) ? ($replyData['response'] ?? '') : '')
            );

            // Tabla de plantilla del apartado (FODA cruzada, pronóstico, planilla, activos): se arma sola al guardar;
            // aquí se muestra cómo quedará con esta respuesta, sin guardar nada
            $templateTable = app(\App\Services\TableTemplateService::class)->preview(
                (int) $data['idConversation'],
                (int) $data['idQuestion'],
                (string) ($data['response'] ?? ''),
                (string) (is_array($replyData) ? ($replyData['response'] ?? '') : '')
            );

            return response()->json([
                'is_valid' => true ,
                'response' => $replyData,
                'table' => $replyTable ,
                'template_table' => $templateTable,
                'image' => $image,
                'figure' => $figure,
                'count_ia_image' => $count_ia_image
            ]);
         } catch (\Throwable $e) {

            \Log::error('Error en responseIA', [
                'exception' => $e,
                'conversation_id' => $data['idConversation'] ?? null,
            ]);

            // Sin conexión con el servicio externo (corte de internet o de DNS) tras los reintentos
            if ($e instanceof \Illuminate\Http\Client\ConnectionException) {
                return response()->json([
                    'is_valid' => false,
                    'message' => 'No se pudo conectar. Inténtalo de nuevo en unos segundos.',
                ], 503);
            }

            return response()->json([
                'is_valid' => false,
                'message' => 'Ocurrió un error al procesar la solicitud.',
            ], 500);
        }

    }

    // Calcula las marcas {{…}} del generador y revisa su interpretación
    private function resolveCalculations(PlanPrompts $plan, string $reply): array
    {
        $data = json_decode($reply, true);

        if (!is_array($data) || !str_contains($reply, '{{')) {
            return ['reply' => $reply, 'errors' => [], 'calculations' => []];
        }

        $resolved = app(CalculationService::class)->resolveArray($data);
        $data = $resolved['data'];
        $text = (string) ($data['response'] ?? '');

        \Log::info('CALCULOS DE LA RESPUESTA', [
            'calculations' => $resolved['calculations'],
            'errors' => $resolved['errors'],
        ]);

        if (!empty($resolved['calculations']) && trim($text) !== '') {
            try {
                $review = $this->openAIService->json(
                    $this->promptService->promptReviewCalculations($plan, $text, $resolved['calculations'])
                );
                $revised = trim((string) ($review['response'] ?? ''));

                if ($revised !== '' && $this->sameNumbers($text, $revised)) {
                    $data['response'] = $revised;
                } else {
                    \Log::info('REVISION DE CALCULOS DESCARTADA (cambió cifras o vino vacía)', ['revised' => $revised]);
                }
            } catch (\Throwable $e) {
                \Log::warning('Error en la revisión de cálculos: ' . $e->getMessage());
            }
        }

        return [
            'reply' => json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'errors' => $resolved['errors'],
            'calculations' => $resolved['calculations'],
        ];
    }

    // Cifras del texto de la respuesta que no aparecen en los orígenes ni en los cálculos
    private function untracedFigures(string $reply, string $origins, array $calculation): array
    {
        $text = (string) (json_decode($reply, true)['response'] ?? '');

        return trim($text) === ''
            ? []
            : app(CalculationService::class)->untracedFigures($text, $origins, $calculation['calculations'] ?? []);
    }

    /**
     * La respuesta sin las oraciones que tienen cifras sin origen. Null si así se perdería una cifra del estudiante
     * o quedaría vacía (entonces se deja y se avisa).
     */
    private function withoutUntracedSentences(string $reply, string $origins, array $calculation, string $studentText): ?string
    {
        $data = json_decode($reply, true);
        if (!is_array($data)) {
            return null;
        }
        $cleaned = app(CalculationService::class)->withoutUntracedSentences((string) ($data['response'] ?? ''), $origins, $studentText, $calculation['calculations'] ?? []);
        if ($cleaned === null) {
            return null;
        }
        $data['response'] = $cleaned;

        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    // Cifras que escribió el tesista y que no aparecen en el texto de la respuesta
    private function missingFigures(string $reply, string $studentText): array
    {
        $text = (string) (json_decode($reply, true)['response'] ?? '');

        return trim($text) === '' || trim($studentText) === ''
            ? []
            : app(CalculationService::class)->missingFigures($studentText, $text);
    }

    // Las dos versiones del texto tienen exactamente las mismas cifras
    private function sameNumbers(string $a, string $b): bool
    {
        $numbers = function (string $text): array {
            preg_match_all('/\d+(?:[.,]\d+)*/u', $text, $match);
            sort($match[0]);

            return $match[0];
        };

        return $numbers($a) === $numbers($b);
    }

    private function saveBitacoraConversation(array $data, string $documentContent ,string $imageContent, string $reply): void
    {
        
        $userMessageParts = [];

        if (!empty($data['response'])) {
            $userMessageParts[] = ConversationService::LABEL_RESPUESTA . "\n" . $data['response'];
        }

        if (!empty($imageContent)) {
            $userMessageParts[] = ConversationService::LABEL_IMAGEN . "\n" . $imageContent;
        }

        if (!empty( $documentContent  )) {
            $userMessageParts[] = ConversationService::LABEL_DOCUMENTO . "\n" . $documentContent;
        }

        $userMessage = implode("\n\n", $userMessageParts);

        if (empty($userMessage)) {
            $userMessage = '[El tesista no proporcionó información]';
        }

        $this->conversationService->saveMessage(
            $data,
            $userMessage,
            'user'
        );

        $this->conversationService->saveMessage(
            $data,
            $reply,
            'system'
        );

        // $conversation = Conversation::find($data['idConversation']);
        // $this->thesisContextService->updateContextFromAnswer ( $data['idConversation'], $conversation->user_plan_id  , $data['idQuestion'],  $reply);

    }

    public function getReplicatePrediction(string $id)
    {
        
        $prediction = $this->replicateService->getPrediction($id);

        return response()->json([
            'status' => $prediction['status'] ?? null,
            'output' => $prediction['output'] ?? null,
            'error' => $prediction['error'] ?? null,
            'prediction' => $prediction
        ]);
    }
}
