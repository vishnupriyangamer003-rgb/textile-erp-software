# DEPLOYMENT.md — Free Cloud Showcase Deployment

> Companion to `agent/PLAN.md` / `STATUS.md`. This covers the **separate "Deploy‑D" workstream**
> (free portfolio hosting on Render + Aiven), not a numbered Phase — kept apart deliberately so it
> never collides with the Phase 0–28 (and future Phase 29+) task board. Nothing here changes
> business logic; it only adds a path to host the existing app publicly for demo purposes.
>
> **Target cost: ₹0/month.** No paid plan, no purchased domain, no public IP/port-forwarding.

## 1. Architecture at a glance

```
GitHub (private repo, branch: deploy)
        │  Render watches only this branch
        ▼
Render (Docker web service, free plan)
        │  TLS MySQL connection
        ▼
Aiven (free-tier MySQL, external, persistent)
```

- Local development: unchanged — XAMPP + MySQL as documented in `agent/PLAN.md` §1.
- Live demo: Render builds the `Dockerfile` in this repo and serves it; the database lives on Aiven,
  not inside the container (Render's own filesystem is ephemeral).

## 2. One-time setup (manual, owner-performed — needs real account access this agent does not have)

### 2.1 GitHub
1. Repo already exists: `vishnupriyangamer003-rgb/textile-erp-software` (private).
2. Push the `develop` and `deploy` branches created locally:
   ```bash
   git push -u origin develop
   git push -u origin deploy
   ```
3. If the GitHub plan supports it, add branch protection on `main` and `deploy` (require PR +
   passing `CI` check before merge). On a plan without protection rules, document manual review
   discipline instead (see §6 below).

### 2.2 Aiven MySQL (free tier)
1. Create a free account at Aiven, start a MySQL service on the free plan.
2. Verify the free-tier limits currently offered (storage, RAM, connection count) on Aiven's own
   pricing page before relying on it — free-tier terms change over time.
3. Download the service's CA certificate. Store its contents as the Render env var
   `MYSQL_ATTR_SSL_CA` pointing at a file path baked into the image at
   `/var/www/html/storage/certs/aiven-ca.pem` (create that file from the Render env var at
   container start if Aiven requires a CA file rather than inline PEM — confirm Aiven's exact
   connection string format when provisioning).
4. Note host, port, database name, username, password — these become `DB_HOST`, `DB_PORT`,
   `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` in Render's environment (never committed to git).

### 2.3 Render
1. Create a new Web Service, connect the GitHub repo, select **Docker** runtime.
2. Point it at the **`deploy`** branch only (`render.yaml` already sets `branch: deploy` and
   `autoDeploy: true` — Render will read this file automatically, or you can paste values from it
   into the dashboard manually).
3. Health check path: `/up` (already a built-in Laravel route, nothing to add).
4. Fill in the env vars marked `sync: false` in `render.yaml` with the Aiven credentials and a
   generated `APP_KEY` (`php artisan key:generate --show` locally, then paste the value — never
   commit it).
5. Confirm the free plan's current limits (monthly hours, cold-start/sleep behaviour, bandwidth)
   on Render's own pricing page before announcing uptime — these change over time and this plan
   does not promise permanent free hosting (brief §13).

## 3. First deployment

1. Merge the approved `main` state into `deploy` (fast-forward, no force-push).
2. Push `deploy` — Render auto-deploys.
3. **First boot only:** run migrations once, manually, against the new Aiven database:
   ```bash
   # from a shell with the production DB_* env vars set (Render shell, or locally pointed at Aiven)
   php artisan migrate --force
   ```
   Never run `migrate:fresh`, `migrate:reset`, or `db:wipe` against this database.
4. **First boot only:** seed demo data once, explicitly:
   ```bash
   php artisan db:seed --class=DemoDataSeeder --force
   ```
   Do **not** enable `SEED_DEMO_ON_BOOT=true` as a standing setting — it would reseed on every
   container restart. Keep both boot-time flags (`RUN_MIGRATIONS_ON_BOOT`, `SEED_DEMO_ON_BOOT`
   in `render.yaml`) set to `false` once the first deploy is verified; `docker/start.sh` only
   acts on them when explicitly turned on for a one-off redeploy.
5. Visit the Render-assigned URL, confirm `/up` returns 200 and the login screen renders.

## 4. Subsequent (normal) deployments

See `agent/RELEASE.md` for the full `feature/* → develop → main → deploy` flow. In short:
pushing to `develop` or `main` never touches the live site; only a merge into `deploy` does,
and only after `main` has been verified.

## 5. Environment variable reference

| Variable | Local (XAMPP) | Render (live demo) |
|---|---|---|
| `APP_ENV` | `local` | `production` |
| `APP_DEBUG` | `true` | `false` |
| `DB_CONNECTION` | `mysql` (per `agent/PLAN.md`, not sqlite) | `mysql` |
| `DB_HOST` | `127.0.0.1` | Aiven host |
| `SESSION_DRIVER` / `CACHE_STORE` | `database` | `database` |
| `QUEUE_CONNECTION` | `database` | `sync` (no persistent worker on free tier) |
| `LOG_CHANNEL` | `stack` | `stderr` (captured by Render logs) |
| `DEMO_MODE` | unset/`false` | `true` |
| `PORT` | n/a (Apache/XAMPP) | `10000` (Render sets this; `start.sh` binds to it) |

## 6. Known free-tier limitations (document, don't hide)

- Render's free web service can sleep/cold-start after inactivity — the demo login screen should
  carry a "may take ~30s to wake up" notice (pending UI change, see §7).
- No persistent background worker is assumed; the one queued job (`ExportReportJob`) runs
  synchronously (`QUEUE_CONNECTION=sync`) — large exports should stay modest in the demo.
- Render's local filesystem is ephemeral — uploaded attachments do not survive a redeploy/restart.
  The demo should rely on the bundled fictional seed data, not on uploads persisting.
- Aiven's free MySQL tier has finite storage/connections — re-verify current limits before launch.

## 7. Status of the work this file describes

**Done locally (owner-approved — "complete this"):**
- `DEMO_MODE`-aware banner/disclaimer + demo-role quick-fill list on
  `resources/views/auth/login.blade.php`, driven by `config/demo.php`
  (`DEMO_MODE`, `DEMO_RELEASE_VERSION`, `DEMO_PORTFOLIO_URL`).
- Idempotent `php artisan demo:seed` command (`app/Console/Commands/DemoSeedCommand.php`) —
  refuses to run unless `DEMO_MODE=true`, and skips cleanly on a second run instead of hitting
  the unique-constraint errors a raw `db:seed --class=DemoDataSeeder` re-run would throw.
- Production/demo environment block appended to `.env.example` (all commented out, additive,
  no real values — local dev defaults above it are untouched).
- `docker/start.sh` calls `php artisan demo:seed` instead of the seeder class directly.

**Still pending — needs real account access / an explicit go-ahead to touch GitHub (not yet done):**
- Push `develop`/`deploy` to GitHub (§2.1 step 2) — a remote, visible action.
- Create the Render service and Aiven database (§2.2–2.3) — requires credentials this agent
  does not have; follow §2.2–2.3 by hand.
- Set the real Render env vars (`APP_KEY`, `DB_*`, `MYSQL_ATTR_SSL_CA`, `DEMO_PORTFOLIO_URL`, …)
  in Render's dashboard — never commit these.
- Run `php artisan migrate --force` and `php artisan demo:seed` once against the live Aiven
  database after the first successful deploy (§3).
- Tag `v1.0.0` only after the live URL is verified (§3 step 5, `agent/RELEASE.md` §3).
