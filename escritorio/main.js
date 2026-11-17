// Custodiapp · programa para Windows y Mac.
// Abre la aplicación de su servidor (cPanel, Google Cloud o AWS). La app guarda los datos en el equipo,
// funciona sin internet y sincroniza sola cuando vuelve la conexión.
const { app, BrowserWindow, Menu, shell, ipcMain, session, dialog, net, Notification } = require("electron");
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
    // 1.9.20: debe ser un servidor de Custodiapp (responde su versión); otra página cualquiera no se acepta
    if (!j || typeof j.version !== "string" || !/^\d+\.\d+\.\d+$/.test(j.version)) return { ok: false, mensaje: "Esa dirección no es un servidor de Custodiapp. Revise la dirección que le dio su administrador." };
    if (!j.ok) return { ok: false, mensaje: "El servidor respondió, pero la base de datos no está lista." };
    if (!j.instalado) return { ok: false, mensaje: "El servidor aún no está instalado. Abra " + u + "instalar.php en el navegador." };
    return { ok: true, url: uu, nombre: j.nombre || "" };
  } catch (e) { return { ok: false, mensaje: "No se pudo conectar con " + u + ". Revise la dirección y su internet." }; }
});
// 1.9.20: la dirección se guarda una sola vez (después ni la pantalla ni el menú la cambian)
ipcMain.handle("rcc:guardar", async (_e, url) => { if (servidor()) { abrir(); return false; } const c = leerConf(); c.servidor = normalizar(url); c.registrado = new Date().toISOString(); guardarConf(c); abrir(); return true; });
ipcMain.handle("rcc:reintentar", async () => { abrir(); return true; });

function menu() {
  const plantilla = [
    ...(process.platform === "darwin" ? [{ role: "appMenu" }] : []),
    { label: "Archivo", submenu: [
      { label: "Recargar", accelerator: "CmdOrCtrl+R", click: () => win && win.reload() },
      { label: "Servidor y conexión…", click: async () => { // 1.9.20: solo muestra la dirección y comprueba la conexión; no se puede cambiar
          const s = servidor(); let est = "Sin comprobar";
          try { const r = await net.fetch(s + "api/index.php?r=estado", { cache: "no-store" }); const j = await r.json(); est = j && j.ok && j.instalado ? "Conectado" + (j.nombre ? " a " + j.nombre : "") + " · versión " + j.version : "El servidor respondió con un problema"; } catch (e) { est = "Sin conexión: el programa sigue funcionando con los datos guardados y envía los cambios al volver internet."; }
          dialog.showMessageBox(win, { type: "info", buttons: ["Aceptar"], message: "Servidor de Custodiapp", detail: (s || "—") + "\n\n" + est + "\n\nLa dirección quedó registrada al instalar y no se puede cambiar. Para usar otro servidor, desinstale el programa y vuelva a instalarlo." });
        } },
      { type: "separator" }, process.platform === "darwin" ? { role: "close" } : { role: "quit", label: "Salir" }
    ] },
    // 1.9.22: menú Edición (copiar, pegar, cortar, deshacer, seleccionar todo). Sin él, en Mac Cmd+C y Cmd+V no hacen nada
    { label: "Edición", submenu: [{ role: "undo", label: "Deshacer" }, { role: "redo", label: "Rehacer" }, { type: "separator" }, { role: "cut", label: "Cortar" }, { role: "copy", label: "Copiar" }, { role: "paste", label: "Pegar" }, { role: "selectAll", label: "Seleccionar todo" }] },
    { label: "Ver", submenu: [{ role: "zoomIn", label: "Acercar" }, { role: "zoomOut", label: "Alejar" }, { role: "resetZoom", label: "Tamaño normal" }, { type: "separator" }, { role: "togglefullscreen", label: "Pantalla completa" }, { role: "toggleDevTools", label: "Herramientas de soporte" }] },
    { label: "Ayuda", submenu: [{ label: "Versión " + app.getVersion(), enabled: false }] }
  ];
  Menu.setApplicationMenu(Menu.buildFromTemplate(plantilla));
}

app.whenReady().then(() => {
  // Permisos: ubicación (GPS del reporte), cámara (fotos) y notificaciones solo para su servidor
  session.defaultSession.setPermissionRequestHandler((wc, permiso, cb) => {
    const ok = ["geolocation", "media", "notifications", "clipboard-sanitized-write", "clipboard-read", "fullscreen"].includes(permiso); // 1.9.22: también leer el portapapeles (pegar)
    cb(ok && (wc.getURL().startsWith(servidor()) || wc.getURL().startsWith("file:")));
  });
  // 1.9.22: los documentos (PDF, Excel) se guardan en la carpeta Descargas y un aviso dice dónde quedaron
  session.defaultSession.on("will-download", (_e, item) => {
    const dir = app.getPath("downloads"), base = item.getFilename() || "archivo", ext = path.extname(base), nom = path.basename(base, ext);
    let destino = path.join(dir, base), i = 1; while (fs.existsSync(destino)) destino = path.join(dir, nom + " (" + (i++) + ")" + ext);
    item.setSavePath(destino);
    item.once("done", (_e2, estado) => {
      if (estado !== "completed") return;
      try { const n = new Notification({ title: "Descarga lista", body: "Guardado en Descargas: " + path.basename(destino) + ". Toque para verlo." }); n.on("click", () => shell.showItemInFolder(destino)); n.show(); } catch (x) {}
    });
  });
  menu(); crearVentana();
  app.on("activate", () => { if (BrowserWindow.getAllWindows().length === 0) crearVentana(); });
});
app.on("window-all-closed", () => { if (process.platform !== "darwin") app.quit(); });
