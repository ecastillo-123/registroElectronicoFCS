import crypto from "crypto";
import { prisma } from "@/lib/prisma";

export async function appendAudit(input: {
  eventType:string; entityType:string; entityId:string; actorUserId?:string;
  previous?:unknown; current?:unknown; reason?:string; ipAddress?:string; userAgent?:string;
}) {
  const last = await prisma.auditEvent.findFirst({ orderBy:{occurredAt:"desc"} });
  const previousHash = last?.hash ?? null;
  const occurredAt = new Date();
  const payload = JSON.stringify({
    ...input, previousHash, occurredAt: occurredAt.toISOString()
  });
  const hash = crypto.createHash("sha256").update(payload).digest("hex");
  return prisma.auditEvent.create({
    data:{ eventType:input.eventType, entityType:input.entityType, entityId:input.entityId,
      actorUserId:input.actorUserId, previous:input.previous as any, current:input.current as any,
      reason:input.reason, ipAddress:input.ipAddress, userAgent:input.userAgent,
      occurredAt, hash, previousHash }
  });
}
