## Regla 1
Una postulación se considera vencida cuando han transcurrido más de 15 días desde su última actualización.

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
Una postulación en estado "Postulado" pasa automáticamente a estado "Vencido" cuando transcurren más de 15 días desde su última actualización.

## Regla 6
Una postulación en estado "Vencido" puede volver a estado "Postulado" si recibe una actualización posterior.

## Regla 7
La prioridad de una postulación es manual y no automática. Solo puede ser `Alta`, `Media` o `Normal`, y no cambia el estado ni el cálculo de vencimiento: sirve para distinguir a simple vista los procesos que más interesan. Registrar una prioridad no renueva `fecha_ultima_actualizacion`.

## Registro de negociación (no es un estado)

El historial de negociación se guarda en `seguimientos` (ver 03_entidades.md) y
NO altera los estados de la postulación definidos arriba. Una postulación puede
estar `Postulado` y a la vez tener una negociación `descartado` o `interesado`:
lo primero dice si el proceso sigue vigente por la regla de los 15 días, lo
segundo dice en qué quedó la conversación. Registrar una gestión no renueva por
sí solo `fecha_ultima_actualizacion`.

## Regla 8
Un recordatorio tiene una fecha (`YYYY-MM-DD`) y un estado calculado que nunca
se almacena: `vencido` si la fecha ya pasó y sigue pendiente, `hoy` si es hoy,
`proximo` si cae dentro de los próximos 7 días, `pendiente` si falta más, y
`hecho` cuando el usuario lo marca como cumplido.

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
corresponde. La etiqueta muestra el motivo registrado en ese último seguimiento
(por qué se cerró o qué se acordó), no solo la categoría. Esta situación es solo
una ayuda visual: no reemplaza el estado de la postulación, no lo modifica y no
renueva `fecha_ultima_actualizacion`.

## Regla 10
El dashboard ordena las postulaciones por importancia y ese orden se calcula al
leer, no se guarda (DEC-012):
1. Primero las abiertas; al final las cerradas (negociación cerrada o
   postulación rechazada), porque ya no requieren acción.
2. Dentro de cada grupo manda la prioridad manual: `Alta`, `Media`, `Normal`.
3. A igual prioridad, primero las que tienen movimiento real en la
   conversación: en negociación, entrevista, respondió, sin respuesta.
4. Por último, la actualización más reciente primero.

Las cerradas se muestran con un tinte rojizo tenue en la fila o tarjeta, y no
aparecen en el panel "Prioritarias" aunque tengan prioridad `Alta`.

