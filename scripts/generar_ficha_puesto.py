#!/usr/bin/env python3
"""scripts/generar_ficha_puesto.py
Genera una ficha conceptual rápida («chuleta de llamada») para una postulación
usando únicamente OpenCode Go (`opencode-go/deepseek-v4.1-flash`).

Lee un JSON por stdin: {"empresa": ..., "puesto": ..., "notas": ..., "url_oferta": ...}
Emite un JSON por stdout: {"ok": true, "resumen_rol": ..., "conceptos_clave": ..., "que_hacer": ..., "preguntas_clave": ...}
"""

import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
from pathlib import Path

MODELO_OPENCODE = "opencode-go/deepseek-v4.1-flash"

INSTRUCCIONES = """Eres un preparador práctico de entrevistas laborales en Perú.
Te pasan los datos de una postulación (empresa, puesto, notas). Debes crear una CHULETA DE LLAMADA concisa para que el postulante pueda leerla en 15 segundos si le suena el teléfono de un reclutador y no quedar perdido.

Reglas estrictas:
- Español de Perú, directo, práctico, sin clichés ni frases motivacionales.
- Si el puesto pertenece a un rubro con terminología propia (por ejemplo cobranzas: preventiva, temprana, tardía, castigada, promesa de pago, contactabilidad, recupero; o back office, análisis de datos, desarrollo, TI, logística, etc.), explica esos conceptos concretos de forma clara y breve.
- No inventes datos internos de la empresa que no estén en el aviso.
- Devuelve ÚNICAMENTE un objeto JSON válido (sin markdown ni texto fuera del JSON) con exactamente estas 4 claves de texto plano:
  1. "resumen_rol": 2 a 3 líneas claras de qué hace realmente este puesto.
  2. "conceptos_clave": 5 a 8 viñetas (usando "- ") con los conceptos, tipos, procesos, herramientas o KPIs clave del puesto/rubro.
  3. "que_hacer": 4 a 6 viñetas (usando "- ") con lo que se hace en el día a día y buenas prácticas que esperan escuchar.
  4. "preguntas_clave": 3 a 4 viñetas (usando "- ") con preguntas típicas de llamada filtro para este puesto y una pista corta de cómo responder.

Datos de la postulación:
"""


def extraer_texto_opencode(salida: str) -> str:
    partes = []
    vio_json = False
    for linea in (salida or "").splitlines():
        linea = linea.strip()
        if not linea:
            continue
        try:
            evento = json.loads(linea)
        except json.JSONDecodeError:
            continue
        vio_json = True
        if evento.get("type") == "text":
            texto = (evento.get("part") or {}).get("text")
            if isinstance(texto, str) and texto:
                partes.append(texto)
    if partes:
        return "".join(partes).strip()
    return "" if vio_json else (salida or "").strip()


def parsear_json_modelo(texto: str) -> dict:
    limpio = texto.strip()
    bloque = re.search(r"```(?:json)?\s*(\{.*?\})\s*```", limpio, re.DOTALL)
    if bloque:
        limpio = bloque.group(1)
    else:
        inicio = limpio.find("{")
        fin = limpio.rfind("}")
        if inicio != -1 and fin > inicio:
            limpio = limpio[inicio : fin + 1]
    datos = json.loads(limpio)
    if not isinstance(datos, dict):
        raise ValueError("La respuesta del modelo no es un objeto JSON.")
    return {
        "resumen_rol": str(datos.get("resumen_rol") or "").strip(),
        "conceptos_clave": str(datos.get("conceptos_clave") or "").strip(),
        "que_hacer": str(datos.get("que_hacer") or "").strip(),
        "preguntas_clave": str(datos.get("preguntas_clave") or "").strip(),
    }


def main() -> int:
    try:
        bruto = sys.stdin.read()
        entrada = json.loads(bruto) if bruto.strip() else {}
        puesto = str(entrada.get("puesto") or "").strip()
        empresa = str(entrada.get("empresa") or "").strip()
        if not puesto:
            raise ValueError("Falta el puesto para generar la ficha.")

        ejecutable = shutil.which("opencode")
        if not ejecutable:
            candidato = Path.home() / ".local" / "bin" / "opencode"
            if candidato.is_file() and os.access(candidato, os.X_OK):
                ejecutable = str(candidato)
        if not ejecutable:
            raise RuntimeError("No se encontró el ejecutable de OpenCode.")

        payload = {
            "empresa": empresa,
            "puesto": puesto,
            "notas": str(entrada.get("notas") or "").strip(),
            "url_oferta": str(entrada.get("url_oferta") or "").strip(),
        }
        prompt = INSTRUCCIONES + json.dumps(payload, ensure_ascii=False, indent=2)

        with tempfile.TemporaryDirectory(prefix="ficha-puesto-") as directorio:
            proceso = subprocess.run(
                [ejecutable, "run", "-m", MODELO_OPENCODE, "--archived", "--format", "json"],
                input=prompt,
                cwd=directorio,
                capture_output=True,
                text=True,
                timeout=120,
            )
            if proceso.returncode != 0:
                raise RuntimeError("OpenCode Go no pudo completar la generación.")
            texto = extraer_texto_opencode(proceso.stdout)

        if not texto:
            raise RuntimeError("OpenCode Go devolvió una respuesta vacía.")

        ficha = parsear_json_modelo(texto)
        ficha["ok"] = True
        ficha["modelo"] = MODELO_OPENCODE
        print(json.dumps(ficha, ensure_ascii=False))
        return 0
    except Exception as exc:
        print(json.dumps({"ok": False, "error": str(exc)}, ensure_ascii=False))
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
