"use client";
/* Servicios en curso / entregados con búsqueda, conteo por estado y aviso de reportes atrasados. */
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { Suspense, useMemo, useState } from "react";
import { Marco, Pill } from "@/components/Marco";
import { atraso, ciudad, esOper, hace, nivel, useAlmacen, ESTADOS } from "@/lib/dominio";

function norm(s: unknown) { return String(s ?? "").toUpperCase().replace(/\s+/g, ""); }

function Lista() {
  const a = useAlmacen(), sp = useSearchParams(), [q, setQ] = useState(sp.get("q") ?? ""), [pag, setPag] = useState(1);
  const entregados = sp.get("ver") === "entregados", POR = 20;
  const todos = a.coleccion("servicios");
  const lista = useMemo(() => {
    const f = norm(q);
    return todos.filter((s) => (entregados ? s.estado === "entregado" : s.estado !== "entregado"))
      .filter((s) => !f || [s.numero, s.placa, s.cliente, s.conductor?.nombre, s.escolta?.nombre, ...(s.precintos ?? [])].some((v) => norm(v).includes(f)))
      .sort((x, y) => String(y.actualizado ?? y.creado ?? "").localeCompare(String(x.actualizado ?? x.creado ?? "")));
  }, [todos, q, entregados]);
  const atrasados = todos.filter((s) => atraso(s) > 0);
  const conteo = Object.keys(ESTADOS).filter((e) => e !== "entregado").map((e) => [e, todos.filter((s) => s.estado === e).length] as const).filter(([, n]) => n);
  const pags = Math.max(1, Math.ceil(lista.length / POR)), p = Math.min(pag, pags);
  return (
    <>
      {!entregados && esOper(a.usuario?.rol) && atrasados.length > 0 && (
        <div className="card aviso"><b>{atrasados.length} servicio(s) con reporte atrasado</b>
          <div className="small">{atrasados.slice(0, 4).map((s) => `${s.numero} (+${atraso(s)} min)`).join(" · ")}</div></div>
      )}
      <div className="fila" style={{ justifyContent: "space-between" }}>
        <h1>{entregados ? "Servicios entregados" : "Servicios en curso"}</h1>
        {esOper(a.usuario?.rol) && !entregados && <Link className="btn primario" href="/servicios/nuevo">+ Registrar servicio</Link>}
      </div>
      {!entregados && <div className="fila">{conteo.map(([e, n]) => <span key={e} className={"pill st-" + e}>{ESTADOS[e]} · {n}</span>)}</div>}
      <input type="search" value={q} onChange={(e) => { setQ(e.target.value); setPag(1); }} placeholder="Buscar por placa, guía, precinto, empresa o nombre" aria-label="Filtrar servicios" />
      <div className="lista">
        {lista.slice((p - 1) * POR, p * POR).map((s) => {
          const at = atraso(s);
          return (
            <Link key={s.id} href={"/servicios/" + s.id} className={`card srv n-${nivel({ estado: s.estado, panico: s.panico })}${s.estado === "entregado" ? " ent" : ""}`}>
              <div className="fila" style={{ justifyContent: "space-between" }}><b>{s.cliente || "Sin empresa"}</b><Pill estado={s.estado} /></div>
              <div className="fila"><span className="guia">{s.numero}</span><span className="placa">{s.placa}</span><span className="muted small">{ciudad(s.origen)} → {ciudad(s.destino)}</span></div>
              <div className="small">{s.ubicacion || "Sin reportes"} · <span className="muted">hace {hace(s.actualizado)}</span>{at > 0 && <b style={{ color: "var(--bad)" }}> · Reporte atrasado {at} min</b>}</div>
            </Link>
          );
        })}
        {!lista.length && <div className="card muted">No hay servicios {q ? "para esa búsqueda" : "todavía"}.</div>}
      </div>
      {lista.length > 0 && (
        <div className="fila" style={{ justifyContent: "center" }}>
          <button className="btn sm" disabled={p <= 1} onClick={() => setPag(p - 1)}>‹ Anterior</button>
          <span className="small">{(p - 1) * POR + 1}–{Math.min(lista.length, p * POR)} de {lista.length}</span>
          <button className="btn sm" disabled={p >= pags} onClick={() => setPag(p + 1)}>Siguiente ›</button>
        </div>
      )}
    </>
  );
}

export default function Servicios() {
  return <Marco><Suspense><Lista /></Suspense></Marco>;
}
