# STATUS.md — TASK BOARD & AI AGENT HANDOFF

> **Read this file first, every session. Rules in `PLAN.md` §0.**
> R5: the agent that stops **must** fill §"Where I stopped" + §"Next action" and commit.

---

## CURRENT STATE

| Field | Value |
|-------|-------|
| Phase | **2 — IN PROGRESS (owner approved with "start") · task 2.1 ✅, 2.2 next** |
| Code written | Phase 1 complete + Phase 2 audit trail |
| Tests | **76 passed / 647 assertions**, Pint clean, `npm run build` green |
| Blockers | none |
| Last updated | 2026-12-04 |

## WHERE I STOPPED
**Phase 1 fully complete · Phase 2 approved by owner ("start") · task 2.1 done.**

- **Phase 1** (`c64bc21` 1.1 → `dd74e65` 1.4): Breeze auth + Spatie RBAC (52 permissions / 5 roles,
  demo logins, password `password`), textile UI design system (Tailwind, owner choice over
  Bootstrap/DataTables), organisation masters with company scoping + switcher, route-derived
  authz matrix, `agent/TESTPLAN.md`. Docs: `agent/PLAN.md`, `agent/TESTPLAN.md`.
- **Phase 2 task 2.1 — audit trail** (this commit): `audit_logs` table (JSON `before`/`after`/`changed`,
  `user_id`, `company_id`, IP, user agent, URL), `App\Support\Audit\AuditLogger` (cast-aware snapshots,
  redaction of `config/audit.redact` keys) + `AuditObserver` attached globally from
  `AppServiceProvider` to every class in `config/audit.auditable` (morph aliases registered there too).
  Timestamp-only saves write nothing; audit rows share the model's transaction.
  Also fixed: `AppServiceProvider::register()` now binds a default `CurrentCompany::none()`
  (without it, resolving `CurrentCompany` outside a request would auto-build a bogus `Company`).
  Tests: `tests/Feature/Audit/AuditLogTest.php` (8). **Suite: 76 passed / 647 assertions, Pint green.**
- ⚠️ **Gotcha:** Laravel caches the controller instance on the matched `Route`, so a
  constructor-injected per-request value goes stale between requests in the same test app —
  resolve request scope lazily (`app(CurrentCompany::class)` via `scope()`), as the org controllers do.

## NEXT ACTION (for whoever resumes)
1. Task **2.2 — master schema**: migrations + models + factories for
   `product_types → categories → products → product_attributes (+options) → product_attribute_values → product_variants`
   (see task board notes; every code unique **per company**, `is_active` on all, all audited).
   Then 2.3 typed-attribute validation, 2.4 variant engine, 2.5 suppliers/customers,
   2.6 masters UI (gate with `permission:masters.*` so the authz matrix auto-covers it), 2.7 test matrix.
2. After each task: tests green → Pint → one commit with this file updated (R3/R5), then next task.
3. Never re-run Phases 0/1 or task 2.1. Test command: `.\run-tests.ps1` · in-memory sqlite tests.
4. Add new auditable models to `config/audit.php` (`auditable` + `morph_map`) — the observer picks them up.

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
| 2.1 | 2 | Audit-log service + global observer | ✅ | `audit_logs` (JSON before/after/changed, actor, IP, URL), `AuditLogger`, config-driven observer, redaction, transactional, 8 tests |
| 2.2 | 2 | Master schema: types/categories/products/attributes/values/variants | 🔄 next | migrations + models + factories, company-scoped codes |
| 2.3 | 2 | Typed-attribute validation service | ⬜ pending | text/number/decimal/dropdown/multiselect/bool/date/measurement rules |
| 2.4 | 2 | Variant engine (auto-combine, duplicate combo, SKU/barcode per company) | ⬜ pending | cartesian combine + combo hash + SKU uniqueness |
| 2.5 | 2 | Suppliers & customers masters | ⬜ pending | schema + models + CRUD |
| 2.6 | 2 | Masters UI screens + nav (`permission:masters.*`) | ⬜ pending | product type/category/product/attribute/supplier/customer screens |
| 2.7 | 2 | Phase 2 test matrix + TESTPLAN update | ⬜ pending | duplicate combo, typed validation, SKU scope, deactivate vs delete |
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
  compatible, revisit at hosting/production) + **Blade + Tailwind 4 + Alpine** + Spatie permissions
  (Bootstrap 5/jQuery/DataTables dropped by owner decision — see PLAN change log v1.3).
- Scope **excludes** Accounts & Finance entirely.
- Requirement baseline: `doc/Textile_ERP_System_Documentation` v1.0 (20 Nov 2026).
- `phpunit.xml` **must** keep `<env name="APP_URL" value="http://localhost"/>` — otherwise
  `.env`'s `/public` path prefix makes every test request 404.
- Repo commits: `2370d1e` (README) · `79eb3d8` (doc/) · `fb5de65` (plan + status).

## SESSION LOG (newest first)
| Date | Agent | Work | Commit |
|------|-------|------|--------|
| 2026-12-04 | MiMo | **Phase 2 task 2.1**: audit trail — `audit_logs` + `AuditLogger` + global observer + redaction + 8 tests (76 total green) | *(this commit)* |
| 2026-12-04 | MiMo | **Phase 1 task 1.4**: route-derived authz matrix (9 tests), CSRF/session/theme checks, `agent/TESTPLAN.md`; Phase 1 complete (68 tests green) | `dd74e65` |
| 2026-12-04 | MiMo | **Phase 1 task 1.3**: org masters (4 CRUDs, company scoping middleware + switcher, scoped code uniqueness, delete guards, 15 tests, 59 total green) | `86715a0` |
| 2026-12-04 | MiMo | **Phase 1 task 1.2**: textile UI design system (theme tokens, shell, nav, components, 8 shell tests, 44 total green) | `94a8e6f` |
| 2026-12-04 | MiMo | **Phase 1 task 1.1**: Breeze + Spatie RBAC, 52 perms / 5 roles, seeder, Gate override, 11 RBAC tests (36 total green) | `c64bc21` |
| 2026-12-04 | MiMo | Moved `PLAN.md` + `STATUS.md` into `agent/` folder (README kept at repo root), fixed path refs | `2daa87a` |
| 2026-12-04 | MiMo | **Phase 0 done**: Composer + Laravel 12 + DB + vite + tests green + Apache verified; notes updated | `61298b0` |
| 2026-12-04 | MiMo | Read requirement doc, wrote `PLAN.md` + `STATUS.md`, no code | `fb5de65` |
| 2026-12-04 | MiMo | Pushed `doc/` requirement documents | `79eb3d8` |
| 2026-12-04 | MiMo | Repo init + README | `2370d1e` |
