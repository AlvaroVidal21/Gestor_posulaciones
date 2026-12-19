<?php
/**
 * app/roadmap_lecciones.php
 * Explicaciones prácticas, en español llano de Perú y ad hoc al perfil real
 * del usuario (transición Estado -> sector privado, experiencia previa en
 * cobranzas/calidad, trazabilidad documental, SQLite/SQL, Excel/Power BI y
 * Python/Pandas) para CADA subpunto de los 27 hitos del Roadmap (DEC-021).
 *
 * Clave de cada entrada: "{hito_clave}:{subpunto_clave}" (ej. "ti_c1:s1").
 */

function roadmap_lecciones_subpuntos(): array {
    return [
        // ═══════════════════════════════════════════════════════════════
        // RUTA 1: PRÁCTICAS PREPROFESIONALES EN TI (DATOS, BI Y AUTOMATIZACIÓN)
        // ═══════════════════════════════════════════════════════════════

        // ti_c1 — Ciclo de vida del dato
        'ti_c1:s1' => 'Cuando te entregan un archivo en un trabajo, la extensión engaña: un ".xls" del SIAF o de un banco a veces es texto separado por ";" (CSV), viene en Latin-1 (rompe tildes: "Ã¡") o trae 5 filas de encabezado antes de la tabla. Antes de analizar, abre el archivo en crudo y confirma: de qué sistema salió, qué separador/codificación trae y qué tipo real es cada columna (texto, número o fecha).',
        'ti_c1:s2' => 'Los datos reales siempre llegan sucios: celdas vacías (nulos), registros repetidos (un mismo pago dos veces), espacios al final ("BCP " vs "BCP" hace que no crucen en JOIN/BUSCARV) y fechas mezcladas ("01/12/2026" vs "2026-12-01"). Limpiar es corregir todo eso antes de sumar un solo sol.',
        'ti_c1:s3' => 'Regla de oro: nunca edites encima del archivo original que te enviaron. Guarda una carpeta `crudo/` (solo lectura, tu respaldo legal si alguien cuestiona un número) y genera aparte `limpio/` con tu script o Power Query. Así siempre puedes repetir el proceso sin perder evidencia.',
        'ti_c1:s4' => 'El «grano» responde una sola pregunta: ¿qué representa exactamente UNA fila de esta tabla? Ej: en `postulaciones`, 1 fila = 1 postulación; en `seguimientos`, 1 fila = 1 contacto. Si mezclas filas de distinto grano (por ejemplo, una fila de total mensual mezclada con filas diarias), todas tus sumas salen duplicadas.',
        'ti_c1:s5' => 'Antes de armar un gráfico o entregar un reporte, compara 3 números contra la fuente original: cantidad de filas, suma total de montos y conteo de clientes únicos. Si en tu Excel original había S/ 120,000 y en Power BI sale S/ 135,000, un mal JOIN te duplicó filas.',

        // ti_c2 — Bases de datos relacionales (1FN–3FN)
        'ti_c2:s1' => 'PK natural es un dato del negocio (ej. DNI o RUC); PK subrogada es un número inventado por la BD (`id INTEGER AUTOINCREMENT`). En práctica se prefiere PK subrogada porque un DNI puede tipearse mal y corregirse, mientras que un `id` interno nunca cambia y mantiene intactas las relaciones.',
        'ti_c2:s2' => 'Relación 1:N significa «uno tiene muchos» (1 postulación tiene muchos seguimientos; la clave foránea `postulacion_id` va en el lado "muchos"). Relación N:M significa «muchos con muchos» (ej. 1 cliente tiene varios productos y 1 producto lo tienen varios clientes) y siempre se resuelve con una tabla puente intermedia.',
        'ti_c2:s3' => 'Sin memorizar teoría: 1FN = no metas listas dentro de una celda (nada de "WhatsApp, Correo, Llamada" en un solo campo). 2FN y 3FN = no repitas el nombre o dirección del cliente en cada fila de pago; guárdalo una sola vez en `clientes` y enlázalo por `cliente_id`.',
        'ti_c2:s4' => '`ON DELETE CASCADE` borra los hijos automáticamente si borras el padre (útil en `fichas_puesto` o `piezas_marca`: sin el padre no tienen sentido). `ON DELETE SET NULL` conserva el hijo dejando el enlace vacío (útil en `recordatorios`: si borras la postulación, el recordatorio sobrevive).',

        // ti_c3 — Modelado dimensional para BI
        'ti_c3:s1' => 'En BI, una tabla de **hechos** guarda eventos con números que se suman o cuentan (pagos, transacciones, llamadas, órdenes) y suele crecer rápido. Una tabla de **dimensión** describe el contexto para filtrar (clientes, productos, fechas, sucursales) y cambia poco.',
        'ti_c3:s2' => 'Una «sábana plana» (un solo Excel gigante con 60 columnas repetidas) hace lento a Power BI y complica filtros cruzados. El **esquema estrella** pone los hechos al centro y las dimensiones alrededor: ocupa menos memoria, evita ambigüedades y hace que tus fórmulas DAX sean cortas.',
        'ti_c3:s3' => 'Las relaciones N:M o bidireccionales en Power BI crean «filtros fantasma» difíciles de depurar y ralentizan el tablero. Mantén relaciones limpias 1:N (de la dimensión hacia los hechos, con flecha en una sola dirección).',
        'ti_c3:s4' => 'Si usas la fecha directa de tu tabla de ventas/pagos, los días sin movimiento desaparecen y fallan las comparaciones mes contra mes. Una **tabla calendario** tiene todos los días corridos del año (sin huecos) con columnas de Año, Mes y Trimestre, y se marca como tabla de fechas en Power BI.',

        // ti_c4 — Diseño de KPIs de negocio
        'ti_c4:s1' => 'Un KPI bien definido no deja dudas en una reunión: tiene nombre, fórmula exacta (`Contactados / Clientes marcados`), fuente de datos y quién lo actualiza. Si dos áreas calculan «morosidad» con denominadores distintos, pierdes credibilidad.',
        'ti_c4:s2' => 'Métrica de vanidad: «envié 200 correos» (suena grande pero no dice si funcionó). Métrica accionable: «tasa de respuesta = 12%» (te dice si debes cambiar el CV o el canal). En entrevista siempre habla de métricas que disparan decisiones.',
        'ti_c4:s3' => 'Todo KPI serio lleva un umbral (meta y alerta): ej. «si la contactabilidad baja de 35% dos días seguidos, se revisa la base de teléfonos». Sin umbral, nadie sabe si el número es bueno o malo.',
        'ti_c4:s4' => 'Indicador **rezagado** mide lo que ya pasó (ej. cartera castigada del mes). Indicador **líder** avisa antes de que explote el problema (ej. caída en promesas de pago esta semana). En banca y BI valoran mucho que propongas indicadores líderes.',

        // ti_c5 — Fundamentos web y flujo Git/GitHub
        'ti_c5:s1' => '`GET` pide información (abrir una página o filtrar una tabla; nunca debería borrar ni modificar datos). `POST` envía cambios (guardar un formulario o eliminar). Códigos clave: `200` todo bien, `302` redirección tras guardar (PRG), `404` no existe, `500` error interno del servidor.',
        'ti_c5:s2' => 'CRUD son las 4 operaciones básicas de casi cualquier sistema de gestión: Crear (`INSERT`), Leer (`SELECT`), Actualizar (`UPDATE`) y Borrar (`DELETE`). Tu `GestorPostulaciones` es un ejemplo real y completo de CRUD con reglas de negocio.',
        'ti_c5:s3' => 'Flujo diario seguro: `git status` (ver qué tocaste), `git add archivo` (preparar), `git commit -m "feat: ..."` (guardar foto con mensaje claro), `git branch nueva-rama` (probar sin malograr `main`) y `git push` (subir a GitHub).',
        'ti_c5:s4' => 'Un reclutador técnico mira tu README 30 segundos. Estructura ganadora: 1) Qué problema real resuelve en 2 líneas, 2) Captura de pantalla limpia, 3) Stack usado, 4) Cómo correrlo en 2 comandos y 5) Cómo se prueba.',

        // ti_t1 — SQL sólido de entrevistas
        'ti_t1:s1' => '`INNER JOIN` devuelve solo lo que coincide en ambas tablas. `LEFT JOIN` trae todo lo de la tabla izquierda aunque no tenga pareja en la derecha. Truco clásico de entrevista: `LEFT JOIN ... WHERE derecha.id IS NULL` encuentra clientes sin pagos o facturas sin sustento.',
        'ti_t1:s2' => '`WHERE` filtra filas **antes** de agrupar; `HAVING` filtra grupos **después** de `GROUP BY` (ej. `HAVING COUNT(*) > 1` para hallar duplicados). `COALESCE(col, 0)` reemplaza nulos por cero y `NULLIF(denominador, 0)` evita que tu query explote al dividir por cero.',
        'ti_t1:s3' => '`CASE WHEN` es el `SI()` de Excel dentro de SQL. Sirve para crear categorías (ej. tramos de mora) o hacer conteos condicionales en una sola pasada: `SUM(CASE WHEN estado = \'Rechazado\' THEN 1 ELSE 0 END)`.',
        'ti_t1:s4' => 'Una CTE (`WITH resumen AS (SELECT ...) SELECT * FROM resumen`) te permite dividir una consulta difícil en 2 o 3 pasos con nombre claro, en vez de anidar subconsultas ilegibles. En entrevistas ordena tu pensamiento y se lee mucho mejor.',
        'ti_t1:s5' => 'Las Window Functions calculan sobre un grupo **sin colapsar filas**: `ROW_NUMBER() OVER (PARTITION BY empresa ORDER BY fecha DESC)` saca el último contacto de cada empresa; `LAG(monto) OVER (ORDER BY mes)` trae el mes anterior para calcular variación; `SUM(monto) OVER (ORDER BY fecha)` calcula acumulado.',

        // ti_t2 — Excel avanzado + Power Query + Power Automate
        'ti_t2:s1' => 'En vez de borrar columnas y cambiar formatos a mano cada mes, en Power Query (Datos → Obtener datos → Desde carpeta) grabas esos pasos una vez. Cuando llega el archivo de enero, solo lo pegas en la carpeta y das clic en «Actualizar todo».',
        'ti_t2:s2' => '`Merge` (Combinar consultas) en Power Query equivale a un `LEFT JOIN` de SQL (cruzar tablas por DNI o código). `Append` (Anexar consultas) apila tablas con las mismas columnas (ej. unir Enero + Febrero + Marzo en una sola base).',
        'ti_t2:s3' => '`BUSCARX` reemplaza a `BUSCARV` porque busca hacia la izquierda, no se rompe si insertas columnas y maneja el «no encontrado» sin `SI.ERROR`. Combínalo con `SUMAR.SI.CONJUNTO` y tablas dinámicas conectadas a Power Query.',
        'ti_t2:s4' => 'Power Automate automatiza tareas repetitivas de Office 365 sin servidor: ej. «cuando llegue un correo con asunto Reporte Diario, guarda el Excel adjunto automáticamente en la carpeta de OneDrive/SharePoint que lee mi Power BI».',

        // ti_t3 — Python + Pandas sobre datos reales
        'ti_t3:s1' => 'Al leer archivos en Perú, casi siempre debes pasar `encoding="utf-8"` (o `"latin-1"` si viene de sistemas viejos) y `sep=";"` si es CSV europeo/Excel en español. Para códigos como DNI o RUC usa `dtype={"dni": str}` para no perder los ceros a la izquierda.',
        'ti_t3:s2' => 'Rutina rápida de higiene en Pandas: `df.isna().sum()` (cuántos nulos hay por columna), `df["empresa"] = df["empresa"].str.strip()` (quitar espacios), `pd.to_datetime(df["fecha"], dayfirst=True, errors="coerce")` (fechas peruanas DD/MM/AAAA sin romper el script).',
        'ti_t3:s3' => '`df[df.duplicated(subset=["dni", "fecha"], keep=False)]` te muestra todos los duplicados sospechosos para inspeccionarlos antes de decidir si los borras con `drop_duplicates()`. Nunca borres duplicados a ciegas sin saber por qué aparecieron.',
        'ti_t3:s4' => '`pd.merge(pagos, clientes, on="cliente_id", how="left")` equivale a `LEFT JOIN`. Luego `df.groupby("area").agg(total=("monto", "sum"), casos=("id", "count"))` arma tablas resumen limpias en 2 líneas.',
        'ti_t3:s5' => 'Cerrar el ciclo: exporta el resultado con `df.to_excel("reporte_limpio.xlsx", index=False)` (siempre `index=False` para no meter una columna 0,1,2 inútil) o guarda en SQLite con `df.to_sql("tabla", con, if_exists="replace", index=False)`.',

        // ti_t4 — Power BI práctico y DAX base
        'ti_t4:s1' => 'Conecta tus dimensiones (Calendario, Clientes) hacia la tabla de hechos en relación 1:N de dirección única y haz clic derecho en tu calendario → «Marcar como tabla de fechas». Esto habilita todas las funciones de tiempo en DAX.',
        'ti_t4:s2' => 'Regla práctica: crea **columnas calculadas** solo si necesitas filtrar o segmentar por ese valor (ej. tramo de mora); crea **medidas** para todos tus KPIs (`% Mora = DIVIDE([Saldo Vencido], [Saldo Total], 0)`). `DIVIDE` evita mostrar «Infinito» o «NaN» cuando el denominador es 0.',
        'ti_t4:s3' => '`CALCULATE([Saldo Total], Cartera[Estado] = "Vencido")` cambia el filtro para calcular un subconjunto específico. `SUMX(Tabla, Tabla[Cantidad] * Tabla[Precio])` recorre fila por fila cuando necesitas multiplicar antes de sumar.',
        'ti_t4:s4' => 'Con tabla calendario activa, `CALCULATE([Recupero], SAMEPERIODLASTYEAR(Calendario[Fecha]))` compara contra el mismo mes del año pasado, y `TOTALMTD([Recupero], Calendario[Fecha])` calcula el acumulado del mes en curso.',

        // ti_t5 — Portafolio verificable en GitHub
        'ti_t5:s1' => 'Tu `GestorPostulaciones` ya demuestra SQL, arquitectura limpia, migraciones idempotentes, pruebas automatizadas y criterio de negocio (DEC-001 a DEC-021). Solo asegúrate de que el README refleje todo lo que realmente hace hoy.',
        'ti_t5:s2' => 'Un segundo repo enfocado en Datos/BI (por ejemplo, tu caso práctico SQL + Pandas de Fraude y Clasificación SBS con datos sintéticos + capturas de Power BI) cubre exactamente lo que piden las vacantes de Practicante de Datos y Riesgos.',
        'ti_t5:s3' => 'Antes de compartir cualquier repo en LinkedIn o CV, corre `git status` y revisa que no haya quedado ningún `.sqlite` real, `.env`, DNI, teléfono o archivo de `job-search/profile.md` en el historial.',
        'ti_t5:s4' => 'Estructura tu pitch en 90 segundos: 1) «Tenía el problema real de perder trazabilidad al postular», 2) «Armé un sistema en PHP + SQLite con reglas de negocio, pruebas y módulos de preparación», 3) «Eso me enseñó a modelar datos, probar cambios y documentar decisiones».',

        // ═══════════════════════════════════════════════════════════════
        // RUTA 2: FRAUDE ENTRY LEVEL (BANCA, FINANCIERAS Y FINTECH PERÚ)
        // ═══════════════════════════════════════════════════════════════

        // fr_c1 — Tipologías de fraude digital en Perú
        'fr_c1:s1' => '**Phishing** llega por correo falso; **Smishing** por SMS falso («su cuenta BCP/BBVA fue bloqueada, ingrese aquí»); **Vishing** por llamada telefónica de un falso asesor de seguridad pidiendo validar datos. En Perú el smishing y vishing son la puerta #1 de fraude.',
        'fr_c1:s2' => 'La ingeniería social no hackea el sistema del banco: manipula psicológicamente al cliente usando miedo o urgencia («están haciendo una compra de S/ 3,500 ahora mismo, dícteme el código que le llegó por SMS para anularla») y así roba el OTP/token.',
        'fr_c1:s3' => '**SIM Swapping** ocurre cuando el estafador consigue un duplicado del chip telefónico de la víctima (suplantando identidad o con cómplice). El teléfono real se queda «sin señal» y todos los SMS bancarios/tokens llegan al chip del delincuente.',
        'fr_c1:s4' => '**ATO (Account Takeover)** es cuando un tercero toma control total de la banca móvil o billetera (cambia correo/clave y vacía fondos). **CNP (Card Not Present)** es fraude en compras por internet donde no hay tarjeta física ni chip, solo los 16 dígitos, fecha y CVV.',

        // fr_c2 — Ciclo de vida de una alerta de fraude
        'fr_c2:s1' => 'El motor antifraude vigila transacciones en tiempo real. Si una operación rompe una regla (ej. 3 transferencias seguidas de madrugada) o saca un puntaje (score) alto de riesgo, cae en la cola del analista como una alerta.',
        'fr_c2:s2' => 'Nunca se decide mirando una sola fila: revisas el historial del cliente (¿suele gastar ese monto?, ¿compra en ese comercio/país?, ¿cambió de celular o clave hace 10 minutos?). El contexto separa una compra real de un ataque.',
        'fr_c2:s3' => 'Si el riesgo es alto, se aplica contención: bloqueo preventivo de tarjeta/canal o llamada de validación al teléfono registrado del cliente (verificando identidad sin pedirle claves secretas ni OTP).',
        'fr_c2:s4' => 'Cada alerta cerrada se **tipifica** con precisión (fraude confirmado, operación reconocida/falso positivo, cliente no contactado). Tu experiencia previa tipificando llamadas en V&V te da ventaja directa aquí: una mala tipificación arruina las métricas del área.',

        // fr_c3 — Contracargos (chargebacks) y disputas
        'fr_c3:s1' => 'En un pago con tarjeta participan 5 actores: **Tarjetahabiente** (cliente), **Emisor** (su banco), **Marca** (Visa/Mastercard), **Adquirente** (quien procesa pagos al comercio, ej. Niubiz/Izipay) y **Comercio**. El contracargo es el reclamo formal del emisor al adquirente.',
        'fr_c3:s2' => '**Fraude externo**: un tercero robó datos y compró. **Error operativo**: cobro duplicado por falla del POS. **Fraude amistoso**: el propio cliente (o un familiar) hizo la compra, recibió el producto y luego la desconoce para no pagar.',
        'fr_c3:s3' => 'Para decidir si procede el contracargo se revisan evidencias: si la compra pasó validación 3D Secure/OTP, dirección IP y geolocalización, historial previo en el mismo comercio y constancia de entrega.',
        'fr_c3:s4' => 'Los reclamos tienen plazos regulatorios estrictos (SBS/INDECOPI) y de marca. El cliente que llama por un consumo no reconocido está asustado o molesto: se requiere empatía firme, registrar hechos exactos y nunca prometer devolución antes de investigar.',

        // fr_c4 — Marco SPLAFT, KYC / KYB y UIF-SBS
        'fr_c4:s1' => '**KYC (Know Your Customer)** es verificar quién es realmente el cliente persona natural (DNI, ocupación, origen de ingresos). **KYB (Know Your Business)** aplica a empresas: validar RUC, rubro real y **beneficiario final** (la persona real detrás de la empresa).',
        'fr_c4:s2' => 'Bajo el Enfoque Basado en Riesgos, no todos los clientes tienen el mismo control: cuentas pequeñas tienen debida diligencia **simplificada**; clientes normales, **general**; y personas políticamente expuestas (**PEP**) o rubros de alto riesgo pasan por debida diligencia **reforzada**.',
        'fr_c4:s3' => 'Una **operación inusual** no cuadra con el perfil del cliente (ej. alguien que gana S/ 2,000 deposita S/ 40,000 en efectivo) y se investiga. Si tras analizarla no tiene sustento lícito, el Oficial de Cumplimiento envía un **ROS (Reporte de Operación Sospechosa)** confidencial a la UIF-SBS.',
        'fr_c4:s4' => 'Diferencia clave en entrevistas: **Prevención de Fraude** protege al banco y al cliente de robos/estafas (pérdida directa). **PLAFT/Cumplimiento** evita que el banco sea usado para lavar dinero ilícito (riesgo legal/reputacional). Se cruzan cuando una cuenta «mula» recibe dinero robado.',

        // fr_c5 — Equilibrio fraude vs. fricción del cliente
        'fr_c5:s1' => 'Un **falso positivo** es bloquear una compra que SÍ era del cliente real. Consecuencia: el cliente pasa vergüenza en caja, llama molesto y puede dejar de usar tu tarjeta («efecto insulto»).',
        'fr_c5:s2' => 'Un **falso negativo** es dejar pasar una operación fraudulenta sin alertarla. Consecuencia: pérdida económica directa (quebranto), reclamo del cliente y posible sanción o daño reputacional.',
        'fr_c5:s3' => 'En vez de elegir entre «dejar pasar todo» o «bloquear todo», la banca usa **fricción escalonada (step-up)**: si una operación es media sospechosa, pide biometría facial o notificación push antes de bloquear la tarjeta.',
        'fr_c5:s4' => 'Respuesta sólida de entrevista: «Depende del canal y monto. Para montos altos priorizo contener el quebranto con validación adicional; para montos bajos busco no ahogar al cliente con falsos positivos. El objetivo es maximizar pérdida evitada manteniendo fricción controlada».',

        // fr_t1 — SQL y Python para detección de anomalías
        'fr_t1:s1' => 'Con `LAG(fecha_hora) OVER (PARTITION BY cliente_id ORDER BY fecha_hora)` calculas cuántos minutos pasaron desde la operación anterior del mismo cliente. Si ves 3 o más transacciones en menos de 10 minutos, es una alerta clásica de ataque automatizado o prueba de tarjeta.',
        'fr_t1:s2' => 'Con `AVG(monto) OVER (PARTITION BY cliente_id)` en SQL (o `groupby("cliente_id")["monto"].transform("mean")` en Pandas) comparas el gasto actual contra el comportamiento normal de ese cliente. Un monto >3 veces su promedio habitual dispara revisión.',
        'fr_t1:s3' => 'Cruzar hora de la operación (`strftime(\'%H\', fecha)` entre 01:00 y 05:00) junto con un canal nuevo (ej. cliente que solo usaba cajero y de pronto hace transferencia web) reduce falsos positivos frente a mirar solo el monto.',
        'fr_t1:s4' => 'Un `GROUP BY ip_address HAVING COUNT(DISTINCT cliente_id) >= 3` detecta redes de cuentas «mula» o un mismo estafador probando varias cuentas robadas desde un solo celular o IP.',

        // fr_t2 — Tablero de alertas y falsos positivos
        'fr_t2:s1' => 'Tasa de fraude por canal = `(Monto o casos de fraude en el canal) / (Total transaccionado en el canal)`. Permite ver rápido si el ataque está concentrado en e-commerce, app móvil o transferencias.',
        'fr_t2:s2' => 'Tasa de falsos positivos = `(Alertas confirmadas como legítimas) / (Total de alertas generadas)`. Si una regla tiene 95% de falsos positivos, está saturando a los analistas y necesita recalibrar su umbral.',
        'fr_t2:s3' => '**Monto prevenido** es lo que bloqueaste a tiempo antes de que salga el dinero; **quebranto** es la pérdida neta que el banco no pudo recuperar. Compararlos muestra el valor real del equipo antifraude.',
        'fr_t2:s4' => '**SLA (Acuerdo de Nivel de Servicio)** mide cuánto tarda el equipo desde que salta la alerta hasta que se atiende (en fraude en tiempo real, minutos importan: si respondes 3 horas tarde, ya vaciaron la cuenta).',

        // fr_t3 — Ciberseguridad bancaria (SBS 504-2021 / dic. 2026) y GRC
        'fr_t3:s1' => 'MFA/OTP frena el robo simple de contraseñas, pero falla si engañan al cliente por teléfono o hacen SIM swapping. Por eso la **SBS** remarca que el **monitoreo transaccional** va separado de la autenticación: aunque el cliente haya pasado el OTP, el banco debe detectar si la operación es atípica.',
        'fr_t3:s2' => 'Desde el **1 de diciembre de 2026**, la SBS sanciona como **infracción grave** no reportar incidentes significativos de ciberseguridad (incluidos fraudes que afecten clientes). En entrevista esto te posiciona en **GRC / Gobernanza**: entender plazos, trazabilidad y reporte regulatorio.',
        'fr_t3:s3' => 'En un enlace de phishing revisas el dominio real (`bcp-seguridad-pe.com` no es `viabcp.com`), acortadores y robo de cookies/tokens de sesión (que permiten entrar a la cuenta incluso después del MFA).',
        'fr_t3:s4' => 'Un log básico de acceso trae `timestamp`, `IP`, `user_agent` y `resultado`. Ver 15 intentos fallidos desde una IP extranjera seguidos de 1 éxito es evidencia directa tanto para contener un fraude como para documentar el expediente ante auditoría o SBS.',

        // fr_t4 — Certificado PLAFT SBS + glosario operativo
        'fr_t4:s1' => 'La SBS ofrece cursos/certificados virtuales gratuitos de orientación en PLAFT. Completarlo demuestra interés serio en el sector financiero peruano sin gastar dinero.',
        'fr_t4:s2' => 'Tener tu glosario corto a mano (ATO, CNP, SIM swapping, chargeback, falso positivo, quebranto, KYC, ROS, PEP, cuenta mula, SLA) evita que te quedes callado en un filtro telefónico de 10 minutos.',
        'fr_t4:s3' => 'Tu puente real: en Grupo V&V ya manejaste clientes tensos por teléfono, validaste información, tipificaste gestiones y cuidaste indicadores de calidad. En una mesa de fraude haces lo mismo pero para validar alertas y proteger cuentas.',
        'fr_t4:s4' => 'Apenas tengas el certificado, agrégalo a la sección Certificaciones de tu CV y LinkedIn, y marca como hecha la acción correspondiente en `/acciones.php`.',

        // ═══════════════════════════════════════════════════════════════
        // RUTA 3: RIESGO OPERACIONAL, CUMPLIMIENTO & MIS CON DATOS (AD HOC)
        // ═══════════════════════════════════════════════════════════════

        // rm_c1 — Marco SBS de Gestión Integral y Riesgo Operacional
        'rm_c1:s1' => 'Las **Tres Líneas de Defensa** (Res. SBS 272-2017) ordenan quién hace qué en un banco: **1ra línea** son las áreas que operan/venden (dueñas del riesgo); **2da línea** son Riesgos y Cumplimiento (ponen reglas, monitorean y «retan» los controles de la 1ra línea); **3ra línea** es Auditoría Interna (revisa de forma independiente a las dos anteriores).',
        'rm_c1:s2' => 'Según la **Res. SBS 2116-2009**, **Riesgo Operacional** es la posibilidad de sufrir pérdidas por 4 causas: fallas en procesos internos, errores o fraude de personas, fallas de sistemas/TI o eventos externos (terremotos, cortes, fraude externo).',
        'rm_c1:s3' => '**RCSA** (Autoevaluación de Riesgos y Controles) es el taller/matriz donde cada área identifica qué puede salir mal, puntúa su Probabilidad × Impacto (**riesgo inherente**), evalúa los controles existentes (preventivos o detectivos) y obtiene el **riesgo residual** (lo que queda expuesto).',
        'rm_c1:s4' => 'La **BEP (Base de Eventos de Pérdida)** registra lo que ya falló y cuánto costó (ej. multa o error de pago). Los **KRIs (Key Risk Indicators)** son señales tempranas antes de perder plata (ej. rotación alta de personal o acumulación de conciliaciones sin cerrar).',
        'rm_c1:s5' => '**BCP (Plan de Continuidad de Negocio)** y **BIA (Análisis de Impacto)** responden: si se cae el sistema o hay un sismo, ¿qué procesos son críticos y cuántas horas máximo pueden estar parados antes de dañar al banco o incumplir con la SBS?',

        // rm_c2 — Control Interno, Controles SOX y Auditoría Continua
        'rm_c2:s1' => 'Antes un auditor pedía 30 expedientes al azar (muestreo) y si todos estaban bien asumía que el resto también. Con **auditoría continua** usas SQL o Python para revisar el 100% de registros cada semana y detectar anomalías automáticamente.',
        'rm_c2:s2' => 'En control interno existe una regla famosa: «lo que no tiene evidencia, no se hizo». La **pista de auditoría** deja rastro verificable de quién hizo una operación, cuándo, qué valor cambió y qué documento la respalda (como ya hiciste con trazabilidad en EMAPE/SERPAR).',
        'rm_c2:s3' => '**Segregación de funciones** evita fraude interno y errores graves: la misma persona que crea un proveedor o carga una orden de pago NO puede ser quien aprueba el desembolso. Los **controles SOX** exigen probar periódicamente que esa separación se cumple.',
        'rm_c2:s4' => 'Conciliar es cruzar dos fuentes independientes (ej. el sistema que registró los cobros vs. el extracto bancario real) para confirmar que cuadran al centavo y investigar cualquier diferencia abierta.',

        // rm_c3 — Riesgo de Crédito, Clasificación SBS y MIS de Cobranzas
        'rm_c3:s1' => 'La **Res. SBS 11356-2008** clasifica a todo deudor en 5 categorías: **Normal (0)** al día; **CPP (1)** problemas potenciales (atraso leve); **Deficiente (2)**; **Dudoso (3)**; y **Pérdida (4)** (atraso grave/incobrable). Los días exactos dependen del tipo de crédito (consumo, microempresa, hipotecario).',
        'rm_c3:s2' => 'Una **provisión** es dinero que el banco separa como gasto por si el cliente no paga: las **genéricas** aplican incluso a clientes Normal; las **específicas** suben fuerte al pasar a CPP, Deficiente, Dudoso y Pérdida. **NIIF 9** complementa esto exigiendo estimar «pérdida esperada» hacia adelante, no solo cuando ya cayó en mora.',
        'rm_c3:s3' => 'En cobranzas el discurso cambia según el atraso: **preventiva** (antes de vencer, recordatorio amable), **temprana** (1–30 días, evitar que crezca la mora), **tardía** (>30 días, negociar fraccionamiento/refinanciamiento) y **castigada** (deuda ya provisionada al 100%, gestión externa o judicial).',
        'rm_c3:s4' => 'KPIs diarios que debes saber definir al vuelo: **contactabilidad** (clientes con los que hablaste / cartera), **promesa de pago (PP)** (acuerdos con monto y fecha), **cumplimiento de PP** (quiénes sí pagaron lo prometido) y **recupero** (soles cobrados / meta).',
        'rm_c3:s5' => '**Roll rate** mide qué % de clientes empeoró de un tramo al siguiente este mes (ej. 8% de los que estaban en 1–30 días pasaron a 31–60). **Cosechas (vintages)** agrupa créditos por mes en que se desembolsaron para ver si los préstamos de marzo están saliendo peores que los de enero.',

        // rm_c4 — Integridad Pública (SIP-PCM), SCI y Compliance Privado (Ley 30424)
        'rm_c4:s1' => 'El **Modelo de Integridad Pública** (SIP-PCM) exige a las entidades mapear **riesgos de corrupción**, controlar conflictos de interés y gestionar canales de denuncias. Es el área del Estado donde **Ciencia Política** figura de forma explícita junto a Derecho y Administración.',
        'rm_c4:s2' => 'El **Sistema de Control Interno (SCI)** de la Contraloría no es solo de abogados: lo suelen aterrizar **OPPM** y Administración mediante diagnóstico, matrices de riesgo, planes de acción y verificación de evidencias en el aplicativo oficial.',
        'rm_c4:s3' => 'En el privado, además de SPLAFT (SBS), existe la **Ley 30424** (Modelo de Prevención de Delitos – SMV), que exige a las empresas prevenir soborno, lavado y colusión usando exactamente el mismo método: identificación de riesgos, controles, denuncias y monitoreo.',
        'rm_c4:s4' => 'Tu pitch ganador en 1 línea: «Soy politólogo especializado en riesgo, integridad y cumplimiento que usa datos (Excel, SQL, Power BI, Python) para detectar fraude y fallas de control — tanto en el Estado como en privados».',

        // rm_t1 — SQL y Pandas para Auditoría y Clasificación SBS
        'rm_t1:s1' => 'En SQL escribes `CASE WHEN dias_atraso = 0 THEN \'Normal\' WHEN dias_atraso <= 30 THEN \'CPP\' WHEN dias_atraso <= 60 THEN \'Deficiente\' WHEN dias_atraso <= 120 THEN \'Dudoso\' ELSE \'Perdida\' END` (ajustando umbrales según tipo de crédito). Es el ejercicio más realista de Riesgos en Perú.',
        'rm_t1:s2' => 'Multiplicas el saldo de cada cliente por la tasa de provisión de su tramo (`SUM(saldo * tasa_provision)`) y divides el saldo de CPP+Deficiente+Dudoso+Pérdida entre el saldo total para obtener el % de cartera deteriorada.',
        'rm_t1:s3' => 'Prueba de auditoría #1: `GROUP BY cliente_id, monto, fecha HAVING COUNT(*) > 1` (posible pago duplicado). Prueba #2: `pagos LEFT JOIN ordenes ON ... WHERE ordenes.id IS NULL` (pagos sin orden de sustento).',
        'rm_t1:s4' => 'Con `LAG(numero_documento) OVER (ORDER BY numero_documento)` verificas si `numero_documento - anterior > 1` (saltos de correlativo que pueden ocultar registros borrados o faltantes).',
        'rm_t1:s5' => 'En Pandas: `conc = pd.merge(base_sistema, base_banco, on="codigo_op", how="outer", indicator=True)`. Luego filtras `conc[conc["_merge"] != "both"]` y en 2 segundos tienes la lista exacta de partidas que están en un lado y faltan en el otro.',

        // rm_t2 — Tablero MIS de Cartera, Mora y KRIs en Power BI
        'rm_t2:s1' => 'Un gráfico de barras apiladas por mes mostrando qué % de la cartera está en Normal, CPP, Deficiente, Dudoso y Pérdida deja ver en 3 segundos si la calidad crediticia se está deteriorando.',
        'rm_t2:s2' => 'Los KRIs en un tablero de Riesgos deben mostrar tendencia (últimos 6 meses) y línea de límite máximo tolerado: ej. mora temprana > 4.5% o más de 3 incidentes operativos en el mes.',
        'rm_t2:s3' => 'En MIS de cobranzas, el jefe necesita ver dos cosas juntas: cuánto se recuperó vs. la meta del mes (`% alcance`) y si las promesas de pago registradas realmente se están cumpliendo (para detectar promesas infladas).',
        'rm_t2:s4' => 'El **apetito de riesgo** se traduce visualmente a semáforos: Verde (dentro de rango normal), Ámbar (alerta temprana, revisar causas), Rojo (excedió límite, requiere plan de acción inmediato).',

        // rm_t3 — Automatización de Reportes Regulatorios y Operativos
        'rm_t3:s1' => 'Usar una convención fija (ej. `insumos/2026-12/cartera_20261201.csv`) evita que un script o Power Query se rompa porque alguien guardó el archivo como «cartera_final_v2_OK.xlsx».',
        'rm_t3:s2' => 'Antes de calcular nada, tu script revisa que existan las columnas obligatorias, que no haya montos negativos donde no corresponde y que el total cuadre. Si algo viene roto, avisa al instante en vez de generar un reporte silenciosamente malo.',
        'rm_t3:s3' => 'Cada vez que alguien copia y pega entre 4 Excels a mano hay riesgo operacional de borrar una fórmula. Reemplazar eso con Power Query o Python hace el proceso repetible en 10 segundos y sin errores humanos.',
        'rm_t3:s4' => 'Guardar un pequeño registro (fecha, archivo leído, filas procesadas, suma de control) te protege ante auditoría: puedes demostrar exactamente con qué datos salió cada reporte enviado a gerencia o SBS.',

        // rm_t4 — Estados Financieros y Ratios de Riesgo Bancario
        'rm_t4:s1' => 'En un banco, las **colocaciones** (préstamos) son su principal Activo y los **depósitos** del público su principal Pasivo. En el Estado de Resultados, el **gasto en provisiones** resta directo de la utilidad cuando sube la mora.',
        'rm_t4:s2' => '**Ratio de morosidad** = `Cartera atrasada / Colocaciones brutas` (mide qué parte de los préstamos no se está pagando a tiempo). **Cobertura de provisiones** = `Provisiones / Cartera atrasada` (>100% significa que el banco tiene colchón suficiente para cubrir su mora).',
        'rm_t4:s3' => 'Si la morosidad se dispara y las provisiones consumen la utilidad, el golpe termina reduciendo el **patrimonio efectivo** (el colchón mínimo que exige la SBS para que el banco siga siendo solvente).',
        'rm_t4:s4' => 'Ejercicio de 20 minutos: entra al portal de la SBS (Estadísticas → Sistema Financiero), descarga el último resumen de BCP o Mibanco, ubica Colocaciones, Morosidad y Provisiones, y anota 4 conclusiones simples.',
    ];
}

function roadmap_explicacion_subpunto(string $hito_clave, string $subpunto_clave): string {
    $lecciones = roadmap_lecciones_subpuntos();
    return $lecciones[$hito_clave . ':' . $subpunto_clave] ?? '';
}
