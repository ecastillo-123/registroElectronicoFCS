import {PrismaClient,Role} from "@prisma/client";
import bcrypt from "bcryptjs";
const prisma=new PrismaClient();
async function main(){
 const org=await prisma.organization.upsert({where:{id:"org-demo"},update:{},create:{id:"org-demo",name:"SOCAP Demo",legalName:"SOCAP DEMO S.C. DE A.P. DE R.L. DE C.V.",rfc:"XAXX010101000"}});
 const branch=await prisma.branch.upsert({where:{code:"SUC-CEN"},update:{},create:{code:"SUC-CEN",name:"Sucursal Centro",address:"Morelos",organizationId:org.id}});
 const shift=await prisma.shift.upsert({where:{code:"JOR-01"},update:{},create:{code:"JOR-01",name:"Administrativa",startTime:"08:00",endTime:"17:00",breakMinutes:60,toleranceMin:10,weeklyHours:48,dailyHours:8,organizationId:org.id}});
 const w=await prisma.worker.upsert({where:{employeeNumber:"EMP-00421"},update:{},create:{employeeNumber:"EMP-00421",fullName:"García Pérez, Ana",position:"Analista",branchId:branch.id,organizationId:org.id,shiftId:shift.id}});
 const hash=await bcrypt.hash("Cambiar123!",12);
 for(const [email,name,role] of [["rh@cooptime.local","RH Demo",Role.HR],["admin@cooptime.local","Administrador",Role.ADMIN],["auditor@cooptime.local","Auditor Demo",Role.AUDITOR]]){
  await prisma.user.upsert({where:{email},update:{},create:{email,name,role,passwordHash:hash}});
 }
 await prisma.ruleSet.create({data:{name:"Regla institucional",version:"v1.0",effectiveFrom:new Date("2026-01-01"),weeklyHours:48,dailyOrdinaryHours:8,overtimeThresholdMin:10,overtimeMultiplier:2,lateToleranceMin:10,maxDailyHours:12,parameters:{note:"Parametrizable; validar jurídicamente antes de producción."},organizationId:org.id}}).catch(()=>{});
 const punches=[
  ["ENTRY","2026-09-10T08:01:12"],["BREAK_START","2026-09-10T13:00:05"],["BREAK_END","2026-09-10T13:45:31"],["EXIT","2026-09-10T18:00:08"]
 ] as const;
 for(const [type,at] of punches) await prisma.attendance.upsert({where:{workerId_type_occurredAt:{workerId:w.id,type,occurredAt:new Date(at)}},update:{},create:{workerId:w.id,type,occurredAt:new Date(at),source:"DEVICE"}});
}
main().finally(()=>prisma.$disconnect());
