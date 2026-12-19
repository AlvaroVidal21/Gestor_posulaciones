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

## DEC-015: marca personal con temas, piezas por red y guía de voz

**Fecha:** 2026-11-28
**Contexto:** el usuario pidió una sección de «Marca personal» para compartir
como bitácora de vida dos procesos reales —la transición del sector público al
privado y la búsqueda de prácticas preprofesionales en TI— más temas
transversales. El objetivo es plantear temas e ideas propias en la app y delegar
a la IA (vía MCP Browser) la adaptación y publicación en X y LinkedIn hoy, y en
TikTok más adelante, sin perder su voz personal ni caer en textos genéricos o
marketistas, y gestionando imágenes (capturas propias, curaduría en Pinterest o
generadas con su estética).

**Decisión:** crear dos tablas pequeñas e independientes de `postulaciones`:
- `temas_marca`: registra la idea cruda del usuario (`titulo`, `storytelling`,
  `idea`, `angulo`, `estado` en `idea`/`en_curso`/`archivado`, `creada`,
  `actualizada`).
- `piezas_marca`: registra cada adaptación por red social (`tema_id` FK con
  `ON DELETE CASCADE`, `red` en `x`/`linkedin`/`tiktok`, `formato` en
  `post`/`hilo`/`guion_video`, `borrador`, `imagen_tipo` en
  `ninguna`/`captura`/`pinterest`/`generada`, `imagen_ref`, `estado` en
  `borrador`/`aprobado`/`publicado`/`descartado`, `url_publicada`,
  `publicada_en`, `notas`, `creada`, `actualizada`).

El estado `aprobado` actúa como puerta de control humana: la IA solo puede
publicar piezas aprobadas por el usuario y nunca borradores. Al pasar a
`publicado` se sella `publicada_en`; al reabrir vuelve a NULL. Además, se crea
`docs/marca_voz.md` como documento vivo con el tono de bitácora, la lista negra
anti-IA, ejemplos propios, estética visual (Pinterest) y aprendizajes continuos
derivados de las correcciones del usuario.

Esta entidad nueva está justificada explícitamente por pedido del usuario
(`AGENTS.md`): una bitácora editorial con borradores por red social no es una
postulación, ni un recordatorio, ni una acción estratégica puntual.

**Alternativa descartada:** una sola tabla con columnas por red (`texto_x`,
`texto_linkedin`, `url_x`, `url_linkedin`). Se descartó porque al sumar TikTok
obligaría a alterar el esquema y duplicar columnas de estado, fecha e imagen por
cada red nueva.

**Alternativa descartada:** guardar credenciales o publicar desde PHP usando APIs
de redes sociales. Se descartó porque viola la simplicidad del stack (PHP puro,
sin autenticación ni dependencias) y el usuario quiere delegar la publicación a
la IA con MCP Browser usando su sesión activa.

**Consecuencia:** ninguna tabla existente se modifica (`postulaciones`,
`seguimientos`, `recordatorios`, `acciones_estrategicas` quedan intactas). El
esquema ya soporta `tiktok` y `guion_video` desde el inicio sin futuras
migraciones. `database/migrar_marca_personal.php` es idempotente y
`tests/prueba_marca_personal.php` cubre todas las reglas sobre bases temporales.

## DEC-015: personas de interés como contactos de apoyo

**Fecha:** 2026-11-27
**Contexto:** el usuario pidió guardar en la app a un contacto real con su
LinkedIn y su información, y ampliar la sección a gente del área que no tenga
poder de decisión pero pueda ayudar. También corrigió el objetivo del contacto:
no quiere una invitación genérica para “conectar”, sino pedir referencias o
algún consejo, con un tono más informal.

**Decisión:** crear la entidad independiente `personas_interes`, con nombre,
cargo, empresa, área, URL de LinkedIn, prioridad, estado de contacto y notas.
No es una postulación, no es una empresa y no representa una decisión de
contratación. Sus estados son `pendiente`, `contactada`, `respondio`, `recomendo`
y `descartada`; sólo la última cierra el contacto. La URL de LinkedIn se valida
en PHP: sólo HTTP/HTTPS de `linkedin.com` o subdominios, y se rechazan
esquemas ejecutables como `javascript:`.

La sección tiene página propia en el menú ("Personas"), con alta, edición,
cambio de estado, eliminación y filtros por estado, prioridad y área.
`database/migrar_personas_interes.php` crea la tabla en bases anteriores y es
idempotente. `tests/prueba_personas_interes.php` cubre validación, CRUD,
catálogos, CHECK, orden, filtros y migración sobre bases temporales.

El primer registro es un contacto real, con los datos verificados en su
perfil público: Analista de Prevención de Fraude | SPLAFT, área Fraude y riesgo,
LinkedIn `(URL en la base)`, prioridad Alta y
estado Pendiente. La empresa queda vacía porque el perfil consultado no la
muestra; no se inventa.

**Alternativa descartada:** guardar a Daniel como seguimiento sin
`postulacion_id`. Se descartó porque `seguimientos` sirve para conversaciones de
reclutación y negociación, no para una red de contactos que puede aconsejar o
referir sin que exista una vacante.

**Alternativa descartada:** usar una acción estratégica de categoría `red`. Se
descartó porque una persona tiene LinkedIn, cargo, área y estado de conversación;
meterla en una acción obliga a guardar esos datos en texto libre y pierde el
seguimiento del contacto.

**Consecuencia:** ninguna tabla existente se modifica. Personas de Interés no
cambia estados, prioridades ni vencimientos de postulaciones. La entidad nueva
está justificada explícitamente por el pedido del usuario, conforme a `AGENTS.md`.

## DEC-016: brief diario de búsqueda laboral

**Fecha:** 2026-11-28
**Contexto:** el usuario pidió un resumen dos veces al día —mañana y noche—
que le diga cómo van las postulaciones, qué mensajes mandó por LinkedIn, qué
correos de reclutadores llegaron y qué vacantes nuevas son interesantes. Lo
describió como un brief presidencial: qué pasó, qué importa y qué hacer hoy.

**Decisión:** crear la entidad `briefings` con fecha, periodo, estado, resumen,
hechos JSON, fuentes JSON, error y marcas de tiempo. Existe un brief por
`(fecha, periodo)`; regenerar actualiza esa fila. La mañana se genera a las
08:00 y hace investigación profunda de vacantes; la noche se genera a las
20:00 y consolida lo ocurrido. Los timers son unidades de usuario de systemd
con `Persistent=true`.

El colector lee la base local en modo solo lectura, `job-search/jobs.json`,
Gmail por IMAP y los mensajes de LinkedIn sincronizados de forma asistida. PHP
no usa credenciales de LinkedIn ni intenta saltarse el inicio de sesión: el
agente entrega los mensajes al puente `scripts/sincronizar_linkedin.php`, que
los guarda de forma idempotente en `personas_interes_mensajes`.

El resumen lo redacta Codex con hechos estructurados y fuentes. Si Codex o una
fuente externa falla, se genera un resumen local determinista y el brief queda
`parcial`; si falla la lectura local completa, queda `error`. El brief es
informativo: no cambia estados, no postula, no envía mensajes y no contacta a
nadie.

**Alternativa descartada:** leer LinkedIn directamente desde PHP con
credenciales o scraping. Se descartó porque no existe una API oficial para
mensajes personales, introduce credenciales sensibles en la app y obliga a
mantener un bypass de inicio de sesión. La sincronización asistida usa la
sesión real del agente y deja trazabilidad sin guardar credenciales.

**Alternativa descartada:** mostrar sólo el dashboard existente. Se descartó
porque el dashboard mezcla todo y no distingue qué ocurrió desde la última
revisión, qué fuentes fallaron ni qué vacantes son nuevas.

**Consecuencia:** el brief no altera ninguna tabla de trabajo. Las únicas
escrituras son `briefings`, `personas_interes_mensajes` y la fila de
`busquedas` que ya usa el motor de vacantes. La página «Brief» permite generar
uno manualmente y auditar hechos y fuentes. `database/migrar_briefing.php` es
idempotente y `tests/prueba_briefing*.php` / `tests/prueba_briefing_colector.py`
cubren modelo, colector, fallback, página y timers.

## DEC-017: prioridad Ideal para procesos que se quieren perseguir

**Fecha:** 2026-11-28
**Contexto:** el usuario distingue entre postulaciones importantes y procesos que
quiere perseguir de forma activa: pedir información, hacer seguimiento y no
dejar que el reclutador se olvide. La prioridad `Alta` no expresaba esa
intensión.

**Decisión:** agregar `Ideal` como prioridad máxima de `postulaciones`, por
encima de `Alta`. El orden por importancia pasa a ser `Ideal`, `Alta`, `Media`,
`Normal`. La etiqueta usa violeta intenso y la fila/tarjeta un fondo lavanda.
El panel "Prioritarias" y su métrica incluyen `Ideal` + `Alta`; el filtro
"Prioritarias" los agrupa, y el filtro `Ideal` muestra solo ese nivel.

**Alternativa descartada:** usar una estrella o favorito booleano. Se descartó
porque duplicaba la prioridad y no permitía ordenar ni filtrar de forma simple.

**Consecuencia:** `database/migrar_prioridad_ideal.php` reconstruye la tabla
dentro de una transacción porque SQLite no altera un CHECK existente. Conserva
columnas, datos y referencias, crea respaldo y es idempotente. La prioridad
sigue sin alterar estado, vencimiento ni `fecha_ultima_actualizacion`.

## DEC-018: about de empresa por prioridad

**Fecha:** 2026-11-28
**Contexto:** el usuario quiere llegar a una entrevista con información real
sobre la empresa. Las postulaciones `Ideal` merecen una investigación más
profunda que las `Alta`, pero el gestor no tenía dónde guardar ese trabajo.

**Decisión:** crear `empresas_about`, una tabla versionada por empresa y puesto.
`Alta` genera un about breve; `Ideal`, un dossier profundo. La generación es
manual, en segundo plano, y usa OpenCode Go con búsqueda web. Cada versión
guarda contenido Markdown, datos estructurados, fuentes con URL/fecha, modelo,
estado y error. La página `about.php` muestra la versión vigente y el historial.

**Alternativa descartada:** reutilizar `briefings`. Se descartó porque un brief
se sobrescribe por `(fecha, periodo)` y no sirve como caché direccionable ni
historial por empresa.

**Alternativa descartada:** guardar el about en `jobs.json`. Se descartó porque
ese archivo representa vacantes y se fusiona concurrentemente; mezclaría dos
ciclos de vida y complicaría la trazabilidad.

**Ajuste (2026-11-28):** la primera generación real (UNACEM) devolvió 26 KB y
24 fuentes, un informe que el usuario no iba a leer antes de una entrevista. Se
corrigió el criterio: el about es material de entrevista, de 250 a 500 palabras
(650 en `Ideal`), viñetas cortas y no más de seis fuentes. `Ideal` dejó de ser
"dossier profundo" y pasó a ser "resumen ampliado": agrega situación reciente y
tres preguntas para hacer.

**Consecuencia:** la IA debe citar fuentes y no inventar. Si falla, se guarda un
about parcial con datos locales o un error, sin borrar la versión anterior. El
about es informativo y no modifica la postulación. `database/migrar_about.php`
es idempotente y crea respaldo.

## DEC-019: postulaciones asistidas por IA con confirmación humana del envío

**Fecha:** 2026-12-02
**Contexto:** el usuario aplica a vacantes con ayuda de una IA que maneja su
navegador real, con la sesión que ya tiene iniciada. Faltaba el puente entre el
gestor y esa IA: un lugar donde dejar la orden de trabajo y donde el resultado
quede registrado. Sin eso, el trabajo de la IA no se podía auditar y la
postulación terminaba cargada a mano.

**Decisión:** la aplicación crea una *orden de postulación asistida* por vacante
(tabla `postulaciones_asistidas`, una fila por URL) y la IA la ejecuta fuera de
la aplicación, con el navegador del usuario:
1. La IA toma las órdenes `pendiente`, abre la URL en el navegador del usuario,
   completa el formulario con sus datos y **se detiene antes de enviar**.
   Mientras trabaja deja la orden en `en_curso`.
2. El usuario confirma el envío. Recién ahí, con «Marcar enviada», el gestor
   crea la postulación y enlaza la orden con `postulacion_id`.
3. La IA deja la orden en `enviada` si el envío se confirmó, o en `fallida` con
   la nota del resultado. `descartada` cierra una orden que ya no interesa y
   `pendiente` la reabre.

**La aplicación nunca guarda credenciales.** No pide usuario ni contraseña y no
las almacena: la IA usa la sesión que el navegador del usuario ya tiene abierta.
Eso también acota el riesgo a lo que ese navegador ya puede hacer.

**Por qué no se automatiza el envío:** el último clic es un acto de voluntad
del usuario sobre una plataforma ajena. Automatizarlo obligaría a guardar
credenciales o a manejar la sesión por fuera del navegador, algo que el proyecto
evita; además los portales cambian sus formularios sin aviso, así que un envío
automático podría registrar una postulación con datos incompletos o en el puesto
equivocado, y muchas plataformas lo consideran un uso no permitido. La orden es
una preparación verificable: la IA completa y el humano decide.

**Alternativa descartada:** guardar usuario y contraseña de cada portal para que
la IA postule sola. Se descartó porque convierte un gestor personal en un
depósito de credenciales y porque ningún envío automático es reversible.

**Alternativa descartada:** reutilizar `postulaciones` como cola de trabajo. Se
descartó porque una orden no es una postulación: mientras está `pendiente` o
`en_curso` no hubo postulación, y crearla antes ensuciaría la métrica de
vencimiento de 15 días (DEC-003) y el dashboard.

**Consecuencia:** la orden es idempotente por URL (`UNIQUE (url)`), así dos
clics en «Preparar con IA» no crean dos trabajos. Crear una orden no crea ni
modifica ninguna postulación. `marcar_enviada_asistida()` corre en una
transacción y, si la orden ya estaba enviada, devuelve la postulación existente
sin duplicarla. La postulación creada usa los mismos campos que
`public/registrar.php` (estado `Postulado`, fecha y hora actual, nota
«Postulación asistida por IA»). `database/migrar_asistente.php` es idempotente.

## DEC-020: ficha conceptual del puesto (chuleta de llamada)

**Fecha:** 2026-12-01
**Contexto:** el usuario pidió tener ideas conceptuales del puesto al que
postula para que, cuando lo llamen por teléfono, pueda buscar la postulación en
segundos y repasar los conceptos clave del rubro (por ejemplo, en cobranzas:
cobranza preventiva, temprana, tardía, castigada, promesa de pago), qué se hace
en el día a día y cómo responder sin quedar perdido.

**Decisión:** crear la tabla `fichas_puesto` (1 a 1 opcional con
`postulaciones`, `UNIQUE (postulacion_id)`, `ON DELETE CASCADE`) con:
`resumen_rol`, `conceptos_clave`, `que_hacer`, `preguntas_clave`, `generada_por`,
`creada` y `actualizada`. Se accede desde un botón «Ficha» en cada postulación
del dashboard hacia `public/ficha.php?id=<postulacion_id>`, optimizado para
lectura rápida durante una llamada.

La ficha puede escribirse a mano, copiarse en 1 clic desde otra postulación con
un puesto parecido, o generarse como borrador editable con **OpenCode Go**
(`opencode-go/deepseek-v4.1-flash`, único proveedor/modelo permitido) mediante
`scripts/generar_ficha_puesto.py`.

Esta entidad nueva está justificada explícitamente por pedido del usuario
(`AGENTS.md`): es material de estudio rápido por puesto, separado de las notas
operativas de la postulación.

**Alternativa descartada:** agregar columnas de estudio directamente a
`postulaciones`. Se descartó porque editar la ficha conceptual dispararía la
Regla 3 (renovar `fecha_ultima_actualizacion` y reiniciar el contador de 15
días), cuando estudiar el puesto no representa actividad real con la empresa.

**Consecuencia:** `postulaciones` no se modifica y ninguna regla de vencimiento
o prioridad cambia. `database/migrar_fichas_puesto.php` es idempotente y
`tests/prueba_fichas_puesto.php` cubre CRUD, copia, validación, cascada y
migración sobre bases temporales.

## DEC-021: roadmap de aprendizaje y contenido (3 rutas + progreso en SQLite)

**Fecha:** 2026-12-01
**Contexto:** el usuario pidió una página web dedicada, accesible desde un
botón de la aplicación principal, que centralice su roadmap conceptual y
técnico para dominar las bases de 3 rutas alineadas al mercado peruano:
1) Prácticas preprofesionales en TI (Datos, BI y Automatización),
2) Fraude Entry Level (Banca y Fintech), y
3) Perfil ad hoc de Riesgo Operacional, Cumplimiento y MIS con Datos,
junto con una guía práctica de generación de contenido por red social
(LinkedIn, X, Instagram, TikTok y YouTube Shorts).

**Decisión:** mantener el catálogo curado de hitos y la guía de contenido en
`app/roadmap.php` (versionado en código, sin seeders frágiles) y persistir
únicamente el avance real del usuario en la tabla `roadmap_progreso`
(`hito_clave` PK, `estado` en `pendiente`/`en_curso`/`dominado`, `notas`,
`actualizada`). La página `public/roadmap.php` se enlaza desde el menú
principal («Roadmap») y permite:
- recorrer cada ruta dividida en carril **Conceptual** y carril **Técnico**,
- marcar avance real con cálculo de porcentaje general y por ruta,
- revisar la estrategia de contenido por red social, y
- enviar cualquier hito o idea en 1 clic a `temas_marca` (Marca personal).

Esta entidad nueva está justificada explícitamente por pedido del usuario
(`AGENTS.md`).

**Alternativa descartada:** guardar el texto de todos los hitos en SQLite con
un script de carga inicial. Se descartó porque dificulta ajustar o enriquecer
el plan de estudio sin migraciones de datos; separar catálogo en PHP y estado
en SQLite mantiene el sistema simple y predecible.

**Consecuencia:** ninguna tabla existente se modifica. `postulaciones` y sus
reglas de negocio quedan intactas. `database/migrar_roadmap.php` es idempotente
y `tests/prueba_roadmap.php` valida catálogo, progreso, porcentajes, puente a
Marca personal y migración sobre bases temporales.

## DEC-022: bóveda de cuentas y contraseñas cifradas

**Fecha:** 2026-12-02
**Contexto:** el usuario guarda accesos a portales que usa en su búsqueda y en
sus trámites (el caso real: el Certificado Único Laboral, cuyo usuario es su
DNI). Hasta ahora esos datos vivían en su memoria o en notas en texto plano, y
el gestor no tenía dónde anotarlos. DEC-019 descartó guardar credenciales *para
que la IA postule sola*; esto es otra cosa: el usuario guarda sus propios
accesos para consultarlos él mismo, sin que ningún agente los use.

**Decisión:** agregar la bóveda con dos tablas y cifrado autenticado real:
1. `cuentas`: portal, URL, usuario, notas, `secreto_cifrado`, `iv`, `tag`,
   `creada` y `actualizada`, con `UNIQUE (portal, usuario)` para que guardar dos
   veces el mismo acceso lo actualice en vez de duplicarlo.
2. `boveda_config`: una sola fila (`CHECK (id = 1)`) con la sal aleatoria de
   PBKDF2, las iteraciones y un *verificador*.

Cada contraseña se cifra con **AES-256-GCM**. La llave de 32 bytes se deriva de
la **frase maestra** con **PBKDF2-SHA256 y 600 000 iteraciones** sobre una sal
aleatoria de 16 bytes guardada una sola vez. Cada registro usa su propio nonce
(IV) aleatorio de 12 bytes y el **tag de autenticación** de 16 bytes se guarda
aparte: si el tag no valida, descifrar devuelve `null`, así que GCM detecta
tanto la frase incorrecta como el dato alterado. El ciphertext, el IV y el tag
se guardan en base64, pero el base64 es sólo transporte: no es la seguridad.

**Por qué OpenSSL y no sodium:** esta máquina no tiene la extensión `sodium`, y
AES-256-GCM está disponible en OpenSSL 4. `openssl_encrypt`/`openssl_decrypt`
con `OPENSSL_RAW_DATA` cubren el mismo objetivo (cifrado autenticado) sin
agregar dependencias.

**La frase maestra no se almacena en ningún lado.** Se recibe en el request, se
usa para derivar la llave y se descarta: no va a la base, ni a la sesión, ni a
la URL, ni a un log, ni a un archivo temporal. Para poder avisar "esta frase no
es la misma" sin guardar la frase, `boveda_config.verificador` guarda el cifrado
de un texto conocido (`v1:cifrado:iv:tag`) y la comparación se hace con
`hash_equals`. La lista de cuentas tampoco trae el material cifrado: sólo dice
si hay clave (`tiene_clave`), y la contraseña se muestra bajo demanda: la primera vez
pidiendo la frase maestra, y desde ahí con la llave derivada guardada en la sesión
(30 minutos, se borra con «Cerrar» o al vencer). La frase maestra nunca se guarda.
frase maestra, se muestra una sola vez en esa respuesta y no se repite.

**Consecuencia:** si el usuario olvida la frase maestra, **las claves guardadas
no se pueden recuperar**. No hay puerta trasera, ni pista, ni clave de
recuperación: la frase *es* la llave. Es el costo de no guardarla en ningún
lado, y la página lo dice antes del formulario. Cambiar la frase maestra
tampoco está soportado: habría que descifrar y volver a cifrar todas las
claves, y eso queda para una tarea aparte si el usuario lo pide. `POST` de la
página valida un token propio y todas las consultas usan `PDO::prepare`.

**Alternativa descartada:** guardar las contraseñas en texto plano. Se descartó
porque el archivo `.sqlite` se copia, se respalda y se lee con cualquier editor;
un acceso en claro no es un dato más, es una credencial usable por cualquiera
que tenga el archivo.

**Alternativa descartada:** cifrar con una clave fija en el código o en
`config.php`. Se descartó porque sería ofuscación, no cifrado: quien tenga el
código y la base tiene la llave, y el proyecto se comparte como portafolio.

**Alternativa descartada:** guardar en la sesión **la frase maestra** (en lugar de la llave derivada) para no
pedirla de nuevo. Se descartó porque la sesión sobrevive en el servidor y la
frase maestra no se almacena en ningún lado; el costo de volver a escribirla es
bajo.

**Consecuencia sobre otras reglas:** `cuentas` es una entidad independiente: no
referencia postulaciones, no cambia su estado, su prioridad ni su vencimiento,
y no la usa la IA de DEC-019. `database/migrar_cuentas.php` es idempotente y
`tests/prueba_boveda.php` cubre migración, sal única, derivación, cifrado,
frase incorrecta, tag y ciphertext alterados, listado sin material cifrado,
upsert, validaciones y borrado sobre bases temporales.

## DEC-023: chequeo rápido de empresa antes de priorizar

**Contexto.** `empresas_about` exige prioridad Alta o Ideal (DEC-018). El
2026-12-10 se investigó a Grupo Recupera **después** de postular y la
investigación reveló que la vacante "100 % remota" se pagaba por recibo por
honorarios, obligaba sábado y sus sedes estaban en Miraflores y Los Olivos.
El dato llegó tarde y quedó Enterrado en las notas de la postulación.

**Problema.** La investigación estaba disponible recién *después* de decidir
que la empresa importaba, cuando el propósito de investigar es justamente
decidir la prioridad.

**Decisión.** Una entidad nueva, `chequeos_empresa`, con cinco señales
verificables (`planilla`, `modalidad_real`, `sede_viable`, `reputacion`,
`sin_quejas_plata`), cada una con valores `si`, `no` o `no_dice`, y un
**veredicto calculado** (`postular`, `dudar`, `puente`, `descartar`) que nunca
se guarda ni se edita a mano.

**Alternativas descartadas.** (1) Relajar el CHECK de `empresas_about` a
cualquier prioridad: obliga a producir 500 palabras de material de entrevista
para descartar una empresa, que es trabajo desperdiciado. (2) Dejar la
investigación como texto en `notas`: no es comparable ni consultable, y se
pierde entre el resto de la nota.

**Consecuencias.** El chequeo se puede crear para cualquier prioridad, incluso
`Normal` (S3), y no toca estado, prioridad ni `fecha_ultima_actualizacion` de
la postulación (S5). Un solo chequeo por postulación (S4): guardar otro
actualiza el vigente. Es información de apoyo, igual que la prioridad manual
de DEC-007.

## DEC-024: vencimiento a los 12 días

**Contexto.** Desde DEC-003 el vencimiento se calcula, y el umbral era de **más
de 15 días** sin actualización. El 2026-12-10, con 78 postulaciones en base y
29 de ellas a uno o dos días de vencer, el usuario decidió acortarlo.

**Decisión.** Una postulación `Postulado` pasa a `Vencido` cuando transcurren
**más de 12 días** (es decir, 13 días o más) desde
`fecha_ultima_actualizacion`. El valor vive en una sola constante,
`VENCIMIENTO_DIAS = 12` en `app/postulacion.php`, y su equivalente
`DIAS_VENCIMIENTO = 12` en `scripts/analytics.py` y en `scripts/generar_briefing.py`
(este último siguió en 15 hasta el 2026-12-19).

**Motivo.** En call center y cobranzas un proceso se resuelve en una o dos
semanas; a los 15 días la información ya está fría y el tablero mostraba como
"activo" lo que en la práctica estaba muerto.

**Alternativas descartadas.** Cambiar el número en cada lugar donde aparecía
(siete puntos entre PHP, Python, pruebas y documentación): garantiza que en la
próxima revisión uno quede desalineado. Se centralizó en la constante.

**Consecuencias.** `prueba_fecha_hora` fija el borde nuevo: activa a los 12
días, vencida a los 13. El estado sigue sin almacenarse (DEC-003) y sigue sin
renovarse con un seguimiento o un recordatorio: sólo editar la postulación
reinicia el contador.

## DEC-025: Personas de interés en grilla compacta y drawer lateral

**Fecha:** 2026-12-16
**Contexto:** la página de Personas de interés listaba cada contacto en un panel de
ancho completo apilado uno debajo del otro. Con 33 contactos había que scrollear
mucho y se perdía de vista el resto. El usuario fijó el principio: no le gusta
scrollear, las tarjetas a ancho completo le molestan, y para "profundizar" prefiere
ventanas flotantes o barras laterales, como una terminal que abre varias ventanas.

**Decisión:** la lista pasa a una grilla densa (`repeat(auto-fill, minmax(235px, 1fr))`)
de tarjetas compactas con nombre, cargo, empresa, estado, prioridad y área. Los
filtros y el botón «+ Nueva persona» viven en una barra sticky. La ficha completa
(notas, LinkedIn y botones de estado) se abre en un drawer lateral derecho; el alta
y la edición usan un segundo drawer, disparado por el botón o por `?editar=<id>`.
El contenido de cada ficha se sirve en `<template>` y el drawer lo clona al abrir:
no hay peticiones extra ni JS de terceros.

**Alternativa descartada:** un modal centrado de Bootstrap. Se descartó porque tapa
la grilla y pierde el contexto; el drawer deja ver la lista detrás. También se
descartó dejar los paneles apilados, que es el problema original.

**Consecuencia:** con la misma cantidad de contactos, la vista entra en una pantalla
de escritorio sin scroll más allá de unas filas. El estado, prioridad y acciones se
ven en el drawer. Cubierto por `tests/prueba_personas_interes.php` (161 comprobaciones
del modelo, sin cambios en la lógica de datos y POST).

## DEC-026: Ventanas flotantes apilables como patrón de toda la interfaz

**Fecha:** 2026-12-19
**Contexto:** DEC-025 resolvió el problema solo en Personas de interés. El usuario
confirmó que es su forma de usar la aplicación en general: no scrollear, ver todo en
una pantalla, profundizar en ventanas flotantes sobre ventanas flotantes, con aire de
panel de control cyberpunk. Además, lo que solo sirve a los agentes de IA no debe
ocupar espacio visible.

**Decisión:** el drawer deja de ser código de una página y pasa a componente compartido:
`public/assets/css/ventanas.css` (estilo) y `public/assets/js/ventanas.js` (comportamiento,
sin dependencias), cargados desde `_header.php` y `_footer.php`. Se maneja por atributos
(`data-ventana-abrir`, `data-ventana-plantilla`, `data-drawer-cerrar`). Abrir una ventana
sobre otra las apila: las de abajo se corren a la izquierda, se atenúan y siguen
visibles; Escape cierra solo la de arriba. Estilo: borde y esquinas de visor en color
neón, título monoespaciado con prefijo `//`, tema claro y oscuro.

**Reglas para pantallas nuevas o migradas:** (1) listas en grilla densa o tabla
corta, nunca tarjetas a ancho completo apiladas; (2) el detalle va en ventana flotante,
no en la página; (3) filtros en barra fija; (4) el contenido solo para agentes va en
segundo plano (base de datos, archivos), no en pantalla.

**Alternativa descartada:** modal centrado de Bootstrap (tapa el contexto, no se apila).

**Consecuencia:** `personas.php` migrado sin cambiar su lógica (161 comprobaciones
siguen en verde). Falta migrar las demás páginas, una por una, empezando por el dashboard.

## DEC-027: Dashboard como panel de control de una pantalla

**Fecha:** 2026-12-19
**Contexto:** el dashboard apilaba cabecera, métricas grandes, panel de prioridades,
panel de recordatorios, filtros y una tabla de siete columnas con barra lateral, y
obligaba a scrollear. Un primer intento (mismo día) copió el patrón de Personas y
escondió prioridades, actividad, recordatorios y plataformas detrás de botones: la
página dejó de ser un dashboard y el usuario lo rechazó. Lección: los principios de
DEC-026 se aplican según la función de cada página, no como plantilla.

**Decisión:** un dashboard sirve para ver el estado de la búsqueda de un vistazo, así
que todo lo que lo resume está visible a la vez, en una pantalla y sin scroll de página:

- Barra superior: título y las cinco métricas como fichas compactas (siguen siendo
  atajos de filtro).
- Fila de cuatro módulos siempre visibles: **Prioritarias** (abiertas, Ideal + Alta,
  hasta cinco), **Con actividad** (último movimiento de cada negociación),
  **Recordatorios** (vencidos y próximos, con estado vacío explícito) y **Por plataforma**
  (barras que siguen al filtro).
- Debajo, el módulo **Postulaciones**: filtros en una fila y la tabla (empresa, puesto,
  plataforma, fecha, estado). Es lo único que se desplaza, dentro de su marco y con el
  encabezado fijo.

Las ventanas flotantes solo **profundizan**: una prioritaria o una fila abre el detalle
de la postulación (oferta, prioridad, acciones Ficha, About, Editar, Eliminar); una
actividad abre el historial completo de esa negociación. Desde el detalle de una
postulación con negociación, el botón «Negociación» abre el historial **encima**, apilado.

**Se quitó de pantalla:** el subtítulo, el botón «+ Nueva postulación» duplicado (queda
el de la navegación), los chips de filtros activos (los selectores ya los muestran) y
el pie de página en esta vista. No cambia ninguna regla de negocio ni la lógica de datos.

**Consecuencia:** la búsqueda AJAX sigue igual; cada fila devuelta trae su plantilla de
detalle. En móvil los módulos se apilan y la lista conserva las tarjetas.

## DEC-028: Acciones como plan de trabajo con foco y carriles

**Fecha:** 2026-12-19
**Contexto:** la página de Acciones mostraba cabecera, cuatro tarjetas, un aviso, filtros y
una tabla con las notas completas en cada fila: de 15 acciones abiertas se veían tres.
Su función es decidir en qué trabajar, no consultar un registro.

**Decisión:** la pantalla responde tres preguntas a la vez, sin scroll de página:
- **Qué hago ahora:** módulo de foco con lo que está en curso; si no hay nada en curso,
  sugiere la primera de la lista («Empieza por aquí»), con su detalle y el botón Empezar.
- **Qué tiene fecha:** las abiertas con fecha objetivo, la más próxima primero.
- **Qué sigue:** tres carriles por prioridad (Alta, Media, Normal), con un botón por fila para
  empezar o marcar hecha.

Las ventanas profundizan y se apilan: cerradas → detalle → editar o eliminar. Las notas, donde
los agentes dejan su registro, solo se ven en el detalle y en la edición.

**Alternativa descartada:** un kanban por estado: con todo pendiente dejaba una columna llena
y las demás vacías.

**Se quitó:** los filtros de prioridad (ya son los carriles) y de frente (queda sector), y los
parámetros `frente` y `estado` de la URL. No cambian reglas, datos ni `app/accion_estrategica.php`.

## DEC-029: Brief como portada de lectura de un minuto

**Fecha:** 2026-12-19
**Contexto:** la página del Brief apilaba masthead, siete tarjetas, la lista completa de
acciones, el resumen (que las repetía), fuentes, JSON crudo y un historial de 40 filas. Su
función es leer en un minuto cómo va la búsqueda.

**Decisión:** una pantalla sin scroll de página: la frase del día arriba, con el período que
cubre, y tres columnas de lectura: **Qué pasó** (postulaciones, contactos), **Qué llegó**
(vacantes, correo) y **Qué toca hoy** (recordatorios y acciones de prioridad Alta). Una sección sin
registros se reduce a una línea. Las ventanas profundizan: registros detrás de cada cifra,
texto completo con fuentes, historial y generar. Cada brief del historial se abre en la
misma página con `?id=`, y hay flechas para pasar al anterior o al siguiente.

**Avisos visibles:** fuentes que no respondieron bien, y briefs que cubrieron menos de cinco
minutos, para no confundir «sin novedades» con «no se revisó».

**Se quitó de pantalla:** modelo de IA, zona horaria y JSON crudo, que solo sirven a agentes
(siguen en `briefings.datos_json`). La sección «Límites» queda en el texto completo.

**Corrección incluida:** los encabezados se reconocen con o sin número y marcas; antes, si el
modelo los escribía sin número, el titular mostraba «Resumen en una frase».

**Corrección del generador (2026-12-19):** la ventana de un brief parte del último que terminó
con resumen (`completo` o `parcial`). Antes también valía uno en curso, y al correr los dos
timers juntos ambos cubrían 0 minutos. Cubierto en `tests/prueba_briefing_colector.py`.

## DEC-030: Roadmap como parada actual y mapa de la ruta

**Fecha:** 2026-12-19
**Contexto:** la página era una lista vertical de 18 paradas plegables (tres pantallas de alto)
con cabecera, tarjeta protagonista, chips de etapa y filtros. Su función es saber en qué
parada se va, estudiar lo que sigue y marcarlo.

**Decisión:** una pantalla con dos zonas. A la izquierda, la parada actual: sus temas para
marcar y el siguiente ya explicado, sin abrir nada. A la derecha, el mapa completo: cuatro
etapas como líneas de paradas, con nodo redondo para negocio y cuadrado para el bonus TI.
Las ventanas profundizan: parada (temas, objetivo, entregable, práctica, guía, apuntes,
estado) y, encima, la explicación de un tema. «Por qué esta ruta» e «Ideas de contenido»
también son ventanas; `?tab=contenido` abre la segunda, porque Marca personal la enlaza.

**Se quitó:** filtros por estado y tipo y «Expandir todo» (el mapa muestra todo a la vez), y
los botones a Buscar y Marca personal de la cabecera (ya están en el menú).

**Sin cambios:** catálogo, reglas de avance y tabla `roadmap_progreso` (DEC-021).

## DEC-031: About como chuleta de entrevista en una pantalla

**Fecha:** 2026-12-19
**Contexto:** la página apilaba un panel de generación, el informe completo en una columna, las
fuentes y una tabla de versiones. Lo más útil antes de una entrevista quedaba al final.

**Decisión:** todo el informe a la vista. Al frente, «Para la entrevista» (las secciones cuyo
título menciona la entrevista: qué conviene saber y qué preguntar); al lado, «La empresa», con el
resto de secciones en dos columnas. Fuentes, versiones (cada una abre su texto completo encima) y
la generación pasan a ventanas. Si el informe no trae títulos, se muestra entero.

**Se quitó de pantalla:** modelo de IA, carpeta de registros, fecha de consulta de cada fuente y la
etiqueta «vigente». Siguen en `empresas_about`. El aviso de más de 15 días queda siempre visible.

**Sin cambios:** generador, reglas de prioridad y versionado.

## DEC-032: Chequeo y Asistidas salen del menú

**Fecha:** 2026-12-19
**Contexto:** el usuario confirmó que no usa estas dos páginas. El chequeo sí les sirve a los
agentes; la bandeja de asistidas no tiene movimiento desde el 2026-12-01.

**Decisión:** se quitan del menú. El chequeo (DEC-023) pasa a segundo plano: los agentes lo
registran con `scripts/guardar_chequeo.php` y el usuario solo ve el resultado, veredicto y
motivos, en el detalle de la postulación del dashboard. Sin chequeo no aparece nada. Con la
bandeja de asistidas (DEC-019) se va también el botón «Preparar con IA» de Vacantes.

**Cuentas se queda:** se quitó unas horas por tener 0 filas, pero el usuario sí la quiere, sobre
todo para portales del sector público y cursos de entidades como ENAP y SERVIR. Lo que falta es
registrar esas cuentas. Una tabla vacía no prueba que una página no sirva: hay que preguntar.

**Se conserva:** código, tablas, datos y pruebas. `chequeo.php` y `asistente.php` siguen
respondiendo por su dirección y no se rediseñan mientras estén fuera del menú.

## DEC-033: Cuentas sin frase maestra, sobre el archivo local

**Fecha:** 2026-12-19
**Reemplaza a:** DEC-022 en lo que usa la página.
**Contexto:** la bóveda cifrada pedía una frase maestra y nunca se usó. El usuario pidió acceso
fácil y sin seguridad, porque todo es local. Sus cuentas ya vivían en
`job-search/credenciales-portales.md`, que la página no leía.

**Decisión:** `cuentas.php` lee y guarda en ese archivo, única fuente también para los agentes.
Cada cuenta es una fila para abrir el portal y copiar usuario o clave de un clic, separada en
**Postulaciones** y **Cursos**. Agregar, ver y editar se hace en una ventana. La tabla gana la
columna `Tipo`; si falta, se supone por el nombre del portal.

**Costo aceptado:** las claves están en texto plano; quien use la sesión del usuario en esta
máquina puede verlas. Se mantienen sin molestar: archivo con permisos 600 y fuera de git,
servidor solo en `127.0.0.1`, token del formulario y página sin caché.

**Se conserva sin uso:** `app/boveda.php`, sus tablas vacías y su prueba.

## DEC-034: Menú con lo que se usa y Negociaciones como tablero por etapas

**Fecha:** 2026-12-19
**Contexto:** el usuario confirmó qué páginas usa: Dashboard, Brief, Negociaciones, Personas, todo
Crecimiento (Roadmap, Marca personal, Acciones) y Cuentas. De Búsqueda no usa nada y
Recordatorios tampoco. Negociaciones medía más de 6400 px de alto: tarjetas a ancho completo
apiladas y el formulario al final.

**Decisión:**
- El menú muestra solo esas páginas. `buscar.php`, `vacantes.php`, `vencidas.php` y
  `recordatorios.php` salen del menú, pero no se borran ni se migran: siguen respondiendo por
  dirección. Los avisos de recordatorios del Dashboard y del Brief se mantienen, y las vencidas
  se ven con el atajo del Dashboard.
- Negociaciones es un tablero de cinco etapas: Sin respuesta, Respondió, Entrevista, En
  negociación y Cerradas. La etapa es la situación ya calculada por `resolver_situacion()`
  (DEC-009): no hay estados nuevos ni cambia la base.
- Cada tarjeta dice hace cuánto fue el último movimiento; con más de 12 días (el plazo de
  DEC-024) se atenúa. Es solo una señal visual, no cambia ningún estado.
- El historial se abre en una ventana y «Registrar avance» se apila encima.

## DEC-035: Marca personal como mesa de escritura

**Fecha:** 2026-12-19
**Contexto:** la página sirve para llevar una idea hasta un texto publicado, pero los textos
pendientes quedaban a dos clics, detrás de pestañas, filtros y desplegables.

**Decisión:** una pantalla con tres zonas. A la izquierda se escribe y están las ideas; al centro,
los textos por publicar completos, primero los aprobados; a la derecha, lo publicado. Ver una idea,
editar, publicar, «Mi voz» y el archivo son ventanas. Publicar reúne en una sola ventana hacerlo
uno mismo o copiar la orden para Codex, y luego registrar el enlace.

**Se quita:** las pestañas por estado (ahora se ven a la vez) y los filtros por red y tema, sin
utilidad con tan pocas ideas. Los textos descartados se recuperan desde la ventana de su idea.

**Sin cambios:** tablas, reglas, redacción con Codex y verificación por huella. La huella se calcula
con la fila completa: no añadir campos a una pieza antes de dibujar su formulario.

## DEC-036: cancelar un recordatorio desde el aviso

**Fecha:** 2026-12-19
**Contexto:** el aviso de pantalla completa solo se apagaba marcando el recordatorio como cumplido.
Si el usuario ya no seguía con algo o se le había vencido el plazo, tenía que mentir: hay
recordatorios antiguos marcados como cumplidos cuya nota dice «Cancelado» o «DESCARTADO».

**Decisión:** el aviso ofrece «Ya lo hice», «Ya no sigo con esto» y «Se me venció el plazo». Las dos
últimas cancelan. Se guarda `hecho` = 1 (cerrado: deja de avisar en el Dashboard, el Brief y el aviso)
más `motivo_cancelacion` (`no_sigo` o `plazo_vencido`). Es reversible con «Volver a pendiente» y no
toca la postulación vinculada. Los recordatorios anteriores no se reclasifican.

**Correcciones incluidas:** «Lo hago más tarde» solo recordaba el primer recordatorio y podía
ocultar uno nuevo; ahora el aviso vuelve si cambia la lista. `prueba_recordatorios.php` usaba una
fecha fija que caducó; ahora es relativa.

**Alternativa descartada:** `hecho` = 2. Obligaba a rehacer la tabla y a revisar cada consulta.

## DEC-037: 7 días con negociación en curso y Dashboard sin vencidas

**Fecha:** 2026-12-19
**Complementa a:** DEC-024 (12 días), que sigue valiendo sin negociación.
**Contexto:** el vencimiento ignoraba los movimientos registrados en Negociaciones: una entrevista de
ayer podía figurar como vencida. Además, el panel «Prioritarias» mezclaba vencidas, que ya no piden
acción.

**Decisión del usuario:**
- Con una **negociación en curso**, la postulación vence a los **más de 7 días** de lo último que
  pasó: un movimiento registrado o una edición, lo más reciente.
- Está en curso si la empresa respondió con interés, entrevistó o puso condiciones, y no se cerró.
  Haber escrito sin respuesta no cuenta: sigue el plazo de 12 días desde la última actualización.
- Solo cuentan los seguimientos vinculados por `postulacion_id`, no los parecidos por nombre.
- «Prioritarias» (panel, cifra y «Ver todas») y «Con actividad» dejan fuera las vencidas. La cifra
  «Vencidas» queda como único acceso a ellas.

**Implementación:** `negociacion_en_curso()` en `app/seguimiento.php`; plazos en
`app/postulacion.php` (`VENCIMIENTO_DIAS`, `VENCIMIENTO_NEGOCIACION_DIAS`) y en
`scripts/generar_briefing.py`, que también usa `scripts/analytics.py`. Sigue siendo un cálculo al
leer: no se guarda nada ni cambia `fecha_ultima_actualizacion`.

---

## DEC-038: Negociaciones muestra solo las vivas y cuándo vencen

**Fecha:** 2026-12-19
**Complementa a:** DEC-034 (tablero por etapas) y DEC-037 (plazos).
**Contexto:** las vencidas solo se atenuaban y seguían ocupando las columnas: 11 de 17 abiertas.

**Decisión:**
- El tablero muestra solo las negociaciones vivas, en cuatro etapas. Cada tarjeta dice cuándo vence y
  en cada etapa va primero la que vence antes.
- Las vencidas y las cerradas se abren en una ventana desde la barra. No se borra nada. Si una
  empresa responde, registrar el avance como «Interesado» la devuelve al tablero.
- Plazos de DEC-037, sin cambios. Un contacto sin postulación se mide desde su último movimiento.

**Implementación:** `fecha_vencimiento()` en `app/postulacion.php`, que también usa
`calcular_estado()`; el tablero está en `public/negociaciones.php`. Es un cálculo al leer.

---

## DEC-039: El buscador sigue la meta laboral y no ve datos personales

**Fecha:** 2026-12-19
**Contexto:** una búsqueda cortada el 13/12 dejó bloqueadas todas las siguientes. Además, el Brief filtraba
por prácticas de TI (ocultaba cobranzas, riesgos y cumplimiento), `strategy.md` contradecía la meta, y cada
búsqueda copiaba todo `job-search/` —claves incluidas— a la carpeta donde trabaja una IA externa.

**Decisión (aprobada por el usuario):**
- **Criterios en un solo archivo:** `job-search/strategy.md`. El motor ya no los repite en su prompt. La
  versión anterior queda en `job-search/archivo/`.
- **Orden según la meta:** lo excluido y TI no se listan; fraude, riesgos y cumplimiento suman; lo privado
  fuera de la zona resta o, si es puerta de entrada, no se lista. Al final va lo no comprobado en 14 días y
  lo que exige algo que no se cumple. Valores en `config.json`.
- **Sector público:** todo el Perú y sin tope de sueldo. Se filtra por requisitos.
- **Brief:** muestra las vacantes de las tres rutas de la meta.
- **Búsqueda cortada:** pasados 30 minutos se marca como error y deja de bloquear.
- **Guardado:** la IA anota cada hallazgo en una lista aparte y el motor la integra. Si se acaba el tiempo (18 min)
  se conserva lo encontrado. De lo ya registrado solo cambia si sigue abierto.
- **Privacidad:** la IA recibe una lista cerrada de archivos y corre en `bwrap` sin ver la carpeta personal,
  salvo los datos del propio OpenCode. Sin `bwrap`, la búsqueda no corre.

**Implementación:** `scripts/buscar_vacantes.py`, `job-search/rank_jobs.py` (`en_zona()`, `fuera_de_meta()`,
`prioridad_meta()`, `por_comprobar()`), `scripts/generar_briefing.py` (`es_vacante_de_la_meta()`),
`public/buscar.php`. Pruebas en `tests/prueba_buscar_vacantes.py`.

---

## DEC-040: Las listas dicen cuándo vence cada postulación

**Fecha:** 2026-12-19
**Complementa a:** DEC-037 y DEC-009.
**Contexto:** el cálculo era correcto, pero la tabla mostraba solo la fecha en que se postuló: una activa del
24 de noviembre parecía un error. Y una entrevista vieja de otra campaña de Atento etiquetaba como «Entrevista»
una postulación nueva, por compartir el nombre de la empresa.

**Decisión:**
- Una postulación activa muestra «Vence en N días» en lugar de «Postulado»; en rojo si es hoy o mañana. El
  detalle dice la fecha exacta. La columna «Fecha y hora» pasa a llamarse «Postulé el».
- Por nombre de empresa no cuentan los movimientos de más de 7 días antes de postular.
- Los plazos no cambian.

---

## DEC-041: Solo los movimientos reinician el plazo de vencimiento

**Fecha:** 2026-12-19
**Modifica a:** DEC-024 y DEC-037 (la fecha desde la que se cuenta; los plazos de 12 y 7 días no cambian).
**Contexto:** cualquier edición reiniciaba el plazo, aunque solo se corrigiera una nota o la hiciera un agente.

**Decisión del usuario:** «No, solo movimientos». El plazo cuenta desde que se postuló o desde el último
movimiento registrado en Negociaciones, lo más reciente. También cuenta un mensaje propio sin respuesta
(plazo de 12 días). Un cierre no reactiva nada.

**Implementación:** `movimientos_por_postulacion()` en `app/seguimiento.php` y en
`scripts/generar_briefing.py`; `fecha_vencimiento()` en `app/postulacion.php`. `fecha_ultima_actualizacion` se
conserva como registro de edición. El detalle, Vencidas y Editar enlazan a «Registrar movimiento».

---

## DEC-042: Un solo perfil vigente y guía para agentes

**Fecha:** 2026-12-19
**Contexto:** un agente nuevo encontraba datos contradictorios: documentos que hablaban de prácticas en TI,
estudios de IDAT «en curso», el MTPE como empleo actual y una certificación que el usuario ya no tiene.

**Decisión del usuario:** no busca prácticas de TI; IDAT se declara como «3 ciclos concluidos»; la certificación
retirada se quita de todos sus datos.

- `job-search/profile.md` contiene solo lo vigente. Lo anterior pasa a un archivo histórico, también ignorado por git.
- El nombre de la certificación queda solo en los dos archivos de criterios (`AGENTS.md` y `strategy.md`),
  porque hace falta para descartar avisos que la exigen.
- Se envían cuatro CV: `C3`, `RIESGO`, `BACKOFFICE` y `COFIDE`.
- `docs/08_guia_agentes.md` explica cómo registrar y consultar datos sin SQL directo.
- En Roadmap, la ruta `ti_practicas` conserva su clave y su avance, pero se muestra como «Bonus TI».
