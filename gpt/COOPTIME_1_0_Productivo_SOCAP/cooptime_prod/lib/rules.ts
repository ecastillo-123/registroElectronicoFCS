import { prisma } from "@/lib/prisma";

type Punch = { type:"ENTRY"|"BREAK_START"|"BREAK_END"|"EXIT"; occurredAt:Date };

export async function getEffectiveRule(organizationId:string, date:Date) {
  return prisma.ruleSet.findFirst({
    where:{ organizationId, active:true, effectiveFrom:{lte:date},
      OR:[{effectiveTo:null},{effectiveTo:{gte:date}}] },
    orderBy:{effectiveFrom:"desc"}
  });
}

export function calculateWorkday(punches:Punch[], rule:{
  dailyOrdinaryHours:number; overtimeThresholdMin:number; overtimeMultiplier:number; lateToleranceMin:number;
}) {
  const ordered = [...punches].sort((a,b)=>a.occurredAt.getTime()-b.occurredAt.getTime());
  const entry = ordered.find(x=>x.type==="ENTRY");
  const exit = [...ordered].reverse().find(x=>x.type==="EXIT");
  const breakStart = ordered.find(x=>x.type==="BREAK_START");
  const breakEnd = ordered.find(x=>x.type==="BREAK_END");
  if (!entry || !exit) return { complete:false, ordinaryMinutes:0, overtimeMinutes:0, workedMinutes:0, breakMinutes:0 };

  const gross = Math.max(0, Math.round((exit.occurredAt.getTime()-entry.occurredAt.getTime())/60000));
  const breakMinutes = breakStart && breakEnd ? Math.max(0, Math.round((breakEnd.occurredAt.getTime()-breakStart.occurredAt.getTime())/60000)) : 0;
  const workedMinutes = Math.max(0, gross-breakMinutes);
  const ordinaryMinutes = Math.min(workedMinutes, Math.round(rule.dailyOrdinaryHours*60));
  const overtimeMinutes = workedMinutes > Math.round(rule.dailyOrdinaryHours*60)+rule.overtimeThresholdMin
    ? workedMinutes-Math.round(rule.dailyOrdinaryHours*60) : 0;
  return { complete:true, grossMinutes:gross, breakMinutes, workedMinutes, ordinaryMinutes, overtimeMinutes,
    overtimeMultiplier:rule.overtimeMultiplier };
}
