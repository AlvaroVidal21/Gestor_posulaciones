"""Genera los datos INVENTADOS del caso de fraude y cartera.

Uso: python3 generar_datos.py
No necesita instalar nada. La semilla es fija: siempre produce los mismos datos.
"""
import csv
import random
import sqlite3
from datetime import date, datetime, timedelta
from pathlib import Path

AQUI = Path(__file__).resolve().parent
DATOS = AQUI / "datos"
azar = random.Random(20261214)

CORTES = [date(2026, 6, 30), date(2026, 7, 31), date(2026, 8, 31),
          date(2026, 9, 30), date(2026, 10, 31), date(2026, 11, 30)]
RUBROS = ["supermercado", "restaurante", "transporte", "farmacia", "ropa", "tecnologia"]
CANALES = ["tarjeta_presente", "compra_web", "app_movil"]

# --- Clientes
clientes = []
for n in range(1, 201):
    clientes.append({
        "cliente_id": f"C{n:03d}",
        "segmento": azar.choices(["masivo", "preferente", "microempresa"], [60, 22, 18])[0],
        "region": azar.choices(["Lima", "Arequipa", "La Libertad", "Piura", "Cusco"], [55, 14, 12, 11, 8])[0],
        "fecha_alta": (date(2019, 1, 1) + timedelta(days=azar.randrange(2500))).isoformat(),
    })

# --- Transacciones de noviembre de 2026
movimientos = []


def mover(cliente, momento, monto, canal, rubro):
    movimientos.append([momento, cliente, round(monto, 2), canal, rubro])


for c in clientes:
    base = azar.uniform(40, 220)
    # Un día distinto por operación: así el ruido normal no crea ráfagas.
    for dia in azar.sample(range(1, 31), azar.randint(10, 16)):
        momento = datetime(2026, 11, dia, azar.randint(7, 22), azar.randrange(60), azar.randrange(60))
        mover(c["cliente_id"], momento, base * azar.uniform(0.5, 1.6), azar.choice(CANALES), azar.choice(RUBROS))

elegidos = azar.sample([c["cliente_id"] for c in clientes], 24)
# 9 ráfagas: seis sospechosas en web y tres con explicación normal (pasajes).
for i, cid in enumerate(elegidos[:9]):
    inicio = datetime(2026, 11, azar.randint(2, 28), azar.randint(0, 23), azar.randint(0, 40))
    for k in range(azar.randint(3, 6)):
        momento = inicio + timedelta(seconds=95 * k + azar.randrange(30))
        if i < 6:
            mover(cid, momento, azar.uniform(15, 60), "compra_web", "tecnologia")
        else:
            mover(cid, momento, azar.uniform(2, 6), "tarjeta_presente", "transporte")
# 12 montos muy por encima de lo habitual del cliente.
for cid in elegidos[9:21]:
    propios = [m[2] for m in movimientos if m[1] == cid]
    momento = datetime(2026, 11, azar.randint(1, 30), azar.randint(0, 23), azar.randrange(60), azar.randrange(60))
    mover(cid, momento, sum(propios) / len(propios) * azar.uniform(7, 11),
          azar.choice(["compra_web", "app_movil"]), azar.choice(["tecnologia", "ropa"]))

movimientos.sort()
transacciones = [{
    "transaccion_id": f"T{n:05d}", "cliente_id": m[1], "fecha_hora": m[0].strftime("%Y-%m-%d %H:%M:%S"),
    "monto": f"{m[2]:.2f}", "canal": m[3], "rubro": m[4],
} for n, m in enumerate(movimientos, 1)]

# --- Cartera: una foto por crédito y por cierre de mes
productos = [
    {"producto_id": "P1", "producto": "Tarjeta de credito", "tipo_credito": "consumo"},
    {"producto_id": "P2", "producto": "Prestamo personal", "tipo_credito": "consumo"},
    {"producto_id": "P3", "producto": "Credito microempresa", "tipo_credito": "microempresa"},
]
cartera = []
for n, cid in enumerate(azar.sample([c["cliente_id"] for c in clientes], 160), 1):
    saldo = azar.uniform(1500, 28000)
    atraso = azar.choices([0, azar.randint(1, 8), azar.randint(9, 60)], [82, 10, 8])[0]
    producto = azar.choices(["P1", "P2", "P3"], [45, 35, 20])[0]
    for i, corte in enumerate(CORTES):
        if i:
            dias = (corte - CORTES[i - 1]).days
            if atraso == 0:
                atraso = azar.randint(1, 28) if azar.random() < 0.10 else 0
            elif azar.random() < 0.42:
                atraso = 0
            else:
                atraso += dias
            if atraso == 0:
                saldo *= azar.uniform(0.92, 0.98)
        cartera.append({
            "fecha_corte": corte.isoformat(), "credito_id": f"K{n:03d}", "cliente_id": cid,
            "producto_id": producto, "saldo": f"{saldo:.2f}", "dias_atraso": atraso,
        })

# --- Pagos: lo que dice el banco contra lo que registró la empresa
banco, registro = [], []
for n in range(1, 301):
    fila = {
        "operacion_id": f"OP{n:04d}",
        "fecha": date(2026, 11, azar.randint(1, 30)).isoformat(),
        "cliente_id": azar.choice(clientes)["cliente_id"],
        "monto": f"{azar.uniform(50, 1800):.2f}",
    }
    banco.append(fila)
    registro.append(dict(fila))
casos = azar.sample(range(300), 21)
falta_registro, falta_banco = set(casos[:8]), set(casos[8:13])
for i in casos[13:19]:                      # monto distinto
    registro[i]["monto"] = f"{float(registro[i]['monto']) + azar.choice([-20, -9, 10, 90]):.2f}"
repetidos = [dict(registro[i]) for i in casos[19:21]]  # registrados dos veces
banco = [f for i, f in enumerate(banco) if i not in falta_banco]
registro = [f for i, f in enumerate(registro) if i not in falta_registro] + repetidos
azar.shuffle(registro)

calendario = [{"fecha": f.isoformat(), "anio": f.year, "mes_numero": f.month,
               "mes": ["jun", "jul", "ago", "set", "oct", "nov"][f.month - 6]} for f in CORTES]

# --- Escribir CSV y la base SQLite lista para consultar
TIPOS = {"monto": "REAL", "saldo": "REAL", "dias_atraso": "INTEGER", "anio": "INTEGER", "mes_numero": "INTEGER"}
DATOS.mkdir(exist_ok=True)
ruta_base = AQUI / "caso.sqlite"
ruta_base.unlink(missing_ok=True)
with sqlite3.connect(ruta_base) as base:
    for nombre, filas in [("clientes", clientes), ("transacciones", transacciones), ("productos", productos),
                          ("cartera", cartera), ("calendario", calendario),
                          ("pagos_banco", banco), ("pagos_registro", registro)]:
        columnas = list(filas[0])
        with open(DATOS / f"{nombre}.csv", "w", newline="", encoding="utf-8") as archivo:
            escritor = csv.DictWriter(archivo, columnas)
            escritor.writeheader()
            escritor.writerows(filas)
        base.execute(f"CREATE TABLE {nombre} ({', '.join(c + ' ' + TIPOS.get(c, 'TEXT') for c in columnas)})")
        base.executemany(f"INSERT INTO {nombre} VALUES ({','.join('?' * len(columnas))})",
                         [tuple(f.values()) for f in filas])
        print(f"{nombre:16} {len(filas):5} filas")
