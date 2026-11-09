"use client";
/* Detalle del servicio: datos, avance, historial de reportes y acciones (reporte, entrega). */
import Link from "next/link";
import { useParams } from "next/navigation";
import { useState } from "react";
import { Marco, Pill } from "@/components/Marco";
import { FormReporte } from "@/components/FormReporte";
import { ciudad, esOper, fecha, hace, nivel, useAlmacen } from "@/lib/dominio";

function Detalle() {
  const a = useAlmacen(), { id } = useParams<{ id: string }>(), [form, setForm] = useState<"" | "rep" | "ent">("");
  const s = a.doc("servicios/" + id);
  if (!s) return <div className="card">Servicio no disponible. <Link href="/servicios" className="btn sm">Volver</Link></div>;
  const srv = { ...s, id };
  const reps = a.coleccion(`servicios/${id}/reportes`).sort((x, y) => String(y.t).localeCompare(String(x.t)));
  const oper = esOper(a.usuario?.rol), abierto = s.estado !== "entregado";
  const c = s.conductor ?? {}, e = s.escolta ?? {};
  return (
    <>
      <Link href={abierto ? "/servicios" : "/servicios?ver=entregados"} className="btn sm" style={{ justifySelf: "start" }}>‹ Volver</Link>
      <article className="card" style={{ display: "grid", gap: 10 }}>
        <div className="fila" style={{ justifyContent: "space-between" }}><b style={{ color: "var(--blue)" }}>{s.cliente || "Sin empresa"}</b><Pill estado={s.estado} /></div>
        <h1>{ciudad(s.origen)} → {ciudad(s.destino)}</h1>
        <div className="fila"><span className="guia">GUÍA {s.numero}</span><span className="placa">{s.placa}</span></div>
        <div className="grid2 small">
          <div><span className="lbl">Inicio</span><div>{s.inicioRuta ? fecha(s.inicioRuta) : "Sin iniciar"}</div></div>
          <div><span className="lbl">{abierto ? "Último reporte" : "Entregado"}</span><div>{abierto ? (s.actualizado ? "hace " + hace(s.actualizado) : "—") : fecha(s.entregadoEn)}</div></div>
          <div><span className="lbl">Conductor</span><div>{c.nombre || "—"}</div></div>
          <div><span className="lbl">Escolta</span><div>{s.sinEscolta ? "Sin escolta" : e.nombre || "—"}</div></div>
          <div><span className="lbl">Precintos</span><div>{(s.precintos ?? []).join(", ") || "—"}</div></div>
          <div><span className="lbl">Ubicación actual</span><div><b>{s.ubicacion || "Sin reportar"}</b>{s.coords && <> · <a href={"https://maps.google.com/?q=" + encodeURIComponent(s.coords)} target="_blank" rel="noopener">Ver mapa ↗</a></>}</div></div>
        </div>
        {oper && abierto && !form && (
          <div className="fila">
            <button className="btn primario" onClick={() => setForm("rep")}>📍 Ingresar reporte</button>
            <button className="btn ok" onClick={() => setForm("ent")}>✅ Registrar entrega</button>
          </div>
        )}
      </article>
      {form && <FormReporte servicio={srv} entrega={form === "ent"} onListo={() => setForm("")} />}
      <section className="card">
        <h2 style={{ marginBottom: 10 }}>Reportes · {reps.length}</h2>
        {reps.length ? (
          <ol className="tl">{reps.map((r) => (
            <li key={r.id} className={nivel(r)}>
              <div className="small muted">{fecha(r.t)} · {r.porNombre || "—"}</div>
              <b>{r.ubicacion}</b>
              <div>{r.novedadTipo || "Sin novedad"}{r.novedad ? ": " + r.novedad : ""}</div>
            </li>))}
          </ol>
        ) : <span className="muted">Sin reportes.</span>}
      </section>
    </>
  );
}

export default function Pagina() { return <Marco><Detalle /></Marco>; }
