# Sección "Personas de Interés"

Objetivo: registrar profesionales que pueden orientar, recomendar o acompañar la búsqueda de prácticas y empleo TI, sin confundirlos con postulaciones ni con decisiones de contratación. El primer caso es un contacto real, analista de prevención de fraude con stack en SQL, Python, Power BI, Power Automate y Databricks.

Origen: pedido directo del usuario (L1-L3).

## Specs

S1. "Ese daniel palomino me interesa, intenta tener en el aplicativo, Personas de Interés y su link de linkedin y su info en mi app". Existe una sección propia "Personas de Interés", visible en el menú, con alta, edición, cambio de estado y eliminación.

S2. "Busca también gente que trabaje en el área que no tenga poder de decisión pero que me puedan ayudar". Una Persona de Interés es un contacto del sector que puede ofrecer consejo, orientación, referencias o acompañamiento; no es una empresa, una postulación ni un reclutador con poder de decisión.

S3. "más informal, y lo que pido es no \"conectar\" sino referencias, algún consejo". La sección debe registrar qué apoyo se busca y permitir notas de conversación; el contacto se orienta a pedir consejo o referencias, no a una invitación genérica.

S4. Cada persona guarda: nombre obligatorio, cargo opcional, empresa opcional, área opcional, URL de LinkedIn opcional, prioridad manual, estado de contacto y notas. Los catálogos cerrados se validan en PHP y SQLite.

S5. un contacto real se carga con los datos verificados en su perfil público: nombre, cargo "Analista de Prevención de Fraude | SPLAFT", área fraude/riesgo, URL (URL en la base) y notas con sus herramientas y afinidad. No se inventa empresa actual ni experiencia no visible.

S6. Convenciones del proyecto (`AGENTS.md`): PHP puro, SQLite, HTML/CSS/Bootstrap, español en código y documentación, sin frameworks nuevos, sin autenticación ni multiusuario, sin sobreingeniería. La entidad nueva se justifica explícitamente en una decisión.

S7. Las bases existentes no se rompen: migración idempotente al estilo de `database/migrar_*.php`, y ninguna tabla actual se modifica.

## Tasks

| ID | Tarea | Specs | Commit |
|---|---|---|---|
| T1 | Tabla `personas_interes` en `database/schema.sql` y migración idempotente | S4, S7 | sin commit (ver L4) |
| T2 | Pruebas de modelo, catálogos, CRUD y migración sobre base temporal | S4, S6, S7 | sin commit (ver L4) |
| T3 | Modelo `app/persona_interes.php` con alta, lectura, edición, estado y borrado | S1, S2, S3, S4 | sin commit (ver L4) |
| T4 | Página `public/personas.php`, entrada en el menú y estilos | S1, S2, S3 | sin commit (ver L4) |
| T5 | Cargar a un contacto real con información verificada | S1, S5 | sin commit (ver L4) |
| T6 | Documentación: entidad, caso de uso y `DEC-015` | S5, S6 | sin commit (ver L4) |
| T7 | Suite completa y verificación HTTP de la sección | S6, S7 | sin commit (ver L4) |

## Log

L1. Pedido del usuario, verbatim: "Ese daniel palomino me interesa, intenta tener en el aplicativo, Personas de Interés y su link de linkedin y su info en mi app"

L2. Alcance previo del usuario, verbatim: "Busca también gente que trabaje en el área que no tenga poder de decisión pero que me puedan ayudar"

L3. Corrección de tono y objetivo del usuario, verbatim: "más informal, y lo que pido es no \"conectar\" sino referencias, algún consejo"

L4. Decisión de no commitear: la rama arrastra cambios en curso ajenos a esta tarea y el candidato nativo quedó detenido por `lens_context_budget_exceeded`. Se implementa y verifica sin crear un commit ni reclamar revisión aprobada.

L5. Implementación T1-T4 (2026-11-27), ejecutada por worker y revisada por el padre:
- Tabla `personas_interes`, migración idempotente, modelo CRUD, página `public/personas.php`, entrada "Personas" en el menú y estilos de estado.
- Prueba propia escrita primero: RED por archivo de modelo ausente; GREEN con 91 comprobaciones.
- Revisión de seguridad: se detectó que `linkedin_url` se renderizaba como enlace sin validar esquema ni dominio. Se agregaron pruebas para `javascript:`, URL ajena y texto mal formado (RED: 4 fallos), y validación HTTP/HTTPS + `linkedin.com` o subdominio. GREEN: 95 comprobaciones.

L6. Aplicación y carga (2026-11-27):
- Respaldo previo: `database/gestor_postulaciones.sqlite.bak-*-personas`.
- Migración aplicada y segunda corrida idempotente confirmada.
- un contacto real cargado con id 1: cargo "Analista de Prevención de Fraude | SPLAFT", área "Fraude y riesgo", prioridad Alta, estado Pendiente, LinkedIn verificado y notas con herramientas. Empresa vacía porque el perfil no la muestra.

L7. Documentación T6:
- Entidad en `docs/03_entidades.md`, caso de uso CU-009 en `docs/04_casos_uso.md`, decisión DEC-015 en `docs/05_decisiones.md` y actualización de `docs/07_estado_proyecto.md`.

L8. Verificación T7:
- Suite completa: 10 archivos PHP, 0 fallos. `prueba_personas_interes.php`: 95 comprobaciones.
- HTTP real: `/personas.php` responde 200, 18.956 bytes, Daniel visible, enlace LinkedIn visible y entrada de menú presente. Sin errores PHP en el HTML.
- No se creó commit ni se afirmó revisión nativa aprobada.

L9. Contacto con Daniel (2026-11-27):
- Mensaje directo enviado por LinkedIn, no invitación genérica: "Hola, Daniel. Vi que trabajás con SQL, Python y Power BI en prevención de fraude. Yo estoy armando mi portafolio con Python y SQL y buscando práctica en datos/fraude. ¿Qué proyecto me recomendás hacer para demostrar que puedo entrar al rubro? Gracias".
- Envío verificado en el hilo `https://www.linkedin.com/messaging/thread/2-YThlZDcwNjUtMzBhOS00ZDM5LWJlNzktZTI4MmVjNmM3YjM4XzEwMA==`, con el mensaje visible y remitente "Tú".
- Daniel actualizado en `personas_interes`: estado `contactada`, prioridad Alta y notas con el pedido de consejo.

L10. Correcciones de la verificación independiente:
- F1: `normalizar_linkedin_url()` ahora rechaza barra invertida y hosts con caracteres fuera de `[a-z0-9.-]`, además de esquema/dominio/credenciales. Pruebas de regresión agregadas para barra invertida, credenciales y dominio prefijo engañoso.
- F2: `public/personas.php` sanea `mensaje`, `estado`, `prioridad` y `area` antes de usarlos; un GET con arrays responde 200 y sin warnings.
- F3: `docs/07_estado_proyecto.md` corregido a 11 columnas y conteos actuales de pruebas.
- Prueba propia actualizada: 98 comprobaciones verdes.

L11. Cierre del advisory A1 de la segunda verificación:
- `normalizar_persona_interes()` ahora exige strings para nombre, campos opcionales, prioridad y estado; los arrays se rechazan con `InvalidArgumentException` antes de guardar.
- `public/personas.php` sanea `accion`, `id` y `estado` recibidos por POST.
- Cuatro pruebas nuevas cubren nombre, cargo, estado y LinkedIn como arrays. Prueba propia: 102 comprobaciones verdes.
- Smoke HTTP con cinco POST de arrays: todos 200, sin errores visibles y `personas_interes` sigue con 1 fila (Daniel); no se guardaron nombres "Array".
