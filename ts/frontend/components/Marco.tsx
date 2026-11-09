"use client";
/* Marco común: cabecera (marca, buscador, salir), menú por rol e indicador de sincronización.
   Si no hay sesión, lleva al ingreso. */
import Link from "next/link";
import { usePathname, useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { almacen } from "@/lib/api";
import { esOper, useAlmacen } from "@/lib/dominio";

export function Marco({ children }: { children: React.ReactNode }) {
  const a = useAlmacen(), ruta = usePathname(), router = useRouter(), [q, setQ] = useState(""), [montado, setMontado] = useState(false);
  useEffect(() => setMontado(true), []);
  const u = a.usuario;
  useEffect(() => { if (!almacen().usuario) router.replace("/"); else almacen().iniciar(); }, [router]);
  if (!montado || !u) return null;
  const menu: [string, string][] = esOper(u.rol)
    ? [["/servicios", "Servicios"], ["/servicios?ver=entregados", "Entregados"]]
    : u.rol === "escolta" ? [["/escolta", "Mis servicios"]] : [["/servicios", "Buscar"]];
  const nombre = a.doc("config/general")?.marca?.nombre || "Rastreo Carga Crítica";
  return (
    <>
      <header className="top">
        <div className="top-in">
          <div className="marca"><i />{nombre.toUpperCase()}</div>
          {esOper(u.rol) && (
            <form className="buscar" onSubmit={(e) => { e.preventDefault(); router.push("/servicios?q=" + encodeURIComponent(q)); }} role="search">
              <span aria-hidden>🔍</span>
              <input value={q} onChange={(e) => setQ(e.target.value)} placeholder="Buscar guía, placa o precinto…" aria-label="Buscar servicio" />
            </form>
          )}
          <div className="acciones">
            <span className="small">{u.nombre}</span>
            <button className="btn sm" onClick={() => void a.salir().then(() => router.replace("/"))}>Salir</button>
          </div>
        </div>
        <nav className="nav" aria-label="Menú principal">
          {menu.map(([href, t]) => <Link key={href} href={href} className={ruta === href.split("?")[0] ? "on" : ""}>{t}</Link>)}
        </nav>
      </header>
      <main>{children}</main>
      <div className={"sinc" + (a.enLinea ? "" : " off")} role="status">
        <i />{a.sincronizando ? "Sincronizando…" : !a.enLinea ? `Sin conexión · ${a.cola.length} cambio(s) guardados` : a.cola.length ? `${a.cola.length} por enviar` : "Sincronizado"}
      </div>
    </>
  );
}

export const Pill = ({ estado }: { estado: string }) => <span className={"pill st-" + estado}>{({ programado: "Programado", cargue: "En cargue", ruta: "En ruta", detenido: "Detenido", novedad: "Con novedad", entregado: "Entregado" } as Record<string, string>)[estado] ?? estado}</span>;
