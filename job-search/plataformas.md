# Manual de operación de plataformas

Estado verificado el 2026-11-26 con el navegador real del usuario (MCP `browse`, Brave). Las tres sesiones están activas.

## Regla de oro del radio (aplicar en TODAS las plataformas)

**Corregida por el usuario el 2026-11-27.** La cercanía ya no es una regla única: depende del sector y del valor del puesto.

| Caso | Qué aplica |
|---|---|
| **Sector público** | **La cercanía no aplica.** Cualquier distrito de Lima Metropolitana es válido. El orden lo decide el campo de desarrollo, no la distancia. |
| **Sector privado, puesto estratégico** (suma al perfil: negociación y cobranzas, datos y análisis, riesgo y fraude, políticas públicas) | Hasta **Cercado de Lima o alrededores**. Excluidos explícitamente: **San Juan de Lurigancho, Villa El Salvador y Callao**. |
| **Sector privado, puesto no estratégico** | Solo el radio histórico: Lurigancho-Chosica, Chaclacayo, Ate, Santa Anita, o 100% remoto. |

- **Sector salud: excluido.** No interesa MINSA, ESSALUD, hospitales, clínicas, redes de salud ni sanatorios, ni en público ni en privado.
- **Rechaza tipos:** trabajo de campo, colocación de crédito en terreno, venta en calle, promotoría, comisión como ingreso principal.
- **Rechaza horarios:** turnos que terminen después de las 19:00, nocturnos, rotativos con fines de semana.

## Computrabajo (sesión activa)

| Acción | Cómo |
| --- | --- |
| Listado | `https://pe.computrabajo.com/trabajo-de-<rol>-en-<distrito>` — p. ej. `trabajo-de-cobranza-en-ate` |
| Ojo | `trabajo-en-ate` sin rol devuelve 0 resultados; siempre rol + distrito |
| Tarjetas | `article.box_offer`; título en `a.js-o-link` o `h2 a` |
| Postular | botón `Postularme` → página `/candidate/kq` con preguntas |
| Enviar | `input#btnKiller`; confirmación: el body contiene "Te postulaste correctamente" |
| Preguntas | títulos en `input[name$=".Title"]`; respuesta abierta en `textarea|input[name="…OpenQuestion"]`; opciones en radios `KillerQuestions[N].ClosedQuestion` (valor 0 = Sí, 1 = No, 2 = Provincia) |
| Detalle | comparar títulos **sin acentos** (normalizar NFD) |
| Mis postulaciones | `/Candidate/Match/` |
| Subir CV | `/candidate/cv/uploadcv` — un solo CV adjunto (hoy `CV_Alvaro_Vidal_Brief.docx`) |

## Bumeran (sesión activa)

- Ficha: `https://www.bumeran.com.pe/empleos/<slug>-<id>.html`; renderiza con JavaScript → **solo con navegador**, `curl` devuelve vacío.
- Postular: botón `Postularme` en la ficha.
- Mis postulaciones: `/postulantes/postulaciones`.
- Datos de contacto: `/candidatos/curriculum/perfil/datos/contacto/editar`.
- El sueldo del título suele exagerar: verificar el monto en el cuerpo de la ficha.

## LinkedIn (sesión activa)

- Búsqueda: `https://www.linkedin.com/jobs/search-results/?keywords=<puesto>&location=Per%C3%BA`
- Filtros por URL: `f_WT=2` remoto, `f_TPR=r86400` últimas 24 h. Perú: `geoId=102927786`.
- Muchos avisos declaran "Respuestas gestionadas fuera de LinkedIn" → la postulación vive en el ATS del empleador.

## Reglas de trabajo

1. **Nunca** cerrar o declinar un proceso sin confirmación explícita del usuario.
2. No voluntariar información no pedida (trabajo actual, disponibilidad, estudios).
3. Verificar el celular literal en cada guion de postulación (un dígito mal = incontactable).
4. Registrar cada postulación en la tabla `postulaciones` con sede, horario, pago y contrato.
5. Si la pregunta exige un dato que no está en `profile.md`, preguntar antes de inventar.

## Convocatorias del Estado (sector público)

Solo cuando el usuario pide el sector público. El procedimiento está en `sector-publico.md`,
la escalera de acceso en `navegador.md` y las bases se leen con
`python3 job-search/leer_pdf.py bases.pdf --estructura`. En los portales del Estado la ficha
manda sobre el listado: abrir la convocatoria, no solo el resultado del buscador.
