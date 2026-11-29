#!/usr/bin/env python3
"""Genera los textos de las apps nativas (Android e iPhone) desde una sola fuente.

- nativo/textos.json: clave -> [español, English, Português] (marcadores %1$s / %1$d como en Android).
- Novedades: la tabla NOVEDADES de app/rastreo.html (los nombres viajan al servidor en español) con su traducción
  tomada de servidor/rcc-i18n.js (la misma de la web) y EXTRA para las que no están allí.
Salida: strings.xml (values, values-en, values-pt), Novedades.kt, Localizable.xcstrings y Novedades.swift.
Uso: python3 herramientas/gen_textos_nativos.py   (lo corre construir_app.py y la prueba lo verifica)."""
import json, re, sys
from pathlib import Path
from xml.sax.saxutils import escape

R = Path(__file__).resolve().parent.parent
EXTRA = {"Parada autorizada (programada)": ("Authorized stop (scheduled)", "Parada autorizada (programada)"),
         "Pernocta": ("Overnight stop", "Pernoite"), "Otra novedad": ("Other incident", "Outra ocorrência")}

def novedades():
    h = (R / "app/rastreo.html").read_text(encoding="utf-8")
    a = h.index("var NOVEDADES=["); b = h.index("];", a) + 1
    nov = json.loads(h[a + len("var NOVEDADES="):b])
    s = (R / "servidor/rcc-i18n.js").read_text(encoding="utf-8")
    D = {k: (e, p) for k, e, p in re.findall(r'"((?:[^"\\]|\\.)*)":\["((?:[^"\\]|\\.)*)","((?:[^"\\]|\\.)*)"\]', s)}
    D.update(EXTRA)
    falta = [n for g, it in nov for n in [g] + [x[0] for x in it] if n not in D]
    if falta: sys.exit("Faltan traducciones de novedades: " + ", ".join(falta) + " (agréguelas en EXTRA)")
    return [((g,) + D[g], [((n,) + D[n], e) for n, e in it]) for g, it in nov]

def ciudades():
    """Códigos de ciudad de la web (PAIS_CIU por país e IATA): «Ciudad (Estado)» -> código. Los mismos que muestra la web (VRS → SAT)."""
    h = (R / "app/rastreo.html").read_text(encoding="utf-8")
    def objeto(nombre):
        a = h.index("var " + nombre + "="); b = a + len("var " + nombre + "="); prof = 0
        for k in range(b, len(h)):
            if h[k] == "{": prof += 1
            elif h[k] == "}":
                prof -= 1
                if prof == 0: return json.loads(h[b:k + 1])
    C = {}; G = {}
    for pais, filas in objeto("PAIS_CIU").items():
        for r in filas:
            n, e, la, lo, c = (r.split("|") + ["", "", "", "", ""])[:5]
            full = n + (" (" + e + ")" if e else "")
            if c: C.setdefault(full, c)
            try: G.setdefault(full, (float(la), float(lo))); G.setdefault(n, (float(la), float(lo)))
            except ValueError: pass
    for k, v in objeto("IATA").items(): C.setdefault(k, v)
    for k, v in objeto("CCOORD").items(): G.setdefault(k, (float(v[0]), float(v[1])))
    ciudades.coords = G  # 1.5.18: coordenadas para trazar la ruta en la app (como cityCoord de la web)
    return C

def xml_txt(t): return escape(t).replace("'", "\\'").replace('"', '\\"')
def kstr(t): return json.dumps(t, ensure_ascii=False)
def ios_fmt(t): return re.sub(r"%(\d)\$d", r"%\1$lld", re.sub(r"%(\d)\$s", r"%\1$@", t))

def main():
    T = json.loads((R / "nativo/textos.json").read_text(encoding="utf-8"))
    for k, v in T.items():
        if len(v) != 3 or not all(x.strip() for x in v): sys.exit(f"Texto incompleto: {k}")
        if len({tuple(re.findall(r"%\d\$[sd]", x)) for x in v}) != 1: sys.exit(f"Marcadores distintos entre idiomas: {k}")
    N = novedades()
    res = R / "nativo/android/app/src/main/res"
    for i, d in enumerate(["values", "values-en", "values-pt"]):
        (res / d).mkdir(parents=True, exist_ok=True)
        L = ['<?xml version="1.0" encoding="utf-8"?>', "<!-- Generado por herramientas/gen_textos_nativos.py desde nativo/textos.json: no editar a mano -->", "<resources>"]
        L += [f'    <string name="{k}">{xml_txt(v[i])}</string>' for k, v in T.items()]
        (res / d / "strings.xml").write_text("\n".join(L + ["</resources>", ""]), encoding="utf-8")
    kt = ["// Generado por herramientas/gen_textos_nativos.py (tabla NOVEDADES de app/rastreo.html): no editar a mano", "package com.custodiapp.campo.data", "",
          "/** Novedad: nombre en español (el que viaja al servidor), English, Português y el estado que deja al servicio. */",
          "data class Novedad(val es: String, val en: String, val pt: String, val estado: String)",
          "data class GrupoNovedad(val es: String, val en: String, val pt: String, val items: List<Novedad>)", "", "val NOVEDADES = listOf("]
    for (g, it) in N:
        kt.append(f"    GrupoNovedad({kstr(g[0])}, {kstr(g[1])}, {kstr(g[2])}, listOf(")
        kt += [f"        Novedad({kstr(n[0])}, {kstr(n[1])}, {kstr(n[2])}, {kstr(e)})," for n, e in it]
        kt.append("    )),")
    kt.append(")")
    (R / "nativo/android/app/src/main/java/com/custodiapp/campo/data/Novedades.kt").write_text("\n".join(kt) + "\n", encoding="utf-8")
    ios = R / "nativo/ios/Campo"; ios.mkdir(parents=True, exist_ok=True)
    X = {"sourceLanguage": "es", "version": "1.0", "strings": {}}
    for k, v in T.items():
        X["strings"][k] = {"extractionState": "manual", "localizations": {lg: {"stringUnit": {"state": "translated", "value": ios_fmt(v[i])}} for i, lg in enumerate(["es", "en", "pt"])}}
    (ios / "Localizable.xcstrings").write_text(json.dumps(X, ensure_ascii=False, indent=2, sort_keys=True) + "\n", encoding="utf-8")
    sw = ["// Generado por herramientas/gen_textos_nativos.py (tabla NOVEDADES de app/rastreo.html): no editar a mano", "import Foundation", "",
          "struct Novedad: Hashable { let es: String; let en: String; let pt: String; let estado: String }",
          "struct GrupoNovedad: Hashable { let es: String; let en: String; let pt: String; let items: [Novedad] }", "", "let NOVEDADES: [GrupoNovedad] = ["]
    for (g, it) in N:
        sw.append(f"    GrupoNovedad(es: {kstr(g[0])}, en: {kstr(g[1])}, pt: {kstr(g[2])}, items: [")
        sw += [f"        Novedad(es: {kstr(n[0])}, en: {kstr(n[1])}, pt: {kstr(n[2])}, estado: {kstr(e)})," for n, e in it]
        sw.append("    ]),")
    sw.append("]")
    (ios / "Novedades.swift").write_text("\n".join(sw) + "\n", encoding="utf-8")
    C = ciudades()
    kc = ["// Generado por herramientas/gen_textos_nativos.py (PAIS_CIU e IATA de app/rastreo.html): no editar a mano", "package com.custodiapp.campo.data", "",
          "/** Código corto de cada ciudad (como la web): «Villa Del Rosario (Norte de Santander)» -> «VRS». */", "val CODIGOS_CIUDAD: Map<String, String> = hashMapOf("]
    kc += [f"    {kstr(k)} to {kstr(v)}," for k, v in sorted(C.items())]
    kc.append(")")
    kc += ["", "/** 1.5.18: coordenadas de cada ciudad (PAIS_CIU y CCOORD de la web) para trazar la ruta: «Ciudad (Estado)» o «Ciudad» -> lat,lon. */", "val COORD_CIUDAD: Map<String, String> = hashMapOf("]
    kc += [f"    {kstr(k)} to {kstr(f'{v[0]},{v[1]}')}," for k, v in sorted(ciudades.coords.items())]
    kc.append(")")
    (R / "nativo/android/app/src/main/java/com/custodiapp/campo/data/Ciudades.kt").write_text("\n".join(kc) + "\n", encoding="utf-8")
    sc = ["// Generado por herramientas/gen_textos_nativos.py (PAIS_CIU e IATA de app/rastreo.html): no editar a mano", "import Foundation", "",
          "let CODIGOS_CIUDAD: [String: String] = ["] + [f"    {kstr(k)}: {kstr(v)}," for k, v in sorted(C.items())] + ["]"]
    (R / "nativo/ios/Campo/Ciudades.swift").write_text("\n".join(sc) + "\n", encoding="utf-8")
    print(f"Textos nativos: {len(T)} textos × 3 idiomas, {sum(len(it) for _, it in N)} novedades, {len(C)} códigos de ciudad")

if __name__ == "__main__": main()
