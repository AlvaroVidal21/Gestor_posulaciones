#!/usr/bin/env python3
"""tests/prueba_leer_pdf.py
Comprueba el lector de PDF del flujo de sector público (S2, S5, S6, S7).

Ejecución:
    python3 tests/prueba_leer_pdf.py

Cubre, siempre a través de la interfaz pública del CLI:
- Lectura de un PDF con capa de texto: no se invoca OCR.
- Lectura de un escaneo sin capa de texto: se aplica OCR y se declara la confianza.
- Preprocesado: el sello de color se elimina y el texto del sello no aparece en la salida.
- Enderezado: un escaneo girado 2,5° se detecta y se corrige.
- Extracción verificable: cronograma, requisitos, entidad, convocatoria y puesto.
- Tablas de cronograma con la columna de fechas angosta y partida en varias líneas.
- Requisitos envueltos en varias líneas físicas: un requisito por unidad lógica.
- Rótulos de grupo en mayúsculas dentro de la tabla de cronograma (T9).
- Encabezado de requisitos con numeral romano y tabla REQUISITOS MINIMOS / PERFIL (T9).
- Entidad tomada de la sigla de la convocatoria y no de una norma citada (T9).
- Invariante de trazabilidad: todo dato extraído trae página y cita textual.
- Errores: archivo inexistente, archivo que no es PDF, rango de páginas inválido y --dpi inválido.
- Escritura con --salida.

No toca archivos del proyecto: genera sus PDF en un directorio temporal.
"""

from __future__ import annotations

import io
import json
import random
import subprocess
import sys
import tempfile
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
LECTOR = ROOT / "job-search" / "leer_pdf.py"

fallos = 0
total = 0


def verificar(etiqueta: str, esperado, obtenido) -> None:
    """Compara lo esperado con lo obtenido y acumula el resultado."""
    global fallos, total
    total += 1
    if esperado == obtenido:
        print(f"  ok   {etiqueta}")
    else:
        fallos += 1
        print(f"  FALLA {etiqueta}\n        esperado: {esperado!r}\n        obtenido: {obtenido!r}")


def verificar_cierto(etiqueta: str, condicion: bool, detalle: str = "") -> None:
    verificar(etiqueta + (f" ({detalle})" if detalle else ""), True, bool(condicion))


# --------------------------------------------------------------------------- #
# Generación de PDF de prueba, sin dependencias externas
# --------------------------------------------------------------------------- #


def _escapar_texto_pdf(texto: str) -> str:
    return texto.replace("\\", r"\\").replace("(", r"\(").replace(")", r"\)")


def _escribir_pdf(objetos: list[bytes], ruta: Path) -> None:
    salida = bytearray(b"%PDF-1.4\n")
    posiciones: list[int] = []
    for numero, cuerpo in enumerate(objetos, start=1):
        posiciones.append(len(salida))
        salida += f"{numero} 0 obj\n".encode() + cuerpo + b"\nendobj\n"
    inicio_xref = len(salida)
    salida += f"xref\n0 {len(objetos) + 1}\n".encode()
    salida += b"0000000000 65535 f \n"
    for posicion in posiciones:
        salida += f"{posicion:010d} 00000 n \n".encode()
    salida += (
        f"trailer\n<< /Size {len(objetos) + 1} /Root 1 0 R >>\n"
        f"startxref\n{inicio_xref}\n%%EOF\n"
    ).encode()
    ruta.write_bytes(bytes(salida))


def pdf_con_texto(lineas: list[str], ruta: Path) -> None:
    """PDF con capa de texto real, para ejercitar la ruta sin OCR."""
    flujo = ["BT", "/F1 11 Tf", "60 780 Td", "15 TL"]
    for linea in lineas:
        flujo.append(f"({_escapar_texto_pdf(linea)}) Tj T*")
    flujo.append("ET")
    datos = "\n".join(flujo).encode("cp1252")
    _escribir_pdf(
        [
            b"<< /Type /Catalog /Pages 2 0 R >>",
            b"<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
            b"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] "
            b"/Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>",
            b"<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>",
            f"<< /Length {len(datos)} >>\nstream\n".encode() + datos + b"\nendstream",
        ],
        ruta,
    )


def _linea_de_tabla(celdas: list[tuple[int, str]]) -> str:
    """Arma una línea con cada texto en su columna, como en una tabla de las bases."""
    linea = ""
    for columna, texto in celdas:
        linea += " " * max(0, columna - len(linea)) + texto
    return linea


def pdf_con_tabla(lineas: list[str], ruta: Path) -> None:
    """PDF de una página con fuente monoespaciada, para conservar las columnas.

    `pdftotext -layout` respeta el diseño de las tablas; con Courier cada
    carácter ocupa el mismo ancho, así que las columnas del PDF de prueba
    coinciden con las del texto extraído, igual que en las bases reales.
    """
    flujo = ["BT", "/F1 9 Tf", "40 800 Td", "11 TL"]
    for linea in lineas:
        flujo.append(f"({_escapar_texto_pdf(linea)}) Tj T*")
    flujo.append("ET")
    datos = "\n".join(flujo).encode("cp1252")
    _escribir_pdf(
        [
            b"<< /Type /Catalog /Pages 2 0 R >>",
            b"<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
            b"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] "
            b"/Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>",
            b"<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>",
            f"<< /Length {len(datos)} >>\nstream\n".encode() + datos + b"\nendstream",
        ],
        ruta,
    )


def pdf_con_imagen(ruta_imagen: Path, ruta_pdf: Path) -> None:
    """PDF de una sola página que solo contiene una imagen: sin capa de texto."""
    from PIL import Image

    imagen = Image.open(ruta_imagen).convert("RGB")
    bufer = io.BytesIO()
    imagen.save(bufer, format="JPEG", quality=92)
    jpeg = bufer.getvalue()
    contenido = b"q 595 0 0 842 0 0 cm /Im1 Do Q"
    _escribir_pdf(
        [
            b"<< /Type /Catalog /Pages 2 0 R >>",
            b"<< /Type /Pages /Kids [3 0 R] /Count 1 >>",
            b"<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] "
            b"/Resources << /XObject << /Im1 4 0 R >> >> /Contents 5 0 R >>",
            (
                f"<< /Type /XObject /Subtype /Image /Width {imagen.width} /Height {imagen.height} "
                f"/ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode "
                f"/Length {len(jpeg)} >>\nstream\n"
            ).encode()
            + jpeg
            + b"\nendstream",
            f"<< /Length {len(contenido)} >>\nstream\n".encode() + contenido + b"\nendstream",
        ],
        ruta_pdf,
    )


RUTAS_FUENTE = (
    "/usr/share/fonts/liberation-sans-fonts/{estilo}.ttf",
    "/usr/share/fonts/google-carlito-fonts/{estilo}.ttf",
    "/usr/share/fonts/adwaita-sans-fonts/{estilo}.ttf",
)


def cargar_fuente(negrita: bool, tamano: int):
    """Carga una fuente del sistema; sin ella el OCR de prueba no tendría sentido."""
    from PIL import ImageFont

    estilo = "Bold" if negrita else "Regular"
    for plantilla in RUTAS_FUENTE:
        candidata = Path(plantilla.format(estilo=estilo))
        if candidata.exists():
            return ImageFont.truetype(str(candidata), tamano)
    try:
        return ImageFont.load_default(size=tamano)
    except TypeError as error:  # Pillow antiguo sin tamaño
        raise SystemExit(
            "No hay una fuente TrueType disponible para generar los escaneos de prueba."
        ) from error


def generar_escaneo(ruta: Path, lineas: list[tuple[str, str]], giro: float, con_sello: bool) -> None:
    """Dibuja un escaneo sintético: papel sucio, texto, sello de color y giro opcional."""
    from PIL import Image, ImageDraw

    ancho, alto = 1240, 1754
    negrita = cargar_fuente(True, 34)
    cuerpo = cargar_fuente(False, 28)
    lienzo = Image.new("RGB", (ancho, alto), (250, 249, 242))
    dibujo = ImageDraw.Draw(lienzo)
    alto_actual = 90
    for texto, estilo in lineas:
        dibujo.text((70, alto_actual), texto, font=negrita if estilo == "titulo" else cuerpo, fill=(18, 18, 18))
        alto_actual += 62 if estilo == "titulo" else 58
    azar = random.Random(7)
    for _ in range(2200):
        dibujo.point((azar.randrange(ancho), azar.randrange(alto)), fill=(203, 203, 203))
    if con_sello:
        sello = Image.new("RGBA", (430, 150), (0, 0, 0, 0))
        dibujante_sello = ImageDraw.Draw(sello)
        dibujante_sello.rectangle([0, 0, 429, 149], outline=(198, 28, 28, 255), width=6)
        dibujante_sello.text((18, 50), "RECIBIDO 12/05/2026", font=negrita, fill=(198, 28, 28, 255))
        sello = sello.rotate(-6, expand=True, resample=Image.BICUBIC)
        lienzo.paste(sello, (600, 300), sello)
    if giro:
        lienzo = lienzo.rotate(giro, resample=Image.BICUBIC, fillcolor=(250, 249, 242))
    lienzo.save(ruta)


# --------------------------------------------------------------------------- #
# Ejecución del CLI
# --------------------------------------------------------------------------- #


def ejecutar(*argumentos: str) -> subprocess.CompletedProcess:
    return subprocess.run(
        [sys.executable, str(LECTOR), *argumentos],
        capture_output=True,
        text=True,
        timeout=300,
    )


def ejecutar_json(*argumentos: str) -> tuple[subprocess.CompletedProcess, dict | None]:
    resultado = ejecutar(*argumentos, "--json", "--silencioso")
    datos = None
    if resultado.returncode == 0 and resultado.stdout.strip():
        try:
            datos = json.loads(resultado.stdout)
        except json.JSONDecodeError:
            datos = None
    return resultado, datos


def datos_completos(estructura: dict) -> bool:
    """Invariante: cada dato extraído trae página y cita textual no vacía."""
    candidatos: list[dict] = []
    candidatos.extend(estructura["cronograma"])
    candidatos.extend(estructura["requisitos"])
    for valor in estructura["documento"].values():
        if valor:
            candidatos.append(valor)
    if not candidatos:
        return False
    return all(
        isinstance(dato.get("pagina"), int)
        and dato["pagina"] >= 1
        and isinstance(dato.get("cita"), str)
        and dato["cita"].strip()
        for dato in candidatos
    )


def main() -> int:
    if not LECTOR.exists():
        print(f"No se encontró el lector: {LECTOR}", file=sys.stderr)
        return 1

    with tempfile.TemporaryDirectory(prefix="prueba-leer-pdf-") as temporal:
        carpeta = Path(temporal)
        texto_pdf = carpeta / "con-texto.pdf"
        escaneo_pdf = carpeta / "escaneado.pdf"
        torcido_pdf = carpeta / "torcido.pdf"
        tabla_pdf = carpeta / "tabla-cronograma.pdf"
        requisitos_pdf = carpeta / "requisitos-envolventes.pdf"
        tabla_requisitos_pdf = carpeta / "tabla-requisitos.pdf"
        grupo_cronograma_pdf = carpeta / "cronograma-con-rotulo-de-grupo.pdf"
        perfil_numerado_pdf = carpeta / "perfil-con-numeral.pdf"
        numerales_pdf = carpeta / "encabezados-con-numeral.pdf"
        entidad_sigla_pdf = carpeta / "entidad-por-sigla.pdf"
        entidad_y_sigla_pdf = carpeta / "entidad-y-sigla.pdf"

        print("Generando PDF de prueba...")
        pdf_con_texto(
            [
                "MUNICIPALIDAD PROVINCIAL DE LIMA",
                "CONVOCATORIA CAS N 012-2026",
                "CRONOGRAMA DEL PROCESO",
                "Inscripcion de postulantes     Del 02 al 06 de marzo de 2026",
                "Evaluacion de expedientes      10 de marzo de 2026",
                "REQUISITOS",
                "Formacion academica: titulo profesional de Ingenieria de Sistemas",
                "Experiencia general: dos (02) anos en el sector publico",
            ],
            texto_pdf,
        )
        generar_escaneo(
            carpeta / "escaneo.png",
            [
                ("SERVICIO NACIONAL DE CAPACITACION", "titulo"),
                ("CONVOCATORIA N 004-2026", "titulo"),
                ("CRONOGRAMA", "titulo"),
                ("Inscripcion: del 12 al 16 de mayo de 2026", "cuerpo"),
                ("Evaluacion: 22 de mayo de 2026", "cuerpo"),
                ("REQUISITOS", "titulo"),
                ("Experiencia minima de un ano en analisis de datos", "cuerpo"),
            ],
            giro=0.0,
            con_sello=True,
        )
        pdf_con_imagen(carpeta / "escaneo.png", escaneo_pdf)
        generar_escaneo(
            carpeta / "torcido.png",
            [
                ("MINISTERIO DE EDUCACION", "titulo"),
                ("PROCESO DE SELECCION N 027-2026", "titulo"),
                ("CARGO: Analista de Datos", "cuerpo"),
                ("CRONOGRAMA", "titulo"),
                ("Postulacion: del 03 al 07 de agosto de 2026", "cuerpo"),
                ("Entrevista: 14 de agosto de 2026", "cuerpo"),
            ],
            giro=2.5,
            con_sello=False,
        )
        pdf_con_imagen(carpeta / "torcido.png", torcido_pdf)

        # Tabla de cronograma como las de las bases reales: columna de fechas
        # angosta, partida en varias líneas, más una columna de numeración.
        pdf_con_tabla(
            [
                "MUNICIPALIDAD PROVINCIAL DE CORONGO",
                "2. CRONOGRAMA Y ETAPAS DEL PROCESO",
                "",
                _linea_de_tabla([(9, "ETAPAS DEL PROCESO"), (50, "CRONOGRAMA"), (70, "AREA RESPONSABLE")]),
                _linea_de_tabla(
                    [(3, "Aprobación de la Convocatoria"), (50, "14 de marzo de 2025"), (70, "Comisión de selección")]
                ),
                _linea_de_tabla([(5, "Publicación del proceso en el aplicativo"), (50, "Del 18")]),
                _linea_de_tabla([(5, "para el registro y difusión de las ofertas"), (50, "de")]),
                _linea_de_tabla([(2, "1")]),
                _linea_de_tabla([(50, "marzo")]),
                _linea_de_tabla([(50, "al 31")]),
                _linea_de_tabla([(50, "de")]),
                _linea_de_tabla([(50, "marzo")]),
                _linea_de_tabla([(50, "de")]),
                _linea_de_tabla([(50, "2025")]),
                _linea_de_tabla([(2, "2   Inscripción del postulante mediante"), (50, "27,28 y")]),
                _linea_de_tabla([(5, "el formulario de inscripción"), (50, "31 de")]),
                _linea_de_tabla([(50, "marzo")]),
                _linea_de_tabla([(50, "de")]),
                _linea_de_tabla([(50, "2025")]),
            ],
            tabla_pdf,
        )
        # Requisitos en prosa: un requisito envuelto en tres líneas físicas.
        pdf_con_tabla(
            [
                "SERVICIO NACIONAL DE CAPACITACION",
                "REQUISITOS",
                "• Las prácticas preprofesionales no menor de tres",
                "  meses o hasta cuando se adquiera la condición de",
                "  Egresado.",
                "• Las prácticas profesionales por un máximo de",
                "  veinticuatro meses.",
            ],
            requisitos_pdf,
        )
        # Tabla de requisitos: rótulo de categoría a la izquierda y detalle a la
        # derecha, con el rótulo del encabezado centrado sobre su columna.
        pdf_con_tabla(
            [
                "SERVICIO NACIONAL DE CAPACITACION",
                _linea_de_tabla([(0, "REQUISITOS"), (40, "DETALLE")]),
                _linea_de_tabla([(0, "Experiencia:"), (30, "a. Experiencia general: Dieciocho (18) meses.")]),
                _linea_de_tabla([(30, "b. Experiencia específica: Un (01) año en el")]),
                _linea_de_tabla([(30, "sector público.")]),
                _linea_de_tabla([(0, "Competencias"), (30, "- Capacidad de trabajo en equipo.")]),
                _linea_de_tabla([(30, "- Compromiso y responsabilidad.")]),
                "CARACTERISTICAS DEL PUESTO",
                _linea_de_tabla([(0, "Funciones"), (30, "- Realizar el patrullaje preventivo.")]),
            ],
            tabla_requisitos_pdf,
        )

        # Tabla de cronograma con un rótulo de grupo en mayúsculas dentro del
        # cuerpo, como las bases de SUTRAN: el rótulo separa tramos de la misma
        # tabla y no la termina. Además, la columna de fechas se corre a la
        # izquierda en el tramo final, como en la página 3 del documento real.
        pdf_con_tabla(
            [
                "SUTRAN",
                "V. CRONOGRAMA Y ETAPAS DEL PROCESO:",
                _linea_de_tabla([(0, "ETAPAS DEL PROCESO"), (60, "CRONOGRAMA"), (78, "RESPONSABLE")]),
                _linea_de_tabla([(8, "Registro del proceso en el aplicativo"), (60, "10/07/2026")]),
                "",
                _linea_de_tabla([(0, "CONVOCATORIA")]),
                "",
                _linea_de_tabla([(0, "Publicación de la convocatoria en el portal institucional")]),
                _linea_de_tabla([(60, "13/07/2026")]),
                "",
                _linea_de_tabla([(0, "SELECCIÓN")]),
                "",
                _linea_de_tabla([(8, "Evaluación de expedientes")]),
                _linea_de_tabla([(52, "Del 20 al 24 de abril de 2026")]),
            ],
            grupo_cronograma_pdf,
        )
        # Perfil del puesto con numeral romano y la tabla REQUISITOS MINIMOS /
        # PERFIL — DETALLE, la misma forma que ya se sabe leer sin numeral.
        pdf_con_tabla(
            [
                "SUTRAN",
                "II. PERFIL DEL PUESTO",
                _linea_de_tabla([(0, "REQUISITOS MINIMOS / PERFIL"), (40, "DETALLE")]),
                _linea_de_tabla([(0, "Formacion academica"), (40, "• Grado de bachiller universitario.")]),
                _linea_de_tabla([(0, "Experiencia"), (40, "• Experiencia general de dos (02) años.")]),
                _linea_de_tabla([(40, "• Experiencia especifica de un (01) año.")]),
                _linea_de_tabla([(0, "Competencias"), (40, "• Trabajo en equipo y adaptabilidad.")]),
            ],
            perfil_numerado_pdf,
        )
        # El numeral corto de una sección en prosa tampoco debe impedir que se
        # reconozca el encabezado de requisitos (I., II., III., IV., V.).
        pdf_con_texto(
            [
                "SUTRAN",
                "I. PERFIL DEL PUESTO",
                "- Requisito de formacion del numeral uno",
                "II. PERFIL DEL PUESTO",
                "- Requisito de experiencia del numeral dos",
                "III. PERFIL DEL PUESTO",
                "- Requisito de conocimiento del numeral tres",
                "IV. PERFIL DEL PUESTO",
                "- Requisito de competencia del numeral cuatro",
                "V. PERFIL DEL PUESTO",
                "- Requisito de capacitacion del numeral cinco",
            ],
            numerales_pdf,
        )
        # La institución solo se nombra en la convocatoria; la página cita una
        # norma con la palabra "servir", que no es la entidad convocante.
        pdf_con_texto(
            [
                "CONVOCATORIA PARA LA CONTRATACION ADMINISTRATIVA DE SERVICIOS",
                "PROCESO CAS N° 181-2026-SUTRAN",
                "CONTRATAR A UN/A (1) AUXILIAR ADMINISTRATIVO",
                "BASE LEGAL:",
                "• Resolución de Presidencia Ejecutiva N.º 107-2011-SERVIR/PE y sus modificatorias.",
                "• Ley N.° 31396, que reconoce las prácticas preprofesionales.",
            ],
            entidad_sigla_pdf,
        )
        # Cuando la institución sí está escrita, la sigla de la convocatoria no
        # la reemplaza: se conserva el comportamiento anterior.
        pdf_con_texto(
            [
                "MUNICIPALIDAD PROVINCIAL DE CORONGO",
                "PROCESO CAS N° 012-2026-MPC",
                "• Resolución de Alcaldía N.º 107-2011-MPC.",
            ],
            entidad_y_sigla_pdf,
        )
        # Muchos requisitos: el tope de la sección no debe truncar en silencio.
        muchos_requisitos_pdf = carpeta / "muchos-requisitos.pdf"
        pdf_con_texto(
            ["MINISTERIO DE EDUCACION", "REQUISITOS"]
            + [f"- Requisito numero {numero} del proceso" for numero in range(1, 46)],
            muchos_requisitos_pdf,
        )

        print("\n1. PDF con capa de texto: no se invoca OCR (S5)")
        resultado, datos = ejecutar_json(str(texto_pdf), "--estructura")
        verificar("código de salida", 0, resultado.returncode)
        verificar_cierto("devuelve JSON válido", datos is not None)
        if datos:
            pagina = datos["paginas"][0]
            verificar("método de lectura de la página", "texto", pagina["metodo"])
            verificar("confianza de OCR ausente cuando no hubo OCR", None, pagina["confianza_ocr"])
            verificar("preprocesado ausente cuando no hubo OCR", None, pagina["preprocesado"])
            verificar_cierto("conserva el texto nativo", "MUNICIPALIDAD PROVINCIAL DE LIMA" in pagina["texto"])
            estructura = datos["estructura"]
            verificar("etapas de cronograma detectadas", 2, len(estructura["cronograma"]))
            verificar("rango de fechas del cronograma", ("2026-03-02", "2026-03-06"),
                      (estructura["cronograma"][0]["inicio"], estructura["cronograma"][0]["fin"]))
            verificar("fecha única del cronograma", ("2026-03-10", "2026-03-10"),
                      (estructura["cronograma"][1]["inicio"], estructura["cronograma"][1]["fin"]))
            verificar("nombre de la primera etapa", "Inscripcion de postulantes",
                      estructura["cronograma"][0]["etapa"])
            verificar("requisitos detectados", 2, len(estructura["requisitos"]))
            verificar("entidad detectada", "MUNICIPALIDAD PROVINCIAL DE LIMA",
                      estructura["documento"]["entidad"]["texto"])
            verificar("página de la entidad", 1, estructura["documento"]["entidad"]["pagina"])

        print("\n2. Escaneo sin capa de texto: OCR de respaldo (S2, S5, S6)")
        resultado, datos = ejecutar_json(str(escaneo_pdf), "--estructura")
        verificar("código de salida", 0, resultado.returncode)
        if datos:
            pagina = datos["paginas"][0]
            verificar("método de lectura de la página", "ocr", pagina["metodo"])
            verificar_cierto("declara confianza del OCR",
                             pagina["confianza_ocr"] is not None and pagina["confianza_ocr"] > 80,
                             f"confianza={pagina['confianza_ocr']}")
            verificar("registra que quitó sellos", True, pagina["preprocesado"]["sellos_removidos"])
            verificar("detecta que el escaneo está derecho", 0.0, pagina["preprocesado"]["sesgo_grados"])
            verificar_cierto("lee el texto del escaneo",
                             "SERVICIO NACIONAL DE CAPACITACION" in pagina["texto"])
            verificar_cierto("el texto del sello rojo no aparece en la salida",
                             "RECIBIDO" not in pagina["texto"])
            estructura = datos["estructura"]
            verificar("entidad detectada en el escaneo", "SERVICIO NACIONAL DE CAPACITACION",
                      estructura["documento"]["entidad"]["texto"])
            verificar("rango de fechas leído por OCR", ("2026-05-12", "2026-05-16"),
                      (estructura["cronograma"][0]["inicio"], estructura["cronograma"][0]["fin"]))
            verificar("un requisito detectado", 1, len(estructura["requisitos"]))
            verificar_cierto("los requisitos no se contaminan con el nombre del organismo",
                             all("SERVICIO" not in requisito["texto"]
                                 for requisito in estructura["requisitos"]))
            verificar_cierto("todo dato extraído trae página y cita (S7)",
                             datos_completos(estructura))

        print("\n3. Escaneo girado 2,5°: el preprocesado lo endereza (S6)")
        resultado, datos = ejecutar_json(str(torcido_pdf), "--estructura")
        verificar("código de salida", 0, resultado.returncode)
        if datos:
            sesgo = datos["paginas"][0]["preprocesado"]["sesgo_grados"]
            verificar_cierto("detecta el sesgo del escaneo", sesgo != 0, f"sesgo={sesgo}°")
            verificar_cierto("el sesgo detectado ronda los 2,5°", abs(abs(sesgo) - 2.5) <= 0.5,
                            f"sesgo={sesgo}°")
            estructura = datos["estructura"]
            verificar("entidad detectada en el escaneo torcido", "MINISTERIO DE EDUCACION",
                      estructura["documento"]["entidad"]["texto"])
            verificar("puesto detectado", "Analista de Datos",
                      estructura["documento"]["puesto"]["texto"])
            verificar("rango de fechas leído tras enderezar", ("2026-08-03", "2026-08-07"),
                      (estructura["cronograma"][0]["inicio"], estructura["cronograma"][0]["fin"]))
            verificar_cierto("todo dato extraído trae página y cita (S7)",
                             datos_completos(estructura))

        print("\n4. --ocr nunca deja constancia y no inventa texto")
        resultado, datos = ejecutar_json(str(escaneo_pdf), "--ocr", "nunca")
        verificar("código de salida", 0, resultado.returncode)
        if datos:
            pagina = datos["paginas"][0]
            verificar("método declarado", "texto", pagina["metodo"])
            verificar("texto vacío", "", pagina["texto"])
            verificar_cierto("deja un aviso explícito", bool(pagina.get("aviso")))

        print("\n5. Selección de páginas")
        resultado, datos = ejecutar_json(str(texto_pdf), "--paginas", "1")
        verificar("lee la página pedida", [1], datos["paginas_leidas"] if datos else None)
        resultado = ejecutar(str(texto_pdf), "--paginas", "9")
        verificar("página fuera del documento", 1, resultado.returncode)
        verificar_cierto("explica el rango válido", "fuera del documento" in resultado.stderr)
        resultado = ejecutar(str(texto_pdf), "--dpi", "10")
        verificar("dpi fuera de rango", 1, resultado.returncode)

        print("\n6. Errores de entrada")
        resultado = ejecutar(str(carpeta / "no-existe.pdf"))
        verificar("archivo inexistente", 1, resultado.returncode)
        verificar_cierto("avisa que no existe", "No existe" in resultado.stderr)
        no_pdf = carpeta / "no-es-pdf.txt"
        no_pdf.write_text("esto no es un PDF\n", encoding="utf-8")
        resultado = ejecutar(str(no_pdf))
        verificar("archivo que no es PDF", 2, resultado.returncode)
        verificar_cierto("explica que no es PDF", "no es un PDF" in resultado.stderr)

        print("\n7. Escritura con --salida")
        destino = carpeta / "resultado.json"
        resultado = ejecutar(str(texto_pdf), "--json", "--salida", str(destino), "--silencioso")
        verificar("código de salida", 0, resultado.returncode)
        verificar_cierto("el archivo se escribió", destino.exists())
        if destino.exists():
            escrito = json.loads(destino.read_text(encoding="utf-8"))
            verificar("el archivo contiene el resultado", str(texto_pdf), escrito["archivo"])
            verificar("no imprime el JSON en pantalla cuando escribe archivo", "", resultado.stdout.strip())

        print("\n8. Cronograma en tabla con la columna de fechas partida (T7)")
        resultado, datos = ejecutar_json(str(tabla_pdf), "--estructura")
        verificar("código de salida", 0, resultado.returncode)
        if datos:
            estructura = datos["estructura"]
            etapas = estructura["cronograma"]
            verificar("una etapa por fila de la tabla, no por línea física", 3, len(etapas))
            verificar("número de la fila como etapa", False, any(etapa["etapa"].strip() in ("1", "2") for etapa in etapas))
            if len(etapas) == 3:
                verificar("nombre de la primera etapa", "Aprobación de la Convocatoria", etapas[0]["etapa"])
                verificar("fecha de la primera etapa", ("2025-03-14", "2025-03-14"),
                          (etapas[0]["inicio"], etapas[0]["fin"]))
                verificar("rango partido en la columna angosta", ("2025-03-18", "2025-03-31"),
                          (etapas[1]["inicio"], etapas[1]["fin"]))
                verificar_cierto("la etapa del rango se reconstruyó entera",
                                 etapas[1]["etapa"].startswith("Publicación del proceso en el aplicativo")
                                 and "ofertas" in etapas[1]["etapa"],
                                 etapas[1]["etapa"])
                verificar_cierto("el número de fila no entra en el nombre de la etapa",
                                 not etapas[1]["etapa"].startswith("1 ")
                                 and not etapas[2]["etapa"].startswith("2 "),
                                 etapas[2]["etapa"])
                verificar("lista de días como rango de un mes", ("2025-03-27", "2025-03-31"),
                          (etapas[2]["inicio"], etapas[2]["fin"]))
                verificar("página de la etapa", 1, etapas[0]["pagina"])
                verificar_cierto("la cita reconstruye el texto de la celda",
                                 etapas[0]["cita"].startswith("Aprobación de la Convocatoria")
                                 and "14 de marzo de 2025" in etapas[0]["cita"],
                                 etapas[0]["cita"])
            verificar_cierto("todo dato extraído trae página y cita (S7)", datos_completos(estructura))

        print("\n9. Requisitos envueltos: un requisito por unidad lógica (T7)")
        resultado, datos = ejecutar_json(str(requisitos_pdf), "--estructura")
        verificar("código de salida", 0, resultado.returncode)
        if datos:
            estructura = datos["estructura"]
            requisitos = estructura["requisitos"]
            verificar("un requisito por viñeta y no por línea física", 2, len(requisitos))
            if len(requisitos) == 2:
                verificar(
                    "las tres líneas se unieron en un requisito",
                    "Las prácticas preprofesionales no menor de tres meses o hasta cuando se adquiera la condición de Egresado.",
                    requisitos[0]["texto"],
                )
                verificar("la viñeta no queda en el texto guardado", False, requisitos[0]["texto"].startswith("•"))
                verificar("cita igual al texto reconstruido", requisitos[0]["texto"], requisitos[0]["cita"])
                verificar("segundo requisito", "Las prácticas profesionales por un máximo de veinticuatro meses.",
                          requisitos[1]["texto"])
                verificar("página del requisito", 1, requisitos[0]["pagina"])
            verificar_cierto("todo dato extraído trae página y cita (S7)", datos_completos(estructura))

        print("\n10. Requisitos en tabla: una viñeta de la columna DETALLE por requisito (T7)")
        resultado, datos = ejecutar_json(str(tabla_requisitos_pdf), "--estructura")
        verificar("código de salida", 0, resultado.returncode)
        if datos:
            estructura = datos["estructura"]
            requisitos = estructura["requisitos"]
            verificar("una viñeta por requisito", 4, len(requisitos))
            if len(requisitos) == 4:
                verificar("experiencia general", "Experiencia general: Dieciocho (18) meses.", requisitos[0]["texto"])
                verificar(
                    "experiencia específica partida en dos líneas",
                    "Experiencia específica: Un (01) año en el sector público.",
                    requisitos[1]["texto"],
                )
                verificar("categoría del bloque de experiencia", "experiencia", requisitos[1]["categoria"])
                verificar("competencia del bloque siguiente", "competencia", requisitos[2]["categoria"])
            verificar_cierto("las funciones no se toman como requisitos",
                             all("patrullaje" not in requisito["texto"] for requisito in requisitos))
            verificar_cierto("todo dato extraído trae página y cita (S7)", datos_completos(estructura))

        print("\n11. Muchos requisitos: el tope no trunca en silencio (T7)")
        resultado, datos = ejecutar_json(str(muchos_requisitos_pdf), "--estructura")
        verificar("código de salida", 0, resultado.returncode)
        if datos:
            estructura = datos["estructura"]
            verificar("devuelve los 45 requisitos del documento", 45, len(estructura["requisitos"]))
            verificar_cierto(
                "no avisa de truncamiento porque no truncó",
                not any("tope" in aviso for aviso in estructura["avisos"]),
                str(estructura["avisos"]),
            )

        print("\n12. Cronograma: los rótulos de grupo en mayúsculas no cortan la tabla (T9)")
        resultado, datos = ejecutar_json(str(grupo_cronograma_pdf), "--estructura")
        verificar("código de salida", 0, resultado.returncode)
        if datos:
            estructura = datos["estructura"]
            etapas = estructura["cronograma"]
            verificar("una etapa por fila con fecha, incluidas las que siguen al rótulo", 3, len(etapas))
            if len(etapas) == 3:
                verificar(
                    "la fila anterior al rótulo conserva su fecha",
                    ("2026-07-10", "2026-07-10", 1),
                    (etapas[0]["inicio"], etapas[0]["fin"], etapas[0]["pagina"]),
                )
                verificar(
                    "la fila que sigue al rótulo CONVOCATORIA es una etapa",
                    ("Publicación de la convocatoria en el portal institucional", "2026-07-13", "2026-07-13"),
                    (etapas[1]["etapa"], etapas[1]["inicio"], etapas[1]["fin"]),
                )
                verificar(
                    "la fila que sigue al rótulo SELECCIÓN es una etapa",
                    ("Evaluación de expedientes", "2026-04-20", "2026-04-24"),
                    (etapas[2]["etapa"], etapas[2]["inicio"], etapas[2]["fin"]),
                )
            verificar_cierto(
                "ningún rótulo de grupo se toma como etapa",
                all("CONVOCATORIA" not in etapa["etapa"] and "SELECCIÓN" not in etapa["etapa"] for etapa in etapas),
                str([etapa["etapa"] for etapa in etapas]),
            )
            verificar_cierto("todo dato extraído trae página y cita (S7)", datos_completos(estructura))

        print("\n13. Requisitos con numeral romano en el encabezado (T9)")
        resultado, datos = ejecutar_json(str(perfil_numerado_pdf), "--estructura")
        verificar("código de salida", 0, resultado.returncode)
        if datos:
            estructura = datos["estructura"]
            requisitos = estructura["requisitos"]
            verificar("lee los ítems de la tabla bajo II. PERFIL DEL PUESTO", 4, len(requisitos))
            if len(requisitos) == 4:
                verificar("primer ítem del detalle", "Grado de bachiller universitario.", requisitos[0]["texto"])
                verificar("categoría de formación", "formacion", requisitos[0]["categoria"])
                verificar("categoría de experiencia", "experiencia", requisitos[1]["categoria"])
                verificar("segundo ítem de experiencia", "Experiencia especifica de un (01) año.", requisitos[2]["texto"])
                verificar("página del requisito", 1, requisitos[0]["pagina"])
            verificar_cierto("todo dato extraído trae página y cita (S7)", datos_completos(estructura))
        resultado, datos = ejecutar_json(str(numerales_pdf), "--estructura")
        verificar("código de salida del documento con numerales", 0, resultado.returncode)
        if datos:
            requisitos = datos["estructura"]["requisitos"]
            verificar("un requisito por cada numeral I. a V.", 5, len(requisitos))
            verificar(
                "el numeral no queda en el texto del requisito",
                [
                    "Requisito de formacion del numeral uno",
                    "Requisito de experiencia del numeral dos",
                    "Requisito de conocimiento del numeral tres",
                    "Requisito de competencia del numeral cuatro",
                    "Requisito de capacitacion del numeral cinco",
                ],
                [requisito["texto"] for requisito in requisitos],
            )

        print("\n14. Entidad: se descarta la norma citada y se usa la sigla de la convocatoria (T9)")
        resultado, datos = ejecutar_json(str(entidad_sigla_pdf), "--estructura")
        verificar("código de salida", 0, resultado.returncode)
        if datos:
            estructura = datos["estructura"]
            entidad = estructura["documento"]["entidad"]
            verificar("entidad tomada de la convocatoria", "SUTRAN", entidad["texto"] if entidad else None)
            verificar("página de la entidad", 1, entidad["pagina"] if entidad else None)
            verificar_cierto(
                "la entidad no es la resolución citada",
                entidad is not None and "107-2011" not in entidad["texto"] and "Resolución" not in entidad["cita"],
                str(entidad),
            )
            verificar(
                "la cita de la entidad es la línea de la convocatoria",
                "PROCESO CAS N° 181-2026-SUTRAN",
                entidad["cita"] if entidad else None,
            )
            verificar(
                "convocatoria detectada",
                "PROCESO CAS N° 181-2026",
                estructura["documento"]["convocatoria"]["texto"],
            )
        resultado, datos = ejecutar_json(str(entidad_y_sigla_pdf), "--estructura")
        verificar("código de salida con entidad escrita", 0, resultado.returncode)
        if datos:
            verificar(
                "la institución escrita sigue ganando sobre la sigla",
                "MUNICIPALIDAD PROVINCIAL DE CORONGO",
                datos["estructura"]["documento"]["entidad"]["texto"],
            )

        print("\n12. Escaneo sin tabla: rótulos de grupo y ruido de logo")
        cronograma_suelto = carpeta / "cronograma-sin-tabla.pdf"
        pdf_con_texto(
            [
                "h , A Defensoria del Pueblo",
                "CONVOCATORIA CAS N 045-2026",
                "4. CRONOGRAMA Y ETAPAS DEL PROCESO",
                "RECLUTAMIENTO",
                "Inscripcion de postulantes 10/02/2026",
                "EVALUACION Y ELECCION",
                "Evaluacion de fichas 12/02/2026",
            ],
            cronograma_suelto,
        )
        resultado, datos = ejecutar_json(str(cronograma_suelto), "--estructura")
        verificar("código de salida", 0, resultado.returncode)
        if datos:
            estructura = datos["estructura"]
            verificar("un rótulo de grupo en mayúsculas no corta el cronograma",
                      2, len(estructura["cronograma"]))
            if len(estructura["cronograma"]) == 2:
                verificar("etapa anterior al rótulo", "2026-02-10",
                          estructura["cronograma"][0]["inicio"])
                verificar("etapa posterior al rótulo", "2026-02-12",
                          estructura["cronograma"][1]["inicio"])
            entidad = estructura["documento"]["entidad"]
            verificar("la entidad no arrastra el ruido del logo", "Defensoria del Pueblo",
                      entidad["texto"] if entidad else None)

    print()
    if fallos:
        print(f"{fallos} de {total} comprobaciones fallaron.")
        return 1
    print(f"{total} comprobaciones correctas.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
