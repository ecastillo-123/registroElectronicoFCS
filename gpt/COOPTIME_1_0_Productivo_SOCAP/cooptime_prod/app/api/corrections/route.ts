import { NextRequest, NextResponse } from "next/server";
import { prisma } from "@/lib/prisma";
import { auth } from "@/lib/auth";
import { appendAudit } from "@/lib/audit";

export async function GET(){return NextResponse.json(await prisma.correctionRequest.findMany({include:{worker:true,attendance:true},orderBy:{createdAt:"desc"}}))}
export async function POST(req:NextRequest){
  const s=await auth(); if(!s)return NextResponse.json({error:"Unauthorized"},{status:401});
  const b=await req.json();
  const row=await prisma.correctionRequest.create({data:{workerId:b.workerId,attendanceId:b.attendanceId,proposedType:b.proposedType,proposedAt:new Date(b.proposedAt),reason:b.reason,requestedById:s.user?.id}});
  await appendAudit({eventType:"CORRECTION_REQUESTED",entityType:"CorrectionRequest",entityId:row.id,actorUserId:s.user?.id,current:row,reason:b.reason});
  return NextResponse.json(row,{status:201});
}