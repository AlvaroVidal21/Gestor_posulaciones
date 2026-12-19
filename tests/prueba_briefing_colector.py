#!/usr/bin/env python3
"""tests/prueba_briefing_colector.py
Pruebas del colector y del generador del brief diario (T2 y T3 de
odd/tasks/brief-diario.md; S1, S2, S4, S5, S6, S8, S12).

Ejecución:
    python3 -m unittest tests/prueba_briefing_colector.py
    python3 tests/prueba_briefing_colector.py

Trabaja sobre bases SQLite y archivos JSON temporales. Nunca abre la base
real, nunca lee `job-search/.mail.env` real, nunca llama a Gmail, a Codex ni
a la red: los puertos externos se sustituyen por dobles de prueba. Los dos
puentes PHP se prueban apuntando GESTOR_DB a una base temporal.
"""

from __future__ import annotations

import copy
import imaplib
import importlib.util
import json
import os
import shutil
import sqlite3
import subprocess
import sys
import tempfile
import unittest
from unittest import mock
from datetime import datetime
from email.message import EmailMessage
from pathlib import Path

RAIZ = Path(__file__).resolve().parent.parent
ESQUEMA = RAIZ / "database" / "schema.sql"
GENERADOR = RAIZ / "scripts" / "generar_briefing.py"
PUENTE_BRIEFING = RAIZ / "scripts" / "guardar_briefing.php"
PUENTE_LINKEDIN = RAIZ / "scripts" / "sincronizar_linkedin.php"

# Fecha fija para que las ventanas y los textos sean deterministas.
AHORA = datetime(2026, 1, 10, 20, 0, 0)
DESDE = "2026-01-09 20:00:00"
HASTA = "2026-01-10 20:00:00"


def cargar_generador():
    """Carga scripts/generar_briefing.py sin exigir que sea un paquete."""
    especificacion = importlib.util.spec_from_file_location(
        "generar_briefing_prueba", GENERADOR
    )
    modulo = importlib.util.module_from_spec(especificacion)
    especificacion.loader.exec_module(modulo)
    return modulo


def crear_base(ruta: Path) -> sqlite3.Connection:
    """Crea una base temporal con el esquema real del proyecto."""
    conexion = sqlite3.connect(ruta)
    conexion.executescript(ESQUEMA.read_text(encoding="utf-8"))
    conexion.commit()
    return conexion


def sembrar(conexion: sqlite3.Connection) -> None:
    """Datos de prueba dentro y fuera de la ventana del brief de noche."""
    conexion.executemany(
        """
        INSERT INTO postulaciones
            (id, empresa, puesto, plataforma, fecha_postulacion,
             fecha_ultima_actualizacion, estado, prioridad)
        VALUES (?, ?, ?, 'Computrabajo', ?, ?, ?, 'Normal')
        """,
        [
            # Nueva en la ventana (actualizada el mismo día).
            (1, "Alfa", "Analista", "2026-01-10 09:00", "2026-01-10 09:00", "Postulado"),
            # Vieja, pero actualizada dentro de la ventana.
            (2, "Beta", "Back office", "2025-12-01 10:00", "2026-01-10 11:00", "Postulado"),
            # Fuera de la ventana en las dos fechas: no debe aparecer.
            (3, "Gamma", "Call center", "2026-01-01 10:00", "2026-01-01 10:00", "Postulado"),
            # Rechazada y actualizada dentro de la ventana.
            (4, "Delta", "Reportería", "2025-11-15 09:00", "2026-01-09 21:00", "Rechazado"),
            # Justo en el borde inferior de la ventana: entra.
            (5, "Épsilon", "Datos", "2026-01-09 20:00", "2026-01-09 20:00", "Postulado"),
        ],
    )
    conexion.executemany(
        """
        INSERT INTO seguimientos
            (id, postulacion_id, empresa, puesto, fecha, medio, tipo, resultado, detalle)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        """,
        [
            (1, 1, "Alfa", "Analista", "2026-01-10 12:00:00", "correo", "contacto", "interesado", "Respondieron."),
            (2, 2, "Beta", "Back office", "2026-01-01 12:00:00", "llamada", "entrevista", "pendiente", "Viejo."),
            (3, None, "Ómicron", "Práctica", "2026-01-10 13:00:00", "portal", "contacto", "sin_respuesta", None),
        ],
    )
    conexion.executemany(
        """
        INSERT INTO personas_interes
            (id, nombre, cargo, empresa, prioridad, estado, creada, actualizada)
        VALUES (?, ?, 'Analista', 'Banco', 'Media', ?, '2026-01-01 10:00:00', '2026-01-01 10:00:00')
        """,
        [
            (1, "Mario Ejemplo", "pendiente"),
            (2, "Carmen Huamán", "contactada"),
            (3, "Luis Rojas", "descartada"),
        ],
    )
    conexion.executemany(
        """
        INSERT INTO personas_interes_mensajes
            (id, persona_id, fecha, direccion, resumen, url_hilo, sincronizado_en, creada, clave)
        VALUES (?, ?, ?, ?, ?, NULL, ?, ?, ?)
        """,
        [
            (1, 1, "2026-01-10 15:00:00", "enviado", "Le pedí consejo por LinkedIn.", "2026-01-10 15:00:00", "2026-01-10 15:00:00", "clave-1"),
            (2, 2, "2026-01-10 16:00:00", "recibido", "Me respondió con una referencia.", "2026-01-10 16:00:00", "2026-01-10 16:00:00", "clave-2"),
            (3, 1, "2026-01-01 10:00:00", "enviado", "Mensaje viejo.", "2026-01-01 10:00:00", "2026-01-01 10:00:00", "clave-3"),
        ],
    )
    conexion.executemany(
        """
        INSERT INTO recordatorios (id, titulo, fecha, hora, hecho)
        VALUES (?, ?, ?, ?, ?)
        """,
        [
            (1, "Vencido", "2026-01-05", None, 0),
            (2, "Próximo", "2026-01-12", "15:00", 0),
            (3, "Lejos", "2026-01-20", None, 0),
            (4, "Hecho", "2026-01-11", None, 1),
        ],
    )
    conexion.executemany(
        """
        INSERT INTO acciones_estrategicas
            (id, titulo, categoria, frente, estado, prioridad, fecha_objetivo,
             creada, actualizada)
        VALUES (?, ?, 'certificacion', 'transversal', ?, ?, ?, '2026-01-01 10:00:00', '2026-01-01 10:00:00')
        """,
        [
            (1, "Certificado PLAFT", "pendiente", "Alta", "2026-01-15"),
            (2, "Curso terminado", "hecha", "Alta", None),
            (3, "Actualizar LinkedIn", "en_curso", "Media", None),
        ],
    )
    conexion.commit()


def crear_jobs(ruta: Path) -> None:
    """Registro de vacantes temporal con entradas dentro y fuera de la ventana."""
    vacantes = [
        {
            "id": "a",
            "title": "Analista de riesgos",
            "company": "Alfa",
            "url": "https://example.com/a",
            "source": "LinkedIn",
            "status": "verified_open",
            "checked_on": "2026-01-10",
            "scores": {"a": 90, "b": 90, "c": 90, "d": 90},
            "recommendation": "POSTULAR.",
            "employer_sector": "private",
        },
        {
            "id": "b",
            "title": "Asistente de Back office",
            "company": "Beta",
            "url": "https://example.com/b",
            "source": "Bumeran",
            "status": "lead",
            "checked_on": "2026-01-09",
            "scores": {"a": 50, "b": 50, "c": 50, "d": 50},
            "recommendation": "VERIFICAR.",
            "employer_sector": "private",
        },
        {
            "id": "c",
            "title": "Vieja",
            "company": "Gamma",
            "url": "https://example.com/c",
            "source": "LinkedIn",
            "status": "verified_open",
            "checked_on": "2026-01-08",
            "scores": {"a": 99, "b": 99, "c": 99, "d": 99},
            "employer_sector": "private",
        },
        {
            "id": "d",
            "title": "Cerrada",
            "company": "Delta",
            "url": "https://example.com/d",
            "source": "LinkedIn",
            "status": "closed",
            "checked_on": "2026-01-10",
            "scores": {"a": 99, "b": 99, "c": 99, "d": 99},
            "employer_sector": "private",
        },
        {
            "id": "e",
            "title": "Inspector de Migraciones",
            "company": "Superintendencia Nacional de Migraciones",
            "url": "https://example.com/e",
            "source": "gob.pe",
            "status": "verified_open",
            "checked_on": "2026-01-10",
            "scores": {"a": 99, "b": 99, "c": 99, "d": 99},
            "employer_sector": "public",
        },
    ]
    ruta.write_text(json.dumps(vacantes, ensure_ascii=False), encoding="utf-8")


def mensaje_correo(remitente: str, asunto: str, fecha: str, cuerpo: str) -> bytes:
    """Arma un correo RFC 822 mínimo para el doble de IMAP."""
    mensaje = EmailMessage()
    mensaje["From"] = remitente
    mensaje["Subject"] = asunto
    mensaje["Date"] = fecha
    mensaje.set_content(cuerpo)
    return mensaje.as_bytes()


class ImapFalso:
    """Doble mínimo de imaplib.IMAP4_SSL usado por el colector."""

    def __init__(self, mensajes: dict[bytes, bytes]):
        self.mensajes = mensajes
        self.cerrado = False
        self.consultas: list[tuple] = []

    def select(self, buzon, readonly=False):
        self.consultas.append(("select", buzon, readonly))
        return "OK", [b"1"]

    def search(self, charset, criterio, fecha):
        self.consultas.append(("search", criterio, fecha))
        return "OK", [b" ".join(self.mensajes.keys())]

    def fetch(self, numero, partes):
        return "OK", [(b"1 (RFC822 {1})", self.mensajes[numero])]

    def logout(self):
        self.cerrado = True


class GuardadoFalso:
    """Registra las solicitudes que el generador manda al puente PHP."""

    def __init__(self, id_inicial: int = 7):
        self.solicitudes: list[dict] = []
        self.id = id_inicial

    def __call__(self, solicitud, base_datos=None, **extra):
        self.solicitudes.append(copy.deepcopy(solicitud))
        if solicitud.get("accion") == "guardar":
            return self.id
        return int(solicitud.get("id", self.id))

    def acciones(self) -> list[str]:
        return [solicitud.get("accion") for solicitud in self.solicitudes]

    def ultima(self, accion: str) -> dict:
        for solicitud in reversed(self.solicitudes):
            if solicitud.get("accion") == accion:
                return solicitud
        raise AssertionError(f"No se envió la acción {accion}: {self.acciones()}")


class PruebaVentana(unittest.TestCase):
    """S1/S6: la ventana sale del brief anterior o de las últimas 24 horas."""

    def setUp(self):
        self.mod = cargar_generador()
        self.dir = tempfile.TemporaryDirectory()
        self.ruta = Path(self.dir.name) / "prueba.sqlite"
        self.con = crear_base(self.ruta)

    def tearDown(self):
        self.con.close()
        self.dir.cleanup()

    def test_ventana_usa_el_ultimo_briefing_finalizado(self):
        self.con.execute(
            """
            INSERT INTO briefings (fecha, periodo, estado, creada, actualizada, finalizada)
            VALUES ('2026-01-10', 'manana', 'completo', '2026-01-10 08:00:00',
                    '2026-01-10 08:10:00', '2026-01-10 08:10:00')
            """
        )
        self.con.commit()

        ventana = self.mod.calcular_ventana(self.con, "noche", "2026-01-10", AHORA)

        self.assertEqual("2026-01-10 08:10:00", ventana["desde"])
        self.assertEqual(HASTA, ventana["hasta"])
        self.assertEqual("brief_anterior", ventana["origen_desde"])

    def test_ventana_sin_briefing_usa_24_horas_del_objetivo(self):
        ventana = self.mod.calcular_ventana(self.con, "noche", "2026-01-10", AHORA)

        self.assertEqual(DESDE, ventana["desde"])
        self.assertEqual("2026-01-10 20:00:00", ventana["objetivo"])
        self.assertEqual("ventana_24h", ventana["origen_desde"])

    def test_ventana_ignora_el_briefing_que_se_esta_regenerando(self):
        # El brief de noche ya existe de un intento anterior: no debe tomarse
        # su propia actualización como inicio de la ventana.
        self.con.execute(
            """
            INSERT INTO briefings (fecha, periodo, estado, creada, actualizada)
            VALUES ('2026-01-10', 'noche', 'en_curso', '2026-01-10 19:00:00',
                    '2026-01-10 19:30:00')
            """
        )
        self.con.commit()

        ventana = self.mod.calcular_ventana(self.con, "noche", "2026-01-10", AHORA)

        self.assertEqual(DESDE, ventana["desde"])

    def test_ventana_ignora_briefs_sin_terminar_o_con_error(self):
        # Al encender la PC tarde, systemd lanza mañana y noche a la vez
        # (2026-12-19): cada una tomaba a la otra, recién creada, como brief
        # anterior y ambas cubrían 0 minutos. Un brief con error tampoco cuenta:
        # no informó lo que pasó en su ventana.
        self.con.executemany(
            """
            INSERT INTO briefings (fecha, periodo, estado, creada, actualizada, finalizada)
            VALUES (?, ?, ?, ?, ?, ?)
            """,
            [
                ("2026-01-09", "noche", "parcial", "2026-01-09 20:00:00", "2026-01-09 20:01:00", "2026-01-09 20:01:00"),
                ("2026-01-09", "manana", "error", "2026-01-10 07:00:00", "2026-01-10 07:01:00", "2026-01-10 07:01:00"),
                ("2026-01-10", "manana", "en_curso", HASTA, HASTA, None),
            ],
        )
        self.con.commit()

        ventana = self.mod.calcular_ventana(self.con, "noche", "2026-01-10", AHORA)

        self.assertEqual("2026-01-09 20:01:00", ventana["desde"])
        self.assertEqual("brief_anterior", ventana["origen_desde"])


class PruebaColectorLocal(unittest.TestCase):
    """S2: hechos locales dentro de la ventana, sin tocar la base real."""

    def setUp(self):
        self.mod = cargar_generador()
        self.dir = tempfile.TemporaryDirectory()
        self.ruta = Path(self.dir.name) / "prueba.sqlite"
        self.con = crear_base(self.ruta)
        sembrar(self.con)

    def tearDown(self):
        self.con.close()
        self.dir.cleanup()

    def test_clasifica_postulaciones_dentro_de_la_ventana(self):
        hechos = self.mod.recolectar_locales(self.con, DESDE, HASTA, AHORA)

        # Más reciente primero: Alfa se actualizó a las 09:00 y Épsilon ayer 20:00.
        self.assertEqual(
            ["Alfa", "Épsilon"],
            [p["empresa"] for p in hechos["postulaciones_nuevas"]],
        )
        self.assertEqual(
            ["Beta", "Delta"],
            [p["empresa"] for p in hechos["postulaciones_actualizadas"]],
        )
        # Gamma queda fuera de la ventana por sus dos fechas.
        empresas = [p["empresa"] for p in hechos["postulaciones_nuevas"]]
        empresas += [p["empresa"] for p in hechos["postulaciones_actualizadas"]]
        self.assertNotIn("Gamma", empresas)

    def test_calcula_estado_real_de_la_postulacion(self):
        self.assertEqual(
            "Rechazado",
            self.mod.estado_real_postulacion(
                {"estado": "Rechazado", "fecha_ultima_actualizacion": "2025-12-01 10:00"},
                AHORA,
            ),
        )
        self.assertEqual(
            "Vencido",
            self.mod.estado_real_postulacion(
                {"estado": "Postulado", "fecha_postulacion": "2025-12-20 10:00"},
                AHORA,
            ),
        )
        # El día 12 todavía no vence y el 13 sí: la regla exige más de 12 (DEC-024).
        for dias, esperado in ((12, "Postulado"), (13, "Vencido")):
            fecha = (AHORA - self.mod.timedelta(days=dias)).strftime("%Y-%m-%d %H:%M")
            self.assertEqual(
                esperado,
                self.mod.estado_real_postulacion(
                    {"estado": "Postulado", "fecha_postulacion": fecha,
                     "fecha_ultima_actualizacion": "2026-01-10 19:00"}, AHORA
                ),
            )

    def test_con_negociacion_vence_a_los_siete_dias(self):
        def hace(dias):
            return (AHORA - self.mod.timedelta(days=dias)).strftime("%Y-%m-%d %H:%M")

        for postulada, movimiento, esperado in (
            (7, 7, "Postulado"), (8, 8, "Vencido"), (30, 2, "Postulado"), (2, 30, "Postulado"),
        ):
            fila = {
                "estado": "Postulado",
                "fecha_postulacion": hace(postulada),
                "movimiento_fecha": hace(movimiento),
                "en_negociacion": True,
            }
            self.assertEqual(esperado, self.mod.estado_real_postulacion(fila, AHORA))

    def test_recoge_seguimientos_mensajes_y_pendientes(self):
        hechos = self.mod.recolectar_locales(self.con, DESDE, HASTA, AHORA)

        self.assertEqual(["Alfa", "Ómicron"], [s["empresa"] for s in hechos["seguimientos"]])
        self.assertEqual(
            ["Mario Ejemplo", "Carmen Huamán"],
            [m["persona_nombre"] for m in hechos["mensajes_contactos"]],
        )
        self.assertEqual(
            ["Vencido", "Próximo"],
            [r["titulo"] for r in hechos["recordatorios_proximos"]],
        )
        self.assertEqual(
            ["vencido", "proximo"],
            [r["estado"] for r in hechos["recordatorios_proximos"]],
        )
        self.assertEqual(
            ["Certificado PLAFT", "Actualizar LinkedIn"],
            [a["titulo"] for a in hechos["acciones_abiertas"]],
        )
        self.assertEqual(
            {
                "pendiente": 1,
                "contactada": 1,
                "respondio": 0,
                "recomendo": 0,
                "descartada": 1,
            },
            hechos["contactos_por_estado"],
        )


class PruebaVacantes(unittest.TestCase):
    """S6: solo vacantes abiertas o lead dentro de la ventana."""

    def setUp(self):
        self.mod = cargar_generador()
        self.dir = tempfile.TemporaryDirectory()
        self.jobs = Path(self.dir.name) / "jobs.json"
        crear_jobs(self.jobs)

    def tearDown(self):
        self.dir.cleanup()

    def test_filtra_por_fecha_y_estado_y_ordena_por_puntaje(self):
        vacantes = self.mod.recolectar_vacantes(self.jobs, "2026-01-09")

        self.assertEqual(["a", "b"], [v["id"] for v in vacantes])
        self.assertEqual([90, 50], [v["priority"] for v in vacantes])
        self.assertEqual("verified_open", vacantes[0]["status"])

    def test_excluye_vacantes_abiertas_fuera_de_la_meta(self):
        vacantes = self.mod.recolectar_vacantes(self.jobs, "2026-01-09")
        self.assertNotIn("e", [v["id"] for v in vacantes])

    def test_filtro_segun_la_meta_laboral(self):
        casos = [
            (True, {"title": "Asistente del SPLAFT", "ruta": "riesgo_mis", "employer_sector": "public"}),
            (True, {"title": "Asesor de cobranzas", "ruta": "escalon2", "location": "Ate, Lima"}),
            (True, {"title": "Analista de fraude", "ruta": "fraude_entry", "location": "Surco, Lima"}),
            (True, {"title": "Gestor de cobranza bancaria"}),
            (False, {"title": "Asesor de cobranzas", "ruta": "escalon2", "location": "San Juan de Lurigancho"}),
            (False, {"title": "Practicante de sistemas", "ruta": "excluida"}),
            (False, {"title": "Desarrollador backend"}),
            (False, {"title": "Asistente de logística y riesgos", "ruta": "riesgo_mis"}),
        ]
        for esperado, vacante in casos:
            with self.subTest(vacante["title"]):
                self.assertEqual(esperado, self.mod.es_vacante_de_la_meta(vacante))

    def test_registro_ilegible_reporta_error_de_fuente(self):
        with self.assertRaises(RuntimeError):
            self.mod.recolectar_vacantes(
                Path(self.dir.name) / "no-existe.json", "2026-01-09"
            )


class PruebaCorreo(unittest.TestCase):
    """S4: correo relevante, resumido y sin credenciales ni cuerpos completos."""

    def setUp(self):
        self.mod = cargar_generador()
        self.dir = tempfile.TemporaryDirectory()
        self.env = Path(self.dir.name) / "mail.env"
        self.env.write_text(
            "GMAIL_USER=alvaro@example.com\nGMAIL_APP_PASSWORD=CLAVE SECRETA\n",
            encoding="utf-8",
        )
        self.cuerpo_largo = "a" * 1000 + "SENTINELA_OCULTA"

    def tearDown(self):
        self.dir.cleanup()

    def test_filtra_relevantes_recorta_y_respeta_desde(self):
        mensajes = {
            b"1": mensaje_correo(
                "news@tienda.example", "Boletín semanal", "Sat, 10 Jan 2026 08:00:00 -0500",
                "Promociones de la semana.",
            ),
            b"2": mensaje_correo(
                "reclutadora@empresa.example", "Entrevista técnica", "Sat, 10 Jan 2026 09:00:00 -0500",
                self.cuerpo_largo,
            ),
            b"3": mensaje_correo(
                "reclutadora@empresa.example", "Vacante de analista", "Fri, 09 Jan 2026 10:00:00 -0500",
                "Antes de la ventana.",
            ),
        }
        imap = ImapFalso(mensajes)

        entradas = self.mod.recolectar_correo(
            DESDE, conectar=lambda usuario, clave: imap, ruta_env=self.env
        )

        self.assertEqual(1, len(entradas))
        entrada = entradas[0]
        self.assertEqual("Entrevista técnica", entrada["asunto"])
        self.assertEqual("reclutadora@empresa.example", entrada["de"])
        self.assertTrue(entrada["fecha"].startswith("2026-01-10"))
        self.assertLessEqual(len(entrada["extracto"]), 300)
        self.assertNotIn("SENTINELA_OCULTA", entrada["extracto"])
        self.assertNotIn("CLAVE", json.dumps(entradas, ensure_ascii=False))
        self.assertTrue(imap.cerrado)

    def test_extrae_texto_legible_de_correo_html(self):
        mensaje = EmailMessage()
        mensaje["From"] = "reclutadora@empresa.example"
        mensaje["Subject"] = "Programa de Práctica 2027"
        mensaje.set_content("")
        mensaje.add_alternative(
            "<html><body><p>Tu postulación sigue <strong>en evaluación</strong>.</p>"
            "<script>NO_SE_DEBE_MOSTRAR</script></body></html>",
            subtype="html",
        )
        texto = self.mod._texto_plano(mensaje)
        self.assertIn("Tu postulación sigue en evaluación", texto)
        self.assertNotIn("<p>", texto)
        self.assertNotIn("NO_SE_DEBE_MOSTRAR", texto)

    def test_html_se_convierte_en_texto_plano_legible_sin_pie(self):
        mensaje = EmailMessage()
        mensaje["From"] = "reclutadora@empresa.example"
        mensaje["Subject"] = "Entrevista"
        mensaje.set_content("")
        mensaje.add_alternative(
            "<html><head><style>.oculto{color:red}</style></head><body>"
            "<p>Hola Alvaro,</p>"
            "<p>Tu entrevista es el <strong>martes 12</strong> a las 10:00.<br>"
            "Trae tu DNI &amp; una copia del CV.</p>"
            "<ul><li>Puntualidad</li><li></li></ul>"
            "<div>------------------------------</div>"
            "<p>Este email está dirigido a Alvaro Vidal. Si no eres tú, ignóralo.</p>"
            "</body></html>",
            subtype="html",
        )

        texto = self.mod._texto_plano(mensaje)

        self.assertIn("Tu entrevista es el martes 12 a las 10:00", texto)
        self.assertIn("Trae tu DNI & una copia del CV", texto)
        self.assertIn("Puntualidad", texto)
        self.assertNotIn("<", texto)
        self.assertNotIn("oculto", texto)
        self.assertNotIn("Este email está dirigido a", texto)
        self.assertNotIn("-----_", texto)
        self.assertLessEqual(len(texto), 1500)

    def test_html_corta_en_la_marca_de_firma_o_cita(self):
        mensaje = EmailMessage()
        mensaje.set_content("")
        mensaje.add_alternative(
            "<p>Adjunto la confirmación de la entrevista.</p>"
            "<p>-----Original Message-----</p>"
            "<p>De: otra@empresa.example</p><p>Enviado: lunes</p>"
            "<p>Texto viejo de la cita que no debe aparecer.</p>",
            subtype="html",
        )

        texto = self.mod._texto_plano(mensaje)

        self.assertIn("Adjunto la confirmación de la entrevista", texto)
        self.assertNotIn("Texto viejo de la cita", texto)
        self.assertNotIn("Original Message", texto)

    def test_html_sin_texto_util_devuelve_cadena_vacia(self):
        mensaje = EmailMessage()
        mensaje.set_content("")
        mensaje.add_alternative(
            "<html><body><br><p>-------</p><div>___</div>"
            "<script>var x = 1;</script></body></html>",
            subtype="html",
        )

        self.assertEqual("", self.mod._texto_plano(mensaje))

    def test_texto_plano_conserva_el_comportamiento_anterior(self):
        mensaje = EmailMessage()
        mensaje.set_content("Primera línea-----Segunda   línea\n\n\nTercera línea")

        self.assertEqual(
            "Primera línea-----Segunda línea Tercera línea",
            self.mod._texto_plano(mensaje),
        )

    def test_texto_plano_descarta_el_pie_de_plantilla(self):
        mensaje = EmailMessage()
        mensaje.set_content(
            "----------------------------------------\n"
            "Este email está dirigido a Alvaro Vidal. Si no eres tú, ignóralo.\n"
            "Tu postulación quedó registrada para el puesto de Practicante.\n"
        )

        self.assertEqual(
            "Tu postulación quedó registrada para el puesto de Practicante.",
            self.mod._texto_plano(mensaje),
        )

    def test_fallo_transitorio_reintenta_y_cierra_la_conexion(self):
        imap = ImapFalso({
            b"1": mensaje_correo(
                "reclutadora@empresa.example", "Entrevista técnica",
                "Sat, 10 Jan 2026 09:00:00 -0500", "Detalle.",
            ),
        })
        intentos = []
        esperas = []

        def conectar(usuario, clave):
            intentos.append(1)
            if len(intentos) == 1:
                raise imaplib.IMAP4.abort("socket error: EOF occurred in violation of protocol")
            return imap

        entradas = self.mod.recolectar_correo(
            DESDE, conectar=conectar, ruta_env=self.env, dormir=esperas.append
        )

        self.assertEqual(1, len(entradas))
        self.assertEqual(2, len(intentos))
        self.assertEqual([2], esperas)
        self.assertTrue(imap.cerrado)

    def test_agota_dos_reintentos_con_espera_creciente(self):
        llamadas = []
        esperas = []

        def conectar(usuario, clave):
            llamadas.append(1)
            raise OSError("timed out")

        with self.assertRaises(self.mod.ErrorCorreo) as contexto:
            self.mod.recolectar_correo(
                DESDE, conectar=conectar, ruta_env=self.env, dormir=esperas.append
            )

        self.assertEqual(3, len(llamadas))
        self.assertEqual([2, 5], esperas)
        detalle = contexto.exception.detalle
        self.assertIn("OSError", detalle)
        self.assertIn("timed out", detalle)
        self.assertNotIn("CLAVE", detalle)

    def test_fallo_de_autenticacion_no_se_reintenta(self):
        llamadas = []
        esperas = []

        def conectar(usuario, clave):
            llamadas.append(1)
            raise imaplib.IMAP4.error("AUTHENTICATIONFAILED Invalid credentials (Failure)")

        with self.assertRaises(self.mod.ErrorCorreo) as contexto:
            self.mod.recolectar_correo(
                DESDE, conectar=conectar, ruta_env=self.env, dormir=esperas.append
            )

        self.assertEqual(1, len(llamadas))
        self.assertEqual([], esperas)
        detalle = contexto.exception.detalle
        self.assertIn("imaplib.IMAP4.error", detalle)
        self.assertIn("AUTHENTICATIONFAILED", detalle)
        self.assertNotIn("CLAVESECRETA", detalle)
        self.assertNotIn("alvaro@example.com", detalle)

    def test_cierra_la_conexion_si_falla_a_mitad_de_lectura(self):
        class ImapRoto(ImapFalso):
            def fetch(self, numero, partes):
                raise imaplib.IMAP4.abort("socket error: Connection reset by peer")

        imap = ImapRoto({b"1": b"contenido"})
        esperas = []

        with self.assertRaises(self.mod.ErrorCorreo) as contexto:
            self.mod.recolectar_correo(
                DESDE, conectar=lambda usuario, clave: imap, ruta_env=self.env,
                dormir=esperas.append,
            )

        self.assertTrue(imap.cerrado)
        self.assertEqual([2, 5], esperas)
        self.assertIn("Connection reset by peer", contexto.exception.detalle)

    def test_detalle_del_error_oculta_las_credenciales(self):
        def conectar(usuario, clave):
            raise imaplib.IMAP4.error(
                f"AUTHENTICATIONFAILED login {usuario} con {clave} rechazado"
            )

        with self.assertRaises(self.mod.ErrorCorreo) as contexto:
            self.mod.recolectar_correo(
                DESDE, conectar=conectar, ruta_env=self.env, dormir=lambda segundos: None
            )

        detalle = contexto.exception.detalle
        self.assertNotIn("CLAVESECRETA", detalle)
        self.assertNotIn("alvaro@example.com", detalle)
        self.assertIn("[oculto]", detalle)
        self.assertLessEqual(len(detalle), 200)

    def test_excluye_boletin_con_palabras_laborales_en_el_cuerpo(self):
        self.assertFalse(self.mod._es_relevante(
            "Boletín de LinkedIn: financiamiento para pymes argentinas",
            "newsletter@linkedin.com",
            "Nuevos jobs y aplicaciones para emprendedores.",
        ))

    def test_excluye_promocion_aunque_el_remitente_sea_una_alerta_de_empleo(self):
        self.assertFalse(self.mod._es_relevante(
            "Curso de marketing: descuento 50%",
            "jobalerts-noreply@linkedin.com",
            "Aprendé marketing digital.",
        ))

    def test_acepta_portal_cuando_la_pista_laboral_esta_en_el_extracto(self):
        self.assertTrue(self.mod._es_relevante(
            "Nuevas recomendaciones",
            "newsletter@linkedin.com",
            "Hay una vacante de backend para ti.",
        ))

    def test_acepta_alerta_de_empleo_aunque_mencione_un_boletin(self):
        self.assertTrue(self.mod._es_relevante(
            "Boletín de empleo: nuevas vacantes para ti",
            "newsletter@linkedin.com",
            "Revisá las recomendaciones de empleo.",
        ))

    def test_credenciales_incompletas_fallan_sin_imprimir_el_valor(self):
        self.env.write_text("GMAIL_USER=alvaro@example.com\n", encoding="utf-8")

        with self.assertRaises(RuntimeError) as contexto:
            self.mod.leer_credenciales_correo(self.env)

        self.assertNotIn("CLAVE", str(contexto.exception))

    def test_limita_a_cuarenta_mensajes(self):
        mensajes = {}
        for numero in range(1, 51):
            mensajes[f"{numero:03d}".encode()] = mensaje_correo(
                "reclutador@empresa.example",
                f"Vacante {numero}",
                "Sat, 10 Jan 2026 09:00:00 -0500",
                "Detalle.",
            )
        imap = ImapFalso(mensajes)

        entradas = self.mod.recolectar_correo(
            DESDE, conectar=lambda usuario, clave: imap, ruta_env=self.env
        )

        self.assertEqual(40, len(entradas))


class PruebaResumen(unittest.TestCase):
    """S8/S12: fallback determinista y prompt con las secciones exactas."""

    TITULOS = [
        "Resumen en una frase",
        "Postulaciones",
        "Contactos y mensajes",
        "Correo",
        "Vacantes nuevas",
        "Hoy",
        "Límites",
    ]

    def setUp(self):
        self.mod = cargar_generador()

    def payload(self, hechos=None, fuentes=None):
        hechos = hechos if hechos is not None else {
            "postulaciones_nuevas": [],
            "postulaciones_actualizadas": [],
            "seguimientos": [],
            "mensajes_contactos": [],
            "recordatorios_proximos": [],
            "acciones_abiertas": [],
            "contactos_por_estado": {},
            "vacantes": [],
            "correo": [],
        }
        fuentes = fuentes if fuentes is not None else [
            {"nombre": "base_local", "estado": "ok", "detalle": "Leída."},
        ]
        metadatos = {
            "fecha": "2026-01-10",
            "periodo": "noche",
            "objetivo": "2026-01-10 20:00:00",
            "generado_en": "2026-01-10 20:00:00",
            "desde": DESDE,
            "hasta": HASTA,
            "zona_horaria": "America/Lima",
            "origen_ventana": "ventana_24h",
            "investigacion": False,
            "resumen_con_ia": False,
            "modelo": None,
        }
        return self.mod.construir_payload(metadatos, hechos, fuentes)

    def test_respaldo_tiene_las_siete_secciones_y_no_inventa(self):
        texto = self.mod.resumen_respaldo(self.payload())

        for titulo in self.TITULOS:
            self.assertIn(titulo, texto)
        self.assertIn("Sin postulaciones nuevas ni actualizadas", texto)
        self.assertIn("Sin mensajes de contacto", texto)
        self.assertIn("Todas las fuentes consultadas respondieron", texto)
        self.assertLessEqual(len(texto.split()), 600)

    def test_respaldo_marca_fuente_no_disponible(self):
        payload = self.payload(
            fuentes=[
                {"nombre": "base_local", "estado": "ok", "detalle": "Leída."},
                {"nombre": "gmail", "estado": "error", "detalle": "No se pudo leer el correo de Gmail."},
            ]
        )

        texto = self.mod.resumen_respaldo(payload)

        self.assertIn("fuente no disponible", texto.lower())
        self.assertIn("gmail", texto.lower())

    def test_codex_usa_ruta_local_si_no_esta_en_path(self):
        capturado = {}

        def falso_run(comando, **kwargs):
            capturado["comando"] = comando
            capturado["input"] = kwargs.get("input")
            return subprocess.CompletedProcess(comando, 0, stdout="", stderr="")

        with tempfile.TemporaryDirectory() as casa:
            bin_local = Path(casa) / ".local" / "bin"
            bin_local.mkdir(parents=True)
            ejecutable = bin_local / "opencode"
            ejecutable.write_text("#!/bin/sh\nexit 0\n", encoding="utf-8")
            ejecutable.chmod(0o755)
            with unittest.mock.patch.object(self.mod.shutil, "which", return_value=None), \
                 unittest.mock.patch.object(self.mod.Path, "home", return_value=Path(casa)), \
                 unittest.mock.patch.object(self.mod.subprocess, "run", side_effect=falso_run):
                with self.assertRaises(RuntimeError):
                    self.mod.correr_opencode("prompt")

        self.assertEqual(str(ejecutable), capturado["comando"][0])
        self.assertIn("opencode-go/deepseek-v4.1-flash", capturado["comando"])

    def test_prompt_exige_secciones_limite_y_datos_reales(self):
        capturado = {}

        def correr_opencode(prompt, timeout=300):
            capturado["prompt"] = prompt
            return "Resumen en una frase: sin novedades."

        self.mod.correr_opencode = correr_opencode
        payload = self.payload()

        resumen = self.mod.generar_resumen_ia(payload)

        self.assertEqual("Resumen en una frase: sin novedades.", resumen)
        for titulo in self.TITULOS:
            self.assertIn(titulo, capturado["prompt"])
        self.assertIn("600", capturado["prompt"])
        self.assertIn('"hechos"', capturado["prompt"])
        self.assertIn("sin dato", capturado["prompt"].lower())


class PruebaFlujo(unittest.TestCase):
    """S1/S6/S12: secuencia pendiente -> en_curso -> completo/parcial/error."""

    def setUp(self):
        self.mod = cargar_generador()
        self.dir = tempfile.TemporaryDirectory()
        self.base = Path(self.dir.name) / "prueba.sqlite"
        self.con = crear_base(self.base)
        sembrar(self.con)
        self.con.close()
        self.jobs = Path(self.dir.name) / "jobs.json"
        crear_jobs(self.jobs)

    def tearDown(self):
        self.dir.cleanup()

    def opciones(self, **extra):
        base = {
            "periodo": "noche",
            "fecha": "2026-01-10",
            "investigar": False,
            "sin_ia": True,
            "base_datos": str(self.base),
            "jobs": str(self.jobs),
        }
        base.update(extra)
        return base

    def ejecutar(self, opciones=None, correo=None):
        guardado = GuardadoFalso()
        self.mod.guardar_solicitud = guardado
        if correo is None:
            self.mod.recolectar_correo = lambda desde, limite=40: []
        elif callable(correo):
            self.mod.recolectar_correo = correo
        else:
            self.mod.recolectar_correo = lambda desde, limite=40, entradas=correo: entradas
        resultado = self.mod.ejecutar(opciones or self.opciones(), ahora=AHORA)
        return guardado, resultado

    def test_secuencia_de_guardado_y_payload(self):
        guardado, resultado = self.ejecutar()

        self.assertEqual(["guardar", "en_curso", "finalizar"], guardado.acciones())
        self.assertEqual("pendiente", guardado.ultima("guardar")["estado"])
        self.assertEqual("completo", resultado["estado"])
        self.assertEqual("completo", guardado.ultima("finalizar")["estado"])

        datos = guardado.ultima("finalizar")["datos_json"]
        self.assertIsInstance(datos, dict)
        self.assertEqual("noche", datos["metadatos"]["periodo"])
        self.assertEqual(DESDE, datos["metadatos"]["desde"])
        self.assertEqual(2, len(datos["hechos"]["postulaciones_actualizadas"]))
        self.assertEqual(["a", "b"], [v["id"] for v in datos["hechos"]["vacantes"]])
        self.assertEqual(2, len(datos["hechos"]["mensajes_contactos"]))
        self.assertIn("Resumen en una frase", resultado["resumen"])
        self.assertIsNone(guardado.ultima("finalizar")["error"])
        self.assertTrue(guardado.ultima("finalizar")["fuentes_json"])

    def test_fallo_de_fuente_externa_marca_parcial_sin_abortar(self):
        def correo_roto(desde, limite=40):
            raise RuntimeError("IMAP no respondió.")

        guardado, resultado = self.ejecutar(correo=correo_roto)

        self.assertEqual("parcial", resultado["estado"])
        final = guardado.ultima("finalizar")
        self.assertEqual("parcial", final["estado"])
        self.assertIn("limitaciones", final["error"])
        self.assertTrue(any(f["nombre"] == "gmail" and f["estado"] == "error"
                            for f in final["fuentes_json"]))
        self.assertIn("Resumen en una frase", final["resumen"])

    def test_opencode_no_disponible_usa_respaldo_y_marca_parcial(self):
        def opencode_roto(prompt, timeout=300):
            raise RuntimeError("OpenCode no está disponible.")

        self.mod.correr_opencode = opencode_roto
        guardado, resultado = self.ejecutar(self.opciones(sin_ia=False))

        self.assertEqual("parcial", resultado["estado"])
        final = guardado.ultima("finalizar")
        self.assertEqual("parcial", final["estado"])
        self.assertIn("Resumen en una frase", final["resumen"])
        self.assertTrue(any(f["nombre"] == "opencode" and f["estado"] == "error"
                            for f in final["fuentes_json"]))

    def test_sin_ia_no_llama_a_opencode(self):
        def opencode_que_falla(prompt, timeout=300):
            raise AssertionError("No debía llamarse a OpenCode.")

        self.mod.correr_opencode = opencode_que_falla
        guardado, resultado = self.ejecutar(self.opciones(sin_ia=True))

        self.assertEqual("completo", resultado["estado"])
        self.assertFalse(any(f["nombre"] == "opencode"
                             for f in guardado.ultima("finalizar")["fuentes_json"]))

    def test_payload_sin_credenciales_ni_cuerpos_completos(self):
        entradas = [{
            "de": "reclutadora@empresa.example",
            "asunto": "Entrevista técnica",
            "fecha": "2026-01-10 09:00:00",
            "extracto": "a" * 300,
        }]
        guardado, _ = self.ejecutar(correo=entradas)

        texto = json.dumps(guardado.solicitudes, ensure_ascii=False)
        self.assertNotIn("GMAIL_APP_PASSWORD", texto)
        self.assertNotIn("CLAVE", texto)
        self.assertNotIn("SENTINELA", texto)
        self.assertLessEqual(
            len(guardado.ultima("finalizar")["datos_json"]["hechos"]["correo"][0]["extracto"]),
            300,
        )

    def test_correo_sin_extracto_util_se_reporta_como_aviso(self):
        entradas = [{
            "de": "reclutadora@empresa.example",
            "asunto": "Entrevista técnica",
            "fecha": "2026-01-10 09:00:00",
            "extracto": "",
        }]

        guardado, resultado = self.ejecutar(correo=entradas)

        self.assertEqual("completo", resultado["estado"])
        fuente = next(
            f for f in guardado.ultima("finalizar")["fuentes_json"]
            if f["nombre"] == "gmail"
        )
        self.assertEqual("aviso", fuente["estado"])
        self.assertIn("sin extracto", fuente["detalle"])

    def test_fallo_total_del_colector_guarda_estado_error(self):
        guardado = GuardadoFalso()
        self.mod.guardar_solicitud = guardado
        resultado = self.mod.ejecutar(
            self.opciones(base_datos=str(Path(self.dir.name) / "no-existe.sqlite")),
            ahora=AHORA,
        )

        self.assertEqual("error", resultado["estado"])
        final = guardado.ultima("finalizar")
        self.assertEqual("error", final["estado"])
        self.assertTrue(final["error"])
        self.assertNotIn("Traceback", final["error"])


class PruebaInvestigacion(unittest.TestCase):
    """S6: investigación de vacantes reutilizando el motor existente."""

    def setUp(self):
        self.mod = cargar_generador()
        self.dir = tempfile.TemporaryDirectory()
        self.base = Path(self.dir.name) / "prueba.sqlite"
        self.con = crear_base(self.base)
        sembrar(self.con)
        self.con.close()
        self.jobs = Path(self.dir.name) / "jobs.json"
        crear_jobs(self.jobs)
        self.guardado = GuardadoFalso()
        self.mod.guardar_solicitud = self.guardado
        self.mod.recolectar_correo = lambda desde, limite=40: []

    def tearDown(self):
        self.dir.cleanup()

    def opciones(self):
        return {
            "periodo": "manana",
            "fecha": "2026-01-10",
            "investigar": True,
            "sin_ia": True,
            "base_datos": str(self.base),
            "jobs": str(self.jobs),
        }

    def filas_busquedas(self):
        con = sqlite3.connect(self.base)
        try:
            return con.execute(
                "SELECT id, tipo, consulta, estado FROM busquedas ORDER BY id"
            ).fetchall()
        finally:
            con.close()

    def test_crea_una_busqueda_y_relee_las_vacantes(self):
        def completar(id_busqueda, timeout):
            con = sqlite3.connect(self.base)
            try:
                con.execute(
                    "UPDATE busquedas SET estado='finalizada', detalle='ok', finalizada=? WHERE id=?",
                    (self.mod.texto_fecha(AHORA), id_busqueda),
                )
                con.commit()
            finally:
                con.close()

        self.mod._correr_buscar_vacantes = completar
        # Después de la "investigación", el registro debe verse actualizado.
        vacantes = json.loads(self.jobs.read_text(encoding="utf-8"))
        vacantes.append({
            "id": "nueva",
            "title": "Asesor de cobranzas nuevo",
            "company": "Zeta",
            "url": "https://example.com/z",
            "source": "LinkedIn",
            "status": "verified_open",
            "checked_on": "2026-01-10",
            "scores": {"a": 95, "b": 95, "c": 95, "d": 95},
            "employer_sector": "private",
        })
        self.jobs.write_text(json.dumps(vacantes, ensure_ascii=False), encoding="utf-8")

        resultado = self.mod.ejecutar(self.opciones(), ahora=AHORA)

        filas = self.filas_busquedas()
        self.assertEqual(1, len(filas))
        self.assertEqual("finalizada", filas[0][3])
        self.assertEqual(self.mod.marcador_busqueda("manana", "2026-01-10"), filas[0][2])
        final = self.guardado.ultima("finalizar")
        ids = [v["id"] for v in final["datos_json"]["hechos"]["vacantes"]]
        self.assertIn("nueva", ids)
        self.assertEqual("completo", resultado["estado"])

    def test_reutiliza_la_busqueda_pendiente_del_mismo_brief(self):
        marcador = self.mod.marcador_busqueda("manana", "2026-01-10")
        con = sqlite3.connect(self.base)
        con.execute(
            """
            CREATE TABLE IF NOT EXISTS busquedas (
                id INTEGER PRIMARY KEY AUTOINCREMENT, tipo TEXT NOT NULL,
                consulta TEXT NOT NULL, estado TEXT NOT NULL,
                detalle TEXT NOT NULL DEFAULT '', resultado TEXT,
                creada TEXT NOT NULL, finalizada TEXT, modelo TEXT)
            """
        )
        con.execute(
            "INSERT INTO busquedas (tipo, consulta, estado, creada) VALUES ('general', ?, 'pendiente', '2026-01-10 07:59:00')",
            (marcador,),
        )
        con.commit()
        con.close()
        recibidos = []

        def completar(id_busqueda, timeout):
            con = sqlite3.connect(self.base)
            try:
                con.execute(
                    "UPDATE busquedas SET estado='finalizada', finalizada=? WHERE id=?",
                    (self.mod.texto_fecha(AHORA), id_busqueda),
                )
                con.commit()
            finally:
                con.close()
            recibidos.append(id_busqueda)

        self.mod._correr_buscar_vacantes = completar

        self.mod.ejecutar(self.opciones(), ahora=AHORA)

        self.assertEqual([1], recibidos)
        self.assertEqual(1, len(self.filas_busquedas()))

    def test_no_abre_otra_busqueda_si_hay_una_activa(self):
        con = sqlite3.connect(self.base)
        con.execute(
            """
            CREATE TABLE IF NOT EXISTS busquedas (
                id INTEGER PRIMARY KEY AUTOINCREMENT, tipo TEXT NOT NULL,
                consulta TEXT NOT NULL, estado TEXT NOT NULL,
                detalle TEXT NOT NULL DEFAULT '', resultado TEXT,
                creada TEXT NOT NULL, finalizada TEXT, modelo TEXT)
            """
        )
        con.execute(
            "INSERT INTO busquedas (tipo, consulta, estado, creada) VALUES ('general', 'Búsqueda reciente', 'en_curso', '2026-01-10 19:50:00')"
        )
        con.commit()
        con.close()
        self.mod._correr_buscar_vacantes = lambda id_busqueda, timeout: self.fail(
            "No debía lanzar otra investigación."
        )

        resultado = self.mod.ejecutar(self.opciones(), ahora=AHORA)

        self.assertEqual(1, len(self.filas_busquedas()))
        fuentes = self.guardado.ultima("finalizar")["fuentes_json"]
        self.assertTrue(any(f["nombre"] == "investigacion" and f["estado"] == "aviso"
                            for f in fuentes))
        self.assertEqual("completo", resultado["estado"])

    def test_una_busqueda_cortada_no_bloquea_la_siguiente(self):
        con = sqlite3.connect(self.base)
        con.execute(
            """
            CREATE TABLE IF NOT EXISTS busquedas (
                id INTEGER PRIMARY KEY AUTOINCREMENT, tipo TEXT NOT NULL,
                consulta TEXT NOT NULL, estado TEXT NOT NULL,
                detalle TEXT NOT NULL DEFAULT '', resultado TEXT,
                creada TEXT NOT NULL, finalizada TEXT, modelo TEXT)
            """
        )
        con.execute(
            "INSERT INTO busquedas (tipo, consulta, estado, creada) VALUES ('general', 'Cortada', 'en_curso', '2026-01-08 07:00:00')"
        )
        con.commit()
        con.close()
        recibidos = []
        self.mod._correr_buscar_vacantes = lambda id_busqueda, timeout: recibidos.append(id_busqueda)

        self.mod.ejecutar(self.opciones(), ahora=AHORA)

        self.assertEqual([2], recibidos)
        self.assertEqual("error", self.filas_busquedas()[0][3])

    def test_motor_con_exit_0_pero_fila_error_marca_parcial(self):
        def terminar_sin_cerrar(id_busqueda, timeout):
            con = sqlite3.connect(self.base)
            con.execute(
                "UPDATE busquedas SET estado='error', detalle='Modelo no disponible' WHERE id=?",
                (id_busqueda,),
            )
            con.commit()
            con.close()

        self.mod._correr_buscar_vacantes = terminar_sin_cerrar

        resultado = self.mod.ejecutar(self.opciones(), ahora=AHORA)

        self.assertEqual("parcial", resultado["estado"])
        fuentes = self.guardado.ultima("finalizar")["fuentes_json"]
        investigacion = next(f for f in fuentes if f["nombre"] == "investigacion")
        self.assertEqual("error", investigacion["estado"])
        self.assertIn("Modelo no disponible", investigacion["detalle"])

    def test_investigacion_fallida_marca_parcial_y_cierra_la_busqueda(self):
        def correr_roto(id_busqueda, timeout):
            raise RuntimeError("El motor de búsqueda falló.")

        self.mod._correr_buscar_vacantes = correr_roto

        resultado = self.mod.ejecutar(self.opciones(), ahora=AHORA)

        filas = self.filas_busquedas()
        self.assertEqual("error", filas[0][3])
        self.assertEqual("parcial", resultado["estado"])
        fuentes = self.guardado.ultima("finalizar")["fuentes_json"]
        self.assertTrue(any(f["nombre"] == "investigacion" and f["estado"] == "error"
                            for f in fuentes))


class PruebaPuenteGuardado(unittest.TestCase):
    """Los comandos del generador tienen que funcionar contra un puente real."""

    @classmethod
    def setUpClass(cls):
        if shutil.which("php") is None:
            raise unittest.SkipTest("PHP no está instalado.")

    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.ruta = Path(self.dir.name) / "prueba.sqlite"
        self.con = crear_base(self.ruta)
        self.con.close()

    def tearDown(self):
        self.dir.cleanup()

    def ejecutar_php(self, script: Path, solicitud) -> subprocess.CompletedProcess:
        entorno = os.environ.copy()
        entorno["GESTOR_DB"] = str(self.ruta)
        return subprocess.run(
            ["php", str(script)],
            input=json.dumps(solicitud, ensure_ascii=False),
            capture_output=True,
            text=True,
            env=entorno,
            timeout=60,
        )

    def test_guardar_en_curso_y_finalizar_completo(self):
        guardar = self.ejecutar_php(
            PUENTE_BRIEFING,
            {"accion": "guardar", "fecha": "2026-01-10", "periodo": "noche",
             "estado": "pendiente", "resumen": None},
        )
        self.assertEqual(0, guardar.returncode, guardar.stderr)
        id_brief = json.loads(guardar.stdout)["id"]
        self.assertIsInstance(id_brief, int)

        en_curso = self.ejecutar_php(
            PUENTE_BRIEFING, {"accion": "en_curso", "id": id_brief}
        )
        self.assertEqual(0, en_curso.returncode, en_curso.stderr)

        final = self.ejecutar_php(
            PUENTE_BRIEFING,
            {"accion": "finalizar", "id": id_brief, "estado": "completo",
             "resumen": "Resumen.", "datos_json": {"hechos": []},
             "fuentes_json": [{"nombre": "base_local", "estado": "ok"}]},
        )
        self.assertEqual(0, final.returncode, final.stderr)
        self.assertEqual({"ok": True, "id": id_brief}, json.loads(final.stdout))

        con = sqlite3.connect(self.ruta)
        fila = con.execute(
            "SELECT estado, resumen, datos_json, finalizada FROM briefings WHERE id = ?",
            (id_brief,),
        ).fetchone()
        con.close()
        self.assertEqual("completo", fila[0])
        self.assertEqual("Resumen.", fila[1])
        self.assertEqual({"hechos": []}, json.loads(fila[2]))
        self.assertIsNotNone(fila[3])

    def test_finalizar_parcial_sin_resumen_falla_con_json(self):
        guardar = self.ejecutar_php(
            PUENTE_BRIEFING,
            {"accion": "guardar", "fecha": "2026-01-10", "periodo": "manana"},
        )
        id_brief = json.loads(guardar.stdout)["id"]

        final = self.ejecutar_php(
            PUENTE_BRIEFING,
            {"accion": "finalizar", "id": id_brief, "estado": "parcial"},
        )

        self.assertEqual(1, final.returncode)
        error = json.loads(final.stderr)
        self.assertFalse(error["ok"])
        self.assertIn("parcial", error["error"])
        self.assertEqual("", final.stdout.strip())

    def test_solicitud_invalida_falla_sin_tocar_la_base(self):
        respuesta = self.ejecutar_php(PUENTE_BRIEFING, [1, 2, 3])

        self.assertEqual(1, respuesta.returncode)
        self.assertFalse(json.loads(respuesta.stderr)["ok"])

    def test_sincronizar_linkedin_es_idempotente_y_no_cambia_estado(self):
        con = sqlite3.connect(self.ruta)
        con.execute(
            """
            INSERT INTO personas_interes
                (id, nombre, prioridad, estado, creada, actualizada)
            VALUES (1, 'Mario Ejemplo', 'Alta', 'contactada',
                    '2026-01-01 10:00:00', '2026-01-01 10:00:00')
            """
        )
        con.commit()
        con.close()

        mensajes = [
            {"persona_id": 1, "fecha": "2026-01-10 15:00:00", "direccion": "enviado",
             "resumen": "Le pedí consejo.", "url_hilo": "https://www.linkedin.com/messaging/thread/1/"}
        ]

        primera = self.ejecutar_php(PUENTE_LINKEDIN, mensajes)
        segunda = self.ejecutar_php(PUENTE_LINKEDIN, mensajes)

        self.assertEqual(0, primera.returncode, primera.stderr)
        self.assertEqual(0, segunda.returncode, segunda.stderr)
        self.assertEqual(json.loads(primera.stdout)["ids"], json.loads(segunda.stdout)["ids"])

        con = sqlite3.connect(self.ruta)
        total = con.execute("SELECT COUNT(*) FROM personas_interes_mensajes").fetchone()[0]
        estado = con.execute("SELECT estado FROM personas_interes WHERE id = 1").fetchone()[0]
        con.close()
        self.assertEqual(1, total)
        self.assertEqual("contactada", estado)

    def test_sincronizar_linkedin_reporta_errores_por_mensaje(self):
        con = sqlite3.connect(self.ruta)
        con.execute(
            """
            INSERT INTO personas_interes
                (id, nombre, prioridad, estado, creada, actualizada)
            VALUES (1, 'Mario Ejemplo', 'Alta', 'pendiente',
                    '2026-01-01 10:00:00', '2026-01-01 10:00:00')
            """
        )
        con.commit()
        con.close()

        respuesta = self.ejecutar_php(
            PUENTE_LINKEDIN,
            [
                {"persona_id": 1, "fecha": "2026-01-10 15:00:00", "direccion": "recibido",
                 "resumen": "Me respondió."},
                {"persona_id": 999, "fecha": "2026-01-10 16:00:00", "direccion": "enviado",
                 "resumen": "No existe."},
            ],
        )

        self.assertEqual(0, respuesta.returncode, respuesta.stderr)
        cuerpo = json.loads(respuesta.stdout)
        self.assertTrue(cuerpo["ok"])
        self.assertEqual(1, len(cuerpo["ids"]))
        self.assertEqual(1, len(cuerpo["errores"]))
        self.assertEqual(1, cuerpo["errores"][0]["indice"])


if __name__ == "__main__":
    unittest.main(verbosity=2)
