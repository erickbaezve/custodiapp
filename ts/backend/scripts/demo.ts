/* Datos de ejemplo para probar la versión TypeScript: npm run demo (usuario erick / clave1234). */
import bcrypt from "bcryptjs";
import { db, nuevoId, ahoraMs } from "../src/db.js";
import { docPut } from "../src/docs.js";

const d = await db();
if (!(await d.get("SELECT id FROM usuarios WHERE usuario='erick'")))
  await d.run("INSERT INTO usuarios (id, rol, usuario, clave_hash, nombre, activo, creado) VALUES (?,?,?,?,?,1,?)",
    [nuevoId(), "admin", "erick", bcrypt.hashSync("clave1234", 10), "Erick Baez", ahoraMs()]);
const min = (m: number) => new Date(Date.now() - m * 60000).toISOString();
const S = [
  ["Bogotá (Cundinamarca)", "Barranquilla (Atlántico)", "ruta", "SMX-481", "Carlos Pérez", 12, "Sin novedad"],
  ["Medellín (Antioquia)", "Cartagena (Bolívar)", "ruta", "TKL-220", "Julián Ríos", 75, "Tráfico denso"],
  ["Cali (Valle del Cauca)", "Buenaventura (Valle del Cauca)", "novedad", "WPD-903", "Andrés Mora", 8, "Pinchazo o daño de llanta"],
  ["Bucaramanga (Santander)", "Cúcuta (Norte de Santander)", "detenido", "NBR-117", "Luis Gómez", 20, "Control de autoridades (alcabala)"],
  ["Bogotá (Cundinamarca)", "Medellín (Antioquia)", "entregado", "KJH-554", "Mario Díaz", 300, "Llegada a destino"],
] as const;
await d.tx(async (t) => {
  for (const [o, de, est, placa, ch, m, nov] of S) {
    const id = nuevoId();
    await docPut(t, "servicios/" + id, { id, origen: o, destino: de, estado: est, numero: "GU-" + placa, ubicacion: o.split(" (")[0] + " · " + nov, placa, chofer: { nombre: ch }, frecuencia: 30, actualizado: min(m), creado: min(m + 200), cliente: "Cliente demo", ultimoReporte: { estado: est, novedad: nov } });
    const rid = nuevoId();
    await docPut(t, `servicios/${id}/reportes/${rid}`, { id: rid, estado: est, novedad: nov, t: min(m), lugar: o });
  }
});
console.log("listo");
