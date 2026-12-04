# STATUS.md — TASK BOARD & AI AGENT HANDOFF

> **Read this file first, every session. Rules in `PLAN.md` §0.**
> R5: the agent that stops **must** fill §"Where I stopped" + §"Next action" and commit.

---

## CURRENT STATE

| Field | Value |
|-------|-------|
| Phase | **1 — ALL TASKS DONE ✅ (awaiting Phase 2 approval, R1)** |
| Code written | Laravel + Breeze auth + Spatie RBAC + textile UI shell + organisation masters + authz matrix |
| Tests | **68 passed / 621 assertions**, Pint clean, `npm run build` green |
| Blockers | none |
| Last updated | 2026-12-04 |

## WHERE I STOPPED
**Phase 1 tasks 1.1 → 1.4 are all complete.**
- **1.1** (`c64bc21`): Breeze 2.4.2 (Blade), spatie/laravel-permission 6.25.0, 52 permissions /
  5 roles, idempotent `RolePermissionSeeder`, `Gate::before` super-admin override, 4 demo logins
  (password `password`), `tests/Feature/RbacTest.php` (11 tests).
- **1.2** (`94a8e6f`, owner chose *"Tailwind only + modern grid"*): textile design system —
  theme tokens + dark mode, component classes, `AppLayout` shell, permission-filtered
  `config/navigation.php`, `<x-icon|page-header|kpi|card|empty|text-field|select-field|textarea-field|checkbox-field>`,
  `ShellTest` (8 tests).
- **1.3** (`86715a0`): organisation masters — `companies → branches → departments → sections`
  (unique code per company, `is_active`), `users.company_id`, 4 controllers + 4 FormRequests,
  routes gated by `permission:organisation.view|create|update|delete`, `SetCurrentCompany`
  middleware (session → user's company → first active) bound as `App\Support\CurrentCompany`,
  company switcher, cross-company URL = 403, delete blocked while children exist, demo org seeded
  (ARV → MILL1 → WEAV/DYE → 3 sections), `OrganisationMasterTest` (15 tests).
- **1.4** (this commit): **route-derived authorisation matrix** — `tests/Feature/Authz/AuthzMatrixTest`
  walks every `organisation.*` route × every role (guest → 302 login, no-ability → 403,
  ability → not 403/not 5xx) and pins the route/permission set so new routes are auto-covered;
  plus CSRF-token, session-cookie and theme-bootstrap checks. `agent/TESTPLAN.md` created
  (inventory, matrix design, permission coverage table, per-phase logical matrix, env rules).
- ⚠️ **Gotcha:** Laravel caches the controller instance on the matched `Route`, so a
  constructor-injected per-request value goes stale between requests in the same test app —
  resolve request scope lazily (`app(CurrentCompany::class)` via `scope()`), as the org controllers do.

## NEXT ACTION (for whoever resumes)
1. **Ask the owner to review Phase 1 + approve Phase 2** (R1) — dynamic masters M2
   (product types, categories, products, typed attributes, variants/SKU, suppliers, customers)
   and the audit-log service. Do not start without `approved`.
2. Phase 1 DoD (PLAN §4) is met: role-restricted navigation ✅, no route reachable without its
   permission ✅ (matrix) — mention it in the approval request.
3. When Phase 2 starts: reuse the design system + `permission:masters.*` route gating so the
   matrix covers it automatically; then add Phase-2 rows to `agent/TESTPLAN.md` §5.
4. Never re-run Phases 0/1. Test command: `.\run-tests.ps1` · tests run on in-memory sqlite.

---

## TASK BOARD

| ID | Phase | Task | Status | Notes / commit |
|----|-------|------|--------|----------------|
| 0.1 | 0 | Install Composer, PATH for PHP/MySQL | ✅ | Composer 2.11.3 → `D:\xampp\php\composer.bat` (PHP/MySQL stay off PATH, use full paths) |
| 0.2 | 0 | Laravel skeleton + `.env` + DB `textile_erp` | ✅ | Laravel 12.75.0 in repo root, migrate OK |
| 0.3 | 0 | Frontend deps + build pipeline | ✅ | `npm install` (0 vulns) + `npm run build` green |
| 0.4 | 0 | Smoke tests green + `run-tests.ps1` | ✅ | 2/2 tests PASS, Pint PASS, Apache 200 verified |
| 1.1 | 1 | Breeze auth + roles/permissions seed | ✅ | Breeze 2.4.2 + Spatie 6.25, 52 perms / 5 roles, 11 RBAC tests, 36 tests total green |
| 1.2 | 1 | Layout + UI design system (M13) | ✅ | Tailwind 4 theme (light/dark), sidebar/topbar shell, 8 components, 8 shell tests, 44 tests total green |
| 1.3 | 1 | Company/branch/department/section masters | ✅ | 4 CRUD modules, company-scope middleware + switcher, scoped uniqueness, delete guards, 15 tests |
| 1.4 | 1 | Authz test matrix | ✅ | Route-derived matrix (`AuthzMatrixTest`, 9 tests) + `agent/TESTPLAN.md`; suite 68/68 green |
| 1.0 | 1 | ~~Awaiting owner approval to start Phase 1~~ | ✅ | owner said "start" |
| 2.x | 2 | Dynamic masters + audit service | ⬜ pending | |
| 3.x | 3 | Units, conversions, packages/rolls | ⬜ pending | |
| 4.x | 4 | StockPostingService + ledger/balances | ⬜ pending | |
| 5.x | 5 | Purchase + GRN | ⬜ pending | |
| 6.x | 6 | Quality | ⬜ pending | |
| 7.x | 7 | Formula engine + BOM | ⬜ pending | |
| 8.x | 8 | Sales | ⬜ pending | |
| 9.x | 9 | Manufacturing | ⬜ pending | |
| 10.x | 10 | Routes + WIP | ⬜ pending | |
| 11.x | 11 | Reports + approvals + notifications | ⬜ pending | |
| 12.x | 12 | Hardening, UAT, runbook | ⬜ pending | |

Legend: ⬜ pending · 🔄 in progress · ✅ done · ⛔ blocked

---

## ENVIRONMENT SNAPSHOT (verified 2026-12-04)

| Item | Value |
|------|-------|
| Project dir | `D:\xampp\htdocs\vichu\textlieserp` |
| PHP | 8.2.12 at `D:\xampp\php\php.exe` — **not on PATH** |
| DB server | ⚠️ **MariaDB 10.4.32** (XAMPP), port 3306, root no password — spec asked MySQL 8; owner informed, revisit for production hosting |
| Database | ✅ `textile_erp` created (utf8mb4) |
| Composer | ✅ 2.11.3 installed → `D:\xampp\php\composer.phar` + `D:\xampp\php\composer.bat` |
| Node / npm | v24.14.1 / 11.11.0 ✅ |
| Git | 2.53.0, remote `origin` → github.com/vishnupriyangamer003-rgb/textile-erp-software, branch `main` |
| Git identity | vishnupriyangamer003-rgb |
| Python | ❌ not installed |
| VS Code settings | `.vscode/settings.json` (only debug colour off) |

Useful commands (PHP/Composer/MySQL are **not** on PATH — use full paths):
```powershell
& D:\xampp\php\php.exe -v
& D:\xampp\php\composer.bat install          # dependencies
& D:\xampp\php\php.exe artisan migrate       # DB migrations
& D:\xampp\php\php.exe artisan test          # test suite  (= .\run-tests.ps1)
& D:\xampp\php\composer.bat require <pkg>   # add a package
& D:\xampp\mysql\bin\mysql.exe -u root       # DB shell
npm run dev | npm run build                  # Vite assets
```
Live app: `http://localhost/vichu/textlieserp/public/` (XAMPP Apache, health `/up`).

## PROJECT FILE MAP
```
README.md            # repo readme — stays at repo ROOT
agent/PLAN.md        # master plan: rules of engagement, phases, test matrix, decisions
agent/STATUS.md       # THIS file — task board + agent handoff
agent/TESTPLAN.md    # test matrix (Phase 1+)     agent/RUNBOOK.md  # ops (Phase 12)
run-tests.ps1        # one-shot test runner (tests + Pint)
app/ routes/ resources/ database/ config/ tests/   # Laravel 12 skeleton (Phase 0)
doc/                 # requirement docs (READ ONLY): client overview pdf/pptx,
                     # functional documentation pdf, system documentation docx/pdf
.vscode/             # editor settings (tracked — owner confirmed)
.env                 # LOCAL config, git-ignored — never commit
```

## DECISIONS (owner approved 2026-12-04) — ALL RESOLVED
- ✅ Install Composer (done: `D:\xampp\php\composer.bat`)
- ✅ Laravel app in **repo root**
- ✅ Commit **directly on `main`**, STATUS.md updated in the same commit
- ✅ Auth starter: **Laravel Breeze + Blade**
- ✅ Multi-company = shared DB with `company_id` / `branch_id` scoping
- ✅ Queue driver = `database` · ✅ `.vscode/` committed · ✅ no vhost, serve `/public`

## KNOWN FACTS
- Stack: **Laravel 12.75.0** + DB `textile_erp` on MariaDB 10.4.32 (XAMPP; spec asked MySQL 8 —
  compatible, revisit at hosting/production) + Blade/Bootstrap 5/jQuery/DataTables + Spatie permissions.
- Scope **excludes** Accounts & Finance entirely.
- Requirement baseline: `doc/Textile_ERP_System_Documentation` v1.0 (20 Nov 2026).
- `phpunit.xml` **must** keep `<env name="APP_URL" value="http://localhost"/>` — otherwise
  `.env`'s `/public` path prefix makes every test request 404.
- Repo commits: `2370d1e` (README) · `79eb3d8` (doc/) · `fb5de65` (plan + status).

## SESSION LOG (newest first)
| Date | Agent | Work | Commit |
|------|-------|------|--------|
| 2026-12-04 | MiMo | **Phase 1 task 1.4**: route-derived authz matrix (9 tests), CSRF/session/theme checks, `agent/TESTPLAN.md`; Phase 1 complete (68 tests green) | *(this commit)* |
| 2026-12-04 | MiMo | **Phase 1 task 1.3**: org masters (4 CRUDs, company scoping middleware + switcher, scoped code uniqueness, delete guards, 15 tests, 59 total green) | `86715a0` |
| 2026-12-04 | MiMo | **Phase 1 task 1.2**: textile UI design system (theme tokens, shell, nav, components, 8 shell tests, 44 total green) | `94a8e6f` |
| 2026-12-04 | MiMo | **Phase 1 task 1.1**: Breeze + Spatie RBAC, 52 perms / 5 roles, seeder, Gate override, 11 RBAC tests (36 total green) | `c64bc21` |
| 2026-12-04 | MiMo | Moved `PLAN.md` + `STATUS.md` into `agent/` folder (README kept at repo root), fixed path refs | `2daa87a` |
| 2026-12-04 | MiMo | **Phase 0 done**: Composer + Laravel 12 + DB + vite + tests green + Apache verified; notes updated | `61298b0` |
| 2026-12-04 | MiMo | Read requirement doc, wrote `PLAN.md` + `STATUS.md`, no code | `fb5de65` |
| 2026-12-04 | MiMo | Pushed `doc/` requirement documents | `79eb3d8` |
| 2026-12-04 | MiMo | Repo init + README | `2370d1e` |
