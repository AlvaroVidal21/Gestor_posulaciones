# Chequeo rápido de empresa (5 señales)

Verificación de empresa **antes** de priorizar o postular. No es un about de
entrevista: son cinco señales verificables y un veredicto de tres valores.

## Specs

**S1 — Cinco señales, cada una con tres estados posibles.**

El chequeo registra exactamente estas cinco señales, y cada una acepta
únicamente `si`, `no` o `no_dice` (nunca texto libre como valor de la señal):

1. **planilla** — ¿el aviso ofrece planilla, o es recibo por honorarios?
   `si` = planilla; `no` = RxH; `no_dice` = el aviso no lo menciona.
2. **modalidad_real** — ¿la modalidad que anuncia coincide con la que exige?
   `si` = coincide; `no` = se contradice (título remoto, cuerpo presencial).
3. **sede_viable** — ¿la sede cae dentro del radio del usuario
   (Lurigancho-Chosica, Chaclacayo, Ate, Santa Anita) o es 100 % remoto?
4. **reputacion** — ¿la reputación de la **razón social exacta** es aceptable?
   `si` = 3.5 o más; `no` = menos de 3.5 o hay quejas de plata repetidas;
   `no_dice` = sin datos suficientes.
5. **sin_quejas_plata** — ¿hay quejas verificables por capacitación no pagada,
   liquidación impaga o gratificaciones tardías? `si` = no hay quejas;
   `no` = hay quejas; `no_dice` = no se encontró información.

**S2 — Veredicto derivado, no inventado.**

El veredicto se calcula con estas reglas, en este orden:

- Si `planilla = no` **y** `sede_viable = si` → veredicto `puente`
  (sirve como ingreso temporal, no como estabilidad).
- Si hay **dos o más** señales en `no` entre `planilla`, `modalidad_real`,
  `sede_viable`, `reputacion` y `sin_quejas_plata` → veredicto `descartar`.
- Si hay **una sola** señal en `no` → veredicto `dudar`.
- Si no hay ninguna señal en `no` → veredicto `postular`.
- Las señales en `no_dice` no suman ni restan, pero si hay **tres o más** en
  `no_dice`, el veredicto es `dudar` por falta de información.

**S3 — El chequeo no depende de la prioridad.**

Un chequeo se puede crear para **cualquier** postulación, sea `Ideal`, `Alta`,
`Media` o `Normal`. A diferencia de `empresas_about` (que exige Alta o Ideal),
el chequeo existe justamente para decidir la prioridad, así que crearla nunca
puede ser requisito para guardarlo.

**S4 — Un chequeo por postulación.**

Cada postulación tiene como máximo un chequeo vigente: guardar otro actualiza
el existente y refresca `actualizada`. El historial no se duplica.

**S5 — El chequeo no toca el estado de la postulación.**

Guardar un chequeo **no** cambia `estado`, **no** cambia `prioridad` y **no**
renueva `fecha_ultima_actualizacion`. Es información de apoyo, igual que la
prioridad manual (DEC-007).

## Tasks

| ID | Qué | Specs | Pruebas |
|---|---|---|---|
| T1 | Migración `database/migrar_chequeo.php`: tabla `chequeos_empresa` idempotente con `--estado` | S1, S3, S4 | `prueba_chequeo` |
| T2 | `app/chequeo.php`: crear/actualizar por postulación, cálculo del veredicto, lectura y resumen | S1, S2, S3, S4, S5 | `prueba_chequeo` |
| T3 | `public/chequeo.php`: formulario de las cinco señales, veredicto visible y listado de chequeos | S1, S2 | `prueba_chequeo_pagina` |
| T4 | `scripts/guardar_chequeo.php`: puente CLI en JSON para que un agente guarde la investigación | S3 | `prueba_chequeo_puente` |
| T5 | Documentar en `docs/03_entidades.md`, `docs/04_casos_uso.md`, `docs/05_decisiones.md` (DEC-023) y `docs/07_estado_proyecto.md` | — | — |

## Log

**L1 (2026-12-10, usuario, textual):** «Es importante que se investigue la
empresa, porque puede ser una mierda».

**L2 (2026-12-10, usuario, textual):** «Busca puestos de call center cobranzas,
zona máxima santa anita (sin o con experiencia)».

**L3 (2026-12-10, decisión):** entre relajar `empresas_about` a cualquier
prioridad, dejar la investigación como nota manual, o un chequeo liviano de
cinco señales, el usuario eligió el **chequeo liviano**: «Chequeo rápido de 5
señales».

**L4 (2026-12-10, evidencia que motiva la tarea):** la investigación de Grupo
Recupera mostró que la vacante "100 % remota" se paga por recibo por honorarios
(S/ 1.200), obliga sábado y sus sedes están en Miraflores y Los Olivos. Ese
dato se descubrió **después** de postular y quedó sólo en `notas` de la
postulación 34.
