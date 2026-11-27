# Flujo de correo con Gmail (navegador real)

Verificado el 2026-11-26 sobre la sesión abierta de `alvaro.vidal1403@gmail.com` con el MCP `browse`. No hay cliente de correo en la máquina (ni `himalaya`, ni `gws`, ni `sendmail`), así que todo se hace por la interfaz web.

## Selectores verificados

| Elemento | Selector |
| --- | --- |
| Botón redactar | `div[role="button"]:has-text("Redactar")` o `div[gh="cm"]` |
| Destinatario | no es `input[name="to"]`: los destinatarios quedan como chips con `[data-hovercard-id]` |
| Asunto | `input[name="subjectbox"]` |
| Cuerpo | `div[aria-label="Cuerpo del mensaje"]` |
| Adjuntar | `input[type=file]` (usar `setInputFiles`; solo acepta rutas dentro de `/tmp`) |
| Enviar | `div[role="dialog"] div[role="button"]:has-text("Enviar")` |
| Verificación | abrir **Enviados** desde el menú "Más" y leer la primera fila |

## Trampas comprobadas

1. **Gmail bloquea insertar HTML con estilos** en el cuerpo: `execCommand('insertHTML')` falla con `TrustedHTML`. El truco de `ClipboardEvent` con `text/html` tampoco conserva el formato. La firma sale como texto con enlaces, sin colores. Para firma con HTML real hay que configurarla en *Configuración → Firma*, no en el cuerpo.
2. **Se abren varios redactados** si una operación anterior quedó a medias. Verificar **siempre** que haya un solo `div[role="dialog"]` antes de adjuntar y de enviar; un adjunto puede quedar en el borrador equivocado (pasó: un borrador quedó direccionado a `postulaciones@computrabajo.com`).
3. **El asistente de Gmail ("Ayúdame a escribir") puede reescribir el cuerpo.** Si aparece el panel "Describe tu cambio", cerrarlo antes de escribir.
4. Antes de enviar, verificar los cuatro datos: destinatario, asunto, cuerpo con firma y adjunto con nombre y tamaño.

## Alternativa con credenciales (pendiente)

La skill `google-workspace` está instalada pero **sin autenticar**: falta `google_token.json`. Para habilitarla hace falta:
1. Crear credenciales OAuth en Google Cloud Console (tipo "Desktop") y descargar `google_client_secret.json`.
2. Ejecutar su `scripts/setup.py` y autorizar con la cuenta.

Con eso se puede enviar y buscar correo sin navegador. Sin eso, el flujo por interfaz funciona pero es más frágil.

## Reglas de trabajo

- **No enviar nada sin confirmación explícita** del usuario cuando el mensaje es irreversible.
- Guardar cada envío en el historial de negociación (`seguimientos`) con medio `correo`.
- No abrir correos ajenos a la búsqueda laboral.
## CLI de correo (activo desde 2026-11-26)

Ya no hace falta el navegador para leer o enviar: hay un CLI con IMAP/SMTP de Gmail.

- **Credenciales:** `job-search/.mail.env` (chmod 600, en `.gitignore`). Contraseña de aplicación de Gmail llamada `gentle-pi-correo`, creada el 2026-11-26. Revocable en <https://myaccount.google.com/apppasswords>.
- **Script:** `job-search/mail.py`
- **Verificado:** login IMAP y SMTP correctos (sin enviar nada en la prueba).

```bash
python3 job-search/mail.py list -n 10 --unread
python3 job-search/mail.py search "carmen.huaman" -n 5
python3 job-search/mail.py send --to x@y.com --subject "Asunto" --body-file /tmp/cuerpo.txt --attach archivo.pdf
```

`send` **sin `--yes` solo muestra la vista previa**: es la barrera que impide envíos accidentales.

**Regla vigente:** todo envío requiere confirmación explícita del usuario; se ejecuta luego con `--yes` y se registra en `seguimientos` con medio `correo`.

## Riesgo asumido

Una contraseña de aplicación da acceso completo al correo, no solo a envío. Vive en un archivo local con permisos 600 y fuera del repositorio. Si se filtra, se revoca desde la misma página y se genera otra.
