# Flujo de postulaciones al sector público con lector de PDF y OCR

Objetivo: extender `job-search/` con un flujo de sector público que lea las bases del
concurso en PDF (incluidos escaneos), extraiga campos verificables con cita de página y
ordene las convocatorias con pesos propios, usando el navegador MCP donde el acceso
directo falla.

Origen: pedido del usuario (L1) y decisiones elegidas en el cuestionario (L2).

## Specs

S1. "Una herramienta que necesito que vas a tener que pulir es para postulaciones al sector público". El flujo público vive en `job-search/` y sigue siendo opt-in: no cambia el comportamiento por defecto del proyecto.

S2. "debes tener pulido lector de pdf (+ocr)". Existe un lector de PDF ejecutable por CLI que devuelve texto por página y declara con qué método obtuvo cada página.

S3. "mcp browser, pero bien pulidos". El flujo documenta y usa una escalera de acceso explícita: `curl` → lectura web → MCP `browse` (Brave real vía Playwright) → PDF local con OCR. El navegador embebido de la app no se usa: requiere X11 y el entorno es Wayland.

S4. Decisión del usuario: "Extender job-search con un flujo público" — barrido de portales estatales, lectura de bases, ranking y ledger dentro de `job-search/`.

S5. Decisión del usuario: "Texto nativo y OCR solo de respaldo" — `pdftotext` primero; tesseract únicamente en páginas sin capa de texto útil.

S6. Decisión del usuario: "OCR con preprocesado de escaneos sucios" — escala de grises, contraste, enderezado por detección de sesgo, eliminación de sellos de color y binarizado; las tablas de cronograma conservan sus columnas.

S7. Decisión del usuario: "Además extraer campos verificables" — cronograma, requisitos y datos del proceso convertidos a JSON estructurado, cada dato con `pagina` y `cita` textual de origen.

S8. Restricción de proyecto (`AGENTS.md`): código y documentación en español; sin frameworks nuevos; las reglas de negocio de la app PHP no se tocan. Este trabajo no modifica la base de datos ni la app.

## Tasks

| ID | Tarea | Specs | Commit |
|---|---|---|---|
| T1 | `job-search/leer_pdf.py`: CLI con texto nativo y OCR de respaldo por página | S2, S5 | sin commit (ver L3) |
| T2 | Preprocesado de escaneos antes del OCR: contraste, enderezado, sellos, binarizado | S2, S6 | sin commit (ver L3) |
| T3 | Extracción estructurada verificable: cronograma, requisitos e identificación del proceso | S2, S7 | sin commit (ver L3) |
| T4 | `rank_jobs.py --sector publico` con pesos públicos en `config.json` | S1, S4 | sin commit (ver L3) |
| T5 | Protocolo de navegador MCP y registro de portales del sector público | S1, S3, S4 | sin commit (ver L3) |
| T6 | Pruebas de la CLI sobre PDF generados: nativo, escaneado, estructura y errores | S2, S5, S6, S7 | sin commit (ver L3) |
| T7 | Reconstruir celdas partidas y tablas de cronograma: una etapa y un requisito por unidad lógica, no por línea física | S7 | sin commit (ver L3) |
| T8 | Tope propio para requisitos (300) y aviso cuando se alcanza, en lugar de truncar en silencio a 40 | S7 | sin commit (ver L3) |

## Log

L1. Pedido original, verbatim: "Una herramienta que necesito que vas a tener que pulir es para postulaciones al sector público, y debes tener pulido lector de pdf (+ocr) mcp browser, pero bien pulidos"

L2. Decisiones elegidas por el usuario en el cuestionario: alcance = "Extender job-search con un flujo público"; profundidad del lector = "Texto nativo y OCR solo de respaldo" + "OCR con preprocesado de escaneos sucios" + "Además extraer campos verificables".

L3. Evidencia del entorno (2026-11-26): Fedora 45, Python 3.15.2, sin numpy. Estaban `pdftotext`, `pdftoppm`, `pdfinfo` y Pillow 12.3.0; faltaba todo el OCR. Se instaló `tesseract 5.5.4` con `tesseract-langpack-spa` y `tesseract-langpack-eng`. No se instala ninguna dependencia de Python: el lector usa stdlib, poppler, tesseract y Pillow.

L4. Decisión de no commitear: la rama `master` ya arrastra trabajo sin commitear que no es de esta tarea (`app/`, `public/`, `database/`, `scripts/`, `tests/`). Crear una rama de feature movería ese trabajo ajeno y separarlo exigiría staging selectivo sobre cambios en curso del usuario. Se deja todo sin commitear y se informa; los commits quedan a decisión del usuario.

L5. Evidencia de entorno sobre navegador: `job-search/sources.md` (2026-11-26) registra que el navegador embebido de la app no está disponible porque requiere X11 y el entorno usa Wayland, y que el MCP `browse` sobre Brave resolvió el bloqueo de Computrabajo cuando `curl` y la lectura web no devolvían fichas.

L6. Hallazgo: `scripts/buscar_vacantes.py` invoca el binario `codex`, que el usuario ya no tiene (registrado en `job-search/ledger.md`), y su prompt fija "Sector privado en Perú". El flujo público no depende de ese script: se ejecuta en la sesión del agente, como la búsqueda del 2026-11-26.

L7. Evidencia contra PDF reales (2026-11-26). Se descargaron tres bases oficiales alcanzables: SERVIR CAS 001-2026 (23 págs), Municipalidad Provincial de Corongo CAS 001-2025 (21 págs) y Municipalidad Distrital de Colasay CAS 001-2025 (21 págs). Las tres tienen capa de texto (23/21/21 páginas por método `texto`), entidad y convocatoria detectadas, pero:
- `cronograma = 0` en las tres, con aviso "No se detectaron etapas con fecha". Causa: en las bases el cronograma es una tabla y la columna de fechas se parte en varias líneas intercaladas con el texto de la etapa (`Del 18` / `de` / `marzo` / `al 31` / `de` / `marzo` / `de` / `2025`). El parser actual lee una fecha solo si cabe completa en una línea física.
- `requisitos`: en SERVIR se alcanzó el tope de 40 ítems con texto fragmentado ("Las prácticas preprofesionales no menor de tres" / "meses o hasta cuando se adquiera la condición de" / "Egresado." como tres requisitos distintos); en Corongo y Colasay, 0.
- Causa común: se trata cada línea física como una unidad semántica, pero las bases reales usan celdas de tabla y párrafos envolventes. Se abre T7.
- Los fixtures sintéticos de T6 no reprodujeron esta patología: por eso pasaban 48 comprobaciones sobre documentos que no se parecen a los reales.

L8. Resultado de T7 y T8 (2026-11-26), verificado por el padre y no solo reportado por el worker:
- Lectura de tablas y celdas partidas: `cronograma` pasó de 0 a 10 etapas en bases-2 (Corongo CAS 001-2025) y de 0 a 13 en bases-3 (Colasay CAS 001-2025), con fechas cotejadas contra `pdftotext -layout`: Corongo 2025-03-14, 2025-03-18→2025-03-31 y 2025-03-27→2025-03-31 (lista de días "27,28 y 31 de marzo"); Colasay 2025-12-16 a 2025-12-19→2025-12-22 y 2026-01-02.
- Requisitos: dejaron de fragmentarse. En bases-1 (SERVIR CAS 001-2026) el párrafo "Las prácticas preprofesionales no menor de tres meses…" vuelve a ser un requisito único; se pasó de 40 ítems fragmentados (tope) a 10 requisitos reales.
- bases-1 sigue con `cronograma = 0` y aviso: verificado que ese documento no trae tabla de fechas (SERVIR publica el cronograma aparte). Es ausencia real, no fallo del lector.
- Tope: el límite compartido de 40 truncaba bases reales en silencio (61 requisitos en Corongo, 57 en Colasay). Se separó en `MAXIMO_ETAPAS_CRONOGRAMA = 40` y `MAXIMO_REQUISITOS = 300`, y al alcanzar cualquiera de los dos se agrega un aviso explícito. Con el arreglo, Corongo devuelve 61 y Colasay 57.
- Pruebas: 79 comprobaciones en `tests/prueba_leer_pdf.py` (48 originales + 28 de T7 + 3 del tope). RED demostrado: con `MAXIMO_REQUISITOS = 40` fallan 2 de 79, entre ellas la que exige los 45 requisitos del fixture.
- Contrato intacto: mismas banderas de CLI y mismas claves de JSON.
