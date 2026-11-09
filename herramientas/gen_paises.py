#!/usr/bin/env python3
"""Fuente única: herramientas/paises.json -> app/rastreo.html (entre /*PD*/ y /*FIN_PD*/) y servidor/lib/paises.json"""
import json, re, os
R = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
d = json.load(open(R + '/herramientas/paises.json', encoding='utf-8'))
lit = json.dumps(d, ensure_ascii=False, separators=(',', ':'))
p = R + '/app/rastreo.html'; s = open(p, encoding='utf-8').read()
s2 = re.sub(r'/\*PD\*/.*?/\*FIN_PD\*/', lambda m: '/*PD*/var PAIS_CIU=' + lit + ';/*FIN_PD*/', s, flags=re.S)
if s2 != s: open(p, 'w', encoding='utf-8').write(s2)
open(R + '/servidor/lib/paises.json', 'w', encoding='utf-8').write(lit)
print('paises:', len(d), 'ciudades:', sum(len(v) for v in d.values()))
