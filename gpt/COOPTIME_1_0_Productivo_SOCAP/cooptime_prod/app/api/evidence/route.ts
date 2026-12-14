import { NextRequest, NextResponse } from "next/server";
import { auth } from "@/lib/auth";
import { prisma } from "@/lib/prisma";
import { saveEvidence } from "@/lib/evidence";
import { appendAudit } from "@/lib/audit";

export async function POST(req:NextRequest){
  const s=await auth(); if(!s)return NextResponse.json({error:"Unauthorized"},{status:401});
  const form=await req.formData(); const file=form.get("file");
  if(!(file instanceof File))return NextResponse.json({error:"file required"},{status:400});
  const saved=await saveEvidence(file);
  const row=await prisma.evidence.create({data:{
    workerId:String(form.get("workerId")||"")||null, incidentId:String(form.get("incidentId")||"")||null,
    correctionId:String(form.get("correctionId")||"")||null, fileName:file.name,mimeType:file.type||"application/octet-stream",
    storageKey:saved.key,sha256:saved.sha256,sizeBytes:saved.size,uploadedById:s.user?.id
  }});
  await appendAudit({eventType:"EVIDENCE_UPLOADED",entityType:"Evidence",entityId:row.id,actorUserId:s.user?.id,current:row});
  return NextResponse.json(row,{status:201});
}