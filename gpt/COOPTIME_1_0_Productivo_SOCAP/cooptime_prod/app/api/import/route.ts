import { NextRequest, NextResponse } from "next/server";
import { auth } from "@/lib/auth";
import { prisma } from "@/lib/prisma";
import crypto from "crypto";

export async function POST(req:NextRequest){
  const s=await auth(); if(!s)return NextResponse.json({error:"Unauthorized"},{status:401});
  const form=await req.formData(); const file=form.get("file");
  if(!(file instanceof File))return NextResponse.json({error:"file required"},{status:400});
  const bytes=Buffer.from(await file.arrayBuffer()); const sha256=crypto.createHash("sha256").update(bytes).digest("hex");
  const text=bytes.toString("utf8"); const lines=text.split(/\r?\n/).filter(Boolean); const rows=lines.slice(1);
  // Formato mínimo CSV: employeeNumber,type,occurredAt,externalId
  let accepted=0; const errors:any[]=[];
  for(let i=0;i<rows.length;i++){
    const [employeeNumber,type,occurredAt,externalId]=rows[i].split(",");
    const worker=await prisma.worker.findUnique({where:{employeeNumber}});
    if(!worker || !["ENTRY","BREAK_START","BREAK_END","EXIT"].includes(type) || isNaN(Date.parse(occurredAt))){
      errors.push({row:i+2,error:"Fila inválida"}); continue;
    }
    try{
      await prisma.attendance.create({data:{workerId:worker.id,type:type as any,occurredAt:new Date(occurredAt),source:"IMPORT",externalId:externalId||undefined}});
      accepted++;
    }catch(e){errors.push({row:i+2,error:"Duplicado o error de base de datos"});}
  }
  const batch=await prisma.importBatch.create({data:{fileName:file.name,sha256,totalRows:rows.length,acceptedRows:accepted,rejectedRows:errors.length,status:errors.length?"PARTIAL":"COMPLETED",errors,uploadedById:s.user?.id}});
  return NextResponse.json(batch,{status:201});
}