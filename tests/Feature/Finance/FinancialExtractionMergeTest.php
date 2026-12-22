<?php

namespace Tests\Feature\Finance;

use App\Models\FinancialData as FD;
use App\Services\Finance\FinancialExtractionService;
use App\Services\OpenAIService;
use App\Services\Prompts\PlanPromptResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Unión de lo extraído por la IA con la tabla financial_data. Las filas se pasan "como si las hubiera devuelto
 * la IA": se prueba todo lo que ocurre después de su respuesta, sin llamarla. Base SQLite en memoria.
 */
class FinancialExtractionMergeTest extends TestCase
{
    private const CONV = 1;

    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('financial_data', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id');
            $table->string('grupo', 30);
            $table->string('subgrupo', 30)->nullable();
            $table->string('concepto', 150);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->decimal('valor', 14, 4)->nullable();
            $table->string('texto', 100)->nullable();
            $table->decimal('cantidad', 14, 4)->nullable();
            $table->string('unidad', 30)->nullable();
            $table->string('frecuencia', 10)->nullable();
            $table->smallInteger('periodo')->nullable();
            $table->decimal('vida_util_anios', 5, 2)->nullable();
            $table->decimal('tasa', 8, 4)->nullable();
            $table->smallInteger('plazo_meses')->nullable();
            $table->smallInteger('gracia_meses')->nullable();
            $table->string('fuente', 200)->nullable();
            $table->unsignedBigInteger('question_id')->nullable();
            $table->string('estado', 20)->default('propuesto');
            $table->decimal('valor_propuesto', 14, 4)->nullable();
            $table->integer('orden')->default(0);
            $table->timestamps();
        });
    }

    private function service(): FinancialExtractionService
    {
        return new FinancialExtractionService($this->createMock(OpenAIService::class), $this->createMock(PlanPromptResolver::class));
    }

    private function rows(string $grupo): \Illuminate\Support\Collection
    {
        return FD::where('conversation_id', self::CONV)->where('grupo', $grupo)->orderBy('id')->get();
    }

    public function test_crea_las_filas_propuestas_con_su_pregunta_de_origen(): void
    {
        $stats = $this->service()->merge(self::CONV, 67, ['costo_fijo'], [
            ['grupo' => 'costo_fijo', 'concepto' => 'Alquiler', 'valor' => 800, 'frecuencia' => 'mensual', 'subgrupo' => 'administrativo'],
            ['grupo' => 'costo_fijo', 'concepto' => 'Electricidad', 'valor' => 120, 'frecuencia' => 'mensual', 'subgrupo' => 'operativo'],
        ]);

        $this->assertSame(2, $stats['creadas']);
        $alquiler = $this->rows('costo_fijo')->first();
        $this->assertSame('Alquiler', $alquiler->concepto);
        $this->assertEqualsWithDelta(800, $alquiler->valor, 0.001);
        $this->assertSame(FD::PROPUESTO, $alquiler->estado);
        $this->assertSame(67, (int) $alquiler->question_id);
    }

    public function test_el_total_de_los_insumos_no_es_otro_insumo(): void
    {
        $service = $this->service();
        // Operaciones (5.2): los insumos por bidón, que suman 2.50
        $service->merge(self::CONV, 10, ['producto', 'insumo'], [
            ['grupo' => 'producto', 'concepto' => 'Bidón'],
            ['grupo' => 'insumo', 'producto' => 'Bidón', 'concepto' => 'Agua', 'valor' => 0.40, 'cantidad' => 1],
            ['grupo' => 'insumo', 'producto' => 'Bidón', 'concepto' => 'Tapa', 'valor' => 0.50, 'cantidad' => 1],
            ['grupo' => 'insumo', 'producto' => 'Bidón', 'concepto' => 'Filtros', 'valor' => 1.60, 'cantidad' => 1],
            // En la misma respuesta: "en total 2.50 por bidón"
            ['grupo' => 'insumo', 'producto' => 'Bidón', 'concepto' => 'Insumos', 'valor' => 2.50, 'cantidad' => 1],
        ]);
        // Costos unitarios (7.5): "los mismos que puse en producción: unos 2.50 por bidón"
        $service->merge(self::CONV, 20, ['insumo'], [
            ['grupo' => 'insumo', 'producto' => 'Bidón', 'concepto' => 'Insumo', 'valor' => 2.50, 'cantidad' => 1],
        ]);

        $this->assertSame(['Agua', 'Tapa', 'Filtros'], $this->rows('insumo')->pluck('concepto')->all());
    }

    public function test_la_contratacion_posterior_hereda_el_sueldo_de_su_puesto(): void
    {
        $answer = 'Gerente: 1 800; dos repartidores: 1 230 cada uno. Desde el año 3 entran dos repartidores más, por la segunda camioneta.';
        [$rows, $problems] = $this->service()->verify($answer, [
            ['grupo' => 'puesto', 'concepto' => 'repartidor', 'valor' => 1230, 'cantidad' => 2, 'cita' => 'dos repartidores: 1 230 cada uno'],
            ['grupo' => 'puesto', 'concepto' => 'repartidor', 'valor' => 1230, 'cantidad' => 2, 'periodo' => 3, 'cita' => 'Desde el año 3 entran dos repartidores más'],
            // Otro puesto no hereda una cifra que no es la suya
            ['grupo' => 'puesto', 'concepto' => 'vendedora', 'valor' => 1800, 'periodo' => 3, 'cita' => 'Desde el año 3 entran dos repartidores más'],
        ]);

        $this->assertEqualsWithDelta(1230, $rows[1]['valor'], 0.001);
        $this->assertArrayNotHasKey('valor', $rows[2]);
        $this->assertCount(1, $problems);
    }

    public function test_los_anios_mencionados_deben_quedar_registrados(): void
    {
        $service = $this->service();
        $answer = 'Gerente: 1 800; dos repartidores: 1 230 cada uno. Desde el año 3 entran dos repartidores más. En el quinto año, una vendedora.';
        $this->assertSame([3, 5], array_keys($service->yearsMentioned($answer)));

        $rows = [['grupo' => 'puesto', 'concepto' => 'repartidor', 'valor' => 1230, 'cantidad' => 2, 'periodo' => 3]];
        $this->assertSame([5], array_keys($service->uncoveredYears($answer, $rows, ['puesto'])));
        // En una pregunta que no registra datos por año (ventas del mes, insumos) no se exige
        $this->assertSame([], $service->uncoveredYears($answer, [], ['insumo']));
        // "El primer año" es el inicio: no se exige
        $this->assertSame([], $service->yearsMentioned('El primer año venderemos 2 000 bidones.'));
    }

    public function test_un_costo_ocasional_se_registra_con_la_parte_en_que_ocurre(): void
    {
        $service = $this->service();
        $answer = 'En cada alquiler gasto unos 20 soles en productos de limpieza. Cuando no puedo limpiar yo, le pago 60 soles a una señora; eso pasa más o menos en la mitad de los alquileres.';

        // La mitad de los alquileres es una cantidad de 0.5
        [$rows, $problems] = $service->verify($answer, [
            ['grupo' => 'insumo', 'concepto' => 'Limpieza externa', 'valor' => 60, 'cantidad' => 0.5, 'cita' => 'le pago 60 soles a una señora; eso pasa más o menos en la mitad de los alquileres'],
        ]);
        $this->assertSame([], $problems);
        $this->assertEqualsWithDelta(0.5, $rows[0]['cantidad'], 1e-9);

        // Si la IA lo deja fuera, el monto mencionado queda sin registrar y se avisa
        $registered = [['grupo' => 'insumo', 'concepto' => 'Productos de limpieza', 'valor' => 20, 'cantidad' => 1]];
        $this->assertSame(['60'], array_map('strval', array_keys($service->uncoveredAmounts($answer, $registered, ['insumo']))));
        // Los precios de otros negocios no son costos del plan
        $this->assertSame([], $service->uncoveredAmounts('Otras casas cobran entre 500 y 800 soles.', [], ['insumo']));
    }

    public function test_la_cobertura_revisa_porcentajes_y_listas_sin_moneda(): void
    {
        $service = $this->service();

        // Una lista "concepto: cifra" sin S/: la tapa no quedó registrada
        $this->assertSame(['0.50'], array_map('strval', array_keys($service->uncoveredAmounts(
            'Por bidón: agua de la red: 0.40; tapa: 0.50; precinto: 0.30.',
            [['grupo' => 'insumo', 'valor' => 0.40], ['grupo' => 'insumo', 'valor' => 0.30]], ['insumo']))));
        // Un porcentaje del negocio que no quedó registrado
        $this->assertSame(['40 %'], array_keys($service->uncoveredAmounts('Las empresas son como el 40 % de las ventas.', [], ['reparto'])));

        // No son datos que falten: la encuesta, el 100 %, los plazos, los porcentajes de ley y las variaciones con signo
        $this->assertSame([], $service->uncoveredAmounts('El 72 % de los encuestados compra agua en bidón.', [], ['parametro:pct_disponible']));
        $this->assertSame([], $service->uncoveredAmounts('Se paga el 100 % al contado.', [], ['parametro:ventas_credito']));
        $this->assertSame([], $service->uncoveredAmounts('Préstamo de 45 000 soles, plazo: 36 meses.', [['grupo' => 'prestamo', 'valor' => 45000]], ['prestamo']));
        $this->assertSame([], $service->uncoveredAmounts('Régimen de pequeña empresa: EsSalud del 9 %.', [], ['parametro:regimen_laboral']));
        $this->assertSame([], $service->uncoveredAmounts('Pesimista: las ventas bajan 15 %.', [['grupo' => 'parametro', 'valor' => -15]], ['parametro:escenario_pesimista_ventas']));
    }

    public function test_el_tipo_de_cada_factor_sale_del_encabezado_de_la_respuesta(): void
    {
        $answer = 'Fortalezas: piscina y áreas amplias, 0.25; casa propia, 0.20. Debilidades: lo atiendo todo yo solo, 0.20; poca publicidad, 0.20.';
        $rows = $this->service()->inferFactorTypes($answer, [
            ['grupo' => 'factor', 'concepto' => 'Piscina y áreas amplias', 'subgrupo' => '', 'valor' => 0.25],
            ['grupo' => 'factor', 'concepto' => 'Casa propia', 'valor' => 0.20],
            ['grupo' => 'factor', 'concepto' => 'Lo atiendo todo yo solo', 'subgrupo' => '', 'valor' => 0.20],
            // Si la IA ya lo marcó, se respeta
            ['grupo' => 'factor', 'concepto' => 'Poca publicidad', 'subgrupo' => 'debilidad', 'valor' => 0.20],
        ]);

        $this->assertSame(['fortaleza', 'fortaleza', 'debilidad', 'debilidad'], array_column($rows, 'subgrupo'));
    }

    public function test_aportes_con_otros_nombres_no_se_pisan(): void
    {
        $service = $this->service();
        $service->merge(self::CONV, 30, ['aporte'], [
            ['grupo' => 'aporte', 'concepto' => 'Titular', 'valor' => 30000],
            ['grupo' => 'aporte', 'concepto' => 'Socio', 'valor' => 5000],
        ]);
        // La misma respuesta, reescrita: la IA los nombra de otra forma
        $service->merge(self::CONV, 30, ['aporte'], [
            ['grupo' => 'aporte', 'concepto' => 'Socio 1', 'valor' => 30000],
            ['grupo' => 'aporte', 'concepto' => 'Socio 2', 'valor' => 5000],
        ]);

        $rows = $this->rows('aporte');
        $this->assertCount(2, $rows);
        $this->assertEqualsWithDelta(35000, $rows->sum('valor'), 0.001);
    }

    public function test_dos_cifras_no_pisan_la_misma_fila(): void
    {
        $service = $this->service();
        $service->merge(self::CONV, 40, ['costo_fijo'], [
            ['grupo' => 'costo_fijo', 'concepto' => 'Alquiler', 'valor' => 800, 'frecuencia' => 'mensual'],
        ]);
        // "Alquiler del local" y "Alquiler del almacén" se parecen a "Alquiler": solo uno puede ser esa fila
        $service->merge(self::CONV, 40, ['costo_fijo'], [
            ['grupo' => 'costo_fijo', 'concepto' => 'Alquiler del local', 'valor' => 800, 'frecuencia' => 'mensual'],
            ['grupo' => 'costo_fijo', 'concepto' => 'Alquiler del almacén', 'valor' => 300, 'frecuencia' => 'mensual'],
        ]);

        $this->assertEqualsWithDelta(1100, $this->rows('costo_fijo')->sum('valor'), 0.001);
    }

    public function test_un_insumo_real_que_vale_la_suma_de_otros_se_registra(): void
    {
        // C vale lo mismo que A + B, pero tiene nombre propio: es un insumo, no el total
        $this->service()->merge(self::CONV, 10, ['producto', 'insumo'], [
            ['grupo' => 'producto', 'concepto' => 'Torta'],
            ['grupo' => 'insumo', 'producto' => 'Torta', 'concepto' => 'Harina', 'valor' => 1, 'cantidad' => 1],
            ['grupo' => 'insumo', 'producto' => 'Torta', 'concepto' => 'Azúcar', 'valor' => 1, 'cantidad' => 1],
            ['grupo' => 'insumo', 'producto' => 'Torta', 'concepto' => 'Chocolate', 'valor' => 2, 'cantidad' => 1],
        ]);

        $this->assertCount(3, $this->rows('insumo'));
    }

    public function test_solo_acepta_los_grupos_y_parametros_de_la_pregunta(): void
    {
        $this->service()->merge(self::CONV, 10, ['producto', 'parametro:precio_incluye_igv'], [
            ['grupo' => 'producto', 'concepto' => 'Vaso de jugo 500 ml', 'valor' => 6, 'unidad' => 'vaso'],
            ['grupo' => 'parametro', 'concepto' => 'precio_incluye_igv', 'valor' => 1],
            // Fuera de lo que pide la pregunta: se ignoran
            ['grupo' => 'parametro', 'concepto' => 'horizonte_anios', 'valor' => 5],
            ['grupo' => 'costo_fijo', 'concepto' => 'Alquiler', 'valor' => 800],
            ['grupo' => 'inventado', 'concepto' => 'X', 'valor' => 1],
        ]);

        $this->assertCount(1, $this->rows('producto'));
        $this->assertSame(['precio_incluye_igv'], $this->rows('parametro')->pluck('concepto')->all());
        $this->assertCount(0, $this->rows('costo_fijo'));
    }

    public function test_las_ventas_se_cuelgan_de_su_producto(): void
    {
        $this->service()->merge(self::CONV, 10, ['producto'], [
            ['grupo' => 'producto', 'concepto' => 'Vaso de jugo 500 ml', 'valor' => 6],
        ]);
        $ventas = [];
        foreach (range(1, 12) as $mes) {
            $ventas[] = ['grupo' => 'venta', 'producto' => 'vaso de jugo 500 ML', 'periodo' => $mes, 'cantidad' => $mes <= 9 ? 1560 : 780];
        }

        $this->service()->merge(self::CONV, 11, ['venta'], $ventas);

        $producto = $this->rows('producto')->first();
        $this->assertCount(1, $this->rows('producto'));
        $this->assertCount(12, $this->rows('venta'));
        $this->assertTrue($this->rows('venta')->every(fn ($row) => (int) $row->parent_id === $producto->id));
        $this->assertEqualsWithDelta(16380, $this->rows('venta')->sum('cantidad'), 0.001);
    }

    public function test_con_un_solo_producto_las_ventas_sin_nombre_son_de_ese_producto(): void
    {
        $this->service()->merge(self::CONV, 10, ['producto'], [['grupo' => 'producto', 'concepto' => 'Vaso de jugo', 'valor' => 6]]);
        $this->service()->merge(self::CONV, 11, ['venta'], [['grupo' => 'venta', 'periodo' => 1, 'cantidad' => 1560]]);

        $this->assertSame($this->rows('producto')->first()->id, (int) $this->rows('venta')->first()->parent_id);
    }

    public function test_une_el_mismo_activo_de_dos_preguntas(): void
    {
        // 7.2 da el costo; 5.5 da la vida útil, con un nombre algo distinto
        $this->service()->merge(self::CONV, 88, ['activo'], [
            ['grupo' => 'activo', 'concepto' => 'Licuadora industrial', 'valor' => 1200, 'cantidad' => 1],
        ]);
        $this->service()->merge(self::CONV, 69, ['activo'], [
            ['grupo' => 'activo', 'concepto' => 'licuadora', 'vida_util_anios' => 3],
        ]);

        $activos = $this->rows('activo');
        $this->assertCount(1, $activos);
        $this->assertEqualsWithDelta(1200, $activos[0]->valor, 0.001);
        $this->assertEqualsWithDelta(3, $activos[0]->vida_util_anios, 0.001);
        // El origen sigue siendo la primera pregunta
        $this->assertSame(88, (int) $activos[0]->question_id);
    }

    public function test_la_respuesta_manda_sobre_una_cifra_confirmada(): void
    {
        $this->service()->merge(self::CONV, 67, ['costo_fijo'], [['grupo' => 'costo_fijo', 'concepto' => 'Alquiler', 'valor' => 800]]);
        FD::query()->update(['estado' => FD::CONFIRMADO]);

        // El estudiante modifica su respuesta ("Modificar respuesta"): ahora el alquiler es 900
        $stats = $this->service()->merge(self::CONV, 67, ['costo_fijo'], [['grupo' => 'costo_fijo', 'concepto' => 'Alquiler', 'valor' => 900]]);

        // Se actualiza y vuelve a revisarse al confirmar; ya no hay "usar o mantener"
        $alquiler = $this->rows('costo_fijo')->first();
        $this->assertSame(1, $stats['cambios']);
        $this->assertSame(FD::PROPUESTO, $alquiler->estado);
        $this->assertEqualsWithDelta(900, $alquiler->valor, 0.001);
        $this->assertNull($alquiler->valor_propuesto);
    }

    public function test_la_misma_cifra_confirmada_no_genera_cambio(): void
    {
        $this->service()->merge(self::CONV, 67, ['costo_fijo'], [['grupo' => 'costo_fijo', 'concepto' => 'Alquiler', 'valor' => 800]]);
        FD::query()->update(['estado' => FD::CONFIRMADO]);

        $stats = $this->service()->merge(self::CONV, 67, ['costo_fijo'], [['grupo' => 'costo_fijo', 'concepto' => 'Alquiler', 'valor' => 800]]);

        $this->assertSame(0, $stats['cambios']);
        $this->assertSame(FD::CONFIRMADO, $this->rows('costo_fijo')->first()->estado);
    }

    public function test_una_cifra_aun_propuesta_se_actualiza_con_la_respuesta_nueva(): void
    {
        $this->service()->merge(self::CONV, 67, ['costo_fijo'], [['grupo' => 'costo_fijo', 'concepto' => 'Alquiler', 'valor' => 800]]);
        $this->service()->merge(self::CONV, 67, ['costo_fijo'], [['grupo' => 'costo_fijo', 'concepto' => 'Alquiler', 'valor' => 950]]);

        $alquiler = $this->rows('costo_fijo')->first();
        $this->assertSame(FD::PROPUESTO, $alquiler->estado);
        $this->assertEqualsWithDelta(950, $alquiler->valor, 0.001);
    }

    public function test_lo_que_se_quito_de_la_respuesta_se_borra_aunque_estuviera_confirmado(): void
    {
        $this->service()->merge(self::CONV, 67, ['costo_fijo'], [
            ['grupo' => 'costo_fijo', 'concepto' => 'Alquiler', 'valor' => 800],
            ['grupo' => 'costo_fijo', 'concepto' => 'Contador', 'valor' => 100],
            ['grupo' => 'costo_fijo', 'concepto' => 'Internet', 'valor' => 40],
        ]);
        FD::where('concepto', 'Internet')->update(['estado' => FD::CONFIRMADO]);

        // La respuesta modificada ya no menciona el contador ni internet: la respuesta es la fuente
        $stats = $this->service()->merge(self::CONV, 67, ['costo_fijo'], [['grupo' => 'costo_fijo', 'concepto' => 'Alquiler', 'valor' => 800]]);

        $this->assertSame(2, $stats['quitadas']);
        $this->assertSame(['Alquiler'], $this->rows('costo_fijo')->pluck('concepto')->all());
    }

    public function test_no_borra_filas_de_otras_preguntas_ni_las_agregadas_en_la_tabla(): void
    {
        $this->service()->merge(self::CONV, 67, ['costo_fijo'], [['grupo' => 'costo_fijo', 'concepto' => 'Alquiler', 'valor' => 800]]);
        FD::create(['conversation_id' => self::CONV, 'grupo' => 'costo_fijo', 'concepto' => 'Seguro', 'valor' => 50, 'estado' => FD::PROPUESTO, 'question_id' => null]);

        // Otra pregunta (gastos administrativos) sin el alquiler
        $this->service()->merge(self::CONV, 68, ['costo_fijo'], [['grupo' => 'costo_fijo', 'concepto' => 'Contador', 'valor' => 100]]);

        $this->assertSame(['Alquiler', 'Seguro', 'Contador'], $this->rows('costo_fijo')->pluck('concepto')->all());
    }

    public function test_prestamo_y_parametros_en_porcentaje(): void
    {
        $this->service()->merge(self::CONV, 89, ['prestamo'], [
            ['grupo' => 'prestamo', 'concepto' => 'Caja Maynas', 'valor' => 10500, 'tasa' => 30, 'plazo_meses' => 24, 'gracia_meses' => 0],
        ]);
        $this->service()->merge(self::CONV, 96, ['parametro:tipo_tasa', 'parametro:costo_capital_propio'], [
            ['grupo' => 'parametro', 'concepto' => 'tipo_tasa', 'texto' => 'wacc'],
            ['grupo' => 'parametro', 'concepto' => 'costo_capital_propio', 'valor' => 32],
        ]);

        $prestamo = $this->rows('prestamo')->first();
        $this->assertEqualsWithDelta(30, $prestamo->tasa, 0.001);
        $this->assertSame(24, $prestamo->plazo_meses);
        $this->assertSame('WACC', $this->rows('parametro')->firstWhere('concepto', 'tipo_tasa')->texto);
        $this->assertEqualsWithDelta(32, $this->rows('parametro')->firstWhere('concepto', 'costo_capital_propio')->valor, 0.001);
    }

    public function test_crecimiento_por_anio(): void
    {
        $this->service()->merge(self::CONV, 87, ['parametro:crecimiento_ventas'], [
            ['grupo' => 'parametro', 'concepto' => 'crecimiento_ventas', 'valor' => 4, 'periodo' => 2],
            ['grupo' => 'parametro', 'concepto' => 'crecimiento_ventas', 'valor' => 5, 'periodo' => 3],
        ]);

        $this->assertSame([2, 3], $this->rows('parametro')->pluck('periodo')->all());
    }
    // ===================== Verificación de las cifras extraídas =====================

    private const RESPUESTA_7_4 = 'Para los 1 560 vasos del mes: fruta fresca S/ 3 120, vasos y sorbetes S/ 624 y azúcar S/ 125. Además: luz S/ 120, agua S/ 40 y mantenimiento de equipos S/ 20 al mes.';

    public function test_acepta_cifras_que_estan_en_su_cita(): void
    {
        [$rows, $problems] = $this->service()->verify(self::RESPUESTA_7_4, [
            ['grupo' => 'costo_fijo', 'concepto' => 'Energía eléctrica', 'valor' => 120, 'cita' => 'luz S/ 120'],
            ['grupo' => 'costo_variable', 'concepto' => 'Fruta fresca', 'valor' => 3120, 'cantidad' => 1560, 'cita' => 'Para los 1 560 vasos del mes: fruta fresca S/ 3 120'],
        ]);

        $this->assertSame([], $problems);
        $this->assertSame(120, (int) $rows[0]['valor']);
        $this->assertSame(1560, (int) $rows[1]['cantidad']);
    }

    public function test_rechaza_una_cifra_inventada(): void
    {
        [$rows, $problems] = $this->service()->verify(self::RESPUESTA_7_4, [
            ['grupo' => 'costo_fijo', 'concepto' => 'Energía eléctrica', 'valor' => 1200, 'cita' => 'luz S/ 120'],
        ]);

        $this->assertCount(1, $problems);
        $this->assertArrayNotHasKey('valor', $rows[0]);
    }

    public function test_rechaza_una_cifra_de_otro_concepto(): void
    {
        // El 120 está en la respuesta, pero es de la luz, no del agua
        [$rows, $problems] = $this->service()->verify(self::RESPUESTA_7_4, [
            ['grupo' => 'costo_fijo', 'concepto' => 'Agua', 'valor' => 120, 'cita' => 'agua S/ 40'],
        ]);

        $this->assertCount(1, $problems);
        $this->assertArrayNotHasKey('valor', $rows[0]);
    }

    public function test_acepta_una_cita_parafraseada_si_la_cifra_esta_junto_a_su_palabra_clave(): void
    {
        // La IA escribió "agua potable S/ 40"; la respuesta dice "agua S/ 40"
        [$rows, $problems] = $this->service()->verify(self::RESPUESTA_7_4, [
            ['grupo' => 'costo_fijo', 'concepto' => 'Agua potable', 'valor' => 40, 'cita' => 'agua potable S/ 40'],
            ['grupo' => 'costo_fijo', 'concepto' => 'Mantenimiento', 'valor' => 20, 'cita' => 'mantenimiento de los equipos S/ 20 mensuales'],
        ]);

        $this->assertSame([], $problems);
        $this->assertSame(40, (int) $rows[0]['valor']);
        $this->assertSame(20, (int) $rows[1]['valor']);
    }

    public function test_una_cita_parafraseada_no_acepta_la_cifra_de_otro_concepto(): void
    {
        // El 120 es de la luz: no está en el tramo del agua
        [$rows, $problems] = $this->service()->verify(self::RESPUESTA_7_4, [
            ['grupo' => 'costo_fijo', 'concepto' => 'Agua potable', 'valor' => 120, 'cita' => 'agua potable S/ 120'],
        ]);

        $this->assertCount(1, $problems);
        $this->assertArrayNotHasKey('valor', $rows[0]);
    }

    public function test_una_variacion_con_signo_se_reconoce_sin_el_signo(): void
    {
        // "bajan 20 %" se guarda como -20; un 30 que no está en la cita se rechaza
        [$rows, $problems] = $this->service()->verify('En el escenario pesimista las ventas bajan 20 % y los insumos suben 10 %.', [
            ['grupo' => 'parametro', 'concepto' => 'escenario_pesimista_ventas', 'valor' => -20, 'cita' => 'las ventas bajan 20 %'],
            ['grupo' => 'parametro', 'concepto' => 'escenario_pesimista_costos', 'valor' => 10, 'cita' => 'los insumos suben 10 %'],
            ['grupo' => 'parametro', 'concepto' => 'escenario_optimista_ventas', 'valor' => -30, 'cita' => 'las ventas bajan 20 %'],
        ]);

        $this->assertCount(1, $problems);
        $this->assertSame(-20, (int) $rows[0]['valor']);
        $this->assertSame(10, (int) $rows[1]['valor']);
        $this->assertArrayNotHasKey('valor', $rows[2]);
    }

    public function test_rechaza_una_cita_que_no_esta_en_la_respuesta(): void
    {
        // Ninguna palabra de la cita está en la respuesta
        [, $problems] = $this->service()->verify(self::RESPUESTA_7_4, [
            ['grupo' => 'costo_fijo', 'concepto' => 'Cable', 'valor' => 40, 'cita' => 'servicio de cable S/ 40'],
        ]);

        $this->assertStringContainsString('no está copiada tal cual', $problems[0]);
    }

    public function test_un_dato_de_contexto_puede_estar_en_la_misma_oracion(): void
    {
        // "Para los 1 560 vasos del mes" vale para los insumos de esa oración, no para los costos de la siguiente
        [$rows, $problems] = $this->service()->verify(self::RESPUESTA_7_4, [
            ["grupo" => "costo_variable", "concepto" => "Azúcar", "valor" => 125, "cantidad" => 1560, "cita" => "azúcar S/ 125"],
            ["grupo" => "costo_fijo", "concepto" => "Agua", "valor" => 40, "cantidad" => 1560, "cita" => "agua S/ 40"],
        ]);

        $this->assertSame(1560, (int) $rows[0]["cantidad"]);
        $this->assertCount(1, $problems);
        $this->assertStringContainsString("«Agua», cantidad", $problems[0]);
    }

    public function test_acepta_cifras_en_palabras_y_los_valores_de_si_o_no(): void
    {
        [, $problems] = $this->service()->verify('Tres años, el primero por meses. Un mes de costos y gastos. Las ventas están exoneradas del IGV.', [
            ['grupo' => 'parametro', 'concepto' => 'horizonte_anios', 'valor' => 3, 'cita' => 'Tres años'],
            ['grupo' => 'parametro', 'concepto' => 'meses_capital_trabajo', 'valor' => 1, 'cita' => 'Un mes de costos y gastos'],
            ['grupo' => 'parametro', 'concepto' => 'ventas_afectas_igv', 'valor' => 0, 'cita' => 'exoneradas del IGV'],
            ['grupo' => 'prestamo', 'concepto' => 'Caja', 'gracia_meses' => 0, 'cita' => 'Tres años'],
        ]);

        $this->assertSame([], $problems);
    }

    public function test_con_varios_productos_las_ventas_sin_nombre_son_ventas_totales(): void
    {
        $this->service()->merge(self::CONV, 10, ['producto'], [
            ['grupo' => 'producto', 'concepto' => 'Bidón para hogares', 'valor' => 10],
            ['grupo' => 'producto', 'concepto' => 'Bidón para empresas', 'valor' => 8],
        ]);
        $this->service()->merge(self::CONV, 11, ['venta'], [
            ['grupo' => 'venta', 'periodo' => 1, 'cantidad' => 2000],
            ['grupo' => 'venta', 'periodo' => 2, 'cantidad' => 2000],
        ]);
        // La misma respuesta otra vez no duplica las ventas totales
        $this->service()->merge(self::CONV, 11, ['venta'], [
            ['grupo' => 'venta', 'periodo' => 1, 'cantidad' => 2000],
            ['grupo' => 'venta', 'periodo' => 2, 'cantidad' => 2000],
        ]);

        $this->assertCount(2, $this->rows('venta'));
        $this->assertTrue($this->rows('venta')->every(fn ($row) => $row->parent_id === null));
    }

    public function test_el_reparto_de_ventas_se_guarda_en_el_producto(): void
    {
        $this->service()->merge(self::CONV, 10, ['producto'], [
            ['grupo' => 'producto', 'concepto' => 'Bidón para hogares', 'valor' => 10],
            ['grupo' => 'producto', 'concepto' => 'Bidón para empresas', 'valor' => 8],
        ]);
        $this->service()->merge(self::CONV, 11, ['venta'], [
            ['grupo' => 'reparto', 'producto' => 'bidón para EMPRESAS', 'valor' => 40],
            // Un producto que no existe no se crea por un reparto
            ['grupo' => 'reparto', 'producto' => 'Bidón para colegios', 'valor' => 10],
        ]);

        $this->assertCount(2, $this->rows('producto'));
        $this->assertEqualsWithDelta(40, $this->rows('producto')->firstWhere('concepto', 'Bidón para empresas')->cantidad, 0.001);
        $this->assertNull($this->rows('producto')->firstWhere('concepto', 'Bidón para hogares')->cantidad);
    }

    public function test_acepta_un_plazo_dado_en_anios(): void
    {
        [$rows, $problems] = $this->service()->verify('Un préstamo de 45 000 soles de la Caja Arequipa, a tres años, con una TEA de 28 %.', [
            ['grupo' => 'prestamo', 'concepto' => 'Caja Arequipa', 'valor' => 45000, 'tasa' => 28, 'plazo_meses' => 36, 'cita' => 'Un préstamo de 45 000 soles de la Caja Arequipa'],
        ]);

        $this->assertSame([], $problems);
        $this->assertSame(36, (int) $rows[0]['plazo_meses']);
    }

    public function test_revision_detecta_los_errores_tipicos(): void
    {
        $answer = 'Pediremos 45 000 a la Caja Arequipa a tres años. Compraremos 800 bidones a 18. Por bidón: tapa 0.50.';
        $problems = $this->service()->inconsistencies($answer, [
            ['grupo' => 'prestamo', 'concepto' => 'Caja Arequipa', 'valor' => 45000],
            ['grupo' => 'activo', 'concepto' => 'Bidón para empresas', 'cantidad' => 800],
            ['grupo' => 'insumo', 'concepto' => 'Tapa', 'cantidad' => 0.5],
        ], ['Bidón para hogares', 'Bidón para empresas']);

        $this->assertCount(3, $problems);
        $this->assertStringContainsString('plazo_meses', $problems[0]);
        $this->assertStringContainsString('nombre de un producto', $problems[1]);
        $this->assertStringContainsString('cantidad', $problems[2]);
    }

    public function test_revision_no_pide_plazo_si_la_respuesta_no_lo_menciona(): void
    {
        $problems = $this->service()->inconsistencies('Pediremos 45 000 a la Caja Arequipa con una TEA de 28 %.', [
            ['grupo' => 'prestamo', 'concepto' => 'Caja Arequipa', 'valor' => 45000, 'tasa' => 28],
        ], []);

        $this->assertSame([], $problems);
    }

    public function test_ventas_de_todo_el_negocio_puestas_en_un_producto_pasan_a_totales(): void
    {
        $products = ['Bidón (hogares)', 'Bidón (empresas)'];
        $ventas = [['grupo' => 'venta', 'producto' => 'Bidón (hogares)', 'periodo' => 1, 'cantidad' => 2000]];

        // Habla de hogares y empresas: son las ventas del negocio
        $rows = $this->service()->totalSales('Venderemos 2 000 bidones al mes, entre hogares y empresas.', $ventas, $products);
        $this->assertSame('', $rows[0]['producto']);

        // Habla solo de hogares: son de ese producto
        $rows = $this->service()->totalSales('A los hogares les venderemos 2 000 bidones al mes.', $ventas, $products);
        $this->assertSame('Bidón (hogares)', $rows[0]['producto']);

        // Si la IA ya las repartió entre productos, no se tocan
        $rows = $this->service()->totalSales('Hogares 1 200 y empresas 800 al mes.', [
            ['grupo' => 'venta', 'producto' => 'Bidón (hogares)', 'periodo' => 1, 'cantidad' => 1200],
            ['grupo' => 'venta', 'producto' => 'Bidón (empresas)', 'periodo' => 1, 'cantidad' => 800],
        ], $products);
        $this->assertSame('Bidón (empresas)', $rows[1]['producto']);
    }

    public function test_opciones_de_texto_sin_puntos_y_costos_cada_varios_meses(): void
    {
        $this->service()->merge(self::CONV, 20, ['parametro:tipo_empresa', 'costo_fijo'], [
            ['grupo' => 'parametro', 'concepto' => 'tipo_empresa', 'texto' => 'S.A.C.'],
            ['grupo' => 'costo_fijo', 'concepto' => 'Volantes', 'valor' => 300, 'frecuencia' => 'cada tres meses (trimestral)'],
        ]);

        $this->assertSame('SAC', $this->rows('parametro')->first()->texto);
        $this->assertSame('trimestral', $this->rows('costo_fijo')->first()->frecuencia);

        $this->service()->merge(self::CONV, 20, ['parametro:tipo_empresa'], [
            ['grupo' => 'parametro', 'concepto' => 'tipo_empresa', 'texto' => 'Sociedad Anónima Cerrada'],
        ]);
        $this->assertSame('SAC', $this->rows('parametro')->first()->texto);

        // La opción puesta en "valor" en lugar de "texto"
        $this->service()->merge(self::CONV, 20, ['parametro:tipo_empresa'], [
            ['grupo' => 'parametro', 'concepto' => 'tipo_empresa', 'valor' => 'EIRL'],
        ]);
        $this->assertSame('EIRL', $this->rows('parametro')->first()->texto);
    }

    public function test_acepta_la_mitad_como_cincuenta_por_ciento(): void
    {
        [$rows, $problems] = $this->service()->verify('Cada año repartiremos la mitad de las utilidades.', [
            ['grupo' => 'parametro', 'concepto' => 'reparto_utilidades', 'valor' => 50, 'cita' => 'repartiremos la mitad de las utilidades'],
        ]);

        $this->assertSame([], $problems);
        $this->assertSame(50, (int) $rows[0]['valor']);
    }

    public function test_acepta_el_credito_de_un_producto_como_todas_sus_ventas(): void
    {
        [, $problems] = $this->service()->verify('Las empresas, que son el 40 % de las ventas, pagan a 30 días.', [
            ['grupo' => 'parametro', 'concepto' => 'ventas_credito', 'valor' => 100, 'texto' => 'Bidón para empresas', 'cita' => 'Las empresas, que son el 40 % de las ventas, pagan a 30 días'],
        ]);
        $this->assertSame([], $problems);

        // Sin producto, el 100 % debe estar en la respuesta
        [, $problems] = $this->service()->verify('Las empresas, que son el 40 % de las ventas, pagan a 30 días.', [
            ['grupo' => 'parametro', 'concepto' => 'ventas_credito', 'valor' => 100, 'cita' => 'Las empresas, que son el 40 % de las ventas, pagan a 30 días'],
        ]);
        $this->assertNotSame([], $problems);
    }
    public function test_extrae_del_texto_del_estudiante_y_no_de_la_redaccion(): void
    {
        Schema::create('conversation_messages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('conversation_id');
            $table->unsignedBigInteger('question_id')->nullable();
            $table->string('role', 20);
            $table->longText('message_text');
            $table->integer('image_ia_count')->default(0);
            $table->dateTime('created_at')->nullable();
        });
        $saved = 'Cada bidón requiere 0.50 unidades de tapa y su costo variable es de S/ 2.1619.';

        // Sin mensaje del estudiante (respuesta automática): la respuesta guardada
        $this->assertSame($saved, $this->service()->sourceText(self::CONV, 10, $saved));

        // Con mensajes: el último, sin la etiqueta
        \Illuminate\Support\Facades\DB::table('conversation_messages')->insert([
            ['conversation_id' => self::CONV, 'question_id' => 10, 'role' => 'user', 'message_text' => "RESPUESTA DEL TESISTA:\ntapa: 0.40"],
            ['conversation_id' => self::CONV, 'question_id' => 10, 'role' => 'system', 'message_text' => '{"is_valid": true}'],
            ['conversation_id' => self::CONV, 'question_id' => 10, 'role' => 'user', 'message_text' => "RESPUESTA DEL TESISTA:\ntapa: 0.50"],
        ]);
        $this->assertSame('tapa: 0.50', $this->service()->sourceText(self::CONV, 10, $saved));
    }
}
