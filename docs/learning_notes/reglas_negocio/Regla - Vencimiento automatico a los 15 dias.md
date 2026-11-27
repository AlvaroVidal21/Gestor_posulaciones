#php

# Regla - Vencimiento automatico a los 15 dias

## Que entender

Si una postulacion esta almacenada como `Postulado` y pasan **mas de 15 dias** desde `fecha_ultima_actualizacion`, su estado real pasa a `Vencido` sin intervencion manual.

No hay cron ni trigger en BD: la transicion ocurre al leer los datos.

## Por que importa

Es la regla central del producto: recordar al usuario que postulaciones quedaron olvidadas. Los 15 dias son el umbral actual de seguimiento.

## Como aparece aqui

`calcular_estado()` compara `fecha_ultima_actualizacion` con hoy usando `DateTime::diff()->days` y retorna `Vencido` si `$diferencia > 15`.

Al registrar, `fecha_ultima_actualizacion` se iguala a `fecha_postulacion`. Al editar, `actualizar_postulacion()` la pone siempre en la fecha y hora de hoy (`date('Y-m-d H:i')`).

`public/vencidas.php` lista solo registros con `estado_real === 'Vencido'`.

## Ejemplo simple

```text
Postulacion a Google, actualizada hace 16 dias, estado "Postulado".
16 > 15 -> la postulacion se muestra como "Vencido".

Si el usuario la actualiza, fecha_ultima_actualizacion se renueva y la postulacion vuelve a "Postulado" por otros 15 dias.
```

## Que recordar

**El reloj cuenta desde la ultima actualizacion, no desde la fecha inicial ni desde hoy en abstracto.**

## Relacionado

- [[Regla - Postulacion vencida puede reactivarse]]
- [[Error - Contradiccion en regla de vencimiento]]
- [[Conexion - Regla de vencimiento en PHP y Python]]
- `app/postulacion.php`
