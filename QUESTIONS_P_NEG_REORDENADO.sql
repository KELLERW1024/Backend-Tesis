
SET NAMES utf8mb4;

-- PREGUNTAS DIAGNOSTICO PLAN NEGOCIO
INSERT INTO 
questions (
    plan_node_id , 
    question_text, 
    question_detail, 
    question_example,  
    validation_detail 
) VALUES (1,
    'Cuente brevemente su idea de negocio: ¿qué ofrecerá?',
    'Explique con sus propias palabras qué producto o servicio ofrecerá. Si ya tiene un nombre provisional para el negocio, inclúyalo. No necesita usar términos técnicos.',
    '“Quiero abrir una pastelería llamada Dulce Hogar que prepare tortas personalizadas por pedido.”',
    'La respuesta debe indicar qué producto o servicio ofrecerá el negocio. El nombre es opcional. No invente datos de mercado.'
),
(1,
    '¿Su negocio es una idea, está en preparación, realiza pruebas o ya funciona?',
    'Indique la etapa que mejor describe su situación. Si ya hizo ventas, pruebas o tiene clientes, menciónelo.',
    '“Ya hago tortas por encargo para familiares y conocidos, pero todavía no tengo un local ni opero de manera formal.”',
    'La respuesta debe indicar la etapa del negocio. Distinga lo que ya ocurre de lo que está planeado; una prueba limitada no es una operación consolidada.'
),
(1,
    '¿Qué hará principalmente: producir, revender, distribuir, prestar servicios o conectar partes?',
    'Elija una o varias actividades y explique cuál genera el ingreso principal. Indique si tendrá que comprar y almacenar insumos o productos (inventario).',
    '“Produciré las tortas y las venderé directamente a los clientes; compraré y almacenaré insumos de repostería.”',
    'La respuesta debe indicar la actividad principal del negocio.'
),
(1,
    '¿A quiénes venderá: personas, empresas, instituciones públicas o una combinación?',
    'Indique el tipo de cliente principal. Si quien compra, quien paga y quien usa el producto o servicio no son la misma persona (por ejemplo, una empresa que contrata un servicio para sus trabajadores), indíquelo.',
    '“Venderé principalmente a familias y, en menor medida, a pequeñas empresas que piden bocaditos para sus reuniones.”',
    'La respuesta debe indicar el tipo de cliente principal. La distinción entre quien compra, paga y usa es complementaria.'
),
(1,
    '¿Cómo venderá, cobrará y entregará?',
    'Mencione cómo lo contactarán los clientes, cómo confirmarán la compra, cómo pagarán y cómo recibirán el producto o servicio.',
    '“Los clientes harán sus pedidos por WhatsApp, confirmarán con un adelanto por Yape y recogerán la torta en el local o la recibirán por delivery.”',
    'La respuesta debe indicar al menos cómo venderá el negocio. Considere solo canales que pueda operar con sus recursos iniciales.'
),
(1,
    '¿Dónde funcionará y qué alcance tendrá al inicio?',
    'Indique la ciudad o zona donde funcionará, si tendrá un local físico o venderá solo en línea, y qué zonas atenderá al inicio.',
    '“Funcionará en un local pequeño de mi distrito y al inicio atenderá solo a los clientes del distrito.”',
    'La respuesta debe indicar dónde funcionará el negocio. No suponga una ciudad que el estudiante no mencionó.'
),
(1,
    '¿Cuántas personas trabajarán en el negocio al inicio, incluido usted?',
    'Indique cuántas personas trabajarán al inicio y qué harán, aunque sea de forma aproximada. Si trabajará solo, indíquelo.',
    '“Al inicio seremos dos: yo, que haré las tortas y atenderé los pedidos, y una ayudante para el despacho.”',
    'La respuesta debe indicar el número de personas que trabajarán al inicio.'
),
(1,
    '¿Su universidad o su asesor le pidió incluir algún capítulo o apartado específico?',
    'Si le pidieron incluir algún capítulo, apartado o análisis en particular (por ejemplo, responsabilidad social o un plan de implementación), menciónelo. Si no le pidieron nada especial, indíquelo.',
    '“Mi asesor me pidió incluir un apartado de responsabilidad social.”',
    'La respuesta es válida aunque indique que no hay requisitos especiales.'
),

-- ==========================================================================
-- FASE 2 (la redacta la IA al final, con la información de todo el plan)
-- ==========================================================================

-- Resumen ejecutivo (nodo 2)
(2,
    '¿Qué propone el negocio, a qué mercado se dirige y qué lo diferencia?',
    'Presente en un párrafo la idea de negocio, el problema que atiende, el mercado objetivo y la propuesta de valor, a partir de los capítulos I y III.',
    '“Dulce Hogar es una pastelería de tortas personalizadas por pedido que atiende a familias del distrito que celebran en casa. Se diferencia por el diseño a elección del cliente y la entrega en 48 horas.”',
    'La respuesta debe presentar la oferta, el mercado y la diferencia con información del plan. No debe agregar datos que no estén en el plan.'
),
(2,
    '¿Qué resultados principales obtuvo el plan en mercado, operaciones y finanzas?',
    'Presente las cifras clave del plan: demanda objetivo y meta de ventas, capacidad, inversión y financiamiento, punto de equilibrio, VAN, TIR y periodo de recuperación, tal como aparecen en los capítulos correspondientes.',
    '“La demanda objetivo es de 355 familias y la meta del primer año, de 1 060 tortas. La inversión total se financia con aporte propio y un préstamo, y el proyecto obtiene un VAN positivo con una TIR superior a la tasa de descuento.”',
    'Las cifras deben ser exactamente las registradas en el plan, con su unidad. No debe incluir cifras que no estén en el plan.'
),
(2,
    '¿Qué conclusión de viabilidad y qué riesgos principales debe conocer el lector?',
    'Presente la conclusión de viabilidad del plan y los riesgos más importantes con su forma de mitigarlos, a partir de la Evaluación de viabilidad, el Análisis de riesgos y las Conclusiones.',
    '“El negocio es viable: el VAN es positivo y la TIR supera la tasa de descuento; el principal riesgo es el alza del precio de los insumos, que se mitigará con compras al por mayor.”',
    'La conclusión debe coincidir con la Evaluación de viabilidad y las Conclusiones del plan. No debe afirmar la viabilidad sin esos resultados.'
),

-- Introducción (nodo 3)
(3,
    '¿Qué problema u oportunidad motivó el plan de negocio y por qué es relevante?',
    'Presente el contexto del plan: el problema o la necesidad que atiende y la oportunidad que se identificó, y por qué es relevante desarrollarlo, a partir del capítulo I.',
    '“Las familias del distrito tienen dificultades para conseguir tortas personalizadas a tiempo, y no existen pastelerías que trabajen por pedido en la zona.”',
    'La respuesta debe presentar el problema u oportunidad con información del plan. No debe agregar datos externos que no estén en el plan.'
),
(3,
    '¿Cuál es el objetivo del plan y cómo se desarrolló?',
    'Presente el objetivo general del plan y la forma en que se elaboró: la investigación de mercado realizada (método y alcance) y los análisis que se desarrollaron.',
    '“El plan tiene como objetivo determinar la viabilidad de implementar una pastelería de pedidos personalizados en el distrito. Para ello, se aplicó una encuesta a familias de la zona y se desarrollaron los análisis estratégico, de mercado, operativo, organizacional y financiero.”',
    'El objetivo debe coincidir con el Objetivo general registrado, y el método, con el de la investigación de mercado.'
),
(3,
    '¿Cómo está organizado el documento?',
    'Describa brevemente el contenido de cada capítulo del documento, según la estructura real de esta tesis.',
    '“El capítulo I presenta la idea y el modelo de negocio; el capítulo II, el plan estratégico; el capítulo III, el análisis del entorno y del mercado; y los capítulos IV a VII, los planes de marketing, operaciones, organización y finanzas.”',
    'La descripción debe corresponder a los capítulos que tiene esta tesis, no a una estructura estándar.'
),

-- ==========================================================================
-- CAPÍTULO I. IDEA Y MODELO DE NEGOCIO
-- ==========================================================================

-- 1.1 Formulación de la idea de negocio (nodo 5)
(5,
    '¿En qué consiste su idea de negocio?',
    'Describa qué ofrecerá, a quién, dónde funcionará y, en términos generales, cómo operará. Si ya tiene un nombre provisional para el negocio, inclúyalo.',
    '“La idea es una pastelería llamada Dulce Hogar que preparará tortas personalizadas por pedido para familias de mi distrito. Los pedidos se recibirán por WhatsApp y se entregarán en el local o por delivery.”',
    'La respuesta debe explicar qué ofrecerá el negocio y a quién. El nombre provisional, la ubicación y la forma de operar son complementarios y no son obligatorios.'
),

-- 1.2 Problema o necesidad identificada (nodo 6)
(6,
    '¿Qué problema o necesidad de sus clientes atenderá el negocio?',
    'Explique la dificultad o necesidad concreta que tienen sus clientes, cómo la resuelven hoy y qué consecuencias les genera no resolverla bien.',
    '“Las familias que necesitan una torta personalizada deben encargarla con muchos días de anticipación o comprar una torta estándar que no se ajusta a la ocasión.”',
    'La respuesta debe describir un problema o necesidad concreta de los clientes, no una característica del negocio. La forma en que lo resuelven hoy y sus consecuencias son complementarias.'
),
(6,
    '¿Qué evidencia tiene de que ese problema existe?',
    'Indique de dónde sabe que el problema existe: conversaciones con posibles clientes, encuestas, pedidos o ventas previas, observación directa o datos de una fuente identificable. Mencione cuántas personas o casos y cuándo los obtuvo.',
    '“Conversé con doce madres de familia de la zona; nueve dijeron que les costó encontrar una torta personalizada para un cumpleaños reciente.”',
    'La respuesta debe indicar al menos una evidencia con su origen. Si la evidencia es pequeña o informal, se presenta como indicio y no como prueba. Un dato externo debe tener su fuente.'
),

-- 1.3 Análisis de la oportunidad (nodo 7)
(7,
    '¿Por qué es un buen momento para iniciar este negocio?',
    'Explique qué condiciones actuales favorecen el negocio: cambios en el mercado, en la zona, en los hábitos de consumo o en la tecnología. Si usa un dato externo, indique su fuente.',
    '“Cada vez más familias celebran en casa y encargan productos por redes sociales, y en la zona no hay pastelerías que trabajen por pedido personalizado.”',
    'La respuesta debe mencionar al menos una condición actual que favorezca el negocio. Los datos externos deben tener fuente; si no la tienen, se presentan como apreciación del tesista.'
),
(7,
    '¿Qué señales de interés o de compra ha observado en sus posibles clientes?',
    'Mencione consultas, pedidos, ventas de prueba, reservas o comentarios de posibles clientes que muestren que estarían dispuestos a comprar. Esta pregunta no repite la evidencia del problema: busca indicios de que comprarían.',
    '“En un mes de prueba recibí quince consultas por Instagram y concreté seis pedidos.”',
    'La respuesta debe indicar al menos una señal de interés o de compra con su origen. No exija cifras si el negocio todavía no hizo pruebas; en ese caso, la respuesta puede describir las consultas o comentarios recibidos.'
),

-- 1.4 Descripción del producto o servicio (nodo 8)
(8,
    '¿Qué recibirá exactamente el cliente?',
    'Describa los productos o servicios que ofrecerá, sus presentaciones o modalidades y sus principales características.',
    '“Tortas personalizadas en tres tamaños, con diseño a elección del cliente, y cajas de bocaditos para eventos.”',
    'La respuesta debe describir concretamente lo que recibirá el cliente. Las presentaciones y características son complementarias.'
),
(8,
    '¿Qué estándares de calidad, garantía o seguridad cumplirá su producto o servicio?',
    'Indique cómo asegurará la calidad de lo que ofrece y qué garantía o condiciones de seguridad tendrá el cliente. El detalle de licencias y registros se desarrolla en Aspectos legales.',
    '“Se usarán insumos frescos con fecha de vencimiento controlada, y si una torta llega dañada se repondrá sin costo.”',
    'La respuesta debe indicar al menos un estándar de calidad, garantía o seguridad. No exija normas ni registros específicos, que corresponden a Aspectos legales.'
),

-- 1.5.1 Segmentos de clientes (nodo 10)
(10,
    '¿Cuál será su cliente principal al inicio?',
    'Describa al grupo de clientes que atenderá primero: quién compra, quién usa o consume, dónde está y qué lo caracteriza. Si hay otros grupos que atenderá después, menciónelos brevemente. Formato: un resumen breve del bloque del modelo Canvas (entre 30 y 70 palabras), sin repetir lo que ya dicen los otros bloques.',
    '“Familias del distrito que celebran cumpleaños en casa; al inicio, también se atenderá a pequeñas empresas que piden bocaditos para reuniones.”',
    'La respuesta debe identificar un cliente principal concreto. Evite aceptar respuestas como “todo público”. Los grupos secundarios son complementarios.'
),

-- 1.5.2 Propuesta de valor (nodo 11)
(11,
    '¿Por qué un cliente elegiría su oferta en lugar de las alternativas?',
    'Explique qué beneficio obtiene el cliente y qué diferencia a su oferta de lo que existe hoy. Evite afirmaciones generales como “calidad y buen precio” sin explicar en qué consisten. Formato: un resumen breve del bloque del modelo Canvas (entre 30 y 70 palabras), sin repetir lo que ya dicen los otros bloques.',
    '“Porque puede diseñar su torta por WhatsApp, recibirla en 48 horas y elegir el tamaño exacto, algo que las pastelerías de la zona no ofrecen.”',
    'La respuesta debe indicar un beneficio o una diferencia concreta frente a las alternativas.'
),

-- 1.5.3 Canales (nodo 12)
(12,
    '¿Por qué canales llegará el negocio a sus clientes?',
    'Indique brevemente cómo conocerá el cliente el negocio, dónde o cómo comprará, qué medios de pago se aceptarán y cómo recibirá el producto o servicio. Señale cuál será el canal principal. El detalle de la promoción y la distribución se desarrolla en el Plan de Marketing. Formato: un resumen breve del bloque del modelo Canvas (entre 30 y 70 palabras), sin repetir lo que ya dicen los otros bloques.',
    '“Los clientes conocerán la pastelería por Instagram y por recomendación; harán sus pedidos por WhatsApp; pagarán en efectivo, con tarjeta o por Yape; y recogerán en el local o recibirán por delivery. El canal principal será WhatsApp.”',
    'La respuesta debe indicar al menos el canal de venta principal. No exija el detalle de promoción, distribución ni atención posventa, que corresponde a otros apartados.'
),

-- 1.5.4 Relaciones con clientes (nodo 13)
(13,
    '¿Cómo mantendrá la relación con sus clientes después de la primera compra?',
    'Explique cómo atenderá a sus clientes, qué hará para que vuelvan a comprar o lo recomienden y cómo atenderá sus reclamos. Formato: un resumen breve del bloque del modelo Canvas (entre 30 y 70 palabras), sin repetir lo que ya dicen los otros bloques.',
    '“Se enviará un recordatorio antes de cada fecha especial, se dará un descuento a quien recomiende a otro cliente y los reclamos se atenderán por WhatsApp el mismo día.”',
    'La respuesta debe describir al menos una forma concreta de atender o fidelizar a los clientes.'
),

-- 1.5.5 Fuentes de ingresos (nodo 14)
(14,
    '¿Cómo cobrará a sus clientes?',
    'Indique por qué conceptos cobrará, con qué modalidad (por unidad, por servicio, por suscripción u otra) y, si ya los tiene, los precios referenciales. El precio definitivo se desarrolla en el Plan de Marketing. Formato: un resumen breve del bloque del modelo Canvas (entre 30 y 70 palabras), sin repetir lo que ya dicen los otros bloques. Si ya definió el precio, menciónelo.',
    '“Se cobrará por torta según su tamaño y por caja de bocaditos; los pedidos para empresas se pagarán con un adelanto del 50 %.”',
    'La respuesta debe indicar qué se cobra y con qué modalidad. Los precios son complementarios en este apartado.'
),

-- 1.5.6 Recursos clave (nodo 15)
(15,
    '¿Qué recursos son indispensables para que funcione el negocio?',
    'Mencione las personas, conocimientos, local, equipos y dinero que necesita, e indique cuáles ya tiene y cuáles debe conseguir. No es necesario indicar montos. Formato: un resumen breve del bloque del modelo Canvas (entre 30 y 70 palabras), sin repetir lo que ya dicen los otros bloques.',
    '“Un horno industrial, una batidora, un local pequeño con cocina, una repostera con experiencia y capital para los insumos del primer mes. Ya cuento con el horno y la experiencia en repostería.”',
    'La respuesta debe mencionar los recursos principales. Indicar cuáles ya tiene es complementario. No exija montos.'
),

-- 1.5.7 Actividades clave (nodo 16)
(16,
    '¿Qué actividades principales debe realizar el negocio para entregar su oferta?',
    'Mencione las actividades indispensables, desde conseguir clientes hasta entregar el producto o servicio. El detalle de los procesos se desarrolla en el Plan de Operaciones. Formato: un resumen breve del bloque del modelo Canvas (entre 30 y 70 palabras), sin repetir lo que ya dicen los otros bloques.',
    '“Atender pedidos, comprar insumos, preparar y decorar las tortas, coordinar las entregas y publicar en redes sociales.”',
    'La respuesta debe mencionar las actividades principales del negocio. No exija tiempos ni responsables, que corresponden al Plan de Operaciones.'
),

-- 1.5.8 Socios clave (nodo 17)
(17,
    '¿Qué proveedores o aliados necesita el negocio?',
    'Mencione los proveedores, aliados o instituciones que necesita y qué aporta cada uno al negocio. Formato: un resumen breve del bloque del modelo Canvas (entre 30 y 70 palabras), sin repetir lo que ya dicen los otros bloques.',
    '“Un proveedor mayorista de harina y azúcar, una empresa de delivery para los pedidos lejanos y una tienda de decoración que recomienda la pastelería a sus clientes.”',
    'La respuesta debe mencionar al menos un proveedor o aliado y lo que aporta.'
),

-- 1.5.9 Estructura de costos (nodo 18)
(18,
    '¿Cuáles serán los principales costos del negocio?',
    'Mencione las principales categorías de costos y qué los genera. No es necesario indicar montos: estos se desarrollan en el Plan Financiero. Formato: un resumen breve del bloque del modelo Canvas (entre 30 y 70 palabras), sin repetir lo que ya dicen los otros bloques.',
    '“Los principales costos serán los insumos de repostería, el alquiler del local, el sueldo de la ayudante y el gas.”',
    'La respuesta debe mencionar las principales categorías de costos. No exija montos.'
),

-- ==========================================================================
-- CAPÍTULO II. PLAN ESTRATÉGICO Y ORGANIZACIONAL
-- ==========================================================================

-- 2.1 Descripción de la empresa (nodo 20)
(20,
    '¿Cómo describiría a la empresa?',
    'Presente la empresa: a qué se dedica, desde dónde opera, qué alcance tendrá al inicio y qué líneas de negocio prevé incorporar después.',
    '“Dulce Hogar es una pastelería de pedidos personalizados ubicada en mi distrito, que al inicio atenderá a familias de la zona y luego incorporará una línea de postres para cafeterías.”',
    'La respuesta debe describir la actividad de la empresa y su alcance inicial. Las líneas futuras son complementarias.'
),
(20,
    '¿Cuáles son los datos de identificación de la empresa?',
    'Indique el nombre comercial, la razón social (existente o propuesta), el domicilio y la actividad económica. Si alguno todavía no está definido, indíquelo.',
    '“Nombre comercial: Dulce Hogar. Razón social propuesta: Dulce Hogar E.I.R.L. Domicilio: local en la avenida principal del distrito. Actividad: elaboración y venta de productos de pastelería.”',
    'La respuesta debe indicar al menos el nombre comercial y la actividad. No invente datos formales (como RUC o código de actividad) que el tesista no haya dado.'
),

-- 2.2 Matriz MEFI (nodo 21)
(21,
    '¿Qué peso le asigna a cada fortaleza y debilidad clave?',
    'Seleccione las fortalezas y debilidades más importantes y asigne a cada una un peso entre 0 y 1 según su importancia para el éxito del negocio. Indique cuáles son fortalezas y cuáles debilidades. La suma de todos los pesos debe ser 1.',
    '“Fortalezas: experiencia en repostería, 0.20; horno propio, 0.15; red de clientes, 0.15. Debilidades: capital limitado, 0.25; un solo horno, 0.15; poca experiencia administrativa, 0.10.”',
    'La respuesta debe asignar un peso a cada factor y los pesos deben sumar 1. El sistema verificará la suma.'
),
(21,
    '¿Qué calificación de 1 a 4 le da a cada factor y por qué?',
    'Califique cada factor: 4 = fortaleza mayor, 3 = fortaleza menor, 2 = debilidad menor, 1 = debilidad mayor. Explique brevemente cada calificación. El total ponderado lo calcula el sistema.',
    '“Experiencia en repostería: 4, porque es la base del producto; capital limitado: 1, porque restringe las compras de insumos.”',
    'La respuesta debe calificar cada factor con un valor de 1 a 4. Las fortalezas deben tener 3 o 4 y las debilidades 1 o 2.'
),
(21,
    '¿Qué resultado obtiene el negocio en la matriz MEFI?',
    'El sistema calcula el peso ponderado de cada factor (peso × calificación), el subtotal de las fortalezas y de las debilidades y el total, y lo compara con el promedio de 2.50. Revise el resultado y su interpretación.',
    '“La matriz MEFI da un total ponderado de 2.65, por encima del promedio de 2.50: la experiencia en repostería compensa las limitaciones de capital.”',
    'La respuesta debe presentar el total ponderado calculado e interpretarlo frente al promedio de 2.50.'
),

-- 2.3.1 Visión (nodo 23)
(23,
    '¿Cuál es la visión de la empresa?',
    'Indique cómo quiere que sea reconocida la empresa en el futuro, en qué mercado y en qué plazo. Formato: un enunciado de una sola oración, con un horizonte de tiempo (por ejemplo, «al 2031»), sin explicarlo.',
    '“Ser reconocida en cinco años como la pastelería de pedidos personalizados preferida por las familias de la provincia.”',
    'La respuesta debe expresar una aspiración futura de la empresa. El plazo y el mercado son complementarios.'
),

-- 2.3.2 Misión (nodo 24)
(24,
    '¿Cuál es la misión de la empresa?',
    'Indique a quién sirve la empresa, qué le ofrece y cómo crea valor para sus clientes. Formato: un enunciado de una o dos oraciones que diga qué hace la empresa, para quién y cómo, sin explicarlo.',
    '“Elaborar tortas y postres personalizados para las familias del distrito, con insumos frescos y entregas puntuales, para que cada celebración sea única.”',
    'La respuesta debe expresar el propósito actual de la empresa: a quién sirve y qué le ofrece.'
),

-- 2.3.3 Valores (nodo 25)
(25,
    '¿Qué valores guiarán a la empresa?',
    'Mencione los valores principales y cómo se verá cada uno en el trabajo diario. Formato: una lista de valores, cada uno con una frase breve sobre cómo se aplica en el negocio.',
    '“Puntualidad: entregar cada pedido a la hora acordada. Higiene: limpiar y desinfectar la cocina al final de cada jornada.”',
    'La respuesta debe mencionar al menos un valor. Cómo se refleja en la conducta diaria es complementario.'
),

-- 2.3.4 Objetivo general (nodo 26)
(26,
    '¿Qué resultado general busca lograr el plan de negocio?',
    'Indique en una frase el propósito principal del plan; por ejemplo, determinar la viabilidad de implementar el negocio en un lugar y periodo definidos. Formato: el objetivo general en una sola oración que empiece con un verbo en infinitivo (por ejemplo, «Determinar la viabilidad…»), sin explicarlo.',
    '“Determinar la viabilidad comercial, técnica y económica de implementar una pastelería de pedidos personalizados en mi distrito.”',
    'La respuesta debe expresar un único objetivo general, coherente con la idea de negocio.'
),

-- 2.3.5 Objetivos específicos (nodo 27)
(27,
    '¿Qué objetivos específicos tendrá el plan?',
    'Indique los resultados concretos que el plan debe lograr, por ejemplo en mercado, operaciones, organización y finanzas. Cada objetivo debe empezar con un verbo en infinitivo. Formato: una lista de objetivos, cada uno en una oración que empiece con un verbo en infinitivo.',
    '“Estimar la demanda de tortas personalizadas en el distrito; diseñar el proceso de producción; determinar la inversión y la rentabilidad del negocio.”',
    'La respuesta debe plantear al menos dos objetivos específicos, cada uno con un verbo en infinitivo y coherentes con el objetivo general.'
),
(27,
    '¿Con qué indicador, meta y plazo medirá cada objetivo?',
    'Para cada objetivo específico, indique cómo medirá su cumplimiento (indicador), qué valor espera alcanzar (meta) y en qué plazo.',
    '“Demanda: número de pedidos mensuales, meta de 120 pedidos al sexto mes. Rentabilidad: VAN positivo en un horizonte de cinco años.”',
    'La respuesta debe indicar un indicador y una meta para al menos un objetivo. Las metas son decisiones del negocio, no datos externos.'
),

-- 2.4 Matriz FODA cruzada (nodo 28)
(28,
    '¿Cuáles son las principales fortalezas, debilidades, oportunidades y amenazas del negocio?',
    'Mencione las fortalezas y debilidades (capacidades o limitaciones propias del negocio) y las oportunidades y amenazas (condiciones del entorno que lo favorecen o lo perjudican). Si ya identificó fortalezas y debilidades en la Matriz MEFI, úselas. Las oportunidades y amenazas se analizarán con más detalle en el capítulo III.',
    '“Fortalezas: experiencia de cinco años en repostería y horno propio. Debilidades: capital de trabajo limitado y un solo horno. Oportunidades: crecimiento de las compras por redes sociales. Amenazas: alza del precio de los insumos e ingreso de pastelerías de cadena.”',
    'La respuesta debe mencionar al menos una fortaleza, una debilidad, una oportunidad y una amenaza. Las fortalezas y debilidades deben ser internas del negocio, y las oportunidades y amenazas, externas. Los datos externos con cifras deben tener fuente.'
),
(28,
    '¿Qué estrategias surgen al cruzar los factores de la FODA?',
    'Combine fortalezas y debilidades con oportunidades y amenazas para proponer estrategias: FO (usar fortalezas para aprovechar oportunidades), FA (usar fortalezas para enfrentar amenazas), DO (superar debilidades aprovechando oportunidades) y DA (reducir debilidades y evitar amenazas).',
    '“FO: usar la experiencia en diseño para captar clientes en redes sociales. DA: comprar insumos al por mayor con anticipación para reducir el efecto del alza de precios.”',
    'La respuesta debe proponer al menos una estrategia en cada cuadrante (FO, FA, DO y DA), y cada estrategia debe nombrar el factor interno y el factor externo que cruza. La acción debe responder a ese factor externo: ante el alza del costo de la luz, informar las fechas libres no responde; reducir el consumo o ajustar el precio sí. Si falta un cuadrante o una estrategia no responde a su factor, indique cuál y pida corregirla.'
),
(28,
    '¿Cuáles de esas estrategias son prioritarias y por qué?',
    'Elija las estrategias que aplicará primero y explique por qué: su impacto, su costo o la facilidad para ejecutarlas.',
    '“La prioridad es la estrategia FO de captación en redes sociales, porque tiene bajo costo y genera pedidos desde el primer mes.”',
    'La respuesta debe priorizar al menos una estrategia y justificar la elección.'
),

-- 2.5 Ventaja competitiva (nodo 29)
(29,
    '¿Qué ventaja del negocio sería difícil de copiar por la competencia?',
    'Indique qué hará el negocio mejor o de forma distinta y por qué a la competencia le costaría imitarlo. A diferencia de la propuesta de valor, aquí importa que la ventaja se pueda sostener en el tiempo.',
    '“Los diseños propios y el registro de las preferencias de cada cliente, construido pedido a pedido, permiten ofrecer una atención personalizada que una pastelería nueva no podría igualar de inmediato.”',
    'La respuesta debe indicar una ventaja y por qué es difícil de imitar. Evite aceptar afirmaciones genéricas como “mejor calidad” sin sustento. Si en otra respuesta el tesista dijo que la competencia ya tiene ese mismo recurso (por ejemplo, locales o casas propias), no es difícil de imitar: pida que explique qué lo distingue de la competencia.'
),

-- 2.6 Estrategias e indicadores de desempeño (nodo 30)
(30,
    '¿Con qué indicadores y metas controlará las estrategias priorizadas?',
    'Para cada estrategia priorizada en la FODA cruzada, indique cómo medirá su avance (indicador) y qué valor espera alcanzar (meta), con su plazo.',
    '“Captación en redes sociales: pedidos recibidos por Instagram al mes, meta de 40 pedidos al cuarto mes.”',
    'La respuesta debe indicar al menos un indicador con su meta para una estrategia priorizada.'
),

-- 2.7 Responsabilidad social y sostenibilidad (nodo 31)
(31,
    '¿Qué compromisos sociales y ambientales asumirá el negocio?',
    'Indique los compromisos del negocio con sus trabajadores, clientes, comunidad y medio ambiente; por ejemplo, condiciones laborales, manejo de residuos o apoyo a proveedores locales.',
    '“Se usarán empaques reciclables, se comprarán insumos a productores locales y se donarán los productos del día que no se vendan.”',
    'La respuesta debe indicar al menos un compromiso concreto que el negocio puede cumplir.'
),

-- ==========================================================================
-- CAPÍTULO III. ANÁLISIS DEL ENTORNO Y DEL MERCADO
-- ==========================================================================

-- 3.1.1 Factores políticos y legales (nodo 34)
(34,
    '¿Qué factores políticos y legales afectan al negocio?',
    'Mencione las normas, permisos, políticas o decisiones públicas que influyen en el negocio e indique si cada una es una oportunidad o una amenaza. Indique la fuente de cada norma o dato.',
    '“La exigencia de autorización sanitaria para vender alimentos elaborados (fuente: autoridad sanitaria) es una amenaza por el tiempo del trámite; los programas municipales de apoyo a emprendedores son una oportunidad.”',
    'La respuesta debe mencionar al menos un factor político o legal y si es oportunidad o amenaza. No invente nombres ni números de normas; si el tesista no los da, el factor se menciona sin ellos.'
),

-- 3.1.2 Factores económicos (nodo 35)
(35,
    '¿Qué factores económicos afectan al negocio?',
    'Mencione las variables económicas que influyen en la demanda, los precios, los costos o el financiamiento (por ejemplo, inflación, ingresos de la población, tasas de interés, precios de insumos) e indique si cada una es una oportunidad o una amenaza, con su fuente.',
    '“El alza del precio de la harina y el azúcar en el último año (fuente: institución estadística oficial) es una amenaza porque eleva los costos.”',
    'La respuesta debe mencionar al menos un factor económico y si es oportunidad o amenaza. Las cifras deben tener fuente; sin fuente, el factor se menciona sin cifras.'
),

-- 3.1.3 Factores sociales, culturales y demográficos (nodo 36)
(36,
    '¿Qué factores sociales, culturales y demográficos afectan al negocio?',
    'Mencione cambios en la población, hábitos, costumbres, valores o preferencias que influyen en la demanda e indique si cada uno es una oportunidad o una amenaza, con su fuente cuando se trate de datos.',
    '“La costumbre de celebrar cumpleaños en casa con una torta personalizada es una oportunidad; la tendencia a reducir el consumo de azúcar es una amenaza.”',
    'La respuesta debe mencionar al menos un factor social, cultural o demográfico y si es oportunidad o amenaza. Los datos con cifras deben tener fuente.'
),

-- 3.1.4 Factores tecnológicos (nodo 37)
(37,
    '¿Qué factores tecnológicos afectan al negocio?',
    'Mencione las tecnologías que cambian el sector o que el negocio puede aprovechar (equipos, aplicaciones, medios de pago, comercio electrónico) e indique si cada una es una oportunidad o una amenaza.',
    '“El uso extendido de pagos por aplicativos y de pedidos por WhatsApp es una oportunidad para vender sin un local grande.”',
    'La respuesta debe mencionar al menos un factor tecnológico y si es oportunidad o amenaza.'
),

-- 3.1.5 Factores ambientales (nodo 38)
(38,
    '¿Qué factores ambientales afectan al negocio?',
    'Mencione las condiciones ambientales o las exigencias de cuidado del ambiente que influyen en el negocio (clima, residuos, uso de recursos, preferencia por productos sostenibles) e indique si cada una es una oportunidad o una amenaza.',
    '“La preferencia de los clientes por empaques reciclables es una oportunidad; las restricciones municipales al uso de plásticos son una amenaza si no se adapta el empaque.”',
    'La respuesta debe mencionar al menos un factor ambiental y si es oportunidad o amenaza.'
),

-- 3.2.1.1 Clientes (nodo 41)
(41,
    '¿Qué poder de negociación tienen los clientes frente al negocio?',
    'Explique si los clientes pueden imponer condiciones o precios: cuántos son, qué tan fácil les resulta cambiar de proveedor y qué tan sensibles son al precio. Concluya si su poder es alto, medio o bajo.',
    '“El poder de los clientes es medio: hay muchas pastelerías, pero el cliente que busca un diseño personalizado tiene pocas opciones.”',
    'La respuesta debe concluir el nivel de poder de los clientes (alto, medio o bajo) y explicar por qué.'
),

-- 3.2.1.2 Competidores (nodo 42)
(42,
    '¿Quiénes son sus competidores directos e indirectos?',
    'Mencione los negocios que ofrecen lo mismo (directos) o que satisfacen la misma necesidad de otra forma (indirectos), con lo que ofrecen, su canal de venta y su reputación.',
    '“Directos: dos pastelerías del distrito que venden tortas estándar. Indirectos: supermercados que venden tortas listas y reposteras que venden por redes sociales.”',
    'La respuesta debe identificar al menos un competidor directo. No invente nombres de negocios que el tesista no haya mencionado.'
),
(42,
    '¿En qué son fuertes y en qué son débiles sus competidores frente a su negocio?',
    'Compare a sus competidores principales con su negocio: qué hacen mejor y qué hacen peor.',
    '“Las pastelerías del distrito tienen local amplio y marca conocida, pero no aceptan pedidos personalizados con menos de una semana de anticipación.”',
    'La respuesta debe indicar al menos una fortaleza y una debilidad de los competidores.'
),
(42,
    '¿Qué precios cobran sus competidores principales?',
    'Indique los precios de los productos o servicios comparables de sus competidores principales y cómo obtuvo cada dato (visita, consulta, página web, catálogo). Este dato se usará para sustentar su precio.',
    '“Una torta para 20 personas cuesta entre S/ 90 y S/ 120 en las pastelerías del distrito, según la consulta realizada en cada local.”',
    'La respuesta debe indicar al menos un precio de un competidor y cómo se obtuvo.'
),

-- 3.2.1.3 Proveedores (nodo 43)
(43,
    '¿Qué poder de negociación tienen los proveedores de sus insumos críticos?',
    'Explique si los proveedores pueden imponer precios o condiciones: cuántos ofrecen los insumos críticos y qué tan difícil sería cambiar de proveedor. Concluya si su poder es alto, medio o bajo.',
    '“El poder de los proveedores es bajo: hay varios mayoristas de insumos de repostería en la ciudad y cambiar de uno a otro no tiene costo.”',
    'La respuesta debe concluir el nivel de poder de los proveedores (alto, medio o bajo) y explicar por qué.'
),

-- 3.2.1.4 Productos sustitutos (nodo 44)
(44,
    '¿Qué productos o servicios puede usar el cliente en lugar del suyo?',
    'Mencione las alternativas que satisfacen la misma necesidad de otra forma, qué ventaja tienen y qué tan fácil le resulta al cliente cambiarse a ellas. Concluya si la amenaza de sustitutos es alta, media o baja.',
    '“Los postres de supermercado y las tortas caseras son sustitutos; la amenaza es media porque son más baratos, pero no se personalizan.”',
    'La respuesta debe mencionar al menos un sustituto y concluir el nivel de amenaza.'
),

-- 3.2.1.5 Nuevos competidores (nodo 45)
(45,
    '¿Qué tan fácil es que ingresen nuevos competidores al mercado?',
    'Explique qué barreras dificultan o facilitan la entrada de nuevos negocios: inversión necesaria, permisos, experiencia, acceso a clientes o a proveedores. Concluya si la amenaza de nuevos competidores es alta, media o baja.',
    '“La amenaza es alta: la inversión para vender tortas por redes sociales es baja y no se necesita un local para empezar.”',
    'La respuesta debe mencionar al menos una barrera de entrada y concluir el nivel de amenaza.'
),

-- 3.2.2 Matriz MEFE (nodo 46)
(46,
    '¿Qué peso le asigna a cada oportunidad y amenaza clave?',
    'Seleccione las oportunidades y amenazas más importantes del análisis del entorno y asigne a cada una un peso entre 0 y 1 según su importancia para el éxito en el sector. Indique cuáles son oportunidades y cuáles amenazas. La suma de todos los pesos debe ser 1.',
    '“Oportunidades: crecimiento de las compras por redes sociales, 0.25; ausencia de pastelerías personalizadas, 0.20. Amenazas: alza de insumos, 0.30; ingreso de cadenas, 0.25.”',
    'La respuesta debe asignar un peso a cada factor y los pesos deben sumar 1. El sistema verificará la suma.'
),
(46,
    '¿Qué calificación de 1 a 4 le da a la respuesta del negocio ante cada factor?',
    'Califique qué tan bien responde el negocio a cada oportunidad o amenaza: 4 = respuesta superior, 3 = arriba del promedio, 2 = promedio, 1 = deficiente. Explique brevemente cada calificación. El total ponderado lo calcula el sistema.',
    '“Alza de insumos: 2, porque se comprará al por mayor pero no hay contratos de precio fijo.”',
    'La respuesta debe calificar cada factor con un valor de 1 a 4.'
),
(46,
    '¿Qué resultado obtiene el negocio en la matriz MEFE?',
    'El sistema calcula el peso ponderado de cada factor (peso × calificación), el subtotal de las oportunidades y de las amenazas y el total, y lo compara con el promedio de 2.50. Revise el resultado y su interpretación.',
    '“La matriz MEFE da un total ponderado de 2.45, por debajo del promedio de 2.50: el negocio debe prepararse mejor frente al alza de los insumos.”',
    'La respuesta debe presentar el total ponderado calculado e interpretarlo frente al promedio de 2.50.'
),

-- 3.3.1 Mercado meta y segmentación (nodo 48)
(48,
    '¿Cuál es el mercado meta del negocio?',
    'Delimite el mercado que analizará: la zona geográfica y el tipo de cliente al que se dirige.',
    '“Familias con hijos que viven en el distrito y celebran cumpleaños en casa.”',
    'La respuesta debe delimitar una zona geográfica y un tipo de cliente.'
),
(48,
    '¿Con qué criterios segmentará ese mercado?',
    'Indique los criterios que usará para dividir el mercado en grupos (por ejemplo, edad, nivel de ingresos, ubicación, hábitos de compra) y qué segmento priorizará.',
    '“Por nivel socioeconómico y por frecuencia de celebraciones; se priorizarán las familias de nivel medio que celebran al menos tres cumpleaños al año.”',
    'La respuesta debe indicar al menos un criterio de segmentación y el segmento priorizado.'
),

-- 3.3.2 Método de investigación (nodo 49)
(49,
    '¿Qué necesita averiguar con la investigación de mercado?',
    'Indique qué información necesita obtener de sus posibles clientes; por ejemplo, su interés en comprar, la frecuencia de compra, el precio que pagarían y lo que más valoran.',
    '“Averiguar cuántas familias comprarían una torta personalizada, cada cuánto la comprarían y cuánto estarían dispuestas a pagar.”',
    'La respuesta debe indicar al menos un aspecto concreto que la investigación busca averiguar.'
),
(49,
    '¿Qué método y técnica usará para la investigación?',
    'Indique el enfoque (cuantitativo, cualitativo o mixto), la técnica (encuesta, entrevista, observación, prueba de venta) y cómo cuidará la calidad de los datos y el consentimiento de los participantes.',
    '“Enfoque cuantitativo, con una encuesta presencial y en línea a familias del distrito; se explicará el propósito de la encuesta y se pedirá su consentimiento.”',
    'La respuesta debe indicar el método o la técnica de investigación.'
),

-- 3.3.3 Población y muestra (nodo 50)
(50,
    '¿Cuál es la población de estudio y cuántos la conforman?',
    'Indique a quiénes estudiará y cuántos son, con la fuente del dato (por ejemplo, un censo, un registro municipal o un informe institucional).',
    '“Hogares del distrito con hijos menores de 12 años; según el censo nacional más reciente, son 8 500 hogares.”',
    'La respuesta debe indicar quiénes forman la población. Si da una cifra, debe tener su fuente; sin fuente, la cifra no se usa.'
),
(50,
    '¿Qué nivel de confianza y margen de error usará para calcular la muestra?',
    'Indique el nivel de confianza (por ejemplo, 95 %), el margen de error (por ejemplo, 5 %) y el tipo de muestreo. Si un estudio previo da la proporción esperada (p), indíquela; si no, se usa 50 %. El sistema calculará el tamaño de la muestra con la población indicada.',
    '“Nivel de confianza del 95 %, margen de error del 5 % y muestreo aleatorio simple.”',
    'La respuesta debe indicar el nivel de confianza y el margen de error, con cifras, y el tipo de muestreo.'
),
(50,
    '¿Cuál es el tamaño de la muestra?',
    'El sistema calcula el tamaño de la muestra con la fórmula para poblaciones finitas, con la población, el nivel de confianza y el margen de error indicados. Revise el resultado y su interpretación.',
    '“Con una población de 8 500 hogares, un nivel de confianza del 95 % y un margen de error del 5 %, la muestra es de 368 hogares.”',
    'La respuesta debe presentar el tamaño de la muestra calculado con los datos indicados.'
),

-- 3.3.4 Instrumento de recolección (nodo 51)
(51,
    '¿Qué preguntas incluirá el instrumento de recolección?',
    'Indique las preguntas principales del cuestionario o de la guía de entrevista, en especial las que miden la necesidad, la frecuencia de compra y el precio que pagarían. Si hizo una prueba piloto, indíquelo. Puede adjuntar el instrumento.',
    '“¿Con qué frecuencia compra tortas para celebraciones? ¿Compraría una torta personalizada por pedido? ¿Cuánto estaría dispuesto a pagar por una torta para 20 personas?”',
    'La respuesta debe incluir las preguntas principales del instrumento.'
),

-- 3.3.5 Resultados (nodo 52)
(52,
    '¿Cuántas respuestas válidas obtuvo, y cuándo y dónde aplicó el instrumento?',
    'Indique el número de respuestas válidas, las fechas y los lugares o medios en que aplicó el instrumento, y si descartó respuestas incompletas.',
    '“Se obtuvieron 368 respuestas válidas entre el 3 y el 15 de marzo, de forma presencial en el mercado del distrito y por un formulario en línea; se descartaron 12 respuestas incompletas.”',
    'La respuesta debe indicar el número de respuestas válidas.'
),
(52,
    '¿Cuáles son los principales resultados de la investigación?',
    'Presente los resultados más relevantes con su porcentaje y su base (sobre cuántas respuestas), por ejemplo, el interés en comprar o lo que más valoran los clientes.',
    '“El 72 % de los 368 encuestados compraría una torta personalizada por pedido; lo que más valoran es el diseño (45 %) y la puntualidad (30 %).”',
    'La respuesta debe presentar resultados con su base. No generalice los resultados más allá de quienes respondieron.'
),
(52,
    '¿Qué disposición de pago y frecuencia de compra mostraron los encuestados?',
    'Indique cuánto están dispuestos a pagar los encuestados y con qué frecuencia comprarían, con el porcentaje y la base de cada resultado. Indique también, con cifras, cuántas unidades compra un cliente y cada cuánto (por ejemplo, 2 vasos por semana o 3 tortas al año): con ese dato se calcula la demanda en unidades.',
    '“El 58 % pagaría entre S/ 80 y S/ 100 por una torta para 20 personas; en promedio, cada cliente compraría 3 tortas al año.”',
    'La respuesta debe indicar la disposición de pago o la frecuencia de compra, con su base. Si la investigación no midió alguno de los dos, debe indicarse.'
),

-- 3.3.6 Tamaño de mercado y demanda (nodo 53)
(53,
    '¿Cuál es el mercado potencial y de qué fuente proviene el dato?',
    'Indique el total de personas, hogares o empresas que podrían necesitar su producto o servicio en la zona definida, con su fuente. Si tiene un rango, indique el valor que usará en los cálculos.',
    '“El mercado potencial son los 8 500 hogares con hijos menores de 12 años del distrito, según el censo nacional más reciente.”',
    'La respuesta debe indicar el mercado potencial como una sola cifra (no un rango) con su fuente. Sin fuente, la cifra no se usa.'
),
(53,
    '¿Qué porcentajes aplicará para obtener el mercado disponible, efectivo y objetivo?',
    'Indique el porcentaje que aplicará en cada paso y de dónde proviene: el disponible (quienes muestran interés), el efectivo (quienes tienen intención de compra) y el objetivo (la parte que el negocio atenderá). El sistema calculará la demanda con esos porcentajes.',
    '“Disponible: 72 % (interés en la encuesta). Efectivo: 58 % (disposición de pago). Objetivo: 10 % (participación que el negocio puede atender según su capacidad).”',
    'La respuesta debe indicar un solo porcentaje (no un rango) para cada paso, con su origen. El porcentaje objetivo debe ser realista para lo que el negocio podrá atender.'
),
(53,
    '¿Cuál es la demanda objetivo del negocio?',
    'El sistema calcula el mercado disponible, efectivo y objetivo con el mercado potencial y los porcentajes indicados y, si se conoce el consumo por cliente, la demanda en unidades. Revise el resultado y su interpretación.',
    '“De 8 500 hogares, 6 120 forman el mercado disponible, 3 550 el efectivo y 355 el objetivo, que comprarían unas 1 065 tortas al año.”',
    'La respuesta debe presentar el mercado disponible, efectivo y objetivo calculados con los datos indicados.'
),

-- 3.3.7 Proyección de demanda (nodo 54)
(54,
    '¿Qué tasa de crecimiento usará para proyectar la demanda y de qué fuente proviene?',
    'Indique la tasa de crecimiento anual que usará (por ejemplo, el crecimiento de la población o del sector) y su fuente. Si las ventas varían por temporadas, indíquelo.',
    '“Se usará el crecimiento anual de hogares del distrito según el instituto estadístico; las ventas aumentan en diciembre y en las fiestas escolares.”',
    'La respuesta debe indicar una sola tasa de crecimiento (no un rango) con su fuente. Sin fuente, debe indicarse que es un supuesto del tesista.'
),
(54,
    '¿Qué participación del mercado efectivo espera captar cada año?',
    'Indique el porcentaje del mercado efectivo que espera atender en cada año y por qué; el del primer año es el porcentaje del mercado objetivo. Debe ser coherente con su capacidad y con la competencia.',
    '“10 % el primer año, 12 % el segundo y 15 % del tercer año en adelante, a medida que se incorpore un segundo horno.”',
    'La respuesta debe indicar la participación esperada de cada año, con cifras, y su justificación. Debe ser realista para lo que el negocio podrá atender; la capacidad se verifica en el Plan de Operaciones.'
),
(54,
    '¿Cuál es la demanda proyectada para cada año?',
    'El sistema proyecta el mercado efectivo con la tasa de crecimiento y le aplica la participación de cada año. Revise la proyección y su coherencia con la meta de ventas.',
    '“La demanda objetivo pasa de 355 hogares en el primer año a 554 en el tercero, por el crecimiento del mercado y la mayor participación.”',
    'La respuesta debe presentar la demanda proyectada de cada año calculada con los datos indicados.'
),

-- ==========================================================================
-- CAPÍTULO IV. PLAN DE MARKETING
-- ==========================================================================

-- 4.1 Precio (nodo 56)
(56,
    '¿Qué precio cobrará por cada producto o servicio?',
    'Indique el precio de venta de cada producto, presentación o servicio, con su unidad (por unidad, por servicio, por kilo, por mes). Indique si el precio incluye el IGV o si sus ventas no están afectas al IGV (por ejemplo, por ubicarse en una zona exonerada de la Amazonía, por estar en el Nuevo RUS o por vender un producto exonerado).',
    '“Torta para 10 personas: S/ 60; torta para 20 personas: S/ 95; caja de 50 bocaditos: S/ 70. Los precios incluyen IGV.”',
    'La respuesta debe indicar al menos un precio con su unidad. Los precios son decisiones del negocio y no requieren fuente externa.'
),
(56,
    '¿Cómo definió ese precio?',
    'Explique en qué se basa el precio: el costo y el margen que espera, los precios de la competencia, la disposición de pago que mostró la investigación de mercado y la estrategia de precio que aplicará (por ejemplo, de penetración, de prestigio o de igualación a la competencia).',
    '“El precio de la torta para 20 personas está dentro del rango de la competencia y del rango que el 58 % de los encuestados estaría dispuesto a pagar. Se aplicará una estrategia de igualación a la competencia, con un diseño personalizado como diferencia.”',
    'La respuesta debe indicar al menos una base para el precio (costo, competencia o disposición de pago). Si menciona datos de la competencia o de la encuesta, deben coincidir con lo registrado en el capítulo III.'
),
(56,
    '¿Qué descuentos o condiciones de pago aplicará?',
    'Indique los descuentos, promociones, adelantos o facilidades de pago que ofrecerá y en qué casos. Si no aplicará descuentos, indíquelo.',
    '“Los pedidos se confirman con un adelanto del 50 % y el saldo se paga al recoger. Los clientes que recomienden a otro reciben un 10 % de descuento en su siguiente pedido.”',
    'La respuesta debe indicar las condiciones de pago o los descuentos, o señalar que no los habrá.'
),

-- 4.2 Plaza y canales (nodo 57)
(57,
    '¿Cómo distribuirá su producto o servicio hasta el cliente?',
    'Indique los puntos de venta, las zonas de cobertura, los intermediarios si los hay, y el tiempo y el costo de entrega para el cliente. Los canales en general ya se resumieron en el Modelo de negocio.',
    '“Los pedidos se recogen en el local o se entregan por delivery propio dentro del distrito en un plazo de 48 horas, con un costo de envío de S/ 5. No se trabajará con intermediarios.”',
    'La respuesta debe indicar cómo llega el producto o servicio al cliente y la zona que se atenderá.'
),

-- 4.3 Promoción (nodo 58)
(58,
    '¿Qué acciones de promoción realizará?',
    'Indique el mensaje que quiere transmitir, los medios que usará (redes sociales, volantes, alianzas, ferias, publicidad pagada) y la frecuencia de cada acción. El costo se registra en Presupuesto de marketing.',
    '“Mensaje: tu celebración, a tu manera. Publicaciones en Instagram y Facebook tres veces por semana, una campaña pagada en fechas festivas y una alianza con tiendas de decoración del distrito.”',
    'La respuesta debe indicar al menos una acción de promoción con su medio.'
),
(58,
    '¿Cómo medirá los resultados de la promoción?',
    'Indique qué medirá para saber si la promoción funciona (por ejemplo, consultas recibidas, pedidos generados, seguidores, alcance) y cada cuánto lo revisará.',
    '“Se medirán cada mes los pedidos que llegan por Instagram y la cantidad de consultas generadas por cada campaña.”',
    'La respuesta debe indicar al menos un indicador para medir la promoción.'
),

-- 4.4 Personas (nodo 59)
(59,
    '¿Qué estándar de atención seguirá el personal que trata con los clientes?',
    'Indique quiénes atienden a los clientes y cómo deben hacerlo: el trato, el tiempo de respuesta y la información que deben dar.',
    '“La persona que atiende los pedidos responderá los mensajes en menos de una hora, confirmará por escrito el diseño, el precio y la fecha de entrega, y enviará una foto de la torta antes de entregarla.”',
    'La respuesta debe describir al menos una pauta concreta de atención al cliente.'
),

-- 4.5 Evidencia física (nodo 60)
(60,
    '¿Qué elementos visibles transmitirán calidad y confianza al cliente?',
    'Indique los elementos que el cliente puede ver y que respaldan la calidad del negocio: el local, el empaque, el uniforme del personal, las fotografías, las redes sociales o los comprobantes.',
    '“Un catálogo de fotos de tortas reales en Instagram, cajas con la marca, el personal con uniforme y gorro, y la cocina visible desde el mostrador.”',
    'La respuesta debe mencionar al menos un elemento visible que transmita calidad o confianza.'
),

-- 4.6 Programa de acciones tácticas (nodo 61)
(61,
    '¿Qué acciones concretas realizará para ejecutar su plan de marketing?',
    'Mencione las acciones que pondrá en marcha para aplicar las decisiones de producto, precio, distribución y promoción.',
    '“Diseñar el logotipo y las cajas, crear las cuentas de Instagram y Facebook, publicar el catálogo, lanzar una promoción de apertura y cerrar la alianza con las tiendas de decoración.”',
    'La respuesta debe mencionar al menos dos acciones concretas de marketing.'
),
(61,
    '¿Quién será responsable de cada acción y en qué meses se ejecutará?',
    'Para cada acción, indique quién la realizará y en qué mes o periodo se llevará a cabo.',
    '“Logotipo y cajas: la titular, en el mes 1. Promoción de apertura: la titular y la ayudante, en el mes 2.”',
    'La respuesta debe indicar el responsable y el periodo de al menos una acción. Los responsables deben ser personas o puestos del propio negocio.'
),

-- 4.7 Presupuesto de marketing (nodo 62)
(62,
    '¿Cuánto costará cada acción de marketing y con qué frecuencia se realizará?',
    'Indique el costo de cada acción y cada cuánto se repetirá (una sola vez, mensual, por campaña), con la fuente del costo (cotización, tarifa publicada). El sistema calculará los totales mensual y anual.',
    '“Diseño del logotipo: S/ 300, una sola vez (cotización de un diseñador). Publicidad pagada en redes: S/ 150 al mes. Impresión de cajas: S/ 0.80 por caja.”',
    'La respuesta debe indicar el costo de al menos una acción con su frecuencia. Los costos deben tener una cotización o fuente, o indicarse como estimación del tesista.'
),

-- 4.8 Programa y pronóstico de ventas (nodo 63)
(63,
    '¿Cuál es su meta de ventas para el primer año y cómo la distribuirá por mes?',
    'Indique cuántas unidades o servicios espera vender en el primer año, por producto o canal si corresponde, y cómo se repartirán por mes según la temporada. La meta debe ser coherente con la demanda que captará; la capacidad se compara en el Plan de Operaciones.',
    '“Se espera vender unas 1 060 tortas el primer año: unas 80 por mes en temporada regular y hasta 150 en diciembre.”',
    'La respuesta debe indicar una meta de ventas con su unidad y periodo. La meta no puede superar la demanda objetivo.'
),
(63,
    '¿Qué supuestos sustentan esa meta de ventas?',
    'Explique de dónde sale la meta: el número de clientes que espera atender, la frecuencia con que comprarán y la proporción de consultas que se convertirán en ventas.',
    '“La meta corresponde a las 355 familias de la demanda objetivo, que compran tres tortas al año según la frecuencia de compra de la encuesta.”',
    'La respuesta debe explicar al menos un supuesto que sustenta la meta. Los supuestos deben ser coherentes con los resultados de la investigación de mercado.'
),

-- ==========================================================================
-- CAPÍTULO V. PLAN DE OPERACIONES
-- ==========================================================================

-- 5.1 Ubicación del negocio (nodo 65)
(65,
    '¿Qué criterios usará para elegir la ubicación del negocio?',
    'Indique qué necesita el negocio de una ubicación (por ejemplo, costo del alquiler, cercanía a los clientes, acceso, espacio, servicios) y qué alternativas de ubicación evaluó.',
    '“Se evaluaron dos locales: uno en la avenida principal y otro en una calle interior. Los criterios fueron el costo del alquiler, la cercanía a los clientes, el espacio para la cocina y el acceso para el delivery.”',
    'La respuesta debe indicar al menos un criterio de ubicación. Las alternativas evaluadas son complementarias.'
),
(65,
    '¿Qué ubicación eligió y cómo se compara con las otras alternativas?',
    'Indique la ubicación elegida y por qué es mejor que las otras alternativas según los criterios definidos. Puede usar una calificación por criterio (método de factores ponderados); el sistema calculará los puntajes.',
    '“Se eligió el local de la calle interior: aunque tiene menos visibilidad, su alquiler es menor y tiene espacio para la cocina; como la venta es por pedido, la visibilidad pesa menos.”',
    'La respuesta debe indicar la ubicación elegida y justificar la elección.'
),

-- 5.2 Producción de bienes o prestación de servicios (nodo 66)
(66,
    '¿Qué insumos, materiales y tiempo requiere cada unidad o servicio?',
    'Para cada producto o servicio principal, indique los insumos o materiales que consume, en qué cantidad, y el tiempo de trabajo que requiere (ficha técnica). Estos datos se usarán para calcular el costo unitario.',
    '“Una torta para 20 personas requiere 1 kg de harina, 12 huevos, 800 g de azúcar, 500 g de mantequilla y 1 kg de crema, y 4 horas de trabajo entre preparación, horneado y decoración.”',
    'La respuesta debe indicar los insumos y sus cantidades para al menos un producto o servicio principal.'
),

-- 5.3 Procesos operativos (nodo 67)
(67,
    '¿Cuáles son las etapas del proceso, desde el pedido o el insumo hasta la entrega?',
    'Describa en orden las etapas del proceso principal: qué se hace, quién lo hace y cuánto tarda cada etapa. Puede adjuntar un diagrama de flujo.',
    '“Recepción del pedido (atención, 15 minutos), compra de insumos (titular, 1 hora), preparación y horneado (repostera, 2 horas), decoración (repostera, 2 horas), empaque y entrega (ayudante, 30 minutos).”',
    'La respuesta debe describir las etapas del proceso en orden.'
),
(67,
    '¿Qué punto crítico tiene el proceso y cómo lo controlará?',
    'Identifique la etapa que más limita el proceso o donde es más probable un error (cuello de botella) y explique cómo la controlará.',
    '“La decoración es el cuello de botella porque solo la hace la repostera; se programarán los pedidos por orden de entrega y se prepararán las bases el día anterior.”',
    'La respuesta debe identificar al menos un punto crítico y la forma de controlarlo.'
),

-- 5.4 Capacidad instalada y utilizada (nodo 68)
(68,
    '¿Cuánto puede producir o atender el negocio por día o por mes con sus recursos?',
    'Indique la capacidad máxima del negocio en un periodo (unidades, servicios o clientes) y qué recurso la limita (personal, equipos, espacio, horario). Si la indica por día, indique también cuántos días al mes atiende.',
    '“Con un horno y una repostera, se pueden producir hasta 6 tortas por día, es decir, 156 al mes trabajando 26 días.”',
    'La respuesta debe indicar la capacidad máxima con su unidad y periodo, y el recurso que la limita. Si es el resultado de una operación, se escribe la operación para que el sistema la calcule.'
),
(68,
    '¿Qué porcentaje de esa capacidad usará el primer año?',
    'El sistema compara la meta de ventas mensual del primer año con la capacidad máxima y calcula el porcentaje de uso, en promedio y en el mes de mayor venta. Revise el resultado y si queda holgura para crecer.',
    '“Con una meta promedio de 88 tortas al mes y una capacidad de 156, se usará alrededor del 56 % de la capacidad, lo que deja margen para la temporada alta.”',
    'La respuesta debe presentar el uso de la capacidad calculado e indicar si la meta de ventas cabe en la capacidad.'
),

-- 5.5 Equipos, infraestructura y tecnología (nodo 69)
(69,
    '¿Qué equipos, mobiliario, infraestructura y tecnología necesita?',
    'Mencione lo que necesita para operar, con la cantidad y las características principales de cada elemento. El costo se registra en el Plan de inversiones.',
    '“Un horno industrial de 3 bandejas, una batidora de 20 litros, una refrigeradora, una mesa de acero inoxidable, estantes y un celular para los pedidos.”',
    'La respuesta debe mencionar los equipos principales con su cantidad. No exija costos, que corresponden al Plan de inversiones.'
),
(69,
    '¿Qué mantenimiento y vida útil tendrá cada equipo?',
    'Indique cada cuánto se dará mantenimiento a los equipos principales y cuántos años de vida útil tendrá cada uno, con su fuente (ficha del fabricante, cotización o norma tributaria). La vida útil se usa para calcular la depreciación.',
    '“El horno tendrá mantenimiento cada seis meses y una vida útil de 10 años, según la ficha técnica del fabricante.”',
    'La respuesta debe indicar la vida útil de al menos un equipo principal. La vida útil debe tener fuente o indicarse como estimación del tesista.'
),

-- 5.6 Gestión de calidad (nodo 70)
(70,
    '¿Qué controles de calidad aplicará y en qué etapas?',
    'Indique qué revisará en cada etapa del proceso (recepción de insumos, producción, producto terminado, entrega), cómo lo revisará y quién lo hará.',
    '“Al recibir los insumos se revisará la fecha de vencimiento; antes del empaque, la repostera verificará el diseño contra la foto del pedido.”',
    'La respuesta debe indicar al menos un control de calidad con la etapa en que se aplica.'
),
(70,
    '¿Cómo corregirá lo que no cumpla el estándar?',
    'Explique qué hará cuando un producto, servicio o insumo no cumpla el estándar de calidad: cómo lo registrará, cómo lo corregirá y cómo evitará que se repita. La atención de reclamos del cliente se describió en el Modelo de negocio.',
    '“Si una torta no cumple el diseño, se rehará antes de la entrega; los errores se anotarán en un registro semanal para identificar la causa.”',
    'La respuesta debe indicar al menos una acción correctiva.'
),

-- 5.7.1 Compras (nodo 72)
(72,
    '¿Qué insumos comprará, en qué cantidad y cada cuánto tiempo?',
    'Mencione los insumos principales, la cantidad que comprará y la frecuencia de compra. Puede indicar cómo cotizará, aprobará y recibirá las compras.',
    '“Harina, azúcar y mantequilla se comprarán cada semana para unas 25 tortas; la crema y los huevos, cada dos días para mantenerlos frescos.”',
    'La respuesta debe indicar los insumos principales con su cantidad o frecuencia de compra.'
),

-- 5.7.2 Proveedores (nodo 73)
(73,
    '¿Qué proveedor abastecerá cada insumo principal y qué alternativa tiene?',
    'Para cada insumo principal, indique el proveedor que lo abastecerá y un proveedor alternativo por si el principal falla. El análisis del poder de los proveedores se hizo en el capítulo III.',
    '“Los insumos secos se comprarán a un mayorista del mercado central, con una distribuidora de la zona como alternativa; la crema, a una distribuidora de lácteos.”',
    'La respuesta debe indicar el proveedor de al menos un insumo principal. No invente nombres de empresas que el tesista no haya mencionado.'
),

-- 5.7.3 Inventarios y almacenamiento (nodo 74)
(74,
    '¿Qué almacenará y en qué condiciones?',
    'Indique los insumos o productos que almacenará y las condiciones que necesitan (refrigeración, temperatura, humedad, espacio) y cómo controlará su rotación y su vencimiento.',
    '“La crema y la mantequilla se guardarán refrigeradas; la harina y el azúcar, en recipientes cerrados en un estante. Se usará primero lo que entró primero.”',
    'La respuesta debe indicar qué se almacenará y sus condiciones.'
),
(74,
    '¿Qué stock mínimo y de seguridad mantendrá?',
    'Indique la cantidad mínima de cada insumo principal que debe haber siempre en el almacén y la cantidad adicional de reserva para imprevistos.',
    '“Se mantendrá un mínimo de insumos para 10 tortas y una reserva de insumos para 5 tortas más.”',
    'La respuesta debe indicar el stock mínimo o de seguridad de al menos un insumo principal. Si el negocio no maneja inventario, debe indicarse.'
),

-- 5.8 Despacho y entrega (nodo 75)
(75,
    '¿Cómo será el proceso de despacho y entrega de los pedidos?',
    'Describa cómo se preparará y verificará cada pedido antes de salir, cómo se transportará, cómo se confirmará la entrega y qué se hará ante una incidencia (retraso, daño o dirección incorrecta).',
    '“Antes de salir, se revisa el pedido contra la orden y se toma una foto; el repartidor lleva la torta en una caja térmica y el cliente confirma la recepción por WhatsApp. Si la torta llega dañada, se repone el mismo día.”',
    'La respuesta debe describir cómo llega el pedido al cliente. Si el negocio no hace entregas (el cliente recoge o el servicio se presta en el local), debe indicarse.'
),

-- ==========================================================================
-- CAPÍTULO VI. ORGANIZACIÓN DE LA EMPRESA
-- ==========================================================================

-- 6.1 Organigrama y puestos (nodo 77)
(77,
    '¿Qué puestos necesita la empresa y cuántas personas ocupará cada uno?',
    'Mencione los puestos indispensables para operar, cuántas personas ocupará cada uno, con qué jornada (completa o parcial) y desde qué momento se incorporarán.',
    '“Administradora (la titular), una persona a tiempo completo desde el inicio; repostera, una persona a tiempo completo desde el inicio; ayudante de despacho, una persona a tiempo parcial desde el tercer mes.”',
    'La respuesta debe indicar los puestos con la cantidad de personas.'
),
(77,
    '¿A quién reporta cada puesto?',
    'Indique la línea de mando: a quién reporta cada puesto. Con esto se arma el organigrama; puede adjuntarlo.',
    '“La repostera y la ayudante de despacho reportan a la administradora. El contador externo coordina con la administradora.”',
    'La respuesta debe indicar a quién reporta cada puesto.'
),

-- 6.2 Perfiles, funciones y responsabilidades (nodo 78)
(78,
    '¿Qué funciones cumplirá cada puesto?',
    'Para cada puesto, indique su propósito y sus funciones y responsabilidades principales.',
    '“Repostera: elaborar y decorar las tortas según los pedidos, controlar la calidad del producto terminado y mantener limpia la cocina.”',
    'La respuesta debe indicar las funciones principales de cada puesto.'
),
(78,
    '¿Qué perfil requiere cada puesto?',
    'Para cada puesto, indique los estudios, la experiencia y las competencias que debe tener quien lo ocupe.',
    '“Repostera: estudios técnicos en pastelería, dos años de experiencia en decoración de tortas, creatividad y orden.”',
    'La respuesta debe indicar el perfil de al menos un puesto clave.'
),

-- 6.3 Gestión del personal (nodo 79)
(79,
    '¿Cómo incorporará al personal a la empresa?',
    'Explique cómo buscará y seleccionará a los candidatos, cómo los contratará y qué inducción recibirán al ingresar.',
    '“Se publicará la convocatoria en redes sociales, se tomará una prueba práctica de decoración y se contratará con contrato escrito; el primer día se explicarán los procesos, las normas de higiene y la atención de pedidos.”',
    'La respuesta debe describir al menos cómo se seleccionará y contratará al personal. La contratación debe ser formal.'
),
(79,
    '¿Cómo capacitará y motivará al personal?',
    'Indique qué capacitación recibirá cada puesto, cada cuánto, cómo se evaluará su desempeño y qué hará la empresa para motivar y retener al personal.',
    '“Se dará una capacitación trimestral en nuevas técnicas de decoración y una evaluación semestral; se reconocerá al trabajador del mes con un bono y se otorgará un día libre en su cumpleaños.”',
    'La respuesta debe indicar al menos una acción de capacitación o de motivación.'
),

-- 6.4 Planilla y presupuesto de remuneraciones (nodo 80)
(80,
    '¿Qué remuneración mensual tendrá cada puesto?',
    'Indique la remuneración mensual de cada puesto. La remuneración de un puesto a tiempo completo no puede ser menor a la remuneración mínima vigente. El sistema calculará el costo mensual y anual de la planilla.',
    '“Administradora: S/ 1 800; repostera: S/ 1 600; ayudante de despacho a tiempo parcial: S/ 700.”',
    'La respuesta debe indicar la remuneración de cada puesto. Las remuneraciones son decisiones del negocio, pero no pueden estar por debajo de lo que exige la ley.'
),
(80,
    '¿Qué beneficios y aportes asumirá la empresa por cada trabajador?',
    'Indique el régimen laboral en que contratará al personal y los beneficios y aportes que corresponden a ese régimen (por ejemplo, vacaciones, gratificaciones, compensación por tiempo de servicios y seguro de salud), con la fuente de cada porcentaje o monto.',
    '“Se contratará en el régimen laboral de la microempresa; los beneficios y el aporte de salud se calcularán según lo que establece ese régimen (fuente: portal del Ministerio de Trabajo).”',
    'La respuesta debe indicar el régimen laboral y los beneficios que corresponden. Los porcentajes y montos legales deben tener su fuente; sin fuente, se nombran sin cifras.'
),

-- 6.5 Constitución de la empresa (nodo 81)
(81,
    '¿Quiénes serán los socios o titulares y qué aportará cada uno?',
    'Indique las personas que participarán como dueños o socios y lo que aportará cada una: dinero, bienes, conocimientos o trabajo.',
    '“La titular será la fundadora, que aportará el horno, sus conocimientos de repostería y el capital inicial.”',
    'La respuesta debe indicar quién o quiénes serán los titulares y su aporte. La forma jurídica se desarrolla en la pregunta siguiente.'
),
(81,
    '¿Qué tipo de empresa constituirá y por qué?',
    'Indique la forma legal que tendrá el negocio (por ejemplo, persona natural con negocio, EIRL o SAC) y por qué la eligió. Debe ser coherente con los socios indicados en la pregunta anterior.',
    '“Se constituirá una EIRL, porque hay una sola titular y así se separa el patrimonio personal del de la empresa.”',
    'La respuesta debe indicar la forma legal y la razón de la elección.'
),
(81,
    '¿Qué trámites seguirá para constituirla?',
    'Mencione los trámites para constituir la empresa (por ejemplo, reserva de nombre, minuta, escritura pública, inscripción registral e inscripción en el RUC), con el costo y el plazo de cada uno y su fuente. Estos costos se sumarán a los gastos preoperativos.',
    '“Reserva de nombre, elaboración de la minuta, escritura pública ante notario, inscripción en Registros Públicos e inscripción en el RUC. Los costos y plazos se tomaron del tarifario de la notaría y del portal de registros.”',
    'La respuesta debe mencionar los trámites principales. Los costos y plazos deben tener fuente; sin fuente, los trámites se mencionan sin cifras.'
),

-- 6.6.1 Aspectos laborales y tributarios (nodo 83)
(83,
    '¿En qué régimen tributario se acogerá el negocio y por qué?',
    'Indique el régimen tributario elegido (Nuevo RUS, Régimen Especial de Renta, Régimen MYPE Tributario o Régimen General) y por qué es el adecuado según los ingresos esperados y la actividad del negocio. Indique también si sus ventas están afectas al IGV o exoneradas (por ejemplo, en la Amazonía según la Ley 27037, en el Nuevo RUS o por el tipo de producto), con la fuente.',
    '“Se acogerá al Régimen MYPE Tributario, porque los ingresos esperados están dentro de su límite y permite emitir facturas a las empresas que piden bocaditos.”',
    'La respuesta debe indicar un régimen tributario válido para un negocio y la razón de la elección. Los límites y tasas del régimen deben tener fuente si se mencionan.'
),
(83,
    '¿Qué obligaciones tributarias y laborales periódicas deberá cumplir?',
    'Mencione las obligaciones que el negocio deberá cumplir de forma regular: emisión de comprobantes de pago, declaraciones y pagos mensuales, libros contables, registro de trabajadores en la planilla electrónica y pago de remuneraciones y beneficios.',
    '“Emitir boletas y facturas electrónicas, declarar y pagar los impuestos cada mes, llevar los libros que exige el régimen y registrar a los trabajadores en la planilla electrónica.”',
    'La respuesta debe mencionar las obligaciones principales. Ninguna obligación legal puede presentarse como opcional. No acepte que la licencia de funcionamiento se renueve periódicamente: su vigencia es indeterminada (Ley 28976); lo que se renueva es el certificado ITSE.'
),

-- 6.6.2 Permisos y licencias (nodo 84)
(84,
    '¿Qué licencias, registros o permisos necesita para operar?',
    'Mencione las licencias, registros, autorizaciones o certificados que necesita el negocio y la entidad que otorga cada uno: la licencia de funcionamiento (municipalidad), que exige que la zonificación del lugar permita la actividad; el certificado de inspección técnica de seguridad en edificaciones (ITSE); y los permisos del sector según lo que haga el negocio (por ejemplo, autorización sanitaria para vender alimentos o para una piscina de uso colectivo, o el registro del ministerio del sector). Si el negocio no necesita alguno, diga por qué.',
    '“Licencia de funcionamiento (municipalidad), certificado de inspección técnica de seguridad (municipalidad) y autorización sanitaria para la venta de alimentos (autoridad sanitaria).”',
    'La respuesta debe mencionar los permisos principales con la entidad que los otorga. Si el negocio tiene un local o un inmueble donde atiende al público, debe incluir la licencia de funcionamiento y el certificado ITSE; si trabaja con alimentos, salud o una piscina de uso colectivo, el permiso sanitario. Se acepta que diga que no necesita un permiso si explica por qué. No invente nombres ni números de normas.'
),
(84,
    '¿Qué requisitos, costo y plazo tiene cada permiso?',
    'Para cada permiso, indique sus requisitos principales, su costo, el plazo del trámite y su vigencia, con la fuente (portal o tarifario de la entidad). Señale cuáles debe tener antes de abrir. La licencia de funcionamiento tiene vigencia indeterminada: no se renueva; el certificado ITSE sí tiene vigencia y se renueva. Estos costos se sumarán a los gastos preoperativos.',
    '“La licencia de funcionamiento requiere el certificado de seguridad y se tramita antes de abrir; su costo y plazo se tomaron del texto único de procedimientos de la municipalidad.”',
    'La respuesta debe indicar los requisitos o el costo de al menos un permiso. Los costos y plazos deben tener fuente; sin fuente, se mencionan sin cifras. No acepte que la licencia de funcionamiento se renueve periódicamente: su vigencia es indeterminada (Ley 28976); lo que se renueva es el certificado ITSE.'
),

-- 6.7 Plan de implementación (nodo 85)
(85,
    '¿Qué actividades debe realizar para poner en marcha el negocio?',
    'Mencione las actividades necesarias antes de abrir: trámites de constitución y permisos, acondicionamiento del local, compra de equipos, contratación del personal, pruebas y lanzamiento.',
    '“Constituir la empresa, alquilar y acondicionar el local, tramitar la licencia y la autorización sanitaria, comprar los equipos, contratar a la repostera, hacer una prueba de producción y lanzar la promoción de apertura.”',
    'La respuesta debe mencionar las actividades principales de puesta en marcha.'
),
(85,
    '¿En qué orden y en cuánto tiempo realizará cada actividad?',
    'Indique la secuencia de las actividades, la duración de cada una y cuáles dependen de otras, y cuándo empezará a vender: la puesta en marcha termina antes del primer mes de ventas. Con esto se arma el cronograma (diagrama de Gantt); puede adjuntarlo.',
    '“Mes 1: constitución de la empresa y alquiler del local. Mes 2: acondicionamiento, compra de equipos y trámite de la licencia. Mes 3: contratación, prueba de producción y apertura.”',
    'La respuesta debe indicar el orden y la duración de las actividades principales. Si el plan registra permisos, debe ser coherente con sus plazos. Las actividades indispensables para operar (licencia, acondicionamiento, canales de venta) deben terminar antes del primer mes de ventas de la meta registrada; si la meta empieza en un mes del calendario, la puesta en marcha va antes de ese mes.'
),

-- ==========================================================================
-- CAPÍTULO VII. PLAN FINANCIERO
-- ==========================================================================

-- 7.1 Supuestos financieros (nodo 87)
(87,
    '¿En qué horizonte y con qué periodicidad hará las proyecciones financieras?',
    'Indique cuántos años abarcará la evaluación (por ejemplo, cinco años), si el primer año se proyectará por meses y en qué moneda se expresarán las cifras.',
    '“El horizonte será de cinco años, con el primer año proyectado por meses y los siguientes por año, en soles.”',
    'La respuesta debe indicar la periodicidad de las proyecciones. Si no indica el horizonte o la moneda, es válida: se usan cinco años y soles como supuesto.'
),
(87,
    '¿Qué tasas usará en las proyecciones y de qué fuente proviene cada una?',
    'Indique las tasas que aplicará: inflación, crecimiento de las ventas y, si corresponde, aumento de precios, con la fuente de cada una. El crecimiento de las ventas debe ser coherente con la proyección de demanda. El impuesto a la renta y el IGV no necesita indicarlos: el sistema aplica las tasas vigentes según el régimen tributario que eligió.',
    '“Inflación anual según la meta del banco central; crecimiento de las ventas según la proyección de demanda del capítulo III; el precio subirá cada año según la inflación.”',
    'La respuesta debe indicar un solo valor (no un rango) para cada tasa que mencione, con su fuente, y al menos la inflación o el crecimiento de las ventas. El impuesto a la renta y el IGV NO son obligatorios: si no los menciona, la respuesta es válida, porque el sistema aplica las tasas legales vigentes según el régimen tributario.'
),

-- 7.2 Plan de inversiones (nodo 88)
(88,
    '¿Qué activos fijos e intangibles requiere y cuánto cuesta cada uno?',
    'Mencione los equipos, mobiliario, acondicionamiento, software u otros activos que necesita, con la cantidad y el costo de cada uno y su fuente (cotización, catálogo o proforma). Los equipos y su vida útil se registraron en el Plan de Operaciones.',
    '“Horno industrial: S/ 4 500; batidora de 20 litros: S/ 1 800; refrigeradora: S/ 1 500; mesa de acero: S/ 600 (cotizaciones de dos proveedores de equipos).”',
    'La respuesta debe indicar el costo de los activos principales con su fuente o como estimación del tesista.'
),
(88,
    '¿Qué gastos preoperativos tendrá y cuánto cuesta cada uno?',
    'Mencione los gastos necesarios antes de empezar a vender: constitución de la empresa, licencias y permisos, acondicionamiento menor, capacitación inicial y lanzamiento, con el costo de cada uno y su fuente. Si paga una garantía por el local, indíquela aparte: no es un gasto, porque se recupera al terminar el contrato.',
    '“Constitución de la empresa: S/ 600; licencia y certificados: S/ 400; promoción de apertura: S/ 500. Además, una garantía de S/ 1 200 por el alquiler del local, que se devuelve al terminar el contrato.”',
    'La respuesta debe indicar los gastos preoperativos principales con su costo. Deben ser coherentes con lo registrado en Constitución de la empresa y, si se registraron, en Permisos y licencias.'
),
(88,
    '¿Cuántos meses de gastos necesita cubrir antes de que las ventas sean suficientes?',
    'Indique cuántos meses de costos y gastos operativos debe cubrir el capital de trabajo hasta que las ventas paguen la operación, y por qué. El sistema calculará el monto con los costos y gastos mensuales del plan.',
    '“Se cubrirán dos meses de costos y gastos, porque los pedidos se cobran con adelanto y las ventas se estabilizan en el tercer mes.”',
    'La respuesta debe indicar el periodo que cubrirá el capital de trabajo y su justificación.'
),

-- 7.3 Fuentes de financiamiento (nodo 89)
(89,
    '¿Cuánto aportarán los socios o titulares?',
    'Indique el monto que aportarán los socios o titulares, en dinero o en bienes. Debe ser coherente con los aportes registrados en Constitución de la empresa.',
    '“La titular aportará S/ 8 000 en efectivo y el horno, valorizado en S/ 4 500.”',
    'La respuesta debe indicar el monto del aporte propio.'
),
(89,
    '¿Qué financiamiento externo usará y con qué condiciones?',
    'Indique la entidad, el monto, la tasa efectiva anual (TEA), el plazo y el periodo de gracia del préstamo, con su fuente (simulador o tarifario de la entidad). Si no usará financiamiento externo, indíquelo. El sistema calculará la cuota.',
    '“Préstamo de S/ 10 000 de una caja municipal, con una TEA de 28 % y un plazo de 24 meses, sin periodo de gracia (simulador de la entidad).”',
    'La respuesta debe indicar un solo valor de monto y tasa del financiamiento (no rangos), o que no habrá financiamiento externo. La tasa de una entidad debe tener fuente; un préstamo familiar sin intereses tiene tasa 0 y no la necesita. Si el préstamo no tiene plazo fijo ni periodo de gracia, es válida: se propone un plazo como supuesto.'
),

-- 7.4 Estructura de costos: fijos y variables (nodo 90)
(90,
    '¿Qué costos operativos y logísticos tendrá el negocio cada mes?',
    'Indique los costos de operar que no son inversión ni planilla: insumos, servicios (luz, agua, gas), transporte, mantenimiento, mermas y otros, con su monto mensual y su fuente (cotización, recibo o estimación). Los servicios básicos y el mantenimiento se consideran costos fijos, salvo que aumenten directamente con cada unidad producida.',
    '“Insumos: unos S/ 2 200 al mes para 88 tortas; gas: S/ 120; luz y agua: S/ 180; delivery: S/ 200; mantenimiento: S/ 50.”',
    'La respuesta debe indicar al menos los costos operativos principales con su monto mensual. Los montos deben tener fuente o indicarse como estimación del tesista.'
),
(90,
    '¿Qué gastos administrativos tendrá el negocio cada mes?',
    'Indique los gastos de administración que no se registraron en los costos operativos: alquiler (si no se incluyó antes), contador, internet y teléfono, útiles, software u otros, con su monto mensual. Si el negocio no tiene gastos administrativos (por ejemplo, el dueño lleva las cuentas y no tiene oficina), indíquelo. El sistema usará estos gastos, junto con la planilla, el marketing y los costos operativos, en el estado de resultados y el flujo de caja.',
    '“Contador: S/ 200; internet y teléfono: S/ 90; útiles de oficina: S/ 30; alquiler del local: S/ 1 200.”',
    'La respuesta debe indicar los gastos administrativos principales con su monto mensual, o que el negocio no tiene gastos administrativos. Decir que no los tiene es válido (por ejemplo, un negocio pequeño cuyo dueño lleva las cuentas): no se exige una justificación extensa ni se le piden gastos que no mencionó. No repita gastos ya registrados en otros apartados.'
),
(90,
    '¿Qué costos del negocio son fijos y cuáles son variables?',
    'Clasifique los costos ya registrados (operativos, planilla, marketing y gastos administrativos): los fijos no cambian con el volumen de ventas y los variables cambian con cada unidad vendida. La luz, el agua, el internet y el mantenimiento son fijos, salvo que aumenten con cada unidad producida. El sistema la propone a partir de los datos financieros confirmados; revísela.',
    '“Fijos: alquiler, sueldos, contador e internet. Variables: insumos, cajas y costo de delivery por pedido.”',
    'La respuesta debe clasificar los costos principales en fijos y variables. Los montos deben coincidir con los registrados en los apartados anteriores.'
),

-- 7.5 Costos unitarios (nodo 91)
(91,
    '¿Cuánto cuesta cada insumo que se usa en una unidad o servicio?',
    'Indique el precio de compra de cada insumo de la ficha técnica (Producción de bienes o prestación de servicios), con su unidad y su fuente. El sistema calculará el costo unitario con las cantidades ya registradas.',
    '“Harina: S/ 3.50 por kilo; huevos: S/ 0.50 por unidad; azúcar: S/ 3.80 por kilo; mantequilla: S/ 14 por kilo; crema: S/ 12 por kilo (precios del mayorista).”',
    'La respuesta debe indicar el precio de los insumos principales con su unidad. Los precios deben tener fuente o indicarse como estimación del tesista.'
),

-- 7.6 Punto de equilibrio (nodo 92)
(92,
    '¿Qué nivel de ventas necesita el negocio para cubrir sus costos?',
    'El sistema calcula cuántas unidades y cuántos soles debe vender el negocio por mes para no ganar ni perder, con los datos financieros confirmados: los costos fijos, el precio sin IGV y el costo variable por unidad. Revise el resultado y su interpretación.',
    '“El punto de equilibrio es de unas 55 tortas al mes, por debajo de la meta promedio de 88.”',
    'La respuesta debe indicar el punto de equilibrio en unidades o en soles, calculado con los datos registrados.'
),

-- 7.7 Estado de resultados proyectado (nodo 93)
(93,
    '¿Qué utilidad proyecta el negocio en cada año?',
    'El sistema presenta el estado de resultados de cada año (el primero por meses), calculado con los datos financieros confirmados: ventas, costos, gastos, depreciación, intereses, impuesto a la renta y utilidad neta. Las ventas de cada año salen de la meta de ventas, el precio y el crecimiento indicado. Revise los resultados y su interpretación.',
    '“La utilidad neta del primer año es positiva y crece a partir del segundo año, cuando aumentan las ventas.”',
    'La respuesta debe presentar la utilidad por año. Las cifras deben provenir de los datos registrados o de operaciones con ellos.'
),

-- 7.8 Balance general proyectado (nodo 94)
(94,
    '¿Cómo quedará la situación financiera del negocio al cierre de cada año?',
    'El sistema presenta el balance general al inicio y al cierre de cada año, calculado con los datos financieros confirmados: activos (caja, activos fijos netos de depreciación, gastos preoperativos y garantías), deuda (saldo del préstamo) y patrimonio (aporte y utilidades acumuladas). Revise los resultados y su interpretación.',
    '“Al cierre del primer año, los activos suman la caja acumulada y los equipos depreciados; el pasivo es el saldo del préstamo y el patrimonio, el aporte más la utilidad.”',
    'La respuesta debe presentar activos, pasivos y patrimonio, y el activo debe ser igual al pasivo más el patrimonio.'
),

-- 7.9 Flujo de caja (nodo 95)
(95,
    '¿Qué flujo de caja tendrá el negocio en cada periodo?',
    'El sistema presenta las entradas y salidas de dinero de cada periodo (el primer año por meses), calculadas con los datos financieros confirmados, incluidos la inversión inicial, el préstamo y el capital de trabajo. Revise si hay meses con déficit e indique cómo se cubrirán.',
    '“El flujo es negativo en el año 0 por la inversión y positivo desde el primer año; no hay meses con déficit gracias al capital de trabajo.”',
    'La respuesta debe presentar el flujo de caja por periodo, coherente con la inversión, el financiamiento y el estado de resultados.'
),

-- 7.10 VAN, TIR y periodo de recuperación (nodo 96)
(96,
    '¿Qué tasa de descuento usará para evaluar el proyecto y cómo la obtuvo?',
    'Indique si evaluará el proyecto con el costo promedio ponderado de capital (WACC) o con el costo de oportunidad del capital propio (COK), y el costo del capital propio: la rentabilidad mínima que exige el socio, como un solo valor (por ejemplo, 32 %), con su método y su fuente. Suele ser mayor que la tasa del préstamo, porque el socio asume más riesgo. Si usa WACC, el sistema lo calcula con el aporte, el préstamo, su TEA y el escudo fiscal del impuesto a la renta. Con esa tasa, el sistema calculará el VAN, la TIR y el periodo de recuperación en la pregunta siguiente.',
    '“Se usará el WACC. El costo del capital propio es de 32 %: la rentabilidad de un depósito a plazo más una prima por el riesgo de un negocio nuevo, mayor que la TEA del préstamo (28 %).”',
    'La respuesta debe indicar si usará WACC o COK y el costo del capital propio como un solo valor (no un rango), con cómo se obtuvo. También es válida si el estudiante dice que no tiene una tasa propia y pide usar la que corresponda a sus datos: el sistema la propone y la declara como supuesto.'
),
(96,
    '¿Qué VAN, TIR y periodo de recuperación tiene el proyecto?',
    'El sistema calcula el valor actual neto (VAN), la tasa interna de retorno (TIR) y el periodo de recuperación, simple y descontado, con el flujo de caja y la tasa de descuento indicada. Revise los resultados y su interpretación.',
    '“Con una tasa de descuento de 22 %, el VAN es de S/ 8 450 y la TIR de 31 %, superior a la tasa; la inversión se recupera en 2.4 años.”',
    'La respuesta debe presentar el VAN, la TIR y el periodo de recuperación calculados con los datos financieros confirmados, e interpretar si el proyecto es rentable a la tasa indicada.'
),

-- 7.11 Ratios financieros (nodo 97)
(97,
    '¿Qué ratios financieros son relevantes para su negocio y qué resultados muestran?',
    'El sistema calcula los ratios de liquidez, endeudamiento y rentabilidad (margen operativo, margen neto, ROA y ROE) de cada año con el balance general y el estado de resultados proyectados. Revise los resultados y su interpretación.',
    '“El margen neto muestra cuánto gana el negocio por cada sol vendido, y el endeudamiento baja a medida que se paga el préstamo.”',
    'La respuesta debe presentar al menos un ratio calculado con los estados financieros y su interpretación.'
),

-- 7.12 Análisis de riesgos y contingencias (nodo 98)
(98,
    '¿Qué riesgos podrían afectar al negocio?',
    'Mencione los riesgos operativos, de mercado, legales y financieros más relevantes, e indique para cada uno la probabilidad de que ocurra (alta, media o baja) y su impacto en el negocio.',
    '“Avería del horno (probabilidad media, impacto alto); alza del precio de los insumos (probabilidad alta, impacto medio); ingreso de una cadena de pastelerías (probabilidad baja, impacto alto).”',
    'La respuesta debe mencionar al menos dos riesgos con su probabilidad e impacto.'
),
(98,
    '¿Qué acciones de prevención o contingencia aplicará ante cada riesgo?',
    'Para cada riesgo, indique qué hará para evitarlo o reducir su probabilidad (prevención) y qué hará si ocurre (contingencia).',
    '“Avería del horno: mantenimiento cada seis meses y un acuerdo con otra pastelería para usar su horno en caso de emergencia.”',
    'La respuesta debe indicar al menos una acción para un riesgo identificado. Las acciones deben ser legales y realizables por el negocio.'
),

-- 7.13 Escenarios y análisis de sensibilidad (nodo 99)
(99,
    '¿Qué supuestos tendrá cada escenario: pesimista, probable y optimista?',
    'Indique en qué porcentaje cambian las ventas y el costo de los insumos en el escenario pesimista y en el optimista. El escenario probable usa los datos ya registrados. Puede ser una propuesta del sistema: si no indica los supuestos, se usan ventas 20 % menores y 20 % mayores, e insumos 10 % más caros y 5 % más baratos.',
    '“Pesimista: ventas 20 % menores e insumos 10 % más caros. Probable: los datos del plan. Optimista: ventas 15 % mayores.”',
    'La respuesta debe indicar los supuestos de al menos el escenario pesimista y el optimista, o pedir que el sistema los proponga.'
),
(99,
    '¿Qué resultados obtiene el negocio en cada escenario?',
    'El sistema calcula, con los supuestos de cada escenario, las ventas y la utilidad neta del primer año, el VAN, la TIR y el periodo de recuperación del escenario pesimista, probable y optimista. Revise los resultados y en qué escenario el proyecto deja de ser rentable.',
    '“En el escenario pesimista el VAN es negativo, por lo que el proyecto depende de alcanzar al menos las ventas previstas; en el optimista, la inversión se recupera en menos de un año.”',
    'La respuesta debe presentar los resultados de los tres escenarios calculados con los datos financieros confirmados e interpretar la diferencia entre ellos.'
),
(99,
    '¿Cómo cambia el VAN si varían el precio, las ventas o los costos?',
    'El sistema calcula el VAN cambiando una sola variable a la vez (precio de venta, unidades vendidas, costo de los insumos por unidad y costos fijos) en −20 %, −10 %, +10 % y +20 %, y el cambio de cada variable que lleva el VAN a cero. Revise los resultados y cuál es la variable crítica.',
    '“El precio es la variable crítica: si baja 25 %, el VAN llega a cero; en cambio, los costos fijos podrían subir 38 % antes de que el proyecto deje de ser rentable.”',
    'La respuesta debe presentar la sensibilidad del VAN calculada con los datos financieros confirmados e identificar la variable crítica.'
),

-- 7.14 Evaluación de viabilidad (nodo 100)
(100,
    '¿Qué conclusión obtiene sobre la viabilidad del negocio?',
    'Integre los resultados del plan (VAN, TIR, periodo de recuperación, punto de equilibrio y riesgos, y los escenarios si se analizaron) para concluir si el negocio es viable y en qué condiciones dejaría de serlo. Puede ser una propuesta del sistema.',
    '“El negocio es viable: el VAN es positivo y la TIR supera la tasa de descuento; deja de serlo si las ventas caen más de un 25 % respecto de la meta.”',
    'La respuesta debe dar una conclusión de viabilidad sustentada en los resultados calculados. No debe afirmar la viabilidad sin esos resultados.'
),

-- ========================================================================================================================================================

-- Conclusiones (nodo 101)
(101,
    '¿Qué conclusión responde a cada objetivo específico y qué resultado la sustenta?',
    'Redacte una conclusión por cada objetivo específico registrado, en el mismo orden, y sustente cada una con el resultado del plan que la respalda (cifra, cálculo o hallazgo).',
    '“En relación con el primer objetivo, se estimó una demanda objetivo de 355 familias, que comprarían unas 1 060 tortas al año. En relación con el tercer objetivo, el proyecto obtiene un VAN positivo, por lo que es rentable en el horizonte de cinco años.”',
    'Debe haber una conclusión por cada objetivo específico, sustentada con resultados del plan. No debe incluir resultados que no estén en el plan.'
),
(101,
    '¿Qué limitaciones tiene el plan de negocio?',
    'Indique las limitaciones del plan que el lector debe conocer: el alcance de la investigación, los supuestos usados, los datos estimados o pendientes de verificar.',
    '“La investigación se aplicó solo en el distrito, y los costos se basan en cotizaciones del año en curso, que pueden variar.”',
    'Las limitaciones deben desprenderse del propio plan (su alcance, sus supuestos o sus datos), sin inventar nuevas.'
),

-- Recomendaciones (nodo 102)
(102,
    '¿Qué acciones se recomiendan a partir de las conclusiones y los riesgos identificados?',
    'Proponga acciones que se deriven de las conclusiones y de los riesgos del plan. Si el plan registra responsables (organigrama), plazos (plan de implementación) o indicadores (estrategias e indicadores), inclúyalos; si no los registra, no los agregue.',
    '“Implementar el negocio según el cronograma previsto, priorizando la obtención de la autorización sanitaria. Negociar precios fijos con el proveedor de insumos para reducir el riesgo de alza de costos.”',
    'Cada recomendación debe derivarse de una conclusión o de un riesgo del plan. No debe inventar responsables, plazos ni indicadores que no estén en el plan.'
),

-- PLAN DE MEJORA===============================================================
-- Diagnóstico inicial (nodo 103)
(103,
    '¿Qué situación desea mejorar y en qué empresa?',
    'Indique el nombre de la empresa (o uno ficticio, si no puede revelarlo), el área o proceso, qué ocurre, desde cuándo, qué consecuencias produce y a quiénes afecta, dentro y fuera de la empresa.',
    '“En el área de costura de Confecciones Rosales S.A.C., desde inicios de año muchas prendas se reprocesan por defectos; esto retrasa las entregas a los colegios y obliga a pagar horas extra.”',
    'La respuesta debe indicar el área o proceso y la situación que se quiere mejorar.'
),
(103,
    '¿Qué tipo de organización es?',
    'Indique si es una empresa privada que compite en un mercado, una entidad pública o una organización sin fines de lucro; cuántos trabajadores tiene y quién autoriza el uso de su información.',
    '“Es una empresa privada que compite con otros talleres de la ciudad; tiene 25 trabajadores y la gerencia autorizó el uso de sus registros, sin publicar los nombres del personal.”',
    'La respuesta debe indicar el tipo de organización y si cuenta con autorización para usar su información.'
),
(103,
    '¿Qué involucra el problema?',
    'Indique si el problema tiene que ver con máquinas, equipos o sistemas; con la atención o la venta a los clientes; o con la forma en que el personal realiza sus tareas. Puede ser más de uno.',
    '“Involucra las máquinas de costura, que fallan por falta de mantenimiento, y la forma de trabajar de las operarias nuevas, que no recibieron capacitación.”',
    'La respuesta debe indicar al menos un aspecto que involucra el problema.'
),
(103,
    '¿Qué información tiene y cuál piensa recoger?',
    'Mencione los registros, reportes o sistemas con que cuenta (e indique si registran los errores o reclamos por tipo) y si hará encuestas, entrevistas u observación.',
    '“Hay un registro de control de calidad con los defectos por tipo desde enero; además, entrevistaré al jefe de planta y observaré la línea de costura.”',
    'La respuesta debe mencionar al menos una fuente de información disponible o por recoger.'
),
(103,
    '¿Qué abarcará el estudio?',
    'Indique la sede, el área o proceso y el periodo que se estudiará.',
    '“El área de costura de la planta principal, con los registros de enero a junio.”',
    'La respuesta debe indicar el área o proceso y el periodo del estudio.'
),
(103,
    '¿La mejora se propondrá, se probará o se implementará?',
    'Indique si la mejora solo se propondrá, si se probará con un piloto o si se implementará durante el estudio, y si podrá medir resultados reales.',
    '“Se propondrá la mejora y se probará con un piloto de cuatro semanas en una de las líneas de costura.”',
    'La respuesta debe indicar hasta dónde llegará la mejora. No se deben presentar resultados reales si la mejora no se ejecutará.'
),
(103,
    '¿La mejora podría requerir comprar equipos, sistemas u obras?',
    'Si es así, indique qué se compraría y durante cuánto tiempo se esperan sus beneficios (menos o más de un año). No necesita indicar montos.',
    '“Solo se comprarían repuestos y herramientas para las máquinas; los beneficios se mantendrían durante varios años.”',
    'La respuesta debe indicar si habrá compras importantes o no.'
),
(103,
    '¿Su universidad o asesor le pidió algo específico?',
    'Mencione si le pidieron incluir algún capítulo, apartado o herramienta (por ejemplo, marco conceptual, cinco porqués, árbol del problema o escenarios). Si no le pidieron nada especial, indíquelo.',
    '“Mi asesor me pidió incluir un marco conceptual y el árbol del problema.”',
    'La respuesta debe indicar lo que le pidieron o señalar que no le pidieron nada especial.'
),

-- Resumen ejecutivo (nodo 104)
(104,
    '¿Qué problema atendió el estudio, en qué empresa y qué propuesta plantea?',
    'Presente en un párrafo la empresa, el problema con su valor en la línea base y la propuesta de mejora, a partir de los capítulos I, IV y V.',
    '“En el proceso de costura de Confecciones Rosales S.A.C., el 12 % de las prendas se reprocesaba por defectos. El estudio propone un programa de mantenimiento preventivo, una instrucción estándar de costura, inspección en proceso y capacitación de las operarias.”',
    'La respuesta debe presentar la empresa, el problema y la propuesta con información del estudio. No debe agregar datos que no estén en el estudio.'
),
(104,
    '¿Qué resultados principales obtuvo el estudio?',
    'Presente las cifras clave tal como aparecen en los capítulos: línea base, causas priorizadas, metas, inversión, beneficios, relación beneficio-costo y periodo de recuperación (y el VAN y la TIR, si se calcularon).',
    '“La propuesta requiere una inversión de S/ 3 630 y genera beneficios de S/ 6 033 al año; la relación beneficio-costo es mayor que 1 y la inversión se recupera en menos de un año.”',
    'Las cifras deben ser exactamente las registradas en el estudio, con su unidad. No debe incluir cifras que no estén en el estudio.'
),
(104,
    '¿Qué conclusión de viabilidad y qué riesgos principales debe conocer el lector?',
    'Presente la conclusión de viabilidad y los riesgos más importantes con su forma de mitigarlos, a partir de la Viabilidad integral, la Gestión de riesgos y las Conclusiones.',
    '“La mejora es viable técnica, operativa y económicamente. El principal riesgo es la resistencia del personal al nuevo método, que se reducirá con su participación en la prueba piloto.”',
    'La conclusión debe coincidir con la Viabilidad integral y las Conclusiones del estudio. No debe afirmar la viabilidad sin esos resultados.'
),

-- Introducción (nodo 105)
(105,
    '¿Qué situación motivó el estudio y por qué es relevante?',
    'Presente el contexto del estudio: la situación problemática observada en la empresa y por qué es importante atenderla, a partir del capítulo I.',
    '“En los últimos dos años, Confecciones Rosales S.A.C. duplicó sus pedidos de uniformes escolares, y con ello aumentaron las prendas reprocesadas y las entregas tardías a los colegios.”',
    'La respuesta debe presentar la situación con información del estudio. No debe agregar datos externos que no estén en el estudio.'
),
(105,
    '¿Cuál es el objetivo del estudio y cómo se desarrolló?',
    'Presente el objetivo general y la forma en que se elaboró el estudio: el diagnóstico realizado (enfoque y técnicas) y las herramientas de análisis que se aplicaron.',
    '“El estudio tuvo como objetivo proponer una mejora en el proceso de costura para reducir las prendas reprocesadas. Para ello se revisaron los registros de calidad, se observó la línea de costura y se analizaron las causas con el diagrama de Ishikawa y el análisis de Pareto.”',
    'El objetivo debe coincidir con el Objetivo general registrado, y el método, con la Metodología del diagnóstico.'
),
(105,
    '¿Cómo está organizado el documento?',
    'Describa brevemente el contenido de cada capítulo del documento, según la estructura real de este estudio.',
    '“El capítulo I presenta el proyecto de mejora; el II, la empresa; el III, el diagnóstico; el IV, el análisis del problema y sus causas; el V, la propuesta; el VI, su evaluación económica, y el VII, su implementación y control.”',
    'La descripción debe corresponder a los capítulos que tiene este estudio, no a una estructura estándar.'
),

-- 1.1 Situación problemática (nodo 107)
(107,
    '¿Qué situación problemática observa en la empresa?',
    'Describa qué ocurre, en qué área o proceso, desde cuándo y a quiénes afecta (clientes, trabajadores o la propia empresa). Describa hechos observables: las causas se analizan en el capítulo IV.',
    '“En el área de costura de Confecciones Rosales S.A.C., desde inicios de año muchas prendas regresan para corregir sus costuras, lo que retrasa los pedidos de uniformes escolares y genera reclamos de los colegios.”',
    'La respuesta debe describir una situación concreta e indicar el área o proceso donde ocurre. No exija causas: se analizan en el capítulo IV.'
),
(107,
    '¿Qué evidencia tiene de esa situación?',
    'Indique los registros, cifras, reclamos, observaciones o reportes que muestran la situación, con su origen y el periodo al que corresponden (por ejemplo, el registro de reprocesos de los últimos seis meses).',
    '“Según el registro de control de calidad de enero a junio, 1 450 de 12 000 prendas (12 %) se reprocesaron por defectos de costura, y en ese periodo hubo 9 reclamos de colegios por entregas tardías.”',
    'La respuesta debe indicar al menos una evidencia con su origen y su periodo. Las cifras deben provenir de un registro o fuente identificable; si la empresa no tiene registros, la evidencia se presenta como observación del tesista.'
),

-- 1.2 Justificación (nodo 108)
(108,
    '¿Por qué es importante resolver esta situación y quiénes se benefician?',
    'Explique por qué la situación merece atención y qué beneficios traería la mejora a la empresa, a sus clientes y a sus trabajadores.',
    '“Reducir los defectos de costura permitirá cumplir los plazos con los colegios, disminuir las horas extra del personal en la temporada escolar y proteger la reputación de la empresa.”',
    'La respuesta debe indicar al menos un beneficiario y por qué la mejora es importante para él.'
),
(108,
    '¿Qué pasaría si la empresa no actúa?',
    'Describa las consecuencias de mantener la situación: costos, pérdida de clientes, sanciones o desgaste del personal. Si las cuantifica, indique de dónde salen las cifras.',
    '“Si los reprocesos continúan, la empresa seguirá pagando horas extra en cada temporada escolar y podría perder los contratos de los colegios que ya presentaron reclamos.”',
    'La respuesta debe indicar al menos una consecuencia de no actuar. Las cifras deben tener origen; sin él, la consecuencia se describe sin cifras.'
),

-- 1.3 Alcance y delimitación (nodo 109)
(109,
    '¿Qué área, proceso, sede y periodo abarcará el estudio?',
    'Indique la empresa o sede, el área o proceso que se estudiará, el periodo de los datos que se analizarán y el periodo para el que se propone la mejora.',
    '“El estudio abarca el área de costura de la planta de Confecciones Rosales S.A.C., analiza los registros de enero a junio y propone la mejora para la siguiente temporada escolar.”',
    'La respuesta debe indicar el área o proceso y el periodo del estudio.'
),
(109,
    '¿Qué quedará fuera del estudio y qué restricciones tiene?',
    'Indique las áreas, procesos o temas que no se abordarán y las limitaciones del estudio (acceso a la información, presupuesto o tiempo).',
    '“No se incluyen las áreas de corte ni de ventas. La empresa no comparte sus estados financieros completos, por lo que los costos se estimarán con los registros del área de costura.”',
    'La respuesta debe indicar al menos una exclusión o una restricción del estudio.'
),

-- 1.4 Objetivo general (nodo 110)
(110,
    '¿Qué resultado general busca lograr el estudio?',
    'Indique en una frase el propósito principal del estudio, con un verbo en infinitivo; por ejemplo, proponer o implementar una mejora para reducir un problema en un área y periodo definidos.',
    '“Proponer una mejora en el proceso de costura de Confecciones Rosales S.A.C. para reducir el porcentaje de prendas reprocesadas.”',
    'La respuesta debe expresar un único objetivo general, con un verbo en infinitivo y coherente con la situación problemática.'
),

-- 1.5 Objetivos específicos (nodo 111)
(111,
    '¿Qué objetivos específicos tendrá el estudio?',
    'Indique los resultados concretos que el estudio debe lograr, cada uno con un verbo en infinitivo; por ejemplo, diagnosticar la situación, identificar las causas, diseñar la propuesta y evaluar su viabilidad. Las conclusiones responderán a cada objetivo.',
    '“Diagnosticar la situación actual del proceso de costura; identificar las causas principales de los defectos; diseñar una propuesta de mejora; evaluar la viabilidad económica de la propuesta.”',
    'La respuesta debe plantear al menos dos objetivos específicos, cada uno con un verbo en infinitivo y coherente con el objetivo general.'
),

-- 1.6 Marco conceptual (nodo 112)
(112,
    '¿Qué conceptos y herramientas de mejora sustentan el estudio?',
    'Mencione los conceptos y herramientas que usará (por ejemplo, mejora continua, ciclo PHVA, gestión por procesos o Lean) y defina brevemente cada uno, con la fuente de donde toma la definición (autor o institución y año).',
    '“Ciclo PHVA: método de mejora continua que organiza el cambio en cuatro etapas: planificar, hacer, verificar y actuar (definición tomada del libro consultado, con su autor y año).”',
    'La respuesta debe definir al menos un concepto o herramienta e indicar su fuente. No invente autores, títulos ni años.'
),
(112,
    '¿Qué estudios anteriores abordaron un problema similar?',
    'Mencione antecedentes (tesis, artículos o casos) con su autor y año, qué hicieron, qué lograron y en qué se relacionan con este estudio.',
    '“[Autor, año] aplicó el ciclo PHVA en un taller de confección y redujo sus reprocesos; este estudio toma su forma de registrar los defectos por tipo.”',
    'La respuesta debe mencionar al menos un antecedente con su autor y año. No invente antecedentes ni sus resultados.'
),

-- 2.1 Identificación y trayectoria de la empresa (nodo 114)
(114,
    '¿Cuáles son los datos de identificación de la empresa?',
    'Indique la razón social, el nombre comercial, la actividad, la ubicación, el tamaño (número de trabajadores) y los años de funcionamiento. Si la empresa pidió no revelar su nombre, use un nombre ficticio e indíquelo.',
    '“Confecciones Rosales S.A.C. (nombre comercial: Rosales Uniformes), dedicada a la confección de uniformes escolares, ubicada en el parque industrial del distrito, con 25 trabajadores y 12 años de funcionamiento.”',
    'La respuesta debe indicar al menos el nombre (real o ficticio), la actividad y el tamaño de la empresa. No invente datos formales (como el RUC o fechas) que el tesista no haya dado.'
),
(114,
    '¿Qué hitos de su trayectoria se relacionan con la situación actual?',
    'Mencione los cambios importantes de la empresa (crecimiento, nuevos clientes o líneas, cambios de personal o de maquinaria), con su fecha aproximada, y cómo se relacionan con la situación problemática.',
    '“En los últimos dos años la empresa duplicó sus pedidos de colegios sin aumentar sus máquinas de costura, y desde entonces crecieron los reprocesos.”',
    'La respuesta debe mencionar al menos un hito con su fecha aproximada. La relación con la situación problemática es complementaria.'
),

-- 2.2 Descripción del negocio (nodo 115)
(115,
    '¿Qué ofrece la empresa y a quiénes?',
    'Indique los productos o servicios principales, los clientes a quienes se dirigen y cómo llegan a ellos (venta directa, contratos, tienda o en línea).',
    '“Uniformes escolares (camisas, pantalones y buzos) para 18 colegios de la ciudad, vendidos por contrato anual y en su tienda.”',
    'La respuesta debe indicar la oferta principal y los clientes principales.'
),
(115,
    '¿Cómo genera sus ingresos y quiénes son sus proveedores principales?',
    'Indique de dónde provienen los ingresos (por producto, contrato o temporada) y cuáles son los proveedores de los insumos o servicios clave.',
    '“El 80 % de los ingresos proviene de los contratos con colegios, que se entregan entre enero y marzo; las telas se compran a dos distribuidores de la ciudad.”',
    'La respuesta debe indicar la fuente principal de ingresos. Las cifras deben provenir de la empresa.'
),

-- 2.3 Direccionamiento estratégico (nodo 116)
(116,
    '¿Cuáles son la misión, la visión y los valores de la empresa?',
    'Transcriba la misión, la visión y los valores tal como los tiene la empresa. Si no los tiene formalizados, indíquelo y describa lo que la gerencia expresa como su propósito.',
    '“La empresa no tiene una misión escrita; la gerencia la expresa así: vestir a los escolares de la ciudad con uniformes duraderos y entregados a tiempo.”',
    'La respuesta debe indicar la misión y la visión de la empresa o señalar que no las tiene formalizadas. No las invente.'
),
(116,
    '¿Cómo se relaciona la mejora con los objetivos de la empresa?',
    'Indique qué objetivo o prioridad de la empresa apoya la mejora y de qué manera.',
    '“La empresa busca ser el proveedor preferido de los colegios; reducir los reprocesos apoya ese objetivo porque permite cumplir los plazos de entrega.”',
    'La respuesta debe relacionar la mejora con al menos un objetivo o prioridad de la empresa.'
),

-- 2.4 Organización (nodo 117)
(117,
    '¿Cómo está organizada la empresa?',
    'Indique las áreas, los puestos y el número de personas de cada área, y quién dirige cada una. Puede adjuntar el organigrama.',
    '“Gerencia general; producción (corte, costura y acabado) con un jefe de planta y 20 operarios; ventas con 2 personas; administración con 2 personas.”',
    'La respuesta debe indicar las áreas principales y quién las dirige.'
),
(117,
    '¿Quiénes participan en el área o proceso que se mejorará y qué funciones cumplen?',
    'Indique los puestos del área o proceso, cuántas personas ocupan cada uno y sus funciones principales.',
    '“En costura trabajan 12 operarias supervisadas por el jefe de planta; el control de calidad lo realiza una inspectora al final de la línea.”',
    'La respuesta debe indicar los puestos del área o proceso y sus funciones principales.'
),

-- 2.5 Mapa de procesos (nodo 118)
(118,
    '¿Cuáles son los procesos estratégicos, operativos y de apoyo de la empresa?',
    'Clasifique los procesos de la empresa en estratégicos (dirección), operativos (los que crean el producto o servicio) y de apoyo. Puede adjuntar el mapa de procesos.',
    '“Estratégicos: planificación anual de pedidos. Operativos: diseño, corte, costura, acabado y entrega. De apoyo: compras, mantenimiento de máquinas y recursos humanos.”',
    'La respuesta debe identificar al menos los procesos operativos.'
),
(118,
    '¿Dónde se ubica el proceso que se mejorará y con qué procesos se relaciona?',
    'Indique en qué grupo del mapa está el proceso que se mejorará, de qué proceso recibe sus entradas y a cuál entrega sus salidas.',
    '“La costura es un proceso operativo: recibe las piezas del corte, entrega las prendas al acabado y depende del mantenimiento de las máquinas.”',
    'La respuesta debe ubicar el proceso que se mejorará e indicar al menos una relación con otro proceso.'
),

-- 2.6 Partes interesadas (nodo 119)
(119,
    '¿Qué grupos se ven afectados por la mejora y qué esperan de ella?',
    'Mencione cada grupo interno o externo (clientes, trabajadores, proveedores, comunidad o entidades), qué espera de la mejora, qué influencia tiene y cómo participará.',
    '“Colegios: esperan recibir los uniformes a tiempo; su influencia es alta. Operarias: esperan menos horas extra; participarán en la prueba del nuevo método de trabajo.”',
    'La respuesta debe indicar al menos un grupo y lo que espera de la mejora.'
),

-- 3.1 Metodología del diagnóstico (nodo 121)
(121,
    '¿Qué enfoque y qué técnicas usará para el diagnóstico?',
    'Indique si el diagnóstico será cuantitativo, cualitativo o mixto, y las técnicas que usará (revisión de registros, observación, entrevistas, encuestas o medición de tiempos), con lo que busca obtener con cada una.',
    '“Enfoque mixto: se revisarán los registros de control de calidad, se observará el trabajo en la línea de costura y se entrevistará al jefe de planta y a la inspectora de calidad.”',
    'La respuesta debe indicar el enfoque y al menos una técnica con lo que se busca obtener con ella.'
),
(121,
    '¿De qué fuentes y de qué periodo obtendrá los datos, y a quiénes consultará?',
    'Indique los registros o documentos que revisará y el periodo que cubren, y las personas que consultará: cuántas son y cómo las eligió. Mencione cómo protegerá la confidencialidad de la información.',
    '“Registros de control de calidad de enero a junio; observación de las 12 operarias de costura durante dos semanas; entrevistas al jefe de planta y a la inspectora. Los nombres de las operarias no se publicarán.”',
    'La respuesta debe indicar al menos una fuente con su periodo y a quiénes se consultará.'
),

-- 3.2 Instrumentos y validación (nodo 122)
(122,
    '¿Qué instrumentos usará y qué mide cada uno?',
    'Mencione los instrumentos (cuestionario, guía de entrevista, ficha de observación o formato de registro) y qué variable o indicador mide cada uno. Puede adjuntarlos.',
    '“Ficha de observación de defectos por tipo y por operaria; guía de entrevista al jefe de planta sobre el mantenimiento de las máquinas.”',
    'La respuesta debe mencionar al menos un instrumento y lo que mide.'
),
(122,
    '¿Cómo validó los instrumentos?',
    'Indique cómo comprobó que los instrumentos miden lo que deben (juicio de expertos, prueba piloto u otro método), quién participó y qué ajustes hizo.',
    '“La ficha de observación se probó durante dos días en la línea de costura y se agregó la categoría “ojal mal hecho”, que no estaba prevista.”',
    'La respuesta debe indicar el método de validación de al menos un instrumento. No presente como validado un instrumento que no se probó.'
),

-- 3.3 Análisis del entorno (PESTEL) (nodo 123)
(123,
    '¿Qué factores externos influyen en el problema o en la mejora?',
    'Revise los factores políticos, económicos, sociales, tecnológicos, ambientales y legales, y mencione solo los que influyen en el problema o en la mejora, explicando cómo. Indique la fuente de cada dato externo.',
    '“Legal: la normativa de seguridad y salud en el trabajo exige mantener las máquinas en buen estado. Económico: el precio de las telas subió en el último año, lo que encarece cada prenda reprocesada.”',
    'La respuesta debe mencionar al menos un factor externo y cómo influye. Los datos externos deben tener fuente; sin ella, el factor se menciona sin cifras. No invente normas.'
),
(123,
    '¿Qué oportunidades y amenazas se derivan de esos factores?',
    'Clasifique los factores identificados en oportunidades (favorecen la mejora) y amenazas (la dificultan o agravan el problema).',
    '“Oportunidad: existen programas públicos de capacitación técnica gratuita para el sector confección. Amenaza: el alza del precio de las telas aumenta el costo de cada reproceso.”',
    'La respuesta debe indicar al menos una oportunidad o una amenaza derivada de los factores externos.'
),

-- 3.4 Benchmarking y competencia (nodo 124)
(124,
    '¿Con qué empresas o referentes compara el desempeño de la empresa y en qué indicadores?',
    'Mencione los competidores o referentes del sector con los que se compara y los indicadores de la comparación (calidad, tiempos, precios o cumplimiento), con la fuente de cada dato.',
    '“Según la entrevista al jefe de planta, otro taller de la ciudad que también provee a colegios reporta menos de 5 % de prendas reprocesadas, frente al 12 % de la empresa.”',
    'La respuesta debe indicar al menos un referente y un indicador comparado, con su fuente. No invente datos de otras empresas.'
),
(124,
    '¿Qué buenas prácticas de esos referentes podría adaptar la empresa?',
    'Indique las prácticas de los referentes que explican su mejor desempeño y que la empresa podría adaptar a su realidad.',
    '“El taller de referencia realiza mantenimiento preventivo semanal de sus máquinas y revisa las prendas en cada etapa, no solo al final.”',
    'La respuesta debe mencionar al menos una práctica relacionada con el problema.'
),

-- 3.5.1 Perspectiva financiera (nodo 126)
(126,
    '¿Qué resultados económicos muestran el efecto del problema?',
    'Indique los datos económicos relacionados con el problema: ventas, costos, horas extra, penalidades o pérdidas, con su periodo y su fuente. Si la empresa no comparte sus estados financieros, use los registros del área.',
    '“De enero a junio se pagaron 240 horas extra en costura por reprocesos, a S/ 10 la hora (planilla de la empresa), es decir, S/ 2 400.”',
    'La respuesta debe indicar al menos un dato económico con su periodo y su fuente. Si es el resultado de una operación, se escribe la operación para que el sistema la calcule.'
),

-- 3.5.2 Perspectiva de clientes (nodo 127)
(127,
    '¿Qué muestran los reclamos, la satisfacción o la retención de los clientes?',
    'Indique los reclamos, encuestas de satisfacción, devoluciones o pérdida de clientes relacionados con el problema, con su número, periodo y fuente.',
    '“De enero a junio se registraron 9 reclamos de colegios por entregas tardías; dos colegios advirtieron que evaluarán otro proveedor el próximo año.”',
    'La respuesta debe indicar al menos un dato de los clientes con su periodo y su fuente.'
),

-- 3.5.3 Perspectiva de procesos (nodo 128)
(128,
    '¿Cómo funciona hoy el proceso y dónde se presentan los errores, demoras o cuellos de botella?',
    'Describa las etapas del proceso tal como se realizan hoy y señale en cuáles se producen los errores, las esperas o las acumulaciones de trabajo.',
    '“Las piezas cortadas pasan a costura y luego a acabado; la inspección se hace solo al final, por lo que los defectos se descubren cuando la prenda ya está terminada.”',
    'La respuesta debe describir las etapas del proceso e indicar al menos un punto donde se presenta el problema.'
),
(128,
    '¿Qué tiempos, volúmenes y tasas de error tiene el proceso?',
    'Indique las cifras del proceso: producción por periodo, tiempo por unidad o por pedido, porcentaje de errores o reprocesos y tiempos de espera, con su periodo y su fuente.',
    '“Se produjeron 12 000 prendas de enero a junio; 1 450 se reprocesaron (registro de control de calidad); cada reproceso toma en promedio 10 minutos.”',
    'La respuesta debe indicar al menos una cifra del proceso con su periodo y su fuente.'
),

-- 3.5.4 Perspectiva de capacidades (nodo 129)
(129,
    '¿Con qué personas, competencias, tecnología e infraestructura cuenta el área?',
    'Describa el personal del área (cantidad, experiencia y capacitación), las máquinas o sistemas que usa (cantidad, antigüedad y estado) y las condiciones del espacio de trabajo, en lo que se relaciona con el problema.',
    '“De las 12 operarias, 4 tienen menos de seis meses en la empresa y no recibieron capacitación formal; las 14 máquinas de costura tienen en promedio ocho años y no tienen un programa de mantenimiento.”',
    'La respuesta debe indicar al menos una capacidad o limitación del área relacionada con el problema.'
),

-- 3.6 Matriz FODA (nodo 130)
(130,
    '¿Cuáles son las fortalezas, debilidades, oportunidades y amenazas relacionadas con el problema?',
    'Mencione las fortalezas y debilidades (internas, del diagnóstico interno) y las oportunidades y amenazas (externas, del análisis del entorno) que se relacionan con el problema. Incluya solo factores que el diagnóstico haya mostrado.',
    '“Fortaleza: clientes fijos con contratos anuales. Debilidad: no hay mantenimiento preventivo de las máquinas. Oportunidad: capacitación técnica gratuita para el sector. Amenaza: alza del precio de las telas.”',
    'La respuesta debe mencionar al menos una fortaleza, una debilidad, una oportunidad y una amenaza. Cada factor debe estar respaldado por lo registrado en el diagnóstico.'
),

-- 3.7 Línea base (nodo 131)
(131,
    '¿Qué indicadores medirán el problema y cómo se calcula cada uno?',
    'Defina los indicadores que muestran el problema: nombre, fórmula, fuente de los datos, frecuencia de medición y responsable. Estos indicadores se usarán para fijar las metas y para el monitoreo.',
    '“Porcentaje de prendas reprocesadas = prendas reprocesadas / prendas producidas × 100 (registro de control de calidad, mensual, responsable: inspectora). Porcentaje de pedidos a tiempo = pedidos entregados a tiempo / pedidos entregados × 100 (registro de despachos, mensual, responsable: jefe de planta).”',
    'La respuesta debe definir al menos un indicador con su fórmula y su fuente.'
),
(131,
    '¿Cuál es el valor actual de cada indicador y de qué periodo proviene?',
    'Indique el valor actual de cada indicador, el periodo de medición y los datos con que se calculó.',
    '“Prendas reprocesadas: 1 450 de 12 000 de enero a junio, es decir, 12 %. Pedidos a tiempo: 41 de 50 en el mismo periodo, es decir, 82 %.”',
    'La respuesta debe indicar el valor actual de al menos un indicador, con su periodo y los datos de su cálculo. Si es el resultado de una operación, se escribe la operación para que el sistema la calcule.'
),

-- 4.1 Proceso crítico (nodo 133)
(133,
    '¿Qué proceso se intervendrá y por qué es el crítico?',
    'Indique el proceso o la etapa en que se concentrará la mejora y justifique la elección con los hallazgos del diagnóstico (dónde se originan más errores, costos o reclamos).',
    '“Se intervendrá el proceso de costura, porque allí se originan los defectos que explican el 12 % de prendas reprocesadas y las entregas tardías.”',
    'La respuesta debe indicar el proceso que se intervendrá y justificarlo con al menos un hallazgo del diagnóstico.'
),

-- 4.2 Formulación del problema (nodo 134)
(134,
    '¿Cuál es el problema central, expresado como una brecha medible?',
    'Exprese el problema como la diferencia entre el valor actual de un indicador de la línea base y un valor de referencia (lo esperado por la empresa, lo que logran otras empresas o lo que exige el cliente), en un área y periodo definidos.',
    '“En el proceso de costura, el 12 % de las prendas se reprocesa, frente a menos del 5 % que logra el taller de referencia.”',
    'La respuesta debe indicar el valor actual y el valor de referencia de un indicador. El valor actual debe coincidir con la línea base.'
),
(134,
    '¿Cuál es la pregunta que guía el estudio?',
    'Formule la pregunta principal del estudio, coherente con el problema y con el objetivo general.',
    '“¿Cómo reducir el porcentaje de prendas reprocesadas en el proceso de costura de Confecciones Rosales S.A.C.?”',
    'La respuesta debe plantear una pregunta coherente con el problema central y con el objetivo general.'
),

-- 4.3 Efectos y consecuencias (nodo 135)
(135,
    '¿Qué efectos tiene el problema en los tiempos, la calidad, los clientes, el personal o la seguridad?',
    'Describa los efectos del problema y, si los tiene, los datos que los muestran. Los costos en dinero se calculan en el capítulo VI.',
    '“Los reprocesos retrasan las entregas a los colegios, obligan a trabajar horas extra en temporada alta y generan desgaste en las operarias.”',
    'La respuesta debe describir al menos un efecto del problema. Las cifras deben provenir del diagnóstico.'
),

-- 4.4 Análisis de causas (Ishikawa) (nodo 136)
(136,
    '¿Qué causas posibles identifica en cada categoría del diagrama?',
    'Organice las causas posibles del problema en las categorías del diagrama de Ishikawa: método, mano de obra, máquinas, materiales, medición y entorno. Incluya solo las categorías en que encontró causas. Puede adjuntar el diagrama.',
    '“Máquinas: falta de mantenimiento preventivo. Método: no existe una instrucción estándar de costura. Mano de obra: operarias nuevas sin capacitación. Medición: la inspección se hace solo al final.”',
    'La respuesta debe mencionar causas en al menos dos categorías.'
),
(136,
    '¿Qué evidencia respalda cada causa?',
    'Para cada causa, indique qué la respalda: un dato del diagnóstico, una observación o una entrevista.',
    '“La falta de mantenimiento se confirmó en la entrevista al jefe de planta; la falta de capacitación, en el registro del personal (4 operarias con menos de seis meses).”',
    'La respuesta debe relacionar al menos una causa con su evidencia. Una causa sin evidencia se presenta como hipótesis.'
),

-- 4.5 Cinco porqués (nodo 137)
(137,
    '¿Cuál es la causa raíz del problema al preguntar «por qué» sucesivamente?',
    'Parta del problema y pregunte «¿por qué?» hasta llegar a una causa que la empresa pueda controlar. Escriba cada nivel.',
    '“Las costuras salen torcidas → porque las máquinas se desajustan → porque no se revisan con regularidad → porque no hay un programa de mantenimiento → porque nadie tiene asignada esa responsabilidad.”',
    'La respuesta debe mostrar la cadena de porqués y terminar en una causa que la empresa pueda controlar.'
),

-- 4.6 Análisis de Pareto (nodo 138)
(138,
    '¿Cuántas veces ocurrió cada tipo de defecto o problema en el periodo analizado?',
    'Indique la frecuencia (o el costo) de cada tipo de defecto, reclamo o problema, con el periodo y la fuente. El sistema calculará los porcentajes y el acumulado.',
    '“De enero a junio (registro de control de calidad): costura torcida, 620; puntadas sueltas, 410; ojales mal hechos, 230; medidas incorrectas, 120; otros, 70.”',
    'La respuesta debe indicar la frecuencia o el costo de al menos tres tipos, con su periodo y su fuente. Si la suma es el total de casos, debe coincidir con el diagnóstico.'
),
(138,
    '¿Qué tipos concentran la mayor parte de los casos?',
    'Indique los tipos que, sumados, explican cerca del 80 % de los casos o del costo, y por qué la mejora debe enfocarse en ellos.',
    '“Costura torcida y puntadas sueltas suman 1 030 de 1 450 casos (71 %); con los ojales llegan a 1 260 (87 %). La mejora se enfocará en esos tres tipos.”',
    'La respuesta debe indicar los tipos principales con su porcentaje acumulado, calculado con las frecuencias registradas.'
),

-- 4.7 Árbol del problema (nodo 139)
(139,
    '¿Cómo se relacionan el problema central, sus causas y sus efectos?',
    'Organice el problema central con sus causas (debajo) y sus efectos (arriba), usando lo registrado en el análisis de causas y en los efectos. Puede adjuntar el diagrama.',
    '“Problema central: alto porcentaje de prendas reprocesadas en costura. Causas: falta de mantenimiento, ausencia de instrucción estándar, operarias sin capacitación. Efectos: entregas tardías, horas extra, reclamos de los colegios.”',
    'La respuesta debe relacionar el problema central con al menos una causa y un efecto ya registrados.'
),

-- 4.8 Priorización de causas (nodo 140)
(140,
    '¿Con qué criterios y pesos priorizará las causas?',
    'Indique los criterios para comparar las causas (por ejemplo, impacto en el problema, frecuencia, costo de solución y control de la empresa) y el peso de cada uno. La suma de los pesos debe ser 100 %.',
    '“Impacto en los defectos: 40 %; frecuencia: 30 %; control de la empresa: 20 %; costo de solución: 10 %.”',
    'La respuesta debe indicar al menos dos criterios con su peso, y los pesos deben sumar 100 %.'
),
(140,
    '¿Qué causas resultan prioritarias?',
    'Califique cada causa en cada criterio (por ejemplo, de 1 a 5) e indique las causas con mayor puntaje ponderado, que serán las que atienda la propuesta. Deben ser causas que la empresa pueda controlar.',
    '“Las causas con mayor puntaje son la falta de mantenimiento preventivo y la ausencia de una instrucción estándar de costura; ambas dependen de la empresa.”',
    'La respuesta debe indicar las causas prioritarias y cómo se obtuvieron sus puntajes. Si son el resultado de una operación, se escribe la operación para que el sistema la calcule.'
),

-- 5.1 Metas de la mejora (nodo 142)
(142,
    '¿Qué meta y qué plazo tendrá cada indicador de la línea base?',
    'Para cada indicador de la línea base, indique su valor actual, el valor que se espera alcanzar con la mejora y en qué plazo. Las metas deben ser realistas frente a la referencia del problema.',
    '“Prendas reprocesadas: de 12 % a 5 % en seis meses. Pedidos a tiempo: de 82 % a 95 % en la siguiente temporada escolar.”',
    'La respuesta debe indicar, para al menos un indicador, el valor actual, la meta y el plazo. El valor actual debe coincidir con la línea base.'
),

-- 5.2 Alternativas de solución (nodo 143)
(143,
    '¿Qué alternativas de solución evaluó?',
    'Mencione al menos dos alternativas para atender las causas priorizadas, e incluya la opción de no intervenir como punto de comparación. Describa brevemente cada una.',
    '“A: programa de mantenimiento preventivo, instrucción estándar de costura y capacitación de las operarias. B: compra de cuatro máquinas nuevas. C: no intervenir.”',
    'La respuesta debe mencionar al menos dos alternativas, además de la opción de no intervenir.'
),
(143,
    '¿Con qué criterios comparó las alternativas y cuál eligió?',
    'Compare las alternativas con criterios como costo, efecto sobre las causas priorizadas, plazo de implementación y facilidad de aplicación, e indique cuál eligió y por qué.',
    '“Se eligió la alternativa A: ataca las dos causas prioritarias, cuesta menos que comprar máquinas y puede aplicarse antes de la temporada escolar.”',
    'La respuesta debe indicar los criterios de comparación y la alternativa elegida con su justificación.'
),

-- 5.3 Descripción de la solución (nodo 144)
(144,
    '¿En qué consiste la solución y cuáles son sus componentes?',
    'Explique en qué consiste la propuesta, sus partes principales y cómo funcionará en la práctica.',
    '“La propuesta tiene cuatro partes: un programa semanal de mantenimiento preventivo de las máquinas, una hoja de instrucción estándar para cada tipo de costura, un punto de inspección a mitad de la línea y la capacitación de las operarias nuevas.”',
    'La respuesta debe describir la solución y sus partes principales.'
),
(144,
    '¿Qué causa priorizada atiende cada componente?',
    'Relacione cada componente de la solución con la causa priorizada que atiende. Cada causa priorizada debe estar cubierta por al menos un componente.',
    '“El mantenimiento preventivo atiende el desajuste de las máquinas; la instrucción estándar y la capacitación atienden la falta de método; la inspección en proceso detecta los defectos antes de terminar la prenda.”',
    'La respuesta debe relacionar cada componente con una causa priorizada en el capítulo IV.'
),

-- 5.4 Proceso actual y propuesto (AS-IS y TO-BE) (nodo 145)
(145,
    '¿Cómo cambia el proceso con la propuesta?',
    'Compare el proceso actual con el proceso propuesto: qué etapas se agregan, se eliminan o se modifican, y qué cambio medible se espera en cada una. Puede adjuntar los diagramas de ambos procesos.',
    '“Actual: corte, costura, acabado e inspección final. Propuesto: revisión semanal de máquinas, corte, costura con hoja de instrucción, inspección a mitad de la línea, acabado e inspección final. Se espera detectar los defectos antes del acabado y reducir los reprocesos.”',
    'La respuesta debe describir el proceso actual y el propuesto e indicar al menos un cambio entre ambos.'
),

-- 5.5.1 Componente operativo (nodo 147)
(147,
    '¿Qué procedimientos y estándares de trabajo se establecerán?',
    'Indique los procedimientos, instrucciones o estándares que se crearán o cambiarán, y qué debe hacerse en cada uno.',
    '“Procedimiento de mantenimiento preventivo semanal (limpieza, lubricación y ajuste de tensión de cada máquina) e instrucción estándar para cada tipo de costura, con fotos de una costura correcta.”',
    'La respuesta debe indicar al menos un procedimiento o estándar y su contenido principal.'
),
(147,
    '¿Quién será responsable y qué registros y controles se usarán?',
    'Indique quién ejecutará y quién supervisará cada procedimiento, y con qué registros o formatos se controlará su cumplimiento.',
    '“El mecánico de planta hará el mantenimiento y lo anotará en una ficha por máquina; el jefe de planta la revisará cada viernes. La inspectora registrará los defectos por tipo en el punto de inspección intermedio.”',
    'La respuesta debe indicar al menos un responsable y un registro o control. Los responsables deben ser puestos de la empresa.'
),

-- 5.5.2 Componente tecnológico (nodo 148)
(148,
    '¿Qué herramienta, sistema o equipo se usará y qué requisitos tiene?',
    'Describa la herramienta, el sistema o el equipo, para qué se usará, sus requisitos (compra, instalación, capacitación o integración con lo existente) y quién le dará soporte.',
    '“Se usará una hoja de cálculo compartida, llenada desde una tablet en el punto de inspección, para registrar los defectos por tipo y obtener el porcentaje de reprocesos cada semana; la administradora le dará soporte.”',
    'La respuesta debe indicar la herramienta y para qué se usará. Su costo se registra en el presupuesto del capítulo VI.'
),

-- 5.5.3 Componente comercial o de clientes (nodo 149)
(149,
    '¿Qué cambiará en la oferta, los canales o la atención a los clientes?',
    'Indique los cambios para los clientes: comunicación, seguimiento de pedidos, plazos, atención de reclamos u otros, y cómo se relacionan con el problema.',
    '“Se enviará a cada colegio un cronograma de entregas y un aviso semanal del avance de su pedido, y los reclamos se atenderán en un máximo de dos días.”',
    'La respuesta debe indicar al menos un cambio para los clientes relacionado con el problema.'
),

-- 5.6 Gestión de riesgos (nodo 150)
(150,
    '¿Qué riesgos podrían impedir que la mejora logre sus metas?',
    'Mencione los riesgos de la implementación (resistencia del personal, falta de recursos, demoras o fallas técnicas) y, para cada uno, su probabilidad (alta, media o baja) y su impacto.',
    '“Resistencia de las operarias al nuevo método (probabilidad media, impacto alto); falta de repuestos para las máquinas antiguas (probabilidad media, impacto medio); falta de tiempo para capacitar en temporada alta (probabilidad alta, impacto medio).”',
    'La respuesta debe mencionar al menos dos riesgos con su probabilidad e impacto.'
),
(150,
    '¿Qué acciones de prevención y contingencia aplicará y quién será responsable?',
    'Para cada riesgo, indique qué se hará para evitarlo (prevención), qué se hará si ocurre (contingencia) y quién será el responsable.',
    '“Resistencia del personal: involucrar a las operarias en la prueba del método (prevención) y reforzar la capacitación con las que tengan dificultades (contingencia); responsable: jefe de planta.”',
    'La respuesta debe indicar al menos una acción y un responsable para un riesgo identificado. Las acciones deben ser realizables por la empresa.'
),

-- 6.1 Presupuesto de implementación (nodo 152)
(152,
    '¿Qué inversión requiere la mejora y cuánto cuesta cada elemento?',
    'Mencione los elementos necesarios para implementar la mejora (equipos, repuestos, herramientas, capacitación, consultoría o elaboración de formatos), con su costo y su fuente (cotización, proforma o tarifa).',
    '“Herramientas y repuestos iniciales para las máquinas: S/ 1 800 (cotización de un proveedor de repuestos); capacitación externa de las operarias: S/ 1 200 (propuesta del instituto); elaboración de instrucciones y formatos: S/ 300.”',
    'La respuesta debe indicar el costo de los elementos principales con su fuente o como estimación del tesista.'
),
(152,
    '¿Qué costos recurrentes y qué contingencia tendrá la mejora?',
    'Indique los costos que se repetirán mientras funcione la mejora (por mes o por año) y el monto o porcentaje de contingencia para imprevistos.',
    '“Repuestos y lubricantes para el mantenimiento: S/ 150 al mes. Contingencia: 10 % de la inversión inicial.”',
    'La respuesta debe indicar los costos recurrentes con su periodo y la contingencia, o señalar que no los habrá.'
),

-- 6.2 Costos actuales del problema (nodo 153)
(153,
    '¿Cuánto le cuesta hoy el problema a la empresa?',
    'Calcule el costo del problema por año con datos del diagnóstico: horas extra, materiales desperdiciados, retrabajos, penalidades, ventas perdidas u otros. Indique la fuente de cada dato y cómo lo calculó.',
    '“Horas extra por reprocesos: 480 horas al año a S/ 10 (planilla); materiales de 2 900 prendas reprocesadas a S/ 1 por prenda (registro de almacén); penalidades por entregas tardías: S/ 1 500 al año (contratos con colegios).”',
    'La respuesta debe indicar al menos un costo con su cálculo y su fuente. Las cifras deben coincidir con el diagnóstico. Si es el resultado de una operación, se escribe la operación para que el sistema la calcule.'
),

-- 6.3 Beneficios esperados (nodo 154)
(154,
    '¿Qué ahorros o ingresos adicionales generará la mejora cada año?',
    'Estime los beneficios en dinero al alcanzar las metas: costos del problema que se evitan, ingresos adicionales o ventas que se conservan. Indique cómo los calculó a partir de los costos actuales y de las metas.',
    '“Al bajar los reprocesos de 12 % a 5 % de 24 000 prendas al año, se evitan 1 700 reprocesos: 283 horas extra (S/ 2 833) y S/ 1 700 en materiales; además, se evitan las penalidades de S/ 1 500.”',
    'La respuesta debe indicar al menos un beneficio en dinero con su cálculo, a partir de los costos actuales y de las metas. Si es el resultado de una operación, se escribe la operación para que el sistema la calcule.'
),
(154,
    '¿Qué beneficios no monetarios traerá la mejora?',
    'Mencione los beneficios que no se expresan en dinero: satisfacción de los clientes, clima laboral, seguridad, imagen de la empresa u otros.',
    '“Mayor confianza de los colegios, menos desgaste de las operarias en temporada alta y mejor imagen de la empresa como proveedor puntual.”',
    'La respuesta debe mencionar al menos un beneficio no monetario.'
),

-- 6.4 Flujo incremental (nodo 155)
(155,
    '¿Qué flujo incremental tendrá la mejora en cada periodo?',
    'Presente por periodo la diferencia entre la situación con mejora y sin mejora: la inversión en el periodo 0, y en los periodos siguientes los beneficios menos los costos recurrentes. Puede ser una propuesta del sistema a partir de los datos registrados.',
    '“Año 0: −S/ 3 630 (inversión con contingencia). Años 1 y 2: beneficios de S/ 6 033 menos costos recurrentes de S/ 1 800, es decir, S/ 4 233 por año.”',
    'La respuesta debe presentar el flujo por periodo, coherente con el presupuesto y los beneficios registrados.'
),

-- 6.5 Indicadores de rentabilidad (nodo 156)
(156,
    '¿Qué relación beneficio-costo, retorno sobre la inversión y periodo de recuperación tiene la mejora?',
    'Calcule los indicadores con el flujo incremental: relación beneficio-costo, retorno sobre la inversión y periodo de recuperación. En una entidad pública o sin fines de lucro, evalúe el costo por resultado logrado (costo-efectividad). Puede ser una propuesta del sistema.',
    '“Con beneficios de S/ 6 033 y costos de S/ 5 430 en el primer año (inversión más costos recurrentes), la relación beneficio-costo es mayor que 1 y la inversión se recupera en menos de un año.”',
    'La respuesta debe presentar al menos un indicador calculado con los datos registrados y su interpretación.'
),

-- 6.6 VAN y TIR (nodo 157)
(157,
    '¿Qué tasa de descuento y qué horizonte usará para evaluar la mejora?',
    'Indique la tasa con la que descontará los flujos (el costo de oportunidad de la empresa o la tasa de su financiamiento), cómo la obtuvo y cuántos periodos evaluará. Debe ser un solo valor, no un rango. El sistema calculará el VAN y la TIR con el flujo incremental.',
    '“Tasa de 12 % anual, que es lo que la empresa obtendría en un depósito a plazo más una prima por riesgo; horizonte de dos años.”',
    'La respuesta debe indicar la tasa como un solo valor, cómo se obtuvo y el horizonte.'
),

-- 6.7 Escenarios (nodo 158)
(158,
    '¿Qué supuestos tendrá cada escenario y cuál es la variable crítica?',
    'Indique cómo cambian las variables principales en los escenarios pesimista, probable y optimista (el probable usa los datos registrados), y cuál es la variable que más afecta el resultado. El sistema calculará los resultados de cada escenario.',
    '“Pesimista: los reprocesos solo bajan a 8 %. Probable: bajan a 5 %. Optimista: bajan a 4 %. La variable crítica es el porcentaje de reprocesos que se logre.”',
    'La respuesta debe indicar los supuestos de al menos el escenario pesimista y el optimista, y la variable crítica.'
),

-- 6.8 Viabilidad integral (nodo 159)
(159,
    '¿Es técnica, operativa, legal y organizacionalmente viable la mejora?',
    'Explique si la empresa tiene o puede conseguir lo necesario para implementar la mejora: recursos técnicos, personal y competencias, cumplimiento de las normas aplicables y apoyo de la dirección.',
    '“Técnicamente es viable porque las máquinas pueden repararse y hay repuestos en la ciudad; operativamente, el mecánico de planta puede asumir el mantenimiento; la gerencia aprobó la propuesta y la mejora ayuda a cumplir la normativa de seguridad en el trabajo.”',
    'La respuesta debe evaluar al menos la viabilidad técnica y la operativa, con su sustento.'
),
(159,
    '¿Qué conclusión de viabilidad obtiene?',
    'Integre los resultados económicos (indicadores de rentabilidad y, si los hay, VAN, TIR y escenarios) con la viabilidad técnica, operativa, legal y organizacional para concluir si conviene implementar la mejora y en qué condiciones dejaría de convenir.',
    '“La mejora es viable: es técnica y operativamente posible, la relación beneficio-costo es mayor que 1 y la inversión se recupera en menos de un año. Dejaría de convenir si los reprocesos no bajan del 10 %.”',
    'La respuesta debe dar una conclusión de viabilidad sustentada en los resultados calculados. No debe afirmar la viabilidad sin esos resultados.'
),

-- 7.1 Plan de acción (nodo 161)
(161,
    '¿Cómo se desplegará la mejora: de una vez, por fases o con un piloto?',
    'Indique la forma de implementar la mejora y por qué la eligió (por ejemplo, empezar en una línea y luego extenderla a toda el área).',
    '“Se probará primero en una de las dos líneas de costura durante un mes y, si se alcanzan los resultados esperados, se extenderá a toda el área.”',
    'La respuesta debe indicar la forma de despliegue y su justificación.'
),
(161,
    '¿Qué actividades se realizarán y quién será responsable de cada una?',
    'Mencione las actividades para poner en marcha la mejora, con su entregable, los recursos que necesita, su costo y el responsable (quién la ejecuta y quién la aprueba).',
    '“Elaborar las instrucciones de costura (entregable: 5 hojas de instrucción; responsable: jefe de planta; aprueba: gerencia). Realizar el mantenimiento inicial de las 14 máquinas (responsable: mecánico de planta; costo: S/ 1 800 en repuestos).”',
    'La respuesta debe indicar al menos dos actividades con su responsable. Los costos deben coincidir con el presupuesto y los responsables deben ser puestos de la empresa.'
),

-- 7.2 Cronograma (Gantt) (nodo 162)
(162,
    '¿En qué orden y en cuánto tiempo se realizará cada actividad?',
    'Indique la duración de cada actividad, cuáles dependen de otras y los hitos principales. Con esto se arma el diagrama de Gantt; puede adjuntarlo.',
    '“Semanas 1 y 2: instrucciones de costura y compra de repuestos. Semanas 2 y 3: mantenimiento inicial (después de recibir los repuestos). Semanas 3 y 4: capacitación. Semanas 5 a 8: piloto en una línea. Mes 3: extensión a toda el área.”',
    'La respuesta debe indicar el orden y la duración de las actividades principales, coherentes con el plan de acción.'
),

-- 7.3 Capacitación y desarrollo del personal (nodo 163)
(163,
    '¿Qué capacitación recibirá cada grupo de personal?',
    'Para cada grupo (operarios, supervisores u otros), indique las competencias que le faltan, los temas, el método (taller, práctica en el puesto o curso), la duración, quién la dará y su costo.',
    '“Operarias nuevas: técnica de costura y uso de la hoja de instrucción, en un taller práctico de 12 horas dictado por el instituto (S/ 1 200). Mecánico: mantenimiento preventivo, con el proveedor de repuestos.”',
    'La respuesta debe indicar al menos un grupo, los temas y el método de la capacitación. Los costos deben coincidir con el presupuesto.'
),
(163,
    '¿Cómo se evaluará lo aprendido?',
    'Indique cómo comprobará que la capacitación mejoró el desempeño (prueba práctica, observación en el puesto o indicador de defectos por persona).',
    '“Cada operaria coserá una prenda de prueba revisada por la inspectora, y durante el mes siguiente se seguirá su porcentaje de defectos.”',
    'La respuesta debe indicar al menos una forma de evaluar lo aprendido.'
),

-- 7.4 Gestión del cambio y comunicación (nodo 164)
(164,
    '¿Qué resistencias al cambio prevé y cómo las gestionará?',
    'Indique qué grupos podrían resistirse a la mejora, por qué, y qué hará para lograr su participación.',
    '“Las operarias con más experiencia podrían ver la hoja de instrucción como un control innecesario; participarán en su elaboración y se reconocerá a la línea con menos defectos cada mes.”',
    'La respuesta debe indicar al menos una posible resistencia y la acción para gestionarla.'
),
(164,
    '¿Cómo y cuándo se comunicará la mejora a cada grupo?',
    'Para cada grupo (dirección, personal del área, otras áreas o clientes), indique el mensaje, el medio, el momento y quién lo comunicará.',
    '“Gerencia: informe del avance cada quince días (jefe de planta). Operarias: reunión de inicio y avisos semanales en la línea. Colegios: aviso del nuevo cronograma de entregas (área de ventas).”',
    'La respuesta debe indicar al menos un grupo con el mensaje y el medio de comunicación.'
),

-- 7.5 Piloto (nodo 165)
(165,
    '¿Cómo será la prueba piloto?',
    'Indique el alcance del piloto (área, línea o grupo), los participantes, la duración y los indicadores que se medirán.',
    '“El piloto se hará en la línea 1 de costura, con 6 operarias, durante cuatro semanas, midiendo cada semana el porcentaje de prendas reprocesadas.”',
    'La respuesta debe indicar el alcance, la duración y al menos un indicador del piloto.'
),
(165,
    '¿Qué resultados obtuvo el piloto y qué ajustes hará?',
    'Si el piloto ya se realizó, indique los resultados medidos frente a la línea base y los ajustes que hará antes de extender la mejora. Si aún no se realizó, indíquelo.',
    '“En la línea 1, los reprocesos bajaron de 12 % a 6,5 % en cuatro semanas. Se ajustará la hoja de instrucción de ojales, que seguía generando defectos.”',
    'La respuesta debe presentar los resultados medidos con su periodo, o indicar que el piloto aún no se realizó. No presente resultados que no se midieron.'
),

-- 7.6 Monitoreo e indicadores (nodo 166)
(166,
    '¿Cómo se hará el seguimiento de cada indicador?',
    'Para cada indicador de la línea base, indique la frecuencia de medición, el responsable, dónde se registrará y los rangos de alerta (por ejemplo, un semáforo verde, amarillo y rojo según la meta).',
    '“Porcentaje de prendas reprocesadas: medición semanal por la inspectora en la hoja de registro; verde hasta 5 %, amarillo de 5 % a 8 %, rojo más de 8 %.”',
    'La respuesta debe indicar, para al menos un indicador, la frecuencia, el responsable y los rangos de alerta. Los indicadores deben ser los de la línea base.'
),
(166,
    '¿Qué acciones correctivas se aplicarán si un indicador no alcanza su meta?',
    'Indique qué se hará cuando un indicador esté en alerta: quién analiza la causa, qué acción se toma y en qué plazo.',
    '“Si los reprocesos están en rojo dos semanas seguidas, el jefe de planta revisará con la inspectora el tipo de defecto más frecuente y ajustará la instrucción o el mantenimiento en un plazo de una semana.”',
    'La respuesta debe indicar al menos una acción correctiva con su responsable y su plazo.'
),

-- 7.7 Evaluación de resultados (nodo 167)
(167,
    '¿Cómo cambiaron los indicadores antes y después de la mejora?',
    'Compare el valor de cada indicador antes de la mejora (línea base) con el valor medido después, en periodos equivalentes, e indique si se alcanzó la meta.',
    '“Prendas reprocesadas: de 12 % (enero a junio) a 5,8 % (agosto a octubre); la meta de 5 % aún no se alcanza. Pedidos a tiempo: de 82 % a 94 %.”',
    'La respuesta debe comparar al menos un indicador antes y después, con sus periodos. Los valores de después deben haberse medido; no los estime.'
),
(167,
    '¿Qué beneficios reales se obtuvieron y qué lecciones deja la mejora?',
    'Indique los beneficios y costos reales frente a los estimados en el capítulo VI, las diferencias y lo que aprendió la empresa con la implementación.',
    '“Las horas extra bajaron a la mitad, algo menos de lo estimado, porque la capacitación se retrasó dos semanas. Lección: capacitar antes de la temporada alta.”',
    'La respuesta debe indicar al menos un beneficio real medido o una lección aprendida. No presente como real un beneficio estimado.'
),

-- 7.8 Estandarización y sostenibilidad (nodo 168)
(168,
    '¿Cómo se incorporará la mejora a los procedimientos de la empresa?',
    'Indique qué procedimientos, formatos o instrucciones quedarán como norma de trabajo, quién los aprueba y cómo se mantendrán actualizados.',
    '“La hoja de instrucción de costura y la ficha de mantenimiento quedarán como procedimientos aprobados por la gerencia; el jefe de planta los revisará cada seis meses.”',
    'La respuesta debe indicar al menos un procedimiento o formato que quedará como estándar y quién lo aprueba.'
),
(168,
    '¿Cómo se mantendrá la mejora en el tiempo?',
    'Explique cómo la empresa seguirá aplicando el ciclo de mejora continua (planificar, hacer, verificar y actuar): revisiones periódicas, nuevas metas o extensión a otras áreas.',
    '“Cada trimestre la gerencia revisará los indicadores con el jefe de planta; si se mantiene la meta, se aplicará el mismo método al área de acabado.”',
    'La respuesta debe indicar al menos una acción para mantener la mejora en el tiempo.'
),

-- 8 Conclusiones (nodo 169)
(169,
    '¿Qué conclusión responde a cada objetivo específico y qué resultado la sustenta?',
    'Empiece con la conclusión que responde al objetivo general y redacte luego una conclusión por cada objetivo específico registrado, en el mismo orden, sustentando cada una con el resultado del estudio que la respalda (cifra, cálculo o hallazgo).',
    '“En relación con el primer objetivo, el diagnóstico mostró que el 12 % de las prendas se reprocesaba. En relación con el segundo, las causas principales fueron la falta de mantenimiento preventivo y la ausencia de una instrucción estándar de costura.”',
    'Debe haber una conclusión por cada objetivo específico, sustentada con resultados del estudio. No debe incluir resultados que no estén en el estudio.'
),
(169,
    '¿Qué limitaciones tiene el estudio?',
    'Indique las limitaciones que el lector debe conocer: el alcance del diagnóstico, la información a la que no se tuvo acceso, los supuestos usados y los datos estimados.',
    '“El estudio se limitó al área de costura, y los costos se estimaron con los registros del área porque la empresa no compartió sus estados financieros completos.”',
    'Las limitaciones deben desprenderse del propio estudio (su alcance, sus supuestos o sus datos), sin inventar nuevas.'
),

-- 9 Recomendaciones (nodo 170)
(170,
    '¿Qué acciones se recomiendan a partir de las conclusiones, los riesgos y las limitaciones?',
    'Proponga acciones que se deriven de las conclusiones, de los riesgos y de las limitaciones del estudio. Si el estudio registra responsables (plan de acción), plazos (cronograma) o indicadores (monitoreo), inclúyalos; si no los registra, no los agregue.',
    '“Implementar el programa de mantenimiento preventivo antes de la próxima temporada escolar, a cargo del jefe de planta. Extender la inspección en proceso al área de acabado una vez alcanzada la meta en costura.”',
    'Cada recomendación debe derivarse de una conclusión, de un riesgo o de una limitación del estudio. No debe inventar responsables, plazos ni indicadores que no estén en el estudio.'
);

-- ==========================================================================
-- VARIABLES DEL PLAN DE NEGOCIO
-- Claves de los datos conocidos (assistantContextCatalog) que llena cada pregunta al guardarse.
-- El nodo de la pregunta es el dueño del dato: su respuesta aprobada reemplaza el valor registrado.
-- ==========================================================================
UPDATE questions SET question_variables = '["ubicacion_alcance"]' WHERE plan_node_id = 5 AND question_text = '¿En qué consiste su idea de negocio?';
UPDATE questions SET question_variables = '["producto_servicio"]' WHERE plan_node_id = 8 AND question_text = '¿Qué recibirá exactamente el cliente?';
UPDATE questions SET question_variables = '["segmento_clientes"]' WHERE plan_node_id = 10 AND question_text = '¿Cuál será su cliente principal al inicio?';
UPDATE questions SET question_variables = '["propuesta_valor"]' WHERE plan_node_id = 11 AND question_text = '¿Por qué un cliente elegiría su oferta en lugar de las alternativas?';
UPDATE questions SET question_variables = '["canal_venta_entrega"]' WHERE plan_node_id = 12 AND question_text = '¿Por qué canales llegará el negocio a sus clientes?';
UPDATE questions SET question_variables = '["nombre_negocio"]' WHERE plan_node_id = 20 AND question_text = '¿Cuáles son los datos de identificación de la empresa?';
UPDATE questions SET question_variables = '["competidores"]' WHERE plan_node_id = 42 AND question_text = '¿Quiénes son sus competidores directos e indirectos?';
UPDATE questions SET question_variables = '["precios_competencia"]' WHERE plan_node_id = 42 AND question_text = '¿Qué precios cobran sus competidores principales?';
UPDATE questions SET question_variables = '["resultados_encuesta"]' WHERE plan_node_id = 52 AND question_text = '¿Qué disposición de pago y frecuencia de compra mostraron los encuestados?';
UPDATE questions SET question_variables = '["mercado_potencial"]' WHERE plan_node_id = 53 AND question_text = '¿Cuál es el mercado potencial y de qué fuente proviene el dato?';
UPDATE questions SET question_variables = '["mercado_objetivo","demanda_estimada"]' WHERE plan_node_id = 53 AND question_text = '¿Qué porcentajes aplicará para obtener el mercado disponible, efectivo y objetivo?';
UPDATE questions SET question_variables = '["proyeccion_demanda"]' WHERE plan_node_id = 54 AND question_text = '¿Qué tasa de crecimiento usará para proyectar la demanda y de qué fuente proviene?';
UPDATE questions SET question_variables = '["proyeccion_demanda"]' WHERE plan_node_id = 54 AND question_text = '¿Qué participación de la demanda objetivo espera captar cada año?';
UPDATE questions SET question_variables = '["precio_o_tarifa"]' WHERE plan_node_id = 56 AND question_text = '¿Qué precio cobrará por cada producto o servicio?';
UPDATE questions SET question_variables = '["presupuesto_marketing"]' WHERE plan_node_id = 62 AND question_text = '¿Cuánto costará cada acción de marketing y con qué frecuencia se realizará?';
UPDATE questions SET question_variables = '["meta_ventas"]' WHERE plan_node_id = 63 AND question_text = '¿Cuál es su meta de ventas para el primer año y cómo la distribuirá por mes?';
UPDATE questions SET question_variables = '["insumos_por_unidad"]' WHERE plan_node_id = 66 AND question_text = '¿Qué insumos, materiales y tiempo requiere cada unidad o servicio?';
UPDATE questions SET question_variables = '["capacidad_operativa"]' WHERE plan_node_id = 68 AND question_text = '¿Cuánto puede producir o atender el negocio por día o por mes con sus recursos?';
UPDATE questions SET question_variables = '["vida_util_equipos"]' WHERE plan_node_id = 69 AND question_text = '¿Qué mantenimiento y vida útil tendrá cada equipo?';
UPDATE questions SET question_variables = '["costos_principales"]' WHERE plan_node_id = 90 AND question_text = '¿Qué costos operativos y logísticos tendrá el negocio cada mes?';
UPDATE questions SET question_variables = '["gastos_administrativos"]' WHERE plan_node_id = 90 AND question_text = '¿Qué gastos administrativos tendrá el negocio cada mes?';
UPDATE questions SET question_variables = '["remuneraciones"]' WHERE plan_node_id = 80 AND question_text = '¿Qué remuneración mensual tendrá cada puesto?';
UPDATE questions SET question_variables = '["remuneraciones"]' WHERE plan_node_id = 80 AND question_text = '¿Qué beneficios y aportes asumirá la empresa por cada trabajador?';
UPDATE questions SET question_variables = '["regimen_tributario"]' WHERE plan_node_id = 83 AND question_text = '¿En qué régimen tributario se acogerá el negocio y por qué?';
UPDATE questions SET question_variables = '["horizonte_evaluacion"]' WHERE plan_node_id = 87 AND question_text = '¿En qué horizonte y con qué periodicidad hará las proyecciones financieras?';
UPDATE questions SET question_variables = '["tasas_proyeccion"]' WHERE plan_node_id = 87 AND question_text = '¿Qué tasas usará en las proyecciones y de qué fuente proviene cada una?';
UPDATE questions SET question_variables = '["inversion_inicial"]' WHERE plan_node_id = 88 AND question_text = '¿Qué activos fijos e intangibles requiere y cuánto cuesta cada uno?';
UPDATE questions SET question_variables = '["inversion_inicial"]' WHERE plan_node_id = 88 AND question_text = '¿Qué gastos preoperativos tendrá y cuánto cuesta cada uno?';
UPDATE questions SET question_variables = '["financiamiento"]' WHERE plan_node_id = 89 AND question_text = '¿Cuánto aportarán los socios o titulares?';
UPDATE questions SET question_variables = '["financiamiento"]' WHERE plan_node_id = 89 AND question_text = '¿Qué financiamiento externo usará y con qué condiciones?';
UPDATE questions SET question_variables = '["costo_unitario"]' WHERE plan_node_id = 91 AND question_text = '¿Cuánto cuesta cada insumo que se usa en una unidad o servicio?';
UPDATE questions SET question_variables = '["punto_equilibrio"]' WHERE plan_node_id = 92 AND question_text = '¿Qué nivel de ventas necesita el negocio para cubrir sus costos?';
UPDATE questions SET question_variables = '["evaluacion_financiera"]' WHERE plan_node_id = 96 AND question_text = '¿Qué tasa de descuento usará para evaluar el proyecto y cómo la obtuvo?';

-- ==========================================================================
-- VARIABLES DEL PLAN DE MEJORA
-- Claves de los datos conocidos (assistantContextCatalog) que llena cada pregunta al guardarse.
-- El nodo de la pregunta es el dueño del dato: su respuesta aprobada reemplaza el valor registrado.
-- ==========================================================================
UPDATE questions SET question_variables = '["evidencias_disponibles"]' WHERE plan_node_id = 107 AND question_text = '¿Qué evidencia tiene de esa situación?';
UPDATE questions SET question_variables = '["alcance_estudio"]' WHERE plan_node_id = 109 AND question_text = '¿Qué área, proceso, sede y periodo abarcará el estudio?';
UPDATE questions SET question_variables = '["nombre_empresa","rubro_empresa"]' WHERE plan_node_id = 114 AND question_text = '¿Cuáles son los datos de identificación de la empresa?';
UPDATE questions SET question_variables = '["datos_del_proceso"]' WHERE plan_node_id = 128 AND question_text = '¿Qué tiempos, volúmenes y tasas de error tiene el proceso?';
UPDATE questions SET question_variables = '["indicador_linea_base"]' WHERE plan_node_id = 131 AND question_text = '¿Qué indicadores medirán el problema y cómo se calcula cada uno?';
UPDATE questions SET question_variables = '["indicador_linea_base"]' WHERE plan_node_id = 131 AND question_text = '¿Cuál es el valor actual de cada indicador y de qué periodo proviene?';
UPDATE questions SET question_variables = '["area_o_proceso_critico"]' WHERE plan_node_id = 133 AND question_text = '¿Qué proceso se intervendrá y por qué es el crítico?';
UPDATE questions SET question_variables = '["problema_central"]' WHERE plan_node_id = 134 AND question_text = '¿Cuál es el problema central, expresado como una brecha medible?';
UPDATE questions SET question_variables = '["consecuencias_visibles"]' WHERE plan_node_id = 135 AND question_text = '¿Qué efectos tiene el problema en los tiempos, la calidad, los clientes, el personal o la seguridad?';
UPDATE questions SET question_variables = '["causas_principales"]' WHERE plan_node_id = 140 AND question_text = '¿Qué causas resultan prioritarias?';
UPDATE questions SET question_variables = '["meta_de_mejora"]' WHERE plan_node_id = 142 AND question_text = '¿Qué meta y qué plazo tendrá cada indicador de la línea base?';
UPDATE questions SET question_variables = '["solucion_propuesta"]' WHERE plan_node_id = 144 AND question_text = '¿En qué consiste la solución y cuáles son sus componentes?';
UPDATE questions SET question_variables = '["inversion_de_la_mejora"]' WHERE plan_node_id = 152 AND question_text = '¿Qué inversión requiere la mejora y cuánto cuesta cada elemento?';
UPDATE questions SET question_variables = '["costos_recurrentes"]' WHERE plan_node_id = 152 AND question_text = '¿Qué costos recurrentes y qué contingencia tendrá la mejora?';
UPDATE questions SET question_variables = '["costo_actual_del_problema"]' WHERE plan_node_id = 153 AND question_text = '¿Cuánto le cuesta hoy el problema a la empresa?';
UPDATE questions SET question_variables = '["beneficio_esperado"]' WHERE plan_node_id = 154 AND question_text = '¿Qué ahorros o ingresos adicionales generará la mejora cada año?';
UPDATE questions SET question_variables = '["tasa_descuento"]' WHERE plan_node_id = 157 AND question_text = '¿Qué tasa de descuento y qué horizonte usará para evaluar la mejora?';
UPDATE questions SET question_variables = '["modalidad_implementacion"]' WHERE plan_node_id = 161 AND question_text = '¿Cómo se desplegará la mejora: de una vez, por fases o con un piloto?';

-- ==========================================================================
-- ROLES FINANCIEROS DEL PLAN DE NEGOCIO (motor de cálculo)
-- extrae: grupos de financial_data que la IA propone al aprobarse la respuesta (parametro:clave = un parámetro).
-- calcula: resultado del motor que la pregunta muestra; su respuesta se propone con ese resultado.
-- ==========================================================================
UPDATE questions SET financial_role = '{"extrae": ["producto", "parametro:precio_incluye_igv", "parametro:ventas_afectas_igv", "parametro:aumento_precio"]}' WHERE plan_node_id = 56 AND question_text = '¿Qué precio cobrará por cada producto o servicio?';
UPDATE questions SET financial_role = '{"extrae": ["promocion", "reparto", "parametro:ventas_credito", "parametro:dias_cobro", "parametro:detraccion_tasa", "parametro:ventas_detraccion"]}' WHERE plan_node_id = 56 AND question_text = '¿Qué descuentos o condiciones de pago aplicará?';
UPDATE questions SET financial_role = '{"extrae": ["promocion"]}' WHERE plan_node_id = 58 AND question_text = '¿Qué acciones de promoción realizará?';
UPDATE questions SET financial_role = '{"extrae": ["costo_fijo", "preoperativo"]}' WHERE plan_node_id = 62 AND question_text = '¿Cuánto costará cada acción de marketing y con qué frecuencia se realizará?';
UPDATE questions SET financial_role = '{"extrae":["venta"],"tabla":"pronostico_ventas"}' WHERE plan_node_id = 63 AND question_text = '¿Cuál es su meta de ventas para el primer año y cómo la distribuirá por mes?';
UPDATE questions SET financial_role = '{"extrae": ["insumo", "parametro:merma"]}' WHERE plan_node_id = 66 AND question_text = '¿Qué insumos, materiales y tiempo requiere cada unidad o servicio?';
UPDATE questions SET financial_role = '{"extrae": ["activo"]}' WHERE plan_node_id = 69 AND question_text = '¿Qué mantenimiento y vida útil tendrá cada equipo?';
UPDATE questions SET financial_role = '{"extrae": ["puesto"]}' WHERE plan_node_id = 80 AND question_text = '¿Qué remuneración mensual tendrá cada puesto?';
UPDATE questions SET financial_role = '{"extrae":["parametro:regimen_laboral","parametro:participacion_trabajadores","parametro:actividad"],"tabla":"planilla"}' WHERE plan_node_id = 80 AND question_text = '¿Qué beneficios y aportes asumirá la empresa por cada trabajador?';
UPDATE questions SET financial_role = '{"extrae": ["parametro:tipo_empresa", "parametro:reparto_utilidades"]}' WHERE plan_node_id = 81 AND question_text = '¿Qué tipo de empresa constituirá y por qué?';
UPDATE questions SET financial_role = '{"extrae": ["parametro:regimen_tributario", "parametro:ventas_afectas_igv"]}' WHERE plan_node_id = 83 AND question_text = '¿En qué régimen tributario se acogerá el negocio y por qué?';
UPDATE questions SET financial_role = '{"extrae": ["parametro:horizonte_anios"]}' WHERE plan_node_id = 87 AND question_text = '¿En qué horizonte y con qué periodicidad hará las proyecciones financieras?';
UPDATE questions SET financial_role = '{"extrae": ["parametro:crecimiento_ventas", "parametro:inflacion_costos", "parametro:regimen_tributario", "parametro:aumento_precio", "parametro:ventas_dolares", "parametro:compras_dolares", "parametro:variacion_tipo_cambio", "parametro:ventas_exportacion"]}' WHERE plan_node_id = 87 AND question_text = '¿Qué tasas usará en las proyecciones y de qué fuente proviene cada una?';
UPDATE questions SET financial_role = '{"extrae":["activo"],"tabla":"inversion_activos"}' WHERE plan_node_id = 88 AND question_text = '¿Qué activos fijos e intangibles requiere y cuánto cuesta cada uno?';
UPDATE questions SET financial_role = '{"extrae": ["preoperativo", "garantia"]}' WHERE plan_node_id = 88 AND question_text = '¿Qué gastos preoperativos tendrá y cuánto cuesta cada uno?';
UPDATE questions SET financial_role = '{"extrae": ["parametro:meses_capital_trabajo"]}' WHERE plan_node_id = 88 AND question_text = '¿Cuántos meses de gastos necesita cubrir antes de que las ventas sean suficientes?';
UPDATE questions SET financial_role = '{"extrae": ["aporte"]}' WHERE plan_node_id = 89 AND question_text = '¿Cuánto aportarán los socios o titulares?';
UPDATE questions SET financial_role = '{"extrae": ["prestamo"]}' WHERE plan_node_id = 89 AND question_text = '¿Qué financiamiento externo usará y con qué condiciones?';
UPDATE questions SET financial_role = '{"extrae": ["costo_fijo", "costo_variable", "comision"]}' WHERE plan_node_id = 90 AND question_text = '¿Qué costos operativos y logísticos tendrá el negocio cada mes?';
UPDATE questions SET financial_role = '{"extrae": ["costo_fijo"]}' WHERE plan_node_id = 90 AND question_text = '¿Qué gastos administrativos tendrá el negocio cada mes?';
UPDATE questions SET financial_role = '{"calcula": "clasificacion_costos"}' WHERE plan_node_id = 90 AND question_text = '¿Qué costos del negocio son fijos y cuáles son variables?';
UPDATE questions SET financial_role = '{"extrae": ["insumo", "parametro:merma"]}' WHERE plan_node_id = 91 AND question_text = '¿Cuánto cuesta cada insumo que se usa en una unidad o servicio?';
UPDATE questions SET financial_role = '{"extrae": ["parametro:compras_credito", "parametro:dias_pago"]}' WHERE plan_node_id = 73 AND question_text = '¿Qué proveedor abastecerá cada insumo principal y qué alternativa tiene?';
UPDATE questions SET financial_role = '{"extrae": ["inventario"]}' WHERE plan_node_id = 74 AND question_text = '¿Qué stock mínimo y de seguridad mantendrá?';
UPDATE questions SET financial_role = '{"calcula": "punto_equilibrio"}' WHERE plan_node_id = 92 AND question_text = '¿Qué nivel de ventas necesita el negocio para cubrir sus costos?';
UPDATE questions SET financial_role = '{"calcula": "estado_resultados"}' WHERE plan_node_id = 93 AND question_text = '¿Qué utilidad proyecta el negocio en cada año?';
UPDATE questions SET financial_role = '{"calcula": "flujo_caja"}' WHERE plan_node_id = 95 AND question_text = '¿Qué flujo de caja tendrá el negocio en cada periodo?';
UPDATE questions SET financial_role = '{"extrae": ["parametro:tipo_tasa", "parametro:costo_capital_propio", "parametro:capm_tasa_libre", "parametro:capm_beta", "parametro:capm_prima_mercado", "parametro:capm_riesgo_pais"]}' WHERE plan_node_id = 96 AND question_text = '¿Qué tasa de descuento usará para evaluar el proyecto y cómo la obtuvo?';
UPDATE questions SET financial_role = '{"calcula": "rentabilidad"}' WHERE plan_node_id = 96 AND question_text = '¿Qué VAN, TIR y periodo de recuperación tiene el proyecto?';
UPDATE questions SET financial_role = '{"calcula": "balance_general"}' WHERE plan_node_id = 94 AND question_text = '¿Cómo quedará la situación financiera del negocio al cierre de cada año?';
UPDATE questions SET financial_role = '{"calcula": "ratios"}' WHERE plan_node_id = 97 AND question_text = '¿Qué ratios financieros son relevantes para su negocio y qué resultados muestran?';
UPDATE questions SET financial_role = '{"extrae": ["parametro:escenario_pesimista_ventas", "parametro:escenario_pesimista_costos", "parametro:escenario_optimista_ventas", "parametro:escenario_optimista_costos"]}' WHERE plan_node_id = 99 AND question_text = '¿Qué supuestos tendrá cada escenario: pesimista, probable y optimista?';
UPDATE questions SET financial_role = '{"calcula": "escenarios"}' WHERE plan_node_id = 99 AND question_text = '¿Qué resultados obtiene el negocio en cada escenario?';
UPDATE questions SET financial_role = '{"calcula": "sensibilidad"}' WHERE plan_node_id = 99 AND question_text = '¿Cómo cambia el VAN si varían el precio, las ventas o los costos?';
UPDATE questions SET financial_role = '{"calcula": "viabilidad"}' WHERE plan_node_id = 100 AND question_text = '¿Qué conclusión obtiene sobre la viabilidad del negocio?';

-- Fase 3: mercado y operaciones (muestra, mercado, demanda, capacidad)
UPDATE questions SET financial_role = '{"extrae": ["parametro:poblacion"]}' WHERE plan_node_id = 50 AND question_text = '¿Cuál es la población de estudio y cuántos la conforman?';
UPDATE questions SET financial_role = '{"extrae": ["parametro:nivel_confianza", "parametro:margen_error", "parametro:proporcion"]}' WHERE plan_node_id = 50 AND question_text = '¿Qué nivel de confianza y margen de error usará para calcular la muestra?';
UPDATE questions SET financial_role = '{"calcula": "muestra"}' WHERE plan_node_id = 50 AND question_text = '¿Cuál es el tamaño de la muestra?';
UPDATE questions SET financial_role = '{"extrae": ["parametro:consumo_por_cliente"]}' WHERE plan_node_id = 52 AND question_text = '¿Qué disposición de pago y frecuencia de compra mostraron los encuestados?';
UPDATE questions SET financial_role = '{"extrae": ["parametro:mercado_potencial"]}' WHERE plan_node_id = 53 AND question_text = '¿Cuál es el mercado potencial y de qué fuente proviene el dato?';
UPDATE questions SET financial_role = '{"extrae": ["parametro:pct_disponible", "parametro:pct_efectivo", "parametro:pct_objetivo"]}' WHERE plan_node_id = 53 AND question_text = '¿Qué porcentajes aplicará para obtener el mercado disponible, efectivo y objetivo?';
UPDATE questions SET financial_role = '{"calcula": "mercado"}' WHERE plan_node_id = 53 AND question_text = '¿Cuál es la demanda objetivo del negocio?';
UPDATE questions SET financial_role = '{"extrae": ["parametro:crecimiento_demanda"]}' WHERE plan_node_id = 54 AND question_text = '¿Qué tasa de crecimiento usará para proyectar la demanda y de qué fuente proviene?';
UPDATE questions SET financial_role = '{"extrae": ["parametro:participacion"]}' WHERE plan_node_id = 54 AND question_text = '¿Qué participación del mercado efectivo espera captar cada año?';
UPDATE questions SET financial_role = '{"calcula": "demanda"}' WHERE plan_node_id = 54 AND question_text = '¿Cuál es la demanda proyectada para cada año?';
UPDATE questions SET financial_role = '{"extrae": ["parametro:capacidad", "parametro:dias_atencion_mes", "parametro:ventas_almacenables", "parametro:capacidad_ampliada"]}' WHERE plan_node_id = 68 AND question_text = '¿Cuánto puede producir o atender el negocio por día o por mes con sus recursos?';
UPDATE questions SET financial_role = '{"calcula": "capacidad"}' WHERE plan_node_id = 68 AND question_text = '¿Qué porcentaje de esa capacidad usará el primer año?';

-- Fase 4: matrices MEFI y MEFE calculadas y tabla FODA cruzada
UPDATE questions SET financial_role = '{"extrae": ["factor"]}' WHERE plan_node_id = 21 AND question_text = '¿Qué peso le asigna a cada fortaleza y debilidad clave?';
UPDATE questions SET financial_role = '{"extrae": ["factor"]}' WHERE plan_node_id = 21 AND question_text = '¿Qué calificación de 1 a 4 le da a cada factor y por qué?';
UPDATE questions SET financial_role = '{"calcula": "mefi"}' WHERE plan_node_id = 21 AND question_text = '¿Qué resultado obtiene el negocio en la matriz MEFI?';
UPDATE questions SET financial_role = '{"extrae": ["factor"]}' WHERE plan_node_id = 46 AND question_text = '¿Qué peso le asigna a cada oportunidad y amenaza clave?';
UPDATE questions SET financial_role = '{"extrae": ["factor"]}' WHERE plan_node_id = 46 AND question_text = '¿Qué calificación de 1 a 4 le da a la respuesta del negocio ante cada factor?';
UPDATE questions SET financial_role = '{"calcula": "mefe"}' WHERE plan_node_id = 46 AND question_text = '¿Qué resultado obtiene el negocio en la matriz MEFE?';
UPDATE questions SET financial_role = '{"tabla": "foda_cruzada"}' WHERE plan_node_id = 28 AND question_text = '¿Qué estrategias surgen al cruzar los factores de la FODA?';

-- Figuras de contenido que salen solas con la respuesta (FigureService): financial_role.figura. Por texto de la
-- pregunta, para que también lo tengan las estructuras ya copiadas a cada plan.
UPDATE questions SET financial_role = JSON_SET(COALESCE(financial_role, JSON_OBJECT()), '$.figura', 'canvas') WHERE question_text = '¿Cuáles serán los principales costos del negocio?';
UPDATE questions SET financial_role = JSON_SET(COALESCE(financial_role, JSON_OBJECT()), '$.figura', 'pestel') WHERE question_text = '¿Qué factores ambientales afectan al negocio?';
UPDATE questions SET financial_role = JSON_SET(COALESCE(financial_role, JSON_OBJECT()), '$.figura', 'porter') WHERE question_text = '¿Qué tan fácil es que ingresen nuevos competidores al mercado?';
UPDATE questions SET financial_role = JSON_SET(COALESCE(financial_role, JSON_OBJECT()), '$.figura', 'gantt') WHERE question_text = '¿Quién será responsable de cada acción y en qué meses se ejecutará?';
UPDATE questions SET financial_role = JSON_SET(COALESCE(financial_role, JSON_OBJECT()), '$.figura', 'flujograma') WHERE question_text = '¿Cuáles son las etapas del proceso, desde el pedido o el insumo hasta la entrega?';
UPDATE questions SET financial_role = JSON_SET(COALESCE(financial_role, JSON_OBJECT()), '$.figura', 'organigrama') WHERE question_text = '¿A quién reporta cada puesto?';
UPDATE questions SET financial_role = JSON_SET(COALESCE(financial_role, JSON_OBJECT()), '$.figura', 'gantt') WHERE question_text = '¿En qué orden y en cuánto tiempo realizará cada actividad?';

-- Cronograma de puesta en marcha: termina antes del primer mes de ventas (revisión del Word, SP12-05). Por texto de
-- la pregunta, para las estructuras ya copiadas a cada plan
UPDATE questions SET
    question_detail = 'Indique la secuencia de las actividades, la duración de cada una y cuáles dependen de otras, y cuándo empezará a vender: la puesta en marcha termina antes del primer mes de ventas. Con esto se arma el cronograma (diagrama de Gantt); puede adjuntarlo.',
    validation_detail = 'La respuesta debe indicar el orden y la duración de las actividades principales. Si el plan registra permisos, debe ser coherente con sus plazos. Las actividades indispensables para operar (licencia, acondicionamiento, canales de venta) deben terminar antes del primer mes de ventas de la meta registrada; si la meta empieza en un mes del calendario, la puesta en marcha va antes de ese mes.'
WHERE question_text = '¿En qué orden y en cuánto tiempo realizará cada actividad?';

-- Unidad del mercado y unidad de venta (revisión del Word, SP12-02): si una compra reúne a varios clientes del mercado
-- (un alquiler para varias familias), cuántos; la demanda en unidades se divide entre ese número
UPDATE questions SET
    question_detail = 'Indique cuánto están dispuestos a pagar los encuestados y con qué frecuencia comprarían, con el porcentaje y la base de cada resultado. Indique también, con cifras, cuántas unidades compra un cliente y cada cuánto (por ejemplo, 2 vasos por semana o 3 tortas al año): con ese dato se calcula la demanda en unidades. Si una sola compra reúne a varios clientes de la población (por ejemplo, un alquiler para un grupo de varias familias, cuando la población está en hogares), indique cuántos en promedio.',
    financial_role = '{"extrae": ["parametro:consumo_por_cliente", "parametro:clientes_por_compra"]}'
WHERE question_text = '¿Qué disposición de pago y frecuencia de compra mostraron los encuestados?';

-- Tipo de muestreo según cómo se aplicó el instrumento (revisión del Word, SP12-01)
UPDATE questions SET
    question_detail = 'Indique el número de respuestas válidas, las fechas y los lugares o medios en que aplicó el instrumento, si descartó respuestas incompletas y cómo eligió a los encuestados (al azar, por cuotas, o a quienes respondieron una publicación o un enlace compartido).',
    validation_detail = 'La respuesta debe indicar el número de respuestas válidas. Si el instrumento se difundió por redes sociales, grupos o entre conocidos, el muestreo es no probabilístico (por conveniencia): la respuesta no debe afirmar que es probabilístico ni que la muestra es representativa.'
WHERE question_text = '¿Cuántas respuestas válidas obtuvo, y cuándo y dónde aplicó el instrumento?';

-- FODA cruzada y ventaja competitiva (revisión del Word, SP12-12): los cuatro cuadrantes, cada estrategia responde
-- a su factor, y una ventaja que la competencia también tiene no es difícil de imitar
UPDATE questions SET validation_detail = 'La respuesta debe proponer al menos una estrategia en cada cuadrante (FO, FA, DO y DA), y cada estrategia debe nombrar el factor interno y el factor externo que cruza. La acción debe responder a ese factor externo: ante el alza del costo de la luz, informar las fechas libres no responde; reducir el consumo o ajustar el precio sí. Si falta un cuadrante o una estrategia no responde a su factor, indique cuál y pida corregirla.'
WHERE question_text = '¿Qué estrategias surgen al cruzar los factores de la FODA?';
UPDATE questions SET validation_detail = 'La respuesta debe indicar una ventaja y por qué es difícil de imitar. Evite aceptar afirmaciones genéricas como “mejor calidad” sin sustento. Si en otra respuesta el tesista dijo que la competencia ya tiene ese mismo recurso (por ejemplo, locales o casas propias), no es difícil de imitar: pida que explique qué lo distingue de la competencia.'
WHERE question_text = '¿Qué ventaja del negocio sería difícil de copiar por la competencia?';

-- Permisos y licencias (revisión del Word, SP12-07 y SP12-08): zonificación, ITSE y permiso sanitario del sector;
-- la licencia de funcionamiento no se renueva (vigencia indeterminada), el ITSE sí
UPDATE questions SET question_detail = 'Mencione las licencias, registros, autorizaciones o certificados que necesita el negocio y la entidad que otorga cada uno: la licencia de funcionamiento (municipalidad), que exige que la zonificación del lugar permita la actividad; el certificado de inspección técnica de seguridad en edificaciones (ITSE); y los permisos del sector según lo que haga el negocio (por ejemplo, autorización sanitaria para vender alimentos o para una piscina de uso colectivo, o el registro del ministerio del sector). Si el negocio no necesita alguno, diga por qué.', validation_detail = 'La respuesta debe mencionar los permisos principales con la entidad que los otorga. Si el negocio tiene un local o un inmueble donde atiende al público, debe incluir la licencia de funcionamiento y el certificado ITSE; si trabaja con alimentos, salud o una piscina de uso colectivo, el permiso sanitario. Se acepta que diga que no necesita un permiso si explica por qué. No invente nombres ni números de normas.' WHERE question_text = '¿Qué licencias, registros o permisos necesita para operar?';
UPDATE questions SET question_detail = 'Para cada permiso, indique sus requisitos principales, su costo, el plazo del trámite y su vigencia, con la fuente (portal o tarifario de la entidad). Señale cuáles debe tener antes de abrir. La licencia de funcionamiento tiene vigencia indeterminada: no se renueva; el certificado ITSE sí tiene vigencia y se renueva. Estos costos se sumarán a los gastos preoperativos.', validation_detail = 'La respuesta debe indicar los requisitos o el costo de al menos un permiso. Los costos y plazos deben tener fuente; sin fuente, se mencionan sin cifras. No acepte que la licencia de funcionamiento se renueve periódicamente: su vigencia es indeterminada (Ley 28976); lo que se renueva es el certificado ITSE.' WHERE question_text = '¿Qué requisitos, costo y plazo tiene cada permiso?';
UPDATE questions SET validation_detail = 'La respuesta debe mencionar las obligaciones principales. Ninguna obligación legal puede presentarse como opcional. No acepte que la licencia de funcionamiento se renueve periódicamente: su vigencia es indeterminada (Ley 28976); lo que se renueva es el certificado ITSE.' WHERE question_text = '¿Qué obligaciones tributarias y laborales periódicas deberá cumplir?';
