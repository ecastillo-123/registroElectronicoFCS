import AppShell from "@/components/AppShell";
export default function Page(){return <AppShell><div className="page"><div className="toolbar"><div><h1 style={{margin:"0 0 5px"}}>Calendario laboral</h1><div className="small">Días laborables, descansos, vacaciones y días especiales</div></div><div className="row"><button className="btn">+ Nuevo</button><button className="btn secondary">Exportar</button></div></div>
<div className="card"><table className="table"><thead><tr><th>Fecha</th><th>Tipo</th><th>Descripción</th><th>Regla aplicada</th></tr></thead><tbody><tr><td>01/09/2026</td><td>LABORAL</td><td>Jornada ordinaria</td><td>Regla v1.0</td></tr>
<tr><td>16/09/2026</td><td>DESCANSO</td><td>Día de descanso</td><td>Calendario institucional</td></tr>
<tr><td>25/12/2026</td><td>DESCANSO</td><td>Festivo</td><td>Calendario institucional</td></tr></tbody></table></div>
<div className="footerbox"><b>Trazabilidad:</b> las operaciones relevantes generan evento de auditoría. <b>Exhibición:</b> la información puede consultarse en modo solo lectura y asociarse a evidencias.</div>
</div></AppShell>}