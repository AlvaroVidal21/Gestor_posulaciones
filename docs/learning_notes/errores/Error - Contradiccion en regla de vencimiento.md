#php

# Contradiccion en regla de vencimiento

## Que entender

En `docs/02_reglas_negocio.md` coexisten dos redacciones distintas:
- **Regla 1** hablaba de vencer "desde la **fecha de postulación**"
- **Regla 5** habla de vencer "desde su **última actualización**"

El código siempre implementó la segunda: usa `fecha_ultima_actualizacion` en `calcular_estado()`.

## Estado: resuelto (2026-11-26)

Se alineó la Regla 1 en `docs/02_reglas_negocio.md` a "más de 15 días desde su última actualización", así que ambas reglas y el código dicen lo mismo. Queda como registro de que el texto se había desviado del código, no como problema abierto.

## Por que importa

Documentación y código desalineados confunden al releer el proyecto y pueden generar bugs si alguien implementa según el texto viejo. En entrevista, conviene citar explícitamente qué fuente manda (el código y Reglas 1/5/6).

## Como aparece aqui

- Regla 1 vs Regla 5 en `docs/02_reglas_negocio.md`
- Implementación real: `app/postulacion.php` → `calcular_estado()`
- Misma lógica en `scripts/analytics.py` → `calcular_estado_real()` con `fecha_ultima_actualizacion`
- Al registrar: `fecha_ultima_actualizacion` = `fecha_postulacion` (coinciden solo al inicio)

## Que recordar

**Fuente de verdad operativa: `fecha_ultima_actualizacion`. Regla 1 en docs está desactualizada.**

## Relacionado
- [[Regla - Vencimiento automatico a los 15 dias]]
- [[Conexion - Regla de vencimiento en PHP y Python]]
- `docs/02_reglas_negocio.md`