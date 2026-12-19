# Acceso a portales y lectura de fichas

Regla base: **el orden de intentos es fijo y se agota de arriba hacia abajo.** No se declara
una fuente inaccesible sin haber llegado al último escalón que corresponda.

## Escalera de acceso

| Escalón | Herramienta | Cuándo | Qué deja |
|---|---|---|---|
| 1 | Lectura directa (`curl`, lectura web) | Siempre primero. Es lo más barato. | HTML estático, APIs públicas de job boards, PDF servidos directamente. |
| 2 | Búsqueda web indexada | Cuando el portal responde pero no se puede entrar. | Fichas indexadas con fecha; son **pistas**, no verificación. |
| 3 | MCP `browse` (navegador real del usuario: Brave + Playwright) | Cuando el contenido se renderiza con JavaScript, hay verificación anti-robot o el portal exige sesión. | La página real, con la ficha completa y el estado del anuncio. |
| 4 | Lectura local del PDF | Cuando el dato vive en las bases. | Texto con página y cita, vía `leer_pdf.py`. |

Desde el 2026-12-19 el MCP `browse` también está conectado a Claude Code. El navegador integrado de
la app de Claude ya funciona y lee Bumeran sin sesión (comprobado ese día); la limitación de X11
registrada en noviembre quedó atrás. El buscador automático (`scripts/buscar_vacantes.py`) corre
sin navegador a propósito: no se le dan las cuentas abiertas del usuario.

## Escalón 3 en la práctica

Los selectores concretos de cada plataforma están en `plataformas.md`; esto es el protocolo
alrededor de ellos.

1. Abrir la URL del listado, no la portada. En los portales del Estado eso suele significar
   la URL del buscador con el filtro aplicado.
2. Esperar a que la página termine de renderizar antes de leer: si el listado aparece vacío,
   asumir que no terminó de cargar, no que no hay vacantes.
3. Por cada anuncio candidato, abrir la ficha y confirmar: entidad, puesto, número de
   convocatoria, ubicación, remuneración publicada, estado (vigente/cerrada) y fecha límite.
4. Descargar las bases solo desde la ficha oficial de la entidad o el enlace del portal del
   Estado, no desde agregadores ni espejos.
5. Registrar en `sources.md` la fecha, la URL abierta y el estado observado.

## Descargar y leer las bases

```sh
# 1. Descargar el PDF (con navegador si el enlace lo requiere)
# 2. Leerlo: texto nativo primero, OCR solo si el escaneo no trae texto
python3 job-search/leer_pdf.py /ruta/bases.pdf --estructura
# 3. Revisar qué encontró y qué no
python3 job-search/leer_pdf.py /ruta/bases.pdf --estructura --json --salida /tmp/bases.json
```

Qué revisar en la salida:

- `paginas[].metodo`: `texto` significa que la página tenía capa de texto; `ocr` que se
  escaneó. Un documento enteramente `ocr` con confianza menor a 70 % merece verificación manual.
- `paginas[].preprocesado`: si `sesgo_grados` es distinto de cero, el escaneo venía torcido y
  se enderezó; si `sellos_removidos` es `true`, se quitó tinta de color antes de leer.
- `estructura.cronograma` y `estructura.requisitos`: cada dato con `pagina` y `cita`.
- `estructura.avisos`: lo que **no** se encontró. Un aviso no se silencia: se informa.

Comandos útiles cuando la lectura falla o hay que acotar:

```sh
# Solo unas páginas (por ejemplo, el anexo de requisitos)
python3 job-search/leer_pdf.py bases.pdf --paginas 4-6 --estructura

# Forzar OCR aunque haya capa de texto (útil si el texto extraído sale corrupto)
python3 job-search/leer_pdf.py bases.pdf --ocr siempre

# Escaneo de baja calidad: subir resolución y conservar los sellos
python3 job-search/leer_pdf.py bases.pdf --dpi 400 --conservar-sellos

# Depurar el preprocesado: sin enderezar ni filtrar
python3 job-search/leer_pdf.py bases.pdf --sin-preprocesado
```

## Cuándo detenerse

- **Verificación anti-robot o captcha persistente:** se registra la cobertura como limitada y
  se sigue con otra fuente. Nunca se intenta resolver el captcha ni se automatiza un inicio
  de sesión.
- **Sin sesión iniciada:** no se piden credenciales ni se inicia sesión para leer. Si la ficha
  exige cuenta, se registra como límite y se busca la ficha original del empleador.
- **Nunca se postula, se envía formulario de postulación, se paga ni se acepta una oferta**
  desde este flujo. Solo se lee y se registra.
- **No se declara ausencia de vacantes** porque una fuente falló: se declara cobertura
  incompleta de esa fuente.
