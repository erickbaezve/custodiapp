// Si se define RCC_SERVIDOR (ej. https://rastreo.cliente.com/), el APK abre directo ese servidor.
// Si no, la app pregunta la dirección la primera vez.
const fs = require("fs");
const c = JSON.parse(fs.readFileSync("capacitor.config.json", "utf8"));
let u = (process.env.RCC_SERVIDOR || "").trim();
if (u) { if (!/^https?:\/\//.test(u)) u = "https://" + u; if (!u.endsWith("/")) u += "/"; c.server.url = u; c.server.allowNavigation = [new URL(u).host]; }
else delete c.server.url;
fs.writeFileSync("capacitor.config.json", JSON.stringify(c, null, 2));
console.log("Servidor:", u || "(se pregunta al abrir)");
