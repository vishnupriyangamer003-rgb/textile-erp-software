# STATUS.md — TASK BOARD & AI AGENT HANDOFF

> **Read this file first, every session. Rules in `PLAN.md` §0.**
> R5: the agent that stops **must** fill §"Where I stopped" + §"Next action" and commit.

---

## CURRENT STATE

| Field | Value |
|-------|-------|
| Phase | **2 — IN PROGRESS (owner approved with "start") · tasks 2.1–2.5 ✅, 2.6 next** |
| Code written | Phase 1 complete + audit trail + master schema + typed validation + variant engine + suppliers/customers masters (CRUD, soft delete, shared party UI, seeder) |
| Tests | **146 passed / 1,087 assertions**, Pint clean, `npm run build` green |
| Blockers | none |
| Last updated | 2026-12-04 |

## WHERE I STOPPED
**Phase 1 fully complete · Phase 2 approved by owner ("start") · tasks 2.1 → 2.5 done.**

- **Phase 1** (`c64bc21` 1.1 → `dd74e65` 1.4): Breeze auth + Spatie RBAC, textile UI design system,
  organisation masters with company scoping, route-derived authz matrix, `agent/TESTPLAN.md`.
- **2.1 audit trail** (`0ae97dc`): `audit_logs` + `AuditLogger` + global `AuditObserver` from
  `config/audit.auditable`; redaction, transactional, no timestamp noise. `AuditLogTest` (8).
- **2.2 master schema** (`68717b5`): 7 migrations `product_types → categories (tree) → products →
  product_attributes (8 types) → attribute_options → product_attribute_values → product_variants`;
  8 models + `CompanyScoped` trait; `combo_hash` per product, `sku`/`barcode` per company.
  `MasterSchemaTest` (11).
- **2.3 typed-attribute validation** (`8811af3`): `App\Support\Masters\TypedAttributeValidator` +
  `TypedValues` — 8 data types, required/unknown/inactive/company guards, `laravelRules()` mirror,
  strict ISO dates (no 2026-02-30 rollover). `TypedAttributeValidatorTest` (13).
- **2.4 variant engine** (`9ccd05c`): `App\Support\Masters\VariantEngine` (+ `VariantException`,
  `VariantSyncResult`) — axes = `is_variant` ∧ option-based ∧ active ∧ company's own; cartesian
  `combinations()`; `hash()` sha1 over ordered attrId=value; SKU = `PRODUCTCODE-OPT1-OPT2`
  (option `skuToken()` → explicit code or value slug); `sync()` is idempotent, runs in **one
  transaction** (a SKU collision rolls back half-generated sets) and *deactivates* stale combos —
  never deletes (inventory will reference them later). Friendly `VariantException` for
  duplicate combos/collisions instead of a QueryException 500. `VariantEngineTest` (14).
- **2.5 suppliers & customers** (this commit): spec `agent/phase-2.5-spec.md` executed in full.
  Migrations (`deleted_at` + `(company_id, deleted_at)` index), `SoftDeletes` on both models,
  shared `masters/partials/party-form` + `party-index` (driven by a `$party` config array),
  customer screens created, supplier `_form.blade.php` removed, sidebar "Masters" now links to
  `masters.suppliers.index`, `PartySeeder` (3+3 per active company, one inactive each, idempotent —
  verified by seeding a temp sqlite twice). Tests: `PartyMasterCases` trait with 15 cases used by
  `SupplierMasterTest` + `CustomerMasterTest` (30 tests), `AuthzMatrixTest` now walks **two**
  namespaces (organisation 25 routes / masters 12 routes, both pinned with their permission sets).
  **Suite: 146 passed / 1,087 assertions, Pint green, build green.**
- ⚠️ **Gotchas:** (1) Laravel caches the controller instance on the matched `Route` — resolve scope
  lazily. (2) Never index TEXT (MySQL 1071). (3) `new DateTime('2026-02-30')` rolls over — use
  `createFromFormat` + `getLastErrors()`. (4) A `hasMany` relation already pins the FK, so a
  "does this sku exist elsewhere?" check must query the model directly, not through the relation.
  (5) In a cartesian builder, don't use the axis id as the array key for every option — only the
  *combination* is keyed by axis id, intermediate option sets are lists. (6) `$model->fresh()`
  bypasses global scopes and still returns a **soft-deleted** row — assert trashing with a normal
  query, not `fresh()`/`is null`. (7) A soft-deleted party keeps its `(company_id, code)` unique
  slot forever by design; never add trashed-filtering to the party `Rule::unique`.

## NEXT ACTION (for whoever resumes)
1. Task **2.6 — masters UI screens**: product types, categories (tree), products, typed attributes
   and variants screens under `app/Http/Controllers/Masters/`, all gated
   `permission:masters.view|create|update|delete`, reusing the `masters/partials` + design-system
   components. Add the corresponding nav entries under Setup (the party tabs at
   `masters/_tabs.blade.php` are the place to extend for the new master tabs).
2. If 2.6 registers new `masters.*` routes, update the pinned counts in `AuthzMatrixTest`
   (`NAMESPACE_PINS` / `NAMESPACE_PERMISSIONS` — currently organisation 25, masters 12).
3. Then **2.7 phase-2 test matrix** + TESTPLAN §5 phase-2 rows.
4. After each task: tests green → Pint → one commit with this file updated (R3/R5), then next task.
5. Never re-run Phases 0/1 or tasks 2.1–2.5. Test command: `.\run-tests.ps1` · in-memory sqlite.
6. ⚠️ The `suppliers`/`customers` migrations were edited in place (soft deletes) while still
   uncommitted — the dev MariaDB needs an owner-supervised `php artisan migrate:fresh` before the
   app can be clicked through. Tests are unaffected (in-memory sqlite).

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
| 2.2 | 2 | Master schema: types/categories/products/attributes/values/variants | ✅ | 7 migrations, 8 models + `CompanyScoped` trait, audited, 11 schema tests (87 total green) |
| 2.3 | 2 | Typed-attribute validation service | ✅ | `TypedAttributeValidator` (8 types, required/unknown/inactive guards, `laravelRules()`, `TypedValues` result), 13 tests (100 total green) |
| 2.4 | 2 | Variant engine (auto-combine, duplicate combo, SKU/barcode per company) | ✅ | `VariantEngine` — cartesian combine, idempotent sync, deactivate-stale, txn-safe SKU collisions, 14 tests |
| 2.5 | 2 | Suppliers & customers masters | ✅ | soft deletes, shared `masters/partials/party-*` UI, customer screens, nav link, `PartySeeder`, 30 party tests + 2-namespace authz matrix |
| 2.6 | 2 | Masters UI screens + nav (`permission:masters.*`) | 🔄 next | product type/category/product/attribute screens (suppliers/customers done in 2.5) |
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
| 2026-12-04 | Buffy | **Phase 2 task 2.5**: suppliers & customers — soft deletes, shared party partials, customer screens, nav link, `PartySeeder`, `PartyMasterCases` + 2 suites, namespace-driven authz matrix, docs (146 tests green) | *(this commit)* |
| 2026-12-04 | MiMo | **Phase 2 task 2.4**: variant engine — cartesian combine, idempotent transactional sync, SKU tokens, deactivate-stale, 14 tests (114 total green) | `9ccd05c` |
| 2026-12-04 | MiMo | **Phase 2 task 2.3**: typed-attribute validator — 8 data types, guards, laravelRules mirror, 13 tests (100 total green) | `8811af3` |
| 2026-12-04 | MiMo | **Phase 2 task 2.2**: master schema — 7 migrations, 8 models, CompanyScoped trait, combo/SKU unique guards, 11 tests (87 total green) | `68717b5` |
| 2026-12-04 | MiMo | **Phase 2 task 2.1**: audit trail — `audit_logs` + `AuditLogger` + global observer + redaction + 8 tests (76 total green) | `0ae97dc` |
| 2026-12-04 | MiMo | **Phase 1 task 1.4**: route-derived authz matrix (9 tests), CSRF/session/theme checks, `agent/TESTPLAN.md`; Phase 1 complete (68 tests green) | `dd74e65` |
| 2026-12-04 | MiMo | **Phase 1 task 1.3**: org masters (4 CRUDs, company scoping middleware + switcher, scoped code uniqueness, delete guards, 15 tests, 59 total green) | `86715a0` |
| 2026-12-04 | MiMo | **Phase 1 task 1.2**: textile UI design system (theme tokens, shell, nav, components, 8 shell tests, 44 total green) | `94a8e6f` |
| 2026-12-04 | MiMo | **Phase 1 task 1.1**: Breeze + Spatie RBAC, 52 perms / 5 roles, seeder, Gate override, 11 RBAC tests (36 total green) | `c64bc21` |
| 2026-12-04 | MiMo | Moved `PLAN.md` + `STATUS.md` into `agent/` folder (README kept at repo root), fixed path refs | `2daa87a` |
| 2026-12-04 | MiMo | **Phase 0 done**: Composer + Laravel 12 + DB + vite + tests green + Apache verified; notes updated | `61298b0` |
| 2026-12-04 | MiMo | Read requirement doc, wrote `PLAN.md` + `STATUS.md`, no code | `fb5de65` |
| 2026-12-04 | MiMo | Pushed `doc/` requirement documents | `79eb3d8` |
| 2026-12-04 | MiMo | Repo init + README | `2370d1e` |
