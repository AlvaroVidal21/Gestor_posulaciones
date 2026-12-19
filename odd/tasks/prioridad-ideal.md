# Prioridad Ideal en postulaciones

Feature: prioridad máxima para procesos que el usuario quiere perseguir activamente.

## Specs

- S1. La postulación puede tener prioridad `Ideal`, además de `Alta`, `Media` y `Normal`.
- S2. `Ideal` es la prioridad más alta: aparece primero en el orden por importancia y en el panel de prioridades.
- S3. La etiqueta visual de `Ideal` es distinta y fuerte, sin competir con el estado ni con las marcas de práctica/TI.
- S4. El formulario de alta y edición permite elegir `Ideal`; el filtro del dashboard permite verla.
- S5. La base existente migra sin perder datos y las bases nuevas incluyen `Ideal` en el CHECK.
- S6. La prioridad no cambia estado, vencimiento ni `fecha_ultima_actualizacion`.

## Tasks

| ID | Descripción | Specs | Estado |
|---|---|---|---|
| T1 | Documentar la decisión y crear migración idempotente de `postulaciones.prioridad` | S1, S5 | en curso |
| T2 | Actualizar catálogo, normalización, badge, orden, métricas, panel y filtros | S1-S4, S6 | pendiente |
| T3 | Ampliar pruebas y documentar la regla/decisión | S1-S6 | pendiente |
| T4 | Ejecutar migración, suite, verificación independiente y captura visual | S1-S6 | pendiente |

## Log

- L1. Pedido del usuario: «Vamos a crear otra etiquera de "ideal" no ?, para esos puestos que debo estar ahí intentando pedir info, "rogar" un poco».
