/* Rastreo Carga Crítica · servidor Node.js (TypeScript).
   Expone la API en /api/<acción> y también en /api/index.php?r=<acción> (compatible con las apps actuales). */
import express, { type Request, type Response, type NextFunction } from "express";
import { cfgNum } from "./config.js";
import { db } from "./db.js";
import { sesion } from "./rutas/sesion.js";
import { sync } from "./rutas/sync.js";
import { admin } from "./rutas/admin.js";

const app = express();
app.disable("x-powered-by");
app.use(express.json({ limit: "30mb" }));
// Compatibilidad con las apps y la interfaz actuales: /api/index.php?r=accion → /api/accion
app.use((req: Request, _res: Response, next: NextFunction) => {
  if (req.path === "/api/index.php") { const q = new URLSearchParams(req.url.split("?")[1] ?? ""); const r = (q.get("r") ?? "").replace(/[^a-z_]/g, ""); q.delete("r"); req.url = "/api/" + r + (q.toString() ? "?" + q : ""); }
  next();
});

// Apps nativas (Capacitor/Electron) con token, sin cookies
const ORIGENES = ["capacitor://localhost", "https://localhost", "http://localhost", "ionic://localhost", "app://rastreo", "http://localhost:3000"];
app.use("/api", (req: Request, res: Response, next: NextFunction) => {
  const o = req.get("origin");
  if (o && ORIGENES.includes(o)) { res.set({ "Access-Control-Allow-Origin": o, "Access-Control-Allow-Headers": "Authorization, Content-Type", "Access-Control-Allow-Methods": "GET, POST, OPTIONS" }); }
  res.set({ "Cache-Control": "no-store", "X-Content-Type-Options": "nosniff" });
  if (req.method === "OPTIONS") { res.end(); return; }
  next();
});
app.use("/api", sesion);
app.use("/api", sync);
app.use("/api", admin);
app.use("/api", (_req: Request, res: Response) => { res.status(404).json({ error: "solicitud", mensaje: "Acción no disponible todavía en la versión Node (ver PLAN.md)." }); });

const puerto = cfgNum("puerto", Number(process.env.PORT ?? process.env.PUERTO ?? 8080));
db().then(() => app.listen(puerto, () => console.log(`[rcc] API Node lista en http://localhost:${puerto}/api`)))
  .catch((e) => { console.error("[rcc] No se pudo abrir la base de datos:", e); process.exit(1); });
