/** Advisory only: never executes tests or grants authority. */
export function planChanges(profile, paths) {
  const permitted = ["source", "unit", "frontend", "backend", "integration", "browser", "native", "security", "package", "manual"];
  if (!profile || profile.version !== 1 || typeof profile.project !== "string" || !profile.project ||
      !Array.isArray(profile.lanes) || !profile.lanes.length || new Set(profile.lanes).size !== profile.lanes.length ||
      profile.lanes.some(x => !permitted.includes(x)) || !Array.isArray(profile.rules) ||
      profile.rules.some(r => !r || !Array.isArray(r.prefixes) || !r.prefixes.length ||
        r.prefixes.some(p => typeof p !== "string" || !p.length || p.startsWith("/") || p.includes("..") || p.includes("\\") || /[\x00-\x1f]/.test(p)) ||
        !Array.isArray(r.lanes) || !r.lanes.length || r.lanes.some(l => !profile.lanes.includes(l))) ||
      !Array.isArray(paths) || paths.length > 100000) throw new Error("Invalid QA planning inputs");
  const chosen = new Set();
  const reasons = new Set();
  let full = false;
  for (const p of paths) {
    if (typeof p !== "string" || !p || p.startsWith("/") || p.includes("\\") || /[\x00-\x1f]/.test(p) ||
        p.split("/").some(s => !s || s === "." || s === "..")) {
      full = true; reasons.add("unrecognised path"); continue;
    }
    const low = p.toLowerCase();
    if (/(^|\/)(?:package(?:-lock)?\.json|pnpm-lock\.yaml|yarn\.lock|composer\.(?:json|lock)|go\.(?:mod|sum)|global\.json|nuget\.config|packages\.lock\.json|directory\.build\.[^/]+|directory\.packages\.props|requirements[^/]*\.txt|pyproject\.toml|uv\.lock|cargo\.(?:toml|lock)|dockerfile[^/]*|docker-compose[^/]*|compose\.ya?ml|makefile|agents\.md|\.env[^/]*|[^/]+\.csproj|[^/]+\.slnx?)(?:$|\/)/i.test(p) ||
        /(^|\/)(?:\.github|infra|ops|migrations|deployment|deploy|scripts|engineering)(\/|$)/i.test(p) ||
        /auth|security|permission|session|passkey|credential|payment|billing|wallet|settlement|release|signature|signing|lockfile|schema|migration/i.test(low)) {
      full = true; reasons.add("cross-cutting or sensitive change"); continue;
    }
    if (/^(?:README(?:\.[^/]+)?|CHANGELOG(?:\.[^/]+)?|docs\/.+\.md)$/i.test(p)) {
      reasons.add("documentation review"); continue;
    }
    let matched = false;
    for (const rule of profile.rules) {
      if (rule.prefixes.some(prefix => prefix.endsWith("/") ? p.startsWith(prefix) : p === prefix)) {
        matched = true;
        for (const l of rule.lanes) chosen.add(l);
      }
    }
    if (!matched) { full = true; reasons.add("unmapped change"); }
    else reasons.add("mapped component change");
  }
  if (full) for (const l of profile.lanes) chosen.add(l);
  return { version: 1, project: profile.project, changedFiles: paths.length,
    mode: full ? "full-development-review" : chosen.size ? "targeted-development-review" : paths.length ? "documentation-review" : "no-diff",
    suggestedLanes: profile.lanes.filter(l => chosen.has(l)), reasons: [...reasons].sort(),
    fullReleaseGateRequired: true, executionAuthorized: false };
}
