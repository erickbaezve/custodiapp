#!/usr/bin/env python3
"""Revisa que TODO texto en español de app/rastreo.html tenga traducción (English y Português).
Uso:  python3 herramientas/verificar_i18n.py        (lista lo que falta; código de salida 1 si falta algo)
Cómo agregar lo que falta: herramientas/LEEME_i18n.md  (una fila [es, en, pt] en i18n_auto.json y luego gen_i18n.py)."""
import re, os, sys, json, subprocess, tempfile
R = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
src = open(os.path.join(R, 'app', 'rastreo.html'), encoding='utf-8').read() + '\n' + open(os.path.join(R, 'servidor', 'seguimiento.js'), encoding='utf-8').read()
cands = set()
def add(t):
    t = re.sub(r'^[>\s]+', '', t)
    t = re.sub(r'&[a-z#0-9]+;', ' ', t); cands.add(re.sub(r'\s+', ' ', t).strip())
for m in re.finditer(r'"((?:[^"\\\n]|\\.)*)"|\'((?:[^\'\\\n]|\\.)*)\'', src):
    s = m.group(1) if m.group(1) is not None else m.group(2)
    s = s.replace("\\'", "'").replace('\\"', '"')
    for a in re.finditer(r'(?:placeholder|title|aria-label|alt)=\\?["\']([^"\'<>\\]+)', s): add(a.group(1))
    for t in re.split(r'<[^>]*>', s): add(t)
import glob
for f in [x for x in glob.glob(os.path.join(R,'licencias','*.php')) if not x.endswith('i18n_correo.php')]:
    for m in re.finditer(r'"((?:[^"\\\n]|\\.)*)"|\'((?:[^\'\\\n]|\\.)*)\'', open(f,encoding='utf-8',errors='ignore').read()):
        s=m.group(1) if m.group(1) is not None else m.group(2)
        s=s.replace("\\'","'").replace('\\"','"')
        for a in re.finditer(r'(?:placeholder|title|aria-label|alt)=\\?["\']([^"\'<>\\]+)', s): add(a.group(1))
        for t in re.split(r'<[^>]*>', s): add(t)
for f in glob.glob(os.path.join(R,'servidor','api','*.php'))+glob.glob(os.path.join(R,'servidor','lib','*.php')):
    for m in re.finditer(r"(?:'((?:[^'\\\n]|\\.){12,200})'|\"((?:[^\"\\\n]|\\.){12,200})\")", open(f,encoding='utf-8',errors='ignore').read()):
        t=(m.group(1) or m.group(2)).replace("\\'","'").strip()
        if ' ' in t and re.search(r'[áéíóúñ]|\\b(Escriba|No se|Debe|Ingrese|Seleccione)',t) and not re.search(r'[$<>{}]|SELECT|INSERT|\\.php|=>',t): cands.add(t)
ES = re.compile(r'[áéíóúñ¿¡]|\b(de|del|la|el|los|las|en|con|para|por|que|se|su|un|una|al|y|o|no|sin|más|este|esta|ver|nuevo|nueva|agregar|editar|borrar|guardar|cancelar|enviar|buscar|nombre|fecha|estado|tipo|clave|usuario|correo|teléfono|empresa|servicio|ruta|todos|ninguno|entrada|salida|turno)\b', re.I)
NOMBRE = re.compile(r"^[A-ZÁÉÍÓÚÑ][a-záéíóúñ]+( [A-ZÁÉÍÓÚÑ][a-záéíóúñ]+){0,3}( \([^)]*\))?$")
ign = set()
f = os.path.join(R, 'herramientas', 'i18n_ignorar.txt')
if os.path.exists(f): ign = {l.strip() for l in open(f, encoding='utf-8') if l.strip() and not l.startswith('#')}
def util(t):
    if len(t) < 3 or len(t) > 900 or t in ign or '|' in t or NOMBRE.match(t): return False
    if t.startswith(('"', '<', ')', '%', '_', '.')) or '="' in t: return False
    if re.search(r'[{}\\$]|=>|\(\)|\bfunction\b|\breturn\b|\.php|\.css|\.js\b|https?:|<\?|\?>|::|->|;\s*$|rgba?\(|px\b', t) and not re.search(r'\{\{\d\}\}', t): return False
    if not re.search(r'[A-Za-zÁ-ÿ]{3}', t) or re.fullmatch(r'[a-z_0-9\-./#@%+: ,]+', t): return False
    return bool(ES.search(t))
L = sorted(t for t in cands if util(t))
tmp = tempfile.NamedTemporaryFile('w', suffix='.json', delete=False, encoding='utf-8'); json.dump(L, tmp); tmp.close()
js = r"""const fs=require('fs');global.localStorage={getItem:()=>process.env.IDI};global.document={documentElement:{},body:null,addEventListener(){}};global.window={};
require(process.env.RR+'/servidor/rcc-i18n.js');const L=JSON.parse(fs.readFileSync(process.env.TT,'utf8'));
console.log(JSON.stringify(L.filter(t=>window.rccTr(t)===null)))"""
falta = {}
for idi in ('en', 'pt'):
    o = subprocess.run(['node', '-e', js], capture_output=True, text=True, env=dict(os.environ, IDI=idi, RR=R, TT=tmp.name))
    for t in json.loads(o.stdout or '[]'): falta[t] = 1
os.unlink(tmp.name)
if falta:
    print('FALTAN %d textos por traducir (agréguelos a herramientas/i18n_auto.json):' % len(falta))
    for t in sorted(falta): print('  -', t[:int(__import__('os').environ.get('VLEN','160'))])
    sys.exit(1)
print('i18n OK: todos los textos revisados (%d) tienen traducción.' % len(L))
