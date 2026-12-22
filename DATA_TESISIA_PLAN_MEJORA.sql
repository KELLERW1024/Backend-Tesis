                    SET NAMES utf8mb4;
                    INSERT INTO plan_node
                        (id, plan_id, user_plan_id, codigo, nivel, parent_id, titulo, orden, execution_phase,  objective)
                    VALUES

                        -- PLAN DE MEJORA===============================================================
                        -- Estructura depurada: un tema en un solo lugar
                        (103, 2, NULL, '0', 1, NULL, 'Diagnóstico inicial', 0,0, NULL),
                        (104, 2, NULL, '0', 1, NULL, 'Resumen ejecutivo', 1,2, NULL),
                        (105, 2, NULL, '0', 1, NULL, 'Introducción', 1,2, NULL),

                        -- CAPÍTULO I

                        (106, 2, NULL, '1', 1, NULL, 'Capítulo I. Presentación del proyecto de mejora', 1,1, NULL),
                        (107, 2, NULL, '1.1', 2, 106, 'Situación problemática', 1,1, 'describir la situación observada, los afectados, el periodo y la evidencia disponible'),
                        (108, 2, NULL, '1.2', 2, 106, 'Justificación', 2,1, 'demostrar importancia, beneficiarios y costo de no actuar'),
                        (109, 2, NULL, '1.3', 2, 106, 'Alcance y delimitación', 3,1, 'definir sede, área, proceso, periodo, incluidos, excluidos y restricciones'),
                        (110, 2, NULL, '1.4', 2, 106, 'Objetivo general', 4,1, 'definir el resultado general que busca el estudio'),
                        (111, 2, NULL, '1.5', 2, 106, 'Objetivos específicos', 5,1, 'definir los resultados concretos del estudio, cada uno con un verbo en infinitivo'),
                        (112, 2, NULL, '1.6', 2, 106, 'Marco conceptual', 6,1, 'presentar los conceptos, las herramientas de mejora y los antecedentes que sustentan el estudio'),

                        -- CAPÍTULO II

                        (113, 2, NULL, '2', 1, NULL, 'Capítulo II. Reseña y Contexto de la Empresa', 2,1, NULL),
                        (114, 2, NULL, '2.1', 2, 113, 'Identificación y trayectoria de la empresa', 1,1, 'registrar datos generales, actividad, ubicación, tamaño, antigüedad e hitos relacionados con la situación actual'),
                        (115, 2, NULL, '2.2', 2, 113, 'Descripción del negocio', 2,1, 'explicar oferta, clientes, canales, proveedores e ingresos'),
                        (116, 2, NULL, '2.3', 2, 113, 'Direccionamiento estratégico', 3,1, 'vincular misión, visión, valores y objetivos con la mejora'),
                        (117, 2, NULL, '2.4', 2, 113, 'Organización', 4,1, 'analizar áreas, puestos, funciones, autoridad y coordinación'),
                        (118, 2, NULL, '2.5', 2, 113, 'Mapa de procesos', 5,1, 'ubicar procesos estratégicos, operativos, de apoyo y el proceso afectado'),
                        (119, 2, NULL, '2.6', 2, 113, 'Partes interesadas', 6,1, 'identificar actores, expectativas, influencia y participación'),

                        -- CAPÍTULO III

                        (120, 2, NULL, '3', 1, NULL, 'Capítulo III. Diagnóstico Empresarial', 3,1, NULL),
                        (121, 2, NULL, '3.1', 2, 120, 'Metodología del diagnóstico', 1,1, 'definir enfoque, técnicas, fuentes, periodo, muestra, limitaciones y confidencialidad'),
                        (122, 2, NULL, '3.2', 2, 120, 'Instrumentos y validación', 2,1, 'diseñar y validar instrumentos alineados con las variables'),
                        (123, 2, NULL, '3.3', 2, 120, 'Análisis del entorno (PESTEL)', 3,1, 'evaluar los factores externos que influyen en el problema y en la mejora'),
                        (124, 2, NULL, '3.4', 2, 120, 'Benchmarking y competencia', 4,1, 'comparar competidores, referentes y buenas prácticas pertinentes'),
                        (125, 2, NULL, '3.5', 2, 120, 'Diagnóstico interno', 5,1, NULL),
                        (126, 2, NULL, '3.5.1', 3, 125, 'Perspectiva financiera', 1,1, 'medir ventas, costos, rentabilidad, liquidez y pérdida asociada'),
                        (127, 2, NULL, '3.5.2', 3, 125, 'Perspectiva de clientes', 2,1, 'medir satisfacción, reclamos, retención y cumplimiento'),
                        (128, 2, NULL, '3.5.3', 3, 125, 'Perspectiva de procesos', 3,1, 'medir flujo, tiempos, errores, mermas, controles y cuellos de botella'),
                        (129, 2, NULL, '3.5.4', 3, 125, 'Perspectiva de capacidades', 4,1, 'evaluar personas, competencias, tecnología, infraestructura y cultura'),
                        (130, 2, NULL, '3.6', 2, 120, 'Matriz FODA', 6,1, 'integrar factores internos y externos realmente demostrados'),
                        (131, 2, NULL, '3.7', 2, 120, 'Línea base', 7,1, 'establecer indicadores, fórmulas, fuentes, responsables y valores actuales'),

                        -- CAPÍTULO IV

                        (132, 2, NULL, '4', 1, NULL, 'Capítulo IV. Análisis del Problema y Oportunidad de Mejora', 4,1, NULL),
                        (133, 2, NULL, '4.1', 2, 132, 'Proceso crítico', 1,1, 'delimitar el proceso de intervención a partir de los hallazgos del diagnóstico'),
                        (134, 2, NULL, '4.2', 2, 132, 'Formulación del problema', 2,1, 'definir brecha medible, afectados, periodo y evidencia'),
                        (135, 2, NULL, '4.3', 2, 132, 'Efectos y consecuencias', 3,1, 'describir impactos sobre tiempo, calidad, clientes, personas y riesgo'),
                        (136, 2, NULL, '4.4', 2, 132, 'Análisis de causas (Ishikawa)', 4,1, 'organizar causas posibles por categorías y evidencia'),
                        (137, 2, NULL, '4.5', 2, 132, 'Cinco porqués', 5,1, 'profundizar hasta una causa raíz controlable'),
                        (138, 2, NULL, '4.6', 2, 132, 'Análisis de Pareto', 6,1, 'priorizar categorías por frecuencia, costo o impacto'),
                        (139, 2, NULL, '4.7', 2, 132, 'Árbol del problema', 7,1, 'relacionar problema central, causas y efectos'),
                        (140, 2, NULL, '4.8', 2, 132, 'Priorización de causas', 8,1, 'seleccionar las causas directas, relevantes y controlables mediante criterios y pesos'),

                        -- CAPÍTULO V

                        (141, 2, NULL, '5', 1, NULL, 'Capítulo V. Diseño de la Propuesta de Mejora', 5,1, NULL),
                        (142, 2, NULL, '5.1', 2, 141, 'Metas de la mejora', 1,1, 'definir, para cada indicador de la línea base, la meta y el plazo de la mejora'),
                        (143, 2, NULL, '5.2', 2, 141, 'Alternativas de solución', 2,1, 'crear y comparar alternativas, incluida la no intervención, y elegir la propuesta'),
                        (144, 2, NULL, '5.3', 2, 141, 'Descripción de la solución', 3,1, 'explicar componentes, funcionamiento y relación con las causas priorizadas'),
                        (145, 2, NULL, '5.4', 2, 141, 'Proceso actual y propuesto (AS-IS y TO-BE)', 4,1, 'comparar proceso actual y futuro con cambios medibles'),
                        (146, 2, NULL, '5.5', 2, 141, 'Componentes de la propuesta', 5,1, NULL),
                        (147, 2, NULL, '5.5.1', 3, 146, 'Componente operativo', 1,1, 'definir procedimientos, estándares, roles, registros y controles'),
                        (148, 2, NULL, '5.5.2', 3, 146, 'Componente tecnológico', 2,1, 'definir herramienta, requisitos, integración, seguridad y soporte'),
                        (149, 2, NULL, '5.5.3', 3, 146, 'Componente comercial o de clientes', 3,1, 'mejorar oferta, canal, experiencia o posicionamiento'),
                        (150, 2, NULL, '5.6', 2, 141, 'Gestión de riesgos', 6,1, 'valorar probabilidad, impacto, prevención, contingencia y responsable'),

                        -- CAPÍTULO VI

                        (151, 2, NULL, '6', 1, NULL, 'Capítulo VI. Evaluación Económica y Viabilidad', 6,1, NULL),
                        (152, 2, NULL, '6.1', 2, 151, 'Presupuesto de implementación', 1,1, 'cuantificar inversión, costos recurrentes y contingencia'),
                        (153, 2, NULL, '6.2', 2, 151, 'Costos actuales del problema', 2,1, 'monetizar errores, retrabajos, mermas, penalidades y riesgos'),
                        (154, 2, NULL, '6.3', 2, 151, 'Beneficios esperados', 3,1, 'estimar ahorro, ingreso incremental y beneficios no monetarios'),
                        (155, 2, NULL, '6.4', 2, 151, 'Flujo incremental', 4,1, 'comparar situación sin mejora y con mejora por periodo'),
                        (156, 2, NULL, '6.5', 2, 151, 'Indicadores de rentabilidad', 5,1, 'calcular la relación beneficio-costo, el retorno sobre la inversión y el periodo de recuperación'),
                        (157, 2, NULL, '6.6', 2, 151, 'VAN y TIR', 6,1, 'evaluar inversiones de varios periodos cuando corresponda'),
                        (158, 2, NULL, '6.7', 2, 151, 'Escenarios', 7,1, 'evaluar los escenarios probable, optimista y pesimista y las variables críticas'),
                        (159, 2, NULL, '6.8', 2, 151, 'Viabilidad integral', 8,1, 'integrar la viabilidad técnica, operativa, económica, legal y organizacional'),

                        -- CAPÍTULO VII

                        (160, 2, NULL, '7', 1, NULL, 'Capítulo VII. Implementación y Control', 7,1, NULL),
                        (161, 2, NULL, '7.1', 2, 160, 'Plan de acción', 1,1, 'definir el despliegue (total, por fases o piloto) y las actividades, entregables, recursos, costos y responsables'),
                        (162, 2, NULL, '7.2', 2, 160, 'Cronograma (Gantt)', 2,1, 'secuenciar fechas, duraciones, dependencias, hitos y ruta crítica'),
                        (163, 2, NULL, '7.3', 2, 160, 'Capacitación y desarrollo del personal', 3,1, 'cerrar brechas de competencia: público, temas, método, evaluación y costo'),
                        (164, 2, NULL, '7.4', 2, 160, 'Gestión del cambio y comunicación', 4,1, 'gestionar resistencias y comunicar la mejora a los grupos involucrados'),
                        (165, 2, NULL, '7.5', 2, 160, 'Piloto', 5,1, 'definir y documentar el piloto: alcance, participantes, resultados y ajustes'),
                        (166, 2, NULL, '7.6', 2, 160, 'Monitoreo e indicadores', 6,1, 'definir la ficha de cada indicador, su seguimiento y las acciones correctivas'),
                        (167, 2, NULL, '7.7', 2, 160, 'Evaluación de resultados', 7,1, 'comparar antes y después y registrar beneficios reales y lecciones'),
                        (168, 2, NULL, '7.8', 2, 160, 'Estandarización y sostenibilidad', 8,1, 'incorporar procedimientos y formatos y mantener la mejora mediante el ciclo PHVA'),

                        -- FASE 2: CIERRE

                        (169, 2, NULL, '8', 1, NULL, 'Conclusiones', 8,2, NULL),
                        (170, 2, NULL, '9', 1, NULL, 'Recomendaciones', 9,2, NULL);


-- RELACION PLAN SECTION
-- INSERT INTO plan_sections ( plan_id, section_id)
-- VALUES                      ( 1 , 24 ),( 1 , 25 ),( 1 , 26 ),( 1 , 27 ),( 1 , 28 ),( 1 , 29 ),( 1 , 30 ),( 1 , 31 ),( 1 , 32 ),( 1 , 33 ),
--                             ( 2 , 6 ),( 2 , 7 ),( 2 , 8 ),( 2 , 9 ),( 2 , 10 ),( 2 ,11 ),( 2 , 12 ),( 2 , 13 ),
--                             ( 3 , 14 ),( 3 , 15 ),( 3 , 16 ),( 3 , 17 ),( 3 , 18 ),( 3 , 19 ),( 3 , 20 ),( 3 , 21 ),( 3 , 22 ),( 3 , 23 ),
--                             ( 4, 34 ), ( 4, 35 ),( 4, 36 ),( 4, 37 ),( 4, 38 ),( 4, 39 ),( 4, 40 ),( 4, 41 ),( 4, 42 ),( 4, 43 ),
--                             ( 5 , 44 ), ( 5 , 45 ), ( 5 , 46 ), ( 5 , 47 ), ( 5 , 48 ), ( 5 , 49 ), ( 5 , 50 ), ( 5 , 51 ), ( 5 , 52 ),( 5 , 53 ), ( 5 , 54 ); 

UPDATE questions SET financial_role = JSON_SET(COALESCE(financial_role, JSON_OBJECT()), '$.figura', 'organigrama') WHERE question_text = '¿Cómo está organizada la empresa?';
UPDATE questions SET financial_role = JSON_SET(COALESCE(financial_role, JSON_OBJECT()), '$.figura', 'mapa_procesos') WHERE question_text = '¿Cuáles son los procesos estratégicos, operativos y de apoyo de la empresa?';
UPDATE questions SET financial_role = JSON_SET(COALESCE(financial_role, JSON_OBJECT()), '$.figura', 'pestel') WHERE question_text = '¿Qué oportunidades y amenazas se derivan de esos factores?';
UPDATE questions SET financial_role = JSON_SET(COALESCE(financial_role, JSON_OBJECT()), '$.figura', 'flujograma') WHERE question_text = '¿Cómo funciona hoy el proceso y dónde se presentan los errores, demoras o cuellos de botella?';
UPDATE questions SET financial_role = JSON_SET(COALESCE(financial_role, JSON_OBJECT()), '$.figura', 'foda') WHERE question_text = '¿Cuáles son las fortalezas, debilidades, oportunidades y amenazas relacionadas con el problema?';
UPDATE questions SET financial_role = JSON_SET(COALESCE(financial_role, JSON_OBJECT()), '$.figura', 'ishikawa') WHERE question_text = '¿Qué causas posibles identifica en cada categoría del diagrama?';
UPDATE questions SET financial_role = JSON_SET(COALESCE(financial_role, JSON_OBJECT()), '$.figura', 'flujograma') WHERE question_text = '¿Cómo cambia el proceso con la propuesta?';
UPDATE questions SET financial_role = JSON_SET(COALESCE(financial_role, JSON_OBJECT()), '$.figura', 'gantt') WHERE question_text = '¿En qué orden y en cuánto tiempo se realizará cada actividad?';
