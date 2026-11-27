# Entidades

## Postulación

Representa una solicitud laboral realizada por el usuario para conseguir un puesto como practicante o junior en TI.

### Atributos
- id
- empresa
- puesto
- plataforma
- url_oferta (opcional)
- fecha_postulacion (fecha y hora, formato `YYYY-MM-DD HH:MM`)
- fecha_ultima_actualizacion (fecha y hora, formato `YYYY-MM-DD HH:MM`)
- estado: ["Postulado", "Vencido", "Rechazado"]
- prioridad: ["Alta", "Media", "Normal"] — valor manual, por defecto `Normal`. No
altera el estado ni el vencimiento: solo ordena la lectura del dashboard
(DEC-007).
- notas (opcional)

## Seguimiento de negociación

Entidad de apoyo para registrar en qué quedó cada conversación con un reclutador.
No reemplaza el estado de la postulación.

- id: entero, clave primaria.
- postulacion_id: referencia opcional a Postulación. Puede ser nulo cuando el
  contacto llegó sin postulación previa.
- empresa / puesto: texto, obligatorios solo cuando no hay postulacion_id.
- fecha: ISO `YYYY-MM-DD HH:MM:SS`.
- medio: `whatsapp`, `llamada`, `correo`, `portal`, `presencial`.
- contacto: nombre de la persona que atendió.
- tipo: `contacto`, `entrevista`, `condiciones`, `oferta`, `cierre`.
- resultado: `pendiente`, `interesado`, `sin_respuesta`, `descartado`, `aceptado`.
- detalle: texto libre con lo conversado, condiciones y motivo de cierre.

Regla: `postulacion_id` o `empresa` deben estar presentes (CHECK en la base).
