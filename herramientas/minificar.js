#!/usr/bin/env node
/* Minifica los <script> y <style> en línea de servidor/index.html (opcional, lo llama construir_app.py).
   Requiere los paquetes terser y clean-css (npm i -g terser clean-css o NODE_PATH apuntando a ellos).
   Uso: node herramientas/minificar.js servidor/index.html */
"use strict";
const fs = require("fs");
const { minify } = require("terser");
const CleanCSS = require("clean-css");
const f = process.argv[2];
let html = fs.readFileSync(f, "utf8");
const antes = Buffer.byteLength(html);
(async () => {
  const partes = []; let i = 0;
  const re = /<(script|style)(\b[^>]*)>([\s\S]*?)<\/\1>/g; let m;
  while ((m = re.exec(html))) {
    partes.push(html.slice(i, m.index));
    const [todo, tag, attrs, cuerpo] = m;
    if (!cuerpo.trim() || /\bsrc=/.test(attrs) || (tag === "script" && /type=["']?(?!text\/javascript)[a-z]/i.test(attrs))) { partes.push(todo); i = re.lastIndex; continue; }
    let out;
    if (tag === "style") out = new CleanCSS({ level: 1 }).minify(cuerpo).styles;
    else {
      // Sin "toplevel": los nombres globales (usados por la versión instalada y por los atributos HTML) se conservan
      const r = await minify(cuerpo, { ecma: 5, compress: { passes: 2, drop_debugger: true }, mangle: true, format: { comments: /^!/, ascii_only: false } });
      out = r.code;
    }
    partes.push("<" + tag + attrs + ">" + out.replace(/<\/(script|style)/gi, "<\\/$1") + "</" + tag + ">");
    i = re.lastIndex;
  }
  partes.push(html.slice(i));
  html = partes.join("");
  fs.writeFileSync(f, html);
  console.log("minificado:", antes, "→", Buffer.byteLength(html), "bytes");
})().catch(e => { console.error("No se pudo minificar:", e.message); process.exit(1); });
