/* Configuración: variables de entorno (Google Cloud, AWS, Docker) o archivo config.local.json.
   Las mismas claves que la versión PHP (sin el prefijo RCC_ y en minúsculas en el archivo). */
import { readFileSync, existsSync } from "node:fs";
import { join } from "node:path";

let archivo: Record<string, unknown> = {};
const ruta = join(process.cwd(), "config.local.json");
if (existsSync(ruta)) {
  try { archivo = JSON.parse(readFileSync(ruta, "utf8")); } catch { archivo = {}; }
}

/** Lee una clave: primero RCC_<CLAVE> del entorno, luego config.local.json, luego el valor por defecto. */
export function cfg(clave: string, def = ""): string {
  const env = process.env["RCC_" + clave.toUpperCase()];
  if (env !== undefined && env !== "") return env;
  const v = archivo[clave];
  return v === undefined || v === null || v === "" ? def : String(v);
}
export function cfgNum(clave: string, def: number): number {
  const n = Number(cfg(clave, String(def)));
  return Number.isFinite(n) ? n : def;
}
export const VERSION = "2.0.0-alfa.1";
