# SPEC — Phase 2, Task 2.5: Suppliers & Customers masters

> **Status:** ✅ DELIVERED 2026-12-04 (owner said "start") — see PLAN change log v1.10 and STATUS.md task 2.5.
> Kept as the task's decision record; the "gaps" below are now historical.
> **Derived from:** owner interview 2026-12-04 ("study") + audit of the uncommitted working tree.
> **Source of scope:** `agent/PLAN.md` §3 (M2), §8 (test matrix), `agent/STATUS.md` "NEXT ACTION" item 1,
> `doc/Textile_ERP_System_Documentation.docx` §14/§16.
> **This file is documentation only.** It does not edit `PLAN.md`, `STATUS.md`, `TESTPLAN.md`,
> routes, migrations or views. Those edits happen in the implementation commit, after approval.

---

## 1. Why this spec exists

Task 2.5 is **half-built and uncommitted**. `git status` shows 15 changed/untracked paths: two
migrations, two models, three FormRequests, two controllers, four supplier views, a `masters` route
group and a `_tabs` partial. The task board still says `🔄 next`. Nothing is tested, nothing is
seeded, navigation still points at a dead roadmap card, and the customers screens the controller
already returns **do not exist** — so `/masters/customers` is a guaranteed 500 today.

The owner's instruction: **treat the written files as done, spec only the gaps.** This document is
therefore a gap-closing work order for an executing agent, not a rewrite.

Audience: an AI agent that will execute it task by task under PLAN §0 rules
(R1 permission gate, R2 tests-with-feature, R3 no rework, R5 STATUS handoff).

---

## 2. Audit of the current working tree

| Path | State | Verdict |
|------|-------|---------|
| `database/migrations/2026_12_04_102846_create_suppliers_table.php` | untracked | ✅ keep, add `deleted_at` (D2) |
| `database/migrations/2026_12_04_102847_create_customers_table.php` | untracked | ✅ keep, add `deleted_at` (D2) |
| `app/Models/Supplier.php` | untracked | ✅ keep, add `SoftDeletes` (D2) |
| `app/Models/Customer.php` | untracked | ✅ keep, add `SoftDeletes` (D2) |
| `app/Models/Concerns/CompanyScoped.php` | committed | ✅ unchanged (see D8) |
| `app/Http/Requests/Masters/PartyRequest.php` | untracked | ✅ keep — code/schema rules are correct |
| `app/Http/Requests/Masters/SupplierRequest.php` | untracked | ✅ keep — `payment_terms` rule **already present** |
| `app/Http/Requests/Masters/CustomerRequest.php` | untracked | ✅ keep — thin subclass, correct |
| `app/Http/Controllers/Masters/SupplierController.php` | untracked | ✅ keep — CRUD + scoping + delete guard |
| `app/Http/Controllers/Masters/CustomerController.php` | untracked | ✅ keep |
| `resources/views/masters/_tabs.blade.php` | untracked | ✅ keep — tabs already reference both modules |
| `resources/views/masters/suppliers/{index,_form,create,edit}.blade.php` | untracked | 🔧 refactor onto the shared partial (D5) |
| `resources/views/masters/customers/*` | **missing** | ❌ build 4 files (D5) |
| `config/audit.php` | already lists `Supplier` + `Customer` | ✅ no change |
| `config/navigation.php` | "Masters" still `route => null` | ❌ point at suppliers index (D6) |
| `database/seeders/PartySeeder.php` | missing | ❌ build (D4) |
| `tests/Feature/Masters/SupplierMasterTest.php` | missing | ❌ build (D7) |
| `tests/Feature/Masters/CustomerMasterTest.php` | missing | ❌ build (D7) |
| `tests/Feature/Masters/Concerns/PartyMasterCases.php` | missing | ❌ build (D7) |
| `tests/Feature/Authz/AuthzMatrixTest.php` | committed, `organisation.*` only, pin `25` | 🔧 generalise to both namespaces (D7) |
| `agent/TESTPLAN.md` §2/§4 row for `masters` | `⬜ Phase 2` | 🔧 flip after tests land |
| `agent/PLAN.md`, `agent/STATUS.md` | — | 🔧 task-close entry only, in the commit |

### 2.1 Corrections to assumptions made before reading the code

1. **`payment_terms` is NOT a gap.** `SupplierRequest::rules()` already adds
   `'payment_terms' => ['nullable','string','max:100']`, and `suppliers/_form.blade.php` already
   renders the field. Nothing to do beyond keeping it (see D3).
2. **`hasChildren()` is inert, not wrong.** Both models guard with
   `class_exists(PurchaseOrder::class)` / `class_exists(SalesOrder::class)`; neither class exists yet,
   so `hasChildren()` is always `false` and delete is always allowed. This is intentional lazy
   wiring — D1 keeps it as-is and pins the current behaviour with a test.
3. **`AuthzMatrixTest` will not fail** when `masters.*` routes appear (it filters on the
   `organisation.` prefix), but `masters` is equally uncovered. D7 fixes that.
4. **`masters` permissions already exist** (`RolePermissionSeeder` line 25:
   `'masters' => ['view','create','update','delete']`). No seeder change required for RBAC.
5. **`config/audit.php` is already wired** for both models, with morph aliases `supplier` / `customer`.
6. **Both migrations are uncommitted**, so `deleted_at` is added **in place** — no follow-up
   migration. If they have already been run on the dev MariaDB, the executor runs
   `php artisan migrate:rollback --step=2` (owner-supervised, dev DB only) rather than hand-editing
   the live table. This is recorded as a risk in §8.

---

## 3. Decisions (owner-confirmed)

| ID | Decision |
|----|----------|
| **D1** | Keep the lazy `class_exists()` delete guard **and** add a test that asserts it is currently inert. No stub `PurchaseOrder`/`SalesOrder` models. |
| **D2** | Add `SoftDeletes` + `deleted_at` to **both** `suppliers` and `customers`. Delete becomes a soft delete. |
| **D3** | `payment_terms` stays a supplier-only free-text field (max 100), already implemented. Customers keep no payment/credit field (finance is out of scope, PLAN §0). |
| **D4** | New `PartySeeder` with **3 suppliers + 3 customers per active demo company**, idempotent via `updateOrCreate`, invoked from `DatabaseSeeder`. |
| **D5** | Extract **one shared `_form` partial and one shared `_index` partial** under `resources/views/masters/partials/`, driven by a `$party` config array; both modules render them. |
| **D6** | Sidebar "Masters" entry changes from `route => null` to `masters.suppliers.index`; its `phase` label is removed. Tabs inside lead to customers. |
| **D7** | **Full parity per model**: `SupplierMasterTest` + `CustomerMasterTest`, both `use`-ing a shared `PartyMasterCases` trait. `AuthzMatrixTest` is generalised to walk **both** namespaces. |
| **D8** | Company scoping continues via `CompanyScoped::forCompany()` + the existing `SetCurrentCompany` middleware; controllers keep the lazy `app(CurrentCompany::class)` resolution. |
| **D9** | `code` is uppercase, `^[A-Z0-9_-]+$`, max 32, unique **per company**, and a soft-deleted row **keeps its code reserved forever** (the DB unique index is not weakened). |
| **D10** | No trash/restore UI. Trashed rows are invisible to index, search and forms; restore is a DB/tinker operation, or a Phase 11 audit-log action. |

Why D9 matters: adding `deleted_at` to a table with `unique(company_id, code)` means a trashed
supplier still occupies its code. The owner chose "reserved forever", so
`Rule::unique(...)->ignore($party?->id)` **stays untouched** and must **not** gain
`->withoutTrashed()`-style filtering.

---

## 4. Work breakdown

Each task is a separate commit **only if** the owner wants task-level history; otherwise one commit
for 2.5. Every task ends with `php artisan test --filter=…` green and Pint clean.

### T2.5.1 — Soft-delete plumbing (D2, D9)

Files:
- `database/migrations/2026_12_04_102846_create_suppliers_table.php` → add
  `$table->softDeletes();` after `timestamps()`, and `$table->index(['company_id','deleted_at']);`.
- `database/migrations/2026_12_04_102847_create_customers_table.php` → same two lines.
- `app/Models/Supplier.php`, `app/Models/Customer.php` → `use Illuminate\Database\Eloquent\SoftDeletes;`
  and `use SoftDeletes;` in the class body (keep `CompanyScoped` first in the `use` list).

Do **not** touch the `unique(['company_id','code'])` index (D9).

Acceptance: migrating from scratch creates `deleted_at` on both tables; `(new Supplier)->usesSoftDeletes()`-style
behaviour verified by test (T2.5.6).

### T2.5.2 — Shared party partials (D5)

New files:
- `resources/views/masters/partials/party-form.blade.php`
- `resources/views/masters/partials/party-index.blade.php`

`party-form` contract — receives `$party` (array):

```php
[
    'action'        => 'masters.suppliers.store' | 'masters.suppliers.update',
    'model'         => $supplier | null,
    'routeBase'     => 'masters.suppliers',
    'headline'      => 'Supplier details',
    'submitLabel'   => 'Save supplier',
    'showPaymentTerms' => true|false,
]
```

It renders exactly the field set the current `suppliers/_form.blade.php` has: code, name,
contact_person, phone, email, address, city, state, pincode, country, tax_number, `payment_terms`
(only when `showPaymentTerms`), notes, `is_active`. All inputs keep the existing
`x-text-field` / `x-checkbox-field` components and the same grid classes, so the look does not change.

`party-index` contract — receives `$party` (array) + `$items` (paginator):

```php
[
    'title'        => 'Suppliers' | 'Customers',
    'subtitle'     => '…',
    'routeBase'    => 'masters.suppliers',
    'items'        => $suppliers,
    'icon'         => 'cart' | 'receipt',
    'emptyTitle'   => 'No suppliers yet',
    'emptyBody'    => 'Suppliers are referenced by purchase orders and GRN…',
    'emptyAction'  => 'New supplier',
    'singular'     => 'supplier',
    'pluralLabel'  => 'suppliers',
]
```
It owns: `@include('masters._tabs')`, the search form (name/code/contact_person), the `.erp-table`
(Code, Name, Contact, Location, Status, Actions), the pagination footer, the `x-empty` state, and the
`@can('masters.*')` gates. Search placeholder varies by `pluralLabel`.

Then:
- `masters/suppliers/index.blade.php` and `create.blade.php` / `edit.blade.php` become thin wrappers
  passing `$party = [...]` and `@include('masters.partials.party-*')`.
- **New** `masters/customers/index.blade.php`, `create.blade.php`, `edit.blade.php` become the same
  thin wrappers with `showPaymentTerms => false`, customer labels and `routeBase => 'masters.customers'`.

Acceptance: `/masters/customers` renders 200 as admin (currently 500); both modules look identical in
layout; the customers form has **no** payment-terms field; the supplier form still has it.

### T2.5.3 — Navigation (D6)

File: `config/navigation.php`, Setup group:

```php
['label' => 'Masters', 'route' => 'masters.suppliers.index', 'icon' => 'tag',
 'permission' => 'masters.view', 'accent' => 'inventory'],
```

Remove the `'phase' => 'Phase 2'` key from that single item. No other nav entries change.

Acceptance: `ShellTest` still green (it asserts unbuilt modules are **disabled, not dead links** — this
item is no longer unbuilt, so it must become a working link); a viewer sees it, a role without
`masters.view` does not.

### T2.5.4 — Seeder (D4)

New file: `database/seeders/PartySeeder.php`
- For every `Company::query()->where('is_active', true)->get()`:
  - 3 suppliers: `SUP-001 "Sri Dhanalakshmi Yarns" (Tiruppur, Tamil Nadu)`,
    `SUP-002 "Kovai Dyes & Chemicals" (Coimbatore)`,
    `SUP-003 "Texmac Spares" (Surat, Gujarat)` — one of them `is_active = false`.
  - 3 customers: `CUS-001 "Anand Knits"`, `CUS-002 "Bharathi Fabrics Export"`,
    `CUS-003 "Sree Weaving Mills"` — one `is_active = false`.
- `updateOrCreate(['company_id' => $company->id, 'code' => $code], [...])` so `db:seed` is idempotent
  (TESTPLAN §6 "idempotent seeding").
- `DatabaseSeeder` calls `PartySeeder::class` after the organisation demo data.

Acceptance: `php artisan db:seed` twice in a row is safe; second run creates zero new rows.

### T2.5.5 — Documentation in the commit (R5)

- `agent/PLAN.md` §10 → append a dated `PLAN v1.10 — Task 2.5 delivered` entry describing D2–D10.
- `agent/STATUS.md` → task board row `2.5 ✅`, CURRENT STATE counters refreshed, "WHERE I STOPPED"
  and "NEXT ACTION" rewritten to point at **2.6 masters UI**.
- `agent/TESTPLAN.md` §2 inventory rows for the two new test files + trait, §4 `masters` row flipped
  to `✅ view/create/update/delete (12 routes)`, and the last-run counter updated.

### T2.5.6 — `SupplierMasterTest` (D7, full parity)

`tests/Feature/Masters/SupplierMasterTest.php`, `use RefreshDatabase, PartyMasterCases;`

| # | Test | Assertion |
|---|------|-----------|
| 1 | `test_guest_is_redirected_to_login` | `get('/masters/suppliers')` → 302 → `/login` |
| 2 | `test_user_without_a_role_is_forbidden_everywhere` | index/create/edit/store/update/destroy → 403, zero rows created |
| 3 | `test_viewer_can_read_but_cannot_create_update_or_delete` | index + edit 200; store/update/destroy 403 |
| 4 | `test_operator_can_create_and_update_but_not_delete` | store 302 + row; update 302; destroy 403 |
| 5 | `test_code_is_required_unique_uppercased_and_per_company_scoped` | `sup-1` stored as `SUP-1`; duplicate in same company rejected; same code in another company accepted |
| 6 | `test_list_only_shows_the_current_company` | supplier of company B absent from A's index |
| 7 | `test_cross_company_record_urls_are_forbidden` | edit/update/destroy of company B's supplier → 403 |
| 8 | `test_duplicate_code_is_rejected_with_a_field_error` | `assertSessionHasErrors('code')`, count unchanged |
| 9 | `test_inactive_supplier_is_hidden_from_the_active_scope` | `Supplier::active()` excludes it, index still shows it with a "Inactive" pill |
| 10 | `test_delete_soft_deletes_and_hides_the_row_from_the_index` | `assertSoftDeleted`, index 200 without the name, `withTrashed()->exists()` true |
| 11 | `test_soft_deleted_code_stays_reserved` | delete `SUP-1`, then store `SUP-1` again → `assertSessionHasErrors('code')` (D9) |
| 12 | `test_delete_guard_is_inert_until_purchase_orders_exist` | `class_exists(PurchaseOrder::class)` is `false` and `$supplier->hasChildren()` is `false`; delete succeeds |
| 13 | `test_search_matches_name_code_and_contact_person` | three separate `?q=` hits return the row; a miss returns the empty state |
| 14 | `test_edit_form_is_prefilled` | `assertSee($supplier->code)` and the payment-terms field |
| 15 | `test_audit_rows_are_written_for_create_update_and_delete` | 3 `audit_logs` rows with `auditable_type = 'supplier'` |

### T2.5.7 — `CustomerMasterTest` (D7)

Same 15 cases in `tests/Feature/Masters/CustomerMasterTest.php`, with:
- customers routes and `Customer` model,
- `class_exists(SalesOrder::class)` in the delete-guard test,
- `test_form_has_no_payment_terms_field` (`assertDontSee('Payment terms')`) **replacing** case 14's
  payment-terms clause,
- audit `auditable_type = 'customer'`.

### T2.5.8 — Shared trait

`tests/Feature/Masters/Concerns/PartyMasterCases.php` holds the 15 case bodies, written against
abstract hooks so both files stay in sync:

```php
abstract protected function modelClass(): string;     // Supplier::class | Customer::class
abstract protected function routeBase(): string;      // 'masters.suppliers' | 'masters.customers'
abstract protected function morphAlias(): string;     // 'supplier' | 'customer'
abstract protected function orderModel(): string;     // PurchaseOrder::class | SalesOrder::class
protected function hasPaymentTerms(): bool { return true; }
protected function makeParty(array $overrides = []): Model { … }
```

Both subclasses also hold one `setUp()` that seeds `RolePermissionSeeder` and creates a company
(A: `MTX-A`, B: `MTX-B`) — **company codes must differ from `AuthzMatrixTest`'s `MTX`** if the two
suites ever share a database transaction; they do not (each test refreshes), but distinct codes keep
failures readable.

### T2.5.9 — Generalise the authz matrix (D7)

`tests/Feature/Authz/AuthzMatrixTest.php`:
- Replace `matrixRoutes()` with `matrixRoutes(string $namespace)` using
  `str_starts_with($name, $namespace.'.')`, and iterate
  `foreach (['organisation', 'masters'] as $namespace)`.
- Pin **per namespace** instead of one global 25:

| Namespace | Routes | Permissions |
|-----------|--------|-------------|
| `organisation` | 25 (4 entities × 6 + `switch-company`) | `organisation.view/create/update/delete` |
| `masters` | 12 (2 entities × 6) | `masters.view/create/update/delete` |

- `uriFor()` gains `'supplier' => $this->supplier->id, 'customer' => $this->customer->id`.
- Keep the existing "every route declares a permission", deny `> 20`, allow `> 50` guards — both scale
  automatically with the extra 12 routes (deny/allow counts rise, thresholds still hold).
- Test names that say `organisation` are renamed to namespace-neutral wording, and the class docblock
  is updated to say "every permission-gated module namespace".

**Risk to check:** an `update` route hitting a supplier that belongs to the test company must not 500
on a missing required field. `AuthzMatrixTest` posts an **empty body**, so `PUT /masters/suppliers/{id}`
returns a 302-validation-redirect, not 403/500 — fine for the allow assertions, but the executor must
confirm the `PUT` branch does not abort 419/500. If it does, `uriFor()` gains a
`$this->actingAs(...)` `withoutMiddleware` is **not** the fix — the fix is `suppliers/{id}` resolution
in `setUp()` (a real supplier and customer in company A).

---

## 5. Test matrix delta (`agent/TESTPLAN.md`)

| Section | Before | After |
|---------|--------|-------|
| §2 inventory | 11 rows, no party tests | + `SupplierMasterTest` (15), `CustomerMasterTest` (15), `Concerns/PartyMasterCases` (shared, 0) |
| §3 matrix | `organisation.*` only, pin 25 | two namespaces, pins 25 / 12 |
| §4 coverage | `masters` ⬜ Phase 2 | `masters` ✅ `view/create/update/delete` — 12 routes |
| §5 phase row 2 | partially done | soft delete ✅, delete-guard inertness ✅, deactivate-vs-delete ✅ |
| Last run line | 114 / 766 | expect **≈ 144 tests / ≈ 1000 assertions** (compute the real number, do not paste this estimate) |

---

## 6. Verification (exact commands — PHP is not on PATH)

```bash
D:/xampp/php/php.exe artisan migrate:fresh        # dev DB only, owner-supervised
D:/xampp/php/php.exe artisan db:seed               # twice, idempotency check
D:/xampp/php/php.exe artisan test --filter=SupplierMasterTest
D:/xampp/php/php.exe artisan test --filter=CustomerMasterTest
D:/xampp/php/php.exe artisan test --filter=AuthzMatrixTest
D:/xampp/php/php.exe artisan test                  # full suite must be green
D:/xampp/php/php.exe vendor/bin/pint --test
npm run build
```

Live smoke (Apache/XAMPP): `http://localhost/vichu/textlieserp/public/masters/suppliers` and
`/masters/customers` → 200 as admin, and the "Masters" sidebar item appears only for
`masters.view` holders.

---

## 7. Explicitly out of scope

- Product type / category / product / attribute screens — that is **2.6**.
- Anything under `services`, `stock`, `purchase_orders`, `sales_orders` — Phase 4/5/8.
- Credit limits, ledgers, outstanding balances, GST filing — Accounts & Finance is excluded (PLAN §0).
- Multi-address / multi-contact child tables, contacts-per-party — a single flat address is what the
  schema has; a child table would be a schema deviation (see §8 proposal P1).
- Trash/restore UI (D10) — Phase 11 at the earliest.
- `agent/RUNBOOK.md` — Phase 12.

---

## 8. Proposals needing owner approval (PLAN §0 R1)

Each of these is a deviation from the current written state or an unresolved consequence of a decision.
The executing agent must **ask before implementing** any of them.

| ID | Proposal | Why | Cost if approved |
|----|----------|-----|------------------|
| **P1** | Add a `party_addresses` child table (label, line1/2, city, state, pincode, country, `is_default`) | Real textile vendors ship to and bill from different addresses; doc §14 mentions party addresses generically | new table + form repeat + ~4 extra tests, delay of one task |
| **P2** | Add `credit_days` / `credit_limit` to customers | Sales (M8) availability and dispatch checks usually need it | **rejected unless the owner insists** — this is finance territory, PLAN §0 excludes it |
| **P3** | `email` uniqueness per company for parties | Duplicate vendor records are a real data-quality problem in textile ERPs | rule change + 1 test; may block legitimate shared-account vendors |
| **P4** | Allow changing `code` on a party that already has transactions | Today code is editable from the edit form; audit keeps before/after, but documents would show the new code | either freeze `code` once transacted (needs M5/M7) or accept the audit trail |
| **P5** | Show trashed rows behind `?trashed=1` on the index | Owner chose "no UI" (D10); listed only so the decision is recorded in one place | +1 route-ish filter, +2 tests |

---

## 9. Sources studied for this spec

| Source | Used for |
|--------|----------|
| `agent/PLAN.md` §0 rules, §3 M2, §5 DB strategy, §8 test matrix | constraints, conventions, invariants |
| `agent/STATUS.md` task board + "NEXT ACTION" | what is done (2.1–2.4) and what 2.5 owes |
| `agent/TESTPLAN.md` §1–§6 | test layout, environment rules, coverage rows |
| `doc/*.pdf`, `doc/*.docx`, `doc/*.pptx` | requirement baseline (summarised in PLAN; PDFs are binary, not re-parsed here) |
| `routes/web.php` | route names, permission gating, `masters` prefix |
| `app/Http/Controllers/Masters/*`, `app/Http/Requests/Masters/*` | CRUD shape, scoping, validation |
| `app/Models/{Supplier,Customer}.php`, `Concerns/CompanyScoped.php`, `Support/CurrentCompany.php` | model API, `forCompany`/`active`, lazy scope resolution |
| `config/audit.php`, `config/navigation.php` | audit wiring (already done), nav placeholder |
| `resources/views/masters/*` | existing UI patterns to preserve through the shared partials |
| `tests/Feature/Organisation/OrganisationMasterTest.php` | the 15-test parity template |
| `tests/Feature/Authz/AuthzMatrixTest.php` | matrix pin, `uriFor` map, `permissionFor` helper |
| `database/seeders/RolePermissionSeeder.php` | confirms `masters.*` permissions already exist |
