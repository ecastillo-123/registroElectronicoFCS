import { NextRequest, NextResponse } from "next/server";
import { prisma } from "@/lib/prisma";
import { requireRole } from "@/lib/rbac";
import { Role } from "@prisma/client";
import { appendAudit } from "@/lib/audit";

export async function GET(){return NextResponse.json(await prisma.ruleSet.findMany({orderBy:{effectiveFrom:"desc"}}))}
export async function POST(req:NextRequest){
  const s=await requireRole([Role.HR,Role.MANAGER,Role.ADMIN]); const b=await req.json();
  const row=await prisma.ruleSet.create({data:b});
  await appendAudit({eventType:"RULESET_CREATED",entityType:"RuleSet",entityId:row.id,actorUserId:s.user?.id,current:row});
  return NextResponse.json(row,{status:201});
}