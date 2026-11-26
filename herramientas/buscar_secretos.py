#!/usr/bin/env python3
"""1.9.87: busca claves o secretos pegados en el código antes de entregar (tokens de Telegram, Resend, Brevo, Mercado Pago,
AWS, Google, claves privadas). empaquetar.py se niega a generar el zip si encuentra alguno.
Uso: python3 herramientas/buscar_secretos.py [carpeta…]   (sin argumentos revisa el proyecto)
No revisa datos/, config.local.php ni node_modules (ahí sí van las claves reales y nunca se empaquetan)."""
import os, re, sys, pathlib, math

R = pathlib.Path(__file__).resolve().parent.parent
PATRONES = [
    ("token de bot de Telegram", re.compile(r"\b\d{8,10}:AA[0-9A-Za-z_-]{33}\b")),
    ("clave de Resend", re.compile(r"\bre_[0-9A-Za-z]{8}_[0-9A-Za-z]{20,}\b")),
    ("clave de Brevo", re.compile(r"\bxkeysib-[0-9a-f]{64}-[0-9A-Za-z]{16}\b")),
    ("clave SMTP de Brevo", re.compile(r"\bxsmtpsib-[0-9a-f]{64}-[0-9A-Za-z]{16}\b")),
    ("token de Mercado Pago", re.compile(r"\b(?:APP_USR|TEST)-\d{10,}-\d{6}-[0-9a-f]{32}-\d{6,}\b")),
    ("clave de AWS", re.compile(r"\bAKIA[0-9A-Z]{16}\b")),
    ("clave de Google", re.compile(r"\bAIza[0-9A-Za-z_-]{35}\b")),
    ("clave secreta de Stripe", re.compile(r"\bsk_live_[0-9A-Za-z]{20,}\b")),
    ("clave privada", re.compile(r"-----BEGIN (?:RSA |EC |OPENSSH |DSA |ENCRYPTED )?PRIVATE KEY-----")),
]
EXCLUIR_DIR = {"node_modules", ".git", "__pycache__", "datos", "vendor", "dist"}
EXCLUIR_ARCH = {"config.local.php"}
TEXTO = {".php", ".js", ".html", ".css", ".json", ".md", ".txt", ".py", ".sh", ".yml", ".yaml", ".env", ".ini", ".xml", ".kt", ".java", ".swift", ".gradle", ".conf", ".htaccess"}


def entropia(s):
    """Las claves reales son aleatorias; los ejemplos de prueba (AAAA…, 1234…) no."""
    if not s: return 0
    f = {c: s.count(c) for c in set(s)}
    return -sum(n / len(s) * math.log2(n / len(s)) for n in f.values())


def revisar(carpetas):
    hallazgos = []
    for base in carpetas:
        for raiz, dirs, nombres in os.walk(base):
            dirs[:] = [d for d in dirs if d not in EXCLUIR_DIR]
            for n in nombres:
                p = pathlib.Path(raiz) / n
                if n in EXCLUIR_ARCH or (p.suffix.lower() not in TEXTO and n != ".htaccess") or p.stat().st_size > 8 * 1024 * 1024: continue
                try: t = p.read_text(encoding="utf-8", errors="ignore")
                except Exception: continue
                for nombre, rx in PATRONES:
                    for m in rx.finditer(t):
                        v = m.group(0)
                        if nombre != "clave privada" and entropia(v) < 3.2: continue  # ejemplo de prueba, no una clave real
                        linea = t.count("\n", 0, m.start()) + 1
                        hallazgos.append((p.relative_to(R) if str(p).startswith(str(R)) else p, linea, nombre, v[:6] + "…"))
    return hallazgos


if __name__ == "__main__":
    carpetas = [pathlib.Path(a) for a in sys.argv[1:]] or [R / x for x in ("servidor", "licencias", "app", "herramientas", "pruebas", "docs", "apps") if (R / x).exists()]
    h = revisar(carpetas)
    for f, l, nom, v in h: print(f"SECRETO  {f}:{l}  {nom}  ({v})")
    print(f"{len(h)} posibles secretos" if h else "Sin secretos en el código.")
    sys.exit(1 if h else 0)
