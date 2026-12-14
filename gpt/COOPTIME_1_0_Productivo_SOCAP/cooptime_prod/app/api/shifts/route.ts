import { NextRequest, NextResponse } from "next/server";
import { prisma } from "@/lib/prisma";
export async function GET(){return NextResponse.json(await prisma.shift.findMany({orderBy:{name:"asc"}}))}
export async function POST(req:NextRequest){return NextResponse.json(await prisma.shift.create({data:await req.json()}),{status:201})}
