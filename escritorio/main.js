// Custodiapp · programa para Windows y Mac.
// Abre la aplicación de su servidor (cPanel, Google Cloud o AWS). La app guarda los datos en el equipo,
// funciona sin internet y sincroniza sola cuando vuelve la conexión.
const { app, BrowserWindow, Menu, shell, ipcMain, session, dialog, net } = require("electron");
const path = require("path");
const fs = require("fs");

const CONF = path.join(app.getPath("userData"), "configuracion.json");
// Para entregar el programa ya configurado a un cliente, escriba aquí su dirección (o déjelo vacío para preguntarla)
const SERVIDOR_FIJO = process.env.RCC_SERVIDOR || "";

function leerConf() { try { return JSON.parse(fs.readFileSync(CONF, "utf8")); } catch (e) { return {}; } }
function guardarConf(c) { fs.mkdirSync(path.dirname(CONF), { recursive: true }); fs.writeFileSync(CONF, JSON.stringify(c, null, 2)); }
function servidor() { return SERVIDOR_FIJO || leerConf().servidor || ""; }
function normalizar(u) { u = String(u || "").trim(); if (!u) return ""; if (!/^https?:\/\//i.test(u)) u = "https://" + u; if (!u.endsWith("/")) u += "/"; return u; }

let win = null;
if (!app.requestSingleInstanceLock()) app.quit();
app.on("second-instance", () => { if (win) { if (win.isMinimized()) win.restore(); win.focus(); } });

function crearVentana() {
  win = new BrowserWindow({
    width: 1320, height: 860, minWidth: 380, minHeight: 560,
    title: "Custodiapp", backgroundColor: "#eef1f4", show: false,
    icon: path.join(__dirname, "build", "icon.png"),
    webPreferences: { preload: path.join(__dirname, "preload.js"), contextIsolation: true, nodeIntegration: false, sandbox: true, spellcheck: true }
  });
  win.once("ready-to-show", () => win.show());
  // Enlaces externos (Google Maps, WhatsApp, llamadas, correo) se abren fuera del programa
  win.webContents.setWindowOpenHandler(({ url }) => { if (/^(https?|mailto|tel|whatsapp):/i.test(url)) shell.openExternal(url); return { action: "deny" }; });
  win.webContents.on("will-navigate", (e, url) => {
    const base = servidor();
    if (url.startsWith("file:") || (base && url.startsWith(base))) return;
    e.preventDefault(); if (/^(https?|mailto|tel|whatsapp):/i.test(url)) shell.openExternal(url);
  });
  win.webContents.on("did-fail-load", (e, code, desc, url, isMain) => {
    if (isMain && code !== -3) win.loadFile(path.join(__dirname, "pantallas", "sin-conexion.html"), { query: { servidor: servidor() } });
  });
  abrir();
}
function abrir() {
  const s = servidor();
  if (s) win.loadURL(s); else win.loadFile(path.join(__dirname, "pantallas", "configurar.html"));
}

ipcMain.handle("rcc:probar", async (_e, url) => {
  const u = normalizar(url);
  if (!u) return { ok: false, mensaje: "Escriba la dirección." };
  const prob = async (x) => { const r = await net.fetch(x + "api/index.php?r=estado", { cache: "no-store" }); const j = await r.json(); j._u = x; return j; };
  try {
    // sin http:// ni https:// se prueba primero https y, si falla, http (servidores con IP)
    let j; try { j = await prob(u); } catch (e) { if (/^https?:/i.test(String(url).trim())) throw e; j = await prob(u.replace(/^https:/, "http:")); }
    const uu = j._u;
    if (!j.ok) return { ok: false, mensaje: "El servidor respondió, pero la base de datos no está lista." };
    if (!j.instalado) return { ok: false, mensaje: "El servidor aún no está instalado. Abra " + u + "instalar.php en el navegador." };
    return { ok: true, url: uu, nombre: j.nombre || "" };
  } catch (e) { return { ok: false, mensaje: "No se pudo conectar con " + u + ". Revise la dirección y su internet." }; }
});
ipcMain.handle("rcc:guardar", async (_e, url) => { const c = leerConf(); c.servidor = normalizar(url); guardarConf(c); abrir(); return true; });
ipcMain.handle("rcc:reintentar", async () => { abrir(); return true; });

function menu() {
  const plantilla = [
    ...(process.platform === "darwin" ? [{ role: "appMenu" }] : []),
    { label: "Archivo", submenu: [
      { label: "Recargar", accelerator: "CmdOrCtrl+R", click: () => win && win.reload() },
      { label: "Cambiar servidor…", click: async () => {
          const r = await dialog.showMessageBox(win, { type: "question", buttons: ["Cancelar", "Cambiar"], defaultId: 1, message: "¿Cambiar la dirección del servidor?", detail: "Los cambios que aún no se enviaron se conservan en este equipo." });
          if (r.response === 1) { const c = leerConf(); delete c.servidor; guardarConf(c); win.loadFile(path.join(__dirname, "pantallas", "configurar.html")); }
        } },
      { type: "separator" }, process.platform === "darwin" ? { role: "close" } : { role: "quit", label: "Salir" }
    ] },
    { label: "Ver", submenu: [{ role: "zoomIn", label: "Acercar" }, { role: "zoomOut", label: "Alejar" }, { role: "resetZoom", label: "Tamaño normal" }, { type: "separator" }, { role: "togglefullscreen", label: "Pantalla completa" }, { role: "toggleDevTools", label: "Herramientas de soporte" }] },
    { label: "Ayuda", submenu: [{ label: "Versión " + app.getVersion(), enabled: false }] }
  ];
  Menu.setApplicationMenu(Menu.buildFromTemplate(plantilla));
}

app.whenReady().then(() => {
  // Permisos: ubicación (GPS del reporte), cámara (fotos) y notificaciones solo para su servidor
  session.defaultSession.setPermissionRequestHandler((wc, permiso, cb) => {
    const ok = ["geolocation", "media", "notifications", "clipboard-sanitized-write", "fullscreen"].includes(permiso);
    cb(ok && (wc.getURL().startsWith(servidor()) || wc.getURL().startsWith("file:")));
  });
  menu(); crearVentana();
  app.on("activate", () => { if (BrowserWindow.getAllWindows().length === 0) crearVentana(); });
});
app.on("window-all-closed", () => { if (process.platform !== "darwin") app.quit(); });
