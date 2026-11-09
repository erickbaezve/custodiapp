/* Sesiones y claves (compatibles con la versión PHP: mismo hash de token y claves bcrypt $2y$). */
import type { Request } from "express";
import { createHash, randomBytes } from "node:crypto";
import bcrypt from "bcryptjs";
import { db, ahoraMs, type Fila } from "./db.js";
import { cfg, cfgNum } from "./config.js";

export class ErrorApi extends Error {
  constructor(public mensaje: string, public codigo = 400, public tipo = "solicitud", public extra: Record<string, unknown> = {}) { super(mensaje); }
}
export const sha256 = (s: string) => createHash("sha256").update(s).digest("hex");
const sesionDias = () => cfgNum("sesion_dias", 30);

export async function crearSesion(u: Fila, agente = ""): Promise<string> {
  const tok = randomBytes(32).toString("hex"), t = ahoraMs(), d = await db();
  await d.run("INSERT INTO sesiones (token_hash, usuario_id, creado, expira, agente) VALUES (?,?,?,?,?)", [sha256(tok), u.id, t, t + sesionDias() * 864e5, agente.slice(0, 200)]);
  await d.run("UPDATE usuarios SET intentos=0, bloqueado_hasta=0, ultimo_ingreso=? WHERE id=?", [t, u.id]);
  return tok;
}
export function tokenActual(req: Request): string {
  const h = req.get("authorization") ?? "";
  if (/^bearer /i.test(h)) return h.slice(7).trim();
  return req.get("x-rcc-token") ?? "";
}
export async function usuarioActual(req: Request, obligatorio = true): Promise<Fila | null> {
  const tok = tokenActual(req), d = await db();
  if (tok) {
    const s = await d.get("SELECT usuario_id, expira FROM sesiones WHERE token_hash=?", [sha256(tok)]);
    if (s && Number(s.expira) > ahoraMs()) {
      const u = await d.get("SELECT * FROM usuarios WHERE id=? AND activo=1", [s.usuario_id]);
      if (u) {
        if (Number(s.expira) - ahoraMs() < (sesionDias() * 864e5) / 2) await d.run("UPDATE sesiones SET expira=? WHERE token_hash=?", [ahoraMs() + sesionDias() * 864e5, sha256(tok)]);
        return u;
      }
    }
  }
  if (obligatorio) throw new ErrorApi("Sesión vencida. Ingrese de nuevo.", 401, "sesion");
  return null;
}
/** PHP guarda $2y$; bcryptjs entiende $2a$/$2b$ (mismo algoritmo). */
export function claveOk(clave: string, hash: string | null): boolean {
  if (!hash) return false;
  try { return bcrypt.compareSync(clave, hash.replace(/^\$2y\$/, "$2b$")); } catch { return false; }
}
export const hashClave = (c: string) => bcrypt.hashSync(c, 10).replace(/^\$2b\$/, "$2y$");
export const bloqueado = (u: Fila | null) => !!u && Number(u.bloqueado_hasta) > ahoraMs();
export async function falloIngreso(u: Fila | null) {
  if (!u) return;
  const n = Number(u.intentos) + 1, hasta = n >= 5 ? ahoraMs() + 5 * 60000 : 0;
  await (await db()).run("UPDATE usuarios SET intentos=?, bloqueado_hasta=? WHERE id=?", [n >= 5 ? 0 : n, hasta, u.id]);
}
export const usrNorm = (u: unknown) => String(u ?? "").trim().toLowerCase();
export const cedNorm = (c: unknown) => String(c ?? "").replace(/[^0-9]/g, "");
export const infoSesion = (u: Fila, tok: string) => ({ token: tok, usuario: { id: u.id, rol: u.rol, nombre: u.nombre, usuario: u.usuario } });

export function ipCliente(req: Request): string {
  if (cfg("confiar_proxy") === "1") { const f = req.get("x-forwarded-for"); if (f) return f.split(",")[0].trim(); }
  return req.socket.remoteAddress ?? "0.0.0.0";
}
/** Límite de intentos: max por ventana de minutos para una clave (misma lógica que PHP, en la tabla ajustes) */
export async function limite(clave: string, max: number, minutos: number) {
  const { ajuste, ajusteGuardar } = await import("./db.js");
  const k = "lim:" + sha256(clave).slice(0, 40), t = ahoraMs(), v = minutos * 60000;
  let d: { desde: number; n: number } | null = null;
  try { d = JSON.parse((await ajuste(k)) ?? "null"); } catch { d = null; }
  if (!d || t - d.desde > v) d = { desde: t, n: 0 };
  d.n++; await ajusteGuardar(k, JSON.stringify(d));
  if (d.n > max) { const falta = Math.ceil((v - (t - d.desde)) / 60000); throw new ErrorApi(`Demasiados intentos. Espere ${falta} minuto${falta > 1 ? "s" : ""} e intente de nuevo.`, 429, "limite"); }
}

export const docNorm = (c: unknown, t: unknown = "") => (["PA", "OT"].includes(String(t).toUpperCase()) ? String(c ?? "").replace(/[^A-Za-z0-9]/g, "").toUpperCase() : cedNorm(c));
export function claveDebil(c: string): string {
  if (c.length < 10) return "La clave debe tener al menos 10 caracteres.";
  if (!/[A-ZÁÉÍÓÚÑ]/.test(c)) return "La clave debe tener al menos una letra MAYÚSCULA.";
  if (!/[a-záéíóúñ]/.test(c)) return "La clave debe tener al menos una letra minúscula.";
  if (!/\d/.test(c)) return "La clave debe tener al menos un número.";
  if (/^(.)\1+$/.test(c) || ["1234567890", "contraseña1", "password12", "qwerty1234"].includes(c.toLowerCase())) return "La clave es demasiado fácil de adivinar.";
  return "";
}
