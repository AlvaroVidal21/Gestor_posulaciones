# Guía: caso de fraude y cartera

Todos los datos son **inventados**. No representan a personas ni a entidades reales.

## Qué hay en la carpeta

| Archivo | Para qué sirve |
|---|---|
| `caso.sqlite` | Las 7 tablas juntas, listas para consultar con SQL |
| `datos/*.csv` | Las mismas tablas, para Pandas, Excel y Power BI |
| `generar_datos.py` | Vuelve a crear todo si algo se daña |
| `comprobar/resultados.md` | Los resultados esperados. **Ábrelo solo después de intentarlo** |

## Las tablas

| Tabla | Cada fila es | Columnas que más usarás |
|---|---|---|
| `clientes` | un cliente | `cliente_id`, `segmento`, `region` |
| `transacciones` | una compra de noviembre de 2026 | `cliente_id`, `fecha_hora`, `monto`, `canal`, `rubro` |
| `cartera` | un crédito **en un cierre de mes** | `fecha_corte`, `credito_id`, `saldo`, `dias_atraso` |
| `productos` | un tipo de crédito | `producto_id`, `producto` |
| `calendario` | un cierre de mes | `fecha`, `mes` |
| `pagos_banco` | un pago que el banco sí recibió | `operacion_id`, `monto` |
| `pagos_registro` | un pago que anotó la empresa | `operacion_id`, `monto` |

**Cuidado con `cartera`:** cada crédito aparece 6 veces, una por mes. Si sumas todo el saldo,
lo cuentas seis veces. Filtra siempre una sola `fecha_corte`.

## Antes de empezar

Abre la base desde esta carpeta:

```bash
sqlite3 -header -column caso.sqlite
```

Prueba esta consulta. Muestra cinco compras; para salir escribe `.quit`.

```sql
SELECT * FROM transacciones LIMIT 5;
```

## Paso 4: SQL y Pandas

### Consulta A: muchas compras seguidas

**Pregunta:** ¿qué clientes hicieron 3 o más compras en menos de 10 minutos?

Pista: ordena las compras de cada cliente por hora y compara cada una con la de **dos lugares
antes**. Para eso sirve `LAG(fecha_hora, 2) OVER (PARTITION BY cliente_id ORDER BY fecha_hora)`.
Con `julianday()` puedes restar dos fechas; el resultado está en días, así que multiplícalo por 1440
para tener minutos.

**Después piensa:** ¿todas parecen fraude? Mira el rubro, el canal y los montos. Una alerta no es
una prueba.

### Consulta B: montos fuera de lo normal

**Pregunta:** ¿qué compras superan 3 veces el promedio de ese mismo cliente?

Pista: primero calcula el promedio por cliente con `AVG` y `GROUP BY`; luego une ese resultado con
`transacciones` mediante `JOIN`. Usa el promedio de todas sus compras, incluida la que evalúas.

### Consulta C: clasificar la cartera

**Pregunta:** en el cierre `2026-11-30`, ¿cuántos créditos y cuánto saldo hay en cada categoría?

Pista: usa `CASE WHEN` con estos tramos, para consumo y microempresa:

| Días de atraso | Categoría |
|---|---|
| 0 a 8 | Normal |
| 9 a 30 | CPP (con problemas potenciales) |
| 31 a 60 | Deficiente |
| 61 a 120 | Dudoso |
| Más de 120 | Pérdida |

Compara estos tramos con la Res. SBS 11356-2008 cuando hagas el paso 2. El caso está simplificado:
clasifica cada crédito por sus días de atraso, no al deudor por todas sus deudas.

### Script de Pandas: cruzar pagos

**Pregunta:** ¿en qué no coinciden `pagos_banco.csv` y `pagos_registro.csv`?

Busca cuatro cosas: pagos sin registrar, registros que el banco no tiene, montos distintos y
operaciones anotadas dos veces.

Pista: revisa primero las repetidas con `duplicated("operacion_id")`. Después usa
`merge(..., on="operacion_id", how="outer", indicator=True)`.

Para ejecutar tu script con Pandas, sin instalarlo en el sistema:

```bash
uv run --with pandas python cruce_pagos.py
```

La primera vez descarga Pandas.

## Paso 5: tablero en Power BI

1. Importa `cartera`, `clientes`, `productos` y `calendario`. Los decimales usan **punto**: si los
   saldos salen enormes, cambia el tipo de la columna con configuración regional «Inglés (Estados Unidos)».
2. Relaciona `cartera` con las otras tres: por `cliente_id`, por `producto_id`, y `fecha_corte` con `fecha`.
3. Crea tres medidas:
   - **Cartera total:** suma del saldo.
   - **% en mora:** saldo con más de 30 días de atraso, dividido entre la cartera total. Es la
     definición de este caso; cada entidad usa la suya, y en el tablero hay que decir cuál.
   - **Mora por tramo:** saldo en 1 a 30, 31 a 60, 61 a 90 y más de 90 días.
4. Arma una página: la cartera y la mora del último cierre, su evolución en seis meses y la mora
   por tramo. Deja elegir un solo mes.
5. Escribe tres conclusiones: qué cambió, dónde se concentra y qué revisarías primero.

## Cuando lo subas a GitHub

- Sube tus consultas, tu script, los CSV, capturas y un README con **tus** palabras.
- Di que los datos son inventados y que es un proyecto de práctica.
- Puedes decir que la base de datos se preparó con ayuda de IA. Las consultas y el análisis deben
  ser tuyos: te van a preguntar por ellos.
