import type { Request, Response, NextFunction, RequestHandler } from "express";
import { ErrorApi } from "../auth.js";

/** Envuelve un manejador async: devuelve JSON y convierte ErrorApi en {error, mensaje} con su código HTTP. */
export function h(fn: (req: Request, res: Response) => Promise<unknown>): RequestHandler {
  return (req: Request, res: Response, _next: NextFunction) => {
    fn(req, res).then((r) => { if (!res.headersSent) res.json(r); }).catch((e: unknown) => {
      if (e instanceof ErrorApi) { res.status(e.codigo).json({ error: e.tipo, mensaje: e.mensaje, ...e.extra }); return; }
      console.error("[rcc]", e);
      res.status(500).json({ error: "servidor", mensaje: "Error interno del servidor." });
    });
  };
}
