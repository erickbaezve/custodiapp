/* Ingreso, salida, estado del servidor y licencia. */
import { Router } from "express";
import { db, ahoraMs, auditar, instalado, nuevoId } from "../db.js";
import { cfg, VERSION } from "../config.js";
import { ErrorApi, bloqueado, claveOk, crearSesion, falloIngreso, infoSesion, ipCliente, limite, usrNorm, cedNorm, usuarioActual, tokenActual, sha256 } from "../auth.js";
import { docGet, docPut } from "../docs.js";
import { licenciaEstado, licenciaBloqueada, licenciaFuncion, licenciaPublica } from "../licencia.js";
import { h } from "./util.js";

export const sesion = Router();

sesion.all("/estado", h(async (req) => {
  let ok = true, inst = false, nombre = "";
  try { inst = await instalado(); nombre = ((await docGet("config/general"))?.marca?.nombre) ?? ""; } catch { ok = false; }
  const L = inst ? await licenciaEstado(false, req.hostname) : null;
  return { ok, instalado: inst, nombre, hora: ahoraMs(), version: VERSION, recaptcha: "", recaptcha_v: "v2", licencia: L ? { estado: L.estado, aviso: L.aviso ?? "", funciones: L.funciones ?? null } : null };
}));

/** Bloqueo por licencia vencida o suspendida (402), igual que la versión PHP */
export async function exigirLicencia(host: string) {
  const L = await licenciaEstado(false, host);
  if (licenciaBloqueada(L)) throw new ErrorApi(L.aviso || "Licencia no válida.", 402, "licencia", { licencia: { estado: L.estado, aviso: L.aviso, funciones: L.funciones ?? null } });
}

sesion.post("/login", h(async (req) => {
  await exigirLicencia(req.hostname);
  const inp = req.body ?? {}, d = await db();
  await limite("login:" + ipCliente(req), 20, 15); await limite("loginu:" + usrNorm(inp.usuario), 10, 15);
  const u = await d.get("SELECT * FROM usuarios WHERE usuario=? AND rol IN ('admin','operador','visitante')", [usrNorm(inp.usuario)]);
  if (bloqueado(u)) throw new ErrorApi("Acceso bloqueado por intentos fallidos. Intente en 5 minutos.", 429);
  if (!u || !u.activo || !claveOk(String(inp.clave ?? ""), u.clave_hash)) {
    await falloIngreso(u); await auditar("ingreso_fallido", String(inp.usuario ?? ""), null, ipCliente(req));
    await new Promise((r) => setTimeout(r, 300));
    throw new ErrorApi("Usuario o clave incorrectos.", 401);
  }
  // Verificación en dos pasos: se completa en la fase 2 (ver PLAN.md); por ahora se respeta solo si está apagada.
  await auditar("ingreso", u.usuario, u.id, ipCliente(req));
  return infoSesion(u, await crearSesion(u, req.get("user-agent") ?? ""));
}));

sesion.post("/login_escolta", h(async (req) => {
  await exigirLicencia(req.hostname);
  if (!(await licenciaFuncion("escoltas_app"))) throw new ErrorApi("El panel de escoltas no está incluido en el plan contratado.", 402);
  const ced = cedNorm(req.body?.cedula);
  if (ced.length < 5) throw new ErrorApi("Ingrese su número de cédula.");
  await limite("esc:" + ipCliente(req), 10, 15); await limite("escc:" + ced, 10, 15);
  const hInv = sha256("esc:" + ced), inv = await docGet("invitaciones/" + hInv);
  if (!inv || inv.rol !== "escolta") { await auditar("escolta_rechazado", ced.slice(-3)); throw new ErrorApi("Cédula no habilitada. Solicite su registro a la sala de control.", 401); }
  const d = await db();
  let u = await d.get("SELECT * FROM usuarios WHERE cedula=? AND rol='escolta'", [ced]);
  if (u && !u.activo) await d.run("UPDATE usuarios SET activo=1 WHERE id=?", [u.id]);
  u = await d.tx(async (t) => {
    let x = u;
    if (!x) { const id = nuevoId(); await t.run("INSERT INTO usuarios (id, rol, cedula, nombre, creado) VALUES (?,?,?,?,?)", [id, "escolta", ced, inv.nombre ?? "Escolta", ahoraMs()]); x = await t.get("SELECT * FROM usuarios WHERE id=?", [id]); }
    const p = (await docGet("perfiles/" + x!.id, t)) ?? {};
    await docPut(t, "perfiles/" + x!.id, { ...p, rol: "escolta", nombre: inv.nombre ?? "", documento: inv.documento ?? ced, escoltaId: inv.escoltaId ?? "", invitado: hInv, tel: inv.tel ?? "", empresa: inv.empresa ?? "", cargo: "Escolta" }, "servidor");
    if (inv.usadoPor !== x!.id) await docPut(t, "invitaciones/" + hInv, { ...inv, usadoPor: x!.id }, "servidor");
    return x;
  });
  await auditar("ingreso_escolta", ced.slice(-3), u!.id);
  return infoSesion(u!, await crearSesion(u!, req.get("user-agent") ?? ""));
}));

sesion.post("/logout", h(async (req) => {
  const tok = tokenActual(req); if (tok) await (await db()).run("DELETE FROM sesiones WHERE token_hash=?", [sha256(tok)]);
  return { ok: true };
}));
sesion.all("/yo", h(async (req) => { const u = (await usuarioActual(req))!; return { usuario: { id: u.id, rol: u.rol, nombre: u.nombre, usuario: u.usuario } }; }));
sesion.all("/licencia", h(async (req) => { await usuarioActual(req); return licenciaPublica(); }));
export const _cfg = cfg; // (evita advertencia de importación sin uso en compilación estricta)
