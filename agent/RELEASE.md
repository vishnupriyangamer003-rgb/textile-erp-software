# RELEASE.md — Branching, Versioning & Release Flow

> Companion to `agent/DEPLOYMENT.md`. Governs how code moves from a feature branch to the live
> Render showcase, without ever letting unfinished work reach the public demo.

## 1. Branches

| Branch | Purpose | Pushed to GitHub | Render watches it? |
|---|---|---|---|
| `main` | Approved stable source (same meaning as today) | yes | no |
| `develop` | Ongoing integration of finished features | pending push | no |
| `deploy` | Exactly what the live demo runs | pending push | **yes** |
| `feature/*` | One feature at a time, branched from `develop` | as needed | no |
| `fix/*` | Bug fixes | as needed | no |
| `hotfix/*` | Urgent corrections to what's currently live | as needed | no |

`develop` and `deploy` were created locally from `main` as part of this deployment-readiness
work; pushing them to `origin` is a separate, owner-approved step (see `DEPLOYMENT.md` §2.1).

## 2. Flow

```
feature/* ──▶ develop ──▶ main ──▶ deploy ──▶ Render
```

1. Branch `feature/<name>` from `develop`.
2. Implement + add tests locally; run `.\agent\general-check.ps1`.
3. Open a PR into `develop`; CI (`.github/workflows/ci.yml`) must pass.
4. When `develop` is stable, open a PR `develop → main` (this is the project's existing release
   gate — same R7/R8/R9 commit/health-check/push discipline already in `PLAN.md` §0).
5. Only once `main` is verified: merge `main → deploy` (fast-forward, never force-push).
6. If the release includes schema changes, back up the live Aiven database first
   (`agent/ROLLBACK.md` §2 has the exact non-destructive approach).
7. Push `deploy` → Render auto-deploys.
8. Verify the live URL (health check, login, one or two core screens).
9. Tag the release (see §3) only after live verification succeeds.
10. Return to `develop` for the next cycle.

**Rule:** pushing `feature/*`, `fix/*`, or `develop` never triggers a deployment — only a push to
`deploy` does. Never merge an unfinished feature straight into `deploy`.

## 3. Versioning

Semantic versioning, starting at the first showcase release:

```
v1.0.0
```

- **PATCH** (`v1.0.x`) — bug fixes, no behaviour change.
- **MINOR** (`v1.x.0`) — new backward-compatible feature (matches this project's existing
  Phase-based feature cadence).
- **MAJOR** (`vX.0.0`) — breaking architecture change.

Each tagged release gets a `CHANGELOG.md` entry with: deployment date, migration details (if
any), known limitations, and a pointer to the previous stable tag (for rollback reference).

## 4. What never happens automatically

- No merge from `develop` or any `feature/*`/`fix/*` branch directly into `deploy`.
- No force-push to `main` or `deploy`.
- No destructive database command (`migrate:fresh`, `migrate:reset`, `db:wipe`) in any release
  step — only `php artisan migrate --force`, run manually and reviewed.
- No release tag before the live URL has actually been checked (brief §11 — "do not report tests
  as passed unless they have actually been executed successfully" applies to deploys too).
