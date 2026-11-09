"use client";
/* Panel del escolta: sus servicios activos, enviar reporte y estado de lo enviado. */
import { useState } from "react";
import { Marco, Pill } from "@/components/Marco";
import { FormReporte } from "@/components/FormReporte";
import { ciudad, fecha, useAlmacen } from "@/lib/dominio";

function Panel() {
  const a = useAlmacen(), u = a.usuario!, [rep, setRep] = useState<string | null>(null);
  const escId = a.doc("perfiles/" + u.id)?.escoltaId;
  const mios = a.coleccion("servicios").filter((s) => s.estado !== "entregado" && s.escolta?.escId === escId);
  const enviados = a.coleccion(`propuestas/${u.id}/items`).sort((x, y) => String(y.t).localeCompare(String(x.t))).slice(0, 20);
  const sel = mios.find((s) => s.id === rep);
  return (
    <>
      <div><span className="lbl">Escolta</span><h1>Mis servicios activos · {mios.length}</h1></div>
      {sel && <FormReporte servicio={sel} onListo={() => setRep(null)} />}
      {mios.map((s) => (
        <article key={s.id} className="card" style={{ display: "grid", gap: 8 }}>
          <div className="fila" style={{ justifyContent: "space-between" }}><b>{ciudad(s.origen)} → {ciudad(s.destino)}</b><Pill estado={s.estado} /></div>
          <div className="fila"><span className="guia">{s.numero}</span><span className="placa">{s.placa}</span><span className="muted small">{s.cliente}</span></div>
          <button className="btn primario" onClick={() => setRep(s.id)}>📍 Enviar reporte</button>
        </article>
      ))}
      {!mios.length && <div className="card muted">No tiene servicios activos asignados.</div>}
      <section className="card">
        <h2 style={{ marginBottom: 8 }}>Reportes enviados</h2>
        {enviados.length ? enviados.map((p) => (
          <div key={p.id} className="small" style={{ padding: "6px 0", borderBottom: "1px solid var(--line)" }}>
            <b>{p.ubicacion}</b> · {p.novedadTipo} · <span className="muted">{fecha(p.t)} · {p.rev === "pendiente" ? "Pendiente de revisión" : p.rev === "aprobado" ? "Aprobado" : "No enviado"}</span>
          </div>
        )) : <span className="muted">Sin reportes enviados.</span>}
      </section>
    </>
  );
}
export default function Escolta() { return <Marco><Panel /></Marco>; }
