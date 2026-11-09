/* Base de datos: el MISMO esquema que la versión PHP (tablas usuarios, sesiones, docs, contador, ops, fotos,
   correos, ajustes, auditoria). Así las dos versiones pueden usar la misma base de datos.
   SQLite con el módulo nativo de Node 22 (node:sqlite, sin instalar nada) o MySQL/MariaDB con mysql2. */
import { cfg, cfgNum } from "./config.js";
import { mkdirSync } from "node:fs";
import { dirname } from "node:path";
import { randomInt } from "node:crypto";

export type Fila = Record<string, any>;
export interface Db {
  tipo: "sqlite" | "mysql";
  all(sql: string, p?: unknown[]): Promise<Fila[]>;
  get(sql: string, p?: unknown[]): Promise<Fila | null>;
  run(sql: string, p?: unknown[]): Promise<{ cambios: number }>;
  /** Ejecuta fn dentro de una transacción (todo o nada). */
  tx<T>(fn: (d: Db) => Promise<T>): Promise<T>;
}

let instancia: Db | null = null;

async function abrirSqlite(): Promise<Db> {
  const { DatabaseSync } = await import("node:sqlite");
  const ruta = cfg("db_ruta", "./datos/rastreo.sqlite");
  mkdirSync(dirname(ruta), { recursive: true });
  const s = new DatabaseSync(ruta);
  s.exec("PRAGMA journal_mode=WAL; PRAGMA busy_timeout=5000;");
  let cola: Promise<unknown> = Promise.resolve(); // serializa transacciones (SQLite = un escritor)
  const d: Db = {
    tipo: "sqlite",
    async all(sql, p = []) { return s.prepare(sql).all(...(p as any[])) as Fila[]; },
    async get(sql, p = []) { return (s.prepare(sql).get(...(p as any[])) as Fila) ?? null; },
    async run(sql, p = []) { const r = s.prepare(sql).run(...(p as any[])); return { cambios: Number(r.changes) }; },
    tx(fn) {
      const t = cola.then(async () => {
        s.exec("BEGIN");
        try { const r = await fn(d); s.exec("COMMIT"); return r; } catch (e) { s.exec("ROLLBACK"); throw e; }
      });
      cola = t.catch(() => undefined);
      return t;
    },
  };
  return d;
}

async function abrirMysql(): Promise<Db> {
  const mysql = await import("mysql2/promise");
  const pool = mysql.createPool({
    host: cfg("db_host", "localhost"), port: cfgNum("db_puerto", 3306), socketPath: cfg("db_socket") || undefined,
    user: cfg("db_usuario"), password: cfg("db_clave"), database: cfg("db_nombre"), charset: "utf8mb4", connectionLimit: 10,
  });
  const envolver = (c: any): Db => ({
    tipo: "mysql",
    async all(sql, p = []) { const [r] = await c.query(sql, p); return r as Fila[]; },
    async get(sql, p = []) { const [r] = await c.query(sql, p); return (r as Fila[])[0] ?? null; },
    async run(sql, p = []) { const [r] = await c.query(sql, p); return { cambios: (r as any).affectedRows ?? 0 }; },
    async tx(fn) { return fn(this); },
  });
  const base = envolver(pool);
  base.tx = async (fn) => {
    const c = await pool.getConnection();
    try { await c.beginTransaction(); const r = await fn(envolver(c)); await c.commit(); return r; }
    catch (e) { await c.rollback(); throw e; } finally { c.release(); }
  };
  return base;
}

export async function db(): Promise<Db> {
  if (instancia) return instancia;
  instancia = cfg("db", "sqlite") === "mysql" ? await abrirMysql() : await abrirSqlite();
  await crearEsquema(instancia);
  return instancia;
}

/** Mismo esquema que servidor/lib/db.php */
async function crearEsquema(d: Db) {
  const my = d.tipo === "mysql";
  const t = my ? " ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci" : "";
  const txt = my ? "LONGTEXT" : "TEXT";
  const ai = my ? "BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY" : "INTEGER PRIMARY KEY AUTOINCREMENT";
  const sql = [
    `CREATE TABLE IF NOT EXISTS usuarios (id VARCHAR(40) PRIMARY KEY, rol VARCHAR(20) NOT NULL, usuario VARCHAR(40) NULL UNIQUE, cedula VARCHAR(20) NULL, clave_hash VARCHAR(255) NULL, nombre VARCHAR(120) NOT NULL, activo INT NOT NULL DEFAULT 1, intentos INT NOT NULL DEFAULT 0, bloqueado_hasta BIGINT NOT NULL DEFAULT 0, creado BIGINT NOT NULL, ultimo_ingreso BIGINT NULL)${t}`,
    `CREATE TABLE IF NOT EXISTS sesiones (token_hash CHAR(64) PRIMARY KEY, usuario_id VARCHAR(40) NOT NULL, creado BIGINT NOT NULL, expira BIGINT NOT NULL, agente VARCHAR(200) NULL)${t}`,
    `CREATE TABLE IF NOT EXISTS docs (path VARCHAR(191) PRIMARY KEY, coll VARCHAR(191) NOT NULL, data ${txt} NULL, rev BIGINT NOT NULL, actualizado BIGINT NOT NULL, eliminado INT NOT NULL DEFAULT 0, autor VARCHAR(40) NULL)${t}`,
    `CREATE TABLE IF NOT EXISTS contador (id INT PRIMARY KEY, rev BIGINT NOT NULL)${t}`,
    `CREATE TABLE IF NOT EXISTS ops (op_id VARCHAR(64) PRIMARY KEY, usuario_id VARCHAR(40) NOT NULL, t BIGINT NOT NULL, resultado VARCHAR(20) NOT NULL)${t}`,
    `CREATE TABLE IF NOT EXISTS fotos (id CHAR(32) PRIMARY KEY, almacen VARCHAR(10) NOT NULL, clave VARCHAR(255) NOT NULL, tipo VARCHAR(60) NOT NULL, bytes INT NOT NULL, autor VARCHAR(40) NULL, creado BIGINT NOT NULL)${t}`,
    `CREATE TABLE IF NOT EXISTS correos (id ${ai}, op_id VARCHAR(64) NULL, para ${txt} NOT NULL, asunto VARCHAR(255) NOT NULL, carga ${txt} NOT NULL, estado VARCHAR(20) NOT NULL, intentos INT NOT NULL DEFAULT 0, error VARCHAR(255) NULL, autor VARCHAR(40) NULL, creado BIGINT NOT NULL, enviado BIGINT NULL)${t}`,
    `CREATE TABLE IF NOT EXISTS ajustes (clave VARCHAR(64) PRIMARY KEY, valor ${txt} NULL)${t}`,
    `CREATE TABLE IF NOT EXISTS auditoria (id ${ai}, t BIGINT NOT NULL, usuario_id VARCHAR(40) NULL, accion VARCHAR(40) NOT NULL, detalle VARCHAR(255) NULL, ip VARCHAR(64) NULL)${t}`,
  ];
  for (const s of sql) await d.run(s);
  for (const [n, c] of [["docs_rev", "rev"], ["docs_coll", "coll"]]) {
    try { await d.run(`CREATE INDEX ${my ? "" : "IF NOT EXISTS "}${n} ON docs (${c})`); } catch { /* ya existe */ }
  }
  if (!(await d.get("SELECT rev FROM contador WHERE id=1"))) await d.run("INSERT INTO contador (id, rev) VALUES (1, 0)");
}

export const ahoraMs = () => Date.now();
export function nuevoId(n = 20): string {
  const a = "abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789";
  let o = ""; for (let i = 0; i < n; i++) o += a[randomInt(a.length)];
  return o;
}
export async function ajuste(k: string, def: string | null = null): Promise<string | null> {
  try { const r = await (await db()).get("SELECT valor FROM ajustes WHERE clave=?", [k]); return r ? (r.valor as string) : def; } catch { return def; }
}
export async function ajusteGuardar(k: string, v: string) {
  const d = await db();
  if (await d.get("SELECT clave FROM ajustes WHERE clave=?", [k])) await d.run("UPDATE ajustes SET valor=? WHERE clave=?", [v, k]);
  else await d.run("INSERT INTO ajustes (clave, valor) VALUES (?,?)", [k, v]);
}
export async function auditar(accion: string, detalle: string | null = null, uid: string | null = null, ip: string | null = null) {
  try { await (await db()).run("INSERT INTO auditoria (t, usuario_id, accion, detalle, ip) VALUES (?,?,?,?,?)", [ahoraMs(), uid, accion, (detalle ?? "").slice(0, 255), ip]); } catch { /* sin auditoría */ }
}
export async function instalado(): Promise<boolean> {
  try { return !!(await (await db()).get("SELECT id FROM usuarios WHERE rol='admin' LIMIT 1")); } catch { return false; }
}
