#!/usr/bin/env python3
"""Genera los PDF del manual a partir de docs/MANUAL.md (y RESPALDOS.md / BOT.md) con Google Chrome sin ventana.

Uso:  python3 herramientas/gen_pdf_manual.py
Deja: docs/Manual-Custodiapp.pdf                 (manual completo)
      docs/Custodiapp-Manual-de-instalacion.pdf  (secciones 1 a 7, respaldos, bot y errores frecuentes)
Requiere Google Chrome o Chromium instalado (en Mac: /Applications/Google Chrome.app).
"""
import html, os, re, shutil, subprocess, sys, tempfile, pathlib

R = pathlib.Path(__file__).resolve().parent.parent
VER = re.search(r"RCC_VERSION\s*=\s*'([\d.]+)'", (R / "servidor/lib/version.php").read_text(encoding="utf-8")).group(1)


def chrome():
    for c in ["/Applications/Google Chrome.app/Contents/MacOS/Google Chrome", "/Applications/Chromium.app/Contents/MacOS/Chromium",
              shutil.which("google-chrome") or "", shutil.which("chromium") or "", shutil.which("chromium-browser") or ""]:
        if c and os.path.exists(c):
            return c
    sys.exit("No se encontró Google Chrome / Chromium para imprimir el PDF.")


def inline(s):
    s = html.escape(s, quote=False)
    s = re.sub(r"`([^`]+)`", r"<code>\1</code>", s)
    s = re.sub(r"\*\*([^*]+)\*\*", r"<b>\1</b>", s)
    s = re.sub(r"(?<![\w*])\*([^*\n]+)\*(?![\w*])", r"<i>\1</i>", s)
    s = re.sub(r"\[([^\]]+)\]\(([^)\s]+)\)", r'<a href="\2">\1</a>', s)
    return s


def md_a_html(md):
    out, lines, i = [], md.split("\n"), 0
    lista = None
    def cerrar():
        nonlocal lista
        if lista:
            out.append("</%s>" % lista); lista = None
    while i < len(lines):
        ln = lines[i]
        if ln.startswith("```"):
            cerrar(); j = i + 1; buf = []
            while j < len(lines) and not lines[j].startswith("```"):
                buf.append(lines[j]); j += 1
            out.append("<pre>" + html.escape("\n".join(buf)) + "</pre>"); i = j + 1; continue
        m = re.match(r"^(#{1,4})\s+(.*)", ln)
        if m:
            cerrar(); n = len(m.group(1)); t = m.group(2).strip()
            aid = re.sub(r"[^a-z0-9]+", "-", t.lower()).strip("-")
            out.append('<h%d id="%s">%s</h%d>' % (n, aid, inline(t), n)); i += 1; continue
        if ln.startswith("|") and i + 1 < len(lines) and re.match(r"^\|\s*:?-{2,}", lines[i + 1]):
            cerrar(); cab = [c.strip() for c in ln.strip("|").split("|")]; i += 2; filas = []
            while i < len(lines) and lines[i].startswith("|"):
                filas.append([c.strip() for c in lines[i].strip().strip("|").split("|")]); i += 1
            out.append("<table><thead><tr>" + "".join("<th>%s</th>" % inline(c) for c in cab) + "</tr></thead><tbody>" +
                       "".join("<tr>" + "".join("<td>%s</td>" % inline(c) for c in f) + "</tr>" for f in filas) + "</tbody></table>")
            continue
        m = re.match(r"^\s*([-*]|\d+\.)\s+(.*)", ln)
        if m:
            tipo = "ol" if m.group(1)[0].isdigit() else "ul"
            if lista != tipo:
                cerrar(); out.append("<%s>" % tipo); lista = tipo
            out.append("<li>%s</li>" % inline(m.group(2))); i += 1; continue
        if ln.startswith(">"):
            cerrar(); out.append("<blockquote>%s</blockquote>" % inline(ln.lstrip("> "))); i += 1; continue
        if ln.strip() in ("---", "***"):
            cerrar(); out.append("<hr>"); i += 1; continue
        if not ln.strip():
            cerrar(); i += 1; continue
        cerrar(); buf = [ln]; i += 1
        while i < len(lines) and lines[i].strip() and not re.match(r"^(#|\||```|\s*([-*]|\d+\.)\s|>)", lines[i]):
            buf.append(lines[i]); i += 1
        out.append("<p>%s</p>" % inline(" ".join(x.strip() for x in buf)))
    cerrar()
    return "\n".join(out)


CSS = """
@page{size:A4;margin:18mm 16mm 18mm 16mm}
body{font:10.5pt/1.5 -apple-system,'Segoe UI',Helvetica,Arial,sans-serif;color:#16202b}
.portada{height:250mm;display:flex;flex-direction:column;justify-content:center;page-break-after:always}
.portada .marca{color:#e08a00;font-weight:800;letter-spacing:.06em;font-size:14pt}
.portada h1{font-size:30pt;margin:8px 0 6px;border:0}
.portada p{color:#5b6876;font-size:12pt;margin:2px 0}
h1{font-size:20pt;border-bottom:3px solid #e08a00;padding-bottom:4px}
h2{font-size:15pt;color:#0f172a;border-bottom:1px solid #d5dce3;padding-bottom:3px;margin-top:22px;page-break-after:avoid}
h3{font-size:12pt;margin-top:16px;page-break-after:avoid}
h4{font-size:11pt}
table{border-collapse:collapse;width:100%;margin:8px 0;font-size:8.8pt;page-break-inside:auto}
th,td{border:1px solid #d5dce3;padding:4px 6px;vertical-align:top;text-align:left}
th{background:#f3f5f8}
tr{page-break-inside:avoid}
code{font:9pt Menlo,Consolas,monospace;background:#f3f5f8;padding:0 3px;border-radius:3px}
pre{font:8.6pt Menlo,Consolas,monospace;background:#f3f5f8;padding:8px;border-radius:6px;white-space:pre-wrap;page-break-inside:avoid}
blockquote{border-left:3px solid #e08a00;margin:8px 0;padding:4px 10px;background:#fff7e6}
a{color:#1d5fa8;text-decoration:none}
ul,ol{padding-left:20px}
"""


def secciones(md, numeros):
    """Toma solo las secciones «## N. …» indicadas (más el encabezado inicial)."""
    partes = re.split(r"(?m)^(?=## )", md)
    out = []
    for p in partes:
        m = re.match(r"## (\d+)\.", p)
        if m and int(m.group(1)) in numeros:
            out.append(p)
    return "\n".join(out)


def pdf(titulo, subtitulo, md, destino):
    cuerpo = md_a_html(md)
    doc = ("<!doctype html><html lang='es'><head><meta charset='utf-8'><title>%s</title><style>%s</style></head><body>"
           "<section class='portada'><div class='marca'>◆ CUSTODIAPP</div><h1>%s</h1><p>%s</p><p>Versión %s</p></section>%s</body></html>"
           % (html.escape(titulo), CSS, html.escape(titulo), html.escape(subtitulo), VER, cuerpo))
    with tempfile.TemporaryDirectory() as d:
        h = pathlib.Path(d) / "manual.html"; h.write_text(doc, encoding="utf-8")
        subprocess.run([chrome(), "--headless=new", "--disable-gpu", "--no-pdf-header-footer", "--print-to-pdf=" + str(destino), h.as_uri()],
                       check=True, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=180)
    print("PDF listo:", destino.relative_to(R), "(%d KB)" % (destino.stat().st_size // 1024))


if __name__ == "__main__":
    man = (R / "docs/MANUAL.md").read_text(encoding="utf-8")
    pdf("Manual de Custodiapp", "Instalación, operación, integraciones, actualización y problemas frecuentes", man, R / "docs/Manual-Custodiapp.pdf")
    inst = secciones(man, {1, 2, 3, 4, 5, 6, 7, 21})
    extra = "\n\n".join((R / "docs" / f).read_text(encoding="utf-8").replace("\n# ", "\n## ") if (R / "docs" / f).exists() else "" for f in ["RESPALDOS.md", "BOT.md"])
    extra = re.sub(r"(?m)^# ", "## ", extra)
    pdf("Manual de instalación", "Servidor, licencia, instalación, actualización, respaldos y bot de consultas", inst + "\n\n" + extra, R / "docs/Custodiapp-Manual-de-instalacion.pdf")
