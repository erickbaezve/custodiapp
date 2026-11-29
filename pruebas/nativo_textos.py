#!/usr/bin/env python3
"""Apps nativas (Android Compose / iPhone SwiftUI): los textos salen de nativo/textos.json en español, English y Português,
con los mismos marcadores; los archivos generados (strings.xml, Localizable.xcstrings, Novedades) están al día; las novedades
son las mismas de la web; y el código no tiene textos visibles escritos a mano fuera de los recursos.
Uso: python3 pruebas/nativo_textos.py"""
import json, re, subprocess, sys, hashlib
from pathlib import Path
R = Path(__file__).resolve().parent.parent
ok = n = 0
def T(m, c):
    global ok, n; n += 1; ok += bool(c); print(("OK    " if c else "FALLA ") + m)
gen = [R / "nativo/android/app/src/main/res" / d / "strings.xml" for d in ("values", "values-en", "values-pt")] + \
      [R / "nativo/android/app/src/main/java/com/custodiapp/campo/data/Novedades.kt", R / "nativo/ios/Campo/Localizable.xcstrings", R / "nativo/ios/Campo/Novedades.swift"]
antes = {p: hashlib.sha256(p.read_bytes()).hexdigest() if p.exists() else "" for p in gen}
r = subprocess.run([sys.executable, str(R / "herramientas/gen_textos_nativos.py")], capture_output=True, text=True)
T("el generador corre sin faltantes (" + r.stdout.strip() + ")", r.returncode == 0)
T("los archivos generados ya estaban al día (se regeneran con herramientas/gen_textos_nativos.py)", all(antes[p] == hashlib.sha256(p.read_bytes()).hexdigest() for p in gen))
X = json.loads((R / "nativo/textos.json").read_text(encoding="utf-8"))
T(f"{len(X)} textos con español, inglés y portugués", all(len(v) == 3 and all(s.strip() for s in v) for v in X.values()))
xml = {d: set(re.findall(r'name="([a-z_0-9]+)"', (R / "nativo/android/app/src/main/res" / d / "strings.xml").read_text())) for d in ("values", "values-en", "values-pt")}
T("Android: las 3 carpetas de idioma tienen las mismas claves", xml["values"] == xml["values-en"] == xml["values-pt"] == set(X))
src = "\n".join(p.read_text(encoding="utf-8") for p in (R / "nativo/android/app/src/main/java").rglob("*.kt") if p.name != "Novedades.kt")
usadas = set(re.findall(r"R\.string\.([a-z_0-9]+)", src))
T("todo R.string usado en el código existe en textos.json", usadas <= set(X))
duros = [m for m in re.findall(r'Text\("([^"$]{3,})"', src) if re.search(r"[a-záéíóúñ]{3}", m, re.I) and not re.fullmatch(r"[a-z0-9.-]+\.[a-z]{2,}", m)]
T("sin textos visibles escritos a mano en las pantallas (" + ", ".join(duros[:3]) + ")", not duros)
# 1.5.24: cada stringResource/getString recibe tantos datos como marcadores %N$ tiene el texto (uno de menos cerraba la app al editar un servicio)
def _args(t, i):
    d, n, j = 1, 0, i
    while j < len(t) and d > 0:
        c = t[j]; d += c in "([{"; d -= c in ")]}"; n += (c == "," and d == 1); j += 1
    return n
mal = [k for m in re.finditer(r"(?:stringResource|getString)\(R\.string\.([a-z_0-9]+)", src) for k in [m.group(1)]
       if k in X and _args(src, m.end()) != max(len(set(re.findall(r"%(\d+)\$", v))) for v in X[k])]
T("cada texto recibe tantos datos como marcadores tiene (" + ", ".join(mal[:3]) + ")", not mal)
xs = json.loads((R / "nativo/ios/Campo/Localizable.xcstrings").read_text(encoding="utf-8"))
T("iPhone: Localizable.xcstrings con es/en/pt por cada texto", all(set(v["localizations"]) == {"es", "en", "pt"} for v in xs["strings"].values()) and set(xs["strings"]) == set(X))
print(f"\n{ok}/{n}"); sys.exit(0 if ok == n else 1)
