# General Workspace Health Check Rule (Binding — PLAN.md Rule R8)

Before closing any phase, committing a milestone handoff, or reporting work complete, the agent **must** run the one-shot general check script:

```powershell
.\agent\general-check.ps1
```

## Available Check Modes (Short & Full)
- **Smoke (`-Mode smoke`):** Ultra-fast core boot, login, RBAC, shell, and unit converter check (~10s).
- **UI (`-Mode ui`):** Fast UI, sidebar/Studio hub, menu search, human-interaction, and CRUD switch tests.
- **Security (`-Mode security`):** Auth, RBAC, AuthzMatrix, security hardening, session vault, and user login controls.
- **Admin (`-Mode admin`):** Super-Admin Studio/Control Plane/Templates, Staff Management, Trash Restore, and linked menu/session tests.
- **Stock (`-Mode stock`):** Units, Inventory, Purchase, Quality, and Sales supply-chain tests.
- **Mill (`-Mode mill`):** Masters, Formulas, BOM, Production, WIP, and Reports floor tests.
- **DB (`-Mode db`):** Schema and Seeder integrity tests across all modules (fast check after migrations/seeders).
- **Changed + Linked (`-Mode changed`):** Inspects changed files, runs tests for changed modules **plus** their linked/connected modules, and skips untouched modules.
- **Task-Based (`-Task <name>`):** e.g. `-Task superadmin` or `-Task staff,inventory` — runs the named task(s) plus linked/connected modules.
- **Quick Sanity (`-Quick`):** Git, NPM/Vite, DB/Migrations/Seeder, `route:list`, Pint (no PHPUnit).
- **Full (`-Mode full`, default):** Runs all 634+ PHPUnit tests (required for new features & phase close).

## What `general-check.ps1` Verifies
1. **Git status:** Active branch, `HEAD` commit, and working tree status.
2. **NPM & Frontend Build:** `node_modules/` presence, `npm ls --depth=0` (no missing packages), and `npm run build` (Vite production manifest).
3. **Database, Migrations & Seeders:** MariaDB reachability on `127.0.0.1:3306`, `php artisan migrate:status` (fails if any migration is `Pending`), `php artisan db:seed --no-interaction` (verifies idempotent demo data across all tested phases), and `database/seeders/` git-tracking check (fails if any seeder file is untracked).
4. **Laravel & Code Sanity:** `php artisan route:list --except-vendor` / config sanity, PHPUnit test suite (scoped by `-Mode` / `-Task`), and Laravel Pint (`vendor/bin/pint --test`).
5. **Browser Console Sweep (last task):** `npm run check:console` (`scripts/console-check.mjs`) drives a real headless Chrome/Edge through every parameterless `GET` route plus every Studio tab and fails on any console error, uncaught exception, failed request or non-2xx status — it boots `php artisan serve --port=8000` itself if nothing is listening and tears it down afterwards. Skip with `-SkipConsole` or `-Quick`.

## Conditions
- Never mark a phase or handoff `DONE` while `migrate:status` has `Pending` migrations, `npm ls` reports missing dependencies, `npm run build` fails, Pint fails, any PHPUnit test fails, **or the browser console sweep reports a page error**.
- Use the short preset modes (`smoke`, `ui`, `security`, `admin`, `stock`, `mill`, `db`, `changed`, `task`) during mid-phase work to avoid slow full-suite runs while still catching regressions in connected modules, and run full `.\agent\general-check.ps1` for new features and phase close.
