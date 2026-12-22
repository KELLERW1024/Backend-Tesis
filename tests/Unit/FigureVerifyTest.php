<?php

namespace Tests\Unit;

use App\Services\FigureService;
use App\Services\OpenAIService;
use Tests\TestCase;

class FigureVerifyTest extends TestCase
{
    private function service(): FigureService
    {
        return new FigureService($this->createMock(OpenAIService::class));
    }

    public function test_organigrama_solo_con_puestos_de_las_respuestas(): void
    {
        $source = 'El administrador dirige el negocio. Un ayudante de limpieza y un cajero reportan al administrador.';
        $data = $this->service()->verify('organigrama', ['puestos' => [
            ['cargo' => 'Administrador', 'personas' => 1, 'reporta_a' => ''],
            ['cargo' => 'Ayudante de limpieza', 'personas' => 1, 'reporta_a' => 'Administrador'],
            ['cargo' => 'Cajero', 'personas' => 1, 'reporta_a' => 'Administrador'],
            ['cargo' => 'Gerente de marketing digital', 'personas' => 1, 'reporta_a' => 'Administrador'],
        ]], $source);

        $this->assertSame(['Administrador', 'Ayudante de limpieza', 'Cajero'], array_column($data['puestos'], 'cargo'));
        $this->assertSame('Administrador', $data['puestos'][2]['reporta_a']);
    }

    public function test_jefe_que_no_es_un_puesto_queda_arriba(): void
    {
        $source = 'El administrador y el cajero. El cajero reporta al directorio.';
        $data = $this->service()->verify('organigrama', ['puestos' => [
            ['cargo' => 'Administrador', 'reporta_a' => ''],
            ['cargo' => 'Cajero', 'reporta_a' => 'Directorio'],
        ]], $source);

        $this->assertSame('', $data['puestos'][1]['reporta_a']);
    }

    public function test_sin_contenido_suficiente_no_hay_figura(): void
    {
        $this->assertNull($this->service()->verify('flujograma', ['pasos' => [['paso' => 'Recepción del pedido']]], 'Recepción del pedido por WhatsApp.'));
    }

    public function test_gantt_exige_la_duracion_escrita(): void
    {
        $source = 'Primero el trámite del RUC, en 1 semana; luego la compra de equipos, en 2 semanas; después la publicidad.';
        $data = $this->service()->verify('gantt', ['unidad' => 'semanas', 'actividades' => [
            ['actividad' => 'Trámite del RUC', 'inicio' => 1, 'duracion' => 1],
            ['actividad' => 'Compra de equipos', 'inicio' => 2, 'duracion' => 2],
            ['actividad' => 'Publicidad', 'inicio' => 4, 'duracion' => 3],
        ]], $source);

        $this->assertSame(['Trámite del RUC', 'Compra de equipos'], array_column($data['actividades'], 'actividad'));
    }

    public function test_gantt_acepta_meses_por_nombre(): void
    {
        $source = 'Todo lo hago yo. La página de Facebook, en enero. Los anuncios pagados, de enero a diciembre. Ofrecer la casa a empresas, en octubre y noviembre.';
        $data = $this->service()->verify('gantt', ['unidad' => 'meses', 'actividades' => [
            ['actividad' => 'Página de Facebook', 'inicio' => 1, 'duracion' => 1],
            ['actividad' => 'Anuncios pagados', 'inicio' => 1, 'duracion' => 12],
            ['actividad' => 'Ofrecer la casa a empresas', 'inicio' => 10, 'duracion' => 2],
            ['actividad' => 'Anuncios pagados en verano', 'inicio' => 3, 'duracion' => 2],
        ]], $source);

        // marzo y abril no aparecen en las respuestas: esa actividad no se dibuja
        $this->assertSame(['Página de Facebook', 'Anuncios pagados', 'Ofrecer la casa a empresas'], array_column($data['actividades'], 'actividad'));
    }

    public function test_canvas_quita_elementos_inventados(): void
    {
        $source = 'Grupos de amigos y familias de Iquitos. Alquiler por día con piscina. Facebook y WhatsApp. Pago con Yape. '
            . 'Casa propia con piscina. Limpieza y mantenimiento de la piscina. Tienda de productos de limpieza.';
        $data = $this->service()->verify('canvas', [
            'segmentos' => ['Grupos de amigos y familias de Iquitos'],
            'propuesta' => ['Alquiler por día con piscina'],
            'canales' => ['Facebook y WhatsApp', 'Agencias de turismo internacionales'],
            'ingresos' => ['Pago con Yape'],
            'recursos' => ['Casa propia con piscina'],
            'actividades' => ['Limpieza y mantenimiento de la piscina'],
            'socios' => ['Tienda de productos de limpieza'],
        ], $source);

        $this->assertSame(['Facebook y WhatsApp'], $data['canales']);
        $this->assertSame([], $data['costos']);
    }
}
