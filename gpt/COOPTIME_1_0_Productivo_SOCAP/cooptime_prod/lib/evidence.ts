import fs from "fs/promises";
import path from "path";
import crypto from "crypto";

const dir = process.env.EVIDENCE_DIR || "./storage/evidence";

export async function saveEvidence(file:File) {
  const bytes = Buffer.from(await file.arrayBuffer());
  const sha256 = crypto.createHash("sha256").update(bytes).digest("hex");
  const safe = file.name.replace(/[^a-zA-Z0-9._-]/g,"_");
  const key = `${Date.now()}-${sha256}-${safe}`;
  await fs.mkdir(path.resolve(dir),{recursive:true});
  await fs.writeFile(path.resolve(dir,key),bytes,{flag:"wx"});
  return {key,sha256,size:bytes.length};
}
