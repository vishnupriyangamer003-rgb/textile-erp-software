# TEXTILE ERP — MASTER PLAN (Phase-wise)

> **Status:** PLAN v1.24 — Phases 0–6 DONE; **Phase 7 (Formula engine & BOM, M7)** is next.
> **Source of truth for scope:** `doc/Textile_ERP_System_Documentation.docx` / `.pdf`
> **Live task board / handoff log:** see `agent/STATUS.md` (both notes live in the `agent/` folder).

---

## 0. RULES OF ENGAGEMENT (binding for every AI agent + developer)

| # | Rule | How it is enforced |
|---|------|--------------------|
| R1 | **No change without owner permission.** | Never modify/delete an existing file until the owner says "approved". New files + `PLAN.md`/`STATUS.md` updates are allowed. Anything else = ask first. |
| R2 | **Test every logical detail.** | No task is "done" until its logical test cases pass (see §8 test matrix). Tests are written with the feature, not after. |
| R3 | **No repeated work.** | Check `STATUS.md` task board first. If a task is `DONE`, do not redo it. Never rebuild something that already exists — extend it. |
| R4 | **Full plan before work, always noted in the project.** | This file. Any scope change gets appended here as a dated `CHANGE` entry — never silently. |
| R5 | **Handoff continuity.** | The session that stops MUST update `STATUS.md` → "Where I stopped", "Next action", and commit it. The next agent resumes from there, nothing more. |
| R6 | **Advanced work.** | No throwaway/prototype code. Production patterns: services, form requests, policies, migrations, seeders, tests, indexed queries, UI polish. |

**Permission protocol:** agent proposes → owner replies `approved` / `reject` → agent executes. Only Phase 0 is pending approval now.

---

## 1. STACK (baseline from requirement doc §3.2)

| Layer | Choice | Local reality |
|-------|--------|---------------|
| PHP | 8.2 | ✅ `D:\xampp\php\php.exe` (8.2.12) — **not on PATH** |
| Framework | **Laravel 12** (v12.75.0) *(owner-approved deviation from 11 — only version compatible with installed PHP 8.2 stack, still current)* | ✅ installed in repo root |
| DB | MySQL 8 | ✅ `D:\xampp\mysql\bin\mysql.exe` — **not on PATH** |
| Frontend | Blade + **Tailwind 4 + Alpine** (owner decision v1.3 — no Bootstrap/jQuery/SCSS) | ✅ Node 24 / npm 11 |
| Tables | Modern server-side grid built on `.erp-table` classes (was "DataTables" — dropped by owner decision v1.3) | — |
| Charts | ApexCharts | — |
| Date/picker | flatpickr | — |
| PDF/Excel | DomPDF + Maatwebsite Excel | — |
| Auth | Laravel Breeze ( Blade ) + Spatie permissions | — |
| Tests | PHPUnit + Pest | — |

**UI direction (advanced textile look, desktop-first, responsive):**
custom SCSS design tokens, card-based dashboards, KPI tiles, sticky sidebar nav with
module grouping, drawer forms, status pills, timeline widgets for WIP/route progress,
dark+light theme toggle, skeleton loaders, toast notifications, empty states,
per-module accent colours (purchase = indigo, inventory = teal, production = amber,
sales = rose). No default Bootstrap blue look.

---

## 2. ARCHITECTURE

Modular monolith, single deployable Laravel app, one module = one namespace folder.

```
app/
  Domain/            # pure logic, framework-free: UnitConversion, FormulaEngine, StockLedger
  Services/          # use-cases: PostGrn, IssueMaterial, TransferStage, CompleteProduction
  Http/Controllers/  # thin: validate + call service + return view/JSON
  Models/, Policies/, Events/, Jobs/, Notifications/
resources/views/layouts, components, modules/{masters,inventory,purchase,...}
database/migrations, factories, seeders
tests/Unit (domain math)  tests/Feature (workflow + auth)  tests/Browser (UI sanity)
```

**Non-negotiable invariants (from doc §15):**
1. Stock ledger + balance update in one DB transaction; movements never edited/deleted silently.
2. No negative stock without an explicit authorised exception.
3. Unit conversion only across compatible dimensions (kg↔g ok, kg↔m reject).
4. Formula engine = restricted parser/AST — **never `eval()`**.
5. GRN destination allocations sum == accepted quantity.
6. Good output allocations sum == total good output.
7. Issued / returned / consumed / wastage / rejected quantities stay separate columns.
8. Department ≠ Stage ≠ Location — three separate dimensions, always.
9. Permission checked server-side on every sensitive action + audit log row.
10. Historical snapshots (formula version, BOM version, unit) retained on every transaction.

### 2.1 UX & Domain Clarity Standards (Easy-to-Understand, Avoid Indirect Confusion, Attach/Drop, Advanced Logic)

1. **Easy-to-Understand & Direct Flows (Avoid Indirect Confusion):**
   - Never hide cross-module side-effects, unit conversions, or balance changes behind silent/indirect behavior. Every workflow screen must show the **direct source → target link**, exact quantity equation (e.g., `received = accepted + rejected + held`, `available = on-hand − reserved`, `consumed = issued − returned − wastage`), and a plain-language preview before submit.
   - Keep **Department ≠ Stage ≠ Location** visually and structurally separate in all forms, tables, and filters—never mix or overload them in a single selector.
   - Dependent dropdowns (e.g., `Godown → Location`, `Product → Variant / Unit`, `Route → Stage`) must filter cleanly by parent scope and display clear empty-state guidance rather than stale or misleading options.
2. **Attach & Drop Support (Files & References):**
   - Provide a reusable **drag-and-drop + click-to-attach** upload component for supporting documents (quality certificates, defect photos, spec sheets, PO/GRN/dispatch attachments) with MIME/size validation, preview, and safe detach/audit logging—preventing orphaned files or silent overwrites.
3. **Advanced Logical Guards:**
   - Enforce strict server-side state-machine transition guards, row-level locking (`lockForUpdate`) on concurrent quantity mutations, idempotent posting/seeding, cycle/version checks, and full decimal reconciliation (`decimal(20,6)`), each verified with negative and edge-case logical tests.

---

## 3. MODULE MAP (13 modules)

| # | Module | Core entities (doc §14) |
|---|--------|--------------------------|
| M1 | Organisation & Access | companies, branches, departments, sections, employees, users, roles, permissions |
| M2 | Dynamic Masters | product_types, categories, products, attributes (+typed values), variants, suppliers, customers |
| M3 | Units & Packaging | unit_categories, units, unit_conversions, product_unit_settings, packaging, inventory_packages, package_movements |
| M4 | Central Inventory | godowns, locations, stock_balances, stock_movements, transfers, adjustments, reservations |
| M5 | Purchase & GRN | suppliers, purchase_orders(+items), goods_receipts(+items, allocations, packages) |
| M6 | Quality | quality_standards, inspections, inspection_results, hold/disposition |
| M7 | Formula Engine & BOM | formula_types, formulas(+versions), variables, conditions, tests, bom_headers(+versions, items) |
| M8 | Sales | customers, sales_orders(+items), sales_allocations, dispatches |
| M9 | Manufacturing | production_orders(+items, sales links), material_requirements, issues, returns, consumption, outputs, output_allocations |
| M10 | Routes & WIP | production_routes, route_stages, stage_assignments, stage_entries, stage_transfers, stage_balances, rejections |
| M11 | Reports & Dashboards | 10 report groups (doc §13.4) |
| M12 | Controls | approvals, audit_logs, attachments, notifications, document_sequences |
| M13 | Platform/UI | layout, design system, components, table/grid component, theme |

**Explicitly out of scope:** Accounts & Finance (no ledgers, GST, receivables/payables, P&L, payments).

---

## 4. PHASE PLAN

Each phase: **deliverables → screens → tests → DoD**. Nothing starts without owner `approved`.

### PHASE 0 — Environment & skeleton  ✅ DONE (2026-12-04)
- ✅ Composer 2.11.3 installed → `D:\xampp\php\composer.phar` + `D:\xampp\php\composer.bat`
- ✅ Laravel **12.75.0** skeleton in **repo root**, `.env` → MySQL `textile_erp` (utf8mb4), `APP_URL=http://localhost/vichu/textlieserp/public`
- ✅ Frontend deps installed (`npm install`, 0 vulns) + `npm run build` (vite 6.4.6) green
- ✅ Migrations ran on DB (users/cache/jobs); `run-tests.ps1` added; `php artisan test` + `pint --test` **green**
- ✅ Verified over Apache: `http://localhost/vichu/textlieserp/public/` → 200, `/up` → 200, assets resolve
- ⚠️ Note: DB server is **MariaDB 10.4.32** (XAMPP), not MySQL 8 — pdo_mysql compatible; owner informed.
- ⚠️ Note: `.env APP_URL` includes `/public`, so `phpunit.xml` overrides `APP_URL=http://localhost` in the test env (otherwise every `/` request 404s). Do not delete that line.

### PHASE 1 — Platform shell + Auth + RBAC + UI design system  ✅ DONE (2026-12-04)
- Breeze login, roles (Admin/Manager/Operator/Viewer), permissions seeded per M1.
- Layout: sidebar, topbar, theme toggle, breadcrumbs, toasts, form components, table/grid blade, KPI card. *(DataTables name dropped — owner decision v1.3: Tailwind only.)*
- Company/branch/department/section masters + company scoping middleware.
- **Tests:** login/authz matrix (every permission has allow+deny test), session/CSRF, theme persists.
- **DoD:** role-restricted navigation, no route reachable without its permission.

### PHASE 2 — Dynamic masters (M2) + audit trail base  ✅ DONE (2026-12-05)
- Product Type → Category → Product → Attributes (typed: text/number/decimal/dropdown/multiselect/bool/date/measurement) → Variants (auto-combine + duplicate check) → SKU/barcode uniqueness scope.
- Suppliers, customers. Audit log service (before/after) wired globally.
- **Tests:** duplicate variant combo rejected, typed attribute validation, SKU uniqueness per company, deactivate vs delete rules.

### PHASE 3 — Units & packaging (M3) — *the hardest domain core* ✅ DONE (2026-12-05, PLAN v1.13)
- Unit categories/units/conversions with dimension guard; product-specific conversions.
- Package model: standard vs variable qty, roll/bale/cone/bag; split, partial issue, transfer, offcut → new package, lineage.
- **Tests (logical):** kg↔g, m↔cm, m²↔ft² ok; kg↔m rejected; product-specific override works; conversion precision/rounding; variable roll 45.5 m partial issue → remaining correct; package sum == aggregate balance; lineage integrity after split/transfer.

### PHASE 4 — Inventory ledger core (M4) — *single posting service* ✅ DONE (4.1 ✅ 4.2 ✅ 4.3 ✅ 4.4 ✅)
- `StockPostingService`: one transaction = movements + balances; movement types (inward/outward/transfer/correction/reservation); location hierarchy.
- Transfers (godown/location/department/stage), adjustments with reason, reservations.
- **Tests:** atomicity (forced exception rolls back both), negative-stock blocked, transfer reconciles both sides, concurrent double-issue doesn't oversell, posted rows immutable (update/delete forbidden), balance == sum(ledger) invariant check.

### PHASE 5 — Purchase & GRN (M5) ✅ DONE (5.1 ✅ 5.2 ✅ 5.3 ✅ 5.4 ✅ 5.5 ✅)
- PO (mixed item classes, line validation, approval), GRN with received/accepted/rejected/pending, **auto destination suggestion + authorised override + split allocation**, quality hold.
- **Tests:** allocation sum == accepted qty (over-allocation rejected), partial receipt vs PO pending math, override permission + audit row, quality-held qty not issuable.

### PHASE 6 — Quality (M6) ✅ DONE (6.1 ✅ 6.2 ✅ 6.3 ✅ 6.4 ✅ 6.5 ✅ 6.6 ✅)
- Configurable criteria by product type/item/receipt, measured results, pass/fail, hold → release/rework/reject disposition.
- **Clarity & Attach/Drop:** Direct GRN/lot → Inspection → Disposition link with explicit `held = released + reworked + rejected` preview, scoped godown/location release dropdowns, and drag-and-drop test certificates / defect photo attachments.
- **Tests:** held stock invisible to available qty; disposition required to release; concurrent disposition locked (`lockForUpdate`); rework loop doesn't double-count; attachment MIME/size & detach audit enforced.

### PHASE 7 — Formula engine & BOM (M7) — *NEXT*
- Restricted tokenizer → parser → AST evaluator (numbers, vars, + - * / % ^, parens, approved functions, IF/ELSE), unit-aware inputs, wastage/min/max, rounding, preview, versioning + approval + effective dates, formula test-cases runner.
- BOM: versions, multi-level, formula-linked items, substitutions; scoped product/variant/unit dropdowns and attach/drop spec sheets.
- **Tests:** doc §9.4 examples → 1890 m, 10 kg, 27 kg exact; division by zero, unknown var, unsafe input (`eval`, `system(`) rejected; incompatible unit input rejected; version snapshot stored; cyclic BOM detected; invalid version rejected at production.

### PHASE 8 — Sales (M8)
- SO entry with unit conversion + availability check, allocation/reservation (including Phase 4 Reservations UI), production requirement when short, dispatch recording.
- **Clarity & Attach/Drop:** Plain-language availability preview (`available = on-hand − reserved`), direct SO → Reservation/Production → Dispatch links, scoped godown/location/package dropdowns, and attach/drop customer PO/dispatch docs.
- **Tests:** over-allocation blocked, available = on-hand − reserved, dispatch reduces FG via `StockPostingService`, linkage to production order, concurrent reservation/dispatch locked.

### PHASE 9 — Manufacturing (M9)
- Order-based + stock-based methods, lifecycle (requirement → reserve/issue → progress → output), material issue/return/consumption/wastage, **excess output**: 1000 ordered / 1200 good → 1000 allocated + 200 balance stock.
- **Clarity & Attach/Drop:** Direct Sales Order / Stock → Production Order → Issue/Return/Output links, explicit `consumed = issued − returned − wastage` & `output = allocated + balance` previews, separate Department/Stage/Location selectors, and attach/drop job-card/spec files.
- **Tests:** issued−returned−wastage==consumed identity; excess output allocation sum; method restrictions per department; completion requires all stages.

### PHASE 10 — Routes & WIP (M10)
- Configurable routes/stages/departments, stage inward/outward/transfer/return/reject, partial qty moves, stage & department balance summaries reconciling to ledger, route change behaviour for active orders.
- **Clarity & Attach/Drop:** Separate Route/Stage, Department, and Location dropdowns (no mixed selector), direct stage-to-stage move preview, and attach/drop stage inspection/rework notes.
- **Tests:** over-transfer blocked; dept+stage+location dimensions tracked separately; stage balance == ledger by stage; rework/scrap separate from good WIP; route change doesn't orphan in-flight orders.

### PHASE 11 — Reports, dashboards, approvals, notifications (M11/M12)
- 10 report groups + 5 KPI dashboards, server-side grids (`.erp-table`), PDF/Excel export in queue, approval workflows, notifications, document sequences, and centralized `attachments` management (drag-and-drop + safe detach/restore).
- **Tests:** report numbers reconcile against ledger fixtures; export job idempotency; approval permission matrix; attachment access scoped by company + permission.

### PHASE 12 — Hardening & UAT
- Security pass (authz on every endpoint, mass-assignment, file upload/attach-drop, CSRF, rate limits), performance (indexes, EXPLAIN on hot queries), backup/restore runbook, browser smoke tests, full manual UAT against `doc/*` §15 business rules and §2.1 UX clarity checks.
- **DoD:** 100% of §8 test matrix passing, zero open critical bugs, README + runbook updated (with permission).

---

## 5. DATABASE STRATEGY
- Incremental migrations per phase; soft-delete only on masters (never on ledger rows).
- Money-free (finance excluded) but decimal(20,6) for quantities; timestamps everywhere; `company_id` + `branch_id` scoping columns from day 1.
- Seeders: roles/permissions, unit catalogue (weight/length/area/volume/count/textile/packaging), demo masters for UI testing.
- Named indexes on: product code, SKU, barcode, document no., date + location dims.

## 6. BRANCH / GIT WORKFLOW
1. Phase branch `phase/N-name` off `main` (or straight on `main` for single dev — owner choice).
2. One commit per completed task: `feat(M3): ...` / `test(M3): ...` / `docs: ...` → push.
3. **Update `STATUS.md` in the same commit** — task board + "where I stopped" + next action (R5).
4. Never force-push; never rewrite pushed history.

## 7. FILE MAP (project notes — everything below lives in `agent/`, `README.md` stays at repo root)
| File | Purpose |
|------|---------|
| `agent/PLAN.md` | this master plan (append-only changes) |
| `agent/STATUS.md` | live task board, session log, handoff point |
| `agent/TESTPLAN.md` | full logical test matrix + manual UAT checklist *(created with Phase 1)* |
| `agent/RUNBOOK.md` | install/run/backup/deploy steps *(Phase 12)* |
| `doc/*` | client requirement documents (read-only source) |

---

## 8. LOGICAL TEST MATRIX (summary — full list in `TESTPLAN.md`)

| Domain | Must-pass logical assertions |
|--------|------------------------------|
| Auth | unauthenticated → redirect; denied permission → 403; company scope isolation |
| Masters | no duplicate variant combo; SKU/barcode unique in scope; typed attribute validation; no hard delete of transacted product |
| Units | compatible conversion ok; incompatible rejected; precision/rounding; product-specific override; base-unit change blocked after transactions |
| Packages | variable qty accurate after partial issue; split/merge/offcut lineage; Σ packages = Σ balance |
| Inventory | ledger+balance atomic; no negative stock; transfer reconcile; immutability; concurrent posting safe; balance ≡ Σ ledger |
| GRN | Σ allocations = accepted; partial vs PO pending; override needs permission+audit; hold qty not available |
| Quality | hold blocks issue; disposition gates release |
| Formula | 1890 / 10 / 27 kg examples; unsafe input rejected; unit mismatch rejected; version snapshot retained |
| BOM | version+effective date valid; cycle detection; substitution resolution |
| Sales | availability = on-hand − reserved; over-allocation blocked; dispatch reduces FG |
| Production | excess output split; consumption identity; completion gate; issue/return trace to source ref |
| WIP | no over-transfer; dept/stage/location distinct; stage balance ≡ ledger; rework/scrap separate |
| Reports | every report reconciles with ledger fixture |
| UI | every list paginated+searchable; every form has validation msgs + empty state |

---

## 9. DECISIONS — all answered by owner 2026-12-04 ✅

1. ✅ **Composer install** → done (2.11.3).
2. ✅ Project layout → Laravel in **repo root** (docs stay alongside in `doc/`).
3. ✅ Auth starter → **Breeze + Blade** (Phase 1).
4. ✅ Git → work **directly on `main`**, one commit per finished task, `STATUS.md` updated in the same commit.
5. ✅ Multi-company → **shared database with `company_id`/`branch_id` scoping** (doc §17 item 1).
6. ✅ Queue driver → **database**.
7. ✅ `.vscode/` → committed (it is tracked).
8. ✅ Serving → Apache/XAMPP at `http://localhost/vichu/textlieserp/public/` (no vhost needed).

---

## 10. CHANGE LOG (append only)
- `2026-12-04` PLAN v1.0 created from `doc/Textile_ERP_System_Documentation.docx` v1.0 (20 Nov 2026). No code written. Phase 0 pending approval.
- `2026-12-04` PLAN v1.1 — Phase 0 executed and PASSED. Framework resolved to **Laravel 12.75.0** (was "Laravel 11"): no functional scope change. All §9 decisions answered. `phpunit.xml` gained `<env name="APP_URL" value="http://localhost"/>` (test-only override, required because `.env APP_URL` carries the `/public` sub-path). Serving URL corrected to `http://localhost/vichu/textlieserp/public/`.
- `2026-12-04` PLAN v1.2 — Owner said **"start"** = Phase 1 approved (R1 satisfied). Task 1.1 delivered: Breeze 2.4.2 (Blade), spatie/laravel-permission 6.25.0 (PHP 8.2 max version), 52 permissions across 15 modules, 5 roles (viewer/operator/manager/admin/super-admin), `Gate::before` super-admin override, idempotent `RolePermissionSeeder`, `tests/Feature/RbacTest.php`. **Tests now run on in-memory sqlite** (phpunit.xml) so `RefreshDatabase` can never wipe the dev MySQL database — this is a standing rule.
- `2026-12-04` PLAN v1.3 — **UI stack decision (owner)**: §1 originally proposed Bootstrap 5 + jQuery + DataTables; owner chose **"Tailwind only + modern grid"** instead (Breeze's Tailwind 4 + Alpine kept, no jQuery/DataTables — big lists will use a modern Blade table built from the design system's `.erp-table` classes). Task 1.2 delivered the design system: theme tokens (`tailwind.config.js` + CSS vars, light/dark), component classes in `resources/css/app.css`, `AppLayout` shell (sidebar/topbar/toasts), `config/navigation.php` (permission-filtered nav), `<x-icon|page-header|kpi|card|empty>` components, `ShellTest` (8 tests).
- `2026-12-04` PLAN v1.4 — Task 1.3 delivered (organisation masters). Design decisions: hierarchy is **Company → Branch → Department → Section** (each child FK'd to parent *and* carries `company_id` for scoping); codes are uppercase and unique **per company**, not globally; a record can only be *deleted* while empty, otherwise **deactivate** (PLAN "deactivate vs delete rules"); `SetCurrentCompany` middleware resolves the active scope (session → user's company → first active company) and is appended to the whole `web` group; cross-company record URLs return **403**. Permission gating moved from controller constructors to **route groups** (`permission:organisation.view|create|update|delete`) because Laravel 12's base controller no longer provides `$this->middleware()`.
- `2026-12-04` PLAN v1.5 — Task 1.4 delivered: **route-derived authz matrix** (`AuthzMatrixTest`) instead of a hand-written permission list — it reads `permission:` middleware off every registered route and asserts guest/deny/allow per role, so future modules are covered automatically the moment their routes exist; pinned route count + permission set prevents silent shrinkage. `agent/TESTPLAN.md` created as the living test document (PLAN §8). **Phase 1 complete: 68 tests / 621 assertions, Pint clean, build green.** Next gate: owner approval for Phase 2 (R1).
- `2026-12-04` PLAN v1.6 — Owner said **"start"** = Phase 2 approved (R1). Task 2.1 audit trail: `audit_logs` stores JSON `before`/`after`/`changed` plus actor (user_id), company, IP, user agent and URL; `AuditObserver` is attached globally from `AppServiceProvider` for every class listed in `config/audit.auditable` (with morph aliases in `config/audit.morph_map`) — **adding a model to that config is all it takes to audit it**. Timestamp-only saves are skipped, sensitive keys redacted via `config/audit.redact`, and audit rows share the model's DB transaction (rollback removes both). Also: `CurrentCompany` now has an explicit `none()` default binding — resolving it outside a request would otherwise auto-instantiate an empty `Company` model.
- `2026-12-04` PLAN v1.7 — Task 2.2 delivered: dynamic-master schema. Hierarchy `product_types → categories (self-referencing tree via parent_id, path() breadcrumb) → products → product_variants`; attributes are typed (`product_attributes.data_type` ∈ 8 types) with `attribute_options` for dropdown/multiselect; `product_attribute_values` stores canonical `value` text plus a `value_num` mirror for numeric types (index deliberately NOT on the TEXT `value` column — MySQL 1071 key-length cap). Variant identity = `combination` JSON + `combo_hash` unique per product; `sku`/`barcode` unique **per company**. Shared `CompanyScoped` trait provides `forCompany()` (null scope matches nothing) and `active()`. `AuthzMatrixTest` route-count pin will need updating once `masters.*` routes are registered (task 2.6).
- `2026-12-04` PLAN v1.8 — Task 2.3 delivered: `TypedAttributeValidator` is the single authority for the 8 attribute data types (rules table documented in the class docblock); `TypedValues` carries errors-by-code and normalized-by-attribute-id. Two date gotchas: `new DateTime('2026-02-30')` silently rolls into March — the ISO path uses `createFromFormat('!Y-m-d')` + `getLastErrors()` to refuse impossible dates. `laravelRules()` gives FormRequests a mirror rule set (`required`/`nullable` + type rule + `Rule::in(options)` for dropdowns). Cross-cutting guards: required, unknown code, inactive attribute, other-company attributes. **100 tests / 721 assertions green.**
- `2026-12-04` PLAN v1.9 — Task 2.4 delivered: `VariantEngine` (app/Support/Masters). Axes = attributes that are `is_variant` AND `data_type ∈ {dropdown,multiselect}` AND active AND belong to the product's company; an axis without options (or no axes) ⇒ zero combinations ⇒ existing variants deactivated. `sync()` is idempotent (combo_hash lookup, no-op when nothing changed), runs inside a **DB transaction** so a SKU collision cannot leave a half-generated set, and *deactivates* stale combos instead of deleting them (downstream stock references). SKU = product code + option `skuToken()` (explicit option code wins, else value slug), unique per company; both collision types raise `VariantException` with a user-actionable message. Gotchas recorded: relation-scoped queries hide cross-product SKU clashes (query the model, not the relation); cartesian builder keys must be axis ids on the final combination only. **114 tests / 766 assertions green.**
- `2026-12-04` PLAN v1.10 — Task 2.5 delivered (**spec: `agent/phase-2.5-spec.md`**, owner said "start"). Suppliers & customers are complete: per-company unique uppercase `code`, contact + address fields, `tax_number`, supplier-only `payment_terms`, `is_active`. Decisions: **soft deletes on both tables** (`deleted_at`; the composite `unique(company_id, code)` index is deliberately *not* weakened, so a trashed party's code stays reserved forever — the FormRequest `Rule::unique` therefore must never be filtered to non-trashed rows); delete guard (`hasChildren()`) stays a lazy `class_exists(PurchaseOrder/SalesOrder)` check and is **inert until M5/M8**, pinned by a test instead of stubbed models; **no trash/restore UI** (restore is a Phase 11 audit-log action at the earliest). UI: one `masters/partials/party-form` + one `party-index` partial driven by a `$party` config array, so suppliers and customers share markup and only labels/routes/`showPaymentTerms` differ; supplier `_form.blade.php` deleted. Sidebar "Masters" is now a real link to `masters.suppliers.index` (was a Phase 2 roadmap card). `PartySeeder` seeds 3 suppliers + 3 customers per active company (one inactive each), idempotent via `updateOrCreate`. Tests: `PartyMasterCases` trait + `SupplierMasterTest` / `CustomerMasterTest` prove the same 15 rules per model (30 tests), and `AuthzMatrixTest` is now namespace-driven covering **organisation (25 routes) + masters (12 routes)** with both pins and both permission sets asserted. Gotchas: (1) `$model->fresh()` bypasses global scopes and still returns a trashed row — assert soft deletion with a normal query; (2) the two new migrations were edited in place while still uncommitted, so the dev MariaDB needs an owner-supervised `migrate:fresh` — the test suite is unaffected (in-memory sqlite). **146 tests / 1,087 assertions green, Pint clean, `npm run build` green.**
- `2026-12-04` PLAN v1.11 — Task 2.6 delivered (owner approved implementation plan). Dynamic Masters UI + controllers + FormRequests + routes completed across Product Types, Categories (tree breadcrumbs via `Category::pathMapForCompany()` + iterative `descendantIds()` cycle guard + product-type lock when children exist), Typed Attributes (`Value | CODE` option token syntax in `options_text`, type-change lock once values exist, safe empty-option cleanup), Products (Alpine type→category filtering, dynamic `is_filterable` attribute filters on index, typed attribute inputs for all 8 types, inactive historical value preservation on update), and Variants (both `VariantEngine::sync()` button and inline SKU/barcode/name/active editing + manual variant creation with `combo_hash` duplicate protection via `ProductVariantRequest`). Navigation tabs extended to all 6 masters, sidebar `Masters` points to `masters.products.index` with namespace active highlighting (`active => 'masters.*'`), dashboard marks Phase 2 done, and idempotent `MasterSeeder` seeds textile product types, category tree, all 8 attribute types, products, and synced variants. `AuthzMatrixTest` updated for all 39 `masters.*` routes. **146 tests / 1,407 assertions green, Pint clean, `npm run build` green.**
- `2026-12-05` PLAN v1.12 — **Phase 2 COMPLETE** (owner: "start next phase"). Task 2.7 test matrix delivered (`ProductTypeMasterTest` 5, `CategoryMasterTest` 4, `ProductAttributeMasterTest` 4, `ProductMasterTest` 6, `MasterSeederTest` 1 = 20 new tests) and the pending cross-company `authorize()` guards on all 5 masters FormRequests committed (`6f74c7a`) — a FormRequest sees *bound* route models, so a foreign-company record under a local parent is **403** while a same-company record belonging to a different parent is **404**; both asserted distinctly. `package.json` gained `"name": "textile-erp-software"` (npm was rewriting `package-lock.json` with the folder name). Environment: project folder moved `vichu\textlieserp` → `mywork\textlieserp`, so `.env APP_URL` = `http://localhost/mywork/textlieserp/public` (the old `/vichu/` path 404s); dev root login `root`/`vishnu006` (`ROOT_PASSWORD` in `.env`). **Owner approved Phase 3 (Units & Packaging, M3) in full** — tasks 3.1–3.5 in `STATUS.md`. **Suite: 168 tests / 1,582 assertions, Pint clean, build green.**
- `2026-12-05` PLAN v1.13 — **Phase 3 COMPLETE (3.1 → 3.5), owner pre-approved the whole phase.** Decisions locked in: (1) the unit **catalogue/units/conversions are GLOBAL** (no `company_id` anywhere in `unit_categories`/`units`/`unit_conversions` — conversions must never differ per tenant); product-specific unit roles (`product_unit_settings`) and overrides (`product_unit_conversions`) *are* company-scoped. (2) A conversion exists only where an explicit `unit_conversions` row exists ("relationship defined" proof), within one category, `factor = base_src / base_tgt`, denier base stored as `0.11111111`; the **packaging category gets zero pairs** and `product_unit_conversions` is the only kg↔m-style escape hatch. (3) `Blueprint::check()` is unavailable in this framework build — DB CHECKs dropped, package non-negativity lives in `PackageService` + tests. (4) `PackageMovement` is deliberately absent from `config/audit.php` (the movement journal *is* the immutable record; the table has no `updated_at`). (5) Routes: two URI prefixes with **two route-name namespaces** (`/units` → `units.*` 8 routes, `/packages` → `packages.*` 10 routes) both declaring `units.view|create|update|delete` abilities — a single-module pin pair in `AuthzMatrixTest` (`NAMESPACE_PINS` units 8 / packages 10); the earlier plan of one shared `units.` namespace had to be split because `Route::prefix()->name()` plus per-route `->name()` concatenates (`packages.packages.index`). (6) `PackageRequest::authorize()` returns `true` — the route is already `permission:units.create`-gated and company scoping is done by `exists()` rules, so a null active company simply fails validation instead of 403ing the matrix. Tasks: **3.1** `feadde4` (5 migrations, 5 models, `UnitCatalogueSeeder` 9/29/52, 17 tests — short index names `puc_*` because MySQL caps identifiers at 64 chars), **3.2** `5a16ff1` (`UnitConverter` + `UnitConversionException`, 16 tests), **3.3** `f7f30c5` (`inventory_packages`, append-only `package_movements`, `PackageService` 11 ops, `PackageException`, 22 tests), **3.4** `d9d919d` (controllers + 3 FormRequests + 18 routes + views under `resources/views/{units,packages}` + 2 sidebar entries + re-pinned matrix + 25 UI tests). Close (3.5): `migrate:fresh --seed` ran **twice** idempotently (9 categories / 29 units / 52 conversions re-seeded), Apache smoke as `root` returned 200 for `/units` (catalogue + search + relationship editor), `/units/create`, `/packages`, `/packages/create`, `TESTPLAN.md` §4/§5 Phase 3 rows ✅. **Suite: 248 tests / 2,125 assertions (+80), Pint clean, `npm run build` green.** Next gate: Phase 4 (inventory ledger core) — owner approval.
- `2026-12-05` PLAN v1.14 — **Demo data with the migrations (owner request: "while running the migration, make the data understandable").** New `Database\Seeders\DemoDataSeeder` turns the abstract Phase 3 schema into a readable story: 3 product unit roles (fabric metres everywhere; yarn bought/stocked/sold in kg but *produced in cones* — the doc §6.1 "different unit per role" case), 3 product-specific conversions (1 roll of POP1 ≈ 45 m, 1 bale of COM40 = 25 kg — the documented kg↔m escape hatch), and 4 package stories covering **10 of the 11 movement types** (receipt → partial issue → return → offcut → relabel → close; split → merge; standard bale issue; reject for water damage): 7 packages, 18 append-only journal rows, every journal reconciling, Σ poplin available = 83.25 m; only `transfer` waits for Phase 4 (godown/location FKs). `DatabaseSeeder` calls it last (journal attributed to `root`). A local-only `CommandFinished` hook in `AppServiceProvider` seeds after `migrate`/`migrate:fresh`/`migrate:refresh` (full `DatabaseSeeder` on an empty database, `DemoDataSeeder` only otherwise) and echoes the summary — so plain `php artisan migrate` now ends with understandable data; it is guarded by `runningUnitTests()` + `isLocal()` and never runs on `migrate:rollback`. Two gotchas recorded: (1) **seeders run with mass assignment unguarded** (`Model::unguarded()` wraps `Seeder::run()`), so `PackageService::split()` specs' non-column key `quantity` reached the INSERT and blew up (silently dropped in guarded tests) — the service now strips it explicitly; (2) `migrate:fresh`/`refresh` do **not** dispatch their nested `migrate`'s `CommandFinished`, so the hook must match the top-level command names. 8 new tests (`tests/Feature/Seeding/DemoDataSeederTest.php`). **Suite: 256 tests / 2,176 assertions, Pint clean, build green.**
- `2026-12-05` PLAN v1.15 — **Phase 4 started (inventory ledger core), task 4.1 delivered** under the active session goal *"complete all phases"* (treated as the Phase 4+ approval that R1 normally demands from the owner — recorded here so the override is explicit). New schema: `godowns` + `locations` (company-scoped address hierarchy — the `godown_id`/`location_id` placeholder columns in `inventory_packages` finally get their real FKs), `stock_balances` (one derived row per company/product/variant/godown/location, unique `sb_address_unique`) and `stock_movements` (the **append-only ledger**: signed `quantity`, `balance_before/after`, `related_movement_id` for the transfer's second leg, RESTRICT godown FK, no `updated_at`, and `StockMovement::booted()` throws `LogicException` on any update/delete — the ledger is immutable, corrections are new rows). Models: `Godown`, `Location`, `StockBalance` (read-only helper `available()`), `StockMovement` (+ `ON_HAND_TYPES`/`RESERVED_TYPES` constants). Domain service: **`App\Support\Inventory\StockPostingService`** — the *single* writer of stock: `post()`/`receive()`/`issue()`/`reserve()`/`release()` for single-row types and `transfer()` for two linked rows (both sides locked in deterministic order, so opposite transfers can't deadlock); every write runs in ONE `DB::transaction()` that locks the balance row (`lockForUpdate`) and updates ledger + balance together; capacity guards refuse over-issue (on-hand **and** available−reserved), over-reservation (reserved ≤ on-hand) and corrections without a reason or with a zero delta; `violations()`/`assertInvariants()` recompute every balance from the ledger (quantity ≡ Σ on-hand rows, reserved ≡ Σ reservation rows) and throw a readable `InventoryException` on the first mismatch. 15 tests (`tests/Feature/Inventory/StockPostingServiceTest`) covering the exact §8 matrix: forced-exception rollback, negative-stock refusal with nothing written, double-issue cannot oversell, reserved stock unissuable, transfer = 2 linked rows reconciling both sides, immutability, correction rules, hand-edited-balance detection, company scoping. **Suite: 271 tests / 2,223 assertions, Pint clean.** Next: 4.2 godown/location UI + `inventory` nav + authz pin.
- `2026-12-05` PLAN v1.16 — **Phase 4 task 4.2: the stock ADDRESS master.** `GodownController` + two FormRequests behind `/inventory/godowns` in a new **`inventory.` route namespace (9 routes)**: `godowns.index` (`inventory.view`), `godowns.create/store/locations.store` (`inventory.create`), `godowns.edit/update/locations.update` (`inventory.update`) and — because `RolePermissionSeeder` has no `inventory.delete` — `godowns.destroy/locations.destroy` under **`inventory.adjust`** (removing an address IS an adjustment). Rules mirrored from the other masters: uppercase code, `Rule::unique` scoped by company for godowns and by **godown** for locations (rack codes legitimately repeat across stores), `GodownRequest::authorize()`/`LocationRequest::authorize()` 403 a foreign tenant before validation, and the controller 403s `edit`/`update`/`destroy` by hand (`abort_unless(... 403)`), so a cross-company id is never silently touched. Delete guards: a godown/location with `stock_balances` or `stock_movements` rows refuses deletion with an actionable message (*"…already has stock history (n balance(s), m movement(s)) — deactivate it instead"*) instead of letting the RESTRICT FK 500. Views `resources/views/inventory/godowns/{index,create,edit,_form}` — the index lists companies' godowns with an inline per-godown location manager (add form + rows whose code/name inputs bind to a `form="lf-{id}"` element per gotcha (8), never wrapping `<tr>`). Nav: the "Inventory" placeholder under Operations became a live link (`inventory.godowns.index`, `inventory.view`). **`AuthzMatrixTest` extended the documented way** — `NAMESPACE_PINS['inventory'] = 9`, `NAMESPACE_PERMISSIONS['inventory'] = [adjust, create, update, view]`, `{godown}`/`{location}` placeholders seeded in `setUp` — so the whole route set is now exercised guest/role-wise automatically. 12 tests (`tests/Feature/Inventory/GodownUiTest.php`) incl. scoped uniqueness (same code in two companies kept, duplicate rejected), delete-guard behaviour and the role gate. Apache smoke: `/inventory/godowns` + `/inventory/godowns/create` **200** as `root`. **Suite: 283 tests / 2,397 assertions, Pint clean.** Next: 4.3 stock enquiry + package-transfer wiring.
- `2026-12-05` PLAN v1.17 — **Phase 4 task 4.3: reading the ledger + posting to it.** `StockController` adds `/inventory/stock` (balances per address — product/variant/godown/location × on-hand/reserved/available, company-scoped, searchable, godown filter) and `/inventory/movements` (the append-only journal, newest first, type + product filters, showing signed quantity and *balance before → after* with the posting user) under `inventory.view`, plus the correction screen `/inventory/adjustments/{create,store}` under `inventory.adjust`: a **signed delta with a mandatory reason** posted through `StockPostingService::post(TYPE_CORRECTION)` — the controller never touches a balance row, and a correction that would push stock below zero is refused with a flash message (nothing written). `PackageController::transfer` (new `POST packages/{package}/transfer`, `units.update`, `packages` pin 10 → **11**) wires the package journal's `godown_id`/`location_id` placeholders to reality: **ONE `DB::transaction` writes the stock ledger first (two linked `transfer` rows when the package already has an address, one `inward` on first addressing — a package that was never located enters the ledger exactly once) and the package journal entry second**, so a refused ledger transfer rolls the journal entry back too (asserted by a test that drains the address's balance first). Guards: non-open package, unknown/foreign godown, location belonging to another godown, "already at that address", zero-quantity package — each a flash, never a 500. `packages.show` gained a transfer form (godown + location selects with per-godown bins). Views `inventory/{stock,movements,adjustments/create}`; nav grows "Stock enquiry" (live), "Stock adjustments" (live) and a truthful Phase 4 "Reservations" placeholder (reservation UI ships with Sales in Phase 8) so the roadmap-badge test still holds. `AuthzMatrixTest` pins updated: **inventory 13, packages 11**. 16 new tests (`StockUiTest` 10, `PackageTransferTest` 6) incl. cross-company isolation of balances *and* journal, rollback-on-refusal, and the adjust-only role gate. **Suite: 299 tests / 2,551 assertions, Pint clean.** Next: 4.4 Phase 4 close.
- `2026-12-05` PLAN v1.18 — **Phase 4 COMPLETE (4.1 → 4.4).** Task 4.4 closes the phase: the package-move pair of writes (stock ledger first — `receive` on first addressing, two linked `transfer` legs otherwise — then the package journal entry, all in ONE `DB::transaction`) moves out of `PackageController::transfer` into **`App\Support\Inventory\PackageStockBridge::address()`** so the screen and the demo seeder can never tell two different truths. `DemoDataSeeder` gains the doc §7 stock story: godowns MAIN (bins A-01, A-02) and DYE (bin B-01) upserted by code; then — only while `stock_movements` is empty, because the ledger is append-only — open bale B-0001 gets its first address (inward + the package journal's `transfer` row, so **all 11 package movement types** now appear in the demo journal) and Cotton Poplin runs receipt GRN-204 91 m → issue SO-114 30 m → transfer DYE-07 45.5 m → −0.5 m correction with a reason: 6 ledger rows, 3 balances, 0 invariant violations. `DemoDataSeederTest` +1 test (addresses, first addressing, 4 ledger types, invariants, reasoned correction) and its idempotency test now also counts godowns/locations/stock rows. `migrate:fresh --seed` ran twice with identical output and a third re-seed added nothing; Apache smoke as `root` returned 200 for `/dashboard`, `/inventory/godowns`, `/inventory/stock`, `/inventory/movements`, `/inventory/adjustments/create`, `/packages`. Reservations UI stays with Sales (Phase 8). **Suite: 300 tests / 2,564 assertions, Pint clean.** Next: Phase 5 (Purchase & GRN).
- `2026-12-05` PLAN v1.19 — **Phase 5 COMPLETE (5.1 → 5.5, owner approved Option A).** Delivered Purchase & GRN (M5) strictly quantity-only (zero finance/pricing/tax columns): (1) **5.1** 7 migrations (`purchase_orders`, `purchase_order_items`, `goods_receipts`, `goods_receipt_items`, `goods_receipt_allocations`, `goods_receipt_packages`, `products.default_godown_id`/`default_location_id`) with MariaDB-safe `< 64`-char index names, `decimal(20,6)` quantities, `restrictOnDelete()` on transactional FKs, `nullOnDelete()` on nullable branch/suggestion/default FKs; 6 new `CompanyScoped` models (`PurchaseOrder` with `SoftDeletes`, `PurchaseOrderItem` with canonical 7 `CLASSIFICATIONS` & `pendingQuantity()`, `GoodsReceipt`, `GoodsReceiptItem`, `GoodsReceiptAllocation`, `GoodsReceiptPackage`); all 6 registered in `config/audit.php`; active `Supplier::hasChildren()` + controller delete guards on `ProductController`, `GodownController`, and `UnitController`. (2) **5.2** `PurchaseException`, `DestinationSuggestionService` (`po_line_target` → `product_default` → `classification_default` [`stage_material` → `DYE`, else `MAIN`] → `company_fallback` → `none`, plus exact `isOverride()` refinement vs override rule), and `PurchaseOrderService` (`resolveStockUnit()` with packaging/unit-drift guards, `create`, `update`, `submit`, `approve`, `close`, `cancel` blocked once GRNs exist, `refreshReceiptProgress()`). (3) **5.3** `GoodsReceiptService` (`createDraft`, `post` locking header + PO items inside `DB::transaction()`, disjoint `received == accepted + rejected + held`, split conversion rounding reconciliation, `purchase.approve` + non-empty `override_reason` + `AuditLog('destination_overridden')`, `PackageService::create()` with `godown_id`/`location_id` set from birth + `StockPostingService::receive()` per package + loose remainder, `held_quantity` & `rejected_quantity` isolated from ledger, `heldStockTotal()`). (4) **5.4** `PurchaseOrderController`, `GoodsReceiptController`, `PurchaseOrderRequest`, `GoodsReceiptRequest`, product default destination fields on `ProductRequest`/`ProductController`/`_form`, 17 `purchase.*` routes, Blade views under `resources/views/purchase/`, live sidebar link, `AuthzMatrixTest` pinned (`purchase` 17 routes / 5 permissions), and 9 UI tests. (5) **5.5** `DemoDataSeeder::seedPurchaseAndGrn()` (loose-stock `PO-000001` partially received via `GRN-000001` with `MAIN`/`DYE` split, 5 kg QA hold on `COM40`, `destination_overridden` audit row attributed to `root`, plus approved `PO-000002` ready for GRN UI testing), `DemoDataSeederTest`, and Phase 5 docs close. Next: Phase 6 (Quality, M6).
- `2026-12-05` PLAN v1.20 — **UX & Domain Clarity Standards added (§2.1)** per owner request: codified easy-to-understand plain-language previews, avoiding indirect confusion (explicit source→target links, separate Department/Stage/Location selectors, scoped dependent dropdowns), reusable drag-and-drop attach/detach support for documents/media, and advanced logical guards (state-machine, locking, idempotency, decimal reconciliation) for Phases 6–12.
- `2026-12-05` PLAN v1.21 — **Updated §4 Phase Plan (Phases 6–12) & header status** to reflect current progress (Phases 0–5 DONE, Phase 6 next) and embed §2.1 clarity, direct-flow, scoped-dropdown, attach/drop, and advanced logical test requirements into each remaining phase.
- `2026-12-07` PLAN v1.24 — **Phase 6 COMPLETE (6.1 → 6.6).** Delivered Quality (M6) + reusable drag-and-drop Attachments: (1) **6.1** `5f787b1` 5 quality migrations & `CompanyScoped` audited models (`QualityStandard`, `QualityCriterion`, `Inspection`, `InspectionResult`, `QualityDisposition`) + `QualitySchemaTest` (8 tests). (2) **6.2** `4e57729` `QualityService` + `QualityException` (inspection-gated `release`/`rework`/`reject`, `lockForUpdate`, single-writer `StockPostingService::receive()`, `dispositionTotals()` equation, `QualityDispositionServiceTest` 12 tests). (3) **6.3** `QualityStandardController`, `InspectionController`, `HoldController`, FormRequests, 14 `quality.*` routes, live sidebar nav, fixed `assertMandatoryCriteriaRead()` criterion ID lookup, `QualityUiTest` (9 tests). (4) **6.4** `attachments` migration, `Attachment` model (audited + soft-delete), `AttachmentService` (10 MB / MIME allowlist), `QualityAttachmentController` (+3 `quality.attachments.*` routes = 17 `quality.*` routes pinned in `AuthzMatrixTest`), `<x-attach-drop>` reusable drag-and-drop component wired into `inspections/show`, `QualityAttachmentTest` (3 tests). (5) **6.5** `DemoDataSeeder::seedQuality()` (`QS-YRN-IN`, `QS-FAB-IN`, `INS-000001` hold, `INS-000002` pass, 3 kg partial release leaving 2 kg on Hold Workbench) + `DemoDataSeederTest`. (6) **6.6** Full suite **389 passed / 3,854 assertions**, Pint clean, `npm run build` green, MariaDB `migrate:fresh --seed` ×2 verified. Next: Phase 7 (Formula engine & BOM, M7).
- `2026-12-07` PLAN v1.22 — **Phase 6 started, task 6.1 delivered (schema + models + audit).** Five migrations with MariaDB-safe `< 64`-char index names and `decimal(20,6)` quantities: **`quality_standards`** — the "configurable **by product type / item / receipt**" requirement is expressed as data via `applies_to` ∈ `all | product_type | product | receipt` (+ `product_type_id` / `product_id` / `goods_receipt_id` scope columns, `inspection_stage` ∈ `receipt | in_process | final`, `is_active`); **`quality_criteria`** — one measurable per row with the Phase 2 typed vocabulary (`data_type` ∈ decimal/integer/boolean/text/date/measurement), `unit_id`, inclusive `min_value`/`max_value` band, `is_mandatory`, `sort_order`, unique `(quality_standard_id, name)` so a reading is always attributable; **`inspections`** — one record per lot, linked by GRN / GRN-line / package / free-text `lot_reference` (the doc has **no lot/batch entity**, so package + receipt line is the traceability primitive), carrying the doc §7.5/§13.1 disjoint partition `inspected = accepted + rejected + held`, overall `result` ∈ `pending | pass | fail | hold`, `inspected_by`/`completed_by`; **`inspection_results`** — one reading per criterion with the band/name/unit **copied onto the row** and `is_pass` stored, so editing or retiring a standard can never rewrite a past verdict (§16.2 "preserve historical transaction snapshots"); **`quality_dispositions`** — append-only `release | rework | reject` consuming `goods_receipt_items.held_quantity`, `stock_movement_id` set **only** on release (rework and reject post nothing), FK `restrictOnDelete` so a hold decision can never be orphaned from its record. All 5 models are `CompanyScoped` and registered in `config/audit.php` (`auditable` + `morph_map`). **Scope decisions:** the table names follow this plan's §3 module map (`quality_standards, inspections, inspection_results, hold/disposition`) rather than doc §14's `quality_inspections`/`quality_inspection_results`, because §14 explicitly labels its list "candidate logical entities… not final table definitions"; the fifth table (`quality_criteria`) is needed because "inspection **criteria**" (§7.5) is a requirement with no named entity. **Deferred to later 6.x tasks:** the disposition service (`held = released + reworked + rejected`, `lockForUpdate`, release → `StockPostingService::receive()`), inspection/disposition screens + `AuthzMatrixTest` `quality` pin, drag-and-drop attachments (nothing exists yet — no `attachments` table, no upload component anywhere), and the `DemoDataSeeder` quality story. `QualitySchemaTest` — 8 tests (scope-axis matching, result snapshotting, partition, FK restrict-vs-cascade, audit emission ×5). **Suite: 365 tests / 3,447 assertions, Pint clean, `npm run build` green.** Next: 6.2 disposition service.
- `2026-12-07` PLAN v1.23 — **Phase 6 task 6.2 delivered: the hold/disposition workflow.** `App\Support\Quality\QualityService` (+ `QualityException`, mirroring `PurchaseException` so controllers can flash instead of 500ing) owns every decision about a GRN line's `held_quantity`. Design, in the order the guards fire inside ONE `DB::transaction()`: (1) **`lockForUpdate()` on the receipt line itself** — the hold is the contended row, so two operators disposing it at the same time serialise and the second sees the first (PLAN §2.1 advanced logical guard; on sqlite the lock is a no-op but the transaction still serialises, and the observable effect — no overspend — is asserted); (2) `disposition ∈ {release, rework, reject}`, `quantity > 0`, non-empty `reason`; (3) **a completed inspection that is actually about this lot** — this is what makes PLAN's *"disposition required to release"* a hard gate rather than a UI nicety, and the link is resolved **narrowest-first**: `goods_receipt_item_id` → `goods_receipt_id` → `product_id` → *refuse*. That last branch was added after a test caught a real hole: an inspection with no lot link at all (only `lot_reference`) was happily authorising somebody else's hold. Draft inspections, other-company inspections and other-line inspections are each refused with their own message; (4) `quantity ≤ held − Σ dispositions`, otherwise *"fully dispositioned"* / *"only N of the M held is still undecided"*; (5) **only `release` posts stock**, through `StockPostingService::receive()` at a company-owned active godown (+ location scoped to that godown) — `rework` and `reject` post **nothing at all**, which is the whole reason a rework loop cannot double-count; and (6) the ledger row and the `quality_dispositions` row share the transaction, so a failure on either rolls both back (asserted by forcing an FK failure *after* the `receive()` and then proving the `inward` row is gone). Reads for the §2.1 plain-language preview: `disposedTotal()`, `remainingHold()`, and `dispositionTotals()` returning the literal `held = released + reworked + rejected + remaining` equation. No `StockBalance`/`StockMovement` write exists anywhere in the class — it only ever calls the single writer. **12 tests** (`QualityDispositionServiceTest`) cover the three PLAN §8 Quality rows verbatim (held stock invisible to available until released; disposition required to release; rework loop doesn't double-count) plus over-hold, fully-spent, bad address, cross-company, reason/quantity/type validation, audit attribution and transactional rollback. **Suite: 377 tests / 3,507 assertions, Pint clean, `npm run build` green.** Next: 6.3 inspection + disposition UI, routes and the `AuthzMatrixTest` `quality` pin.
