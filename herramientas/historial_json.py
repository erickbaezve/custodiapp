#!/usr/bin/env python3
"""1.7.3: genera licencias/historial.json (historial completo de versiones, la más nueva primero) desde docs/MANUAL.md §23.
Lo usa el panel de licencias (Actualizar → Historial de versiones). empaquetar.py lo ejecuta en cada paquete."""
import json, os, re
BASE = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
md = open(os.path.join(BASE, 'docs', 'MANUAL.md'), encoding='utf-8').read()
i = md.index('## 23. Historial de versiones')
filas = []
for n, l in enumerate(md[i:].splitlines()):
    if not l.startswith('|') or l.startswith('| Versión') or l.startswith('| ---'):
        if filas and l.startswith('## '): break
        continue
    c = [x.strip() for x in l.strip().strip('|').split('|', 1)]
    if len(c) < 2: continue
    ver = c[0].replace('**', '').strip()
    m = re.match(r'v(\d+)', ver)
    clave = int(m.group(1)) if m else 0
    filas.append({'k': clave, 'n': n, 'v': ver, 't': c[1].strip()})
filas.sort(key=lambda f: (-f['k'], -f['n']))
out = [{'v': f['v'], 't': f['t']} for f in filas]
json.dump(out, open(os.path.join(BASE, 'licencias', 'historial.json'), 'w', encoding='utf-8'), ensure_ascii=False, indent=0)
print(f'historial.json: {len(out)} versiones (la más nueva: {out[0]["v"]})')
