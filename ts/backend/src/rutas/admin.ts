/* Usuarios, custodios, fotos y pánico (puerto de usuario_*, escolta_habilitar, foto*, panico de servidor/api/index.php). */
import { Router } from "express";
import multer from "multer";
import { db, ahoraMs, auditar, nuevoId, ajusteGuardar } from "../db.js";
import { ErrorApi, usuarioActual, usrNorm, claveDebil, hashClave, docNorm, sha256 } from "../auth.js";
import { docGet, docPut } from "../docs.js";
import { licenciaFuncion } from "../licencia.js";
import { almacenTipo, almacenGuardar, almacenLeer, almacenBorrar, tipoPorContenido } from "../almacen.js";
import { enviarCorreo } from "../correo.js";
import { h } from "./util.js";

export const admin = Router();
const subir = multer({ storage: multer.memoryStorage(), limits: { fileSize: 12 * 1024 * 1024 } });
const solo = async (req: any, roles: string[], msg: string) => {
  const u = await usuarioActual(req); if (!roles.includes(u!.rol)) throw new ErrorApi(msg, 403); return u!;
};
const limpiarId = (v: unknown) => String(v ?? "").replace(/[^A-Za-z0-9_-]/g, "");

admin.post("/usuario_crear", h(async (req) => {
  const a = await solo(req, ["admin"], "Solo el administrador crea usuarios."), inp = req.body ?? {};
  const rol = ["admin", "operador", "visitante"].includes(inp.rol) ? inp.rol : "operador";
  const usuario = usrNorm(inp.usuario), clave = String(inp.clave ?? ""), nombre = String(inp.nombre ?? "").trim();
  if (!nombre) throw new ErrorApi("Ingrese el nombre.");
  if (!/^[a-z0-9._-]{4,30}$/.test(usuario)) throw new ErrorApi("Usuario no válido: 4 a 30 caracteres (letras, números, punto o guion).");
  const e = claveDebil(clave); if (e) throw new ErrorApi(e);
  const d = await db();
  if (await d.get("SELECT id FROM usuarios WHERE usuario=?", [usuario])) throw new ErrorApi("Ese usuario ya existe.", 409);
  const id = nuevoId();
  await d.tx(async (t) => {
    await t.run("INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, creado) VALUES (?,?,?,?,?,?)", [id, rol, usuario, hashClave(clave), nombre, ahoraMs()]);
    const perf: Record<string, any> = { rol, usuario, nombre, creado: new Date().toISOString(), por: a.id };
    for (const k of ["documento", "cargo", "tel", "correo", "empresa"]) perf[k] = String(inp[k] ?? "").trim();
    perf.docTipo = String(inp.docTipo ?? "").toUpperCase().replace(/[^A-Z]/g, "") || "V";
    const hh = (v: unknown) => (/^([01]\d|2[0-3]):[0-5]\d$/.test(String(v)) ? String(v) : null);
    if (rol === "operador" && inp.horario && typeof inp.horario === "object") perf.horario = { ini: hh(inp.horario.ini) ?? "07:00", fin: hh(inp.horario.fin) ?? "19:00" };
    await docPut(t, "perfiles/" + id, perf, a.id);
  });
  await auditar("usuario_creado", usuario, a.id);
  return { ok: true, id };
}));

admin.post("/usuario_clave", h(async (req) => {
  const a = await solo(req, ["admin"], "Solo el administrador."), inp = req.body ?? {}, d = await db();
  let u = await d.get("SELECT * FROM usuarios WHERE id=?", [String(inp.uid ?? "")]);
  if (!u && inp.usuario) u = await d.get("SELECT * FROM usuarios WHERE usuario=?", [usrNorm(inp.usuario)]);
  if (!u || u.rol === "escolta") throw new ErrorApi("Ese usuario todavía no tiene cuenta creada en el servidor. Pídale que ingrese una vez o vuelva a crearlo.", 404);
  const e = claveDebil(String(inp.clave ?? "")); if (e) throw new ErrorApi(e);
  await d.run("UPDATE usuarios SET clave_hash=?, activo=1, intentos=0, bloqueado_hasta=0 WHERE id=?", [hashClave(String(inp.clave)), u.id]);
  await d.run("DELETE FROM sesiones WHERE usuario_id=?", [u.id]); await auditar("clave_admin", u.usuario, a.id);
  return { ok: true };
}));

admin.post("/usuario_desactivar", h(async (req) => {
  const a = await solo(req, ["admin"], "Solo el administrador."), uid = String(req.body?.uid ?? ""), d = await db();
  if (uid === a.id) throw new ErrorApi("No puede quitarse el acceso a sí mismo.");
  await d.run("UPDATE usuarios SET activo=0 WHERE id=?", [uid]); await d.run("DELETE FROM sesiones WHERE usuario_id=?", [uid]);
  await d.tx(async (t) => { const p = await docGet("perfiles/" + uid, t); if (p) { p.desactivado = new Date().toISOString(); await docPut(t, "perfiles/" + uid, p, a.id); } });
  await auditar("usuario_desactivado", uid, a.id); return { ok: true };
}));

admin.post("/usuario_eliminar", h(async (req) => {
  const a = await solo(req, ["admin"], "Solo el administrador."), inp = req.body ?? {}, uid = String(inp.uid ?? ""), d = await db();
  let iid = limpiarId(inp.inv);
  if (uid === a.id) throw new ErrorApi("No puede eliminarse a sí mismo.");
  const t0 = uid ? await d.get("SELECT id, rol FROM usuarios WHERE id=?", [uid]) : null;
  if (t0?.rol === "admin") throw new ErrorApi("Un administrador no se elimina desde aquí: quítele el acceso.");
  await d.tx(async (t) => {
    if (t0) {
      const p = await docGet("perfiles/" + uid, t); if (p?.invitado && !iid) iid = limpiarId(p.invitado);
      await t.run("DELETE FROM sesiones WHERE usuario_id=?", [uid]); await t.run("DELETE FROM usuarios WHERE id=?", [uid]);
      await docPut(t, "perfiles/" + uid, null, a.id);
      for (const k of ["2fa:", "2fa_disp:", "2fa_canal:", "totp_p:"]) { try { await t.run("DELETE FROM ajustes WHERE clave=?", [k + uid]); } catch { /* */ } }
    }
    if (iid) { const iv = await docGet("invitaciones/" + iid, t); if (iv?.rol === "admin") throw new ErrorApi("Un administrador no se elimina desde aquí."); if (iv) await docPut(t, "invitaciones/" + iid, null, a.id); }
  });
  await auditar("usuario_eliminado", uid || iid, a.id); return { ok: true };
}));

admin.post("/escolta_habilitar", h(async (req) => {
  const a = await solo(req, ["admin", "operador"], "Sin permiso."), inp = req.body ?? {}, d = await db();
  const ced = docNorm(inp.documento, inp.docTipo);
  if (ced.length < 5) throw new ErrorApi("El custodio debe tener una cédula válida registrada en la base de Custodios.");
  const hid = sha256("esc:" + ced);
  await d.tx(async (t) => {
    const old = (await docGet("invitaciones/" + hid, t)) ?? {};
    const inv = { ...old, rol: "escolta", nombre: String(inp.nombre ?? "Custodio").trim(), documento: String(inp.documento ?? ""), escoltaId: String(inp.escoltaId ?? ""), tel: String(inp.tel ?? ""), empresa: String(inp.empresa ?? ""), cargo: inp.chofer ? "Chofer" : "Custodio", chofer: !!inp.chofer, fin: ced.slice(-3), creado: old.creado ?? new Date().toISOString(), por: a.id };
    await docPut(t, "invitaciones/" + hid, inv, a.id);
    if (inv.escoltaId) for (const o of await t.all("SELECT path, data FROM docs WHERE coll='invitaciones' AND eliminado=0 AND path<>?", ["invitaciones/" + hid])) {
      let od: any; try { od = JSON.parse(o.data); } catch { continue; }
      if (od?.rol !== "escolta" || od.escoltaId !== inv.escoltaId) continue;
      if (od.usadoPor) await t.run("UPDATE usuarios SET cedula=? WHERE id=?", [ced, od.usadoPor]);
      await docPut(t, o.path, null, a.id);
    }
    const u = await t.get("SELECT id FROM usuarios WHERE cedula=? AND rol='escolta'", [ced]); if (u) await t.run("UPDATE usuarios SET activo=1 WHERE id=?", [u.id]);
  });
  return { ok: true, id: hid };
}));

/* ---------- Fotos y notas de voz ---------- */
admin.post("/foto_subir", subir.single("archivo"), h(async (req) => {
  const u = await usuarioActual(req), id = String(req.body?.id ?? "").toLowerCase(), d = await db();
  if (!/^[a-f0-9]{32}$/.test(id)) throw new ErrorApi("Identificador de foto no válido.");
  if (await d.get("SELECT id FROM fotos WHERE id=?", [id])) return { id, ok: true, dup: true };
  const f = (req as any).file as { buffer: Buffer } | undefined; if (!f) throw new ErrorApi("No se recibió la foto.");
  const det = tipoPorContenido(f.buffer); if (!det) throw new ErrorApi("El archivo no es una imagen ni una nota de voz.");
  if (det.audio) {
    if (f.buffer.length > 6 * 1024 * 1024) throw new ErrorApi("La nota de voz es demasiado larga.");
    if (!(await licenciaFuncion("chat"))) throw new ErrorApi("El chat no está incluido en el plan contratado.", 402);
  } else if (!(await licenciaFuncion("fotos"))) throw new ErrorApi("Las fotos no están incluidas en el plan contratado.", 402);
  const ym = new Date().toISOString().slice(0, 7).replace("-", "/");
  const clave = (det.audio ? "audios/" : "fotos/") + ym + "/" + id;
  await almacenGuardar(clave, f.buffer, det.tipo);
  await d.run("INSERT INTO fotos (id, almacen, clave, tipo, bytes, autor, creado) VALUES (?,?,?,?,?,?,?)", [id, almacenTipo(), clave, det.tipo, f.buffer.length, u!.id, ahoraMs()]);
  return { id, ok: true };
}));

admin.get("/foto", async (req, res) => {
  try {
    await usuarioActual(req);
    const f = await (await db()).get("SELECT * FROM fotos WHERE id=?", [String(req.query.id ?? "").toLowerCase()]);
    const b = f ? await almacenLeer(f.almacen, f.clave) : null;
    if (!f || !b) { res.status(404).type("text/plain").send("no"); return; }
    res.set({ "Content-Type": f.tipo, "Cache-Control": "private, max-age=31536000, immutable", "Accept-Ranges": "bytes" });
    const m = /bytes=(\d*)-(\d*)/.exec(req.get("range") ?? ""), len = b.length;
    if (m && (m[1] || m[2])) {   // el iPhone (Safari) exige rangos para reproducir notas de voz
      const ini = m[1] === "" ? Math.max(0, len - Number(m[2])) : Number(m[1]), fin = m[1] !== "" && m[2] !== "" ? Math.min(Number(m[2]), len - 1) : len - 1;
      if (ini > fin || ini >= len) { res.status(416).set("Content-Range", `bytes */${len}`).end(); return; }
      res.status(206).set({ "Content-Range": `bytes ${ini}-${fin}/${len}`, "Content-Length": String(fin - ini + 1) }).end(b.subarray(ini, fin + 1)); return;
    }
    res.set("Content-Length", String(len)).end(b);
  } catch (e) { const c = e instanceof ErrorApi ? e.codigo : 500; res.status(c).json({ error: "sesion", mensaje: e instanceof ErrorApi ? e.mensaje : "Error" }); }
});

admin.get("/fotos_lista", h(async (req) => {
  await solo(req, ["admin"], "Solo el administrador."); const d = await db();
  const L = (await d.all("SELECT id, tipo, bytes, creado FROM fotos WHERE tipo LIKE 'image/%' ORDER BY creado DESC LIMIT 600")).map((r) => ({ id: r.id, contentType: r.tipo, sizeBytes: Number(r.bytes), createdAt: new Date(Number(r.creado)).toISOString() }));
  const t = await d.get("SELECT COUNT(*) n, COALESCE(SUM(bytes),0) b FROM fotos WHERE tipo LIKE 'image/%'");
  return { assets: L, usage: { count: Number(t!.n), bytes: Number(t!.b) } };
}));
admin.post("/foto_borrar", h(async (req) => {
  const u = await solo(req, ["admin"], "Solo el administrador."), id = String(req.body?.id ?? "").toLowerCase(), d = await db();
  if (!/^[a-f0-9]{32}$/.test(id)) throw new ErrorApi("Identificador no válido.");
  const f = await d.get("SELECT * FROM fotos WHERE id=?", [id]); if (!f) return { ok: true };
  try { await almacenBorrar(f.almacen, f.clave); } catch { /* */ }
  await d.run("DELETE FROM fotos WHERE id=?", [id]); await auditar("foto_borrada", id, u.id); return { ok: true };
}));

/* ---------- Botón de pánico ---------- */
admin.post("/panico", h(async (req) => {
  const u = (await usuarioActual(req))!, inp = req.body ?? {};
  const sv = (await docGet("servicios/" + limpiarId(inp.servicioId))) ?? {}, cfgG = (await docGet("config/general")) ?? {}, dir = (await docGet("directorio/destinatarios")) ?? {};
  const L: any[] = [...(cfgG.destinatarios ?? []), ...(dir.lista ?? [])], mails = [...new Set(L.filter((x) => x.auto && x.correo).map((x) => String(x.correo)))];
  const co = /^-?\d+(\.\d+)?,-?\d+(\.\d+)?$/.test(String(inp.coords ?? "")) ? String(inp.coords) : "";
  const nombre = inp.nombre ?? u.nombre, ruta = `${sv.origen ?? ""} → ${sv.destino ?? ""}`;
  const txt = `ALERTA · BOTÓN DE PÁNICO\nCustodio: ${nombre}\nGuía: ${sv.numero ?? ""} · Placa: ${sv.placa ?? ""}\nCliente: ${sv.cliente ?? ""}\nRuta: ${ruta}\nHora: ${new Date().toLocaleString("es", { timeZone: cfgG.marca?.tz || "America/Bogota" })}` + (co ? `\nUbicación: https://maps.google.com/?q=${co}` : "\nUbicación GPS no disponible");
  let correo: string | null = null;
  if (mails.length) {
    try {
      const esc = (s: string) => s.replace(/[&<>"]/g, (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]!));
      await enviarCorreo(mails, `ALERTA · BOTÓN DE PÁNICO · Guía ${sv.numero ?? ""} · ${sv.cliente ?? ""}`, txt, `<div style="font-family:Arial"><h2 style="color:#b42318">🚨 BOTÓN DE PÁNICO ACTIVADO</h2><pre style="font:14px Arial;white-space:pre-wrap">${esc(txt)}</pre>${co ? `<p><a href="https://maps.google.com/?q=${co}">Ver ubicación en el mapa</a></p>` : ""}</div>`);
      correo = "enviado";
    } catch (e: any) { correo = String(e?.message ?? e); }
  }
  await auditar("panico", `${sv.numero ?? ""} ${co}`, u.id);
  // Telegram: pendiente de portar (fase 2, ver PLAN.md); la alerta sale por correo.
  return { ok: true, telegram: null, correo };
}));
void ajusteGuardar;
