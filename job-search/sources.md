# Registro de fuentes

Revisado el 2026-10-15. El estado describe una observación de acceso, no una promesa de acceso futuro ni la cantidad/completitud de anuncios. Revalidar al buscar. Fuentes de empleo deben evaluarse por cada anuncio y empleador.

## Prioridad 1

| Fuente | URL | Estado observado | Uso |
|---|---|---|---|
| LinkedIn Jobs Perú | https://pe.linkedin.com/jobs | La página pública abrió y mostró búsqueda/áreas; login requerido para funciones de cuenta y postulaciones. | Buscar empresa, cargo, habilidades y remoto; verificar el anuncio directo. |
| Computrabajo Perú | https://pe.computrabajo.com/ | La lectura web mostró una comprobación JavaScript/anti-robot. | Intentar navegador público y resultados indexados; si persiste bloqueo, marcar la cobertura como limitada y contrastar con empresa/fuente accesible. |
| Empleos Perú / MTPE | https://www.empleosperu.gob.pe/ | Portal oficial dado por el usuario; la herramienta de lectura web devolvió un error 418 en esta sesión. | Fuente prioritaria a reintentar en navegador. El trámite oficial de búsqueda explica que el portal publica vacantes: https://www.gob.pe/23475-buscar-trabajo-en-el-portal-empleos-peru. MTPE ofrece ferias con empleadores privados: https://www.gob.pe/institucion/mtpe/noticias/1330664-mtpe-ofrecera-mas-de-800-empleos-formales-en-enero-en-cuatro-regiones-del-pais. |
| Bumeran Perú | https://www.bumeran.com.pe/ | Página pública abrió y mostró filtros por ubicación, nivel, logística y Call Center; algunos flujos requieren JavaScript/cuenta. | Búsqueda por familias, nivel y Lima/Perú. |
| Indeed Perú | https://pe.indeed.com/ | Página pública abrió. | Fuente amplia complementaria; verificar fecha y enlace original de empleador. |

## Prioridad 2 y empleadores

| Fuente | URL | Estado observado | Uso |
|---|---|---|---|
| Get on Board Perú | https://www.getonbrd.com.pe/ | Página de empleos abrió; mostró ofertas y ubicación/alcance de algunas vacantes remotas. | Útil sobre todo para puestos digitales/datos; confirmar expresamente aceptación de residentes en Perú. |
| Hiring Room | https://redondos.hiringroom.com/jobs?source=talent | Portal del empleador Redondos abrió con anuncios en Perú. | Hiring Room es proveedor de varios portales; consultar páginas de empresa concretas. |
| Magneto | https://www.magneto365.com/pe/ | No se confirmó un tablero de vacantes peruanas vigente durante la revisión. | No priorizar hasta verificar anuncios de empresas en Perú. |
| Careers de empleadores BPO | https://jobs.concentrix.com/ | La búsqueda web encontró una ficha oficial “Call Center Agent” con identificador de Perú; la vigencia/condiciones requieren abrir y revisar la ficha al buscar. | Fuente directa para verificar BPO y residencia/modalidad. Descubrir otras empresas por evidencia actual, no por lista fija. |

Adecco, Manpower, Overall, Grupo Tawa y Mandomedio son objetivos para investigar por sus páginas oficiales y anuncios actuales en Perú; incorporarlos como fuentes activas solo tras confirmar que operan y publican vacantes pertinentes. No inferir vigencia desde un resultado indexado.

## Reglas de registro

Por cada búsqueda registrar fecha, consultas/variantes utilizadas, páginas abiertas, restricciones de acceso y estado de cobertura. Para cada vacante guardar URL directa, empresa/empleador, ubicación, modalidad y salario solo cuando se publican; requisitos obligatorios/deseables, evidencia relevante, fecha de publicación o hallazgo y fecha de última comprobación. Conservar los enlaces de todas las fuentes al deduplicar. Un portal MTPE no convierte a su empleador en entidad pública.


## Actualización de acceso — 2026-10-15

| Fuente | Resultado de esta búsqueda | Límite práctico |
|---|---|---|
| LinkedIn Jobs Perú | Se verificaron fichas abiertas de Inetum, Geincos, Target y Partner Service con botón Solicitar; se abrieron también fichas cerradas para excluirlas. | Las fichas completas son legibles sin iniciar sesión en esta herramienta, pero el flujo de postulación y guardar exige cuenta. En algunas consultas la ficha devolvió HTTP 429; sus resultados se registran solo como pistas. El anuncio abierto no prueba que LinkedIn muestre todas las vacantes. |
| Indeed Perú | Ficha de BackOffice Seguimiento accesible con sueldo y enlace Postularse. Otra ficha Back Office marcaba explícitamente empleo caducado y se descartó. | Las páginas pueden caducar aunque los resultados de búsqueda parezcan recientes; comprobar el aviso de estado en la ficha individual. |
| Bumeran Perú | Página de analítica junior accesible y vacante Prosegur de BI/operaciones accesible; Prosegur figuraba actualizada hace 9 días. | La página depende de JavaScript para postulación; la lectura pública permite ver detalles pero no confirmar que el flujo se complete. |
| Empleos Perú / MTPE | Consultas públicas orientadas a vacantes privadas y noticias de ferias del MTPE. No se halló una ficha privada pertinente y actual que se pudiera validar en esta pasada. | El portal Empleos Perú ya había devuelto error 418. Las noticias MTPE sobre ferias de julio de 2026 no son vacantes actuales por sí mismas. |
| Computrabajo Perú | Consultas públicas en páginas indexadas. | No se obtuvo anuncio directo pertinente; el sitio había mostrado verificación JavaScript/anti-robot. Cobertura limitada. |

Fuentes revisadas de resultados: [LinkedIn](https://pe.linkedin.com/jobs), [Indeed](https://pe.indeed.com/), [Bumeran](https://www.bumeran.com.pe/), [Empleos Perú](https://www.empleosperu.gob.pe/) y [noticias del MTPE](https://www.gob.pe/institucion/mtpe/noticias).

## Actualización de acceso — 2026-11-26

| Fuente | Resultado de esta búsqueda | Límite práctico |
|---|---|---|
| Greenhouse (job boards de empleadores) | La API pública de Sezzle devolvió 229 avisos con título, ubicación, fecha de actualización y URL; 6 avisos con ubicación `Peru` en fraude, disputas, chargebacks, riesgo y compliance, todos con compensación publicada. | Es la fuente más confiable de esta pasada: datos estructurados y verificables. Solo cubre empleadores que usan Greenhouse. |
| Bumeran Perú | 7 fichas pertinentes indexadas con fecha de publicación legible; la más reciente del 2026-11-25. | La ficha se renderiza con JavaScript: `curl` devuelve 200 sin título y la herramienta de lectura no obtiene contenido. Requisitos y vigencia de Prestamype quedaron sin verificar. |
| Computrabajo Perú | Sin fichas directas pertinentes; los resultados provinieron de Bumeran. | Cobertura limitada por bloqueo anti-robot, igual que en la revisión de octubre. |
| Indeed Perú | Sin fichas directas pertinentes en esta pasada. | Los resultados llegaron vía agregadores; verificar siempre la ficha original. |
| Navegador de la app | No disponible: el navegador embebido requiere X11 y el entorno usa Wayland. | Para leer fichas con JavaScript hay que usar un navegador del sistema o habilitar un proveedor de lectura remoto. |

## Actualización de acceso — 2026-12-10

| Fuente | Resultado de esta búsqueda | Límite práctico |
|---|---|---|
| Computrabajo Perú | Listados y fichas leídos por HTTP directo con user-agent de navegador: 200 y contenido completo (título, empresa, sede, sueldo, horario, requisitos y fecha). Se abrieron 17 fichas. | El bloqueo depende del user-agent: `Mozilla/5.0` a secas devuelve 403. Sin sesión no se puede postular ni ver la fecha exacta de publicación, solo el relativo («Hace 2 horas»). |
| LinkedIn Jobs Perú | `pe.linkedin.com/jobs/search` devolvió muro de autenticación: el HTML no incluye tarjetas de empleo. | Sin sesión no hay resultados legibles. No usar como fuente en esta pasada. |
| Bumeran Perú | `bumeran.com.pe/empleos-busqueda-cobranzas...` devolvió 63 KB de cáscara JavaScript, sin avisos ni JSON-LD. | Requiere navegador con JavaScript; no se pudo leer. |
| Navegador de la app (MCP `browse`) | Relay activo pero extensión desconectada (`paired-offline`). | Sin navegador real: no se pueden abrir fichas dinámicas ni verificar flujos de postulación. |

## Facebook — grupos de convocatorias (acceso con Brave logueado, 2026-12-19)

- Se navegó facebook.com con la sesión del usuario (MCP `browse`). Búsqueda de grupos: `facebook.com/search/groups/?q=…` y búsqueda dentro de grupo público: `facebook.com/groups/<id>/search/?q=…`. Las publicaciones se ven; parte del texto de los feeds viene con caracteres invisibles y no siempre coincide con el texto real (revisar el post abierto / "Ver más").
- Grupos públicos con más señal para la meta: **Ofertas Laborales SANTA ANITA / ATE** (`/groups/872446027162681/`, 21 mil, 80+ pub/día), **Convocatorias CAS** (`/groups/convocatoriascas/`, 83.9 mil), **Convocatorias de Trabajo y Prácticas PERÚ** (`/groups/628850090618402/`, 29 mil), además de los grupos de Ate/Santa Anita y Chosica listados en la conversación.
- **Calidad:** en estos grupos dominan agregadores genéricos (Empezio, Convoca Directo, ReclutaPro) y anuncios de venta/campo. El 18/12 apareció un post de Empezio sobre COFIDE (genérico y con régimen equivocado CAS; la convocatoria real es 728 y el canal es correo). Un post del 17/12 "TRABAJA EN EL BANCO N1" (grupo Ofertas Laborales SANTA ANITA / ATE) llevaba al formulario ManpowerGroup/BCP `manpowergrouppe.avature.net/bcpmarketing?jobId=95504`, que pregunta por venta de productos financieros en campo y disponibilidad L–S → descartar para el perfil.
- Los grupos de cumplimiento/PLAFT ("OFICIALES DE CUMPLIMIENTO", "Oficial de Cumplimiento", "Lavado de activos") son regionales (varios Ecuador/México), con bolsas de empleo locales; no son fuentes de convocatorias peruanas. Sirven para redes/cursos, no para postular.
- No se unió a ningún grupo, no se comentó ni publicó. Los grupos privados requieren solicitud de membresía.
