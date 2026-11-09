#!/usr/bin/env python3
"""Genera servidor/rcc-i18n.js y licencias/rcc-i18n.js (traducción de la interfaz) desde herramientas/i18n_filas.py"""
import os, sys, json, re
R = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
sys.path.insert(0, R + '/herramientas')
from i18n_filas import FILAS
from i18n_extra import FILAS2, REGLAS
FILAS = list(FILAS) + list(FILAS2)
import json as _j
FILAS += [tuple(x) for x in _j.load(open(R + '/herramientas/i18n_auto.json', encoding='utf-8'))]
from i18n_licencias import FILAS_L, REGLAS_L, FILAS_PHP
FILAS += [tuple(x) for x in FILAS_L] + [tuple(x) for x in FILAS_PHP]
REGLAS = list(REGLAS) + list(REGLAS_L)
D = {}
for es, en, pt in FILAS: D[es] = [en, pt]
REGLAS = sorted(REGLAS, key=lambda r: 0 if re.search(r'\((ejemplo|opcional|abastecimiento)\)$', r[0]) else 1)
RG = []
for es, en, pt in REGLAS:
    rx = '^'
    for ch in re.split(r'([%#])', es):
        rx += '([^·]+?)' if ch == '%' else ('([\\d.,]+)' if ch == '#' else re.escape(ch))
    rx += '$'
    def _ph(t):
        if '$' in t or ('#' not in t and '%' not in t): return t
        n = [0]
        def f(m): n[0] += 1; return '$' + str(n[0])
        return re.sub(r'[#%]', f, t)
    RG.append([rx, _ph(en), _ph(pt)])
js = r'''/* Custodiapp — idioma de la interfaz (generado por herramientas/gen_i18n.py; no editar a mano).
   Español es el idioma base: sin cambios. En English / Português se traducen los textos conocidos al aparecer en pantalla;
   lo que no está en el diccionario queda en español. */
(function () {
  "use strict";
  var L = "es"; var G = null; try { G = localStorage.getItem("rcc_lang"); } catch (e) {}
  L = G || "es";
  if (!G && /seguimiento/.test(location.pathname)) { var nv = String(navigator.language || "es").slice(0, 2).toLowerCase(); if (nv === "en" || nv === "pt") L = nv; }
  if (!/^(es|en|pt)$/.test(L)) L = "es";
  window.rccLang = L;
  function ck(l) { try { document.cookie = "rcc_lang=" + l + ";path=/;max-age=31536000;samesite=lax"; } catch (e) {} }
  if (G) ck(L);
  window.rccSetLang = function (l) { try { localStorage.setItem("rcc_lang", l); } catch (e) {} ck(l); location.reload(); };
  /* Selector de idioma en el pie de las páginas fuera de la aplicación (panel de licencias, seguimiento público, instalador, baja) */
  function pieIdioma(f0) {
    try {
      var f = f0 && f0.nodeType === 1 ? f0 : null;
      if (!f) {
        if (document.getElementById("app") || document.querySelector("footer.cr") || document.querySelector(".rcc-lgft") || /seguimiento/.test(location.pathname)) return;
        f = document.querySelector("footer") || document.querySelector(".pie");
      } else { var o = f.querySelector(".rcc-lgft"); if (o) o.remove(); }
      if (!f) { f = document.createElement("footer"); f.style.cssText = "text-align:center;font-size:12px;padding:18px 12px 26px;opacity:.9"; f.appendChild(document.createTextNode("© " + new Date().getFullYear() + " Custodiapp")); document.body.appendChild(f); }
      var s = document.createElement("span"); s.className = "rcc-lgft"; s.setAttribute("role", "group"); s.setAttribute("aria-label", "Idioma / Language"); s.style.cssText = "display:inline-flex;gap:6px;align-items:center;flex-wrap:wrap;margin-left:10px";
      [["es", "Español"], ["en", "English"], ["pt", "Português"]].forEach(function (x, i) {
        if (i) { var d = document.createElement("span"); d.textContent = "·"; d.style.opacity = ".5"; s.appendChild(d); }
        var b = document.createElement("button"); b.type = "button"; b.textContent = x[1]; b.setAttribute("aria-pressed", String(L === x[0]));
        b.style.cssText = "all:unset;cursor:" + (L === x[0] ? "default" : "pointer") + ";text-decoration:" + (L === x[0] ? "none" : "underline") + ";font-weight:" + (L === x[0] ? "700" : "400") + ";color:inherit";
        b.onclick = function () { if (L !== x[0]) window.rccSetLang(x[0]); }; s.appendChild(b);
      });
      f.appendChild(s);
    } catch (e) {}
  }
  window.rccPieIdioma = pieIdioma;
  if (document.readyState !== "loading") pieIdioma(); else document.addEventListener("DOMContentLoaded", function () { pieIdioma(); });
  if (L === "es") return;
  document.documentElement.lang = L;
  var D = __DICT__, RG = __RG__, I = L === "en" ? 0 : 1;
  for (var q = 0; q < RG.length; q++) RG[q][0] = new RegExp(RG[q][0]);
  function dic(k) { var v = D[k]; return v ? v[I] : null; }
  function rg(k, prof) {
    for (var i = 0; i < RG.length; i++) {
      var m = RG[i][0].exec(k); if (!m) continue;
      var t = RG[i][I + 1];
      return t.replace(/\{(\d)\}|\$(\d)/g, function (x, a, b) { var g = m[a || b] || ""; return a ? (core(g, prof + 1) || g) : g; });
    }
    return null;
  }
  function core(k, prof) {
    if (!k || prof > 4) return null;
    var v = dic(k); if (v !== null) return v;
    v = rg(k, prof); if (v !== null) return v;
    if (k.indexOf(" · ") > 0) {
      var ps = k.split(" · "), ch = false;
      for (var i = 0; i < ps.length; i++) { var r = core(ps[i], prof + 1); if (r !== null) { ps[i] = r; ch = true; } }
      if (ch) return ps.join(" · ");
    }
    var sp = [[/\n/, "\n"], [/(?<=[.!?])\s+(?=\S)/, " "], [/:\s+/, ": "]];
    for (var z = 0; z < sp.length; z++) {
      var pz = k.split(sp[z][0]); if (pz.length < 2 || pz.length > 12) continue;
      var c2 = false, tt = pz.map(function (x) { var r = core(x.replace(/^\s+|\s+$/g, ""), prof + 1); if (r !== null) { c2 = true; return r; } return x; });
      if (c2) return tt.join(sp[z][1]);
    }
    var mm = /^([^A-Za-zÁ-ÿ0-9¿¡(+]+)(.+)$/.exec(k);
    if (mm) { var r2 = core(mm[2], prof + 1); if (r2 !== null) return mm[1] + r2; }
    return null;
  }
  function tr(s) {
    var m = /^(\s*)(\+\s)?([\s\S]*?)(\s·\s\d+|\s\(\d+\)|\s·)?(\s*)$/.exec(s); if (!m || !m[3]) return null;
    var k = (m[2] ? "+ " : "") + m[3], v = core(k, 0);
    if (v === null) { v = core(m[3], 0); if (v !== null && m[2]) v = "+ " + v; }
    if (v === null) { v = core(s.replace(/^\s+|\s+$/g, ""), 0); if (v === null) return null; return m[1] + v + m[5]; }
    return m[1] + v + (m[4] || "") + m[5];
  }
  window.rccTr = tr;
  var ATTR = ["placeholder", "title", "aria-label", "data-l", "alt"];
  function nodo(n) {
    if (n.nodeType === 3) { var p = n.parentNode, t = p && p.nodeName; if (t === "SCRIPT" || t === "STYLE" || t === "TEXTAREA") return; var r = tr(n.nodeValue); if (r !== null && r !== n.nodeValue) n.nodeValue = r; return; }
    if (n.nodeType !== 1) return; var t2 = n.nodeName; if (t2 === "SCRIPT" || t2 === "STYLE") return;
    for (var i = 0; i < ATTR.length; i++) { var v = n.getAttribute(ATTR[i]); if (v) { var r2 = tr(v); if (r2 !== null && r2 !== v) n.setAttribute(ATTR[i], r2); } }
    for (var c = n.firstChild; c; c = c.nextSibling) nodo(c);
  }
  var pend = false, cola = [];
  function lote() { pend = false; var q = cola; cola = []; for (var i = 0; i < q.length; i++) if (q[i].isConnected !== false) nodo(q[i]); }
  function iniciar() {
    nodo(document.body);
    new MutationObserver(function (ms) {
      for (var i = 0; i < ms.length; i++) { var m = ms[i]; if (m.type === "characterData" || m.type === "attributes") cola.push(m.target); else for (var j = 0; j < m.addedNodes.length; j++) cola.push(m.addedNodes[j]); }
      if (!pend) { pend = true; (window.requestAnimationFrame || setTimeout)(lote); }
    }).observe(document.body, { childList: true, subtree: true, characterData: true, attributes: true, attributeFilter: ATTR });
  }
  if (document.body) iniciar(); else document.addEventListener("DOMContentLoaded", iniciar);
})();
'''.replace('__DICT__', json.dumps(D, ensure_ascii=False, separators=(',', ':'))).replace('__RG__', json.dumps(RG, ensure_ascii=False, separators=(',', ':')))
for dst in ('servidor/rcc-i18n.js', 'licencias/rcc-i18n.js'):
    open(R + '/' + dst, 'w', encoding='utf-8').write(js)
# Tabla para los correos del panel de licencias (PHP): solo textos de i18n_licencias.py, con %s como marcador
from i18n_licencias import FILAS_L, FILAS_PHP
T = {}
for es, en, pt in list(FILAS_L) + list(FILAS_PHP): T[es] = [en, pt]
import glob as _g
_src = ''.join(open(f, encoding='utf-8').read() for f in _g.glob(R + '/licencias/*.php') if not f.endswith('i18n_correo.php'))
for es, en, pt in FILAS:
    if len(es) > 3 and ("'" + es.replace("'", "\\'") + "'") in _src: T.setdefault(es, [en, pt])
php = '<?php\n/* Generado por herramientas/gen_i18n.py (no editar a mano): traducciones de los correos del panel de licencias. */\nreturn ' + json.dumps(T, ensure_ascii=False).replace('\\/', '/') + ';\n'
php = '<?php\n/* Generado por herramientas/gen_i18n.py (no editar a mano): traducciones de los correos del panel de licencias. */\nreturn ' + '[' + ','.join('%s=>[%s,%s]' % tuple("'" + x.replace('\\', '\\\\').replace("'", "\\'") + "'" for x in (k, v[0], v[1])) for k, v in T.items()) + '];\n'
open(R + '/licencias/i18n_correo.php', 'w', encoding='utf-8').write(php)
print('i18n:', len(D), 'frases')
