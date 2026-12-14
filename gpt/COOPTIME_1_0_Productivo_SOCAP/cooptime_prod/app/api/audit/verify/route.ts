import {NextResponse} from "next/server";import {requireRole} from "@/lib/rbac";import {Role} from "@prisma/client";import {verifyAuditChain} from "@/lib/chain";
export async function GET(){try{await requireRole([Role.AUDITOR,Role.MANAGER,Role.HR,Role.ADMIN]);return NextResponse.json(await verifyAuditChain())}catch(e:any){return NextResponse.json({error:e.message},{status:403})}}
