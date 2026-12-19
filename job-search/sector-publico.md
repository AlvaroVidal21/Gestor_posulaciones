# Flujo de postulaciones al sector público

Este flujo acompaña a la búsqueda privada: desde el 2026-12-19 (DEC-039) la búsqueda general
incluye el sector público, en todo el Perú y sin tope de sueldo (ver `strategy.md`).

Un anuncio publicado en un portal del Estado puede tener un empleador privado: el portal no
convierte al empleador en entidad pública. Clasificar por empleador y vínculo, no por portal.

## Cuándo se usa

- El usuario pide "sector público", "CAS", "convocatoria", "plaza", "entidad pública",
  "ministerio", "municipalidad", "universidad nacional", "nombramiento" o equivalentes.
- También cuando pide seguir una convocatoria concreta ya iniciada.

El ordenamiento de `rank_jobs.py` sin indicadores sigue mostrando solo el sector privado.

## Portales de partida

El estado de acceso se registra en `sources.md` la primera vez que se abre cada uno; esta
tabla es un punto de partida, no una promesa de disponibilidad.

| Fuente | URL | Qué aporta | Cuidado |
|---|---|---|---|
| Buscador de convocatorias del Estado | https://www.gob.pe/busquedas?contenido[]=convocatorias | Convocatorias CAS y concursos de todas las entidades, con número, entidad y cronograma. | El buscador agrupa por entidad; abrir la ficha de la convocatoria, no solo el resultado. |
| SERVIR | https://www.servir.gob.pe/ | Autoridad del servicio civil; enlaces a convocatorias vigentes y normas del régimen. | Publica el marco normativo, no siempre las vacantes de cada entidad. |
| Empleos Perú / MTPE | https://www.empleosperu.gob.pe/ | Vacantes publicadas por el MTPE, incluidas entidades públicas. | Mezcla empleadores privados y públicos: clasificar cada anuncio. |
| Portal de la entidad | La del ministerio, municipalidad, universidad, hospital o programa | Bases, anexos, resultados y comunicados propios del proceso. | Es la fuente que manda si difiere del agregador. |
| UIF-Perú (adscrita a la SBS) | Sin web propia: vive bajo `sbs.gob.pe`, detrás de Imperva | Donde el PLAFT es el trabajo completo, no una función lateral. | No tiene canal de convocatorias propio: buscar por SBS y por Talento Perú. |

Regímenes que aparecen en las bases y cambian lo que se exige: D. Leg. 1057 (CAS),
D. Leg. 276 (carrera administrativa), D. Leg. 728 (régimen privado del Estado) y
Ley 30057 (Servicio Civil). No se deduce el régimen por el nombre del puesto: se lee en las bases.

## Procedimiento

1. **Barrido.** Se recorren los portales con la escalera de acceso de `navegador.md`.
   Se anota el estado de acceso observado en `sources.md` con la fecha.
2. **Ficha.** Por cada convocatoria candidata se obtiene: entidad, denominación del puesto,
   número de convocatoria, régimen, ubicación, remuneración publicada, fecha de cierre y URL
   de la ficha. Si un dato no está publicado, se registra como no publicado; no se estima.
3. **Bases en PDF.** Se descarga el PDF de bases (y anexos, si hacen falta) y se lee con:

   ```sh
   python3 job-search/leer_pdf.py bases.pdf --estructura --json --salida /tmp/bases.json
   ```

   Salida esperada por cada dato: `texto`, `pagina` y `cita` textual. La página sirve para
   volver al original y verificar sin releer todo el documento.
4. **Lectura honesta.** Si `avisos` dice que no se detectó cronograma o requisitos, se
   informa así. No se completan fechas ni requisitos "razonables". Si la confianza del OCR
   es baja, se cita el dato como dudoso y se pide verificación en el PDF.
5. **Registro.** Se guarda en `jobs.json` el objeto con los campos comunes de `ledger.md`
   más los campos del sector público. `cronograma` se copia tal como salió del lector, con
   su `pagina`.
6. **Validación y orden.** Se ejecuta:

   ```sh
   python3 job-search/rank_jobs.py validate
   python3 job-search/rank_jobs.py rank --sector publico
   node job-search/export_to_excel.mjs
   ```

   `--sector publico` filtra solo entidades públicas y aplica
   `public_sector_priority_weights` (A 35 %, B 30 %, C 20 %, D 15 %). `--sector todos`
   incluye ambos sectores con los pesos privados. Sin el indicador, el ordenamiento es
   privado, igual que antes.
7. **Informe.** Se usa el formato de `output.md`, sección de sector público.

## Campos del sector público en `jobs.json`

| Campo | Contenido |
|---|---|
| `employer_sector` | `public` para la entidad pública; `private` si el anuncio es de una empresa aunque esté en un portal del Estado. |
| `call` | Número o denominación de la convocatoria, tal como figura en la ficha. |
| `bases_url` | URL directa del PDF de bases. |
| `cronograma` | Lista de etapas: `etapa`, `inicio` (ISO `AAAA-MM-DD`), `fin` y `pagina` de origen. |
| `checked_on` | Fecha ISO en que se abrió la ficha y las bases. |

Los campos son opcionales para los registros que ya existen: un anuncio privado no los
necesita. `rank_jobs.py validate` los revisa cuando están presentes: una fecha que no sea
ISO o un `call` vacío es un error.

## Reglas

- **No postular, no registrarse, no crear cuenta y no contactar a nadie.** Este flujo lee y
  registra; la postulación la decide y la ejecuta el usuario.
- **No inventar requisitos, fechas, remuneración ni régimen.** Un obligatorio incumplido
  sigue siendo brecha crítica y bloquea "postular prioritariamente".
- **Estado vigente.** "Postular hoy" exige comprobar ese día que la convocatoria sigue
  abierta y que el cronograma no cerró la etapa de postulación.
- **Una fuente, una fecha.** Cada dato lleva la fecha en que se comprobó; un cronograma de
  la semana pasada no prueba que el proceso siga abierto.
- Las reglas de negocio de la aplicación PHP no cambian por este flujo: sigue siendo un
  registro de postulaciones, no un gestor de concursos.
