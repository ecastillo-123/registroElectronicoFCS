import {NextRequest,NextResponse} from "next/server";
import crypto from "crypto";
import {auth} from "@/lib/auth";
import {prisma} from "@/lib/prisma";
import {appendAudit} from "@/lib/audit";
export async function POST(req:NextRequest){const s=await auth();if(!s)return NextResponse.json({error:"Unauthorized"},{status:401});const b=await req.json();const signerName=s.user?.name||b.signerName;const documentHash=crypto.createHash("sha256").update(JSON.stringify({requestType:b.requestType,requestId:b.requestId,signerName,content:b.content||""})).digest("hex");const row=await prisma.signatureReceipt.create({data:{requestType:b.requestType,requestId:b.requestId,signerUserId:s.user?.id,signerName,signedAt:new Date(),method:b.method||"CONFIRMATION",documentHash}});await appendAudit({eventType:"SIGNATURE_RECEIPT_CREATED",entityType:"SignatureReceipt",entityId:row.id,actorUserId:s.user?.id,current:row,reason:"Firma/acuse electrónico"});return NextResponse.json(row,{status:201})}
