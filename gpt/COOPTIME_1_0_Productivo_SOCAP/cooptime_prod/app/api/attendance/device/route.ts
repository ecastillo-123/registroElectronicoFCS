import { NextRequest, NextResponse } from "next/server";
import { z } from "zod";
import { prisma } from "@/lib/prisma";
import { appendAudit } from "@/lib/audit";

const schema=z.object({deviceSerial:z.string(),employeeNumber:z.string(),type:z.enum(["ENTRY","BREAK_START","BREAK_END","EXIT"]),occurredAt:z.string().datetime(),externalId:z.string().optional(),metadata:z.record(z.string(),z.any()).optional()});

export async function POST(req:NextRequest){
  if(req.headers.get("x-device-secret")!==process.env.DEVICE_SHARED_SECRET)return NextResponse.json({error:"Unauthorized device"},{status:401});
  const b=schema.parse(await req.json());
  const worker=await prisma.worker.findUnique({where:{employeeNumber:b.employeeNumber}});
  const device=await prisma.device.findUnique({where:{serialNumber:b.deviceSerial}});
  if(!worker||!device||!device.active)return NextResponse.json({error:"Worker/device not found"},{status:404});
  const row=await prisma.attendance.create({data:{workerId:worker.id,type:b.type,occurredAt:new Date(b.occurredAt),source:"DEVICE",deviceId:device.id,externalId:b.externalId,metadata:b.metadata}});
  await prisma.device.update({where:{id:device.id},data:{lastSeenAt:new Date()}});
  await appendAudit({eventType:"ATTENDANCE_CREATED",entityType:"Attendance",entityId:row.id,current:row,reason:"Registro recibido desde dispositivo"});
  return NextResponse.json({ok:true,id:row.id});
}