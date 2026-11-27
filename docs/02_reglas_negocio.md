## Regla 1
Una postulación se considera vencida cuando han transcurrido más de 15 días desde la fecha de postulación y no ha sido actualizada.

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
