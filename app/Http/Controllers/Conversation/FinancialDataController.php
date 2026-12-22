<?php

namespace App\Http\Controllers\Conversation;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\FinancialData;
use App\Models\ThesisContext;
use App\Services\Finance\FinancialEngineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FinancialDataController extends Controller
{
    // Campos que el estudiante puede escribir en una fila
    private const CAMPOS = [
        'subgrupo', 'concepto', 'parent_id', 'valor', 'texto', 'cantidad', 'unidad', 'frecuencia',
        'periodo', 'vida_util_anios', 'horas_dia', 'dias_mes', 'tasa', 'plazo_meses', 'gracia_meses', 'fuente', 'orden', 'igv',
    ];

    public function __construct(private FinancialEngineService $engine)
    {
    }

    // Tabla completa con su cálculo y su estado
    public function index(int $conversation): JsonResponse
    {
        $this->ownedConversation($conversation);

        return response()->json($this->payload($conversation));
    }

    // Grupos que se pueden agregar para completar un faltante: parámetros y, de un producto, sus ventas o su costo variable
    private const GRUPOS_QUE_SE_AGREGAN = ['parametro', 'venta', 'costo_variable'];

    private const MENSAJE_DE_RESPUESTA = 'Este dato viene de tu respuesta: para cambiarlo, usa «Modificar respuesta» en esa pregunta.';

    public function store(Request $request, int $conversation): JsonResponse
    {
        $this->ownedConversation($conversation);
        $request->validate(['grupo' => ['required', Rule::in(self::GRUPOS_QUE_SE_AGREGAN)]]);
        $data = $this->validateRow($request, $conversation, true);

        FinancialData::create([
            ...$data,
            'conversation_id' => $conversation,
            // Lo escribió el estudiante en la tabla: no viene de una pregunta y ya está revisado
            'question_id' => null,
            'estado' => FinancialData::CONFIRMADO,
        ]);

        return response()->json($this->payload($conversation), 201);
    }

    public function update(Request $request, int $conversation, int $row): JsonResponse
    {
        $this->ownedConversation($conversation);
        $model = $this->ownedRow($conversation, $row);
        $data = $this->validateRow($request, $conversation, false, $model->grupo);

        // Un dato de una respuesta solo admite llenar sus campos vacíos (lo que falta para calcular) o cambiar un 0:
        // un bien o un trabajo que quedó en 0 se puede valorizar después, y un 0 escrito por error se corrige aquí
        if ($model->question_id !== null) {
            $data = array_filter($data, fn ($value, $field) => $model->{$field} === null
                || (is_numeric($model->{$field}) && (float) $model->{$field} == 0.0), ARRAY_FILTER_USE_BOTH);
            if (!$data) {
                return response()->json(['message' => self::MENSAJE_DE_RESPUESTA, ...$this->payload($conversation)], 422);
            }
        }

        // Un valor de ley guardado al confirmar que el estudiante cambia pasa a ser suyo
        if ($model->fuente === FinancialEngineService::FUENTE_LEY && array_key_exists('valor', $data) && abs((float) $data['valor'] - (float) $model->valor) > 1e-9) {
            $data['fuente'] = null;
        }
        $model->fill($data);
        $model->estado = FinancialData::CONFIRMADO;
        $model->valor_propuesto = null;
        $model->save();

        return response()->json($this->payload($conversation));
    }

    public function destroy(int $conversation, int $row): JsonResponse
    {
        $this->ownedConversation($conversation);
        $model = $this->ownedRow($conversation, $row);

        // Solo se quita lo que se agregó aquí; lo de una respuesta se quita modificando la respuesta
        if ($model->question_id !== null) {
            return response()->json(['message' => self::MENSAJE_DE_RESPUESTA, ...$this->payload($conversation)], 422);
        }
        $model->delete();

        return response()->json($this->payload($conversation));
    }

    // Resultado con cambios sin guardar: {"cambios": {"<id de fila>": {"valor": 7}}}
    public function preview(Request $request, int $conversation): JsonResponse
    {
        $this->ownedConversation($conversation);
        $request->validate(['cambios' => 'present|array']);

        $rows = $this->engine->rows($conversation);
        $overrides = [];
        foreach ((array) $request->input('cambios') as $id => $fields) {
            if ($rows->contains('id', (int) $id) && is_array($fields)) {
                $overrides[(int) $id] = array_intersect_key($fields, array_flip(self::CAMPOS));
            }
        }

        $calculation = $this->engine->compute($rows, $overrides);

        return response()->json(['calculo' => $calculation]);
    }

    public function confirm(int $conversation): JsonResponse
    {
        $model = $this->ownedConversation($conversation);
        $results = app(\App\Services\Finance\FinancialResultsService::class);
        // Si ya se había confirmado, las respuestas de resultado guardadas pueden usar cifras anteriores
        $previouslyConfirmed = !empty(((\App\Models\ThesisContext::where('conversation_id', $conversation)->value('plan_context') ?? [])['finanzas']['confirmado_en'] ?? null));
        $result = $this->engine->confirm($conversation);

        if (!$result['confirmado']) {
            return response()->json([
                'message' => 'Completa los datos que faltan antes de confirmar.',
                ...$this->payload($conversation),
            ], 422);
        }

        // Fuente única: los datos conocidos financieros pasan a tener los valores del motor
        $results->syncKnownData($conversation, app(\App\Services\Prompts\PlanPromptResolver::class)->forConversation($model));
        // Tablas que salen de los datos (pronóstico de ventas, activos, planilla): con las cifras confirmadas
        app(\App\Services\TableTemplateService::class)->refreshDataTables($conversation);
        // Las respuestas automáticas que quedaron con cifras anteriores se rehacen solas, después de responder
        if ($previouslyConfirmed) {
            dispatch(function () use ($conversation) {
                try {
                    app(\App\Services\ChapterReviewService::class)->refreshAutomaticAnswers($conversation);
                } catch (\Throwable $e) {
                    \Log::warning('No se pudieron rehacer las respuestas automáticas: ' . $e->getMessage(), ['conversation_id' => $conversation]);
                }
            })->afterResponse();
        }

        return response()->json([
            ...$this->payload($conversation),
            'respuestas_desactualizadas' => $previouslyConfirmed ? $results->answeredResultQuestions($conversation) : [],
        ]);
    }

    // =====================================================================

    private function payload(int $conversation): array
    {
        $rows = $this->engine->rows($conversation);
        $calculation = $this->engine->compute($rows);
        $finance = (ThesisContext::where('conversation_id', $conversation)->value('plan_context') ?? [])['finanzas'] ?? null;
        $market = app(\App\Services\Finance\MarketResultsService::class)->compute($rows);

        // Revisión por código de la coherencia del cálculo; los errores del sistema quedan en el log
        $checks = null;
        if ($calculation['resultados']) {
            $checks = app(\App\Services\Finance\FinancialChecksService::class)->check($calculation['resultados'], $rows, $market);
            $system = array_filter($checks['fallas'], fn ($rule) => $rule['tipo'] === 'sistema');
            if ($system) {
                \Illuminate\Support\Facades\Log::warning('Verificación financiera: fallas del sistema', ['conversacion' => $conversation, 'fallas' => array_values($system)]);
            }
        }

        return [
            'filas' => $rows->map(fn (FinancialData $row) => [
                'id' => $row->id,
                ...$row->only(['grupo', ...self::CAMPOS, 'question_id', 'estado', 'valor_propuesto']),
                // Para mostrar el origen: código y título actuales del nodo de la pregunta
                'origen' => $row->question_id ? $this->origin($row->question_id) : null,
            ])->values(),
            'calculo' => $calculation,
            // Mercado y operaciones (muestra, mercado, demanda, capacidad): se calculan aparte, sin esperar la confirmación
            'mercado' => $market,
            'verificaciones' => $checks,
            'estado' => $this->engine->status($rows, count($calculation['faltantes'])),
            'confirmado_en' => $finance['confirmado_en'] ?? null,
            // Valores de ley vigentes (los predeterminados, en las unidades de la tabla) y la marca de los guardados al confirmar
            'ley' => ['predeterminados' => \App\Services\Finance\FinancialFormulas::LEY, 'fuente' => FinancialEngineService::FUENTE_LEY],
        ];
    }

    // "4.1 Precio": el código y el título actuales, aunque el estudiante haya movido o renombrado el nodo
    private function origin(int $questionId): ?string
    {
        static $cache = [];

        if (!array_key_exists($questionId, $cache)) {
            $node = \App\Models\Question::query()
                ->join('plan_node', 'plan_node.id', '=', 'questions.plan_node_id')
                ->where('questions.id', $questionId)
                ->first(['plan_node.codigo', 'plan_node.titulo']);
            $cache[$questionId] = $node ? trim($node->codigo . ' ' . $node->titulo) : null;
        }

        return $cache[$questionId];
    }

    private function validateRow(Request $request, int $conversation, bool $creating, ?string $group = null): array
    {
        $group ??= $request->input('grupo');

        $rules = [
            'concepto' => [$creating ? 'required' : 'sometimes', 'string', 'max:150'],
            'subgrupo' => ['nullable', 'string', 'max:30'],
            'valor' => ['nullable', 'numeric'],
            'texto' => ['nullable', 'string', 'max:100'],
            'cantidad' => ['nullable', 'numeric', 'min:0'],
            'unidad' => ['nullable', 'string', 'max:30'],
            'frecuencia' => ['nullable', Rule::in(['mensual', 'bimestral', 'trimestral', 'semestral', 'anual', 'unica', 'dia', 'hora'])],
            'horas_dia' => ['nullable', 'numeric', 'gt:0', 'max:24'],
            'dias_mes' => ['nullable', 'numeric', 'gt:0', 'max:31'],
            'igv' => ['nullable', Rule::in(['incluido', 'aparte', 'no'])],
            'periodo' => ['nullable', 'integer', 'min:1', 'max:60'],
            'vida_util_anios' => ['nullable', 'numeric', 'gt:0'],
            'tasa' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'plazo_meses' => ['nullable', 'integer', 'min:1', 'max:600'],
            'gracia_meses' => ['nullable', 'integer', 'min:0', 'max:120'],
            'fuente' => ['nullable', 'string', 'max:200'],
            'orden' => ['nullable', 'integer'],

            'parent_id' => [
                in_array($group, FinancialEngineService::GRUPOS_DE_PRODUCTO, true) && $creating ? 'required' : 'nullable',
                'integer',
                Rule::exists('financial_data', 'id')->where('conversation_id', $conversation)->where('grupo', 'producto'),
            ],
        ];

        if ($creating) {
            $rules['grupo'] = ['required', Rule::in(FinancialEngineService::GRUPOS)];
        }
        // Un precio de 0 no se puede calcular (quedaría faltante para siempre): se rechaza al escribirlo
        if ($group === 'producto') {
            $rules['valor'] = ['nullable', 'numeric', 'gt:0'];
        }

        // Parámetros de texto con valores cerrados (MYPE o GENERAL, WACC o COK…)
        $concept = $request->input('concepto') ?? ($creating ? null : FinancialData::whereKey($request->route('row'))->value('concepto'));
        if ($group === 'parametro' && isset(FinancialEngineService::PARAMETROS_TEXTO[$concept])) {
            $rules['texto'] = ['nullable', Rule::in(FinancialEngineService::PARAMETROS_TEXTO[$concept])];
        }

        $data = $request->validate($rules, [
            'valor.gt' => 'El precio debe ser mayor que 0.',
            'vida_util_anios.gt' => 'La vida útil debe ser mayor que 0 años.',
            'horas_dia.gt' => 'Las horas de trabajo al día deben ser más de 0.',
            'dias_mes.gt' => 'Los días del mes deben ser más de 0.',
            'plazo_meses.min' => 'El plazo debe ser de al menos 1 mes.',
            '*.numeric' => 'Escribe un número.',
        ]);

        return array_intersect_key($data, array_flip(['grupo', ...self::CAMPOS]));
    }

    private function ownedConversation(int $conversation): Conversation
    {
        return Conversation::whereKey($conversation)
            ->whereHas('userPlan', fn ($query) => $query->where('user_id', auth()->id()))
            ->firstOrFail();
    }

    private function ownedRow(int $conversation, int $row): FinancialData
    {
        return FinancialData::where('conversation_id', $conversation)->whereKey($row)->firstOrFail();
    }
}
