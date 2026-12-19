# Resultados esperados

Ábrelo solo después de intentarlo. Se calcularon por separado con SQL y con Python, y coinciden.

## Consulta A: ráfagas
**9 clientes:** C034, C074, C091, C097, C113, C118, C121, C155 y C186.

- Seis hicieron compras web de tecnología: merecen revisión.
- Tres (C091, C113 y C186) pagaron montos pequeños de transporte, con tarjeta presente. Pueden ser
  varios pasajes seguidos.

Los datos no prueban fraude en ningún caso: dicen a quién revisar primero.

## Consulta B: montos altos
**12 compras:** T00444, T00524, T00567, T00862, T00885, T01145, T01384, T01519, T01671, T01707,
T01811 y T01876.

## Consulta C: cartera al 2026-11-30

| Categoría | Créditos | Saldo |
|---|---:|---:|
| Normal | 129 | 1,481,562.35 |
| CPP | 12 | 151,135.89 |
| Deficiente | 10 | 156,759.85 |
| Dudoso | 8 | 147,922.53 |
| Pérdida | 1 | 19,508.68 |
| **Total** | **160** | **1,956,889.30** |

## Cruce de pagos

| Diferencia | Cantidad |
|---|---:|
| En el banco, sin registrar | 8 |
| Registrados, sin pago en el banco | 5 |
| Monto distinto | 6 |
| Anotados dos veces | 2 (OP0012 y OP0128) |

## Tablero

| Cierre | Cartera total | % en mora (más de 30 días) |
|---|---:|---:|
| 2026-06-30 | 2,391,554.45 | 5.68 % |
| 2026-07-31 | 2,297,539.35 | 11.21 % |
| 2026-08-31 | 2,197,093.20 | 7.98 % |
| 2026-09-30 | 2,111,839.29 | 8.67 % |
| 2026-10-31 | 2,030,438.01 | 16.34 % |
| 2026-11-30 | 1,956,889.30 | 16.57 % |

Tramos al 2026-11-30: 1 a 30 días, 200,371.58; 31 a 60, 156,759.85; 61 a 90, 147,922.53; más de 90,
19,508.68.
