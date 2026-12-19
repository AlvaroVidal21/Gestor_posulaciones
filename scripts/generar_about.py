#!/usr/bin/env python3
"""scripts/generar_about.py
Generador del about de empresa con OpenCode Go (T3 de
odd/tasks/about-empresas.md; S2, S3, S5, S7).

Por qué existe:
El usuario pidió que la IA investigue la empresa de las postulaciones con
prioridad Alta e Ideal, con más profundidad en Ideal. Este script lee el about
y la postulación en modo sólo lectura, pide la investigación a OpenCode Go con
búsqueda web en vivo y guarda el resultado a través de
`scripts/guardar_about.php`, que es la puerta que valida con las funciones de
`app/empresa_about.php`.

Uso:
    python3 scripts/generar_about.py 12
    python3 scripts/generar_about.py 12 --sin-ia
    python3 scripts/generar_about.py 12 --base-datos /tmp/copia.sqlite

Recibe el id del about, que debe estar en estado `en_curso` y tener prioridad
Alta o Ideal. `--sin-ia` guarda el about local determinista sin llamar al
modelo (sirve para probar el camino de respaldo). `--base-datos` existe para
las pruebas sobre bases temporales: en uso normal no hace falta pasarlo.

Reglas que respeta:
- La IA investiga con fuentes públicas, indica URL y fecha, y no inventa: lo
  que no puede verificar queda como "no verificado" (S5).
- Alta pide un about breve; Ideal agrega situación financiera, propietarios,
  regulación, reputación, riesgos laborales, competencia, ángulos de
  entrevista y plan de seguimiento (S2, S3).
- Si la IA falla o devuelve algo inválido, se guarda un about `parcial` con lo
  que hay en la base local y la fuente `base_local`; si ni eso se puede
  guardar, se cierra en `error` (S7). La versión anterior nunca se borra.
- Este script sólo LEE la base: toda escritura pasa por el puente PHP.
- El about es informativo: no postula, no contacta y no cambia el estado, la
  prioridad ni las fechas de la postulación (S6).
"""

from __future__ import annotations

import argparse
import json
import os
import re
import shutil
import sqlite3
import subprocess
import sys
import tempfile
from datetime import date, datetime
from pathlib import Path
from urllib.parse import quote

RAIZ = Path(__file__).resolve().parent.parent
BASE_DATOS = RAIZ / "database" / "gestor_postulaciones.sqlite"
PUENTE_ABOUT = RAIZ / "scripts" / "guardar_about.php"

MODELO_ABOUT = "opencode-go/deepseek-v4.1-flash"
TIMEOUT_IA = 600

PRIORIDADES_ABOUT = ("Alta", "Ideal")
PROFUNDIDAD_POR_PRIORIDAD = {"Alta": "rapida", "Ideal": "profunda"}

# Secciones que el about debe cubrir según la profundidad (S2, S3).
SECCIONES_ALTA = (
    "qué hace la empresa",
    "tamaño y presencia",
    "cómo gana dinero",
    "cultura y forma de trabajo",
    "proceso de selección",
    "qué conviene saber para la entrevista",
)

SECCIONES_IDEAL = SECCIONES_ALTA + (
    "situación reciente",
    "preguntas para hacer en la entrevista",
)

MENSAJE_SIN_IA = "Se pidió generar el about sin IA."
MENSAJE_ERROR_IA = "La IA no devolvió un about utilizable."
MENSAJE_ERROR_OPENCODE = "OpenCode no está disponible."

TITULO_MAXIMO = 200
URL_MAXIMA = 500
NOTAS_MAXIMAS = 600
MOTIVO_MAXIMO = 800

INSTRUCCIONES_ABOUT = """Eres un analista que prepara a una persona para una ENTREVISTA DE TRABAJO en Perú.
El about debe servir para llegar a la entrevista sabiendo qué es la empresa y qué preguntar. No es un informe de investigación.

Reglas obligatorias:
- Extensión: entre 250 y 500 palabras en `contenido_md`. Si te pasás, recortá: se lee en 3 minutos.
- Viñetas cortas: máximo dos líneas cada una. Sin párrafos largos ni tablas.
- Investigá con búsqueda web en vivo y usá sólo fuentes públicas: sitio oficial, prensa, portales de empleo, registros públicos.
- No inventes: si no podés verificar algo, no lo pongas. No hace falta escribir "no verificado" en cada hueco.
- Máximo 6 fuentes: las que de verdad respaldan lo que afirmás.
- Cada fuente lleva título, URL (http o https), fecha de publicación (AAAA-MM-DD, vacía si no hay) y fecha de consulta.
- No incluyas datos personales, credenciales, correos ni teléfonos de terceros.
- No postules, no escribas a nadie y no contactes a la empresa.
- Español de Perú, tono sobrio y directo.

Devolvé SOLO un objeto JSON, sin texto antes ni después:
{"resumen":"...","contenido_md":"...","datos":{"negocio":"...","sector":"...","tamano":"...","sedes":["..."],"noticias":[{"titulo":"...","fecha":"AAAA-MM-DD","url":"https://..."}],"cultura":"...","seleccion":"...","encaje":"...","riesgos":["..."]},"fuentes":[{"titulo":"...","url":"https://...","fecha":"AAAA-MM-DD","consultada":"AAAA-MM-DD"}]}

`resumen` es una sola frase (máximo 220 caracteres). `contenido_md` va en Markdown con encabezados `##`, listas con guion y negritas; nada de HTML."""

INSTRUCCIONES_IDEAL = """Esta postulación es prioridad Ideal: el resumen puede llegar a 650 palabras y agregar dos secciones al final.
La sección "situación reciente": dos o tres viñetas sobre resultados, noticias o cambios de los últimos doce meses que expliquen el momento de la empresa.
La sección "preguntas para hacer en la entrevista": tres preguntas concretas que demuestren que investigaste y que te sirvan para decidir."""

def hoy() -> str:
    """Fecha de hoy en formato AAAA-MM-DD, como se guarda en la base."""
    return date.today().isoformat()


def recortar(valor, limite: int) -> str:
    """Convierte a texto recortado; None queda como cadena vacía."""
    if valor is None:
        return ""
    return str(valor).strip()[:limite]


def abrir_lectura(ruta) -> sqlite3.Connection:
    """Abre la base en modo sólo lectura: el generador nunca escribe hechos."""
    conexion = sqlite3.connect("file:" + quote(str(ruta)) + "?mode=ro", uri=True)
    conexion.row_factory = sqlite3.Row
    return conexion


def leer_about(conexion: sqlite3.Connection, id_about: int) -> dict | None:
    """Devuelve el about pedido, o None si no existe."""
    fila = conexion.execute(
        "SELECT * FROM empresas_about WHERE id = ?", (id_about,)
    ).fetchone()
    return dict(fila) if fila is not None else None


def leer_postulacion(conexion: sqlite3.Connection, postulacion_id) -> dict | None:
    """Devuelve la postulación asociada, o None si no hay o no existe."""
    if postulacion_id is None:
        return None
    fila = conexion.execute(
        "SELECT * FROM postulaciones WHERE id = ?", (postulacion_id,)
    ).fetchone()
    return dict(fila) if fila is not None else None


def extraer_texto_opencode(salida: str) -> str:
    """Extrae el texto del asistente desde los eventos NDJSON de `opencode run --format json`."""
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
    if vio_json:
        return ""
    return (salida or "").strip()


def primer_objeto_json(texto: str) -> str | None:
    """Devuelve el primer objeto JSON balanceado del texto, respetando cadenas."""
    inicio = texto.find("{")
    if inicio == -1:
        return None
    profundidad = 0
    en_texto = False
    escape = False
    for indice in range(inicio, len(texto)):
        caracter = texto[indice]
        if en_texto:
            if escape:
                escape = False
            elif caracter == "\\":
                escape = True
            elif caracter == '"':
                en_texto = False
            continue
        if caracter == '"':
            en_texto = True
        elif caracter == "{":
            profundidad += 1
        elif caracter == "}":
            profundidad -= 1
            if profundidad == 0:
                return texto[inicio:indice + 1]
    return None


def extraer_json(texto: str) -> dict:
    """Extrae el objeto JSON de la respuesta de la IA, venga o no en un fence."""
    limpio = (texto or "").strip()
    if not limpio:
        raise ValueError("La respuesta de la IA está vacía.")

    candidatos = [limpio]
    for bloque in re.findall(r"```(?:json)?\s*(.*?)```", limpio, re.DOTALL | re.IGNORECASE):
        candidatos.append(bloque.strip())
    bloque = primer_objeto_json(limpio)
    if bloque is not None:
        candidatos.append(bloque)

    for candidato in candidatos:
        if not candidato:
            continue
        try:
            datos = json.loads(candidato)
        except json.JSONDecodeError:
            continue
        if isinstance(datos, dict):
            return datos
    raise ValueError("La respuesta de la IA no contiene un objeto JSON válido.")


def fecha_valida(valor) -> str:
    """Devuelve la fecha AAAA-MM-DD si es real; cualquier otra cosa queda vacía."""
    texto = recortar(valor, 10)
    if not texto:
        return ""
    try:
        datetime.strptime(texto, "%Y-%m-%d")
    except ValueError:
        return ""
    return texto


def validar_fuente(fuente) -> dict:
    """Valida una fuente pública: título y URL http/https obligatorios."""
    if not isinstance(fuente, dict):
        raise ValueError("Cada fuente debe ser un objeto JSON.")

    titulo = recortar(fuente.get("titulo"), TITULO_MAXIMO)
    if not titulo:
        raise ValueError("Cada fuente necesita un título.")

    url = recortar(fuente.get("url"), URL_MAXIMA)
    if not re.match(r"^https?://\S+$", url, re.IGNORECASE):
        raise ValueError("Cada fuente necesita una URL http o https.")

    return {
        "titulo": titulo,
        "url": url,
        "fecha": fecha_valida(fuente.get("fecha")),
        "consultada": fecha_valida(fuente.get("consultada")),
    }


def validar_payload(payload) -> dict:
    """Valida la forma del about que devolvió la IA y lo devuelve normalizado."""
    if not isinstance(payload, dict):
        raise ValueError("La IA no devolvió un objeto JSON.")

    if not isinstance(payload.get("resumen"), str):
        raise ValueError("El about necesita un resumen.")
    resumen = recortar(payload.get("resumen"), 400)
    if not resumen:
        raise ValueError("El about necesita un resumen.")

    contenido = payload.get("contenido_md")
    if not isinstance(contenido, str) or not contenido.strip():
        raise ValueError("El about necesita contenido_md.")
    contenido = contenido.strip()

    datos = payload.get("datos")
    if not isinstance(datos, dict):
        raise ValueError("El campo datos del about debe ser un objeto JSON.")

    fuentes = payload.get("fuentes")
    if not isinstance(fuentes, list) or not fuentes:
        raise ValueError("El about necesita al menos una fuente con URL.")
    fuentes_validadas = [validar_fuente(fuente) for fuente in fuentes]

    return {
        "resumen": resumen,
        "contenido_md": contenido,
        "datos": datos,
        "fuentes": fuentes_validadas,
    }


def correr_opencode(prompt: str, timeout: int = TIMEOUT_IA) -> str:
    """Pide el about a OpenCode Go usando MODELO_ABOUT en un directorio temporal aislado."""
    ejecutable = shutil.which("opencode")
    if not ejecutable:
        candidato = Path.home() / ".local" / "bin" / "opencode"
        if candidato.is_file() and os.access(candidato, os.X_OK):
            ejecutable = str(candidato)
    if not ejecutable:
        raise RuntimeError(MENSAJE_ERROR_OPENCODE)

    try:
        with tempfile.TemporaryDirectory(prefix="about-empresa-") as directorio:
            comando = [
                ejecutable,
                "run",
                "-m", MODELO_ABOUT,
                "--archived",
                "--auto",
                "--format", "json",
            ]
            proceso = subprocess.run(
                comando,
                input=prompt,
                cwd=directorio,
                capture_output=True,
                text=True,
                timeout=timeout,
            )
            if proceso.returncode != 0:
                raise RuntimeError(MENSAJE_ERROR_OPENCODE)
            texto = extraer_texto_opencode(proceso.stdout)
    except subprocess.TimeoutExpired as exc:
        raise RuntimeError(MENSAJE_ERROR_OPENCODE) from exc

    if not texto:
        raise RuntimeError(MENSAJE_ERROR_OPENCODE)
    return texto


def armar_prompt(about: dict, postulacion: dict | None) -> str:
    """Arma el prompt con la empresa, el puesto y el contexto local verificado."""
    profundidad = about.get("profundidad")
    ideal = profundidad == "profunda"
    secciones = SECCIONES_IDEAL if ideal else SECCIONES_ALTA
    postulacion = postulacion or {}

    contexto = {
        "empresa": about.get("empresa_texto") or "",
        "puesto": about.get("puesto") or "",
        "prioridad": about.get("prioridad") or "",
        "profundidad": profundidad or "",
        "url_oferta": recortar(postulacion.get("url_oferta"), URL_MAXIMA),
        "notas_de_la_postulacion": recortar(postulacion.get("notas"), NOTAS_MAXIMAS),
        "fecha_de_consulta": hoy(),
    }

    bloques = [INSTRUCCIONES_ABOUT]
    if ideal:
        bloques.append(INSTRUCCIONES_IDEAL)
    bloques.append(
        "Secciones obligatorias de `contenido_md`, en este orden:\n- "
        + "\n- ".join(secciones)
    )
    bloques.append(
        "Contexto local ya verificado en la base del usuario (no es una fuente web):\n"
        + json.dumps(contexto, ensure_ascii=False, indent=2)
    )
    return "\n\n".join(bloques)


def about_local(about: dict, postulacion: dict | None, motivo: str) -> dict:
    """About determinista armado sólo con datos locales, para el fallback parcial."""
    empresa = recortar(about.get("empresa_texto"), TITULO_MAXIMO)
    puesto = recortar(about.get("puesto"), TITULO_MAXIMO)
    prioridad = recortar(about.get("prioridad"), 40)
    profundidad = about.get("profundidad")
    secciones = SECCIONES_IDEAL if profundidad == "profunda" else SECCIONES_ALTA

    postulacion = postulacion or {}
    url_oferta = recortar(postulacion.get("url_oferta"), URL_MAXIMA)
    notas = recortar(postulacion.get("notas"), NOTAS_MAXIMAS)

    lineas = [
        "## About de empresa (parcial)",
        "",
        f"No se pudo completar la investigación con IA: {motivo}",
        "",
        "### Datos locales",
        "",
        f"- **Empresa**: {empresa or 'sin dato'}",
        f"- **Puesto**: {puesto or 'about general de la empresa'}",
        f"- **Prioridad**: {prioridad or 'sin dato'}",
    ]
    if url_oferta:
        lineas.append(f"- **URL de la oferta**: {url_oferta}")
    lineas += [
        "",
        "### Notas de la postulación",
        "",
        notas or "Sin notas registradas.",
        "",
        "### Qué falta",
        "",
        "Todo lo demás queda como \"no verificado\" hasta poder investigarlo con fuentes públicas.",
    ]

    return {
        "resumen": f"About local de {empresa or 'la empresa'}: sin investigación web todavía.",
        "contenido_md": "\n".join(lineas),
        "datos": {
            "origen": "base_local",
            "empresa": empresa,
            "puesto": puesto,
            "prioridad": prioridad,
            "url_oferta": url_oferta,
            "notas": notas,
            "campos_pendientes": ["resumen", *secciones],
        },
        "fuentes": [
            {"titulo": "base_local", "url": "", "fecha": "", "consultada": hoy()}
        ],
    }


def llamar_puente_php(solicitud: dict, base_datos=None, php: str = "php",
                      ruta_puente=PUENTE_ABOUT) -> dict:
    """Habla con el puente PHP por stdin/stdout con JSON, sin credenciales."""
    entorno = os.environ.copy()
    if base_datos:
        entorno["GESTOR_DB"] = str(base_datos)
    try:
        proceso = subprocess.run(
            [php, str(ruta_puente)],
            input=json.dumps(solicitud, ensure_ascii=False),
            capture_output=True,
            text=True,
            env=entorno,
            timeout=120,
        )
    except (OSError, subprocess.TimeoutExpired) as exc:
        raise RuntimeError("No se pudo ejecutar el puente de guardado del about.") from exc
    if proceso.returncode != 0:
        try:
            detalle = json.loads(proceso.stderr).get("error")
        except (ValueError, AttributeError):
            detalle = None
        raise RuntimeError(detalle or "El puente de guardado del about rechazó la solicitud.")
    try:
        respuesta = json.loads(proceso.stdout)
    except ValueError as exc:
        raise RuntimeError("El puente de guardado devolvió una respuesta inválida.") from exc
    if not isinstance(respuesta, dict) or not respuesta.get("ok"):
        raise RuntimeError("El puente de guardado no confirmó la operación.")
    return respuesta


def cerrar_about(id_about: int, estado: str, payload: dict, base_datos,
                 modelo: str | None = None, error: str | None = None) -> None:
    """Cierra el about por el puente PHP con el payload ya armado."""
    solicitud = {
        "accion": "finalizar",
        "id": id_about,
        "estado": estado,
        "contenido_md": payload["contenido_md"],
        "datos_json": payload["datos"],
        "fuentes_json": payload["fuentes"],
    }
    if modelo:
        solicitud["modelo"] = modelo
    if error:
        solicitud["error"] = error
    llamar_puente_php(solicitud, base_datos=base_datos)


def ejecutar(opciones: dict, correr=None) -> dict:
    """Corre el about completo: validar, marcar en curso, investigar y cerrar."""
    try:
        id_about = int(opciones.get("id") or 0)
    except (TypeError, ValueError) as exc:
        raise ValueError("El id del about debe ser un entero positivo.") from exc
    if id_about <= 0:
        raise ValueError("El id del about debe ser un entero positivo.")

    base_datos = opciones.get("base_datos") or BASE_DATOS
    timeout = int(opciones.get("timeout") or TIMEOUT_IA)
    sin_ia = bool(opciones.get("sin_ia"))

    try:
        conexion = abrir_lectura(base_datos)
        try:
            about = leer_about(conexion, id_about)
            if about is None:
                raise ValueError(f"El about {id_about} no existe.")
            postulacion = leer_postulacion(conexion, about.get("postulacion_id"))
        finally:
            conexion.close()
    except (sqlite3.Error, OSError) as exc:
        raise ValueError(
            "No se pudo leer el about desde la base local; ¿aplicaste la migración de about?"
        ) from exc

    if about.get("prioridad") not in PRIORIDADES_ABOUT:
        raise ValueError("El about sólo se genera para prioridades Alta o Ideal.")
    if about.get("estado") != "en_curso":
        raise ValueError("El about debe estar en curso para generarse.")

    # Reabrir por el puente limpia finalizada y error de un intento anterior.
    llamar_puente_php({"accion": "en_curso", "id": id_about}, base_datos=base_datos)

    try:
        if sin_ia:
            raise ValueError(MENSAJE_SIN_IA)
        ejecutar_ia = correr or (lambda prompt: correr_opencode(prompt, timeout=timeout))
        payload = validar_payload(extraer_json(ejecutar_ia(armar_prompt(about, postulacion))))
        cerrar_about(id_about, "completo", payload, base_datos, modelo=MODELO_ABOUT)
        return {
            "id": id_about,
            "estado": "completo",
            "profundidad": about.get("profundidad"),
            "resumen": payload["resumen"],
        }
    except (RuntimeError, ValueError) as exc:
        motivo = (str(exc).strip() or MENSAJE_ERROR_IA)[:MOTIVO_MAXIMO]
        local = about_local(about, postulacion, motivo)
        try:
            cerrar_about(id_about, "parcial", local, base_datos, error=motivo)
        except RuntimeError as segundo:
            mensaje = f"{motivo} No se pudo guardar el about local: {segundo}"[:MOTIVO_MAXIMO]
            try:
                llamar_puente_php(
                    {"accion": "finalizar", "id": id_about, "estado": "error", "error": mensaje},
                    base_datos=base_datos,
                )
            except RuntimeError:
                raise ValueError(mensaje) from segundo
            return {"id": id_about, "estado": "error", "error": mensaje}
        return {
            "id": id_about,
            "estado": "parcial",
            "profundidad": about.get("profundidad"),
            "error": motivo,
        }


def main(argv=None) -> int:
    """Entrada de línea de comandos."""
    analizador = argparse.ArgumentParser(
        description="Genera el about de una empresa con OpenCode Go."
    )
    analizador.add_argument("id", type=int, help="Id del about en estado en_curso.")
    analizador.add_argument(
        "--base-datos",
        default=None,
        help="Base SQLite alternativa (sólo para pruebas o copias).",
    )
    analizador.add_argument(
        "--sin-ia",
        action="store_true",
        help="Guarda el about local determinista sin llamar al modelo.",
    )
    analizador.add_argument(
        "--timeout",
        type=int,
        default=TIMEOUT_IA,
        help=f"Segundos máximos para la investigación (por defecto {TIMEOUT_IA}).",
    )
    argumentos = analizador.parse_args(argv)

    try:
        resultado = ejecutar(
            {
                "id": argumentos.id,
                "base_datos": argumentos.base_datos,
                "sin_ia": argumentos.sin_ia,
                "timeout": argumentos.timeout,
            }
        )
    except (ValueError, RuntimeError) as exc:
        print(json.dumps({"ok": False, "error": str(exc)}, ensure_ascii=False))
        return 1

    print(json.dumps({"ok": True, **resultado}, ensure_ascii=False))
    return 0 if resultado.get("estado") in ("completo", "parcial") else 1


if __name__ == "__main__":
    sys.exit(main())
