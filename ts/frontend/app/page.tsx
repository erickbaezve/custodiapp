"use client";
/* Ingreso: usuario y clave (administrador, operador, visitante) o cédula (escolta). */
import { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { almacen, api, ErrorApi, type Usuario } from "@/lib/api";

export default function Ingreso() {
  const router = useRouter();
  const [modo, setModo] = useState<"clave" | "escolta">("clave");
  const [usuario, setUsuario] = useState(""), [clave, setClave] = useState(""), [cedula, setCedula] = useState("");
  const [err, setErr] = useState(""), [ocupado, setOcupado] = useState(false), [empresa, setEmpresa] = useState("");

  useEffect(() => {
    const u = almacen().usuario; if (u) { router.replace(u.rol === "escolta" ? "/escolta" : "/servicios"); return; }
    api<{ nombre: string; instalado: boolean }>("estado").then((e) => setEmpresa(e.nombre)).catch(() => undefined);
  }, [router]);

  async function entrar(e: React.FormEvent) {
    e.preventDefault(); setErr(""); setOcupado(true);
    try {
      const r = modo === "clave" ? await api<{ token: string; usuario: Usuario }>("login", { usuario, clave }) : await api<{ token: string; usuario: Usuario }>("login_escolta", { cedula });
      await almacen().ingresar(r);
      router.replace(r.usuario.rol === "escolta" ? "/escolta" : "/servicios");
    } catch (x) { const er = x as ErrorApi; setErr(er.tipo === "offline" ? "Sin conexión. El primer ingreso necesita internet." : er.message); }
    finally { setOcupado(false); }
  }

  return (
    <>
      <header className="top"><div className="top-in"><div className="marca"><i />{(empresa || "Rastreo Carga Crítica").toUpperCase()}</div></div></header>
      <form className="card login" onSubmit={entrar} style={{ display: "grid", gap: 14 }}>
        <div><span className="lbl">Inicio de sesión</span><h2>{modo === "clave" ? "Ingreso al sistema" : "Ingreso de escolta"}</h2></div>
        <div className="seg" role="group" aria-label="Tipo de ingreso">
          <button type="button" aria-pressed={modo === "clave"} onClick={() => setModo("clave")}>Usuario</button>
          <button type="button" aria-pressed={modo === "escolta"} onClick={() => setModo("escolta")}>Escolta</button>
        </div>
        {modo === "clave" ? (
          <>
            <div className="campo"><label htmlFor="u">Usuario</label><input id="u" autoComplete="username" autoCapitalize="none" value={usuario} onChange={(e) => setUsuario(e.target.value)} required /></div>
            <div className="campo"><label htmlFor="c">Clave de acceso</label><input id="c" type="password" autoComplete="current-password" value={clave} onChange={(e) => setClave(e.target.value)} required /></div>
          </>
        ) : (
          <div className="campo"><label htmlFor="ced">Número de cédula</label><input id="ced" inputMode="numeric" placeholder="V-12345678" value={cedula} onChange={(e) => setCedula(e.target.value)} required />
            <span className="muted small">La sala de control habilita su cédula. No necesita clave.</span></div>
        )}
        {err && <div className="err" role="alert">{err}</div>}
        <button className="btn primario" disabled={ocupado}>{ocupado ? "Ingresando…" : "Ingresar"}</button>
      </form>
    </>
  );
}
