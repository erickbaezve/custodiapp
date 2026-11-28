#!/usr/bin/env python3
"""Arma el paquete de entrega Custodiapp-vX.Y.Z.zip con la versión de servidor/lib/version.php.

Uso:  python3 herramientas/empaquetar.py [carpeta_de_salida]     (por defecto: ../entregas)

Contenido del paquete (misma estructura que las entregas anteriores):
  rastreo-instalador.zip   servidor/ completo (sin config.local.php ni el contenido de datos/)
  rastreo-licencias.zip    licencias/ sin .htaccess (va aparte como licencias-htaccess.txt; ver MANUAL §2)
  rastreo-apps.zip         escritorio/, movil/ y docs/API.md
  custodiapp-proyecto.zip  el proyecto completo (sin node_modules, __pycache__, .DS_Store)
  LEEME.txt, MANUAL.md, API.md, SEGURIDAD.md, CHECKLIST.md, PDFs y licencias-htaccess.txt

Se niega a sobrescribir un paquete que ya existe: cada entrega debe llevar un número de versión nuevo
(suba RCC_VERSION en servidor/lib/version.php y VER en servidor/sw.js, y registre el cambio en docs/BITACORA.md).
"""
import os, re, sys, zipfile, pathlib

R = pathlib.Path(__file__).resolve().parent.parent
SALIDA = pathlib.Path(sys.argv[1]).resolve() if len(sys.argv) > 1 else R.parent / "entregas"

ver = re.search(r"RCC_VERSION\s*=\s*'([\d.]+)'", (R / "servidor/lib/version.php").read_text(encoding="utf-8")).group(1)
nombre = f"Custodiapp-v{ver}"
destino = SALIDA / f"{nombre}.zip"
if destino.exists():
    sys.exit(f"Ya existe {destino.name}. Suba la versión antes de empaquetar (cada entrega lleva número nuevo).")

# Comprobaciones mínimas de coherencia antes de empaquetar
# 1.8.6 (auditoría: pruebas automatizadas): no se empaqueta sin haber corrido TODAS las pruebas en esta versión y sin fallas
import json as _json
_rp = R / "pruebas/ultimo_resultado.json"
_res = _json.loads(_rp.read_text(encoding="utf-8")) if _rp.exists() else {}
if _res.get("version") != ver or not _res.get("todas_bien"):
    sys.exit(f"Corra primero las pruebas: python3 herramientas/pruebas_todas.py (último resultado: versión {_res.get('version', '—')}, {_res.get('ok', 0)}/{_res.get('total', 0)}).")
# 1.8.4: la app debe ir minificada (si faltó terser/clean-css, construir_app.py la deja sin minificar y pesa ~12 % más)
if sum(1 for _ in open(R / "servidor/app.js", encoding="utf-8")) > 50:
    sys.exit("servidor/app.js no está minificado: instale terser y clean-css (npm) y corra herramientas/construir_app.py antes de empaquetar.")
bit = (R / "docs/BITACORA.md").read_text(encoding="utf-8")
if f"{ver}" not in bit:
    sys.exit(f"docs/BITACORA.md no tiene una entrada para la versión {ver}. Regístrela antes de empaquetar.")
man = (R / "docs/MANUAL.md").read_text(encoding="utf-8")
if f"· {ver}**" not in man:
    sys.exit(f"docs/MANUAL.md (§23 Historial) no tiene la fila de la versión {ver}.")

# 1.9.87: ninguna entrega sale con una clave pegada en el código (Telegram, Resend, Brevo, Mercado Pago, AWS, Google, claves privadas)
import subprocess as _sp2
_sec = _sp2.run([sys.executable, str(R / "herramientas/buscar_secretos.py")], capture_output=True, text=True)
if _sec.returncode != 0:
    sys.exit("Se encontraron posibles claves en el código; quítelas (van en config.local.php o en la configuración del sistema):\n" + _sec.stdout[-1500:])

EXCLUIR_DIR = {"node_modules", "__pycache__", ".git", "dist"}
EXCLUIR_ARCH = {".DS_Store"}


def archivos(base, excluir=()):
    base = pathlib.Path(base)
    for raiz, dirs, nombres in os.walk(base):
        dirs[:] = sorted(d for d in dirs if d not in EXCLUIR_DIR)
        # 1.9.93: lo que genera Gradle en las apps nativas (compilación, cachés) no va en el paquete: solo el código fuente
        if "nativo" in pathlib.Path(raiz).relative_to(base).parts or pathlib.Path(raiz).relative_to(base).as_posix() == "nativo":
            dirs[:] = [d for d in dirs if d not in ("build", ".gradle", ".kotlin", ".idea")]
        for n in sorted(nombres):
            p = pathlib.Path(raiz) / n
            rel = p.relative_to(base).as_posix()
            if n in EXCLUIR_ARCH or rel in excluir or (rel.startswith("nativo/") and n == "local.properties") or re.fullmatch(r"Custodiapp-v[\d.]+\.zip", rel):  # 1.9.29: zips de entrega copiados al proyecto
                continue
            yield p, rel


def zip_de(destino_zip, base, excluir=(), prefijo=""):
    with zipfile.ZipFile(destino_zip, "w", zipfile.ZIP_DEFLATED) as z:
        for p, rel in archivos(base, excluir):
            z.write(p, prefijo + rel)


# Archivos del servidor que nunca deben viajar en el instalador
ex_servidor = {"config.local.php"} | {"datos/" + r for _, r in archivos(R / "servidor/datos") if r not in (".htaccess", ".gitkeep")}
ex_licencias = set() | {"datos/" + r for _, r in archivos(R / "licencias/datos") if r not in (".gitignore", ".htaccess")}  # 1.7.4: .htaccess del panel y de datos/ viajan en el ZIP (auditoría externa)

import subprocess, sys
subprocess.run([sys.executable, str(R / "herramientas/historial_json.py")], check=True)  # 1.7.3: historial completo para el panel de licencias
tmp = SALIDA / f".tmp-{nombre}"
carpeta = tmp / nombre
carpeta.mkdir(parents=True, exist_ok=False)
try:
    # 1.9.19: clave pública del panel de licencias (la muestra el panel en «Cómo conectar una instalación»)
    _pub = R / "marca" / "licencia_pub.txt"
    if _pub.is_file():
        import base64 as _b64, re as _re
        _v = _pub.read_text(encoding="utf-8").strip()
        if _re.fullmatch(r"[A-Za-z0-9+/]{43}=", _v) and len(_b64.b64decode(_v)) == 32:
            _f = R / "servidor/lib/licencia_pub.php"; _t = _f.read_text(encoding="utf-8")
            _f.write_text(_re.sub(r"return '[^']*';", "return '" + _v + "';", _t), encoding="utf-8"); print("Clave pública de licencias incluida en el paquete.")
        else:
            sys.exit("marca/licencia_pub.txt no es una clave pública válida (base64 de 32 bytes).")
    else:
        print("Aviso: sin marca/licencia_pub.txt; el panel de licencias la incluirá al publicar la actualización.")
    subprocess.run([sys.executable, str(R / "herramientas/integridad.py")], check=True)  # 1.7.8: huellas SHA-256 para el Centro de Seguridad
    zip_de(carpeta / "rastreo-instalador.zip", R / "servidor", ex_servidor)
    zip_de(carpeta / "rastreo-licencias.zip", R / "licencias", ex_licencias)
    with zipfile.ZipFile(carpeta / "rastreo-apps.zip", "w", zipfile.ZIP_DEFLATED) as z:
        z.write(R / "docs/API.md", "docs/API.md")
        for sub in ("escritorio", "movil"):
            for p, rel in archivos(R / sub):
                z.write(p, f"{sub}/{rel}")
    zip_de(carpeta / "custodiapp-proyecto.zip", R)

    copias = {
        "MANUAL.md": "docs/MANUAL.md", "API.md": "docs/API.md", "SEGURIDAD.md": "docs/SEGURIDAD.md",
        "CHECKLIST.md": "docs/CHECKLIST-1.4.md", "BITACORA.md": "docs/BITACORA.md", "SERVIDOR-3000.md": "docs/SERVIDOR-3000.md", "PUESTA-EN-MARCHA.md": "docs/PUESTA-EN-MARCHA.md",
        "Manual-Custodiapp.pdf": "docs/Manual-Custodiapp.pdf",
        "Custodiapp-Manual-de-instalacion.pdf": "docs/Custodiapp-Manual-de-instalacion.pdf",
        "licencias-htaccess.txt": "docs/licencias-htaccess.txt",
    }
    for dst, src in copias.items():
        (carpeta / dst).write_bytes((R / src).read_bytes())

    (carpeta / "LEEME.txt").write_text(f"""Custodiapp – Control en cada kilómetro · versión {ver}
© 2026 Erick Baez · erickbaezve@gmail.com · +57 312 720 7503

rastreo-instalador.zip                Instalar o actualizar el sistema de un cliente (o subirlo al panel de licencias → Actualizaciones)
rastreo-licencias.zip                 Panel del superadministrador. Actualícelo desde el propio panel → Actualizar panel
licencias-htaccess.txt                Solo en instalaciones nuevas del panel: súbalo a la carpeta licencias/ como .htaccess
rastreo-apps.zip                      Apps de Windows, Mac, Android e iPhone (clientes del servidor)
custodiapp-proyecto.zip               Código fuente completo
Manual-Custodiapp.pdf                 Manual (instalación, integraciones, actualización, problemas frecuentes)
Custodiapp-Manual-de-instalacion.pdf  Manual de instalación paso a paso, con capturas
MANUAL.md                             El mismo manual en texto (incluye el historial de versiones)
API.md                                API del servidor (la usan la web y las apps)
SEGURIDAD.md                          Auditoría de seguridad y hardening
CHECKLIST.md                          Lista de lo pedido en las versiones 1.4 y 1.5 y su estado
BITACORA.md                           Registro de trabajo: qué se hizo en cada versión y qué problemas hubo
""", encoding="utf-8")

    with zipfile.ZipFile(destino, "w", zipfile.ZIP_DEFLATED) as z:
        for p, rel in archivos(tmp):
            z.write(p, rel)
finally:
    import shutil
    shutil.rmtree(tmp, ignore_errors=True)

print(f"Paquete listo: {destino}  ({destino.stat().st_size // 1024} KB)")
