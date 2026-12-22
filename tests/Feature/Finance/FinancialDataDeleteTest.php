<?php

namespace Tests\Feature\Finance;

use App\Models\FinancialData as FD;
use App\Models\ThesisContext;
use App\Services\ConversationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Al eliminar respuestas (o volver a la pregunta anterior), las cifras que salieron de ellas se borran
 * y la confirmación de los datos financieros deja de valer.
 */
class FinancialDataDeleteTest extends TestCase
{
    private const CONV = 1;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('financial_data', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id');
            $table->string('grupo', 30);
            $table->string('concepto', 150);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->decimal('valor', 14, 4)->nullable();
            $table->string('texto', 100)->nullable();
            $table->unsignedBigInteger('question_id')->nullable();
            $table->string('estado', 20)->default('propuesto');
            $table->timestamps();
        });

        Schema::create('thesis_context', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('user_plan_id')->nullable();
            $table->decimal('confidence', 5, 2)->default(0);
            $table->text('assistant_context')->nullable();
            $table->text('plan_context')->nullable();
            $table->timestamps();
        });

        ThesisContext::create(['conversation_id' => self::CONV, 'confidence' => 0, 'plan_context' => ['cap_1' => 'resumen', 'finanzas' => ['confirmado_en' => '2026-12-05']]]);
    }

    private function row(string $grupo, ?int $questionId, ?int $parentId = null): FD
    {
        return FD::create(['conversation_id' => self::CONV, 'grupo' => $grupo, 'concepto' => $grupo, 'valor' => 10, 'question_id' => $questionId, 'parent_id' => $parentId]);
    }

    private function deleteFrom(array $questionIds): void
    {
        $service = app(ConversationService::class);
        (new \ReflectionMethod($service, 'deleteFinancialDataOf'))->invoke($service, self::CONV, $questionIds);
    }

    private function planContext(): array
    {
        return ThesisContext::where('conversation_id', self::CONV)->value('plan_context');
    }

    public function test_borra_las_cifras_de_esas_preguntas_y_anula_la_confirmacion(): void
    {
        $this->row('costo_fijo', 40);
        $this->row('activo', 50);
        $this->row('parametro', null);

        $this->deleteFrom([50]);

        $this->assertSame(['costo_fijo', 'parametro'], FD::orderBy('id')->pluck('grupo')->all());
        $this->assertArrayNotHasKey('finanzas', $this->planContext());
        $this->assertSame('resumen', $this->planContext()['cap_1']);
    }

    public function test_sin_cifras_de_respuestas_se_borran_tambien_las_agregadas_en_la_ventana(): void
    {
        $this->row('costo_fijo', 40);
        $this->row('parametro', null);

        $this->deleteFrom([40]);

        $this->assertSame(0, FD::count());
    }

    public function test_si_no_habia_cifras_de_esas_preguntas_no_cambia_nada(): void
    {
        $this->row('costo_fijo', 40);

        $this->deleteFrom([99]);

        $this->assertSame(1, FD::count());
        $this->assertArrayHasKey('finanzas', $this->planContext());
    }
}
