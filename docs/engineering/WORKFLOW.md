# Shared engineering and QA workflow

This is an advisory developer workflow for the WordPress plugin. Preserve existing licensing and provenance requirements and use a disposable WordPress test site with supported PHP and WordPress versions. Do not use real customer records or production credentials.

- Pin the reviewed baseline and candidate to full Git commit IDs; batch related changes and regression tests into atomic commits, without force-pushing.
- On an authorised checkout with Git and Node.js 22+, run `node scripts/engineering/qa-plan.mjs <base SHA> <head SHA>`. Self-check: `node --test scripts/engineering/qa-plan.test.mjs`. No dependencies or downloads. It suggests development test lanes and executes no tests. Unmapped and sensitive changes require broader review.
- Reuse existing authorised Linux and Windows validation environments, pinned caches and isolated synthetic test fixtures. Desktop and browser interaction require separately admitted access. Keep project credentials, data, workspaces and evidence isolated.
- Run focused checks first, then the required full release gates: PHP compatibility, WordPress integration, browser behaviour, security, packaging and licensing review as applicable. Record exact source, environment, tests, failures/skips and artifact identity.
- No automatic deployment, permission changes, paid services or GitHub Actions activation follows from this planner.

Planner version 1 is dependency-free and advisory. Local project requirements take precedence. This public document intentionally contains no private infrastructure identifiers or links.
