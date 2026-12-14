import {NextRequest,NextResponse} from "next/server";
import {requireRole} from "@/lib/rbac";
import {Role} from "@prisma/client";
import {persistWorkerDay} from "@/lib/workday-engine";
import {appendAudit} from "@/lib/audit";
export async function POST(req:NextRequest){try{const s=await requireRole([Role.SUPERVISOR,Role.HR,Role.MANAGER,Role.ADMIN]);const b=await req.json();const row=await persistWorkerDay(b.workerId,new Date(b.date));await appendAudit({eventType:"WORKDAY_CALCULATED",entityType:"WorkdayCalculation",entityId:row.id,actorUserId:s.user?.id,current:row,reason:"Cálculo parametrizado de jornada"});return NextResponse.json(row)}catch(e:any){return NextResponse.json({error:e.message},{status:e.message.includes("FORBIDDEN")?403:400})}}
