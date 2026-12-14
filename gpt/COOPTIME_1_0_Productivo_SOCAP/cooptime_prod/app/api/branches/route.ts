import { NextRequest, NextResponse } from "next/server";
import { prisma } from "@/lib/prisma";
export async function GET(){return NextResponse.json(await prisma.branch.findMany({orderBy:{name:"asc"}}))}
export async function POST(req:NextRequest){return NextResponse.json(await prisma.branch.create({data:await req.json()}),{status:201})}
