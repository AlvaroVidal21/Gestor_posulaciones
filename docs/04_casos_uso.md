# CU-001 Registrar Postulación

## Objetivo
Registrar una nueva postulación laboral.

## Actor
Usuario.

## Entradas
- Empresa
- Puesto
- Plataforma
- URL de oferta (opcional)
- Fecha de postulación
- Estado
- Notas (opcional)

## Resultado esperado
La postulación queda guardada en el sistema.


# CU-002 Visualizar Dashboard
## Objetivo

Visualizar un resumen general de las postulaciones registradas.

## Actor
Usuario.

## Entradas
Ninguna.

## Flujo principal
- El usuario accede al dashboard.
- El sistema calcula las métricas generales.
- El sistema muestra las métricas y la lista de postulaciones.

## Resultado esperado
El usuario obtiene una visión general de su proceso de búsqueda laboral.


# CU-003 Buscar Postulaciones

## Objetivo
Encontrar postulaciones mediante una búsqueda textual.

## Actor
Usuario.

## Entradas
Texto de búsqueda.

## Flujo principal
- El usuario ingresa un texto de búsqueda.
- El sistema busca coincidencias en las postulaciones registradas.
- El sistema muestra los resultados encontrados.

## Resultado esperado
El usuario encuentra rápidamente postulaciones relacionadas con el texto ingresado.


# CU-004 Filtrar Postulaciones

## Objetivo
Visualizar únicamente las postulaciones que cumplen determinados criterios.

## Actor
Usuario.

## Entradas
- Empresa (opcional)
- Estado (opcional)
- Plataforma (opcional)
- Fecha de postulación (opcional)

## Flujo principal
- El usuario selecciona uno o más filtros.
- El sistema aplica los filtros seleccionados.
- El sistema muestra las postulaciones que cumplen los criterios.

## Resultado esperado
El usuario visualiza un subconjunto específico de postulaciones.


# CU-005 Actualizar Postulación

## Objetivo
Modificar la información de una postulación existente.

## Actor
Usuario.

## Entradas
Datos modificados de la postulación.

## Flujo principal
- El usuario selecciona una postulación.
- El sistema muestra la información actual.
- El usuario modifica los datos deseados.
- El sistema actualiza la información.
- El sistema actualiza la fecha de última actualización.

## Resultado esperado
La postulación queda actualizada con la información más reciente.


# CU-006 Eliminar Postulación

## Objetivo
Eliminar una postulación registrada.

## Actor
Usuario.

## Entradas
- Identificador de la postulación.

## Flujo principal
- El usuario selecciona una postulación.
- El usuario solicita eliminarla.
- El sistema elimina la postulación.
- El sistema actualiza la lista de postulaciones.

## Resultado esperado
La postulación deja de existir en el sistema.


# CU-007 Visualizar Postulaciones Vencidas

## Objetivo
Identificar las postulaciones consideradas vencidas.

## Actor
Usuario.

## Entradas
Ninguna.

## Flujo principal
- El usuario solicita visualizar las postulaciones vencidas.
- El sistema evalúa las reglas de vencimiento.
- El sistema identifica las postulaciones vencidas.
- El sistema muestra los resultados.

## Resultado esperado
El usuario identifica las postulaciones que no han tenido actividad reciente.

# CU-008 Registrar Acción Estratégica

## Objetivo
Registrar una movida que suma al perfil y no es una postulación, para no
olvidarla.

## Actor
Usuario.

## Entradas
- Título
- Detalle (opcional)
- Categoría (certificación, formación, experiencia, red, documento, otro)
- Frente de búsqueda (banca y finanzas, datos y desarrollo, sector público,
  transversal)
- Prioridad (Alta, Media, Normal)
- Fecha objetivo (opcional)
- Enlace (opcional)
- Notas (opcional)

## Flujo principal
- El usuario entra a "Acciones".
- El sistema muestra las acciones abiertas primero, ordenadas por prioridad y
  fecha objetivo.
- El usuario completa el formulario de alta y guarda.
- El sistema valida los datos y registra la acción en estado pendiente.
- La acción aparece en el listado con su estado, su frente y su fecha objetivo
  (marcada como vencida si ya pasó).

## Resultado esperado
La acción estratégica queda registrada y visible entre lo que todavía pide
atención.

## Flujo alternativo: marcarla hecha
- El usuario marca la acción como hecha desde el listado.
- El sistema guarda la fecha de completada y mueve la acción al final del
  listado.
- Si el usuario la reabre, el sistema borra la fecha de completada y la acción
  vuelve a estar pendiente.

# CU-009 Gestionar Marca Personal

## Objetivo
Plantear temas e ideas de bitácora personal, adaptarlos por red social (X,
LinkedIn y a futuro TikTok) respetando la voz propia del usuario, asociarles
una imagen y aprobarlos para su publicación asistida por la IA con MCP Browser.

## Actor
Usuario (y la IA como editor/publicador sobre piezas aprobadas).

## Entradas
- Tema: título, storytelling (`estado_a_privado`, `practicas`, `transversal`),
  idea cruda y ángulo opcional.
- Pieza por red: red (`x`, `linkedin`, `tiktok`), formato (`post`, `hilo`,
  `guion_video`), borrador, tipo de imagen (`ninguna`, `captura`, `pinterest`,
  `generada`), referencia de imagen y notas opcionales.

## Flujo principal
- En «Marca personal» el usuario escribe su idea. «Guardar idea» solo guarda
  la nota en SQLite y toma la primera línea como título editable.
- «Redactar con IA» guarda la idea y pide una versión para LinkedIn o X.
  Requiere `codex` con sesión iniciada y `timeout` en el entorno de PHP.
  La petición espera hasta dos minutos. Si falla, la idea se conserva.
- Codex recibe la guía de voz, las preferencias opcionales de «Mi voz»
  (`database/mi_voz.txt`, fuera de Git), la idea, sus indicaciones privadas
  y hasta seis ejemplos aprobados o publicados con sus originales.
  Este contexto se reconstruye en cada petición. No se entrena un modelo.
- El usuario revisa, corrige y aprueba cada versión por separado. También
  puede redactar a mano. Las versiones aprobadas se incorporan a los ejemplos.
- «Publicar manualmente» permite copiar el texto de un borrador o versión
  aprobada y abrir la red. «Ya lo publiqué» registra la publicación en el
  historial sin enviar nada ni habilitar la cola de IA. El enlace es opcional
  y se puede añadir o corregir después sin cambiar la fecha de registro.
- «Copiar orden para MCP» prepara una instrucción para pegar en un chat
  de Codex con MCP Browser. El chat verifica la versión aprobada con
  `scripts/cola_marca.php verificar`, publica, comprueba y registra el enlace
  con `marcar-publicada`. Aprobar o copiar la orden no realiza envíos.

## Resultado esperado
El usuario mantiene una bitácora trazable de sus publicaciones sin perder su
personalidad ni publicar nada sin revisión previa.

# CU-010 Registrar Persona de Interés

## Objetivo
Registrar a un profesional del sector que puede dar consejo, orientación o una
referencia durante la búsqueda de prácticas o empleo TI.

## Actor
Usuario.

## Entradas
- Nombre (obligatorio)
- Cargo (opcional)
- Empresa (opcional)
- Área (opcional)
- LinkedIn (opcional; URL de linkedin.com)
- Prioridad (Alta, Media, Normal)
- Estado (pendiente, contactada, respondio, recomendo, descartada)
- Notas (opcional)

## Flujo principal
- El usuario entra a «Personas».
- El sistema muestra los contactos vivos primero y las descartadas al final.
- El usuario completa el formulario y guarda.
- El sistema valida nombre, catálogos y URL de LinkedIn.
- La persona aparece con su estado, prioridad, área y enlace.

## Resultado esperado
La persona de interés queda registrada sin crear una postulación ni alterar el
estado de ninguna vacante.

## Flujos alternativos
- **Ya la contacté:** el usuario cambia el estado a `contactada`.
- **Respondió o recomendó:** el usuario actualiza el estado y escribe en notas
  qué consejo o referencia recibió.
- **Descartar o reabrir:** el usuario mueve el contacto a `descartada` o lo
  reabre a `pendiente`.

# CU-011 Visualizar y generar el brief diario

## Objetivo
Recibir un resumen de la búsqueda laboral sin revisar cada portal por separado.

## Actor
Usuario.

## Entradas
- Período: mañana o noche.
- Indicador de investigación de vacantes: sí o no (sólo generación manual).

## Flujo principal
- El usuario entra a «Brief».
- El sistema muestra el brief de mañana y el de noche; si el de hoy no existe,
  muestra el último disponible y lo marca.
- El usuario puede abrir «Generar ahora».
- El sistema valida el período y el indicador, y lanza la generación en segundo
  plano.
- El colector lee la base local en modo solo lectura, las vacantes guardadas y
  los correos relevantes; si se pidió investigación, ejecuta el motor de
  vacantes.
- El sistema redacta el resumen con IA o, si no está disponible, con un
  resumen local determinista.
- El brief queda guardado con hechos, fuentes, estado y fecha de finalización.

## Resultado esperado
El usuario ve qué pasó, qué fuentes se consultaron, qué limitaciones hubo y qué
acciones sugieren los hechos. El brief no cambia nada por su cuenta.

## Flujos alternativos
- **Fuente externa caída:** el brief se guarda `parcial` y muestra el error.
- **Codex no disponible:** se usa el resumen local y se marca `parcial`.
- **Lectura local fallida:** se guarda `error` con un mensaje seguro.
- **Equipo apagado:** los timers `Persistent=true` recuperan la corrida perdida
  en el siguiente arranque.

# CU-012 Consultar y preparar Ficha Conceptual del Puesto

## Objetivo
Contar con una chuleta de lectura rápida por postulación (conceptos clave,
qué hace el puesto, qué se debe hacer y preguntas típicas) para ubicarse en
segundos cuando llama un reclutador.

## Actor
Usuario.

## Entradas
- Identificador de la postulación.
- Secciones editables: resumen del rol, conceptos clave, qué se hace y se debe
  hacer, preguntas típicas.

## Flujo principal
- El usuario busca la empresa o puesto en el dashboard y pulsa «Ficha».
- El sistema muestra la ficha conceptual lista para leer durante la llamada.
- Si aún no existe ficha, el usuario puede escribirla manualmente, copiar la de
  otra postulación parecida en 1 clic o generarla con OpenCode Go
  (`opencode-go/deepseek-v4.1-flash`) y luego editarla.

## Resultado esperado
El usuario se prepara en segundos sin alterar el estado ni la fecha de última
actualización de la postulación.

# CU-013 Seguir Roadmap de Aprendizaje y Contenido

## Objetivo
Consultar y marcar el avance conceptual y técnico en las 3 rutas profesionales
(Prácticas TI, Fraude Entry Level y Riesgo/Cumplimiento/MIS) y convertir
aprendizajes en temas de Marca personal para LinkedIn, X, Instagram, TikTok y
YouTube Shorts.

## Actor
Usuario.

## Entradas
- Ruta activa y filtro opcional (conceptual / técnico / estado).
- Cambio de estado de un hito (`pendiente`, `en_curso`, `dominado`) y notas.
- Acción rápida «Llevar a Marca personal» desde un hito o idea de contenido.

## Flujo principal
- El usuario abre «Roadmap» desde la barra principal.
- Visualiza el progreso global y por ruta, organizado en carril conceptual y
  carril técnico.
- Actualiza el estado o notas de los hitos conforme domina las bases.
- Desde la pestaña de contenido o desde cualquier hito, puede enviar una idea
  directamente a `temas_marca` para trabajarla en Marca personal.

## Resultado esperado
El usuario mantiene una hoja de ruta viva, trazable y conectada a su
generación de contenido.

## CU-23: chequear una empresa antes de priorizar o postular

**Objetivo.** Saber si una empresa merece prioridad y si conviene postular,
antes de invertir tiempo en el proceso.

**Actor.** Usuario, o un agente de IA que investigó la empresa.

**Entradas.** La postulación, y el resultado de cinco verificaciones: si ofrece
planilla o recibo por honorarios, si la modalidad anunciada coincide con la
exigida, si la sede es viable, la reputación de la razón social exacta y si hay
quejas verificables por pagos.

**Flujo principal.**

1. Se abre `chequeo.php` y se elige la postulación.
2. Se responden las cinco señales con `Sí`, `No` o `No dice`.
3. El sistema calcula el veredicto: `postular`, `dudar`, `puente` o `descartar`.
4. Se guarda el chequeo; si ya existía uno para esa postulación, se actualiza.
5. El usuario decide si sube la prioridad, la deja igual o descarta el proceso.

**Resultado esperado.** La empresa queda evaluada con evidencia y un veredicto
comparable. Ni el estado, ni la prioridad, ni la fecha de última actualización
de la postulación cambian por guardar el chequeo.
