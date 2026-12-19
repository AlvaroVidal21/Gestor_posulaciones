# Brief diario de búsqueda laboral

Objetivo: que el software entregue dos veces al día un resumen breve y accionable de la búsqueda laboral: postulaciones, respuestas, contactos de LinkedIn, correo de reclutadores, vacantes nuevas y pendientes urgentes. El usuario lo describió como un brief presidencial: qué pasó, qué importa y qué hacer hoy.

Origen: pedido directo del usuario (L1) y decisiones de alcance (L2).

## Specs

S1. "una vez al día o dos veces al día, uno en la mañana, uno en la noche ... la IA haga una investigación y que en el software vea un resumen". Existen dos briefs diarios, uno de mañana y uno de noche, con hora, período, fuentes consultadas y fecha de generación.

S2. "si los mensajes que se mandaron en LinkedIn, cuál es el estado de los trabajos que se ha postulado ... si hay nuevos trabajos interesantes". El brief incluye: postulaciones nuevas o actualizadas, situación de respuesta, mensajes de contactos, correos relevantes, vacantes nuevas o actualizadas y acciones pendientes.

S3. Decisión del usuario: "Mañana y noche". La generación está programada para las 08:00 y las 20:00 hora de Lima, con recuperación si el equipo estuvo apagado.

S4. Decisión del usuario: "Sí, leer Gmail". El brief puede leer correos nuevos relevantes con el acceso IMAP ya configurado, sin guardar ni mostrar credenciales.

S5. Decisión del usuario: "Sincronización asistida". LinkedIn se sincroniza con la sesión real del agente; PHP no usa credenciales de LinkedIn ni intenta saltarse el inicio de sesión. Cada mensaje sincronizado registra persona, dirección, fecha, resumen y enlace del hilo.

S6. La investigación de vacantes usa el motor existente de búsqueda y `job-search/jobs.json`. La mañana hace investigación profunda; la noche consolida lo ocurrido desde el brief anterior. Si una fuente falla, el brief igual se genera y marca la limitación.

S7. El brief es informativo. No cambia estados, prioridades, fechas de actualización, no postula, no envía mensajes y no contacta a nadie. Las acciones sugeridas requieren decisión humana.

S8. La IA recibe hechos estructurados y fuentes, no instrucciones para inventar. Si un dato no existe, escribe "sin dato" o "fuente no disponible"; no rellena huecos.

S9. Existe una página "Brief" en el menú, con el brief de mañana, el de noche, historial y botón "Generar ahora". También hay un registro persistente de cada generación para auditar qué se consultó.

S10. Convenciones del proyecto: PHP puro, SQLite, Python para el colector, HTML/CSS/Bootstrap, español en código y documentación, sin frameworks nuevos, sin autenticación ni multiusuario, sin sobreingeniería. Las credenciales permanecen fuera de git y nunca se imprimen.

S11. Las bases existentes no se rompen: migraciones idempotentes, respaldo previo, pruebas sobre bases temporales y ninguna modificación destructiva de datos actuales.

S12. Si Codex o una fuente externa no está disponible, el sistema produce un brief local determinista con estado "parcial" y el error visible; no presenta un resumen inventado como completo.

## Tasks

| ID | Tarea | Specs | Commit |
|---|---|---|---|
| T1 | Tablas `briefings` y `personas_interes_mensajes`, migración idempotente y modelo de lectura/escritura | S1, S5, S9, S11 | sin commit (ver L3) |
| T2 | Colector local, Gmail, vacantes y mensajes de LinkedIn; payload estructurado | S2, S4, S5, S6, S8 | sin commit (ver L3) |
| T3 | Generación del resumen con Codex y fallback local determinista | S1, S6, S8, S12 | sin commit (ver L3) |
| T4 | Página `public/briefing.php`, entrada en el menú y generación manual | S1, S9 | sin commit (ver L3) |
| T5 | Timers de systemd para 08:00 y 20:00, instalador y recuperación | S3, S10 | sin commit (ver L3) |
| T6 | Pruebas de modelo, colector, generación, página y timers | S7, S10, S11, S12 | sin commit (ver L3) |
| T7 | Documentación: entidad, reglas, decisión `DEC-016`, caso de uso y estado del proyecto | S5, S8, S10 | sin commit (ver L3) |
| T8 | Verificación integral, revisión independiente y revisión nativa | S7, S11, S12 | sin commit (ver L3) |

## Log

L1. Pedido del usuario, verbatim: "Vale, acá hay una implementación importante dado que se está contactando con gente de LinkedIn o las postulaciones en CompuCrabajo, Boomerang y que una vez al día o dos veces al día, uno en la mañana, uno en la noche, no sé, la IA haga una investigación y que en el software vea un resumen, ¿no? tipo como si fuese un presidente de estado y que le llega un resumen del día, no, si los mensajes que se mandaron en LinkedIn, cuál es el estado de los trabajos que se ha postulado, este, si hay nuevos trabajos interesantes, me dejo entender."

L2. Decisiones del usuario mediante cuestionario:
- Frecuencia: "Mañana y noche".
- LinkedIn: "Sincronización asistida".
- Gmail: "Sí, leer Gmail".

L3. Decisión de no commitear: la rama `master` arrastra cambios en curso ajenos a esta tarea, incluida la feature de marca personal. Se implementa y verifica sin mezclar commits ni afirmar que el árbol está limpio.

L4. Implementación T1-T3 (2026-11-28):
- Tablas `briefings` y `personas_interes_mensajes`, migración idempotente, modelo y puentes CLI.
- Colector local, Gmail, vacantes y resumen Codex con fallback determinista.
- Pruebas: `prueba_briefing.php` 141, `prueba_personas_interes.php` 161, `prueba_briefing_colector.py` 35 tests.
- Migración aplicada con respaldo previo; segunda corrida idempotente.
- un contacto real sincronizado al nuevo registro de mensajes con fecha 27/11/2026 21:22 y URL del hilo.

L5. Implementación T4-T5 (2026-11-28):
- Página `public/briefing.php`, nav "Brief", generación manual en segundo plano y historial con fuentes.
- Timers de usuario instalados y activos: 08:00 y 20:00 America/Lima, `Persistent=true`.
- `systemd-analyze verify` exit 0. Ejecución real de `briefing-noche.service`: `Result=success`, `ExecMainStatus=0`, brief completo.

L6. Pruebas reales (2026-11-28):
- Brief nocturno con IA: estado `completo`; fuentes base_local, jobs.json, Gmail y Codex en `ok`.
- Brief matutino con investigación: estado `completo`; motor de vacantes ejecutado y tres oportunidades TI detectadas (Inetum, Tottus, EY).
- Filtro de vacantes corregido para excluir CAS ajenas a TI y falsos positivos por requisitos.
- Filtro de correo corregido para excluir boletines y extraer HTML a texto legible.
- HTTP `/briefing.php`: 200, sin errores PHP, brief de mañana y noche visibles.

L7. Verificación funcional:
- 13 suites PHP, 0 fallos: 74 + 85 + 141 + 120 + 58 + 45 + 11 + 161 + 41 + 28 + 39 + 20 + 23 = 846 comprobaciones.
- 3 suites Python, 0 fallos: 35 tests del colector + 110 de lector PDF + 26 de ranking sectorial.
- Correo real leído sin imprimir contenido: 17 relevantes, 0 extractos vacíos, 0 marcadores HTML crudos, máximo 300 caracteres.
- Codex por defecto de la cuenta: `gpt-6-luna`; `gpt-6.1-terra` fue descartado porque la cuenta ChatGPT no lo soporta.

L8. Correcciones de la verificación independiente:
- `guardar_briefing.php` envuelve payload y cierre en una transacción; una solicitud rechazada deja la fila byte-idéntica.
- El filtro de correo evalúa exclusiones antes que el remitente; una promoción de `jobalerts-noreply@linkedin.com` ya no entra.
- La página valida `/usr/bin/python3` y `/usr/bin/nohup`, y captura el PID del lanzamiento.
- Se agregaron `prueba_briefing_verificador.py` (8 tests) y `prueba_briefing_puente_estados.php` (7).
- CU numerados sin duplicados: marca personal CU-009, personas CU-010, brief CU-011.

L9. Verificación final:
- 14 suites PHP, 0 fallos: 74 + 92 + 141 + 7 + 120 + 58 + 45 + 11 + 161 + 41 + 28 + 39 + 20 + 23 = 860 comprobaciones.
- 4 suites Python, 0 fallos: 37 tests del colector + 8 del verificador + 110 de lector PDF + 26 de ranking sectorial.
- Lanzamiento con `PATH` vacío sobre copia temporal: HTTP 302, stub ejecutado con `--periodo noche`, 0 errores.
- `systemd-analyze --user verify`: exit 0.

L10. Revisión nativa (2026-11-28):
- Consentimiento del usuario otorgado para el target `sha256:8bcb1747138f8ec232cde4293b660f84dbb1ff4b395eae914aafb3d8360026b6`.
- El proveedor detuvo el START en preflight con `lens_context_budget_exceeded`: 28 archivos y 7.960 líneas mezclan el brief con cambios paralelos del worktree.
- No se creó autoridad de revisión, no hubo mutación y no hay nada que abandonar o reparar. Reintentar el mismo candidato no puede funcionar.
- El proveedor exige dividir el trabajo en commits reviewables más pequeños. No se commiteará sin autorización explícita del usuario.

L11. Decisión humana de cierre (2026-11-28):
- El usuario eligió "Dejarlo sin revisión nativa" ante el bloqueo `lens_context_budget_exceeded`.
- No se crean commits, no se reinicia la revisión y no se afirma aprobación nativa.
- El brief queda entregado con verificación independiente, 860 comprobaciones PHP, 4 suites Python verdes y ejecución real de mañana/noche.
