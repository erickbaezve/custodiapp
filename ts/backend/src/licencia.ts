/* Licencia contra el panel del superadministrador (mismo protocolo que la versión PHP: respuesta firmada HMAC). */
import { createHmac, timingSafeEqual } from "node:crypto";
import { cfg, VERSION } from "./config.js";
import { ajuste, ajusteGuardar } from "./db.js";

export interface Licencia { estado: string; aviso?: string; funciones?: Record<string, boolean> | null; vence?: string; dias?: number; _t?: number; _ok?: number; [k: string]: unknown }

export async function licenciaEstado(forzar = false, dominio = ""): Promise<Licencia> {
  const url = cfg("licencia_url"), clave = cfg("licencia_clave").trim().toUpperCase();
  if (!url) return { estado: "sin_servidor", aviso: "", funciones: null };
  if (!clave) return { estado: "invalida", aviso: "Falta la clave de licencia. Comuníquese con su proveedor.", funciones: null };
  let cache: Licencia | null = null;
  try { cache = JSON.parse((await ajuste("licencia_cache", "")) || "null"); } catch { cache = null; }
  if (!forzar && cache && (cache._t ?? 0) > Date.now() / 1000 - 300) return cache; // revisa cada 5 minutos
  let e: Licencia;
  try {
    const q = new URLSearchParams({ clave, dominio, v: VERSION });
    const r = await fetch(url + (url.includes("?") ? "&" : "?") + q, { signal: AbortSignal.timeout(6000) });
    const j: any = await r.json();
    const firma = createHmac("sha256", clave).update(String(j?.datos ?? "")).digest("hex");
    if (j?.datos && j?.firma && firma.length === String(j.firma).length && timingSafeEqual(Buffer.from(firma), Buffer.from(String(j.firma)))) {
      e = JSON.parse(j.datos); e._t = Math.floor(Date.now() / 1000); e._ok = e._t;
    } else if (j?.estado === "invalida") e = { estado: "invalida", aviso: j.aviso ?? "Licencia no válida.", funciones: null, _t: Math.floor(Date.now() / 1000) };
    else throw new Error("respuesta no válida");
  } catch {
    // sin conexión con el servidor de licencias: se usa la última respuesta válida hasta 7 días
    if (cache && (cache._ok ?? 0) > Date.now() / 1000 - 7 * 86400) { cache._t = Math.floor(Date.now() / 1000) - 240; await ajusteGuardar("licencia_cache", JSON.stringify(cache)); return cache; }
    e = { estado: "sin_verificar", aviso: "No se pudo verificar la licencia en los últimos 7 días. Revise la conexión a internet del servidor.", funciones: null, _t: Math.floor(Date.now() / 1000) - 240 };
  }
  await ajusteGuardar("licencia_cache", JSON.stringify(e));
  return e;
}
export const licenciaBloqueada = (e: Licencia) => ["vencida", "suspendida", "invalida"].includes(e.estado);
export async function licenciaFuncion(f: string): Promise<boolean> {
  const e = await licenciaEstado(); return !e.funciones || e.funciones[f] !== false;
}
export async function licenciaPublica(): Promise<Record<string, unknown>> {
  const e = await licenciaEstado(); const o: Record<string, unknown> = {};
  for (const k of ["estado", "aviso", "vence", "dias", "funciones", "plan", "monto", "gracia", "desde", "pagos", "empresa", "actualizacion"]) o[k] = e[k] ?? null;
  o.version = VERSION; return o;
}
