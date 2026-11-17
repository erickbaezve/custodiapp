"""1.7.8: genera servidor/lib/integridad.json con la huella SHA-256 de cada archivo de código del servidor.
El Centro de Seguridad (lib/centro.php) y el cron comparan los archivos instalados contra estas huellas.
Se excluyen datos/, config.local.php, lib/version.php (la reescribe el actualizador) y el propio manifiesto.
Lo ejecuta empaquetar.py antes de armar el zip; también se puede correr a mano: python3 herramientas/integridad.py"""
import hashlib, json, os, pathlib, re
R = pathlib.Path(__file__).resolve().parent.parent
S = R / "servidor"
EXT = {".php", ".js", ".html", ".css", ".webmanifest", ".htaccess"}
EXCLUIR = {"config.local.php", "lib/version.php", "lib/integridad.json", "lib/licencia_pub.php"}  # 1.9.19: la clave pública la escribe el panel al publicar
ver = re.search(r"RCC_VERSION\s*=\s*'([\d.]+)'", (S / "lib/version.php").read_text(encoding="utf-8")).group(1)
arch = {}
for raiz, dirs, nombres in os.walk(S):
    rel_raiz = pathlib.Path(raiz).relative_to(S).as_posix()
    if rel_raiz == "datos" or rel_raiz.startswith("datos/"):
        dirs[:] = []; continue
    dirs.sort()
    for n in sorted(nombres):
        p = pathlib.Path(raiz) / n; rel = p.relative_to(S).as_posix()
        if rel in EXCLUIR or (p.suffix not in EXT and n != ".htaccess"):
            continue
        arch[rel] = hashlib.sha256(p.read_bytes()).hexdigest()
(S / "lib/integridad.json").write_text(json.dumps({"version": ver, "archivos": arch}, indent=0, sort_keys=True), encoding="utf-8")
print(f"integridad.json: {len(arch)} archivos (versión {ver})")
