import { NextRequest, NextResponse } from "next/server";
import { prisma } from "@/lib/prisma";
export async function GET(){return NextResponse.json(await prisma.alert.findMany({where:{resolvedAt:null},orderBy:{createdAt:"desc"}}))}
export async function PATCH(req:NextRequest){const b=await req.json(); return NextResponse.json(await prisma.alert.update({where:{id:b.id},data:{resolvedAt:new Date()}}))}
