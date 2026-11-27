# Decisiones

## DEC-001
Se utilizará SQLite como base de datos debido a su simplicidad y porque el sistema tendrá un único usuario.

## DEC-002
La empresa será un atributo de la postulación y no una entidad independiente.

## DEC-003
El estado "Vencido" será calculado por el sistema y no almacenado en la base de datos.

## DEC-004
El dashboard mostrará métricas generales para facilitar el seguimiento del proceso de búsqueda laboral.
- Total de postulaciones
- Postulaciones activas
- Postulaciones rechazadas
- Postulaciones vencidas
- Postulaciones por plataforma

## DEC-005
Las fechas de las postulaciones se guardan con hora, en formato "YYYY-MM-DD HH:MM", porque dos postulaciones del mismo día necesitan un orden real y la trazabilidad del proceso mejora al saber a qué hora se postuló.
- El formulario permite ajustar la hora y propone la hora actual.
- Los registros anteriores a esta decisión conservan su fecha y toman "00:00" como hora, porque la hora original nunca se registró (`database/migrar_hora.php`).

## DEC-006: historial de negociación en tabla aparte

**Fecha:** 2026-11-26
**Contexto:** el gestor solo sabía si una postulación estaba vigente o rechazada.
Al negociar con reclutadores por WhatsApp hizo falta saber en qué quedó cada
conversación: condiciones ofrecidas, motivo de cierre y fecha del último contacto.

**Decisión:** crear la tabla `seguimientos` con tipo, resultado, medio, contacto y
detalle, y una vista "Negociaciones" que muestra la línea de tiempo por empresa.
`postulacion_id` es opcional para admitir contactos entrantes que aún no son
postulación.

**Alternativa descartada:** agregar estados nuevos a `postulaciones`
("En negociación", "Descartada"). Se descartó porque obliga a cambiar el CHECK,
el cálculo de vencimiento de 15 días y todas las vistas, y porque un estado de
negociación no reemplaza la vigencia del proceso.

**Consecuencia:** el estado de la postulación sigue intacto; el historial es
información adicional y no renueva por sí solo `fecha_ultima_actualizacion`.

## DEC-007: prioridad manual de la postulación

**Fecha:** 2026-11-26
**Contexto:** con más de 30 postulaciones activas, el dashboard no distinguía
los procesos que realmente importan (BCP, BBVA, IBR) del resto. La fecha de
última actualización no sirve para eso: mide actividad, no interés.

**Decisión:** agregar la columna `prioridad` a `postulaciones`, con tres valores
(`Alta`, `Media`, `Normal`) y `Normal` por defecto, más una etiqueta visual en la
tabla, un filtro y una tarjeta de métrica "Prioritarias". La prioridad se elige
en los formularios de alta y edición; no se calcula sola.

**Alternativa descartada:** usar una postulación "favorita" booleana. Se
descartó porque no permite graduar: entre "me interesa" y "no me interesa" hay
procesos que conviene vigilar sin marcarlos como la primera opción.

**Alternativa descartada:** ordenar el listado por prioridad en lugar de por
fecha. Se descartó porque el orden por fecha sigue siendo el que responde a la
regla de vencimiento; la prioridad se muestra como etiqueta y como filtro, sin
reordenar la tabla.

**Consecuencia:** `prioridad` es independiente de `estado`. Una postulación
`Rechazada` conserva la prioridad que tenía, y la métrica "Prioritarias" cuenta
solo las de prioridad `Alta` sin importar el estado.
