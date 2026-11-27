import { NextRequest, NextResponse } from "next/server";
import { prisma } from "@/lib/prisma";
import { requireRole } from "@/lib/rbac";
import { Role } from "@prisma/client";
import { appendAudit } from "@/lib/audit";
import { z } from "zod";

const schema=z.object({
  employeeNumber:z.string().min(1), fullName:z.string().min(2), email:z.string().email().optional().or(z.literal("")),
  position:z.string().min(1), department:z.string().optional(), branchId:z.string(), organizationId:z.string().optional(),
  shiftId:z.string().optional(), status:z.enum(["ACTIVE","INACTIVE","LEAVE"]).optional()
});

export async function GET(){ 
  const rows=await prisma.worker.findMany({include:{branch:true,shift:true},orderBy:{fullName:"asc"}});
  return NextResponse.json(rows);
}
export async function POST(req:NextRequest){
  try{
    const s=await requireRole([Role.HR,Role.ADMIN]); const body=schema.parse(await req.json());
    const organizationId=body.organizationId || (await prisma.organization.findFirst())?.id; if(!organizationId) throw new Error("NO_ORGANIZATION"); const row=await prisma.worker.create({data:{...body,organizationId,email:body.email||null}});
    await appendAudit({eventType:"WORKER_CREATED",entityType:"Worker",entityId:row.id,actorUserId:s.user?.id,current:row});
    return NextResponse.json(row,{status:201});
  }catch(e:any){return NextResponse.json({error:e.message},{status:e.message==="FORBIDDEN"?403:400});}
}