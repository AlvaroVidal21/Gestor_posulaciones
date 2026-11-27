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
    prioridad                TEXT    NOT NULL DEFAULT 'Normal' CHECK (prioridad IN ('Alta', 'Media', 'Normal')),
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
    hecho           INTEGER NOT NULL DEFAULT 0 CHECK (hecho IN (0, 1))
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
