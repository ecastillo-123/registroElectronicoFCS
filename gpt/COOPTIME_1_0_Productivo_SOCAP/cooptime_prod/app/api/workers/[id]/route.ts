import { NextRequest, NextResponse } from "next/server";
import { prisma } from "@/lib/prisma";
import { requireRole } from "@/lib/rbac";
import { Role } from "@prisma/client";
import { appendAudit } from "@/lib/audit";

export async function GET(_:NextRequest,{params}:{params:Promise<{id:string}>}){
  const {id}=await params; const row=await prisma.worker.findUnique({where:{id},include:{branch:true,shift:true,attendance:{orderBy:{occurredAt:"desc"},take:100},incidents:true,evidence:true}});
  if(!row)return NextResponse.json({error:"Not found"},{status:404}); return NextResponse.json(row);
}
export async function PATCH(req:NextRequest,{params}:{params:Promise<{id:string}>}){
  try{
    const s=await requireRole([Role.HR,Role.ADMIN]); const {id}=await params;
    const before=await prisma.worker.findUnique({where:{id}}); if(!before)return NextResponse.json({error:"Not found"},{status:404});
    const body=await req.json(); const row=await prisma.worker.update({where:{id},data:body});
    await appendAudit({eventType:"WORKER_UPDATED",entityType:"Worker",entityId:id,actorUserId:s.user?.id,previous:before,current:row});
    return NextResponse.json(row);
  }catch(e:any){return NextResponse.json({error:e.message},{status:e.message==="FORBIDDEN"?403:400});}
}
export async function DELETE(_:NextRequest,{params}:{params:Promise<{id:string}>}){
  try{
    const s=await requireRole([Role.ADMIN]); const {id}=await params;
    const before=await prisma.worker.findUnique({where:{id}}); if(!before)return NextResponse.json({error:"Not found"},{status:404});
    const row=await prisma.worker.update({where:{id},data:{status:"INACTIVE"}});
    await appendAudit({eventType:"WORKER_DEACTIVATED",entityType:"Worker",entityId:id,actorUserId:s.user?.id,previous:before,current:row,reason:"Baja lógica; no se elimina historial"});
    return NextResponse.json({ok:true});
  }catch(e:any){return NextResponse.json({error:e.message},{status:e.message==="FORBIDDEN"?403:400});}
}