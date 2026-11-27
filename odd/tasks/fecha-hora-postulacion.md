# Feature: registrar hora de la postulación

Registrar y mostrar la hora de cada postulación, además de la fecha. Afecta datos guardados: las fechas pasan de `YYYY-MM-DD` a `YYYY-MM-DD HH:MM`.

## Specs

- **S1** — «Falta tener no solo la fecha, sino la hora de la postulación». Cada postulación guarda fecha **y hora**, y la interfaz muestra ambas.

## Tasks

| ID | Tarea | Spec | Ruta | Commit |
| --- | --- | --- | --- | --- |
| T1 | Esquema documentado y migración de datos a `YYYY-MM-DD HH:MM` | S1 | `database/schema.sql`, `database/migrar_hora.php` | C1 |
| T2 | Backend: normalización, formateo y `fecha_ultima_actualizacion` con hora | S1 | `app/postulacion.php` | C1 |
| T3 | Formularios de registrar y editar con `datetime-local` | S1 | `public/registrar.php`, `public/editar.php` | C2 |
| T4 | Listados (dashboard y vencidas) muestran fecha y hora | S1 | `public/index.php`, `public/vencidas.php` | C2 |
| T5 | Documentación: entidades, reglas y decisión DEC-005 | S1 | `docs/03_entidades.md`, `docs/02_reglas_negocio.md`, `docs/05_decisiones.md` | C1, C2 |
| T6 | Verificación funcional: migración idempotente, sintaxis y alta/edición reales sobre una copia | S1 | `database/`, `public/` | — |
| T7 | Zona horaria fija (`America/Lima`) para que la hora guardada sea la local | S1 | `app/config.php` | — |
| T8 | Prueba ejecutable que fija formatos, vencimiento e idempotencia de la migración | S1, T7 | `tests/prueba_fecha_hora.php` | — |

Riesgo: item 1 (cambio de formato de datos guardados). La migración sólo agrega ` 00:00` donde la hora no se registraba, por lo que es reversible y sin pérdida.

## Log

- **L1** — «Falta tener no solo la fecha, sino la hora de la postulación».
- **L2** — Decisión de implementación: se guarda `YYYY-MM-DD HH:MM` (minutos) en `fecha_postulacion` y `fecha_ultima_actualizacion`; el formulario permite ajustar la hora y propone la hora actual; los registros existentes (27) toman `00:00` porque su hora nunca se registró; los listados muestran `16 jun 2026 · 14:30`.
- **L3** — Defecto detectado en verificación: PHP corría en `UTC` mientras el sistema usa `America/Lima`, así que la hora se guardaba y mostraba 5 h adelantada. Se fija `ZONA_HORARIA` en `app/config.php` (T7).
- **L4** — La verificación de los formatos y de la migración quedó como prueba ejecutable `tests/prueba_fecha_hora.php` (`php tests/prueba_fecha_hora.php`, 74 comprobaciones), que lee la base real en modo sólo lectura y prueba la migración sobre una copia temporal (T8).
