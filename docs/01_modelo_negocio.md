# Modelo de Negocio (Conceptos)

## Postulación
Es una solicitud para obtener un puesto laboral. La meta vigente está en `AGENTS.md`: finanzas desde abajo y, de ahí, Fraude, Riesgos y Cumplimiento. Ya no se buscan prácticas ni puestos de TI.

## Empresa
Es una entidad pública o privada que ofrece puestos laborales. Es un atributo de la postulación, no una entidad propia (DEC-002).

## Estado de Postulación
Representa la situación actual de una postulación.

Estados posibles:
- Postulado
- Vencido
- Rechazado

Una postulación se considera vencida cuando pasa el plazo sin ningún movimiento (Regla 1 de `02_reglas_negocio.md`).
