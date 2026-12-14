import crypto from "crypto";
import { prisma } from "@/lib/prisma";

export async function verifyAuditChain(){
  const events=await prisma.auditEvent.findMany({orderBy:{occurredAt:"asc"}});
  let previousHash:string|null=null; const errors:string[]=[];
  for(const e of events){
    const payload=JSON.stringify({eventType:e.eventType,entityType:e.entityType,entityId:e.entityId,actorUserId:e.actorUserId,previous:e.previous,current:e.current,reason:e.reason,ipAddress:e.ipAddress,userAgent:e.userAgent,previousHash:e.previousHash,occurredAt:e.occurredAt.toISOString()});
    const expected=crypto.createHash("sha256").update(payload).digest("hex");
    if(e.previousHash!==previousHash || e.hash!==expected) errors.push(e.id);
    previousHash=e.hash;
  }
  return {valid:errors.length===0,total:events.length,errors};
}
