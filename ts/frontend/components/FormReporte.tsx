"use client";
/* Formulario de reporte de ubicación. El operador lo guarda directo en el servicio;
   el escolta lo envía como propuesta para que la sala lo revise. */
import { useState } from "react";
import { almacen, type Doc } from "@/lib/api";
import { NOVEDADES, ESTADOS } from "@/lib/dominio";

export function FormReporte({ servicio, onListo, entrega = false }: { servicio: Doc & { id: string }; onListo: () => void; entrega?: boolean }) {
  const a = almacen(), u = a.usuario!, esEsc = u.rol === "escolta";
  const [ubicacion, setUbicacion] = useState(entrega ? "Destino: " + String(servicio.destino ?? "").split(" (")[0] : "");
  const [novedad, setNovedad] = useState(entrega ? "Llegada a destino" : servicio.inicioRuta ? "Sin novedad" : "Inicio de ruta");
  const [detalle, setDetalle] = useState(""), [coords, setCoords] = useState(""), [recibe, setRecibe] = useState(""), [err, setErr] = useState(""), [gps, setGps] = useState("");
  const estadoDe = (n: string) => NOVEDADES.flatMap((g) => g[1]).find((x) => x[0] === n)?.[1] ?? "ruta";

  function miUbicacion() {
    if (!navigator.geolocation) { setGps("Este equipo no tiene GPS."); return; }
    setGps("Buscando ubicación…");
    navigator.geolocation.getCurrentPosition((p) => { setCoords(p.coords.latitude.toFixed(5) + "," + p.coords.longitude.toFixed(5)); setGps("Ubicación tomada."); }, () => setGps("No se pudo obtener la ubicación. Revise el permiso de GPS."), { enableHighAccuracy: true, timeout: 15000 });
  }
  function guardar(e: React.FormEvent) {
    e.preventDefault();
    const estado = entrega ? "entregado" : estadoDe(novedad);
    if (!ubicacion.trim()) { setErr("Ingrese la ubicación actual."); return; }
    if (novedad === "Otra novedad" && !detalle.trim()) { setErr("Describa la novedad en el detalle."); return; }
    if (estado === "entregado" && !recibe.trim()) { setErr("Para cerrar la entrega escriba el nombre y la cédula de quien recibe."); return; }
    const t = new Date().toISOString();
    const rep: Doc = { t, ubicacion: ubicacion.trim(), coords, estado, novedadTipo: novedad, novedad: detalle.trim(), porId: u.id, porNombre: u.nombre, ...(recibe ? { recibe: recibe.trim() } : {}) };
    if (esEsc) {
      a.set("propuestas/" + u.id, { nombre: u.nombre, t });
      a.set(`propuestas/${u.id}/items/${a.nuevoId()}`, { ...rep, servicioId: servicio.id, placa: servicio.placa, numero: servicio.numero, cliente: servicio.cliente, rev: "pendiente" });
    } else {
      a.set(`servicios/${servicio.id}/reportes/${a.nuevoId()}`, rep);
      a.update("servicios/" + servicio.id, { ubicacion: rep.ubicacion, coords, estado, ultimaNovedad: novedad, ultimoNivel: estado === "novedad" ? "crit" : estado === "detenido" ? "prec" : "ok", actualizado: t,
        ...(novedad === "Inicio de ruta" && !servicio.inicioRuta ? { inicioRuta: t } : {}), ...(estado === "entregado" ? { entregadoEn: t } : {}) });
      // Correo a los destinatarios activos del servicio (se envía al sincronizar)
      const to = (servicio.correos ?? []).filter((c: Doc) => c.activo).map((c: Doc) => c.correo);
      if (to.length) a.correo({ to, subject: `[Guía ${servicio.numero}] [${ESTADOS[estado]}] ${servicio.cliente ?? ""} · ${servicio.placa} · ${novedad} · ${rep.ubicacion}`, body: `${novedad}\n${rep.ubicacion}${coords ? " (" + coords + ")" : ""}\n${detalle}`, htmlBody: "" });
    }
    onListo();
  }
  return (
    <form className="card" onSubmit={guardar} style={{ display: "grid", gap: 12 }}>
      <div><span className="lbl">{servicio.placa} · {servicio.numero}</span><h2>{esEsc ? "Enviar reporte" : entrega ? "Registrar entrega" : "Ingresar reporte"}</h2></div>
      {esEsc && <div className="card aviso info small">La sala de control revisa su reporte antes de enviarlo al cliente.</div>}
      <div className="campo"><label htmlFor="ub">Ubicación actual *</label><input id="ub" value={ubicacion} onChange={(e) => setUbicacion(e.target.value)} placeholder="Punto de referencia" /></div>
      <div className="grid2">
        <div className="campo"><label htmlFor="nv">Novedad *</label>
          <select id="nv" value={novedad} onChange={(e) => setNovedad(e.target.value)} disabled={entrega}>
            {NOVEDADES.map(([g, L]) => <optgroup key={g} label={g}>{L.map(([n]) => <option key={n}>{n}</option>)}</optgroup>)}
          </select></div>
        <div className="campo"><label htmlFor="gp">Ubicación GPS</label><div className="fila"><input id="gp" value={coords} onChange={(e) => setCoords(e.target.value)} placeholder="lat,lng" style={{ flex: 1 }} /><button type="button" className="btn" onClick={miUbicacion}>📍 Mi ubicación</button></div>{gps && <span className="muted small">{gps}</span>}</div>
      </div>
      {(entrega || estadoDe(novedad) === "entregado") && <div className="campo"><label htmlFor="rc">Nombre y cédula de quien recibe *</label><input id="rc" value={recibe} onChange={(e) => setRecibe(e.target.value)} /></div>}
      <div className="campo"><label htmlFor="dt">Detalle (opcional)</label><textarea id="dt" rows={3} value={detalle} onChange={(e) => setDetalle(e.target.value)} /></div>
      {err && <div className="err" role="alert">{err}</div>}
      <div className="fila" style={{ justifyContent: "flex-end" }}>
        <button type="button" className="btn" onClick={onListo}>Cancelar</button>
        <button className={"btn " + (entrega ? "ok" : "primario")}>{esEsc ? "Enviar a la sala" : entrega ? "Cerrar entrega" : "Guardar reporte"}</button>
      </div>
    </form>
  );
}
