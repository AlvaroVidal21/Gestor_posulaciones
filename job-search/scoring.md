# Evaluación y ordenamiento

Los valores son estimaciones comparativas para priorizar esfuerzo. No representan porcentajes estadísticos de contratación. Toda evaluación debe dejar una frase de evidencia y marcar brechas/desconocidos.

## Subpuntuaciones

Puntuar componentes 0–100 usando solo la oferta y el perfil documentado. En componentes sin evidencia suficiente, registrar `null` y explicar por qué; no contar el dato como favorable. El puntaje general del eje se calcula sobre los pesos disponibles de ese eje y se etiqueta **provisional** si falta algún componente. Los criterios obligatorios incumplidos se anotan explícitamente y vetan la recomendación de postular prioritariamente aunque el promedio sea alto.

### A — Probabilidad comparativa de contratación

Promedio ponderado: requisitos obligatorios y elegibilidad (30%), experiencia demostrable (30%), seniority/barreras de entrada (20%), herramientas/conocimientos requeridos (10%), formación (10%). Las habilidades deseables se valoran como ajuste, no como exclusión. No penalizar por requisitos ambiguos como si fueran obligatorios.

### B — Valor profesional

Promedio ponderado: cercanía a la meta de `strategy.md` —fraude, riesgos, cumplimiento o dominio financiero— (30%), aprendizaje y crecimiento hacia esa meta (25%), experiencia aprovechable a futuro (20%), estabilidad/continuidad publicadas (15%), remuneración publicada (10%). No inferir remuneración o estabilidad cuando no aparecen.

### C — Condiciones

Promedio ponderado: modalidad y ubicación (35%), formalidad y tipo de vínculo publicados (25%), horario y modalidad de ingreso (20%), remuneración/beneficios publicados (20%). “Desconocido” se mantiene ausente, no equivale a bueno ni malo. Penalizar prácticas excluyentes solo cuando la oferta las documenta.

### D — Facilidad de postulación

Promedio ponderado: requisitos de expediente/postulación conocidos (35%), fricción/proceso de postulación (30%), plazo/estado vigente (20%), disponibilidad de información necesaria para postular (15%). No asignar facilidad alta a una ficha incompleta.

## Prioridad

La configuración inicial es A 40%, B 35%, C 15%, D 10%. Para una vacante calculable:

`prioridad = (A × 0.40) + (B × 0.35) + (C × 0.15) + (D × 0.10)`

Sobre ese resultado, `rank_jobs.py` aplica la meta (DEC-039), con los valores de `config.json`:

- `excluida` y `ti_practicas` no entran en la lista, ni `escalon2` privado fuera de la zona.
- `fraude_entry` y `riesgo_mis` suman `meta_adjustments`.
- Un puesto privado fuera de la zona resta `out_of_zone_penalty`.
- Van al final, en este orden: lo que lleva más de `stale_after_days` días sin comprobarse (`needs_recheck`)
  y lo que tiene un obligatorio incumplido.

Redondear al entero más cercano. Si falta un eje completo, renormalizar solo sobre ejes con puntaje y marcar **provisional**; no ocultar el faltante. La configuración debe sumar exactamente 1.0. El usuario puede cambiar pesos; registrar la modificación.

## Umbrales y etiquetas

- **BAJA** barrera: requisitos mínimos alineados con hechos documentados, formación compatible y ninguna herramienta obligatoria ausente. **MODERADA**: una brecha subsanable o herramienta aprendible. **ALTA**: varias exigencias específicas, seniority o competencia estructural ausente.
- Considerar postular con aproximadamente 60–70% de coincidencia cuando la brecha se concentra en deseables/no estructurales. Un obligatorio incumplido es **brecha crítica** y bloquea recomendación prioritaria; no borra el anuncio.
- **REQUISITOS INFLADOS** señala junior/asistente/auxiliar con exigencias incompatibles con el nivel anunciado. No descarta automáticamente.
- **GOLDEN MATCH** requiere A ≥ 80, B ≥ 75, C ≥ 60, barrera baja/moderada, experiencia documentada aplicable, tareas de datos/información en operaciones, back office, riesgo o control, aprendizaje plausible, ningún excluyente incumplido y suficiente evidencia de condiciones para defender C. Mostrar por qué.
- Las condiciones abusivas documentadas, ventas agresivas, comisión como ingreso principal, campo exclusivo o variable exclusivo reducen C y pueden vetar “postular prioritariamente”.

## Pesos del sector público

Cuando el usuario pide el sector público, `rank --sector publico` usa
`public_sector_priority_weights` en lugar de `priority_weights`:

`prioridad = (A × 0.35) + (B × 0.30) + (C × 0.20) + (D × 0.15)`

Motivo del cambio de pesos: en una convocatoria pública las condiciones (C) suelen estar
publicadas —régimen, remuneración, cronograma—, así que pesan más que en el mercado privado;
y el expediente (D) es más burocrático —anexos, declaraciones juradas, plazos por etapa—,
por lo que la facilidad de postulación también pesa más. La probabilidad (A) baja porque el
filtro de requisitos es binario: un obligatorio incumplido ya veta la postulación.

Los umbrales de Golden Match y la definición de barrera no cambian, pero se aplican sobre el
perfil documentado: un Golden Match del sector público exige la misma evidencia explícita.
Un obligatorio incumplido en las bases es brecha crítica, igual que en el sector privado.
