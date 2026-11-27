import AppShell from "@/components/AppShell";
import {auth} from "@/lib/auth";
import {prisma} from "@/lib/prisma";
import {redirect} from "next/navigation";

export default async function Dashboard(){
 const s=await auth(); if(!s)redirect("/login");
 const [workers,att,inc,corr,alerts,devices]=await Promise.all([
  prisma.worker.count({where:{status:"ACTIVE"}}),prisma.attendance.count(),prisma.incident.count({where:{status:"PENDING"}}),
  prisma.correctionRequest.count({where:{status:"PENDING"}}),prisma.alert.count({where:{resolvedAt:null}}),prisma.device.count({where:{active:true}})
 ]);
 return <AppShell role={(s.user as any)?.role}><div className="page"><section className="hero"><h1>COOPTIME 1.0 institucional</h1><p>Control · Trazabilidad · Evidencia · Auditoría</p></section>
 <div className="kpis"><div className="card"><span className="muted">Trabajadores activos</span><div className="kpi">{workers}</div></div><div className="card"><span className="muted">Registros de jornada</span><div className="kpi">{att}</div></div><div className="card"><span className="muted">Incidencias pendientes</span><div className="kpi">{inc}</div></div><div className="card"><span className="muted">Correcciones pendientes</span><div className="kpi">{corr}</div></div></div>
 <div className="grid3"><div className="card"><h2 className="sectiontitle">Dirección</h2><p className="small">Indicadores ejecutivos: cobertura, horas, incidencias, excepciones y cumplimiento.</p><a className="btn" href="/dashboard/direccion">Abrir dashboard</a></div><div className="card"><h2 className="sectiontitle">Recursos Humanos</h2><p className="small">Operación de trabajadores, incidencias, correcciones, evidencias y reportes.</p><a className="btn" href="/dashboard/rh">Abrir dashboard</a></div><div className="card"><h2 className="sectiontitle">Auditoría</h2><p className="small">Exhibición, cadena de auditoría, evidencias e integridad.</p><a className="btn" href="/dashboard/auditoria">Abrir dashboard</a></div></div>
 <div className="grid2" style={{marginTop:18}}><div className="card"><h2 className="sectiontitle">Controles activos</h2><div className="row"><span className="badge ok">RBAC</span><span className="badge ok">Append-only</span><span className="badge ok">SHA-256</span><span className="badge ok">Evidencias</span><span className="badge">MFA preparado</span><span className="badge">Backups preparados</span></div><div className="footerbox">Dispositivos activos: <b>{devices}</b> · Alertas abiertas: <b>{alerts}</b></div></div>
 <div className="card"><h2 className="sectiontitle">Arquitectura de cumplimiento</h2><p className="small">Registro original → motor de reglas → incidencia/corrección → autorización → evidencia → auditoría → exhibición.</p></div></div>
 </div></AppShell>
}