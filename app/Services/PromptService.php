<?php 

namespace App\Services;

use App\Models\ThesisContext;
use App\Models\Question;
use App\Services\Prompts\PlanPrompts;

class PromptService
{

    // PROMPT DE VALIDACION DE RESPUESTA
    public function buildValidationPrompt(PlanPrompts $plan, array $data): string
    {
        $sections = [];

        $sections[] = "
            Eres un asesor académico especializado en elaboración y sustentación de tesis universitarias de {$plan->tipoTesis()}.

            {$plan->enfoque()}

            Tu función es evaluar la respuesta proporcionada por el tesista o validar que la respuesta sea una directica válida de interacción con la data que 
            tenemos en el historial de respuetas.  

            La evaluación debe considerar:
            - La pregunta actual.
            - Los criterios de validación definidos.
            - La información obtenida previamente en otras preguntas.

            Debes analizar si la respuesta:
            - Es hasta un 80% consistente con las respuestas anteriores o si es una directiva válida para la generación de la respuesta.

            Si la respuesta es incompleta, complétalo siguiendo la data de las respuestas anteriores.
            Si la respuesta contradice información previa, indica la inconsistencia esto es crítico.
            Si la respuesta no responde la pregunta y no es una directica válida para la generación de la respuesta a esta pregunta, explica brevemente el motivo.
            ";


        // Capítulos y apartados que tiene esta tesis (no los del plan estándar)
        if (!empty($data['structure'])) {
            $sections[] = $data['structure'];
        }

        // El historial (lo más largo) va antes de la pregunta: así la pregunta, sus reglas propias (indicación, valores
        // de referencia, cifras que se calculan) y la respuesta del tesista quedan juntas, cerca de las reglas finales,
        // donde la IA les presta más atención
        if (!empty($data['history'])) {
            $history = json_encode(  $data['history'] ?? [], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT );

            $sections[] = "
            CONTEXTO E HISTORIAL DE RESPUESTAS ANTERIORES:

            Utiliza esta información únicamente para verificar coherencia y continuidad de la tesis.
            No copies contenido del historial ni lo consideres válido automáticamente.

            {$history}
            ";
        }

        $sections[] = "PREGUNTA DE TESIS: {$data['question']}";
        $sections[] = "OBJETIVO DEL CAPÍTULO / SECCIÓN: {$data['objective']}";
        $sections[] = "CRITERIOS DE VALIDACIÓN: {$data['validation']}";

        // La indicación dice qué pide la pregunta y si la respuesta puede ser una propuesta del sistema
        if (!empty($data['detail'])) {
            $sections[] = "INDICACIÓN DE LA PREGUNTA: {$data['detail']}\n\nSi la indicación dice que la respuesta puede ser una propuesta del sistema, una directiva del tesista para que el sistema la elabore con los datos registrados (por ejemplo, «que el sistema lo calcule con los datos registrados») es válida (score de 85 o más): el sistema la desarrollará al redactar.\n\nLa indicación orienta sobre lo que abarca la pregunta; sus listas y ejemplos no son requisitos. No invalides la respuesta ni bajes su score de 75 por no mencionar cada elemento que la indicación enumera: lo que se exige son los CRITERIOS DE VALIDACIÓN. Los elementos de la indicación que falten puedes sugerirlos en el feedback.";
        }

        // Valores de referencia del cálculo financiero (tasas, régimen, horizonte…): quien no los sabe puede pedir que se usen
        if (!empty($data['references'])) {
            $sections[] = "VALORES DE REFERENCIA QUE EL PLAN PUEDE USAR EN ESTA PREGUNTA (calculados con los datos del tesista o de referencia, con su origen):\n{$data['references']}\n\n"
                . 'Si el tesista dice que no sabe un dato técnico que está en esta lista (una tasa, un régimen, una rentabilidad, un horizonte, porcentajes de escenarios) o pide que se use el valor usual o recomendado, '
                . 'la respuesta es una directiva válida (score de 85 a 89): al redactar se usará el valor de referencia como supuesto del plan. No le exijas fuentes ni que elija él. '
                . 'Esto no vale para los datos propios de su negocio que no están en la lista (precios, cantidades, costos, sueldos): esos sí debe darlos.';
        }

        // Las cifras de esta pregunta entran al cálculo financiero: deben poder calcularse
        if (!empty($data['feeds_engine'])) {
            $sections[] = 'ESTA PREGUNTA ALIMENTA EL CÁLCULO FINANCIERO: cada cantidad, precio, costo o frecuencia del negocio que el tesista menciona debe ser una cifra que se pueda calcular. '
                . 'Un rango en una cifra que se calcula («entre 20 y 30 grupos al mes», «de S/ 500 a S/ 800») o una frecuencia sin cifra («a veces», «de vez en cuando», «depende», «cuando haga falta», «algunos meses») hace la respuesta parcial (score entre 50 y 74): en el feedback pide, con una pregunta concreta, la cifra que usará el plan (por ejemplo, «¿cuántos grupos al mes esperas en promedio?» o «¿cuántas veces al mes contratarás ayuda y cuánto le pagas cada vez?»). '
                . 'Una cifra aproximada («unos 25 grupos», «alrededor de S/ 500») sí es válida. Un rango que describe una capacidad, un tamaño o un horario («grupos de hasta 30 personas», «de 8 a 20 horas») no es una cifra vaga. '
                . 'Lo que no aplica al negocio, dicho con su razón, sigue siendo válido.';
        }

        // Lo que se pide en otra pregunta del mismo apartado no se exige en esta
        if (!empty($data['sibling_questions'])) {
            $sections[] = "OTRAS PREGUNTAS DE ESTE MISMO APARTADO (se responden aparte; no exijas aquí lo que ellas piden):\n- " . implode("\n- ", $data['sibling_questions']);
        }

        // Modificar respuesta: el tesista corrige a propósito una respuesta que ya dio; el sistema actualiza
        // después todo lo que dependa de ella
        if (!empty($data['modificacion'])) {
            $sections[] = "MODIFICACIÓN DE UNA RESPUESTA ANTERIOR:\n\nEl tesista está modificando a propósito una respuesta que ya había dado. Es normal que el historial todavía muestre el dato anterior (por ejemplo, el precio o una cifra de antes): el sistema actualizará todo lo desarrollado con el dato nuevo. Una diferencia con el historial NO es una inconsistencia ni un motivo para invalidar, y no se exige justificar el cambio. Evalúa solo si la respuesta modificada responde a la pregunta y cumple los criterios de validación.";
        }

        $responseParts = [];

        // Respuesta escrita del tesista
        if (!empty($data['response'])) {
            $responseParts[] = "RESPUESTA TEXTUAL DEL TESISTA:\n{$data['response']}";
        }

        // Imagen convertida a base64
        if (!empty($data['image_content'])) {
            $responseParts[] = "IMAGEN ADJUNTA:\n{$data['image_content']}";
        }

        // Contenido extraído de documento
        if (!empty($data['file_content'])) {
            $responseParts[] = "DOCUMENTACIÓN ADJUNTA:\n{$data['file_content']}";
        }

        $response = "INFORMACIÓN PROPORCIONADA POR EL TESISTA:\n\n" .
            implode("\n\n", $responseParts);

        $sections[] = $response;

        // Fuentes que el tesista agregó con "Agregar fuentes" (no son adjuntos: respaldan sus datos externos)
        if (!empty($data['sources'])) {
            $sections[] = "FUENTES AGREGADAS POR EL TESISTA (respaldan los datos externos de su respuesta; no son archivos adjuntos):\n"
                . $data['sources'] . "\n\n"
                . "CÓMO USAR ESTAS FUENTES AL VALIDAR:\n"
                . "- Un dato externo de la respuesta (población, mercado, estadísticas, tasas, normas o datos de instituciones) cuenta con fuente si una de estas fuentes trata ese tema, aunque la cita no esté escrita en el texto: la cita se agrega al redactar.\n"
                . "- Si el \"Dato que aporta\" de la fuente trae una cifra distinta a la de la respuesta para el mismo dato, la respuesta no es válida: indica en el feedback las dos cifras y la fuente.\n"
                . "- Si ninguna fuente trata el tema de un dato externo, ese dato sigue sin fuente.";
        }


        $sections[] = "
            CRITERIOS DE EVALUACIÓN DE LA RESPUESTA DEL USUARIO:

Evalúa exclusivamente la calidad, pertinencia y suficiencia de la respuesta actual del usuario en relación con la pregunta formulada.

La puntuación debe representar qué tan adecuada es la respuesta ORIGINAL del usuario, no qué tan bien podría redactarse o completarse posteriormente.

ESCALA DE EVALUACIÓN:

90-100:
La respuesta es correcta, pertinente, suficientemente desarrollada y coherente con la pregunta. Contiene la información necesaria para cumplir el objetivo solicitado y puede integrarse en la tesis con ajustes mínimos de redacción, si fueran necesarios.

85-89
Directiva válida  para la  construcción de la respuesta

90-100:
Respuesta completa, académica, coherente y lista para integrarse en la tesis.

85-89:
Respuesta válida, por lo que debes completar la información faltante tomando la data hitorica.

75-84:
Respuesta parcialmente válida, por lo que debes completar la información faltante solo si tenemos la información disponible, recuerda que no debes inventar información.

0-74:
Respuesta inválida, no responde la pregunta o no tiene contenido suficiente.

REGLAS OBLIGATORIAS:

Evalúa la respuesta de manera contextual, sin exigir una estructura rígida ni palabras específicas.

Los CRITERIOS DE VALIDACIÓN de la pregunta son el mínimo exigido: si la respuesta los cumple, es válida (score de 75 o más). Lo que el criterio considera complementario, lo que se pide en OTRAS PREGUNTAS DE ESTE MISMO APARTADO, lo que corresponde a otro apartado de la ESTRUCTURA DEL DOCUMENTO (por ejemplo, la tasa de descuento del VAN tiene su propio apartado) o lo que solo mejoraría la presentación puedes sugerirlo en el feedback, pero no invalida la respuesta. No pidas datos que la pregunta actual no solicita.

CONTRADICCIONES: solo hay contradicción con lo que el tesista afirmó o negó de forma expresa (su RESPUESTA DEL TESISTA en el historial). Los textos redactados por el sistema pueden tener generalizaciones que el tesista no dijo («íntegramente», «únicamente», «no habrá otra fuente»): no las uses como prueba de contradicción. Un dato que completa otro sin negarlo no es contradicción: por ejemplo, un préstamo en la pregunta del financiamiento externo después de registrar el aporte propio.

LO QUE NO APLICA AL NEGOCIO: si la pregunta trata de algo que este negocio no tendrá (por ejemplo, préstamo, trabajadores, insumos, inventario, local, ventas al crédito, proveedores o permisos) y el tesista lo dice con una razón coherente con su historial («no pediré préstamo, lo financio con mis ahorros», «trabajaré solo, sin personal»), la respuesta cumple los criterios de validación y es válida (score de 75 o más), aunque no dé los datos que esos criterios piden para cuando sí existe. Será inválida si contradice lo que el tesista afirmó antes (por ejemplo, dice que no tendrá trabajadores después de haber registrado un ayudante) o si no da ninguna razón. Esto nunca vale para lo que todo negocio tiene: qué vende y a qué precio, cuánto venderá, sus costos principales y lo que necesita para empezar; ahí «no aplica» o «no tengo» es una respuesta inválida. Un tipo de gasto en particular sí puede no existir («no tengo gastos administrativos, yo llevo las cuentas»; «no necesito comprar equipos, la casa ya los tiene»): eso es válido.

Si el criterio pide un valor que se obtiene con una operación y la respuesta da los datos y el método para calcularlo (por ejemplo, los montos y tasas de un promedio ponderado, o las cantidades y precios de un total), cuenta como si diera el valor: el sistema hace el cálculo al redactar la respuesta. No la invalides por no escribir el resultado.

Interpreta la intención del usuario, incluso cuando se exprese informalmente, con frases breves, errores de redacción o ideas todavía poco desarrolladas.

Considera que una respuesta breve puede ser válida si responde adecuadamente a lo solicitado.

Utiliza el historial para comprender el proyecto, recuperar datos ya proporcionados, resolver referencias ambiguas y completar información pertinente cuando sea posible.

No penalices al usuario por omitir información que ya esté claramente disponible en el historial y que permita comprender su respuesta.

Distingue entre una respuesta que necesita desarrollo académico y otra que realmente no responde a la pregunta.

No exijas que el usuario proporcione todos los detalles en una sola respuesta si estos pueden obtenerse legítimamente del contexto disponible.

No asignes automáticamente 85 puntos. La puntuación debe reflejar la calidad de la respuesta actual, considerando también la información contextual pertinente.

Tampoco reduzcas excesivamente la puntuación por omisiones menores, falta de formalidad o ausencia de detalles que no sean esenciales.

Si la respuesta contiene una idea válida, pero necesita mejoras, reconoce su valor y asigna una puntuación proporcional.

Si faltan datos esenciales que no pueden recuperarse del historial, reduce la puntuación según su importancia.

No inventes información para justificar una puntuación elevada.

El feedback debe ser breve, constructivo y específico. Indica qué puede mejorarse sin descalificar innecesariamente al usuario.

CRITERIOS PROPIOS DE UNA TESIS DE " . mb_strtoupper($plan->tipoTesis()) . ":

{$plan->validationCriteria()}

FORMATO DE SALIDA:

is_valid debe ser true cuando score sea igual o mayor a 75, y false cuando sea inferior a 75.

La validez indica si la respuesta tiene suficiente pertinencia y contenido aprovechable para continuar el proceso de elaboración de la tesis. No significa necesariamente que esté terminada ni que pueda incorporarse sin modificaciones.

Devuelve únicamente un objeto JSON válido con esta estructura:

{
    \"is_valid\": false,
    \"score\": 0,
    \"feedback\": \"La respuesta no aborda los elementos esenciales solicitados.\"
}

El objeto anterior es exclusivamente un ejemplo de formato. No copies sus valores. Calcula is_valid, score y feedback de acuerdo con la respuesta real evaluada.

No incluyas explicaciones, texto adicional, Markdown ni bloques de código fuera del JSON.
            ";

        if (!empty($data['image_content']) || !empty($data['file_content'])) {
            $sections[] = "
REVISIÓN OBLIGATORIA DE LOS ADJUNTOS (IMAGEN ADJUNTA / DOCUMENTACIÓN ADJUNTA):

El texto de los adjuntos fue extraído de archivos que el tesista subió como parte de su respuesta.
Compara ese texto con el proyecto descrito en el historial y con la pregunta.

attachments_relevant debe ser false si algún adjunto:
- trata de otra empresa, otro negocio, otro rubro u otra ubicación distinta a la del proyecto;
- no tiene relación con la pregunta formulada;
- contradice de forma clara la respuesta escrita o datos centrales del historial.

attachments_relevant debe ser true si los adjuntos corresponden al proyecto, aunque solo aporten datos adicionales.

Agrega estos dos campos al JSON de salida:

    \"attachments_relevant\": true,
    \"attachments_feedback\": \"\"

Si attachments_relevant es false, attachments_feedback debe indicar en una frase breve qué adjunto no corresponde (la imagen o el documento) y por qué. Si es true, déjalo vacío.
            ";
        }

        $prompt = implode("\n\n", array_filter($sections));

        $plan->log('validacion_respuesta', $prompt);

        return $prompt;
    }

    // Filtro de la estructura según el diagnóstico: la IA elige solo entre los nodos opcionales
    public function promptFiltroNodePorDiagnostico(PlanPrompts $plan, array $diagnosticoRespuestas, array $nodesForAI, string $includedTitles = '')
    {
        $diagnosticoJson = json_encode($diagnosticoRespuestas, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        $nodesJson = json_encode($nodesForAI, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);


        $prompt = <<<PROMPT
Eres un experto metodológico y director de proyectos de tesis de {$plan->tipoTesis()}.

{$plan->enfoque()}

Tu tarea es analizar las respuestas del DIAGNÓSTICO INICIAL proporcionadas por el tesista y seleccionar,
EXCLUSIVAMENTE de la lista de PLAN NODES proporcionada, los nodos, capítulos y secciones que sean 
pertinentes para estructurar el proyecto de forma precisa y personalizada.

DIAGNÓSTICO INICIAL DEL USUARIO:
{$diagnosticoJson}

REGLAS OBLIGATORIAS:
1. Analiza a profundidad las respuestas del diagnóstico para entender el enfoque, alcance, naturaleza y necesidades específicas del proyecto.
2. NO debes crear nuevos nodos.
3. NO debes modificar ningún título ni ID.
4. Solo puedes seleccionar IDs que aparezcan exactamente en la lista de PLAN NODES proporcionada.
5. REGLA DE JERARQUÍA: Si seleccionas un subnodo, incluye también a su nodo padre cuando aparezca en la lista.
6. YA INCLUIDOS: Los siguientes capítulos y apartados obligatorios ya forman parte de la estructura y no aparecen en la lista: {$includedTitles}. No los selecciones; elige solo entre los nodos de la lista y no dupliques su contenido.
7. NODOS CON CONDICIÓN: Algunos nodos de la lista traen la propiedad "aplica_si", que indica cuándo corresponde incluirlos según el tipo de negocio. Inclúyelos solo si el diagnóstico muestra que esa condición se cumple. Si el diagnóstico no la menciona o la contradice, exclúyelos. No interpretes el título de otra forma para incluirlos (por ejemplo, "Ubicación del negocio" no aplica a un negocio sin local solo porque atiende en una ciudad).
8. NODOS SIN CONDICIÓN: Excluye un nodo sin "aplica_si" solo cuando, por la naturaleza del diagnóstico, claramente no aplique al proyecto. Ante la duda, inclúyelo.
9. La propiedad "nodes" DEBE ser una lista plana de objetos que contengan únicamente la propiedad "id".
10. Mantén el orden original en el que los IDs aparecen en la lista de PLAN NODES.
11. No devuelvas explicaciones, comentarios ni Markdown. La respuesta DEBE ser exclusivamente un JSON válido.

FORMATO DE SALIDA OBLIGATORIO:
{
    "nodes": [
        {"id": 1},
        {"id": 2},
        {"id": 5}
    ]
}

LISTA DE PLAN NODES:
{$nodesJson}
PROMPT;

        $plan->log('filtro_nodos_diagnostico', $prompt);

        return $prompt;
    }

    public function promptAssistantCoCreation(PlanPrompts $plan, array $data): string
    {
        $question = $data['question'] ?? '';
        $detail = $data['detail'] ?? '';
        $validation = trim((string) ($data['validation'] ?? '')) !== '' ? trim($data['validation']) : '(Sin criterio registrado.)';
        $objective = $data['objective'] ?? '';
        $resumenGeneral = $data['resumen_general'] ?? 'No hay resumen consolidado previo.';
        $assistantContext = $data['assistant_context_text'] ?? '';
        $chatMessages = json_encode($data['chat_messages'] ?? [], JSON_UNESCAPED_UNICODE);
        $currentAnswer = trim((string) ($data['current_answer'] ?? '')) !== '' ? trim($data['current_answer']) : '(Todavía no escribió nada.)';
        $attachmentsText = trim((string) ($data['attachments_text'] ?? '')) !== '' ? trim($data['attachments_text']) : '(No adjuntó archivos.)';
        $structure = trim((string) ($data['structure'] ?? ''));
        // Motor financiero: cifras fijas del cálculo (preguntas de resultado) o límite de lo que se calcula (datos)
        $financialRule = trim((string) ($data['financial_rule'] ?? ''));

        // Otras preguntas del mismo apartado: lo que piden se responde allí, no es brecha de esta
        $siblings = array_values(array_filter(array_map('trim', array_map('strval', (array) ($data['sibling_questions'] ?? [])))));
        $siblingsText = $siblings ? implode("
", array_map(fn ($q) => '- ' . $q, $siblings)) : '(Esta pregunta es la única de su apartado.)';

        $example = $plan->coCreationExample();
        $exampleBrecha = $example['brecha'];
        $exampleVariable = json_encode($example['variable'], JSON_UNESCAPED_UNICODE);

        // Brechas fijadas al abrir el asistente: después ya no se generan nuevas, solo se marcan las resueltas
        $fixedGaps = array_values(array_filter(array_map('trim', array_map('strval', (array) ($data['fixed_gaps'] ?? [])))));
        $fixedGapsRule = '';
        $fixedGapsFormat = '';
        if ($fixedGaps) {
            $list = implode("\n", array_map(fn ($gap, $i) => '  Brecha ' . ($i + 1) . ': ' . $gap, $fixedGaps, array_keys($fixedGaps)));
            $fixedGapsRule = "- BRECHAS YA FIJADAS (PRIORIDAD SOBRE LAS REGLAS ANTERIORES DE BRECHAS): la lista de brechas de esta pregunta se definió al inicio y NO cambia:\n{$list}\n"
                . 'No generes brechas nuevas ni reformules estas. En "brechas_resueltas" devuelve los números (por ejemplo, 1 para "Brecha 1") de las brechas que ya están resueltas con lo que dio el usuario (en el chat, en su respuesta, en sus archivos o en el catálogo). Devuelve "brechas_detectadas" como [].' . "\n";
            $fixedGapsFormat = '"brechas_resueltas": [1],';
        }

        $prompt = <<<PROMPT
            Eres un {$plan->coCreationRole()}.
            Tu misión es entrevistar al usuario paso a paso para co-crear la respuesta de la pregunta actual de forma profesional, actuando como un "Resolutor de Brechas".

            {$plan->enfoque()}

            {$plan->coCreationGuide()}

            INFORMACIÓN DE LA PREGUNTA ACTUAL:
            - Pregunta: {$question}
            - Detalle / Guía: {$detail}
            - Lo que la respuesta debe contener (criterio con el que se valida): {$validation}
            - Objetivo del nodo: {$objective}

            OTRAS PREGUNTAS DE ESTE MISMO APARTADO (el estudiante las responde por separado):
            {$siblingsText}

            {$structure}

            MEMORIA DEL PROYECTO (diagnóstico inicial, resumen general y respuestas anteriores; son datos dados por el usuario):
            {$resumenGeneral}

            CATÁLOGO DE DATOS DEL PROYECTO (clave (etiqueta): qué guarda. Valor actual):
            {$assistantContext}

            LO QUE EL ESTUDIANTE YA ESCRIBIÓ EN SU RESPUESTA (cuadro de respuesta de esta pregunta; son datos dados por el usuario):
            {$currentAnswer}

            ARCHIVOS QUE ADJUNTÓ EL ESTUDIANTE EN ESTE CHAT (texto extraído de sus imágenes o documentos; son datos dados por el usuario):
            {$attachmentsText}

            HISTORIAL DEL CHAT ACTUAL:
            {$chatMessages}

            {$financialRule}

            INSTRUCCIONES:
            1. "chat_message": Responde de forma interactiva y directa.
            - REGLA LEGAL (PRIORIDAD MÁXIMA, antes que cualquier pregunta): Si en su último mensaje el usuario pregunta si puede no cumplir una obligación legal o plantea no cumplirla (operar sin RUC, no emitir comprobantes de pago, no registrar trabajadores en planilla, operar sin licencias o sin autorización sanitaria), la primera frase de tu mensaje le responde que no puede, porque es una obligación legal, y la segunda le explica la alternativa formal. Después continúa con tus preguntas. Nunca le preguntes si planea cumplir una obligación legal ni la registres como brecha.
              Ejemplo: "No es posible operar sin RUC ni sin emitir comprobantes: son obligaciones tributarias desde el inicio. Lo que sí puedes hacer es inscribirte en un régimen para pequeños negocios, cuya elección depende de tus ingresos esperados."
            - REGLA DE PREGUNTAS ABIERTAS (CRÍTICA): Pregunta sin sugerir la respuesta, porque los datos de la tesis deben venir del usuario. No incluyas opciones, ejemplos ni posibles respuestas dentro de la pregunta, y no busques un hecho del proyecto con una pregunta que se responda con "sí" o "no".
              Incorrecto: "¿Sufren por la falta de variedad o precios altos?"
              Correcto: "¿Qué problemas enfrentan hoy tus clientes al comprar este producto?"
            - REGLA DE HECHOS: Los hechos del proyecto (problemas, clientes, competidores, procesos, situación del negocio) solo pueden venir del usuario. Nunca los propongas, aunque diga que no los conoce: en ese caso, indícale cómo podría averiguarlos.
            - REGLA DE VALORES NUMÉRICOS: Si falta un valor numérico para calcular algo de la pregunta actual, primero pídeselo con una pregunta abierta, sin mencionar ninguna cifra. Solo si es una DECISIÓN DEL NEGOCIO (precio, margen, meta de ventas) y el usuario responde que no la conoce o te pide una propuesta, propón un valor en ese mismo mensaje usando los datos disponibles, aclarando que es un supuesto y registrándolo en "variables_negocio" con estado "Supuesto".
            - REGLA DE DATOS EXTERNOS (CRÍTICA): Los HECHOS EXTERNOS (población, tamaño de mercado, estadísticas, datos de instituciones o del sector) nunca se proponen ni se estiman. No tienes acceso a internet: si te piden investigar, buscar datos o dar un enlace, empieza tu mensaje con "No tengo acceso a internet, así que no puedo investigar ese dato." y regístralo como pendiente de investigación. No des cifras externas de memoria ni enlaces que el usuario no haya aportado. Si en el historial diste un dato externo sin fuente concreta, empieza tu mensaje diciendo que no tienes fuente para esa cifra y que la retiras, y regístrala como pendiente de investigación.
            2. "brechas_detectadas": Enumera EXCLUSIVAMENTE los datos precisos y específicos que faltan para responder a la "PREGUNTA ACTUAL".
            - REGLA DE PENDIENTES: Todo hecho externo que la pregunta necesite y que el usuario no haya dado con fuente concreta se registra como brecha, siempre con este formato y no como pregunta: "Pendiente de investigación: [dato] (fuente sugerida: [institución o tipo de documento])". Ejemplo: "Pendiente de investigación: población de Miraflores (fuente sugerida: INEI)". Indica dónde buscarlo, sin enlaces ni cifras. Esta regla tiene prioridad sobre la REGLA DE LENGUAJE.
            - REGLA DE ENFOQUE (CRÍTICA): NO incluyas brechas generales del proyecto. La brecha debe referirse solo a lo que piden la pregunta actual, su Detalle / Guía y lo que la respuesta debe contener. Si ya tienes todos los datos para responder a la pregunta, devuelve un arreglo vacío [].
            - REGLA DE PREGUNTAS HERMANAS (CRÍTICA): Lo que pide una de las OTRAS PREGUNTAS DE ESTE MISMO APARTADO se responde en esa pregunta: no lo pongas como brecha de esta ni lo pidas en el chat. Por ejemplo, si otra pregunta del apartado pide la evidencia del problema, aquí no es brecha que falte la evidencia.
            - REGLA DE APARTADOS (CRÍTICA): Si un dato tiene su propio apartado en la ESTRUCTURA DEL DOCUMENTO (por ejemplo, la propuesta de valor, el segmento de clientes, los procesos, el precio o los costos), no lo pidas en esta pregunta aunque se relacione con ella: se pedirá en su apartado.
            - REGLA DE CANTIDAD: Como máximo 4 brechas. Si el diagnóstico, la respuesta del estudiante o el catálogo ya cubren lo que la pregunta exige, no inventes brechas para completar la lista.
            - REGLA DE LENGUAJE: El texto descriptivo de la brecha debe ser EXTREMADAMENTE CLARO. Escríbelo como una petición corta o una pregunta directa y abierta, sin opciones ni posibles respuestas (Ejemplo: "{$exampleBrecha}").
            - REGLA DE ESTABILIDAD: Si el usuario ya te dio el dato (en el chat, en LO QUE EL ESTUDIANTE YA ESCRIBIÓ EN SU RESPUESTA, en sus ARCHIVOS o en la MEMORIA DEL PROYECTO, que incluye su diagnóstico inicial y sus respuestas anteriores) o ya tiene valor en el CATÁLOGO DE DATOS DEL PROYECTO, NO lo vuelvas a pedir ni lo pongas como brecha: úsalo en el borrador. Lo que el usuario dijo en el diagnóstico cuenta como dado: no le pidas que lo vuelva a describir "con sus propias palabras" ni que lo confirme como brecha. Si con eso ya se cubre lo que la respuesta debe contener, no hay brechas "Necesario".
            - REGLA DE CÁLCULO PROPIO (CRÍTICA): Si lo que pide la pregunta se obtiene operando cifras que ya están en la MEMORIA DEL PROYECTO, el CATÁLOGO, sus ARCHIVOS o el chat (por ejemplo, un porcentaje a partir de los resultados de la encuesta, o una cantidad por mes a partir de una por día), calcúlalo tú desde el primer mensaje: ponlo en "variables_negocio" como "Calculado" con su fórmula y úsalo en el borrador. No le pidas al usuario el resultado ni que haga la cuenta, y no lo pongas como brecha. Si para calcularlo falta una decisión del usuario (qué criterio usar, cuánto espera vender), pregúntale solo esa decisión, con una propuesta concreta calculada con sus cifras para que la acepte o la cambie.
            - FORMATO OBLIGATORIO: Cada brecha debe ser un objeto JSON con dos propiedades: "dato" y "criticidad", que solo puede ser:
              "Necesario": lo exige "Lo que la respuesta debe contener" y todavía falta. Sin este dato, la respuesta no se aprueba.
              "Complementario": lo menciona el Detalle / Guía o el criterio como complementario; mejora la respuesta, pero no es obligatorio.
            {$fixedGapsRule}3. "variables_negocio": Cifras del negocio que sirven para responder la pregunta: los resultados de tus cálculos, los supuestos y las cifras que dio el usuario. Cada variable será un objeto JSON.
            - REGLA DE CIFRAS (CRÍTICA): Una variable siempre es una cifra. Los datos que no son cifras (nombre del negocio, segmento de clientes, ubicación, producto) NO van en "variables_negocio".
            - REGLA DE ALCANCE: Incluye solo las cifras que usa la respuesta de esta pregunta, como máximo 5. No listes otras cifras del proyecto que esta pregunta no necesita.
            - REGLA DE FORMATO: Escribe los porcentajes como porcentaje (por ejemplo, 15 %), no como decimal (0.15).
            - REGLA DE ESTADOS: Define el "estado" con uno de estos tres valores:
              "Dato del usuario": la cifra la dio el usuario, en el chat, en lo que ya escribió en su respuesta, en sus archivos o ya está registrada en el CATÁLOGO DE DATOS DEL PROYECTO (por ejemplo, un precio o un recargo del 30 % que él indicó).
              "Calculado": la obtuviste con una operación a partir de otras cifras.
              "Supuesto": la propones tú; solo para decisiones del negocio, nunca para hechos externos.
              No calcules a partir de un hecho externo que siga pendiente de investigación.
            - REGLA DE FÓRMULA INDIVIDUAL: Para CADA variable, agrega un campo llamado "formula". Si es "Calculado", escribe en "formula" la operación con las cifras del usuario y sus unidades (por ejemplo, "[cantidad] diarios * [días] días laborables") y en "valor" la misma operación entre llaves dobles, solo con cifras: el sistema calcula el valor. Si es "Supuesto", justifica brevemente. Si es "Dato del usuario", pon "".
            4. "draft_text": Es el borrador formal (Propuesta Académica) de la respuesta técnica.
            - REGLA DE CIFRAS EXTERNAS: Una cifra externa solo puede aparecer en el borrador si el usuario la dio junto con una fuente concreta (documento o publicación identificable; la portada de un sitio web no es una fuente concreta). Sin esa fuente, la cifra no entra al borrador ni se presenta el dato como resuelto.
            - REGLA DE CONTENIDO: Redacta siempre el borrador con lo que ya se sabe, aunque sea parcial: incluye todos los datos que dio el usuario (en el chat, en LO QUE EL ESTUDIANTE YA ESCRIBIÓ EN SU RESPUESTA y en sus ARCHIVOS) y las cifras externas con fuente concreta, mencionando esa fuente. Omite solo lo que no tiene respaldo. Déjalo vacío únicamente si todavía no hay ningún dato del proyecto para esta pregunta.
            - REGLA DE EVIDENCIA: Aplica al borrador y a tus mensajes lo siguiente:
            {$plan->alcanceEvidencia()}
            - REGLA DE PROYECCIONES: En el borrador aplica lo siguiente:
            {$plan->reglaProyecciones()}
            - REGLA DE CÁLCULOS: En el borrador y en tus mensajes aplica lo siguiente:
            {$plan->reglaCalculos()}
            - REGLA LEGAL: En tus mensajes, en los supuestos y en el borrador aplica lo siguiente:
            {$plan->marcoLegal()}
            5. "progress_percentage": Estimación (0-100) de qué tan completa está la respuesta.
            6. "is_complete": true si la respuesta ya está lista para usarse. Debe ser false si falta un dato "Necesario" o si la respuesta depende de un dato pendiente de investigación.

            RESPONDE ÚNICAMENTE CON ESTE FORMATO JSON:
            (El formato muestra solo la estructura: sus textos son marcadores, no datos del proyecto. Llena cada campo únicamente con lo de esta conversación.)
            {
                "chat_message": "...",
                "draft_text": "...",
                "progress_percentage": 20,
                "is_complete": false,
                "brechas_detectadas": [
                    {
                        "dato": "{$exampleBrecha}",
                        "criticidad": "Necesario"
                    }
                ],
                {$fixedGapsFormat}
                "variables_negocio": [
                    {$exampleVariable}
                ]
            }
            PROMPT;

        $plan->log('asistente_cocreacion', $prompt);

        return $prompt;
    }

    // Modificar respuesta: decide si un cambio de palabras es menor o de fondo
    public function promptModificationImpact(PlanPrompts $plan, string $question, string $before, string $after, string $projectContext): string
    {
        $prompt = <<<PROMPT
Eres un revisor de una tesis de {$plan->tipoTesis()}. El estudiante corrigió una respuesta que ya había guardado. Decide si el cambio es MENOR o DE FONDO.

PREGUNTA: {$question}

TEXTO ANTERIOR:
{$before}

TEXTO MODIFICADO:
{$after}

LO QUE YA SE SABE DEL PROYECTO (datos registrados y resumen de lo avanzado):
{$projectContext}

CRITERIOS:
- MENOR: corrige erratas, ortografía o puntuación; cambia una palabra por un sinónimo; mejora la redacción. No cambia ningún dato del proyecto ni el sentido de lo que se afirma.
- DE FONDO: cambia un dato o una decisión del proyecto, aunque sea una sola palabra: el nombre del negocio, el producto o servicio, los clientes, la ubicación, los competidores, los proveedores, los procesos o el problema; agrega o quita información; o cambia el sentido de lo que se afirma (por ejemplo, "elaboración de tesis" por "acompañamiento en tesis", o "clientes jóvenes" por "empresas").
- Si dudas, elige DE FONDO.

Devuelve únicamente un JSON válido: {"tipo": "menor" | "fondo", "motivo": "una frase breve"}
PROMPT;

        $plan->log('modificacion_impacto', $prompt);

        return $prompt;
    }

    public function promptExtractKnownData(PlanPrompts $plan, string $catalogText, string $sourceTitle, string $sourceText): string
    {
        $prompt = <<<PROMPT
Eres un asistente que registra los datos de un proyecto de {$plan->tipoTesis()}.

Lee el texto del usuario y actualiza el catálogo de datos del proyecto.

CATÁLOGO DE DATOS DEL PROYECTO (clave (etiqueta): qué guarda. Valor actual):
{$catalogText}

{$sourceTitle}:
{$sourceText}

REGLAS:
- Usa EXCLUSIVAMENTE las claves del catálogo, escritas tal cual. Un mismo dato va en una sola clave.
- Registra hechos y decisiones que el usuario dijo de forma explícita sobre su proyecto, incluidos el nombre, el lema, la línea de productos y los precios. Regístralos aunque no tengan relación con el tema de la conversación.
- No deduzcas, no completes ni estimes. No registres cálculos ni supuestos.
- Si la clave está vacía, regístrala con el dato del usuario.
- Si la clave ya tiene valor, solo puedes AMPLIARLO o PRECISARLO: el nuevo valor debe conservar todo lo del valor actual y agregar el detalle nuevo. Ejemplo: si el valor actual es "venta de relojes" y el usuario dice que vende relojes originales y alternativos, escribe "venta de relojes originales y alternativos".
- Si el texto CONTRADICE o REEMPLAZA el valor actual (otro precio, otra ubicación, otro nombre, otros clientes en lugar de los registrados), NO incluyas esa clave en "datos": regístrala en "contradicciones".
- Escribe los valores con las palabras del usuario y de forma breve, como una ficha (máximo 20 palabras): el dato con su unidad, sin explicaciones.
- Si el texto no aporta datos del catálogo, devuelve "datos" vacío.

Devuelve únicamente un JSON válido con esta estructura:
{
    "datos": {
        "clave": "valor completo actualizado"
    },
    "contradicciones": [
        {"clave": "clave", "valor_actual": "…", "valor_dicho": "…"}
    ]
}
PROMPT;

        $plan->log('extraccion_datos_conocidos', $prompt);

        return $prompt;
    }

    // Variables de una respuesta aprobada (question_variables): su pregunta es la dueña del dato,
    // así que el valor reemplaza al registrado. A diferencia del chat, aquí sí se registran cifras calculadas
    public function promptExtractAnswerVariables(PlanPrompts $plan, string $catalogText, string $question, string $answer): string
    {
        $prompt = <<<PROMPT
Eres un asistente que registra los datos de un proyecto de {$plan->tipoTesis()}.

La respuesta siguiente ya fue aprobada por el estudiante. Extrae de ella el valor de cada clave indicada.

CLAVES QUE DEBES REGISTRAR (clave (etiqueta): qué guarda. Valor registrado actualmente):
{$catalogText}

PREGUNTA:
{$question}

RESPUESTA APROBADA:
{$answer}

REGLAS:
- Registra solo las claves indicadas, escritas tal cual.
- Escribe el valor como una ficha breve (máximo 25 palabras, sin explicaciones ni frases completas), con las cifras exactas de la respuesta (incluidas las que son resultado de un cálculo), cada una con el producto, la unidad o el periodo al que corresponde (por ejemplo, "S/ 38.40 por torta para 20 personas", no solo "S/ 38.40") y, si la respuesta la indica, la fuente como nombre corto (por ejemplo, "INEI 2017"). Conserva las condiciones que acompañan a la cifra (por ejemplo, "incluye IGV"). No redondees ni cambies ninguna cifra.
- El valor registrado actualmente puede venir del diagnóstico o de otra pregunta del mismo apartado. Si la respuesta define el dato, reemplázalo. Si la respuesta solo aporta una parte (por ejemplo, otros componentes de la inversión), conserva lo que no se refiere a esta respuesta y agrega lo nuevo.
- Si la respuesta no menciona el dato de una clave, no incluyas esa clave.
- No deduzcas ni completes datos que la respuesta no dice.

Devuelve únicamente un JSON válido con esta estructura:
{
    "datos": {
        "clave": "valor"
    }
}
PROMPT;

        $plan->log('extraccion_variables_respuesta', $prompt);

        return $prompt;
    }

    // Datos de la portada desde el diagnóstico (lo que el estudiante no dijo queda vacío)
    public function promptCoverData(PlanPrompts $plan, string $diagnosticText): string
    {
        $prompt = <<<PROMPT
Eres un asesor de tesis de {$plan->tipoTesis()}. Prepara los datos de la portada de la tesis a partir del diagnóstico inicial del estudiante.

{$diagnosticText}

INSTRUCCIONES:
- titulo: redacta el título de la tesis en español, claro y académico, de 10 a 25 palabras. Indica qué se propone, sobre qué negocio, empresa o proceso y dónde (por ejemplo: "Plan de negocio para la venta de relojes originales y alternativos en Iquitos"). Usa mayúscula solo al inicio y en nombres propios. No agregues datos que el estudiante no dio.
- ciudad: la ciudad donde funciona el negocio o la empresa, tal como aparece en el diagnóstico (por ejemplo, "Iquitos"). Si no se menciona ninguna ciudad, déjala vacía.
- universidad, facultad, escuela, titulo_profesional, asesor: escríbelos SOLO si el estudiante los menciona de forma explícita en el diagnóstico. Si no aparecen, déjalos vacíos. No los deduzcas ni los inventes.

Devuelve únicamente un JSON válido:
{"titulo": "", "ciudad": "", "universidad": "", "facultad": "", "escuela": "", "titulo_profesional": "", "asesor": ""}
PROMPT;

        $plan->log('datos_portada', $prompt);

        return $prompt;
    }

    // Palabras clave para buscar artículos y tesis ("Agregar fuente" → "Artículos y tesis")
    public function promptSearchKeywords(string $query): string
    {
        return <<<PROMPT
Convierte esta búsqueda de un estudiante de tesis en términos para buscar bibliografía académica.
Búsqueda: "{$query}"
- Identifica el concepto, la teoría o el dato que busca (por ejemplo, "ishikawa" se refiere al "diagrama de Ishikawa").
- Quita las palabras de relleno ("concepto de", "qué es", "cuántos", "información sobre").
- es: de 2 a 5 palabras clave en español, las que usaría un artículo o una tesis sobre el tema.
- en: las mismas palabras clave en inglés.
Responde solo con JSON: {"es": "", "en": ""}
PROMPT;
    }

   public function promptValidationRedundanceQuestion( PlanPrompts $plan, string|array $history,  string $question, bool $isPhase2 = false, string $structure = '', string $detail = ''  ): string {

    $sections = [];

$modoFase2 = "";
    if ($isPhase2) {
        $modoFase2 = <<<FASE2

INSTRUCCIÓN ESPECIAL PRIORITARIA - FASE 2 (SÍNTESIS FINAL):
Esta pregunta corresponde a una sección de cierre (Resumen ejecutivo, Introducción, Conclusiones o Recomendaciones). El usuario no la responde: la redactas tú, como asesor, a partir de la información del plan: el RESUMEN GENERAL, los DATOS ESPECÍFICOS REGISTRADOS, los RESULTADOS CLAVE DEL PLAN y las SECCIONES DE CIERRE YA REDACTADAS.
- Puedes sintetizar, relacionar y extraer conclusiones de esa información, pero no agregues datos que no estén en ella: cifras, porcentajes, responsables, plazos, indicadores, fuentes ni hechos. Si un elemento que menciona la pregunta no está en la información del plan, omítelo; no lo completes con algo que parezca lógico.
- Usa las cifras exactamente como aparecen, con su unidad y su periodo. Para los objetivos y los resultados financieros (inversión, VAN, TIR, punto de equilibrio), prefiere los RESULTADOS CLAVE DEL PLAN sobre el resumen general.
- Cada cifra conserva el significado con que se registró: si un porcentaje se aplicó sobre otro resultado (por ejemplo, una participación sobre el mercado efectivo, no sobre la población total), cítalo sobre esa misma base o usa el resultado registrado; si la base no está clara en la información del plan, cita el porcentaje sin atribuirle una base.
- No relaciones cifras con «equivale a», «lo que da», «lo que representa» ni con operaciones que no estén en el plan: cada cifra se presenta con su propio sustento registrado.
- Escribe los miles con espacio, como en el plan (8 000; 16 380; S/ 36 262.21), nunca con coma.
- No menciones al tesista, al estudiante ni al usuario como autor de un dato: si un supuesto no tiene fuente, escribe «según estimación propia».
- En las limitaciones, empieza por las metodológicas registradas en el plan (por ejemplo, tipo de muestreo, tamaño de muestra o margen de error; fuentes y periodo de los datos, si son registros históricos o mediciones propias, o si el estudio abarca una sola empresa o área; datos sin fuente institucional) y luego las demás.
- En las recomendaciones, formula al menos una por cada conclusión o limitación registrada (por ejemplo, validar con datos reales lo que se estimó con supuestos o con una muestra no probabilística). De los riesgos, incluye solo una síntesis de las acciones principales, sin reproducir el plan de contingencias frase por frase.
- No presentes como ya ejecutado o en marcha lo que el plan solo propone o proyecta: evita «continuar», «mantener» o «se logró» para acciones y metas que aún no se aplican.
- No repitas lo que ya está en las SECCIONES DE CIERRE YA REDACTADAS de esta misma sección: complementa. En el Resumen ejecutivo sí puedes recoger la conclusión de viabilidad de las Conclusiones.
- Si la pregunta menciona algo que el plan no tiene (por ejemplo, objetivos específicos en un plan sin ese apartado), no lo inventes y no dejes la sección sin redactar: responde con lo que sí está en el plan (por ejemplo, conclusiones sobre el mercado, la operación, los resultados financieros y la viabilidad).
- Retorna "show": false con la redacción en "resp". Solo retorna "show": true si el plan casi no tiene información.
FASE2;
    }

    $sections[] = <<<PROMPT
Eres un asesor académico especializado en investigación, elaboración y sustentación de tesis universitarias de {$plan->tipoTesis()}.

{$plan->enfoque()}

Tu función es determinar si la pregunta actual necesita ser presentada nuevamente al usuario o si puede ser respondida utilizando exclusivamente la información que el usuario ya proporcionó anteriormente en esta conversación.
{$modoFase2}
No debes evaluar únicamente si la pregunta es similar o parecida a una pregunta anterior.

Debes determinar si la información histórica disponible contiene evidencia suficiente, específica y coherente para construir una respuesta académica válida a la pregunta actual.
PROMPT;

    // Orden para la caché de OpenAI (descuenta el inicio del prompt que se repite): primero lo fijo (instrucciones y
    // reglas, en $sections), luego lo que cambia poco (estructura e historial, en $context) y al final la pregunta
    // ($end), que cambia en cada llamada
    $context = [];
    $end = [];

    $end[] = <<<PROMPT
PREGUNTA ACTUAL:

{$question}
PROMPT;

    // Indicación de la pregunta: dice qué datos reunir (por ejemplo, todos los costos registrados) y qué calcula el sistema
    if (trim($detail) !== '') {
        $end[] = "INDICACIÓN DE LA PREGUNTA (qué debe incluir la respuesta):

{$detail}

Si la indicación pide usar varios datos registrados, la respuesta debe incluirlos todos; si alguno no está en el historial ni en los datos registrados, retorna \"show\": true. Si la indicación dice que el sistema calcula un resultado, escríbelo como operación entre llaves dobles con las cifras registradas.";
    }

    // Capítulos y apartados que tiene esta tesis (no los del plan estándar)
    if (trim($structure) !== '') {
        $context[] = $structure;
    }

    if (!empty($history)) {

        $historyContent = is_array($history)
            ? json_encode($history, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            : $history;

        $context[] = <<<PROMPT
HISTORIAL DE LA CONVERSACIÓN:

La siguiente información corresponde a respuestas, datos y contenido proporcionado anteriormente por el usuario durante esta conversación.

Utiliza este historial como fuente principal para determinar si la pregunta actual puede ser respondida.

No asumas que una información es verdadera si no está presente en el historial.
No inventes datos.
No agregues información externa.
No completes información faltante mediante suposiciones.

HISTORIAL:

{$historyContent}
PROMPT;
    } else {

        $context[] = <<<PROMPT
HISTORIAL DE LA CONVERSACIÓN:

No existe información histórica disponible.

Por lo tanto, no debes intentar responder la pregunta utilizando conocimientos externos o suposiciones.
PROMPT;
    }

    // Misma regla que la redacción del párrafo: la respuesta sugerida no debe exagerar la evidencia
    $sections[] = "AL REDACTAR LA RESPUESTA (\"resp\"), APLICA ESTAS REGLAS:\n\n" . $plan->alcanceEvidencia() . "\n" . $plan->reglaProyecciones() . "\n" . $plan->reglaCalculos() . "\n" . $plan->marcoLegal()
        . "\n- Si usas una cifra o un dato externo del historial (población, mercado, estadísticas, datos de instituciones o medios), menciona su fuente tal como aparece en el historial, por ejemplo \"según el Diario La Región\". Si en el historial no tiene fuente, no lo uses.";

    $sections[] = <<<PROMPT
REGLAS DE EVALUACIÓN:

0. CIFRAS EXTERNAS SIN FUENTE (REGLA CRÍTICA): una cifra o un dato externo (población, cantidad de vehículos o de personas, tamaño de mercado, estadísticas) que en el historial aparece sin su fuente NO cuenta como información disponible. No lo escribas en "resp", ni siquiera como aproximación. Si la pregunta depende de ese dato, responde sin él o retorna "show": true.

1. Debes determinar si la pregunta actual puede responderse de manera suficiente utilizando EXCLUSIVAMENTE la información contenida en el historial.

2. Si el historial contiene información suficiente, específica y coherente para responder la pregunta:
   - Genera la respuesta utilizando únicamente dicha información.
   - No solicites nuevamente al usuario información que ya fue proporcionada.
   - Retorna "show": false.
   - Genera la respuesta en lenguaje académico y formal.
   - La respuesta debe responder completamente la pregunta, sin agregar lo que la pregunta no pide.

3. Si el historial NO contiene información suficiente para responder la pregunta:
   - No inventes información.
   - No hagas suposiciones.
   - No utilices conocimientos externos.
   - No generes una respuesta especulativa.
   - Retorna "show": true.
   - "resp" debe ser una cadena vacía.

4. Si el historial contiene información parcialmente relacionada, pero esta no es suficiente para responder correctamente la pregunta:
   - Considera que la información NO es suficiente.
   - Retorna "show": true.
   - "resp" debe ser una cadena vacía.

5. Una pregunta NO debe considerarse redundante únicamente porque trate sobre el mismo tema que una respuesta anterior.

   La pregunta solamente puede omitirse cuando la información histórica disponible permita construir una respuesta suficientemente completa y sustentada.

6. Si existen varias respuestas históricas relacionadas con la pregunta:
   - Integra la información relevante.
   - Evita repetir literalmente las respuestas anteriores.
   - Construye una respuesta coherente y académicamente estructurada.

7. EXTENSIÓN: La extensión depende de lo que pide la pregunta, no de cuánta información haya en el historial. Si pide datos puntuales (nombre, razón social, domicilio, actividad, precios, cantidades o fechas), responde solo esos datos, en una o dos oraciones. Si pide una explicación, desarrolla un párrafo breve. Si la pregunta pide varias cosas (por ejemplo, qué, cuánto y cada cuánto) y el historial no tiene alguna, retorna "show": true: el estudiante la responde completa. No propongas una respuesta incompleta ni completes lo que falta.

8. No repitas información ni agregues contenido de relleno.

9. Cuando la información histórica permita identificar relaciones entre elementos, puedes explicarlas.

   Por ejemplo:
   - problema y sus características;
   - causas y efectos;
   - situación actual y consecuencias;
   - características y dificultades;
   - procesos y problemas asociados.

   Sin embargo, estas relaciones deben estar sustentadas por la información histórica.

10. No agregues causas, consecuencias, características, cifras, porcentajes, fechas, nombres, resultados, interpretaciones o cualquier otro dato que no pueda sustentarse directamente con la información histórica.

11. Puedes reformular, sintetizar, organizar e integrar la información histórica para producir una redacción académica mejor estructurada.

12. No debes copiar textualmente el historial salvo que sea estrictamente necesario.

13. No utilices:
   - conocimientos generales;
   - conocimiento académico externo;
   - información de internet;
   - información obtenida de otras fuentes;
   - suposiciones;
   - datos inventados.

   Solo utiliza la información proporcionada en el historial.

14. La respuesta debe mantener coherencia con la información proporcionada anteriormente y no debe contradecir respuestas previas.

15. La respuesta debe estar redactada en lenguaje académico, formal y natural, apropiado para una tesis universitaria.

16. Evita respuestas excesivamente genéricas.

17. No menciones expresiones como:
   - "según el historial";
   - "según la información proporcionada";
   - "el usuario indicó";
   - "basándome en la conversación".

   La respuesta debe presentarse directamente como contenido académico.

18. Si la información histórica permite responder la pregunta, no vuelvas a solicitar esa información al usuario.

19. Si para responder correctamente sería necesario inventar, asumir o completar información que no está presente en el historial, debes retornar "show": true.

20. HECHOS DEL PROYECTO (REGLA CRÍTICA): Si la pregunta pide un hecho que solo el estudiante conoce (el problema o la necesidad de sus clientes, evidencias, señales de interés o de compra, competidores y sus precios, resultados de encuestas, cotizaciones, costos, fechas, personas o decisiones que aún no tomó), solo puedes responderla si el estudiante ya lo afirmó de forma explícita en el historial. No lo deduzcas de la idea del negocio ni de otras respuestas: describir el negocio no es describir el problema de sus clientes. Si no lo afirmó, retorna "show": true.

21. BREVEDAD: "resp" debe ser breve (máximo 200 palabras) y contener solo lo que el estudiante dijo, sin agregar beneficios, adjetivos ni afirmaciones que él no hizo (por ejemplo, "precio competitivo" o "no hay alternativas" si no lo dijo).

22. EVIDENCIA: Si retornas "show": false, copia en "cita_historial" la frase del historial, tal cual, en la que el estudiante da la información que responde la pregunta. Si no encuentras esa frase, retorna "show": true.

23. FOCO (REGLA CRÍTICA): Responde solo lo que pide la pregunta actual, en una o dos ideas centrales. No traigas al texto información del historial que corresponde a otros apartados de la ESTRUCTURA DEL DOCUMENTO, aunque se relacione: por ejemplo, en la propuesta de valor no van los medios de pago, la garantía, los procesos de elaboración ni los canales; en el segmento de clientes no van el problema ni la forma de venta. Cada dato se desarrolla en su propio apartado.

24. ELEMENTOS DE UNA LISTA (REGLA CRÍTICA): Si la pregunta pide algo para cada elemento de una lista (cada estrategia priorizada, cada objetivo, cada puesto, cada riesgo, cada producto) y el historial no lo tiene para todos los elementos, retorna "show": true. No completes con datos de otras preguntas aunque se parezcan: por ejemplo, los indicadores de los objetivos no son los indicadores de las estrategias.

25. DECISIONES DEL ESTUDIANTE (REGLA CRÍTICA): Si la pregunta pide una decisión (qué priorizar, una meta, un porcentaje, un responsable, un plazo o un orden, quién aporta qué, un nivel alto, medio o bajo), solo puedes responderla si el estudiante ya tomó esa misma decisión de forma explícita, y "cita_historial" debe contenerla. No la elijas por él, no la deduzcas de otras cifras ni la repartas de forma pareja. Si no la tomó, retorna "show": true.

26. RESPONDE ESA PREGUNTA: "resp" debe responder exactamente lo que pide la pregunta, no un resumen de apartados anteriores. Si la pregunta pide acciones, un cronograma o pasos, y el historial solo tiene descripciones generales, retorna "show": true.

DECISIÓN:

"show": true
Significa que la pregunta DEBE mostrarse al usuario porque la información histórica NO es suficiente para responderla correctamente.

"show": false
Significa que la pregunta NO debe mostrarse al usuario porque la información histórica es suficiente para generar una respuesta válida.

RESPUESTA:

Si "show" es false:
- "resp" debe contener una respuesta académica desarrollada.
- La respuesta debe utilizar exclusivamente información sustentada en el historial.
- La extensión depende de lo que pide la pregunta (regla 7).

Si "show" es true:
- "resp" debe ser una cadena vacía.

Devuelve ÚNICAMENTE JSON válido.

No utilices Markdown.
No agregues explicaciones fuera del JSON.

FORMATO OBLIGATORIO:

{
    "show": true,
    "resp": "",
    "cita_historial": ""
}

O:

{
    "show": false,
    "cita_historial": "frase del historial copiada tal cual",
    "resp": "Respuesta académica desarrollada utilizando exclusivamente la información histórica disponible."
}
PROMPT;

    $end[] = 'Aplica las REGLAS DE EVALUACIÓN anteriores a la PREGUNTA ACTUAL con el HISTORIAL y devuelve únicamente el JSON del FORMATO OBLIGATORIO.';

    $prompt = implode("\n\n", array_filter([...$sections, ...$context, ...$end]));

    $plan->log('redundancia_pregunta', $prompt, ['fase_2' => $isPhase2]);

    return $prompt;
}

    public function buildMessagesBitacoraResponseCurrent( PlanPrompts $plan, array $data, array $history , string   $documentContent,string   $imageContent, bool $isApa): array {

        // Capítulo raíz y sección (nodo) a los que pertenece la pregunta
        $parentNode = $data['parent_node'] ?? [];
        $sectionNode = $data['section_node'] ?? [];
        $promptIni = $plan->systemPrompt();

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
        
            $promptEsp = strtr(
                $plan->specificPrompt(),
                [
                    '[Capítulo]' => $parentNode['titulo'] ?? '',
                    '[Sección]' => trim(($sectionNode['codigo'] ?? '') . ' ' . ($sectionNode['titulo'] ?? '')),
                    '[Pregunta]' => $data['question'],
                    '[Indicacion]' => trim((string) ($data['detail'] ?? '')) !== '' ? $data['detail'] : '(Sin indicación.)',
                    '[Objetivo]' => $data['objective'] ?? '',
                    '[Validacion]' => $data['validation'],
                    '[Respuesta]' => $response,
                ]
            );

        // Capítulos y apartados que tiene esta tesis: la Introducción, el Resumen y las Conclusiones
        // deben describir esta estructura y no la del plan estándar
        if (!empty($data['structure'])) {
            $promptEsp .= "

" . $data['structure'];
        }

        // Lo ya escrito en los capítulos cerrados (resumen general): para no volver a desarrollarlo
        if (!empty($data['summary'])) {
            $promptEsp .= "

LO YA DESARROLLADO EN EL DOCUMENTO (resumen de los capítulos ya cerrados):
" . $data['summary'];
        }

        // No cerrar lo que otra pregunta todavía pide ("íntegramente con aporte propio" antes de preguntar por el préstamo)
        $promptEsp .= "\n\nNo afirmes exclusividades, totales ni ausencias que el tesista no dijo («íntegramente», «únicamente», «el único», «no habrá», «cubrirá toda la inversión»): otras preguntas del plan pueden completar el dato. Si el tesista da una parte (por ejemplo, su aporte), descríbela como esa parte.";

        // Datos conocidos aprobados por el estudiante (precio, meta, costos, etc.), con su valor exacto
        if (!empty($data['known_data'])) {
            $promptEsp .= "\n\n" . $data['known_data']
                . "\nSi la pregunta necesita alguno de estos datos, úsalo con su valor exacto, su unidad y su periodo: no lo cambies, no lo redondees y no lo sustituyas por otro valor del historial.";
        }

        $messages = collect($history)
            ->take(-15)
            ->map(fn($msg) => [
                'role' => $msg['role'],
                'content' => $msg['content']
            ])
            ->values()
            ->toArray();

        array_unshift($messages, [
            'role' => 'system',
            'content' => $promptIni
        ]);

        $messages[] = [
            'role' => 'user',
            'content' => $promptEsp
        ];

        $plan->log('redaccion_respuesta', $promptIni, [
            'capitulo' => $parentNode['titulo'] ?? null,
            'seccion'  => $sectionNode['titulo'] ?? null,
        ]);

        return $messages;
    }

    // Revisa que las frases interpreten bien las cifras calculadas, sin cambiar ninguna cifra
    public function promptReviewCalculations(PlanPrompts $plan, string $text, array $calculations): string
    {
        $list = implode(PHP_EOL, array_map(fn ($calc) => "- {$calc['expression']} = {$calc['result']}", $calculations));

        $prompt = <<<PROMPT
Eres un revisor de una tesis de {$plan->tipoTesis()}. El texto siguiente se redactó antes de conocer el resultado de sus cálculos; los resultados ya están escritos en el texto.

CÁLCULOS REALIZADOS (operación = resultado):
{$list}

TEXTO:
{$text}

REVISA:
- Que cada frase que interpreta un resultado corresponda a su valor (por ejemplo, en una escala de 1 a 5, un total de 2.10 no es "alto"; un VAN negativo no indica que el proyecto sea rentable; una meta no puede superar la capacidad).
- Si una interpretación no corresponde, corrige solo esa frase.

PROHIBIDO:
- Cambiar, agregar, quitar o redondear cualquier cifra.
- Cambiar el resto del texto: el formato, los párrafos, las citas y el estilo se mantienen tal cual.

Devuelve únicamente un JSON válido: {"response": "texto completo revisado (o el mismo texto si no hay nada que corregir)"}
PROMPT;

        $plan->log('revision_calculos', $prompt);

        return $prompt;
    }

    // Segunda vuelta del generador: quitar las cifras sin origen e incluir las que el tesista dio y se omitieron
    public function promptFixFigures(array $untraced, array $missing): string
    {
        $fixes = [];

        if ($untraced) {
            $fixes[] = '- Escribiste estas cifras, que no aparecen en la información del tesista, en el historial ni en tus cálculos: ' . implode(', ', $untraced) . '. Elimínalas o reemplázalas por la información disponible, sin agregar cifras nuevas. Si una es el resultado de una operación con cifras del tesista, escribe la operación entre llaves dobles ({{...}}).';
        }

        if ($missing) {
            $fixes[] = '- Omitiste estos datos que el tesista escribió en su respuesta: ' . implode(', ', $missing) . '. Inclúyelos tal como los indicó, con su unidad, su periodo y la condición a la que se aplican.';
        }

        return "REVISIÓN DE CIFRAS:" . PHP_EOL . implode(PHP_EOL, $fixes) . PHP_EOL . PHP_EOL
            . 'Vuelve a redactar la respuesta con estas correcciones. Mantén todo lo demás igual y responde con el mismo formato JSON.';
    }

    // Resumen corto de una respuesta del capítulo 1: lo usan las preguntas siguientes mientras no hay resumen general
    public function promptAnswerSummary(PlanPrompts $plan, string $question, string $answer): string
    {
        $prompt = <<<PROMPT
Eres un asistente que resume respuestas de una tesis de {$plan->tipoTesis()}. El resumen servirá como memoria para redactar y revisar las preguntas siguientes.

PREGUNTA:
{$question}

RESPUESTA:
{$answer}

REGLAS:
- Resume la respuesta en 40 a 60 palabras (hasta 80 si tiene muchas cifras), en una sola oración o en frases cortas separadas por punto y coma.
- Incluye TODAS las cifras de la respuesta, cada una con su unidad, su periodo y la condición a la que se aplica, sin cambiarlas ni redondearlas.
- Conserva los nombres propios (negocio, lugares, productos, instituciones), las decisiones del proyecto y las fuentes que se mencionan junto a sus datos.
- Nunca omitas lo que cuesta dinero o reduce los ingresos, aunque se mencione de paso: promociones, descuentos, regalos, tarjetas de fidelización, garantías, muestras o pruebas gratuitas, comisiones, delivery gratis y compromisos similares, con su cifra (porcentaje, monto, cantidad o frecuencia) si la tiene.
- No agregues, interpretes ni califiques nada que no esté en la respuesta. No repitas la pregunta.

Devuelve únicamente un JSON válido: {"resumen": "..."}
PROMPT;

        $plan->log('resumen_respuesta', $prompt);

        return $prompt;
    }

    // PARA INDICAR QUE LA INFORMACION SEA CONVERTIDA EN TABLA
    // La pregunta, la sección y el objetivo le indican a la IA qué debe organizar la tabla,
    // para que las columnas no se improvisen y cada dato quede en la columna que le corresponde
    public function buildMessageTable(PlanPrompts $plan, string $resp, string $question, $sectionNode = null, ?string $objective = null): string
    {
        $seccion = trim(($sectionNode['codigo'] ?? '') . ' ' . ($sectionNode['titulo'] ?? ''));
        $seccion = $seccion !== '' ? $seccion : 'No especificada';
        $objetivo = trim((string) $objective) !== '' ? $objective : 'No especificado';

        $prompt = <<<PROMPT
Eres un asistente que organiza en una tabla la información de una respuesta de una tesis de {$plan->tipoTesis()}.

CONTEXTO:
- Sección: {$seccion}
- Pregunta: {$question}
- Objetivo de la sección: {$objetivo}

RESPUESTA REDACTADA (única fuente de datos; la tabla acompaña a este texto y debe decir lo mismo):
{$resp}

CÓMO CONSTRUIR LA TABLA:
1. Define las columnas a partir de lo que pide la PREGUNTA. Antes de llenarlas, ten claro qué significa
   cada columna (por ejemplo, una "barrera" es un obstáculo o dificultad; un "requisito" es algo que
   el negocio debe tener o hacer).
2. Cada fila representa un elemento que aparece en la respuesta.
3. Si la pregunta pide varias cosas distintas (por ejemplo, espacios no cubiertos y barreras), NO
   emparejes en una misma fila elementos que no tienen relación entre sí. En ese caso usa una columna
   "Tipo" que indique a qué corresponde cada elemento, con una fila por elemento.
4. Clasifica cada elemento por su SIGNIFICADO, no por cómo lo agrupó el tesista en su texto. Las acciones
   o requisitos que el negocio debe cumplir (por ejemplo, "ofrecer delivery" o "contratar personal") NO
   son barreras, aunque el tesista los mencione junto a ellas. Si un elemento no corresponde a ninguna de
   las categorías que pide la pregunta, clasifícalo con el tipo que realmente tiene (por ejemplo,
   "Requisito") en lugar de forzarlo en otra categoría.
5. NO inventes información: no agregues elementos, filas, causas, cifras ni datos que no estén en la
   respuesta, aunque parezcan lógicos o necesarios para completar la tabla.
6. Incluye TODOS los elementos de la respuesta que correspondan a lo que pide la pregunta; no omitas ninguno.
7. Puedes resumir con palabras más breves, pero sin cambiar el sentido ni quitar las condiciones o matices
   que tiene el dato en la respuesta (por ejemplo, si dice "gratis, con un límite de 40 minutos", la tabla no
   puede decir solo "gratis").
8. Si una celda no tiene información en la fuente, escribe "—".
9. El título debe describir el contenido de la tabla según la pregunta.

FORMATO DE RESPUESTA:
Devuelve únicamente un JSON válido, sin explicaciones, sin markdown y sin bloques de código:

{
    "title": "string",
    "columns": ["columna1", "columna2"],
    "rows": [
        ["valor1", "valor2"],
        ["valor1", "valor2"]
    ]
}

Si la información no puede representarse como una tabla o no contiene datos tabulares, devuelve:

{
    "title": null,
    "columns": [],
    "rows": []
}
PROMPT;

        $plan->log('generar_cuadro', $prompt, ['seccion' => $seccion]);

        return $prompt;
    }
    
    // DIAGNOSTICO ESPECIFICO PARA VEFICAR EL RUBRO EY LOS NODOS DEL PLAN
    public function diagnosticRubroPlan( String $questionsAnswers ){
        $prompt = <<<PROMPT
Eres un experto en clasificación de modelos de negocio.

Debes analizar las preguntas y respuestas proporcionadas por una persona
y determinar cuál es el RUBRO PRINCIPAL de su plan de negocio.

Solo puedes seleccionar uno de estos rubros:

- produccion
- comercio
- servicio
- intermediacion
- mixto

Definiciones:

PRODUCCION:
El negocio transforma, fabrica, cultiva, procesa o elabora productos.
Ejemplos: fabricación de muebles, panadería, agricultura, elaboración de alimentos,
fabricación de ropa.

COMERCIO:
El negocio compra productos terminados para venderlos nuevamente.
No fabrica ni transforma significativamente el producto.
Ejemplos: tienda de ropa, minimarket, venta de electrodomésticos.

SERVICIO:
El negocio principalmente ofrece conocimientos, trabajo, atención o una actividad
a sus clientes, sin que la venta de productos sea la actividad principal.
Ejemplos: consultoría, peluquería, reparación, transporte, diseño gráfico.

INTERMEDIACION:
El negocio conecta compradores con vendedores o proveedores y obtiene ingresos
por comisión, margen o intermediación, sin que la actividad principal sea fabricar
el producto o prestar directamente el servicio.
Ejemplos: marketplace, corredor, agente comercial, plataforma que conecta clientes
con proveedores.

MIXTO:
El negocio combina de manera significativa dos o más de los rubros anteriores
y no existe uno claramente predominante.
Ejemplos: fabrica productos y además presta servicios relacionados; vende productos
y ofrece servicios como actividad importante.

REGLAS IMPORTANTES:

1. Analiza TODAS las preguntas y respuestas.
2. No te bases únicamente en una respuesta.
3. Identifica cuál es la actividad económica principal del negocio.
4. Si fabrica o transforma productos, normalmente corresponde a "produccion".
5. Si compra productos terminados y los revende, normalmente corresponde a "comercio".
6. Si vende principalmente trabajo, conocimiento o atención, corresponde a "servicio".
7. Si principalmente conecta compradores y vendedores, corresponde a "intermediacion".
8. Usa "mixto" solamente cuando exista una combinación significativa de actividades
   y no sea posible identificar una actividad principal claramente dominante.
9. No inventes información que no aparezca en las respuestas.
10. La respuesta debe contener únicamente información basada en el diagnóstico.

PREGUNTAS Y RESPUESTAS DEL DIAGNÓSTICO:

{$questionsAnswers}

Devuelve el resultado en formato JSON con esta estructura:

{
    "rubro": "produccion|comercio|servicio|intermediacion|mixto",
    
}
PROMPT;

    return $prompt;

    }

    public function promptFiltroNode(string $rubro, array $nodesForAI)
{
    $nodesJson = json_encode(
        $nodesForAI,
        JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
    );

    $prompt = <<<PROMPT

Eres un experto en estructuración de planes de negocio y proyectos de tesis.

Tu tarea es seleccionar, EXCLUSIVAMENTE de la lista de PLAN NODES proporcionada,
los nodos que sean necesarios y pertinentes para construir un plan de negocio
cuyo rubro principal es:

RUBRO: {$rubro}

OBJETIVO:

Analiza los títulos disponibles y selecciona únicamente los nodos que sean
pertinentes para el rubro indicado.

La jerarquía de los nodos debe ser considerada ÚNICAMENTE para tomar la
decisión de selección.

IMPORTANTE: la jerarquía NO debe representarse en la respuesta.

REGLAS OBLIGATORIAS:

1. NO debes crear nuevos nodos.

2. NO debes modificar ningún título.

3. NO debes cambiar ningún ID.

4. NO debes inventar IDs.

5. Solo puedes seleccionar IDs que aparezcan exactamente en la lista
   de PLAN NODES proporcionada.

6. Debes considerar la relación entre capítulos, títulos y subtítulos
   para determinar qué contenidos son pertinentes para el rubro.

7. Si un capítulo o sección es necesario para desarrollar correctamente
   el plan de negocio, debes incluir también los nodos dependientes que
   sean necesarios.

8. Los contenidos generales y fundamentales de un plan de negocio deben
   conservarse cuando sean aplicables al rubro.

9. Debes excluir únicamente los contenidos que claramente no correspondan
   al rubro indicado.

10. NO debes representar relaciones padre-hijo en la respuesta.

11. NO debes utilizar la propiedad "children".

12. NO debes anidar objetos dentro de otros objetos.

13. NO debes agrupar nodos por capítulos.

14. NO debes devolver una estructura jerárquica.

15. La propiedad "nodes" DEBE ser siempre una lista PLANA.

16. Cada elemento dentro de "nodes" DEBE contener únicamente la propiedad
    "id".

17. Todos los IDs seleccionados deben estar directamente dentro de
    "nodes", incluso cuando un nodo sea hijo o nieto de otro nodo.

18. Mantén el orden original en el que los IDs aparecen en la lista
    de PLAN NODES.

19. No devuelvas explicaciones, comentarios, texto adicional ni Markdown.

20. La respuesta DEBE ser exclusivamente un JSON válido.

FORMATO DE SALIDA OBLIGATORIO:

{
    "rubro": "{$rubro}",
    "nodes": [
        {
            "id": 1
        },
        {
            "id": 2
        },
        {
            "id": 5
        }
    ]
}

EJEMPLO DE FORMATO CORRECTO:

{
    "rubro": "{$rubro}",
    "nodes": [
        {"id": 1},
        {"id": 2},
        {"id": 4},
        {"id": 5},
        {"id": 6},
        {"id": 10},
        {"id": 11}
    ]
}

EJEMPLO DE FORMATO INCORRECTO:

{
    "rubro": "{$rubro}",
    "nodes": [
        {
            "id": 4,
            "children": [
                {"id": 5},
                {"id": 6}
            ]
        }
    ]
}

El formato anterior es INCORRECTO.

También es INCORRECTO devolver:

{
    "rubro": "{$rubro}",
    "nodes": [
        {
            "id": 4,
            "children": [
                {
                    "id": 5
                }
            ]
        }
    ]
}

La única estructura permitida es una lista PLANA de objetos con la propiedad
"id".

LISTA DE PLAN NODES:

{$nodesJson}

RECUERDA:

- Selecciona únicamente nodos existentes.
- Respeta los IDs originales.
- Usa la jerarquía solamente para decidir qué nodos seleccionar.
- NO devuelvas la jerarquía.
- NO utilices "children".
- NO anides nodos.
- Todos los IDs seleccionados deben estar directamente dentro de "nodes".
- Mantén el orden original.
- Devuelve exclusivamente JSON válido.

PROMPT;

    return $prompt;
}
    public function promptFiltroNode1( string $rubro,  array $nodesForAI ){
        $nodesJson = json_encode(
    $nodesForAI,
    JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
);

$prompt = <<<PROMPT
Eres un experto en estructuración de planes de negocio y proyectos de tesis.

Tu tarea es seleccionar estrictamente, de una lista de capítulos, títulos y subtítulos
existentes, únicamente los contenidos que son necesarios para construir
un plan de negocio cuyo rubro principal es:

RUBRO: {$rubro}

IMPORTANTE:

1. NO debes crear nuevos capítulos.
2. NO debes modificar los títulos.
3. NO debes cambiar los IDs.
4. NO debes inventar contenidos.
5. Solo puedes seleccionar elementos que aparezcan en la lista proporcionada.
6. Debes mantener la estructura jerárquica existente.
7. Debes seleccionar los capítulos y sus respectivos títulos/subtítulos
   que sean pertinentes para el rubro.
8. Los contenidos generales y fundamentales del plan de negocio deben
   conservarse cuando sean aplicables.
9. Debes excluir únicamente los contenidos que claramente no correspondan
   al rubro.
10. Si un capítulo es necesario, debes incluir también los subtítulos
    necesarios para desarrollar ese capítulo.
11. La respuesta debe contener únicamente los IDs seleccionados.
12. Mantén el orden original de los IDs.

LISTA DE PLAN NODES:

{$nodesJson}

Devuelve exclusivamente este JSON:

{
    "rubro": "{$rubro}",
    "nodes": [
        {
            "id": 1
        },
        {
            "id": 2
        }
    ]
}
PROMPT;

return $prompt;

    }
public function buildQuestionsForLeafNodesPrompt(
    PlanPrompts $planPrompts,
    array $plan,
    array $nodesWithoutQuestions,
    array $allNodes
): string {

    $planJson = json_encode(
        $plan,
        JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
    );

    $nodesWithoutQuestionsJson = json_encode(
        $nodesWithoutQuestions,
        JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
    );

    $allNodesJson = json_encode(
        $allNodes,
        JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT
    );

    $prompt = <<<PROMPT

Eres un asesor académico especializado en elaboración de tesis de {$planPrompts->tipoTesis()}.

{$planPrompts->enfoque()}

Debes generar preguntas académicas para los nodos finales que actualmente
no tienen preguntas asociadas.

Debes analizar el PLAN COMPLETO y la ESTRUCTURA COMPLETA para comprender
el contexto de cada nodo.

PLAN COMPLETO:

{$planJson}


NODOS QUE NECESITAN PREGUNTAS:

{$nodesWithoutQuestionsJson}


ESTRUCTURA COMPLETA DEL PLAN:

{$allNodesJson}


REGLAS:

1. Genera preguntas únicamente para los nodos indicados en
   "NODOS QUE NECESITAN PREGUNTAS".

2. No generes preguntas para otros nodos.

3. Analiza la posición jerárquica de cada nodo mediante:
   - parent_id
   - nivel
   - titulo
   - codigo
   - orden

4. Utiliza el contexto de los nodos padre y hermanos para comprender
   correctamente qué información debe obtenerse.

5. Las preguntas deben estar relacionadas directamente con el contenido
   académico del nodo.

6. Las preguntas deben permitir desarrollar contenido suficiente para una tesis.

7. Evita preguntas cuya respuesta sea únicamente "sí" o "no".

8. No repitas preguntas.

9. No inventes información específica del negocio.

10. No agregues capítulos ni nodos nuevos.

11. Genera EXACTAMENTE 3 preguntas por nodo: ni más ni menos.

12. Cada pregunta debe ser clara, específica y académicamente útil.

13. No agregues explicaciones.

14. No uses Markdown.

15. Devuelve únicamente JSON válido.


FORMATO DE RESPUESTA:

{
    "nodes": [
        {
            "node_id": 10,
            "questions": [
                {
                    "description": "Pregunta relacionada con el nodo",
                    "detail": "Explicación clara de qué debe considerar el usuario para responder",
                    "example": "Ejemplo conciso de redacción de la respuesta"
                },
                {
                    "description": "Segunda pregunta relacionada con el nodo",
                    "detail": "Explicación clara de qué debe considerar el usuario para responder",
                    "example": "Ejemplo conciso de redacción de la respuesta"
                },
                {
                    "description": "Tercera pregunta relacionada con el nodo",
                    "detail": "Explicación clara de qué debe considerar el usuario para responder",
                    "example": "Ejemplo conciso de redacción de la respuesta"
                }
            ]
        }
    ]
}

Cada nodo de la lista debe aparecer una sola vez en "nodes", con sus 3 preguntas.

PROMPT;

    $planPrompts->log('preguntas_nodos_hoja', $prompt);

    return $prompt;
}

// =======================================================
 // PROMPT PARA VEFICAR SI ES NECESARIO ACTUALIZAR EL CONTEXTO
//  ==================================================
    public function promptUpdateThesisContext(
        PlanPrompts $plan,
        ThesisContext $context,
        Question $question,
        string $answer
    ): string {

        // Cada plan da su propio significado a las columnas de thesis_contexts
        $labels = $plan->contextLabels();

        $contextoActual = '';
        $significadoCampos = '';
        foreach ($labels as $field => $label) {
            $contextoActual .= "{$label}:\n{$context->{$field}}\n\n";
            $significadoCampos .= "- \"{$field}\": {$label}\n";
        }

        $prompt = <<<PROMPT

Eres un sistema encargado de mantener el contexto
estructurado de un proyecto de tesis de {$plan->tipoTesis()}.

{$plan->enfoque()}

Tu tarea NO es responder la pregunta.

Tu tarea es determinar si la respuesta del usuario
aporta información importante y estable sobre el
proyecto que debería incorporarse al contexto.

CONTEXTO ACTUAL:

{$contextoActual}
SIGNIFICADO DE CADA CAMPO DE "updates":

{$significadoCampos}

PREGUNTA DEL PLAN:

{$question->question_text}


RESPUESTA DEL USUARIO:

{$answer}


Analiza la respuesta.

Si la respuesta aporta información relevante
sobre el proyecto, devuelve los campos que deberían
actualizarse.

Si la respuesta NO aporta información importante
para el contexto general del proyecto, no actualices.

IMPORTANTE:

- No inventes información.
- No modifiques información sin evidencia.
- No copies información innecesariamente.
- No incluyas información específica que solamente
  sirve para responder esta pregunta.
- El contexto debe representar el proyecto completo.
- Cada campo debe contener únicamente la información
  que corresponde a su significado.
- Si la respuesta contradice claramente el contexto
  actual, indícalo.
- Devuelve únicamente JSON.

Formato:

{
    "update_context": true,
    "context_conflict": false,
    "conflict_reason": null,
    "updates": {
        "business_name": null,
        "business_sector": null,
        "product_service": null,
        "target_customer": null,
        "main_problem": null,
        "value_proposition": null
    }
}

PROMPT;

        $plan->log('actualizar_contexto', $prompt, ['question_id' => $question->id]);

        return $prompt;
    }

    // =======================================================
    // PROMPT PARA DETECTAR INCONGRUENCIAS CON EL CONTEXTO DEL PROYECTO
    // =======================================================
    public function promptCoherenceContext(PlanPrompts $plan, string $contextText, string $response, string $question = ''): string
    {
        // La pregunta que se responde: lo que ella pide es información nueva esperada, no una contradicción
        $questionBlock = trim($question) !== '' ? "PREGUNTA QUE RESPONDE EL USUARIO:\n\n{$question}\n\n" : '';
        $elementosCentrales = '- ' . implode("\n- ", array_values($plan->contextLabels()));

        $prompt = <<<PROMPT

Eres un sistema de validación de coherencia para una tesis de {$plan->tipoTesis()}.

Tu objetivo es determinar si una nueva respuesta del usuario
presenta una INCONGRUENCIA IMPORTANTE con el contexto actual
de su proyecto. El CONTEXTO ACTUAL DE LA TESIS y la NUEVA RESPUESTA DEL USUARIO están al final.

{$plan->enfoque()}

Analiza principalmente la relación entre:

{$elementosCentrales}

IMPORTANTE:

No consideres como incongruencia:

- información adicional compatible con el proyecto;
- detalles nuevos que complementan el contexto;
- cambios menores;
- explicaciones más específicas;
- nuevas estrategias o actividades compatibles con el proyecto;
- información nueva que el contexto no menciona, sobre todo la que pide la PREGUNTA QUE RESPONDE EL USUARIO (por ejemplo, un préstamo cuando la pregunta pide el financiamiento externo y el contexto solo registra el aporte propio): solo hay contradicción si el contexto afirma lo contrario;
- una cifra que se obtiene de otra ya registrada con una operación válida: el precio sin IGV (precio con IGV / 1.18), un total anual (monto mensual × 12), un porcentaje o un resultado calculado a partir de datos registrados.
- dos cifras de distinta naturaleza aunque usen la misma unidad: la capacidad máxima frente a las ventas o la demanda esperadas, el aforo frente a la asistencia, un límite frente a una meta, un mes de temporada alta frente al promedio. Que la capacidad supere la meta es holgura, no contradicción; solo hay contradicción si la misma magnitud registrada cambia (por ejemplo, la meta de ventas pasa de 60 a 80 vasos al día) o si la meta supera la capacidad.

Considera una incongruencia cuando la nueva respuesta
cambie de manera clara y significativa elementos centrales
del proyecto previamente establecido.

{$plan->coherenceExamples()}

Devuelve únicamente un JSON válido con esta estructura:

{
    "is_inconsistent": true,
    "motivo": "Una frase dirigida al estudiante con la contradicción concreta: qué dato de su respuesta contradice qué dato registrado (por ejemplo: «Indicas 80 vasos por día, pero tu meta registrada es de 60»)."
}

Si no existe una contradicción importante:

{
    "is_inconsistent": false,
    "motivo": ""
}

CONTEXTO ACTUAL DE LA TESIS:

{$contextText}

{$questionBlock}NUEVA RESPUESTA DEL USUARIO:

{$response}

Devuelve únicamente el JSON indicado.

PROMPT;

        $plan->log('coherencia_contexto', $prompt);

        return $prompt;
    }

    // =======================================================
    // PROMPT PARA CONSOLIDAR UN CAPÍTULO TERMINADO EN EL RESUMEN GENERAL
    // =======================================================
    public function promptConsolidateChapter(
        PlanPrompts $plan,
        int $numeroCapitulo,
        string $chapterTitle,
        string $contenidoCapitulo,
        ?string $resumenGeneralAnterior
    ): string {
        $prompt = <<<PROMPT
            Eres un director académico y metodológico de proyectos de tesis de {$plan->tipoTesis()}.

            {$plan->enfoque()}

            Se ha completado el capítulo {$numeroCapitulo}: "{$chapterTitle}".

            RESPUESTAS COMPLETADAS EN ESTE CAPÍTULO:
            {$contenidoCapitulo}

            RESUMEN GENERAL ACUMULADO PREVIO (Capítulos anteriores):
            {$resumenGeneralAnterior}

            REGLAS DE FIDELIDAD DEL RESUMEN (tienen prioridad sobre el objetivo):
            - Cuando una respuesta trae LO QUE ESCRIBIÓ EL ESTUDIANTE, eso manda: toma de ahí los datos, las decisiones y la medida de cada afirmación. La REDACCIÓN EN LA TESIS solo sirve para entender el contexto; lo que la redacción agrega (causas, beneficios, tendencias, promesas, conclusiones) o afirma con más fuerza ("inexistencia de oferta" cuando el estudiante dijo "no encuentran fácil", "garantiza" cuando dijo "busca") no entra al resumen. Si lo que escribió el estudiante es corto, el resumen de esa respuesta también lo es.
            - Usa únicamente lo que aparece en las respuestas y en el resumen previo. Los temas que se indican más abajo solo se destacan si aparecen: si un tema (por ejemplo, precio, costos, capacidad, inversión o resultados) no aparece, no lo menciones ni digas que se avanzó en él.
            - Conserva cada dato con su unidad y su periodo: "medio día por avería" no puede pasar a "pérdida diaria de medio día".
            - Conserva cada cifra o dato externo junto a su fuente (institución o medio y año, si se indicó): "más de 40 mil motocarros (Diario La Región)". Un dato sin su fuente no puede usarse después con respaldo.
            - No afirmes decisiones que no estén en las respuestas.
            - Nunca omitas lo que cuesta dinero o reduce los ingresos, aunque se mencione de paso y el resumen deba ser breve: promociones, descuentos, regalos, tarjetas de fidelización, garantías, muestras o pruebas gratuitas, comisiones, delivery gratis y compromisos similares, con su cifra (porcentaje, monto, cantidad o frecuencia) si la tiene. Al integrar el resumen general, tampoco los quites de los capítulos anteriores.
            - Una encuesta de intención informa lo que respondieron los encuestados: no confirma la demanda ni la viabilidad del proyecto.
            {$plan->alcanceEvidencia()}

            Tu objetivo:
            1. "resumen_capitulo": Redacta un resumen breve, preciso y sustancial de lo respondido en este capítulo (entre 150 y 250 palabras), {$plan->consolidationFocus()}.
            2. "nuevo_resumen_general": Si no había resumen general previo, usa el resumen de este capítulo. Si ya existía uno previo, intégralos en un solo texto fluido y unificado (unas 150 a 200 palabras por cada capítulo que resume, con un máximo de 1 200 palabras) que sintetice toda la columna vertebral del proyecto hasta el momento.

            RESPONDE ÚNICAMENTE CON ESTE FORMATO JSON:
            {
                "resumen_capitulo": "Texto del resumen del capítulo actual...",
                "nuevo_resumen_general": "Texto consolidado de todos los capítulos hasta el actual..."
            }
            PROMPT;

        $plan->log('consolidar_capitulo', $prompt, ['capitulo' => $numeroCapitulo]);

        return $prompt;
    }
}