/* Correo de salida (SMTP con nodemailer) con cola en la tabla correos, igual que la versión PHP. */
import nodemailer from "nodemailer";
import { cfg, cfgNum } from "./config.js";
import { db, ahoraMs } from "./db.js";
import type { Json } from "./docs.js";

function transporte() {
  const seg = cfg("smtp_seguridad", "ssl");
  return nodemailer.createTransport({ host: cfg("smtp_host"), port: cfgNum("smtp_puerto", 465), secure: seg === "ssl", requireTLS: seg === "tls", auth: cfg("smtp_usuario") ? { user: cfg("smtp_usuario"), pass: cfg("smtp_clave") } : undefined });
}
export async function enviarCorreo(para: string[], asunto: string, texto: string, html: string, adjuntos: { filename: string; content: string; mimeType?: string }[] = []) {
  if (!cfg("smtp_host")) throw new Error("Configure el correo de salida (servidor SMTP).");
  const de = cfg("correo_remitente", cfg("smtp_usuario"));
  await transporte().sendMail({ from: { name: cfg("nombre_remitente", "Sala de control"), address: de }, to: para, subject: asunto, text: texto, html,
    attachments: adjuntos.map((a) => ({ filename: a.filename, content: Buffer.from(a.content, "base64"), contentType: a.mimeType ?? "image/jpeg" })) });
}
/** Encola el correo de un reporte (op "correo" de la sincronización). Devuelve un error de texto o null. */
export async function encolarCorreo(opId: string, data: Json, autor: string): Promise<string | null> {
  const para = (Array.isArray(data.to) ? data.to : []).map((x: unknown) => String(x).trim()).filter((x: string) => /^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(x));
  if (!para.length && !(data.telegram ?? []).length) return "sin destinatarios válidos";
  await (await db()).run("INSERT INTO correos (op_id, para, asunto, carga, estado, autor, creado) VALUES (?,?,?,?,?,?,?)",
    [opId, JSON.stringify(para), String(data.subject ?? "Reporte").slice(0, 250), JSON.stringify(data), "pendiente", autor, ahoraMs()]);
  return null;
}
/** Envía hasta n correos pendientes. Devuelve {op_id: "enviado" | "falló: …"} */
export async function procesarCola(n: number): Promise<Record<string, string>> {
  const d = await db(), res: Record<string, string> = {};
  for (const c of await d.all(`SELECT * FROM correos WHERE estado='pendiente' AND intentos < 5 ORDER BY id LIMIT ${n}`)) {
    try {
      const carga = JSON.parse(c.carga), para = JSON.parse(c.para) as string[];
      if (para.length) await enviarCorreo(para, c.asunto, carga.body ?? "", carga.htmlBody ?? "", carga.attachments ?? []);
      await d.run("UPDATE correos SET estado='enviado', enviado=?, carga='{}', intentos=intentos+1 WHERE id=?", [ahoraMs(), c.id]);
      res[c.op_id] = "enviado";
    } catch (e) {
      await d.run("UPDATE correos SET intentos=intentos+1, error=? WHERE id=?", [String((e as Error).message).slice(0, 250), c.id]);
      res[c.op_id] = "falló: " + (e as Error).message;
    }
  }
  return res;
}
