#!/usr/bin/env python3
"""tests/prueba_about_generador.py
Pruebas del generador del about de empresa (T3 de
odd/tasks/about-empresas.md; S2, S3, S5, S7).

Ejecución:
    python3 -m unittest tests/prueba_about_generador.py
    python3 tests/prueba_about_generador.py

Trabaja sobre bases SQLite temporales y nunca llama a la IA real: el puerto de
OpenCode se sustituye por dobles de prueba. El puente PHP sí se ejecuta, pero
siempre con GESTOR_DB apuntando a la base temporal.
"""

from __future__ import annotations

import importlib.util
import json
import sqlite3
import subprocess
import tempfile
import unittest
from pathlib import Path
from unittest import mock

RAIZ = Path(__file__).resolve().parent.parent
ESQUEMA = RAIZ / "database" / "schema.sql"
GENERADOR = RAIZ / "scripts" / "generar_about.py"
PUENTE = RAIZ / "scripts" / "guardar_about.php"


def cargar_generador():
    """Carga scripts/generar_about.py sin exigir que sea un paquete."""
    especificacion = importlib.util.spec_from_file_location(
        "generar_about_prueba", GENERADOR
    )
    modulo = importlib.util.module_from_spec(especificacion)
    especificacion.loader.exec_module(modulo)
    return modulo


def crear_base(ruta: Path) -> None:
    """Crea una base temporal con el esquema real y una postulación Ideal."""
    conexion = sqlite3.connect(ruta)
    conexion.executescript(ESQUEMA.read_text(encoding="utf-8"))
    conexion.execute(
        """
        INSERT INTO postulaciones
            (id, empresa, puesto, plataforma, url_oferta, fecha_postulacion,
             fecha_ultima_actualizacion, estado, prioridad, notas)
        VALUES (1, 'Banco de Crédito', 'Analista de riesgos', 'LinkedIn',
                'https://example.com/oferta', '2026-11-01 09:00',
                '2026-11-20 10:30', 'Postulado', 'Ideal', 'Dos entrevistas.')
        """
    )
    conexion.commit()
    conexion.close()


def puente(solicitud: dict, base: Path) -> dict:
    """Ejecuta scripts/guardar_about.php contra la base temporal."""
    proceso = subprocess.run(
        ["php", str(PUENTE)],
        input=json.dumps(solicitud, ensure_ascii=False),
        capture_output=True,
        text=True,
        env={"GESTOR_DB": str(base), "PATH": "/usr/bin:/bin"},
        timeout=120,
    )
    if proceso.returncode != 0:
        raise AssertionError(f"el puente falló: {proceso.stderr}")
    return json.loads(proceso.stdout)


def fila_about(base: Path, id_about: int) -> dict:
    conexion = sqlite3.connect(base)
    conexion.row_factory = sqlite3.Row
    try:
        return dict(
            conexion.execute(
                "SELECT * FROM empresas_about WHERE id = ?", (id_about,)
            ).fetchone()
        )
    finally:
        conexion.close()


class PruebaAboutGenerador(unittest.TestCase):
    @classmethod
    def setUpClass(cls) -> None:
        cls.generador = cargar_generador()

    def setUp(self) -> None:
        self.directorio = tempfile.TemporaryDirectory(prefix="about-generador-")
        self.base = Path(self.directorio.name) / "about.sqlite"
        crear_base(self.base)

    def tearDown(self) -> None:
        self.directorio.cleanup()

    # ─── Lectura de la respuesta de OpenCode ─────────────────────────────
    def test_extraer_texto_ndjson(self) -> None:
        salida = "\n".join(
            [
                '{"type":"step_start","part":{"id":"1"}}',
                '{"type":"text","part":{"text":"## Resumen\\n"}}',
                '{"type":"text","part":{"text":"Datos de la empresa."}}',
                '{"type":"step_finish","part":{}}',
            ]
        )
        self.assertEqual(
            "## Resumen\nDatos de la empresa.",
            self.generador.extraer_texto_opencode(salida),
        )

    def test_extraer_texto_plano_sin_eventos(self) -> None:
        self.assertEqual(
            "texto suelto",
            self.generador.extraer_texto_opencode("  texto suelto  "),
        )

    def test_extraer_texto_sin_eventos_de_texto(self) -> None:
        salida = '{"type":"step_start","part":{}}\n{"type":"step_finish","part":{}}'
        self.assertEqual("", self.generador.extraer_texto_opencode(salida))

    # ─── Extracción del JSON ─────────────────────────────────────────────
    def test_extraer_json_directo(self) -> None:
        self.assertEqual(
            {"resumen": "ok"},
            self.generador.extraer_json('{"resumen":"ok"}'),
        )

    def test_extraer_json_con_fence(self) -> None:
        texto = 'Acá va el about:\n```json\n{"resumen":"ok","fuentes":[]}\n```\nListo.'
        self.assertEqual(
            {"resumen": "ok", "fuentes": []},
            self.generador.extraer_json(texto),
        )

    def test_extraer_json_con_fence_sin_lenguaje(self) -> None:
        texto = "```\n{\"resumen\":\"ok\"}\n```"
        self.assertEqual({"resumen": "ok"}, self.generador.extraer_json(texto))

    def test_extraer_json_rodeado_de_prosa(self) -> None:
        texto = 'El resultado es {"resumen":"ok"} y nada más.'
        self.assertEqual({"resumen": "ok"}, self.generador.extraer_json(texto))

    def test_extraer_json_con_llaves_dentro_de_texto(self) -> None:
        texto = '{"resumen":"dice {algo} y } más","datos":{}}'
        self.assertEqual(
            {"resumen": "dice {algo} y } más", "datos": {}},
            self.generador.extraer_json(texto),
        )

    def test_extraer_json_invalido(self) -> None:
        with self.assertRaises(ValueError):
            self.generador.extraer_json("no hay json acá")
        with self.assertRaises(ValueError):
            self.generador.extraer_json("")
        with self.assertRaises(ValueError):
            self.generador.extraer_json('{"resumen":')

    # ─── Validación de fuentes y payload ─────────────────────────────────
    def test_validar_fuente_valida(self) -> None:
        fuente = self.generador.validar_fuente(
            {
                "titulo": "  Memoria anual  ",
                "url": " https://example.com/memoria ",
                "fecha": "2025-12-31",
                "consultada": "2026-01-10",
            }
        )
        self.assertEqual("Memoria anual", fuente["titulo"])
        self.assertEqual("https://example.com/memoria", fuente["url"])
        self.assertEqual("2025-12-31", fuente["fecha"])
        self.assertEqual("2026-01-10", fuente["consultada"])

    def test_validar_fuente_acepta_http(self) -> None:
        fuente = self.generador.validar_fuente(
            {"titulo": "Nota", "url": "http://example.com/nota"}
        )
        self.assertEqual("http://example.com/nota", fuente["url"])

    def test_validar_fuente_rechaza_url_no_web(self) -> None:
        with self.assertRaises(ValueError):
            self.generador.validar_fuente({"titulo": "Archivo", "url": "ftp://example.com/a"})
        with self.assertRaises(ValueError):
            self.generador.validar_fuente({"titulo": "Sin url"})
        with self.assertRaises(ValueError):
            self.generador.validar_fuente({"titulo": "Relativa", "url": "/nota"})
        with self.assertRaises(ValueError):
            self.generador.validar_fuente({"url": "https://example.com"})
        with self.assertRaises(ValueError):
            self.generador.validar_fuente(["no es objeto"])

    def test_validar_fuente_descarta_fechas_imposibles(self) -> None:
        fuente = self.generador.validar_fuente(
            {
                "titulo": "Nota",
                "url": "https://example.com/nota",
                "fecha": "2025-02-30",
                "consultada": "ayer",
            }
        )
        self.assertEqual("", fuente["fecha"])
        self.assertEqual("", fuente["consultada"])

    def test_validar_payload_valido(self) -> None:
        payload = self.generador.validar_payload(
            {
                "resumen": " Banca con foco en riesgos. ",
                "contenido_md": "## Resumen\n\nTexto.",
                "datos": {"sector": "Banca"},
                "fuentes": [{"titulo": "Memoria", "url": "https://example.com/m"}],
            }
        )
        self.assertEqual("Banca con foco en riesgos.", payload["resumen"])
        self.assertEqual("## Resumen\n\nTexto.", payload["contenido_md"])
        self.assertEqual({"sector": "Banca"}, payload["datos"])
        self.assertEqual(1, len(payload["fuentes"]))

    def test_validar_payload_rechaza_formas_invalidas(self) -> None:
        base = {
            "resumen": "Resumen",
            "contenido_md": "## Resumen",
            "datos": {"sector": "Banca"},
            "fuentes": [{"titulo": "Memoria", "url": "https://example.com/m"}],
        }
        with self.assertRaises(ValueError):
            self.generador.validar_payload({**base, "fuentes": []})
        with self.assertRaises(ValueError):
            self.generador.validar_payload({**base, "fuentes": "https://example.com"})
        with self.assertRaises(ValueError):
            self.generador.validar_payload({**base, "datos": "Banca"})
        with self.assertRaises(ValueError):
            self.generador.validar_payload({**base, "datos": [1, 2]})
        with self.assertRaises(ValueError):
            self.generador.validar_payload({**base, "contenido_md": "   "})
        with self.assertRaises(ValueError):
            self.generador.validar_payload({**base, "resumen": 42})
        with self.assertRaises(ValueError):
            self.generador.validar_payload({"resumen": "Resumen"})

    # ─── Prompt según la profundidad ─────────────────────────────────────
    def test_prompt_alta_es_breve(self) -> None:
        about = {
            "empresa_texto": "Interbank",
            "puesto": "Practicante de datos",
            "prioridad": "Alta",
            "profundidad": "rapida",
        }
        prompt = self.generador.armar_prompt(about, None)
        for seccion in ("negocio", "sector", "tamaño", "sedes", "noticias",
                        "cultura", "selección", "encaje", "riesgos"):
            self.assertIn(seccion, prompt.lower())
        self.assertNotIn("situación financiera", prompt.lower())
        self.assertNotIn("plan de seguimiento", prompt.lower())
        self.assertNotIn("propietarios", prompt.lower())

    def test_prompt_ideal_agrega_entrevista(self) -> None:
        """Ideal ya no es un dossier: agrega dos secciones útiles para la entrevista."""
        about = {
            "empresa_texto": "Banco de Crédito",
            "puesto": "Analista de riesgos",
            "prioridad": "Ideal",
            "profundidad": "profunda",
        }
        prompt = self.generador.armar_prompt(about, None)
        for seccion in ("situación reciente", "preguntas para hacer en la entrevista"):
            self.assertIn(seccion, prompt.lower())
        # El about dejó de ser un informe: esas secciones de auditoría ya no van.
        for fuera in ("situación financiera", "plan de seguimiento", "regulación"):
            self.assertNotIn(fuera, prompt.lower())

    def test_prompt_exige_brevedad(self) -> None:
        """El about es material de entrevista, así que el prompt fija el largo."""
        about = {"empresa_texto": "ACME", "puesto": "", "prioridad": "Alta",
                 "profundidad": "rapida"}
        prompt = self.generador.armar_prompt(about, None).lower()
        self.assertIn("250 y 500 palabras", prompt)
        self.assertIn("entrevista", prompt)
        self.assertIn("no es un informe", prompt)

    def test_prompt_contiene_reglas_de_verdad_y_forma(self) -> None:
        about = {"empresa_texto": "ACME", "puesto": "", "prioridad": "Alta",
                 "profundidad": "rapida"}
        prompt = self.generador.armar_prompt(
            about,
            {"url_oferta": "https://example.com/oferta", "notas": "Dos entrevistas."},
        )
        self.assertIn("no verificado", prompt.lower())
        self.assertIn("no inventes", prompt.lower())
        self.assertIn("https://example.com/oferta", prompt)
        self.assertIn("Dos entrevistas.", prompt)
        for clave in ("resumen", "contenido_md", "datos", "fuentes", "consultada"):
            self.assertIn(clave, prompt)
        self.assertIn("json", prompt.lower())
        self.assertIn("no postules", prompt.lower())
        self.assertIn("no incluyas datos personales", prompt.lower())

    # ─── OpenCode se invoca con las banderas acordadas ───────────────────
    def test_correr_opencode_usa_modelo_y_banderas(self) -> None:
        salida = '{"type":"text","part":{"text":"{\\"resumen\\":\\"ok\\"}"}}'
        completado = subprocess.CompletedProcess([], 0, stdout=salida, stderr="")
        with mock.patch.object(self.generador.shutil, "which", return_value="/usr/bin/opencode"):
            with mock.patch.object(self.generador.subprocess, "run", return_value=completado) as ejecutar:
                texto = self.generador.correr_opencode("prompt de prueba")
        self.assertEqual('{"resumen":"ok"}', texto)
        comando = ejecutar.call_args.args[0]
        self.assertEqual("opencode", Path(comando[0]).name)
        self.assertEqual("run", comando[1])
        self.assertEqual("-m", comando[2])
        self.assertEqual("opencode-go/deepseek-v4.1-flash", comando[3])
        self.assertIn("--archived", comando)
        self.assertIn("--auto", comando)
        self.assertIn("--format", comando)
        self.assertIn("json", comando)
        self.assertEqual(600, ejecutar.call_args.kwargs["timeout"])
        # El proceso corre en un directorio temporal, nunca en el repositorio.
        self.assertNotEqual(str(RAIZ), str(ejecutar.call_args.kwargs["cwd"]))

    # ─── Ejecución completa con dobles de la IA ──────────────────────────
    def _crear_about(self, prioridad: str = "Ideal", puesto: str = "Analista de riesgos") -> int:
        respuesta = puente(
            {
                "accion": "crear",
                "postulacion_id": 1,
                "empresa": "Banco de Crédito",
                "puesto": puesto,
                "prioridad": prioridad,
                "modelo": "opencode-go/deepseek-v4.1-flash",
            },
            self.base,
        )
        return int(respuesta["id"])

    def test_ia_valida_deja_completo(self) -> None:
        id_about = self._crear_about()
        respuesta_ia = json.dumps(
            {
                "resumen": "Banco con foco en riesgos.",
                "contenido_md": "## Negocio\n\nBanca minorista.",
                "datos": {"sector": "Banca", "tamano": "Grande"},
                "fuentes": [
                    {
                        "titulo": "Memoria anual",
                        "url": "https://example.com/memoria",
                        "fecha": "2025-12-31",
                        "consultada": "2026-01-10",
                    }
                ],
            },
            ensure_ascii=False,
        )
        resultado = self.generador.ejecutar(
            {"id": id_about, "base_datos": str(self.base)},
            correr=lambda prompt: respuesta_ia,
        )
        self.assertEqual("completo", resultado["estado"])
        fila = fila_about(self.base, id_about)
        self.assertEqual("completo", fila["estado"])
        self.assertEqual("## Negocio\n\nBanca minorista.", fila["contenido_md"])
        self.assertEqual("opencode-go/deepseek-v4.1-flash", fila["modelo"])
        self.assertEqual({"sector": "Banca", "tamano": "Grande"}, json.loads(fila["datos_json"]))
        self.assertEqual(
            "https://example.com/memoria",
            json.loads(fila["fuentes_json"])[0]["url"],
        )
        self.assertIsNotNone(fila["finalizada"])

    def test_respuesta_con_fence_se_acepta(self) -> None:
        id_about = self._crear_about("Alta", "Practicante de datos")
        texto = "```json\n" + json.dumps(
            {
                "resumen": "Resumen",
                "contenido_md": "## Negocio\n\nTexto.",
                "datos": {},
                "fuentes": [{"titulo": "Nota", "url": "https://example.com/nota"}],
            }
        ) + "\n```"
        resultado = self.generador.ejecutar(
            {"id": id_about, "base_datos": str(self.base)},
            correr=lambda prompt: texto,
        )
        self.assertEqual("completo", resultado["estado"])

    def test_ia_no_disponible_cae_a_parcial_local(self) -> None:
        id_about = self._crear_about()
        postulacion_antes = sqlite3.connect(self.base).execute(
            "SELECT * FROM postulaciones WHERE id = 1"
        ).fetchone()

        def correr_falla(prompt: str) -> str:
            raise RuntimeError("OpenCode no está disponible.")

        resultado = self.generador.ejecutar(
            {"id": id_about, "base_datos": str(self.base)}, correr=correr_falla
        )
        self.assertEqual("parcial", resultado["estado"])
        fila = fila_about(self.base, id_about)
        self.assertEqual("parcial", fila["estado"])
        self.assertEqual("OpenCode no está disponible.", fila["error"])
        self.assertIn("parcial", fila["contenido_md"].lower())
        self.assertIn("Banco de Crédito", fila["contenido_md"])
        self.assertIn("Analista de riesgos", fila["contenido_md"])
        self.assertIn("https://example.com/oferta", fila["contenido_md"])
        self.assertIn("no verificado", fila["contenido_md"].lower())
        datos = json.loads(fila["datos_json"])
        self.assertEqual("base_local", datos["origen"])
        fuentes = json.loads(fila["fuentes_json"])
        self.assertEqual("base_local", fuentes[0]["titulo"])
        self.assertIsNotNone(fila["finalizada"])

        postulacion_despues = sqlite3.connect(self.base).execute(
            "SELECT * FROM postulaciones WHERE id = 1"
        ).fetchone()
        self.assertEqual(postulacion_antes, postulacion_despues)

    def test_respuesta_sin_json_cae_a_parcial_local(self) -> None:
        id_about = self._crear_about()
        resultado = self.generador.ejecutar(
            {"id": id_about, "base_datos": str(self.base)},
            correr=lambda prompt: "No pude investigar la empresa.",
        )
        self.assertEqual("parcial", resultado["estado"])
        self.assertIn("parcial", fila_about(self.base, id_about)["estado"])

    def test_fuentes_invalidas_caen_a_parcial(self) -> None:
        id_about = self._crear_about()
        respuesta = json.dumps(
            {
                "resumen": "Resumen",
                "contenido_md": "## Negocio",
                "datos": {},
                "fuentes": [{"titulo": "Sin url", "url": "ftp://example.com/a"}],
            }
        )
        resultado = self.generador.ejecutar(
            {"id": id_about, "base_datos": str(self.base)},
            correr=lambda prompt: respuesta,
        )
        self.assertEqual("parcial", resultado["estado"])
        fila = fila_about(self.base, id_about)
        self.assertIn("URL", fila["error"])

    def test_sin_ia_guarda_parcial_sin_llamar_al_modelo(self) -> None:
        id_about = self._crear_about("Alta", "Practicante de datos")
        llamadas = []

        def correr_que_no_debe_llamarse(prompt: str) -> str:
            llamadas.append(prompt)
            return "{}"

        resultado = self.generador.ejecutar(
            {"id": id_about, "base_datos": str(self.base), "sin_ia": True},
            correr=correr_que_no_debe_llamarse,
        )
        self.assertEqual("parcial", resultado["estado"])
        self.assertEqual([], llamadas)
        self.assertEqual("parcial", fila_about(self.base, id_about)["estado"])

    # ─── Guardas de estado y prioridad ───────────────────────────────────
    def test_id_invalido_se_rechaza(self) -> None:
        with self.assertRaises(ValueError):
            self.generador.ejecutar({"id": 0, "base_datos": str(self.base)})
        with self.assertRaises(ValueError):
            self.generador.ejecutar({"id": 999, "base_datos": str(self.base)})

    def test_prioridad_no_permitida_se_rechaza_sin_puente(self) -> None:
        about = {
            "id": 1,
            "empresa_texto": "ACME",
            "puesto": "",
            "prioridad": "Media",
            "profundidad": "rapida",
            "estado": "en_curso",
            "postulacion_id": None,
        }
        with mock.patch.object(self.generador, "leer_about", return_value=about):
            with mock.patch.object(self.generador, "llamar_puente_php") as puente_php:
                with self.assertRaises(ValueError):
                    self.generador.ejecutar({"id": 1, "base_datos": str(self.base)})
                puente_php.assert_not_called()

    def test_estado_no_en_curso_se_rechaza_sin_puente(self) -> None:
        about = {
            "id": 1,
            "empresa_texto": "ACME",
            "puesto": "",
            "prioridad": "Alta",
            "profundidad": "rapida",
            "estado": "completo",
            "postulacion_id": None,
        }
        with mock.patch.object(self.generador, "leer_about", return_value=about):
            with mock.patch.object(self.generador, "llamar_puente_php") as puente_php:
                with self.assertRaises(ValueError):
                    self.generador.ejecutar({"id": 1, "base_datos": str(self.base)})
                puente_php.assert_not_called()

    # ─── Sólo lectura de la base ─────────────────────────────────────────
    def test_lectura_es_solo_lectura(self) -> None:
        conexion = self.generador.abrir_lectura(self.base)
        try:
            with self.assertRaises(sqlite3.OperationalError):
                conexion.execute(
                    "UPDATE postulaciones SET estado = 'Rechazado' WHERE id = 1"
                )
        finally:
            conexion.close()

    def test_leer_about_y_postulacion(self) -> None:
        id_about = self._crear_about()
        conexion = self.generador.abrir_lectura(self.base)
        try:
            about = self.generador.leer_about(conexion, id_about)
            self.assertEqual("Banco de Crédito", about["empresa_texto"])
            self.assertEqual("Ideal", about["prioridad"])
            self.assertEqual("en_curso", about["estado"])
            postulacion = self.generador.leer_postulacion(conexion, about["postulacion_id"])
            self.assertEqual("https://example.com/oferta", postulacion["url_oferta"])
            self.assertIsNone(self.generador.leer_about(conexion, 999))
            self.assertIsNone(self.generador.leer_postulacion(conexion, None))
        finally:
            conexion.close()


if __name__ == "__main__":
    unittest.main(verbosity=2)
