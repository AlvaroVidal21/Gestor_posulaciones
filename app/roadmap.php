<?php
/**
 * app/roadmap.php
 * Catálogo de Roadmap de Aprendizaje (3 rutas conceptual + técnico con
 * checklist de subpuntos), Guía de Contenido por red social y persistencia de
 * avance en SQLite (DEC-021).
 *
 * Reglas:
 * - El catálogo curado vive aquí para mantenerse versionado y fácil de
 *   ajustar; SQLite guarda únicamente el progreso real en `roadmap_progreso`.
 * - No toca `postulaciones` ni sus reglas de vencimiento o prioridad.
 * - Todas las funciones de BD aceptan ?PDO $pdo = null para pruebas aisladas.
 */

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/marca_personal.php';
require_once __DIR__ . '/roadmap_lecciones.php';

const ROADMAP_ESTADOS  = ['pendiente', 'en_curso', 'dominado'];
const ROADMAP_CARRILES = ['conceptual', 'tecnico'];
const ROADMAP_NIVELES  = [
    1 => '1. Fundamentos sólidos',
    2 => '2. Aplicación al mercado',
    3 => '3. Evidencia para entrevista',
];

function conexion_roadmap(?PDO $pdo = null): PDO {
    return $pdo instanceof PDO ? $pdo : obtener_conexion();
}

function etiqueta_estado_roadmap(string $estado): string {
    $mapa = [
        'pendiente' => 'Pendiente',
        'en_curso'  => 'En curso',
        'dominado'  => 'Dominado',
    ];
    return $mapa[$estado] ?? $estado;
}

function etiqueta_carril_roadmap(string $carril): string {
    return $carril === 'tecnico' ? 'Técnico' : 'Conceptual';
}

function roadmap_tramo_meta(int $nivel): array {
    $tramos = [
        1 => [
            'km'         => 'KM 1',
            'titulo'     => 'Fundamentos sólidos',
            'desbloquea' => 'Te permite pasar el filtro de RRHH y responder sin dudas preguntas conceptuales de entrevista.',
        ],
        2 => [
            'km'         => 'KM 2',
            'titulo'     => 'Aplicación al mercado',
            'desbloquea' => 'Te permite defender casos prácticos, pruebas de SQL/Excel y vocabulario operativo real en Perú.',
        ],
        3 => [
            'km'         => 'KM 3 · META',
            'titulo'     => 'Evidencia para entrevista',
            'desbloquea' => 'Artefactos verificables (tablero, consultas SQL, certificado) que demuestran tu nivel en 5 minutos.',
        ],
    ];
    return $tramos[$nivel] ?? $tramos[1];
}

/**
 * Autopista única lineal (4 etapas, 18 paradas): combina Negocio/Normativa
 * (Fraude, Riesgos, Integridad Pública/SCI, Cumplimiento SPLAFT/Ley 30424, MIS)
 * con el Bonus TI/Datos/IA y puente a Gobernanza de Ciberseguridad (GRC).
 */
function roadmap_autopista_unica(): array {
    return [
        [
            'id'        => 'e1',
            'km'        => 'ETAPA 1',
            'titulo'    => 'Habla el idioma del negocio y la norma',
            'subtitulo' => 'Pasa filtros de RRHH y entrevistas de Riesgo, Integridad, Cumplimiento y Fraude sin dudar',
            'paradas'   => [
                ['numero' => 1, 'clave' => 'fr_c1', 'tipo' => 'negocio', 'etiqueta' => 'Fraude'],
                ['numero' => 2, 'clave' => 'fr_c2', 'tipo' => 'negocio', 'etiqueta' => 'Fraude'],
                ['numero' => 3, 'clave' => 'rm_c1', 'tipo' => 'negocio', 'etiqueta' => 'Riesgos SBS'],
                ['numero' => 4, 'clave' => 'rm_c3', 'tipo' => 'negocio', 'etiqueta' => 'Cartera & Mora'],
                ['numero' => 5, 'clave' => 'fr_c4', 'tipo' => 'negocio', 'etiqueta' => 'Cumplimiento SPLAFT'],
                ['numero' => 6, 'clave' => 'rm_c4', 'tipo' => 'negocio', 'etiqueta' => 'Integridad, SCI & Ley 30424'],
            ],
        ],
        [
            'id'        => 'e2',
            'km'        => 'ETAPA 2',
            'titulo'    => 'Tu Bonus TI: SQL, Excel y Datos',
            'subtitulo' => 'Lo que te separa del 90% de postulantes: dominar software y datos sobre el negocio',
            'paradas'   => [
                ['numero' => 7, 'clave' => 'ti_t1', 'tipo' => 'bonus_ti', 'etiqueta' => 'Bonus TI · SQL'],
                ['numero' => 8, 'clave' => 'fr_t1', 'tipo' => 'bonus_ti', 'etiqueta' => 'Bonus TI · SQL & Python'],
                ['numero' => 9, 'clave' => 'rm_t1', 'tipo' => 'bonus_ti', 'etiqueta' => 'Bonus TI · Auditoría con Código'],
                ['numero' => 10, 'clave' => 'ti_t2', 'tipo' => 'bonus_ti', 'etiqueta' => 'Bonus TI · Excel & Power Automate'],
            ],
        ],
        [
            'id'        => 'e3',
            'km'        => 'ETAPA 3',
            'titulo'    => 'Tableros, Automatización y GRC',
            'subtitulo' => 'Demuestra eficiencia con BI/IA y construye el puente hacia Gobernanza de Ciberseguridad (GRC)',
            'paradas'   => [
                ['numero' => 11, 'clave' => 'fr_t2', 'tipo' => 'bonus_ti', 'etiqueta' => 'Bonus TI · BI Alertas'],
                ['numero' => 12, 'clave' => 'rm_t2', 'tipo' => 'bonus_ti', 'etiqueta' => 'Bonus TI · BI Cartera & KRIs'],
                ['numero' => 13, 'clave' => 'rm_t3', 'tipo' => 'bonus_ti', 'etiqueta' => 'Bonus TI · Automatización & IA'],
                ['numero' => 14, 'clave' => 'fr_t3', 'tipo' => 'bonus_ti', 'etiqueta' => 'GRC · Ciber & SBS 2026'],
            ],
        ],
        [
            'id'        => 'e4',
            'km'        => 'META',
            'titulo'    => 'Criterio avanzado y Evidencia',
            'subtitulo' => 'Credenciales y portafolio verificable para cerrar ofertas',
            'paradas'   => [
                ['numero' => 15, 'clave' => 'fr_c3', 'tipo' => 'negocio', 'etiqueta' => 'Fraude · Chargebacks'],
                ['numero' => 16, 'clave' => 'rm_c2', 'tipo' => 'negocio', 'etiqueta' => 'Control Interno & SOX'],
                ['numero' => 17, 'clave' => 'fr_t4', 'tipo' => 'negocio', 'etiqueta' => 'Credencial · PLAFT SBS'],
                ['numero' => 18, 'clave' => 'ti_t5', 'tipo' => 'bonus_ti', 'etiqueta' => 'Bonus TI · Portafolio GitHub'],
            ],
        ],
    ];
}

/**
 * Ficha de empleabilidad por parada de la autopista única:
 * objetivo real, entregable tangible y cómo se vende en el mercado laboral peruano.
 */
function roadmap_ficha_empleabilidad(string $clave): array {
    $fichas = [
        'fr_c1' => [
            'objetivo'      => 'Identificar en segundos la tipología exacta de un fraude digital peruano (smishing, vishing, SIM swapping, ATO, CNP) y qué evidencia lo prueba.',
            'entregable'    => 'Tabla comparativa en Markdown/Notion con 6 tipologías reales en Perú: vector de ataque, señal de alerta en el sistema y acción inmediata.',
            'venta_mercado' => 'En entrevista de Fraude Entry respondes casos reales sin titubear y conectas tu experiencia en llamadas de cobranza con detección de ingeniería social.',
        ],
        'fr_c2' => [
            'objetivo'      => 'Ejecutar el flujo completo de atención de una alerta (triaje → verificación de historial → llamada de validación → bloqueo/escalamiento → tipificación).',
            'entregable'    => 'Guion operativo de 4 preguntas de validación al cliente + árbol de decisión de 1 página para tipificar falsos positivos vs. fraude confirmado.',
            'venta_mercado' => 'Demuestras que ya sabes trabajar bajo KPIs de monitoreo diario y tipificación (como hiciste auditando 15–25 asesores), reduciendo la curva de inducción a días.',
        ],
        'rm_c1' => [
            'objetivo'      => 'Explicar cómo funciona un banco bajo Res. SBS 272-2017 y 2116-2009: 3 Líneas de Defensa, matriz RCSA, Base de Eventos de Pérdida (BEP) y KRIs.',
            'entregable'    => 'Mini matriz RCSA en Excel con 5 riesgos operativos reales (de pagos, accesos o cobranza), su control mitigante y 1 KRI por riesgo.',
            'venta_mercado' => 'Tu experiencia liberando S/ 80 000 y detectando S/ 3M sin compromiso deja de sonar a "administración pública" y se traduce a lenguaje exacto de Riesgo Operacional.',
        ],
        'rm_c3' => [
            'objetivo'      => 'Dominar las 5 categorías de clasificación de deudor SBS (Res. 11356-2008: Normal, CPP, Deficiente, Dudoso, Pérdida), provisiones y roll rate de mora.',
            'entregable'    => 'Cuadro de flujo de mora (tramos de días de atraso → categoría SBS → impacto en provisión) aplicado a un caso práctico de cobranzas.',
            'venta_mercado' => 'Unes tu experiencia real en mora preventiva/temprana/judicial con la lógica financiera de provisiones bancarias: perfil directo para Riesgo de Crédito y MIS.',
        ],
        'fr_c4' => [
            'objetivo'      => 'Diferenciar Fraude vs. PLAFT/SPLAFT (Res. SBS 2660-2015), aplicar debida diligencia KYC/KYB y saber cuándo corresponde un ROS a la UIF-SBS.',
            'entregable'    => 'Checklist de debida diligencia (KYC/KYB) y señales de alerta de operaciones inusuales vs. sospechosas listo para estudiar antes de entrevistas.',
            'venta_mercado' => 'Te habilita para postular a Asistente de Cumplimiento, Oficialía de Cumplimiento y Riesgos en cajas, financieras, fintechs y empresas obligadas.',
        ],
        'rm_c4' => [
            'objetivo'      => 'Dominar el tronco común que conecta sector público y privado para un politólogo: Modelo de Integridad (SIP-PCM), Sistema de Control Interno (SCI – Contraloría) y Compliance Corporativo (Ley 30424).',
            'entregable'    => 'Cuadro comparativo de 1 página (Integridad Pública / SCI vs. Ley 30424 / Compliance privado) + constancias gratuitas ENAP/ENC.',
            'venta_mercado' => 'Es el terreno de mayor encaje para Ciencia Política: te abre plazas públicas (OII, SCI, OPPM, SAT, ONP) y cumplimiento corporativo en privados sin competir como economista puro.',
        ],
        'ti_t1' => [
            'objetivo'      => 'Resolver pruebas técnicas de SQL sin bloquearte: JOINs, GROUP BY + HAVING, CASE WHEN, CTEs y Window Functions (ROW_NUMBER, LAG, SUM OVER).',
            'entregable'    => 'Archivo `consultas_riesgo_fraude.sql` en GitHub con 6 consultas comentadas (último movimiento por cliente, variaciones, duplicados y cruces sin pareja).',
            'venta_mercado' => 'Mientras otros postulantes de Ciencia Política/Administración solo ponen "Excel básico", tú muestras consultas SQL reales probadas en tu propio repositorio.',
        ],
        'fr_t1' => [
            'objetivo'      => 'Escribir reglas automáticas de detección de anomalías en SQL y Python (velocidad de transacciones, picos de monto, horarios inusuales y dispositivos nuevos).',
            'entregable'    => 'Script en Python + SQL sobre dataset sintético de transacciones que marque alertas sospechosas y exporte un resumen diario automático.',
            'venta_mercado' => 'Te vende como analista capaz de proponer y programar reglas de monitoreo en vez de limitarte a revisar alertas manuales una por una.',
        ],
        'rm_t1' => [
            'objetivo'      => 'Reemplazar muestreos manuales por auditoría continua del 100% de registros: clasificar cartera SBS en SQL y conciliar dos bases en Pandas.',
            'entregable'    => 'Notebook/script reproducible de conciliación automática (detectar diferencias entre base operativa y contable en segundos, replicando tu caso SIAF).',
            'venta_mercado' => 'Prueba tangible de que automatizas controles y conciliaciones (tu mayor fortaleza en EMAPE y Cristhi) usando Python y SQL.',
        ],
        'ti_t2' => [
            'objetivo'      => 'Automatizar reportes recurrentes con Power Query (Merge/Append), fórmulas modernas (BUSCARX, SUMAR.SI.CONJUNTO) y flujos en Power Automate.',
            'entregable'    => 'Plantilla Excel con Power Query conectado a carpeta: pegas un CSV nuevo, das "Actualizar" y recalcula indicadores sin trabajo manual.',
            'venta_mercado' => 'En banca y financieras el 80% del día a día sigue corriendo en Excel; demostrar Power Query + Power Automate te hace productivo desde la semana 1.',
        ],
        'fr_t2' => [
            'objetivo'      => 'Medir la salud de las reglas de fraude (tasa de falsos positivos, precisión, monto prevenido) y presentar alertas en un tablero claro.',
            'entregable'    => 'Tablero en Power BI (o capturas limpias en GitHub) de Alertas de Fraude con tasa de falsos positivos por regla y monto retenido.',
            'venta_mercado' => 'Demuestras criterio de negocio y BI juntos: no solo sacas gráficos, optimizas la carga operativa de la mesa de fraude.',
        ],
        'rm_t2' => [
            'objetivo'      => 'Construir un tablero MIS gerencial de cartera, cosechas de mora y KRIs con tabla calendario y medidas DAX limpias.',
            'entregable'    => 'Dashboard MIS de Cartera y Mora en Power BI (esquema estrella + medidas DAX de % mora por tramo y variación mensual) publicado con capturas.',
            'venta_mercado' => 'Pieza central de tu portafolio para puestos de Analista MIS, Riesgos o Control de Gestión: enseñas en 30 segundos lo que otros solo describen en texto.',
        ],
        'rm_t3' => [
            'objetivo'      => 'Diseñar flujos con Python e IA (como tu recodificador del MTPE de ~1 h a ~2 min) con validación determinista, trazabilidad y cero alucinaciones en cifras.',
            'entregable'    => 'Caso documentado (README + diagrama corto) de automatización de flujo con IA + verificación por reglas/tests, listo para explicar en entrevista.',
            'venta_mercado' => 'Tu diferencial de era IA: demuestras con hechos que sabes usar software e IA para multiplicar eficiencia operativa sin comprometer la calidad del dato.',
        ],
        'fr_t3' => [
            'objetivo'      => 'Conectar tu base de ciberseguridad (Cisco/Google) con la regulación bancaria vigente (Res. SBS 504-2021 y sanción grave dic. 2026 por omitir incidentes de ciberseguridad/fraude) y el enfoque GRC.',
            'entregable'    => 'Checklist operativo de revisión de logs de acceso (IP, dispositivo, OTP) + ficha de reporte regulatorio de incidentes de fraude/ciberseguridad.',
            'venta_mercado' => 'Capitalizas tus cursos de ciberseguridad desde Riesgos y Gobernanza (GRC / Fraude Digital) — mucho más realista para tu perfil que competir en SOC técnico puro.',
        ],
        'fr_c3' => [
            'objetivo'      => 'Entender el ciclo completo de contracargos (emisor vs. adquirente, Visa/Mastercard) y distinguir fraude real de fraude amistoso o reclamo comercial.',
            'entregable'    => 'Resumen operativo de 1 página con documentos de sustento necesarios para ganar una disputa (representment) en medios de pago.',
            'venta_mercado' => 'Te abre la puerta directa a fintechs y pasarelas peruanas (Niubiz, Izipay, Culqi, Kushki, Sezzle) donde Disputas/Chargebacks es puesto entry frecuente.',
        ],
        'rm_c2' => [
            'objetivo'      => 'Aplicar principios de control interno (segregación de funciones, evidencia auditable, controles preventivos vs. detectivos y nociones SOX).',
            'entregable'    => 'Lista de 5 pruebas automáticas de control interno sobre órdenes de compra/pagos (ej. mismo usuario crea y aprueba, montos fraccionados, duplicados).',
            'venta_mercado' => 'Te posiciona perfecto para firmas auditoras (KPMG, EY, PwC, BDO) y áreas de Control Interno / Auditoría Continua.',
        ],
        'fr_t4' => [
            'objetivo'      => 'Obtener credencial oficial gratuita de la SBS en PLAFT y consolidar un glosario operativo de 15 términos clave para responder entrevistas.',
            'entregable'    => 'Certificado PLAFT SBS descargado y agregado a LinkedIn + `AV-CV-RIESGO.pdf` + glosario personal de 15 términos bancarios.',
            'venta_mercado' => 'Filtro ATS inmediato: los reclutadores de cumplimiento, bancos y cajas buscan "PLAFT" y "SBS" literalmente en el CV.',
        ],
        'ti_t5' => [
            'objetivo'      => 'Empaquetar tu perfil híbrido (Negocio + Bonus TI/IA) en 2 repositorios públicos impecables con capturas, cero datos privados y pitch de 90 segundos.',
            'entregable'    => 'GitHub limpio (GestorPostulaciones + Proyecto Fraude/MIS con SQL y Power BI) enlazado en `alvavidal.dev` y `AV-CV-RIESGO.pdf`.',
            'venta_mercado' => 'Cierra la venta en entrevistas finales: cuando te pregunten "¿por qué deberíamos contratarte?", muestras evidencia real funcionando en vivo.',
        ],
    ];
    return $fichas[$clave] ?? [
        'objetivo'      => '',
        'entregable'    => '',
        'venta_mercado' => '',
    ];
}

/**
 * Devuelve la parada recomendada para empezar o continuar hoy en la autopista única:
 * la primera en estado `en_curso` o, si no hay ninguna, la primera `pendiente`.
 */
function roadmap_siguiente_parada(array $progreso): ?array {
    $etapas = roadmap_autopista_unica();
    $catalogo = roadmap_catalogo_hitos();
    $total_paradas = 0;
    foreach ($etapas as $et) {
        $total_paradas += count($et['paradas']);
    }

    $primera_pendiente = null;
    foreach ($etapas as $et) {
        foreach ($et['paradas'] as $parada) {
            $clave = $parada['clave'];
            $hito = $catalogo[$clave] ?? null;
            if (!$hito) {
                continue;
            }
            $estado = $progreso[$clave]['estado'] ?? 'pendiente';
            $marcados = $progreso[$clave]['marcados'] ?? [];
            $siguiente_sub = null;
            foreach ($hito['subpuntos'] ?? [] as $sp) {
                if (!in_array($sp['clave'], $marcados, true)) {
                    $siguiente_sub = $sp;
                    break;
                }
            }
            $dato = [
                'numero'            => $parada['numero'],
                'total_paradas'     => $total_paradas,
                'etapa_id'          => $et['id'],
                'etapa_km'          => $et['km'],
                'etapa_titulo'      => $et['titulo'],
                'clave'             => $clave,
                'tipo'              => $parada['tipo'],
                'etiqueta'          => $parada['etiqueta'],
                'estado'            => $estado,
                'hito'              => $hito,
                'ficha'             => roadmap_ficha_empleabilidad($clave),
                'siguiente_subpunto'=> $siguiente_sub,
            ];
            if ($estado === 'en_curso') {
                return $dato;
            }
            if ($estado === 'pendiente' && $primera_pendiente === null) {
                $primera_pendiente = $dato;
            }
        }
    }
    return $primera_pendiente;
}

/**
 * Devuelve las 3 rutas estructuradas (conceptual + técnico + subpuntos
 * verificables) aterrizadas al mercado laboral de Perú.
 */
function roadmap_rutas(): array {
    return [
        'fraude_entry' => [
            'clave'        => 'fraude_entry',
            'nombre'       => 'Fraude Entry Level',
            'subtitulo'    => 'Prevención de Fraude en Banca, Financieras y Fintech (Perú)',
            'rol_estrategico'      => 'principal',
            'etiqueta_estrategica' => 'Tramo 1 · Fraude Digital y Financiero',
            'cv_asociado'          => 'AV-CV-RIESGO.pdf',
            'por_que_esta_ruta'    => 'Entrada práctica combinando tu perfil de Politólogo (UNMSM) + 3 ciclos concluidos de Desarrollo de Sistemas (IDAT) + experiencia en cobranzas/calidad (15–25 asesores) + detección de descuadres (S/ 3M, S/ 80k) + ciberseguridad base e historial crediticio limpio.',
            'puertas_entrada'      => [
                'Puerta 1 (entrada directa): Analista / Practicante de Monitoreo de Fraude, Disputas o Chargebacks en fintechs, medios de pago (Niubiz, Izipay, Culqi, Sezzle) y retail financiero.',
                'Puerta 2 (control/riesgo): Asistente de Prevención de Fraude o Riesgo Transaccional en bancos, cajas y BPOs financieros.',
                'Puerta 3 (piso de estabilidad): Back Office o Call Center de Cobranzas financieras — remoto o presencial máximo hasta Santa Anita si paga sueldo mínimo — para entrar al sector y saltar adentro.',
            ],
            'storytelling' => 'estado_a_privado',
            'enfoque'      => 'Ya pasas los filtros duros de las mesas bancarias (historial crediticio limpio, ciberseguridad base, trato telefónico en cobranzas y manejo de datos). Lo que cierra la brecha es dominar el vocabulario operativo de fraude, marco SBS (504-2021 / 2660-2015) y SQL/Python para anomalías.',
            'como_empezar' => [
                'Semana 1 (vocabulario real): aprende primero las tipologías en Perú (fr_c1) y cómo se atiende una alerta de principio a fin (fr_c2). Sin esto te pierdes en la primera llamada.',
                'Semana 2 (práctica técnica): escribe 3 consultas SQL de anomalías (fr_t1) y termina el Certificado PLAFT de la SBS (fr_t4).',
                'Semanas 3–4 (criterio bancario): domina contracargos (fr_c3), fraude vs. fricción (fr_c5) y arma un tablero simple de alertas (fr_t2).',
            ],
            'hitos'        => [
                // Carril Conceptual
                [
                    'clave'          => 'fr_c1',
                    'nivel'          => 1,
                    'carril'         => 'conceptual',
                    'titulo'         => 'Tipologías de fraude digital en Perú',
                    'sustento'       => 'Vectores reales atendidos diariamente en mesas de monitoreo de bancos y billeteras (BCP/Yape, BBVA, Interbank, Mibanco, fintechs).',
                    'que_dominar'    => 'Reconocer al vuelo los ataques reales más frecuentes contra clientes de banca peruana.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Phishing (correo), Smishing (SMS falso de bloqueo/premio) y Vishing (llamada de falso asesor)'],
                        ['clave' => 's2', 'texto' => 'Ingeniería social y captura de OTP / token digital bajo urgencia'],
                        ['clave' => 's3', 'texto' => 'SIM Swapping (duplicado fraudulento de chip para interceptar SMS bancarios)'],
                        ['clave' => 's4', 'texto' => 'Account Takeover (ATO: toma de control de banca móvil/web) y CNP (tarjeta no presente)'],
                    ],
                    'practica'       => 'Arma ejemplos concretos de cada tipología (ej. falso SMS de bloqueo de cuenta o cambio de chip).',
                    'idea_contenido' => 'Las tipologías de fraude digital que más golpean hoy en banca peruana explicadas en simple.',
                ],
                [
                    'clave'          => 'fr_c2',
                    'nivel'          => 1,
                    'carril'         => 'conceptual',
                    'titulo'         => 'Ciclo de vida de una alerta de fraude',
                    'sustento'       => 'Flujo operativo central de un Analista Junior de Monitoreo / Prevención de Fraudes en banca o procesadoras de pago.',
                    'que_dominar'    => 'Qué ocurre desde que salta la regla hasta que se cierra el caso.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Disparo de alerta en cola (regla estática o score de modelo)'],
                        ['clave' => 's2', 'texto' => 'Análisis de contexto: monto, hora, canal, comercio y comportamiento histórico del cliente'],
                        ['clave' => 's3', 'texto' => 'Acción de contención: llamada de validación al cliente o bloqueo preventivo temporal'],
                        ['clave' => 's4', 'texto' => 'Tipificación exacta (fraude confirmado, no reconocido, falso positivo) y cierre'],
                    ],
                    'practica'       => 'Simula por escrito qué revisarías en una alerta de transferencia nocturna de S/ 4,500.',
                    'idea_contenido' => 'Qué pasa detrás de escena cuando el banco te bloquea una transferencia por seguridad.',
                ],
                [
                    'clave'          => 'fr_c3',
                    'nivel'          => 2,
                    'carril'         => 'conceptual',
                    'titulo'         => 'Contracargos (chargebacks) y disputas',
                    'sustento'       => 'Proceso clave en tarjetas, adquirentes y fintechs para resolver desconocimientos de consumo y reducir quebranto.',
                    'que_dominar'    => 'Cómo funciona un desconocimiento de consumo con tarjeta.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Roles del flujo: tarjetahabiente, banco emisor, marca (Visa/MC), adquirente y comercio'],
                        ['clave' => 's2', 'texto' => 'Diferenciar fraude externo real vs. error operativo/duplicado vs. fraude amistoso'],
                        ['clave' => 's3', 'texto' => 'Identificar evidencias básicas de disputa (3DS/OTP, entrega, IP, historial previo)'],
                        ['clave' => 's4', 'texto' => 'Entender plazos de atención y comunicación con el cliente sin confrontar'],
                    ],
                    'practica'       => 'Resume el flujo de un desconocimiento de consumo desde el reclamo hasta la resolución.',
                    'idea_contenido' => 'Qué es un contracargo y por qué no todo consumo no reconocido es fraude externo.',
                ],
                [
                    'clave'          => 'fr_c4',
                    'nivel'          => 2,
                    'carril'         => 'conceptual',
                    'titulo'         => 'Marco SPLAFT, KYC / KYB y UIF-SBS',
                    'sustento'       => 'Res. SBS N° 2660-2015 (gestión de riesgos LA/FT en sistema financiero) y Res. SBS N° 789-2018 (UIF-Perú).',
                    'que_dominar'    => 'Distinguir Prevención de Fraude de Prevención de Lavado de Activos (PLAFT).',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Definir KYC (Conoce a tu cliente), KYB (negocio/proveedor) y beneficiario final'],
                        ['clave' => 's2', 'texto' => 'Diferenciar debida diligencia simplificada, general y reforzada (PEP)'],
                        ['clave' => 's3', 'texto' => 'Distinguir operación inusual (requiere análisis) vs. operación sospechosa (ROS a UIF-SBS)'],
                        ['clave' => 's4', 'texto' => 'Explicar dónde se cruzan Fraude (pérdida directa) y PLAFT (origen ilícito de fondos)'],
                    ],
                    'practica'       => 'Diferencia con ejemplos propios qué ve Prevención de Fraude vs. qué ve PLAFT/Cumplimiento.',
                    'idea_contenido' => 'Fraude y PLAFT no son lo mismo: dónde se cruzan y qué mira cada área.',
                ],
                [
                    'clave'          => 'fr_c5',
                    'nivel'          => 3,
                    'carril'         => 'conceptual',
                    'titulo'         => 'Equilibrio fraude vs. fricción del cliente',
                    'sustento'       => 'Pregunta clásica de entrevista en banca y fintech: cómo proteger sin frenar transacciones legítimas.',
                    'que_dominar'    => 'Criterio de negocio para no arruinar la experiencia del cliente legítimo.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Medir costo de falso positivo (cliente molesto, abandono, caída de uso de tarjeta)'],
                        ['clave' => 's2', 'texto' => 'Medir costo de falso negativo (quebranto financiero y reclamo regulatorio)'],
                        ['clave' => 's3', 'texto' => 'Elegir fricción escalonada (pedir biometría/OTP) antes que bloqueo duro'],
                        ['clave' => 's4', 'texto' => 'Preparar respuesta clara a: «¿qué pesa más, un falso positivo o un fraude no detectado?»'],
                    ],
                    'practica'       => 'Prepara una respuesta corta a «¿qué pesa más: un falso positivo o un fraude no detectado?».',
                    'idea_contenido' => 'El dilema diario de las áreas de fraude: proteger sin bloquear al cliente legítimo.',
                ],
                // Carril Técnico
                [
                    'clave'          => 'fr_t1',
                    'nivel'          => 1,
                    'carril'         => 'tecnico',
                    'titulo'         => 'SQL y Python para detección de anomalías',
                    'sustento'       => 'Avisos de Prevención de Fraude Junior en bancos y fintechs peruanas piden SQL (JOINs, subconsultas) y Python para patrones atípicos.',
                    'que_dominar'    => 'Escribir reglas de monitoreo transaccional y detectar outliers de comportamiento.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Regla de velocidad en SQL: detectar ≥3 transacciones en menos de 10 minutos con LAG()'],
                        ['clave' => 's2', 'texto' => 'Pico de monto: comparar transacción actual vs. AVG()/desviación histórica del cliente (SQL/Pandas)'],
                        ['clave' => 's3', 'texto' => 'Horarios o canales atípicos (ej. madrugada en canal web sin uso previo)'],
                        ['clave' => 's4', 'texto' => 'Cruzar misma IP, correo o dispositivo asociado a múltiples cuentas distintas'],
                    ],
                    'practica'       => 'Escribe 3 queries SQL y 1 script Pandas sobre transacciones simuladas marcando alertas sospechosas.',
                    'idea_contenido' => 'Cómo escribir tus primeras reglas de detección de anomalías usando SQL y Pandas.',
                ],
                [
                    'clave'          => 'fr_t2',
                    'nivel'          => 2,
                    'carril'         => 'tecnico',
                    'titulo'         => 'Tablero de alertas y falsos positivos',
                    'sustento'       => 'Power BI / Excel son la base para medir efectividad de reglas y tiempos de respuesta en mesas antifraude.',
                    'que_dominar'    => 'Métricas operativas para evaluar si una regla sirve o genera ruido.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Calcular tasa de fraude por canal (app, web, POS, e-commerce)'],
                        ['clave' => 's2', 'texto' => 'Calcular tasa de falsos positivos (alertas legítimas / total de alertas)'],
                        ['clave' => 's3', 'texto' => 'Medir monto prevenido vs. pérdida bruta (quebranto)'],
                        ['clave' => 's4', 'texto' => 'Monitorear SLA y tiempo promedio de atención por analista'],
                    ],
                    'practica'       => 'Arma un mini tablero en Power BI o Excel con alertas simuladas y su tasa de acierto.',
                    'idea_contenido' => 'Los indicadores mínimos para evaluar si una regla de fraude sirve o solo genera ruido.',
                ],
                [
                    'clave'          => 'fr_t3',
                    'nivel'          => 2,
                    'carril'         => 'tecnico',
                    'titulo'         => 'Ciberseguridad bancaria (SBS 504-2021 / dic. 2026) y GRC',
                    'sustento'       => 'Res. SBS N° 504-2021 y endurecimiento SBS vigente desde dic. 2026 (infracción grave por ocultar incidentes de ciberseguridad/fraude y monitoreo transaccional separado de autenticación).',
                    'que_dominar'    => 'Unir prevención de fraude digital con Gobernanza, Riesgo y Cumplimiento (GRC) sin pretender ser ingeniero de redes.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Explicar MFA/OTP, monitoreo transaccional separado de autenticación y por qué caen ante ingeniería social o SIM swapping'],
                        ['clave' => 's2', 'texto' => 'Dominar la obligación SBS dic. 2026: reporte oportuno de incidentes significativos de ciberseguridad/fraude (evitar falta grave)'],
                        ['clave' => 's3', 'texto' => 'Entender sesiones, phishing/dominios lookalike y robo de token en banca digital'],
                        ['clave' => 's4', 'texto' => 'Leer logs básicos de acceso (IP, geolocalización, user-agent, timestamp) y documentar evidencia para GRC / auditoría'],
                    ],
                    'practica'       => 'Conecta tus cursos de Cisco/Google con 3 ejemplos concretos de prevención de fraude y reporte de incidentes SBS.',
                    'idea_contenido' => 'Por qué la nueva regla SBS de diciembre 2026 une Prevención de Fraude con Gobernanza de Ciberseguridad (GRC).',
                ],
                [
                    'clave'          => 'fr_t4',
                    'nivel'          => 3,
                    'carril'         => 'tecnico',
                    'titulo'         => 'Certificado PLAFT SBS + glosario operativo',
                    'sustento'       => 'Credencial oficial gratuita de la SBS muy valorada en banca, financieras y fintechs para demostrar compromiso regulatorio.',
                    'que_dominar'    => 'Cerrar credenciales verificables y prepararte para entrevista telefónica.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Completar y descargar el certificado PLAFT del portal SBS'],
                        ['clave' => 's2', 'texto' => 'Tener tu glosario de 15 términos bancarios listo para consulta rápida'],
                        ['clave' => 's3', 'texto' => 'Conectar tu experiencia en Cobranzas/Calidad (negociación difícil + tipificación) con Fraude'],
                        ['clave' => 's4', 'texto' => 'Agregar el certificado al CV y a la sección Acciones/LinkedIn'],
                    ],
                    'practica'       => 'Finaliza la acción del certificado PLAFT SBS y vincúlala en tus postulaciones de banca.',
                    'idea_contenido' => 'Sacando el certificado PLAFT de la SBS paso a paso mientras migro al sector privado.',
                ],
            ],
        ],

        'riesgo_mis' => [
            'clave'        => 'riesgo_mis',
            'nombre'       => 'Riesgo, Cumplimiento & MIS con Datos',
            'subtitulo'    => 'Tu perfil ad hoc: Normativa SBS + Control + SQL / Python / Power BI',
            'rol_estrategico'      => 'principal',
            'etiqueta_estrategica' => 'Ruta B · Tramo 2 (Foco principal)',
            'cv_asociado'          => 'AV-CV-RIESGO.pdf',
            'por_que_esta_ruta'    => 'Tu perfil de menor competencia y mayor encaje: quienes vienen de Derecho/Cumplimiento no saben SQL, Power BI ni Python; quienes vienen de TI no entienden cobranzas, conciliación documental ni normativa peruana (SBS/SPLAFT). Con Estados Financieros (220 h) y Ciencia Política juegas con ventaja real desde hoy.',
            'puertas_entrada'      => [
                'Puerta 1: Asistente de Cumplimiento (SPLAFT/PLAFT), Control Interno o Riesgo Operacional en cajas, cooperativas, financieras y consultoras (KPMG, EY, BDO).',
                'Puerta 2: Analista Junior MIS / Riesgo de Crédito y Cobranzas (seguimiento de cartera, mora y KRIs en SQL/Power BI).',
                'Puerta 3 (piso de estabilidad): Back Office o Call Center de Cobranzas financieras (remoto o máximo hasta Santa Anita si paga sueldo mínimo) como puente al área de riesgos.',
            ],
            'storytelling' => 'estado_a_privado',
            'enfoque'      => 'En bancos y financieras peruanas existen dos puertas claras para ti: Riesgo Operacional / No Financiero (procesos, controles SOX, eventos de pérdida bajo Res. SBS 2116-2009) y Riesgo de Crédito / MIS de Cartera (clasificación SBS 11356-2008, provisiones y cobranzas). Quienes saben normativa no manejan SQL/Python; quienes manejan datos no entienden regulación ni cobranzas. Tú cruzas ambos mundos.',
            'como_empezar' => [
                'Semana 1 (entender el mapa sin jerga): arranca por rm_c1 (qué hace Riesgo Operacional y las 3 Líneas de Defensa) y rm_c3 (las 5 categorías SBS Normal→Pérdida). Con eso ya entiendes de qué hablan los avisos.',
                'Semana 2 (tu ventaja con código): pasa directo a rm_t1 (clasificar cartera en SQL + conciliar 2 bases en Pandas). Es lo que te separa de otros postulantes.',
                'Semanas 3–4 (evidencia visible): arma 1 tablero MIS de mora y KRIs (rm_t2) y practica leer 1 reporte financiero público de la SBS (rm_t4).',
            ],
            'hitos'        => [
                // Carril Conceptual
                [
                    'clave'          => 'rm_c1',
                    'nivel'          => 1,
                    'carril'         => 'conceptual',
                    'titulo'         => 'Marco SBS de Gestión Integral y Riesgo Operacional',
                    'sustento'       => 'Res. SBS N° 272-2017 (Gestión Integral de Riesgos) y Res. SBS N° 2116-2009 (Riesgo Operacional) — marco obligatorio en entidades financieras en Perú.',
                    'que_dominar'    => 'Estructura real con la que operan las áreas de Riesgos No Financieros en BCP, BBVA, Interbank y cajas.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Modelo de Tres Líneas de Defensa (1ra: Negocio · 2da: Riesgos/Cumplimiento · 3ra: Auditoría) y rol de «retar» controles'],
                        ['clave' => 's2', 'texto' => 'Riesgo Operacional (Res. SBS 2116-2009): pérdidas por fallas en procesos, personas, TI o eventos externos'],
                        ['clave' => 's3', 'texto' => 'RCSA (Autoevaluación de Riesgos y Controles): matriz Probabilidad × Impacto, riesgo inherente vs. residual'],
                        ['clave' => 's4', 'texto' => 'Base de Eventos de Pérdida (BEP) y KRIs (Key Risk Indicators) como alertas tempranas'],
                        ['clave' => 's5', 'texto' => 'Continuidad de Negocio (BCP / BIA): procesos críticos, tiempos máximos tolerables y planes de mitigación'],
                    ],
                    'practica'       => 'Construye un mini RCSA con 5 riesgos operacionales de un proceso administrativo que ya hayas manejado.',
                    'idea_contenido' => 'Por qué mi experiencia en trazabilidad pública me sirve directo para Riesgo Operacional en el privado.',
                ],
                [
                    'clave'          => 'rm_c2',
                    'nivel'          => 1,
                    'carril'         => 'conceptual',
                    'titulo'         => 'Control Interno, Controles SOX y Auditoría Continua',
                    'sustento'       => 'Estándar COSO y controles SOX exigidos en bancos grandes y corporativos para auditorías internas y externas.',
                    'que_dominar'    => 'Pasar de revisar muestras manuales a validar controles y evidencias al 100% con datos.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Auditoría continua (100% de la población con SQL/Python) vs. muestreo tradicional'],
                        ['clave' => 's2', 'texto' => 'Evidencia auditable y pista de auditoría (quién, cuándo, qué cambió y documento de sustento)'],
                        ['clave' => 's3', 'texto' => 'Segregación de funciones (quien registra o ejecuta un pago no debe aprobarlo) y controles SOX'],
                        ['clave' => 's4', 'texto' => 'Conciliaciones periódicas entre sistema operativo y registro contable/pago para cerrar brechas'],
                    ],
                    'practica'       => 'Explica cómo validarías al 100% una tabla de pagos u órdenes en vez de revisar solo una muestra.',
                    'idea_contenido' => 'Pasar de revisar documentos uno por uno a auditar el 100% de registros con código.',
                ],
                [
                    'clave'          => 'rm_c3',
                    'nivel'          => 2,
                    'carril'         => 'conceptual',
                    'titulo'         => 'Riesgo de Crédito, Clasificación SBS y MIS de Cobranzas',
                    'sustento'       => 'Res. SBS N° 11356-2008 (Clasificación del Deudor y Provisiones) y noción de NIIF 9 — lenguaje diario en Riesgo de Crédito y Cobranzas.',
                    'que_dominar'    => 'Conectar la normativa de cartera con tu experiencia previa en cobranzas e indicadores MIS.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => '5 categorías de clasificación del deudor SBS: Normal (0), CPP (1), Deficiente (2), Dudoso (3) y Pérdida (4)'],
                        ['clave' => 's2', 'texto' => 'Provisiones genéricas vs. específicas (Res. SBS 11356-2008) y concepto base de pérdida esperada (NIIF 9)'],
                        ['clave' => 's3', 'texto' => 'Tramos de cobranza: preventiva (antes de vencer), temprana (1–30d), tardía (>30d) y castigada'],
                        ['clave' => 's4', 'texto' => 'KPIs operativos: contactabilidad, intensidad de gestión, tasa de promesa de pago (PP) y recupero'],
                        ['clave' => 's5', 'texto' => 'Análisis dinámico de cartera: roll rates (flujo entre tramos de mora) y cosechas (vintages)'],
                    ],
                    'practica'       => 'Une tu experiencia en V&V con lenguaje SBS/MIS: cómo evoluciona una cartera de Normal a CPP y cómo se mide.',
                    'idea_contenido' => 'Lo que aprendí haciendo cobranzas y cómo se traduce hoy a clasificación SBS y métricas MIS.',
                ],
                [
                    'clave'          => 'rm_c4',
                    'nivel'          => 3,
                    'carril'         => 'conceptual',
                    'titulo'         => 'Integridad Pública (SIP-PCM), SCI y Compliance Privado (Ley 30424)',
                    'sustento'       => 'Modelo de Integridad Pública (SIP-PCM), Sistema de Control Interno (Contraloría) y Ley N° 30424 (Modelo de Prevención de Delitos – SMV): el tronco donde Ciencia Política tiene mayor encaje.',
                    'que_dominar'    => 'Usar un mismo método de riesgos, matrices y controles tanto en el Estado (OII/SCI/OPPM) como en empresas privadas (Compliance/SPLAFT).',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Modelo de Integridad Pública (SIP-PCM / ENAP): gestión de riesgos de corrupción, conflictos de interés y canal de denuncias'],
                        ['clave' => 's2', 'texto' => 'Sistema de Control Interno (SCI – Contraloría / ENC): ejes, productos, planes de acción y seguimiento en OPPM'],
                        ['clave' => 's3', 'texto' => 'Compliance corporativo privado (Ley 30424 – MPD) y mapa de reguladores (SBS, SMV, INDECOPI)'],
                        ['clave' => 's4', 'texto' => 'Pitch de 1 minuto: politólogo especializado en riesgo, integridad y cumplimiento que usa datos (SQL/Power BI/Python) para detectar fraude'],
                    ],
                    'practica'       => 'Haz un cuadro comparativo de 1 página uniendo Integridad/SCI (Estado) y Ley 30424/SPLAFT (privado) sobre un mismo proceso de pagos.',
                    'idea_contenido' => 'El mismo método de riesgos y controles sirve para Integridad en el Estado y Cumplimiento en el sector privado.',
                ],
                // Carril Técnico
                [
                    'clave'          => 'rm_t1',
                    'nivel'          => 1,
                    'carril'         => 'tecnico',
                    'titulo'         => 'SQL y Pandas para Auditoría y Clasificación SBS',
                    'sustento'       => 'Requisitos técnicos reales en avisos de Asistente/Analista de Riesgos en BCP, BBVA e Interbank: SQL + Python/R + Excel.',
                    'que_dominar'    => 'Clasificar cartera, detectar inconsistencias y conciliar bases automáticamente.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Clasificar cartera en Normal / CPP / Deficiente / Dudoso / Pérdida con CASE WHEN según días de atraso'],
                        ['clave' => 's2', 'texto' => 'Calcular provisión estimada por tramo y % de cartera deteriorada (CPP a Pérdida)'],
                        ['clave' => 's3', 'texto' => 'Detectar duplicados exactos/parciales y pagos sin sustento (LEFT JOIN ... WHERE IS NULL)'],
                        ['clave' => 's4', 'texto' => 'Identificar saltos de correlativos o fechas fuera de secuencia usando LAG() en SQL'],
                        ['clave' => 's5', 'texto' => 'Conciliar 2 bases en Pandas con merge(..., indicator=True) aislando discrepancias'],
                    ],
                    'practica'       => 'Crea un script SQL/Pandas que clasifique una cartera ficticia por tramos SBS y saque discrepancias.',
                    'idea_contenido' => 'Cómo conciliar dos bases en 5 segundos con Pandas en vez de sufrir con BUSCARV.',
                ],
                [
                    'clave'          => 'rm_t2',
                    'nivel'          => 2,
                    'carril'         => 'tecnico',
                    'titulo'         => 'Tablero MIS de Cartera, Mora y KRIs en Power BI',
                    'sustento'       => 'Base de los comités mensuales de Riesgos y jefaturas de Cobranzas/Operaciones en entidades financieras.',
                    'que_dominar'    => 'Diseñar el tablero ejecutivo de cartera, mora y alertas de riesgo operacional.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Mostrar distribución de saldo y clientes por categoría SBS (Normal a Pérdida) y tramo de mora'],
                        ['clave' => 's2', 'texto' => 'Graficar KRIs (mora temprana, roll rate Normal → CPP, eventos de pérdida operacional)'],
                        ['clave' => 's3', 'texto' => 'Medir cumplimiento de promesas de pago y recupero acumulado vs. meta por canal/gestor'],
                        ['clave' => 's4', 'texto' => 'Incluir semáforos con umbrales (apetito de riesgo: verde / ámbar / rojo) para decisión en comité'],
                    ],
                    'practica'       => 'Diseña una maqueta de tablero MIS de cartera/riesgos con datos ficticios limpios.',
                    'idea_contenido' => 'Qué pondría en un tablero MIS de riesgos y cobranzas para decidir en 10 segundos.',
                ],
                [
                    'clave'          => 'rm_t3',
                    'nivel'          => 2,
                    'carril'         => 'tecnico',
                    'titulo'         => 'Automatización de Reportes Regulatorios y Operativos',
                    'sustento'       => 'Reduce directamente el riesgo operacional por error manual en Excel (uno de los focos de Res. SBS 2116-2009).',
                    'que_dominar'    => 'Eliminar reportes manuales semanales/mensuales con flujos reproducibles y auditables.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Estandarizar nombres y estructura de carpeta de entrada con fecha de corte'],
                        ['clave' => 's2', 'texto' => 'Validar columnas obligatorias, tipos y suma de control antes de procesar'],
                        ['clave' => 's3', 'texto' => 'Automatizar limpieza y consolidación con Power Query o script Python'],
                        ['clave' => 's4', 'texto' => 'Generar salida lista para gerencia/auditoría con log de ejecución y totales conciliados'],
                    ],
                    'practica'       => 'Describe en tu portafolio cómo automatizaste reportes de pagos y saldos.',
                    'idea_contenido' => 'La diferencia entre «hacer reportes» y construir un pequeño sistema que los genere solo.',
                ],
                [
                    'clave'          => 'rm_t4',
                    'nivel'          => 3,
                    'carril'         => 'tecnico',
                    'titulo'         => 'Estados Financieros y Ratios de Riesgo Bancario',
                    'sustento'       => 'Capitaliza tu curso de Estados Financieros (220 h) aplicándolo a reportes públicos de bancos y cajas en el portal SBS.',
                    'que_dominar'    => 'Leer balances reales de entidades peruanas y entender cómo la mora golpea resultados.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Ubicar colocaciones, provisiones, depósitos y patrimonio en Balance General y Estado de Resultados'],
                        ['clave' => 's2', 'texto' => 'Calcular ratio de morosidad (cartera atrasada / colocaciones brutas) y cobertura de provisiones'],
                        ['clave' => 's3', 'texto' => 'Evaluar liquidez, endeudamiento y cómo el deterioro de cartera impacta el patrimonio efectivo'],
                        ['clave' => 's4', 'texto' => 'Descargar 1 reporte financiero público SBS (BCP, Mibanco o Caja) y sacar 4 conclusiones'],
                    ],
                    'practica'       => 'Calcula 4 ratios básicos sobre el estado financiero público de un banco o caja peruana.',
                    'idea_contenido' => 'Traducir ratios financieros a decisiones simples de riesgo cuando vienes de datos.',
                ],
            ],
        ],

        'ti_practicas' => [
            'clave'        => 'ti_practicas',
            'nombre'       => 'Bonus TI',
            'subtitulo'    => 'Datos, Business Intelligence y Automatización',
            'rol_estrategico'      => 'secundaria',
            'etiqueta_estrategica' => 'Bonus, no es un puesto',
            'cv_asociado'          => 'AV-CV-RIESGO.pdf',
            'por_que_esta_ruta'    => 'No buscas prácticas ni puestos de TI. Estas paradas te dan SQL, Power BI, Excel y Python para destacar en fraude, riesgos y back office, donde pocos postulantes los manejan.',
            'puertas_entrada'      => [
                'Reportes y MIS dentro de un área de riesgos, fraude o cobranzas (SQL, Power BI, Excel avanzado).',
                'Automatizar tareas repetitivas de back office (Power Query, Power Automate, Python).',
                'Reglas y consultas para detectar anomalías, ya dentro de un equipo de fraude o riesgos.',
            ],
            'storytelling' => 'practicas',
            'enfoque'      => 'Es un complemento de eficiencia: ya usaste SQL, Power BI, Excel avanzado y Python en casos reales. Se cuenta como valor agregado, nunca como «desarrollador» o «practicante».',
            'como_empezar' => [
                'Semana 1 (no te disperses): enfócate solo en Nivel 1 — repasa SQL (ti_t1) y el ciclo de vida del dato (ti_c1). Son el 70% de las preguntas de filtro.',
                'Semana 2: combina Pandas (ti_t3) + Power Query (ti_t2) limpiando un archivo real y sube un ejemplo pequeño a GitHub.',
                'Semanas 3–4: cierra Power BI con esquema estrella (ti_c3 + ti_t4) y deja listos tus 2 repositorios con capturas (ti_t5).',
            ],
            'hitos'        => [
                // Carril Conceptual
                [
                    'clave'          => 'ti_c1',
                    'nivel'          => 1,
                    'carril'         => 'conceptual',
                    'titulo'         => 'Ciclo de vida del dato',
                    'sustento'       => 'En entrevistas de puestos que trabajan con reportes evalúan si sabes qué pasa antes del gráfico: calidad, grano y consistencia.',
                    'que_dominar'    => 'Captura en origen, validación/limpieza, modelado, cálculo de KPIs y entrega para decisión.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Identificar origen y formato real (CSV, Excel, API, BD transaccional)'],
                        ['clave' => 's2', 'texto' => 'Detectar nulos, duplicados, espacios invisibles y formatos de fecha rotos'],
                        ['clave' => 's3', 'texto' => 'Separar capa cruda (inmutable) de capa limpia/procesada'],
                        ['clave' => 's4', 'texto' => 'Definir el grano de la tabla (qué representa exactamente cada fila)'],
                        ['clave' => 's5', 'texto' => 'Validar totales y conteos contra la fuente antes de graficar'],
                    ],
                    'practica'       => 'Toma un Excel o tabla real de tu trabajo y dibuja en 5 pasos cómo pasa de dato crudo a indicador.',
                    'idea_contenido' => 'Por qué limpiar datos toma más tiempo que hacer el gráfico bonito (y cómo lo resolví en un caso real).',
                ],
                [
                    'clave'          => 'ti_c2',
                    'nivel'          => 1,
                    'carril'         => 'conceptual',
                    'titulo'         => 'Bases de datos relacionales (1FN–3FN)',
                    'sustento'       => 'Base obligatoria en pruebas de prácticas TI: diseñar tablas sin redundancia y evitar registros huérfanos.',
                    'que_dominar'    => 'Clave primaria (PK), foránea (FK), integridad referencial, cardinalidad y normalización.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Distinguir PK natural vs. PK subrogada (INTEGER AUTOINCREMENT)'],
                        ['clave' => 's2', 'texto' => 'Modelar relaciones 1:N y N:M (usando tabla puente intermedia)'],
                        ['clave' => 's3', 'texto' => 'Explicar 1FN (valores atómicos), 2FN y 3FN sin memorizar definiciones académicas'],
                        ['clave' => 's4', 'texto' => 'Saber cuándo usar ON DELETE CASCADE vs. ON DELETE SET NULL'],
                    ],
                    'practica'       => 'Explica en voz alta el modelo de este Gestor (postulaciones → seguimientos / fichas_puesto).',
                    'idea_contenido' => 'Explicando claves foráneas e integridad referencial usando el gestor que construí en SQLite.',
                ],
                [
                    'clave'          => 'ti_c3',
                    'nivel'          => 2,
                    'carril'         => 'conceptual',
                    'titulo'         => 'Modelado dimensional para BI',
                    'sustento'       => 'Estándar Kimball usado en áreas de BI de banca, retail y telecomunicaciones en Perú para tableros en Power BI.',
                    'que_dominar'    => 'Tabla de hechos vs. dimensiones, esquema estrella y granularidad en Power BI.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Diferenciar tabla de hechos (eventos/métricas) de tabla de dimensiones (atributos)'],
                        ['clave' => 's2', 'texto' => 'Explicar por qué un esquema estrella rinde mejor que una sábana plana en BI'],
                        ['clave' => 's3', 'texto' => 'Evitar relaciones muchos-a-muchos y filtros bidireccionales innecesarios'],
                        ['clave' => 's4', 'texto' => 'Diseñar una tabla calendario dedicada para cálculos de tiempo'],
                    ],
                    'practica'       => 'Diseña en papel un esquema estrella para un tablero de postulaciones o cobranzas.',
                    'idea_contenido' => 'Por qué en Power BI conviene separar hechos de dimensiones en vez de usar una sola sábana gigante.',
                ],
                [
                    'clave'          => 'ti_c4',
                    'nivel'          => 2,
                    'carril'         => 'conceptual',
                    'titulo'         => 'Diseño de KPIs de negocio',
                    'sustento'       => 'Distingue a quien solo hace gráficos de un analista útil para el negocio: saber qué métrica mueve decisiones.',
                    'que_dominar'    => 'Definir numerador, denominador, frecuencia y umbral de acción sin métricas decorativas.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Redactar ficha de KPI: nombre, fórmula exacta (numerador/denominador) y fuente'],
                        ['clave' => 's2', 'texto' => 'Distinguir métricas de vanidad (conteos sueltos) vs. métricas accionables'],
                        ['clave' => 's3', 'texto' => 'Definir frecuencia de corte y umbral de alerta (qué se hace si cae)'],
                        ['clave' => 's4', 'texto' => 'Diferenciar indicador líder (predictivo) vs. indicador rezagado (resultado)'],
                    ],
                    'practica'       => 'Redacta la ficha técnica de 3 KPIs (ej. tasa de respuesta, recupero de cartera, tiempo de ciclo).',
                    'idea_contenido' => 'Un indicador sin denominador ni acción detrás es solo un número decorativo.',
                ],
                [
                    'clave'          => 'ti_c5',
                    'nivel'          => 3,
                    'carril'         => 'conceptual',
                    'titulo'         => 'Fundamentos web y flujo Git/GitHub',
                    'sustento'       => 'Requisito transversal en equipos de TI y desarrollo: trabajar con control de versiones y entender el flujo cliente-servidor.',
                    'que_dominar'    => 'Ciclo HTTP, CRUD básico, ramas en Git y documentación entendible para reclutadores.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Explicar GET vs. POST y códigos HTTP clave (200, 302, 404, 500)'],
                        ['clave' => 's2', 'texto' => 'Entender flujo CRUD completo (Create, Read, Update, Delete) sobre BD'],
                        ['clave' => 's3', 'texto' => 'Usar git status, add, commit, branch y push sin miedo a romper nada'],
                        ['clave' => 's4', 'texto' => 'Escribir un README que explique en 30s problema, stack, capturas y cómo correr'],
                    ],
                    'practica'       => 'Revisa el README de tus repositorios para que cualquiera entienda en 30s qué problema resuelven.',
                    'idea_contenido' => 'Lo mínimo de Git y HTTP que te piden apenas entras a prácticas de TI.',
                ],
                // Carril Técnico
                [
                    'clave'          => 'ti_t1',
                    'nivel'          => 1,
                    'carril'         => 'tecnico',
                    'titulo'         => 'SQL sólido de entrevistas',
                    'sustento'       => 'Filtro técnico frecuente en pruebas de riesgos, fraude y MIS en Perú; suele evaluarse en vivo o con casos de negocio.',
                    'que_dominar'    => 'Consultas relacionales, manejo seguro de nulos y funciones de ventana sobre casos reales.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'INNER JOIN vs. LEFT JOIN (y detectar registros sin coincidencia con IS NULL)'],
                        ['clave' => 's2', 'texto' => 'GROUP BY + agregaciones, diferencia WHERE vs. HAVING, y manejo seguro con COALESCE / NULLIF'],
                        ['clave' => 's3', 'texto' => 'CASE WHEN para segmentar categorías o contar condicionales en un solo SELECT'],
                        ['clave' => 's4', 'texto' => 'CTEs (WITH) para ordenar consultas complejas en pasos legibles'],
                        ['clave' => 's5', 'texto' => 'Window Functions: ROW_NUMBER() (top N por grupo), LAG() (mes vs anterior) y SUM() OVER'],
                    ],
                    'practica'       => 'Resuelve 10 consultas sobre SQLite: top N por grupo, variación mes a mes y detección de duplicados.',
                    'idea_contenido' => 'Las 4 consultas SQL que más sirven para revisar datos en riesgos y cobranzas.',
                ],
                [
                    'clave'          => 'ti_t2',
                    'nivel'          => 1,
                    'carril'         => 'tecnico',
                    'titulo'         => 'Excel avanzado + Power Query + Power Automate',
                    'sustento'       => 'En empresas peruanas (incluso bancos grandes) el día a día operativo sigue pasando por Excel + entorno Microsoft 365.',
                    'que_dominar'    => 'Limpieza repetible y automatización operativa en el entorno Microsoft.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Conectar carpeta/CSV en Power Query y aplicar pasos de limpieza reutilizables'],
                        ['clave' => 's2', 'texto' => 'Hacer Merge (equivalente a JOIN) y Append (apilar archivos mensuales) en Power Query'],
                        ['clave' => 's3', 'texto' => 'Dominar BUSCARX/INDICE+COINCIDIR, SUMAR.SI.CONJUNTO y tablas dinámicas limpias'],
                        ['clave' => 's4', 'texto' => 'Armar 1 flujo simple en Power Automate (ej. guardar adjunto o notificar archivo nuevo)'],
                    ],
                    'practica'       => 'Documenta un flujo antes/después donde Power Query reduzca trabajo manual repetitivo.',
                    'idea_contenido' => 'Cómo dejar de copiar y pegar CSVs cada lunes usando Power Query.',
                ],
                [
                    'clave'          => 'ti_t3',
                    'nivel'          => 2,
                    'carril'         => 'tecnico',
                    'titulo'         => 'Python + Pandas sobre datos reales',
                    'sustento'       => 'Diferenciador directo frente a postulantes que solo manejan Excel: automatiza ETLs locales y limpieza masiva.',
                    'que_dominar'    => 'Limpieza, cruce y resumen automático de archivos con Pandas.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Leer y validar CSV/Excel con read_csv / read_excel (encoding UTF-8, separadores)'],
                        ['clave' => 's2', 'texto' => 'Limpiar nulos (isna, fillna, dropna), espacios (str.strip) y fechas (to_datetime)'],
                        ['clave' => 's3', 'texto' => 'Detectar y tratar duplicados (duplicated, drop_duplicates con subset)'],
                        ['clave' => 's4', 'texto' => 'Cruzar tablas con pd.merge() y resumir métricas con groupby().agg()'],
                        ['clave' => 's5', 'texto' => 'Exportar reporte limpio a Excel (.xlsx) o insertar en SQLite'],
                    ],
                    'practica'       => 'Arma un script corto en Pandas que limpie una base sucia y genere un resumen automático.',
                    'idea_contenido' => 'Pasando reportes repetitivos de Excel manual a un script de Pandas de 40 líneas.',
                ],
                [
                    'clave'          => 'ti_t4',
                    'nivel'          => 2,
                    'carril'         => 'tecnico',
                    'titulo'         => 'Power BI práctico y DAX base',
                    'sustento'       => 'En Power BI las entrevistas distinguen entre quien solo arrastra gráficos y quien entiende contexto de filtro y medidas.',
                    'que_dominar'    => 'Modelo estrella, medidas explícitas en DAX y diseño sobrio de 1 pantalla.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Armar relaciones 1:N en dirección única con tabla calendario marcada'],
                        ['clave' => 's2', 'texto' => 'Diferenciar medida explícita vs. columna calculada y usar DIVIDE() seguro'],
                        ['clave' => 's3', 'texto' => 'Usar CALCULATE() modificando contexto de filtro y SUMX() para iteraciones'],
                        ['clave' => 's4', 'texto' => 'Aplicar inteligencia de tiempo básica (MTD, YTD, SAMEPERIODLASTYEAR)'],
                    ],
                    'practica'       => 'Publica capturas de 1 tablero con 3–4 KPIs claros y filtros útiles.',
                    'idea_contenido' => '3 errores típicos al empezar en Power BI (y cómo ordenarlos con modelo estrella).',
                ],
                [
                    'clave'          => 'ti_t5',
                    'nivel'          => 3,
                    'carril'         => 'tecnico',
                    'titulo'         => 'Portafolio verificable en GitHub',
                    'sustento'       => 'Compensa la falta de prácticas previas en TI con evidencia técnica pública, ordenada y sin datos sensibles.',
                    'que_dominar'    => '2 proyectos públicos claros con capturas, esquema y pitch de 90 segundos.',
                    'subpuntos'      => [
                        ['clave' => 's1', 'texto' => 'Mantener GestorPostulaciones limpio en GitHub con capturas y decisiones documentadas'],
                        ['clave' => 's2', 'texto' => 'Subir 1 proyecto de Datos/BI (dataset público o sintético + SQL/Pandas + tablero)'],
                        ['clave' => 's3', 'texto' => 'Verificar que ningún repo filtre datos personales, contraseñas o archivos .sqlite reales'],
                        ['clave' => 's4', 'texto' => 'Practicar pitch de 90s: problema real → qué construí → cómo lo verifiqué'],
                    ],
                    'practica'       => 'Prepara un pitch de 90 segundos explicando arquitectura, problema real y resultado de cada proyecto.',
                    'idea_contenido' => 'Cómo muestro mis proyectos propios cuando postulo a prácticas sin tener años en TI.',
                ],
            ],
        ],
    ];
}

/**
 * Guía de arranque en español llano (sin asumir jerga previa) para cada hito.
 * Pensada para que alguien que recién empieza sepa qué es exactamente cada
 * sigla y qué hacer en sus primeros 30 minutos.
 */
function roadmap_guias_inicio(): array {
    return [
        // Ruta 1 — TI
        'ti_c1' => 'En simple: los datos casi nunca llegan listos para graficar. Primero vienen sucios (fechas mezcladas, espacios, filas repetidas). Arranca en 30 min abriendo cualquier Excel tuyo y anotando qué 3 errores habría que limpiar antes de sumar totales.',
        'ti_c2' => 'En simple: en vez de meter todo en una tabla gigante que repite datos, separas entidades (ej. postulaciones y seguimientos) y las unes con un ID. Arranca dibujando en papel 2 tablas con flecha 1 a muchos y revisando qué pasa si borras el padre.',
        'ti_c3' => 'En simple: en Power BI se trabaja en «estrella»: al centro va la tabla con los números/eventos (hechos) y alrededor las tablas que describen quién, qué y cuándo (dimensiones). Arranca distinguiendo en una hoja qué columnas son números a sumar y cuáles son filtros.',
        'ti_c4' => 'En simple: «tuvimos 40 llamadas» no es un KPI útil; «40% de contactabilidad (40 contactados / 100 marcados) con meta mínima de 35%» sí lo es. Arranca definiendo numerador, denominador y meta de 3 indicadores que ya conozcas.',
        'ti_c5' => 'En simple: cuando abres una web haces GET (pedir datos) y cuando envías un formulario haces POST (guardar). Git guarda el historial de tu código para no perder cambios. Arranca revisando tus últimos 5 commits con git log --oneline.',
        'ti_t1' => 'En simple: el 80% de las pruebas técnicas en Perú preguntan unir dos tablas (JOIN), agrupar (GROUP BY), clasificar con CASE WHEN y rankear por grupo (ROW_NUMBER / LAG). Arranca practicando 3 consultas sobre tu propia base SQLite en 30 min.',
        'ti_t2' => 'En simple: Power Query es el grabador inteligente de limpieza de Excel; limpias una vez y al mes siguiente solo das «Actualizar». Arranca cargando un CSV desde Datos → Obtener datos y quitando columnas/nulos sin tocar la hoja a mano.',
        'ti_t3' => 'En simple: Pandas es como un Excel programable que no se cuelga con 500 mil filas. Arranca con un script de 15 líneas que lea un CSV, muestre .info() y .isna().sum(), y exporte el archivo limpio.',
        'ti_t4' => 'En simple: una columna calculada ocupa memoria fila por fila; una medida DAX se calcula al vuelo según los filtros del usuario. Arranca creando 1 tabla calendario y 2 medidas simples (Total y % con DIVIDE).',
        'ti_t5' => 'En simple: un reclutador pasa 30 segundos en tu GitHub; si no ve una captura y una explicación clara al inicio, cierra la pestaña. Arranca escribiendo 5 líneas en tu README respondiendo: qué problema resuelve y cómo se usa.',

        // Ruta 2 — Fraude
        'fr_c1' => 'En simple: phishing es correo falso, smishing es SMS falso, vishing es llamada de falso asesor, SIM swapping es clonar tu chip para robar SMS de clave y ATO es cuando entran a tu banca móvil. Arranca anotando 1 ejemplo real peruano de cada uno.',
        'fr_c2' => 'En simple: cuando una regla salta (ej. transferencia rara a las 3 a.m.), el analista revisa el historial del cliente, decide si llama o bloquea preventivamente y tipifica el caso. Arranca escribiendo qué 4 preguntas le harías al cliente en esa llamada.',
        'fr_c3' => 'En simple: un contracargo (chargeback) ocurre cuando el cliente desconoce un consumo con tarjeta y su banco (emisor) disputa el cobro al banco del comercio (adquirente). Arranca separando en una hoja qué es fraude real vs. cliente que olvidó su compra.',
        'fr_c4' => 'En simple: Fraude busca evitar robos directos al cliente/banco; PLAFT busca detectar dinero de origen ilícito (lavado). KYC es saber quién es tu cliente; ROS es el reporte oficial a la UIF-SBS. Arranca leyendo un resumen de 1 página de KYC y ROS.',
        'fr_c5' => 'En simple: si bloqueas demasiado, el cliente legítimo se molesta y deja de usar la tarjeta (falso positivo); si bloqueas muy poco, el banco pierde dinero (falso negativo). Arranca redactando en 3 líneas cómo explicarías ese equilibrio.',
        'fr_t1' => 'En simple: una «regla de velocidad» busca muchas operaciones seguidas en pocos minutos; un «pico de monto» compara lo gastado hoy contra el promedio normal del cliente. Arranca escribiendo 1 consulta SQL con AVG() OVER (PARTITION BY cliente_id).',
        'fr_t2' => 'En simple: si una regla genera 100 alertas y 98 eran clientes reales, la regla sirve mal (98% falsos positivos). Arranca armando una tabla en Excel con 20 alertas ficticias y calcula tasa de acierto y monto prevenido.',
        'fr_t3' => 'En simple: la Res. SBS 504-2021 exige seguridad en canales digitales (claves dinámicas, monitoreo). Aunque exista MFA/OTP, la ingeniería social engaña al cliente para que dicte el código. Arranca revisando qué datos trae un log básico (IP, hora, dispositivo).',
        'fr_t4' => 'En simple: el certificado PLAFT del portal SBS es gratuito y te da respaldo formal inmediato en el CV. Arranca entrando al portal SBS, revisando los módulos y fijando una fecha límite esta misma semana.',

        // Ruta 3 — Riesgos / Cumplimiento / MIS
        'rm_c1' => 'En simple: imagina un banco en 3 capas (Tres Líneas de Defensa): 1ra línea opera/vende, 2da línea (Riesgos y Cumplimiento) revisa y reta controles, 3ra línea (Auditoría) verifica todo. RCSA es la matriz donde anotas qué puede fallar (riesgo), qué tan probable/grave es y qué control lo frena. BEP es el registro de pérdidas que ya ocurrieron y KRI es una señal temprana antes de que ocurra la pérdida. Arranca leyendo 15 min sobre «Tres Líneas de Defensa» y «matriz RCSA».',
        'rm_c2' => 'En simple: antes el auditor revisaba 20 expedientes al azar (muestreo); hoy con SQL/Python puedes revisar el 100% de pagos en segundos (auditoría continua). Segregación de funciones significa que quien crea un pago no puede ser el mismo que lo aprueba. Arranca pensando qué 2 errores automáticos buscarías en una tabla de pagos.',
        'rm_c3' => 'En simple: en Perú la SBS clasifica a todo deudor del 0 al 4 según sus días de atraso: Normal (al día), CPP (problemas potenciales), Deficiente, Dudoso y Pérdida. Mientras peor la categoría, más dinero debe guardar el banco como «provisión» por si no cobra. Roll rate es qué % pasó de un tramo al siguiente (ej. de Normal a CPP). Arranca memorizando las 5 categorías y conectándolas con lo que ya viviste en cobranzas.',
        'rm_c4' => 'En simple: la SBS supervisa bancos, cajas, financieras y seguros; la SMV supervisa bolsa/mercado de valores; INDECOPI ve reclamos de consumidores. El Oficial de Cumplimiento asegura que la empresa cumpla las normas SBS y SPLAFT sin multas. Arranca ensayando en 60s por qué Ciencia Política + trazabilidad + SQL encajan perfecto ahí.',
        'rm_t1' => 'En simple: usas SQL CASE WHEN para asignar automáticamente Normal/CPP/Deficiente/Dudoso/Pérdida según días de atraso, y Pandas merge(..., indicator=True) para ver qué registros están en la base A pero faltan en la base B. Arranca con 10 filas de ejemplo en SQLite o Python.',
        'rm_t2' => 'En simple: un tablero MIS de Riesgos responde en 10 segundos: cuánta plata está en cada categoría SBS, si la mora está subiendo respecto al mes pasado y qué indicadores pasaron el límite permitido (semáforo verde/ámbar/rojo). Arranca bocetando las 4 cajas en una hoja.',
        'rm_t3' => 'En simple: hacer reportes copiando y pegando en Excel genera «riesgo operacional» (un error de fórmula arruina un reporte regulatorio). Automatizar con Power Query o Python elimina el error manual y deja un log auditable. Arranca listando los pasos de 1 reporte que ya hiciste a mano.',
        'rm_t4' => 'En simple: en un banco las «colocaciones» son los préstamos otorgados; si sube la morosidad, el banco debe aumentar sus «provisiones» (gasto) y baja su utilidad. Arranca bajando 1 balance público del portal SBS (BCP o Mibanco) y ubicando esos 3 números.',
    ];
}

function roadmap_guia_inicio_hito(string $hito_clave): string {
    $guias = roadmap_guias_inicio();
    return $guias[$hito_clave] ?? '';
}

/**
 * Guía de generación de contenido por red social (bitácora real, cero marketing).
 */
function roadmap_guia_contenido(): array {
    return [
        [
            'clave'      => 'linkedin',
            'nombre'     => 'LinkedIn',
            'red_marca'  => 'linkedin',
            'rol'        => 'Vitrina profesional para reclutadores de Banca, TI y Riesgos',
            'frecuencia' => '2 veces por semana',
            'formato'    => 'Texto de bitácora (150–250 palabras) + captura real de código, SQL o tablero',
            'tono'       => 'Sobrio, concreto, en primera persona. Sin frases de influencer ni listas con emojis.',
            'ideas'      => [
                [
                    'titulo'       => 'Cómo crucé normativa, cobranzas y datos para elegir mi rumbo en el privado',
                    'storytelling' => 'estado_a_privado',
                    'idea'         => 'Vengo del sector público y de Ciencia Política, pero en cada puesto terminé armando bases y scripts. Hoy me di cuenta de que mi cruce real es Datos + Control/Riesgo.',
                    'angulo'       => 'Reflexión honesta de posicionamiento sin sonar a gurú.',
                ],
                [
                    'titulo'       => 'El sistema propio que armé para no llegar perdido a llamadas de entrevistas',
                    'storytelling' => 'transversal',
                    'idea'         => 'Cuando postulas a puestos distintos (datos, cobranzas, cumplimiento) y te llaman sin avisar, te quedas en blanco. Por eso agregué fichas conceptuales por postulación en mi gestor PHP + SQLite.',
                    'angulo'       => 'Mostrar problema real → solución técnica simple con captura.',
                ],
                [
                    'titulo'       => '3 consultas SQL que estoy practicando para detección de anomalías en banca',
                    'storytelling' => 'practicas',
                    'idea'         => 'Estudiando fraude entry level armé ejemplos de reglas de velocidad, montos atípicos con Window Functions y horarios raros. Comparto el razonamiento detrás.',
                    'angulo'       => 'Aporte técnico concreto que demuestra criterio, no solo sintaxis.',
                ],
            ],
        ],
        [
            'clave'      => 'x',
            'nombre'     => 'X (Twitter)',
            'red_marca'  => 'x',
            'rol'        => 'Cuaderno público diario de aprendizaje y micro-análisis',
            'frecuencia' => '3–4 veces por semana',
            'formato'    => 'Post corto (<280 caracteres) o hilo de 3–5 tuits desarmando un concepto',
            'tono'       => 'Directo, conversacional, sin relleno ni hashtags excesivos.',
            'ideas'      => [
                [
                    'titulo'       => 'Hilo corto: 4 tipos de cobranza explicados sin tecnicismos',
                    'storytelling' => 'estado_a_privado',
                    'idea'         => 'Preventiva, temprana, tardía y castigada: qué cambia en cada tramo y qué indicadores importan de verdad.',
                    'angulo'       => 'Hilo de 4 tuits claros basado en experiencia real.',
                ],
                [
                    'titulo'       => 'Lo que diferencia postular al Estado vs. sector privado en tiempos de respuesta',
                    'storytelling' => 'estado_a_privado',
                    'idea'         => 'En el Estado esperas semanas un cronograma CAS; en el privado te llaman a las 2 horas para filtro telefónico. Hay que estar listo distinto.',
                    'angulo'       => 'Observación real del día a día sin queja.',
                ],
                [
                    'titulo'       => 'Nota rápida construyendo mi gestor en PHP puro sin frameworks',
                    'storytelling' => 'practicas',
                    'idea'         => 'Sin frameworks ni dependencias pesadas: PHP + SQLite me deja iterar ideas el mismo día que tengo el problema.',
                    'angulo'       => 'Bitácora técnica breve con captura de pantalla.',
                ],
            ],
        ],
        [
            'clave'      => 'instagram',
            'nombre'     => 'Instagram (Reels + Carruseles)',
            'red_marca'  => 'tiktok',
            'rol'        => 'Cercanía visual: carruseles conceptuales + Reels reutilizados',
            'frecuencia' => '2 veces por semana (1 Reel reutilizado + 1 carrusel sobrio)',
            'formato'    => 'Carrusel de 5 láminas minimalistas / Reel vertical 45–60s',
            'tono'       => 'Visual limpio (estética Pinterest sobria), cero plantillas chillonas.',
            'ideas'      => [
                [
                    'titulo'       => 'Carrusel: Fraude vs. PLAFT — qué mira cada área en un banco',
                    'storytelling' => 'estado_a_privado',
                    'idea'         => '5 láminas directas explicando tipologías de fraude digital vs. prevención de lavado (KYC/UIF).',
                    'angulo'       => 'Educativo claro con estética minimalista oscura/clara.',
                ],
                [
                    'titulo'       => 'Stories/Reel detrás de escena estudiando el roadmap en la noche',
                    'storytelling' => 'practicas',
                    'idea'         => 'Mostrar la rutina real: salir del trabajo, abrir SQLite/SQL y construir piezas de portafolio poco a poco.',
                    'angulo'       => 'Proceso humano real, sin pose motivacional.',
                ],
            ],
        ],
        [
            'clave'      => 'tiktok',
            'nombre'     => 'TikTok',
            'red_marca'  => 'tiktok',
            'rol'        => 'Descubrimiento orgánico con la serie «Del Estado al privado»',
            'frecuencia' => '2–3 videos cortos por semana (mismo video vertical para Reels y Shorts)',
            'formato'    => 'Video vertical 45–60s: gancho en 3s + 1 idea concreta + cierre seco',
            'tono'       => 'Hablado natural a cámara o mostrando pantalla, sin voz de locutor ni exageración.',
            'ideas'      => [
                [
                    'titulo'       => 'Día X pasando del sector público al privado: estudiando fraude y riesgos con SQL',
                    'storytelling' => 'estado_a_privado',
                    'idea'         => 'Contar qué cambié esta semana en mi forma de postular y qué herramienta armé para organizarme.',
                    'angulo'       => 'Serie de bitácora honesta; genera seguimiento del proceso.',
                ],
                [
                    'titulo'       => 'La app que me programé para no quedarme mudo cuando llama un reclutador',
                    'storytelling' => 'transversal',
                    'idea'         => 'Mostrar en pantalla el dashboard y cómo abro la chuleta de llamada de Cobranzas en 2 clics.',
                    'angulo'       => 'Demo rápida de 45 segundos que prueba habilidad técnica real.',
                ],
                [
                    'titulo'       => 'Qué hace realmente un analista de fraude entry level (sin humo)',
                    'storytelling' => 'estado_a_privado',
                    'idea'         => 'Explicar alertas, falsos positivos y SQL de anomalías en menos de un minuto.',
                    'angulo'       => 'Explicación clara de alguien que está dominando las bases.',
                ],
            ],
        ],
        [
            'clave'      => 'youtube_shorts',
            'nombre'     => 'YouTube Shorts',
            'red_marca'  => 'tiktok',
            'rol'        => 'Archivo buscable a largo plazo (SEO de temas técnicos y banca en Perú)',
            'frecuencia' => 'Mismos 2–3 videos verticales de TikTok (cero esfuerzo extra de grabación)',
            'formato'    => 'Short vertical <60s con título descriptivo buscable (ej. «Qué es cobranza preventiva vs temprana»)',
            'tono'       => 'Directo y claro; el título responde exactamente lo que la gente busca en Google/YouTube.',
            'ideas'      => [
                [
                    'titulo'       => 'Cobranza preventiva, temprana, tardía y castigada en 50 segundos',
                    'storytelling' => 'estado_a_privado',
                    'idea'         => 'Explicar los 4 tramos con ejemplos simples para cualquiera que postule a banca o BPO financiero.',
                    'angulo'       => 'Título buscable que sigue trayendo vistas meses después.',
                ],
                [
                    'titulo'       => 'Cómo detecto anomalías básicas con SQL (ejemplo práctico)',
                    'storytelling' => 'practicas',
                    'idea'         => 'Mostrar en pantalla una consulta corta detectando montos repetidos o fuera de rango.',
                    'angulo'       => 'Demostración práctica en menos de 60 segundos.',
                ],
            ],
        ],
    ];
}

/**
 * Mapa plano de todos los hitos indexados por `hito_clave`.
 */
function roadmap_catalogo_hitos(): array {
    $mapa = [];
    foreach (roadmap_rutas() as $ruta_clave => $ruta) {
        foreach ($ruta['hitos'] as $hito) {
            $hito['ruta_clave'] = $ruta_clave;
            $hito['ruta_nombre'] = $ruta['nombre'];
            $hito['storytelling'] = $ruta['storytelling'];
            $mapa[$hito['clave']] = $hito;
        }
    }
    return $mapa;
}

/**
 * Decodifica el JSON de subpuntos completados de un hito.
 */
function decodificar_subpuntos_hito(?string $json): array {
    if ($json === null || trim($json) === '') {
        return [];
    }
    $datos = json_decode($json, true);
    if (!is_array($datos)) {
        return [];
    }
    $limpios = [];
    foreach ($datos as $item) {
        if (is_string($item) && $item !== '') {
            $limpios[] = $item;
        }
    }
    return array_values(array_unique($limpios));
}

/**
 * Devuelve el progreso guardado en BD como mapa [hito_clave => fila].
 * Tolerante si la tabla aún no fue migrada.
 */
function obtener_progreso_roadmap(?PDO $pdo = null): array {
    $db = conexion_roadmap($pdo);
    $existe = (int) $db->query("
        SELECT COUNT(*) FROM sqlite_master
        WHERE type = 'table' AND name = 'roadmap_progreso'
    ")->fetchColumn();
    if ($existe === 0) {
        return [];
    }

    $mapa = [];
    foreach ($db->query('SELECT * FROM roadmap_progreso') as $fila) {
        $fila['marcados'] = decodificar_subpuntos_hito($fila['subpuntos_json'] ?? null);
        $mapa[$fila['hito_clave']] = $fila;
    }
    return $mapa;
}

/**
 * Guarda o actualiza el estado y notas de un hito del catálogo, preservando
 * sus subpuntos marcados si ya existían.
 *
 * @throws InvalidArgumentException si el hito o el estado no son válidos.
 */
function guardar_progreso_hito(string $hito_clave, string $estado, ?string $notas = null, ?PDO $pdo = null): void {
    $catalogo = roadmap_catalogo_hitos();
    if (!isset($catalogo[$hito_clave])) {
        throw new InvalidArgumentException('El hito indicado no existe en el roadmap.');
    }
    if (!in_array($estado, ROADMAP_ESTADOS, true)) {
        throw new InvalidArgumentException('Estado de avance no válido.');
    }

    $notas_limpias = trim((string) $notas);
    $notas_db = $notas_limpias === '' ? null : $notas_limpias;
    $ahora = date('Y-m-d H:i:s');

    $stmt = conexion_roadmap($pdo)->prepare("
        INSERT INTO roadmap_progreso (hito_clave, estado, notas, actualizada)
        VALUES (:clave, :estado, :notas, :actualizada)
        ON CONFLICT(hito_clave) DO UPDATE SET
            estado = excluded.estado,
            notas = CASE WHEN excluded.notas IS NULL THEN roadmap_progreso.notas ELSE excluded.notas END,
            actualizada = excluded.actualizada
    ");
    $stmt->execute([
        ':clave'       => $hito_clave,
        ':estado'      => $estado,
        ':notas'       => $notas_db,
        ':actualizada' => $ahora,
    ]);
}

/**
 * Marca o desmarca un subpunto concreto de un hito y recalcula el estado del
 * hito: 0 marcados -> pendiente; algunos -> en_curso; todos -> dominado.
 *
 * @return array{estado:string, marcados:array}
 * @throws InvalidArgumentException si el hito o el subpunto no existen.
 */
function toggle_subpunto_hito(string $hito_clave, string $subpunto_clave, ?PDO $pdo = null): array {
    $catalogo = roadmap_catalogo_hitos();
    if (!isset($catalogo[$hito_clave])) {
        throw new InvalidArgumentException('El hito indicado no existe en el roadmap.');
    }

    $claves_validas = array_column($catalogo[$hito_clave]['subpuntos'], 'clave');
    if (!in_array($subpunto_clave, $claves_validas, true)) {
        throw new InvalidArgumentException('El subpunto indicado no pertenece a este hito.');
    }

    $db = conexion_roadmap($pdo);
    $progreso = obtener_progreso_roadmap($db);
    $marcados = $progreso[$hito_clave]['marcados'] ?? [];

    if (in_array($subpunto_clave, $marcados, true)) {
        $marcados = array_values(array_filter($marcados, fn($c) => $c !== $subpunto_clave));
    } else {
        $marcados[] = $subpunto_clave;
        // Mantener orden canónico del catálogo
        $marcados = array_values(array_intersect($claves_validas, $marcados));
    }

    $total_sub = count($claves_validas);
    $cant = count($marcados);
    if ($cant === 0) {
        $nuevo_estado = 'pendiente';
    } elseif ($cant >= $total_sub) {
        $nuevo_estado = 'dominado';
    } else {
        $nuevo_estado = 'en_curso';
    }

    $json = $cant === 0 ? null : json_encode($marcados, JSON_UNESCAPED_UNICODE);
    $ahora = date('Y-m-d H:i:s');

    $stmt = $db->prepare("
        INSERT INTO roadmap_progreso (hito_clave, estado, subpuntos_json, actualizada)
        VALUES (:clave, :estado, :subpuntos, :actualizada)
        ON CONFLICT(hito_clave) DO UPDATE SET
            estado = excluded.estado,
            subpuntos_json = excluded.subpuntos_json,
            actualizada = excluded.actualizada
    ");
    $stmt->execute([
        ':clave'       => $hito_clave,
        ':estado'      => $nuevo_estado,
        ':subpuntos'   => $json,
        ':actualizada' => $ahora,
    ]);

    return [
        'estado'   => $nuevo_estado,
        'marcados' => $marcados,
    ];
}

/**
 * Actualiza únicamente las notas de un hito (permitiendo limpiarlas si vienen vacías),
 * conservando su estado actual y sus subpuntos marcados.
 */
function guardar_notas_hito(string $hito_clave, ?string $notas, ?PDO $pdo = null): void {
    $catalogo = roadmap_catalogo_hitos();
    if (!isset($catalogo[$hito_clave])) {
        throw new InvalidArgumentException('El hito indicado no existe en el roadmap.');
    }
    $progreso = obtener_progreso_roadmap($pdo);
    $estado_actual = $progreso[$hito_clave]['estado'] ?? 'pendiente';
    $notas_limpias = trim((string) $notas);
    $notas_db = $notas_limpias === '' ? null : $notas_limpias;

    $stmt = conexion_roadmap($pdo)->prepare("
        INSERT INTO roadmap_progreso (hito_clave, estado, notas, actualizada)
        VALUES (:clave, :estado, :notas, :actualizada)
        ON CONFLICT(hito_clave) DO UPDATE SET
            notas = excluded.notas,
            actualizada = excluded.actualizada
    ");
    $stmt->execute([
        ':clave'       => $hito_clave,
        ':estado'      => $estado_actual,
        ':notas'       => $notas_db,
        ':actualizada' => date('Y-m-d H:i:s'),
    ]);
}

/**
 * Calcula porcentajes y conteos globales, por ruta y por carril (conceptual/técnico).
 */
function resumen_progreso_roadmap(?PDO $pdo = null): array {
    $rutas = roadmap_rutas();
    $progreso = obtener_progreso_roadmap($pdo);

    $global = ['total' => 0, 'dominados' => 0, 'en_curso' => 0, 'pendientes' => 0, 'porcentaje' => 0];
    $por_ruta = [];

    foreach ($rutas as $ruta_clave => $ruta) {
        $conteo_ruta = [
            'total'      => 0,
            'dominados'  => 0,
            'en_curso'   => 0,
            'pendientes' => 0,
            'porcentaje' => 0,
            'carriles'   => [
                'conceptual' => ['total' => 0, 'dominados' => 0, 'porcentaje' => 0],
                'tecnico'    => ['total' => 0, 'dominados' => 0, 'porcentaje' => 0],
            ],
        ];

        foreach ($ruta['hitos'] as $hito) {
            $estado = $progreso[$hito['clave']]['estado'] ?? 'pendiente';
            $carril = $hito['carril'];

            $conteo_ruta['total']++;
            $conteo_ruta['carriles'][$carril]['total']++;
            $global['total']++;

            if ($estado === 'dominado') {
                $conteo_ruta['dominados']++;
                $conteo_ruta['carriles'][$carril]['dominados']++;
                $global['dominados']++;
            } elseif ($estado === 'en_curso') {
                $conteo_ruta['en_curso']++;
                $global['en_curso']++;
            } else {
                $conteo_ruta['pendientes']++;
                $global['pendientes']++;
            }
        }

        $conteo_ruta['porcentaje'] = $conteo_ruta['total'] > 0
            ? (int) round(($conteo_ruta['dominados'] / $conteo_ruta['total']) * 100)
            : 0;
        foreach (ROADMAP_CARRILES as $c) {
            $tot_c = $conteo_ruta['carriles'][$c]['total'];
            $dom_c = $conteo_ruta['carriles'][$c]['dominados'];
            $conteo_ruta['carriles'][$c]['porcentaje'] = $tot_c > 0
                ? (int) round(($dom_c / $tot_c) * 100)
                : 0;
        }

        $por_ruta[$ruta_clave] = $conteo_ruta;
    }

    $global['porcentaje'] = $global['total'] > 0
        ? (int) round(($global['dominados'] / $global['total']) * 100)
        : 0;

    return [
        'global'   => $global,
        'por_ruta' => $por_ruta,
    ];
}

/**
 * Envía un hito del roadmap directamente a `temas_marca` (Marca personal).
 *
 * @throws InvalidArgumentException si el hito no existe.
 */
function enviar_hito_a_marca_personal(string $hito_clave, ?PDO $pdo = null): int {
    $catalogo = roadmap_catalogo_hitos();
    if (!isset($catalogo[$hito_clave])) {
        throw new InvalidArgumentException('El hito indicado no existe en el roadmap.');
    }
    $hito = $catalogo[$hito_clave];
    $lista_sub = implode("\n- ", array_column($hito['subpuntos'], 'texto'));

    return crear_tema_marca([
        'titulo'       => $hito['titulo'],
        'storytelling' => $hito['storytelling'],
        'idea'         => $hito['idea_contenido'] . "\n\nPuntos base:\n- " . $lista_sub,
        'angulo'       => 'Bitácora de aprendizaje (' . $hito['ruta_nombre'] . ' · ' . etiqueta_carril_roadmap($hito['carril']) . ')',
        'estado'       => 'idea',
    ], $pdo);
}

/**
 * Envía una idea de la guía de contenido por red social a `temas_marca`.
 */
function enviar_idea_contenido_a_marca(string $titulo, string $storytelling, string $idea, ?string $angulo = null, ?PDO $pdo = null): int {
    return crear_tema_marca([
        'titulo'       => $titulo,
        'storytelling' => $storytelling,
        'idea'         => $idea,
        'angulo'       => $angulo,
        'estado'       => 'idea',
    ], $pdo);
}
