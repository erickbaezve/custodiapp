/* Custodiapp — capa sin conexión.
   Guarda todo en este equipo (IndexedDB), registra cada cambio en una cola y lo envía al servidor
   apenas hay internet. Ofrece a la aplicación la misma interfaz que usaba el prototipo. */
/* 1.6.39: aplica el tema (claro/oscuro) antes de dibujar el ingreso; la app lo vuelve a aplicar al cargar */
try { (function () { var tm = localStorage.getItem("rcc_tema") || "auto", hh = new Date().getHours(); document.documentElement.setAttribute("data-theme", tm === "auto" ? (hh >= 19 || hh < 6 ? "dark" : "light") : tm); })(); } catch (e) {}
(function () {
  "use strict";
  /* 1.9.22: en la app nativa, íconos de la barra del teléfono siempre claros (el encabezado es oscuro), también en el ingreso y con el teléfono en modo claro */
  try { var SB = window.Capacitor && window.Capacitor.Plugins && window.Capacitor.Plugins.SystemBars; if (SB && SB.setStyle) { SB.setStyle({ style: "DARK" }); document.addEventListener("visibilitychange", function () { if (document.visibilityState === "visible") try { SB.setStyle({ style: "DARK" }); } catch (e) {} }); } } catch (e) {}

  /* Pantalla «Cargando…»: pinta de inmediato los colores, el logo y el nombre guardados en el equipo (antes de que cargue la aplicación) */
  (function () {
    try {
      var C = JSON.parse(localStorage.getItem("rcc_col") || "null"), el = document.documentElement;
      if (C && C.v && /^#[0-9a-f]{6}$/i.test(C.v["--accent"] || "")) {
        for (var k in C.v) if (/^--(accent|accent-ink|bar|bar-ink|acc-bar|acc-txt|c-bar|c-bar-ink|c-acc-bar)$/.test(k) && /^#[0-9a-f]{6}$/i.test(C.v[k])) el.style.setProperty(k, C.v[k]);
        if (C.d === "claro" || C.d === "oscuro") el.setAttribute("data-bar", C.d);
      }
    } catch (e) {}
    function pinta() {
      var b = document.querySelector("#app header.top .brand"), l = document.querySelector("#app .ldrp");
      if (!b || !l) return false;
      try {
        var K = JSON.parse(localStorage.getItem("rcc_marca") || "null") || {}, logo = /^data:image\/(png|jpeg|webp);base64,/.test(K.logo || "") ? K.logo : "", modo = K.modo || "ambos", nom = String(K.sistema || "Custodiapp");
        var conLogo = logo && modo !== "texto", conTxt = !(modo === "logo" && logo);
        b.className = "brand sys m-" + (/^(ambos|logo|texto)$/.test(modo) ? modo : "ambos"); b.textContent = "";
        if (conLogo) { var im = document.createElement("img"); im.className = "slogo" + (K.fondo ? " fd" : ""); im.alt = nom; im.src = logo; b.appendChild(im); } else b.appendChild(document.createElement("i"));
        if (conTxt) { var sp = document.createElement("span"); sp.className = "snm"; var s1 = document.createElement("span"); s1.textContent = nom; sp.appendChild(s1); b.appendChild(sp); }
      } catch (e) {}
      return true;
    }
    if (!pinta() && window.MutationObserver) {
      var mo = new MutationObserver(function () { if (pinta()) mo.disconnect(); });
      mo.observe(document.documentElement, { childList: true, subtree: true });
      document.addEventListener("DOMContentLoaded", function () { pinta(); mo.disconnect(); });
    }
  })();
  try { window.__rccCol = JSON.parse(localStorage.getItem("rcc_colpub") || "null"); } catch (x) {}
  try { if (localStorage.getItem("rcc_tple") === "moderna") { var tpE = function () { document.body && document.body.classList.add("tpl-mod"); }; if (document.body) tpE(); else document.addEventListener("DOMContentLoaded", tpE); } } catch (x) {} // 1.6.95: plantilla de la empresa también en la pantalla de ingreso
  var API = new URL("api/index.php", location.href).href;
  var BLOB = new URL("api/index.php?r=foto&id=", location.href).href; // directo por la API: no depende de reglas .htaccess/nginx
  var FOTOS = "rcc-fotos-v1";
  var DBN = "rcc_v1";

  /* ---------- IndexedDB ---------- */
  var idb = null;
  function idbOpen() {
    return new Promise(function (ok, ko) {
      var r = indexedDB.open(DBN, 1);
      r.onupgradeneeded = function () {
        var d = r.result;
        d.createObjectStore("kv");
        d.createObjectStore("docs");
        d.createObjectStore("outbox", { keyPath: "seq", autoIncrement: true });
      };
      r.onsuccess = function () { idb = r.result; idb.onversionchange = function () { try { idb.close(); } catch (x) {} }; ok(idb); };
      r.onerror = function () { ko(r.error); };
      // 1.7.0: si otra pestaña de la app tiene la base bloqueada, se avisa en vez de quedarse «Cargando…» sin explicación
      r.onblocked = function () { try { var m = document.querySelector("#app main .empty"); if (m) m.textContent = "Cierre las otras pestañas de la app y vuelva a abrirla."; } catch (x) {} };
    });
  }
  function tx(store, mode, fn) {
    return new Promise(function (ok, ko) {
      var t = idb.transaction(store, mode), s = t.objectStore(store), out;
      out = fn(s);
      t.oncomplete = function () { ok(out instanceof IDBRequest ? out.result : out); };
      t.onerror = t.onabort = function () { ko(t.error); };
    });
  }
  function kvGet(k) { return tx("kv", "readonly", function (s) { return s.get(k); }); }
  function kvSet(k, v) { return tx("kv", "readwrite", function (s) { s.put(v, k); }); }
  function allOf(store) { return tx(store, "readonly", function (s) { return s.getAll(); }); }
  function allKeys(store) { return tx(store, "readonly", function (s) { return s.getAllKeys(); }); }

  /* ---------- estado ---------- */
  var S = { token: null, user: null, cursor: 0, docs: new Map(), ver: 0, listeners: [], online: navigator.onLine, syncing: false, again: false, pend: 0, lastOk: 0, err: "" };
  function clone(x) { return x === undefined ? undefined : JSON.parse(JSON.stringify(x)); }
  function rid(n) { var a = "abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789", o = "", b = new Uint32Array(n || 20); crypto.getRandomValues(b); for (var i = 0; i < b.length; i++) o += a[b[i] % a.length]; return o; }
  function hex(n) { var b = new Uint8Array(n), o = ""; crypto.getRandomValues(b); for (var i = 0; i < n; i++) o += ("0" + b[i].toString(16)).slice(-2); return o; }
  function collOf(p) { var a = p.split("/"); a.pop(); return a.join("/"); }

  function putLocal(path, data) {
    if (data === null) { S.docs.delete(path); ++S.ver; } else S.docs.set(path, { d: data, v: ++S.ver });
    return tx("docs", "readwrite", function (s) { if (data === null) s.delete(path); else s.put(data, path); });
  }
  function mergeUpdate(old, patch) {
    var o = clone(old) || {};
    Object.keys(patch).forEach(function (k) {
      var parts = k.split("."), ref = o;
      parts.forEach(function (p, i) { if (i === parts.length - 1) ref[p] = clone(patch[k]); else { if (!ref[p] || typeof ref[p] !== "object") ref[p] = {}; ref = ref[p]; } });
    });
    return o;
  }

  /* ---------- notificación a la aplicación ---------- */
  var nTimer = null;
  function notify() { if (nTimer) return; nTimer = setTimeout(function () { nTimer = null; S.listeners.slice().forEach(function (l) { try { l(); } catch (e) { console.error(e); } }); }, 0); }
  function snapDoc(path) {
    var x = S.docs.get(path);
    return { id: path.split("/").pop(), ref: { path: path }, exists: !!x, data: function () { return x ? clone(x.d) : undefined; }, metadata: { fromCache: !S.online, hasPendingWrites: false } };
  }
  function runQuery(q) {
    var out = [];
    S.docs.forEach(function (x, p) { if (collOf(p) === q.coll) out.push({ p: p, d: x.d, v: x.v }); });
    q.wh.forEach(function (w) {
      var f = w[0], op = w[1], v = w[2];
      out = out.filter(function (x) {
        var fv = x.d ? x.d[f] : undefined;
        if (op === "==") return fv === v; if (op === "!=") return fv !== v;
        if (op === "array-contains") return Array.isArray(fv) && fv.indexOf(v) >= 0;
        if (op === "in") return Array.isArray(v) && v.indexOf(fv) >= 0;
        if (op === ">") return fv > v; if (op === ">=") return fv >= v; if (op === "<") return fv < v; if (op === "<=") return fv <= v;
        return true;
      });
    });
    if (q.ord) { var f = q.ord[0], dir = q.ord[1] === "desc" ? -1 : 1; out.sort(function (a, b) { var A = a.d[f], B = b.d[f]; A = A == null ? "" : A; B = B == null ? "" : B; return (A < B ? -1 : A > B ? 1 : 0) * dir; }); }
    else out.sort(function (a, b) { return a.p < b.p ? -1 : 1; });
    if (q.lim) out = out.slice(0, q.lim);
    return out;
  }
  function qSnap(rows) {
    var docs = rows.map(function (x) { return snapDoc(x.p); });
    return { docs: docs, size: docs.length, empty: !docs.length, forEach: function (f) { docs.forEach(f); }, docChanges: function () { return []; }, metadata: { fromCache: !S.online, hasPendingWrites: false } };
  }

  /* ---------- cola de cambios ---------- */
  function enqueue(op) {
    op.id = op.id || rid(24); op.t = Date.now();
    return tx("outbox", "readwrite", function (s) { s.add(op); }).then(function () { S.pend++; badge(); soon(); });
  }
  function writeOp(k, path, data) {
    if (!S.user) return Promise.reject({ code: "unauthenticated", message: "Sin sesión" });
    if (k === "update") {
      var cur = S.docs.get(path);
      if (!cur) return Promise.reject({ code: "not_found", message: "El registro no existe" });
      return putLocal(path, mergeUpdate(cur.d, data)).then(function () { notify(); return enqueue({ k: k, path: path, data: clone(data) }); });
    }
    return putLocal(path, k === "delete" ? null : clone(data)).then(function () { notify(); return enqueue({ k: k, path: path, data: k === "delete" ? null : clone(data) }); });
  }

  /* ---------- interfaz de base de datos (igual al prototipo) ---------- */
  function docRef(path) {
    return {
      id: path.split("/").pop(), path: path,
      get: function () { return Promise.resolve(snapDoc(path)); },
      set: function (d) { return writeOp("set", path, d); },
      update: function (d) { return writeOp("update", path, d); },
      delete: function () { return writeOp("delete", path, null); },
      onSnapshot: function (next) {
        var last = null, l = function () { var x = S.docs.get(path), sig = x ? x.v : -1; if (sig === last) return; last = sig; next(snapDoc(path)); };
        S.listeners.push(l); setTimeout(l, 0);
        return function () { var i = S.listeners.indexOf(l); if (i >= 0) S.listeners.splice(i, 1); };
      },
      collection: function (c) { return collRef(path + "/" + c); }
    };
  }
  function query(coll, wh, ord, lim) {
    var q = { coll: coll, wh: wh, ord: ord, lim: lim };
    return {
      where: function (f, o, v) { return query(coll, wh.concat([[f, o, v]]), ord, lim); },
      orderBy: function (f, d) { return query(coll, wh, [f, d || "asc"], lim); },
      limit: function (n) { return query(coll, wh, ord, n); },
      get: function () { return Promise.resolve(qSnap(runQuery(q))); },
      onSnapshot: function (next) {
        var last = null, lv = -1, l = function () { if (lv === S.ver) return; lv = S.ver; var rows = runQuery(q), sig = rows.map(function (x) { return x.p + ":" + x.v; }).join("|"); if (sig === last) return; last = sig; next(qSnap(rows)); };
        S.listeners.push(l); setTimeout(l, 0);
        return function () { var i = S.listeners.indexOf(l); if (i >= 0) S.listeners.splice(i, 1); };
      }
    };
  }
  function collRef(coll) {
    var q = query(coll, [], null, null);
    q.path = coll;
    q.doc = function (id) { return docRef(coll + "/" + (id || rid(20))); };
    q.add = function (d) { var r = docRef(coll + "/" + rid(20)); return r.set(d).then(function () { return r; }); };
    return q;
  }
  var dbApi = { doc: docRef, collection: collRef };

  /* ---------- red ---------- */
  function pedirConf(msg) {
    return new Promise(function (ok) {
      var d = document.createElement("div"); d.style.cssText = "position:fixed;inset:0;z-index:100000;background:rgba(0,0,0,.6);display:flex;align-items:center;justify-content:center;padding:16px";
      d.innerHTML = '<form style="background:var(--panel,#fff);color:var(--ink,#16202b);border:1px solid var(--line,#d5dce3);border-radius:12px;padding:20px;max-width:380px;width:100%;font:15px/1.45 system-ui,sans-serif"><b style="font-size:17px">Confirmar acción</b><p style="margin:8px 0">' + esc(msg || "Escriba el código de confirmación.") + '</p><input inputmode="numeric" maxlength="6" autocomplete="one-time-code" placeholder="6 dígitos" style="width:100%;font:inherit;font-size:20px;letter-spacing:.2em;padding:10px;border:1px solid var(--line,#bbb);border-radius:8px;box-sizing:border-box;background:var(--bg,#fff);color:var(--ink,#16202b)"><div style="display:flex;gap:8px;justify-content:flex-end;margin-top:14px"><button type="button" data-n style="font:inherit;padding:9px 14px;border:1px solid var(--line,#bbb);background:var(--panel,#fff);color:var(--ink,#16202b);border-radius:8px">Cancelar</button><button type="submit" style="font:inherit;font-weight:700;padding:9px 14px;border:0;background:var(--accent,#f5a524);color:#1b1200;border-radius:8px">Confirmar</button></div></form>';
      document.body.appendChild(d); var i = d.querySelector("input"); i.focus();
      d.querySelector("[data-n]").onclick = function () { d.remove(); ok(null); };
      d.querySelector("form").onsubmit = function (e) { e.preventDefault(); var v = i.value.replace(/\D/g, ""); if (v.length < 6) return; d.remove(); ok(v); };
    });
  }
  // 1.6.91: app de Android/iPhone (compilada con Capacitor o instalada en la pantalla de inicio del teléfono)
  function esAppMovil() { try { if (window.Capacitor && Capacitor.isNativePlatform && Capacitor.isNativePlatform()) return true; var st = (window.matchMedia && matchMedia("(display-mode: standalone)").matches) || navigator.standalone === true; return !!st && /Android|iPhone|iPad|iPod/i.test(navigator.userAgent); } catch (e) { return false; } }
  function api(r, body, opts) {
    opts = opts || {};
    var h = {};
    if (S.token) h.Authorization = "Bearer " + S.token;
    if (esAppMovil()) h["X-RCC-App"] = "1"; // 1.6.91: sesión larga en la app de Android/iPhone (1.9.68: tope de 180 días)
    if (S.token) h["X-RCC-Rota"] = "1"; // 1.9.68 (auditoría AUTH-02): esta app sabe guardar el token nuevo cuando el servidor lo rota
    var init = { method: body === undefined ? "GET" : "POST", headers: h, credentials: "same-origin", cache: "no-store" };
    if (body instanceof FormData) init.body = body;
    else if (body !== undefined) { h["Content-Type"] = "application/json"; init.body = JSON.stringify(body); }
    var ctl = new AbortController(), to = setTimeout(function () { ctl.abort(); }, opts.timeout || 45000); init.signal = ctl.signal;
    return fetch(API + "?r=" + r, init).then(function (res) {
      clearTimeout(to);
      // 1.9.68: token rotado por el servidor: se guarda el nuevo (el anterior vale unos días más por si hay peticiones en camino)
      var nt = res.headers && res.headers.get("X-RCC-Token");
      if (nt && /^[0-9a-f]{64}$/.test(nt) && S.token && nt !== S.token) { S.token = nt; kvSet("token", nt); }
      return res.json().catch(function () { return {}; }).then(function (j) {
        if (res.status === 402 && j.licencia) licencia(j.licencia);
        if (!res.ok && j.error === "confirmar" && !opts.conf) {
          return pedirConf(j.mensaje).then(function (cod) {
            if (!cod) { var e0 = new Error("Confirmación cancelada."); e0.status = 400; throw e0; }
            if (opts.alConfirmar) try { opts.alConfirmar(); } catch (x) {} // 1.6.53: avisa que ya se escribió el código (la actualización empieza a mostrar el avance)
            var b2 = body; if (body instanceof FormData) { body.set("conf", cod); } else b2 = Object.assign({}, body || {}, { conf: cod });
            return api(r, b2, Object.assign({}, opts, { conf: 1 }));
          });
        }
        if (!res.ok) { var e = new Error((j.mensaje || ("Error " + res.status)) + (j.incidente ? " Código: " + j.incidente : "")); e.incidente = j.incidente || ""; e.status = res.status; e.code = j.error; throw e; }
        return j;
      });
    }, function (e) { clearTimeout(to); var x = new Error("Sin conexión con el servidor"); x.offline = true; throw x; });
  }

  /* ---------- sincronización ---------- */
  var sTimer = null;
  function soon(ms) { clearTimeout(sTimer); sTimer = setTimeout(syncNow, ms == null ? 600 : ms); }
  function photoBlob(id) { return caches.open(FOTOS).then(function (c) { return c.match(BLOB + id); }).then(function (r) { return r ? r.blob() : null; }); }

  function syncNow() {
    if (!S.token || !idb) return Promise.resolve();
    if (S.syncing) { S.again = true; return Promise.resolve(); }
    S.syncing = true; S.again = false; badge();
    return allOf("outbox").then(function (box) {
      // 1) fotos primero
      var fotos = box.filter(function (o) { return o.k === "foto"; }), pend = {};
      // 1.9.83: si una foto no alcanzó a subir (señal débil, error temporal), el reporte que la usa espera en la cola: así la sala nunca lo recibe sin su foto
      // 1.9.91: hasta 3 fotos suben a la vez (antes una por una: con señal móvil cada foto esperaba a la anterior)
      var subir1 = function (o) {
          return photoBlob(o.fid).then(function (b) {
            if (!b) return tx("outbox", "readwrite", function (s) { s.delete(o.seq); });
            var fd = new FormData(); fd.append("id", o.fid); fd.append("carpeta", o.carpeta || ""); fd.append("archivo", b, o.fid + ".jpg"); if (o.meta) fd.append("sello", JSON.stringify(o.meta));
            return api("foto_subir", fd, { timeout: 120000 }).then(function () {
              // 1.9.85: la copia local no tiene el sello (lugar, hora, quién) que pone el servidor: se borra y se ve la sellada
              caches.open(FOTOS).then(function (c) { return c.delete(BLOB + o.fid); }).catch(function () {});
              return tx("outbox", "readwrite", function (s) { s.delete(o.seq); }); }, function (e) {
              // Rechazo definitivo del servidor (tamaño, formato, plan): sale de la cola y se avisa; nunca bloquea lo demás
              if (e && e.status && e.status >= 400 && e.status < 500 && [401, 408, 429].indexOf(e.status) < 0) {
                fallido("Foto, firma o nota de voz", e.message);
                return tx("outbox", "readwrite", function (s) { s.delete(o.seq); });
              }
              if (e && e.status === 401) throw e;
              pend[o.fid] = 1;
              // sin conexión o error temporal: se reintenta en la próxima sincronización, sin frenar los reportes
            });
          });
      };
      var colaF = fotos.slice(), hilo = function () { var o = colaF.shift(); return o ? subir1(o).then(hilo) : Promise.resolve(); };
      return Promise.all([hilo(), hilo(), hilo()]).then(function () { var ids = Object.keys(pend), esp = {}; return box.filter(function (o) { if (o.k === "foto") return false; if (!ids.length) return true; var j = JSON.stringify(o.data || ""); if (esp[o.path] || ids.some(function (id) { return j.indexOf(id) >= 0; })) { esp[o.path] = 1; return false; } return true; }); });
    }).then(function (ops) {
      // 2) cambios y 3) descarga
      function ronda(ops) {
        var lote = ops.slice(0, 200);
        return api("sync", { cursor: S.cursor, ops: lote.map(function (o) { return { id: o.id, k: o.k, path: o.path, data: o.data, t: o.t }; }) }).then(function (res) {
          var bySeq = {}; lote.forEach(function (o) { bySeq[o.id] = o; });
          var rech = [];
          return tx("outbox", "readwrite", function (s) {
            var vistos = {};
            S.mailRes = S.mailRes || {}; (res.resultados || []).forEach(function (r) { var o = bySeq[r.id]; vistos[r.id] = 1; if (r.retry) return; /* 1.9.15: servidor ocupado: el cambio queda en la cola y sale en la próxima sincronización */ if (o) s.delete(o.seq); if (!r.ok) rech.push(r); if (r.ok && r.conflicto && r.conflicto.length) S.conf = (S.conf || 0) + 1; if (o && o.k === "correo") S.mailRes[r.id] = r.ok ? (r.correo != null ? r.correo : (r.dup ? "enviado" : "")) : "error: " + (r.error || "rechazado"); });
            if (res.canales && res.canales.length) { try { window.dispatchEvent(new CustomEvent("rcc-canales", { detail: res.canales })); } catch (e) {} }
            // Lo que el servidor no reconoció (sin identificador u operación inválida) ya no se puede enviar: sale de la cola
            lote.forEach(function (o) { if (!vistos[o.id] && (!o.id || (o.k !== "correo" && !o.path))) s.delete(o.seq); });
          })
            .then(function () { return aplicar(res, rech); })
            .then(function () {
              if (res.usuario) { S.user = Object.assign({}, S.user, res.usuario); kvSet("user", S.user); }
              if (S.conf) { S.conf = 0; aviso("Atención: su cambio reemplazó una modificación reciente de otra persona en el mismo dato."); }
              if (rech.length) aviso(rech.length === 1 ? "Un cambio no se guardó en el servidor: " + (rech[0].error || "rechazado") + "." : rech.length + " cambios no se guardaron en el servidor (sin permiso, registro eliminado o cambiado por otra persona).");
              var rest = ops.slice(lote.length);
              if (rest.length || res.mas) return ronda(rest);
            });
        });
      }
      return ronda(ops);
    }).then(function () {
      S.online = true; S.err = ""; S.lastOk = Date.now(); kvSet("lastOk", S.lastOk);
    }).catch(function (e) {
      // 1.9.68 (auditoría AUTH-01): sesión revocada o vencida: el token se borra del equipo (no se reintenta con él). Lo que quedó en
      // la cola sin enviar se conserva y se envía cuando la MISMA persona vuelva a ingresar; si entra otra, se borra todo lo local.
      if (e && e.status === 401) { S.err = "sesion"; S.token = null; kvSet("token", null); pedirIngreso(true); }
      else if (e && e.offline) S.online = false;
      else S.err = (e && e.message) || "Error de sincronización";
    }).then(function () {
      return allKeys("outbox").then(function (k) { S.pend = k.length; });
    }).then(function () {
      S.syncing = false; badge(); notify();
      if (S.again) soon(200);
    });
  }
  function aplicar(res, rech) {
    return allOf("outbox").then(function (pend) {
      var tocados = {}, ps = [];
      if (res.completo) {
        var nuevos = {}; (res.docs || []).forEach(function (x) { nuevos[x.p] = 1; });
        S.docs.forEach(function (_, p) { if (!nuevos[p]) { ps.push(putLocal(p, null)); tocados[p] = 1; } });
      }
      // Solo se escriben los documentos que cambiaron (evita reescribir IndexedDB y redibujar sin necesidad)
      var igual = function (p, d) { var c = S.docs.get(p); if (!c) return d == null; if (d == null) return false; try { return JSON.stringify(c.d) === JSON.stringify(d); } catch (e) { return false; } };
      (res.docs || []).forEach(function (x) { var d = x.del ? null : x.d; if (res.completo && igual(x.p, d)) return; ps.push(putLocal(x.p, d)); tocados[x.p] = 1; });
      rech.forEach(function (r) { if (r.doc) { ps.push(putLocal(r.doc.p, r.doc.d == null ? null : r.doc.d)); tocados[r.doc.p] = 1; } });
      // cambios locales aún pendientes se vuelven a aplicar encima
      pend.forEach(function (o) {
        if (!o.path || !tocados[o.path]) return;
        if (o.k === "set") ps.push(putLocal(o.path, o.data));
        else if (o.k === "delete") ps.push(putLocal(o.path, null));
        else if (o.k === "update") { var c = S.docs.get(o.path); if (c) ps.push(putLocal(o.path, mergeUpdate(c.d, o.data))); }
      });
      S.cursor = res.cursor || S.cursor;
      return Promise.all(ps).then(function () { return kvSet("cursor", S.cursor); });
    });
  }

  /* Detalle legible de lo que falta por enviar (para cerrar sesión y el botón Sincronizar ahora) */
  // Registro de envíos rechazados de forma definitiva (se muestran al usuario una vez)
  function fallido(que, motivo) { try { aviso(que + " no se pudo subir: " + String(motivo || "rechazado por el servidor").replace(/\.+$/, "") + "."); } catch (x) {} }
  function pendDetalle() {
    return allOf("outbox").then(function (box) {
      var c = { rep: 0, prop: 0, msg: 0, cor: 0, fot: 0, srv: 0, otr: 0 };
      box.forEach(function (o) {
        var p = o.path || "";
        if (o.k === "correo") c.cor++; else if (o.k === "foto") c.fot++;
        else if (/\/reportes\//.test(p)) c.rep++; else if (/^propuestas\//.test(p)) c.prop++;
        else if (/^chats/.test(p)) c.msg++; else if (/^servicios\/[^/]+$/.test(p)) c.srv++; else c.otr++;
      });
      var t = [], n = function (k, a, b) { if (c[k]) t.push(c[k] + " " + (c[k] === 1 ? a : b)); };
      n("rep", "reporte de servicio", "reportes de servicio"); n("prop", "reporte de custodio", "reportes de custodio"); n("cor", "correo al cliente", "correos al cliente");
      n("fot", "foto o firma", "fotos o firmas"); n("msg", "mensaje de chat", "mensajes de chat"); n("srv", "cambio en un servicio", "cambios en servicios"); n("otr", "otro cambio (lecturas, ajustes)", "otros cambios (lecturas, ajustes)");
      return t;
    });
  }

  /* ---------- indicador de conexión ---------- */
  var bEl = null;
  function badge() {
    if (!document.body) return;
    if (!bEl) {
      bEl = document.createElement("button"); bEl.id = "rcc-sync"; bEl.type = "button";
      bEl.addEventListener("click", function () { soon(0); });
      document.body.appendChild(bEl);
    }
    if (!S.user) { bEl.hidden = true; return; }
    bEl.hidden = false;
    var t, c = "";
    if (S.syncing) { t = "Sincronizando…"; c = "run" + (S.pend ? " pen" : ""); }
    else if (!S.online) { t = "Sin conexión" + (S.pend ? " · " + S.pend + " cambio" + (S.pend > 1 ? "s" : "") + " guardado" + (S.pend > 1 ? "s" : "") + " en este equipo" : " · trabajando con datos guardados"); c = "off"; }
    else if (S.pend) { t = S.pend + " cambio" + (S.pend > 1 ? "s" : "") + " por enviar · Sincronizar ahora"; c = "pen"; }
    else if (S.err && S.err !== "sesion") { t = "Error al sincronizar · toque para reintentar"; c = "off"; }
    else t = "Sincronizado";
    bEl.className = c; bEl.innerHTML = "<i></i><span></span>"; bEl.lastChild.textContent = t;
    bEl.title = S.lastOk ? "Última sincronización: " + new Date(S.lastOk).toLocaleString("es-VE") : "";
  }
  function aviso(m) {
    var a = document.createElement("div"); a.id = "rcc-aviso"; a.setAttribute("role", "alert"); a.textContent = m;
    document.body.appendChild(a); setTimeout(function () { a.remove(); }, 6000);
  }

  // Ventana al cerrar sesión con cambios sin enviar (reemplaza el cuadro del navegador)
  function dialogoSalida(det) {
    return new Promise(function (ok) {
      var v = document.createElement("div"); v.id = "rcc-salida"; v.setAttribute("role", "dialog"); v.setAttribute("aria-modal", "true");
      var motivo = !S.online ? "No hay conexión con el servidor." : S.err ? "El servidor respondió: " + S.err + "." : "El envío todavía no termina.";
      v.innerHTML = '<div class="cj"><h2>Hay cambios sin enviar</h2><p class="mu"></p><ul></ul><p class="mu">Si cierra sesión ahora, estos cambios se pierden. Lo recomendado es reintentar el envío.</p><div class="bt"><button type="button" data-r="volver" class="sec">Volver</button><button type="button" data-r="cerrar" class="pel">Cerrar de todos modos</button><button type="button" data-r="reintentar" class="pri">Reintentar envío</button></div></div>';
      v.querySelector(".mu").textContent = motivo;
      det.forEach(function (t) { var li = document.createElement("li"); li.textContent = t; v.querySelector("ul").appendChild(li); });
      if (!document.getElementById("rcc-salida-css")) {
      }
      var fin = function (r) { document.removeEventListener("keydown", esc); v.remove(); ok(r); };
      var esc = function (e) { if (e.key === "Escape") fin("volver"); };
      v.addEventListener("click", function (e) { var b = e.target.closest("button"); if (b) fin(b.getAttribute("data-r")); else if (e.target === v) fin("volver"); });
      document.addEventListener("keydown", esc); document.body.appendChild(v); v.querySelector(".pri").focus();
    });
  }

  /* ---------- ingreso ---------- */
  var listo = null, resolverListo = null;
  // 1.7.7: si la sesión ya arrancó antes de que la app pregunte (datos guardados + servidor rápido), se responde «lista» al instante.
  // Antes el aviso se perdía y la app quedaba para siempre en «Esto está tardando más de lo normal».
  var arrancado = false;
  function sesionLista() { if (arrancado) return Promise.resolve(); return listo || (listo = new Promise(function (ok) { resolverListo = ok; })); }
  function overlayCss() {
    if (document.getElementById("rcc-login-css")) return;
  }
  var RC = { key: null, v: "v2", cargado: null, wid: null };
  function noInstalado() {
    if (document.getElementById("rcc-noinst")) return;
    var d = document.createElement("div"); d.id = "rcc-noinst"; d.setAttribute("role", "alert");
    d.style.cssText = "position:fixed;inset:0;z-index:99999;background:#eef1f4;display:grid;place-items:center;padding:20px;font-family:'IBM Plex Sans',system-ui,-apple-system,'Segoe UI',sans-serif;color:#16202b";
    d.innerHTML = '<div style="max-width:460px;width:100%;background:#fff;border:1px solid #d5dce3;border-top:5px solid #e08a00;border-radius:14px;padding:28px 24px;text-align:center;box-shadow:0 10px 30px rgba(22,32,43,.1)"><div style="font-weight:800;letter-spacing:.08em;font-size:14px;margin-bottom:14px">CUSTODIAPP</div><svg viewBox="0 0 24 24" width="46" height="46" fill="none" stroke="#e08a00" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 3l9 16H3z"/><path d="M12 10v4M12 17h.01"/></svg><h1 style="font-size:22px;margin:12px 0 8px">El sistema aún no está instalado</h1><p style="margin:0 0 12px;color:#5b6876;line-height:1.55">Esta dirección todavía no tiene Custodiapp en funcionamiento. Comuníquese con el desarrollador o con su proveedor del sistema para completar la instalación.</p><p style="margin:0;color:#5b6876;font-size:13px">Si usted es quien administra el hosting, abra el instalador desde el panel de su proveedor para continuar.</p></div>';
    try { var bI = document.createElement("a"); bI.href = "instalar.php"; bI.textContent = "Instalar Custodiapp"; bI.style.cssText = "display:inline-block;margin-top:16px;background:#e08a00;color:#1b1200;font-weight:700;padding:12px 18px;border-radius:10px;text-decoration:none"; (d.firstElementChild || d).appendChild(bI); } catch (e) {}
      document.body.appendChild(d);
  }
  function estadoServidor() { return api("estado").then(function (e) { if (e && e.instalado === false && (e.ok !== false || e.sinconf)) noInstalado(); RC.key = e.recaptcha || ""; RC.v = e.recaptcha_v || "v2"; RC.propio = !RC.key && !!e.captcha_propio; window.__rccTg = !!e.tg; window.__rccCap = !!e.recaptcha; window.__rccCorreo = !!e.correo; if (+e.hora > 0) window.__rccOff = +e.hora - Date.now(); try { var cj = e.colores ? JSON.stringify(e.colores) : "", co = localStorage.getItem("rcc_colpub") || ""; try { localStorage.setItem("rcc_noinv", e.sin_invitacion ? "1" : ""); localStorage.setItem("rcc_tple", e.plantilla === "moderna" ? "moderna" : ""); if (document.body) document.body.classList.toggle("tpl-mod", e.plantilla === "moderna" || (!e.plantilla && false)); } catch (x) {} window.__rccCol = e.colores || null; if (cj) localStorage.setItem("rcc_colpub", cj); else localStorage.removeItem("rcc_colpub"); if (co !== cj && window.__rccRefrescar) setTimeout(function () { try { window.__rccRefrescar(); } catch (x) {} }, 0); } catch (x) {} if (e.marca) { var mj = JSON.stringify(e.marca), mo = ""; try { mo = localStorage.getItem("rcc_marca") || ""; } catch (x) {} window.__rccMarca = e.marca; window.__rccVer = e.version || ""; try { var vv = e.version || "", vo = localStorage.getItem("rcc_ver"); if (vv) { localStorage.setItem("rcc_ver", vv); if (vo && vo !== vv && !sessionStorage.getItem("rcc_ver_rl")) { sessionStorage.setItem("rcc_ver_rl", "1"); purgarCache(false).then(function () { location.reload(); }); } } } catch (x) {} try { localStorage.setItem("rcc_marca", mj); } catch (x) {} if (mo && mo !== mj && window.__rccRefrescar) { try { window.__rccRefrescar(); } catch (x) {} } } licencia(e.licencia); return e; }, function () { return {}; }); }
  try { window.__rccMarca = JSON.parse(localStorage.getItem("rcc_marca") || "null"); } catch (x) {}
  /* Licencia: avisos de pago, bloqueo y funciones habilitadas por el proveedor */
  function licencia(L) {
    window.__rccLic = L || null; try { var PV = (L && L.proveedor) || {}, NM = String(PV.app_nombre || PV.sistema || "").trim(); if (NM) { var MT = document.querySelector("meta[name=apple-mobile-web-app-title]"); if (MT) MT.setAttribute("content", NM.slice(0, 30)); } } catch (x) {} /* 1.6.68: nombre de la app en iPhone */ try { if (L) localStorage.setItem("rcc_lic", JSON.stringify(L)); } catch (x) {} try { notify(); } catch (x) {}
    var b = document.getElementById("rcc-lic"); if (b) b.remove(); document.body.classList.remove("lic-on");
    if (!L || !L.estado || L.estado === "activa" || L.estado === "sin_servidor") return;
    var bloq = ["vencida", "suspendida", "invalida"].indexOf(L.estado) >= 0;
    b = document.createElement("div"); b.id = "rcc-lic"; b.setAttribute("role", bloq ? "alertdialog" : "status");
    b.style.cssText = bloq ? "position:fixed;inset:0;z-index:99999;background:rgba(10,12,16,.96);color:#fff;display:grid;place-items:center;padding:24px;font:16px/1.5 system-ui,sans-serif;text-align:center"
      : "position:fixed;left:0;right:0;bottom:0;z-index:9999;background:#3a3010;color:#ffe9a8;padding:10px 16px calc(10px + env(safe-area-inset-bottom,0px));font:14px/1.4 system-ui,sans-serif;text-align:center;border-top:2px solid #e8b931";
    b.innerHTML = bloq ? '<div style="max-width:440px"><div style="font-size:42px">🔒</div><h2 style="margin:8px 0">Sistema bloqueado</h2><p>' + esc(L.aviso || "") + '</p><p style="opacity:.7;font-size:13px">Cuando su proveedor reactive la licencia, recargue esta página.</p><button onclick="location.reload()" style="font:inherit;font-weight:700;padding:10px 18px;border:0;border-radius:8px;background:#f5a524">Reintentar</button></div>'
      : '<b>Aviso:</b> ' + esc(L.aviso || "") + ' <button onclick="this.parentNode.remove();document.body.classList.remove(\'lic-on\');document.body.style.removeProperty(\'--lich\')" style="margin-left:10px;font:inherit;border:0;background:none;color:inherit;text-decoration:underline;cursor:pointer">Cerrar</button>';
    document.body.appendChild(b); if (!bloq) { document.body.classList.add("lic-on"); /* 1.9.43: la pantalla deja al final el alto real del aviso (en el celular ocupa 2 líneas) */ var licH = function () { if (b.isConnected) document.body.style.setProperty("--lich", (b.offsetHeight || 60) + "px"); }; licH(); setTimeout(licH, 300); window.addEventListener("resize", licH); }
  }
  try { window.__rccLic = JSON.parse(localStorage.getItem("rcc_lic") || "null"); } catch (x) {}
  function cargarRC() {
    if (!RC.cargado) RC.cargado = new Promise(function (ok, ko) { var sc = document.createElement("script"); sc.src = "https://www.google.com/recaptcha/api.js?hl=es&render=" + (RC.v === "v3" ? encodeURIComponent(RC.key) : "explicit"); sc.onload = function () { window.grecaptcha.ready(ok); }; sc.onerror = function () { RC.cargado = null; ko(new Error("No se pudo cargar la verificación anti-spam de Google.")); }; document.head.appendChild(sc); });
    return RC.cargado;
  }
  // v2: muestra la casilla "No soy un robot" dentro del formulario
  function pintarCasilla() {
    var box = document.getElementById("rl_cap"); if (!box) return;
    // 1.6.62: captcha propio (código en imagen) cuando no hay reCAPTCHA de Google
    if (RC.propio) { RC.pid = ""; api("captcha_img").then(function (r) { var b2 = document.getElementById("rl_cap"); if (!b2 || !r || !r.id) return; RC.pid = r.id;
      b2.style.cssText = "display:block;width:100%;grid-column:1/-1;min-height:0"; b2.innerHTML = '<label class="small" for="rl_capt" style="display:block;margin-bottom:6px;font-weight:600">Escriba el código de la imagen</label><div style="display:flex;gap:12px;align-items:center;flex-wrap:wrap">' + (r.img ? '<img src="' + r.img + '" alt="Código de verificación" width="150" height="48" style="border-radius:8px;border:1px solid var(--line,#d5dce3);background:#f6f7f9">' : '<b class="mono" style="font-size:20px;letter-spacing:.2em">' + esc(r.texto) + '</b>') + '<button type="button" class="linkb" data-capnuevo="1">↻ Otro código</button></div><input id="rl_capt" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="8" style="display:block;width:100%;box-sizing:border-box;margin-top:8px;text-transform:uppercase;letter-spacing:.15em" placeholder="Código">'; }).catch(function () {}); return; }
    if (!RC.key || RC.v === "v3") return;
    cargarRC().then(function () { RC.wid = window.grecaptcha.render(box, { sitekey: RC.key, hl: "es" }); }).catch(function () {});
  }
  function captcha(accion) {
    if (RC.propio) { var ct = document.getElementById("rl_capt"), vt = ct ? String(ct.value || "").trim() : ""; if (!vt) return Promise.reject(new Error("Escriba el código de la imagen.")); return Promise.resolve("propio:" + (RC.pid || "") + ":" + vt); }
    if (!RC.key) return Promise.resolve("");
    if (RC.v !== "v3") {
      var t = RC.wid != null ? window.grecaptcha.getResponse(RC.wid) : "";
      if (!t) return Promise.reject(new Error("Marque la casilla \"No soy un robot\"."));
      return Promise.resolve(t);
    }
    return cargarRC().then(function () { return window.grecaptcha.execute(RC.key, { action: accion }); });
  }

  function lsGet(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function lsSet(k, v) { try { if (v == null) localStorage.removeItem(k); else localStorage.setItem(k, v); } catch (e) {} }
  function b64uAb(s) { s = String(s).replace(/-/g, "+").replace(/_/g, "/"); while (s.length % 4) s += "="; var b = atob(s), u = new Uint8Array(b.length); for (var i = 0; i < b.length; i++) u[i] = b.charCodeAt(i); return u.buffer; }
  function abB64u(b) { var u = new Uint8Array(b), s = ""; for (var i = 0; i < u.length; i++) s += String.fromCharCode(u[i]); return btoa(s).replace(/\+/g, "-").replace(/\//g, "_").replace(/=+$/, ""); }
  function passkeyObtener(o) {
    if (!window.PublicKeyCredential || !navigator.credentials) return Promise.reject(new Error("Este navegador no admite passkeys. Use Chrome, Edge, Safari o Firefox actualizados, con https."));
    var pk = { challenge: b64uAb(o.challenge), rpId: o.rpId, timeout: o.timeout, userVerification: o.userVerification, allowCredentials: (o.allowCredentials || []).map(function (c) { return { type: "public-key", id: b64uAb(c.id) }; }) };
    return navigator.credentials.get({ publicKey: pk }).then(function (c) {
      return { id: abB64u(c.rawId), clientDataJSON: abB64u(c.response.clientDataJSON), authenticatorData: abB64u(c.response.authenticatorData), signature: abB64u(c.response.signature) };
    }, function (e) { throw new Error(e && e.name === "NotAllowedError" ? "Verificación cancelada o sin respuesta de la llave. Intente de nuevo." : "No se pudo usar la passkey: " + (e && e.message || e)); });
  }
  function pedirIngreso(vencida) {
    /* 1.9.23: si la pantalla de ingreso ya está abierta (por ejemplo, esperando el código de verificación), no se reinicia.
       Antes la sincronización de fondo, al recibir «sesión vencida», la volvía a crear y devolvía a la persona al usuario. */
    if (document.getElementById("rcc-login")) return;
    overlayCss();
    var inactMsg = lsGet("rcc_inact") === "1"; if (inactMsg) { try { localStorage.removeItem("rcc_inact"); } catch (e) {} } // 1.9.15: cierre por inactividad
    var escCed = "", escTipo = "", escPaso = "", rolIng = "custodio", modo = "clave", paso = 0, act = null, info = "", dos = null, usr = "", cl = "", pt = "", mt = null, otros = false, escD = null;
    estadoServidor().then(function () { pinta(); });
    var el = document.getElementById("rcc-login");
    if (!el) { el = document.createElement("div"); el.id = "rcc-login"; document.body.appendChild(el); }
    function pinta(err, busy) {
      var rec = lsGet("rcc_recordar") !== "0";
      var f = modo === "codigo" && dos && dos.metodo === "passkey" ? '<div class="f"><p class="hint" style="font-size:14px">Use su <b>passkey</b> o llave de seguridad (huella, rostro, PIN del equipo o llave física USB/NFC). Pulse «Verificar» y siga las instrucciones del navegador.</p></div><p class="hint"><button type="button" class="linkb" data-m="' + (dos && dos.esc ? "escolta" : "metodo") + '">Volver</button></p>' : modo === "codigo" ? '<div class="f"><label for="rl_2c">' + (dos && dos.metodo === "app" ? "Código de 6 dígitos de su app (Google o Microsoft Authenticator)" : (dos && dos.metodo === "sms" ? "Código enviado por SMS al " : dos && dos.metodo === "whatsapp" ? "Código enviado por WhatsApp al " : dos && dos.metodo === "telegram" ? "Código enviado por Telegram a " : "Código enviado a ") + esc(dos && dos.correo || "su correo")) + '</label><input id="rl_2c" inputmode="numeric" maxlength="6" autocomplete="one-time-code" placeholder="6 dígitos"></div><p class="hint">' + (dos && dos.metodo === "app" ? "El código cambia cada 30 segundos. La hora del teléfono debe ser automática." : "Verificación en dos pasos: revise su " + (dos && (dos.metodo === "sms" || dos.metodo === "whatsapp") ? "teléfono" : dos && dos.metodo === "telegram" ? "Telegram" : "correo (y la carpeta de spam)") + ". El código vence en 10 minutos.") + (dos && dos.esc ? " Por seguridad se pide en cada ingreso." : " Este equipo quedará como confiable.") + '</p><p class="hint"><button type="button" class="linkb" data-m="' + (dos && dos.esc ? "escolta" : "metodo") + '">Volver</button></p>'
        : modo === "clave" || modo === "escolta" /* 1.6.88: el custodio o chofer ve la misma pantalla de ingreso (sin formulario de identificación) */
        ? '<div class="f"><label for="rl_u">Usuario o documento</label><input id="rl_u" name="username" autocomplete="username webauthn" autocapitalize="none" spellcheck="false" value="' + esc(lsGet("rcc_usr") || "") + '"></div><label class="small" style="display:flex;gap:8px;align-items:center"><input type="checkbox" id="rl_rec" style="width:auto"' + (rec ? " checked" : "") + '> Recordarme en este equipo</label>'
        : modo === "metodo"
        ? '<div class="kv"><span class="lbl">Usuario</span><b>' + esc(usr) + '</b> <button type="button" class="linkb" data-m="clave">Cambiar</button></div>' + (mt && mt.metodos && mt.metodos.length ? '<p class="hint" style="margin-top:12px">Elija cómo verificar su identidad:</p><div class="mtd">' + mt.metodos.map(function (k) { return '<button type="button" class="btn big-btn" data-sc="' + k + '" style="width:100%;margin-top:8px">' + ({ app: "📱 App de códigos", passkey: "🔐 Passkey o llave (huella, rostro, PIN)", correo: "✉️ Código por correo", sms: "💬 Código por SMS", whatsapp: "🟢 Código por WhatsApp", telegram: "✈️ Código por Telegram" }[k] || k) + '</button>'; }).join("") + '</div>' : '<p class="hint">Este usuario no tiene un método de acceso disponible. Contacte al coordinador.</p>')
        : modo === "escolta"
        ? '<div class="f"><label for="rl_tdoc">Tipo de documento</label><select id="rl_tdoc">' + [["V", "Cédula venezolana (V)"], ["E", "Cédula de extranjero (E)"], ["CC", "Cédula de ciudadanía (CC)"], ["CE", "Cédula de extranjería (CE)"], ["PA", "Pasaporte"], ["PPT", "Permiso por protección temporal"], ["OT", "Otro documento"]].map(function (o) { return '<option value="' + o[0] + '"' + ((lsGet("rcc_tdoc") || "V") === o[0] ? " selected" : "") + '>' + o[1] + '</option>'; }).join("") + '</select></div><div class="f"><label for="rl_ced">Número de documento</label><input id="rl_ced" autocomplete="username" placeholder="12345678"></div><p class="hint">La sala de control habilita su cédula. Le enviaremos un código a su teléfono registrado.</p>'
        : paso === 0
        ? '<div class="f"><label for="rl_cod">Código de invitación o de acceso</label><input id="rl_cod" class="mono up" placeholder="XXXX-XXXX" autocomplete="one-time-code"></div><p class="hint">Lo entrega el coordinador o le llega por correo. Sirve una sola vez.</p>'
        : '<div class="kv"><span class="lbl">Bienvenido</span><b>' + esc(act.nombre || "") + '</b>' + (act.usuario ? '<span class="hint">Su usuario de acceso: <b class="mono">' + esc(act.usuario) + '</b></span>' : "") + '</div><div class="f"><label for="rl_p1">Defina su clave (mínimo 10, con mayúscula, minúscula y número)</label><input id="rl_p1" type="password" autocomplete="new-password"></div><div class="f"><label for="rl_p2">Repita la clave</label><input id="rl_p2" type="password" autocomplete="new-password"></div>';
      var KM = window.__rccMarca || {}, kLogo = /^data:image\/(png|jpeg|webp);base64,/.test(KM.logo || "") ? KM.logo : "", kSis = KM.sistema || "Custodiapp", kPie = KM.pie_on === false ? "" : String(KM.pie_txt || ("© {año} " + kSis + (KM.lema ? " – " + KM.lema : "") + (KM.dev ? " · Desarrollado por " + KM.dev : ""))).replace(/\{año\}/g, String(new Date().getFullYear()));
      var kHead = '<div class="brand sys m-' + esc(KM.modo || "ambos") + '">' + (kLogo && KM.modo !== "texto" ? '<img class="slogo' + (KM.fondo ? " fd" : "") + '" src="' + kLogo + '" alt="' + esc(kSis) + '">' : "<i></i>") + (KM.modo === "logo" && kLogo ? "" : '<span class="snm"><span>' + esc(kSis) + "</span>" + (KM.lema ? '<small class="slema">' + esc(KM.lema) + "</small>" : "") + "</span>") + "</div>";
      el.innerHTML = '<header class="top"><div class="top-in">' + kHead + (window.__rccVer ? '<span class="muted small" style="margin-left:auto">v' + esc(window.__rccVer) + "</span>" : "") + '</div></header><div class="wrap"><section class="login card"><form id="rl_f" class="form pad" autocomplete="on">' +
        '<div><span class="lbl">Inicio de sesión</span><h2>' + (modo === "codigo" ? "Verificación en dos pasos" : modo === "clave" || modo === "metodo" || modo === "escolta" ? "Ingreso al sistema" : false ? (rolIng === "chofer" ? "Ingreso de chofer" : "Ingreso de custodio") : "Código de invitación") + '</h2></div>' +
        
        (vencida ? '<div class="note warn">Su sesión venció. Ingrese de nuevo; los cambios guardados en este equipo se enviarán después.</div>' : "") +
        (inactMsg ? '<div class="note warn">Su sesión se cerró por inactividad. Ingrese de nuevo.</div>' : "") + /* 1.9.15 */
        (info ? '<div class="note info" role="status">' + esc(info) + "</div>" : "") + f +
        (!busy && (RC.key && RC.v !== "v3" || RC.propio) && modo !== "metodo" && modo !== "codigo" && !(modo === "escolta" && escPaso) && !(modo === "activar" && paso === 1) ? '<div id="rl_cap" style="min-height:78px"></div>' : "") +
        (err ? '<div class="note bad" role="alert">' + esc(err) + "</div>" : "") +
        '<div class="actions"' + (modo === "metodo" ? ' style="display:none"' : "") + '><button class="btn primary big-btn" type="submit"' + (busy ? " disabled" : "") + ">" + (busy ? "Verificando…" : modo === "clave" ? "Continuar" : modo === "activar" && paso === 0 ? "Continuar" : modo === "activar" ? "Guardar clave e ingresar" : "Ingresar") + "</button></div>" +
        (modo === "codigo" && dos && (dos.alternos && dos.alternos.length) ? '<p class="hint"><button type="button" class="linkb" data-otros="1">' + (otros ? "Ocultar otros métodos" : "Verificar con otro método") + '</button></p>' + (otros ? '<div class="mtd">' + (dos.alternos || []).map(function (k) { return '<button type="button" class="btn" data-alt="' + k + '" style="width:100%;margin-top:6px">' + esc({ app: "📱 App de códigos", passkey: "🔐 Passkey o llave", correo: "✉️ Código por correo", sms: "💬 Código por SMS", whatsapp: "🟢 Código por WhatsApp", telegram: "✈️ Código por Telegram" }[k] || k) + "</button>"; }).join("")  + "</div>" : "") : "") +
        (modo === "activar" ? '<p class="hint"><button type="button" class="linkb" data-m="clave">Volver al ingreso</button></p>' : modo === "clave" ? (lsGet("rcc_noinv") === "1" ? "" : '<p class="hint"><button type="button" class="linkb" data-m="activar">Tengo un código de invitación</button></p>'): modo === "olvido" ? '<p class="hint"><button type="button" class="linkb" data-m="activar">Ya tengo un código</button> · <button type="button" class="linkb" data-m="clave">Volver al ingreso</button></p>' : "") +
        (RC.key ? '<p class="hint" style="font-size:11px">Protegido por reCAPTCHA de Google: <a href="https://policies.google.com/privacy" target="_blank" rel="noopener">Privacidad</a> · <a href="https://policies.google.com/terms" target="_blank" rel="noopener">Condiciones</a>.</p>' : "") +
        "</form></section>" + '<footer class="cr"><span>' + esc(kPie) + '</span><span class="lgft" role="group" aria-label="Idioma / Language">' + [["es", "Español"], ["en", "English"], ["pt", "Português"]].map(function (x, i) { return (i ? '<i aria-hidden="true">·</i>' : "") + '<button type="button" class="lnk" data-rlang="' + x[0] + '" aria-pressed="' + ((window.rccLang || "es") === x[0]) + '">' + x[1] + "</button>"; }).join("") + "</span></footer>" + "</div>";
      var first = el.querySelector("input"); if (first && !busy) first.focus();
      RC.wid = null; pintarCasilla();
    }
    el.onclick = function (e) {
      if (e.target.closest("[data-capnuevo]")) { pintarCasilla(); return; }
      if (e.target.closest("[data-otros]")) { otros = !otros; pinta(); return; }
      var al = e.target.closest("[data-alt]");
      if (al && dos && dos.esc) { otros = false; pinta(null, true); api("login_escolta", { cedula: dos.ced, tipo: dos.tipo, metodo: al.dataset.alt, dispositivo: lsGet("rcc_dispe") || "" }).then(function (r) { if (r && r.requiere_codigo) { dos = { esc: 1, ced: dos.ced, tipo: dos.tipo, correo: r.correo, metodo: r.metodo, alternos: r.alternos || [] }; pinta(); } else pinta(); }, function (er) { pinta(er.offline ? "Sin conexión." : er.message); }); return; }
      if (al && dos) { otros = false; pinta(null, true); api("login", { usuario: dos.u, clave: dos.c, sin_clave: dos.sc ? 1 : 0, paso: dos.pt || "", metodo: al.dataset.alt, dispositivo: lsGet("rcc_disp") || "" }).then(function (r) { if (r && r.requiere_codigo) { dos = { u: dos.u, c: dos.c, sc: dos.sc, pt: dos.pt, correo: r.correo, metodo: r.metodo || al.dataset.alt, opciones: r.opciones || null, alternos: r.alternos || [] }; info = ""; pinta(); } else if (r && r.token) { if (r.dispositivo) lsSet("rcc_disp", r.dispositivo); dos = null; modo = "clave"; return iniciarSesion(r.token, r.usuario).then(function () { el.remove(); }); } else pinta(); }, function (er) { pinta(er.offline ? "Sin conexión." : er.message); }); return; }
      var sc = e.target.closest("[data-sc]");
      if (sc && sc.dataset.sc !== "passkey") { var mk = sc.dataset.sc; pinta(null, true); api("login", { usuario: usr, sin_clave: 1, paso: pt, metodo: mk, dispositivo: lsGet("rcc_disp") || "" }).then(function (r) { if (r && r.requiere_codigo) { dos = { u: usr, c: "", sc: 1, pt: pt, correo: r.correo, metodo: r.metodo || mk, opciones: r.opciones || null, alternos: r.alternos || [] }; modo = "codigo"; info = ""; pinta(); } else if (r && r.token) { if (r.dispositivo) lsSet("rcc_disp", r.dispositivo); return iniciarSesion(r.token, r.usuario).then(function () { el.remove(); }); } else pinta(); }, function (er) { pinta(er.offline ? "Sin conexión." : er.message); }); return; }
      if (e.target.closest("[data-pk]") || (sc && sc.dataset.sc === "passkey")) {
        var ux = usr || (document.getElementById("rl_u") || {}).value || ""; if (!ux.trim()) return pinta("Escriba su usuario para ingresar con passkey.");
        lsSet("rcc_usr", ux.trim().toLowerCase()); pinta(null, true);
        var falla = function (er) { modo = "metodo"; pinta(er.offline ? "Sin conexión." : (er.message || "No se pudo usar la passkey") + " Pruebe con otro método."); };
        api("login", { usuario: ux, pk_directo: 1 }).then(function (r) {
          if (!r || !r.opciones) throw new Error("No hay passkey disponible.");
          return passkeyObtener(r.opciones).then(function (a) { return api("login", { usuario: ux, pk_directo: 1, passkey: a }); });
        }).then(function (r) { if (r && r.token) { dos = null; modo = "clave"; return iniciarSesion(r.token, r.usuario).then(function () { el.remove(); }); } }).catch(falla);
        return;
      }
      var b = e.target.closest("[data-m]"); if (b) { otros = false; modo = b.dataset.m; if (b.dataset.r) rolIng = b.dataset.r; paso = 0; info = ""; pinta(); } };
    el.onsubmit = function (e) {
      e.preventDefault();
      var v = function (id) { var x = document.getElementById(id); return x ? x.value : ""; };
      // el token de la casilla se toma antes de redibujar el formulario
      var acc = modo === "codigo" || modo === "metodo" ? null : modo === "clave" ? "login" : modo === "escolta" ? "escolta" : (paso === 0 ? "activar" : null), capP = {};
      if (acc) { capP[acc] = captcha(acc); capP[acc].catch(function () {}); }
      var p, cap = function (a, fn) { return (capP[a] || captcha(a)).then(fn); };
      if (modo === "clave") {
        usr = v("rl_u").trim(); var rec = document.getElementById("rl_rec").checked;
        if (!usr) return pinta("Escriba su usuario o su número de documento.");
        lsSet("rcc_recordar", rec ? "1" : "0"); lsSet("rcc_usr", rec ? usr.toLowerCase() : null);
        pinta(null, true); cap("login", function (t) { return api("login_paso", { usuario: usr, captcha: t }); }).then(function (r) { pt = r.paso;
          // 1.6.46: si es el documento de un custodio o chofer, sigue su ingreso con código (sin volver a pedir el captcha)
          if (r.escolta) { modo = "escolta"; escPaso = r.paso; escCed = usr; escTipo = r.tipo || lsGet("rcc_tdoc") || "V"; /* 1.6.79: sin pantalla intermedia: sigue directo con el código */ el.requestSubmit ? el.requestSubmit() : el.dispatchEvent(new Event("submit", { cancelable: true })); return; } mt = { clave: false, metodos: r.metodos || [] }; otros = false; info = ""; if (!mt.metodos.length) { modo = "metodo"; pinta(); return; } pinta(null, true); return api("login", { usuario: usr, sin_clave: 1, paso: pt, dispositivo: lsGet("rcc_disp") || "" }).then(function (q) { if (q && q.requiere_codigo) { dos = { u: usr, c: "", sc: 1, pt: pt, correo: q.correo, metodo: q.metodo, opciones: q.opciones || null, alternos: q.alternos || [] }; modo = "codigo"; pinta(); } else { modo = "metodo"; pinta(); } }, function (er) { modo = "metodo"; pinta(er.offline ? "Sin conexión." : er.message); }); }, function (er) { pinta(er.offline ? "Sin conexión. El primer ingreso necesita internet." : er.message); }); return;
      }
      else if (modo === "codigo" && dos.metodo === "passkey") { p = passkeyObtener(dos.opciones).then(function (a) { return api("login", { usuario: dos.u, clave: dos.c, sin_clave: dos.sc ? 1 : 0, paso: dos.pt || "", passkey: a, metodo: "passkey", dispositivo: lsGet("rcc_disp") || "" }); }); }
      else if (modo === "codigo" && dos.esc) { p = api("login_escolta", { cedula: dos.ced, tipo: dos.tipo, codigo: v("rl_2c").trim(), metodo: dos.metodo, dispositivo: lsGet("rcc_dispe") || "" }); }
      else if (modo === "codigo") { p = api("login", { usuario: dos.u, clave: dos.c, sin_clave: dos.sc ? 1 : 0, paso: dos.pt || "", codigo: v("rl_2c").trim(), metodo: dos.metodo, dispositivo: lsGet("rcc_disp") || "" }); }
      else if (modo === "escolta") { var ced = escCed || v("rl_ced") || v("rl_u").trim(), tdoc = escTipo || v("rl_tdoc") || "V"; escCed = ""; escTipo = ""; lsSet("rcc_recordar", "1"); lsSet("rcc_tdoc", tdoc); p = escPaso ? api("login_escolta", { cedula: ced, tipo: tdoc, paso: escPaso, usuario: ced, dispositivo: lsGet("rcc_dispe") || "" }) : cap("escolta", function (t) { return api("login_escolta", { cedula: ced, tipo: tdoc, captcha: t, dispositivo: lsGet("rcc_dispe") || "" }); }); escPaso = ""; escD = { ced: ced, tipo: tdoc }; }
      else if (paso === 0) { var cod = v("rl_cod"); pinta(null, true); cap("activar", function (t) { return api("activar", { codigo: cod, captcha: t }); }).then(function (r) { act = r; act.codigo = cod; if (r.usuario) lsSet("rcc_usr", r.usuario); lsSet("rcc_recordar", "1"); return api("activar", { codigo: cod, sin_clave: 1, dispositivo: lsGet("rcc_disp") || "" }).then(function (q) { if (q && q.dispositivo) lsSet("rcc_disp", q.dispositivo); return iniciarSesion(q.token, q.usuario).then(function () { el.remove(); }); }); }, function (er) { pinta(er.offline ? "Necesita internet para activar la cuenta." : er.message); }); return; }
      else { var cp = v("rl_p1"); if (cp.length < 10 || !/[A-Z]/.test(cp) || !/[a-z]/.test(cp) || !/\d/.test(cp)) return pinta("La clave debe tener al menos 10 caracteres, con mayúscula, minúscula y número."); if (v("rl_p1") !== v("rl_p2")) return pinta("Las claves no coinciden."); lsSet("rcc_recordar", "1"); if (act.usuario) lsSet("rcc_usr", act.usuario); p = api("activar", { codigo: act.codigo, clave: v("rl_p1") }); }
      pinta(null, true);
      p.then(function (r) {
        if (r && r.requiere_codigo && (modo === "escolta" || (dos && dos.esc))) { dos = { esc: 1, ced: escD ? escD.ced : dos.ced, tipo: escD ? escD.tipo : dos.tipo, correo: r.correo, metodo: r.metodo, alternos: r.alternos || [] }; modo = "codigo"; info = ""; pinta(); return "2fa"; }
        if (r && r.requiere_codigo) { dos = { u: modo === "codigo" && dos ? dos.u : usr, c: modo === "codigo" && dos ? dos.c : cl, sc: modo === "codigo" && dos ? dos.sc : 0, pt: modo === "codigo" && dos ? dos.pt : pt, correo: r.correo, metodo: r.metodo || "correo", opciones: r.opciones || null, alternos: r.alternos || [] }; modo = "codigo"; info = ""; pinta(); return "2fa"; }
        if (r && r.dispositivo) lsSet((dos && dos.esc) || modo === "escolta" ? "rcc_dispe" : "rcc_disp", r.dispositivo);
        if (modo === "codigo") { dos = null; modo = "clave"; }
        return iniciarSesion(r.token, r.usuario);
      }).then(function (x) { if (x !== "2fa") el.remove(); }, function (er) { if (modo === "escolta") { modo = "clave"; escD = null; } pinta(er.offline ? "Sin conexión. El primer ingreso necesita internet." : er.message); });
    };
    pinta();
  }
  function esc(s) { return String(s == null ? "" : s).replace(/[&<>"']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]; }); }

  function iniciarSesion(token, user) {
    return kvGet("user").then(function (prev) {
      var otro = prev && prev.id !== user.id;
      return (otro ? borrarLocal() : Promise.resolve()).then(function () {
        S.token = token; S.user = user;
        try { sessionStorage.setItem("rcc_viva", "1"); } catch (e) {}
        return Promise.all([kvSet("token", token), kvSet("user", user)]);
      });
    }).then(function () {
      var reanudar = S.err === "sesion"; S.err = "";
      if (reanudar) { badge(); soon(0); return; }
      return primeraCarga();
    });
  }
  function primeraCarga() {
    badge();
    if (S.docs.size && S.cursor) { arrancar(); soon(100); return; }
    var el = document.createElement("div"); el.className = "empty"; el.id = "rcc-carga"; el.textContent = "Descargando datos al equipo…";
    var app = document.getElementById("app"); if (app) app.innerHTML = '<main></main>', app.querySelector("main").appendChild(el);
    return syncNow().then(arrancar);
  }
  function arrancar() { arrancado = true; if (resolverListo) { resolverListo(); resolverListo = null; } }
  function borrarLocal() {
    S.docs.clear(); ++S.ver; S.cursor = 0; S.pend = 0;
    return Promise.all([tx("docs", "readwrite", function (s) { s.clear(); }), tx("outbox", "readwrite", function (s) { s.clear(); }), tx("kv", "readwrite", function (s) { s.clear(); }), caches.delete(FOTOS).catch(function () {})]);
  }

  /* ---------- capacidades que usa la aplicación ---------- */
  var userApi = {
    id: function () { return sesionLista().then(function () { return S.user.id; }); },
    isOwner: function () { return sesionLista().then(function () { return S.user.rol === "admin"; }); },
    canEdit: function () { return sesionLista().then(function () { return S.user.rol !== "escolta"; }); },
    can: function () { return sesionLista().then(function () { return true; }); },
    me: function () { return sesionLista().then(function () { return { id: S.user.id, name: S.user.nombre }; }); }
  };
  var assetsApi = {
    list: function (carpeta) { return api("fotos_lista", carpeta ? { carpeta: carpeta } : undefined); },
    deleteMany: function (ids) { return api("fotos_borrar", { ids: ids }).then(function (r) { return caches.open(FOTOS).then(function (c) { return Promise.all(ids.map(function (id) { return c.delete(BLOB + id); })); }).catch(function () {}).then(function () { return r; }); }); },
    delete: function (id) { return api("foto_borrar", { id: id }).then(function () { return caches.open(FOTOS).then(function (c) { return c.delete(BLOB + id); }).catch(function () {}); }); },
    upload: function (blob, carpeta, meta) {
      var id = hex(16);
      return caches.open(FOTOS).then(function (c) { return c.put(BLOB + id, new Response(blob, { headers: { "Content-Type": blob.type || "image/jpeg" } })); })
        .then(function () { return enqueue({ k: "foto", fid: id, carpeta: String(carpeta || ""), meta: meta || null }); }) /* 1.9.36: datos para el sello (quién, servicio, ubicación, hora) */
        .then(function () { return { id: id, url: BLOB + id, sizeBytes: blob.size, contentType: blob.type || "image/jpeg" }; });
    }
  };
  var mcpApi = {
    callTool: function (server, tool, args) {
      if (tool !== "send_message") return Promise.reject({ code: "not_granted" });
      var op = { k: "correo", data: clone(args) }; S.mailRes = S.mailRes || {};
      return enqueue(op).then(function () {
        return new Promise(function (ok) {
          var t0 = Date.now();
          (function chk() {
            var r = S.mailRes[op.id];
            if (r) return ok({ payload: { id: op.id }, queued: false, resultado: r });
            if (Date.now() - t0 > 9000 || !S.token || S.online === false) return ok({ payload: { id: op.id }, queued: true });
            setTimeout(chk, 300);
          })();
        });
      });
    }
  };
  var downloadsApi = {
    save: function (o) {
      var b = new Blob([o.data], { type: o.mimeType || "application/octet-stream" }), nom = o.filename || "archivo";
      /* 1.9.22: en las apps de Android e iPhone un enlace de descarga no hace nada. Android: se guarda en Descargas/Custodiapp;
         iPhone (y si falla): se abre «Compartir» para guardarlo en Archivos, enviarlo por WhatsApp o correo. */
      var P = window.Capacitor && window.Capacitor.isNativePlatform && window.Capacitor.isNativePlatform() && window.Capacitor.Plugins, RG = P && P.RccGps;
      var aviso = function (t) { try { window.dispatchEvent(new CustomEvent("rcc-aviso", { detail: t })); } catch (x) {} };
      var compartir = function () { try { var f = new File([b], nom, { type: b.type }); if (navigator.canShare && navigator.canShare({ files: [f] })) return navigator.share({ files: [f], title: nom }).then(function () { return { status: "saved" }; }); } catch (x) {} return null; };
      if (P) {
        var conRG = RG && RG.guardarArchivo ? new Promise(function (ok, no) { var fr = new FileReader(); fr.onload = function () { ok(String(fr.result).split(",")[1] || ""); }; fr.onerror = no; fr.readAsDataURL(b); })
          .then(function (b64) { return RG.guardarArchivo({ nombre: nom, mime: b.type, base64: b64 }); })
          .then(function (r) { aviso("Guardado en " + ((r && r.ruta) || "Descargas/Custodiapp")); return { status: "saved" }; }) : Promise.reject(new Error("sin plugin"));
        return conRG.catch(function () { return compartir() || Promise.reject(new Error("No se pudo guardar el archivo en este teléfono.")); });
      }
      var u = URL.createObjectURL(b), a = document.createElement("a");
      a.href = u; a.download = nom; document.body.appendChild(a); a.click(); try { window.dispatchEvent(new Event("rcc-descarga")); } catch (x) {} setTimeout(function () { URL.revokeObjectURL(u); a.remove(); }, 2000);
      return Promise.resolve({ status: "saved" });
    }
  };
  var caps = { db: dbApi, user: userApi, assets: assetsApi, mcp: mcpApi, downloads: downloadsApi };

  window.claude = {
    standalone: true,
    blobBase: BLOB,
    use: function (n) { return sesionLista().then(function () { return caps[n] || null; }); },
    estado: function () { return { online: S.online, pendientes: S.pend, ultima: S.lastOk }; },
    licencia: function () { return api("licencia"); },
    correoConfig: function (d) { return d ? api("correo_config", d, { timeout: 60000 }) : api("correo_config"); },
    usoServidor: function () { return api("uso_servidor"); },
    cerrarServicio: function (b) { return api("servicio_cerrar", b); }, // 1.9.101: suspender o cancelar
    traerReportes: function (id) { return api("reportes_servicio", { id: id }).then(function (r) { return aplicar({ docs: r.docs || [] }, []).then(function () { notify(); return (r.docs || []).length; }); }); }, // 1.6.82
    optimizar: function (d) { return api("optimizar", d, { timeout: 120000 }); },
    telegram: function (x) { return api("telegram_prueba", x || {}); },
    captcha: function (x) { return api("captcha_cfg", x || {}); },
    apiclaves: function (x) { return api("api_claves", x || {}); },
    crearUsuario: function (x) { return api("usuario_crear", x).then(function (r) { soon(50); return r; }); },
    cambiarContacto: function (x) { return api("contacto_cambiar", x).then(function (r) { soon(50); return r; }); },
    editarUsuario: function (x) { return api("usuario_editar", x).then(function (r) { soon(50); return r; }); },
    claveAdmin: function (uid, clave, usuario) { return api("usuario_clave", { uid: uid, clave: clave, usuario: usuario || "" }); },
    eliminarUsuario: function (uid, inv) { return api("usuario_eliminar", { uid: uid, inv: inv || "" }).then(function (r) { soon(50); return r; }); },
    primerAdmin: function () { return api("primer_admin", {}).then(function (r) { return r && r.id || ""; }); },
    desactivar: function (uid) { return api("usuario_desactivar", { uid: uid }).then(function (r) { soon(50); return r; }); },
    restablecer: function (x) { return api("sistema_restablecer", x).then(function (r) { soon(50); return r; }); },
    telegramReenviar: function (x) { return api("telegram_reenviar", x); },
    panico: function (x) { return api("panico", x); },
    actualizar: function (clave, alConfirmar) { return api("actualizar", { clave: clave, fondo: 1 }, { timeout: 900000, alConfirmar: alConfirmar }); },
    contacto: function (datos, web) { return api("contacto", { datos: datos, web: web || "" }); },
    actEstado: function () { return api("act_estado", undefined, { timeout: 15000 }); },
    respaldos: function () { return api("respaldo_lista"); },
    respaldoCrear: function () { return api("respaldo_crear", {}); },
    respaldoEnvio: function (o) { return api("respaldo_envio", o || {}); },
    respaldoDescargar: function (n) { return fetch(API + "?r=respaldo_descargar&nombre=" + encodeURIComponent(n), { headers: { Authorization: "Bearer " + S.token } }).then(function (r) { if (!r.ok) throw new Error("No se pudo descargar."); return r.blob(); }).then(function (b) { var a = document.createElement("a"); a.href = URL.createObjectURL(b); a.download = n; document.body.appendChild(a); a.click(); try { window.dispatchEvent(new Event("rcc-descarga")); } catch (x) {} setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 2000); }); },
    respaldoRestaurar: function (clave, nombre, archivo) { var f = new FormData(); f.append("clave", clave); if (nombre) f.append("nombre", nombre); if (archivo) f.append("archivo", archivo); return api("respaldo_restaurar", f).then(function (r) { soon(50); return r; }); },
    fichaMia: function () { return api("ficha_mia", {}); }, // 1.9.94
    fichaSolicitar: function (x) { return api("ficha_solicitar", x).then(function (r) { soon(50); return r; }); },
    fichaResolver: function (x) { return api("ficha_resolver", x).then(function (r) { soon(50); return r; }); },
    habilitarEscolta: function (x) { return api("escolta_habilitar", x).then(function (r) { soon(50); return r; }); },
    logout: function salir() {
      var cerrar = function () { return api("logout", {}).catch(function () {}).then(borrarLocal).then(function () { location.reload(); }); };
      // espera a que termine una sincronización en curso y envía lo pendiente antes de preguntar
      var esperar = function (n) { return S.syncing && n > 0 ? new Promise(function (ok) { setTimeout(ok, 300); }).then(function () { return esperar(n - 1); }) : Promise.resolve(); };
      // Varias rondas: lo que la propia app anota mientras se envía (lecturas, ajustes) también sale antes de cerrar
      var rondas = function (n) { return esperar(40).then(syncNow).then(function () { return esperar(40); }).then(function () { return n > 1 && S.pend && S.online !== false ? rondas(n - 1) : null; }); };
      // Solo «otros cambios» (marcas de lectura, ajustes menores): no justifican detener el cierre de sesión
      var soloMenores = function () { return allOf("outbox").then(function (box) { return box.every(function (o) { var p = o.path || ""; return o.k !== "correo" && o.k !== "foto" && !/\/reportes\//.test(p) && !/^propuestas\//.test(p) && !/^chats/.test(p) && !/^servicios\/[^/]+$/.test(p); }); }); };
      return rondas(4).then(function () {
        if (!S.pend) return cerrar();
        return soloMenores().then(function (menor) { if (menor) return cerrar(); return pendDetalle(); }).then(function (det) {
          if (!det || !det.length) return cerrar();
          return dialogoSalida(det).then(function (r) {
            if (r === "reintentar") { S.err = ""; return syncNow().then(function () { return salir(); }); }
            if (r === "cerrar") return cerrar();
          });
        });
      });
    },
    sincronizar: function () { return syncNow().then(function () { return pendDetalle(); }); },
    pendientes: function () { return pendDetalle(); },
    restablecerUsuario: function (uid) { return api("restablecer", { uid: uid }); },
    // Acciones nuevas (1.4): seguridad, GPS, mensajería, datos personales. GET si no hay datos.
    llamar: function (accion, datos, qs) { return api(String(accion).replace(/[^a-z_]/g, "") + (qs ? "&" + qs : ""), datos); }
  };

  /* ---------- arranque ---------- */
  window.addEventListener("online", function () { S.online = true; badge(); soon(0); });
  window.addEventListener("offline", function () { S.online = false; badge(); });
  document.addEventListener("visibilitychange", function () { if (!document.hidden) soon(0); });
  setInterval(function () { if (!document.hidden) syncNow(); }, 20000);
  // Tiempo real: una consulta larga avisa en cuanto el servidor tiene algo nuevo (mensajes, chats, reportes)
  (function () {
    var corriendo = false;
    function esperar() {
      if (corriendo) return; corriendo = true;
      (function lazo() {
        if (!S.token || document.hidden || !S.online && S.err) { setTimeout(function () { corriendo = false; esperar(); }, 4000); corriendo = false; return; }
        api("espera", { cursor: S.cursor }, { timeout: 25000 }).then(function (r) {
          if (r && r.cambio) return syncNow().then(function () { setTimeout(lazo, 150); });
          setTimeout(lazo, r && r.off ? 20000 : 100);
        }, function (e) { setTimeout(lazo, e && e.status === 401 ? 15000 : 5000); });
      })();
    }
    document.addEventListener("visibilitychange", function () { if (!document.hidden) { soon(100); } });
    setTimeout(esperar, 3000);
  })();
  /* Tipografía: se pide sin bloquear la carga (si no hay acceso a Google Fonts, la app abre igual con la fuente del sistema) */
  try { var lf = document.createElement("link"); lf.rel = "stylesheet"; lf.href = "https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@300;400;500;600;700&display=swap"; document.head.appendChild(lf); } catch (x) {}
  /* Borrar la caché del navegador (archivos de la aplicación). No toca los datos guardados sin enviar (IndexedDB) ni la sesión. */
  function purgarCache(deep) {
    var P = [];
    try { if (window.caches && caches.keys) P.push(caches.keys().then(function (k) { return Promise.all(k.filter(function (n) { return n.indexOf("rcc-app-") === 0 || n.indexOf("rcc-ext-") === 0; }).map(function (n) { return caches.delete(n); })); })); } catch (x) {}
    try { if (deep && navigator.serviceWorker && navigator.serviceWorker.getRegistrations) P.push(navigator.serviceWorker.getRegistrations().then(function (L) { return Promise.all(L.map(function (g) { return g.unregister(); })); })); } catch (x) {}
    try { localStorage.removeItem("rcc_lic"); localStorage.removeItem("rcc_marca"); } catch (x) {}
    return Promise.all(P.map(function (q) { return q.catch(function () {}); }));
  }
  window.__rccLimpiarCache = function () { return purgarCache(true).then(function () { var u = location.href.split("#")[0].replace(/([?&])_rc=\d+&?/, "$1").replace(/[?&]$/, ""); location.replace(u + (u.indexOf("?") >= 0 ? "&" : "?") + "_rc=" + Date.now()); }); };
  /* Si la pantalla se queda en «Cargando…» (versión anterior en caché), se ofrece borrar la caché */
  setTimeout(function () { try { var m = document.querySelector("#app main .empty"); if (m && /^\s*Cargando…\s*$/.test(m.textContent)) { m.innerHTML = 'Esto está tardando más de lo normal.<br><br><button type="button" id="rccLimpiarCache" style="font:inherit;font-weight:700;padding:10px 18px;border:0;border-radius:8px;background:#f5a524;cursor:pointer">Borrar caché y recargar</button>'; document.getElementById("rccLimpiarCache").addEventListener("click", function () { this.disabled = true; window.__rccLimpiarCache(); }); } } catch (x) {} }, 12000);
  if ("serviceWorker" in navigator) navigator.serviceWorker.register("sw.js").catch(function (e) { console.warn("SW", e); });
  if (navigator.storage && navigator.storage.persist) navigator.storage.persist().catch(function () {});

  idbOpen().then(function () {
    return Promise.all([kvGet("token"), kvGet("user"), kvGet("cursor"), kvGet("lastOk"), tx("docs", "readonly", function (s) { return s.getAll(); }), allKeys("docs"), allKeys("outbox")]);
  }).then(function (r) {
    S.token = r[0] || null; S.user = r[1] || null; S.cursor = r[2] || 0; S.lastOk = r[3] || 0; S.pend = r[6].length;
    r[5].forEach(function (k, i) { S.docs.set(k, { d: r[4][i], v: ++S.ver }); });
    var viva = false; try { viva = sessionStorage.getItem("rcc_viva") === "1"; } catch (e) {}
    // "Recordarme" desmarcado: al cerrar el navegador se pide la clave otra vez (los datos guardados se conservan)
    // 1.9.2: custodios y choferes nunca pierden la sesión al cerrar el navegador (sin datos en la vía no podrían volver a entrar)
    if (S.token && lsGet("rcc_recordar") === "0" && !viva && !esAppMovil() && !(S.user && S.user.rol === "escolta")) { S.token = null; kvSet("token", null); }
    // Antes de mostrar datos guardados en este equipo se confirma con el servidor que la sesión sigue vigente (sin conexión se usa lo guardado).
    function go() {
      if (!(S.token && S.user)) { pedirIngreso(false); return; }
      api("yo", undefined, { timeout: 4000 }).then(function () { primeraCarga(); }, function (e) {
        if (e && e.status === 401) { S.token = null; kvSet("token", null); pedirIngreso(true); } else primeraCarga();
      });
    }
    if (document.body) go(); else document.addEventListener("DOMContentLoaded", go);
    setTimeout(estadoServidor, 2000); setInterval(estadoServidor, 2 * 60 * 1000);
  }).catch(function (e) {
    console.error(e);
    document.addEventListener("DOMContentLoaded", function () { document.body.insertAdjacentHTML("beforeend", '<div id="rcc-aviso">Este navegador no permite guardar datos (modo privado). Ábralo en una ventana normal.</div>'); });
  });
})();
document.addEventListener("click", function (e) { var t = e.target && e.target.closest ? e.target.closest("[data-rlang]") : null; if (t && window.rccSetLang && (window.rccLang || "es") !== t.getAttribute("data-rlang")) window.rccSetLang(t.getAttribute("data-rlang")); });
