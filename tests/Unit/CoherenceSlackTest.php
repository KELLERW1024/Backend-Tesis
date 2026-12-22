<?php

namespace Tests\Unit;

use App\Services\ThesisContextService;
use PHPUnit\Framework\TestCase;

class CoherenceSlackTest extends TestCase
{
    public function test_capacidad_mayor_que_la_meta_no_es_contradiccion(): void
    {
        $this->assertTrue(ThesisContextService::isSlackNotContradiction(
            'En tu respuesta indicas que puedes atender hasta 30 alquileres al mes como máximo, pero tu meta de ventas es de 6 alquileres mensuales, es decir, tu meta es mucho menor y nunca alcanzarías los 30 alquileres en un mes.'
        ));
    }

    public function test_holgura_dicha_con_cifras_y_sin_palabras_clave(): void
    {
        $this->assertTrue(ThesisContextService::isSlackNotContradiction(
            "Indicas que puedes atender 'unos 30 alquileres al mes como máximo', pero tu meta registrada es de 6 alquileres en meses de temporada alta y 4 en baja, lo que representa entre 4 y 6 alquileres al mes, no 30."
        ));
    }

    public function test_lo_que_si_es_contradiccion_se_mantiene(): void
    {
        // La meta es mayor que la capacidad, aunque no diga "supera"
        $this->assertFalse(ThesisContextService::isSlackNotContradiction('Indicas una capacidad máxima de 20 alquileres al mes, pero tu meta registrada es de 30 alquileres.'));
        // La meta supera la capacidad
        $this->assertFalse(ThesisContextService::isSlackNotContradiction('Tu meta de 3 300 bidones al mes supera la capacidad de 2 000 que indicas.'));
        // La misma cifra cambia
        $this->assertFalse(ThesisContextService::isSlackNotContradiction('Indicas 80 vasos por día, pero tu meta registrada es de 60.'));
        // Otra decisión
        $this->assertFalse(ThesisContextService::isSlackNotContradiction('Ahora dices que venderás a empresas, pero antes indicaste solo hogares.'));
    }

    public function test_un_dato_nuevo_no_es_contradiccion(): void
    {
        $this->assertTrue(ThesisContextService::isAbsenceNotContradiction('Mencionas un pago de internet de S/ 70 mensuales, pero el internet nunca se mencionó antes en el plan.'));
        $this->assertTrue(ThesisContextService::isAbsenceNotContradiction('El costo de mantenimiento de la piscina no ha sido mencionado en el contexto registrado.'));
        // Si además dice qué afirmaba el contexto, sí es contradicción
        $this->assertFalse(ThesisContextService::isAbsenceNotContradiction('Indicas que no habrá trabajadores, pero indicaste antes que contratarías a una persona de limpieza, que no se ha mencionado aquí.'));
        $this->assertFalse(ThesisContextService::isAbsenceNotContradiction('Indicas 80 vasos por día, pero tu meta registrada es de 60.'));
    }
}
