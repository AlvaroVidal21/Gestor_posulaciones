-- database/schema.sql
-- Esquema de la base de datos del Gestor de Postulaciones.
--
-- La entidad principal (y única) es "postulaciones".
-- No se almacena el estado "Vencido" en BD (ver DEC-003 en docs/05_decisiones.md).
-- El estado "Vencido" se calcula en tiempo de consulta según la regla de negocio:
-- si pasaron más de 15 días desde fecha_ultima_actualizacion y el estado almacenado
-- es "Postulado", entonces se muestra como "Vencido".
--
-- Las fechas incluyen la hora (DEC-005). SQLite no tiene tipo fecha nativo:
-- se guardan como TEXT con el formato "YYYY-MM-DD HH:MM".
--
-- Ver docs/03_entidades.md para la definición completa de atributos.

CREATE TABLE IF NOT EXISTS postulaciones (
    id                       INTEGER PRIMARY KEY AUTOINCREMENT,
    empresa                  TEXT    NOT NULL,
    puesto                   TEXT    NOT NULL,
    plataforma               TEXT    NOT NULL,
    url_oferta               TEXT,
    fecha_postulacion        TEXT    NOT NULL,  -- Formato: YYYY-MM-DD HH:MM
    fecha_ultima_actualizacion TEXT  NOT NULL,  -- Formato: YYYY-MM-DD HH:MM
    estado                   TEXT    NOT NULL CHECK (estado IN ('Postulado', 'Rechazado')),
    -- Prioridad manual del usuario (DEC-007). No afecta el vencimiento ni el estado:
    -- solo ordena la lectura y marca a simple vista los procesos que importan mas.
    -- "Ideal" es la prioridad maxima: procesos que el usuario quiere perseguir
    -- activamente, pidiendo informacion y seguimiento al reclutador.
    prioridad                TEXT    NOT NULL DEFAULT 'Normal' CHECK (prioridad IN ('Ideal', 'Alta', 'Media', 'Normal')),
    -- Marcas de lectura rápida (DEC-014). No son categorías excluyentes ni
    -- cambian estado, vencimiento ni prioridad: solo dicen si la postulación
    -- es una práctica (preprofesional o profesional) y si el puesto es de TI.
    -- Un aviso puede tener las dos marcas a la vez. 0 = sin marca.
    es_practica              INTEGER NOT NULL DEFAULT 0 CHECK (es_practica IN (0, 1)),
    es_ti                    INTEGER NOT NULL DEFAULT 0 CHECK (es_ti IN (0, 1)),
    notas                    TEXT
);

-- Historial de negociaciones (DEC-006 en docs/05_decisiones.md).
-- No modifica el estado de la postulación: registra en qué quedó la
-- conversación con el reclutador. Puede existir sin postulación previa
-- (contacto entrante), por eso postulacion_id es opcional.
CREATE TABLE IF NOT EXISTS seguimientos (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    postulacion_id  INTEGER REFERENCES postulaciones(id) ON DELETE CASCADE,
    empresa         TEXT,
    puesto          TEXT,
    fecha           TEXT NOT NULL,              -- Formato ISO: YYYY-MM-DD HH:MM:SS
    medio           TEXT NOT NULL CHECK (medio IN ('whatsapp','llamada','correo','portal','presencial')),
    contacto        TEXT,
    tipo            TEXT NOT NULL CHECK (tipo IN ('contacto','entrevista','condiciones','oferta','cierre')),
    resultado       TEXT NOT NULL CHECK (resultado IN ('pendiente','interesado','sin_respuesta','descartado','aceptado')),
    detalle         TEXT,
    CHECK (postulacion_id IS NOT NULL OR empresa IS NOT NULL)
);

-- Recordatorios con fecha (DEC-008 en docs/05_decisiones.md).
-- Existe porque el gestor sólo sabía de postulaciones ya hechas: una
-- convocatoria que abre el 14/12 y a la que todavía no te postulaste no
-- tenía dónde vivir. El estado "vencido" NO se almacena: se calcula al leer
-- comparando `fecha` con la fecha de hoy, igual que "Vencido" en postulaciones
-- (DEC-003). `hecho` es manual: lo marca el usuario cuando ya cumplió el
-- recordatorio. La relación con postulaciones es opcional y no arrastra el
-- recordatorio si se borra la postulación (ON DELETE SET NULL).
-- `hora` es opcional y va aparte de `fecha` (DEC-011 en docs/05_decisiones.md):
-- NULL significa recordatorio de todo el día.
CREATE TABLE IF NOT EXISTS recordatorios (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    titulo          TEXT    NOT NULL,
    entidad         TEXT,
    puesto          TEXT,
    url             TEXT,
    fecha           TEXT    NOT NULL,              -- Formato: YYYY-MM-DD
    hora            TEXT,                          -- Formato: HH:MM (24 h); NULL = todo el día
    postulacion_id  INTEGER REFERENCES postulaciones(id) ON DELETE SET NULL,
    notas           TEXT,
    hecho           INTEGER NOT NULL DEFAULT 0 CHECK (hecho IN (0, 1)),
    -- Cancelado (DEC-036): hecho = 1 y aquí el motivo; NULL = cumplido o pendiente.
    motivo_cancelacion TEXT CHECK (motivo_cancelacion IN ('no_sigo', 'plazo_vencido'))
);

-- Acciones estratégicas (DEC-013 en docs/05_decisiones.md).
-- Existe porque el gestor sólo sabía de postulaciones y de recordatorios con
-- fecha: una certificación, un curso, un trámite de licenciatura o una red de
-- contactos no era una postulación y no tenía dónde vivir, así que dependía
-- de la memoria del usuario. El caso que la motivó: obtener el certificado
-- PLAFT del SBS.
-- Es una entidad independiente de postulaciones: no la referencia, no la
-- renombra y no cambia su estado.
-- `frente` ata cada acción a uno de los frentes de búsqueda declarados para
-- que la sección sirva al plan y no sea una lista suelta.
-- `estado` SÍ se almacena (a diferencia de "Vencido" en postulaciones): lo
-- mueve sólo el usuario. `completada` es la marca de tiempo del paso a
-- "hecha" y vuelve a NULL si la acción se reabre, para no dejar un dato que
-- mienta.
CREATE TABLE IF NOT EXISTS acciones_estrategicas (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    titulo          TEXT    NOT NULL,
    detalle         TEXT,
    categoria       TEXT    NOT NULL DEFAULT 'certificacion'
                    CHECK (categoria IN ('certificacion','formacion','experiencia','red','documento','otro')),
    frente          TEXT    NOT NULL DEFAULT 'transversal'
                    CHECK (frente IN ('banca_finanzas','datos_desarrollo','sector_publico','mineria','transversal')),
    estado          TEXT    NOT NULL DEFAULT 'pendiente'
                    CHECK (estado IN ('pendiente','en_curso','hecha','descartada')),
    prioridad       TEXT    NOT NULL DEFAULT 'Media'
                    CHECK (prioridad IN ('Alta','Media','Normal')),
    fecha_objetivo  TEXT,                      -- Formato: YYYY-MM-DD; NULL = sin fecha
    enlace          TEXT,
    notas           TEXT,
    creada          TEXT    NOT NULL,          -- Formato: YYYY-MM-DD HH:MM:SS
    actualizada     TEXT    NOT NULL,          -- Formato: YYYY-MM-DD HH:MM:SS
    completada      TEXT                       -- Formato: YYYY-MM-DD HH:MM:SS; NULL si no está hecha
);

-- Marca personal: temas e ideas crudas de bitácora (DEC-015 en docs/05_decisiones.md).
-- Es una entidad independiente de postulaciones: no la referencia ni altera su
-- estado. Separa el tema/idea cruda del usuario (temas_marca) de cada
-- adaptación por red social (piezas_marca) para soportar X y LinkedIn hoy y
-- TikTok a futuro sin migrar el esquema.
CREATE TABLE IF NOT EXISTS temas_marca (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    titulo          TEXT    NOT NULL,
    storytelling    TEXT    NOT NULL DEFAULT 'estado_a_privado'
                    CHECK (storytelling IN ('estado_a_privado','practicas','transversal')),
    idea            TEXT,
    angulo          TEXT,
    estado          TEXT    NOT NULL DEFAULT 'idea'
                    CHECK (estado IN ('idea','en_curso','archivado')),
    creada          TEXT    NOT NULL,          -- Formato: YYYY-MM-DD HH:MM:SS
    actualizada     TEXT    NOT NULL           -- Formato: YYYY-MM-DD HH:MM:SS
);

-- Marca personal: piezas por red social vinculadas a un tema (DEC-015).
-- `estado = 'aprobado'` es la puerta humana: la IA sólo puede publicar piezas
-- aprobadas, nunca borradores. `publicada_en` se sella al pasar a 'publicado'
-- y vuelve a NULL si la pieza se reabre.
CREATE TABLE IF NOT EXISTS piezas_marca (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    tema_id         INTEGER NOT NULL REFERENCES temas_marca(id) ON DELETE CASCADE,
    red             TEXT    NOT NULL
                    CHECK (red IN ('x','linkedin','tiktok')),
    formato         TEXT    NOT NULL DEFAULT 'post'
                    CHECK (formato IN ('post','hilo','guion_video')),
    borrador        TEXT,
    imagen_tipo     TEXT    NOT NULL DEFAULT 'ninguna'
                    CHECK (imagen_tipo IN ('ninguna','captura','pinterest','generada')),
    imagen_ref      TEXT,
    estado          TEXT    NOT NULL DEFAULT 'borrador'
                    CHECK (estado IN ('borrador','aprobado','publicado','descartado')),
    url_publicada   TEXT,
    publicada_en    TEXT,                      -- Formato: YYYY-MM-DD HH:MM:SS; NULL si no está publicada
    notas           TEXT,
    creada          TEXT    NOT NULL,          -- Formato: YYYY-MM-DD HH:MM:SS
    actualizada     TEXT    NOT NULL           -- Formato: YYYY-MM-DD HH:MM:SS
);

-- Personas de interés (DEC-015 en docs/05_decisiones.md).
-- Existe porque un contacto del sector que puede dar consejo, orientación o
-- una referencia no es una postulación, no es una empresa y no siempre entra
-- en "acciones estratégicas". El caso que la motivó: un contacto real,
-- analista de prevención de fraude.
-- Es una entidad independiente: no referencia postulaciones, no cambia su
-- estado y no representa una decisión de contratación. El objetivo es pedir
-- consejo o referencias, no "conectar".
-- `estado` se almacena porque lo mueve sólo el usuario ('descartada' es el
-- único estado cerrado). Los catálogos cerrados (prioridad y estado) se
-- validan además en PHP antes de escribir.
CREATE TABLE IF NOT EXISTS personas_interes (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    nombre          TEXT    NOT NULL,
    cargo           TEXT,
    empresa         TEXT,
    area            TEXT,
    linkedin_url    TEXT,
    prioridad       TEXT    NOT NULL DEFAULT 'Normal'
                    CHECK (prioridad IN ('Alta','Media','Normal')),
    estado          TEXT    NOT NULL DEFAULT 'pendiente'
                    CHECK (estado IN ('pendiente','contactada','respondio','recomendo','descartada')),
    notas           TEXT,
    creada          TEXT    NOT NULL,          -- Formato: YYYY-MM-DD HH:MM:SS
    actualizada     TEXT    NOT NULL           -- Formato: YYYY-MM-DD HH:MM:SS
);

-- Brief diario (DEC-016 en docs/05_decisiones.md; S1, S5, S9 de
-- odd/tasks/brief-diario.md).
-- Existe porque el usuario pidió dos veces al día un resumen breve y
-- accionable de la búsqueda: postulaciones, respuestas, contactos de
-- LinkedIn, correo de reclutadores, vacantes nuevas y pendientes urgentes.
-- Cada fila es una generación registrada, no el resumen de un día cualquiera:
-- por eso (fecha, periodo) es único y cada generación guarda qué se consultó.
-- El brief es informativo: no cambia estados, prioridades ni fechas de otras
-- tablas, no postula y no contacta a nadie (S7). Las columnas *_json guardan
-- el payload estructurado y las fuentes consultadas como JSON validado en PHP.
-- `finalizada` sólo existe cuando el estado ya es final (completo, parcial o
-- error) y vuelve a NULL si el brief se reintenta (estado en_curso), para no
-- dejar un dato que mienta.
CREATE TABLE IF NOT EXISTS briefings (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    fecha           TEXT    NOT NULL,          -- Formato: YYYY-MM-DD
    periodo         TEXT    NOT NULL CHECK (periodo IN ('manana','noche')),
    estado          TEXT    NOT NULL DEFAULT 'pendiente'
                    CHECK (estado IN ('pendiente','en_curso','completo','parcial','error')),
    resumen         TEXT,
    datos_json      TEXT,                      -- JSON con los hechos estructurados del brief
    fuentes_json    TEXT,                      -- JSON con las fuentes consultadas y su estado
    error           TEXT,
    creada          TEXT    NOT NULL,          -- Formato: YYYY-MM-DD HH:MM:SS
    actualizada     TEXT    NOT NULL,          -- Formato: YYYY-MM-DD HH:MM:SS
    finalizada      TEXT,                      -- Formato: YYYY-MM-DD HH:MM:SS; NULL si no terminó
    UNIQUE (fecha, periodo)
);

-- Mensajes de LinkedIn con personas de interés (DEC-016; S5 de
-- odd/tasks/brief-diario.md).
-- La sincronización es asistida: la sesión real del agente lee los hilos y PHP
-- sólo guarda el hecho, no credenciales ni contraseñas de LinkedIn.
-- `clave` es un SHA-256 determinista de persona, fecha, dirección, resumen y
-- enlace del hilo: sincronizar dos veces el mismo mensaje no duplica filas.
-- Si se borra la persona, sus mensajes se van con ella (ON DELETE CASCADE).
CREATE TABLE IF NOT EXISTS personas_interes_mensajes (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    persona_id      INTEGER NOT NULL REFERENCES personas_interes(id) ON DELETE CASCADE,
    fecha           TEXT    NOT NULL,          -- Formato: YYYY-MM-DD HH:MM:SS; cuándo se envió o recibió
    direccion       TEXT    NOT NULL CHECK (direccion IN ('enviado','recibido')),
    resumen         TEXT    NOT NULL,
    url_hilo        TEXT,                      -- Enlace del hilo de mensajería de LinkedIn; NULL si no hay
    sincronizado_en TEXT    NOT NULL,          -- Formato: YYYY-MM-DD HH:MM:SS; cuándo se leyó el hilo
    creada          TEXT    NOT NULL,          -- Formato: YYYY-MM-DD HH:MM:SS
    clave           TEXT    NOT NULL UNIQUE
);

-- About de empresa por prioridad (T2 de odd/tasks/about-empresas.md;
-- S1, S4, S6 de la misma tarea; prioridad Ideal/Alta en DEC-007).
-- Existe porque el usuario pidió que la IA investigue la empresa de las
-- postulaciones con prioridad Alta e Ideal, con más profundidad en Ideal.
-- Cada fila es una generación versionada, no el about "actual" de la empresa:
-- por eso (empresa_clave, puesto, version) es único y el about vigente se lee
-- como la última versión completa o parcial. `empresa_clave` es el nombre
-- normalizado (minúsculas y espacios simples, sin quitar acentos) y
-- `empresa_texto` el nombre legible; `puesto` vacío significa about general de
-- la empresa (`alcance = 'empresa'`), con puesto es `empresa_puesto`.
-- `profundidad` se deriva de la prioridad: Alta => rapida, Ideal => profunda.
-- El about es informativo (S6): no cambia estado, prioridad, vencimiento ni
-- fecha_ultima_actualizacion de la postulación, no postula y no contacta.
-- Si se borra la postulación, el about se conserva sin postulación
-- (ON DELETE SET NULL). `finalizada` sólo existe cuando el estado ya es final
-- (completo, parcial o error) y vuelve a NULL al reintentar (estado en_curso).
-- Los catálogos se validan además en PHP antes de escribir.
CREATE TABLE IF NOT EXISTS empresas_about (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    postulacion_id  INTEGER REFERENCES postulaciones(id) ON DELETE SET NULL,
    empresa_clave   TEXT    NOT NULL,          -- Nombre normalizado: minúsculas y espacios simples
    empresa_texto   TEXT    NOT NULL,          -- Nombre legible de la empresa
    puesto          TEXT    NOT NULL DEFAULT '', -- '' = about general de la empresa
    alcance         TEXT    NOT NULL CHECK (alcance IN ('empresa','empresa_puesto')),
    profundidad     TEXT    NOT NULL CHECK (profundidad IN ('rapida','profunda')),
    prioridad       TEXT    NOT NULL CHECK (prioridad IN ('Alta','Ideal')),
    version         INTEGER NOT NULL,
    estado          TEXT    NOT NULL CHECK (estado IN ('en_curso','completo','parcial','error')),
    contenido_md    TEXT,                      -- Dossier en Markdown, escapado al renderizar
    datos_json      TEXT,                      -- JSON con los hechos estructurados del about
    fuentes_json    TEXT,                      -- JSON con las fuentes públicas consultadas
    modelo          TEXT,                      -- Modelo de IA que generó el about
    error           TEXT,
    creada          TEXT    NOT NULL,          -- Formato: YYYY-MM-DD HH:MM:SS
    actualizada     TEXT    NOT NULL,          -- Formato: YYYY-MM-DD HH:MM:SS
    finalizada      TEXT,                      -- Formato: YYYY-MM-DD HH:MM:SS; NULL si no terminó
    UNIQUE (empresa_clave, puesto, version)
);

-- Lectura del about vigente y del historial por empresa y puesto: la última
-- versión se resuelve recorriendo este índice, no la tabla completa.
CREATE INDEX IF NOT EXISTS idx_empresas_about_clave
    ON empresas_about (empresa_clave, puesto, version DESC);

-- Cola de postulaciones asistidas por IA (DEC-019).
-- La app crea la orden; la IA abre la vacante en el navegador del usuario,
-- completa el formulario y se detiene antes de enviar. El envío lo confirma
-- el humano desde public/asistente.php, y ahí queda enlazada la postulación.
CREATE TABLE IF NOT EXISTS postulaciones_asistidas (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    vacante_id      TEXT,
    url             TEXT    NOT NULL,
    empresa         TEXT    NOT NULL,
    puesto          TEXT    NOT NULL,
    plataforma      TEXT,
    estado          TEXT    NOT NULL DEFAULT 'pendiente'
                    CHECK (estado IN ('pendiente','en_curso','enviada','fallida','descartada')),
    respuestas_json TEXT,
    notas           TEXT,
    postulacion_id  INTEGER REFERENCES postulaciones(id) ON DELETE SET NULL,
    creada          TEXT    NOT NULL,
    actualizada     TEXT    NOT NULL,
    UNIQUE (url)
);

-- Ficha conceptual del puesto / chuleta de llamada (DEC-020).
-- Relación 1 a 1 opcional con postulaciones (ON DELETE CASCADE).
-- Permite consultar en segundos qué hace el puesto, conceptos clave del rubro
-- y buenas prácticas cuando llama un reclutador, sin alterar el estado ni
-- fecha_ultima_actualizacion de la postulación.
CREATE TABLE IF NOT EXISTS fichas_puesto (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    postulacion_id  INTEGER NOT NULL UNIQUE REFERENCES postulaciones(id) ON DELETE CASCADE,
    resumen_rol     TEXT,
    conceptos_clave TEXT,
    que_hacer       TEXT,
    preguntas_clave TEXT,
    generada_por    TEXT,                      -- 'manual', 'copiada', o modelo OpenCode Go
    creada          TEXT    NOT NULL,          -- Formato: YYYY-MM-DD HH:MM:SS
    actualizada     TEXT    NOT NULL           -- Formato: YYYY-MM-DD HH:MM:SS
);

-- Progreso del Roadmap de aprendizaje (DEC-021 en docs/05_decisiones.md).
-- Persiste el avance real del usuario sobre los hitos definidos en app/roadmap.php
-- para las 3 rutas (TI Datos/BI, Fraude Entry Level y Riesgo/Cumplimiento/MIS).
CREATE TABLE IF NOT EXISTS roadmap_progreso (
    hito_clave      TEXT    PRIMARY KEY,
    estado          TEXT    NOT NULL DEFAULT 'pendiente'
                    CHECK (estado IN ('pendiente','en_curso','dominado')),
    subpuntos_json  TEXT,                      -- JSON con claves de subpuntos completados
    notas           TEXT,
    actualizada     TEXT    NOT NULL           -- Formato: YYYY-MM-DD HH:MM:SS
);

-- Bóveda de cuentas y contraseñas cifradas (DEC-022 en docs/05_decisiones.md).
-- Existe porque el usuario guarda accesos a portales de trámites y empleo
-- (por ejemplo el Certificado Único Laboral, cuyo usuario es el DNI) y no
-- quería dejar las contraseñas en texto plano.
-- La contraseña no se guarda en claro: `secreto_cifrado`, `iv` y `tag` son el
-- resultado de AES-256-GCM con un nonce aleatorio de 12 bytes por registro y
-- la llave derivada de la frase maestra con PBKDF2-SHA256 (600 000
-- iteraciones). Todo se guarda en base64. Si el tag no valida, descifrar
-- devuelve NULL: GCM detecta la frase incorrecta y el dato alterado.
-- `UNIQUE (portal, usuario)` hace que guardar dos veces el mismo acceso lo
-- actualice en vez de duplicarlo.
CREATE TABLE IF NOT EXISTS cuentas (
    id              INTEGER PRIMARY KEY AUTOINCREMENT,
    portal          TEXT    NOT NULL,
    url             TEXT,                      -- http o https; NULL si no tiene
    usuario         TEXT    NOT NULL,
    notas           TEXT,
    secreto_cifrado BLOB,                      -- ciphertext AES-GCM en base64; NULL si no hay clave
    iv              BLOB,                      -- base64 del nonce de 12 bytes
    tag             BLOB,                      -- base64 del tag de autenticación GCM
    creada          TEXT    NOT NULL,          -- Formato: YYYY-MM-DD HH:MM:SS
    actualizada     TEXT    NOT NULL,          -- Formato: YYYY-MM-DD HH:MM:SS
    UNIQUE (portal, usuario)
);

-- Configuración única de la bóveda (DEC-022).
-- Una sola fila (`CHECK (id = 1)`): la sal aleatoria de PBKDF2, las
-- iteraciones usadas y un verificador que permite comprobar si la frase
-- maestra ingresada es la misma sin almacenarla. El verificador es el cifrado
-- de un texto conocido, guardado como "v1:cifrado:iv:tag". La frase maestra no
-- se guarda en ningún lado; perderla implica perder todas las claves.
CREATE TABLE IF NOT EXISTS boveda_config (
    id          INTEGER PRIMARY KEY CHECK (id = 1),
    sal         TEXT    NOT NULL,              -- base64 de 16 bytes aleatorios, creada una vez
    verificador TEXT    NOT NULL,              -- "v1:cifrado:iv:tag" del texto conocido; '' = pendiente
    iteraciones INTEGER NOT NULL,
    creada      TEXT    NOT NULL               -- Formato: YYYY-MM-DD HH:MM:SS
);
