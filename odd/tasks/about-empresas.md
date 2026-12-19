# About de empresa por prioridad

Feature: investigación IA sobre la empresa para postulaciones Alta e Ideal.

## Specs

- S1. Una postulación con prioridad `Alta` o `Ideal` puede generar un about de su empresa.
- S2. `Alta` genera un about breve: negocio, sector, tamaño, sedes, noticias recientes, cultura, proceso de selección, encaje y riesgos.
- S3. `Ideal` genera un dossier profundo: todo lo de Alta más situación financiera, propietarios/estructura, regulación, reputación, riesgos laborales, competencia, ángulos de entrevista y plan de seguimiento.
- S4. Toda generación queda versionada con empresa, puesto, profundidad, estado, modelo, fecha, contenido y fuentes.
- S5. La IA debe usar fuentes públicas, indicar URL y fecha, y no inventar datos. Si no puede verificar algo, lo marca como incierto.
- S6. El about es informativo: no cambia estado, prioridad, vencimiento ni `fecha_ultima_actualizacion`.
- S7. La generación es manual y en segundo plano; si falla, muestra error y permite reintentar sin borrar la versión anterior.
- S8. La página de postulación muestra el about vigente y el dashboard ofrece acceso directo desde Prioridades.

## Tasks

| ID | Descripción | Specs | Estado |
|---|---|---|---|
| T1 | Especificar reglas, modelo de datos y contrato de investigación | S1-S8 | en curso |
| T2 | Crear tabla, migración y modelo PHP de about | S1, S4, S6, S7 | pendiente |
| T3 | Crear generador IA con fuentes y manejo de errores | S2, S3, S5, S7 | pendiente |
| T4 | Integrar página de about, edición y dashboard | S1, S7, S8 | pendiente |
| T5 | Pruebas, documentación y verificación independiente | S1-S8 | pendiente |

## Log

- L1. Pedido del usuario: «Una implementación ideal sería que la IA investigue y me dé un about sobre la emrpesa para las empresas de nivel "Alta" e "Ideal", siendo el "Ideal" una mayor investigación (más avanzada)».
