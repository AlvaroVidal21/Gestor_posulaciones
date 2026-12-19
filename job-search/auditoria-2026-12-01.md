# Auditoría de vacantes — 2026-12-01

> **Histórico: no usar para actuar.** Es anterior a la meta vigente e incluye prácticas y puestos de TI, que ya
> no se buscan. Lo vigente está en `profile.md` y `strategy.md`.

Alcance: `job-search/jobs.json` (62 vacantes) y cruce de solo lectura contra
`database/gestor_postulaciones.sqlite` (`postulaciones.url_oferta`).
Escalera de prioridad usada: la declarada en `profile.md` § «Prioridad de búsqueda declarada
(2026-12-01)» y `strategy.md` § «Escalera declarada el 2026-12-01».

Dos aclaraciones de método, para que los números sean reproducibles:

- **Prioridad** = la de `job-search/rank_jobs.py` con los pesos de `config.json`
  (A 0.40, B 0.35, C 0.15, D 0.10), renormalizada sobre los ejes que tienen puntaje.
  Se marca con `*` cuando `score_confidence` es `provisional` o falta algún eje.
- **Deduplicación previa**: se eliminó el duplicado de Inetum y la fusión de datos se
  detalla en §1. El archivo pasó de 63 a 62 objetos.

## 1. Resumen

- **Total de vacantes: 62** (63 antes de deduplicar; ver nota al final de esta sección).
- Por `status`: **45 `verified_open`**, **9 `lead`**, **8 `closed`**.

| `status` | Vacantes | % |
|---|---|---|
| `verified_open` | 45 | 72,6 % |
| `lead` | 9 | 14,5 % |
| `closed` | 8 | 12,9 % |
| **Total** | **62** | **100 %** |

Por fuente (agrupada por portal; `source` conserva el detalle de cada ficha):

| Portal | Vacantes |
|---|---|
| Computrabajo | 24 |
| LinkedIn | 11 |
| Bumeran | 10 |
| Greenhouse (Sezzle) | 5 |
| INDECOPI (gob.pe) | 3 |
| MIGRACIONES (portal oficial) | 2 |
| Indeed | 1 |
| Jobomas | 1 |
| Mipleo | 1 |
| Hiring Room | 1 |
| Interdiligence | 1 |
| Applyre | 1 |
| Emploive | 1 |
| **Total** | **62** |

Antigüedad de `checked_on` al 2026-12-01:

| Métrica | Valor |
|---|---|
| Mediana | 5 días |
| Máxima | 47 días |
| Mínima | 3 días |
| Vacantes con más de 30 días | **11** (5 `verified_open`, 3 `lead`, 3 `closed`) |

Fechas presentes: 2026-11-26 (42), 2026-10-28 (7), 2026-11-28 (5), 2026-10-15 (4),
2026-11-08 (2), 2026-11-27 (2).

**Deduplicación aplicada.** Se conservó **Inetum — «Analista datos Junior»**
(`id: linkedin-4492060231`, `source: LinkedIn Jobs Perú (ficha directa)`, `checked_on`
2026-11-28, 23 claves con dato) y se eliminó `id: linkedin-4465580603`
(`source: LinkedIn Jobs`, `checked_on` 2026-10-15, 22 claves con dato). La conservada es la
más completa: tiene `found_on`, `score_confidence: estimated` (la otra era `provisional`),
`requirements.unclear` con tres entradas y `location` con el detalle de sede. Se fusionó en
la conservada todo lo que solo estaba en la descartada: su URL en `other_source_urls`, sus
tres entradas de `evidence`, las `gaps` «Excel intermedio no demostrado» y «No inferir
duración de experiencia sumando periodos superpuestos…», el `warnings` de las 69 solicitudes
y la `recommendation` ampliada. No se tocó ningún otro objeto.

## 2. Clasificación según la escalera

Criterio de decisión, aplicado en este orden de precedencia:

1. **`entry-datos`** — práctica (pre)profesional o puesto entry/junior cuyo **objeto
   declarado** es datos, BI, reporting o inteligencia de datos. El escalón 1 no restringe
   el dominio del empleador.
2. **`financiero`** — call center, cobranzas, back office, atención al cliente o rol
   analítico-operativo cuyo **dominio de negocio** es financiero: banca, financieras, cajas,
   deudas y cobranzas, trading, fintech, seguros de crédito, tesorería y fraude. Incluye
   campañas operadas por un BPO para una entidad financiera (caso BBVA).
3. **`excluida`** — queda fuera de la escalera declarada hoy: telefonía, retail, ventas o
   comisión como ingreso, otros servicios (alarmas, marketplace), logística no financiera,
   desarrollo de software, ciberseguridad y sector público. «Excluida» no significa mala
   vacante: significa **no priorizable con la escalera del 2026-12-01**.
4. **`sin clasificar`** — falta el dato que decide: el título y la empresa no permiten saber
   si el dominio es financiero (típico: BPO de cobranzas sin cliente declarado).

| Clase | Criterio usado | Total | `verified_open` | `lead` | `closed` |
|---|---|---|---|---|---|
| `entry-datos` | Práctica o junior en datos/BI como objeto del puesto | 5 | 5 | 0 | 0 |
| `financiero` | Call center, cobranzas, back office o analítica en dominio financiero | 31 | 26 | 3 | 2 |
| `excluida` | Telefonía, retail, ventas, otros servicios, desarrollo, ciber o sector público | 19 | 11 | 5 | 3 |
| `sin clasificar` | No se puede decidir por título/empresa | 7 | 3 | 1 | 3 |
| **Total** | | **62** | **45** | **9** | **8** |

`entry-datos` (5): Prosegur Alarms · UPCH «Practicante de Inteligencia Comercial Data y BI» ·
Inetum · EY · Tottus.

Las 7 `sin clasificar` y el motivo concreto:

| Vacante | `status` | Por qué no se puede decidir |
|---|---|---|
| telemarketpro — BackOffice Seguimiento | `verified_open` | El aviso no declara cliente ni rubro; «seguir instalaciones» admite telefonía, alarmas o servicios |
| Partner Service S.A.C. — Asesor de Canales Escritos | `verified_open` | BPO sin cliente declarado (mismo empleador que otra vacante de call center genérico) |
| Confidencial (Bumeran) — Asistente de Procesos y Gestión de Riesgos | `verified_open` | Empleador confidencial; el contenido es BPM/procesos (Visio, Bizagi, Lean), no una función financiera declarada |
| RCS Capital Humano — Asesor de Cobranzas «Telefónica» Remoto | `lead` | «Telefónica» puede ser la operadora (excluida) o el canal telefónico (elegible); el cliente no se declara |
| Target Marketing — Back Office Call Center Procesos y Reportería | `closed` | BPO; el aviso menciona productos financieros como deseable pero no identifica la campaña |
| Partner Service — Asesor de Call Center remoto | `closed` | BPO sin cliente declarado; sólo «atención a clientes peruanos» |
| Pentafon — Ejecutivo Atención a Clientes por Chat | `closed` | Cierre anunciado por la empresa; sin cliente ni rubro |

Casos de borde que sí se resolvieron y conviene dejar explícitos: **Fadicc** (empleador
industrial, pero la función es cobranzas → `financiero`), **Super Food Holding** (empleador
de alimentos, función de tesorería → `financiero`), **Caja Arequipa** (caja municipal,
atención en agencia → `financiero`), **Tottus** (retail, pero el puesto es Data Analyst →
`entry-datos`, porque el escalón 1 no restringe dominio) y los **cinco Sezzle** (fintech;
prácticas y analista de fraude/disputas → `financiero`, no `entry-datos`: el objeto es
operación de fraude, no BI).

## 3. Elegibles abiertas y no postuladas

Cruce por URL normalizada contra `postulaciones.url_oferta`: minúsculas, sin esquema, sin
subdominio `www`/de país, sin query ni fragmento, sin barra final y, en LinkedIn, por el
**id numérico** de la ficha (`/jobs/view/<slug>-<id>` y `/jobs/view/<id>` son la misma
vacante). Se considera también `other_source_urls` de cada vacante.

Resultado del cruce: **11 de 62** vacantes coinciden con una postulación registrada
(telemarketpro, Grupo Recupera ×2, Sezzle Fraud Operations Analyst, Sip, A365, Verisure,
campaña BBVA, BCP, Tottus, Inetum). Las 51 restantes no coinciden; de ellas, **22 son
elegibles abiertas y no postuladas** (3 `entry-datos` + 19 `financiero`).

### `entry-datos` (escalón 1)

| Vacante | Empresa | Prioridad | Días desde `checked_on` | Salario |
|---|---|---|---|---|
| Analista de Datos/BI y Operaciones – Contact Center | Prosegur Alarms | 75* | 47 | sin dato |
| Practicante Profesional de Inteligencia Comercial Data y BI | Universidad Peruana Cayetano Heredia | 70 | 5 | A convenir; convenio de prácticas |
| Asistente Jr de Analisis de Datos | EY | 58 | 3 | sin dato |

### `financiero` (escalón 2, sólo dominio financiero)

| Vacante | Empresa | Prioridad | Días | Salario |
|---|---|---|---|---|
| Asesor de Cobranzas | BKC Business Solutions | 76 | 3 | sin dato |
| Asistente de Back Office Operaciones Bancarias (Santander) | ManpowerGroup Perú | 76 | 5 | S/ 2.500 + planilla completa desde el primer día |
| Asistente Administrativo Back Office de Cobranzas | Geincos | 76* | 47 | S/ 1,300 fijo + hasta S/ 300 de comisión + S/ 50 movilidad… |
| Risk & Disputes Intern | Sezzle | 73 | 5 | $800 USD mensuales como contratista independiente |
| Fraud & Disputes Intern | Sezzle | 73 | 5 | $800 USD mensuales como contratista independiente |
| Teleoperador de Cobranza remoto | RECSA | 73 | 5 | S/1.230 + bonos; el título anuncia +S/1.600 |
| Chargeback Operations Intern | Sezzle | 72 | 5 | $800 USD mensuales como contratista independiente |
| Analista de Operaciones de Transferencia | Holding financiero (confidencial) | 70 | 5 | S/ 2.187,5; planilla directa |
| Fraud Operations Intern | Sezzle | 68 | 5 | $800 USD brutos mensuales |
| Analista de Back Office (Banca de Inversión / Tesorería) - Temporal | Trust Consulting (cliente BBVA) | 67 | 5 | sin dato; planilla con bonos y movilidad |
| Analista Jr de Riesgos Factoring | Prestamype | 66* | 5 | sin dato |
| Asistente del Área de Cobranzas (empresa industrial) | Fadicc S.A. | 66 | 5 | S/1.600; contrato por necesidades del mercado |
| Asistente del SPLAFT y Cumplimiento | ManpowerGroup Perú | 65 | 5 | A convenir; contrato por necesidades del mercado |
| Representante de Servicios (agencias Surquillo y San Juan de Miraflores) | Caja Arequipa | 64 | 5 | A convenir; contrato por inicio o incremento de actividad |
| Analista Jr. de Riesgo | Banco (confidencial, Bumeran) | 62 | 5 | S/ 2.187,5 |
| Analista de Tesorería y Extornos | Super Food Holding | 61 | 5 | sin dato; planilla con beneficios del Club Intercorp |
| Supervisor Junior de Prevención de Fraude y Financiero | Bonus | 61 | 5 | S/1.800 mensuales; ingreso a planilla, pago a fin de mes |
| Analista de Monitoreo de Fraude | LIDERMAN | 60 | 5 | A convenir; contrato por obra determinada o servicio específico |
| Analista de Investigación de Fraude | LIDERMAN | 48 | 5 | A convenir |

Tres notas de integridad de este listado:

- **Bonus — Analista Junior de Prevención de Fraude** (prioridad 69) queda **fuera** de la
  tabla: la URL no coincide, pero un cruce secundario por empresa+puesto la empareja con la
  postulación id 13 (estado `Postulado`), y su propio `recommendation` dice «POSTULACIÓN YA
  REGISTRADA». Contarla como no postulada sería un falso negativo.
- **Inetum** ya está postulada (id 1). Sólo se detecta gracias a la fusión: la URL de la base
  es la ficha antigua `…-4465580603`, que ahora vive en `other_source_urls` de la vacante
  conservada. Sin la fusión, la vacante habría aparecido como «no postulada».
- **Caja Arequipa** es elegible por dominio, pero sus agencias (Surquillo, San Juan de
  Miraflores) caen fuera del radio geográfico aceptado para empleadores privados
  (`profile.md`). Se lista igual porque la clasificación es de dominio, no de ubicación.

## 4. Requieren verificación antes de postular

### (a) Verificadas hace más de 30 días

| Vacante | Empresa | Días desde `checked_on` | Motivo |
|---|---|---|---|
| Analista de Datos/BI y Operaciones – Contact Center | Prosegur Alarms | 47 | Ficha revisada el 2026-10-15; revalidar publicación y vigencia |
| Asistente Administrativo Back Office de Cobranzas | Geincos | 47 | Ídem; era de las mejores del escalón 2 |
| BackOffice Seguimiento | telemarketpro | 47 | Ídem; además ya figura postulada en la base |
| Atención al Cliente – ATC 123 \| Bitel | Customer Priority | 34 | Revalidar cupo remoto y convocatoria de capacitación |
| Asesor de Cobranzas Call Center (remoto) | Grupo Recupera | 34 | Revalidar vigencia; ya figura postulada en la base |

Las otras 6 vacantes con más de 30 días están `closed` (3) o son `lead` (3), así que no
consumen esfuerzo de postulación.

### (b) `lead` sin ficha abierta

| Vacante | Empresa | Motivo |
|---|---|---|
| Asistente Logística y Administración | OIEM SAC | Ficha directa devolvió HTTP 429 el 2026-10-15; sólo se leyó el resultado indexado |
| Business Analyst Junior+ [Antifraud & Disputes] | Plata Card | Aviso sólo indexado en agregador (Applyre, 2026-11-18); no verificado en portal oficial |
| Analista Middle de Compliance Analytics | Interbank | Aviso sólo indexado en agregador (Emploive, 2026-11-05); no verificado en portal oficial |
| Gestor de Call Cobranzas Remoto | HPC Servicios & Cobranzas | Ficha legible pero sin botón Solicitar ni aviso de cierre: no hay canal de postulación confirmado |

### (c) `sin clasificar` con cliente desconocido

| Vacante | Empresa | Qué hay que averiguar |
|---|---|---|
| BackOffice Seguimiento | telemarketpro | Qué campaña y qué cliente opera; si es telefonía o servicios, se excluye |
| Asesor de Canales Escritos (no llamadas) | Partner Service S.A.C. | Cliente de la campaña; además el turno corre hasta las 20:00 y el descanso es rotativo, lo que ya la descarta por horario |
| Asistente de Procesos y Gestión de Riesgos | Confidencial (Bumeran) | Si el empleador es entidad financiera y si el rol es riesgos o sólo BPM |
| Asesor de Cobranzas «Telefónica» Remoto | RCS Capital Humano | Si «telefónica» es la operadora (excluida) o el canal; y a qué financiera cobra |

## 5. Calidad de datos

| Indicador | Valor | Detalle |
|---|---|---|
| Sin cifra salarial en `salary_text` | **31 de 62** (50 %) | «No publicado», «A convenir» o descripción sin monto |
| Sin `scores` (los 4 ejes en `null`) | **6** | Pentafon, INDECOPI ×3, MIGRACIONES ×2 |
| Con `score_confidence: provisional` | **20** | 11 con los 4 ejes completos; 9 con al menos un eje en `null` |
| Con algún eje de `scores` en `null` | **9** | OIEM, Pentafon, Interdiligence, Prestamype, INDECOPI ×3, MIGRACIONES ×2 |
| Sin `score_notes` ni `recommendation` | **5** | INDECOPI ×3 y MIGRACIONES ×2 |
| `checked_on` con formato inválido | **0** | Las 62 cumplen ISO `YYYY-MM-DD`; 6 fechas distintas |
| Sin `evidence` | **0** | — |

Inconsistencia detectada: las tres vacantes de INDECOPI usan `salary_text: "not published"`
en inglés dentro de un dataset en español; debería normalizarse a «No publicado».

## 6. Riesgos y recomendaciones

- **Un tercio de las prioridades no es comparable.** 20 de 62 son `provisional` y 9 tienen
  un eje en `null`; comparar de frente un 75* (Prosegur, Geincos) con un 76 completo
  (BKC, ManpowerGroup) ordena mal el esfuerzo. Completar el eje faltante antes de decidir.
- **La mitad del dataset no publica remuneración** (31 de 62). Sin cifra no se puede aplicar
  un piso salarial: preguntar remuneración en el primer contacto, sobre todo porque el tramo
  financiero de esta muestra va de S/1.230 a S/ 2.500 por funciones parecidas.
- **El cruce por URL es incompleto por diseño**: 45 de 56 URLs de la base no aparecen en
  `jobs.json` (muchas postulaciones se hicieron en portales de terceros: Aira, Genoma). El
  cruce encontró 11 coincidencias; el secundario por empresa+puesto sumó 4 más. Mantener
  ambos cruces para no volver a postular a una vacante ya registrada.
- **El dedup automático por URL es peligroso en este dataset**: los dos CAS de MIGRACIONES
  (167 y 173) comparten la URL del portal raíz y son procesos distintos. Deduplicar por
  empresa+título (+ número de convocatoria), nunca sólo por URL.
- **Cinco vacantes siguen marcadas `verified_open` con fichas de hace más de 30 días**, y dos
  de ellas (Prosegur, Geincos) son las mejores de su escalón. Revalidarlas antes de invertir
  tiempo: si están cerradas, el escalón 1 queda con una sola práctica fresca (UPCH).

## A qué postular hoy, por ruta

Base del corte: `job-search/jobs.json` con la clave `ruta` ya asignada a las 62 vacantes y
cruce de solo lectura contra `database/gestor_postulaciones.sqlite` (67 postulaciones).
**Elegible** = `status: verified_open` **y** sin postulación registrada; el cruce usa la URL
normalizada de `url` + `other_source_urls` y, cuando la base no guarda URL, empresa+puesto.
**Prioridad** es la de `rank_jobs.py` renormalizada sobre los ejes con puntaje; `*` marca
`score_confidence: provisional` o un eje en `null`. Días contados desde `checked_on` al
2026-12-01.

### 1. Conteo por ruta y estado

| Ruta | Clave | `verified_open` | `lead` | `closed` | Total |
|---|---|---|---|---|---|
| R1 · Prácticas TI (datos/BI) | `ti_practicas` | 5 | 0 | 0 | **5** |
| R2 · Fraude entry level | `fraude_entry` | 10 | 1 | 1 | **12** |
| R3 · Riesgo, cumplimiento y MIS | `riesgo_mis` | 3 | 1 | 1 | **5** |
| Escalón 2 · entrada financiera | `escalon2` | 11 | 2 | 3 | **16** |
| Fuera de la escalera | `excluida` | 13 | 5 | 6 | **24** |
| **Total** | | **42** | **9** | **11** | **62** |

`ruta_secundaria` se asignó sólo a 4 vacantes que de verdad sirven a dos rutas:

| Vacante | `ruta` | `ruta_secundaria` | Por qué |
|---|---|---|---|
| Analista Middle de Compliance Analytics (Interbank) | `riesgo_mis` | `ti_practicas` | Cumplimiento, pero el día a día es ingeniería de datos (Python/SQL/Teradata) |
| Back office / ATC — Mesa de Monitoreo y Prevención del Fraude (A365, cliente BCP) | `fraude_entry` | `escalon2` | Prevención de fraude es R2; el puesto es back office/ATC de entrada |
| Supervisor Junior de Prevención de Fraude y Financiero (Bonus) | `fraude_entry` | `riesgo_mis` | Fraude en el objeto; control interno y riesgos financieros en los requisitos |
| Analista Jr. de Riesgo (Banco confidencial) | `riesgo_mis` | `ti_practicas` | Riesgo como objeto; exige ciencia de datos, SQL y Python |

Nota de actualización: el §1 contó 45 `verified_open`; hoy son 42 porque tres fichas se
revalidaron como cerradas el 2026-12-01 (Manpower SPLAFT, RECSA, BKC).

### 2. Elegibles por ruta

#### R1 · `ti_practicas` — CV `AV-CV-DATOS`

| Vacante | Empresa | Prioridad | Días | Salario |
|---|---|---|---|---|
| Analista de Datos/BI y Operaciones – Contact Center (Performance) | Prosegur Alarms | 75* | 47 | No publicado |
| Practicante Profesional de Inteligencia Comercial Data y BI | Universidad Peruana Cayetano Heredia | 70 | 5 | A convenir; convenio de prácticas |
| Asistente Jr de Analisis de Datos | EY | 58 | 3 | No publicado |

Postuladas y por eso fuera de la tabla: Inetum (id 1) y Tottus (id 55), ambas escalón 1.

#### R2 · `fraude_entry` — CV `AV-CV-CIBER`

| Vacante | Empresa | Prioridad | Días | Salario |
|---|---|---|---|---|
| Risk & Disputes Intern | Sezzle | 73 | 5 | $800 USD mensuales como contratista independiente |
| Fraud & Disputes Intern | Sezzle | 72 | 5 | $800 USD mensuales como contratista independiente |
| Chargeback Operations Intern | Sezzle | 72 | 5 | $800 USD mensuales como contratista independiente |
| Fraud Operations Intern (Practicante de Prevención de Fraude) | Sezzle | 68 | 5 | $800 USD brutos mensuales |
| Supervisor Junior de Prevención de Fraude y Financiero | Bonus | 61 | 5 | S/1.800 mensuales; ingreso a planilla |
| Analista de Monitoreo de Fraude | LIDERMAN | 60 | 5 | A convenir; contrato por obra determinada o servicio específico |
| Analista de Investigación de Fraude | LIDERMAN | 48 | 5 | A convenir |

`Fraud & Disputes` y `Chargeback Operations` empatan en prioridad 72; se ordenan por el eje B
(80 frente a 78).

Postuladas y por eso fuera de la tabla: Sezzle Fraud Operations Analyst (id 51), Sip
Monitoreo de Transacciones (id 17) y Bonus Analista Junior de Prevención de Fraude (id 13,
sin URL en la base; se empareja por empresa+puesto y la propia ficha dice «POSTULACIÓN YA
REGISTRADA»).

#### R3 · `riesgo_mis` — CV `AV-CV-CIBER`

| Vacante | Empresa | Prioridad | Días | Salario |
|---|---|---|---|---|
| Asistente de Procesos y Gestión de Riesgos | Confidencial (Bumeran) | 67 | 5 | S/ 2.000 |
| Analista Jr de Riesgos Factoring | Prestamype | 66* | 5 | No publicado en lo visible del aviso |
| Analista Jr. de Riesgo | Banco (confidencial, Bumeran) | 62 | 5 | S/ 2.187,5 |

Sin más elegibles: las otras dos fichas de la ruta son un `lead` (Interbank, Compliance
Analytics) y una ficha cerrada hoy (Manpower SPLAFT y Cumplimiento).

#### Escalón 2 · `escalon2` — CV `AV-CV-BACKOFFICE`

| Vacante | Empresa | Prioridad | Días | Salario |
|---|---|---|---|---|
| Asistente Administrativo Back Office de Cobranzas | Geincos | 76* | 47 | S/ 1,300 fijo + hasta S/ 300 de comisión + S/ 50 movilidad; planilla MYPE… |
| Representante de Servicios (agencias Surquillo y San Juan de Miraflores) | Caja Arequipa | 64 | 5 | A convenir; contrato por inicio o incremento de actividad |
| Analista de Tesorería y Extornos | Super Food Holding | 61 | 5 | No publicado; planilla con beneficios del Club Intercorp |

Aquí se concentró el esfuerzo de los últimos días: 8 de las 11 `verified_open` de esta ruta ya
tienen postulación (Recupera ×2, Manpower/Santander, Holding de transferencias, Trust/BBVA,
campaña BBVA, Fadicc y BCP —esta última en `Rechazado`).

### 3. La lista de hoy

Orden: R1 → R2 → R3 → escalon2; dentro de cada ruta, prioridad y después frescura.
Excluidas las fichas verificadas hace más de 30 días sin revalidar (Prosegur y Geincos, ambas
con 47 días): **no se recomiendan hoy** hasta volver a abrirlas en el portal.

| # | Ruta | Vacante | Empresa | Prioridad | Días | CV |
|---|---|---|---|---|---|---|
| 1 | R1 | Practicante Profesional de Inteligencia Comercial Data y BI | Universidad Peruana Cayetano Heredia | 70 | 5 | **AV-CV-DATOS** |
| 2 | R1 | Asistente Jr de Analisis de Datos | EY | 58 | 3 | **AV-CV-DATOS** |
| 3 | R2 | Risk & Disputes Intern | Sezzle | 73 | 5 | **AV-CV-CIBER** |
| 4 | R2 | Fraud & Disputes Intern | Sezzle | 72 | 5 | **AV-CV-CIBER** |
| 5 | R3 | Asistente de Procesos y Gestión de Riesgos | Confidencial (Bumeran) | 67 | 5 | **AV-CV-CIBER** |
| 6 | escalon2 | Representante de Servicios (Surquillo y San Juan de Miraflores) | Caja Arequipa | 64 | 5 | **AV-CV-BACKOFFICE** |

- **#1 UPCH — práctica de datos/BI.** El escalón 1 es la prioridad declarada y esta es la
  única práctica de datos fresca que queda sin postular; `AV-CV-DATOS` con Power BI, reportes
  y validación como evidencia. La ficha pide egreso de Estadística/Ingeniería y 1 año de
  experiencia (brecha marcada en `mandatory_gap`): postular mostrando el trabajo de datos de
  los puestos anteriores, sin inflar el título.
- **#2 EY — asistente jr de análisis de datos.** Segundo intento de R1 y el más fresco (3
  días). Exige **SQL avanzado e inglés avanzado** y acumula más de 200 solicitudes: mandarla
  después de #1 y #3, y no afirmar niveles que el CV no declara.
- **#3 Sezzle Risk & Disputes.** La mejor prioridad de R2 y remota, que resuelve el radio
  geográfico. `AV-CV-CIBER` (disputas y fraude, no seguridad ofensiva). El aviso está en
  inglés y paga en USD: el inglés declarado es B1, así que es el techo real de esta opción.
- **#4 Sezzle Fraud & Disputes.** Misma cantera que #3, con SQL/Excel como deseable; elegir
  una de las dos primero y no duplicar formularios el mismo día.
- **#5 Confidencial (Bumeran) — procesos y gestión de riesgos.** Único R3 con prioridad
  razonable y S/ 2.000 declarados; pide Excel avanzado (nivel que `profile.md` sí declara) y
  flujogramas, que el CV no documenta: llevar un ejemplo propio de proceso. Empleador
  confidencial: confirmar en el primer contacto que el rol es riesgos y no sólo BPM.
- **#6 Caja Arequipa — escalón 2.** Es la de mayor prioridad de su ruta entre las no
  postuladas. **Atención:** sus agencias (Surquillo, San Juan de Miraflores) están fuera del
  radio aceptado para empleadores privados; si el radio es firme, el escalón 2 no aporta nada
  hoy y el esfuerzo se queda en R1–R3 (la alternativa de la ruta sería Super Food Holding,
  San Borja, prioridad 61).

Siguientes en la fila si se agotan las seis: Sezzle Chargeback (72, R2), Prestamype (66*, R3),
Bonus Supervisor Junior (61, R2) y LIDERMAN Monitoreo de Fraude (60, R2).

Criterios de clasificación que conviene dejar explícitos, porque cambian el resultado:

- Las dos prácticas de **desarrollo de software** (Empresa del sector, 83, y SONDA, 81) son
  las prioridades más altas del dataset y quedan `excluida`: el objeto es desarrollo, no
  datos/BI, y R1 excluye competir como dev. Igual criterio para las tres de ciberseguridad
  pura (UPCH, consultora del rubro financiero, Khana) y para OSINT de Interdiligence.
- **LIDERMAN — Analista de Investigación de Fraude** se etiqueta `fraude_entry` por el objeto
  del puesto, aunque sus requisitos obligatorios (SOC, scripting, arquitectura de seguridad)
  son de ciberseguridad: por eso queda última de la ruta.
- **Super Food Holding** (tesorería) y **Holding financiero** (operaciones de transferencia)
  van a `escalon2`: son back office/operación financiera, no riesgo ni MIS.
- **RCS Capital Humano** («cobranzas Telefónica») va a `escalon2` por función (cobranzas), con
  la duda de si «Telefónica» es la operadora o el canal; sigue siendo `lead`.
- **telemarketpro** (BackOffice Seguimiento) figura como postulada en el §4a del informe por
  un cruce previo, pero la URL de la base es otra ficha de Indeed (`jk=1611be…` frente a
  `jk=b33d95…`). Es un falso positivo del cruce por URL sin query; no cuenta como postulada.
  Da igual para la recomendación: queda `excluida` por dominio no financiero y con 47 días.
