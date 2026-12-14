import Link from "next/link";
import { ReactNode } from "react";

export default function AppShell({children,role="RH"}:{children:ReactNode;role?:string}){
 const items=[
  ["Inicio","/dashboard"],["Trabajadores","/trabajadores"],["Sucursales","/sucursales"],["Jornadas y horarios","/jornadas"],
  ["Calendario laboral","/calendario"],["Incidencias","/incidencias"],["Correcciones","/correcciones"],["Autorizaciones","/autorizaciones"],
  ["Expedientes","/expedientes"],["Modo Exhibición","/exhibicion"],["Evidencias","/evidencias"],["Dispositivos","/dispositivos"],
  ["Importación masiva","/importacion"],["Reportes","/reportes"],["Configuración / Reglas","/configuracion"]
 ];
 return <div className="shell"><aside className="sidebar"><div className="logo">COOPTIME<small>SISTEMA DE GESTIÓN Y REGISTRO ELECTRÓNICO</small></div>
  <div className="navtitle">Operación</div>{items.slice(0,8).map(([n,u])=><Link className="navitem" key={u} href={u}>◼ &nbsp;{n}</Link>)}
  <div className="navtitle">Control y evidencia</div>{items.slice(8).map(([n,u])=><Link className="navitem" key={u} href={u}>◼ &nbsp;{n}</Link>)}
  <div className="sideNote">Control · Trazabilidad · Evidencia · Auditoría</div>
 </aside><main className="main"><header className="topbar"><b>Plataforma institucional de jornada laboral</b><span className="small">{role} · sesión protegida</span></header>{children}</main></div>
}