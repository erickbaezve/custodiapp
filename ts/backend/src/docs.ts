/* Documentos sincronizables y reglas de acceso por rol (puerto de servidor/lib/docs.php). */
import { db, ahoraMs, type Db } from "./db.js";

export type Json = Record<string, any>;
export interface Ctx { id: string; rol: string; perfil: Json; escSrv: Set<string> | null }

export const collDe = (path: string) => path.split("/").slice(0, -1).join("/");
export function pathValido(p: unknown): p is string {
  return typeof p === "string" && p.length <= 190 && /^[A-Za-z0-9_\-]+(\/[A-Za-z0-9_\-]+)*$/.test(p) && p.split("/").length % 2 === 0;
}
export async function docGet(path: string, d?: Db): Promise<Json | null> {
  const r = await (d ?? (await db())).get("SELECT data, eliminado FROM docs WHERE path=?", [path]);
  if (!r || r.eliminado) return null;
  try { return JSON.parse(r.data); } catch { return null; }
}
async function siguienteRev(d: Db): Promise<number> {
  await d.run("UPDATE contador SET rev = rev + 1 WHERE id=1");
  return Number((await d.get("SELECT rev FROM contador WHERE id=1"))!.rev);
}
/** Guarda (o elimina con data=null) y devuelve la revisión nueva. Debe ir dentro de una transacción. */
export async function docPut(d: Db, path: string, data: Json | null, autor: string | null = null): Promise<number> {
  const rev = await siguienteRev(d), t = ahoraMs(), json = data === null ? null : JSON.stringify(data), del = data === null ? 1 : 0;
  if (await d.get("SELECT path FROM docs WHERE path=?", [path])) await d.run("UPDATE docs SET data=?, rev=?, actualizado=?, eliminado=?, autor=? WHERE path=?", [json, rev, t, del, autor, path]);
  else await d.run("INSERT INTO docs (path, coll, data, rev, actualizado, eliminado, autor) VALUES (?,?,?,?,?,?,?)", [path, collDe(path), json, rev, t, del, autor]);
  return rev;
}
/** update() con claves "a.b" igual que el prototipo */
export function mergeUpdate(old: Json, patch: Json): Json {
  const o: Json = structuredClone(old ?? {});
  for (const [k, v] of Object.entries(patch ?? {})) {
    const partes = k.split("."); let ref = o;
    partes.forEach((p, i) => {
      if (i === partes.length - 1) ref[p] = v;
      else { if (typeof ref[p] !== "object" || ref[p] === null || Array.isArray(ref[p])) ref[p] = {}; ref = ref[p]; }
    });
  }
  return o;
}

export async function ctxUsuario(u: Json): Promise<Ctx> {
  return { id: u.id, rol: u.rol, perfil: (await docGet("perfiles/" + u.id)) ?? {}, escSrv: null };
}
async function serviciosDeEscolta(ctx: Ctx): Promise<Set<string>> {
  if (ctx.escSrv) return ctx.escSrv;
  const ids = new Set<string>(); const esc = ctx.perfil.escoltaId ?? "";
  if (esc) for (const r of await (await db()).all("SELECT path, data FROM docs WHERE coll='servicios' AND eliminado=0")) {
    try { if (JSON.parse(r.data)?.escolta?.escId === esc) ids.add(String(r.path).slice(10)); } catch { /* */ }
  }
  return (ctx.escSrv = ids);
}

export async function puedeLeer(ctx: Ctx, path: string, data: Json | null = null): Promise<boolean> {
  const p = path.split("/"), c = p[0], rol = ctx.rol, uid = ctx.id, inv = ctx.perfil.invitado ?? "-";
  if (rol === "admin") return true;
  if (c === "config" || c === "catalogo") return true;
  if (c === "perfiles") return p[1] === uid;
  if (c === "invitaciones") return p[1] === inv;
  if (c === "aprobaciones") return false;
  if (c === "chatsadm") return rol === "operador" && (p[1] === uid || p[1] === inv);
  if (rol === "operador") return true;
  if (rol === "visitante") return c === "servicios" && (p.length > 2 || !data || data.estado !== "entregado");
  if (rol === "escolta") {
    if (c === "turno") return true;
    if (c === "chats") return p[1] === uid || p[1] === (ctx.perfil.escoltaId ?? "-");
    if (c === "propuestas" || c === "bitacora") return p[1] === uid;
    if (c === "servicios") {
      if (p.length === 2 && data && data.escolta?.escId === (ctx.perfil.escoltaId ?? "-")) return true;
      return (await serviciosDeEscolta(ctx)).has(p[1] ?? "");
    }
  }
  return false;
}
export function puedeEscribir(ctx: Ctx, path: string, _old: Json | null, nuevo: Json | null): boolean {
  const p = path.split("/"), c = p[0], rol = ctx.rol, uid = ctx.id, inv = ctx.perfil.invitado ?? "-";
  if (c === "perfiles") return rol === "admin" || (p[1] === uid && nuevo !== null);
  if (rol === "admin") return true;
  if (["config", "invitaciones", "aprobaciones"].includes(c)) return false;
  if (c === "chatsadm") return rol === "operador" && (p[1] === uid || p[1] === inv);
  if (rol === "operador") return true;
  if (rol === "escolta") return (c === "chats" && (p[1] === uid || p[1] === (ctx.perfil.escoltaId ?? "-"))) || (["propuestas", "bitacora"].includes(c) && p[1] === uid);
  return false;
}
/** Campos del perfil que solo el administrador cambia */
export function protegerPerfil(ctx: Ctx, old: Json | null, nuevo: Json | null): Json | null {
  if (ctx.rol === "admin" || nuevo === null) return nuevo;
  for (const k of ["rol", "usuario", "invitado", "escoltaId", "pinHash"]) {
    if (old && k in old) nuevo[k] = old[k]; else delete nuevo[k];
  }
  return nuevo;
}
