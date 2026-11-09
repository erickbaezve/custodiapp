const { contextBridge, ipcRenderer } = require("electron");
// Solo las pantallas locales (configurar / sin conexión) usan esto
contextBridge.exposeInMainWorld("rccEscritorio", {
  probar: (url) => ipcRenderer.invoke("rcc:probar", url),
  guardar: (url) => ipcRenderer.invoke("rcc:guardar", url),
  reintentar: () => ipcRenderer.invoke("rcc:reintentar"),
  escritorio: true
});
