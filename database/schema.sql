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
