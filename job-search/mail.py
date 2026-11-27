#!/usr/bin/env python3
"""CLI mínimo de correo para el gestor (IMAP/SMTP de Gmail).

Credenciales: job-search/.mail.env (GMAIL_USER, GMAIL_APP_PASSWORD), permisos 600.

Uso:
    python3 job-search/mail.py list -n 10 [--unread]
    python3 job-search/mail.py search "carmen.huaman" -n 5
    python3 job-search/mail.py send --to x@y.com --subject "Asunto" --body-file /tmp/cuerpo.txt [--attach ruta.pdf] [--yes]

Sin --yes, send solo muestra la vista previa y NO envía.
"""
from __future__ import annotations
import argparse, imaplib, smtplib, socket, sys
from email import message_from_bytes, policy
from email.message import EmailMessage
from email.utils import parseaddr, formataddr
from pathlib import Path

ENV = Path(__file__).resolve().parent / '.mail.env'
IMAP_HOST, SMTP_HOST = 'imap.gmail.com', 'smtp.gmail.com'


def credenciales() -> tuple[str, str]:
    if not ENV.exists():
        sys.exit(f'Falta {ENV} con GMAIL_USER y GMAIL_APP_PASSWORD.')
    datos = dict(l.split('=', 1) for l in ENV.read_text().strip().split('\n') if '=' in l)
    return datos['GMAIL_USER'], datos['GMAIL_APP_PASSWORD'].replace(' ', '')


def conectar_imap(user, pwd) -> imaplib.IMAP4_SSL:
    conexion = imaplib.IMAP4_SSL(IMAP_HOST)
    conexion.login(user, pwd)
    return conexion


def resumen(msg) -> dict:
    remitente = parseaddr(msg.get('From', ''))[1]
    return {
        'de': remitente,
        'asunto': (msg.get('Subject') or '')[:90],
        'fecha': (msg.get('Date') or '')[:31],
    }


def cmd_list(args) -> int:
    user, pwd = credenciales()
    conexion = conectar_imap(user, pwd)
    conexion.select('INBOX', readonly=True)
    criterio = 'UNSEEN' if args.unread else 'ALL'
    _, datos = conexion.search(None, criterio)
    ids = datos[0].split()
    if not ids and args.unread:
        print('Sin correos no leídos.')
        conexion.logout(); return 0
    print(f'total {"no leídos" if args.unread else "en bandeja"}: {len(ids)}')
    for i in ids[-args.n:][::-1]:
        _, md = conexion.fetch(i, '(RFC822)')
        msg = message_from_bytes(md[0][1], policy=policy.default)
        r = resumen(msg)
        print(f"  · {r['fecha']} | {r['de'][:38]:38} | {r['asunto']}")
    conexion.logout()
    return 0


def cmd_search(args) -> int:
    user, pwd = credenciales()
    conexion = conectar_imap(user, pwd)
    conexion.select('INBOX', readonly=True)
    _, datos = conexion.search(None, 'TEXT', f'"{args.texto}"')
    ids = datos[0].split()
    print(f'coincidencias: {len(ids)}')
    for i in ids[-args.n:][::-1]:
        _, md = conexion.fetch(i, '(RFC822)')
        msg = message_from_bytes(md[0][1], policy=policy.default)
        r = resumen(msg)
        print(f"  · {r['fecha']} | {r['de'][:38]:38} | {r['asunto']}")
    conexion.logout()
    return 0


def cmd_send(args) -> int:
    user, pwd = credenciales()
    cuerpo = Path(args.body_file).read_text(encoding='utf-8') if args.body_file else (args.body or '')
    if not cuerpo.strip():
        sys.exit('Falta el cuerpo del mensaje (--body o --body-file).')
    msg = EmailMessage()
    msg['From'] = formataddr(('Alvaro Vidal', user))
    msg['To'] = args.to
    msg['Subject'] = args.subject
    msg.set_content(cuerpo)
    if args.attach:
        for ruta in args.attach:
            p = Path(ruta)
            if not p.exists():
                sys.exit(f'No existe el adjunto: {p}')
            msg.add_attachment(p.read_bytes(), maintype='application', subtype='octet-stream', filename=p.name)
    if not args.yes:
        print('VISTA PREVIA (no enviado). Agregá --yes para enviar.\n')
        print(f"Para: {args.to}\nAsunto: {args.subject}")
        if args.attach: print('Adjuntos: ' + ', '.join(Path(a).name for a in args.attach))
        print('---\n' + cuerpo)
        return 0
    with smtplib.SMTP(SMTP_HOST, 587, timeout=30) as s:
        s.starttls(); s.login(user, pwd)
        s.send_message(msg)
    print(f'enviado a {args.to}')
    return 0


def main() -> int:
    p = argparse.ArgumentParser(description=__doc__)
    sub = p.add_subparsers(dest='cmd', required=True)
    l = sub.add_parser('list'); l.add_argument('-n', type=int, default=10); l.add_argument('--unread', action='store_true')
    s = sub.add_parser('search'); s.add_argument('texto'); s.add_argument('-n', type=int, default=5)
    e = sub.add_parser('send')
    e.add_argument('--to', required=True); e.add_argument('--subject', required=True)
    e.add_argument('--body'); e.add_argument('--body-file'); e.add_argument('--attach', nargs='*')
    e.add_argument('--yes', action='store_true')
    args = p.parse_args()
    return {'list': cmd_list, 'search': cmd_search, 'send': cmd_send}[args.cmd](args)


if __name__ == '__main__':
    try:
        sys.exit(main())
    except (socket.gaierror, imaplib.IMAP4.error, smtplib.SMTPException) as exc:
        sys.exit(f'Error de correo: {exc}')
