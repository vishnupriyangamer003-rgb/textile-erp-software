# ROLLBACK.md — Recovering From a Bad Release

> Companion to `agent/RELEASE.md`. Read this *before* anything goes wrong, not during an
> incident — the steps below are deliberately non-destructive by default.

## 1. Decide what actually broke

| Symptom | Likely cause | Where to look first |
|---|---|---|
| Health check (`/up`) fails / build fails on Render | Docker build or boot script issue | Render build/deploy logs |
| App loads but a screen 500s | Application code bug in the last `deploy` merge | Render runtime logs (`LOG_CHANNEL=stderr`) |
| Data looks wrong / missing | A migration or seed ran against the live DB unexpectedly | Aiven query history, `migrations` table, this file's §3 |

Most of the time this is a **code** rollback, not a database one — handle them separately.

## 2. Application code rollback (preferred path, non-destructive)

1. Identify the last known-good tag from `CHANGELOG.md` (e.g. `v1.0.0` before a bad `v1.0.1`).
2. Prefer a **git revert**, not a hard reset:
   ```bash
   git checkout deploy
   git revert <bad-commit-sha>   # or revert the merge commit
   git push origin deploy
   ```
   This keeps history intact and lets Render auto-deploy the reverted state.
3. If Render's own dashboard offers a one-click "redeploy a previous successful build," that is
   an acceptable equivalent — it does not need the local revert if the previous build is still
   available, but still follow up with a matching `git revert` so `deploy`'s history reflects
   reality.
4. Never `git reset --hard` a shared branch (`main`, `develop`, `deploy`) to rewind history —
   that rewrites what collaborators and CI have already seen.

## 3. Database rollback — evaluate before touching anything

1. **Check schema compatibility first.** If the reverted application code expects an *older*
   schema and the database already has the *newer* migration applied, rolling back code alone
   may break it (missing columns the old code doesn't need are usually harmless; columns the old
   code expects but the new migration removed are not).
2. If a migration must be undone:
   - Confirm the specific migration has a safe, data-preserving `down()` method (check
     `database/migrations/*` by hand — this project's migrations are reviewed per R1, so check
     before assuming).
   - Back up first. There is no automatic backup job on the free Aiven tier, so take a manual
     `mysqldump` (or Aiven's own export tool) before running anything.
   - Only then run:
     ```bash
     php artisan migrate:rollback --step=1 --force
     ```
   - **Never** run `migrate:fresh`, `migrate:reset`, or `db:wipe` against the live database,
     under any circumstance — these destroy all demo data and cannot be undone without a backup.
3. If data (not schema) looks wrong — e.g. a bad demo reseed — restore from the last manual
   backup rather than attempting to hand-edit rows.

## 4. After recovery

1. Document what happened and the fix in `CHANGELOG.md` under a new patch entry.
2. Add a regression test if the root cause was a code bug, before the next release.
3. Update `agent/STATUS.md`'s "Where I stopped" section if this happened mid-session, per this
   project's existing R5 handoff rule.

## 5. What this file deliberately does not automate

Per the brief's own rules (§10 "never automatically roll back database migrations without
reviewing potential data loss") and this repo's R1, no script here runs a rollback unattended.
Every database-affecting step above is manual, reviewed, and backed up first.
