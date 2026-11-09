/* Reglas de negocio compartidas por las pantallas (mismos nombres y estados que la versión actual). */
import { useEffect, useReducer } from "react";
import { almacen, type Doc } from "./api";

export const ESTADOS: Record<string, string> = { programado: "Programado", cargue: "En cargue", ruta: "En ruta", detenido: "Detenido", novedad: "Con novedad", entregado: "Entregado" };
export const NOVEDADES: [string, [string, string][]][] = [
  ["Ruta", [["Inicio de ruta", "ruta"], ["Sin novedad", "ruta"], ["Tráfico denso", "ruta"], ["Llegada a destino", "entregado"]]],
  ["Paradas", [["Parada para descanso", "detenido"], ["Control de autoridades (alcabala)", "detenido"], ["Parada para combustible", "detenido"]]],
  ["Novedades", [["Pinchazo o daño de llanta", "novedad"], ["Falla mecánica", "novedad"], ["Accidente de tránsito", "novedad"], ["Precinto roto o alterado", "novedad"], ["Otra novedad", "novedad"]]],
];
export const NIVEL_DE: Record<string, "ok" | "prec" | "crit"> = { novedad: "crit", detenido: "prec" };
export function nivel(r: Doc | null | undefined): "ok" | "prec" | "crit" {
  if (!r) return "ok";
  if (r.panico || r.estado === "novedad") return "crit";
  return NIVEL_DE[r.estado] ?? "ok";
}
export const ciudad = (c: unknown) => String(c ?? "").split(" (")[0];

export function tzEmpresa(): string { return almacen().doc("config/general")?.marca?.tz || "America/Caracas"; }
export function fecha(t?: string | null): string {
  if (!t) return "—";
  try { return new Date(t).toLocaleString("es", { timeZone: tzEmpresa(), day: "2-digit", month: "short", hour: "2-digit", minute: "2-digit", hour12: true }); } catch { return t; }
}
export function hace(t?: string | null): string {
  if (!t) return "—";
  const m = Math.max(0, Math.round((Date.now() - Date.parse(t)) / 60000));
  return m < 60 ? m + " min" : m < 1440 ? Math.floor(m / 60) + " h " + (m % 60) + " min" : Math.floor(m / 1440) + " d";
}
/** Minutos desde el último reporte que exceden la frecuencia del servicio */
export function atraso(s: Doc): number {
  if (!["ruta", "detenido", "novedad"].includes(s.estado) || !s.actualizado) return 0;
  const f = Number(s.frecuencia) || 30, m = (Date.now() - Date.parse(s.actualizado)) / 60000;
  return m > f ? Math.round(m - f) : 0;
}
export const esOper = (rol?: string) => rol === "admin" || rol === "operador";

/** Vuelve a dibujar el componente cuando cambian los datos sincronizados */
export function useAlmacen() {
  const [, f] = useReducer((x: number) => x + 1, 0);
  useEffect(() => almacen().suscribir(f), []);
  return almacen();
}
