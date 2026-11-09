"use client";
/* Registrar servicio (fase 1: datos esenciales; ver PLAN.md para el formulario completo). */
import { useRouter } from "next/navigation";
import { useState } from "react";
import { Marco } from "@/components/Marco";
import { useAlmacen } from "@/lib/dominio";

function Form() {
  const a = useAlmacen(), router = useRouter();
  const escoltas = a.coleccion("escoltas").filter((e) => e.activo !== false);
  const conductores = a.coleccion("conductores").filter((c) => c.activo !== false);
  const hoy = new Date().toISOString().slice(2, 10).replace(/-/g, "");
  const [d, setD] = useState({ numero: hoy + "-" + String(a.coleccion("servicios").length + 1).padStart(2, "0"), cliente: "", origen: "", destino: "", placa: "", carga: "", precintos: "", frecuencia: "30", conId: "", escId: "", correos: "" });
  const [err, setErr] = useState("");
  const c = (k: keyof typeof d) => ({ value: d[k], onChange: (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => setD({ ...d, [k]: e.target.value }) });

  function guardar(e: React.FormEvent) {
    e.preventDefault();
    if (!d.numero.trim() || !d.cliente.trim() || !d.origen.trim() || !d.destino.trim() || !d.placa.trim()) { setErr("Complete guía, cliente, origen, destino y placa."); return; }
    const con = conductores.find((x) => x.id === d.conId), esc = escoltas.find((x) => x.id === d.escId), t = new Date().toISOString(), id = a.nuevoId();
    const precintos = d.precintos.split(/[,\n]/).map((x) => x.trim().toUpperCase()).filter(Boolean);
    a.set("servicios/" + id, {
      numero: d.numero.trim(), cliente: d.cliente.trim(), origen: d.origen.trim(), destino: d.destino.trim(), placa: d.placa.trim().toUpperCase().replace(/\s+/g, ""), carga: d.carga.trim(),
      precintos, precintosN: precintos, frecuencia: Number(d.frecuencia), estado: "programado",
      conductor: con ? { nombre: con.nombre, cedula: con.cedula ?? "", tel: con.tel ?? "", conId: con.id } : {},
      escolta: esc ? { nombre: esc.nombre, cedula: esc.cedula ?? "", tel: esc.tel ?? "", vehiculo: esc.vehiculo ?? "", tipoVeh: esc.tipoVeh ?? "moto", escId: esc.id } : {}, sinEscolta: !esc,
      correos: d.correos.split(/[,\s]+/).filter((x) => x.includes("@")).map((x) => ({ correo: x, nombre: "", telegram: "", activo: true })),
      creado: t, actualizado: t, creadoPor: a.usuario!.id, creadoNombre: a.usuario!.nombre,
    });
    router.replace("/servicios/" + id);
  }
  return (
    <form className="card" onSubmit={guardar} style={{ display: "grid", gap: 12 }}>
      <div><span className="lbl">Formulario</span><h2>Nuevo servicio</h2></div>
      <div className="grid2">
        <div className="campo"><label htmlFor="n">Guía / manifiesto *</label><input id="n" {...c("numero")} /></div>
        <div className="campo"><label htmlFor="cl">Cliente *</label><input id="cl" {...c("cliente")} /></div>
        <div className="campo"><label htmlFor="o">Origen *</label><input id="o" {...c("origen")} placeholder="Ciudad o punto" /></div>
        <div className="campo"><label htmlFor="de">Destino *</label><input id="de" {...c("destino")} placeholder="Ciudad o punto" /></div>
        <div className="campo"><label htmlFor="p">Placa del camión *</label><input id="p" {...c("placa")} style={{ textTransform: "uppercase" }} /></div>
        <div className="campo"><label htmlFor="cg">Tipo de carga</label><input id="cg" {...c("carga")} /></div>
        <div className="campo"><label htmlFor="co">Conductor</label><select id="co" {...c("conId")}><option value="">Seleccione…</option>{conductores.map((x) => <option key={x.id} value={x.id}>{x.nombre}</option>)}</select></div>
        <div className="campo"><label htmlFor="es">Escolta</label><select id="es" {...c("escId")}><option value="">Sin escolta</option>{escoltas.map((x) => <option key={x.id} value={x.id}>{x.nombre}</option>)}</select></div>
        <div className="campo"><label htmlFor="fr">Frecuencia de reporte</label><select id="fr" {...c("frecuencia")}><option value="15">Cada 15 minutos</option><option value="30">Cada 30 minutos</option><option value="60">Cada hora</option><option value="120">Cada 2 horas</option></select></div>
        <div className="campo"><label htmlFor="pr">Precintos (separados por coma)</label><input id="pr" {...c("precintos")} /></div>
      </div>
      <div className="campo"><label htmlFor="cr">Correos que reciben los reportes</label><input id="cr" {...c("correos")} placeholder="cliente@empresa.com, otro@empresa.com" /></div>
      {err && <div className="err" role="alert">{err}</div>}
      <div className="fila" style={{ justifyContent: "flex-end" }}><button type="button" className="btn" onClick={() => router.back()}>Cancelar</button><button className="btn primario">Registrar servicio</button></div>
    </form>
  );
}
export default function Nuevo() { return <Marco><Form /></Marco>; }
