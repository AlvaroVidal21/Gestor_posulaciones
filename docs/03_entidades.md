# Entidades

## Postulación

Representa una solicitud laboral realizada por el usuario para conseguir un puesto (meta vigente en `AGENTS.md`).

### Atributos
- id
- empresa
- puesto
- plataforma
- url_oferta (opcional)
- fecha_postulacion (fecha y hora, formato `YYYY-MM-DD HH:MM`)
- fecha_ultima_actualizacion (fecha y hora, formato `YYYY-MM-DD HH:MM`)
- estado: ["Postulado", "Vencido", "Rechazado"]
- prioridad: ["Ideal", "Alta", "Media", "Normal"] — valor manual, por defecto `Normal`. No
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
- hecho: `0` pendiente, `1` cerrado. Lo marca el usuario, nunca el sistema.
- motivo_cancelacion: `no_sigo` o `plazo_vencido` si se canceló; nulo si está
  pendiente o se cumplió (DEC-036).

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

## Tema de marca personal (`temas_marca`)

Entrada cruda de bitácora personal para plantear temas e ideas antes de
adaptarlos a cada red social (DEC-015). Es independiente de Postulación: no la
referencia ni altera su estado.

- id: entero, clave primaria.
- titulo: texto, obligatorio.
- storytelling: `estado_a_privado`, `practicas`, `transversal`. Por defecto
  `estado_a_privado`.
- idea: texto opcional con la materia prima en las palabras reales del usuario
  (qué pasó, qué aprendió, cómo lo vio).
- angulo: texto opcional con el enfoque o límite de tono (qué destacar y qué
  evitar).
- estado: `idea`, `en_curso`, `archivado`. Por defecto `idea`.
- creada: `YYYY-MM-DD HH:MM:SS`.
- actualizada: `YYYY-MM-DD HH:MM:SS`. Se refresca en cada cambio.

## Pieza de marca personal (`piezas_marca`)

Adaptación de un tema para una red social concreta, con su imagen asociada y su
estado editorial (DEC-015). Pertenece a un tema (`tema_id`, `ON DELETE CASCADE`).

- id: entero, clave primaria.
- tema_id: entero, clave foránea obligatoria a `temas_marca(id)`.
- red: `x`, `linkedin`, `tiktok`.
- formato: `post`, `hilo`, `guion_video`. Por defecto `post`.
- borrador: texto opcional adaptado a la red (o guion en TikTok).
- imagen_tipo: `ninguna`, `captura`, `pinterest`, `generada`. Por defecto
  `ninguna`.
- imagen_ref: texto opcional (ruta local de archivo o URL de referencia en
  Pinterest).
- estado: `borrador`, `aprobado`, `publicado`, `descartado`. Por defecto
  `borrador`. Solo las piezas en `aprobado` quedan habilitadas para que la IA
  las publique vía MCP Browser.
- url_publicada: URL opcional del post real una vez publicado.
- publicada_en: `YYYY-MM-DD HH:MM:SS` cuando el estado pasa a `publicado`; NULL
  en cualquier otro estado, incluso si se reabre.
- notas: texto libre opcional (indicaciones visuales, créditos de autor,
  contexto para la IA).
- creada: `YYYY-MM-DD HH:MM:SS`.
- actualizada: `YYYY-MM-DD HH:MM:SS`. Se refresca en cada cambio.

## Persona de interés

Contacto del sector que puede ofrecer consejo, orientación, una referencia o
acompañamiento durante la búsqueda. No es una postulación, no es una empresa y
no representa una decisión de contratación (DEC-015). El primer caso es un
contacto real, analista de prevención de fraude.

Es independiente de Postulación, Seguimiento, Recordatorio y Acción estratégica:
no los referencia ni cambia sus estados. Existe porque pedir un consejo o una
referencia es una conversación con una persona concreta, no una vacante ni un
trámite.

- id: entero, clave primaria.
- nombre: texto obligatorio.
- cargo: texto opcional.
- empresa: texto opcional. Se deja vacío si el perfil público no la muestra.
- area: texto opcional, por ejemplo «Fraude y riesgo» o «Desarrollo backend».
- linkedin_url: URL opcional. Sólo acepta HTTP/HTTPS de `linkedin.com` o sus
  subdominios; vacío se guarda como NULL.
- prioridad: `Alta`, `Media`, `Normal`; por defecto `Normal`.
- estado: `pendiente`, `contactada`, `respondio`, `recomendo`, `descartada`; por
  defecto `pendiente`. Sólo `descartada` cierra el contacto.
- notas: texto libre con herramientas verificadas, afinidad, qué consejo o
  referencia se busca y qué respondió la persona.
- creada: `YYYY-MM-DD HH:MM:SS`.
- actualizada: `YYYY-MM-DD HH:MM:SS`; se refresca al editar o cambiar estado.

Orden del listado: primero las vivas por prioridad Alta, Media, Normal y,
dentro de cada prioridad, la actualización más reciente. Las descartadas van al
final. El área es texto libre para no inventar un catálogo cerrado antes de
tener suficientes contactos.

## Brief diario

Resumen generado dos veces al día —mañana y noche— con hechos de la búsqueda
laboral: postulaciones, seguimientos, mensajes de contactos, correo relevante,
vacantes y pendientes. Existe para que el usuario reciba un brief breve y
accionable sin revisar cada portal por separado (DEC-016).

Es independiente de Postulación, Seguimiento, Recordatorio, Acción y Persona:
no los referencia ni modifica sus estados. Es un registro histórico de lo que
se consultó y de lo que se concluyó en un momento concreto.

- id: entero, clave primaria.
- fecha: `YYYY-MM-DD`.
- periodo: `manana` o `noche`.
- estado: `pendiente`, `en_curso`, `completo`, `parcial`, `error`.
- resumen: texto opcional con el brief redactado.
- datos_json: arreglo JSON con metadatos y hechos recolectados.
- fuentes_json: arreglo JSON con nombre, estado (`ok`, `aviso`, `error`) y
  detalle de cada fuente.
- error: texto opcional con la limitación o fallo de la generación.
- creada / actualizada: `YYYY-MM-DD HH:MM:SS`.
- finalizada: `YYYY-MM-DD HH:MM:SS`; sólo existe cuando el estado es final
  (`completo`, `parcial`, `error`).

Restricción: existe un único brief por `(fecha, periodo)`. Regenerar actualiza
ese brief en vez de duplicarlo. El orden del historial es fecha descendente y,
dentro del mismo día, noche antes que mañana.

## Mensaje de persona de interés

Hecho sincronizado desde un hilo de LinkedIn. Guarda lo que se envió o recibió
para que el brief diario pueda resumirlo sin leer LinkedIn desde PHP (DEC-016).

- id: entero, clave primaria.
- persona_id: referencia obligatoria a `personas_interes(id)` con
  `ON DELETE CASCADE`.
- fecha: marca de tiempo del mensaje, `YYYY-MM-DD HH:MM:SS`.
- direccion: `enviado` o `recibido`.
- resumen: texto obligatorio con el contenido relevante del mensaje.
- url_hilo: URL opcional del hilo de LinkedIn.
- sincronizado_en / creada: `YYYY-MM-DD HH:MM:SS`.
- clave: SHA-256 determinista y única de persona, fecha, dirección, resumen y
  enlace. Evita duplicar el mismo mensaje al sincronizar dos veces.

La sincronización es asistida: el agente lee la sesión real de LinkedIn y
entrega los mensajes al puente CLI. La app no usa credenciales de LinkedIn ni
cambia el estado de la persona al insertar un mensaje.

## About de empresa

Investigación versionada sobre la empresa de una postulación. No es una
entidad Empresa: reutiliza el texto de `postulaciones.empresa` y una clave
normalizada para agrupar versiones (DEC-018).

- id: entero, clave primaria.
- postulacion_id: referencia opcional a Postulación; `ON DELETE SET NULL`.
- empresa_clave: texto normalizado (minúsculas y espacios simples).
- empresa_texto: nombre legible de la empresa.
- puesto: texto; vacío significa about general de la empresa.
- alcance: `empresa` o `empresa_puesto`.
- profundidad: `rapida` o `profunda`, derivada de la prioridad.
- prioridad: `Alta` o `Ideal`.
- version: entero; única por `(empresa_clave, puesto, version)`.
- estado: `en_curso`, `completo`, `parcial` o `error`.
- contenido_md: investigación en Markdown seguro.
- datos_json / fuentes_json: arreglos JSON validados.
- modelo / error: texto opcional.
- creada / actualizada / finalizada: `YYYY-MM-DD HH:MM:SS`.

La versión vigente es la última terminada (`completo` o `parcial`) para la
empresa y el puesto; si no existe, cae al about general de la empresa.

## Ficha conceptual del puesto (`fichas_puesto`)

Chuleta de lectura rápida asociada 1 a 1 a una postulación para repasar el rol
cuando llama un reclutador (DEC-020). No altera el estado ni renueva
`fecha_ultima_actualizacion` de `postulaciones`.

- id: entero, clave primaria.
- postulacion_id: entero, único (`UNIQUE`), clave foránea obligatoria a
  `postulaciones(id)` con `ON DELETE CASCADE`.
- resumen_rol: texto opcional con qué hace el puesto en la práctica.
- conceptos_clave: texto opcional con vocabulario, tipos y métricas clave del
  rubro (ej. cobranza preventiva, temprana, tardía, castigada).
- que_hacer: texto opcional con qué se hace y qué se debe hacer en el día a día.
- preguntas_clave: texto opcional con preguntas típicas de llamada filtro y
  notas personales de respuesta.
- generada_por: texto opcional (`manual`, `copiada`, o el modelo
  `opencode-go/deepseek-v4.1-flash`).
- creada: `YYYY-MM-DD HH:MM:SS`.
- actualizada: `YYYY-MM-DD HH:MM:SS`. Se refresca en cada guardado.

## Progreso de Roadmap (`roadmap_progreso`)

Persiste el avance real del usuario sobre los hitos definidos en el catálogo
de `app/roadmap.php` para las 3 rutas (TI Datos/BI, Fraude Entry Level y
Riesgo/Cumplimiento/MIS) (DEC-021). Es independiente de Postulación.

- hito_clave: texto, clave primaria única que identifica el hito del catálogo.
- estado: `pendiente`, `en_curso`, `dominado`. Por defecto `pendiente`.
- notas: texto opcional (apuntes, enlace a práctica o repositorio).
- actualizada: `YYYY-MM-DD HH:MM:SS`. Se refresca en cada cambio.

## Chequeo de empresa (`chequeos_empresa`)

Evaluación rápida de una empresa **antes** de priorizar o postular (DEC-023).
No es material de entrevista: son cinco señales verificables y un veredicto
derivado.

| Campo | Tipo | Regla |
|---|---|---|
| `id` | INTEGER PK | — |
| `postulacion_id` | INTEGER NOT NULL UNIQUE | FK → `postulaciones(id)` `ON DELETE CASCADE`. Un chequeo por postulación |
| `planilla` | TEXT | `si` (planilla), `no` (recibo por honorarios), `no_dice` |
| `modalidad_real` | TEXT | `si` la modalidad anunciada coincide con la exigida; `no` si se contradice |
| `sede_viable` | TEXT | `si` la sede cae en el radio o el puesto es 100 % remoto |
| `reputacion` | TEXT | `si` ≥ 3.5 en la razón social exacta; `no` por debajo o con quejas de plata |
| `sin_quejas_plata` | TEXT | `si` no hay quejas verificables de pagos; `no` si las hay |
| `creada` / `actualizada` | TEXT | ISO `YYYY-MM-DD HH:MM:SS` |

Cada señal acepta **sólo** `si`, `no` o `no_dice` (CHECK en la tabla). El
**veredicto no es una columna**: se calcula al leer con `calcular_veredicto()`
en `app/chequeo.php`.

**Reglas del veredicto, en orden:** `planilla = no` con `sede_viable = si` →
`puente`; dos o más señales en `no` → `descartar`; una sola señal en `no` →
`dudar`; ninguna en `no` → `postular`; tres o más en `no_dice` (sin ningún
`no`) → `dudar` por falta de información.

Un chequeo **no** modifica `estado`, `prioridad` ni `fecha_ultima_actualizacion`
de la postulación: es información de apoyo.
