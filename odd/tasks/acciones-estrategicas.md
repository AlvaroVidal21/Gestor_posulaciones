# Sección "Acciones estratégicas"

Objetivo: que la app registre las jugadas que no son postulaciones —certificaciones,
formación, trámites— y que no se olviden. La primera que motivó todo: el certificado
PLAFT del SBS.

Origen: pedido directo del usuario (L1).

## Specs

S1. "debería haber una sección de «Acciones estratégicas» en el software, constrúyelo". Existe una página propia en la app, con entrada en el menú, donde se listan y se cargan acciones.

S2. "Ahora en relación al certificado PLAFT del SBS es intersante, temo olvidarlo". Una acción estratégica es cualquier movida que suma al perfil y no es una postulación: certificación, curso, trámite de licenciatura, red de contactos, documento. El caso fundacional es «obtener el certificado PLAFT del SBS».

S3. La app debe pelear contra el olvido: estado visible, fecha objetivo cuando exista, y orden que ponga primero lo pendiente y lo urgente. Una acción hecha o descartada deja de ocupar el lugar principal.

S4. Cada acción se ata a uno de los frentes de búsqueda declarados: `banca_finanzas`, `datos_desarrollo`, `sector_publico` o `transversal`. Así la sección sirve al plan y no es una lista suelta.

S5. Convenciones del proyecto (`AGENTS.md`): PHP puro, SQLite, HTML/CSS/Bootstrap, español en código y documentación, sin frameworks nuevos, sin autenticación ni multiusuario, sin sobreingeniería. La entidad nueva se justifica explícitamente en una decisión.

S6. Las bases existentes no se rompen: migración idempotente al estilo de `database/migrar_*.php`, y ninguna tabla actual se modifica.

## Tasks

| ID | Tarea | Specs | Commit |
|---|---|---|---|
| T1 | Tabla `acciones_estrategicas` en `database/schema.sql` y migración idempotente | S6 | sin commit (ver L3) |
| T2 | Modelo `app/accion_estrategica.php` con alta, lectura, cambio de estado, edición y borrado | S2, S4 | sin commit (ver L3) |
| T3 | Página `public/acciones.php`, entrada en el menú y estilos | S1, S3 | sin commit (ver L3) |
| T4 | Documentación: entidad en `docs/03_entidades.md`, decisión `DEC-013` y caso de uso | S5 | sin commit (ver L3) |
| T5 | Pruebas `tests/prueba_acciones_estrategicas.php` sobre base temporal | S5, S6 | sin commit (ver L3) |

## Log

L1. Pedido del usuario, verbatim: "Ahora en relación al certificado PLAFT del SBS es intersante, temo olvidarlo, entonces debería haber una sección de \"Acciones estratégicas\" en el software, constrúyelo"

L2. Corrección del usuario, verbatim: "Lo del MTPE es todo virtual y lo tengo todo automatizado". Consecuencia: el conflicto de horario que se había señalado entre el trabajo en MTPE y unas prácticas preprofesionales no existe; no hay que descartar prácticas por agenda.

L3. Decisión de no commitear: la rama `master` arrastra trabajo en curso ajeno a esta tarea (app/, public/, database/). Se deja sin commitear y se informa.

L4. Dato pendiente que el usuario pidió analizar y no forma parte de esta tarea: hay más entidades públicas viables que las tres preferidas; mencionó OSIPTEL como ejemplo. Queda para el análisis posterior, no para este cambio.

L5. Construcción y aplicación (2026-11-27), verificada por el padre y no solo reportada por el worker:
- Se creó la sección completa: tabla `acciones_estrategicas`, modelo `app/accion_estrategica.php`, página `public/acciones.php`, entrada "Acciones" en el menú y estilos de estado.
- Corrección antes de aplicar la migración: el catálogo `frente` era un CHECK cerrado de cuatro valores y el usuario agregó **minería** como cuarto frente de negocio (híbrido de Ciencia Política y sector privado). Se amplió a cinco valores (`mineria` incluido) en `schema.sql`, en la migración, en la constante del modelo, en la etiqueta de vista y en las dos piezas de documentación, aprovechando que la tabla todavía no existía en la base real.
- Migración aplicada a `database/gestor_postulaciones.sqlite` con respaldo previo en `database/gestor_postulaciones.sqlite.bak-20261127-acciones`. Segunda corrida idempotente, sin cambios.
- Prueba propia: `php tests/prueba_acciones_estrategicas.php` → OK: 74 comprobaciones (72 originales + 2 del frente de minería). Las otras siete suites siguen verdes.
- Render real contra la base real: 19.639 bytes, sin errores, con la acción visible y el menú presente.
- Primera acción registrada por el padre: "Certificado PLAFT del SBS", categoría certificación, frente banca_finanzas, prioridad Alta, pendiente.
- Brecha conocida: `actualizar_accion()` existe y está probada, pero la página no tiene formulario de edición; hoy se puede crear, cambiar de estado y borrar, no editar título ni detalle.
