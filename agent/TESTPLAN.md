# TEST PLAN — Textile ERP

> Living document (PLAN §8). Owner rule **R2**: a task is only "done" when its logical
> tests pass. This file records what is tested, how, and what each phase still owes.
>
> Last run: **2026-12-12 — Phase 31 COMPLETE (All Phases 0–31): 694 tests / 12,362 assertions,
> Pint clean, `npm run build` green, 114 migrations `Ran`** (previous: Phase 30, 690 tests / 12,310 assertions)

---

## 1. How to run

| What | Command |
|------|---------|
| Everything (tests + style) | `.\run-tests.ps1` |
| Tests only | `& E:\xampp\php\php.exe artisan test` |
| One class | `& E:\xampp\php\php.exe artisan test --filter=RbacTest` |
| Style (Laravel Pint) | `& E:\xampp\php\php.exe vendor\bin\pint --test` |
| Assets | `npm run build` |
| Browser console sweep (last task) | `npm run check:console` — headless Chrome over every parameterless GET route + all Studio tabs; **exits non-zero** on any console error, uncaught exception, failed request or non-2xx status |

### Test environment rules (do not break these)
1. **Tests run on in-memory sqlite** (`phpunit.xml` → `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`).
   `RefreshDatabase` therefore can **never** wipe the dev MySQL/MariaDB database.
2. `phpunit.xml` overrides `APP_URL=http://localhost` — without it every test request 404s,
   because `.env APP_URL` carries the `/public` sub-path. Never delete that line.
3. PHP/Composer/MySQL are **not on PATH**: always `& E:\xampp\php\php.exe …`.
4. Live smoke checks use `http://localhost/mywork/textlieserp/public/` (Apache/XAMPP).

---

## 2. Test inventory

| File | Tests | Covers |
|------|-------|--------|
| `tests/Unit/ExampleTest` | 1 | sanity |
| `tests/Feature/ExampleTest` | 1 | `/` responds |
| `tests/Feature/Auth/*` (Breeze) | 24 | login, logout, register, verification, password reset/confirm, profile |
| `tests/Feature/RbacTest` | 11 | permission catalogue (52), 5 roles, exact role↔permission matrix, `Gate::before` super-admin bypass, guest gate, seeder idempotency |
| `tests/Feature/Ui/ShellTest` | 15 | shell renders, permission-filtered sidebar per role, unbuilt modules are disabled roadmap entries (never dead links), nav config contract, modal form hooks, accessible icon action buttons, **plain-English Dashboard Mill Workflow & read-only operational KPIs**, **flash reaches the client as escaped `#erp-flash` JSON (`JSON_HEX_TAG`, one-shot, absent when the session is clean, old banner gone)**, **destructive forms declare `data-confirm`, never an inline `confirm(`** |
| `tests/Feature/Organisation/OrganisationMasterTest` | 15 | CRUD permissions, uppercase/scoped-unique codes, cross-company 403, scope switching, deactivate-vs-delete, form pages |
| `tests/Feature/Authz/AuthzMatrixTest` | 9 | **route-derived authz matrix**, guest redirects, CSRF token, session cookie, theme bootstrap |
| `tests/Feature/Audit/AuditLogTest` | 8 | audit rows (create/update/delete, changed-keys only, no timestamp noise, redaction, transaction rollback) |
| `tests/Feature/Masters/MasterSchemaTest` | 11 | master hierarchy, per-company code/barcode/SKU/combo uniqueness, typed attribute metadata, delete guards |
| `tests/Feature/Masters/TypedAttributeValidatorTest` | 13 | all 8 data types pass/fail, required/unknown/inactive guards, company isolation, `laravelRules()` mirror |
| `tests/Feature/Masters/VariantEngineTest` | 14 | axes selection, cartesian combine, idempotent sync, deactivate/reactivate, SKU tokens, both collision errors |
| `tests/Feature/Masters/SupplierMasterTest` | 15 | supplier CRUD, permission gating, scoped+uppercase code, cross-company 403, soft delete (code stays reserved), inert delete guard, payment terms, search, audit rows |
| `tests/Feature/Masters/CustomerMasterTest` | 15 | same 15 rules for customers; no payment-terms field |
| `tests/Feature/Masters/Concerns/PartyMasterCases` | 0 | shared trait holding the 15 party cases for both suites |
| `tests/Feature/Masters/ProductTypeMasterTest` | 5 | role gating, uppercase/scoped code, scoped list + search + cross-company 403, deactivate-vs-delete, audit rows |
| `tests/Feature/Masters/CategoryMasterTest` | 4 | tree breadcrumbs + filters, parent company/type match + cycle guard, type lock with children/products, deactivate-vs-delete + audit |
| `tests/Feature/Masters/ProductAttributeMasterTest` | 4 | `Value | CODE` option parsing, variant/option rule validation, data-type lock once values exist, delete + cross-company guard |
| `tests/Feature/Masters/ProductMasterTest` | 6 | all 8 typed attribute types through the form, inactive value preservation, filterable-attribute filters, variant sync/manual/inline uniqueness, cross-company 403 vs same-company 404, nav tabs |
| `tests/Feature/Masters/MasterSeederTest` | 1 | `DatabaseSeeder` idempotent on double run |
| `tests/Feature/Units/UnitSchemaTest` | 9 | global unit codes, delete guards (conversion/category references), pair uniqueness, no cross-category conversions, product unit settings scoping |
| `tests/Feature/Units/UnitCatalogueSeederTest` | 8 | documented catalogue seeded (9 categories / 29 units / 52 pairs), double-seed idempotency, standard factors, kg never converts to m, packaging converts to nothing |
| `tests/Feature/Units/UnitConverterTest` | 16 | identity/override/catalogue conversion paths, dimension guard, package-type refusal, inactive/unknown refusal, 6-dp round-half-up, `canConvert()` |
| `tests/Feature/Units/PackageServiceTest` | 22 | create/issue/return/split/offcut/transfer/merge/relabel/close/reject, aggregate reconciliation, append-only journal, audit rows, company scoping |
| `tests/Feature/Units/UnitCatalogueUiTest` | 11 | catalogue CRUD + search, role gating, relationship define/remove (both directions), dimension refusal as validation error, delete refusal messages, sidebar entries |
| `tests/Feature/Units/PackageUiTest` | 14 | package screens: guest/viewer gating, company scoping (403 on foreign package), unit-role validation, issue/split/relabel/merge/close/reject over HTTP |
| `tests/Feature/Seeding/DemoDataSeederTest` | 13 | demo dummy data (unit roles, product conversions, 4 package stories covering all 11 movement types), Phase 4 stock addresses + append-only ledger story, Phase 5 PO/GRN story (`PO-000001` partially received via `GRN-000001` with 5 kg QA hold & `root` override audit, `PO-000002` approved), Phase 6 quality story (`QS-YRN-IN` / `QS-FAB-IN`, `INS-000001` hold / `INS-000002` pass, 3 kg partial release leaving 2 kg hold), Phase 7 formula & BOM story (`FRM-POP-CUT` approved with a passing test case, `BOM-POP1` approved and exploding to 12.24 kg COM40 per 100 m), Phase 8 sales story (`SO-000001` confirmed for Anand Knits with a live reservation so `available = on-hand − reserved`), Phase 9 production story (`WEAV`/`FIN` stages + `MO-000001` in progress from `BOM-POP1`), seeder idempotency, migrate-hook inertness |
| `tests/Unit/Formula/FormulaLexerParserTest` | 8 | restricted tokenizer/parser: numbers, strings, precedence, parens, unary, comparisons, allowlisted calls, unknown/invalid tokens, unsafe input (`eval`, `system(`) rejected, variable extraction |
| `tests/Feature/Formula/FormulaEngineTest` | 3 | doc §9.4 examples (1890 m / 10 kg / 27 kg), unit-aware inputs & incompatible-unit refusal, wastage/clamping/rounding/output conversion, immutable snapshots |
| `tests/Feature/Formula/FormulaLifecycleTest` | 2 | approval requires passing test cases and locks the version against edits; clone/overlap rejection/retire/active resolution |
| `tests/Feature/Bom/BomSchemaAndServiceTest` | 5 | BOM schema + version lifecycle, fixed & formula-linked items with unit conversion, substitution resolution, cycle detection, explosion leaves & snapshots |
| `tests/Feature/Sales/SalesSchemaTest` | 7 | six sales tables without finance columns, per-company SO/dispatch numbering, item/allocation/requirement helper math, transactional FK restricts, controller delete guards, audit registration |
| `tests/Feature/Sales/SalesOrderServiceTest` | 4 | create/update/confirm/soft-delete (number stays reserved), stock-unit resolution guards, `available = on-hand − reserved` preview, close/cancel guards |
| `tests/Feature/Sales/SalesAllocationServiceTest` | 3 | allocate/release move stock reservations and keep invariants, over-allocation blocked against SO line **and** address, manual release cannot dip below active allocations |
| `tests/Feature/Sales/DispatchServiceTest` | 3 | allocated dispatch releases then issues atomically and updates SO progress, unallocated dispatch cannot consume allocated capacity, package dispatch, aggregate draft/rollback |
| `tests/Feature/Sales/SalesEdgeCasesTest` | 3 | production-requirement shortfall guards + Phase 9 link, cross-unit/roll/order partial dispatch, draft delete does not mutate stock, foreign/inactive masters rejected |
| `tests/Feature/Sales/SalesUiTest` | 5 | sales screens over HTTP: guest/viewer gates + live sidebar link, operator creates/edits a draft and manager confirms (approve gate), `sales.availability` JSON preview (`on_hand − reserved`, writes nothing), allocate/release with over-allocation flash + production requirement record/cancel, dispatch draft → post (stock −10, allocation consumed, SO dispatched), cross-company 403, variant/unit validation, draft delete and cancel-with-allocation guards |
| `tests/Feature/Production/ProductionSchemaTest` | 4 | Phase 9 schema: 10 production tables + department method-policy columns + the `sales_production_requirements.production_order_id` FK target, **no finance/pricing columns anywhere in production**, all 10 models registered in `config/audit.php`, product/godown delete refused while production history exists |
| `tests/Feature/Production/ProductionOrderServiceTest` | 9 | order lifecycle: `MO-` numbering per company + duplicate refusal, BOM explosion writes converted `required_stock_quantity`, default vs configured **stage snapshot**, **department method policy (restricted method refused, default method applied, no department = both, unknown/missing method refused)**, **completion requires every stage** (pending stage names in the error), order-based start needs a linked sales line, link guards (draft SO, duplicate, claim > remaining, stock-based, product mismatch), requirement binding pending -> linked -> fulfilled and cancel -> pending, cancel refused once output exists |
| `tests/Feature/Production/ProductionMaterialServiceTest` | 6 | **PLAN identity `issued - returned - wastage == consumed`** holds after a normal flow and gates completion (unaccounted blocks, booking the rest completes), consumption cannot exceed the issued pool / go negative / be zero, returns cannot exceed issues, issue needs in_progress + valid stock (insufficient, foreign godown), issue/return rows pair with single-writer ledger movements (`reference = MO number`), `assertInvariants()` clean |
| `tests/Feature/Production/ProductionOutputServiceTest` | 6 | **excess-output allocation (1000 claim / 1200 good -> 1000 allocated + 200 balance)** and preview identity `good == allocated + balance`, stock-based output -> all balance, partial receipts accumulate to the claim then spill, rejected/rework/scrap counted but only good stocked, allocation fulfils the bound requirement (partial -> fulfilled), status/quantity/godown guards write nothing |
| `tests/Feature/Production/ProductionUiTest` | 4 | **Phase 9.2 UI**: guest/viewer gates + live sidebar link, full order-based lifecycle over HTTP (`start` -> `issue` -> `return` -> `consume` + `wastage` -> `stage complete` -> excess `output` -> `complete` + `assertInvariants()`), draft delete reverts bound `SalesProductionRequirement` to `pending`, stage CRUD keeps existing order snapshots intact, job-card `<x-attach-drop>` upload/download/detach + cross-company 403 isolation |
| `tests/Feature/Inventory/StockPostingServiceTest` | 15 | **Phase 4 core**: ledger+balance written in one transaction (forced exception rolls both back), over-issue refused with nothing written, double-issue cannot oversell, reserved stock unissuable + release restores, transfer = 2 linked rows reconciling both sides, ledger rows immutable (update/delete throw), correction needs a reason, invariant check catches a hand-edited balance, company scoping of product/godown/location |
| `tests/Feature/Inventory/GodownUiTest` | 12 | godown/location screens: guest redirect, viewer read-only, uppercase code + company-scoped uniqueness (same code in two companies kept, duplicate rejected), cross-company 403, index scoped to own company, delete refused while stock history exists (godown and location), per-godown (not per-company) location code uniqueness, role gate view/create/update/adjust, live nav link |
| `tests/Feature/Inventory/StockUiTest` | 12 | stock enquiry + journal read (empty states, receipt visible with balance before → after), type filter, cross-company isolation of balances **and** journal, correction posted with reason/user and reconciling, refusal without reason / with zero, correction cannot go negative, foreign address rejected, adjust-only role gate, live nav links, **dashboard "On-hand stock" / reserved / address KPI read off `stock_balances` (read-only, "—" when no company is in scope)** |
| `tests/Feature/Inventory/PackageTransferTest` | 6 | package address transfer: first addressing posts one inward + package journal row, second move posts 2 linked transfer rows emptying the source, **failed ledger transfer rolls back the package journal too** (one transaction), location/godown/address/closed refusals, foreign package 403, transfer form on the show page |
| `tests/Feature/Inventory/ReservationUiTest` | 14 | **Phase 4.5**: reserve/release screens — index under `inventory.view`, create/store/release under `inventory.adjust`, writes only through `StockPostingService::reserve()`/`release()` (on-hand untouched, `reserve`/`unreserve` ledger rows, `assertInvariants()` reconciles), over-reserve & over-release refused, missing/blank reference rejected, bad quantity rejected, cross-company 403, viewer cannot release, **release button asks through `data-confirm` on its form (no inline `confirm(`)**, live sidebar link |
| `tests/Feature/Purchase/PurchaseSchemaTest` | 6 | **Phase 5 schema**: 6 purchase/GRN tables (zero finance columns) + product default destination columns, per-company PO/GRN uniqueness & scoping, `PurchaseOrderItem::CLASSIFICATIONS` & `pendingQuantity()` math, FK `restrictOnDelete` / `nullOnDelete`, controller delete guards (product/godown/location/unit), audit config registration & `AuditLog` emission |
| `tests/Feature/Purchase/PurchaseOrderServiceTest` | 5 | PO mixed classifications, lifecycle (`draft`→`submitted`→`approved`→`closed`/`cancelled`), cancel blocked once GRN exists, `resolveStockUnit` packaging & unit-drift guards, line validation, `DestinationSuggestionService` all 4 priority tiers + `isOverride` refinement vs override |
| `tests/Feature/Purchase/GoodsReceiptServiceTest` | 6 | **Phase 5 GRN core**: allocation sum == accepted qty & zero-accepted empty allocations, split conversion rounding reconciliation, partial receipt + held pending math across multiple GRNs + cross-unit conversion, destination override (`purchase.approve` + reason + `AuditLog`), quality hold excluded from ledger & un-issuable, GRN packages + `PackageStockBridge::address()` without double-posting, double-post & atomic rollback |
| `tests/Feature/Purchase/PurchaseOrderUiTest` | 5 | PO CRUD + submit/approve/close/cancel/delete HTTP flow, packaging-unit flash error, cross-company 403s, variant/godown/location validation, product default destination UI |
| `tests/Feature/Purchase/GoodsReceiptUiTest` | 5 | GRN prefill from PO, draft → post with QA hold & partial receipt, destination override 403 for operator vs audit for manager, standalone split-allocation + package GRN & bridge transfer, cross-company 403s & draft delete |
| `tests/Feature/Purchase/PurchaseEdgeCasesTest` | 9 | PO-linked classification lock, tampered override payload rejection, zero-accepted placeholder normalization, cross-unit 1-ulp rounding consistency, `PackageService::nextCode()` collision avoidance, standard/duplicate packages, multiline short-close/cancel, concurrent draft PO capacity, standalone GRN supplier delete guard |
| `tests/Feature/Quality/QualitySchemaTest` | 8 | **Phase 6.1 schema**: 5 quality tables (zero finance columns, `decimal(20,6)` qty columns), per-company inspection number uniqueness & `forCompany` scoping, `QualityStandard::appliesToContext()` across all 4 axes (`all` / `product_type` / `product` / `receipt`, each matching only its own axis), criteria ordered by `sort_order` + duplicate-name refusal + `isNumeric()`, **result snapshot** (editing/retiring the criterion never rewrites `criterion_name` / band / `is_pass`), inspection `accepted + rejected + held == inspected` partition, FK `restrictOnDelete` (standard, criterion, receipt line, inspection-with-disposition) vs cascade of results, audit config registration & `AuditLog` emission ×5 |
| `tests/Feature/Quality/QualityDispositionServiceTest` | 12 | **Phase 6.2 disposition core** — *held stock invisible to available qty* ✅ (40 kg accepted in stock, 10 kg hold not; release makes it available, one `inward` row, `assertInvariants()`), *disposition required to release* ✅ (release/rework/reject all refused without a completed inspection linked to THIS lot — foreign company, other line, other GRN, unlinked and draft inspections each refused), *rework loop doesn't double-count* ✅ (rework posts nothing, re-releasing the reworked qty is refused, exactly 2 `inward` rows), over-hold & fully-spent refusals, missing/foreign/mismatched godown+location refusals, `held = released + reworked + rejected + remaining` reconciliation, reason/quantity/type validation, audit row attributed to the actor, **failed disposition rolls the ledger row back out** (FK failure after the `receive()`), full-cycle `assertInvariants()` |
| `tests/Feature/Quality/QualityUiTest` | 9 | **Phase 6.3 UI**: standards CRUD + scope axis validation + criterion delete guard, inspection creation with direct GRN/lot link, readings snapshot + verdict agreement + immutability after completion, hold workbench equation + scoped `Godown → Location` release into stock, cross-company 403 isolation |
| `tests/Feature/Quality/QualityAttachmentTest` | 3 | **Phase 6.4 attachments**: drag-and-drop attach, preview/download, soft-detach + audit log, MIME validation, cross-company 403 isolation |

---

## 3. The authorisation matrix (`AuthzMatrixTest`)

The matrix is **generated from the routes themselves**, not hand-listed:

1. It collects every route named `organisation.*`, `masters.*`, `units.*`, `packages.*`, `inventory.*` and `purchase.*`.
2. Reads the `permission:…` middleware each route declares.
3. For each route × each of the 5 roles asserts:
   - **guest** → `302` to `/login`
   - **role without the ability** → `403` (and no data mutation)
   - **role with the ability** → not `403` and not `5xx`
4. Guard rails so the matrix cannot rot silently:
   - every route in a gated namespace **must** declare a permission,
   - route counts are pinned per namespace in `NAMESPACE_PINS` (organisation `25`, masters `39`,
     units `8`, packages `11`, inventory `13`, purchase `17`)
     and each namespace's permission set is pinned in `NAMESPACE_PERMISSIONS`
     (`view/create/update/delete` + `approve`/`adjust`),
   - a minimum number of deny (> 20) and allow (> 50) checks must actually execute.

**Consequence:** a new module only needs to register its routes with
`Route::middleware('permission:module.action')` and the matrix covers it automatically.
If someone adds a route *without* a permission, `test_every_organisation_route_declares_a_permission`
fails.

### Role → allowed actions (`RolePermissionSeeder::ROLE_ACTIONS`)

| Role | Allowed actions |
|------|-----------------|
| viewer | view, export |
| operator | view, create, update |
| manager | view, create, update, approve, export, adjust |
| admin | view, create, update, delete, approve, export, adjust |
| super-admin | all (+ `Gate::before` bypass for anything) |

---

## 4. Permission coverage status

52 permissions across 15 modules. Status as of Phase 5:

| Module | Permissions | Route-backed tests |
|--------|-------------|--------------------|
| `organisation` | view, create, update, delete | ✅ matrix + 15 CRUD tests |
| `masters` | view, create, update, delete | ✅ matrix (39 routes) + 30 party tests + 2.7 CRUD tests (20: types, categories, attributes, products, seeder idempotency) |
| `units` | view, create, update, delete | ✅ matrix (units 8 + packages 10 routes) + 80 Phase 3 tests |
| `inventory` | view, create, update, adjust | ✅ Phase 4 — matrix pins `inventory` 13 routes + `packages` 11 (transfer), 15 service tests + 12 godown UI tests + 10 stock UI tests + 6 transfer tests |
| `purchase` | view, create, update, approve, delete | ✅ Phase 5 — matrix pins `purchase` 17 routes, 6 schema + 5 PO service + 6 GRN service + 5 PO UI + 5 GRN UI + 9 edge-case tests |
| `sales` | view, create, update, approve, delete | ✅ Phase 8 — matrix pins `sales` 23 routes (orders 11, allocations 3, requirements 3, dispatches 6), 20 service/schema tests + 5 sales UI tests |
| `production` | view, create, update, delete | ✅ Phase 9 — matrix pins `production` 21 routes (orders 8, materials 4, outputs 1, stages 4, attachments 3, stage complete 1), 25 service/schema tests + 4 production UI tests |
| `quality` | view, create, update, approve | ✅ Phase 6 — matrix pins `quality` 17 routes (standards 6, inspections 6, holds 2, attachments 3), 8 schema + 12 disposition service + 9 UI + 3 attachment tests |
| `formulas`, `bom` | view, create, update, approve | ✅ Phase 7 — matrix pins `formulas` 11 + `bom` 13 routes, 18 engine/lifecycle/BOM tests + formulas/bom UI covered by the matrix |
| `wip` | view, create, update | ✅ Phase 10 — matrix pins `wip` 18 routes (`wip/routes`, `wip`, `wip/orders/{id}`, `wip/rejections`), 12 schema + 6 resolver + 17 posting + 6 integration + 4 UI tests |
| `reports` (view, export), `approvals` (view, approve), `audit` (view), `settings` (view, update) | — | ✅ Phase 11 — matrix pins `reports` 4, `approvals` 4, `audit` 1, `settings` 4; 3 Controls service + 2 Report/Export service + 3 Controls/Reports UI tests |

*Nothing to do by hand for pending modules: as soon as their routes carry `permission:` middleware
the matrix picks them up. Until then `RbacTest` still proves each role's static permission set.*

---

## 5. Logical test matrix by phase (PLAN §8)

| Phase | Must-hold logic | Status |
|-------|-----------------|--------|
| 1 | unauthenticated → redirect; denied permission → 403; company scope isolation; session/CSRF present; theme persists | ✅ |
| 2 | duplicate variant combo rejected ✅, typed attribute validation ✅, SKU uniqueness per company ✅, deactivate vs delete ✅ (2.5), soft delete + reserved code ✅ (2.5), delete guard inert until M5/M8 ✅ (2.5), HTTP CRUD + tree cycle guard ✅ (2.7), variant manual/inline uniqueness ✅ (2.7), cross-company 403 vs same-company 404 ✅ (2.7), double-seed idempotency ✅ (2.7) | ✅ |
| 3 | kg↔g / m↔cm / m²↔ft² conversions, kg↔m **rejected**, product-specific override, rounding, variable roll partial issue, package sum == aggregate balance, lineage integrity ✅ (schema/conversions ✅, converter ✅, package ops ✅, UI + matrix ✅) | ✅ |
| 4 | atomic posting (forced exception rolls both back) ✅, negative stock blocked ✅, transfer reconciles both sides ✅, concurrent double-issue never oversells ✅, posted rows immutable ✅, balance == Σ ledger ✅ — all at service level (4.1); address CRUD ✅ (4.2); enquiry/journal/correction screens + package transfer wiring ✅ (4.3); demo ledger story reconciles + DB refresh ×2 + Apache smoke ✅ (4.4); **reservations UI ✅ (4.5 — reserve/release screens post `reserve`/`unreserve` through `StockPostingService`, on-hand untouched, over-reserve & over-release refused, cross-company 403, `inventory` matrix pin 13 → 17, 13 tests)** | ✅ |
| 5 | allocation sum == accepted qty ✅, partial receipt math ✅, override permission + audit row ✅, quality-held qty not issuable ✅, split rounding & GRN package birth ✅ (schema 6, PO service 5, GRN service 6, PO UI 5, GRN UI 5, edge cases 9, DemoDataSeeder 1) | ✅ |
| 6 | held stock invisible to available qty ✅, disposition required to release ✅, rework loop doesn't double-count ✅, concurrent disposition `lockForUpdate` ✅, attachment MIME/size & detach audit ✅ | ✅ |
| 7 | tokenizer/parser/AST (incl. IF/ELSE) ✅, unsafe input rejected ✅, unit-aware inputs + incompatible-unit refusal ✅, wastage + rounding ✅, formula test-case runner ✅, version approval + effective dates + immutable approved versions ✅, cyclic BOM detected ✅, substitution resolution ✅, doc §9.4 examples exact ✅ | ✅ |
| 8 | availability = on-hand − reserved ✅ (service + `sales.availability` preview + order screens), over-allocation blocked ✅, dispatch reduces FG via `StockPostingService` ✅, allocation/dispatch locked (`lockForUpdate`) ✅, dispatch/SO progress ✅, production shortfall + Phase 9 link ✅, sales screens + `sales` authz pin (23 routes) ✅, demo sales story ✅ | ✅ |
| 9–10 | consumption identity (issued − returned − wastage == consumed) ✅, excess-output allocation ✅, method restrictions per department ✅, completion requires all stages ✅, Phase 9 screens + `production` authz pin (21) + demo story ✅ (9.2); Phase 10 WIP stage/department ledger reconciliation ✅, paired transfer legs ✅, immutability ✅, dept≠stage≠location ✅, route snapshot immutability ✅, rework loop & rejection workbench ✅, `wip` authz pin (18) ✅, `POP-ROUT` + `MO-000002` demo story ✅ | ✅ |
| 11 | report totals reconcile to ledger ✅, export job idempotency ✅, approvals enforce state machine + `approvals.approve` ✅, audit log + sequences + attachment restore ✅ | ✅ |
| 12 | security pass (authz on every endpoint ✅, rate limits `uploads`/`exports` ✅, company/user isolation ✅, mass assignment ✅), performance (`EXPLAIN` on hot queries — all 5 indexed ✅), `agent/RUNBOOK.md` ✅, full UAT & general check ✅ | ✅ |
| 13 | human-first plain-language UI: live mill workflow map ✅, next-action banners & status steppers on PO/GRN/QC/MO/SO ✅, inline glossary `<x-help-tip>` ✅ (`HumanFirstUiTest`) | ✅ |
| 14 | quick-access floor console: `Ctrl+K` global search scoped by company & permission, printable QR/barcode roll & job-card slips, mobile viewport touch console & saved filter presets | ✅ |
| 15 | guided onboarding & traceability: 5-step company setup checklist reflects live DB completion state, end-to-end yarn→buyer trace tree scoped & bounded, role cheat-sheets | ✅ |
| 16 | super-admin control plane (`x_*` tables in `textilerp`): non-`super-admin` (incl. `admin`) receives `403` on `/superadmin/*`, tenant quotas block `(limit + 1)`-th record cleanly, disabled module hidden & blocked, read-only freeze stops writes, B2B/formal overrides stay tenant-isolated & write immutable `x_control_audits` | ✅ |
| 17 | super-admin software studio (`x_custom_menus`, `x_tenant_branding`, `x_custom_fields`, `x_dashboard_widgets`): non-`super-admin` receives `403` on studio routes, custom menus render per company & block `javascript:` URLs, branding & custom fields validate and isolate per company, zero Super-Admin builder leaks ✅ (`SuperAdminStudioTest` 4: 403 gates incl. `admin`, `javascript:`/`data:` URL refusal with nothing written, per-company branding/menu/widget isolation + permission-gated menu + zero `/superadmin` leaks + `x_control_audits` rows, custom-field render/required/typed validation & persistence on products) | ✅ |
| 18 | operational bills & receipts UI (`x_document_templates`): non-`super-admin` receives `403` on `/superadmin/.../templates`, 4 presets (`classic_a4`, `modern_minimal_saas`, `thermal_80mm`, `detailed_traceability`) switch cleanly per company without cross-tenant leakage, quantity-only invariant preserved ✅ (`SuperAdminPrintTemplateTest` 4: 403 gates incl. `admin` on show/preview/update with nothing written, 4 presets saved per company with 4 `document_template` audit rows + Company B defaults + body-class isolation, all 4 print views render `preset-thermal_80mm` with a monetary-content regex guard, sample-sheet fallback + unknown-preset sanitisation + unsupported `doc_type` rejected) | ✅ |
| 19 | trash, restore & permanent JSON backup retention (`x_retention_settings`, `trash:purge`, `/trash`, `TrashRestoreTest` 4 tests / 33 assertions: soft-delete/restore intact, `forceDelete` refuses missing backup & preserves permanent JSON on disk + Super-Admin download, `trash:purge` respects `trash_days` & missing-backup guard, cross-company `404` & `403` gates) | ✅ |
| 20 | manual per-company DB config + read-only Test Connection (`x_company_connections`, `CompanyConnectionTest` 6 tests: 403/guest gates, encrypted password never in audit/screen, per-company isolation + total default fallback, probe OK/failed without ever creating a DB, reason/driver validation) & Super-Admin one-click cache clear (`CacheClearTest` 3 tests: 403/guest gates with cache untouched, stale control/studio resolver snapshots refreshed, one `cache.cleared` audit row per company + sessions kept) — 9 tests / 95 assertions | ✅ |
| 21 | sidebar menu search for all logins (`MenuSearchTest` 5 tests: search box + `/` shortcut + clear + empty-state markup for every role, viewer/operator DOM contains only permitted items (hidden routes absent, `&`-escaped labels), Company A custom menu never in Company B's sidebar, Platform Control searchable only for `super-admin`) & 3-month Super-Admin activity log (`SuperAdminActivityLogTest` 8 tests: `403`/guest gates + index link, 90-day default with date widening for both trails, all filters compose, empty state, CSV carries exactly the filtered rows, plain-English before→after merge) — 13 tests / 109 assertions | ✅ |
| 22 | staff management module (`staff`, `staff_salaries`, `staff_expenses`, optional login link, company-split button, `staff.*` pins, `StaffManagementTest` 19 tests / 132 assertions: schema columns + per-company code uniqueness + optional login link, `net` derivation ignoring hand-typed input, negative-money model guard, one salary row per person per month, audit rows, FK `restrictOnDelete`, sidebar gated on `staff.view`, viewer read-only / operator create / manager full CRUD / cross-company `403` everywhere, salary+expense validation over HTTP (duplicate month, negative deduction, zero amount), `staff.show` renders profile/salary/expense/role panels, role assignment refuses `super-admin` and needs a linked login, Super-Admin-only company split with `?scope=all` ignored for company users, delete-with-history deactivates over HTTP) | ✅ |
| 23 | company CRUD On/Off display-only switch (`allow_crud` hides buttons & `403`s non-GET writes while View/Reports/Print/Export stay `200`, `CompanyCrudSwitchTest` 2 tests / 28 assertions) | ✅ |
| 24 | human-error login & interaction test sweep (`HumanLoginMatrixTest` 5 tests + `HumanInteractionTest` 5 tests = 10 tests / 91 assertions: all 5 roles login, 5× wrong-password lockout, remember-me & session expiry redirect, deactivated-company refusal, `/super-admin` boundary, double-submit idempotency, whitespace trimming, friendly 419 CSRF redirect, `PreventBackHistory` `no-store`/`no-cache` headers, numeric paste validation, `data-confirm` guards) + human-easy ergonomics pass | ✅ |
| 25 | company login detail control center (`users.last_login_at`/`must_change_password`/`is_active`/`password_changed_at` + `x_user_controls`, `CompanyUserControlTest` 21 tests / 175 assertions: additive schema + guest/`admin`/`manager`/`operator`/`viewer` gates on the index and all 9 routes with nothing written, create → correct company/role/`must_change_password` + temp password works at login, duplicate email refused over HTTP and by the service, edit fixes a typo but never steals another login's email, reset → old password dead / new one works / plaintext absent from every `x_control_audits` row, block → friendly refusal + sessions dropped, unblock → sign-in works, revoke sessions drops the target's rows and never the acting Super-Admin's, self-revoke & self-block refused, `super-admin` role refused with the explanatory message, cross-company `{user}` ids are `403` on every route, force-change on/off, one audit row per action with a non-empty reason + blank-reason `SuperAdminException`, screen markup never offers `value="super-admin"`, card 6 on the control panel, `last_login_at` stamped by the login path) | ✅ |
| 26 | per-company login policies & session rules (`CompanyLoginPolicyTest` 15 tests / 145 assertions: `x_login_policies` exists with clamped defaults and **no row is ever created by reading**, card 7 renders with plain-English helper text, saving creates the row + exactly one `control_area='login_policy'` audit + flushes the 10-minute resolver cache, blank reason and out-of-range values are refused and write nothing, only `super-admin` may change it, lockout after the configured attempts then automatic unlock, a successful sign-in clears the failed-attempt counter, an expired password forces `auth/force-password` and then lets the user through, expiry is inert when switched off, `require_change_on_first_login` gates every route but `password.force*`/`logout`, "Remember me" is refused server-side when the company disables it, the session window signs a user out with a plain-English reason, a shorter company minimum is enforced on profile + force + reset password forms, and a Company A policy never affects Company B) | ✅ |
| 27 | Super-Admin "Login As" (impersonation) (`ImpersonationTest` 14 tests / 123 assertions: `x_impersonations` + additive `audit_logs.acting_as` exist with only Super-Admin reaching the route, guest redirect + company-role `403`, start → row + `Auth::login()` as the target in the target's company + exactly one `control_area='impersonation'` audit, permanent banner + one-click leave on every screen, the whole `superadmin.*` console refused with a plain-English reason while visiting, leave → identity restored + `ended_at` + the `impersonation.ended` audit + banner gone, blank reason refused over HTTP **and** by the service, sign-out closes the row (`LOGOUT_REASON`), a stale open row is closed (`REPLACED`) rather than stacked, all four rails (never a `super-admin` target / cross-company `403` / suspended company / blocked login) writing nothing, display-only mode still applies to the visitor so identity never becomes privilege, a read-only-freeze company can never trap the visitor inside, a forced password change never hijacks the visit, and business `audit_logs` rows name the real Super-Admin with `acting_as` during a visit and normally after leaving) | ✅ |
| 28 | plans, feature bundles & usage metering (`CompanyPlanTest` 10 tests / 81 assertions: `x_subscription_plans` / `x_company_plans` / `x_usage_counters` exist and reading creates no row, only `super-admin` may assign and a blank reason is refused both over HTTP and by the service, the plan catalogue uppercases codes / updates by code / drops unknown keys, assigning applies the module bundle and quotas + one `control_area = plan` audit + the disabled module really returns `403` + card 8 renders, a manual kill-switch or quota always wins and is flagged with re-apply never clobbering it, inactive plans cannot be assigned, trial days count down and expiry reuses `read_only_freeze` (GET `200` / POST `403`), user-create metering + daily/monthly periods + company isolation, 80 percent warning / 100 percent blocked / `over_limit` / friendly `Plan limit reached`, and a plan never leaks to another company) | ✅ |
| 29 | Custom UI Studio II — theme, branded sign-in & dashboard layout builder (`UiThemeTest` 11 tests / 98 assertions: theme block + `data-density="compact"` + `lang` + pre-paint `serverDefault`/`__ERP_SIDEBAR_DEFAULT` render in the app shell, a company with **no theme row** emits zero extra markup and the sign-in page keeps its default wording (no regression), the guest layout applies the theme block + server default and branded headline/subtext replace the default copy, a sign-in background renders only for a stored server-generated `branding/{companyId}/…` path while a poisoned `javascript:` column renders nothing, dashboard honours `area`/`sort_order`/`is_visible`/`column_span` (KPI tile in the KPI row before the grid, hidden tile absent, `md:col-span-2` present), theme save validates reason + enum whitelist → one row per company + `control_area='ui_theme'` `created`/`updated` audits, uploads pass the ≤ 2 MB / image-MIME gates with hostile `javascript:`/`data:`/cross-company paths refused and a valid PNG stored under `branding/{id}/`, widget layout save persists order/span/area with a `studio_widget` `layout_updated` audit and a cross-company id refuses the whole write, theme + layout routes are `403` for a non-super-admin, `erp_date`/`erp_number` change only render-time strings (stored bundle byte-identical), and a two-company install stays neutral without a request scope) — plus `SoftwareStudioHubTest` extended to the 8th Studio chip and one documented query-budget raise (`OnboardingAndTraceabilityTest` 36 → 38 for the cold theme resolve) | ✅ |
| 30 | Company Lifecycle — one-step provisioning, trial extend/convert, suspension & JSON offboarding export (`CompanyLifecycleTest` 6 tests / 56 assertions: `403` gate on all 6 lifecycle routes for non-`super-admin`, happy-path provisioning creating company + `x_business_profiles` + `admin` login with `must_change_password` + optional plan/trial + optional `XUiTheme` + `provisioning` audit, full transaction rollback on failure & duplicate/blank-reason refusals, trial extend forward-only 1–90 days & active-trial convert + expired-trial convert refusal, company suspension blocking login/`EnforceTenantControls`/impersonation & clean unsuspend restore, and manifest-backed offboarding JSON download excluding `sessions`/`x_company_connections`/passwords/tokens without deleting records) | ✅ |
| 31 | System Pages — branded error pages, coming soon, maintenance & system status (`SystemPagesTest` 4 tests / 48 assertions: `401`/`403`/`404`/`419`/`429`/`500`/`503` render cleanly with zero stack-trace/SQL leaks, live `404` uses branded layout, `/coming-soon/{feature?}` + `/system/suspended` + `/system/maintenance` return `200`, and `/superadmin/system-status` is `403` for non-`super-admin` and `200` with live PHP/DB/migration/disk checks for `super-admin`) | ✅ |
| 32 | Super-Admin Custom Full Theme Design System (`UiDesignStyleTest` 5 tests / 49 assertions: unthemed default `'default'` in app & guest layouts, all 5 styles `default`/`flat`/`claymorphism`/`soft_ui`/`dimensional` persist + audit + render `data-design-style`, guest login style, invalid style/`reason` rejected & non-`super-admin` `403`, cross-company isolation & Studio Tab 9 cards) | ✅ |
| 33 | User-Friendliness Audit & Close-Out (`UserFriendlinessTest` 5 tests: next-action slot & glossary tips render on real routes, all 16 detail screens explain what happens next, accessible labels + skip link, jargon-free copy) + Extra-Work (`TwoFactorAuthTest` 2 tests, `FinanceModuleTest` 2 tests) | ✅ |
| 34 | Super-Admin Custom Products & Catalog Controls (`StudioProductControlTest` 4 tests / 34 assertions: Studio `?tab=products` 403 gate, `x_product_controls` persistence + audit + Company Masters create/edit/delete lock, `require_barcode`/`require_category`/`sku_prefix` validation, Studio Custom Product Builder + Active/Inactive toggle) | ✅ |
| 35 | Dedicated Super-Admin LeaseFlow UI CSS (`SuperAdminUiCssTest` 3 tests / 14 assertions: `resources/css/superadmin.css` in Vite manifest, `data-superadmin-ui="true"` + KPI strip + sidebar card on `superadmin.*` routes, absent from Company `/dashboard`) | ✅ |
| 36 | Animated Textile & Developer Landing Pages (`LandingAnimationTest` 2 tests / 11 assertions: Company `/login` renders animated textile showcase without `/super-admin` leak; `/super-admin` renders animated developer telemetry & orbit rings) | ✅ |
| 37 | Bulk Import & Export — Excel `.xlsx` & `.csv` (`BulkImportExportTest` 4 tests / 18 assertions: `/data-transfer` hub, `.csv` & `.xlsx` template downloads, CSV supplier import/export round-trip, native `.xlsx` product round-trip, viewer `403` import gate) | ✅ |
| 38 | 3D Isometric SVG Landing Pages (`LandingAnimationTest` 2 tests / 15 assertions: `/login` renders `.erp-3d-stage` + multi-layered 3D isometric mill `<svg>` without raster `.jpg`, `stitch.json`, or `/super-admin` leak; `/super-admin` renders `.sa-3d-stage` + 3D Developer Core `<svg>` + telemetry console without raster `.jpg` or `orbit.json`) | ✅ |

---

## 6. Non-functional checks already in place

- **Style:** Pint (`vendor/bin/pint --test`) must pass in CI/pre-commit.
- **Assets:** `npm run build` must stay green (Vite + Tailwind).
- **Browser console sweep (last task of `agent/general-check.ps1`):** `npm run check:console`
  (`scripts/console-check.mjs`, `puppeteer-core` + the local Chrome/Edge) drives a real headless
  browser through every parameterless `GET` route plus every Studio tab and fails on any console
  error, uncaught exception, failed request or non-2xx status. Alpine `x-data` compile failures
  are printed **with the offending expression**, because Alpine swallows the `SyntaxError`. It
  logs in as `root` (`ROOT_PASSWORD` from `.env`, `CHECK_USER`/`CHECK_PASS` to override),
  auto-detects Chrome/Edge (`CHROME_PATH` overrides), boots `php artisan serve --port=8000` when
  nothing is listening, and is skipped by `-SkipConsole` / `-Quick`. Baseline: **86 pages, 0 failed,
  0 warnings**.
- **Idempotent seeding:** `db:seed` twice is safe (RbacTest + seeder uses `updateOrCreate`).
- **No dead navigation:** ShellTest asserts unbuilt modules render as disabled roadmap
  entries, never as `href`s (protects against 404s in the sidebar).
- **Safe flash & confirms:** session messages are handed to the client as an escaped
  `#erp-flash` JSON payload (`JSON_HEX_TAG`) and shown by SweetAlert2 with `titleText`
  (→ `innerText`), never `title`/`html`, so user-derived names and codes cannot become
  markup; destructive forms carry `data-confirm` on the `<form>` and no view may contain
  an inline `confirm(` (`ShellTest` ×4, `ReservationUiTest` ×1).
