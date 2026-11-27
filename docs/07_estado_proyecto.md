# Estado del Proyecto

Documento de continuidad: se lee después de `AGENTS.md` y antes de tocar código.
Todo lo que sigue está verificado contra el código, el esquema real de la base y
`docs/00_contexto.md` a `docs/05_decisiones.md`; esos documentos mandan sobre
este resumen.

## 1. Qué es el proyecto

Gestor personal de postulaciones laborales para la búsqueda de prácticas y
puestos junior en TI: registra cada postulación, su estado y su seguimiento.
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
| 5 | `database/migrar_hora_recordatorio.php` | Agrega `hora` a `recordatorios` | DEC-011 |
| 6 | `database/migrar_acciones_estrategicas.php` | Crea `acciones_estrategicas` | DEC-013 |
| 7 | `database/migrar_marcas_ti.php` | Agrega `es_practica` y `es_ti` a `postulaciones` | DEC-014 |

## 3. Mapa de archivos

| Carpeta | Para qué sirve |
|---|---|
| `app/` | Lógica PHP reutilizable: conexión, CRUD y reglas de negocio |
| `public/` | Páginas visibles; es el document root del servidor |
| `database/` | `schema.sql`, `init.php`, migraciones y el archivo `.sqlite` |
| `tests/` | Pruebas ejecutables sin framework (PHP y Python) |
| `docs/` | Contexto, modelo, reglas, entidades, casos de uso y decisiones |
| `scripts/` | Arranque/detención, analítica y buscador de vacantes |
| `job-search/` | Datos y herramientas de la búsqueda laboral (CV, perfil, vacantes) |
| `odd/tasks/` | Tareas ODD con specs y log de ejecución |

### `app/`

| Archivo | Contenido |
|---|---|
| `config.php` | `DB_PATH`, zona horaria `America/Lima`, `obtener_conexion()` con PDO y `PRAGMA foreign_keys=ON` |
| `postulacion.php` | CRUD, `calcular_estado()` (>15 días), métricas, búsqueda/filtros, prioridad, marcas TI, formato de fechas y `ordenar_por_importancia()` |
| `seguimiento.php` | Alta y lectura de `seguimientos`, `resolver_situacion()` y `situaciones_postulaciones()` |
| `recordatorio.php` | CRUD de recordatorios, `estado_recordatorio()` y `RECORDATORIO_HORIZONTE_DIAS = 7` |
| `accion_estrategica.php` | CRUD de acciones estratégicas, cambio de estado y `resumen_acciones()` |

### `public/`

| Archivo | Contenido |
|---|---|
| `index.php` | Dashboard: métricas, panel "Prioritarias", aviso de recordatorios, filtros, búsqueda AJAX y tabla ordenada |
| `registrar.php` | Alta de postulación (estado inicial siempre `Postulado`) |
| `editar.php` | Edición; refresca `fecha_ultima_actualizacion` y reactiva una vencida |
| `eliminar.php` | Confirmación GET + borrado por POST |
| `vencidas.php` | Postulaciones con estado real `Vencido` |
| `negociaciones.php` | Línea de tiempo por empresa y alta de seguimientos |
| `recordatorios.php` | Alta, completar, reabrir y eliminar recordatorios |
| `acciones.php` | Listado, alta, cambio de estado, edición y borrado de acciones |
| `buscar.php` | Encola búsquedas en `busquedas` y lanza `scripts/buscar_vacantes.py` |
| `vacantes.php` | Lee y actualiza `job-search/jobs.json` |
| `_header.php` | `<head>`, navbar y conmutador de tema |
| `_footer.php` | Cierre de layout, JS de Bootstrap, toggle de tema y aviso flotante |
| `_recordatorio_flotante.php` | Burbuja de recordatorios y toma de pantalla en la fecha |
| `assets/css/app.css` | Estilos propios sobre variables (claro/oscuro) |

## 4. Esquema de base actual

Verificado con `sqlite3 database/gestor_postulaciones.sqlite ".schema"` y
`PRAGMA table_info(<tabla>)`. Son cinco tablas.

**`postulaciones`** (12): `id` INTEGER PK · `empresa` TEXT NOT NULL · `puesto` TEXT NOT NULL · `plataforma` TEXT NOT NULL · `url_oferta` TEXT ·
`fecha_postulacion` TEXT NOT NULL (`YYYY-MM-DD HH:MM`) · `fecha_ultima_actualizacion` TEXT NOT NULL (`YYYY-MM-DD HH:MM`) · `estado` TEXT NOT NULL CHECK (`Postulado`,`Rechazado`) · `notas` TEXT ·
`prioridad` TEXT NOT NULL DEFAULT `Normal` CHECK (`Alta`,`Media`,`Normal`) † · `es_practica` INTEGER NOT NULL DEFAULT 0 CHECK (0,1) ‡ · `es_ti` igual que `es_practica` ‡.

**`seguimientos`** (10): `id` INTEGER PK · `postulacion_id` INTEGER FK → `postulaciones(id)` `ON DELETE CASCADE`, nullable · `empresa` TEXT · `puesto` TEXT ·
`fecha` TEXT NOT NULL ISO `YYYY-MM-DD HH:MM:SS` · `medio` TEXT CHECK (`whatsapp`,`llamada`,`correo`,`portal`,`presencial`) · `contacto` TEXT ·
`tipo` TEXT CHECK (`contacto`,`entrevista`,`condiciones`,`oferta`,`cierre`) · `resultado` TEXT CHECK (`pendiente`,`interesado`,`sin_respuesta`,`descartado`,`aceptado`) · `detalle` TEXT.
CHECK de tabla: `postulacion_id IS NOT NULL OR empresa IS NOT NULL`.

**`recordatorios`** (10): `id` INTEGER PK · `titulo` TEXT NOT NULL · `entidad` TEXT · `puesto` TEXT · `url` TEXT · `fecha` TEXT NOT NULL (`YYYY-MM-DD`) · `postulacion_id` INTEGER FK → `postulaciones(id)` `ON DELETE SET NULL` · `notas` TEXT · `hecho` INTEGER NOT NULL DEFAULT 0 CHECK (0,1) · `hora` TEXT § (`HH:MM`, 24 h; NULL = todo el día).

**`busquedas`** (9): `id` INTEGER PK · `tipo` TEXT NOT NULL · `consulta` TEXT NOT NULL · `estado` TEXT NOT NULL · `detalle` TEXT NOT NULL DEFAULT `''` · `resultado` TEXT · `creada` TEXT NOT NULL · `finalizada` TEXT · `modelo` TEXT. No está en `schema.sql`: la crea `public/buscar.php` con `CREATE TABLE IF NOT EXISTS`, y agrega `modelo` con `ALTER TABLE` si falta; `database/init.php` no la genera.

**`acciones_estrategicas`** (13): `id` INTEGER PK · `titulo` TEXT NOT NULL · `detalle` TEXT ·
`categoria` TEXT NOT NULL DEFAULT `certificacion` CHECK (`certificacion`,`formacion`,`experiencia`,`red`,`documento`,`otro`) ·
`frente` TEXT NOT NULL DEFAULT `transversal` CHECK (`banca_finanzas`,`datos_desarrollo`,`sector_publico`,`mineria`,`transversal`) ·
`estado` TEXT NOT NULL DEFAULT `pendiente` CHECK (`pendiente`,`en_curso`,`hecha`,`descartada`) · `prioridad` TEXT NOT NULL DEFAULT `Media` CHECK (`Alta`,`Media`,`Normal`) ·
`fecha_objetivo` TEXT (`YYYY-MM-DD`, NULL = sin fecha) · `enlace` TEXT · `notas` TEXT · `creada` TEXT NOT NULL · `actualizada` TEXT NOT NULL · `completada` TEXT (NULL si no está hecha).

† `migrar_prioridad.php` · ‡ `migrar_marcas_ti.php` · § `migrar_hora_recordatorio.php`.
El resto proviene de `schema.sql`, salvo en `busquedas`. `init.php` usa `CREATE TABLE IF NOT EXISTS`: no altera bases existentes, que necesitan las migraciones de la sección 2.

## 5. Reglas de negocio vigentes (`docs/02_reglas_negocio.md`)

1. Una postulación se considera vencida cuando pasaron **más de 15 días** desde `fecha_ultima_actualizacion`.
2. Toda postulación registra fecha **y hora** de postulación.
3. Toda modificación actualiza fecha y hora de última actualización.
4. Todo estado almacenado es válido: `Postulado` o `Rechazado`; `Vencido` es calculado y nunca se guarda.
5. Una postulación `Postulado` pasa a `Vencido` a los >15 días sin actualización.
6. Una postulación `Vencido` vuelve a `Postulado` si recibe una actualización.
7. La prioridad es manual (`Alta`, `Media`, `Normal`), no altera estado ni vencimiento y no renueva `fecha_ultima_actualizacion`.
8. Un recordatorio tiene fecha y estado calculado (`vencido`, `hoy`, `proximo` dentro de 7 días, `pendiente`, `hecho`); no cambia el estado de ninguna postulación.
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
| DEC-007 | Prioridad manual (`Alta`/`Media`/`Normal`) | La fecha mide actividad, no interés |
| DEC-008 | Recordatorios con fecha | Las convocatorias que aún no abrieron no tenían dónde vivir |
| DEC-009 | Situación de respuesta calculada (no almacenada) | Ver el avance sin abrir Negociaciones |
| DEC-010 | Tema claro/oscuro con variables de Bootstrap | Trabajar de noche sin duplicar CSS |
| DEC-011 | Hora opcional en recordatorios | La mayoría son de todo el día y la hora no era ordenable en el título |
| DEC-012 | Orden por importancia y filas cerradas en rojo | Separar lo que pide acción de lo ya cerrado |
| DEC-013 | `acciones_estrategicas` como entidad propia | Una certificación no es postulación ni recordatorio |
| DEC-014 | Marcas `es_practica` y `es_ti` | Saber de un vistazo qué es cada aviso, sin adivinar por texto |

## 7. Estado actual

**Commiteado en `master`**: dashboard con panel de prioridades y actividad
(`5bb568d`), fichas del sector público y T9 del lector de PDF (`7845641`),
jerarquía visual (`e95bfc8`), vencimiento unificado a 15 días (`3b2635c`),
prioridad manual (`c265507`) y negociaciones con buscador de vacantes (`11e9b33`).

**Terminado y funcionando, con evidencia:**

- Las nueve suites PHP pasan: `prueba_acciones_estrategicas` (74),
  `prueba_fecha_hora` (116), `prueba_marcas_ti` (44), `prueba_orden` (11),
  `prueba_prioridad` (38), `prueba_recordatorio_hora` (28),
  `prueba_recordatorios` (39), `prueba_situacion` (20), `prueba_tema` (23).
- Con el servidor en `127.0.0.1:8000` responden 200: `/`, `index.php`,
  `registrar.php`, `editar.php?id=1`, `eliminar.php?id=1`, `vencidas.php`,
  `negociaciones.php`, `recordatorios.php`, `acciones.php`, `buscar.php` y
  `vacantes.php`; `editar.php` sin `id` redirige (302) a `index.php`.
- Datos actuales de la base: 48 postulaciones, 20 seguimientos, 5 recordatorios,
  2 acciones estratégicas y 3 búsquedas.

**En el árbol de trabajo, sin commitear** (`git status --short`): recordatorios,
acciones estratégicas, marcas TI, tema claro/oscuro, situación de respuesta y
orden por importancia viven como archivos modificados o sin seguimiento
(`public/acciones.php`, `public/recordatorios.php`, `app/accion_estrategica.php`,
`app/recordatorio.php`, sus migraciones y sus pruebas), junto con cambios en
`job-search/` y `docs/`. Lo que está en disco no equivale a lo commiteado.

**Pendiente o desalineado:**

- `busquedas` no está en `schema.sql`, así que una base recién inicializada no
  tiene esa tabla hasta que alguien abra `buscar.php`.
- `README.md` describe solo la estructura original de postulaciones: no menciona
  recordatorios, acciones, negociaciones, marcas ni tema.
- `post.md` (texto de portafolio) todavía dice que el vencimiento es a los 7
  días; el código y las reglas usan 15.
- El aviso de recordatorios solo aparece al abrir la app: no hay cron ni
  notificaciones externas (DEC-008).
- El backlog formal vive en `odd/tasks/` (`fecha-hora-postulacion.md`,
  `sector-publico-pdf-ocr.md`, `acciones-estrategicas.md`); no hay un documento
  de roadmap de producto.

## 8. Trampas conocidas del entorno

- **No hay `mbstring`** en este PHP (verificado con `php -m`). Para recortar o
  comparar texto se usa `substr` o regex con modificador `/u`, nunca `mb_*`; ver
  `recortar_texto()` en `public/negociaciones.php` y la normalización en
  `app/seguimiento.php`.
- **`job-search/` está parcialmente ignorado**: `.gitignore` excluye
  `job-search/profile.md`, `job-search/ledger.md`, `job-search/cv/`,
  `job-search/.mail.env`, `job-search/resultados_*.xlsx` y
  `job-search/__pycache__/`. Son datos personales y credenciales de correo: no
  se versionan ni se copian a respuestas.
- **Descargas**: la carpeta real del usuario es `/home/alva/Descargas`, no
  `~/Downloads` (documentado en `job-search/cv/registro-cv.md`).
- **PDF del CV**: se generan con `python-docx` (scripts `build_cv*.py`) y se
  convierten con `soffice --headless --convert-to pdf --outdir . archivo.docx`.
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
`calcular_estado()`: `Rechazado` se respeta; `Postulado` con más de 15 días desde
`fecha_ultima_actualizacion` se muestra como `Vencido`; el resto queda
`Postulado`, y `Vencido` nunca se guarda (DEC-003).

| Concepto | Valores |
|---|---|
| Estado almacenado | `Postulado`, `Rechazado` |
| Estado real | `Postulado`, `Vencido`, `Rechazado` |
| Prioridad | `Alta`, `Media`, `Normal` (manual; por defecto `Normal`) |
| Marcas de postulación | `es_practica` 0/1, `es_ti` 0/1 (independientes) |
| Medio de seguimiento | `whatsapp`, `llamada`, `correo`, `portal`, `presencial` |
| Tipo de seguimiento | `contacto`, `entrevista`, `condiciones`, `oferta`, `cierre` |
| Resultado de seguimiento | `pendiente`, `interesado`, `sin_respuesta`, `descartado`, `aceptado` |
| Situación calculada | `Sin respuesta`, `Respondió`, `Entrevista`, `En negociación`, `Cerrado` |
| Estado de recordatorio (calculado) | `vencido`, `hoy`, `proximo` (≤7 días), `pendiente`, `hecho` |
| Estado de acción (almacenado) | `pendiente`, `en_curso`, `hecha`, `descartada` |
| Categoría de acción | `certificacion`, `formacion`, `experiencia`, `red`, `documento`, `otro` |
| Frente de búsqueda | `banca_finanzas`, `datos_desarrollo`, `sector_publico`, `mineria`, `transversal` |

Una postulación puede estar `Postulado` y a la vez tener una negociación
`descartado` o `interesado`: el estado dice si el proceso sigue vigente por la
regla de los 15 días; la situación dice en qué quedó la conversación. Ni el
seguimiento ni el recordatorio renuevan `fecha_ultima_actualizacion`.
