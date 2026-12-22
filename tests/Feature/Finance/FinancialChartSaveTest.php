<?php

namespace Tests\Feature\Finance;

use App\Services\ConversationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class FinancialChartSaveTest extends TestCase
{
    private const ANSWER = 7;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        Schema::create('answer_files', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('answer_id');
            $table->string('file_type', 20)->nullable();
            $table->string('file_path')->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime_type')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('description')->nullable();
            $table->text('fuente')->nullable();
            $table->text('metadata')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    private function save(array $data): void
    {
        $service = app(ConversationService::class);
        (new \ReflectionMethod($service, 'saveFinancialChart'))->invoke($service, self::ANSWER, $data);
    }

    private function png(): string
    {
        $image = imagecreatetruecolor(4, 3);
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,' . base64_encode(ob_get_clean());
    }

    private function charts(): \Illuminate\Support\Collection
    {
        return DB::table('answer_files')->where('original_name', ConversationService::FINANCIAL_CHART_NAME)->get();
    }

    public function test_guarda_la_imagen_como_figura_con_titulo_y_nota(): void
    {
        $this->save(['chart_image' => $this->png(), 'chart_title' => 'Punto de equilibrio mensual', 'chart_note' => 'El punto de equilibrio es de 1 069 vasos al mes.']);

        $chart = $this->charts()->sole();
        $this->assertSame('image', $chart->file_type);
        $this->assertSame('Punto de equilibrio mensual', $chart->description);
        $this->assertSame('El punto de equilibrio es de 1 069 vasos al mes.', $chart->fuente);
        Storage::disk('public')->assertExists($chart->file_path);
    }

    public function test_al_volver_a_guardar_reemplaza_la_figura_anterior(): void
    {
        $this->save(['chart_image' => $this->png(), 'chart_title' => 'A']);
        $first = $this->charts()->sole();

        $this->save(['chart_image' => $this->png(), 'chart_title' => 'B']);

        $this->assertSame('B', $this->charts()->sole()->description);
        Storage::disk('public')->assertMissing($first->file_path);
    }

    public function test_si_no_se_incluye_se_quita_la_figura(): void
    {
        $this->save(['chart_image' => $this->png()]);
        $this->save(['chart_image' => null]);

        $this->assertCount(0, $this->charts());
    }

    public function test_un_guardado_sin_el_campo_no_toca_la_figura(): void
    {
        $this->save(['chart_image' => $this->png()]);
        $this->save(['reply' => 'Texto editado']);

        $this->assertCount(1, $this->charts());
    }

    public function test_rechaza_lo_que_no_es_una_imagen_png(): void
    {
        $this->save(['chart_image' => 'data:image/png;base64,' . base64_encode('<svg>no es png</svg>')]);
        $this->save(['chart_image' => 'https://otro-sitio.com/imagen.png']);

        $this->assertCount(0, $this->charts());
    }
}
