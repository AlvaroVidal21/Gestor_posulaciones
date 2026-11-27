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
- es_practica: `0` o `1` — marca de lectura rápida, por defecto `0`. Indica que
la postulación es una práctica (preprofesional o profesional). No es una
categoría cerrada ni cambia el estado (DEC-014).
- es_ti: `0` o `1` — marca de lectura rápida, por defecto `0`. Indica que el
puesto pertenece a tecnología (desarrollo, datos, automatización, soporte,
ciberseguridad). Convive con `es_practica`: una práctica de desarrollo lleva
las dos marcas en `1` (DEC-014).
- notas (opcional)

Campos calculados, nunca almacenados: `estado_real` (`Vencido`, DEC-003) y
`situación de respuesta` (`Sin respuesta`, `Respondió`, `Entrevista`,
`En negociación`, `Cerrado`), derivada de los seguimientos (DEC-009).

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

## Recordatorio

Fecha que el usuario no quiere olvidar: una convocatoria que abre o cierra, un
trámite, un seguimiento. No representa una postulación hecha ni cambia el
estado de ninguna.

- id: entero, clave primaria.
- titulo: texto, obligatorio.
- entidad / puesto: texto opcional, para saber de qué proceso se trata.
- url: enlace opcional al portal de la convocatoria.
- fecha: `YYYY-MM-DD`, obligatoria.
- postulacion_id: referencia opcional a Postulación. Si se borra la postulación
  queda nula (`ON DELETE SET NULL`): el recordatorio sobrevive.
- notas: texto libre (qué hay que llevar, qué trámite sigue).
- hecho: `0` pendiente, `1` cumplido. Lo marca el usuario, nunca el sistema.

Estados calculados (no almacenados, igual que "Vencido" en DEC-003):
`vencido` si la fecha ya pasó y sigue pendiente, `hoy` si es hoy, `proximo` si
cae dentro de los próximos 7 días, `pendiente` si falta más, `hecho` si ya se
marcó cumplido.

## Acción estratégica

Movida que suma al perfil y no es una postulación: una certificación, un curso,
un trámite de licenciatura, una red de contactos o un documento. Existe para que
no se olvide (DEC-013). El caso que la motivó: obtener el certificado PLAFT del
SBS.

Es una entidad independiente de Postulación: no la referencia, no la renombra y
no cambia su estado. Tampoco reemplaza a Recordatorio: una acción estratégica no
tiene por qué tener fecha, y se sigue hasta cerrarla (hecha o descartada).

- id: entero, clave primaria.
- titulo: texto, obligatorio.
- detalle: texto opcional con lo que hay que hacer.
- categoria: `certificacion`, `formacion`, `experiencia`, `red`, `documento`,
  `otro`. Por defecto `certificacion`.
- frente: `banca_finanzas`, `datos_desarrollo`, `sector_publico`, `mineria`, `transversal`.
  Ata la acción a uno de los frentes de búsqueda declarados. Por defecto
  `transversal`.
- estado: `pendiente`, `en_curso`, `hecha`, `descartada`. Por defecto
  `pendiente`. A diferencia de "Vencido" en Postulación (DEC-003), acá el estado
  sí se almacena porque lo mueve sólo el usuario.
- prioridad: `Alta`, `Media`, `Normal`, mismo catálogo manual que Postulación
  (DEC-007). Por defecto `Media`.
- fecha_objetivo: `YYYY-MM-DD` opcional. NULL significa sin fecha.
- enlace: URL opcional del trámite o del curso.
- notas: texto libre opcional (requisitos, costos, fechas de inscripción).
- creada: `YYYY-MM-DD HH:MM:SS`.
- actualizada: `YYYY-MM-DD HH:MM:SS`. Se refresca en cada cambio.
- completada: `YYYY-MM-DD HH:MM:SS` cuando el estado pasa a `hecha`; NULL en
  cualquier otro estado, incluso si la acción se reabre.

Campo calculado, nunca almacenado: `vencida`, verdadero cuando la acción sigue
abierta (`pendiente`, `en_curso`) y su fecha objetivo ya pasó. Una acción hecha o
descartada no se marca vencida porque ya no pide acción.

Orden del listado (pelea contra el olvido, DEC-013): primero las abiertas por
prioridad (Alta, Media, Normal) y, dentro de cada prioridad, por fecha objetivo
ascendente con las acciones sin fecha al final; las cerradas van al final, la más
reciente primero.
