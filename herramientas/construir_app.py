#!/usr/bin/env python3
"""Genera servidor/index.html a partir de la interfaz (app/rastreo.html).
Uso: python3 herramientas/construir_app.py"""
import pathlib, re
raiz = pathlib.Path(__file__).resolve().parent.parent
import subprocess, sys
subprocess.run([sys.executable, str(raiz / "herramientas" / "gen_paises.py")], check=True)
subprocess.run([sys.executable, str(raiz / "herramientas" / "gen_i18n.py")], check=True)  # ciudades por país (app y servidor)
src = (raiz / "app" / "rastreo.html").read_text(encoding="utf-8")
head = """<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<meta name="robots" content="noindex,nofollow,noarchive,nosnippet">
<meta name="theme-color" content="#16202b">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-title" content="Custodiapp">
<link rel="manifest" href="api/index.php?r=manifest">
<link rel="icon" href="icons/favicon.ico" sizes="any">
<link rel="icon" type="image/png" sizes="192x192" href="icons/icon-192.png">
<link rel="apple-touch-icon" href="api/index.php?r=icono&s=180">
<style>body{margin:0}[hidden]{display:none!important}img{max-width:100%}</style>
<link rel="stylesheet" href="rcc-offline.css">
<script src="rcc-offline.js"></script>
<script src="rcc-i18n.js"></script>
"""
# La interfaz trae <title>, fuentes y estilos al inicio; el resto es el cuerpo.
i = src.index("<div id=\"app\">")
cabeza, cuerpo = src[:i], src[i:]
# Las tipografías de Google se cargan sin bloquear (rcc-offline.js): si esa red no responde, la aplicación abre igual
cabeza = cabeza.replace('<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@300;400;500;600;700&display=swap">', "")
html = head + cabeza + "</head>\n<body>\n" + cuerpo + "\n</body>\n</html>\n"
(raiz / "servidor" / "index.html").write_text(html, encoding="utf-8")
print("servidor/index.html", len(html), "bytes")

# Minificación opcional (reduce ~40 % el tamaño). Si Node, terser o clean-css no están, se deja sin minificar.
import os, shutil, subprocess
if shutil.which("node") and os.environ.get("RCC_SIN_MINIFICAR") != "1":
    copia = html
    r = subprocess.run(["node", str(raiz / "herramientas" / "minificar.js"), str(raiz / "servidor" / "index.html")], capture_output=True, text=True)
    if r.returncode == 0:
        print(r.stdout.strip())
    else:
        (raiz / "servidor" / "index.html").write_text(copia, encoding="utf-8")
        print("Sin minificar (instale terser y clean-css con npm para reducir el tamaño):", (r.stderr or r.stdout).strip()[:160])


# Seguridad (CSP sin 'unsafe-inline' en scripts): el JavaScript y las hojas de estilo en línea pasan a archivos propios
# (app.js y app.css). Se recorre el HTML igual que lo hace el navegador: cada <script>/<style> termina en su primer cierre.
import hashlib
ruta = raiz / "servidor" / "index.html"
h = ruta.read_text(encoding="utf-8")
piezas, css, js, i = [], [], [], 0
pat = re.compile(r"<(script|style)(\b[^>]*)>", re.I)
primero = {}
while True:
    m = pat.search(h, i)
    if not m:
        piezas.append(h[i:]); break
    tag, attrs = m.group(1).lower(), m.group(2)
    fin = h.index("</" + tag + ">", m.end())
    cuerpo = h[m.end():fin]
    fin_tag = fin + len(tag) + 3
    piezas.append(h[i:m.start()])
    if "src=" in attrs or not cuerpo.strip():
        piezas.append(h[m.start():fin_tag])
    else:
        (css if tag == "style" else js).append(cuerpo)
        if tag not in primero:
            primero[tag] = len(piezas)
            piezas.append("@@" + tag.upper() + "@@")
    i = fin_tag
def huella(t): return hashlib.sha256(t.encode("utf-8")).hexdigest()[:10]
ccss, cjs = "\n".join(css), ";\n".join(js)
(raiz / "servidor" / "app.css").write_text(ccss, encoding="utf-8")
(raiz / "servidor" / "app.js").write_text(cjs, encoding="utf-8")
h2 = "".join(piezas).replace("@@STYLE@@", '<link rel="stylesheet" href="app.css?v=' + huella(ccss) + '">').replace("@@SCRIPT@@", '<script src="app.js?v=' + huella(cjs) + '"></script>')
ruta.write_text(h2, encoding="utf-8")
print("app.js", len(cjs), "app.css", len(ccss), "-> index.html", len(h2), "bytes")

# Aviso de traducciones faltantes (no detiene la compilación)
try:
    import subprocess as _sp, os as _os
    _r = _sp.run(['python3', _os.path.join(_os.path.dirname(_os.path.abspath(__file__)), 'verificar_i18n.py')], capture_output=True, text=True)
    print(_r.stdout.strip())
except Exception as _e:
    print('(no se pudo verificar i18n:', _e, ')')

# 1.9.83: el generador de PDF del panel se copia tal cual para el link público (servidor/rcc-pdf.js): «Descargar» baja el PDF, no imprime
_i, _f = src.find("/*@@PDF-INI@@"), src.find("/*@@PDF-FIN@@*/")
if _i < 0 or _f < _i: print("ERROR: faltan las marcas @@PDF-INI@@/@@PDF-FIN@@ en app/rastreo.html"); sys.exit(1)
(raiz / "servidor" / "rcc-pdf.js").write_text("/* Generado por herramientas/construir_app.py desde app/rastreo.html (no editar a mano). PDF en el navegador, sin imprimir. */\n(function(){var esc=function(s){return String(s==null?\"\":s).replace(/[&<>\"']/g,function(c){return{\"&\":\"&amp;\",\"<\":\"&lt;\",\">\":\"&gt;\",'\"':\"&quot;\",\"'\":\"&#39;\"}[c]})};\n" + src[_i:_f] + "\nwindow.rccPdf={desdeHtml:pdfDesdeHtml,descargar:pdfDescargarBlob};})();\n", encoding="utf-8")
_r = _sp.run(["node", "--check", str(raiz / "servidor" / "rcc-pdf.js")], capture_output=True, text=True)
if _r.returncode != 0: print("ERROR DE SINTAXIS EN rcc-pdf.js:\n" + _r.stderr[:600]); sys.exit(1)
(raiz / "licencias" / "rcc-pdf.js").write_text((raiz / "servidor" / "rcc-pdf.js").read_text(encoding="utf-8"), encoding="utf-8")  # factura del panel de licencias

# Guardia: si el JS generado tiene un error de sintaxis, avisar y salir con error (evita publicar una app que no abre)
import subprocess as _sp
_r = _sp.run(["node", "--check", str(raiz / "servidor" / "app.js")], capture_output=True, text=True)
if _r.returncode != 0:
    print("ERROR DE SINTAXIS EN app.js:\n" + _r.stderr[:600]); sys.exit(1)
