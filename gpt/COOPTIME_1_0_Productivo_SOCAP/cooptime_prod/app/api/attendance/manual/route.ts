import { NextRequest, NextResponse } from "next/server";
import { prisma } from "@/lib/prisma";
import { requireRole } from "@/lib/rbac";
import { Role } from "@prisma/client";
import { appendAudit } from "@/lib/audit";

export async function POST(req:NextRequest){
  try{
    const s=await requireRole([Role.HR,Role.SUPERVISOR,Role.MANAGER,Role.ADMIN]);
    const b=await req.json();
    const row=await prisma.attendance.create({data:{workerId:b.workerId,type:b.type,occurredAt:new Date(b.occurredAt),source:"MANUAL",metadata:{reason:b.reason}}});
    await appendAudit({eventType:"ATTENDANCE_MANUAL",entityType:"Attendance",entityId:row.id,actorUserId:s.user?.id,current:row,reason:b.reason});
    return NextResponse.json(row,{status:201});
  }catch(e:any){return NextResponse.json({error:e.message},{status:e.message==="FORBIDDEN"?403:400});}
}