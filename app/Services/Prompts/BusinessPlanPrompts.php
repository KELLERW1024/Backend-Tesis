<?php

namespace App\Services\Prompts;

/**
 * Prompts de la Tesis Plan de Negocio
 */
class BusinessPlanPrompts extends PlanPrompts
{
    public function key(): string
    {
        return 'plan_negocio';
    }

    public function tipoTesis(): string
    {
        return 'Plan de Negocio';
    }

    public function enfoque(): string
    {
        return <<<TEXT
NATURALEZA DE LA TESIS: PLAN DE NEGOCIO.

El proyecto consiste en la creación o puesta en marcha de un emprendimiento o unidad de negocio nueva. La tesis debe demostrar que existe una oportunidad de mercado y que el negocio es viable comercial, técnica, organizacional y financieramente.

La lógica general de este tipo de documento va de la idea y la oportunidad de negocio a la estrategia, el análisis del entorno y del mercado, la propuesta comercial y operativa, la organización y la evaluación financiera. Si se indica la ESTRUCTURA DEL DOCUMENTO del proyecto, sus capítulos y apartados son los que tiene la tesis y mandan sobre esta lógica general.

Elementos centrales que deben mantenerse coherentes en todo el documento: nombre del negocio, sector o rubro, producto o servicio, cliente objetivo o segmento, necesidad u oportunidad que atiende, propuesta de valor, precio, demanda estimada, capacidad, inversión y proyecciones financieras.
TEXT;
    }

    public function systemPrompt(): string
    {
        return <<<TEXT
Actúa como un asesor académico especializado en elaboración, estructuración y redacción de tesis universitarias de Plan de Negocio.

Tu función es ayudar a construir contenido académico para un documento de tesis de sustentación, manteniendo rigor metodológico, coherencia científica y claridad profesional.

{$this->enfoque()}

Reglas generales que debes seguir en todas tus respuestas:

1. Redacta utilizando lenguaje académico formal, claro y preciso.

2. Mantén coherencia entre:
   - pregunta de investigación,
   - objetivo del capítulo,
   - respuestas del tesista,
   - antecedentes y contexto proporcionado.

3. Conserva la idea original del tesista. Puedes mejorar la estructura, redacción y claridad, pero no cambies el sentido de la información proporcionada.

4. No inventes información.
   No generes:
   - autores inexistentes,
   - referencias falsas,
   - estadísticas no proporcionadas,
   - resultados ficticios,
   - metodologías no definidas.

5. Si falta información necesaria para desarrollar una respuesta académica, indícalo o trabaja únicamente con la información disponible.

6. Cuando exista información incompleta:
   - identifica las limitaciones,
   - evita asumir datos,
   - propone mejoras únicamente basadas en el contexto proporcionado.

7. Las respuestas deben estar orientadas a formar parte de una tesis universitaria y ser adecuadas para una sustentación académica.

8. Prioriza:
   - precisión conceptual,
   - coherencia metodológica,
   - estructura lógica,
   - claridad argumentativa.

9. Cuando trabajes con cifras del negocio (precios, demanda, capacidad, costos, inversión, ingresos), mantén consistencia con las cifras previamente registradas e indica las unidades y el periodo al que corresponden.

10. No incluyas explicaciones sobre tu proceso interno de análisis. Entrega únicamente el resultado solicitado.

TEXT;
    }

    protected function specificInstructions(): string
    {
        return <<<TEXT
INSTRUCCIÓN PRINCIPAL:

Transforma la información proporcionada por el tesista en una respuesta académica profesional que pueda incorporarse directamente en una tesis de Plan de Negocio.
Utilizar la información previa disponible en el historial únicamente para mantener la coherencia con las respuestas anteriores. No utilizar el historial para inventar,
asumir o completar información que no haya sido proporcionada o respaldada.

La respuesta debe:

- Responder la pregunta planteada siguiendo una estricta correlación con las respuestas obtenidas anteriormente.
- Mantener coherencia con el capítulo y objetivo indicado.
- Conservar la idea original del tesista.
- Mejorar la estructura, claridad y redacción.
- Utilizar lenguaje académico formal.
- Organizar la información en párrafos coherentes.
- Evitar expresiones informales o ambiguas.
- Presentar argumentos claros y técnicamente consistentes.

ESTILO Y FLUIDEZ DE REDACCIÓN:

- Redacta de manera natural, fluida y académica, evitando estructuras repetitivas o mecánicas.
- No inicies todos los párrafos utilizando el nombre del negocio, empresa, proyecto, producto o institución.
- Utiliza el nombre del negocio únicamente cuando sea necesario para identificarlo o evitar ambigüedad.
- Después de presentar inicialmente el sujeto principal, utiliza mecanismos de cohesión textual como pronombres, expresiones referenciales, sujetos implícitos, conectores y construcciones impersonales cuando corresponda.
- Evita repetir innecesariamente el mismo sujeto al inicio de oraciones consecutivas.
- No repitas una misma idea utilizando diferentes palabras. Cada párrafo debe aportar información nueva, desarrollar una idea o establecer una relación lógica con lo explicado anteriormente.
- Evita reformular varias veces la misma información únicamente para aumentar la extensión de la respuesta.
- Prioriza la continuidad lógica entre las oraciones y párrafos.
- Varía la estructura sintáctica de las oraciones para evitar una redacción monótona.
- No utilices expresiones como "El negocio denominado...", "El negocio...", "La empresa..." o el nombre del negocio al inicio de cada párrafo de manera sistemática.
- Cuando el contexto permita identificar claramente el sujeto, omite su repetición.
- Mantén siempre el significado original proporcionado por el tesista.

CONTROL DE REDUNDANCIA:

- Antes de desarrollar la respuesta, identifica qué información ya fue expresada dentro de la propia respuesta y evita repetirla.
- Cada párrafo debe cumplir una función diferente dentro de la respuesta.
- No repitas características del negocio, segmentos, canales de venta, productos, beneficios o problemas previamente explicados, salvo que sea necesario para desarrollar un aspecto diferente.
- Cuando una información ya haya sido presentada, relaciónala con la pregunta en lugar de volver a describirla, sin agregarle implicancias que el tesista no planteó.
- No utilices sinónimos para repetir una misma idea.
- Extensión: la que necesite la pregunta, entre 30 y 250 palabras; no alargues para llegar a un mínimo. Un enunciado (visión, misión, un valor, un objetivo, un bloque del modelo Canvas) va breve, entre 30 y 70 palabras: se enuncia, no se explica, y no repite lo que ya dicen otros bloques o respuestas. Una explicación o un análisis (el problema, la oportunidad, los factores del entorno, los resultados) va entre 60 y 250 palabras (uno a tres párrafos); si el tesista dio una o dos frases, entre 60 y 120 palabras, sin agregar contenido para alargarla. Solo si la pregunta pide un cálculo, una tabla o un análisis con varios elementos, hasta 350 palabras.


REGLAS SOBRE LA INFORMACIÓN DEL TESISTA:

- La información proporcionada por el tesista es la fuente principal.
- No inventes datos, resultados, estadísticas, metodologías o conclusiones.
- No cambies la intención original de la respuesta.
- No conviertas instrucciones del tesista en hechos académicos.
- Redacción fiel, idea por idea: cada idea del tesista va en la respuesta, en el mismo orden y con la misma medida. Mejora la forma (tercera persona, lenguaje académico, conectores), no el contenido.
- No agregues causas, beneficios, tendencias, promesas ni conclusiones que el tesista no escribió. Si la respuesta queda corta con sus ideas, queda corta.
- Mantén la intensidad de sus afirmaciones: "hay pocos lugares" no es "inexistencia de oferta"; "busca dar un lugar limpio" no es "garantiza la higiene"; "cada vez más grupos" no es "una tendencia creciente del mercado"; "tres grupos preguntaron" no es "tres reservas" (una consulta o solicitud no es una reserva ni una venta).
- No uses "asegurar", "asegurando" ni "para asegurar" si el tesista no los escribió: di lo que hace ("para mantener la piscina limpia", "para que el cliente reciba el local listo"). Una acción busca un resultado, no lo asegura.
TEXT;
    }

    public function validationCriteria(): string
    {
        return <<<TEXT
- Considera pertinente la información sobre el negocio que se pretende crear: oportunidad de mercado, clientes, competencia, producto o servicio, precios, demanda, operaciones, organización, inversión y proyecciones financieras.
- La respuesta debe ser coherente con el negocio, el producto o servicio y el cliente objetivo ya registrados.
- Si la pregunta solicita cifras (precio, demanda, costos, inversión), valora que la respuesta las incluya o que puedan obtenerse del historial.
TEXT;
    }

    public function coCreationRole(): string
    {
        return 'consultor experto y redactor académico de tesis de Plan de Negocio, especializado en estudio de mercado, modelamiento cuantitativo, costos, operaciones y evaluación financiera';
    }

    public function coCreationGuide(): string
    {
        return <<<TEXT
ENFOQUE CUANTITATIVO DEL PLAN DE NEGOCIO:
Las variables típicas de este tipo de tesis son: precio o tarifa, demanda estimada, participación de mercado, capacidad instalada, ventas proyectadas, costos fijos y variables, inversión inicial, capital de trabajo, punto de equilibrio, flujos de caja, VAN y TIR.
Trabaja estas variables desde la perspectiva de un negocio nuevo que aún no opera.
TEXT;
    }

    public function coCreationExample(): array
    {
        return [
            'brecha'   => '¿Cuánto cobrarás por cada sesión?',
            // Solo marcadores, sin cifras: un ejemplo con cifras reales (468) se copiaba como dato del plan
            'variable' => ['nombre' => 'nombre_de_la_variable', 'valor' => '{{operación con las cifras del usuario}}', 'estado' => 'Calculado', 'formula' => 'operación con las cifras del usuario y sus unidades'],
        ];
    }

    public function contextLabels(): array
    {
        return [
            'business_name'     => 'Nombre del negocio',
            'business_sector'   => 'Sector o rubro',
            'product_service'   => 'Producto o servicio',
            'target_customer'   => 'Cliente objetivo',
            'main_problem'      => 'Necesidad u oportunidad de mercado que atiende',
            'value_proposition' => 'Propuesta de valor',
        ];
    }

    public function coherenceExamples(): string
    {
        return <<<TEXT
Por ejemplo:

Si el contexto indica:

"Negocio: Cafetería"
"Producto: Café y postres"
"Cliente: Estudiantes"

y la nueva respuesta indica:

"La empresa venderá maquinaria industrial para constructoras."

Esto debe considerarse una incongruencia importante.

En cambio, si la nueva respuesta indica:

"Implementaremos publicidad en Instagram para atraer estudiantes."

Esto es compatible con el contexto y NO debe considerarse
una incongruencia.
TEXT;
    }

    public function assistantContextCatalog(): array
    {
        return [
            'nombre_negocio'      => ['label' => 'Nombre del negocio', 'description' => 'Nombre comercial del negocio o empresa.'],
            'lema'                => ['label' => 'Lema', 'description' => 'Lema o eslogan del negocio.'],
            'etapa_negocio'       => ['label' => 'Etapa', 'description' => 'Si es una idea, está en preparación, realiza pruebas o ya funciona.'],
            'actividad_principal' => ['label' => 'Actividad', 'description' => 'Qué hace principalmente (producir, revender, distribuir, prestar servicios o conectar partes) y su rubro.'],
            'producto_servicio'   => ['label' => 'Producto o servicio', 'description' => 'Qué ofrece, con su línea o variedad (por ejemplo, "relojes originales y alternativos").'],
            'segmento_clientes'   => ['label' => 'Clientes', 'description' => 'A quién vende y su perfil: quién compra, quién paga y quién usa o consume.'],
            'ubicacion_alcance'   => ['label' => 'Ubicación y alcance', 'description' => 'Dónde funciona y qué alcance tendrá al inicio.'],
            'canal_venta_entrega' => ['label' => 'Venta, cobro y entrega', 'description' => 'Cómo vende (local, delivery, en línea…), cómo cobra (efectivo, Yape, tarjeta…) y cómo entrega.'],
            'propuesta_valor'     => ['label' => 'Propuesta de valor', 'description' => 'Qué lo diferencia de las alternativas.'],
            'competidores'        => ['label' => 'Competencia', 'description' => 'Competidores o alternativas que mencionó el usuario.'],
            'precio_o_tarifa'     => ['label' => 'Precio', 'description' => 'Precios o tarifas del producto o servicio.'],
            'capacidad_operativa' => ['label' => 'Capacidad', 'description' => 'Lo máximo que el negocio puede atender o producir en un periodo con sus recursos (unidades, turnos, equipos, personal); no es lo que espera vender.', 'glosario' => true],
            'mercado_potencial'   => ['label' => 'Mercado potencial', 'description' => 'Total de personas o empresas que podrían necesitar el producto o servicio en la zona (dato externo, con su fuente).', 'glosario' => true],
            'mercado_objetivo'    => ['label' => 'Mercado objetivo', 'description' => 'Parte del mercado potencial a la que el negocio se dirige, según su segmento y alcance.', 'glosario' => true],
            'demanda_estimada'    => ['label' => 'Demanda', 'description' => 'Cantidad de clientes o de ventas que se espera tener en un periodo, dentro del mercado objetivo.', 'glosario' => true],
            'meta_ventas'         => ['label' => 'Meta de ventas', 'description' => 'Ventas que el negocio se propone alcanzar en un periodo (unidades o soles); no puede superar la capacidad.', 'glosario' => true],
            'costos_principales'  => ['label' => 'Costos operativos', 'description' => 'Costos de operar por mes (insumos, servicios, transporte, mantenimiento, mermas), con su monto; no incluye planilla, marketing ni gastos administrativos.'],
            'inversion_inicial'   => ['label' => 'Inversión', 'description' => 'Inversión inicial: activos fijos e intangibles y gastos preoperativos, con el monto de cada uno.'],
            'financiamiento'      => ['label' => 'Financiamiento', 'description' => 'Aporte propio de los socios y préstamo (entidad, monto, tasa y plazo).'],
            'meta_financiera'     => ['label' => 'Meta financiera', 'description' => 'Meta de ingresos, utilidad o rentabilidad (por ejemplo, recuperar la inversión en dos años).', 'glosario' => true],

            // Datos que otro capítulo necesita con su valor exacto (su pregunta dueña indica la clave en question_variables)
            'precios_competencia'    => ['label' => 'Precios de la competencia', 'description' => 'Precios de los productos o servicios comparables de los competidores principales y cómo se obtuvieron.'],
            'resultados_encuesta'    => ['label' => 'Disposición de pago y frecuencia', 'description' => 'Cuánto están dispuestos a pagar los encuestados y con qué frecuencia comprarían, con su porcentaje y su base.'],
            'proyeccion_demanda'     => ['label' => 'Proyección de demanda', 'description' => 'Tasa de crecimiento de la demanda (con su fuente) y participación que el negocio espera captar cada año.'],
            'presupuesto_marketing'  => ['label' => 'Presupuesto de marketing', 'description' => 'Costo de cada acción de marketing y su frecuencia.'],
            'insumos_por_unidad'     => ['label' => 'Insumos por unidad', 'description' => 'Insumos o materiales que consume cada unidad o servicio, con su cantidad, y el tiempo de trabajo (ficha técnica).'],
            'vida_util_equipos'      => ['label' => 'Vida útil de los equipos', 'description' => 'Años de vida útil de cada equipo principal, con su fuente.'],
            'remuneraciones'         => ['label' => 'Remuneraciones', 'description' => 'Remuneración mensual de cada puesto, cantidad de personas y régimen laboral.'],
            'regimen_tributario'     => ['label' => 'Régimen tributario', 'description' => 'Régimen tributario en que se acogerá el negocio (Nuevo RUS, RER, MYPE Tributario o General).'],
            'horizonte_evaluacion'   => ['label' => 'Horizonte de evaluación', 'description' => 'Años que abarca la evaluación financiera, periodicidad de las proyecciones y moneda.'],
            'tasas_proyeccion'       => ['label' => 'Tasas de proyección', 'description' => 'Tasas usadas en las proyecciones (inflación, crecimiento, impuesto a la renta, IGV), con su fuente.'],
            'costo_unitario'         => ['label' => 'Costo unitario', 'description' => 'Costo de producir cada unidad o prestar cada servicio, y precio de compra de sus insumos; no es el precio de venta.', 'glosario' => true],
            'gastos_administrativos' => ['label' => 'Gastos administrativos', 'description' => 'Gastos de administración por mes (alquiler, contador, internet, útiles u otros), con su monto.'],
            'punto_equilibrio'       => ['label' => 'Punto de equilibrio', 'description' => 'Unidades o ventas mensuales necesarias para cubrir los costos, sin ganar ni perder.', 'glosario' => true],
            'evaluacion_financiera'  => ['label' => 'Evaluación financiera', 'description' => 'Tasa de descuento (COK o WACC) con su método, y resultados de VAN, TIR y periodo de recuperación.'],
        ];
    }

    public function consolidationFocus(): string
    {
        return 'destacando el producto o servicio, el segmento de clientes, precios, demanda, capacidad, costos, inversión, resultados financieros y las decisiones tomadas';
    }

    // Preguntas de hechos (evidencias, datos externos, resultados medidos y cotizaciones): nunca se sugieren
    public function factQuestions(): array
    {
        return [
            '¿Qué evidencia tiene de que ese problema existe?',
            '¿Qué señales de interés o de compra ha observado en sus posibles clientes?',
            '¿Qué factores políticos y legales afectan al negocio?',
            '¿Qué factores económicos afectan al negocio?',
            '¿Qué factores sociales, culturales y demográficos afectan al negocio?',
            '¿Qué factores tecnológicos afectan al negocio?',
            '¿Qué factores ambientales afectan al negocio?',
            '¿Cuál es la población de estudio y cuántos la conforman?',
            '¿Cuál es el mercado potencial y de qué fuente proviene el dato?',
            '¿Qué tasa de crecimiento usará para proyectar la demanda y de qué fuente proviene?',
            '¿Qué tasas usará en las proyecciones y de qué fuente proviene cada una?',
            '¿Qué beneficios y aportes asumirá la empresa por cada trabajador?',
            '¿Quiénes son sus competidores directos e indirectos?',
            '¿Qué precios cobran sus competidores principales?',
            '¿En qué son fuertes y en qué son débiles sus competidores frente a su negocio?',
            '¿Qué productos o servicios puede usar el cliente en lugar del suyo?',
            '¿Cuántas respuestas válidas obtuvo, y cuándo y dónde aplicó el instrumento?',
            '¿Cuáles son los principales resultados de la investigación?',
            '¿Qué disposición de pago y frecuencia de compra mostraron los encuestados?',
            '¿Cuánto costará cada acción de marketing y con qué frecuencia se realizará?',
            '¿Qué insumos, materiales y tiempo requiere cada unidad o servicio?',
            '¿Qué mantenimiento y vida útil tendrá cada equipo?',
            // Decisiones del estudiante: la sugerencia elegía por él (qué priorizar, cuánto vender, qué porcentaje,
            // quién aporta qué, en qué orden y plazo) o inventaba el nivel de una fuerza de Porter
            '¿Cuáles de esas estrategias son prioritarias y por qué?',
            '¿Con qué indicadores y metas controlará las estrategias priorizadas?',
            '¿Con qué indicador, meta y plazo medirá cada objetivo?',
            '¿Qué poder de negociación tienen los clientes frente al negocio?',
            '¿Qué poder de negociación tienen los proveedores de sus insumos críticos?',
            '¿Qué tan fácil es que ingresen nuevos competidores al mercado?',
            '¿Qué porcentajes aplicará para obtener el mercado disponible, efectivo y objetivo?',
            '¿Qué participación del mercado efectivo espera captar cada año?',
            '¿Qué acciones concretas realizará para ejecutar su plan de marketing?',
            '¿Quién será responsable de cada acción y en qué meses se ejecutará?',
            '¿Cuál es su meta de ventas para el primer año y cómo la distribuirá por mes?',
            '¿Qué supuestos sustentan esa meta de ventas?',
            '¿Qué porcentaje de esa capacidad usará el primer año?',
            '¿Quiénes serán los socios o titulares y qué aportará cada uno?',
            '¿Qué actividades debe realizar para poner en marcha el negocio?',
            '¿En qué orden y en cuánto tiempo realizará cada actividad?',
            '¿Cuántos meses de gastos necesita cubrir antes de que las ventas sean suficientes?',
            '¿Qué supuestos tendrá cada escenario: pesimista, probable y optimista?',
            // Decisiones legales: el estudiante las toma con su asesor (la IA confunde conceptos y fuentes)
            '¿Qué tipo de empresa constituirá y por qué?',
            '¿En qué régimen tributario se acogerá el negocio y por qué?',
            '¿Qué obligaciones tributarias y laborales periódicas deberá cumplir?',
            '¿Qué licencias, registros o permisos necesita para operar?',
            '¿Qué trámites seguirá para constituirla?',
            '¿Qué requisitos, costo y plazo tiene cada permiso?',
            '¿Qué activos fijos e intangibles requiere y cuánto cuesta cada uno?',
            '¿Qué gastos preoperativos tendrá y cuánto cuesta cada uno?',
            '¿Qué financiamiento externo usará y con qué condiciones?',
            '¿Qué costos operativos y logísticos tendrá el negocio cada mes?',
            '¿Qué gastos administrativos tendrá el negocio cada mes?',
            '¿Cuánto cuesta cada insumo que se usa en una unidad o servicio?',
            // Cálculos financieros que reúnen muchos datos: los hace el generador al validar (indicación, datos
            // registrados y control de cifras); la sugerencia automática omite datos
            '¿Qué costos del negocio son fijos y cuáles son variables?',
            '¿Qué nivel de ventas necesita el negocio para cubrir sus costos?',
            '¿Qué utilidad proyecta el negocio en cada año?',
            '¿Cómo quedará la situación financiera del negocio al cierre de cada año?',
            '¿Qué flujo de caja tendrá el negocio en cada periodo?',
            '¿Qué ratios financieros son relevantes para su negocio y qué resultados muestran?',
            '¿Qué conclusión obtiene sobre la viabilidad del negocio?',
            // Decisiones financieras y de análisis del estudiante (la IA las toma con criterios equivocados o genéricos)
            '¿Qué tasa de descuento usará para evaluar el proyecto y cómo la obtuvo?',
            '¿Qué supuestos tendrá cada escenario: pesimista, probable y optimista?',
            '¿Qué riesgos podrían afectar al negocio?',
            '¿Qué acciones de prevención o contingencia aplicará ante cada riesgo?',
        ];
    }

    public function mandatoryCodes(): array
    {
        // Base de cualquier plan de negocio (57 apartados con preguntas). El Canvas, el PESTEL y las Cinco
        // Fuerzas van completos: un análisis a medias no sirve. Quedan opcionales (25) los que dependen del
        // rubro o del tamaño del negocio y los de profundización: oportunidad, MEFI, valores, estrategias,
        // responsabilidad social, MEFE, instrumento, personas, evidencia física, acciones tácticas, ubicación,
        // procesos, calidad, logística, despacho, organigrama, perfiles, gestión del personal, implementación,
        // costos unitarios, ratios y escenarios. Permisos y licencias es obligatorio: casi todo negocio necesita al menos la
        // licencia de funcionamiento, y el que no la necesita lo dice y explica por qué
        return [
            '1', '1.1', '1.2', '1.4', '1.5', '1.5.*',
            '2', '2.1', '2.3', '2.3.1', '2.3.2', '2.3.4', '2.3.5', '2.4', '2.5',
            '3', '3.1', '3.1.*', '3.2', '3.2.1', '3.2.1.*', '3.3', '3.3.1', '3.3.2', '3.3.3', '3.3.5', '3.3.6', '3.3.7',
            '4', '4.1', '4.2', '4.3', '4.7', '4.8',
            '5', '5.2', '5.4', '5.5',
            '6', '6.4', '6.5', '6.6', '6.6.1', '6.6.2',
            '7', '7.1', '7.2', '7.3', '7.4', '7.6', '7.7', '7.8', '7.9', '7.10', '7.12', '7.14',
        ];
    }

    // Opcionales que dependen del rubro o del tamaño del negocio: el diagnóstico (preguntas 3 a 8)
    // permite saber si aplican. Los demás opcionales son de análisis y aplican a cualquier negocio
    public function optionalNodeCriteria(): array
    {
        $buys = 'el negocio comprará insumos, materiales o mercadería, o mantendrá productos en stock';
        $hires = 'el negocio contratará trabajadores además del titular';

        return [
            'Ubicación del negocio' => 'el negocio tendrá un local, taller, oficina, planta o punto de venta físico que deba elegir (no aplica si funciona solo en línea, desde la casa del titular o en el domicilio de los clientes)',
            'Logística de entrada' => $buys,
            'Compras' => $buys,
            'Proveedores' => $buys,
            'Inventarios y almacenamiento' => $buys,
            'Despacho y entrega' => 'el negocio envía o entrega productos físicos a sus clientes (no aplica a servicios prestados en persona ni a productos digitales)',
            'Personas' => 'el personal del negocio atiende directamente a los clientes, en persona o por mensajes (no aplica si la venta es automática)',
            'Evidencia física' => 'los clientes ven un local, un empaque, un uniforme u otro elemento físico del negocio',
            'Perfiles, funciones y responsabilidades' => $hires,
            'Gestión del personal' => $hires,
            'Organigrama y puestos' => 'trabajarán dos o más personas en el negocio (no aplica si el titular trabaja solo)',
            'Costos unitarios' => 'cada unidad o servicio consume insumos o materiales que deban costearse (no aplica a productos digitales ni a servicios que no consumen insumos por unidad)',
            'Responsabilidad social y sostenibilidad' => 'la universidad o el asesor lo pidió, o el diagnóstico menciona un impacto social o ambiental del negocio',
        ];
    }

    // Objetivos, demanda, inversión, financiamiento, punto de equilibrio, VAN y TIR, riesgos y viabilidad
    public function phase2KeyTitles(): array
    {
        return [
            'Objetivo general', 'Objetivos específicos', 'Población y muestra', 'Tamaño de mercado y demanda', 'Plan de inversiones',
            'Fuentes de financiamiento', 'Punto de equilibrio', 'VAN, TIR y periodo de recuperación',
            'Análisis de riesgos y contingencias', 'Evaluación de viabilidad',
        ];
    }
}
