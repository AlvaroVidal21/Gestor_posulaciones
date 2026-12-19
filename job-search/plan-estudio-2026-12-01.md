# Plan de estudio — semana del 2026-12-01

> **Histórico: no usar para actuar.** Es anterior a la meta vigente e incluye prácticas y puestos de TI, que ya
> no se buscan. Lo vigente está en `profile.md` y `strategy.md`.

Derivado de `app/roadmap.php` (27 hitos, 111 subpuntos, 3 rutas), de las brechas declaradas
en `job-search/jobs.json` y de `job-search/auditoria-2026-12-01.md`.
Estado de partida: la tabla `roadmap_progreso` tiene **0 filas**, así que todo el roadmap está
en `pendiente`. Este plan no corrige progreso: elige qué seis hitos atacar primero.

Convención de claves: el hito se cita con su clave (`fr_t1`); el subpunto, como
`hito/subpunto` (ej. `fr_t1/s1`). Todas las claves de este documento existen en
`app/roadmap.php` y se pueden revisar con grep.

## 1. Resumen ejecutivo

El puesto en el MTPE termina estos días, así que la disponibilidad para entrevistas y para
empezar es inmediata: cualquier llamada de los cinco procesos abiertos (Santander vía
Manpower, operaciones de transferencia, BBVA vía Trust, cobranzas en Fadicc y fraude/disputas
en Sezzle) puede caer esta semana. Los avisos abiertos se concentran en tres frentes: back
office bancario, fraude con datos y datos/BI (UPCH y EY son las dos opciones frescas del
escalón 1). Como no hay progreso registrado que respetar, la selección se hace sobre las
brechas **declaradas** en `jobs.json`, no sobre lo ya avanzado. La semana va a seis hitos
(≈10,5 h): reglas SQL de anomalías y disputas para Sezzle, SPLAFT para la familia
banca/cumplimiento, control interno para riesgo y back office, y modelado + KPIs para las
prácticas de datos. Criterio único: cada hito elegido cubre una brecha textual de un aviso
abierto y deja un entregable que se puede pegar en la entrevista o en el portafolio.

## 2. Tabla por ruta

| Ruta | Clave | Hitos totales | Conceptuales | Técnicos | Subpuntos |
|---|---|---|---|---|---|
| R1 · Prácticas Preprofesionales en TI | `ti_practicas` | 10 | 5 | 5 | 43 |
| R2 · Fraude Entry Level | `fraude_entry` | 9 | 5 | 4 | 36 |
| R3 · Riesgo, Cumplimiento & MIS con Datos | `riesgo_mis` | 8 | 4 | 4 | 32 |
| **Total** | | **27** | **14** | **13** | **111** |

Conteos tomados de `roadmap_rutas()` (no estimados): 14 hitos conceptuales y 13 técnicos sobre
27. La ruta con más carga es R1; la que menos hitos tiene es R3, pero es la de mejor encaje
declarado en `strategy.md`.

## 3. Prioridad de la semana — 6 hitos

| # | Clave | Título | Ruta | Carril | Horas | Proceso que lo pide hoy |
|---|---|---|---|---|---|---|
| 1 | `fr_t1` | SQL para detección de anomalías | `fraude_entry` | Técnico | 1,5–2 | Sezzle Risk & Disputes, Sezzle Fraud & Disputes, Sezzle Chargeback Ops, EY |
| 2 | `fr_c3` | Contracargos (chargebacks) y disputas | `fraude_entry` | Conceptual | 2 | Sezzle Risk & Disputes / Fraud & Disputes / Chargeback Ops |
| 3 | `fr_c4` | Marco SPLAFT, KYC / KYB y UIF-SBS | `fraude_entry` (salida a R3) | Conceptual | 1,5 | Manpower SPLAFT, Bonus Prevención de Fraude, back office bancario |
| 4 | `rm_c1` | Gestión de riesgos y control interno | `riesgo_mis` | Conceptual | 2 | Santander vía Manpower, holding financiero, banco confidencial (Riesgo) |
| 5 | `ti_c4` | Diseño de KPIs de negocio | `ti_practicas` | Conceptual | 1,5 | UPCH (data/BI), EY, back office Santander |
| 6 | `ti_c3` | Modelado dimensional para BI | `ti_practicas` | Conceptual | 2 | UPCH, Prosegur (BI y operaciones) |

### 1. `fr_t1` · SQL para detección de anomalías — carril técnico, ruta `fraude_entry`

- **Por qué ahora:** `sezzle-8040748003` (Risk & Disputes) pide como deseable «SQL o herramientas
  de análisis» y `sezzle-8040739003` «SQL o Excel»; `computrabajo-liderman-analista-monitoreo-fraude`
  exige «Experiencia como operador de monitoreo transaccional (fraudes financieros)» y declara la
  brecha «1 año en monitoreo transaccional de fraude (obligatorio)». EY pide SQL avanzado. Es el
  único entregable de la semana que se puede mostrar en pantalla durante una prueba técnica.
- **Tarea (1,5–2 h):** armar en SQLite una tabla sintética `tx(id, cliente_id, monto, fecha_hora,
  canal, ip_dispositivo)` con ~200 filas inventadas (nunca datos reales) y escribir **5 reglas**:
  (a) velocidad ≥3 transacciones en menos de 10 minutos con `LAG()` (`fr_t1/s1`); (b) monto mayor a
  3× el `AVG()` histórico del mismo cliente (`fr_t1/s2`); (c) operación entre 00:00 y 05:00 en canal
  web sin uso previo en ese horario (`fr_t1/s3`); (d) misma IP asociada a ≥3 clientes distintos
  (`fr_t1/s4`); (e) duplicado exacto cliente+monto dentro de 24 h. Cada regla lleva consulta,
  criterio de alerta en una línea y salida esperada (cuántas alertas debe devolver el dataset).
- **Entregable:** `job-search/evidencia/fr_t1-reglas.sql` + `fr_t1-salidas.txt` con las 5 salidas.

### 2. `fr_c3` · Contracargos (chargebacks) y disputas — carril conceptual, ruta `fraude_entry`

- **Por qué ahora:** tres de los avisos abiertos de Sezzle son de disputas (`Risk & Disputes
  Intern`, `Fraud & Disputes Intern`, `Chargeback Operations Intern`) y dos de ellos piden como
  deseable «Conocimiento de disputas de tarjetas» y «Conocimiento de reglas de redes de tarjetas»;
  `sezzle-8040733003` declara la brecha «Sin experiencia en redes de tarjetas». Es el vocabulario
  operativo que se nombra en la brecha de R2 y el que se usa en la primera llamada.
- **Tarea (2 h):** escribir el flujo de un desconocimiento de consumo en 6 pasos, con los cinco
  roles del circuito —tarjetahabiente, banco emisor, marca, adquirente y comercio— (`fr_c3/s1`);
  clasificar 4 casos sintéticos en fraude externo real / error operativo o duplicado / fraude
  amistoso (`fr_c3/s2`), anotando en cada uno la evidencia que lo decide —3DS/OTP, comprobante de
  entrega, IP, historial previo— (`fr_c3/s3`); cerrar con plazos de atención y un guion de
  comunicación al cliente sin confrontar (`fr_c3/s4`).
- **Entregable:** `job-search/evidencia/fr_c3-flujo-disputas.md` con el flujo, la tabla de 4 casos
  tipificados y una línea de «qué evidencia pediría» por caso.

### 3. `fr_c4` · Marco SPLAFT, KYC / KYB y UIF-SBS — carril conceptual, ruta `fraude_entry` (sirve a R3)

- **Por qué ahora:** `computrabajo-manpower-asistente-splaft` declara «SPLAFT es indispensable y
  no está en el CV: habría que acreditarlo con un curso corto antes de postular» (la ficha cerró
  el 2026-12-01 con 404, pero es la misma familia que el Asistente de Back Office de Santander y
  que el Analista Jr. de Riesgo del banco confidencial). `computrabajo-bonus-analista-junior-prevencion-fraude`
  declara «PLAFT/PEP no documentado» con `mandatory_gap: true`.
- **Tarea (1,5 h):** tabla de 5 filas —KYC, KYB, debida diligencia simplificada, general y
  reforzada (PEP), y la diferencia entre operación inusual y operación sospechosa con ROS a
  UIF-SBS— cada una con definición de una línea y **un ejemplo propio**: alta de proveedores en
  Grupo V&V, apertura de cuentas, pago de órdenes de servicio en EMAPE (`fr_c4/s1`, `fr_c4/s2`,
  `fr_c4/s3`). Cerrar con 3 líneas de frontera: fraude busca pérdida directa, PLAFT busca origen
  ilícito de fondos (`fr_c4/s4`).
- **Entregable:** `job-search/evidencia/fr_c4-splaft.md`, una página, con la tabla y la frontera.

### 4. `rm_c1` · Gestión de riesgos y control interno — carril conceptual, ruta `riesgo_mis`

- **Por qué ahora:** el holding financiero (`bumeran-analista-operaciones-transferencia`, S/ 2.187,5)
  y Santander vía Manpower (`computrabajo-manpower-asistente-backoffice-santander`, S/ 2.500 + planilla)
  son operación con controles; el banco confidencial de Bumeran («Analista Jr. de Riesgo», prioridad 62)
  y Prestamype («Analista Jr de Riesgos Factoring», 66*) son R3 puro. La brecha declarada de R3 es
  justamente control interno.
- **Tarea (2 h):** matriz 5×5 de Probabilidad × Impacto (`rm_c1/s1`) con 5 riesgos de procesos que
  ya vivió: pago sin documento de sustento, faltante de inventario, promesa de pago incumplida,
  duplicado de registros y orden de servicio sin conformidad. Por cada riesgo: riesgo inherente,
  riesgo residual (`rm_c1/s2`), control preventivo vs. detectivo (`rm_c1/s3`), responsable, evidencia
  y fecha objetivo (`rm_c1/s4`).
- **Entregable:** `job-search/evidencia/rm_c1-matriz-riesgos` (xlsx o md) con las 5 filas completas.

### 5. `ti_c4` · Diseño de KPIs de negocio — carril conceptual, ruta `ti_practicas`

- **Por qué ahora:** UPCH («Practicante Profesional de Inteligencia Comercial Data y BI», prioridad
  70) es la única práctica de datos fresca del escalón 1 y EY («Asistente Jr de Análisis de Datos»,
  58) es la otra; Santander exige «Excel intermedio» con validación de indicadores. Además
  `sezzle-8009616003` declara la brecha «Nivel real de Excel/Google Sheets y de análisis de datos no
  declarado». Brecha de R1: KPIs.
- **Tarea (1,5 h):** 3 fichas de KPI con nombre, fórmula exacta numerador/denominador, fuente,
  frecuencia de corte y umbral de acción (`ti_c4/s1`, `ti_c4/s3`): tasa de respuesta por postulación,
  recupero de cartera del tramo temprano y % de registros con documento de sustento. Marcar cuál es
  indicador líder y cuál rezagado (`ti_c4/s4`) y dejar escrito qué métrica de vanidad se descartó y
  por qué (`ti_c4/s2`).
- **Entregable:** `job-search/evidencia/ti_c4-fichas-kpi.md` con las 3 fichas y la descartada.

### 6. `ti_c3` · Modelado dimensional para BI — carril conceptual, ruta `ti_practicas`

- **Por qué ahora:** la brecha declarada de R1 incluye modelado; UPCH y Prosegur («Analista de
  Datos/BI y Operaciones») piden tableros, y hoy los tableros propios salen de una sola tabla
  plana, que es exactamente lo que la entrevista técnica de BI cuestiona.
- **Tarea (2 h):** dibujar el esquema estrella de un tablero de cobranzas con el grano declarado
  («una fila = una gestión de cobranza del día X al cliente Y por el canal Z»), separando hechos de
  dimensiones (`ti_c3/s1`) y justificando en dos líneas por qué rinde mejor que una sábana plana
  (`ti_c3/s2`); relaciones 1:N en dirección única, sin muchos-a-muchos ni filtros bidireccionales
  (`ti_c3/s3`); tabla calendario dedicada con jerarquía año–trimestre–mes–día (`ti_c3/s4`).
- **Entregable:** `job-search/evidencia/ti_c3-esquema-estrella.md` con el diagrama (o su captura) y
  las justificaciones.

## 4. Subpuntos que no se pueden saltear

Lista literal del roadmap para los 6 hitos elegidos: si no se puede explicar en voz alta sin leer,
el hito no pasa a `dominado`. Los 24 subpuntos de los seis hitos:

| Hito | Subpunto | Texto del roadmap |
|---|---|---|
| `fr_t1` | `fr_t1/s1` | Regla de velocidad: detectar ≥3 transacciones en menos de 10 minutos con LAG() |
| `fr_t1` | `fr_t1/s2` | Pico de monto: comparar transacción actual vs. AVG() histórico del mismo cliente |
| `fr_t1` | `fr_t1/s3` | Horarios o canales atípicos (ej. madrugada en canal web sin uso previo) |
| `fr_t1` | `fr_t1/s4` | Cruzar misma IP, correo o dispositivo asociado a múltiples cuentas distintas |
| `fr_c3` | `fr_c3/s1` | Roles del flujo: tarjetahabiente, banco emisor, marca (Visa/MC), adquirente y comercio |
| `fr_c3` | `fr_c3/s2` | Diferenciar fraude externo real vs. error operativo/duplicado vs. fraude amistoso |
| `fr_c3` | `fr_c3/s3` | Identificar evidencias básicas de disputa (3DS/OTP, entrega, IP, historial previo) |
| `fr_c3` | `fr_c3/s4` | Entender plazos de atención y comunicación con el cliente sin confrontar |
| `fr_c4` | `fr_c4/s1` | Definir KYC (Conoce a tu cliente) y KYB (Conoce a tu negocio/proveedor) |
| `fr_c4` | `fr_c4/s2` | Diferenciar debida diligencia simplificada, general y reforzada (PEP) |
| `fr_c4` | `fr_c4/s3` | Distinguir operación inusual (requiere análisis) vs. operación sospechosa (ROS a UIF-SBS) |
| `fr_c4` | `fr_c4/s4` | Explicar dónde se cruzan Fraude (pérdida directa) y PLAFT (origen ilícito de fondos) |
| `rm_c1` | `rm_c1/s1` | Construir una matriz Probabilidad × Impacto con criterios claros |
| `rm_c1` | `rm_c1/s2` | Diferenciar riesgo inherente (sin controles) vs. riesgo residual (con controles) |
| `rm_c1` | `rm_c1/s3` | Distinguir control preventivo (evita el error) vs. detectivo (lo descubre después) |
| `rm_c1` | `rm_c1/s4` | Definir planes de mitigación con responsable, evidencia y fecha objetivo |
| `ti_c4` | `ti_c4/s1` | Redactar ficha de KPI: nombre, fórmula exacta (numerador/denominador) y fuente |
| `ti_c4` | `ti_c4/s2` | Distinguir métricas de vanidad (conteos sueltos) vs. métricas accionables |
| `ti_c4` | `ti_c4/s3` | Definir frecuencia de corte y umbral de alerta (qué se hace si cae) |
| `ti_c4` | `ti_c4/s4` | Diferenciar indicador líder (predictivo) vs. indicador rezagado (resultado) |
| `ti_c3` | `ti_c3/s1` | Diferenciar tabla de hechos (eventos/métricas) de tabla de dimensiones (atributos) |
| `ti_c3` | `ti_c3/s2` | Explicar por qué un esquema estrella rinde mejor que una sábana plana en BI |
| `ti_c3` | `ti_c3/s3` | Evitar relaciones muchos-a-muchos y filtros bidireccionales innecesarios |
| `ti_c3` | `ti_c3/s4` | Diseñar una tabla calendario dedicada para cálculos de tiempo |

## 5. Qué dejar para después

- **`fr_c1` Tipologías de fraude digital en Perú (R2, conceptual).** Su contenido se cubre de paso
  al preparar `fr_c3/s2` (fraude externo vs. amistoso) y los cursos Ethical Hacker (Cisco, 2026) y
  Fundamentos de Ciberseguridad (Google, 2024) ya dan MFA/OTP y SIM swapping; ningún aviso abierto lo
  pide textualmente, así que no produce entregable nuevo esta semana.
- **`fr_t4` Certificado PLAFT SBS + glosario operativo (R2, técnico).** Es trámite e inscripción en el
  portal SBS, no entra en 1–2 h; primero se domina `fr_c4` (mismo contenido, conceptual) y se certifica
  la semana siguiente, cuando el nombre del curso ya se puede poner en el CV y en `Acciones`.
- **`ti_t1` SQL sólido de entrevistas (R1, técnico).** Su contenido se practica esta semana dentro de
  `fr_t1` (mismas Window Functions, CASE WHEN y agregaciones); las 10 consultas de su práctica se
  retoman en la semana 2 para no duplicar esfuerzo con dos hitos que entrenan lo mismo.

## 6. Cómo se verifica el avance

**Marcar en la página.** Abrir `/roadmap.php`, elegir la pestaña de la ruta y ubicar la tarjeta del
hito. Cada hito tiene tres controles:

1. **Checklist de bases**: un botón por subpunto (`accion=toggle_subpunto`). Al marcarlos, el estado
   del hito se recalcula solo: 0 marcados → `pendiente`, algunos → `en_curso`, todos → `dominado`.
2. **Botones de estado**: «Marcar en curso» / «Marcar dominado» (`accion=estado_hito`), para cuando
   el avance no viene del checklist.
3. **Apuntes** (`accion=notas_hito`): una línea por hito, ideal para la ruta del archivo de evidencia.

Los filtros *Pendientes / En curso / Dominados* y los contadores por ruta y por carril sirven de
tablero: al cierre del domingo se mira el carril, no la sensación.

**Regla de honestidad:** `dominado` exige entregable guardado **y** explicación en voz alta sin leer
**y** una pregunta de seguimiento contestada («¿y si el falso positivo es alto?», «¿qué pasa si la
regla dispara de noche?»). Empezar y marcar `dominado` el mismo día invalida el marcador.

**Qué evidencia guardar por hito** (carpeta nueva `job-search/evidencia/`):

| Hito | Evidencia | Formato |
|---|---|---|
| `fr_t1` | 5 reglas SQL + salida de cada una sobre el dataset sintético | `fr_t1-reglas.sql` + `fr_t1-salidas.txt` |
| `fr_c3` | Flujo de 6 pasos, tabla de 4 casos tipificados, qué evidencia pedir | `fr_c3-flujo-disputas.md` |
| `fr_c4` | Tabla KYC/KYB/PEP/ROS con un ejemplo propio por fila y la frontera fraude–PLAFT | `fr_c4-splaft.md` |
| `rm_c1` | Matriz 5×5 con inherente, residual, control, responsable, evidencia y fecha | `rm_c1-matriz-riesgos` |
| `ti_c4` | 3 fichas de KPI con fórmula, fuente, frecuencia y umbral | `ti_c4-fichas-kpi.md` |
| `ti_c3` | Diagrama estrella con grano declarado y tabla calendario | `ti_c3-esquema-estrella.md` |

En el campo **Apuntes** del hito va solo la ruta del archivo (`evidencia/fr_t1-reglas.sql`), no el
contenido: la página es el índice, el archivo es la prueba. Si un hito queda `en_curso` con un
subpunto marcado al cerrar la semana, pasa a la siguiente sin culpa; si queda `pendiente`, no se
toca: no entró en el plan.

Opcional: el botón «→ Marca personal» copia el hito a la bitácora de contenido, útil si se quiere
publicar la evidencia como nota de LinkedIn o video corto.

## 7. Guion de 60 segundos por ruta

Reglas para los tres: sólo hechos del perfil; nada de «actualmente me encuentro trabajando» (el
puesto del MTPE terminó); no atribuir herramientas no declaradas (UiPath, SAP, macros propias de
Excel en un empleo concreto, regresión); el inglés es **B1 declarado** y se dice así.

### R1 · `ti_practicas` — Datos, BI y automatización

> Estudié Ciencia Política en San Marcos y hoy estoy en Desarrollo de Sistemas en IDAT, así que
> combino lectura de negocio con construcción. En todos mis puestos trabajé con datos: en la Red de
> Salud de Huarochirí armé reportes de ejecución presupuestal y saldos con Excel, Power BI y Python;
> en Inversiones e Innovaciones Cristhi automaticé reportes de pagos y saldos; mi puesto más reciente
> fue Analista de Información en el MTPE, en la Encuesta de Demanda Ocupacional. Además construí mi
> propio gestor de postulaciones en PHP puro con SQLite y PostgreSQL, donde practico modelado,
> consultas y tableros. Mi Excel es avanzado con Power Query y Power Automate, y me estoy
> especializando en Pandas. Esta semana estoy cerrando un esquema estrella y tres fichas de KPI con
> fórmula y umbral, para no llegar con métricas decorativas. Busco una práctica o puesto entry de
> datos o BI donde mi primer aporte sea ordenar y validar la información.

### R2 · `fraude_entry` — Prevención de fraude, disputas y chargebacks

> Vengo de gestión de cobranzas y calidad: en Grupo V&V fui asesor de cobranzas y analista de
> calidad, monitoreando llamadas e indicadores, negociando pagos y registrando cada gestión con su
> tipificación. Después pasé a análisis de datos y control documental en el sector público: órdenes,
> pagos pendientes, saldos y trazabilidad, con SQL y Excel. Tengo base técnica en ciberseguridad
> —Ethical Hacker de Cisco y Fundamentos de Ciberseguridad de Google— y sé SQL: estoy escribiendo
> reglas de detección de anomalías por velocidad de transacciones, monto atípico contra el promedio
> del cliente, horario inusual e IP compartida entre cuentas. Cumplo los filtros de las mesas de
> fraude: historial crediticio limpio y disponibilidad inmediata. Esta semana estoy estudiando el
> flujo de disputas y contracargos con roles, plazos y evidencias. Busco entrar a operaciones de
> fraude o disputas donde el primer aporte sea no cerrar un caso sin tipificar.

### R3 · `riesgo_mis` — Riesgo, cumplimiento y MIS con datos

> Estudié Ciencia Política en San Marcos y Derecho Internacional en Colombia, y llevo años trabajando
> donde la norma se vuelve proceso: control presupuestal, órdenes, contratos, cobros y trazabilidad
> documental en SERPAR, EMAPE, ONPE y el MTPE. Manejo SIAF, SIGAM y SIGA. Lo que me diferencia es que
> además construyo: SQL en SQLite y PostgreSQL, Power BI para tableros y Python con Pandas para
> conciliar dos bases y sacar sólo las discrepancias, en vez de revisar muestras a mano. Tengo un
> curso de Estados Financieros de 220 horas, así que puedo leer un balance y calcular liquidez,
> endeudamiento y morosidad. Esta semana estoy armando una matriz de riesgos con riesgo inherente y
> residual, y un mapa de SPLAFT, KYC y reporte de operaciones sospechosas. Busco un rol de riesgo
> operacional, cumplimiento o MIS donde la norma y los datos se toquen.

**Nota de uso:** el guion se dice completo en la primera llamada, y después se recorta a 30 segundos
conservando sólo la primera frase y la última. La frase de la semana («esta semana estoy…») se cambia
por el hito realmente `en_curso` o `dominado` en `/roadmap.php`, no por el plan.
