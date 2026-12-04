import { execFileSync } from "node:child_process";
import { readFileSync } from "node:fs";
import { planChanges } from "./qa-plan-core.mjs";
const [base, head] = process.argv.slice(2);
try {
  if (process.argv.length !== 4 || !/^[0-9a-f]{40}$/.test(base) || !/^[0-9a-f]{40}$/.test(head))
    throw new Error("Usage: node scripts/engineering/qa-plan.mjs <base SHA> <head SHA>");
  const profile = JSON.parse(readFileSync(new URL("../../docs/engineering/qa-profile.json", import.meta.url), "utf8"));
  // Pin both sides to actual commit objects, not arbitrary refs or blobs.
  for (const sha of [base,head]) {
    const actual = execFileSync("git", ["rev-parse","--verify",sha+"^{commit}"], {encoding:"utf8",timeout:10000}).trim();
    if (actual !== sha) throw new Error("Not an exact commit SHA");
  }
  // No rename detection: both old/deleted and new paths are classified.
  const bytes = execFileSync("git", ["diff","--no-ext-diff","--no-textconv","--no-renames","--name-only","-z",base,head,"--"], {timeout:30000,maxBuffer:16*1024*1024});
  const raw = new TextDecoder("utf-8",{fatal:true}).decode(bytes);
  if (raw && !raw.endsWith("\0")) throw new Error("Invalid Git path list");
  const paths = raw ? raw.slice(0,-1).split("\0") : [];
  console.log(JSON.stringify({base,head,...planChanges(profile,paths)},null,2));
} catch (error) { console.error("QA planning failed:",error.message); process.exitCode=1; }
