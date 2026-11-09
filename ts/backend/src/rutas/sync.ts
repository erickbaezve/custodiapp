/* Sincronización sin conexión (puerto de r=sync): aplica la cola de cambios del equipo y devuelve lo nuevo. */
import { Router } from "express";
import { db, ahoraMs, auditar } from "../db.js";
import { ErrorApi, usuarioActual } from "../auth.js";
import { ctxUsuario, docGet, docPut, mergeUpdate, pathValido, protegerPerfil, puedeEscribir, puedeLeer, type Json } from "../docs.js";
import { licenciaFuncion } from "../licencia.js";
import { exigirLicencia } from "./sesion.js";
import { encolarCorreo, procesarCola } from "../correo.js";
import { h } from "./util.js";

export const sync = Router();

class Rechazo extends Error {}

sync.post("/sync", h(async (req) => {
  await exigirLicencia(req.hostname);
  const u = (await usuarioActual(req))!, ctx = await ctxUsuario(u), d = await db();
  const inp = req.body ?? {}, ops: any[] = Array.isArray(inp.ops) ? inp.ops.slice(0, 500) : [];
  const resultados: Json[] = [];
  for (const op of ops) {
    const id = String(op?.id ?? "").slice(0, 64), k = op?.k, path = op?.path;
    if (!id) continue;
    if (await d.get("SELECT op_id FROM ops WHERE op_id=?", [id])) { resultados.push({ id, ok: true, dup: true }); continue; }
    if (k === "correo") {
      if (u.rol === "escolta") { resultados.push({ id, ok: false, error: "sin permiso" }); continue; }
      if (!(await licenciaFuncion("correo"))) { resultados.push({ id, ok: false, error: "el envío de correos no está incluido en su plan" }); continue; }
      const e = await encolarCorreo(id, op.data ?? {}, u.id);
      await d.run("INSERT INTO ops (op_id, usuario_id, t, resultado) VALUES (?,?,?,?)", [id, u.id, ahoraMs(), e ? "error" : "ok"]);
      resultados.push({ id, ok: !e, error: e }); continue;
    }
    if (typeof path === "string" && path.startsWith("chats/") && !(await licenciaFuncion("chat"))) { resultados.push({ id, ok: false, error: "el chat no está incluido en su plan" }); continue; }
    if (!pathValido(path) || !["set", "update", "delete"].includes(k)) { resultados.push({ id, ok: false, error: "operación no válida" }); continue; }
    if (op.data !== undefined && JSON.stringify(op.data).length > 2 * 1024 * 1024) { resultados.push({ id, ok: false, error: "registro demasiado grande" }); continue; }
    try {
      await d.tx(async (t) => {
        const old = await docGet(path, t);
        let nuevo: Json | null = k === "set" ? (op.data && typeof op.data === "object" ? op.data : {}) : k === "update" ? (old === null ? null : mergeUpdate(old, op.data ?? {})) : null;
        if (k === "update" && old === null) throw new Rechazo("el registro ya no existe");
        if (!puedeEscribir(ctx, path, old, nuevo)) throw new Rechazo("sin permiso");
        if (path.startsWith("perfiles/")) nuevo = protegerPerfil(ctx, old, nuevo);
        if (!(k === "delete" && old === null)) await docPut(t, path, nuevo, u.id);
        // al borrar una invitación se desactiva su usuario
        if (k === "delete" && path.startsWith("invitaciones/") && u.rol === "admin") {
          for (const pr of await t.all("SELECT path, data FROM docs WHERE coll='perfiles' AND eliminado=0")) {
            let pd: Json = {}; try { pd = JSON.parse(pr.data); } catch { /* */ }
            const pid = String(pr.path).slice(9);
            if (pd.invitado === path.slice(13) && pid !== u.id) { await t.run("UPDATE usuarios SET activo=0 WHERE id=?", [pid]); await t.run("DELETE FROM sesiones WHERE usuario_id=?", [pid]); }
          }
        }
        await t.run("INSERT INTO ops (op_id, usuario_id, t, resultado) VALUES (?,?,?,?)", [id, u.id, ahoraMs(), "ok"]);
      });
      resultados.push({ id, ok: true });
    } catch (e) {
      if (!(e instanceof Rechazo)) throw e;
      await d.run("INSERT INTO ops (op_id, usuario_id, t, resultado) VALUES (?,?,?,?)", [id, u.id, ahoraMs(), "rechazado"]);
      const cur = await docGet(path);
      resultados.push({ id, ok: false, error: e.message, doc: { p: path, d: (await puedeLeer(ctx, path, cur)) ? cur : null } });
    }
  }
  const correos = u.rol !== "escolta" ? await procesarCola(3) : {};
  for (const r of resultados) if (correos[r.id]) r.correo = correos[r.id];

  // Descarga de cambios desde la última revisión conocida
  ctx.escSrv = null;
  const docs: Json[] = []; let cursor = Number(inp.cursor ?? 0) || 0, mas = false, completo = false;
  if (u.rol === "escolta") {
    completo = true; cursor = Number((await d.get("SELECT rev FROM contador WHERE id=1"))!.rev);
    for (const r of await d.all("SELECT path, data FROM docs WHERE eliminado=0 AND (coll IN ('config','catalogo','perfiles','invitaciones') OR path LIKE 'servicios/%' OR path LIKE ?)", ["propuestas/" + u.id + "%"])) {
      const data = JSON.parse(r.data); if (await puedeLeer(ctx, r.path, data)) docs.push({ p: r.path, d: data });
    }
  } else {
    const lim = 800, filas = await d.all(`SELECT path, data, rev, eliminado FROM docs WHERE rev > ? ORDER BY rev LIMIT ${lim}`, [cursor]);
    for (const r of filas) {
      cursor = Number(r.rev);
      const data = r.eliminado ? null : JSON.parse(r.data);
      if (!(await puedeLeer(ctx, r.path, data))) continue;
      docs.push(r.eliminado ? { p: r.path, del: 1 } : { p: r.path, d: data });
    }
    mas = filas.length === lim;
  }
  return { resultados, docs, cursor, mas, completo, hora: ahoraMs(), usuario: { id: u.id, rol: u.rol, nombre: u.nombre, usuario: u.usuario } };
}));

/* Enlace público de seguimiento para el cliente (sin usuario) */
sync.get("/seguimiento", h(async (req) => {
  const tk = String(req.query.t ?? "").replace(/[^a-f0-9]/g, "");
  if (tk.length < 16) throw new ErrorApi("Enlace no válido.", 404);
  const d = await db(), row = await d.get("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0 AND data LIKE ?", [`%"tokenPublico":"${tk}"%`]);
  if (!row) throw new ErrorApi("Enlace no válido o vencido.", 404);
  const s = JSON.parse(row.data);
  if (s.entregadoEn && Date.parse(s.entregadoEn) < Date.now() - 864e5) throw new ErrorApi("Este servicio ya fue entregado y el enlace venció.", 410);
  const reps = (await d.all("SELECT data FROM docs WHERE coll=? AND eliminado=0", [row.path + "/reportes"])).map((x) => { const r = JSON.parse(x.data); return { t: r.t ?? "", ubicacion: r.ubicacion ?? "", estado: r.estado ?? "", novedad: r.novedadTipo ?? "", detalle: String(r.novedad ?? "").slice(0, 300) }; }).sort((a, b) => b.t.localeCompare(a.t));
  const m = (await docGet("config/general"))?.marca ?? {}, c = s.conductor ?? {}, es = s.escolta ?? {}, ver = (s.contactoVisitante ?? m.contactoVisitante ?? true) !== false;
  return { empresa: m.nombre ?? "", tz: m.tz ?? "America/Caracas", color: m.colores?.accent ?? m.color ?? "#f0a020", sala: ver ? { tel: m.tel ?? "", wa: m.wa ?? "", correo: m.correo ?? "", cc: m.cc ?? "58" } : null,
    numero: s.numero ?? "", cliente: s.cliente ?? "", origen: s.origen ?? "", destino: s.destino ?? "", placa: s.placa ?? "", estado: s.estado ?? "", ubicacion: s.ubicacion ?? "", coords: s.coords ?? "",
    carga: s.carga ?? "", precintos: s.precintos ?? [], marca: s.marca ?? "", conductor: c.nombre ?? "", escolta: s.sinEscolta ? "" : es.nombre ?? "", escoltaVeh: es.tipoVeh ?? "", frecuencia: Number(s.frecuencia ?? 0), novedad: s.ultimaNovedad ?? "",
    inicio: s.inicioRuta ?? null, entregado: s.entregadoEn ?? null, actualizado: s.actualizado ?? null, reportes: reps.slice(0, 30) };
}));
export const _a = auditar;
