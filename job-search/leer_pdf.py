#!/usr/bin/env python3
"""Lector de PDF para convocatorias del sector público.

Estrategia de lectura, en este orden por cada página:

1. Texto nativo con `pdftotext -layout`, que respeta el diseño de las tablas.
2. OCR con `tesseract` solo cuando la página no trae capa de texto útil.
3. Antes del OCR: quita la tinta de color (sellos), pasa a gris, corrige el
   contraste, endereza el escaneo midiendo su sesgo y binariza con Otsu.
4. Opcionalmente extrae campos verificables —cronograma, requisitos e
   identificación del proceso— y cada dato queda con su página y su cita
   textual de origen, para poder auditarlo contra el documento. En las bases
   reales el cronograma es una tabla cuya columna de fechas se parte en varias
   líneas y los requisitos son párrafos envolventes: las celdas y los párrafos
   se reconstruyen antes de leer fecha y etapa, para no devolver un dato por
   línea física.

Dependencias del sistema (no usa dependencias de Python salvo Pillow):
    poppler-utils  -> pdftotext, pdftoppm, pdfinfo
    tesseract      -> con los paquetes de idioma `spa` y `eng`
    Pillow         -> preprocesado de imágenes

Ejemplos:
    python3 job-search/leer_pdf.py bases.pdf
    python3 job-search/leer_pdf.py bases.pdf --estructura --json
    python3 job-search/leer_pdf.py bases.pdf --paginas 1-3,7 --estructura
    python3 job-search/leer_pdf.py bases.pdf --ocr nunca --json
"""

from __future__ import annotations

import argparse
import json
import re
import shutil
import subprocess
import sys
import tempfile
import unicodedata
from dataclasses import dataclass, field
from datetime import date
from pathlib import Path
from typing import Any

try:
    from PIL import Image, ImageChops, ImageFilter, ImageOps
except ImportError:  # pragma: no cover - depende del entorno
    Image = None
    ImageChops = None
    ImageFilter = None
    ImageOps = None


CODIGO_OK = 0
CODIGO_ERROR_USO = 1
CODIGO_NO_ES_PDF = 2
CODIGO_SIN_DEPENDENCIA = 3

LETRAS_MINIMAS = 40
PROPORCION_UTIL_MINIMA = 0.5
DPI_POR_DEFECTO = 300
DPI_MINIMO = 72
DPI_MAXIMO = 600
IDIOMA_POR_DEFECTO = "spa+eng"
PSM_POR_DEFECTO = 6
# Reintento cuando el primer OCR sale flojo: más resolución y modo página.
REINTENTO_DPI = 400
REINTENTO_PSM = 3
REINTENTO_CONFIANZA = 70
SATURACION_SELLO = 90
BRILLO_SELLO = 60
SESGO_MAXIMO_DECIMAS = 30
PASO_SESGO_DECIMAS = 5
LINEAS_TRAS_ENCABEZADO = 30
MAXIMO_ETAPAS_CRONOGRAMA = 40
MAXIMO_REQUISITOS = 300
LINEAS_DE_TABLA_MAXIMO = 220
LINEAS_SIN_FECHA_AL_CAMBIAR_PAGINA = 6
LINEAS_DE_BUSQUEDA_DE_FECHAS = 20
DISTANCIA_MAXIMA_ETAPA = 12
PAGINAS_MINIMAS_REPETIDAS = 3


# --------------------------------------------------------------------------- #
# Errores con código de salida propio
# --------------------------------------------------------------------------- #


class ErrorLeerPdf(RuntimeError):
    """Error con un código de salida asociado."""

    codigo = CODIGO_ERROR_USO


class ErrorUso(ErrorLeerPdf):
    codigo = CODIGO_ERROR_USO


class ErrorNoEsPdf(ErrorLeerPdf):
    codigo = CODIGO_NO_ES_PDF


class ErrorDependencia(ErrorLeerPdf):
    codigo = CODIGO_SIN_DEPENDENCIA


# --------------------------------------------------------------------------- #
# Utilidades del sistema
# --------------------------------------------------------------------------- #


def binario(nombre: str) -> str:
    """Devuelve la ruta de un programa obligatorio o falla con instrucción de instalación."""
    ruta = shutil.which(nombre)
    if not ruta:
        raise ErrorDependencia(
            f"Falta el programa '{nombre}'. Instalación en Fedora:\n"
            "  sudo dnf install -y poppler-utils tesseract tesseract-langpack-spa tesseract-langpack-eng"
        )
    return ruta


def exigir_pillow() -> None:
    if Image is None:
        raise ErrorDependencia(
            "Falta Pillow, necesario para preprocesar escaneos. Instalación:\n"
            "  sudo dnf install -y python3-pillow"
        )


def limpiar_texto(texto: str) -> str:
    """Normaliza saltos de línea y recorta espacios sin destruir la estructura."""
    lineas = [linea.rstrip() for linea in texto.replace("\r\n", "\n").replace("\r", "\n").split("\n")]
    resultado: list[str] = []
    vacias = 0
    for linea in lineas:
        if linea.strip():
            vacias = 0
            resultado.append(linea)
        else:
            vacias += 1
            if vacias <= 1:
                resultado.append("")
    return "\n".join(resultado).replace("\x0c", "").strip()


def sin_acentos(texto: str) -> str:
    """Minúsculas y sin diacríticos, para comparar encabezados de forma robusta."""
    descompuesto = unicodedata.normalize("NFKD", texto)
    return "".join(c for c in descompuesto if not unicodedata.combining(c)).lower()


# --------------------------------------------------------------------------- #
# Inspección del documento
# --------------------------------------------------------------------------- #


def comprobar_archivo(archivo: Path) -> None:
    if not archivo.exists():
        raise ErrorUso(f"No existe el archivo '{archivo}'.")
    if not archivo.is_file():
        raise ErrorUso(f"'{archivo}' no es un archivo regular.")
    try:
        cabecera = archivo.open("rb").read(5)
    except OSError as error:
        raise ErrorUso(f"No se pudo leer '{archivo}': {error}") from error
    if cabecera != b"%PDF-":
        raise ErrorNoEsPdf(f"'{archivo.name}' no es un PDF: la cabecera del archivo no empieza con %PDF-.")


def info_pdf(archivo: Path) -> dict[str, Any]:
    """Lee los metadatos que pdfinfo publica y detecta documentos cifrados."""
    resultado = subprocess.run([binario("pdfinfo"), str(archivo)], capture_output=True, text=True)
    if resultado.returncode != 0:
        detalle = sin_acentos(f"{resultado.stderr}\n{resultado.stdout}")
        if "encrypt" in detalle or "password" in detalle:
            raise ErrorNoEsPdf(f"El PDF '{archivo.name}' está cifrado: no se puede leer sin contraseña.")
        raise ErrorUso(f"pdfinfo no pudo abrir '{archivo.name}': {(resultado.stderr or '').strip()[:300]}")
    datos: dict[str, str] = {}
    for linea in resultado.stdout.splitlines():
        if ":" in linea:
            clave, _, valor = linea.partition(":")
            datos[clave.strip().lower()] = valor.strip()
    try:
        paginas = int(datos.get("pages", "0"))
    except ValueError:
        paginas = 0
    if paginas <= 0:
        raise ErrorNoEsPdf(f"'{archivo.name}' no declara páginas legibles: puede estar dañado o cifrado.")
    cifrado = datos.get("encrypted", "no").lower().startswith("yes")
    if cifrado:
        raise ErrorNoEsPdf(f"El PDF '{archivo.name}' está cifrado: no se puede leer sin contraseña.")
    return {
        "paginas": paginas,
        "tamano_pagina": datos.get("page size", ""),
        "titulo": datos.get("title", ""),
    }


def analizar_paginas(expresion: str | None, total: int) -> list[int]:
    """Convierte '1-3,7' en la lista ordenada de páginas a leer."""
    if not expresion:
        return list(range(1, total + 1))
    seleccion: list[int] = []
    for trozo in expresion.split(","):
        trozo = trozo.strip()
        if not trozo:
            continue
        if "-" in trozo:
            desde, _, hasta = trozo.partition("-")
            try:
                inicio, fin = int(desde), int(hasta)
            except ValueError as error:
                raise ErrorUso(f"Rango de páginas inválido: '{trozo}'. Ejemplo válido: 1-3,7") from error
            if inicio > fin:
                raise ErrorUso(f"Rango de páginas invertido: '{trozo}'.")
            seleccion.extend(range(inicio, fin + 1))
        else:
            try:
                seleccion.append(int(trozo))
            except ValueError as error:
                raise ErrorUso(f"Página inválida: '{trozo}'. Usa números o rangos como 1-3,7") from error
    if not seleccion:
        raise ErrorUso("La selección de páginas quedó vacía.")
    fuera = sorted({pagina for pagina in seleccion if pagina < 1 or pagina > total})
    if fuera:
        raise ErrorUso(
            f"Las páginas {fuera} están fuera del documento, que tiene {total} página(s)."
        )
    ordenadas: list[int] = []
    for pagina in seleccion:
        if pagina not in ordenadas:
            ordenadas.append(pagina)
    return ordenadas


# --------------------------------------------------------------------------- #
# Lectura: texto nativo y OCR
# --------------------------------------------------------------------------- #


def texto_nativo(archivo: Path, pagina: int) -> str:
    resultado = subprocess.run(
        [
            binario("pdftotext"),
            "-layout",
            "-enc", "UTF-8",
            "-f", str(pagina),
            "-l", str(pagina),
            str(archivo),
            "-",
        ],
        capture_output=True,
        text=True,
    )
    if resultado.returncode != 0:
        return ""
    return limpiar_texto(resultado.stdout)


def calidad_texto(texto: str) -> tuple[int, float]:
    """Devuelve (letras o dígitos, proporción de caracteres útiles sobre visibles)."""
    letras = sum(1 for caracter in texto if caracter.isalnum())
    visibles = sum(1 for caracter in texto if not caracter.isspace())
    proporcion = (letras / visibles) if visibles else 0.0
    return letras, proporcion


def texto_es_util(texto: str) -> bool:
    letras, proporcion = calidad_texto(texto)
    return letras >= LETRAS_MINIMAS and proporcion >= PROPORCION_UTIL_MINIMA


def renderizar(archivo: Path, pagina: int, dpi: int, carpeta: Path) -> Path:
    base = carpeta / f"pagina-{pagina:04d}"
    resultado = subprocess.run(
        [
            binario("pdftoppm"),
            "-f", str(pagina),
            "-l", str(pagina),
            "-r", str(dpi),
            "-png",
            "-singlefile",
            str(archivo),
            str(base),
        ],
        capture_output=True,
        text=True,
    )
    if resultado.returncode != 0:
        raise ErrorUso(
            f"pdftoppm no pudo convertir la página {pagina}: {(resultado.stderr or '').strip()[:300]}"
        )
    imagen = base.with_suffix(".png")
    if not imagen.exists():
        raise ErrorUso(f"pdftoppm no generó la imagen de la página {pagina}.")
    return imagen


@dataclass
class Preprocesado:
    """Registro de lo que se le hizo a la imagen antes del OCR."""

    sesgo_grados: float = 0.0
    umbral: int = 128
    sellos_removidos: bool = False
    filtro_aplicado: bool = False
    dpi: int = 0
    psm: int = 0
    intento: int = 1

    def como_diccionario(self) -> dict[str, Any]:
        return {
            "sesgo_grados": self.sesgo_grados,
            "umbral": self.umbral,
            "sellos_removidos": self.sellos_removidos,
            "filtro_aplicado": self.filtro_aplicado,
            "dpi": self.dpi,
            "psm": self.psm,
            "intento": self.intento,
        }


def quitar_sellos(imagen: "Image.Image") -> "Image.Image":
    """Borra la tinta de color (sellos, firmas a color) conservando el texto negro.

    Un sello escaneado agrega manchas de alta saturación que tesseract confunde con
    letras. Se reemplazan por blanco; la tinta oscura del texto no se toca.
    """
    hsv = imagen.convert("HSV")
    _tono, saturacion, valor = hsv.split()
    coloreados = saturacion.point(lambda s: 255 if s > SATURACION_SELLO else 0)
    claros = valor.point(lambda v: 255 if v > BRILLO_SELLO else 0)
    mascara = ImageChops.multiply(coloreados, claros)
    mascara = mascara.filter(ImageFilter.MaxFilter(3))
    blanco = Image.new("RGB", imagen.size, (255, 255, 255))
    return Image.composite(blanco, imagen, mascara)


def pixeles_planos(imagen: "Image.Image") -> list[int]:
    """Lista de píxeles de una imagen de un solo canal, compatible con Pillow viejo y nuevo."""
    obtener = getattr(imagen, "get_flattened_data", None)
    if obtener is not None:
        return list(obtener())
    return list(imagen.getdata())


def estimar_sesgo(gris: "Image.Image") -> float:
    """Estima el ángulo de inclinación del escaneo en grados.

    Proyecta el texto sobre el eje vertical y elige el ángulo que maximiza la
    varianza de esa proyección: cuando las líneas quedan horizontales, cada fila
    es o toda tinta o todo papel, y la varianza sube.
    """
    escala = 4
    ancho = max(1, gris.width // escala)
    alto = max(1, gris.height // escala)
    miniatura = gris.resize((ancho, alto), Image.BILINEAR)
    miniatura = miniatura.point(lambda p: 255 if p < 140 else 0)
    mejor_angulo = 0.0
    mejor_varianza = -1.0
    for decimas in range(-SESGO_MAXIMO_DECIMAS, SESGO_MAXIMO_DECIMAS + 1, PASO_SESGO_DECIMAS):
        angulo = decimas / 10.0
        rotada = miniatura.rotate(angulo, resample=Image.BILINEAR, fillcolor=0)
        perfil = pixeles_planos(rotada.resize((1, alto), Image.BOX))
        media = sum(perfil) / len(perfil)
        varianza = sum((valor - media) ** 2 for valor in perfil) / len(perfil)
        if varianza > mejor_varianza:
            mejor_varianza = varianza
            mejor_angulo = angulo
    return mejor_angulo


def umbral_otsu(gris: "Image.Image") -> int:
    """Calcula el umbral que mejor separa tinta de papel (método de Otsu)."""
    histograma = gris.histogram()
    total = sum(histograma)
    if total == 0:
        return 128
    suma_total = sum(indice * cuenta for indice, cuenta in enumerate(histograma))
    peso_fondo = 0
    suma_fondo = 0
    mejor_varianza = -1.0
    umbral = 128
    for indice, cuenta in enumerate(histograma):
        peso_fondo += cuenta
        if peso_fondo == 0:
            continue
        peso_frente = total - peso_fondo
        if peso_frente == 0:
            break
        suma_fondo += indice * cuenta
        media_fondo = suma_fondo / peso_fondo
        media_frente = (suma_total - suma_fondo) / peso_frente
        varianza = peso_fondo * peso_frente * (media_fondo - media_frente) ** 2
        if varianza > mejor_varianza:
            mejor_varianza = varianza
            umbral = indice
    return umbral


def preprocesar(
    imagen: "Image.Image",
    *,
    conservar_sellos: bool,
    enderezar: bool,
    filtrar: bool,
) -> tuple["Image.Image", Preprocesado]:
    """Prepara un escaneo para OCR y devuelve la imagen más el registro de pasos."""
    registro = Preprocesado()
    trabajo = imagen if imagen.mode == "RGB" else imagen.convert("RGB")
    if not conservar_sellos:
        trabajo = quitar_sellos(trabajo)
        registro.sellos_removidos = True
    gris = trabajo.convert("L")
    gris = ImageOps.autocontrast(gris, cutoff=1)
    if enderezar:
        angulo = estimar_sesgo(gris)
        if abs(angulo) >= 0.5:
            gris = gris.rotate(angulo, resample=Image.BICUBIC, expand=False, fillcolor=255)
            registro.sesgo_grados = angulo
    registro.umbral = umbral_otsu(gris)
    umbral = registro.umbral
    binaria = gris.point(lambda p: 255 if p > umbral else 0)
    if filtrar:
        binaria = binaria.filter(ImageFilter.MedianFilter(3))
        registro.filtro_aplicado = True
    return binaria, registro


def confianza_desde_tsv(ruta: Path) -> float | None:
    """Promedio de confianza de las palabras que tesseract reconoció."""
    if not ruta.exists():
        return None
    valores: list[float] = []
    for numero, linea in enumerate(ruta.read_text(encoding="utf-8", errors="replace").splitlines()):
        if numero == 0:
            continue
        campos = linea.split("\t")
        if len(campos) < 12 or campos[0] != "5":
            continue
        if not campos[11].strip():
            continue
        try:
            confianza = float(campos[10])
        except ValueError:
            continue
        if confianza >= 0:
            valores.append(confianza)
    if not valores:
        return None
    return round(sum(valores) / len(valores), 1)


def ocr_pagina(imagen: Path, idioma: str, psm: int) -> tuple[str, float | None]:
    """Ejecuta tesseract una sola vez pidiendo texto y confianza en la misma pasada."""
    base = imagen.with_name(imagen.stem + "-ocr")
    resultado = subprocess.run(
        [
            binario("tesseract"),
            str(imagen),
            str(base),
            "-l", idioma,
            "--psm", str(psm),
            "-c", "preserve_interword_spaces=1",
            "txt", "tsv",
        ],
        capture_output=True,
        text=True,
    )
    if resultado.returncode != 0:
        raise ErrorUso(
            f"tesseract falló en '{imagen.name}': {(resultado.stderr or '').strip()[:300]}"
        )
    archivo_texto = base.with_suffix(".txt")
    texto = limpiar_texto(archivo_texto.read_text(encoding="utf-8", errors="replace")) if archivo_texto.exists() else ""
    return texto, confianza_desde_tsv(base.with_suffix(".tsv"))



def _puntaje_ocr(candidato: dict[str, Any]) -> tuple[int, float, int]:
    """Ordena dos intentos de OCR: primero útil, después confianza, después volumen."""
    return (1 if candidato["util"] else 0, candidato["confianza"] or 0.0, candidato["letras"])


def leer_pagina(
    archivo: Path,
    pagina: int,
    *,
    modo_ocr: str,
    dpi: int,
    idioma: str,
    psm: int,
    conservar_sellos: bool,
    enderezar: bool,
    filtrar: bool,
    avisar: Any,
) -> dict[str, Any]:
    """Lee una página: texto nativo, OCR forzado o ambos según el modo."""
    nativo = texto_nativo(archivo, pagina) if modo_ocr != "siempre" else ""
    util = texto_es_util(nativo)
    if modo_ocr == "auto" and util:
        letras, _ = calidad_texto(nativo)
        return {
            "numero": pagina,
            "metodo": "texto",
            "caracteres_utiles": letras,
            "confianza_ocr": None,
            "preprocesado": None,
            "texto": nativo,
        }
    if modo_ocr == "nunca":
        letras, _ = calidad_texto(nativo)
        return {
            "numero": pagina,
            "metodo": "texto",
            "caracteres_utiles": letras,
            "confianza_ocr": None,
            "preprocesado": None,
            "texto": nativo,
            "aviso": "La página no trae texto útil y el OCR está desactivado (--ocr nunca).",
        }
    exigir_pillow()
    # Un escáner real (Canon iR-ADV, Defensoría del Pueblo 2026) puede salir ilegible
    # a 300 ppp con el modo de bloque uniforme. Si el primer intento sale flojo, se
    # repite con más resolución y modo página antes de darse por vencido.
    intentos: list[tuple[int, int]] = [(dpi, psm)]
    if not (dpi >= REINTENTO_DPI and psm == REINTENTO_PSM):
        intentos.append((max(dpi, REINTENTO_DPI), REINTENTO_PSM))
    with tempfile.TemporaryDirectory(prefix="leer-pdf-") as temporal:
        carpeta = Path(temporal)
        mejor: dict[str, Any] | None = None
        for numero_intento, (dpi_intento, psm_intento) in enumerate(intentos, start=1):
            if numero_intento == 1:
                avisar(f"página {pagina}: sin capa de texto útil, aplicando OCR a {dpi_intento} ppp")
            else:
                avisar(
                    f"página {pagina}: el OCR anterior salió con poca confianza, "
                    f"reintento a {dpi_intento} ppp con psm {psm_intento}"
                )
            imagen_original = renderizar(archivo, pagina, dpi_intento, carpeta)
            imagen = Image.open(imagen_original)
            preparada, registro = preprocesar(
                imagen,
                conservar_sellos=conservar_sellos,
                enderezar=enderezar,
                filtrar=filtrar,
            )
            registro.dpi = dpi_intento
            registro.psm = psm_intento
            registro.intento = numero_intento
            ruta_preparada = carpeta / f"pagina-{pagina:04d}-intento{numero_intento}.png"
            preparada.save(ruta_preparada, format="PNG", optimize=True)
            texto, confianza = ocr_pagina(ruta_preparada, idioma, psm_intento)
            letras, _ = calidad_texto(texto)
            candidato = {
                "texto": texto,
                "confianza": confianza,
                "letras": letras,
                "registro": registro,
                "util": texto_es_util(texto),
            }
            if mejor is None or _puntaje_ocr(candidato) > _puntaje_ocr(mejor):
                mejor = candidato
            if candidato["util"] and (confianza or 0) >= REINTENTO_CONFIANZA:
                break
    assert mejor is not None
    return {
        "numero": pagina,
        "metodo": "ocr",
        "caracteres_utiles": mejor["letras"],
        "confianza_ocr": mejor["confianza"],
        "preprocesado": mejor["registro"].como_diccionario(),
        "texto": mejor["texto"],
    }


# --------------------------------------------------------------------------- #
# Extracción de campos verificables
# --------------------------------------------------------------------------- #

NOMBRES_MESES = {
    "enero": 1, "febrero": 2, "marzo": 3, "abril": 4, "mayo": 5, "junio": 6,
    "julio": 7, "agosto": 8, "setiembre": 9, "septiembre": 9, "octubre": 10,
    "noviembre": 11, "diciembre": 12,
}
MESES_PATRON = "|".join(NOMBRES_MESES)

PATRON_RANGO = re.compile(
    rf"\bdel?\s+(\d{{1,2}})\s+al\s+(\d{{1,2}})\s+de\s+({MESES_PATRON})\s+(?:de|del)\s+(\d{{4}})\b",
    re.IGNORECASE,
)
PATRON_ISO = re.compile(r"\b(\d{4})-(\d{1,2})-(\d{1,2})\b")
PATRON_LISTA_DIAS = re.compile(
    rf"\b(\d{{1,2}}(?:\s*[,y]\s*\d{{1,2}})+)\s+de\s+({MESES_PATRON})\s+(?:de|del)\s+(\d{{4}})\b",
    re.IGNORECASE,
)
PATRON_LARGA = re.compile(
    rf"\b(\d{{1,2}})\s*(?:de|del)?\s*({MESES_PATRON})\s*(?:de|del)?\s*(\d{{4}})\b",
    re.IGNORECASE,
)
PATRON_NUMERICA = re.compile(r"\b(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2,4})\b")

SECCIONES_QUE_CIERRAN = re.compile(
    r"(anexo|requisitos|perfil del puesto|documentos a presentar|bases del proceso)"
)
PATRON_SECCION_NUMERADA = re.compile(r"^\s*(?:[IVXLC]{1,4}|\d{1,2})\.\s")

ENCABEZADO_CRONOGRAMA = re.compile(
    r"\b(cronograma|calendario( del proceso)?|etapas del proceso|fechas del proceso)\b"
)
# Solo encabezados de sección: frases cortas y específicas. Los términos sueltos
# como "capacitacion" aparecen en nombres de instituciones y confundirían la lectura.
ENCABEZADOS_REQUISITOS = (
    re.compile(r"^requisitos?( minimos?)?( del (cargo|puesto|perfil))?\s*:?$"),
    re.compile(r"^perfil( del| de el)? (cargo|puesto|postulante)\s*:?$"),
    re.compile(r"^formacion( academica| profesional)?\s*:?$"),
    re.compile(r"^grado academico\s*:?$"),
    re.compile(r"^experiencia( laboral| general| especifica| minima| requerida)?\s*:?$"),
    re.compile(r"^conocimientos?( tecnicos| basicos| especificos)?\s*:?$"),
    re.compile(r"^competencias?( laborales| personales)?\s*:?$"),
    re.compile(r"^capacitacion complementaria\s*:?$"),
)
# Numeral de sección que antecede al título: "II. PERFIL DEL PUESTO".
NUMERAL_DE_SECCION = re.compile(r"^(?:i{1,3}|iv|v)\.?\s+")
PALABRAS_ETAPA = re.compile(
    r"(inscripcion|postulacion|presentacion de (documentos|expedientes)|evaluacion|"
    r"verificacion|entrevista|publicacion de (resultados|finales)|resultado|"
    r"contrato|adjudicacion|declaracion jurada|examen)"
)
PATRONES_ENTIDAD = re.compile(
    r"(ministerio|municipalidad|gobierno regional|universidad|hospital|instituto|"
    r"servicio nacional|servir|sunat|senasa|poder judicial|congreso|defensoria|contraloria|"
    r"organismo|autoridad nacional|essalud|reniec|onu|programa nacional|"
    r"superintendencia|caja municipal|empresa municipal|banco de la nacion|"
    r"direccion regional|gerencia regional|secretaria de|presidencia del consejo|"
    r"corte superior|juzgado|fiscalia|procuraduria|sencico|indeci|pronabec|pronied|"
    r"escuela nacional|archivo general|biblioteca nacional|consejo regional|"
    r"seguro social|fondo|agencia|servicio de|centro nacional)"
)
# Líneas que nunca son el nombre de la entidad aunque estén en mayúsculas.
EXCLUIR_ENTIDAD = re.compile(
    r"(convocatoria|concurso|proceso de seleccion|bases|anexo|cronograma|requisitos|"
    r"terminos|presentacion|denominacion|puesto|cargo|resultado|informe|resolucion|"
    r"n[°º]|nro\.|pagina|folio)"
)


def fecha_valida(anio: int, mes: int, dia: int) -> date | None:
    try:
        return date(anio, mes, dia)
    except ValueError:
        return None


def fechas_de_linea(linea: str) -> list[date]:
    """Devuelve las fechas de una línea en orden de aparición, expandiendo rangos."""
    encontradas: list[tuple[int, date]] = []
    resto = linea
    for coincidencia in PATRON_RANGO.finditer(linea):
        mes = NOMBRES_MESES.get(coincidencia.group(3).lower())
        anio = int(coincidencia.group(4))
        if not mes:
            continue
        inicio = fecha_valida(anio, mes, int(coincidencia.group(1)))
        fin = fecha_valida(anio, mes, int(coincidencia.group(2)))
        if inicio:
            encontradas.append((coincidencia.start(), inicio))
        if fin:
            encontradas.append((coincidencia.start() + 1, fin))
        resto = resto.replace(coincidencia.group(0), " " * len(coincidencia.group(0)))
    for coincidencia in PATRON_ISO.finditer(resto):
        fecha = fecha_valida(int(coincidencia.group(1)), int(coincidencia.group(2)), int(coincidencia.group(3)))
        if fecha:
            encontradas.append((coincidencia.start(), fecha))
    for coincidencia in PATRON_LISTA_DIAS.finditer(resto):
        mes = NOMBRES_MESES.get(coincidencia.group(2).lower())
        if not mes:
            continue
        anio = int(coincidencia.group(3))
        for dia in re.findall(r"\d{1,2}", coincidencia.group(1)):
            fecha = fecha_valida(anio, mes, int(dia))
            if fecha:
                encontradas.append((coincidencia.start(), fecha))
        resto = resto.replace(coincidencia.group(0), " " * len(coincidencia.group(0)))
    for coincidencia in PATRON_LARGA.finditer(resto):
        mes = NOMBRES_MESES.get(coincidencia.group(2).lower())
        if not mes:
            continue
        fecha = fecha_valida(int(coincidencia.group(3)), mes, int(coincidencia.group(1)))
        if fecha:
            encontradas.append((coincidencia.start(), fecha))
    for coincidencia in PATRON_NUMERICA.finditer(resto):
        anio = int(coincidencia.group(3))
        if anio < 100:
            anio += 2000
        fecha = fecha_valida(anio, int(coincidencia.group(2)), int(coincidencia.group(1)))
        if fecha:
            encontradas.append((coincidencia.start(), fecha))
    encontradas.sort(key=lambda par: par[0])
    unicas: list[date] = []
    for _, fecha in encontradas:
        if fecha not in unicas:
            unicas.append(fecha)
    return unicas


def texto_sin_fechas(linea: str) -> str:
    """Quita fechas y separadores de tabla para quedarse con el nombre de la etapa."""
    limpio = PATRON_RANGO.sub(" ", linea)
    limpio = PATRON_ISO.sub(" ", limpio)
    limpio = PATRON_LISTA_DIAS.sub(" ", limpio)
    limpio = PATRON_LARGA.sub(" ", limpio)
    limpio = PATRON_NUMERICA.sub(" ", limpio)
    limpio = re.sub(r"[\|;:\t]+", " ", limpio)
    limpio = re.sub(r"\s{2,}", " ", limpio)
    limpio = limpio.strip(" .-–—")
    return limpio.strip()


def es_encabezado(linea: str) -> bool:
    """Un encabezado es una línea corta, en mayúsculas o terminada en dos puntos."""
    limpio = linea.strip()
    if not limpio or len(limpio) > 90:
        return False
    letras = [c for c in limpio if c.isalpha()]
    if not letras:
        return False
    mayusculas = sum(1 for c in letras if c.isupper()) / len(letras)
    return mayusculas >= 0.7 or limpio.endswith(":") or bool(re.match(r"^[IVXLC]+\.\s", limpio))


def es_encabezado_de_requisitos(linea: str) -> bool:
    """Reconoce un encabezado de la sección de requisitos, sin falsos positivos.

    El título puede venir precedido de un numeral corto de sección ("II. PERFIL
    DEL PUESTO"); el numeral no cambia el encabezado.
    """
    normalizada = sin_acentos(linea.strip())
    if not normalizada or len(normalizada) > 70:
        return False
    if PATRONES_ENTIDAD.search(normalizada):
        return False
    sin_numeral = NUMERAL_DE_SECCION.sub("", normalizada, count=1)
    return any(
        patron.match(texto) for texto in (normalizada, sin_numeral) for patron in ENCABEZADOS_REQUISITOS
    )


def categoria_requisito(encabezado: str) -> str:
    texto = sin_acentos(encabezado)
    if "formacion" in texto or "grado" in texto or "academico" in texto or "nivel educativo" in texto:
        return "formacion"
    if "experiencia" in texto:
        return "experiencia"
    if "conocimiento" in texto or "idioma" in texto or "ofimatica" in texto:
        return "conocimiento"
    if "competencia" in texto or "habilidad" in texto:
        return "competencia"
    if "capacitacion" in texto or "curso" in texto or "estudio" in texto or "especializacion" in texto:
        return "capacitacion"
    return "requisito"


def lineas_con_pagina(paginas: list[dict[str, Any]]) -> list[tuple[int, str]]:
    """Aplana las páginas en (número de página, línea) conservando el orden."""
    aplanadas: list[tuple[int, str]] = []
    for pagina in paginas:
        for linea in pagina["texto"].split("\n"):
            aplanadas.append((pagina["numero"], linea))
    return aplanadas


# --------------------------------------------------------------------------- #
# Reconstrucción de celdas: las bases reales parten una celda en varias líneas
# --------------------------------------------------------------------------- #

# Renglón de numeración de página; nunca es contenido del documento.
PATRON_NUMERO_DE_PAGINA = re.compile(r"^pag(?:ina|\.)? \d+ de \d+$")
PATRON_FECHA_NUMERICA = re.compile(r"\b(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2,4})\b")
PATRON_DIAS_DEL_MES = re.compile(r"^\d{1,2}(?:\s*,\s*\d{1,2})+$")
PATRON_HORA = re.compile(r"^\d{1,2}[:.]\d{2}$")
PALABRAS_DE_INICIO_DE_FECHA = frozenset({"del", "desde", "el", "al", "a", "hasta", "la"})
RUIDO_DE_CELDA = re.compile(r"^(pm|am|a\.m\.|p\.m\.|horas|hora|hrs|\d{1,2}[:.]\d{2})$", re.IGNORECASE)
MARCAS_DE_ITEM = re.compile(
    r"^[\s]*(?:[\uf000-\uf8ff\u2022\u25aa\u2023\u2043\u25cf\u25a0\u00b7\u25e6\u2027]|[-\u2013\u2014]|[o\u00ba]|[a-z][.)]|\d{1,2}[.)\u00b0])\s+",
    re.IGNORECASE,
)
ROTULO_DE_CATEGORIA = re.compile(
    r"^(formacion|experiencia|conocimiento|competencia|habilidad|capacitacion|grado|requisito|curso|estudio|ofimatica|idioma|colegiatura|nivel educativo)[^:]{0,45}:"
)
# Palabras que aparecen en el nombre de una categoría de requisitos de las bases.
PALABRAS_DE_CATEGORIA = re.compile(
    r"(formacion|grado|experiencia|conocimiento|competencia|habilidad|capacitacion|curso|estudio|requisito|perfil|ofimatica|idioma|colegiatura|nivel educativo|remuneracion|documento)"
)
# Encabezados de tabla que anuncian las columnas del cronograma.
COLUMNA_DE_ETAPAS = re.compile(r"^(etapas?|actividades?|etapas? y actividades?|etapas? del proceso)$")
COLUMNA_DE_FECHAS = re.compile(r"^(cronograma|calendario|fechas?|fecha|periodo)$")
COLUMNA_DE_AREA = re.compile(r"^(area responsable|areas?|responsable|dependencia|unidad organica|area encargada)$")
ENCABEZADO_DE_TABLA_DE_REQUISITOS = re.compile(
    r"^(requisitos?|requisitos minimos / perfil|perfil del puesto ?/? ?requisitos?)$"
)
COLUMNA_DE_DETALLE = re.compile(r"^detalles?$")
# Renglones que no son etapas sino separadores de bloque dentro de la tabla.
SEPARADOR_DE_BLOQUE = re.compile(r"^[A-Z\u00c1\u00c9\u00cd\u00d3\u00da\u00d1][A-Z\u00c1\u00c9\u00cd\u00d3\u00da\u00d10-9\u00b0/,.:\- ]{3,}$")
INICIO_DE_SEPARADOR = re.compile(r"^[A-Z\u00c1\u00c9\u00cd\u00d3\u00da\u00d1][A-Z\u00c1\u00c9\u00cd\u00d3\u00da\u00d10-9 ./\u00b0\-]{2,}:")
FIN_DE_SECCION = re.compile(
    r"^(requisitos?\b|perfil del (cargo|puesto|postulante)\b|anexo\b|firmas?\b|declaracion\b|"
    r"caracteristicas\b|condiciones\b)",
    re.IGNORECASE,
)


def fragmentos_con_posicion(linea: str) -> list[tuple[int, str]]:
    """Palabras de una línea con la columna en la que empiezan."""
    return [(coincidencia.start(), coincidencia.group(0)) for coincidencia in re.finditer(r"\S+", linea)]


def bloques_con_posicion(linea: str) -> list[tuple[int, int]]:
    """Bloques de una línea separados por dos o más espacios (las celdas de -layout)."""
    return [(coincidencia.start(), coincidencia.end()) for coincidencia in re.finditer(r"\S+(?: \S+)*", linea)]


def normalizar_palabra(palabra: str) -> str:
    """Palabra comparable: sin puntuación de borde, sin acentos y en minúsculas."""
    return sin_acentos(palabra.strip(".,;:()[]{}\"'")).strip()


def es_dia_de_mes(palabra: str) -> bool:
    return bool(re.fullmatch(r"\d{1,2}", palabra))


def es_anio(palabra: str) -> bool:
    return bool(re.fullmatch(r"\d{4}", palabra))


def es_nombre_de_mes(palabra: str) -> bool:
    return normalizar_palabra(palabra) in NOMBRES_MESES


def es_fecha_numerica(palabra: str) -> bool:
    return bool(re.fullmatch(r"\d{1,2}[/.\-]\d{1,2}[/.\-]\d{2,4}", palabra))


def es_termino_de_fecha(palabra: str) -> bool:
    """True si la palabra aporta una fecha: día, mes, año, lista de días o fecha numérica."""
    limpia = palabra.strip(".,;:()")
    return (
        es_dia_de_mes(limpia)
        or es_anio(limpia)
        or es_nombre_de_mes(limpia)
        or es_fecha_numerica(limpia)
        or bool(PATRON_DIAS_DEL_MES.match(limpia))
    )


def fechas_de_celda(tokens: list[str]) -> list[date]:
    """Interpreta una celda de fecha ya reconstruida.

    Acepta fechas numéricas (19/12/2025), fechas largas (18 de marzo de 2025) y
    listas de días de un mismo mes (27,28 y 31 de marzo de 2025), que las bases
    usan para inscribirse en varias fechas.
    """
    numericas: list[date] = []
    for token in tokens:
        for coincidencia in PATRON_FECHA_NUMERICA.finditer(token):
            anio = int(coincidencia.group(3))
            if anio < 100:
                anio += 2000
            fecha = fecha_valida(anio, int(coincidencia.group(2)), int(coincidencia.group(1)))
            if fecha:
                numericas.append(fecha)
    if numericas:
        return numericas
    pares: list[tuple[int, int]] = []
    dias: list[int] = []
    for token in tokens:
        limpio = token.strip(".,;:()")
        if PATRON_DIAS_DEL_MES.match(limpio):
            dias.extend(int(numero) for numero in re.findall(r"\d{1,2}", limpio))
        elif es_dia_de_mes(limpio):
            dias.append(int(limpio))
        elif es_nombre_de_mes(limpio):
            mes = NOMBRES_MESES[normalizar_palabra(limpio)]
            for dia in dias:
                pares.append((dia, mes))
            dias = []
    if not pares:
        return []
    anios = [int(token) for token in tokens if es_anio(token.strip(".,;:()"))]
    if not anios:
        return []
    resultado: list[date] = []
    for posicion, (dia, mes) in enumerate(pares):
        anio = anios[0] if posicion < len(pares) - 1 else anios[-1]
        if posicion < len(pares) - 1 and mes > pares[-1][1] and anio == anios[-1]:
            anio -= 1
        fecha = fecha_valida(anio, mes, dia)
        if fecha and fecha not in resultado:
            resultado.append(fecha)
    return resultado


def textos_repetidos(paginas: list[dict[str, Any]]) -> frozenset[str]:
    """Líneas que se repiten en varias páginas: encabezados, pies y marcas de agua.

    El lector las descarta antes de extraer campos para que el mobiliario de la
    página no se mezcle con las celdas de la tabla ni con los requisitos. Se
    comparan la línea completa y su comienzo, porque el pie de algunas bases
    cambia en el tramo final (por ejemplo la fecha que acompaña al horario).
    """
    if not paginas:
        return frozenset()
    minimo = max(PAGINAS_MINIMAS_REPETIDAS, (len(paginas) + 1) // 2)
    conteo: dict[str, int] = {}
    for pagina in paginas:
        vistas: set[str] = set()
        for linea in pagina["texto"].split("\n"):
            normalizada = sin_acentos(linea.strip())
            if not normalizada:
                continue
            vistas.add(normalizada)
            vistas.add(normalizada[:40])
        for texto in vistas:
            conteo[texto] = conteo.get(texto, 0) + 1
    return frozenset(texto for texto, veces in conteo.items() if veces >= minimo)


def es_mobiliario(linea: str, repetidas: frozenset[str]) -> bool:
    """True si la línea es mobiliario de la página y no contenido del documento."""
    normalizada = sin_acentos(linea.strip())
    if not normalizada:
        return True
    if PATRON_NUMERO_DE_PAGINA.match(normalizada):
        return True
    return normalizada in repetidas or normalizada[:40] in repetidas


def es_separador_de_bloque(texto: str) -> bool:
    """True si el texto es un rótulo de bloque dentro de la tabla (p. ej. CONVOCATORIA:)."""
    limpio = texto.strip()
    if len(limpio) < 4:
        return False
    return bool(SEPARADOR_DE_BLOQUE.match(limpio) or INICIO_DE_SEPARADOR.match(limpio))


def es_encabezado_de_cronograma(linea: str) -> list[int] | None:
    """Devuelve los inicios de columna si la línea nombra las columnas del cronograma."""
    bloques = bloques_con_posicion(linea)
    if len(bloques) < 2:
        return None
    tiene = {"etapas": False, "fechas": False, "area": False}
    for inicio, fin in bloques:
        etiqueta = sin_acentos(linea[inicio:fin].strip()).strip(" .:")
        if COLUMNA_DE_ETAPAS.match(etiqueta) or (
            re.match(r"^(etapas?|actividades?)\b", etiqueta) and "proceso" in etiqueta
        ):
            tiene["etapas"] = True
        if COLUMNA_DE_FECHAS.match(etiqueta) or re.match(r"^(cronograma|calendario|fechas?)\b", etiqueta):
            tiene["fechas"] = True
        if COLUMNA_DE_AREA.match(etiqueta):
            tiene["area"] = True
    if (tiene["etapas"] and tiene["fechas"]) or (tiene["fechas"] and tiene["area"]):
        return [inicio for inicio, _ in bloques]
    return None


def es_encabezado_de_tabla_de_requisitos(linea: str) -> list[int] | None:
    """Devuelve los inicios de columna si la línea encabeza la tabla de requisitos."""
    bloques = bloques_con_posicion(linea)
    if len(bloques) < 2:
        return None
    etiquetas = [sin_acentos(linea[inicio:fin].strip()).strip(" .:") for inicio, fin in bloques]
    if any(ENCABEZADO_DE_TABLA_DE_REQUISITOS.match(etiqueta) for etiqueta in etiquetas) and any(
        COLUMNA_DE_DETALLE.match(etiqueta) for etiqueta in etiquetas
    ):
        return [inicio for inicio, _ in bloques]
    return None


def inicio_de_celda_de_fecha(linea: str) -> int | None:
    """Columna donde empieza la celda de fecha de una línea, o None si no la trae.

    En `pdftotext -layout` las celdas quedan separadas por dos o más espacios, así
    que la celda de fecha es el primer bloque que arranca con un término de fecha
    (o con un conector de fecha seguido de uno). Se mira el contenido y no la
    columna del encabezado porque el diseño de la tabla se corre de una página a
    otra: en las bases de SUTRAN la columna de fechas empieza en la columna 121 en
    la página 2 y en la 109 en la página 3.
    """
    bloques = bloques_con_posicion(linea)
    if (
        len(bloques) > 1
        and re.fullmatch(r"\d{1,2}", linea[bloques[0][0]:bloques[0][1]])
        and bloques[1][0] - bloques[0][1] >= 2
    ):
        # El número de fila de la tabla no es la celda de fecha.
        bloques = bloques[1:]
    for inicio, fin in bloques:
        if arranca_con_fecha(linea[inicio:fin].split()):
            return inicio
    return None


def arranca_con_fecha(palabras: list[str]) -> bool:
    """True si el bloque de una celda empieza con un término de fecha o una hora."""
    if not palabras:
        return False
    primera = palabras[0].strip(".,;:()")
    if len(palabras) == 1 and es_dia_de_mes(primera):
        # Un número solo es ambiguo: puede ser el día de una fecha o el número
        # de fila de la tabla. Esos días se resuelven con la columna de fecha.
        return False
    if es_termino_de_fecha(primera) or PATRON_HORA.match(primera):
        return True
    if normalizar_palabra(primera) in PALABRAS_DE_INICIO_DE_FECHA and len(palabras) > 1:
        segunda = palabras[1].strip(".,;:()")
        return bool(
            es_termino_de_fecha(segunda)
            or PATRON_HORA.match(segunda)
            or PATRON_DIAS_DEL_MES.match(segunda)
        )
    return False


def separar_celdas_de_cronograma(
    linea: str, col_fecha: int
) -> tuple[str, list[str], list[str], list[str]]:
    """Parte una línea física de la tabla en (etapa, fecha cruda, tokens de fecha, palabras derechas).

    La columna de fechas de las bases reales es angosta y se parte en varias
    líneas, casi siempre intercaladas con el texto de la etapa. Por eso el corte
    se busca por contenido: el texto de la etapa termina en el primer término de
    fecha que aparece a la altura de la columna de fechas.
    """
    fragmentos = fragmentos_con_posicion(linea)
    if not fragmentos:
        return "", [], [], []
    # El número de fila de la tabla va antes de la primera columna y no es etapa.
    if (
        len(fragmentos) > 1
        and re.fullmatch(r"\d{1,2}", fragmentos[0][1])
        and fragmentos[1][0] - (fragmentos[0][0] + len(fragmentos[0][1])) >= 2
    ):
        fragmentos = fragmentos[1:]
    corte = inicio_de_celda_de_fecha(linea)
    if corte is None:
        for columna, palabra in fragmentos:
            if columna < col_fecha - 1:
                continue
            limpia = palabra.strip(".,;:()")
            if es_termino_de_fecha(limpia) or PATRON_HORA.match(limpia):
                corte = columna
                break
    # Sin fecha en la línea, el texto de la etapa termina donde empieza la
    # columna de fechas: lo que sigue es la celda de fecha o la del área.
    limite = corte if corte is not None else len(linea)
    if corte is None:
        posteriores = [columna for columna, _ in fragmentos if columna >= col_fecha - 1]
        limite = posteriores[0] if posteriores else len(linea)
    etapa = ""
    if fragmentos[0][0] < limite:
        etapa = re.sub(r"[ \t]{2,}", " ", linea[fragmentos[0][0]:limite]).strip()
    # La celda de fecha puede dejar restos al borde (horas sueltas, un conector
    # justo antes de la fecha): se descartan sin tocar las palabras de la etapa.
    etapa = re.sub(r"^(?:(?:pm|am|a\.m\.|p\.m\.|\d{1,2}[:.]\d{2})\s+)+", "", etapa, flags=re.IGNORECASE)
    etapa = re.sub(r"\s+(?:del|el|desde|al)\s*$", "", etapa, flags=re.IGNORECASE).strip()
    resto_de_hora = re.search(
        r"\s+(?:pm|am|a\.m\.|p\.m\.|\d{1,2}[:.]\d{2})(?:\s+(?:pm|am|a\.m\.|p\.m\.|\d{1,2}[:.]\d{2}|a|y|al|de|del))*\s*$",
        etapa,
        flags=re.IGNORECASE,
    )
    if resto_de_hora:
        etapa = etapa[: resto_de_hora.start()].strip()
    if RUIDO_DE_CELDA.match(etapa) or re.fullmatch(r"\d{1,2}", etapa):
        etapa = ""
    inicio = corte if corte is not None else len(linea) + 1
    crudo = [palabra for columna, palabra in fragmentos if columna >= inicio]
    tokens = [palabra.strip(".,;:()") for palabra in crudo if es_termino_de_fecha(palabra.strip(".,;:()"))]
    derechas = [palabra for columna, palabra in fragmentos if columna >= inicio]
    return etapa, crudo, tokens, derechas


def _columnas_de_fecha_por_pagina(
    lineas: list[tuple[int, int, str]], col_fecha: int
) -> dict[int, int]:
    """Columna de la celda de fecha en cada página de la tabla.

    El diseño se corre entre páginas, así que la columna del encabezado no sirve
    para cortar el texto de las filas de todas las páginas. Se toma la mediana de
    las columnas donde empieza una celda de fecha en cada página: resiste tanto
    un corrimiento del diseño como una línea suelta que empiece con una hora. Si
    la página no trae ninguna, se usa la columna del encabezado.
    """
    columnas: dict[int, list[int]] = {}
    for _, pagina, linea in lineas:
        if not linea.strip():
            continue
        inicio = inicio_de_celda_de_fecha(linea)
        if inicio is not None:
            columnas.setdefault(pagina, []).append(inicio)
    medianas: dict[int, int] = {}
    for pagina, inicios in columnas.items():
        ordenados = sorted(inicios)
        medianas[pagina] = ordenados[(len(ordenados) - 1) // 2]
    return medianas


def _ventana_de_tabla(
    aplanadas: list[tuple[int, str]],
    desde: int,
    hasta: int,
    col_fecha: int,
    repetidas: frozenset[str],
) -> list[dict[str, Any]]:
    """Prepara las líneas de la tabla con su separación de celdas ya resuelta."""
    lineas = [
        (indice, aplanadas[indice][0], aplanadas[indice][1])
        for indice in range(desde, min(hasta, len(aplanadas)))
    ]
    columnas = _columnas_de_fecha_por_pagina(lineas, col_fecha)
    ventana: list[dict[str, Any]] = []
    for indice, pagina, linea in lineas:
        if not linea.strip() or es_mobiliario(linea, repetidas):
            ventana.append({"indice": indice, "pagina": pagina, "util": False})
            continue
        etapa, crudo, tokens, derechas = separar_celdas_de_cronograma(
            linea, columnas.get(pagina, col_fecha)
        )
        ventana.append(
            {
                "indice": indice,
                "pagina": pagina,
                "util": True,
                "etapa": etapa,
                "crudo": crudo,
                "tokens": tokens,
                "derechas": derechas,
            }
        )
    return ventana


def _cierra_la_tabla(etapa: str) -> bool:
    """True si la línea anuncia otra sección del documento y no una fila más."""
    normalizada = sin_acentos(etapa).strip()
    if not normalizada:
        return False
    if FIN_DE_SECCION.match(normalizada):
        return True
    return bool(re.match(r"^(?:[ivxlc]+|\d+(?:\.\d+)*)\.\s+\S", normalizada))


def _tabla_continua(ventana: list[dict[str, Any]], posicion: int) -> bool:
    """True si más adelante siguen filas con fecha antes de que empiece otra sección."""
    vistas = 0
    for fila in ventana[posicion + 1 :]:
        if not fila["util"]:
            continue
        vistas += 1
        if fila["tokens"]:
            return True
        if _cierra_la_tabla(fila["etapa"]):
            return False
        if vistas >= LINEAS_DE_BUSQUEDA_DE_FECHAS:
            return False
    return False


def _hay_fechas_mas_adelante(ventana: list[dict[str, Any]], posicion: int) -> bool:
    """True si alguna de las próximas líneas útiles trae una fecha."""
    vistas = 0
    for fila in ventana[posicion + 1 :]:
        if not fila["util"]:
            continue
        vistas += 1
        if fila["tokens"]:
            return True
        if vistas >= LINEAS_SIN_FECHA_AL_CAMBIAR_PAGINA:
            return False
    return False


def _filas_de_cronograma(ventana: list[dict[str, Any]]) -> list[dict[str, Any]]:
    """Recorre la ventana y devuelve las filas útiles, sin separadores ni mobiliario."""
    filas: list[dict[str, Any]] = []
    en_separador = False
    pagina_previa: int | None = None
    vimos_blanco = False
    for posicion, fila in enumerate(ventana):
        if not fila["util"]:
            vimos_blanco = True
            filas.append({"i": fila["indice"], "pagina": fila["pagina"], "etapa": "", "tokens": [], "derechas": [], "crudo": []})
            continue
        if pagina_previa is not None and fila["pagina"] != pagina_previa and not _hay_fechas_mas_adelante(ventana, posicion):
            # La tabla no sigue en esta página: empieza el texto que la comenta.
            break
        pagina_previa = fila["pagina"]
        vimos_blanco = False
        etapa = fila["etapa"]
        tokens = fila["tokens"]
        if etapa and not tokens and len(etapa) <= 70 and FIN_DE_SECCION.match(sin_acentos(etapa)):
            break
        if etapa and not tokens and es_separador_de_bloque(etapa):
            en_separador = bool(INICIO_DE_SEPARADOR.match(etapa.strip()))
            filas.append({"i": fila["indice"], "pagina": fila["pagina"], "etapa": "", "tokens": [], "derechas": [], "crudo": []})
            continue
        if en_separador:
            if etapa and etapa[0].islower():
                filas.append({"i": fila["indice"], "pagina": fila["pagina"], "etapa": "", "tokens": [], "derechas": [], "crudo": []})
                continue
            en_separador = False
        if etapa and re.match(r"^\d+(\.\d+)+\.?\s+\S", etapa):
            break
        if (
            etapa
            and not tokens
            and len(etapa) > 50
            and any(fila_previa["etapa"] for fila_previa in filas)
            and not _tabla_continua(ventana, posicion)
        ):
            # Después de la última fila con fecha empieza el texto que comenta la
            # tabla. Mientras queden filas con fecha por delante, la línea es una
            # celda de la etapa, aunque la separe un blanco o un rótulo de grupo.
            break
        filas.append(
            {
                "i": fila["indice"],
                "pagina": fila["pagina"],
                "etapa": etapa,
                "tokens": tokens,
                "derechas": fila["derechas"],
                "crudo": fila["crudo"],
            }
        )
    return filas


def celda_de_fecha_abre_rango(crudo: list[str]) -> bool:
    """True si la celda anuncia un rango cuya fecha final viene en la línea siguiente.

    Las bases escriben "Del 03/08/2026 al" y bajan la fecha de cierre a la línea
    siguiente. Sin esto la fecha final se tomaría como una etapa aparte.
    """
    ultimo = -1
    for posicion, palabra in enumerate(crudo):
        limpia = palabra.strip(".,;:()")
        if es_termino_de_fecha(limpia) or PATRON_HORA.match(limpia):
            ultimo = posicion
    if ultimo < 0:
        return False
    return any(normalizar_palabra(palabra) in {"al", "a", "hasta"} for palabra in crudo[ultimo + 1 :])


def _grupos_de_fecha(filas: list[dict[str, Any]]) -> list[dict[str, Any]]:
    """Agrupa las celdas de fecha: un grupo por etapa del cronograma."""
    grupos: list[dict[str, Any]] = []
    actual: dict[str, Any] | None = None
    rango_abierto = False
    for fila in filas:
        if fila["tokens"]:
            completa = actual is not None and bool(fechas_de_celda(actual["tokens"]))
            primero = fila["tokens"][0]
            arranca = es_termino_de_fecha(primero) or normalizar_palabra(primero) in PALABRAS_DE_INICIO_DE_FECHA
            abre_rango = rango_abierto and completa and arranca
            if abre_rango:
                # "Desde el 19/12 hasta el 22/12": la segunda fecha cierra el rango.
                rango_abierto = False
            if actual is None or (completa and arranca and not abre_rango):
                actual = {
                    "inicio": fila["i"],
                    "fin": fila["i"],
                    "pagina": fila["pagina"],
                    "tokens": list(fila["tokens"]),
                    "crudos": list(fila["crudo"]),
                    "etapas": [],
                    "paginas": [],
                }
                grupos.append(actual)
            else:
                actual["fin"] = fila["i"]
                actual["tokens"].extend(fila["tokens"])
                actual["crudos"].extend(fila["crudo"])
        if any(normalizar_palabra(palabra) == "hasta" for palabra in fila["derechas"]) or (
            fila["tokens"] and celda_de_fecha_abre_rango(fila["crudo"])
        ):
            # La celda de fecha anunció un rango: sigue en la línea siguiente.
            rango_abierto = True
    return grupos


def _repartir_etapas(filas: list[dict[str, Any]], grupos: list[dict[str, Any]]) -> None:
    """Asigna cada bloque de texto de etapa al grupo de fecha más cercano.

    Las celdas chicas de la tabla (fecha y área) se centran en la fila, así que
    el texto de la etapa puede empezar antes o seguir después de su fecha. Un
    bloque de texto contiguo se corta en cada inicio de fecha y cada trozo va al
    grupo que le corresponde por cercanía.
    """
    bloques: list[dict[str, Any]] = []
    for fila in filas:
        if not fila["etapa"]:
            continue
        if bloques and bloques[-1]["fin"] == fila["i"] - 1 and bloques[-1]["pagina"] == fila["pagina"]:
            bloques[-1]["fin"] = fila["i"]
            bloques[-1]["textos"].append(fila["etapa"])
        else:
            bloques.append(
                {"inicio": fila["i"], "fin": fila["i"], "textos": [fila["etapa"]], "pagina": fila["pagina"]}
            )
    trozos: list[dict[str, Any]] = []
    for bloque in bloques:
        cortes = sorted({bloque["inicio"]} | {grupo["inicio"] for grupo in grupos if bloque["inicio"] < grupo["inicio"] <= bloque["fin"]})
        for posicion, inicio in enumerate(cortes):
            fin = (cortes[posicion + 1] - 1) if posicion + 1 < len(cortes) else bloque["fin"]
            trozos.append(
                {
                    "inicio": inicio,
                    "fin": fin,
                    "pagina": bloque["pagina"],
                    "textos": bloque["textos"][inicio - bloque["inicio"] : fin - bloque["inicio"] + 1],
                }
            )
    ultimo_grupo: dict[str, Any] | None = None
    for trozo in trozos:
        if not trozo["textos"]:
            continue
        mejor: dict[str, Any] | None = None
        mejor_clave: tuple[int, int] | None = None
        for grupo in grupos:
            solapa = not (trozo["fin"] < grupo["inicio"] or trozo["inicio"] > grupo["fin"])
            distancia = max(grupo["inicio"] - trozo["fin"], trozo["inicio"] - grupo["fin"], 0)
            clave = (0 if solapa else 1, distancia)
            if mejor_clave is None or clave <= mejor_clave:
                mejor_clave = clave
                mejor = grupo
        if mejor is None or mejor_clave is None or mejor_clave[1] > DISTANCIA_MAXIMA_ETAPA:
            continue
        # Un trozo que empieza en minúscula continúa la etapa anterior.
        if trozo["textos"][0][:1].islower() and ultimo_grupo is not None:
            mejor = ultimo_grupo
        mejor["etapas"].extend(trozo["textos"])
        mejor["paginas"].append(trozo["pagina"])
        ultimo_grupo = mejor


def extraer_cronograma_de_tabla(
    aplanadas: list[tuple[int, str]], inicio: int, columnas: list[int], repetidas: frozenset[str]
) -> tuple[list[dict[str, Any]], list[str]]:
    """Reconstruye el cronograma cuando el documento trae una tabla de etapas."""
    col_fecha = columnas[1]
    ventana = _ventana_de_tabla(
        aplanadas, inicio + 1, inicio + 1 + LINEAS_DE_TABLA_MAXIMO, col_fecha, repetidas
    )
    filas = _filas_de_cronograma(ventana)
    grupos = _grupos_de_fecha(filas)
    _repartir_etapas(filas, grupos)
    etapas: list[dict[str, Any]] = []
    for grupo in grupos:
        fechas = fechas_de_celda(grupo["tokens"])
        if not fechas:
            continue
        etapa = re.sub(r"\s{2,}", " ", " ".join(grupo["etapas"])).strip(" .,-–—")
        if not etapa:
            continue
        cita = etapa
        if grupo["crudos"]:
            cita = f"{etapa} · {' '.join(grupo['crudos'])}"
        item = {
            "etapa": etapa,
            "inicio": min(fechas).isoformat(),
            "fin": max(fechas).isoformat(),
            "pagina": grupo["paginas"][0] if grupo["paginas"] else grupo["pagina"],
            "cita": cita,
        }
        if item not in etapas:
            etapas.append(item)
        if len(etapas) >= MAXIMO_ETAPAS_CRONOGRAMA:
            break
    avisos: list[str] = []
    if not etapas:
        avisos.append("No se detectaron etapas con fecha: revisar el cronograma en las bases manualmente.")
    return etapas, avisos


def es_inicio_de_seccion(linea: str) -> bool:
    """Distingue una sección nueva (que cierra el cronograma) de un rótulo de grupo."""
    limpio = linea.strip()
    if PATRON_SECCION_NUMERADA.match(limpio):
        return True
    return bool(SECCIONES_QUE_CIERRAN.search(sin_acentos(limpio)))


def extraer_cronograma_por_lineas(
    aplanadas: list[tuple[int, str]],
) -> tuple[list[dict[str, Any]], list[str]]:
    """Busca etapas línea por línea, para documentos sin tabla de cronograma."""
    avisos: list[str] = []
    etapas: list[dict[str, Any]] = []
    inicio_seccion: int | None = None
    for indice, (_, linea) in enumerate(aplanadas):
        if ENCABEZADO_CRONOGRAMA.search(sin_acentos(linea)) and es_encabezado(linea):
            inicio_seccion = indice
            break
    limite = len(aplanadas)
    if inicio_seccion is not None:
        limite = min(len(aplanadas), inicio_seccion + LINEAS_TRAS_ENCABEZADO)
        rango = range(inicio_seccion, limite)
    else:
        avisos.append("No se encontró un encabezado de cronograma: se buscaron etapas por palabras clave.")
        rango = range(0, limite)
    for indice in rango:
        pagina, linea = aplanadas[indice]
        if inicio_seccion is not None and indice > inicio_seccion and es_encabezado(linea):
            if not PATRON_NUMERICA.search(linea) and not fechas_de_linea(linea):
                # Un rótulo de grupo en mayúsculas (RECLUTAMIENTO, EVALUACION Y ELECCION)
                # es parte de la tabla, no el fin de la sección. Importa en escaneos,
                # donde el encabezado de la tabla llega roto por el OCR y el cronograma
                # termina leyéndose línea por línea. Solo una sección nueva lo cierra.
                if es_inicio_de_seccion(linea):
                    break
                continue
        if not linea.strip():
            continue
        fechas = fechas_de_linea(linea)
        if not fechas:
            continue
        etapa = texto_sin_fechas(linea)
        if not etapa:
            continue
        normalizada = sin_acentos(etapa)
        if inicio_seccion is None and not PALABRAS_ETAPA.search(normalizada):
            continue
        item = {
            "etapa": etapa,
            "inicio": fechas[0].isoformat(),
            "fin": fechas[-1].isoformat(),
            "pagina": pagina,
            "cita": linea.strip(),
        }
        if item not in etapas:
            etapas.append(item)
        if len(etapas) >= MAXIMO_ETAPAS_CRONOGRAMA:
            break
    if not etapas:
        avisos.append("No se detectaron etapas con fecha: revisar el cronograma en las bases manualmente.")
    return etapas, avisos


def extraer_cronograma(
    aplanadas: list[tuple[int, str]], repetidas: frozenset[str]
) -> tuple[list[dict[str, Any]], list[str]]:
    """Extrae las etapas con fecha: primero como tabla y si no, línea por línea."""
    for indice, (_, linea) in enumerate(aplanadas):
        columnas = es_encabezado_de_cronograma(linea)
        if columnas:
            return extraer_cronograma_de_tabla(aplanadas, indice, columnas, repetidas)
    return extraer_cronograma_por_lineas(aplanadas)


def quitar_marca_de_item(texto: str) -> str:
    """Quita la viñeta o numeración con la que empieza un requisito."""
    return MARCAS_DE_ITEM.sub("", texto.strip(), count=1).strip()


def es_inicio_de_item(texto: str) -> bool:
    """True si la línea abre un requisito nuevo y no continúa el anterior."""
    limpio = texto.strip()
    if not limpio:
        return False
    if MARCAS_DE_ITEM.match(limpio):
        return True
    return bool(ROTULO_DE_CATEGORIA.match(sin_acentos(limpio)))


def continua_item(anterior: str | None, linea: str) -> bool:
    """True si la línea física sigue dentro del requisito anterior.

    Las bases envuelven un mismo requisito en varias líneas: solo empieza un
    requisito nuevo cuando la línea trae viñeta, numeración o rótulo de
    categoría, o cuando la anterior cerró una oración y esta abre otra.
    """
    if not anterior:
        return False
    if es_inicio_de_item(linea):
        return False
    if anterior.rstrip().endswith((".", ":", ";")) and linea.strip()[:1].isupper():
        return False
    return True


def _acumular_requisito(
    requisitos: list[dict[str, Any]],
    categoria: str,
    texto: str,
    pagina: int,
) -> None:
    """Agrega un requisito ya reconstruido, sin repetirlo y sin pasar del tope."""
    if len(requisitos) >= MAXIMO_REQUISITOS:
        return
    item = {
        "categoria": categoria_requisito(categoria),
        "texto": texto,
        "pagina": pagina,
        "cita": texto,
    }
    if item not in requisitos:
        requisitos.append(item)


def extraer_requisitos_de_parrafos(
    aplanadas: list[tuple[int, str]], repetidas: frozenset[str]
) -> tuple[list[dict[str, Any]], list[str]]:
    """Lee los requisitos de una sección en prosa, uniendo las líneas partidas."""
    avisos: list[str] = []
    requisitos: list[dict[str, Any]] = []
    encabezado_actual: str | None = None
    pendiente: dict[str, Any] | None = None

    def cerrar() -> None:
        nonlocal pendiente
        if pendiente is not None:
            _acumular_requisito(requisitos, pendiente["categoria"], pendiente["texto"], pendiente["pagina"])
            pendiente = None

    for pagina, linea in aplanadas:
        if len(requisitos) >= MAXIMO_REQUISITOS:
            break
        limpio = linea.strip()
        if not limpio or es_mobiliario(limpio, repetidas):
            continue
        normalizada = sin_acentos(limpio)
        if es_encabezado(limpio):
            if es_encabezado_de_requisitos(limpio):
                cerrar()
                encabezado_actual = limpio
                continue
            if encabezado_actual:
                # Cualquier otro encabezado cierra la sección de requisitos.
                cerrar()
                encabezado_actual = None
                continue
        if not encabezado_actual:
            continue
        if ENCABEZADO_CRONOGRAMA.search(normalizada):
            cerrar()
            encabezado_actual = None
            continue
        if pendiente is not None and continua_item(pendiente["texto"], limpio):
            if len(limpio) >= 3:
                pendiente["texto"] = f"{pendiente['texto']} {limpio}".strip()
            continue
        cerrar()
        if len(limpio) < 8:
            continue
        pendiente = {
            "categoria": encabezado_actual,
            "texto": quitar_marca_de_item(limpio),
            "pagina": pagina,
        }
    cerrar()
    if not requisitos:
        avisos.append(
            "No se detectaron requisitos: el documento puede usar otro vocabulario o ser un escaneo de baja calidad."
        )
    return requisitos, avisos


def es_categoria_de_requisitos(texto: str) -> bool:
    """True si el rótulo de la columna izquierda nombra una categoría de requisitos."""
    return bool(PALABRAS_DE_CATEGORIA.search(sin_acentos(texto)))


CATEGORIAS_DE_REQUISITO = re.compile(
    r"^(formacion|grado|experiencia|conocimiento|competencia|habilidad|capacitacion|curso|estudio|"
    r"requisito|perfil|ofimatica|idioma|colegiatura|nivel educativo|remuneracion|documento)"
)


def es_rotulo_de_categoria(texto: str) -> bool:
    """True si la celda izquierda es un rótulo de categoría y no un párrafo."""
    normalizado = sin_acentos(texto).strip()
    if not normalizado or len(normalizado) > 70:
        return False
    if len(normalizado.split()) > 8:
        return False
    return bool(CATEGORIAS_DE_REQUISITO.match(normalizado))


CONECTORES_DE_COLUMNA = frozenset(
    {
        "a", "al", "con", "de", "del", "e", "el", "en", "la", "las", "los", "o", "para",
        "por", "que", "se", "su", "u", "un", "una", "y",
    }
)
LARGO_DE_PARRAFO_DE_COLUMNA = 55


def termina_en_conector(texto: str) -> bool:
    """True si la última palabra del texto es un conector: la frase sigue abajo."""
    palabras = texto.split()
    if not palabras:
        return False
    return normalizar_palabra(palabras[-1]) in CONECTORES_DE_COLUMNA


def es_parrafo_de_columna(texto: str) -> bool:
    """True si la celda izquierda trae un párrafo explicativo y no un rótulo.

    Algunas bases explican la experiencia exigida dentro de la propia columna
    izquierda, en párrafos que se envuelven línea a línea. Esas líneas pertenecen
    al bloque que ya está abierto: si abrieran un bloque nuevo, sus ítems
    quedarían sin categoría y la unión de cada ítem se cortaría a mitad de frase.
    Los rótulos de categoría, en cambio, son cortos y no terminan en conector.
    """
    limpio = texto.strip()
    if not limpio:
        return False
    if limpio.startswith("(*"):
        return True
    if limpio[:1].islower():
        return True
    if normalizar_palabra(limpio.split()[-1]) in CONECTORES_DE_COLUMNA and not es_rotulo_de_categoria(limpio):
        return True
    return len(limpio) > LARGO_DE_PARRAFO_DE_COLUMNA

def _columnas_de_la_tabla_de_requisitos(
    aplanadas: list[tuple[int, str]], inicio: int, columnas: list[int], limite: int = 15
) -> tuple[int, int]:
    """Ajusta los bordes de las dos columnas al lugar donde empieza su texto.

    El rótulo del encabezado suele estar centrado sobre la columna, no en su
    borde izquierdo, así que los bordes reales se toman de las filas de la tabla:
    el borde izquierdo es el menor inicio que no pasa del encabezado y el de la
    columna de detalle es el inicio más frecuente de la segunda celda.
    """
    izquierda = columnas[0]
    for indice in range(inicio + 1, min(len(aplanadas), inicio + 1 + limite)):
        bloques = bloques_con_posicion(aplanadas[indice][1])
        if bloques and bloques[0][0] <= columnas[0] + 2:
            izquierda = min(izquierda, bloques[0][0])
    detalle = columnas[1]
    for indice in range(inicio + 1, min(len(aplanadas), inicio + 1 + limite)):
        bloques = bloques_con_posicion(aplanadas[indice][1])
        # Solo sirven las filas que tienen rótulo a la izquierda y texto a la derecha.
        if len(bloques) > 1 and bloques[0][0] <= izquierda + 2 and bloques[1][0] > bloques[0][0] + 2:
            detalle = min(detalle, bloques[1][0])
    return izquierda, max(detalle, izquierda + 1)


def _filas_de_la_tabla_de_requisitos(
    aplanadas: list[tuple[int, str]],
    inicio: int,
    col_izquierda: int,
    col_detalle: int,
    repetidas: frozenset[str],
) -> tuple[list[dict[str, Any]], list[dict[str, Any]]]:
    """Recorre la tabla de requisitos y devuelve sus rótulos y sus ítems.

    Devuelve los rótulos de la columna izquierda, cada uno con la línea donde
    empieza y la línea donde termina su bloque, y los ítems de la columna derecha
    ya unidos, cada uno con el índice de la línea donde empieza.
    """
    rotulos: list[dict[str, Any]] = []
    items: list[dict[str, Any]] = []
    pendiente: dict[str, Any] | None = None
    indice = inicio + 1
    ultima = inicio
    while indice < len(aplanadas) and len(items) < MAXIMO_REQUISITOS:
        pagina, linea = aplanadas[indice]
        if not linea.strip() or es_mobiliario(linea, repetidas):
            indice += 1
            continue
        if es_encabezado_de_tabla_de_requisitos(linea):
            break
        izquierda = ""
        if col_izquierda < col_detalle:
            izquierda = re.sub(r"[ \t]{2,}", " ", linea[col_izquierda:col_detalle]).strip()
        derecha = " ".join(
            palabra for columna, palabra in fragmentos_con_posicion(linea) if columna >= col_detalle
        ).strip()
        if not derecha and es_separador_de_bloque(izquierda or linea):
            # Rótulo de otro bloque de la tabla (CARACTERISTICAS, CONDICIONES, ...).
            break
        if izquierda.startswith("(*"):
            # Nota al pie de la tabla: comenta las filas, no es una fila más.
            break
        ultima = indice
        if izquierda and not es_parrafo_de_columna(izquierda):
            if (
                rotulos
                and rotulos[-1]["inicio"] == indice - 1
                and not rotulos[-1]["texto"].endswith((".", ":", ")"))
                and (termina_en_conector(rotulos[-1]["texto"]) or not es_rotulo_de_categoria(izquierda))
            ):
                # El rótulo de la categoría sigue en la línea siguiente.
                rotulos[-1]["texto"] = f"{rotulos[-1]['texto']} {izquierda}".strip()
            else:
                rotulos.append({"inicio": indice, "fin": indice, "texto": izquierda})
                if derecha and not derecha[:1].islower() and not es_inicio_de_item(derecha):
                    # Un rótulo nuevo con un ítem sin marca abre otro bloque: el
                    # ítem anterior ya está completo. Si la celda del rótulo va
                    # centrada entre sus ítems, o el texto de la derecha continúa
                    # una frase empezada, el ítem anterior todavía puede seguir.
                    pendiente = None
        if derecha:
            if pendiente is not None and continua_item(pendiente["texto"], derecha):
                if len(derecha) >= 3:
                    pendiente["texto"] = f"{pendiente['texto']} {derecha}".strip()
            else:
                texto = quitar_marca_de_item(derecha)
                if len(texto) >= 6:
                    pendiente = {"indice": indice, "texto": texto, "pagina": pagina}
                    items.append(pendiente)
        indice += 1
    # Un bloque se extiende hasta donde empieza el siguiente rótulo.
    for posicion, rotulo in enumerate(rotulos):
        rotulo["fin"] = rotulos[posicion + 1]["inicio"] - 1 if posicion + 1 < len(rotulos) else ultima
    return rotulos, items


def _categoria_mas_cercana(rotulos: list[dict[str, Any]], indice: int) -> str:
    """Devuelve el rótulo del bloque al que pertenece la línea indicada.

    Las celdas chicas de la tabla se centran, así que el rótulo de la categoría
    puede aparecer antes o después del texto de sus ítems; se elige el más
    cercano en la página.
    """
    if not rotulos:
        return ""
    mejor = min(rotulos, key=lambda rotulo: (abs(rotulo["inicio"] - indice), rotulo["inicio"]))
    return mejor["texto"]


def extraer_requisitos_de_tabla(
    aplanadas: list[tuple[int, str]], repetidas: frozenset[str]
) -> tuple[list[dict[str, Any]], list[str]]:
    """Lee los requisitos de la tabla PERFIL DEL PUESTO / REQUISITOS — DETALLE.

    La columna izquierda nombra la categoría (experiencia, formación, ...) y la
    derecha trae el texto, partido en varias líneas. Cada viñeta de la derecha
    es un requisito y sus líneas de continuación se unen.
    """
    requisitos: list[dict[str, Any]] = []
    indice = 0
    while indice < len(aplanadas):
        if len(requisitos) >= MAXIMO_REQUISITOS:
            break
        _, linea = aplanadas[indice]
        columnas = es_encabezado_de_tabla_de_requisitos(linea)
        if not columnas:
            indice += 1
            continue
        col_izquierda, col_detalle = _columnas_de_la_tabla_de_requisitos(aplanadas, indice, columnas)
        rotulos, items = _filas_de_la_tabla_de_requisitos(
            aplanadas, indice, col_izquierda, col_detalle, repetidas
        )
        for item in items:
            categoria = _categoria_mas_cercana(rotulos, item["indice"])
            if categoria and not es_categoria_de_requisitos(categoria):
                # La tabla cambió de tema: sus ítems no son requisitos.
                continue
            _acumular_requisito(requisitos, categoria, item["texto"], item["pagina"])
            if len(requisitos) >= MAXIMO_REQUISITOS:
                break
        indice = max(
            [indice] + [item["indice"] for item in items] + [rotulo["inicio"] for rotulo in rotulos]
        ) + 1
    avisos: list[str] = []
    if not requisitos:
        avisos.append(
            "No se detectaron requisitos: el documento puede usar otro vocabulario o ser un escaneo de baja calidad."
        )
    return requisitos, avisos


def extraer_requisitos(
    aplanadas: list[tuple[int, str]], repetidas: frozenset[str]
) -> tuple[list[dict[str, Any]], list[str]]:
    """Extrae los requisitos de la tabla del perfil o, si no la hay, de la prosa."""
    requisitos, avisos = extraer_requisitos_de_tabla(aplanadas, repetidas)
    if requisitos:
        return requisitos, avisos
    return extraer_requisitos_de_parrafos(aplanadas, repetidas)


# Una norma citada en la base legal no es la institución que convoca.
PALABRAS_DE_NORMA = re.compile(
    r"^(resolucion|decreto|ley|directiva|opinion|informe|anexo)\b"
)
# Sigla institucional que acompaña al número de la convocatoria: 181-2026-SUTRAN.
PATRON_SIGLA_DE_CONVOCATORIA = re.compile(r"^\s*[-–/]\s*([A-Z][A-Z0-9]{2,}(?:[-/][A-Z0-9]{2,})*)\b")


def es_cita_normativa(linea: str) -> bool:
    """True si la línea cita una norma o un documento y no nombra a la entidad."""
    limpio = linea.strip()
    if not limpio:
        return False
    if limpio[0] in "•-–—":
        return True
    return bool(PALABRAS_DE_NORMA.match(sin_acentos(limpio).lstrip("•-–— ")))


def sigla_de_convocatoria(linea: str, fin: int) -> str | None:
    """Devuelve la sigla institucional que sigue al número de la convocatoria.

    En "PROCESO CAS N° 181-2026-SUTRAN" el nombre de la entidad no está escrito
    en ninguna otra parte de la carátula: se deriva de la propia convocatoria en
    lugar de suponerlo.
    """
    coincidencia = PATRON_SIGLA_DE_CONVOCATORIA.match(linea[fin:])
    if not coincidencia:
        return None
    sigla = coincidencia.group(1)
    if len(sigla) < 3 or sigla.isdigit():
        return None
    return sigla


def entidad_por_posicion(aplanadas: list[tuple[int, str]]) -> dict[str, Any] | None:
    """Si ningún patrón reconoció la entidad, toma la primera línea institucional en mayúsculas."""
    for indice in range(min(len(aplanadas), 25)):
        pagina, linea = aplanadas[indice]
        limpio = linea.strip()
        if not 8 <= len(limpio) <= 110:
            continue
        letras = [caracter for caracter in limpio if caracter.isalpha()]
        if len(letras) < 6:
            continue
        if sum(1 for caracter in letras if caracter.isupper()) / len(letras) < 0.8:
            continue
        palabras = limpio.split()
        if not 2 <= len(palabras) <= 12:
            continue
        if EXCLUIR_ENTIDAD.search(sin_acentos(limpio)):
            continue
        if es_cita_normativa(limpio):
            continue
        if fechas_de_linea(limpio):
            continue
        return {"texto": limpio, "pagina": pagina, "cita": limpio, "inferido": True}
    return None


def extraer_identificacion(aplanadas: list[tuple[int, str]]) -> dict[str, Any]:
    """Busca entidad, número de convocatoria y puesto en las primeras páginas."""
    documento: dict[str, Any] = {"entidad": None, "convocatoria": None, "puesto": None}
    sigla_documento: dict[str, Any] | None = None
    limite = min(len(aplanadas), 120)
    patron_convocatoria = re.compile(
        r"\b(convocatoria|concurso|proceso de seleccion|proceso)\b[^\n]{0,40}?"
        r"(n[°º.]?\s*|nro\.?\s*|numero\s*)?([A-Z0-9][A-Z0-9\-–/]{2,30}\d)",
        re.IGNORECASE,
    )
    patron_puesto = re.compile(
        r"\b(denominacion del (?:puesto|cargo)|nombre del (?:puesto|cargo)|puesto|cargo)\b"
        r"\s*[:\-]\s*(.{4,120})",
        re.IGNORECASE,
    )
    for indice in range(limite):
        pagina, linea = aplanadas[indice]
        limpio = linea.strip()
        if not limpio:
            continue
        normalizada = sin_acentos(limpio)
        if (
            documento["entidad"] is None
            and PATRONES_ENTIDAD.search(normalizada)
            and len(limpio) <= 120
            and not es_cita_normativa(limpio)
        ):
            # En escaneos la línea puede traer basura del logo antes del nombre
            # ("h , A Defensoria"). Se recorta desde donde empieza el nombre.
            inicio_nombre = PATRONES_ENTIDAD.search(normalizada).start()
            texto_entidad = limpio[inicio_nombre:] if 0 < inicio_nombre < len(limpio) else limpio
            texto_entidad = texto_entidad.strip(" .,;:-–—”")
            documento["entidad"] = {
                "texto": texto_entidad or limpio,
                "pagina": pagina,
                "cita": limpio,
            }
        if documento["convocatoria"] is None:
            coincidencia = patron_convocatoria.search(limpio)
            if coincidencia:
                documento["convocatoria"] = {
                    "texto": coincidencia.group(0).strip(),
                    "pagina": pagina,
                    "cita": limpio,
                }
                sigla = sigla_de_convocatoria(limpio, coincidencia.end())
                if sigla and sigla_documento is None:
                    sigla_documento = {"texto": sigla, "pagina": pagina, "cita": limpio, "inferido": True}
        if documento["puesto"] is None:
            coincidencia = patron_puesto.search(limpio)
            if coincidencia:
                documento["puesto"] = {
                    "texto": coincidencia.group(2).strip(" .-–—"),
                    "pagina": pagina,
                    "cita": limpio,
                }
        if all(valor is not None for valor in documento.values()):
            break
    if documento["entidad"] is None:
        # La convocatoria nombra a la institución convocante: es preferible a
        # cualquier línea suelta que parezca institucional.
        documento["entidad"] = sigla_documento or entidad_por_posicion(aplanadas)
    return documento


def extraer_estructura(paginas: list[dict[str, Any]]) -> dict[str, Any]:
    """Devuelve los campos verificables del documento, cada uno con página y cita."""
    aplanadas = lineas_con_pagina(paginas)
    repetidas = textos_repetidos(paginas)
    cronograma, avisos_cronograma = extraer_cronograma(aplanadas, repetidas)
    requisitos, avisos_requisitos = extraer_requisitos(aplanadas, repetidas)
    avisos = avisos_cronograma + avisos_requisitos
    if len(cronograma) >= MAXIMO_ETAPAS_CRONOGRAMA:
        avisos.append(
            f"Se alcanzó el tope de {MAXIMO_ETAPAS_CRONOGRAMA} etapas: el cronograma puede tener más."
        )
    if len(requisitos) >= MAXIMO_REQUISITOS:
        avisos.append(
            f"Se alcanzó el tope de {MAXIMO_REQUISITOS} requisitos: el documento puede tener más."
        )
    for pagina in paginas:
        confianza = pagina.get("confianza_ocr")
        if pagina.get("metodo") == "ocr" and confianza is not None and confianza < 70:
            avisos.append(
                f"Página {pagina['numero']}: confianza de OCR baja ({confianza}%). "
                "Verificar esos datos contra el PDF original."
            )
    return {
        "documento": extraer_identificacion(aplanadas),
        "cronograma": cronograma,
        "requisitos": requisitos,
        "avisos": avisos,
    }


# --------------------------------------------------------------------------- #
# Presentación
# --------------------------------------------------------------------------- #


def imprimir_legible(resultado: dict[str, Any], con_estructura: bool) -> None:
    print(f"Archivo: {resultado['archivo']}")
    print(
        f"Páginas totales: {resultado['paginas_totales']} · leídas: {len(resultado['paginas'])} · "
        f"modo OCR: {resultado['modo_ocr']}"
    )
    print()
    for pagina in resultado["paginas"]:
        detalle = pagina["metodo"]
        if pagina.get("confianza_ocr") is not None:
            detalle += f", confianza {pagina['confianza_ocr']}%"
        if pagina.get("preprocesado"):
            pasos = pagina["preprocesado"]
            if pasos["sesgo_grados"]:
                detalle += f", enderezado {pasos['sesgo_grados']}°"
            if pasos["sellos_removidos"]:
                detalle += ", sellos removidos"
        print(f"--- página {pagina['numero']} ({detalle}) ---")
        if pagina.get("aviso"):
            print(f"[aviso] {pagina['aviso']}")
        print(pagina["texto"] if pagina["texto"] else "[sin texto reconocible]")
        print()
    if con_estructura and resultado.get("estructura"):
        estructura = resultado["estructura"]
        print("=== estructura detectada ===")
        documento = estructura["documento"]
        for campo in ("entidad", "convocatoria", "puesto"):
            dato = documento.get(campo)
            if dato:
                print(f"{campo}: {dato['texto']} (página {dato['pagina']})")
            else:
                print(f"{campo}: no detectado")
        print()
        print(f"cronograma ({len(estructura['cronograma'])} etapa(s)):")
        for etapa in estructura["cronograma"]:
            rango = etapa["inicio"] if etapa["inicio"] == etapa["fin"] else f"{etapa['inicio']} → {etapa['fin']}"
            print(f"  - {etapa['etapa']}: {rango} (página {etapa['pagina']})")
        print()
        print(f"requisitos ({len(estructura['requisitos'])}):")
        for requisito in estructura["requisitos"]:
            print(f"  - [{requisito['categoria']}] {requisito['texto']} (página {requisito['pagina']})")
        if estructura["avisos"]:
            print()
            print("avisos:")
            for aviso in estructura["avisos"]:
                print(f"  - {aviso}")


def escribir_salida(contenido: str, destino: Path) -> None:
    try:
        destino.parent.mkdir(parents=True, exist_ok=True)
        destino.write_text(contenido + "\n", encoding="utf-8")
    except OSError as error:
        raise ErrorUso(f"No se pudo escribir en '{destino}': {error}") from error


# --------------------------------------------------------------------------- #
# Punto de entrada
# --------------------------------------------------------------------------- #


def construir_resultado(args: argparse.Namespace, archivo: Path, avisar: Any) -> dict[str, Any]:
    metadatos = info_pdf(archivo)
    paginas_documento = analizar_paginas(args.paginas, metadatos["paginas"])
    avisar(f"leyendo {len(paginas_documento)} página(s) de {metadatos['paginas']}")
    paginas: list[dict[str, Any]] = []
    for pagina in paginas_documento:
        paginas.append(
            leer_pagina(
                archivo,
                pagina,
                modo_ocr=args.ocr,
                dpi=args.dpi,
                idioma=args.idioma,
                psm=args.psm,
                conservar_sellos=args.conservar_sellos,
                enderezar=not args.sin_preprocesado,
                filtrar=not args.sin_preprocesado,
                avisar=avisar,
            )
        )
    separador = "\n\n"
    resultado: dict[str, Any] = {
        "archivo": str(archivo.resolve()),
        "paginas_totales": metadatos["paginas"],
        "paginas_leidas": paginas_documento,
        "modo_ocr": args.ocr,
        "dpi_ocr": args.dpi,
        "idioma_ocr": args.idioma,
        "paginas": paginas,
        "texto": separador.join(pagina["texto"] for pagina in paginas if pagina["texto"]),
        "estructura": None,
    }
    if args.estructura:
        resultado["estructura"] = extraer_estructura(paginas)
    return resultado


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(
        prog="leer_pdf.py",
        description=(
            "Lee un PDF de convocatoria: texto nativo y, si la página no trae texto, "
            "OCR con preprocesado. Cada campo extraído queda con su página y su cita."
        ),
        epilog=(
            "Códigos de salida: 0 correcto, 1 error de uso, 2 no es PDF o está cifrado, "
            "3 falta una dependencia."
        ),
    )
    parser.add_argument("archivo", help="Ruta del PDF a leer.")
    parser.add_argument("--json", action="store_true", help="Emite todo como JSON.")
    parser.add_argument(
        "--estructura",
        action="store_true",
        help="Extrae cronograma, requisitos e identificación con página y cita textual.",
    )
    parser.add_argument(
        "--ocr",
        choices=("auto", "siempre", "nunca"),
        default="auto",
        help="auto: OCR solo en páginas sin texto útil (por defecto). siempre: fuerza OCR. nunca: solo texto nativo.",
    )
    parser.add_argument(
        "--paginas",
        default=None,
        help="Páginas a leer, por ejemplo 1-3,7. Por defecto, todas.",
    )
    parser.add_argument(
        "--dpi",
        type=int,
        default=DPI_POR_DEFECTO,
        help=f"Resolución del OCR (por defecto {DPI_POR_DEFECTO}).",
    )
    parser.add_argument(
        "--idioma",
        default=IDIOMA_POR_DEFECTO,
        help=f"Idiomas de tesseract separados por + (por defecto {IDIOMA_POR_DEFECTO}).",
    )
    parser.add_argument(
        "--psm",
        type=int,
        default=PSM_POR_DEFECTO,
        help=f"Modo de segmentación de tesseract (por defecto {PSM_POR_DEFECTO}: bloque uniforme, conserva tablas).",
    )
    parser.add_argument(
        "--sin-preprocesado",
        action="store_true",
        help="No endereza ni filtra la imagen antes del OCR; úsalo para depurar un escaneo.",
    )
    parser.add_argument(
        "--conservar-sellos",
        action="store_true",
        help="No elimina la tinta de color (sellos y firmas a color) antes del OCR.",
    )
    parser.add_argument("--salida", default=None, help="Escribe el resultado en este archivo.")
    parser.add_argument(
        "--silencioso",
        action="store_true",
        help="No muestra el progreso por la salida de error.",
    )
    args = parser.parse_args(argv)

    def avisar(mensaje: str) -> None:
        if not args.silencioso:
            print(f"[leer_pdf] {mensaje}", file=sys.stderr)

    if not DPI_MINIMO <= args.dpi <= DPI_MAXIMO:
        print(f"--dpi debe estar entre {DPI_MINIMO} y {DPI_MAXIMO}.", file=sys.stderr)
        return CODIGO_ERROR_USO
    if not 0 <= args.psm <= 13:
        print("--psm debe estar entre 0 y 13.", file=sys.stderr)
        return CODIGO_ERROR_USO

    try:
        archivo = Path(args.archivo).expanduser()
        comprobar_archivo(archivo)
        resultado = construir_resultado(args, archivo, avisar)
        if args.json:
            contenido = json.dumps(resultado, ensure_ascii=False, indent=2)
        else:
            from io import StringIO

            buffer = StringIO()
            salida_estandar = sys.stdout
            sys.stdout = buffer
            try:
                imprimir_legible(resultado, args.estructura)
            finally:
                sys.stdout = salida_estandar
            contenido = buffer.getvalue().rstrip("\n")
        if args.salida:
            escribir_salida(contenido, Path(args.salida).expanduser())
            avisar(f"resultado escrito en {args.salida}")
        else:
            print(contenido)
        return CODIGO_OK
    except ErrorLeerPdf as error:
        print(str(error), file=sys.stderr)
        return error.codigo
    except Exception as error:  # noqa: BLE001 - un CLI no debe escupir un traceback
        print(f"Error inesperado al leer '{args.archivo}': {error}", file=sys.stderr)
        return CODIGO_ERROR_USO


if __name__ == "__main__":
    raise SystemExit(main())
