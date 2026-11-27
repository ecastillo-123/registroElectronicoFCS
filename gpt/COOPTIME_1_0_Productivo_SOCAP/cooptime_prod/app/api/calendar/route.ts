import { NextRequest, NextResponse } from "next/server";
import { prisma } from "@/lib/prisma";
export async function GET(){return NextResponse.json(await prisma.calendarDay.findMany({orderBy:{date:"asc"}}))}
export async function POST(req:NextRequest){return NextResponse.json(await prisma.calendarDay.upsert({
  where:{organizationId_date:(await req.json()) as any}, update:{}, create:{...((await req.json()) as any)}
}),{status:201})}
