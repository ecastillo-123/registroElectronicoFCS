import { getEffectiveRule } from "@/lib/rules";
import { calculateWorkday } from "@/lib/rules";
import { prisma } from "@/lib/prisma";

export async function calculateWorkerDay(workerId: string, workDate: Date) {
  const start = new Date(workDate); start.setHours(0,0,0,0);
  const end = new Date(start); end.setDate(end.getDate()+1);
  const worker = await prisma.worker.findUnique({ where:{id:workerId}, include:{shift:true} });
  if (!worker) throw new Error("WORKER_NOT_FOUND");
  const rule = await getEffectiveRule(worker.organizationId, start);
  if (!rule) throw new Error("NO_EFFECTIVE_RULE");
  const calendar = await prisma.calendarDay.findUnique({where:{organizationId_date:{organizationId:worker.organizationId,date:start}}});
  const punches = await prisma.attendance.findMany({where:{workerId,occurredAt:{gte:start,lt:end}},orderBy:{occurredAt:"asc"}});
  const effects = await prisma.attendanceCorrectionEffect.findMany({where:{attendanceId:{in:punches.map(p=>p.id)}}});
  const effectivePunches = punches.map(p=>{const effect=effects.find(e=>e.attendanceId===p.id);return effect?{type:effect.type,occurredAt:effect.occurredAt}:p;});
  const result = calculateWorkday(effectivePunches as any, {
    dailyOrdinaryHours:Number(rule.dailyOrdinaryHours),
    overtimeThresholdMin:rule.overtimeThresholdMin,
    overtimeMultiplier:Number(rule.overtimeMultiplier),
    lateToleranceMin:rule.lateToleranceMin
  });
  const scheduledMinutes = calendar && ["REST_DAY","HOLIDAY","VACATION"].includes(calendar.type) ? 0 : (worker.shift ? Math.round(Number(worker.shift.dailyHours)*60) : Math.round(Number(rule.dailyOrdinaryHours)*60));
  const expectedStart = worker.shift?.startTime;
  let lateMinutes = 0;
  if(expectedStart && punches.find(p=>p.type==="ENTRY")){
    const [h,m] = expectedStart.split(":").map(Number);
    const expected = new Date(start); expected.setHours(h,m,0,0);
    lateMinutes = Math.max(0, Math.round((punches.find(p=>p.type==="ENTRY")!.occurredAt.getTime()-expected.getTime())/60000)-rule.lateToleranceMin);
  }
  return {worker, rule, calendar, punches:effectivePunches, scheduledMinutes, lateMinutes, ...result};
}

export async function persistWorkerDay(workerId:string, date:Date){
  const r = await calculateWorkerDay(workerId,date);
  return prisma.workdayCalculation.upsert({
    where:{workerId_workDate:{workerId,workDate:new Date(date.setHours(0,0,0,0))}},
    create:{workerId,workDate:new Date(date),ruleSetId:r.rule.id,ruleSetVersion:r.rule.version,scheduledMinutes:r.scheduledMinutes,grossMinutes:r.grossMinutes||0,breakMinutes:r.breakMinutes||0,workedMinutes:r.workedMinutes||0,ordinaryMinutes:r.ordinaryMinutes||0,overtimeMinutes:r.overtimeMinutes||0,lateMinutes:r.lateMinutes,status:r.complete?"CALCULATED":"INCOMPLETE",details:{punches:r.punches.map(p=>({type:p.type,occurredAt:p.occurredAt.toISOString()})),rule:r.rule.parameters}},
    update:{ruleSetId:r.rule.id,ruleSetVersion:r.rule.version,scheduledMinutes:r.scheduledMinutes,grossMinutes:r.grossMinutes||0,breakMinutes:r.breakMinutes||0,workedMinutes:r.workedMinutes||0,ordinaryMinutes:r.ordinaryMinutes||0,overtimeMinutes:r.overtimeMinutes||0,lateMinutes:r.lateMinutes,status:r.complete?"CALCULATED":"INCOMPLETE",details:{punches:r.punches.map(p=>({type:p.type,occurredAt:p.occurredAt.toISOString()})),rule:r.rule.parameters}}
  });
}
