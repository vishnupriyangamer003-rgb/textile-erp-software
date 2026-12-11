# General Workspace Health Check Rule (Binding — PLAN.md Rule R8)

Before closing any phase, committing a milestone handoff, or reporting work complete, the agent **must** run the one-shot general check script:

```powershell
.\agent\general-check.ps1
```

## Available Check Modes
- **Full / New Feature / Phase Close (default):** `.\agent\general-check.ps1` (runs all 634+ PHPUnit tests).
- **UI Short Test:** `.\agent\general-check.ps1 -Mode ui` (runs fast UI, sidebar/Studio, and linked UI switch tests).
- **Changed + Linked Smart Test:** `.\agent\general-check.ps1 -Mode changed` (inspects changed files, runs tests for changed modules **plus** their linked/connected modules, and skips untouched modules).
- **Task-Based Test:** `.\agent\general-check.ps1 -Task superadmin` or `-Task staff,inventory` (runs tests for the named task(s) plus their linked/connected modules).
- **Quick Sanity (no PHPUnit):** `.\agent\general-check.ps1 -Quick` (Git, NPM/Vite, DB/Migrations/Seeder, `route:list`, Pint).

## What `general-check.ps1` Verifies
1. **Git status:** Active branch, `HEAD` commit, and working tree status.
2. **NPM & Frontend Build:** `node_modules/` presence, `npm ls --depth=0` (no missing packages), and `npm run build` (Vite production manifest).
3. **Database, Migrations & Seeders:** MariaDB reachability on `127.0.0.1:3306`, `php artisan migrate:status` (fails if any migration is `Pending`), `php artisan db:seed --no-interaction` (verifies idempotent demo data across all tested phases), and `database/seeders/` git-tracking check (fails if any seeder file is untracked).
4. **Laravel & Code Sanity:** `php artisan route:list --except-vendor` / config sanity, PHPUnit test suite (scoped by `-Mode` / `-Task`), and Laravel Pint (`vendor/bin/pint --test`).

## Conditions
- Never mark a phase or handoff `DONE` while `migrate:status` has `Pending` migrations, `npm ls` reports missing dependencies, `npm run build` fails, Pint fails, or any PHPUnit test fails.
- Use `-Mode ui`, `-Mode changed`, or `-Task <module>` for fast mid-phase checks while still catching bugs in connected modules, and run full `.\agent\general-check.ps1` for new features and phase close.
