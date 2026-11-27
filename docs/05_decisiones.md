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

## DEC-008: recordatorios con fecha

**Fecha:** 2026-11-27
**Contexto:** al buscar una convocatoria pública (MININTER 095-OGRH-2026, que
abre y cierra el 07/12/2026) quedó claro que el gestor sólo sabía de
postulaciones **ya realizadas**. Una convocatoria que todavía no abrió no
tenía dónde vivir, así que el aviso dependía de la memoria del usuario o de
una alarma del teléfono, fuera del sistema.

**Decisión:** crear la tabla `recordatorios` (título, entidad, puesto, enlace,
fecha, postulación opcional, notas y `hecho`) más la página "Recordatorios" y
un aviso en el dashboard con lo que vence dentro de los próximos
`RECORDATORIO_HORIZONTE_DIAS` (7) días. El estado (`vencido`, `hoy`,
`proximo`, `pendiente`) **no se almacena**: se calcula al leer comparando la
fecha con hoy, igual que "Vencido" en postulaciones (DEC-003).

**Alternativa descartada:** una entidad `convocatorias` con apertura, cierre y
estado propio. Se descartó porque duplica datos de `postulaciones` y obliga a
mantener una máquina de estados paralela; un recordatorio con fecha cubre el
caso real ("el 07/12 tengo que postular") con una sola tabla.

**Alternativa descartada:** derivar el aviso sólo de la regla de los 15 días.
Se descartó porque esa regla mira hacia atrás (postulaciones que envejecen) y
el problema real mira hacia adelante (convocatorias que todavía no abrieron).

**Consecuencia:** `recordatorios` es información adicional; no altera el estado
de ninguna postulación ni su `fecha_ultima_actualizacion`. Si se borra la
postulación vinculada, el recordatorio queda sin vínculo (`ON DELETE SET NULL`)
en vez de desaparecer. El aviso se ve al abrir el dashboard: no hay
notificaciones al teléfono, porque el sistema no tiene cron ni servidor de
mensajes.

**Interfaz (agregado el 2026-11-27):** mientras falte, el recordatorio aparece
como burbuja fija abajo a la derecha, presente en todas las páginas. El día de
la fecha —o si quedó vencido sin marcar— la burbuja se convierte en una **toma
de pantalla completa** que no deja seguir usando el gestor hasta marcar el
recordatorio como cumplido. "Lo hago más tarde" sólo la oculta en la página
actual (sessionStorage): al navegar vuelve a aparecer, así que el único camino
para que desaparezca de verdad es marcar el recordatorio. Se eligió la toma y
no un simple cartel porque el objetivo declarado por el usuario es no volver a
enterarse tarde de una convocatoria.

## DEC-009: situación de respuesta calculada en el dashboard

**Fecha:** 2026-11-26
**Contexto:** con el historial de negociación ya guardado (DEC-006), en el
dashboard no se distinguía a simple vista qué postulaciones habían contestado y
cuáles estaban en negociación: había que entrar a "Negociaciones" y cruzar
empresas a mano.

**Decisión:** calcular una situación por postulación al leer el dashboard
(`Sin respuesta`, `Respondió`, `Entrevista`, `En negociación`, `Cerrado`) desde
el último seguimiento, y mostrarla como etiqueta junto al estado. Cuando un
seguimiento no tiene `postulacion_id` se vincula por nombre de empresa.

**Alternativa descartada:** volver a agregar estados a `postulaciones`, ya
descartado en DEC-006 por obligar a cambiar el CHECK, el vencimiento y todas las
vistas.

**Consecuencia:** la situación es sólo lectura y se recalcula sola; el estado y
el vencimiento de la postulación no cambian. El tooltip incluye el motivo del
último movimiento, porque saber por qué se cerró importa tanto como saber que se
cerró. Cálculo cubierto por `tests/prueba_situacion.php`.

## DEC-010: tema claro y oscuro conmutable

**Fecha:** 2026-11-27
**Contexto:** la interfaz estaba pensada solo para fondo claro; trabajar de noche
o con el monitor bajo implicaba pantallas blancas incómodas.

**Decisión:** usar el tema oscuro nativo de Bootstrap 5.3 (`data-bs-theme="dark"`
en `<html>`), redefinir en `app.css` solo las variables propias de la app y unos
pocos colores escritos a mano, y ofrecer un botón en la barra de navegación que
alterna claro/oscuro. La preferencia se guarda en `localStorage`; si no hay
preferencia guardada se respeta `prefers-color-scheme` del sistema. El modo se
aplica con un script en el `<head>` para que no haya destello blanco al cargar.

**Alternativa descartada:** una segunda hoja de estilos `app-oscuro.css`.
Duplicar reglas garantiza que un cambio se olvide en una de las dos; con
variables y el mecanismo de Bootstrap el mantenimiento es uno solo.

**Consecuencia:** ningún componente nuevo necesita CSS propio para el modo
oscuro si usa las variables (`--fondo`, `--superficie`, `--texto`,
`--texto-suave`, `--borde`). El contraste de los pares principales está fijado
por `tests/prueba_tema.php`. Además, `?tema=claro|oscuro` en cualquier URL
previsualiza un tema sin tocar la preferencia guardada (sirve para capturas y
para compartir un enlace).


## DEC-011: hora opcional en los recordatorios

**Fecha:** 2026-11-27
**Contexto:** el usuario tuvo dos entrevistas el mismo día y una a las 3:00 pm. La tabla `recordatorios` solo guardaba `fecha`, así que la hora terminó escrita dentro del título ("HOY 3:00 pm"), que es un parche: el dato no se podía ordenar ni comparar.

**Decisión:** agregar la columna `hora TEXT` (formato `HH:MM`, 24 h, NULL = todo el día) y hacerla opcional en el formulario. El orden del listado pasa a ser `fecha`, luego los que tienen hora (ascendente) y al final los de todo el día; `id` desempata.

**Alternativa descartada:** guardar fecha y hora en una sola columna de marca de tiempo. Se descartó porque la mayoría de los recordatorios son de día completo y una columna `NOT NULL` obligaría a inventar una hora para todos.

**Consecuencia:** `database/migrar_hora_recordatorio.php` agrega la columna en bases anteriores; los recordatorios existentes quedan sin hora, que es su valor real.

## DEC-012: orden por importancia y filas cerradas en rojo

**Fecha:** 2026-11-27
**Contexto:** la tabla del dashboard salía en el orden de `fecha_ultima_actualizacion`
mezclando procesos activos con negociaciones cerradas. Una postulación marcada
`Alta` pero ya cerrada (IBR) aparecía en el medio y encima en el panel
"Prioritarias", mientras las cerradas no se distinguían de las activas.

**Decisión:** ordenar en `ordenar_por_importancia()` al leer: abiertas primero
por prioridad manual, después por movimiento en la conversación y por
actualización reciente; cerradas al final. Las cerradas llevan la clase
`fila-cerrada` / `postulacion-card--cerrada` con el tinte `--peligro-claro`, no
suman al panel "Prioritarias" y pierden el resaltado de prioridad.

**Alternativa descartada:** guardar un campo `orden` o `archivada` en la base.
Se descartó porque el orden depende de datos que ya existen (prioridad,
historial, fechas) y guardarlo obliga a recalcularlo en cada edición.

**Consecuencia:** el orden cambia solo cuando cambia el historial o la prioridad.
Cubierto por `tests/prueba_orden.php` (11 comprobaciones).


## DEC-013: acciones estratégicas como entidad propia

**Fecha:** 2026-11-27
**Contexto:** el usuario pidió una sección de "Acciones estratégicas" para las
movidas que suman al perfil y no son postulaciones: una certificación, un curso,
un trámite de licenciatura, una red de contactos, un documento. El caso que la
motivó fue concreto: obtener el certificado PLAFT del SBS, que no es una
postulación y no tenía dónde vivir, así que dependía de la memoria del usuario.
Registrarlo como recordatorio tampoco servía: un recordatorio tiene fecha y se
cumple, mientras que una acción se sigue hasta cerrarla y puede no tener fecha.

**Decisión:** crear la entidad `acciones_estrategicas`, independiente de
`postulaciones` (no la referencia ni cambia su estado), con título, categoría,
frente de búsqueda (`banca_finanzas`, `datos_desarrollo`, `sector_publico`, `mineria`,
`transversal`), estado (`pendiente`, `en_curso`, `hecha`, `descartada`),
prioridad manual, fecha objetivo opcional, detalle, enlace y notas. Acá el
estado sí se almacena, porque lo mueve sólo el usuario; al pasar a `hecha` se
sella `completada` y al reabrir se vuelve a NULL. El listado ordena primero lo
abierto y urgente, y deja lo cerrado al final, igual que el dashboard (DEC-012).
La sección tiene página propia en el menú ("Acciones"),
`database/migrar_acciones_estrategicas.php` para las bases anteriores y
`tests/prueba_acciones_estrategicas.php`.

Esta entidad nueva está justificada explícitamente por pedido del usuario:
`AGENTS.md` prohíbe crear entidades sin justificación explícita, y esta decisión
es esa justificación. Existe porque una certificación no es una postulación y no
tenía dónde vivir.

**Alternativa descartada:** forzarla dentro de `recordatorios` con una categoría
nueva. Se descartó porque un recordatorio se define por su fecha y se marca
cumplido, mientras que una acción puede no tener fecha, avanza por estados
(`pendiente` → `en_curso` → `hecha`) y pertenece a un frente de búsqueda. Meterla
ahí obligaba a agregar columnas y CHECK a una tabla existente, que es justamente
lo que S6 prohíbe.

**Consecuencia:** ninguna tabla existente se modifica: `postulaciones`,
`seguimientos` y `recordatorios` quedan igual. La migración es idempotente y se
apoya en `CREATE TABLE IF NOT EXISTS`; `database/init.php` la crea sola porque
lee `database/schema.sql` completo. La tabla queda lista para un panel futuro del
dashboard a través de `resumen_acciones()`.

## DEC-014: marcas de práctica y de TI en la postulación

**Fecha:** 2026-11-27
**Contexto:** el usuario pidió una etiqueta «estilo Fallout» que le indique de un
vistazo si una postulación es una práctica o está relacionada con TI. El problema
real apareció con 46 postulaciones cargadas: la prioridad dice qué importa, pero
no qué es. Buscar «práctica» o «TI» en el texto del puesto no sirve porque el
mismo aviso se llama «Practicante profesional de Automatización»,
«Programa de Prácticas 2027 — Data, BI» o «Asistente de Programación», y
`plataforma` describe el portal, no el tipo de puesto.

**Decisión:** agregar dos marcas independientes a `postulaciones`:
`es_practica` y `es_ti`, ambas `INTEGER NOT NULL DEFAULT 0` con
`CHECK (columna IN (0, 1))`. No son categorías excluyentes: una práctica de
desarrollo lleva las dos en 1, y por eso son dos columnas y no un solo catálogo
de tres valores que obligaría a inventar un estado «práctica TI» cada vez que
aparezca una combinación nueva.

Se dibujan con `marcas_ti_badge_html()` como etiquetas de terminal
(monoespaciada, mayúsculas, corchetes, halo): verde para `[TI]` y ámbar para
`[PRÁCTICA]`. Sin marcas no se dibuja nada, por la misma razón que en la
prioridad `Normal` (DEC-007): una etiqueta que aparece siempre no distingue nada.
El dashboard gana un filtro `marca` con «Solo TI» y «Solo prácticas», y
`registrar.php` y `editar.php` ganan dos casillas.

`database/migrar_marcas_ti.php` cubre las bases anteriores y es idempotente:
pregunta por las columnas con `PRAGMA table_info` antes de crearlas.
`tests/prueba_marcas_ti.php` cubre normalización, etiqueta, filtro, el CHECK y la
migración sobre copias temporales.

**Alternativa descartada:** deducir la marca desde el texto del puesto con
coincidencias de palabras («practicante», «TI», «desarrollo»). Se descartó
porque adivina: «Auxiliar Logístico» puede ser de una entidad de TI sin ser un
puesto de TI, y un falso positivo invisible es peor que una casilla que el
usuario marca en dos segundos al registrar.

**Consecuencia:** la columna `prioridad` y el cálculo de `Vencido` no se tocan.
Las 46 postulaciones existentes se pueden marcar a mano sin apuro: la migración
las deja en 0 a propósito, porque nadie las marcó todavía.
