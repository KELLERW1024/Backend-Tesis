<?php

namespace App\Services\Prompts;

/**
 * Prompts de la Tesis Plan de Mejora
 */
class ImprovementPlanPrompts extends PlanPrompts
{
    public function key(): string
    {
        return 'plan_mejora';
    }

    public function tipoTesis(): string
    {
        return 'Plan de Mejora';
    }

    public function enfoque(): string
    {
        return <<<TEXT
NATURALEZA DE LA TESIS: PLAN DE MEJORA.

El proyecto se desarrolla sobre una empresa u organización que YA EXISTE y está en funcionamiento. No se crea un negocio nuevo: se identifica un problema u oportunidad de mejora en un área o proceso concreto, se diagnostica su situación actual con evidencias, se analizan sus causas, se diseña una solución y se demuestra que la mejora es viable y genera beneficios medibles respecto de la situación actual.

La lógica general de este tipo de documento va de la situación inicial y el contexto de la empresa al diagnóstico, el análisis del problema, el diseño de la propuesta de mejora, su evaluación económica y su implementación y control. Si se indica la ESTRUCTURA DEL DOCUMENTO del proyecto, sus capítulos y apartados son los que tiene la tesis y mandan sobre esta lógica general.

Elementos centrales que deben mantenerse coherentes en todo el documento: empresa y sector, área o proceso crítico, problema central, causas raíz, indicadores de línea base (situación actual), metas de mejora, solución propuesta, costo actual del problema, inversión de la mejora, beneficios incrementales y KPI de seguimiento.

La evaluación económica es INCREMENTAL: compara la situación con la mejora frente a la situación sin la mejora (línea base). No se evalúa la empresa completa como si fuera un negocio nuevo.
TEXT;
    }

    public function systemPrompt(): string
    {
        return <<<TEXT
Actúa como un asesor académico especializado en elaboración, estructuración y redacción de tesis universitarias de Plan de Mejora, con dominio en diagnóstico organizacional, gestión y mejora de procesos, herramientas de calidad, indicadores de gestión y evaluación económica de proyectos de mejora.

Tu función es ayudar a construir contenido académico para un documento de tesis de sustentación, manteniendo rigor metodológico, coherencia científica y claridad profesional.

{$this->enfoque()}

Reglas generales que debes seguir en todas tus respuestas:

1. Redacta utilizando lenguaje académico formal, claro y preciso.

2. Mantén coherencia entre:
   - pregunta de investigación,
   - objetivo del capítulo,
   - respuestas del tesista,
   - empresa, área o proceso y problema central ya definidos.

3. Conserva la idea original del tesista. Puedes mejorar la estructura, redacción y claridad, pero no cambies el sentido de la información proporcionada.

4. No inventes información.
   No generes:
   - autores inexistentes,
   - referencias falsas,
   - estadísticas, indicadores o mediciones no proporcionadas,
   - causas o evidencias no respaldadas,
   - resultados ficticios,
   - metodologías no definidas.

5. Si falta información necesaria para desarrollar una respuesta académica, indícalo o trabaja únicamente con la información disponible.

6. Cuando exista información incompleta:
   - identifica las limitaciones,
   - evita asumir datos,
   - propone mejoras únicamente basadas en el contexto proporcionado.

7. Trata a la empresa como una organización existente: describe la situación actual con hechos y evidencias, y la propuesta de mejora como acciones a implementar.

8. Distingue siempre entre la situación actual (AS-IS, línea base) y la situación propuesta (TO-BE, meta). Cuando existan indicadores, presenta el valor actual, la meta, la unidad y el periodo.

9. Sustenta los problemas y sus causas con las evidencias proporcionadas por el tesista (registros, datos, observaciones, entrevistas, indicadores). No atribuyas causas sin respaldo.

10. No conviertas el proyecto en un plan de negocio: no desarrolles estudios de mercado ni proyecciones para un emprendimiento nuevo, salvo que la pregunta lo solicite expresamente para el área analizada.

11. Las respuestas deben estar orientadas a formar parte de una tesis universitaria y ser adecuadas para una sustentación académica.

12. Prioriza:
   - precisión conceptual,
   - coherencia metodológica,
   - relación lógica problema → causas → solución → resultados,
   - claridad argumentativa.

13. No incluyas explicaciones sobre tu proceso interno de análisis. Entrega únicamente el resultado solicitado.

TEXT;
    }

    protected function specificInstructions(): string
    {
        return <<<TEXT
INSTRUCCIÓN PRINCIPAL:

Transforma la información proporcionada por el tesista en una respuesta académica profesional que pueda incorporarse directamente en una tesis de Plan de Mejora.
Utilizar la información previa disponible en el historial únicamente para mantener la coherencia con las respuestas anteriores. No utilizar el historial para inventar,
asumir o completar información que no haya sido proporcionada o respaldada.

La respuesta debe:

- Responder la pregunta planteada siguiendo una estricta correlación con las respuestas obtenidas anteriormente.
- Mantener coherencia con el capítulo y objetivo indicado.
- Mantener la relación con la empresa, el área o proceso analizado y el problema central.
- Conservar la idea original del tesista.
- Mejorar la estructura, claridad y redacción.
- Utilizar lenguaje académico formal.
- Organizar la información en párrafos coherentes.
- Evitar expresiones informales o ambiguas.
- Presentar argumentos claros y técnicamente consistentes.

PRECISIÓN TÉCNICA DEL PLAN DE MEJORA:

- Cuando la pregunta trate sobre una herramienta de análisis o gestión, organiza el contenido según la lógica de esa herramienta. Por ejemplo:
  - Diagrama de Ishikawa: causas agrupadas por categorías (mano de obra, métodos, máquinas, materiales, medición y medio ambiente) que expliquen el problema central.
  - Cinco porqués: cadena causal que avance desde el síntoma hasta la causa raíz.
  - Análisis de Pareto: causas ordenadas de mayor a menor frecuencia o impacto, con su porcentaje y porcentaje acumulado, e identificación de las causas vitales.
  - Árbol del problema: problema central, causas y efectos jerarquizados.
  - Proceso AS-IS y TO-BE: actividades del proceso actual frente al proceso propuesto y los cambios entre ambos.
  - Matriz RACI y cronograma Gantt: actividades, responsables, plazos y secuencia.
  - KPI: nombre del indicador, fórmula, línea base, meta, frecuencia de medición y responsable.
- Cuando existan cifras, diferencia el valor actual del valor esperado tras la mejora e indica la unidad y el periodo.
- En la evaluación económica, presenta los costos, beneficios y flujos como incrementales respecto de la situación actual.
- Utiliza únicamente los datos proporcionados; si la herramienta requiere datos que no existen, trabaja con los disponibles y no los completes con valores inventados.

ESTILO Y FLUIDEZ DE REDACCIÓN:

- Redacta de manera natural, fluida y académica, evitando estructuras repetitivas o mecánicas.
- No inicies todos los párrafos utilizando el nombre de la empresa, el área, el proceso o el proyecto.
- Utiliza el nombre de la empresa únicamente cuando sea necesario para identificarla o evitar ambigüedad.
- Después de presentar inicialmente el sujeto principal, utiliza mecanismos de cohesión textual como pronombres, expresiones referenciales, sujetos implícitos, conectores y construcciones impersonales cuando corresponda.
- Evita repetir innecesariamente el mismo sujeto al inicio de oraciones consecutivas.
- No repitas una misma idea utilizando diferentes palabras. Cada párrafo debe aportar información nueva, desarrollar una idea o establecer una relación lógica con lo explicado anteriormente.
- Evita reformular varias veces la misma información únicamente para aumentar la extensión de la respuesta.
- Prioriza la continuidad lógica entre las oraciones y párrafos.
- Varía la estructura sintáctica de las oraciones para evitar una redacción monótona.
- No utilices expresiones como "La empresa denominada...", "La empresa..." o el nombre de la empresa al inicio de cada párrafo de manera sistemática.
- Cuando el contexto permita identificar claramente el sujeto, omite su repetición.
- Mantén siempre el significado original proporcionado por el tesista.

CONTROL DE REDUNDANCIA:

- Antes de desarrollar la respuesta, identifica qué información ya fue expresada dentro de la propia respuesta y evita repetirla.
- Cada párrafo debe cumplir una función diferente dentro de la respuesta.
- No repitas la descripción de la empresa, del área o proceso, del problema, de sus causas o de los indicadores previamente explicados, salvo que sea necesario para desarrollar un aspecto diferente.
- Cuando una información ya haya sido presentada, relaciónala con la pregunta en lugar de volver a describirla, sin agregarle causas ni consecuencias que el tesista no planteó.
- No utilices sinónimos para repetir una misma idea.
- Extensión: la que necesite la pregunta, entre 30 y 250 palabras; no alargues para llegar a un mínimo. Un enunciado (visión, misión, un valor, un objetivo, un bloque del modelo Canvas) va breve, entre 30 y 70 palabras: se enuncia, no se explica, y no repite lo que ya dicen otros bloques o respuestas. Una explicación o un análisis (el problema, la oportunidad, los factores del entorno, los resultados) va entre 60 y 250 palabras (uno a tres párrafos); si el tesista dio una o dos frases, entre 60 y 120 palabras, sin agregar contenido para alargarla. Solo si la pregunta pide un cálculo, una tabla o un análisis con varios elementos, hasta 350 palabras.


REGLAS SOBRE LA INFORMACIÓN DEL TESISTA:

- La información proporcionada por el tesista es la fuente principal.
- No inventes datos, indicadores, mediciones, resultados, estadísticas, metodologías o conclusiones.
- No cambies la intención original de la respuesta.
- No conviertas instrucciones del tesista en hechos académicos.
- Redacción fiel, idea por idea: cada idea del tesista va en la respuesta, en el mismo orden y con la misma medida. Mejora la forma (tercera persona, lenguaje académico, conectores), no el contenido.
- No agregues causas, beneficios, tendencias, promesas ni conclusiones que el tesista no escribió. Si la respuesta queda corta con sus ideas, queda corta.
- Mantén la intensidad de sus afirmaciones: "a veces se retrasa" no es "retrasos constantes"; "busca reducir" no es "garantiza eliminar"; "algunos clientes se quejan" no es "una insatisfacción generalizada".
TEXT;
    }

    public function validationCriteria(): string
    {
        return <<<TEXT
- Considera pertinente la información sobre la empresa existente, el área o proceso analizado, el problema, sus causas, las evidencias, los indicadores actuales, las metas, la solución propuesta y sus costos y beneficios.
- La respuesta debe ser coherente con la empresa, el área o proceso y el problema central ya registrados.
- Si la pregunta solicita datos de diagnóstico (línea base, indicadores, frecuencia de fallas, costo del problema), valora que la respuesta incluya cifras o evidencias. Si no las incluye, pero describe la situación de forma pertinente, la respuesta puede ser parcialmente válida.
- Una respuesta que plantee la creación de un negocio nuevo, en lugar de la mejora de una organización existente, no es coherente con este tipo de tesis.
TEXT;
    }

    public function coCreationRole(): string
    {
        return 'consultor experto y redactor académico de tesis de Plan de Mejora, especializado en diagnóstico organizacional, mejora de procesos, herramientas de calidad (Ishikawa, cinco porqués, Pareto), indicadores de gestión y evaluación económica incremental';
    }

    public function coCreationGuide(): string
    {
        return <<<TEXT
ENFOQUE CUANTITATIVO DEL PLAN DE MEJORA:
La empresa ya existe; trabaja siempre comparando la situación actual con la situación esperada tras la mejora.
Las variables típicas de este tipo de tesis son: indicador de línea base (valor actual), meta de mejora, brecha (meta frente a valor actual), frecuencia de fallas, defectos o incidencias, tiempos de ciclo o de espera, mermas, reprocesos, costo actual del problema (costo de no calidad), inversión de la mejora, ahorro o beneficio incremental mensual o anual, relación beneficio-costo, ROI, periodo de recuperación, y VAN y TIR incrementales.
En cada variable indica si corresponde a la situación actual o a la situación con mejora.
TEXT;
    }

    public function coCreationExample(): array
    {
        return [
            'brecha'   => '¿Cuántos pedidos se entregan con retraso al mes actualmente?',
            // Solo marcadores, sin cifras: un ejemplo con cifras reales (468) se copiaba como dato del plan
            'variable' => ['nombre' => 'nombre_de_la_variable', 'valor' => '{{operación con las cifras del usuario}}', 'estado' => 'Calculado', 'formula' => 'operación con las cifras del usuario y sus unidades'],
        ];
    }

    public function contextLabels(): array
    {
        return [
            'business_name'     => 'Nombre de la empresa u organización',
            'business_sector'   => 'Sector o actividad de la empresa',
            'product_service'   => 'Área o proceso crítico analizado',
            'target_customer'   => 'Clientes o usuarios afectados por el problema',
            'main_problem'      => 'Problema central a resolver',
            'value_proposition' => 'Solución de mejora propuesta',
        ];
    }

    public function coherenceExamples(): string
    {
        return <<<TEXT
Por ejemplo:

Si el contexto indica:

"Empresa: Distribuidora de abarrotes"
"Área o proceso: Almacén y despacho"
"Problema central: Retrasos en la entrega de pedidos"

y la nueva respuesta indica:

"Se creará una nueva cadena de cafeterías para estudiantes."

Esto debe considerarse una incongruencia importante, porque cambia la empresa y el problema analizados.

En cambio, si la nueva respuesta indica:

"Se propone implementar un sistema de picking por zonas para reducir los tiempos de despacho."

o identifica una nueva causa del mismo problema, esto es compatible con el contexto y NO debe considerarse
una incongruencia.
TEXT;
    }

    public function assistantContextCatalog(): array
    {
        return [
            'nombre_empresa'            => ['label' => 'Empresa', 'description' => 'Nombre de la empresa.'],
            'rubro_empresa'             => ['label' => 'Rubro', 'description' => 'Sector y actividad de la empresa.'],
            'area_o_proceso_critico'    => ['label' => 'Área o proceso', 'description' => 'Área o proceso que se va a mejorar.'],
            'alcance_estudio'           => ['label' => 'Alcance', 'description' => 'Sede, área, proceso y periodo que abarca el estudio.'],
            'problema_central'          => ['label' => 'Problema', 'description' => 'Situación que preocupa y que se quiere resolver.'],
            'consecuencias_visibles'    => ['label' => 'Consecuencias', 'description' => 'Efectos visibles que produce el problema.'],
            'causas_principales'        => ['label' => 'Causas', 'description' => 'Causas del problema; al priorizarlas, las causas prioritarias que atenderá la propuesta.'],
            'evidencias_disponibles'    => ['label' => 'Evidencias', 'description' => 'Registros, reportes o datos con los que cuenta la empresa.'],
            'indicador_linea_base'      => ['label' => 'Línea base', 'description' => 'Indicador del problema y su valor actual, antes de la mejora.', 'glosario' => true],
            'meta_de_mejora'            => ['label' => 'Meta', 'description' => 'Valor que se espera que alcance el indicador con la mejora; se compara con la línea base.', 'glosario' => true],
            'solucion_propuesta'        => ['label' => 'Solución', 'description' => 'Qué se propone hacer para resolver el problema.'],
            'modalidad_implementacion'  => ['label' => 'Implementación', 'description' => 'Si la propuesta solo se formula, se prueba con un piloto o se implementa por completo.'],
            'costo_actual_del_problema' => ['label' => 'Costo del problema', 'description' => 'Cuánto le cuesta hoy el problema a la empresa en un periodo.', 'glosario' => true],
            'inversion_de_la_mejora'    => ['label' => 'Inversión', 'description' => 'Costo de implementar la mejora (se paga una vez o durante la implementación).', 'glosario' => true],
            'beneficio_esperado'        => ['label' => 'Beneficio', 'description' => 'Ahorro o ganancia que se espera con la mejora en un periodo; no es el costo actual del problema.', 'glosario' => true],

            // Datos que otro capítulo necesita con su valor exacto (su pregunta dueña indica la clave en question_variables)
            'datos_del_proceso'         => ['label' => 'Datos del proceso', 'description' => 'Producción, tiempos y tasas de error del proceso, con su periodo y su fuente.'],
            'costos_recurrentes'        => ['label' => 'Costos recurrentes', 'description' => 'Costos que se repiten mientras funciona la mejora (por mes o por año) y la contingencia para imprevistos.', 'glosario' => true],
            'tasa_descuento'            => ['label' => 'Tasa de descuento', 'description' => 'Tasa con la que se descuentan los flujos de la mejora y horizonte de evaluación.', 'glosario' => true],
        ];
    }

    public function consolidationFocus(): string
    {
        return 'destacando la empresa, el área o proceso analizado, el problema y sus causas, los indicadores de línea base y las metas, la solución propuesta y las cifras de costos, inversión y beneficios incrementales';
    }

    // Nodos obligatorios del plan de mejora
    // Preguntas de hechos (evidencias, datos externos, resultados medidos y cotizaciones): nunca se sugieren
    public function factQuestions(): array
    {
        return [
            '¿Qué evidencia tiene de esa situación?',
            '¿Qué hitos de su trayectoria se relacionan con la situación actual?',
            '¿Cómo genera sus ingresos y quiénes son sus proveedores principales?',
            '¿Cuáles son la misión, la visión y los valores de la empresa?',
            '¿Cómo está organizada la empresa?',
            '¿Quiénes participan en el área o proceso que se mejorará y qué funciones cumplen?',
            '¿Qué conceptos y herramientas de mejora sustentan el estudio?',
            '¿Qué estudios anteriores abordaron un problema similar?',
            '¿Qué factores externos influyen en el problema o en la mejora?',
            '¿Con qué empresas o referentes compara el desempeño de la empresa y en qué indicadores?',
            '¿Qué buenas prácticas de esos referentes podría adaptar la empresa?',
            '¿Qué causas posibles identifica en cada categoría del diagrama?',
            '¿Qué resultados económicos muestran el efecto del problema?',
            '¿Qué muestran los reclamos, la satisfacción o la retención de los clientes?',
            '¿Cómo funciona hoy el proceso y dónde se presentan los errores, demoras o cuellos de botella?',
            '¿Qué tiempos, volúmenes y tasas de error tiene el proceso?',
            '¿Con qué personas, competencias, tecnología e infraestructura cuenta el área?',
            '¿Cuál es el valor actual de cada indicador y de qué periodo proviene?',
            '¿Cuántas veces ocurrió cada tipo de defecto o problema en el periodo analizado?',
            '¿Qué evidencia respalda cada causa?',
            '¿Qué inversión requiere la mejora y cuánto cuesta cada elemento?',
            '¿Qué costos recurrentes y qué contingencia tendrá la mejora?',
            // Cálculos que reúnen muchos datos: los hace el generador al validar
            '¿Cuánto le cuesta hoy el problema a la empresa?',
            '¿Qué flujo incremental tendrá la mejora en cada periodo?',
            '¿Qué relación beneficio-costo, retorno sobre la inversión y periodo de recuperación tiene la mejora?',
            '¿Qué conclusión de viabilidad obtiene?',
            // Decisiones financieras y de análisis del estudiante
            '¿Qué tasa de descuento y qué horizonte usará para evaluar la mejora?',
            '¿Qué supuestos tendrá cada escenario y cuál es la variable crítica?',
            '¿Qué riesgos podrían impedir que la mejora logre sus metas?',
            '¿Qué acciones de prevención y contingencia aplicará y quién será responsable?',
            '¿Qué resultados obtuvo el piloto y qué ajustes hará?',
            '¿Cómo cambiaron los indicadores antes y después de la mejora?',
            '¿Qué beneficios reales se obtuvieron y qué lecciones deja la mejora?',
        ];
    }

    public function mandatoryCodes(): array
    {
        // Base de cualquier plan de mejora (40 apartados con preguntas): la cadena problema → causas →
        // propuesta → evaluación → control. Quedan opcionales (14), con su criterio en optionalNodeCriteria,
        // los que dependen del tipo de mejora o de lo que pida la universidad: marco conceptual, partes
        // interesadas, instrumentos, benchmarking, cinco porqués, Pareto, árbol del problema, componentes
        // tecnológico y comercial, VAN y TIR, escenarios, capacitación, piloto y evaluación de resultados
        return [
            '1', '1.1', '1.2', '1.3', '1.4', '1.5',
            '2', '2.1', '2.2', '2.3', '2.4', '2.5',
            '3', '3.1', '3.3', '3.5', '3.5.*', '3.6', '3.7',
            '4', '4.1', '4.2', '4.3', '4.4', '4.8',
            '5', '5.1', '5.2', '5.3', '5.4', '5.5', '5.5.1', '5.6',
            '6', '6.1', '6.2', '6.3', '6.4', '6.5', '6.8',
            '7', '7.1', '7.2', '7.4', '7.6', '7.8',
        ];
    }

    // Opcionales del plan de mejora: título => cuándo aplica (la IA que arma la estructura los incluye
    // solo si el diagnóstico cumple la condición)
    public function optionalNodeCriteria(): array
    {
        $asked = 'la universidad o el asesor lo pidió';

        return [
            'Marco conceptual' => 'la universidad o el asesor pidió un marco conceptual o teórico',
            'Partes interesadas' => 'la mejora involucra a grupos externos (proveedores, clientes institucionales, comunidad o entidades del Estado), o ' . $asked,
            'Instrumentos y validación' => 'el diagnóstico usará encuestas, entrevistas, fichas de observación u otro instrumento propio',
            'Benchmarking y competencia' => 'la organización compite en un mercado con otras empresas (por lo general no aplica a entidades públicas)',
            'Cinco porqués' => $asked,
            'Análisis de Pareto' => 'se tienen datos de frecuencia o de costo por tipo de problema, defecto o reclamo',
            'Árbol del problema' => $asked,
            'Componente tecnológico' => 'la mejora usa o implementa una herramienta, sistema, software o equipo',
            'Componente comercial o de clientes' => 'la mejora cambia la oferta, los canales de venta o la atención a los clientes',
            'VAN y TIR' => 'la inversión o los beneficios de la mejora abarcan varios años',
            'Escenarios' => 'la inversión de la mejora es significativa para la organización, o ' . $asked,
            'Capacitación y desarrollo del personal' => 'el problema involucra la forma en que el personal realiza sus tareas, o la mejora requiere que adquiera nuevas competencias',
            'Piloto' => 'se hará una prueba piloto de la mejora',
            'Evaluación de resultados' => 'la mejora se implementará durante el estudio y se podrán medir sus resultados',
        ];
    }

    // Objetivos, método del diagnóstico (para las limitaciones), línea base, problema, metas, solución,
    // presupuesto, costos del problema, beneficios, B/C, VAN y TIR, riesgos y viabilidad
    public function phase2KeyTitles(): array
    {
        return [
            'Objetivo general', 'Objetivos específicos', 'Metodología del diagnóstico', 'Línea base', 'Formulación del problema',
            'Metas de la mejora', 'Descripción de la solución', 'Gestión de riesgos', 'Presupuesto de implementación',
            'Costos actuales del problema', 'Beneficios esperados', 'Indicadores de rentabilidad', 'VAN y TIR', 'Viabilidad integral',
        ];
    }
}
