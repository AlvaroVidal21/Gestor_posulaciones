# Estado del Proyecto

Documento de continuidad: se lee después de `AGENTS.md` y antes de tocar código.
Para hacer tareas en la app sin tocar código, ver `docs/08_guia_agentes.md`.
Todo lo que sigue está verificado contra el código, el esquema real de la base y
`docs/00_contexto.md` a `docs/05_decisiones.md`; esos documentos mandan sobre
este resumen.

## 1. Qué es el proyecto

Gestor personal de postulaciones laborales. El enfoque vigente vive en un solo
lugar: `AGENTS.md` § **Meta laboral vigente (2026-12-14)** — entrar al mundo
financiero desde abajo (cobranzas, back office financiero) y crecer hacia
Fraude, Riesgos y Cumplimiento (SPLAFT), con TI sólo como bonus de eficiencia.
PHP puro + SQLite + HTML/CSS/Bootstrap 5, sin frameworks, sin gestor de
dependencias, sin autenticación, un solo usuario y base en archivo local.
**No es** un CRM empresarial ni multiusuario, y no gestiona becas, cursos ni
certificaciones.

## 2. Cómo se corre

| Objetivo | Comando |
|---|---|
| Servidor local (127.0.0.1:8000) | `bash scripts/iniciar-app.sh` |
| Servidor manual | `php -S 127.0.0.1:8000 -t public/` |
| Detener | `bash scripts/detener-app.sh` |
| Inicializar base | `php database/init.php` |
| Pruebas PHP | `php tests/prueba_*.php` (una por archivo) |
| Dashboard de terminal | `uv run scripts/analytics.py` |

`scripts/iniciar-app.sh` fija `HOST=127.0.0.1` y `PORT=8000`, exige PHP con
`pdo_sqlite`, crea la base con `database/init.php` si falta, escribe el log en
`${XDG_RUNTIME_DIR:-/tmp}/gestor-postulaciones-$(id -u)/servidor.log` y abre el
navegador con `xdg-open`; `scripts/instalar-lanzador.sh` instala el acceso directo.

### Migraciones, en este orden

Todas son idempotentes y aceptan `--estado` para diagnosticar sin modificar,
excepto `migrar_hora.php`. Copiar el `.sqlite` antes; los respaldos
`database/*.sqlite.bak-*` están ignorados por git.

| Orden | Script | Qué hace | Decisión |
|---|---|---|---|
| 1 | `database/init.php` | Ejecuta `schema.sql` completo | DEC-001 |
| 2 | `database/migrar_hora.php` | Fechas a `YYYY-MM-DD HH:MM`; lo previo recibe `00:00` | DEC-005 |
| 3 | `database/migrar_recordatorios.php` | Crea la tabla `recordatorios` | DEC-008 |
| 4 | `database/migrar_prioridad.php` | Agrega `prioridad` a `postulaciones` | DEC-007 |
| 5 | `database/migrar_prioridad_ideal.php` | Agrega `Ideal` al CHECK de prioridad | DEC-017 |
| 6 | `database/migrar_hora_recordatorio.php` | Agrega `hora` a `recordatorios` | DEC-011 |
| 7 | `database/migrar_acciones_estrategicas.php` | Crea `acciones_estrategicas` | DEC-013 |
| 8 | `database/migrar_marcas_ti.php` | Agrega `es_practica` y `es_ti` a `postulaciones` | DEC-014 |
| 9 | `database/migrar_marca_personal.php` | Crea `temas_marca` y `piezas_marca` | DEC-015 |
| 10 | `database/migrar_personas_interes.php` | Crea `personas_interes` | DEC-015 |
| 11 | `database/migrar_briefing.php` | Crea `briefings` y `personas_interes_mensajes` | DEC-016 |
| 12 | `database/migrar_about.php` | Crea `empresas_about` y su índice | DEC-018 |
| 13 | `database/migrar_asistente.php` | Crea `postulaciones_asistidas` | — |
| 14 | `database/migrar_fichas_puesto.php` | Crea `fichas_puesto` | — |
| 15 | `database/migrar_roadmap.php` | Crea `roadmap_progreso` | — |
| 16 | `database/migrar_cuentas.php` | Crea `cuentas` y `boveda_config` | — |
| 17 | `database/migrar_chequeo.php` | Crea `chequeos_empresa` (un chequeo por postulación) | DEC-023 |
| 18 | `database/migrar_cancelacion_recordatorio.php` | Agrega `motivo_cancelacion` a `recordatorios` | DEC-036 |

Son **diecisiete scripts** más `init.php`. El orden entre las migraciones 12 a 16 no
altera el resultado: cada una toca tablas distintas.

## 3. Mapa de archivos

| Carpeta | Para qué sirve |
|---|---|
| `app/` | Lógica PHP reutilizable: conexión, CRUD y reglas de negocio |
| `public/` | Páginas visibles; es el document root del servidor |
| `database/` | `schema.sql`, `init.php`, migraciones y el archivo `.sqlite` |
| `tests/` | Pruebas ejecutables sin framework (PHP y Python) |
| `docs/` | Contexto, modelo, reglas, entidades, casos de uso y decisiones |
| `scripts/` | Arranque/detención, analítica, buscador de vacantes, colector del brief y timers |
| `job-search/` | Datos y herramientas de la búsqueda laboral (CV, perfil, vacantes) |
| `odd/tasks/` | Tareas ODD con specs y log de ejecución |

### `app/`

| Archivo | Contenido |
|---|---|
| `config.php` | `DB_PATH`, zona horaria `America/Lima`, `obtener_conexion()` con PDO y `PRAGMA foreign_keys=ON` |
| `postulacion.php` | CRUD, `calcular_estado()` (>12 días, o >7 con negociación en curso, DEC-037), métricas, búsqueda/filtros, prioridad, marcas TI, formato de fechas y `ordenar_por_importancia()` |
| `seguimiento.php` | Alta y lectura de `seguimientos`, `resolver_situacion()` y `situaciones_postulaciones()` |
| `recordatorio.php` | CRUD de recordatorios, `estado_recordatorio()` y `RECORDATORIO_HORIZONTE_DIAS = 7` |
| `accion_estrategica.php` | CRUD de acciones estratégicas, cambio de estado y `resumen_acciones()` |
| `libreta_marca.php` | Redacción con Codex CLI, preferencias de voz locales y verificación de versiones aprobadas para MCP |
| `marca_personal.php` | CRUD de `temas_marca` y `piezas_marca`, resumen, conteo UTF-8 sin `mbstring` y `ultimas_piezas_validadas()` |
| `ficha_puesto.php` | CRUD de `fichas_puesto`, copia entre postulaciones y generación asistida con OpenCode Go (`opencode-go/deepseek-v4.1-flash`) |
| `roadmap.php` | Autopista única lineal (4 etapas, 17 paradas: Fraude/Riesgos/Cumplimiento/MIS + Bonus TI/IA), fichas de empleabilidad, guía de contenido (5 redes), progreso en SQLite y puente a `temas_marca` |
| `persona_interes.php` | CRUD de contactos de apoyo, filtros, estados, validación de LinkedIn y mensajes sincronizados |
| `briefing.php` | Briefs diarios por fecha/período, historial, fuentes y estados |
| `chequeo.php` | Chequeo de empresa en cinco señales con veredicto calculado (DEC-023) |
| `asistente.php` | Automatización de postulaciones asistidas en portales: órdenes, estados y respuestas guardadas por vacante |
| `boveda.php` | Cifrado de credenciales de portal (AES-256-GCM) con clave derivada; sólo guarda texto cifrado |
| `roadmap_lecciones.php` | Lecciones y contenido asociado a las paradas del roadmap |

### `public/`

| Archivo | Contenido |
|---|---|
| `index.php` | Dashboard: métricas, panel "Prioritarias", aviso de recordatorios, filtros, búsqueda AJAX y tabla ordenada |
| `registrar.php` | Alta de postulación (estado inicial siempre `Postulado`) |
| `editar.php` | Edición; refresca `fecha_ultima_actualizacion`; no reactiva una vencida (DEC-041) |
| `eliminar.php` | Confirmación GET + borrado por POST |
| `vencidas.php` | Postulaciones con estado real `Vencido` |
| `negociaciones.php` | Tablero con las negociaciones vivas por etapa y cuándo vencen; vencidas y cerradas, historial y registro de avances en ventanas (DEC-034, DEC-038) |
| `recordatorios.php` | Alta, completar, cancelar, reabrir y eliminar recordatorios |
| `acciones.php` | Listado, alta, cambio de estado, edición y borrado de acciones |
| `marca_personal.php` | Mesa de escritura: ideas, textos por publicar y publicadas en una pantalla (DEC-035) |
| `ficha.php` | Chuleta rápida de preparación por postulación (qué hace, conceptos clave, buenas prácticas y generación con OpenCode Go) |
| `roadmap.php` | Autopista única lineal (17 paradas con Objetivo, Entregable y Venta laboral) + guía de contenido por red social |
| `personas.php` | Contactos de apoyo: alta, edición, estados, filtros y LinkedIn |
| `briefing.php` | Brief de mañana/noche, historial, fuentes y generación manual |
| `chequeo.php` | Formulario de las cinco señales, veredicto derivado y listado por veredicto |
| `asistente.php` | Cola de postulaciones asistidas: órdenes por estado, respuestas y enlace a la postulación creada |
| `cuentas.php` | Cuentas de portales y cursos: abrir, copiar usuario y clave, editar. Lee y guarda en `job-search/credenciales-portales.md` (DEC-033) |
| `buscar.php` | Encola búsquedas en `busquedas` y lanza `scripts/buscar_vacantes.py` (criterios en `job-search/strategy.md`, IA aislada con `bwrap`, DEC-039) |
| `vacantes.php` | Lee y actualiza `job-search/jobs.json`; lo no comprobado en 14 días sale «Por verificar» |
| `_header.php` | `<head>`, navbar y conmutador de tema |
| `_footer.php` | Cierre de layout, JS de Bootstrap, toggle de tema y aviso flotante |
| `_recordatorio_flotante.php` | Burbuja de recordatorios y toma de pantalla en la fecha |
| `assets/css/app.css` | Estilos propios sobre variables (claro/oscuro) |

## 4. Esquema de base actual

Verificado con `sqlite3 database/gestor_postulaciones.sqlite ".schema"` y
`PRAGMA table_info(<tabla>)`. Son **diecisiete tablas**.

**`postulaciones`** (12): `id` INTEGER PK · `empresa` TEXT NOT NULL · `puesto` TEXT NOT NULL · `plataforma` TEXT NOT NULL · `url_oferta` TEXT ·
`fecha_postulacion` TEXT NOT NULL (`YYYY-MM-DD HH:MM`) · `fecha_ultima_actualizacion` TEXT NOT NULL (`YYYY-MM-DD HH:MM`) · `estado` TEXT NOT NULL CHECK (`Postulado`,`Rechazado`) · `notas` TEXT ·
`prioridad` TEXT NOT NULL DEFAULT `Normal` CHECK (`Ideal`,`Alta`,`Media`,`Normal`) † · `es_practica` INTEGER NOT NULL DEFAULT 0 CHECK (0,1) ‡ · `es_ti` igual que `es_practica` ‡.

**`seguimientos`** (10): `id` INTEGER PK · `postulacion_id` INTEGER FK → `postulaciones(id)` `ON DELETE CASCADE`, nullable · `empresa` TEXT · `puesto` TEXT ·
`fecha` TEXT NOT NULL ISO `YYYY-MM-DD HH:MM:SS` · `medio` TEXT CHECK (`whatsapp`,`llamada`,`correo`,`portal`,`presencial`) · `contacto` TEXT ·
`tipo` TEXT CHECK (`contacto`,`entrevista`,`condiciones`,`oferta`,`cierre`) · `resultado` TEXT CHECK (`pendiente`,`interesado`,`sin_respuesta`,`descartado`,`aceptado`) · `detalle` TEXT.
CHECK de tabla: `postulacion_id IS NOT NULL OR empresa IS NOT NULL`.

**`recordatorios`** (11, con `motivo_cancelacion`): `id` INTEGER PK · `titulo` TEXT NOT NULL · `entidad` TEXT · `puesto` TEXT · `url` TEXT · `fecha` TEXT NOT NULL (`YYYY-MM-DD`) · `postulacion_id` INTEGER FK → `postulaciones(id)` `ON DELETE SET NULL` · `notas` TEXT · `hecho` INTEGER NOT NULL DEFAULT 0 CHECK (0,1) · `hora` TEXT § (`HH:MM`, 24 h; NULL = todo el día).

**`busquedas`** (9): `id` INTEGER PK · `tipo` TEXT NOT NULL · `consulta` TEXT NOT NULL · `estado` TEXT NOT NULL · `detalle` TEXT NOT NULL DEFAULT `''` · `resultado` TEXT · `creada` TEXT NOT NULL · `finalizada` TEXT · `modelo` TEXT. No está en `schema.sql`: la crea `public/buscar.php` con `CREATE TABLE IF NOT EXISTS`, y agrega `modelo` con `ALTER TABLE` si falta; `database/init.php` no la genera.

**`acciones_estrategicas`** (13): `id` INTEGER PK · `titulo` TEXT NOT NULL · `detalle` TEXT ·
`categoria` TEXT NOT NULL DEFAULT `certificacion` CHECK (`certificacion`,`formacion`,`experiencia`,`red`,`documento`,`otro`) ·
`frente` TEXT NOT NULL DEFAULT `transversal` CHECK (`banca_finanzas`,`datos_desarrollo`,`sector_publico`,`mineria`,`transversal`) ·
`estado` TEXT NOT NULL DEFAULT `pendiente` CHECK (`pendiente`,`en_curso`,`hecha`,`descartada`) · `prioridad` TEXT NOT NULL DEFAULT `Media` CHECK (`Alta`,`Media`,`Normal`) ·
`fecha_objetivo` TEXT (`YYYY-MM-DD`, NULL = sin fecha) · `enlace` TEXT · `notas` TEXT · `creada` TEXT NOT NULL · `actualizada` TEXT NOT NULL · `completada` TEXT (NULL si no está hecha).

**`temas_marca`** (8): `id` INTEGER PK · `titulo` TEXT NOT NULL · `storytelling` TEXT NOT NULL DEFAULT `estado_a_privado` CHECK (`estado_a_privado`,`practicas`,`transversal`) · `idea` TEXT · `angulo` TEXT · `estado` TEXT NOT NULL DEFAULT `idea` CHECK (`idea`,`en_curso`,`archivado`) · `creada` TEXT NOT NULL · `actualizada` TEXT NOT NULL.

**`piezas_marca`** (13): `id` INTEGER PK · `tema_id` INTEGER NOT NULL FK → `temas_marca(id)` `ON DELETE CASCADE` · `red` TEXT NOT NULL CHECK (`x`,`linkedin`,`tiktok`) · `formato` TEXT NOT NULL DEFAULT `post` CHECK (`post`,`hilo`,`guion_video`) · `borrador` TEXT · `imagen_tipo` TEXT NOT NULL DEFAULT `ninguna` CHECK (`ninguna`,`captura`,`pinterest`,`generada`) · `imagen_ref` TEXT · `estado` TEXT NOT NULL DEFAULT `borrador` CHECK (`borrador`,`aprobado`,`publicado`,`descartado`) · `url_publicada` TEXT · `publicada_en` TEXT (NULL si no está publicada) · `notas` TEXT · `creada` TEXT NOT NULL · `actualizada` TEXT NOT NULL.

**`personas_interes`** (11): `id` INTEGER PK · `nombre` TEXT NOT NULL · `cargo` TEXT · `empresa` TEXT · `area` TEXT · `linkedin_url` TEXT ·
`prioridad` TEXT NOT NULL DEFAULT `Normal` CHECK (`Alta`,`Media`,`Normal`) · `estado` TEXT NOT NULL DEFAULT `pendiente` CHECK (`pendiente`,`contactada`,`respondio`,`recomendo`,`descartada`) ·
`notas` TEXT · `creada` TEXT NOT NULL · `actualizada` TEXT NOT NULL. La URL de LinkedIn se valida en PHP (HTTP/HTTPS y dominio linkedin.com).

**`briefings`** (11): `id` INTEGER PK · `fecha` TEXT NOT NULL · `periodo` TEXT NOT NULL CHECK (`manana`,`noche`) · `estado` TEXT NOT NULL DEFAULT `pendiente` CHECK (`pendiente`,`en_curso`,`completo`,`parcial`,`error`) · `resumen` TEXT · `datos_json` TEXT · `fuentes_json` TEXT · `error` TEXT · `creada` TEXT NOT NULL · `actualizada` TEXT NOT NULL · `finalizada` TEXT. UNIQUE (`fecha`,`periodo`).

**`empresas_about`** (17): `id` INTEGER PK · `postulacion_id` INTEGER FK → `postulaciones(id)` `ON DELETE SET NULL` · `empresa_clave` TEXT NOT NULL · `empresa_texto` TEXT NOT NULL · `puesto` TEXT NOT NULL DEFAULT `''` · `alcance` TEXT CHECK (`empresa`,`empresa_puesto`) · `profundidad` TEXT CHECK (`rapida`,`profunda`) · `prioridad` TEXT CHECK (`Alta`,`Ideal`) · `version` INTEGER NOT NULL · `estado` TEXT CHECK (`en_curso`,`completo`,`parcial`,`error`) · `contenido_md` TEXT · `datos_json` TEXT · `fuentes_json` TEXT · `modelo` TEXT · `error` TEXT · `creada` TEXT NOT NULL · `actualizada` TEXT NOT NULL · `finalizada` TEXT. UNIQUE (`empresa_clave`,`puesto`,`version`).

**`personas_interes_mensajes`** (9): `id` INTEGER PK · `persona_id` INTEGER NOT NULL FK → `personas_interes(id)` `ON DELETE CASCADE` · `fecha` TEXT NOT NULL · `direccion` TEXT NOT NULL CHECK (`enviado`,`recibido`) · `resumen` TEXT NOT NULL · `url_hilo` TEXT · `sincronizado_en` TEXT NOT NULL · `creada` TEXT NOT NULL · `clave` TEXT NOT NULL UNIQUE.

**`fichas_puesto`** (9): `id` INTEGER PK · `postulacion_id` INTEGER FK → `postulaciones(id)` · `resumen_rol` TEXT · `conceptos_clave` TEXT · `que_hacer` TEXT · `preguntas_clave` TEXT · `generada_por` TEXT · `creada` TEXT · `actualizada` TEXT. Chuleta de preparación por postulación (DEC-012 del roadmap de empleabilidad).

**`postulaciones_asistidas`** (11): `id` INTEGER PK · `vacante_id` TEXT · `url` TEXT · `empresa` TEXT · `puesto` TEXT · `plataforma` TEXT · `estado` TEXT · `respuestas_json` TEXT · `notas` TEXT · `postulacion_id` INTEGER FK → `postulaciones(id)` · `creada` TEXT · `actualizada` TEXT. Cola de la automatización de postulaciones en portales.

**`cuentas`** (10): `id` INTEGER PK · `portal` TEXT · `url` TEXT · `usuario` TEXT · `notas` TEXT · `secreto_cifrado` BLOB · `iv` BLOB · `tag` BLOB · `creada` TEXT · `actualizada` TEXT. El secreto **nunca** se guarda en claro ni se muestra en la interfaz.

**`boveda_config`** (5): `id` INTEGER PK · `sal` TEXT · `verificador` TEXT · `iteraciones` INTEGER · `creada` TEXT. Parámetros de derivación de la clave maestra.

**`roadmap_progreso`** (5): `hito_clave` TEXT PK · `estado` TEXT · `notas` TEXT · `actualizada` TEXT · `subpuntos_json` TEXT. Avance de las 17 paradas del roadmap de empleabilidad.

† `migrar_prioridad.php` · ‡ `migrar_marcas_ti.php` · § `migrar_hora_recordatorio.php`.
El resto proviene de `schema.sql`, salvo en `busquedas`. `init.php` usa `CREATE TABLE IF NOT EXISTS`: no altera bases existentes, que necesitan las migraciones de la sección 2.

## 5. Reglas de negocio vigentes (`docs/02_reglas_negocio.md`)

1. Una postulación se considera vencida cuando pasaron **más de 12 días** desde que se postuló o desde el último movimiento, lo más reciente (DEC-024). Con negociación en curso son **más de 7 días** (DEC-037). Editar no reinicia el plazo (DEC-041). Las listas muestran «Vence en N días» (DEC-040).
2. Toda postulación registra fecha **y hora** de postulación.
3. Toda modificación actualiza fecha y hora de última actualización.
4. Todo estado almacenado es válido: `Postulado` o `Rechazado`; `Vencido` es calculado y nunca se guarda.
5. Una postulación `Postulado` pasa a `Vencido` al cumplirse el plazo de la regla 1.
6. Una postulación `Vencido` vuelve a `Postulado` si recibe una actualización.
7. La prioridad es manual (`Ideal`, `Alta`, `Media`, `Normal`), no altera estado ni vencimiento y no renueva `fecha_ultima_actualizacion`.
8. Un recordatorio tiene fecha y estado calculado (`vencido`, `hoy`, `proximo` dentro de 7 días, `pendiente`, `hecho`, `cancelado`); no cambia el estado de ninguna postulación.
9. La situación de respuesta se calcula del último seguimiento y nunca se guarda; precedencia: `Cerrado`, `En negociación`, `Entrevista`, `Respondió`, `Sin respuesta`.
10. El dashboard ordena al leer, sin guardar: abiertas antes que cerradas, luego prioridad, luego movimiento en la conversación, luego actualización más reciente.

## 6. Índice de decisiones (`docs/05_decisiones.md`)

| ID | Decisión | Por qué |
|---|---|---|
| DEC-001 | SQLite como base | Simplicidad y usuario único |
| DEC-002 | Empresa es atributo de Postulación | Evita una entidad sin vida propia |
| DEC-003 | `Vencido` se calcula, no se almacena | Un solo dato de verdad: la última actualización |
| DEC-004 | Dashboard con métricas generales | Visión rápida del proceso |
| DEC-005 | Fechas con hora (`YYYY-MM-DD HH:MM`) | Orden real entre postulaciones del mismo día |
| DEC-006 | Historial de negociación en tabla `seguimientos` | Saber en qué quedó cada conversación sin tocar el estado |
| DEC-007 | Prioridad manual (`Ideal`/`Alta`/`Media`/`Normal`) | La fecha mide actividad, no interés |
| DEC-008 | Recordatorios con fecha | Las convocatorias que aún no abrieron no tenían dónde vivir |
| DEC-009 | Situación de respuesta calculada (no almacenada) | Ver el avance sin abrir Negociaciones |
| DEC-010 | Tema claro/oscuro con variables de Bootstrap | Trabajar de noche sin duplicar CSS |
| DEC-011 | Hora opcional en recordatorios | La mayoría son de todo el día y la hora no era ordenable en el título |
| DEC-012 | Orden por importancia y filas cerradas en rojo | Separar lo que pide acción de lo ya cerrado |
| DEC-013 | `acciones_estrategicas` como entidad propia | Una certificación no es postulación ni recordatorio |
| DEC-014 | Marcas `es_practica` y `es_ti` | Saber de un vistazo qué es cada aviso, sin adivinar por texto |
| DEC-015 | Marca personal (`temas_marca` + `piezas_marca` + `docs/marca_voz.md`) | Bitácora editorial por red social (X, LinkedIn, futuro TikTok) con puerta humana y voz propia |
| DEC-015 | `personas_interes` como entidad propia | Guardar contactos que dan consejo o referencias sin confundirlos con postulaciones |
| DEC-016 | Brief diario con fuentes y fallback | Resumir postulaciones, contactos, Gmail y vacantes sin mutar datos |
| DEC-017 | Prioridad `Ideal` | Perseguir procesos clave con seguimiento activo |
| DEC-018 | About de empresa versionado, estilo entrevista | Llegar a la entrevista sabiendo qué es la empresa, sin leer un informe |
| DEC-019 | Postulaciones asistidas por IA con confirmación humana del envío | Ver `05_decisiones.md` |
| DEC-020 | Ficha conceptual del puesto (chuleta de llamada) | Ver `05_decisiones.md` |
| DEC-021 | Roadmap de aprendizaje y contenido (3 rutas + progreso en SQLite) | Ver `05_decisiones.md` |
| DEC-022 | Bóveda de cuentas y contraseñas cifradas | Ver `05_decisiones.md` |
| DEC-023 | Chequeo rápido de empresa antes de priorizar | Ver `05_decisiones.md` |
| DEC-024 | Vencimiento a los 12 días | Ver `05_decisiones.md` |
| DEC-025 | Personas de interés en grilla compacta y drawer lateral | Ver `05_decisiones.md` |
| DEC-026 | Ventanas flotantes apilables como patrón de toda la interfaz | Ver `05_decisiones.md` |
| DEC-027 | Dashboard como panel de control de una pantalla | Ver `05_decisiones.md` |
| DEC-028 | Acciones como plan de trabajo con foco y carriles | Ver `05_decisiones.md` |
| DEC-029 | Brief como portada de lectura de un minuto | Ver `05_decisiones.md` |
| DEC-030 | Roadmap como parada actual y mapa de la ruta | Ver `05_decisiones.md` |
| DEC-031 | About como chuleta de entrevista en una pantalla | Ver `05_decisiones.md` |
| DEC-032 | Chequeo y Asistidas salen del menú | Ver `05_decisiones.md` |
| DEC-033 | Cuentas sin frase maestra, sobre el archivo local | Ver `05_decisiones.md` |
| DEC-034 | Menú con lo que se usa y Negociaciones como tablero por etapas | Ver `05_decisiones.md` |
| DEC-035 | Marca personal como mesa de escritura | Ver `05_decisiones.md` |
| DEC-036 | Cancelar un recordatorio desde el aviso | Ver `05_decisiones.md` |
| DEC-037 | 7 días con negociación en curso y Dashboard sin vencidas | Ver `05_decisiones.md` |
| DEC-038 | Negociaciones muestra solo las vivas y cuándo vencen | Ver `05_decisiones.md` |
| DEC-039 | El buscador sigue la meta laboral y no ve datos personales | Ver `05_decisiones.md` |
| DEC-040 | Las listas dicen cuándo vence cada postulación | Ver `05_decisiones.md` |
| DEC-041 | Solo los movimientos reinician el plazo de vencimiento | Ver `05_decisiones.md` |
| DEC-042 | Un solo perfil vigente y guía para agentes | Ver `05_decisiones.md` |

## 7. Estado actual

**Interfaz (DEC-025, DEC-026, 2026-12-19):** el patrón de ventanas flotantes apilables
(`public/assets/css/ventanas.css`, `public/assets/js/ventanas.js`) está migrado
en `personas.php`, en `index.php` (panel de control de una pantalla, DEC-027)
en `acciones.php` (plan de trabajo, DEC-028), en `briefing.php` (portada de lectura, DEC-029),
en `roadmap.php` (parada actual y mapa, DEC-030), en `about.php` (chuleta de entrevista, DEC-031)
y en `cuentas.php` (abrir y copiar, sobre el archivo local, DEC-033) y en `negociaciones.php`
(tablero por etapas, DEC-034) y en `marca_personal.php` (mesa de escritura, DEC-035). Todo el menú está migrado. Fuera del menú por falta de uso, sin migrar ni borrar:
`buscar.php`, `vacantes.php`, `vencidas.php` y `recordatorios.php` (DEC-034). `chequeo.php` y `asistente.php` salieron del menú (DEC-032): no se migran, y el veredicto
del chequeo se ve en el detalle de la postulación. Corregido el 2026-12-19: si la PC enciende tarde, los dos timers del Brief corren
a la vez y cada uno tomaba al otro como brief anterior (ventana de 0 minutos); ahora
`calcular_ventana()` solo usa briefs terminados con resumen. Pendiente también: auditar qué secciones salen de pantalla por servir solo a agentes.

**Commiteado en `master`** (cabeza `254e9ce`): dashboard con panel de prioridades
y actividad (`5bb568d`), fichas del sector público y lector de PDF (`7845641`),
jerarquía visual (`e95bfc8`), vencimiento unificado a 15 días (`3b2635c`),
prioridad manual (`c265507`) y negociaciones con buscador de vacantes
(`11e9b33`).

**Commits del 2026-12-19:** todo lo que solo estaba en el árbol de trabajo quedó en `master`, desde la rama
`feature/interfaz-y-seguimiento`. Leer `git status` y `git log` para el estado real. El repositorio de GitHub es
**público**: antes de un commit, revisar que no entren datos personales ni de terceros. `job-search/correos/`,
`job-search/archivo/` y el anexo operativo están ignorados por eso.

**Terminado y funcionando, con evidencia (medido el 2026-12-07):**

- **24 suites PHP**: 22 pasan con **1,848 comprobaciones** y 2 fallan
  (`prueba_asistente`, 5 de 65; `prueba_recordatorios`, 7 de 39), ambas
  sobre bases temporales: son defectos del código sin commitear, no de los
  datos. Las nuevas del chequeo de empresa: `chequeo` (86),
  `chequeo_pagina` (61) y `chequeo_puente` (39).
- **5 suites Python**, todas en verde: `prueba_leer_pdf` (110),
  `prueba_briefing_colector` (48), `prueba_about_generador` (31),
  `prueba_rank_sector` (26) y `prueba_briefing_verificador` (8).
- Con el servidor en `127.0.0.1:8000` responden 200: `/`, `index.php`,
  `registrar.php`, `editar.php?id=81`, `eliminar.php?id=81`, `vencidas.php`,
  `negociaciones.php`, `recordatorios.php`, `acciones.php`, `personas.php`,
  `briefing.php`, `buscar.php`, `vacantes.php`, `asistente.php`, `cuentas.php`,
  `ficha.php?id=81`, `roadmap.php`, `marca_personal.php`, `about.php?id=81` y
  `chequeo.php?id=34`.
  Redirigen con 302: `about.php` sin `id` y `editar.php` sin `id`.
- Datos de la base al 2026-12-14 (consultar la base para el dato de hoy): **76 postulaciones**, 28 seguimientos,
  20 recordatorios, 21 briefings, 19 acciones estratégicas (al 2026-12-14), 6 about de empresa,
  4 búsquedas, 4 piezas de marca, 2 temas de marca, 1 persona de interés y
  1 mensaje sincronizado.

**Orden vigente de las acciones estratégicas (2026-12-14):** se reordenó el
contenido, sin tocar esquema ni reglas. En código cambió sólo el desempate del
listado: a igual prioridad y fecha, por título, para que se lean en orden los pasos.
Sólo esos cinco pasos quedan en prioridad `Alta`. La secuencia de aprendizaje es:
simulador de casos (FraudOps Sim) → normas SBS → matemática financiera en Excel
→ caso SQL + Pandas → tablero en Power BI. Los cursos del sector público quedan
en prioridad `Media` o `Normal` porque no son la ruta principal. **Plazo fijado
por el usuario: los cinco pasos concluidos antes del 25/12/2026, sin fechas por
paso** (rechazó un calendario que llegaba a febrero por lento). Una acción pasa a `en_curso` sólo cuando
el usuario dice que la empezó; conviene no tener más de dos a la vez.
Los pasos 4 y 5 ya tienen datos inventados y guía en
`job-search/evidencia/caso-fraude-cartera/`. Las consultas y el tablero los hace
el usuario: no resolvérselos salvo que lo pida.

**Pendiente o desalineado:**

- Al 2026-12-19 todas las suites PHP pasan (`prueba_asistente` y `prueba_recordatorios`
  corregidas; la segunda usaba una fecha fija que caducó).
- **Buscador de vacantes (DEC-039):** la IA externa solo recibe los archivos de `ARCHIVOS_PARA_LA_IA`. No
  añadir ahí `profile.md`, `ledger.md` ni credenciales, ni poner datos personales en `strategy.md`.
- `busquedas` no está en `schema.sql`, así que una base recién inicializada no
  tiene esa tabla hasta que alguien abra `buscar.php`. Lo mismo vale para las
  tablas creadas sólo por migración (`empresas_about`, `fichas_puesto`,
  `postulaciones_asistidas`, `cuentas`, `boveda_config`, `roadmap_progreso`).
- `README.md` describe solo la estructura original de postulaciones: no menciona
  recordatorios, acciones, negociaciones, marcas, briefs, about, asistente,
  bóveda ni fichas.
- `post.md` (texto de portafolio) todavía dice que el vencimiento es a los 7
  días; la regla vigente es la Regla 1 (12 días, o 7 con negociación).
- El aviso de recordatorios solo aparece al abrir la app: no hay cron ni
  notificaciones externas (DEC-008).
- Los briefs sí tienen timers de usuario: 08:00 y 20:00 America/Lima, con
  `Persistent=true`. Se instalan con `scripts/instalar_briefing.sh`.
- **Las variantes de CV viven fuera del repositorio** (`job-search/cv/` está
  ignorado). Solo cuatro se envían: `C3`, `RIESGO`, `BACKOFFICE` y `COFIDE`; los demás son históricos (DEC-042). El
  registro y la regla de elección están en `job-search/cv/registro-cv.md`.
- El backlog formal vive en `odd/tasks/` (`fecha-hora-postulacion.md`,
  `sector-publico-pdf-ocr.md`, `acciones-estrategicas.md`, `personas-interes.md`,
  `brief-diario.md`, `about-empresas.md`, `prioridad-ideal.md`); no hay un
  documento de roadmap de producto.

## 8. Trampas conocidas del entorno

- **No hay `mbstring`** en este PHP (verificado con `php -m`). Para recortar o
  comparar texto se usa `substr` o regex con modificador `/u`, nunca `mb_*`; ver
  la normalización en
  `app/seguimiento.php`.
- **`job-search/` está parcialmente ignorado**: `.gitignore` excluye
  `job-search/profile.md`, `job-search/ledger.md`, `job-search/cv/`,
  `job-search/.mail.env`, `job-search/credenciales*.md`,
  `job-search/resultados_*.xlsx` y `job-search/__pycache__/`. Son datos
  personales y credenciales: no se versionan ni se copian a respuestas.
- **Credenciales de portales**: viven en `job-search/credenciales-portales.md`
  (permisos `600`, ignorado por git). Se leen para entrar al portal y no se
  imprimen ni se copian a otro lado. La bóveda cifrada (`cuentas` +
  `boveda_config`) existe y funciona, pero **exige frase maestra**: sin ella la
  cuenta se puede guardar y no se puede volver a leer (`boveda_verificar_frase('')`
  devuelve `false`). No configurarla sin pedido explícito.
- **Descargas**: la carpeta real del usuario es `/home/alva/Descargas`, no
  `~/Downloads` (documentado en `job-search/cv/registro-cv.md`).
- **PDF del CV**: se generan con `python-docx` (scripts `build_cv*.py`) y se
  convierten con `soffice --headless --convert-to pdf --outdir . archivo.docx`.
- **Dos formatos de fecha distintos, y confundirlos rompe una prueba.**
  `postulaciones.fecha_postulacion` y `fecha_ultima_actualizacion` guardan
  `YYYY-MM-DD HH:MM` (16 caracteres); `seguimientos.fecha` guarda
  `YYYY-MM-DD HH:MM:SS` (19). Un `UPDATE` manual con segundos en `postulaciones`
  hace fallar `prueba_fecha_hora`, que recorre la base real. Para fechas
  manuales, usar siempre las funciones de `app/postulacion.php`.
- **Zona horaria**: `America/Lima` fijada en `app/config.php`; no confiar en el default de PHP.
- **La base es un archivo local** ignorado por git: cada máquina necesita `php database/init.php` y las migraciones.

## 9. Cómo trabajar acá

- Código, comentarios, mensajes y documentación en español.
- Sin frameworks ni dependencias nuevas sin autorización explícita del usuario.
- Cambios pequeños y verificables; no implementar funcionalidades grandes de golpe.
- Una prueba por regla o comportamiento nuevo en `tests/prueba_*.php`, sobre copias temporales (`sys_get_temp_dir()`); ninguna escribe en la base real.
- Leer `docs/02_reglas_negocio.md` y `docs/03_entidades.md` antes de modificar:
  mandan sobre cualquier resumen.
- Commits en Conventional Commits y en español (`feat:`, `fix:`, `docs:`,
  `style:`, `chore:`).
- Toda decisión nueva se documenta como `DEC-0NN` en `docs/05_decisiones.md` con contexto, decisión, alternativas descartadas y consecuencias.
- Una entidad nueva exige justificación explícita (`AGENTS.md`), como ocurrió con
  `acciones_estrategicas` en DEC-013.
- Si una tarea es ambigua, preguntar antes de tocar código.

## 10. Glosario

**Estado almacenado vs. estado real.** `postulaciones.estado` solo acepta
`Postulado` o `Rechazado` (CHECK). El estado real se calcula al leer con
`calcular_estado()`: `Rechazado` se respeta; `Postulado` con el plazo de la
regla 1 cumplido se muestra como `Vencido`; el resto queda
`Postulado`, y `Vencido` nunca se guarda (DEC-003).

| Concepto | Valores |
|---|---|
| Estado almacenado | `Postulado`, `Rechazado` |
| Estado real | `Postulado`, `Vencido`, `Rechazado` |
| Prioridad | `Ideal`, `Alta`, `Media`, `Normal` (manual; por defecto `Normal`) |
| Marcas de postulación | `es_practica` 0/1, `es_ti` 0/1 (independientes) |
| Medio de seguimiento | `whatsapp`, `llamada`, `correo`, `portal`, `presencial` |
| Tipo de seguimiento | `contacto`, `entrevista`, `condiciones`, `oferta`, `cierre` |
| Resultado de seguimiento | `pendiente`, `interesado`, `sin_respuesta`, `descartado`, `aceptado` |
| Situación calculada | `Sin respuesta`, `Respondió`, `Entrevista`, `En negociación`, `Cerrado` |
| Estado de recordatorio (calculado) | `vencido`, `hoy`, `proximo` (≤7 días), `pendiente`, `hecho`, `cancelado` |
| Estado de acción (almacenado) | `pendiente`, `en_curso`, `hecha`, `descartada` |
| Estado de about de empresa | `en_curso`, `completo`, `parcial`, `error` |
| Estado de briefing | `pendiente`, `en_curso`, `completo`, `parcial`, `error` |
| Profundidad de about | `rapida` (prioridad Alta), `profunda` (prioridad Ideal) |
| Estado de persona de interés | `pendiente`, `contactada`, `respondio`, `recomendo`, `descartada` |
| Categoría de acción | `certificacion`, `formacion`, `experiencia`, `red`, `documento`, `otro` |
| Frente de búsqueda | `banca_finanzas`, `datos_desarrollo`, `sector_publico`, `mineria`, `transversal` |

Una postulación puede estar `Postulado` y a la vez tener una negociación
`descartado` o `interesado`: el estado dice si el proceso sigue vigente por la
regla de los 12 días; la situación dice en qué quedó la conversación. Ni el
seguimiento ni el recordatorio renuevan `fecha_ultima_actualizacion`.

**Prioridad e idoneidad.** La prioridad mide cuánto interesa el puesto, no qué
tan lejos queda. Una vacante fuera del radio geográfico puede ser `Ideal` si el
rol es de la ruta principal: la distancia se negocia en entrevista, no degrada
la prioridad (caso BTG Pactual, postulación 81, San Isidro presencial). Registrar
el motivo en `notas` evita que otro agente "corrija" esa decisión.
