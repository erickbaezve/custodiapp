/* Service worker: la aplicación abre sin internet y las fotos se ven aunque no se hayan subido. */
var VER = "rcc-app-v388";
var FOTOS = "rcc-fotos-v1";
var EXT = "rcc-ext-v1";
var SHELL = ["./", "index.html", "rcc-offline.js", "rcc-i18n.js", "rcc-offline.css", "manifest.webmanifest", "icons/icon-192.png", "icons/icon-512.png"];

self.addEventListener("install", function (e) {
  // app.js y app.css llevan una huella en la dirección (app.js?v=…): se leen de index.html para tenerlos sin conexión
  e.waitUntil(caches.open(VER).then(function (c) {
    return c.addAll(SHELL).then(function () { return fetch("index.html", { cache: "no-cache" }); }).then(function (r) { return r.text(); }).then(function (t) {
      var u = (t.match(/(?:app\.js|app\.css)\?v=[a-f0-9]+/g) || []); return c.addAll(u);
    }).catch(function () {});
  }).then(function () { return self.skipWaiting(); }));
});
self.addEventListener("activate", function (e) {
  e.waitUntil(caches.keys().then(function (k) {
    return Promise.all(k.filter(function (n) { return n.indexOf("rcc-app-") === 0 && n !== VER; }).map(function (n) { return caches.delete(n); }));
  }).then(function () { return self.clients.claim(); }));
});

self.addEventListener("fetch", function (e) {
  var req = e.request;
  if (req.method !== "GET") return;
  var url = new URL(req.url);
  var mismo = url.origin === self.location.origin;
  // Fotos: se sirven por la API (sin depender de reglas de reescritura del hosting) y se guardan en caché
  if (mismo && ((url.pathname.indexOf("/api/") >= 0 && /(^|[?&])r=foto&id=[a-f0-9]{32}$/.test(url.search)) || /\/blob\/[a-f0-9]{32}$/.test(url.pathname))) { e.respondWith(foto(req)); return; }
  if (mismo && url.pathname.indexOf("/api/") >= 0) return; // la API siempre va a la red
  // Otras aplicaciones del mismo dominio (panel de licencias, instalador, archivos PHP) nunca pasan por este service worker
  var base = self.registration.scope.replace(location.origin, "");
  if (mismo && (url.pathname.indexOf(base) !== 0 || /\/licencias(\/|$)|\.php$/i.test(url.pathname))) return;
  if (mismo && /\/blob\/[a-f0-9]{32}$/.test(url.pathname)) { e.respondWith(foto(req)); return; }
  if (mismo && (req.mode === "navigate" || /\/(index\.html|rcc-offline\.js|rcc-offline\.css)?$/.test(url.pathname))) { e.respondWith(redPrimero(req)); return; }
  // 1.9.68 (DEP-01): librerías propias con versión en la ruta (Leaflet, SheetJS): caché que no se borra al actualizar, para el mapa sin señal
  if (mismo && /\/vendor\/[a-z0-9.-]+\//.test(url.pathname)) { e.respondWith(cacheYActualiza(req, EXT)); return; }
  if (mismo) { e.respondWith(cacheYActualiza(req, VER)); return; }
  if (/cdnjs\.cloudflare\.com|fonts\.(googleapis|gstatic)\.com/.test(url.host)) e.respondWith(cacheYActualiza(req, EXT));
});

function redPrimero(req) {
  // "no-cache": revalida siempre con el servidor, así una versión nueva se ve al recargar
  return fetch(req.url, { cache: "no-cache", credentials: "same-origin" }).then(function (r) {
    if (r && r.ok) { var c = r.clone(); caches.open(VER).then(function (x) { x.put(req.mode === "navigate" ? "index.html" : req, c); }); }
    return r;
  }).catch(function () {
    return caches.match(req, { ignoreSearch: true }).then(function (r) { return r || caches.match("index.html"); }).then(function (r) { return r || fetch(req); });
  });
}
function cacheYActualiza(req, nombre) {
  return caches.open(nombre).then(function (c) {
    return c.match(req).then(function (hit) {
      var red = fetch(req).then(function (r) { if (r && (r.ok || r.type === "opaque")) c.put(req, r.clone()); return r; }).catch(function () { return hit; });
      return hit || red;
    });
  });
}
function rango(req, r) {
  // El audio exige respuestas 206 cuando pide un rango de bytes (Chrome y Safari); sin esto la nota no suena
  var h = req.headers.get("range"), m = h && /bytes=(\d*)-(\d*)/.exec(h);
  if (!m || !r || r.status !== 200) return Promise.resolve(r);
  return r.clone().blob().then(function (b) {
    var n = b.size, ini = m[1] === "" ? Math.max(0, n - parseInt(m[2], 10)) : parseInt(m[1], 10), fin = (m[1] !== "" && m[2] !== "") ? Math.min(parseInt(m[2], 10), n - 1) : n - 1;
    if (isNaN(ini) || ini >= n || ini > fin) return new Response("", { status: 416, headers: { "Content-Range": "bytes */" + n } });
    return new Response(b.slice(ini, fin + 1), { status: 206, headers: { "Content-Type": r.headers.get("Content-Type") || b.type || "audio/webm", "Content-Range": "bytes " + ini + "-" + fin + "/" + n, "Content-Length": String(fin - ini + 1), "Accept-Ranges": "bytes" } });
  });
}
function foto(req) {
  return caches.open(FOTOS).then(function (c) {
    return c.match(req.url).then(function (hit) {
      if (hit) return rango(req, hit);
      return fetch(req.url, { credentials: "same-origin" }).then(function (r) { if (r.ok) c.put(req.url, r.clone()); return rango(req, r); })
        .catch(function () { return new Response("", { status: 504 }); });
    });
  });
}
// Al tocar una notificación (chat, alertas) se abre o enfoca la app
// 1.8.1: notificaciones push del panel «Notificaciones push» (custodios y choferes). Llegan aunque la app esté cerrada.
self.addEventListener("push", function (e) {
  var d = {}; try { d = e.data ? e.data.json() : {}; } catch (x) { d = { t: e.data ? e.data.text() : "" }; }
  e.waitUntil(self.registration.showNotification(d.t || "Custodiapp", { body: d.b || "", icon: "icons/icon-192.png", badge: "icons/icon-192.png", tag: d.id || undefined, renotify: true, requireInteraction: true, data: { u: d.u || "./" } }));
});
self.addEventListener("notificationclick", function (e) {
  e.notification.close();
  e.waitUntil(self.clients.matchAll({ type: "window", includeUncontrolled: true }).then(function (L) { for (var i = 0; i < L.length; i++) { if ("focus" in L[i]) return L[i].focus(); } return self.clients.openWindow ? self.clients.openWindow((e.notification.data && e.notification.data.u) || "./") : null; }));
});
