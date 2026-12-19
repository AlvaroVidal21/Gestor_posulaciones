# Guía de tareas para agentes

Cómo usar la app sin tocar código. Todo se ejecuta desde la raíz del proyecto.

## Reglas

- **No postular, enviar mensajes ni registrarse** en nombre del usuario sin su confirmación.
- **No escribir con SQL directo:** las funciones validan catálogos y formatos de fecha.
- Consultar antes de crear, para no duplicar.
- Preguntar antes de borrar o marcar algo como rechazado.
- Nunca inventar un dato: si no está en `job-search/profile.md`, preguntar.

## Consultar

Postulaciones activas, con su id y cuándo vencen:

```bash
php -r 'require "app/postulacion.php"; foreach (buscar_postulaciones(["estado" => "Postulado"]) as $p) echo $p["id"], " | ", $p["empresa"], " | ", $p["puesto"], " | ", texto_vence(fecha_vencimiento($p)), "\n";'
```

El estado `Vencido` **se calcula al leer**: no está en la tabla. Usar siempre estas funciones, no `SELECT estado`.

## Registrar una postulación

Solo después de que el usuario postuló. Con la app abierta (`bash scripts/iniciar-app.sh`):

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8000/registrar.php \
  --data-urlencode 'empresa=Empresa' --data-urlencode 'puesto=Puesto' \
  --data-urlencode 'plataforma=Bumeran' --data-urlencode 'fecha_postulacion=2026-12-19T15:30' \
  --data-urlencode 'prioridad=Normal' --data-urlencode 'url_oferta=https://…' \
  --data-urlencode 'notas=Sede, horario, sueldo y contrato'
```

`302` es correcto; `200` significa que falta un dato. Prioridades: `Ideal`, `Alta`, `Media`, `Normal`.

## Registrar un movimiento

Todo mensaje, llamada, entrevista u oferta. **Es lo único que reinicia el plazo de vencimiento** (DEC-041); editar
las notas no lo hace.

```bash
php -r 'require "app/seguimiento.php"; echo crear_seguimiento(["postulacion_id" => 81, "medio" => "correo", "tipo" => "contacto", "resultado" => "pendiente", "detalle" => "Qué pasó"]), "\n";'
```

- `medio`: `whatsapp`, `llamada`, `correo`, `portal`, `presencial`.
- `tipo`: `contacto`, `entrevista`, `condiciones`, `oferta`, `cierre`.
- `resultado`: `pendiente` (escribimos y no responden), `interesado` (respondieron), `sin_respuesta`,
  `descartado`, `aceptado`.
- `fecha` es opcional (`AAAA-MM-DD HH:MM:SS`); sin ella, es ahora.

## Crear un recordatorio

Para fechas límite de convocatorias que todavía no se postulan:

```bash
php -r 'require "app/recordatorio.php"; echo crear_recordatorio(["titulo" => "Postular a …", "entidad" => "Entidad", "fecha" => "2026-12-21", "hora" => "08:00", "url" => "https://…"]), "\n";'
```

## Crear una acción estratégica

Para cursos, trámites o contactos que mejoran el perfil:

```bash
php -r 'require "app/accion_estrategica.php"; echo crear_accion(["titulo" => "…", "detalle" => "…", "categoria" => "formacion", "frente" => "banca_finanzas", "prioridad" => "Media"]), "\n";'
```

## Otras tareas

| Tarea | Cómo |
|---|---|
| Guardar el chequeo de una empresa | `scripts/guardar_chequeo.php` (JSON por stdin) |
| Buscar vacantes | Criterios en `job-search/strategy.md`; formato en `job-search/output.md` |
| Convocatorias del Estado | `job-search/sector-publico.md` y `python3 job-search/leer_pdf.py bases.pdf --estructura` |
| Portales y navegador | `job-search/plataformas.md` y `job-search/navegador.md` |
| Elegir o ajustar un CV | `job-search/cv/registro-cv.md`; solo los cuatro vigentes |
| Publicar en redes | `docs/marca_voz.md`; siempre lo aprueba el usuario |

## Antes de enviar un CV o una ficha

1. Es uno de los cuatro vigentes y el PDF es posterior a su último cambio.
2. MTPE termina en diciembre de 2026; IDAT dice «3 ciclos concluidos».
3. Sin dirección ni distrito y sin certificaciones que no estén en `profile.md`.
4. El usuario lo vio y dijo que sí.
