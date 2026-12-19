#!/usr/bin/env python3
"""tests/prueba_briefing_verificador.py
Sondas independientes del brief diario (S2, S4, S6, S7, S8, S12 de
odd/tasks/brief-diario.md). Complementa prueba_briefing_colector.py:
no repite el flujo del puente, verifica hechos, secreto y ausencia de mutación.
"""

import importlib.util
import json
import sqlite3
import sys
import tempfile
import unittest
from datetime import datetime
from email.message import EmailMessage
from pathlib import Path
from unittest import mock

RAIZ = Path(__file__).resolve().parent.parent
ESQUEMA = RAIZ / "database" / "schema.sql"
GENERADOR = RAIZ / "scripts" / "generar_briefing.py"


def cargar():
    spec = importlib.util.spec_from_file_location("gb_verificador", GENERADOR)
    modulo = importlib.util.module_from_spec(spec)
    spec.loader.exec_module(modulo)
    return modulo


class Base(unittest.TestCase):
    def setUp(self):
        self.dir = tempfile.TemporaryDirectory()
        self.base = Path(self.dir.name) / "b.db"
        self.con = sqlite3.connect(self.base)
        self.con.row_factory = sqlite3.Row
        self.con.executescript(ESQUEMA.read_text(encoding="utf-8"))
        self.con.commit()
        self.jobs = Path(self.dir.name) / "jobs.json"
        self.jobs.write_text(json.dumps([{"id": "ti-1", "title": "Practicante de datos", "company": "EY",
                                          "status": "verified_open", "checked_on": "2026-01-10",
                                          "scores": {}, "url": "https://x/1", "source": "s"}]), encoding="utf-8")
        self.gb = cargar()

    def tearDown(self):
        self.con.close()
        self.dir.cleanup()

    def ejecutar(self, periodo="noche", **dobles):
        ahora = datetime(2026, 1, 10, 20, 0, 0) if periodo == "noche" else datetime(2026, 1, 10, 8, 0, 0)
        parches = {n: mock.patch.object(self.gb, n, **v) for n, v in dobles.items()}
        for p in parches.values():
            p.start()
        try:
            return self.gb.ejecutar({"periodo": periodo, "fecha": "2026-01-10", "investigar": False,
                                     "sin_ia": False, "base_datos": str(self.base),
                                     "jobs": str(self.jobs)}, ahora=ahora)
        finally:
            for p in parches.values():
                p.stop()


class PruebaHechos(Base):
    def test_payload_cubre_los_hechos_de_s2(self):
        self.con.executescript("""
        INSERT INTO postulaciones (id,empresa,puesto,plataforma,fecha_postulacion,
            fecha_ultima_actualizacion,estado,prioridad) VALUES
         (1,'Boomerang','Practicante TI','Boomerang','2026-01-10 09:00:00','2026-01-10 09:00:00','Postulado','Alta');
        INSERT INTO seguimientos (postulacion_id,empresa,puesto,fecha,medio,tipo,resultado,detalle)
         VALUES (1,'Boomerang','Practicante TI','2026-01-10 12:00:00','correo','entrevista','interesado','Entrevista');
        INSERT INTO personas_interes (id,nombre,prioridad,estado,creada,actualizada)
         VALUES (1,'Daniel','Alta','respondio','2026-01-01 10:00:00','2026-01-10 11:00:00');
        INSERT INTO personas_interes_mensajes (persona_id,fecha,direccion,resumen,sincronizado_en,creada,clave)
         VALUES (1,'2026-01-10 11:00:00','recibido','Recomiendo EY','2026-01-10 11:00:00','2026-01-10 11:00:00','k1');
        INSERT INTO recordatorios (titulo,entidad,puesto,fecha,hora,hecho) VALUES ('Llamar','EY','Practicante','2026-01-11','10:00',0);
        """)
        self.con.commit()
        r = self.ejecutar(recolectar_correo={"return_value": []},
                          generar_resumen_ia={"return_value": "1. Resumen"})
        self.assertEqual(r["estado"], "completo")
        f = dict(self.con.execute("select datos_json from briefings where id=?", (r["id"],)).fetchone())
        hechos = json.loads(f["datos_json"])["hechos"]
        self.assertEqual([p["empresa"] for p in hechos["postulaciones_nuevas"]], ["Boomerang"])
        self.assertEqual(len(hechos["seguimientos"]), 1)
        self.assertEqual([(m["persona_nombre"], m["direccion"]) for m in hechos["mensajes_contactos"]],
                         [("Daniel", "recibido")])
        self.assertEqual(len(hechos["recordatorios_proximos"]), 1)
        for clave in ("vacantes", "correo", "acciones_abiertas", "contactos_por_estado", "postulaciones_actualizadas"):
            self.assertIn(clave, hechos)


class PruebaCorreo(Base):
    def mensaje(self, asunto, remitente, texto, fecha="Sat, 10 Jan 2026 09:00:00 -0500"):
        m = EmailMessage()
        m["Subject"] = asunto
        m["From"] = remitente
        m["Date"] = fecha
        m.set_content(texto)
        return m.as_bytes()

    def test_relevancia_y_tope_del_extracto(self):
        crudos = [self.mensaje("Entrevista técnica", "reclutamiento@ey.pe", "Te esperamos"),
                  self.mensaje("Boletín semanal de cursos", "newsletter@cursos.pe", "Descuento"),
                  self.mensaje("Saludos", "amigo@gmail.com", "Nos vemos"),
                  self.mensaje("Vacante backend", "rrhh@x.pe", "a" * 900)]

        class Imap:
            def login(self, *a): return ("OK", [b""])
            def select(self, *a, **k): return ("OK", [b"1"])
            def search(self, *a): return ("OK", [b" ".join(str(i + 1).encode() for i in range(len(crudos)))])
            def fetch(self, n, p): return ("OK", [(b"1", crudos[int(n) - 1])])
            def logout(self): return ("BYE", [b""])

        env = Path(self.dir.name) / "mail.env"
        env.write_text("GMAIL_USER=u@x.pe\nGMAIL_APP_PASSWORD=secreto-1234\n", encoding="utf-8")
        correos = self.gb.recolectar_correo("2026-01-09 20:00:00", conectar=lambda u, p: Imap(), ruta_env=env)
        self.assertEqual([c["asunto"] for c in correos], ["Entrevista técnica", "Vacante backend"])
        self.assertLessEqual(max(len(c["extracto"]) for c in correos), self.gb.EXTRACTO_MAXIMO)

    def test_credenciales_fuera_del_payload(self):
        r = self.ejecutar(recolectar_correo={"side_effect": RuntimeError("imap caido")},
                          generar_resumen_ia={"side_effect": RuntimeError("codex caido")})
        fila = dict(self.con.execute("select * from briefings where id=?", (r["id"],)).fetchone())
        self.assertNotIn("secreto-1234", fila["datos_json"] + (fila["resumen"] or ""))
        self.assertEqual(r["estado"], "parcial")
        self.assertIn("correo", (r["error"] or ""))


class PruebaSoloLectura(Base):
    def test_el_colector_no_puede_escribir(self):
        conexion = self.gb.abrir_lectura(self.base)
        with self.assertRaises(sqlite3.OperationalError):
            conexion.execute("delete from postulaciones")

    def test_el_brief_no_muta_el_estado_de_la_aplicacion(self):
        self.con.execute("INSERT INTO postulaciones (id,empresa,puesto,plataforma,fecha_postulacion,"
                         "fecha_ultima_actualizacion,estado,prioridad) VALUES (1,'E','P','X',"
                         "'2026-01-10 09:00:00','2026-01-10 09:00:00','Postulado','Alta')")
        self.con.commit()

        def huella():
            return json.dumps([dict(f) for f in self.con.execute("select * from postulaciones order by id")], sort_keys=True)

        antes = huella()
        self.ejecutar(recolectar_correo={"return_value": []}, generar_resumen_ia={"return_value": "1. x"})
        self.ejecutar(recolectar_correo={"side_effect": RuntimeError("x")},
                      generar_resumen_ia={"side_effect": RuntimeError("x")})
        self.assertEqual(antes, huella())


class PruebaDegradacion(Base):
    def test_fallback_local_sin_inventar(self):
        r = self.ejecutar(recolectar_correo={"side_effect": RuntimeError("imap")},
                          generar_resumen_ia={"side_effect": RuntimeError("codex")})
        self.assertEqual(r["estado"], "parcial")
        for titulo in ("Postulaciones", "Contactos y mensajes", "Correo", "Vacantes nuevas", "Hoy", "Límites"):
            self.assertIn(titulo, r["resumen"])
        self.assertIn("fuente no disponible", r["resumen"])

    def test_lectura_local_fallida_guarda_error_visible(self):
        self.con.execute("DROP TABLE seguimientos")
        self.con.commit()
        r = self.gb.ejecutar({"periodo": "noche", "fecha": "2026-01-10", "investigar": False, "sin_ia": True,
                              "base_datos": str(self.base), "jobs": str(self.jobs)},
                             ahora=datetime(2026, 1, 10, 20, 0, 0))
        self.assertEqual(r["estado"], "error")
        fila = dict(self.con.execute("select estado, error, finalizada from briefings").fetchone())
        self.assertEqual(fila["estado"], "error")
        self.assertTrue(fila["error"])
        self.assertTrue(fila["finalizada"])

    def test_investigacion_no_abre_segunda_busqueda(self):
        self.con.execute("CREATE TABLE busquedas (id INTEGER PRIMARY KEY AUTOINCREMENT, tipo TEXT NOT NULL,"
                         " consulta TEXT NOT NULL, estado TEXT NOT NULL, detalle TEXT NOT NULL DEFAULT '',"
                         " resultado TEXT, creada TEXT NOT NULL, finalizada TEXT, modelo TEXT)")
        self.con.execute("INSERT INTO busquedas (tipo,consulta,estado,creada) VALUES ('general','otra','en_curso','2026-01-10 07:50:00')")
        self.con.commit()
        r = self.gb.recolectar_investigacion(self.base, "manana", "2026-01-10",
                                           correr=lambda i, t: self.fail("no debe correr el motor"),
                                           ahora=datetime(2026, 1, 10, 8, 0, 0))
        self.assertEqual(r["estado"], "aviso")


if __name__ == "__main__":
    unittest.main()
