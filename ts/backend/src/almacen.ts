/* Almacén de fotos: disco local o S3 compatible (S3, Google Cloud Storage HMAC, Spaces, R2, MinIO). Puerto de lib/almacen.php. */
import { createHash, createHmac } from "node:crypto";
import { mkdirSync, writeFileSync, readFileSync, existsSync, unlinkSync } from "node:fs";
import { dirname, resolve } from "node:path";
import { cfg } from "./config.js";

export const almacenTipo = (): "local" | "s3" => (cfg("almacen", "local") === "s3" ? "s3" : "local");
export const dirDatos = () => resolve(cfg("dir_datos", "./datos"));

const hmac = (k: Buffer | string, v: string) => createHmac("sha256", k).update(v).digest();

async function s3(metodo: "GET" | "PUT" | "DELETE", clave: string, cuerpo: Buffer = Buffer.alloc(0), tipo = "application/octet-stream"): Promise<Buffer | null> {
  const bucket = cfg("s3_bucket"), region = cfg("s3_region", "us-east-1"), key = cfg("s3_clave_acceso"), secret = cfg("s3_clave_secreta");
  const endpoint = cfg("s3_endpoint", `https://s3.${region}.amazonaws.com`).replace(/\/+$/, "");
  const host = new URL(endpoint).host;
  const uri = "/" + bucket + "/" + clave.split("/").map(encodeURIComponent).join("/");
  const amz = new Date().toISOString().replace(/[-:]/g, "").replace(/\.\d{3}/, ""), fecha = amz.slice(0, 8);
  const hash = createHash("sha256").update(cuerpo).digest("hex");
  const hdr: Record<string, string> = { host, "x-amz-content-sha256": hash, "x-amz-date": amz };
  if (metodo === "PUT") hdr["content-type"] = tipo;
  const nombres = Object.keys(hdr).sort();
  const canon = nombres.map((k) => `${k}:${hdr[k].trim()}\n`).join(""), firmados = nombres.join(";");
  const alc = `${fecha}/${region}/s3/aws4_request`;
  const sts = `AWS4-HMAC-SHA256\n${amz}\n${alc}\n` + createHash("sha256").update(`${metodo}\n${uri}\n\n${canon}\n${firmados}\n${hash}`).digest("hex");
  let k = hmac("AWS4" + secret, fecha); for (const x of [region, "s3", "aws4_request"]) k = hmac(k, x);
  const firma = createHmac("sha256", k).update(sts).digest("hex");
  const headers: Record<string, string> = { ...hdr, Authorization: `AWS4-HMAC-SHA256 Credential=${key}/${alc}, SignedHeaders=${firmados}, Signature=${firma}` };
  delete headers.host;
  const r = await fetch(endpoint + uri, { method: metodo, headers, body: metodo === "PUT" ? new Uint8Array(cuerpo) : undefined, signal: AbortSignal.timeout(60000) });
  if (metodo === "GET" && r.status === 404) return null;
  if (!r.ok) throw new Error(`Almacenamiento de fotos respondió ${r.status}`);
  return metodo === "GET" ? Buffer.from(await r.arrayBuffer()) : null;
}

export async function almacenGuardar(clave: string, bytes: Buffer, tipo: string) {
  if (almacenTipo() === "s3") { await s3("PUT", clave, bytes, tipo); return; }
  const f = resolve(dirDatos(), clave); mkdirSync(dirname(f), { recursive: true }); writeFileSync(f, bytes);
}
export async function almacenLeer(almacen: string, clave: string): Promise<Buffer | null> {
  if (almacen === "s3") return s3("GET", clave);
  const f = resolve(dirDatos(), clave); return existsSync(f) ? readFileSync(f) : null;
}
export async function almacenBorrar(almacen: string, clave: string) {
  if (almacen === "s3") { await s3("DELETE", clave); return; }
  const f = resolve(dirDatos(), clave); if (existsSync(f)) unlinkSync(f);
}

/** Detecta imagen o nota de voz por el contenido (no por el nombre), igual que la versión PHP. */
export function tipoPorContenido(b: Buffer): { tipo: string; audio: boolean } | null {
  if (b.length > 3 && b[0] === 0xff && b[1] === 0xd8) return { tipo: "image/jpeg", audio: false };
  if (b.subarray(0, 8).equals(Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]))) return { tipo: "image/png", audio: false };
  if (b.subarray(0, 4).toString() === "RIFF" && b.subarray(8, 12).toString() === "WEBP") return { tipo: "image/webp", audio: false };
  if (b.subarray(0, 3).toString() === "GIF") return { tipo: "image/gif", audio: false };
  if (b.subarray(0, 4).equals(Buffer.from([0x1a, 0x45, 0xdf, 0xa3]))) return { tipo: "audio/webm", audio: true };
  if (b.subarray(0, 4).toString() === "OggS") return { tipo: "audio/ogg", audio: true };
  if (b.subarray(4, 8).toString() === "ftyp") return { tipo: "audio/mp4", audio: true };
  if (b.subarray(0, 3).toString() === "ID3" || (b[0] === 0xff && (b[1] & 0xe0) === 0xe0)) return { tipo: "audio/mpeg", audio: true };
  if (b.subarray(0, 4).toString() === "RIFF" && b.subarray(8, 12).toString() === "WAVE") return { tipo: "audio/wav", audio: true };
  return null;
}
