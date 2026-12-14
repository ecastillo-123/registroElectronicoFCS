import AppShell from "@/components/AppShell";
export default function Page(){return <AppShell><div className="page"><div className="toolbar"><div><h1 style={{margin:"0 0 5px"}}>Reportes y explotación</h1><div className="small">PDF, Excel, expedientes y reportes de auditoría</div></div><div className="row"><button className="btn">+ Nuevo</button><button className="btn secondary">Exportar</button></div></div>
<div className="card"><table className="table"><thead><tr><th>Reporte</th><th>Formato</th><th>Periodo</th><th>Contenido</th><th>Acceso</th></tr></thead><tbody><tr><td>Jornada por trabajador</td><td>Excel</td><td>Mensual</td><td>Checadas + incidencias</td><td>RH</td></tr>
<tr><td>Expediente de exhibición</td><td>PDF</td><td>Por solicitud</td><td>Cronología + evidencias</td><td>Auditoría</td></tr>
<tr><td>Bitácora</td><td>Excel</td><td>Por periodo</td><td>Eventos append-only</td><td>Auditoría</td></tr></tbody></table></div>
<div className="footerbox"><b>Trazabilidad:</b> las operaciones relevantes generan evento de auditoría. <b>Exhibición:</b> la información puede consultarse en modo solo lectura y asociarse a evidencias.</div>
</div></AppShell>}