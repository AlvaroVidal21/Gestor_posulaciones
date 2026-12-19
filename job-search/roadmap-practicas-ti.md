> **Estado (2026-12-14): parkeado.** TI/IA dejó de ser ruta profesional por
> decisión del usuario: ahora busca entrar al mundo financiero desde abajo y
> crecer hacia Fraude, Riesgos y Cumplimiento. Este roadmap sirve como
> formación de bonus (SQL, Python, Power BI), no como plan de carrera.

# Roadmap de aprendizaje TI · era IA · 2026–2027

Libro de trabajo: `~/Escritorio/Roadmap_Aprendizaje_TI_IA_2027.xlsx` (11 hojas).
Ventana: 30/11/2026 → 27/06/2027 · 30 semanas · 9 h semanales (270 h).

Generador: `/tmp/generar_roadmap_aprendizaje.py` (no versionado).

## Qué reemplazó y por qué

El libro anterior (`Roadmap_Practicas_TI_2027.xlsx`, 13 hojas) era **operativo**: mercado,
canales, postulaciones enviadas, marco legal. Servía para ejecutar, pero no contenía una
ruta de aprendizaje: sin temas por semana, sin ejercicios, sin criterio de corrección y sin
nada real sobre IA. El usuario lo rechazó con estas palabras (2026-12-01): «revisalo, no me
convence, elimina el que estaba y creas uno mejorado, necesito un roadmap de aprendizaje
especialmente, bien detallado y en esta nueva era de la IA».

El archivo anterior **no se borró**: quedó archivado como
`job-search/anexo-operativo-practicas-2027.xlsx` porque contiene investigación que no debe
perderse (barrido de 48 avisos de LinkedIn, contactos, marco legal del trabajo remoto).
Si se quiere eliminar de verdad, hay que decirlo explícitamente.

## Estructura del libro nuevo

| Hoja | Para qué |
|---|---|
| `00_Inicio` | Qué cambió, las cuatro reglas del juego y cómo se usa cada semana |
| `01_Registro_Semanal` | **Núcleo.** 30 filas: tema, objetivo como capacidad, práctica, entregable, uso de IA y autochequeo |
| `02_Modulos` | Los 10 módulos, con justificación de por qué están en ese orden |
| `03_Proyectos` | 4 proyectos con criterio de aceptación verificable y error típico a evitar |
| `04_IA_Era` | Competencias de IA evaluables, régimen de uso y evidencia que lo sostiene |
| `05_Ejercicios` | 36 ejercicios con criterio de corrección binaria |
| `06_Autoevaluacion` | 18 competencias con 4 niveles y semana de cierre |
| `07_Recursos` | 19 recursos curados por módulo, casi todos gratis |
| `08_Elegibilidad` | Trámites que bloquean postulaciones (soporte) |
| `09_Postulaciones` | Estado de lo ya enviado (soporte) |
| `10_Fuentes` | Fuentes del libro, con fecha |

## Los 10 módulos

M0 Cimientos (sem 1–2) · M1 Python (3–7) · M2 SQL (8–11) · M3 Frontend (12–15) ·
M4 Backend y APIs (16–19) · M5 Calidad y CI (20–21) · M6 IA con criterio (22–24) ·
M7 Seguridad y despliegue (25–26) · M8 Datos y BI (27–28) · M9 Salida profesional (29–30).

El orden es de dependencia técnica real, no temático: no se puede verificar código generado
sin saber escribir tests, y no se puede diseñar un contrato de API sin entender HTTP.

## Las cuatro reglas

1. **Primero el intento, después la IA.** Mínimo 15 minutos de trabajo propio y una duda
   escrita antes de consultar.
2. **Ningún código sin verificación.** Se acepta solo si un test propio demuestra que hace
   lo que debe, incluidos los casos de error.
3. **Si no lo podés explicar, no es tuyo.** Antes de cada commit, explicar en voz alta lo nuevo.
4. **9 horas semanales fijas.** 5 h estudio, 3 h proyecto, 1 h repaso y postulaciones.

## Por qué la IA entra así y no como curso de prompts

Evidencia verificada el 2026-12-01:

- **Anthropic (ene. 2026):** quienes codificaron con asistencia de IA obtuvieron **17% menos
  dominio** en conceptos usados minutos antes, frente a quienes lo hicieron a mano. Importó
  más *cómo* se usó que el hecho de usarla.
  → https://www.anthropic.com/research/AI-assistance-coding-skills
- **NACE (18 nov. 2026):** cerca de **4 de cada 5 empleadores** valoran que el candidato sepa
  cuándo usar IA y cuándo no, por encima del conocimiento de herramientas.
  → https://www.naceweb.org/job-market/trends-and-predictions/employers-want-ai-skills-but-draw-lines-around-ai-use
- **Reed.ai / Codility (2026):** los procesos junior entregan código generado con defectos y
  evalúan si el candidato lo revisa, lo explica y **prueba el arreglo con un test**.
  → https://www.reed.ai/articles/hiring-engineers-verify-ai
- **arXiv 2604.06342 (abr. 2026):** 56% de los procesos no evalúa habilidades de IA generativa,
  o lo hace parcialmente. La ventaja está en demostrarla con artefactos propios.

Conclusión de diseño: producir código dejó de ser el diferencial; **verificar** lo es. Por eso
`04_IA_Era` define ocho competencias evaluables y la semana 23 se dedica a auditar fragmentos
generados con fallas plantadas.

## Decisiones que se conservan del libro anterior (2026-11-27)

- Se postula también a avisos que piden «últimos ciclos» o egresado.
- Remoto e híbrido primero; presencial aceptado en Cercado, La Victoria, Miraflores y San Isidro.
- La subvención **no** es criterio de decisión: el filtro real es horario, modalidad y stack.
- `AV-CV-R2.pdf` es el CV de prácticas y `AV-CV-EN.pdf` el de boards internacionales.
- Dos récords distintos: IDAT para el convenio de tres partes; UNMSM (promedio 15.182) para
  formularios universitarios extranjeros.

## Progreso

El libro no tiene puntaje: la verificación es binaria por semana (`Hecho`) y por ejercicio
(`Criterio de corrección`). La portada calcula el avance con `COUNTIF` sobre la columna Estado.
