# General Workspace Health Check Rule (Binding — PLAN.md Rule R8)

Before closing any phase, committing a milestone handoff, or reporting work complete, the agent **must** run the one-shot general check script:

```powershell
.\agent\general-check.ps1
```

## What `general-check.ps1` Verifies
1. **Git status:** Active branch, `HEAD` commit, and working tree status.
2. **NPM & Frontend Build:** `node_modules/` presence, `npm ls --depth=0` (no missing packages), and `npm run build` (Vite production manifest).
3. **Database, Migrations & Seeders:** MariaDB reachability on `127.0.0.1:3306`, `php artisan migrate:status` (fails if any migration is `Pending`), `php artisan db:seed --no-interaction` (verifies idempotent demo data across all tested phases), and `database/seeders/` git-tracking check (fails if any seeder file is untracked).
4. **Laravel & Code Sanity:** `php artisan route:list --except-vendor` / config sanity, PHPUnit test suite (`php artisan test`), and Laravel Pint (`vendor/bin/pint --test`).

## Conditions
- Never mark a phase or handoff `DONE` while `migrate:status` has `Pending` migrations, `npm ls` reports missing dependencies, `npm run build` fails, Pint fails, or any PHPUnit test fails.
- Use `.\agent\general-check.ps1 -Quick` during mid-phase checks (runs Git, NPM, DB migrations, Artisan sanity, and Pint, skipping the full PHPUnit suite), and run full `.\agent\general-check.ps1` at phase close.
