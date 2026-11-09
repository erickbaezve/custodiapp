/* Cliente de la API y sincronización.
   - Guarda la sesión en el equipo (localStorage).
   - Cola de cambios: cada set/update/delete se guarda y se envía con /api/sync; si no hay internet queda pendiente.
   - Descarga los cambios de los demás desde el último cursor y mantiene todos los documentos en memoria. */
"use client";

export type Doc = Record<string, any>;
export interface Usuario { id: string; rol: "admin" | "operador" | "escolta" | "visitante"; nombre: string; usuario?: string }
type Op = { id: string; k: "set" | "update" | "delete" | "correo"; path?: string; data?: unknown };

const LS = {
  get: (k: string) => { try { return localStorage.getItem(k); } catch { return null; } },
  set: (k: string, v: string | null) => { try { v === null ? localStorage.removeItem(k) : localStorage.setItem(k, v); } catch { /* sin almacenamiento */ } },
};

export class ErrorApi extends Error { constructor(msg: string, public codigo = 0, public tipo = "", public datos: Doc = {}) { super(msg); } }

export async function api<T = Doc>(accion: string, cuerpo?: unknown): Promise<T> {
  const tok = LS.get("rcc_token");
  let r: Response;
  try {
    r = await fetch("/api/" + accion, {
      method: cuerpo === undefined ? "GET" : "POST", cache: "no-store",
      headers: { "Content-Type": "application/json", ...(tok ? { Authorization: "Bearer " + tok } : {}) },
      body: cuerpo === undefined ? undefined : JSON.stringify(cuerpo),
    });
  } catch { throw new ErrorApi("Sin conexión con el servidor", 0, "offline"); }
  const j = await r.json().catch(() => ({}));
  if (!r.ok) throw new ErrorApi(j.mensaje || "Error del servidor", r.status, j.error, j);
  return j as T;
}

/* ---------- Almacén sincronizado ---------- */
type Oyente = () => void;
class Almacen {
  docs = new Map<string, Doc>();
  cursor = Number(LS.get("rcc_cursor") || 0);
  cola: Op[] = JSON.parse(LS.get("rcc_cola") || "[]");
  usuario: Usuario | null = JSON.parse(LS.get("rcc_usuario") || "null");
  enLinea = true; sincronizando = false; error = "";
  private oyentes = new Set<Oyente>();
  private timer: ReturnType<typeof setInterval> | null = null;

  constructor() {
    try { const g = JSON.parse(LS.get("rcc_docs") || "[]") as [string, Doc][]; g.forEach(([p, d]) => this.docs.set(p, d)); } catch { /* */ }
  }
  suscribir(f: Oyente) { this.oyentes.add(f); return () => { this.oyentes.delete(f); }; }
  private avisar() { this.oyentes.forEach((f) => f()); }
  private guardar() {
    LS.set("rcc_cola", JSON.stringify(this.cola)); LS.set("rcc_cursor", String(this.cursor));
    try { LS.set("rcc_docs", JSON.stringify([...this.docs])); } catch { /* lleno: se vuelve a descargar */ }
  }
  /** Documentos de una colección, ej. "servicios" o "servicios/abc/reportes" */
  coleccion(coll: string): (Doc & { id: string })[] {
    const n = coll.split("/").length + 1, out: (Doc & { id: string })[] = [];
    this.docs.forEach((d, p) => { if (p.startsWith(coll + "/") && p.split("/").length === n) out.push({ ...d, id: p.slice(coll.length + 1) }); });
    return out;
  }
  doc(path: string) { return this.docs.get(path) ?? null; }
  private encolar(op: Omit<Op, "id">) { this.cola.push({ id: crypto.randomUUID().replace(/-/g, ""), ...op } as Op); this.guardar(); this.avisar(); void this.sincronizar(); }
  set(path: string, data: Doc) { this.docs.set(path, data); this.encolar({ k: "set", path, data }); }
  update(path: string, data: Doc) { const old = this.docs.get(path) ?? {}; this.docs.set(path, { ...old, ...data }); this.encolar({ k: "update", path, data }); }
  borrar(path: string) { this.docs.delete(path); this.encolar({ k: "delete", path }); }
  correo(data: Doc) { this.encolar({ k: "correo", data }); }
  nuevoId() { return crypto.randomUUID().replace(/-/g, "").slice(0, 20); }

  async sincronizar(): Promise<void> {
    if (!this.usuario || this.sincronizando) return;
    this.sincronizando = true; this.avisar();
    try {
      let mas = true;
      while (mas) {
        const lote = this.cola.slice(0, 200);
        const r = await api<Doc>("sync", { cursor: this.cursor, ops: lote });
        const hechos = new Set((r.resultados ?? []).map((x: Doc) => x.id));
        this.cola = this.cola.filter((o) => !hechos.has(o.id));
        if (r.completo) { this.docs.clear(); }
        for (const d of r.docs ?? []) { if (d.del) this.docs.delete(d.p); else this.docs.set(d.p, d.d); }
        for (const x of r.resultados ?? []) if (!x.ok && x.doc) { if (x.doc.d) this.docs.set(x.doc.p, x.doc.d); else this.docs.delete(x.doc.p); }
        this.cursor = r.cursor ?? this.cursor; mas = !!r.mas || this.cola.length > 0 && lote.length === 200;
      }
      this.enLinea = true; this.error = "";
    } catch (e) {
      const er = e as ErrorApi;
      if (er.codigo === 401) this.cerrarLocal(); else if (er.tipo === "offline") this.enLinea = false; else this.error = er.message;
    } finally { this.sincronizando = false; this.guardar(); this.avisar(); }
  }
  iniciar() { if (this.timer) return; void this.sincronizar(); this.timer = setInterval(() => void this.sincronizar(), 15000); }
  async ingresar(r: { token: string; usuario: Usuario }) {
    if (this.usuario && this.usuario.id !== r.usuario.id) { this.docs.clear(); this.cursor = 0; this.cola = []; }
    LS.set("rcc_token", r.token); LS.set("rcc_usuario", JSON.stringify(r.usuario)); this.usuario = r.usuario;
    this.guardar(); this.iniciar(); this.avisar();
  }
  cerrarLocal() {
    LS.set("rcc_token", null); LS.set("rcc_usuario", null); LS.set("rcc_docs", null); LS.set("rcc_cola", null); LS.set("rcc_cursor", null);
    this.usuario = null; this.docs.clear(); this.cola = []; this.cursor = 0;
    if (this.timer) { clearInterval(this.timer); this.timer = null; }
    this.avisar();
  }
  async salir() { await this.sincronizar(); await api("logout", {}).catch(() => undefined); this.cerrarLocal(); }
}

let unico: Almacen | null = null;
export const almacen = () => (unico ??= new Almacen());
