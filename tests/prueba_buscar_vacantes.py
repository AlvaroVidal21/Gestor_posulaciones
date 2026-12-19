#!/usr/bin/env python3
"""tests/prueba_buscar_vacantes.py
Comprueba qué ve la IA externa y qué vacantes entran al registro (DEC-039).

Ejecución: python3 tests/prueba_buscar_vacantes.py
No llama a ningún modelo ni toca la base.
"""
import sys
import tempfile
import unittest
from datetime import date
from pathlib import Path

RAIZ = Path(__file__).resolve().parent.parent
sys.path[:0] = [str(RAIZ / 'scripts'), str(RAIZ / 'job-search')]
import buscar_vacantes as motor  # noqa: E402
import rank_jobs  # noqa: E402


class PruebaAislamiento(unittest.TestCase):
    def test_la_ia_solo_recibe_la_lista_cerrada(self):
        with tempfile.TemporaryDirectory() as carpeta:
            motor.preparar_carpeta(Path(carpeta))
            copiados = {p.name for p in Path(carpeta).rglob('*') if p.is_file()}
        self.assertEqual({*motor.ARCHIVOS_PARA_LA_IA, 'registradas.json', 'jobs.json'}, copiados)
        self.assertFalse(copiados & {'credenciales-portales.md', '.mail.env', 'profile.md', 'ledger.md'})

    def test_la_carpeta_personal_queda_oculta(self):
        comando = motor.comando_aislado(Path('/tmp/x'), motor.MODELO_POR_DEFECTO)
        self.assertEqual('bwrap', comando[0])
        self.assertEqual('--tmpfs', comando[comando.index(str(Path.home())) - 1])


class PruebaRegistro(unittest.TestCase):
    BUENA = {'ruta': 'riesgo_mis', 'employer_sector': 'public', 'status': 'lead', 'url': 'https://example.com'}

    def test_motivos_de_rechazo(self):
        self.assertEqual('', motor.motivo_rechazo(self.BUENA))
        for campo, valor in (('ruta', 'excluida'), ('ruta', None), ('employer_sector', ''), ('status', 'closed'), ('url', '')):
            self.assertNotEqual('', motor.motivo_rechazo({**self.BUENA, campo: valor}), campo)


    def test_integrar(self):
        base = {'title': 'T', 'company': 'C', 'source': 'S', 'ruta': 'escalon2', 'employer_sector': 'private', 'status': 'verified_open'}
        actuales = [{**base, 'id': 'a', 'url': 'https://x/a', 'scores': {'a': 90}, 'checked_on': '2026-01-01'},
                    {**base, 'id': 'c', 'url': 'https://x/c', 'status': 'closed'}]
        cambios, omitidas = motor.integrar(actuales, [
            {**base, 'id': 'a', 'url': 'https://x/a', 'status': 'closed', 'scores': {'a': 1}, 'evidence': 'Caducó.'},
            {**base, 'id': 'c', 'url': 'https://x/c'},
            {**base, 'id': 'otro-id', 'url': 'https://x/a', 'status': 'lead'},
            {**base, 'id': 'n', 'url': 'https://x/n'},
            {**base, 'id': 'sin-empresa', 'url': 'https://x/s', 'company': ''},
            'texto suelto',
        ])
        self.assertEqual(['a', 'n'], [v['id'] for v in cambios])
        self.assertEqual(['a', 'c', 'n'], [v['id'] for v in actuales])
        self.assertEqual(('closed', {'a': 90}, ['Caducó.']), tuple(actuales[0][k] for k in ('status', 'scores', 'evidence')))
        self.assertEqual('closed', actuales[1]['status'])
        self.assertEqual(2, len(omitidas))


class PruebaOrden(unittest.TestCase):
    CONFIG = rank_jobs.read_json(rank_jobs.CONFIG_PATH)

    def vacante(self, identificador, **campos):
        return {'id': identificador, 'title': identificador, 'company': 'X', 'url': 'https://example.com', 'status': 'verified_open',
                'employer_sector': 'private', 'location': 'Ate, Lima', 'checked_on': date.today().isoformat(),
                'scores': dict.fromkeys('abcd', 70), 'mandatory_gap': False, 'ruta': 'escalon2', **campos}

    def test_zona(self):
        for esperado, lugar in ((True, 'Huaycán, Ate'), (True, 'Perú (remoto)'), (None, 'Lima, Perú'),
                                (False, 'San Juan de Lurigancho, Lima'), (False, 'San Isidro, Lima')):
            self.assertIs(esperado, rank_jobs.en_zona({'location': lugar}), lugar)
        self.assertTrue(rank_jobs.en_zona({'location': 'Cusco', 'employer_sector': 'public'}))

    def test_orden_segun_la_meta(self):
        filas = rank_jobs.rank_jobs([
            self.vacante('vieja', ruta='fraude_entry', checked_on='2020-01-01'),
            self.vacante('no-cumple', ruta='fraude_entry', mandatory_gap=True),
            self.vacante('entrada'),
            self.vacante('riesgo', ruta='riesgo_mis'),
            self.vacante('riesgo-lejos', ruta='riesgo_mis', location='Surco, Lima', scores=dict.fromkeys('abcd', 69)),
            self.vacante('entrada-lejos', location='Surco, Lima'),
            self.vacante('ti', ruta='ti_practicas'),
            self.vacante('excluida', ruta='excluida'),
        ], self.CONFIG, 'priority')
        self.assertEqual(['riesgo', 'entrada', 'riesgo-lejos', 'vieja', 'no-cumple'], [f['id'] for f in filas])


if __name__ == '__main__':
    unittest.main()
