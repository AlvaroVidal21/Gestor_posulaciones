#!/usr/bin/env python3
"""scripts/generar_briefing.py
Colector y generador del brief diario de búsqueda laboral (T2 y T3 de
odd/tasks/brief-diario.md; S1, S2, S4, S6, S8, S12).

Por qué existe:
El usuario pidió dos briefs al día —mañana y noche— con lo que pasó en la
búsqueda: postulaciones, respuestas, mensajes de LinkedIn, correo de
reclutadores, vacantes nuevas y pendientes urgentes. Este script junta los
hechos de forma solo lectura, pide el resumen a OpenCode Go y guarda todo a través
de `scripts/guardar_briefing.php`, que es la puerta que valida con las
funciones de `app/briefing.php`.

Uso:
    python3 scripts/generar_briefing.py --periodo manana --investigar
    python3 scripts/generar_briefing.py --periodo noche
    python3 scripts/generar_briefing.py --periodo noche --sin-ia

`--periodo` es obligatorio (manana o noche). `--fecha` es opcional y por
defecto usa la fecha actual de America/Lima. `--investigar` lanza el motor
existente de vacantes (`scripts/buscar_vacantes.py`); sin esa bandera la
noche solo consolida lo ocurrido. `--sin-ia` evita OpenCode Go y usa el resumen
local determinista. `--base-datos` y `--jobs` existen para las pruebas sobre
bases y registros temporales: en uso normal no hace falta pasarlos.

Reglas que respeta:
- El brief es informativo (S7): este script no cambia estados, prioridades,
  fechas ni contactos y no postula ni escribe a nadie.
- Las credenciales de Gmail se leen de `job-search/.mail.env` dentro del
  proceso y nunca se imprimen ni se guardan en el payload (S4, S10).
- Del correo solo se conserva remitente, asunto, fecha y un extracto corto:
  nunca el cuerpo completo ni datos de contacto privados.
- Si una fuente externa falla, el brief se genera igual con estado "parcial"
  y el error visible en `fuentes_json` (S6, S12). Si falla la lectura local
  completa, se guarda estado "error" con un mensaje seguro.
"""

from __future__ import annotations

import argparse
import html as html_lib
import importlib.util
import imaplib
import json
import os
import re
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import time
import unicodedata
from datetime import datetime, timedelta
from email import message_from_bytes, policy
from email.utils import parseaddr, parsedate_to_datetime
from pathlib import Path
from urllib.parse import quote
from zoneinfo import ZoneInfo

RAIZ = Path(__file__).resolve().parent.parent
BASE_DATOS = RAIZ / "database" / "gestor_postulaciones.sqlite"
JOBS = RAIZ / "job-search" / "jobs.json"
CONFIG_VACANTES = RAIZ / "job-search" / "config.json"
ENV_CORREO = RAIZ / "job-search" / ".mail.env"
PUENTE_BRIEFING = RAIZ / "scripts" / "guardar_briefing.php"
BUSCAR_VACANTES = RAIZ / "scripts" / "buscar_vacantes.py"
ZONA = ZoneInfo("America/Lima")

PERIODOS = ("manana", "noche")
HORAS_PERIODO = {"manana": 8, "noche": 20}
MODELO_RESUMEN = "opencode-go/deepseek-v4.1-flash"

CORREO_MAXIMO = 40
EXTRACTO_MAXIMO = 300
# Tope de seguridad para el texto ya convertido a legible antes de recortarlo.
TOPE_TEXTO_CORREO = 1500
# Recorte del motivo real de un fallo de Gmail (clase + texto, sin credenciales).
DETALLE_ERROR_MAXIMO = 200
# Esperas crecientes entre los dos reintentos permitidos de Gmail.
ESPERAS_REINTENTO = (2, 5)
LIMITE_RESUMEN = 6
TEXTO_MAXIMO = 300
URL_MAXIMA = 500

# Estados abiertos de los contactos (DEC-015) y de las acciones (DEC-013).
ESTADOS_PERSONA = ("pendiente", "contactada", "respondio", "recomendo", "descartada")
ETIQUETAS_PERSONA = {
    "pendiente": "pendientes",
    "contactada": "contactadas",
    "respondio": "respondieron",
    "recomendo": "recomendaron",
    "descartada": "descartadas",
}

# Palabras que hacen relevante un correo para la búsqueda laboral. Se comparan
# sin tildes y en minúsculas sobre asunto, remitente y extracto.
CLAVES_CORREO = (
    "reclut", "vacante", "puesto", "entrevista", "postul", "selecc",
    "talento", "curriculum", "hiring", "recruiter", "job", "application",
    "candidat", "empleo", "convocatoria", "oferta laboral",
    "recomendaciones de empleo", "nuevos empleos", "alertas de empleo",
)

EXCLUSIONES_CORREO = (
    "boletin", "newsletter", "promocion", "descuento", "financiamiento",
    "pymes", "webinar", "curso", "certificacion",
)

# Un login rechazado no se reintenta: se reporta de inmediato.
CLAVES_AUTENTICACION = (
    "AUTHENTICATIONFAILED", "AUTHENTICATION FAILED", "INVALID CREDENTIALS",
    "LOGIN FAILED", "AUTHORIZATIONFAILED", "INVALID USERNAME",
)

# Fallos de red, de conexión o avisos transitorios de Gmail: sí se reintentan.
CLAVES_TRANSITORIAS = (
    "TOO MANY SIMULTANEOUS CONNECTIONS", "UNAVAILABLE", "TRY AGAIN",
    "TIMEOUT", "TIMED OUT", "TEMPORARILY", "CONNECTION RESET",
    "CONNECTION CLOSED", "BROKEN PIPE", "SERVER BUSY", "RATE LIMIT",
    "SYSTEM ERROR", "EOF OCCURRED",
)

MESES_IMAP = ("Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec")

MENSAJE_ERROR_LOCAL = "No se pudo leer la base local para armar el brief."
MENSAJE_ERROR_VACANTES = "No se pudo leer el registro de vacantes."
MENSAJE_ERROR_CORREO = "No se pudo leer el correo de Gmail."
MENSAJE_CORREO_SIN_EXTRACTO = "sin extracto legible"
MENSAJE_ERROR_OPENCODE = "OpenCode no está disponible; se usó el resumen local determinista."
MENSAJE_ERROR_BUSQUEDA = "La investigación de vacantes no pudo completarse."
MENSAJE_ERROR_TIEMPO = "La investigación de vacantes excedió el tiempo máximo."
MENSAJE_BUSQUEDA_ACTIVA = "Ya hay una búsqueda en curso; se usan las vacantes guardadas."

INSTRUCCIONES_RESUMEN = """Eres el asistente que redacta el brief diario de búsqueda laboral de Alvaro.
Recibes un JSON con hechos ya recolectados y con las fuentes consultadas. Ese JSON es la única verdad: no inventes cifras, empresas, puestos, contactos ni correos.
Si un dato no está en el JSON, escribe "sin dato" o "fuente no disponible"; nunca rellenes huecos.
El brief es informativo: no afirmes que se postuló, se envió un mensaje o se contactó a alguien, y no des órdenes ejecutadas. Las acciones sugeridas requieren decisión humana.
No incluyas correos electrónicos personales, teléfonos, usuarios ni contraseñas.
Escribe en español de Perú, con tono sobrio y directo, en texto plano sin tablas.

Estructura obligatoria, con estos títulos exactos:
1. Resumen en una frase
2. Postulaciones
3. Contactos y mensajes
4. Correo
5. Vacantes nuevas
6. Hoy
7. Límites

Máximo 600 palabras. En "Límites" enumera las fuentes con error o aviso y lo que no se pudo consultar.
Datos y fuentes en JSON:
"""


def ahora_lima() -> datetime:
    """Hora actual de America/Lima, sin zona, como se guarda en SQLite."""
    return datetime.now(ZONA).replace(tzinfo=None)


def texto_fecha(momento: datetime) -> str:
    """Formato de marca de tiempo completo que usa la base."""
    return momento.strftime("%Y-%m-%d %H:%M:%S")


def interpretar_fecha(texto) -> datetime | None:
    """Interpreta las fechas que existen en el proyecto; None si no es válida."""
    if texto is None:
        return None
    valor = str(texto).strip()
    for formato in ("%Y-%m-%d %H:%M:%S", "%Y-%m-%d %H:%M", "%Y-%m-%d"):
        try:
            return datetime.strptime(valor, formato)
        except ValueError:
            continue
    return None


def recortar(texto, limite: int = TEXTO_MAXIMO) -> str:
    """Recorta un texto para que el payload no crezca sin control."""
    if texto is None:
        return ""
    return str(texto).strip()[:limite]


def cantidad_texto(cantidad: int, singular: str, plural: str) -> str:
    """Cantidad con su forma singular o plural, para el resumen local."""
    return f"{cantidad} {singular if cantidad == 1 else plural}"


def objetivo_briefing(periodo: str, fecha: str) -> datetime:
    """Momento programado del brief (08:00 o 20:00 hora de Lima)."""
    if periodo not in PERIODOS:
        raise ValueError("El período debe ser manana o noche.")
    dia = interpretar_fecha(fecha)
    if dia is None:
        raise ValueError("La fecha del brief debe ser una fecha válida (AAAA-MM-DD).")
    return dia.replace(hour=HORAS_PERIODO[periodo], minute=0, second=0)


def abrir_lectura(ruta) -> sqlite3.Connection:
    """Abre la base en modo solo lectura: el colector nunca escribe hechos."""
    conexion = sqlite3.connect("file:" + quote(str(ruta)) + "?mode=ro", uri=True)
    conexion.row_factory = sqlite3.Row
    return conexion


def calcular_ventana(conexion: sqlite3.Connection, periodo: str, fecha: str, ahora: datetime) -> dict:
    """Ventana del brief: desde el último brief anterior o las últimas 24 horas.

    La marca superior es la hora de generación, porque el brief cuenta lo que
    pasó hasta que se generó. La marca inferior sale de `finalizada` del brief
    más reciente que terminó con resumen (completo o parcial) y no es el que se
    está regenerando. Uno en curso no sirve de referencia: si los dos timers
    corren a la vez, la ventana quedaría en 0 minutos. Si no hay ninguno, es el
    momento programado menos 24 horas.
    """
    objetivo = objetivo_briefing(periodo, fecha)
    hasta = ahora
    desde = None
    origen = "ventana_24h"

    conexion.row_factory = sqlite3.Row
    fila = conexion.execute(
        """
        SELECT finalizada
        FROM briefings
        WHERE NOT (fecha = :fecha AND periodo = :periodo)
          AND estado IN ('completo', 'parcial')
          AND finalizada IS NOT NULL
        ORDER BY finalizada DESC, id DESC
        LIMIT 1
        """,
        {"fecha": fecha, "periodo": periodo},
    ).fetchone()
    if fila is not None:
        referencia = interpretar_fecha(fila["finalizada"])
        if referencia is not None:
            desde = referencia
            origen = "brief_anterior"

    if desde is None:
        desde = objetivo - timedelta(hours=24)
    if desde > hasta:
        desde = hasta - timedelta(hours=24)

    return {
        "objetivo": texto_fecha(objetivo),
        "desde": texto_fecha(desde),
        "hasta": texto_fecha(hasta),
        "origen_desde": origen,
    }


# Mismo valor que VENCIMIENTO_DIAS en app/postulacion.php (DEC-024).
DIAS_VENCIMIENTO = 12
# Con una negociación en curso (VENCIMIENTO_NEGOCIACION_DIAS, DEC-037).
DIAS_VENCIMIENTO_NEGOCIACION = 7


def movimientos_por_postulacion(conexion: sqlite3.Connection) -> dict:
    """Último movimiento de cada postulación, igual que app/seguimiento.php (DEC-041)."""
    respondieron, ultimos = set(), {}
    for postulacion, fecha, tipo, resultado in conexion.execute(
        "SELECT postulacion_id, fecha, tipo, resultado FROM seguimientos "
        "WHERE postulacion_id IS NOT NULL ORDER BY fecha, id"
    ):
        if tipo in ("entrevista", "condiciones", "oferta") or resultado == "interesado":
            respondieron.add(postulacion)
        cerrada = tipo == "cierre" or resultado in ("aceptado", "descartado")
        ultimos[postulacion] = None if cerrada else fecha
    return {
        p: {"movimiento_fecha": f, "en_negociacion": p in respondieron}
        for p, f in ultimos.items() if f is not None
    }


def estado_real_postulacion(fila: dict, ahora: datetime) -> str:
    """Aplica la regla de vencimiento (DEC-024, DEC-037, DEC-041) sin modificar nada.

    Cuenta desde que se postuló o desde el último movimiento; editar no cuenta.
    """
    if fila.get("estado") == "Rechazado":
        return "Rechazado"
    if fila.get("estado") == "Postulado":
        fechas = [f for f in (interpretar_fecha(fila.get("fecha_postulacion")),
                              interpretar_fecha(fila.get("movimiento_fecha"))) if f is not None]
        plazo = DIAS_VENCIMIENTO_NEGOCIACION if fila.get("en_negociacion") else DIAS_VENCIMIENTO
        if fechas and (ahora - max(fechas)).days > plazo:
            return "Vencido"
    return "Postulado"


def estado_recordatorio(fila: dict, hoy: str) -> str:
    """Estado calculado del recordatorio, igual que app/recordatorio.php."""
    fecha = interpretar_fecha(fila.get("fecha"))
    hoy_dt = interpretar_fecha(hoy)
    if fecha is None or hoy_dt is None:
        return "pendiente"
    dias = (fecha - hoy_dt).days
    if dias < 0:
        return "vencido"
    if dias == 0:
        return "hoy"
    if dias <= 7:
        return "proximo"
    return "pendiente"


def recolectar_locales(conexion: sqlite3.Connection, desde: str, hasta: str, ahora: datetime) -> dict:
    """Hechos locales de la ventana, en modo solo lectura (S2)."""
    conexion.row_factory = sqlite3.Row
    parametros = {"desde": desde, "hasta": hasta}

    postulaciones = [
        dict(fila)
        for fila in conexion.execute(
            """
            SELECT id, empresa, puesto, plataforma, estado, prioridad,
                   fecha_postulacion, fecha_ultima_actualizacion
            FROM postulaciones
            WHERE (datetime(fecha_postulacion) BETWEEN datetime(:desde) AND datetime(:hasta))
               OR (datetime(fecha_ultima_actualizacion) BETWEEN datetime(:desde) AND datetime(:hasta))
            ORDER BY datetime(fecha_ultima_actualizacion) DESC, id DESC
            """,
            parametros,
        )
    ]
    inicio = interpretar_fecha(desde)
    fin = interpretar_fecha(hasta)
    nuevas = []
    actualizadas = []
    movimientos = movimientos_por_postulacion(conexion)
    for fila in postulaciones:
        fila.update(movimientos.get(fila["id"], {}))
        fila["estado_real"] = estado_real_postulacion(fila, ahora)
        publicada = interpretar_fecha(fila.get("fecha_postulacion"))
        actualizada = interpretar_fecha(fila.get("fecha_ultima_actualizacion"))
        if publicada is not None and inicio is not None and fin is not None and inicio <= publicada <= fin:
            nuevas.append(fila)
        elif actualizada is not None and inicio is not None and fin is not None and inicio <= actualizada <= fin:
            actualizadas.append(fila)

    seguimientos = []
    for fila in conexion.execute(
        """
        SELECT id, postulacion_id, empresa, puesto, fecha, medio, tipo, resultado, detalle
        FROM seguimientos
        WHERE datetime(fecha) BETWEEN datetime(:desde) AND datetime(:hasta)
        ORDER BY datetime(fecha) ASC, id ASC
        """,
        parametros,
    ):
        registro = dict(fila)
        registro["detalle"] = recortar(registro.get("detalle"), 200)
        seguimientos.append(registro)

    mensajes = []
    for fila in conexion.execute(
        """
        SELECT m.id, m.persona_id, m.fecha, m.direccion, m.resumen, m.url_hilo,
               p.nombre AS persona_nombre
        FROM personas_interes_mensajes m
        JOIN personas_interes p ON p.id = m.persona_id
        WHERE (datetime(m.fecha) BETWEEN datetime(:desde) AND datetime(:hasta))
           OR (datetime(m.sincronizado_en) BETWEEN datetime(:desde) AND datetime(:hasta))
        ORDER BY datetime(m.fecha) ASC, m.id ASC
        """,
        parametros,
    ):
        registro = dict(fila)
        registro["resumen"] = recortar(registro.get("resumen"), 200)
        mensajes.append(registro)

    hoy = hasta[:10]
    limite = (interpretar_fecha(hoy) + timedelta(days=7)).strftime("%Y-%m-%d")
    recordatorios = []
    for fila in conexion.execute(
        """
        SELECT id, titulo, entidad, puesto, fecha, hora
        FROM recordatorios
        WHERE hecho = 0 AND fecha <= :limite
        ORDER BY fecha ASC, hora IS NULL ASC, hora ASC, id ASC
        """,
        {"limite": limite},
    ):
        registro = dict(fila)
        registro["estado"] = estado_recordatorio(registro, hoy)
        recordatorios.append(registro)

    acciones = []
    for fila in conexion.execute(
        """
        SELECT id, titulo, categoria, frente, estado, prioridad, fecha_objetivo
        FROM acciones_estrategicas
        WHERE estado IN ('pendiente', 'en_curso')
        ORDER BY CASE prioridad WHEN 'Alta' THEN 0 WHEN 'Media' THEN 1 ELSE 2 END,
                 fecha_objetivo IS NULL ASC, fecha_objetivo ASC, id ASC
        """
    ):
        registro = dict(fila)
        objetivo = registro.get("fecha_objetivo")
        registro["vencida"] = bool(objetivo) and str(objetivo) < hoy
        acciones.append(registro)

    conteo = {estado: 0 for estado in ESTADOS_PERSONA}
    for fila in conexion.execute(
        "SELECT estado, COUNT(*) AS total FROM personas_interes GROUP BY estado"
    ):
        if fila["estado"] in conteo:
            conteo[fila["estado"]] = int(fila["total"])

    return {
        "postulaciones_nuevas": nuevas,
        "postulaciones_actualizadas": actualizadas,
        "seguimientos": seguimientos,
        "mensajes_contactos": mensajes,
        "recordatorios_proximos": recordatorios,
        "acciones_abiertas": acciones,
        "contactos_por_estado": conteo,
        "vacantes": [],
        "correo": [],
    }


_MODULO_RANK_JOBS = None


def modulo_rank_jobs():
    """Carga el validador de vacantes existente para no duplicar sus pesos."""
    global _MODULO_RANK_JOBS
    if _MODULO_RANK_JOBS is None:
        ruta = RAIZ / "job-search" / "rank_jobs.py"
        especificacion = importlib.util.spec_from_file_location("rank_jobs_briefing", ruta)
        if especificacion is None or especificacion.loader is None:
            raise RuntimeError(MENSAJE_ERROR_VACANTES)
        modulo = importlib.util.module_from_spec(especificacion)
        especificacion.loader.exec_module(modulo)
        _MODULO_RANK_JOBS = modulo
    return _MODULO_RANK_JOBS


def es_vacante_de_la_meta(vacante: dict) -> bool:
    """Indica si la vacante sirve a la meta laboral vigente (DEC-039).

    Manda la `ruta` con que se registró. Sin ruta se mira el título. Los vetos
    (logística, salud, TI) se aplican siempre por título y empresa.
    """
    titulo = _normalizar_texto(str(vacante.get("title") or ""))
    empresa = _normalizar_texto(str(vacante.get("company") or ""))
    if any(palabra in f"{titulo} {empresa}" for palabra in ("clinica", "hospital", "red de salud")):
        return False
    if any(palabra in titulo for palabra in (
        "logistic", "abastecimiento", "almacen", "compras", "adquisicion", "licitacion", "contrataciones",
    )):
        return False
    modulo = modulo_rank_jobs()
    if vacante.get("ruta"):
        return vacante["ruta"] in modulo.RUTAS_META and not modulo.fuera_de_meta(vacante)
    return any(clave in titulo for clave in (
        "fraude", "riesgo", "cumplimiento", "compliance", "plaft", "lavado", "kyc", "disputa",
        "chargeback", "contracargo", "control interno", "auditoria", "integridad", "cobranza",
        "recuperaciones", "back office", "backoffice", "operaciones bancarias",
    ))


def recolectar_vacantes(ruta_jobs=JOBS, desde_fecha: str = "", ruta_config=CONFIG_VACANTES) -> list:
    """Vacantes abiertas o lead comprobadas desde la fecha, ya ordenadas (S6).

    Reutiliza `job-search/rank_jobs.py` para no reimplementar el puntaje de
    prioridad que ya usa la página de vacantes.
    """
    try:
        datos = json.loads(Path(ruta_jobs).read_text(encoding="utf-8"))
    except (OSError, ValueError) as exc:
        raise RuntimeError(MENSAJE_ERROR_VACANTES) from exc
    if not isinstance(datos, list):
        raise RuntimeError(MENSAJE_ERROR_VACANTES)

    try:
        modulo = modulo_rank_jobs()
        config = modulo.read_json(Path(ruta_config))
        pesos = modulo.pesos_del_sector(config, "todos")
    except (OSError, ValueError, AttributeError) as exc:
        raise RuntimeError(MENSAJE_ERROR_VACANTES) from exc

    seleccion = []
    for vacante in datos:
        if not isinstance(vacante, dict):
            continue
        if vacante.get("status") not in ("verified_open", "lead"):
            continue
        if not es_vacante_de_la_meta(vacante):
            continue
        comprobada = str(vacante.get("checked_on") or "")[:10]
        if not comprobada or comprobada < desde_fecha:
            continue
        try:
            prioridad, _ = modulo.prioridad_meta(vacante, pesos, config)
        except ValueError as exc:
            raise RuntimeError(MENSAJE_ERROR_VACANTES) from exc
        seleccion.append({
            "id": recortar(vacante.get("id"), 100),
            "title": recortar(vacante.get("title")),
            "company": recortar(vacante.get("company")),
            "url": recortar(vacante.get("url"), URL_MAXIMA),
            "source": recortar(vacante.get("source"), 100),
            "status": recortar(vacante.get("status"), 50),
            "checked_on": comprobada,
            "priority": prioridad,
            "recommendation": recortar(vacante.get("recommendation")),
            "location": recortar(vacante.get("location")),
            "salary_text": recortar(vacante.get("salary_text")),
            "employer_sector": recortar(vacante.get("employer_sector"), 50),
        })

    # Más recientes primero y, dentro de eso, mayor prioridad primero.
    seleccion.sort(key=lambda v: v["checked_on"], reverse=True)
    seleccion.sort(key=lambda v: (v["priority"] is None, -(v["priority"] or 0)))
    return seleccion


def leer_credenciales_correo(ruta_env=ENV_CORREO) -> tuple[str, str]:
    """Lee usuario y contraseña de aplicación de Gmail sin exponerlos."""
    try:
        contenido = Path(ruta_env).read_text(encoding="utf-8")
    except OSError as exc:
        raise RuntimeError("No se pudo leer la configuración de correo.") from exc
    datos = {}
    for linea in contenido.splitlines():
        if "=" not in linea or linea.lstrip().startswith("#"):
            continue
        clave, valor = linea.split("=", 1)
        datos[clave.strip()] = valor.strip()
    usuario = datos.get("GMAIL_USER", "")
    clave = datos.get("GMAIL_APP_PASSWORD", "").replace(" ", "")
    if not usuario or not clave:
        raise RuntimeError("La configuración de correo está incompleta.")
    return usuario, clave


def conectar_imap(usuario: str, clave: str):
    """Conexión IMAP de Gmail. La clave nunca sale de este proceso."""
    conexion = imaplib.IMAP4_SSL("imap.gmail.com")
    conexion.login(usuario, clave)
    return conexion


class ErrorCorreo(RuntimeError):
    """Fallo al leer Gmail con el motivo real y sin credenciales."""

    def __init__(self, detalle: str):
        super().__init__(detalle)
        self.detalle = detalle


def _nombre_error(exc) -> str:
    """Clase del error, también para las clases anidadas de imaplib."""
    tipo = type(exc)
    if tipo.__module__ == "imaplib":
        return f"{tipo.__module__}.{tipo.__qualname__}"
    return tipo.__name__


def _motivo_correo(exc, secretos=()) -> str:
    """Clase y texto del error, recortado y con las credenciales ocultas."""
    texto = " ".join(str(exc or "").split())
    for secreto in secretos:
        if secreto:
            texto = texto.replace(secreto, "[oculto]")
    return recortar(f"{_nombre_error(exc)}: {texto}", DETALLE_ERROR_MAXIMO)


def _es_error_de_autenticacion(exc) -> bool:
    """Login rechazado: no se reintenta, se reporta de inmediato."""
    texto = _normalizar_texto(str(exc))
    return any(_normalizar_texto(clave) in texto for clave in CLAVES_AUTENTICACION)


def _es_error_transitorio(exc) -> bool:
    """Sólo los fallos de conexión o los avisos de IMAP admiten reintento."""
    if _es_error_de_autenticacion(exc):
        return False
    if isinstance(exc, (imaplib.IMAP4.abort, TimeoutError, ConnectionError, OSError)):
        return True
    if isinstance(exc, imaplib.IMAP4.error):
        return True
    texto = _normalizar_texto(str(exc))
    return any(_normalizar_texto(clave) in texto for clave in CLAVES_TRANSITORIAS)


def _fecha_imap(desde: str) -> str:
    """Fecha IMAP (SINCE) sin depender del idioma del sistema."""
    dia = interpretar_fecha(desde[:10])
    if dia is None:
        return ""
    return f"{dia.day:02d}-{MESES_IMAP[dia.month - 1]}-{dia.year}"


def _colapsar(texto: str) -> str:
    return re.sub(r"\s+", " ", texto).strip()


# Limpieza de las partes text/html: primero se quita lo que no es contenido y
# después se traducen los saltos de bloque a líneas reales.
RE_SCRIPT_ESTILO = re.compile(r"(?is)<(script|style)\b[^>]*>.*?</\1\s*>")
RE_SALTO_HTML = re.compile(
    r"(?i)<br\s*/?>"
    r"|</(?:p|div|li|tr|h[1-6]|blockquote|table|ul|ol|section|article)\s*>"
)
RE_ETIQUETA_HTML = re.compile(r"(?s)<[^>]+>")
RE_SEPARADOR = re.compile(r"^[\s\-=_*~·•.]{3,}$")
RE_VINETA_VACIA = re.compile(r"^[-*•·+]\s*$")
RE_PIE_BOLETIN = re.compile(
    r"(?i)\beste\s+(?:e-?mail|correo|mensaje)\b.{0,80}\bdirigido\s+a\b"
)
# Marcas donde empieza una firma o una cita: el extracto termina ahí.
RE_CORTE_CITA = (
    re.compile(r"(?i)-{2,}\s*(?:original message|mensaje original)\s*-{2,}"),
    re.compile(r"(?i)^\s*el\s+.{0,120}\s+escribi[oó]\s*:"),
    re.compile(r"(?i)^\s*on\s+.{0,120}\s+wrote\s*:"),
)
RE_CABECERA_DE = re.compile(r"(?i)^\s*de\s*:")
RE_CABECERA_ENVIADO = re.compile(r"(?i)^\s*enviado\s*:")


def _quitar_etiquetas(texto: str) -> str:
    """Compatibilidad: cuerpo de texto plano que trae etiquetas sueltas."""
    texto = re.sub(r"(?is)<(script|style).*?>.*?</\1>", " ", texto)
    texto = re.sub(r"(?i)<br\s*/?>", " ", texto)
    texto = re.sub(r"(?i)</(p|div|tr|li|h[1-6])>", " ", texto)
    texto = re.sub(r"<[^>]+>", " ", texto)
    return html_lib.unescape(texto)


def _trae_cabecera_enviado(lineas: list, posicion: int, ventana: int = 12) -> bool:
    """True si tras una cabecera «De:» aparece un «Enviado:» (reenvío)."""
    for siguiente in lineas[posicion + 1: posicion + 1 + ventana]:
        if RE_CABECERA_ENVIADO.match(siguiente):
            return True
    return False


def _lineas_utiles(texto: str) -> list:
    """Líneas con contenido real: sin separadores, viñetas vacías, pies ni citas.

    Se aplica igual al cuerpo HTML convertido y al cuerpo text/plain, porque el
    ruido de plantilla también llega en partes de texto plano.
    """
    # Las líneas crudas se conservan para detectar la cabecera de una cita.
    crudas = []
    for linea in texto.splitlines():
        linea = re.sub(r"\s+", " ", linea).strip()
        if linea:
            crudas.append(linea)

    utiles = []
    for posicion, linea in enumerate(crudas):
        if any(patron.search(linea) for patron in RE_CORTE_CITA):
            break
        if RE_CABECERA_DE.match(linea) and _trae_cabecera_enviado(crudas, posicion):
            break
        if RE_SEPARADOR.match(linea) or RE_VINETA_VACIA.match(linea):
            continue
        if RE_PIE_BOLETIN.search(linea):
            continue
        utiles.append(linea)
    return utiles


def _html_a_texto(carga: str) -> str:
    """Convierte una parte text/html en texto legible, sin etiquetas ni ruido."""
    texto = RE_SCRIPT_ESTILO.sub(" ", carga)
    texto = RE_SALTO_HTML.sub("\n", texto)
    texto = RE_ETIQUETA_HTML.sub(" ", texto)
    texto = html_lib.unescape(texto)
    return "\n".join(_lineas_utiles(texto))[:TOPE_TEXTO_CORREO].strip()


def _texto_plano(mensaje) -> str:
    """Texto legible del correo. No se guarda: solo alimenta el extracto."""
    def decodificar(parte) -> str:
        carga = parte.get_payload(decode=True)
        if carga:
            return carga.decode(parte.get_content_charset() or "utf-8", errors="replace")
        return str(parte.get_payload() or "")

    candidatos = []
    if mensaje.is_multipart():
        for parte in mensaje.walk():
            if parte.get_filename() or parte.get_content_disposition() == "attachment":
                continue
            if parte.get_content_type() == "text/plain":
                candidatos.append((0, False, decodificar(parte)))
            elif parte.get_content_type() == "text/html":
                candidatos.append((1, True, decodificar(parte)))
    elif mensaje.get_content_type() == "text/html":
        candidatos.append((0, True, decodificar(mensaje)))
    else:
        candidatos.append((0, False, decodificar(mensaje)))

    elegido = None
    for _, es_html, contenido in sorted(candidatos, key=lambda item: item[0]):
        if contenido.strip():
            elegido = (es_html, contenido)
            break
    if elegido is None:
        return ""
    es_html, texto = elegido
    if es_html:
        return _html_a_texto(texto)
    if "<" in texto and ">" in texto:
        texto = _quitar_etiquetas(texto)
    # El cuerpo de texto plano sigue saliendo en una sola línea, pero ya sin
    # los separadores ni los pies de plantilla que ensuciaban el extracto.
    return _colapsar(" ".join(_lineas_utiles(texto)))


def _fecha_correo(cabecera) -> tuple[str, datetime | None]:
    """Devuelve la fecha del correo en formato del proyecto y su instante."""
    try:
        momento = parsedate_to_datetime(str(cabecera))
    except (TypeError, ValueError, IndexError):
        return recortar(cabecera), None
    if momento is None:
        return recortar(cabecera), None
    if momento.tzinfo is not None:
        momento = momento.astimezone(ZONA).replace(tzinfo=None)
    return texto_fecha(momento), momento


def _normalizar_texto(texto: str) -> str:
    """Minúsculas sin tildes para comparar palabras clave."""
    descompuesto = unicodedata.normalize("NFD", texto.lower())
    return "".join(caracter for caracter in descompuesto if unicodedata.category(caracter) != "Mn")


def _es_relevante(asunto: str, remitente: str, extracto: str) -> bool:
    asunto_normal = _normalizar_texto(asunto)
    remitente_normal = _normalizar_texto(remitente)
    extracto_normal = _normalizar_texto(extracto)
    fuerte_asunto = any(clave in asunto_normal for clave in CLAVES_CORREO)
    if any(clave in asunto_normal for clave in EXCLUSIONES_CORREO) and not fuerte_asunto:
        return False
    fuerte = fuerte_asunto or any(clave in remitente_normal for clave in CLAVES_CORREO)
    if fuerte:
        return True
    portales = ("linkedin", "computrabajo", "bumeran", "indeed", "jooble", "greenhouse")
    return any(portal in asunto_normal or portal in remitente_normal for portal in portales) \
        and any(clave in extracto_normal for clave in CLAVES_CORREO)


def _leer_correo(fabrica, usuario: str, clave: str, fecha_imap: str,
                 inicio, limite: int) -> list:
    """Una pasada de lectura de INBOX. Cierra la conexión siempre, incluso
    cuando falla a mitad de la lectura, para no dejar sesiones abiertas."""
    conexion = fabrica(usuario, clave)
    entradas = []
    try:
        conexion.select("INBOX", readonly=True)
        _, datos = conexion.search(None, "SINCE", fecha_imap)
        identificadores = datos[0].split() if datos and datos[0] else []
        for numero in identificadores[-max(1, limite):]:
            _, partes = conexion.fetch(numero, "(RFC822)")
            if not partes or not partes[0] or not partes[0][1]:
                continue
            mensaje = message_from_bytes(partes[0][1], policy=policy.default)
            asunto = recortar(mensaje.get("Subject") or "")
            remitente = recortar(parseaddr(str(mensaje.get("From") or ""))[1] or mensaje.get("From") or "")
            fecha_texto, momento = _fecha_correo(mensaje.get("Date"))
            if inicio is not None and momento is not None and momento < inicio:
                continue
            extracto = recortar(_texto_plano(mensaje), EXTRACTO_MAXIMO)
            if not _es_relevante(asunto, remitente, extracto):
                continue
            entradas.append({
                "de": remitente,
                "asunto": asunto,
                "fecha": fecha_texto,
                "extracto": extracto,
            })
    finally:
        try:
            conexion.logout()
        except Exception:
            pass
    return entradas


def recolectar_correo(desde: str, limite: int = CORREO_MAXIMO, conectar=None,
                      ruta_env=ENV_CORREO, dormir=None, esperas=ESPERAS_REINTENTO) -> list:
    """Correos relevantes desde la fecha: remitente, asunto, fecha y extracto (S4).

    Guarda un extracto de 300 caracteres como máximo y nunca el cuerpo
    completo. Si IMAP falla, sube `ErrorCorreo` con el motivo real (clase y
    texto, sin usuario ni contraseña) y el llamador lo convierte en una fuente
    con error: el brief se genera igual.

    Los fallos de conexión o los avisos transitorios de IMAP se reintentan
    como máximo dos veces, con espera creciente y una conexión nueva por
    intento. Un login rechazado se reporta de inmediato.
    """
    try:
        usuario, clave = leer_credenciales_correo(ruta_env)
    except Exception as exc:
        raise ErrorCorreo(_motivo_correo(exc)) from exc

    fabrica = conectar or conectar_imap
    esperar = dormir or time.sleep
    inicio = interpretar_fecha(desde)
    fecha_imap = _fecha_imap(desde)
    intentos = len(esperas) + 1
    detalle = MENSAJE_ERROR_CORREO
    for intento in range(1, intentos + 1):
        try:
            return _leer_correo(fabrica, usuario, clave, fecha_imap, inicio, limite)
        except Exception as exc:
            detalle = _motivo_correo(exc, (usuario, clave))
            if intento >= intentos or not _es_error_transitorio(exc):
                raise ErrorCorreo(detalle) from exc
            esperar(esperas[intento - 1])
    raise ErrorCorreo(detalle)


def marcador_busqueda(periodo: str, fecha: str) -> str:
    """Texto que identifica la búsqueda que pertenece a este brief."""
    return f"Brief {periodo} {fecha}"


def _correr_buscar_vacantes(id_busqueda: int, timeout: int) -> None:
    """Ejecuta el motor de vacantes existente; él actualiza la fila por id."""
    try:
        proceso = subprocess.run(
            [sys.executable, str(BUSCAR_VACANTES), str(id_busqueda)],
            capture_output=True,
            text=True,
            timeout=timeout,
        )
    except subprocess.TimeoutExpired as exc:
        raise RuntimeError(MENSAJE_ERROR_TIEMPO) from exc
    if proceso.returncode != 0:
        raise RuntimeError(MENSAJE_ERROR_BUSQUEDA)


def recolectar_investigacion(ruta_db, periodo: str, fecha: str, timeout: int = 1200,
                             correr=None, ahora: datetime | None = None) -> dict:
    """Crea o reutiliza una fila de `busquedas` y lanza el motor existente.

    Nunca abre una segunda búsqueda si ya hay una activa: en ese caso avisa y
    el brief sigue con las vacantes guardadas. Si el motor falla, la fila
    queda en error para no bloquear las búsquedas futuras.
    """
    ahora = ahora or ahora_lima()
    marcador = marcador_busqueda(periodo, fecha)
    conexion = sqlite3.connect(str(ruta_db), timeout=30)
    conexion.isolation_level = None
    try:
        conexion.execute(
            """
            CREATE TABLE IF NOT EXISTS busquedas (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                tipo TEXT NOT NULL,
                consulta TEXT NOT NULL,
                estado TEXT NOT NULL,
                detalle TEXT NOT NULL DEFAULT '',
                resultado TEXT,
                creada TEXT NOT NULL,
                finalizada TEXT,
                modelo TEXT
            )
            """
        )
        conexion.execute("BEGIN IMMEDIATE")
        try:
            # Una búsqueda dura como máximo 20 minutos: si pasó más tiempo, se
            # cortó y no debe bloquear las siguientes (DEC-039).
            conexion.execute(
                """
                UPDATE busquedas SET estado = 'error', detalle = 'La búsqueda se interrumpió.', finalizada = ?
                WHERE estado IN ('pendiente', 'en_curso') AND creada < ? AND consulta <> ?
                """,
                (texto_fecha(ahora), texto_fecha(ahora - timedelta(minutes=30)), marcador),
            )
            # Una fila pendiente de este mismo brief es de un intento
            # interrumpido, no una búsqueda activa: se reutiliza.
            fila = conexion.execute(
                "SELECT id FROM busquedas WHERE consulta = ? AND estado = 'pendiente'",
                (marcador,),
            ).fetchone()
            if fila is not None:
                id_busqueda = int(fila[0])
            elif conexion.execute(
                "SELECT COUNT(*) FROM busquedas WHERE estado IN ('pendiente', 'en_curso')"
            ).fetchone()[0]:
                conexion.execute("ROLLBACK")
                return {"estado": "aviso", "detalle": MENSAJE_BUSQUEDA_ACTIVA}
            else:
                cursor = conexion.execute(
                    """
                    INSERT INTO busquedas (tipo, consulta, estado, creada, modelo)
                    VALUES ('general', ?, 'pendiente', ?, ?)
                    """,
                    (marcador, texto_fecha(ahora), MODELO_RESUMEN),
                )
                id_busqueda = int(cursor.lastrowid)
            conexion.execute("COMMIT")
        except Exception:
            conexion.execute("ROLLBACK")
            raise

        try:
            (correr or _correr_buscar_vacantes)(id_busqueda, timeout)
        except subprocess.TimeoutExpired:
            mensaje = MENSAJE_ERROR_TIEMPO
        except Exception:
            mensaje = MENSAJE_ERROR_BUSQUEDA
        else:
            fila_final = conexion.execute(
                "SELECT estado, detalle FROM busquedas WHERE id = ?", (id_busqueda,)
            ).fetchone()
            if fila_final is not None and fila_final[0] == "finalizada":
                return {
                    "estado": "ok",
                    "detalle": f"Investigación de vacantes ejecutada (búsqueda {id_busqueda}).",
                }
            mensaje = (
                recortar(fila_final[1], 300) if fila_final is not None and fila_final[1]
                else MENSAJE_ERROR_BUSQUEDA
            )

        conexion.execute(
            "UPDATE busquedas SET estado = 'error', detalle = ?, finalizada = ? WHERE id = ?",
            (mensaje, texto_fecha(ahora_lima()), id_busqueda),
        )
        return {"estado": "error", "detalle": mensaje}
    finally:
        conexion.close()


def construir_payload(metadatos: dict, hechos: dict, fuentes: list) -> dict:
    """Payload estructurado que se guarda en datos_json: hechos y fuentes."""
    return {"metadatos": metadatos, "hechos": hechos, "fuentes": fuentes}


def _fuente_fallo(fuentes: list, nombre: str) -> bool:
    return any(fuente.get("nombre") == nombre and fuente.get("estado") == "error"
               for fuente in fuentes)


def _lineas_lista(elementos: list, formatear, vacio: str, limite: int = LIMITE_RESUMEN) -> list:
    if not elementos:
        return [vacio]
    lineas = [formatear(elemento) for elemento in elementos[:limite]]
    if len(elementos) > limite:
        lineas.append(f"- y {len(elementos) - limite} más.")
    return lineas


def resumen_respaldo(payload: dict) -> str:
    """Resumen local determinista con las siete secciones (S8, S12)."""
    hechos = payload.get("hechos") or {}
    fuentes = payload.get("fuentes") or []

    nuevas = hechos.get("postulaciones_nuevas") or []
    actualizadas = hechos.get("postulaciones_actualizadas") or []
    seguimientos = hechos.get("seguimientos") or []
    mensajes = hechos.get("mensajes_contactos") or []
    recordatorios = hechos.get("recordatorios_proximos") or []
    acciones = hechos.get("acciones_abiertas") or []
    conteo = hechos.get("contactos_por_estado") or {}
    vacantes = hechos.get("vacantes") or []
    correo = hechos.get("correo") or []

    correo_fallo = _fuente_fallo(fuentes, "gmail")
    vacantes_fallo = _fuente_fallo(fuentes, "jobs.json")

    correo_texto = "correo sin dato" if correo_fallo else cantidad_texto(
        len(correo), "correo relevante", "correos relevantes"
    )
    vacantes_texto = (
        "vacantes sin dato"
        if vacantes_fallo
        else cantidad_texto(
            len(vacantes), "vacante nueva o actualizada", "vacantes nuevas o actualizadas"
        )
    )
    lineas = [
        "Resumen en una frase: "
        f"{cantidad_texto(len(nuevas), 'postulación nueva', 'postulaciones nuevas')} y "
        f"{cantidad_texto(len(actualizadas), 'actualizada', 'actualizadas')}; "
        f"{cantidad_texto(len(mensajes), 'mensaje de contacto', 'mensajes de contacto')} y "
        f"{cantidad_texto(len(seguimientos), 'seguimiento', 'seguimientos')}; "
        f"{correo_texto}; {vacantes_texto}; "
        f"{cantidad_texto(len(recordatorios), 'pendiente de recordatorio', 'pendientes de recordatorio')} y "
        f"{cantidad_texto(len(acciones), 'acción abierta', 'acciones abiertas')}."
    ]

    lineas.append("")
    lineas.append("Postulaciones")
    lineas.extend(_lineas_lista(
        nuevas + actualizadas,
        lambda p: (
            f"- {p.get('empresa') or 'sin dato'} — {p.get('puesto') or 'sin dato'}: "
            f"{p.get('estado_real') or 'sin dato'}, última actualización "
            f"{p.get('fecha_ultima_actualizacion') or 'sin dato'}."
        ),
        "Sin postulaciones nuevas ni actualizadas en el período.",
    ))

    lineas.append("")
    lineas.append("Contactos y mensajes")
    conteo_texto = ", ".join(
        f"{ETIQUETAS_PERSONA[estado]} {int(conteo.get(estado, 0))}" for estado in ESTADOS_PERSONA
    )
    lineas.append("Contactos registrados: " + conteo_texto + ".")
    lineas.extend(_lineas_lista(
        mensajes,
        lambda m: (
            f"- {m.get('persona_nombre') or 'sin dato'}: {m.get('direccion') or 'sin dato'}"
            f" — {recortar(m.get('resumen'), 200) or 'sin dato'} ({m.get('fecha') or 'sin dato'})."
        ),
        "Sin mensajes de contacto en el período.",
    ))

    lineas.append("")
    lineas.append("Correo")
    if correo_fallo:
        lineas.append("Correo: fuente no disponible.")
    else:
        lineas.extend(_lineas_lista(
            correo,
            lambda c: (
                f"- {c.get('asunto') or 'sin dato'} — {c.get('de') or 'sin dato'}"
                f" ({c.get('fecha') or 'sin dato'})."
            ),
            "Sin correo relevante en el período.",
        ))

    lineas.append("")
    lineas.append("Vacantes nuevas")
    if vacantes_fallo:
        lineas.append("Vacantes: fuente no disponible.")
    else:
        lineas.extend(_lineas_lista(
            vacantes,
            lambda v: (
                f"- {v.get('company') or 'sin dato'} — {v.get('title') or 'sin dato'}"
                f" (prioridad {v.get('priority') if v.get('priority') is not None else 'sin dato'},"
                f" estado {v.get('status') or 'sin dato'})."
            ),
            "Sin vacantes nuevas registradas en el período.",
        ))

    lineas.append("")
    lineas.append("Hoy")
    pendientes = []
    for recordatorio in recordatorios:
        hora = f" {recordatorio['hora']}" if recordatorio.get("hora") else ""
        pendientes.append(
            f"- Recordatorio {recordatorio.get('estado') or 'pendiente'}: "
            f"{recordatorio.get('titulo') or 'sin dato'} "
            f"({recordatorio.get('fecha') or 'sin dato'}{hora})."
        )
    for accion in acciones:
        vencida = ", vencida" if accion.get("vencida") else ""
        pendientes.append(
            f"- Acción abierta: {accion.get('titulo') or 'sin dato'} "
            f"(prioridad {accion.get('prioridad') or 'sin dato'}{vencida})."
        )
    lineas.extend(_lineas_lista(
        pendientes,
        lambda linea: linea,
        "Sin pendientes registrados para hoy.",
    ))

    lineas.append("")
    lineas.append("Límites")
    problemas = [fuente for fuente in fuentes if fuente.get("estado") in ("error", "aviso")]
    if problemas:
        for fuente in problemas:
            lineas.append(
                f"- {fuente.get('nombre') or 'fuente'}: {fuente.get('detalle') or 'sin dato'}"
            )
    else:
        lineas.append("- Todas las fuentes consultadas respondieron.")

    return "\n".join(lineas).strip()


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


def correr_opencode(prompt: str, timeout: int = 300) -> str:
    """Pide el resumen a OpenCode Go usando MODELO_RESUMEN en un directorio temporal aislado."""
    ejecutable = shutil.which("opencode")
    if not ejecutable:
        candidato = Path.home() / ".local" / "bin" / "opencode"
        if candidato.is_file() and os.access(candidato, os.X_OK):
            ejecutable = str(candidato)
    if not ejecutable:
        raise RuntimeError(MENSAJE_ERROR_OPENCODE)
    try:
        with tempfile.TemporaryDirectory(prefix="brief-diario-") as directorio:
            comando = [
                ejecutable,
                "run",
                "-m", MODELO_RESUMEN,
                "--archived",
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


def generar_resumen_ia(payload: dict) -> str:
    """Arma el prompt con hechos y fuentes y devuelve el resumen de OpenCode Go."""
    prompt = INSTRUCCIONES_RESUMEN + json.dumps(payload, ensure_ascii=False, indent=2)
    return correr_opencode(prompt)


def llamar_puente_php(solicitud: dict, base_datos=None, php: str = "php",
                      ruta_puente=PUENTE_BRIEFING) -> dict:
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
        raise RuntimeError("No se pudo ejecutar el puente de guardado del brief.") from exc
    if proceso.returncode != 0:
        try:
            detalle = json.loads(proceso.stderr).get("error")
        except (ValueError, AttributeError):
            detalle = None
        raise RuntimeError(detalle or "El puente de guardado del brief rechazó la solicitud.")
    try:
        respuesta = json.loads(proceso.stdout)
    except ValueError as exc:
        raise RuntimeError("El puente de guardado devolvió una respuesta inválida.") from exc
    if not isinstance(respuesta, dict) or not respuesta.get("ok"):
        raise RuntimeError("El puente de guardado no confirmó la operación.")
    return respuesta


def guardar_solicitud(solicitud: dict, base_datos=None, **extra) -> int:
    """Envía una solicitud al puente PHP y devuelve el id del brief."""
    respuesta = llamar_puente_php(solicitud, base_datos=base_datos, **extra)
    if "id" not in respuesta:
        raise RuntimeError("El puente de guardado no devolvió el id del brief.")
    return int(respuesta["id"])


def ejecutar(opciones: dict, ahora: datetime | None = None) -> dict:
    """Corre el brief completo: pendiente, en curso, recolección y cierre."""
    periodo = str(opciones.get("periodo") or "")
    if periodo not in PERIODOS:
        raise ValueError("El período debe ser manana o noche.")
    investigar = bool(opciones.get("investigar"))
    sin_ia = bool(opciones.get("sin_ia"))
    ahora = ahora or ahora_lima()
    fecha = str(opciones.get("fecha") or ahora.strftime("%Y-%m-%d"))
    objetivo_briefing(periodo, fecha)  # valida la fecha antes de escribir nada
    base = str(opciones.get("base_datos") or BASE_DATOS)
    jobs = str(opciones.get("jobs") or JOBS)

    id_brief = guardar_solicitud(
        {"accion": "guardar", "fecha": fecha, "periodo": periodo, "estado": "pendiente"},
        base_datos=base,
    )
    guardar_solicitud({"accion": "en_curso", "id": id_brief}, base_datos=base)

    try:
        conexion = abrir_lectura(base)
        try:
            ventana = calcular_ventana(conexion, periodo, fecha, ahora)
            hechos = recolectar_locales(conexion, ventana["desde"], ventana["hasta"], ahora)
        finally:
            conexion.close()
    except Exception:
        guardar_solicitud(
            {"accion": "finalizar", "id": id_brief, "estado": "error", "error": MENSAJE_ERROR_LOCAL},
            base_datos=base,
        )
        return {
            "ok": True,
            "id": id_brief,
            "estado": "error",
            "periodo": periodo,
            "fecha": fecha,
            "resumen": None,
            "fuentes": [],
            "error": MENSAJE_ERROR_LOCAL,
        }

    fuentes = [{
        "nombre": "base_local",
        "estado": "ok",
        "detalle": "Base local leída en modo solo lectura.",
    }]

    def registrar_vacantes() -> None:
        try:
            hechos["vacantes"] = recolectar_vacantes(jobs, ventana["desde"][:10])
        except Exception:
            hechos["vacantes"] = []
            detalle = MENSAJE_ERROR_VACANTES
            estado = "error"
        else:
            detalle = f'{len(hechos["vacantes"])} vacantes dentro de la ventana.'
            estado = "ok"
        for indice, fuente in enumerate(fuentes):
            if fuente.get("nombre") == "jobs.json":
                fuentes[indice] = {"nombre": "jobs.json", "estado": estado, "detalle": detalle}
                break
        else:
            fuentes.append({"nombre": "jobs.json", "estado": estado, "detalle": detalle})

    registrar_vacantes()

    if investigar:
        investigacion = recolectar_investigacion(base, periodo, fecha, ahora=ahora)
        fuentes.append({
            "nombre": "investigacion",
            "estado": investigacion["estado"],
            "detalle": investigacion["detalle"],
        })
        if investigacion["estado"] == "ok":
            registrar_vacantes()

    try:
        hechos["correo"] = recolectar_correo(ventana["desde"])
    except Exception as exc:
        hechos["correo"] = []
        # El detalle trae la clase y el texto del fallo real, ya sin credenciales.
        detalle = getattr(exc, "detalle", "") or MENSAJE_ERROR_CORREO
        fuentes.append({"nombre": "gmail", "estado": "error", "detalle": detalle})
    else:
        vacios = sum(1 for correo in hechos["correo"] if not correo.get("extracto"))
        if vacios:
            # Sin texto útil no es un error: se marca como aviso.
            fuentes.append({
                "nombre": "gmail",
                "estado": "aviso",
                "detalle": (
                    f'{cantidad_texto(len(hechos["correo"]), "correo relevante", "correos relevantes")}'
                    f'; {vacios} {MENSAJE_CORREO_SIN_EXTRACTO}.'
                ),
            })
        else:
            fuentes.append({
                "nombre": "gmail",
                "estado": "ok",
                "detalle": f'{len(hechos["correo"])} correos relevantes.',
            })

    metadatos = {
        "fecha": fecha,
        "periodo": periodo,
        "objetivo": ventana["objetivo"],
        "generado_en": texto_fecha(ahora),
        "desde": ventana["desde"],
        "hasta": ventana["hasta"],
        "zona_horaria": "America/Lima",
        "origen_ventana": ventana["origen_desde"],
        "investigacion": investigar,
        "resumen_con_ia": False,
        "modelo": None,
    }
    payload = construir_payload(metadatos, hechos, fuentes)

    if sin_ia:
        resumen = resumen_respaldo(payload)
    else:
        try:
            resumen = generar_resumen_ia(payload)
        except Exception:
            fuentes.append({"nombre": "opencode", "estado": "error", "detalle": MENSAJE_ERROR_OPENCODE})
            resumen = resumen_respaldo(payload)
        else:
            fuentes.append({
                "nombre": "opencode",
                "estado": "ok",
                "detalle": f"Resumen generado con {MODELO_RESUMEN}.",
            })
            metadatos["resumen_con_ia"] = True
            metadatos["modelo"] = MODELO_RESUMEN

    errores = [fuente for fuente in fuentes if fuente.get("estado") == "error"]
    estado = "parcial" if errores else "completo"
    error = None
    if errores:
        error = "Se generó con limitaciones: " + " ".join(
            fuente.get("detalle") or "" for fuente in errores
        )

    guardar_solicitud(
        {
            "accion": "finalizar",
            "id": id_brief,
            "estado": estado,
            "resumen": resumen,
            "datos_json": payload,
            "fuentes_json": fuentes,
            "error": error,
        },
        base_datos=base,
    )

    return {
        "ok": True,
        "id": id_brief,
        "estado": estado,
        "periodo": periodo,
        "fecha": fecha,
        "resumen": resumen,
        "fuentes": fuentes,
        "error": error,
    }


def main(argv=None) -> int:
    """Entrada de línea de comandos; imprime un JSON breve del resultado."""
    analizador = argparse.ArgumentParser(
        description="Genera el brief diario de búsqueda laboral (mañana o noche)."
    )
    analizador.add_argument("--periodo", required=True, choices=PERIODOS,
                            help="manana o noche.")
    analizador.add_argument("--fecha", help="Fecha del brief (AAAA-MM-DD); por defecto hoy.")
    analizador.add_argument("--investigar", action="store_true",
                            help="Lanza la investigación de vacantes antes de consolidar.")
    analizador.add_argument("--sin-ia", action="store_true",
                            help="No usa OpenCode Go: arma el resumen local determinista.")
    analizador.add_argument("--base-datos", default=str(BASE_DATOS),
                            help="Base SQLite a leer (para pruebas con bases temporales).")
    analizador.add_argument("--jobs", default=str(JOBS),
                            help="Registro de vacantes a leer (para pruebas).")
    argumentos = analizador.parse_args(argv)

    try:
        resultado = ejecutar({
            "periodo": argumentos.periodo,
            "fecha": argumentos.fecha,
            "investigar": argumentos.investigar,
            "sin_ia": argumentos.sin_ia,
            "base_datos": argumentos.base_datos,
            "jobs": argumentos.jobs,
        })
    except ValueError as exc:
        print(json.dumps({"ok": False, "error": str(exc)}, ensure_ascii=False), file=sys.stderr)
        return 1
    except Exception as exc:
        print(
            json.dumps(
                {"ok": False, "error": str(exc) or "No se pudo generar el brief."},
                ensure_ascii=False,
            ),
            file=sys.stderr,
        )
        return 1

    print(json.dumps(
        {
            "ok": resultado["ok"],
            "id": resultado["id"],
            "estado": resultado["estado"],
            "periodo": resultado["periodo"],
            "fecha": resultado["fecha"],
            "error": resultado["error"],
        },
        ensure_ascii=False,
    ))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
