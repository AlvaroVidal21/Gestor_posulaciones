#!/usr/bin/env python3
"""tests/prueba_rank_sector.py
Comprueba el ordenamiento por sector del registro de vacantes (S1, S4).

Ejecución:
    python3 tests/prueba_rank_sector.py

Cubre, siempre a través de la interfaz pública del CLI:
- El ordenamiento por defecto sigue viendo solo al sector privado.
- `--sector publico` ve solo las entidades públicas y usa los pesos públicos.
- `--sector todos` incluye ambos sectores y usa los pesos privados.
- La diferencia de pesos es observable en la prioridad calculada.
- Los campos públicos (`call`, `bases_url`, `cronograma`) solo se exponen en el sector público.
- Un cronograma con fecha no ISO o un `call` vacío se rechazan en la validación.
- Pedir el sector público sin pesos públicos falla con un mensaje claro, sin romper `validate`.

No toca el proyecto: copia el validador, la configuración y un registro de ejemplo a un
directorio temporal.
"""

from __future__ import annotations

import json
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
VALIDADOR = ROOT / "job-search" / "rank_jobs.py"
CONFIG = ROOT / "job-search" / "config.json"

fallos = 0
total = 0


def verificar(etiqueta: str, esperado, obtenido) -> None:
    global fallos, total
    total += 1
    if esperado == obtenido:
        print(f"  ok   {etiqueta}")
    else:
        fallos += 1
        print(f"  FALLA {etiqueta}\n        esperado: {esperado!r}\n        obtenido: {obtenido!r}")


def verificar_cierto(etiqueta: str, condicion: bool, detalle: str = "") -> None:
    verificar(etiqueta + (f" ({detalle})" if detalle else ""), True, bool(condicion))


# Puntajes elegidos para que los dos juegos de pesos den resultados distintos.
# Pesos privados  (0.40, 0.35, 0.15, 0.10): 90*0.40 + 90*0.35 + 20*0.15 + 20*0.10 = 72.5 -> 73
# Pesos públicos (0.35, 0.30, 0.20, 0.15): 90*0.35 + 90*0.30 + 20*0.20 + 20*0.15 = 65.5 -> 66
PUNTAJES = {"a": 90, "b": 90, "c": 20, "d": 20}
PRIORIDAD_PRIVADA = 73
PRIORIDAD_PUBLICA = 66


def empleo_publico() -> dict:
    return {
        "id": "minedu-cas-027-2026",
        "title": "Analista de Datos (CAS)",
        "company": "Ministerio de Educacion",
        "url": "https://www.gob.pe/institucion/minedu/convocatorias/027-2026",
        "source": "Convocatorias CAS - MINEDU",
        "status": "verified_open",
        "employer_sector": "public",
        "call": "PROCESO DE SELECCION N 027-2026",
        "bases_url": "https://www.gob.pe/bases/027-2026.pdf",
        "cronograma": [
            {"etapa": "Postulacion", "inicio": "2026-08-03", "fin": "2026-08-07", "pagina": 1},
            {"etapa": "Entrevista", "inicio": "2026-08-14", "fin": "2026-08-14", "pagina": 1},
        ],
        "checked_on": "2026-11-26",
        "scores": dict(PUNTAJES),
        "score_confidence": "verified",
        "mandatory_gap": False,
        "barrier": "moderate",
    }


def empleo_privado() -> dict:
    return {
        "id": "privado-back-office",
        "title": "Back Office",
        "company": "Empresa Privada SAC",
        "url": "https://example.com/privado",
        "source": "Computrabajo",
        "status": "verified_open",
        "employer_sector": "private",
        "checked_on": "2026-11-26",
        "scores": {"a": 70, "b": 70, "c": 70, "d": 70},
        "score_confidence": "verified",
        "mandatory_gap": False,
        "barrier": "low",
    }


def ejecutar(carpeta: Path, *argumentos: str) -> subprocess.CompletedProcess:
    return subprocess.run(
        [sys.executable, str(carpeta / "rank_jobs.py"), *argumentos],
        capture_output=True,
        text=True,
        timeout=120,
    )


def escribir_entorno(carpeta: Path, empleos: list[dict], config: dict) -> None:
    shutil.copy(VALIDADOR, carpeta / "rank_jobs.py")
    (carpeta / "jobs.json").write_text(json.dumps(empleos, ensure_ascii=False, indent=2), encoding="utf-8")
    (carpeta / "config.json").write_text(json.dumps(config, ensure_ascii=False, indent=2), encoding="utf-8")


def main() -> int:
    if not VALIDADOR.exists():
        print(f"No se encontró el validador: {VALIDADOR}", file=sys.stderr)
        return 1
    config_base = json.loads(CONFIG.read_text(encoding="utf-8"))

    with tempfile.TemporaryDirectory(prefix="prueba-rank-sector-") as temporal:
        carpeta = Path(temporal)
        escribir_entorno(carpeta, [empleo_publico(), empleo_privado()], config_base)

        print("1. El comportamiento por defecto sigue siendo solo el sector privado (S1)")
        resultado = ejecutar(carpeta, "rank")
        verificar("código de salida", 0, resultado.returncode)
        filas = json.loads(resultado.stdout)
        verificar("solo ve el empleo privado", ["privado-back-office"], [fila["id"] for fila in filas])
        verificar_cierto("no expone campos del sector público",
                         "call" not in filas[0] and "cronograma" not in filas[0])
        por_defecto = resultado.stdout
        resultado = ejecutar(carpeta, "rank", "--sector", "privado")
        verificar("--sector privado es idéntico al valor por defecto", por_defecto, resultado.stdout)
        resultado = ejecutar(carpeta, "rank", "--include-public")
        ids_heredado = [fila["id"] for fila in json.loads(resultado.stdout)]
        verificar("el indicador --include-public sigue incluyendo ambos sectores",
                  ["minedu-cas-027-2026", "privado-back-office"], sorted(ids_heredado))

        print("\n2. --sector publico ve solo entidades públicas y usa sus pesos (S4)")
        resultado = ejecutar(carpeta, "rank", "--sector", "publico")
        verificar("código de salida", 0, resultado.returncode)
        filas = json.loads(resultado.stdout)
        verificar("solo ve el empleo público", ["minedu-cas-027-2026"], [fila["id"] for fila in filas])
        verificar("prioridad calculada con los pesos públicos", PRIORIDAD_PUBLICA, filas[0]["priority"])
        verificar("expone el número de convocatoria", "PROCESO DE SELECCION N 027-2026", filas[0]["call"])
        verificar("expone la URL de las bases", "https://www.gob.pe/bases/027-2026.pdf", filas[0]["bases_url"])
        verificar("expone las dos etapas del cronograma", 2, len(filas[0]["cronograma"]))
        verificar("la primera etapa conserva su fecha", "2026-08-03", filas[0]["cronograma"][0]["inicio"])

        print("\n3. --sector todos usa los pesos privados sobre ambos sectores")
        resultado = ejecutar(carpeta, "rank", "--sector", "todos")
        filas = {fila["id"]: fila for fila in json.loads(resultado.stdout)}
        verificar("incluye los dos sectores", 2, len(filas))
        verificar("prioridad del empleo público con pesos privados",
                  PRIORIDAD_PRIVADA, filas["minedu-cas-027-2026"]["priority"])
        verificar_cierto("no inyecta campos públicos fuera del sector público",
                         "call" not in filas["minedu-cas-027-2026"])
        verificar_cierto("la diferencia de pesos es observable",
                         filas["minedu-cas-027-2026"]["priority"]
                         != PRIORIDAD_PUBLICA)

        print("\n4. Un cronograma mal formado se rechaza en la validación")
        empleos = [empleo_publico(), empleo_privado()]
        empleos[0]["cronograma"][0]["inicio"] = "3 de agosto de 2026"
        escribir_entorno(carpeta, empleos, config_base)
        resultado = ejecutar(carpeta, "validate")
        verificar("código de salida", 1, resultado.returncode)
        verificar_cierto("explica que la fecha debe ser ISO",
                         "must be an ISO date" in resultado.stderr)
        verificar_cierto("señala el índice del problema",
                         "cronograma[0].inicio" in resultado.stderr)

        print("\n5. Un número de convocatoria vacío se rechaza")
        empleos = [empleo_publico(), empleo_privado()]
        empleos[0]["call"] = "   "
        escribir_entorno(carpeta, empleos, config_base)
        resultado = ejecutar(carpeta, "validate")
        verificar("código de salida", 1, resultado.returncode)
        verificar_cierto("explica que call no puede estar vacío", "call" in resultado.stderr)

        print("\n6. Sin pesos públicos: falla el sector público y validate sigue funcionando")
        escribir_entorno(carpeta, [empleo_publico(), empleo_privado()], config_base)
        config_sin_publicos = dict(config_base)
        config_sin_publicos.pop("public_sector_priority_weights", None)
        (carpeta / "config.json").write_text(
            json.dumps(config_sin_publicos, ensure_ascii=False, indent=2), encoding="utf-8"
        )
        resultado = ejecutar(carpeta, "validate")
        verificar("validate sigue aceptando la configuración", 0, resultado.returncode)
        resultado = ejecutar(carpeta, "rank", "--sector", "publico")
        verificar("el ordenamiento público falla", 1, resultado.returncode)
        verificar_cierto("el mensaje nombra la clave que falta",
                         "public_sector_priority_weights" in resultado.stderr)

        print("\n7. Un sector inexistente se rechaza")
        resultado = ejecutar(carpeta, "rank", "--sector", "mixto")
        verificar("código de salida", 2, resultado.returncode)
        verificar_cierto("lista los sectores válidos", "publico" in resultado.stderr)

    print()
    if fallos:
        print(f"{fallos} de {total} comprobaciones fallaron.")
        return 1
    print(f"{total} comprobaciones correctas.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
