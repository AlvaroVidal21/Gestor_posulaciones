## Regla 1
Una postulación se considera vencida cuando han transcurrido más de 12 días desde que se postuló o desde el último movimiento registrado, lo más reciente.

Si tiene una negociación en curso (la empresa respondió con interés, entrevistó o puso
condiciones, y no se cerró), el plazo es de más de 7 días (DEC-037).

Editar la postulación no reinicia el plazo (DEC-041).

## Regla 2
Toda postulación debe registrar la fecha y la hora en que se realizó la postulación.

## Regla 3
Toda modificación realizada sobre una postulación debe actualizar la fecha y hora de última actualización.

## Regla 4
Toda postulación debe tener un estado válido.

Estados guardados:
- Postulado
- Rechazado
- Vencido

Estado calculado:
- Vencido


## Regla 5
Una postulación en estado "Postulado" pasa automáticamente a estado "Vencido" cuando se cumple el plazo de la Regla 1.

## Regla 6
Una postulación en estado "Vencido" puede volver a estado "Postulado" si se registra un movimiento posterior (DEC-041).

## Regla 7
La prioridad de una postulación es manual y no automática. Solo puede ser `Ideal`, `Alta`, `Media` o `Normal`, y no cambia el estado ni el cálculo de vencimiento: sirve para distinguir a simple vista los procesos que más interesan. Registrar una prioridad no renueva `fecha_ultima_actualizacion`.

## Registro de negociación (no es un estado)

El historial de negociación se guarda en `seguimientos` (ver 03_entidades.md) y
NO altera los estados de la postulación definidos arriba. Una postulación puede
estar `Postulado` y a la vez tener una negociación `descartado` o `interesado`:
lo primero dice si el proceso sigue vigente por la regla de los 12 días, lo
segundo dice en qué quedó la conversación. Registrar una gestión no renueva por
sí solo `fecha_ultima_actualizacion`, pero sí reinicia el plazo de vencimiento
(Regla 1), salvo que cierre la conversación.

## Regla 8
Un recordatorio tiene una fecha (`YYYY-MM-DD`) y un estado calculado que nunca
se almacena: `vencido` si la fecha ya pasó y sigue pendiente, `hoy` si es hoy,
`proximo` si cae dentro de los próximos 7 días, `pendiente` si falta más, y
`hecho` cuando el usuario lo marca como cumplido y `cancelado` cuando lo cierra
sin cumplirlo, porque ya no sigue o porque venció el plazo (DEC-036). Un
recordatorio cancelado deja de avisar.

Un recordatorio no cambia el estado de ninguna postulación, no la crea y no
renueva `fecha_ultima_actualizacion`. Que exista un recordatorio pendiente para
una convocatoria no significa que la postulación esté hecha: significa que
todavía hay que hacerla.

## Regla 9
La situación de respuesta de una postulación se calcula desde su historial de
negociación y nunca se almacena (DEC-009). Manda el último seguimiento
registrado y el orden de precedencia es: `Cerrado` (tipo `cierre`, o resultado
`aceptado`/`descartado`), `En negociación` (tipo `condiciones` u `oferta`),
`Entrevista` (tipo `entrevista`), `Respondió` (resultado `interesado`) y
`Sin respuesta` (resultado `pendiente` o `sin_respuesta`).

Un seguimiento sin `postulacion_id` se vincula a la postulación por nombre de
empresa, para que un contacto entrante se vea sobre la postulación que le
corresponde. No cuentan los movimientos de más de 7 días antes de postular: son de
otro proceso con la misma empresa (DEC-040). La etiqueta muestra el motivo registrado en ese último seguimiento
(por qué se cerró o qué se acordó), no solo la categoría. Esta situación es solo
una ayuda visual: no reemplaza el estado de la postulación, no lo modifica y no
renueva `fecha_ultima_actualizacion`.

## Regla 10
El dashboard ordena las postulaciones por importancia y ese orden se calcula al
leer, no se guarda (DEC-012):
1. Primero las abiertas; al final las cerradas (negociación cerrada o
   postulación rechazada), porque ya no requieren acción.
2. Dentro de cada grupo manda la prioridad manual: `Ideal`, `Alta`, `Media`, `Normal`.
3. A igual prioridad, primero las que tienen movimiento real en la
   conversación: en negociación, entrevista, respondió, sin respuesta.
4. Por último, la actualización más reciente primero.

Las cerradas se muestran con un tinte rojizo tenue en la fila o tarjeta, y no
aparecen en el panel "Prioritarias" aunque tengan prioridad `Ideal` o `Alta`.


## Regla 11
El brief diario es informativo. No cambia estados, prioridades, fechas de
actualización, postulaciones, contactos, recordatorios ni acciones; no postula,
no envía mensajes y no contacta a nadie. Si una fuente externa falla, el brief
se genera con estado `parcial` y muestra la limitación. Si falla la lectura local
completa, se guarda estado `error` con un mensaje seguro. Nunca presenta datos
inventados como completos (DEC-016).

## Regla 12
El about de empresa es informativo y se genera sólo para prioridades `Alta` o
`Ideal`. El about está pensado para una entrevista, no para un informe: se lee
en unos tres minutos, con viñetas cortas y no más de seis fuentes. `Alta`
produce un resumen de entrevista; `Ideal` agrega la situación reciente de la
empresa y tres preguntas para hacer. Si el texto se pasa de largo, se recorta:
no se amplía. Toda generación queda versionada con fuentes y fecha. Si la IA no
puede verificar un dato, no lo inventa; si falla, conserva la versión anterior y
guarda un about parcial o el error. El about no cambia estado, prioridad,
vencimiento ni `fecha_ultima_actualizacion` (DEC-018).

## Regla 13
La aplicación no postula por su cuenta: crea una *orden de postulación
asistida* por vacante y la IA la ejecuta con el navegador del usuario. La IA
toma las órdenes `pendiente`, abre la URL, completa el formulario con los datos
del usuario, deja la orden en `en_curso` y **se detiene antes de enviar**. El
envío final lo confirma el humano.

Estados de la orden: `pendiente`, `en_curso`, `enviada`, `fallida`,
`descartada`. La postulación se registra recién cuando el usuario confirma el
envío: en ese momento la orden pasa a `enviada`, se crea la fila en
`postulaciones` con estado `Postulado`, fecha y hora actuales y la nota
«Postulación asistida por IA», y la orden queda enlazada con `postulacion_id`.
Confirmar dos veces no duplica la postulación.

La aplicación nunca guarda credenciales: no pide usuario ni contraseña y no las
almacena; la IA usa la sesión que el navegador del usuario ya tiene abierta. El
envío no se automatiza porque el último clic es una decisión del usuario sobre
una plataforma ajena (DEC-019). Crear una orden no cambia el estado, la
prioridad, el vencimiento ni `fecha_ultima_actualizacion` de ninguna
postulación.
