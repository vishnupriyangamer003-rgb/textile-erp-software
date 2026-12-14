# TextileERP — Comprehensive Operational & Architecture Guide

> **Platform Status:** Phases 0–27 Complete (`agent/PLAN.md` v1.57 · `agent/STATUS.md`)  
> **Verification Baseline:** 684 automated tests / 12,248 assertions passing, 113 migrations applied, Laravel Pint clean, Vite production build green.

## Table of Contents

1. [Executive Overview & Quantity-Only Operational Scope Guardrails](#1-executive-overview--quantity-only-operational-scope-guardrails)
2. [How Your Mill Runs End-to-End](#2-how-your-mill-runs-end-to-end)
3. [Role-by-Role Daily Mill Handbook](#3-role-by-role-daily-mill-handbook)
4. [Complete Phase 0–27 Feature & Module Catalog](#4-complete-phase-027-feature--module-catalog)
5. [Core Domain Engines & Mathematical Invariants](#5-core-domain-engines--mathematical-invariants)
6. [Super-Admin Control Plane & Studio](#6-super-admin-control-plane--studio)
7. [Staff Management, Shop-Floor Console, Onboarding Wizard & Traceability](#7-staff-management-shop-floor-console-onboarding-wizard--traceability)
8. [Security, Multi-Tab Session Vault, Rate Limiters & Human-Error Protections](#8-security-multi-tab-session-vault-rate-limiters--human-error-protections)
9. [Complete Database Schema Reference](#9-complete-database-schema-reference)
10. [Route & Controller Namespace Map + RBAC 5-Role Permission Matrix](#10-route--controller-namespace-map--rbac-5-role-permission-matrix)
11. [Local Windows/XAMPP Setup, Seeding, Vite Auto-Heal & Testing](#11-local-windowsxampp-setup-seeding-vite-auto-heal--testing)
12. [Operations Runbook, Backup/Restore & Troubleshooting FAQ](#12-operations-runbook-backuprestore--troubleshooting-faq)
13. [Appendices — Env Vars, Cheat-Sheets, Project Rules & Cross-Reference](#13-appendices--env-vars-cheat-sheets-project-rules--cross-reference)
14. [Performance, Audit & Observability Deep-Dive](#14-performance-audit--observability-deep-dive)
15. [Contribution Workflow & Phase Delivery Playbook](#15-contribution-workflow--phase-delivery-playbook)
16. [Free Cloud Deployment (Portfolio Showcase)](#16-free-cloud-deployment-portfolio-showcase)

---

## 1. Executive Overview & Quantity-Only Operational Scope Guardrails

### What TextileERP Does in One Minute

**TextileERP** is a unified, modular-monolith digital register built with **Laravel 12 (PHP 8.2)**, **Blade + Tailwind CSS 4 + Alpine.js**, and **MySQL 8 / MariaDB 10.4** for end-to-end textile mill operations. Instead of fragmenting yarn purchases, godown stock, quality holds, dyeing/weaving job cards, work-in-progress (WIP) stage tracking, and buyer dispatches across disconnected notebooks or spreadsheets, every operational event links directly to the next:

- **Zero Guesswork at the Gate:** Yarn and grey fabric arriving against an approved Purchase Order (`PO`) are recorded on a Goods Receipt Note (`GRN`), routed through Quality Control (`QA`), and placed into exact godowns, racks, and tracked packages/rolls.
- **Zero Lost or Negative Stock:** Every kilogram, metre, cone, bale, or roll is tracked by physical address (`Godown → Location`) and unit-safe ledger rows. Stock cannot go negative without an explicit authorised exception.
- **No Double-Promised Inventory:** Recipes and Bills of Materials (`BOM`) calculate exact yarn, dye, and wastage requirements before production starts, while Sales Orders (`SO`) reserve finished goods so two buyers are never promised the same roll.
- **Everyday Real-World Example (`agent/PLAN.md` §0A):**
  1. **Buy:** Order `100 kg` of 40s Combed Yarn (`PO`).
  2. **Receive & Check:** A truck delivers `65 kg` (`GRN`). `60 kg` passes inspection and enters `Main Store / Rack A-01`; `5 kg` with moisture enters **Quality Hold** and stays locked from floor issue until re-checked.
  3. **Produce:** Open a Manufacturing Order (`MO`) for `50 m` of Cotton Poplin. The approved BOM calculates `6.12 kg` of yarn; the floor issues yarn, weaves the cloth, tracks returns/wastage, and receives `50 m` of finished goods.
  4. **Deliver:** A buyer orders `10 m` of poplin (`SO`). The system locks `10 m` so the store displays `50 m on hand · 10 m reserved · 40 m free to sell`, then dispatches cleanly.

---

### Technology Stack (`agent/PLAN.md` §1)

| Layer | Choice | Implementation Details |
|---|---|---|
| **Runtime & Framework** | PHP 8.2 · Laravel 12.75.0 | Modular monolith in repo root with company-scoped middleware (`SetCurrentCompany`). |
| **Database** | MySQL 8 / MariaDB 10.4.32 | Shared `textilerp` DB with `company_id`/`branch_id` scoping and `x_*` Super-Admin tables. |
| **Frontend & Styling** | Blade · Tailwind CSS 4 · Alpine.js | No Bootstrap or jQuery; `.erp-table` server-side grids, light/dark theme toggle, SweetAlert2 toasts. |
| **Charts & Pickers** | ApexCharts · flatpickr | Interactive KPI visualizations and date pickers across reports and order screens. |
| **Exports & Auth** | DomPDF · Maatwebsite Excel · Breeze · Spatie | Queued CSV/PDF exports (`ExportReportJob`) and role/permission RBAC (`RolePermissionSeeder`). |
| **Testing** | PHPUnit · Pest · Laravel Pint | In-memory SQLite `:memory:` test suite (`RefreshDatabase`) + automated code style checks. |

---

### Quantity-Only Operational Scope Guardrails

TextileERP is intentionally scoped to **physical goods, quality, formulas, manufacturing, WIP, and dispatch**. Accounting and financial ledgers remain in your dedicated accounting software so shop-floor screens stay fast, clean, and clutter-free.

| Guardrail Area | Rule Enforced in TextileERP |
|---|---|
| **Excluded Finance Scope** | No general ledgers, GST/tax ledgers, accounts receivable/payable, P&L statements, or payment collections. |
| **Operational Printouts** | All printable slips (`grn-receipt`, `dispatch-bill`, `purchase-slip`, `job-card-slip`) are strictly **quantity-only** — zero price, subtotal, tax, or monetary total columns. |
| **Quantity Precision** | All physical stock, formula, BOM, production, WIP, and sales quantities use `decimal(20,6)` for exact fractional and multi-unit reconciliation. |
| **HR Payroll Exception (Phase 22)** | The dedicated **Staff Management** module (`staff`, `staff_salaries`, `staff_expenses`) uses `decimal(14,2)` for monthly salary (`net = basic + allowances - deductions`) and staff expense tracking. This HR module is explicitly exempt from the operational stock/bill quantity-only rule. |
| **Display-Only Mode (Phase 23)** | When Super-Admin toggles `allow_crud` OFF on `x_business_profiles`, all Create/Edit/Delete controls hide and non-GET writes return `403` for company users (including Company Admin), while View, Reports, Print, and CSV/PDF Exports remain `200`. |

---

### Non-Negotiable Domain Invariants (`agent/PLAN.md` §2)

Every workflow in TextileERP is protected by strict server-side invariants:

1. **Single-Writer Atomic Ledgers:** Physical inventory is written exclusively by `StockPostingService` (`stock_movements` + `stock_balances`), and floor WIP is written exclusively by `WipPostingService` (`production_stage_entries` + `production_stage_balances`). Each mutation executes inside a single `DB::transaction()` with deterministic `lockForUpdate()` row locking.
2. **Append-Only Immutability:** Posted ledger rows (`stock_movements`, `package_movements`, `production_stage_entries`) cannot be updated or deleted; corrections require a compensating entry with a mandatory reason.
3. **No Negative Stock:** Outward issues, transfers, and dispatches are blocked if available quantity would drop below zero (unless an explicit authorised exception is enabled).
4. **Dimension-Guarded Unit Conversion:** `UnitConverter` allows conversions only within compatible physical dimensions (e.g., `kg ↔ g`, `m ↔ cm`) and rejects cross-dimension conversions (e.g., `kg ↔ m`) unless an explicit product-specific conversion override (`product_unit_conversions`) exists.
5. **Safe AST Formula Engine:** `FormulaEngine` uses a restricted `FormulaLexer` → `FormulaParser` → `FormulaEvaluator` AST pipeline — **never `eval()`** — and blocks unsafe calls, division by zero, and unknown variables.
6. **Exact Conservation Equations:**
   - **GRN Receipt:** `received = accepted + rejected + held`, and sum of destination allocations equals `accepted`.
   - **Quality Hold:** `held = released + reworked + rejected + remaining`, where only `release` posts stock into inventory.
   - **Production Material:** `consumed = issued − returned − wastage`.
   - **Production Output:** `good_output = allocated_to_orders + balance_stock`.
   - **Sales Availability:** `available = on_hand − reserved`.
7. **Three Separate Structural Dimensions:** `Department` ≠ `Stage` ≠ `Location` are always stored and selected in separate fields, never overloaded in one picker.
8. **Server-Side RBAC & Immutable Audit Trails:** Every route is permission-gated; mutable models emit before/after JSON diffs to `audit_logs` via `AuditObserver`, while Super-Admin control changes write to `x_control_audits`.
9. **Historical Snapshots:** Approved formula versions, BOM versions, quality criteria bands, and route stage instructions are snapshotted onto transactions so future master edits never rewrite past records.

---

### Multi-Company & Tenant Isolation Model

TextileERP runs as a **shared-database multi-company platform** with strict tenant boundaries:

- **Company Scoping Middleware (`SetCurrentCompany`):** Resolves the active company from the session (`current_company_id`), the user's assigned company, or the first active company, binding `CurrentCompany` across the `web` middleware group.
- **`CompanyScoped` Models:** Operational models scope queries via `forCompany()` so a null company scope matches zero records and cross-company URL access returns `403`.
- **Global vs. Company-Scoped Data:** Physical measurement units (`unit_categories`, `units`, `unit_conversions`) are global so `kg ↔ g` conversions never drift per tenant, whereas product unit roles (`product_unit_settings`) and overrides (`product_unit_conversions`) are strictly company-scoped.
- **Super-Admin Control Plane (`x_*` Tables):** Platform configuration (`x_business_profiles`, `x_module_toggles`, `x_tenant_limits`, `x_rule_overrides`, `x_custom_menus`, `x_tenant_branding`, `x_custom_fields`, `x_dashboard_widgets`, `x_document_templates`, `x_retention_settings`, `x_company_connections`, `x_control_audits`) lives in `textilerp` behind `config('superadmin.connection')` for atomic transactions and real foreign keys to `companies.id`.
- **Optional Separated DB Seam (`CompanyDatabase`):** When a company has an active row in `x_company_connections`, `CompanyDatabase::for()` resolves its dedicated connection (with `PDO::ATTR_TIMEOUT => 5`); otherwise it falls back seamlessly to `config('database.default')`.

---

### Human-First UX & Domain Clarity Standards (`agent/PLAN.md` §2.1 & §2.2)

- **Zero-Jargon Shop-Floor Language:** Buttons and labels use everyday mill terms (*"Godown / Rack"*, *"Left to account"*, *"Free to sell"*) paired with plain-English `"What happens when you click this"` hints before irreversible actions.
- **Instant Visual Math:** Entry screens display `Before → Change → After` or `Total = Part A + Part B` summaries beside forms so operators catch mistakes before saving.
- **Direct Links & Dependent Dropdowns:** Parent-child dropdowns (`Godown → Location`, `Product → Variant / Unit`, `Route → Stage`) filter strictly by scope, and documents link directly (`PO → GRN → Inspection → Stock`).
- **Attach & Drop (`<x-attach-drop>`):** Reusable drag-and-drop upload component for quality certificates, defect photos, spec sheets, and dispatch documents with MIME/size validation and safe detach/restore audit logging.

---

### Everyday Mill Glossary & Key Equations

| Term | Plain-English Meaning & Formula |
|---|---|
| **Free to Sell (`available`)** | Stock physically in the godown minus stock already promised to buyers: `available = on_hand − reserved`. |
| **Gate Receipt (`GRN`)** | Incoming supplier delivery split at the gate: `received = accepted + rejected + held`, with `Σ allocations == accepted`. |
| **Quality Hold (`held`)** | Suspect or unchecked quantity locked from floor issue until Quality posts a disposition: `held = released + reworked + rejected + remaining`. |
| **Material Consumption** | Actual yarn/fabric used on a job card: `consumed = issued − returned − wastage`. |
| **Excess Output Split** | When a job card produces more than ordered (e.g., `1200 m` good vs `1000 m` ordered): `good_output = allocated_to_orders + balance_stock`. |
| **Package / Roll Lineage** | Every roll, bale, cone, or bag keeps an append-only `package_movements` history across `split`, `offcut`, `transfer`, and `merge`. |
| **WIP Stage Balance** | Semi-finished cloth tracked per `Order × Stage × Department` across `good`, `rework`, `rejected`, and `scrap` buckets. |
| **Display-Only Mode** | Super-Admin `allow_crud = false` switch: all Create/Edit/Delete buttons hide and non-GET writes return `403`, while View, Reports, Print, and Exports stay `200`. |

---

## 2. How Your Mill Runs End-to-End

### The 6-Step Operational Flow (`resources/views/dashboard.blade.php`)

The live Mill Dashboard organizes daily operations into six sequential, permission-gated steps (`$millSteps`):

1. **Step 1 — Buy Raw Material (`purchase.orders.index` · `purchase.view`):**  
   Raise a Purchase Order (`PO`) for yarn, grey fabric, dyes, or accessories. Once approved, receive deliveries at the gate on a Goods Receipt Note (`GRN`), splitting quantities into accepted, rejected, and QA-held buckets with automatic godown/rack suggestions.
2. **Step 2 — Check Quality First (`quality.inspections.index` · `quality.view`):**  
   Record GSM, yarn count, shade, or shrinkage readings against configurable `quality_standards`. Held GRN quantities remain locked from floor issue until Quality completes the inspection and posts a disposition (`Release` to store, `Rework`, or `Reject`).
3. **Step 3 — Store & Track Rolls (`inventory.stock.index` · `inventory.view`):**  
   Monitor live **On-hand**, **Reserved**, and **Free** quantities across every godown, rack (`Location`), and individual package (`roll`, `bale`, `cone`, `bag`). Perform partial issues, splits, offcut creation, transfers, and reason-coded stock adjustments.
4. **Step 4 — Set Recipes & BOM (`bom.index` · `bom.view`):**  
   Define versioned formulas (`FormulaEngine`) and multi-level Bills of Materials (`BOM`) with wastage rules and approved substitutions. Explode BOMs to calculate exact yarn and chemical requirements before cutting or starting machines.
5. **Step 5 — Run Production (`production.orders.index` · `production.view`):**  
   Open order-based or stock-based Manufacturing Orders (`MO-`), issue raw material from store, track returns and wastage, move semi-finished batches stage-by-stage through **WIP & Routes** (`wip.board.index`), and receive finished fabric into store.
6. **Step 6 — Reserve & Dispatch (`sales.orders.index` · `sales.view`):**  
   Check live `Available = On-hand − Reserved` before confirming buyer orders (`SO-`). Reserve finished rolls, raise Production Requirements for any shortfall, post multi-line Dispatches, and trace any finished roll back from yarn supplier to buyer.

---

### Live Dashboard KPIs & Navigation Architecture

- **4 Read-Only KPI Tiles (`resources/views/dashboard.blade.php`):**
  1. **On-hand stock:** Total physical quantity across active stock addresses (`$onHand`), with address count (`$stockAddresses`) and reserved total (`$promised`).
  2. **Pending receipts:** Approved POs awaiting gate delivery (`$pendingReceipts`).
  3. **Work in progress:** Draft and active factory job cards (`$workInProgress`).
  4. **Open sales orders:** Confirmed buyer orders awaiting dispatch (`$openSalesOrders`).
  - Additionally, custom announcement/SOP banners configured by Super-Admin (`SuperAdminStudioResolver::forCompany()['widgets']`) render above the KPI row.
- **Single-Source Sidebar (`config/navigation.php`):**
  Organizes links into 5 permission-gated sections: **Overview**, **Setup**, **Operations**, **Insight & control**, and **Administration**, each mapped to module accent colours (`purchase`, `inventory`, `quality`, `formula`, `production`, `wip`, `sales`):

| Group | Menu Label | Route Name | Required Permission | Accent |
|---|---|---|---|---|
| **Overview** | Dashboard | `dashboard` | *(authenticated)* | — |
| **Overview** | Shop floor | `floor.index` | *(authenticated)* | — |
| **Overview** | Setup wizard | `onboarding.index` | *(authenticated)* | — |
| **Overview** | Role handbooks | `handbooks.index` | *(authenticated)* | — |
| **Overview** | Approvals queue | `approvals.index` | `approvals.approve` | `purchase` |
| **Setup** | Organisation | `organisation.companies.index` | `organisation.view` | `purchase` |
| **Setup** | Masters | `masters.products.index` | `masters.view` | `inventory` |
| **Setup** | Unit catalogue | `units.index` | `units.view` | `inventory` |
| **Setup** | Packages | `packages.index` | `units.view` | `inventory` |
| **Operations** | Inventory | `inventory.godowns.index` | `inventory.view` | `inventory` |
| **Operations** | Stock enquiry | `inventory.stock.index` | `inventory.view` | `inventory` |
| **Operations** | Stock adjustments | `inventory.adjustments.create` | `inventory.adjust` | `inventory` |
| **Operations** | Reservations | `inventory.reservations.index` | `inventory.view` | `inventory` |
| **Operations** | Purchase & GRN | `purchase.orders.index` | `purchase.view` | `purchase` |
| **Operations** | Quality | `quality.inspections.index` | `quality.view` | `quality` |
| **Operations** | Formulas | `formulas.index` | `formulas.view` | `formula` |
| **Operations** | Bill of materials | `bom.index` | `bom.view` | `formula` |
| **Operations** | Sales | `sales.orders.index` | `sales.view` | `sales` |
| **Operations** | Dispatches | `sales.dispatches.index` | `sales.view` | `sales` |
| **Operations** | Production | `production.orders.index` | `production.view` | `production` |
| **Operations** | WIP & routes | `wip.board.index` | `wip.view` | `wip` |
| **Operations** | Routes | `wip.routes.index` | `wip.view` | `wip` |
| **Insight & control** | Reports | `reports.index` | `reports.view` | `sales` |
| **Insight & control** | Audit log | `audit.index` | `audit.view` | `purchase` |
| **Administration** | Profile | `profile.edit` | *(authenticated)* | — |
| **Administration** | Staff | `staff.index` | `staff.view` | `purchase` |
| **Administration** | Roles & permissions | `settings.roles` | `settings.view` | `purchase` |
| **Administration** | Trash & restore | `trash.index` | `settings.view` | `purchase` |

---

### End-to-End Mill & Architecture Flowchart

```mermaid
flowchart LR
    subgraph S1["1. Buy & Receive (M5)"]
        PO["Purchase Order (PO)"] --> GRN["Gate Receipt (GRN)"]
    end

    subgraph S2["2. Quality Gate (M6)"]
        GRN -->|"Held Qty"| QA["QA Inspection"]
        QA -->|"Release"| INV
        QA -->|"Rework / Reject"| QADISP["Disposition Log"]
    end

    subgraph S3["3. Central Store (M3 & M4)"]
        GRN -->|"Accepted Qty"| INV["Stock Balances & Packages<br/>(Godown / Rack / Roll)"]
    end

    subgraph S4["4. Recipes & BOM (M7)"]
        FRM["Formula Engine (AST)"] --> BOM["Versioned BOM"]
        BOM --> MO
    end

    subgraph S5["5. Production & WIP (M9 & M10)"]
        INV -->|"Material Issue"| MO["Manufacturing Order (MO)"]
        MO --> WIP["WIP Stage Ledger<br/>(Weave -> Dye -> Finish -> Pack)"]
        WIP -->|"Good Output"| INV
    end

    subgraph S6["6. Sales & Dispatch (M8)"]
        INV -->|"Reserve Free Stock"| SO["Sales Order (SO)"]
        SO -->|"Shortfall"| MO
        SO --> DISP["Dispatch & Traceability"]
    end
```

### Modular Monolith Codebase Layers (`agent/PLAN.md` §2)

```mermaid
flowchart TD
    UI["Blade Views + Tailwind 4 + Alpine.js<br/>(resources/views/, config/navigation.php)"] --> CTRL["Thin Http Controllers + FormRequests<br/>(app/Http/Controllers/, app/Http/Requests/)"]
    CTRL --> SVC["Use-Case & Single-Writer Services<br/>(StockPostingService, WipPostingService, QualityService, SalesOrderService)"]
    SVC --> DOM["Framework-Light Domain Logic<br/>(UnitConverter, FormulaEngine AST, RouteResolver)"]
    SVC --> DB["MariaDB / MySQL (textilerp)<br/>(Company-Scoped Tables + x_* Super-Admin Tables)"]
    CTRL --> SA["Super-Admin Resolvers & Middleware<br/>(SuperAdminControlResolver, EnforceTenantControls, crudEnabled)"]
```

---

### Reference Demo Story Walkthrough (`DemoDataSeeder`)

On a fresh database migration and seed, `DemoDataSeeder` populates a realistic, end-to-end textile mill story through the real domain services (never raw balance inserts):

- **Organisation & Stores:** Active company with two godowns and three rack locations (`MAIN A-01`, `MAIN A-02`, and `DYE B-01`).
- **Units & Packages:** Fabric (`POP1`) tracked in metres everywhere, while yarn (`COM40`) is bought/stocked/sold in `kg` and produced in `cones`, plus tracked packages (such as bale `B-0001`) covering all 11 `PackageMovement` types.
- **Formulas & BOM:** Approved formula `FRM-POP-CUT` (`100 × 1.5 m = 162 m`) and approved BOM `BOM-POP1` (`100 m` poplin = `12 kg` `COM40` + `2%` wastage).
- **Manufacturing & WIP:** Route `POP-ROUT` (`Weave → Dye → Finish → Inspect → Pack`) bound to `MO-000001`, demonstrating partial stage moves, a rejection with rework back onto the floor, and live balances on `/wip`.
- **Sales & Availability:** Confirmed order `SO-000001` for `Anand Knits` (`10 m POP1`) with stock allocated at a real godown address so `available = on-hand − reserved` reconciles truthfully on day one.

---

## 3. Role-by-Role Daily Mill Handbook

### RBAC Roles vs. Operational Personas

In `Database\Seeders\RolePermissionSeeder`, TextileERP defines **5 technical RBAC roles** in ascending authority: `viewer`, `operator`, `manager`, `admin`, and `super-admin`. On the mill floor, `operator` and `manager` accounts map to specialized daily handbooks defined in `App\Http\Controllers\Ui\HandbookController`:

| Role / Persona | RBAC Role | Primary Focus | Key Daily Screens (`config/navigation.php`) |
|---|---|---|---|
| **Super-Admin** | `super-admin` | Platform control plane, tenant customization, DB/cache/backups | `/superadmin/*`, Studio, Templates, Activity Log |
| **Company Admin** | `admin` | Company setup, staff, roles/permissions, full company CRUD | `Organisation`, `Staff`, `Roles & permissions`, `Trash & restore` |
| **Manager** | `manager` | Approvals, overrides, stock adjustments, staff CRUD, reports | `Approvals queue`, `Reports`, `Audit log`, `Staff` |
| **Storekeeper** | `operator` | Gate receipts, rack addressing, roll labels, transfers & reservations | `Shop floor`, `Purchase & GRN`, `Packages`, `Stock enquiry` |
| **QA Checker** | `operator` / `manager` | Incoming/lot inspections and QA Hold dispositions | `Quality inspections`, `Hold workbench`, `Quality standards` |
| **Floor Supervisor** | `operator` | Job cards, yarn/fabric issues, WIP stage moves, production output | `Shop floor`, `Production`, `WIP & routes` |
| **Sales Desk** | `operator` / `manager` | Availability checks, buyer reservations, shortfall requests, dispatches | `Sales`, `Dispatches`, `Reservations` |
| **Viewer** | `viewer` | Read-only monitoring and report/CSV/PDF exports | `Dashboard`, `Stock enquiry`, `Reports` (read-only) |

---

### 16-Module Permission Matrix (`RolePermissionSeeder`)

`Database\Seeders\RolePermissionSeeder` seeds **16 permission modules** using `{module}.{action}` naming, enforced via route middleware and `AuthzMatrixTest`:

| Module | Available Actions | `viewer` | `operator` | `manager` | `admin` / `super-admin` |
|---|---|---|---|---|---|
| `organisation` | `view, create, update, delete` | `view` | `view, create, update` | `view, create, update` | All 4 |
| `masters` | `view, create, update, delete` | `view` | `view, create, update` | `view, create, update` | All 4 |
| `units` | `view, create, update, delete` | `view` | `view, create, update` | `view, create, update` | All 4 |
| `inventory` | `view, create, update, adjust` | `view` | `view, create, update` | All 4 (`+ adjust`) | All 4 |
| `purchase` | `view, create, update, approve, delete` | `view` | `view, create, update` | `view, create, update, approve` | All 5 |
| `quality` | `view, create, update, approve` | `view` | `view, create, update` | All 4 (`+ approve`) | All 4 |
| `formulas` | `view, create, update, approve` | `view` | `view, create, update` | All 4 (`+ approve`) | All 4 |
| `bom` | `view, create, update, approve` | `view` | `view, create, update` | All 4 (`+ approve`) | All 4 |
| `sales` | `view, create, update, approve, delete` | `view` | `view, create, update` | `view, create, update, approve` | All 5 |
| `production` | `view, create, update, delete` | `view` | `view, create, update` | `view, create, update` | All 4 |
| `wip` | `view, create, update` | `view` | All 3 | All 3 | All 3 |
| `reports` | `view, export` | Both | `view` | Both | Both |
| `approvals` | `view, approve` | `view` | `view` | Both | Both |
| `audit` | `view` | `view` | `view` | `view` | `view` |
| `settings` | `view, update` | `view` | `view, update` | `view, update` | `view, update` |
| `staff` | `view, create, update, delete` | `view` | `view, create, update` | **All 4** (`ROLE_MODULE_EXTRA`) | All 4 |

---

### Daily Checklists & Permission Boundaries by Role

#### 1. Super-Admin (`super-admin`)
- **Access & Boundary:** Cross-company platform administrator gated by `EnsureSuperAdmin` on `/superadmin/*` (with dedicated `/super-admin` login portal) and `Gate::before` override. Regular company `admin` users receive `403` on all Super-Admin routes.
- **Daily & Governance Tasks:**
  - **Business & Rule Controls (`x_business_profiles`, `x_rule_overrides`, `x_tenant_limits`, `x_module_toggles`):** Switch company business modes (`standard_mill`, `b2b_wholesale`, `job_work`), cap wastage/quotas (`max_users`, `max_godowns`, `max_daily_orders`), toggle modules on/off, or freeze a tenant (`read_only_freeze`).
  - **Display-Only Mode Switch (Phase 23):** Toggle `allow_crud` on `/superadmin/companies/{company}` to put a company into read/report/print-only mode (`crudEnabled()`).
  - **Software Studio & 4-Preset Print Templates (Phases 17–18):** Configure per-company white-label branding, custom sidebar menus, custom entity fields, dashboard widgets, and switch between `classic_a4`, `modern_minimal_saas`, `thermal_80mm`, and `detailed_traceability`.
  - **Infrastructure & Governance (Phases 19–21):** Manage `x_retention_settings` and permanent JSON trash backups, test/assign manual per-company DB connections (`x_company_connections`), run one-click `POST /superadmin/cache/clear`, and review the **3-month unified Activity Log** (`/superadmin/activity` + CSV export).

#### 2. Company Admin (`admin`)
- **Access & Boundary:** Full `view`, `create`, `update`, `delete`, `approve`, `export`, and `adjust` permissions strictly scoped to the assigned company. Cannot access `/superadmin/*` or escalate any user to `super-admin`.
- **Daily Tasks:**
  - Maintain **Organisation** hierarchy (`Company → Branch → Department → Section`) and verify **Setup Wizard** (`/onboarding`) completion.
  - Manage **Masters** (`Product Types`, `Categories`, `Products`, `Typed Attributes`, `Variants`, `Suppliers`, `Customers`) and **Unit Catalogue / Packages**.
  - Administer **Staff** profiles, monthly salaries, expenses, optional software logins, and role assignments (`staff.*`), plus **Roles & permissions** and **Trash & restore** (`/trash`).
  - Note: When Super-Admin sets `allow_crud = false`, Company Admin sees the **Display-only mode** banner and all write actions return `403` until CRUD is re-enabled.

#### 3. Manager (`manager` — Mill Owner / Manager)
- **Access & Boundary:** Holds `view`, `create`, `update`, `approve`, `export`, and `adjust` across operational modules, plus `staff.delete` via `ROLE_MODULE_EXTRA` in `RolePermissionSeeder` (without `purchase.delete` or `masters.delete`).
- **Daily Tasks (`HandbookController`):**
  - Review pending items in the **Approvals queue** (`approvals.approve`) and **Notifications** bell (PO approvals, formula/BOM approvals, destination overrides).
  - Authorize **Stock adjustments** (`inventory.adjust`) with mandatory reasons when physical counts differ from ledger balances.
  - Manage day-to-day **Staff** records (`staff.*`), check **Reports & KPI dashboards** for stock, WIP ageing, and order fulfilment, and review the **Audit log** (`audit.view`).

#### 4. Storekeeper (`operator` — Warehouse & Gate)
- **Access & Boundary:** Holds `view`, `create`, and `update` permissions; cannot approve POs, adjust ledger balances directly, or delete records.
- **Daily Tasks (`HandbookController`):**
  - Open **Shop floor** (`/floor`) and scan any roll, bale, cone, or GRN barcode/QR code (or press `Ctrl+K`) to jump straight to its record.
  - Create a **GRN** against an approved Purchase Order, splitting received vs. rejected vs. QA-held quantities and assigning the suggested **Godown & Location**.
  - Print roll/package barcode slips from **Packages** and affix them to cones, bales, or fabric rolls.
  - Use **Reservations** and **Stock Transfers** for rack-to-rack or godown-to-godown moves — never attempt to edit ledger rows directly.

#### 5. QA Checker (`operator` / `manager` — Quality Control)
- **Access & Boundary:** Uses `quality.view`, `quality.create`, `quality.update`, and (when `manager`) `quality.approve`.
- **Daily Tasks (`HandbookController`):**
  - Open **Quality → Inspections** to record measured GSM, yarn count, shade, or shrinkage readings against active **Quality Standards**.
  - Complete the inspection so held GRN quantities become eligible for disposition (draft or unlinked inspections cannot release stock).
  - Open the **Hold workbench** and disposition held quantities as **Release** (into a specific Godown/Location, which posts stock), **Rework**, or **Reject** with a mandatory reason and attached lab/defect photos via `<x-attach-drop>`.

#### 6. Floor Supervisor (`operator` — Production & WIP)
- **Access & Boundary:** Uses `production.*` and `wip.*` (`view`, `create`, `update`) permissions.
- **Daily Tasks (`HandbookController`):**
  - Print the **Manufacturing Job Card** slip from **Production Orders** before starting a batch on the floor.
  - Issue yarn or grey fabric from store to the job card (`MO-`) and record **returns**, **wastage**, and **consumption** (`consumed = issued − returned − wastage`).
  - Use **WIP & routes** (`/wip`) to move partial or full batch quantities across configured stages (`Weaving → Dyeing → Finishing → Inspection → Packing`), assign departments/operators, log rejections/rework, and record finished good output.

#### 7. Sales Desk (`operator` / `manager` — Buyer Orders & Dispatch)
- **Access & Boundary:** Uses `sales.*` (`view`, `create`, `update`, and `approve` for confirmations when `manager`).
- **Daily Tasks (`HandbookController`):**
  - Check live `Available = On-hand − Reserved` on **Sales Orders** before promising delivery dates to buyers.
  - Allocate finished stock to confirmed orders, or raise a **Production Requirement** for any shortfall to link directly to a Manufacturing Order.
  - Create and post multi-line **Dispatches** (`sales.dispatches.*`), print quantity-only dispatch challans, and use **Trace Yarn → Buyer** for customer lot traceability certificates.

#### 8. Viewer (`viewer` — Read-Only Auditor / Observer)
- **Access & Boundary:** Holds `*.view` and `reports.view` / `reports.export` only; all Create, Edit, Delete, Approve, and Adjust actions are hidden and return `403`.
- **Daily Tasks:**
  - Monitor live stock balances, open POs, WIP board status, and sales order progress without any risk of altering records.
  - Export operational reports to CSV or printable PDF, and use sidebar menu search (`/`) across permitted views only.

---

### Role Safety Guardrails & Escalation Rules

| Guardrail | How the System Protects Your Mill |
|---|---|
| **Super-Admin Isolation** | `/superadmin/*` routes require `super-admin` role + `EnsureSuperAdmin`. Company `admin` users receive `403`, and `StaffController` excludes `super-admin` from role-assignment dropdowns. |
| **Deactivated Company Guard** | `LoginRequest` blocks non-`super-admin` logins when the user's company is deactivated, preventing stale operational access. |
| **Delete vs. Deactivate** | Transacted masters, routes in use by orders, and staff with salary/expense history cannot be hard-deleted — the system deactivates them or preserves soft-delete recovery in `/trash`. |
| **Concurrency & Idempotency** | `StockPostingService`, `WipPostingService`, and `QualityService` use `lockForUpdate()` inside `DB::transaction()` so simultaneous double-clicks or two operators cannot oversell or double-release stock. |
| **No-Leak Sidebar Search** | The `/` sidebar search filters only already-rendered, permission-gated DOM items — hidden routes and other companies' custom menus never appear in search results. |

---

## 4. Complete Phase 0–27 Feature & Module Catalog

### The 13 Core Modules (`agent/PLAN.md` §3)

| Code | Module Name | Core Entities & Scope |
|---|---|---|
| **M1** | Organisation & Access | `companies`, `branches`, `departments`, `sections`, `employees`, `users`, `roles`, `permissions` |
| **M2** | Dynamic Masters | `product_types`, `categories`, `products`, `product_attributes`, `product_variants`, `suppliers`, `customers` |
| **M3** | Units & Packaging | `unit_categories`, `units`, `unit_conversions`, `product_unit_settings`, `inventory_packages`, `package_movements` |
| **M4** | Central Inventory | `godowns`, `locations`, `stock_balances`, `stock_movements`, `transfers`, `adjustments`, `reservations` |
| **M5** | Purchase & GRN | `suppliers`, `purchase_orders` (+items), `goods_receipts` (+items, allocations, packages) |
| **M6** | Quality | `quality_standards`, `quality_criteria`, `inspections`, `inspection_results`, `quality_dispositions` |
| **M7** | Formula Engine & BOM | `formula_types`, `formulas` (+versions), `variables`, `conditions`, `tests`, `bom_headers` (+versions, items, substitutions) |
| **M8** | Sales | `customers`, `sales_orders` (+items), `sales_allocations`, `sales_production_requirements`, `dispatches` |
| **M9** | Manufacturing | `production_orders` (+links), `production_material_requirements`, `issues`, `returns`, `consumption`, `outputs`, `output_allocations` |
| **M10** | Routes & WIP | `production_routes`, `production_route_stages`, `production_stage_assignments`, `production_stage_entries`, `transfers`, `balances`, `rejections` |
| **M11** | Reports & Dashboards | 10 operational report groups, 5 KPI dashboards, queued CSV/PDF exports (`ExportReportJob`) |
| **M12** | Controls | `approvals`, `audit_logs`, `attachments`, `notifications`, `document_sequences` |
| **M13** | Platform & UI | Blade shell, Tailwind 4 design tokens, `.erp-table` grids, Alpine.js, light/dark theme, SweetAlert2 toasts |

---

### Complete Phase 0–27 Catalog

| Phase | Title | Status | Plain-English Summary & Key Deliverables |
|---|---|---|---|
| **Phase 0** | Environment & Skeleton | ✅ Complete | Laravel 12.75.0 on PHP 8.2, MariaDB/MySQL `textile_erp` connection, Vite 6.4.6 + Tailwind 4 build, Apache serving, and `run-tests.ps1`. |
| **Phase 1** | Platform Shell, Auth, RBAC & UI System | ✅ Complete | Breeze login, Spatie RBAC (`viewer`, `operator`, `manager`, `admin`, `super-admin`), `SetCurrentCompany` scoping, light/dark theme, `config/navigation.php`, and route-derived `AuthzMatrixTest`. |
| **Phase 2** | Dynamic Masters & Audit Trail | ✅ Complete | `Product Type → Category → Product → 8 Typed Attributes → VariantEngine` (`SKU`/`barcode` scoped per company), `Supplier` & `Customer` soft-deletes, and global `AuditObserver` (`audit_logs`). |
| **Phase 3** | Units & Packaging | ✅ Complete | Global `UnitCatalogueSeeder` (9 categories, 29 units, 52 conversions), `UnitConverter` dimension guard, product-specific overrides, and `PackageService` (`split`, `offcut`, `transfer`, `merge`, append-only `package_movements`). |
| **Phase 4** | Inventory Ledger Core | ✅ Complete | Single-writer `StockPostingService` with atomic transactions and `lockForUpdate()`, Godowns & Racks (`Location`), `Stock enquiry`, `Adjustments`, `Reservations`, and `PackageStockBridge`. |
| **Phase 5** | Purchase & GRN | ✅ Complete | Mixed-item `Purchase Orders`, approval workflow, gate `GRN` receipts splitting `accepted / rejected / held`, auto-destination rack suggestion with audited overrides, and `allocated == accepted` guard. |
| **Phase 6** | Quality Control | ✅ Complete | Scope-matched `quality_standards` & criteria, `inspections` with snapshotted bands, `QualityService::disposition()` locking held stock until `Release / Rework / Reject`, and drag-and-drop test certificates. |
| **Phase 7** | Formula Engine & BOM | ✅ Complete | Restricted AST `FormulaLexer` → `FormulaParser` → `FormulaEvaluator` (no `eval()`), versioned formulas with mandatory test-case runner, cycle-checked multi-level `BomService`, and `BomExplosionService`. |
| **Phase 8** | Sales & Dispatch | ✅ Complete | `SalesOrderService` with live `available = on-hand − reserved` preview, `SalesAllocationService` reservations, `SalesProductionRequirementService` shortfall links, and atomic `DispatchService`. |
| **Phase 9** | Manufacturing | ✅ Complete | Order-based & stock-based `ProductionOrderService` (`MO-`), department method policies, `ProductionMaterialService` (`consumed = issued − returned − wastage`), and `ProductionOutputService` excess-output allocation. |
| **Phase 10** | Routes & WIP | ✅ Complete | Configurable `production_routes` (`RouteResolver` specificity), single-writer `WipPostingService` (`production_stage_entries` + `balances`), partial stage transfers, rework/scrap buckets, and stage ageing on `/wip`. |
| **Phase 11** | Reports, Dashboards, Approvals & Controls | ✅ Complete | 10 report groups + 5 KPI dashboards, queued CSV/PDF exports (`ReportExportService`), `ApprovalService`, `NotificationService`, `DocumentSequenceService`, and centralized `AttachmentService`. |
| **Phase 12** | Hardening & UAT | ✅ Complete | `SecurityHardeningTest` (`auth` coverage, upload/export rate limiters, tenant isolation), composite index verification, `agent/RUNBOOK.md`, and full UAT against domain invariants. |
| **Phase 13** | Human-First Plain-Language UI | ✅ Complete | Interactive 6-step mill workflow visual on Dashboard, plain-English `"What happens next"` status storylines, zero-jargon labels, and inline calculation breakdowns. |
| **Phase 14** | Quick-Access Shop-Floor Console | ✅ Complete | Universal `Ctrl+K` command search (scoped by company & permission), printable barcode/QR roll & job-card slips, and tablet/glove-friendly `/floor` quick-action console. |
| **Phase 15** | Guided Onboarding, Traceability & Handbooks | ✅ Complete | 5-step **First-Mill Setup Wizard** (`/onboarding`), end-to-end **Yarn-to-Buyer Traceability Tree**, and 5 role-specific cheat-sheets (`/handbooks`). |
| **Phase 16** | Super-Admin Control Plane | ✅ Complete | `x_*` control tables (`x_business_profiles`, `x_module_toggles`, `x_tenant_limits`, `x_rule_overrides`, `x_control_audits`), `EnsureSuperAdmin` boundary, `SuperAdminControlResolver`, and `EnforceTenantControls`. |
| **Phase 17** | Super-Admin Software Studio | ✅ Complete | Per-company `x_custom_menus` (XSS-safe URLs), `x_tenant_branding` (logo, colours, tagline), `x_custom_fields` + values on core entities, and `x_dashboard_widgets` banners. |
| **Phase 18** | Operational Bills & 4-Preset Printable UI | ✅ Complete | `x_document_templates` + split-screen WYSIWYG live customizer switching `classic_a4`, `modern_minimal_saas`, `thermal_80mm`, and `detailed_traceability` presets across GRN, Dispatch, PO, and Job Card prints. |
| **Phase 19** | Trash, Restore & Permanent JSON Backup | ✅ Complete | Unified `/trash` UI across 5 `SoftDeletes` models, `TrashService` one-click restore, mandatory permanent JSON backups under `storage/app/trash-backups/` before `forceDelete()`, and `trash:purge` retention command. |
| **Phase 20** | Separated DB Config & Cache Clear | ✅ Complete | `x_company_connections` with encrypted passwords, `CompanyDatabase` fallback seam, read-only **Test Connection** (`SELECT 1` + table count), and one-click `POST /superadmin/cache/clear`. |
| **Phase 21** | Menu Search & 3-Month Activity Log | ✅ Complete | Alpine sidebar menu search (`/` shortcut) filtering only permitted DOM items for every login, plus Super-Admin **3-Month Activity Log** (`/superadmin/activity`) merging `x_control_audits` + `audit_logs` with CSV export. |
| **Phase 22** | Staff Management Module | ✅ Complete | Dedicated `Staff` module (`staff`, `staff_salaries` with auto-computed `net`, `staff_expenses`), optional `user_id` login link & safe role assignment, Super-Admin "This company / All companies" split toggle, and deactivate-on-history guard. |
| **Phase 23** | Company CRUD On/Off Switch | ✅ Complete | `x_business_profiles.allow_crud` toggle, `crudEnabled()` Blade helper hiding all Create/Edit/Delete controls, and `EnforceTenantControls` `403` write block while keeping View, Reports, Print, and Exports active. |
| **Phase 24** | Human-Error Sweep & Ergonomics Pass | ✅ Complete | `PreventBackHistory` cache-control headers after logout, friendly `419` CSRF-expired redirect, deactivated-company login guard, **Display-only mode** banner, and `HumanLoginMatrixTest` + `HumanInteractionTest`. |
| **Phase 25** | Company Login Detail Control Center | ✅ Complete | `users.last_login_at` / `must_change_password` / `is_active` / `password_changed_at` (additive), `x_user_controls` block & lockout counters, and `/superadmin/companies/{company}/users` — create, edit, reset password (shown once), change role, block/unblock, revoke sessions, and force a password change, every action reason-stamped into `x_control_audits` (`control_area = login`). |
| **Phase 26** | Per-Company Login Policies & Session Rules | ✅ Complete | `x_login_policies` per company (minimum password length, password expiry, wrong-attempt lockout, session length, "Remember me", change-on-first-login) read through `SuperAdminControlResolver::loginPolicy()` and enforced by `LoginRequest`, `PasswordPolicyService`, the `EnforceLoginPolicy` middleware and a friendly `/force-password` screen — edited from card **"7. Login & Session Policy"** with a `control_area = login_policy` audit. |
| **Phase 27** | Super-Admin "Login As" (Impersonation) | ✅ Complete | `POST /superadmin/companies/{company}/users/{user}/login-as` opens any company login behind rails (never a Super-Admin, never cross-company, never a suspended company, never a blocked login) and records the visit in `x_impersonations` with a permanent banner + one-click leave. `EndImpersonation` denies the whole console while visiting, `impersonation.leave` can never be trapped by a frozen/display-only/suspended company, and every change is dual-audited: `x_control_audits` (`control_area = impersonation`) plus `audit_logs.acting_as` naming the real Super-Admin as author. |
| **Phase 28** | Plans, Feature Bundles & Usage Metering | ✅ Complete | Global plan catalogue (`x_subscription_plans`) of module bundles + quotas, one plan per company (`x_company_plans`) with an optional trial countdown, and advisory usage counters (`x_usage_counters`) bumped at existing write points. A plan fills what is not manually set — a kill-switch or quota always wins and is flagged — an expired trial reuses `read_only_freeze`, and card **"8. Plan, Trial & Usage"** shows plan picker, trial dates and five 80%/100% usage bars with a `control_area = plan` audit. |
| **Phase 29** | Custom UI Studio II (Theme, Branded Login & Dashboard Layout) | ✅ Complete | One-row-per-company presentation bundle (`x_ui_themes`) — theme preset, comfortable/compact density, light/dark default, sidebar default, branded sign-in headline/subtext/logo/background, locale + date/number formats — rendered as **CSS custom properties** so one `npm run build` serves every theme (§11.6). The sign-in page and both layouts fall back to today's exact markup when no theme row exists, `erp_date()`/`erp_number()` change only rendered strings, and Studio tab **"9. Theme & Layout"** adds a dashboard layout builder (`sort_order`, `is_visible`, `column_span`, `area` on `x_dashboard_widgets`) with an Alpine live sample — every save reason-stamped into `x_control_audits` (`control_area = ui_theme` / `studio_widget`). |
| **Phase 30** | Company Lifecycle (Provisioning, Trials, Suspension & Offboarding Export) | ✅ Complete | One-step tenant provisioning (`CompanyProvisionService`), trial extend (1–90 days forward) & convert to paid start (`CompanyPlanService`), audited suspension/unsuspension (`CompanyLifecycleService` + `companies.suspended_*` metadata + `LoginRequest`/`EnforceTenantControls`/impersonation blocks), and secret-free JSON offboarding bundle download (`CompanyOffboardService`). |
| **Phase 31** | System Pages (Error, Coming Soon, Maintenance & Status) | ✅ Complete | Theme-aware branded error pages (`401`, `403`, `404`, `419`, `429`, `500`, `503`), `GET /coming-soon/{feature?}`, tenant notice pages (`system/suspended`, `system/maintenance`), and Super-Admin read-only `GET /superadmin/system-status` runtime/DB/migration health page. |

---

### Plain-English Milestone Deep-Dive

#### 1. Core Foundation, Masters & Unit Integrity (Phases 0–3)
Phases 0 through 3 build the Laravel 12 + Tailwind 4 + Alpine.js shell, Spatie RBAC, company/branch/department/section hierarchy, and dynamic textile masters. Products support 8 typed attributes (`text`, `number`, `decimal`, `dropdown`, `multiselect`, `bool`, `date`, `measurement`) and automatic `VariantEngine` SKU combinations. `UnitConverter` enforces physical dimension safety (`kg ↔ g` allowed, `kg ↔ m` blocked unless overridden per product), while `PackageService` tracks individual rolls, bales, and cones through splits, offcuts, and transfers.

#### 2. Warehouse Ledger, Gate Receipts & Quality Control (Phases 4–6)
Phases 4 through 6 connect purchasing to the warehouse. Approved Purchase Orders (`PO`) feed Goods Receipt Notes (`GRN`) that split incoming deliveries into `accepted`, `rejected`, and `held` quantities and suggest optimal godown racks. `StockPostingService` writes every inward, outward, transfer, adjustment, and reservation atomically with row-level locking. Held stock remains invisible to floor issue until `QualityService` records a completed inspection against `quality_standards` and posts a `Release`, `Rework`, or `Reject` disposition.

#### 3. Formulas, BOMs, Sales, Manufacturing & WIP (Phases 7–10)
Phases 7 through 10 power mill production and customer fulfilment. A restricted AST `FormulaEngine` (no `eval()`) evaluates textile calculations with wastage and unit checks, feeding cycle-guarded multi-level `BomService` recipes. Sales Orders (`SO-`) check live `available = on-hand − reserved` stock, reserve rolls, or trigger Manufacturing Orders (`MO-`) for shortfalls. `ProductionMaterialService` enforces `consumed = issued − returned − wastage`, `ProductionOutputService` allocates excess output cleanly, and `WipPostingService` tracks semi-finished quantities stage-by-stage (`Weaving → Dyeing → Finishing → Packing`) with partial moves, rework loops, and stage ageing.

#### 4. Reports, Controls & Security Hardening (Phases 11–12)
Phases 11 and 12 deliver 10 operational report groups, 5 KPI dashboards, queued CSV/PDF exports (`ExportReportJob`), `ApprovalService`, `NotificationService`, `DocumentSequenceService`, and centralized `<x-attach-drop>` file management. `SecurityHardeningTest` verifies authentication on every non-public route, upload/export rate limiting, and composite MariaDB index performance, documented in `agent/RUNBOOK.md`.

#### 5. Human-First UI, Shop-Floor Console & Onboarding (Phases 13–15)
Phases 13 through 15 make the software effortless for non-technical mill staff. Screens display plain-English status storylines and live math previews, `Ctrl+K` searches across SKUs, rolls, POs, GRNs, MOs, and SOs, `/floor` provides glove-friendly tablet action buttons and barcode/QR slips, `/onboarding` tracks a 5-step First-Mill Setup Wizard, `/handbooks` offers role cheat-sheets, and the traceability tree maps any finished roll from yarn supplier to buyer dispatch.

#### 6. Super-Admin Control Plane, Studio & Print Presets (Phases 16–18)
Phases 16 through 18 give the platform Super-Admin a dedicated `/superadmin/*` control room backed by `x_*` tables. Super-Admin can switch business modes (`standard_mill`, `b2b_wholesale`, `job_work`), enforce quotas and module kill-switches, customize tenant branding, custom menus, custom fields, and dashboard widgets in the Software Studio, and switch operational printouts between 4 quantity-only presets (`classic_a4`, `modern_minimal_saas`, `thermal_80mm`, `detailed_traceability`) in a live split-screen previewer.

#### 7. Governance, Staff HR, Display-Only Mode, Ergonomics & Login Rules (Phases 19–28)
Phases 19 through 28 complete enterprise governance and daily reliability: `/trash` restores soft-deleted records or saves permanent JSON backups before `forceDelete()`/`trash:purge`; `x_company_connections` supports manual per-company DB routing with a read-only Test Connection probe; one-click cache clear refreshes resolvers safely; every login gets sidebar menu search (`/`) while Super-Admin gets a 3-month unified Activity Log; the `Staff` module tracks salaries (`net = basic + allowances - deductions`) and expenses with optional login links; `allow_crud` toggles Display-Only Mode; Phase 24 hardens logout cache headers (`PreventBackHistory`), `419` CSRF recovery, and deactivated-company login guards; Phase 25 gives Super-Admin a full **Company Login Detail Control Center** (`/superadmin/companies/{company}/users`) to create, edit, reset passwords, change roles, block/unblock, revoke sessions, and force password changes — every action reason-stamped into `x_control_audits`; Phase 26 lets Super-Admin set **per-company sign-in rules** (`x_login_policies`: password length and expiry, wrong-attempt lockout, session length, "Remember me", change-on-first-login) enforced on the login path, on every authenticated request, and on every password form; and Phase 27 adds **"Login As"** — open any company login, work as that person behind hard rails, and always come back, with every visit reason-stamped into `x_impersonations` and every change still attributed to the real Super-Admin; and Phase 28 adds **plans, feature bundles and usage metering** — assign a plan per company, let its module bundle and quotas apply only where no manual control is set, track a trial that freezes writes when it expires, and watch five usage bars warn at 80% before the existing quota guard refuses at 100%; and Phase 29 adds **Custom UI Studio II** — restyle the whole app per company with theme presets and density rendered as CSS variables (no per-theme build), brand the sign-in screen with a tenant headline/logo/background, choose locale/date/number formats for display only, and arrange the dashboard's KPI and widget tiles (order, hidden/visible, width, area) from Studio tab **"9. Theme & Layout"**, every save audited with a reason.

---

### Super-Admin `x_*` Control Tables & 4 Print Presets Reference

All platform-level customization tables share the `x_` prefix inside `textilerp` (behind `config('superadmin.connection')`) and record immutable `x_control_audits` entries on every change:

| Table | Purpose & Key Controls |
|---|---|
| `x_business_profiles` | Per-company business mode (`standard_mill`, `b2b_wholesale`, `job_work`), B2B bulk/pack rules, `operational_status`, and `allow_crud` Display-Only toggle. |
| `x_module_toggles` | Enable or disable individual operational modules (`purchase`, `quality`, `formulas`, `bom`, `production`, `sales`, `wip`, `reports`) per company. |
| `x_tenant_limits` | Hard quotas (`max_users`, `max_branches`, `max_godowns`, `max_products`, `max_attachment_mb`, `max_daily_orders`, `allow_negative_stock_exception`). |
| `x_rule_overrides` | Per-company `max_wastage_pct`, formula rounding/precision overrides, mandatory QC before issue, custom `PO-`/`MO-`/`SO-` prefixes, and approval thresholds. |
| `x_custom_menus` | Per-company extra sidebar groups/sub-menus with optional `required_permission` and XSS-safe URL validation. |
| `x_tenant_branding` | White-label `display_name`, `tagline`, `logo_path`, `primary_color`, `accent_color`, and custom login/footer text. |
| `x_custom_fields` & `values` | Dynamic typed fields (`text`, `number`, `decimal`, `date`, `select`, `checkbox`) attached to products, orders, suppliers, and customers. |
| `x_dashboard_widgets` | Per-company announcement banners, SOP links, and custom KPI shortcut cards rendered on `dashboard.blade.php`. |
| `x_document_templates` | Per-company print preset (`classic_a4`, `modern_minimal_saas`, `thermal_80mm`, `detailed_traceability`), paper size (`A4`, `A5`, `80mm`), QR/signature/batch toggles. |
| `x_retention_settings` | Configurable `trash_days` (default `30`) governing `trash:purge` after permanent JSON backup verification. |
| `x_company_connections` | Manual per-company DB configuration (`driver`, `host`, `port`, `database`, encrypted `password`, `is_active`) with read-only `SELECT 1` connection probe. |
| `x_user_controls` | Per-login Super-Admin control row (`blocked_reason`, `blocked_at`, `blocked_by`, `failed_attempts`, `locked_until`) created lazily on the first block or lockout. |
| `x_control_audits` | Immutable append-only audit trail recording actor, target company, control area, before/after JSON, reason, and IP address. |

**Four Quantity-Only Printable Presets (Phase 18):**
1. **Classic A4 Challan (`classic_a4`):** Traditional mill header with logo, bold document title, side-by-side party/ship-to blocks, quantity/weight table, and Authorized Signatory box.
2. **Modern Minimal SaaS Bill (`modern_minimal_saas`):** High-whitespace 12-column card layout with soft accent header, pill status badges, alternating rows, and crisp footer notes.
3. **Compact 80mm Shop-Floor Thermal Slip (`thermal_80mm`):** Narrow `80mm` roll layout with centered mill header, dashed dividers, stacked SKU/quantity lines, and high-contrast QR/barcode footer.
4. **Detailed Audit & Traceability Receipt (`detailed_traceability`):** Full A4 sheet displaying linked PO/GRN/Inspection/Batch/Roll numbers, QA hold verdict summary, and sign-off trail.

**Supported Operational Print Routes & Document Types (`XDocumentTemplate::DOC_TYPES`):**
- `grn_receipt` → `purchase.grns.print` (`permission:purchase.view`) — Gate Goods Receipt Note slip.
- `purchase_slip` → `purchase.orders.print` (`permission:purchase.view`) — Purchase Order operational slip.
- `dispatch_bill` → `sales.dispatches.print` (`permission:sales.view`) — Customer Dispatch challan/bill.
- `production_jobcard` → `production.orders.slip` (`FloorConsoleController::jobCardSlip`) — Shop-floor Manufacturing Job Card slip.
- `all` — Company-wide default fallback template when a specific document type has no custom override.

All four print views share `resources/views/print/_preset-styles.blade.php` and `resources/views/print/_barcode.blade.php`, ensuring the WYSIWYG preview iframe (`/superadmin/companies/{company}/templates/preview`) matches printed output identically.

---

## 5. Core Domain Engines & Mathematical Invariants

Every operational module in TextileERP is built around pure or framework-light domain services under `app/Support/` (`Audit`, `Masters`, `Units`, `Inventory`, `Purchase`, `Quality`, `Formula`, `Bom`, `Sales`, `Production`, `Wip`, `Controls`, and `Reports`). Controllers stay thin—validating HTTP input via FormRequests and delegating all state transitions, row-level locking, unit conversions, and ledger writes to these services. Across all engines, quantities are stored at `decimal(20,6)` precision (`PRECISION = 6`), financial/accounting ledgers are explicitly out of scope, and all sensitive mutations execute inside atomic `DB::transaction()` blocks.

```mermaid
flowchart TB
    subgraph Foundation["Foundation & Governance"]
        CC["CurrentCompany"]
        AL["AuditLogger / AuditObserver"]
        UC["UnitConverter"]
        DS["DocumentSequenceService"]
        AS["ApprovalService"]
        NS["NotificationService"]
    end

    subgraph Ledgers["Single-Writer Ledgers"]
        PS["PackageService (Package Journal)"]
        SPS["StockPostingService (Stock Ledger)"]
        PSB["PackageStockBridge"]
        WPS["WipPostingService (WIP Ledger)"]
    end

    subgraph Operations["Operational Engines"]
        PO["PurchaseOrderService / GoodsReceiptService"]
        QS["QualityService"]
        FE["FormulaEngine / BomExplosionService"]
        SO["SalesOrderService / SalesAllocationService / DispatchService"]
        MO["ProductionOrderService / ProductionMaterialService / ProductionOutputService"]
    end

    PO -->|"accepted qty"| SPS
    PO -->|"package birth"| PS
    PO -->|"addressing"| PSB
    PSB --> SPS
    PSB --> PS
    QS -->|"release only"| SPS
    FE -->|"exploded qty"| MO
    SO -->|"reserve / release / issue"| SPS
    SO -->|"partialIssue"| PS
    MO -->|"issue / return / good output"| SPS
    MO -->|"start / stage / output / close"| WPS
    UC --> PO
    UC --> FE
    UC --> SO
    UC --> MO
    AS --> DS
    AS --> NS
```

### 5.0 Cross-Cutting Domain Contract

All domain services follow a uniform operational contract:
1. **Operator-Fixable Exceptions:** Services throw module-specific checked exceptions (`VariantException`, `UnitConversionException`, `PackageException`, `InventoryException`, `PurchaseException`, `QualityException`, `FormulaException`, `BomException`, `SalesException`, `ProductionException`, `WipException`, `ControlsException`, `AttachmentException`) so controllers flash plain-language guidance rather than returning HTTP 500 errors.
2. **Decimal Precision:** Every quantity calculation rounds half-up to `6` decimal places (`PRECISION = 6`), matching `decimal(20,6)` database columns and preventing floating-point drift across partial issues, splits, and unit conversions.
3. **Company Scoping:** Every service verifies that referenced masters (`Product`, `ProductVariant`, `Godown`, `Location`, `Supplier`, `Customer`, `Department`, `ProductionStage`, `Unit`) belong to the active `company_id` and are active where required.

---

### 5.1 Organisation Scoping & Audit Trail

Multi-company isolation and tamper-evident change tracking are enforced at the infrastructure boundary before any domain service executes.

#### Company Context (`CurrentCompany`)
`App\Support\CurrentCompany` is an immutable per-request value object resolved once by `SetCurrentCompany` middleware and bound into the Laravel service container:
- Holds `public readonly ?Company $company` (`null` only for guests or first-run installations with no companies).
- Exposes `CurrentCompany::none()`, `isSet(): bool`, `id(): ?int`, and `name(): ?string`.
- Domain services require an explicit `company_id` (falling back to `$actor->company_id` or `CurrentCompany::id()`), and reject cross-company entity references with domain exceptions (`403` in HTTP controllers, `404` on foreign route-model bindings).

#### Global Audit Pipeline (`AuditLogger` & `AuditObserver`)
`App\Support\Audit\AuditObserver` is attached globally in `AppServiceProvider` to every mutable model registered in `config/audit.php` (`auditable` and `morph_map`). Append-only ledgers and derived balance tables (`stock_movements`, `stock_balances`, `package_movements`, `production_stage_entries`, `production_stage_balances`) are intentionally excluded from `AuditObserver` because the ledger rows themselves are immutable historical records.

Key guarantees enforced by `AuditObserver` and `AuditLogger`:
1. **No Timestamp Noise:** `AuditObserver::updated()` computes `array_diff(array_keys($model->getChanges()), ['created_at', 'updated_at', 'deleted_at'])`. If the diff is empty, no `AuditLog` row is written.
2. **Before / After / Changed Snapshots:** `AuditLogger::snapshot()` uses `attributesToArray()` (automatically respecting Eloquent `$hidden` attributes) and records `before`, `after`, and `changed` key maps. On `created`, `before` is `null`; on `deleted`, `after` is `null`.
3. **Sensitive Key Redaction:** `AuditLogger::redact()` replaces any non-null key listed in `config('audit.redact')` with `'***redacted***'`, preserving the key in the diff shape without leaking secrets.
4. **Transaction Atomicity:** `AuditObserver` callbacks run inside the same database transaction as the model save. If a domain operation rolls back, its audit row rolls back with it.
5. **Contextual Metadata:** `AuditLogger::log()` captures `company_id`, `user_id` (`Auth::id()`), `auditable_type` (mapped via `config('audit.morph_map')`), `auditable_id`, `action` (`created`, `updated`, `deleted`), `ip_address`, `user_agent`, and `url`.

| Audit Aspect | Handled By | Behaviour |
|---|---|---|
| Global model hooks | `AuditObserver` | Registered in `AppServiceProvider` for `config('audit.auditable')` |
| Timestamp-only saves | `AuditObserver::updated()` | Skipped when only `created_at` / `updated_at` / `deleted_at` changed |
| Password / secret keys | `AuditLogger::redact()` | Masked to `'***redacted***'` for keys in `config('audit.redact')` |
| Direct business events | `AuditLogger::log()` | Used for non-CRUD events such as GRN destination overrides |
| Append-only ledgers | Excluded from `AuditObserver` | `stock_movements`, `package_movements`, `production_stage_entries` are immutable |

---

### 5.2 Dynamic Masters & Variant Engine

Textile items (yarns, grey fabrics, dyed fabrics, trims) require heterogeneous technical specifications (count, GSM, width, shade, weave) without schema migrations per product type.

#### Typed Attribute Validation (`TypedAttributeValidator`)
`App\Support\Masters\TypedAttributeValidator` is the single authority for validating and canonicalising dynamic product attributes, returning an immutable `App\Support\Masters\TypedValues` result (`errors` + `normalized` map):

| Data Type | Canonicalisation & Validation Rule | Numeric Mirror (`value_num`) |
|---|---|---|
| `text` | Trimmed scalar string up to `MAX_TEXT_LENGTH` (`65535`) | `null` |
| `number` | Strict whole integer | Integer cast to numeric |
| `decimal` | Finite numeric value | Float cast |
| `measurement` | Numeric value $\ge 0$ | Float cast |
| `dropdown` | Must match an active option of the `ProductAttribute` | `null` |
| `multiselect` | Non-empty array where every element is a valid option; JSON-encoded on save | `null` |
| `bool` | Canonical `'1'` or `'0'` | `null` |
| `date` | Parseable date normalised to `Y-m-d` | `null` |

`TypedAttributeValidator::validate(Product $product, array $input)` enforces three structural guards:
- Blank values fail if `is_required` is `true`.
- Inactive attributes (`is_active = false`) cannot be set on new or updated payloads (preserving existing historical values when untouched).
- Unknown attribute codes not belonging to the product's `company_id` are rejected (`Unknown attribute [code]`), preventing payload smuggling.
- `laravelRules(int $companyId)` mirrors these rules (`attributes.{code}`) for FormRequest pre-validation.

#### Variant Generation & Identity (`VariantEngine`)
`App\Support\Masters\VariantEngine` generates and synchronises `ProductVariant` rows from option-based axes (`is_variant = true` and `data_type` in `ProductAttribute::TYPE_OPTION_BASED`, ordered by `code`):

```mermaid
flowchart LR
    A["Active Variant Axes<br/>(is_variant=true, option-based)"] --> B["Cartesian Product<br/>combinations()"]
    B --> C["Deterministic Hash<br/>sha1(attrId=val|...)"]
    B --> D["SKU Derivation<br/>CODE-OPT1-OPT2"]
    C --> E{"Existing Variant<br/>by combo_hash?"}
    E -->|"Yes"| F["Reactivate / Keep"]
    E -->|"No"| G["Create ProductVariant"]
    H["Stale Variants<br/>(not in combinations)"] --> I["Deactivate (is_active=false)<br/>Never Delete"]
```

- **Cartesian Product & Empty Axis Guard:** If a product has zero variant axes, or any axis has zero options, `combinations()` returns `[]`, causing `sync()` to deactivate all existing variants rather than creating partial combinations.
- **Identity Invariants:**
  - `combo_hash` (`sha1` of `ksort`-ordered `attribute_id=value` pairs joined by `|`) is unique per product (`VariantEngine::hash()`).
  - `sku` (built from `product.code` + option SKU tokens, e.g., `POP1-DB-S` via `skuFor()`) is unique per company. Collisions raise `App\Support\Masters\VariantException`.
- **Deactivate vs Delete:** Variants referenced by historical inventory or orders are never deleted during `sync()`; stale combinations are marked `is_active = false` while preserving historical foreign keys. `App\Support\Masters\VariantSyncResult` reports exact created, reactivated, and deactivated counts.

---

### 5.3 Unit Converter & Package Journal

Textile mills buy yarn in kilograms or cones, weave fabric in metres, and dispatch rolls or bales. `App\Support\Units\UnitConverter` and `App\Support\Units\PackageService` enforce dimensional safety and physical container tracking.

#### Three-Tier Unit Resolution (`UnitConverter`)
`UnitConverter::convert()` and `UnitConverter::factor()` resolve conversion multipliers in strict priority order, rounding results half-up to `UnitConverter::PRECISION = 6` decimal places:
1. **Identity:** If `$fromUnit->id === $toUnit->id`, returns `1.0` immediately.
2. **Product-Specific Override (`ProductUnitConversion`):** Active `(product_id, from_unit_id, to_unit_id)` rows may bridge otherwise incompatible dimensions for a specific item (e.g., `1 ROLL = 45.5 MTR` for a specific poplin SKU).
3. **Standard Catalogue (`UnitConversion`):** Active `(from_unit_id, to_unit_id)` rows within the **same** convertible `UnitCategory`.

**Dimension & Package Guards (`UnitConversionException`):**
- Inactive units are refused (`Unit {code} is deactivated`).
- Units belonging to non-convertible categories (`UnitCategory::is_convertible === false`, i.e., package/container types like `ROLL`, `BALE`, `CONE`) cannot convert through the standard catalogue; they require a `ProductUnitConversion`.
- Cross-category conversions (e.g., `KG` $\leftrightarrow$ `MTR`) are rejected with an explicit dimension-mismatch message.
- `canConvert()` provides a non-throwing boolean check for UI hints and form guards.

#### Package Lifecycle & Append-Only Journal (`PackageService`)
`PackageService` manages individual physical containers (`InventoryPackage`, typed as `QUANTITY_STANDARD` or `QUANTITY_ACTUAL`) and records every state change in `PackageMovement`:

- **Unit Role Enforcement:** `package_type_id` must belong to a non-convertible packaging category (`is_convertible === false`), whereas `stock_unit_id` must belong to a convertible measurement category (`is_convertible === true`).
- **11 Journaled Movement Types:**

| Movement Type | Direction / Effect | Key Guard |
|---|---|---|
| `create` / `receipt` | `0 -> original_quantity` (`STATUS_OPEN`) | `original_quantity > 0`, valid unit roles |
| `partial_issue` | `available -= qty` | `qty <= available_quantity`, package open |
| `return` | `available += qty` | `available + qty <= original_quantity` |
| `split` / `offcut` | Parent `available -= sum(children)`, creates child `InventoryPackage`s | `parent_package_id` preserved, `sum > 0` |
| `transfer` | Updates `(godown_id, location_id)` | Target godown/location in same company |
| `merge` | Closes source packages, creates/tops target | Identical `(company, product, variant, stock_unit, package_type)` |
| `relabel` | Updates `package_code` | Unique code per company |
| `close` / `reject` | Transitions status to closed/rejected | Open package check |

- **Conservation & Lineage Invariants:** Every operation executes in one `DB::transaction()` and writes a `PackageMovement` row recording `available_before` and `available_after`. `InventoryPackage::movementBalance()` reconciles the journal to the current `available_quantity`, and homogeneous `merge()` preserves $\sum \text{available} = \sum \text{original}$.

| `PackageService` Method | Purpose | Key Invariant |
|---|---|---|
| `create()` | Birth a new package (`TYPE_CREATE` or `TYPE_RECEIPT`) | `original_quantity > 0`, `available == original` |
| `partialIssue()` | Issue partial quantity (e.g., $10\text{ m}$ off $45.5\text{ m}$ roll) | Refuses if `qty > available_quantity` |
| `returnQuantity()` | Return unused quantity back into an open package | Refuses if `available + qty > original_quantity` |
| `split()` | Carve child packages (`split` / `offcut`) from parent | `parent_package_id` set; $\sum \text{children} \le \text{parent.available}$ |
| `merge()` | Consolidate multiple open packages | Matching `(company, product, variant, stock_unit, package_type)` |
| `transfer()` | Move package to `(godown_id, location_id)` | Same-company godown & location validation |

---

### 5.4 Single-Writer Stock Ledger & Reservations

`App\Support\Inventory\StockPostingService` is the **sole writer** of `stock_movements` (append-only ledger) and `stock_balances` (derived physical balances). No other service or controller may mutate these two tables directly.

#### Ledger & Balance Equations
For every stock address key `(company_id, product_id, product_variant_id, godown_id, location_id)`:

$$\text{On-Hand Quantity} = \sum \text{signed on-hand ledger rows } (\text{inward}, \text{outward}, \text{transfer}, \text{correction})$$

$$\text{Reserved Quantity} = \sum \text{signed reservation ledger rows } (\text{reserve}, \text{unreserve})$$

$$\text{Available (Free-to-Sell) Quantity} = \text{On-Hand Quantity} - \text{Reserved Quantity}$$

#### Movement Types & Effects

| Category | `movement_type` | Effect on `on_hand` | Effect on `reserved` |
|---|---|---|---|
| On-Hand (`ON_HAND_TYPES`) | `inward` | `+quantity` | unchanged |
| On-Hand (`ON_HAND_TYPES`) | `outward` | `-quantity` | unchanged |
| On-Hand (`ON_HAND_TYPES`) | `transfer` | `-quantity` (source) / `+quantity` (dest) | unchanged |
| On-Hand (`ON_HAND_TYPES`) | `correction` | `±quantity` (signed delta, reason required) | unchanged |
| Reservation (`RESERVED_TYPES`) | `reserve` | unchanged | `+quantity` |
| Reservation (`RESERVED_TYPES`) | `unreserve` | unchanged | `-quantity` |

#### Concurrency, Immutability & Deadlock Prevention
- **Row-Level Locking:** `post()` (`receive`, `issue`, `reserve`, `release`, `correction`) and `transfer()` acquire `lockForUpdate()` on the target `StockBalance` row(s) inside `DB::transaction()`. Concurrent requests serialise, preventing double-issue or over-reservation.
- **Deterministic Transfer Locking:** `transfer()` sorts the source and destination `(godown_id, location_id)` tuples lexicographically before calling `lockForUpdate()`, eliminating AB-BA deadlocks when two opposite transfers run concurrently. It writes two linked `StockMovement` rows (`related_movement_id`) so each address's ledger independently sums to its balance.
- **NULL-Safe Balance Lookup:** Because MySQL/MariaDB treat `NULL` values as distinct in unique indexes, `StockPostingService` performs a locked `SELECT` (matching `IS NULL` for nullable `product_variant_id` and `location_id`) followed by `UPDATE` or `INSERT` inside the transaction.
- **Non-Negative Guard:** `issue()` and `transfer()` verify both `on_hand >= qty` and `available >= qty` before writing; `reserve()` verifies `available >= qty`; `release()` verifies `reserved >= qty`.
- **Immutable History:** `StockMovement` throws a `LogicException` on any Eloquent `update` or `delete` attempt. Mistakes are rectified only via `correction` movements with a mandatory non-empty `reason` and non-zero signed delta.
- **Self-Check (`violations()` / `assertInvariants()`):** Recomputes every `StockBalance` from `StockMovement` rows and throws `InventoryException` if any drift is detected.

| `StockPostingService` Method | Transaction Scope | Lock & Guard |
|---|---|---|
| `receive()` / `issue()` | Single `StockBalance` row | `lockForUpdate()`; `issue()` checks `on_hand` and `available >= qty` |
| `reserve()` / `release()` | Single `StockBalance` row | `lockForUpdate()`; `reserve()` checks `available >= qty`, `release()` checks `reserved >= qty` |
| `post()` (`correction`) | Single `StockBalance` row | Requires non-empty `reason` and non-zero signed delta |
| `transfer()` | Two `StockBalance` rows | Sorted `(godown_id, location_id)` `lockForUpdate()`; writes 2 linked rows |
| `violations()` / `assertInvariants()` | Read-only verification | Compares every `StockBalance` against $\sum \text{StockMovement}$ |

#### Package-to-Ledger Atomicity (`PackageStockBridge`)
`App\Support\Inventory\PackageStockBridge::address()` synchronises physical package placement with the central stock ledger inside one `DB::transaction()`:
- **First Addressing (`godown_id === null`):** Calls `StockPostingService::receive()` for `package.available_quantity` at the target `(godown_id, location_id)`.
- **Subsequent Move (`godown_id !== null`):** Calls `StockPostingService::transfer()` from the old address to the new address.
- **Journal Second:** Calls `PackageService::transfer()` after the ledger succeeds; if either side throws (`InventoryException` or `PackageException`), both roll back together.

---

### 5.5 Purchase Orders & GRN Split / Override Governance

Purchase and inward gate operations (`App\Support\Purchase\`) separate commercial ordering from physical receipt, quality quarantine, and rack placement.

#### Purchase Order Lifecycle & Stock-Unit Resolution (`PurchaseOrderService`)
- **Lifecycle:** `draft` $\rightarrow$ `submitted` $\rightarrow$ `approved` $\rightarrow$ `partially_received` / `received` $\rightarrow$ `closed` (or `cancelled` only when zero GRNs exist).
- **Mixed Item Classifications:** Lines carry explicit classifications (`PurchaseOrderItem::CLASSIFICATIONS`: `raw_material`, `stage_material`, `finished_good`, `consumable`).
- **Stock-Unit Guard (`resolveStockUnit()`):** Resolves the authoritative `stock_unit_id` from `ProductUnitSetting`, refusing unconfigured packaging units and blocking unit drift if prior PO/GRN records for the same product already established a different stock unit.

```mermaid
stateDiagram-v2
    [*] --> draft
    draft --> submitted
    submitted --> approved
    approved --> partially_received: "Partial GRN Posted"
    partially_received --> received: "All Pending Qty Received"
    approved --> received: "Full GRN Posted"
    received --> closed
    draft --> cancelled
    submitted --> cancelled
    approved --> cancelled: "Only if 0 GRNs exist"
```

#### GRN Partition, Destination Suggestion & Override (`GoodsReceiptService`, `DestinationSuggestionService`)
When a Goods Receipt Note (`GRN`) is drafted via `createDraft()` and posted via `GoodsReceiptService::post()`:

```mermaid
flowchart LR
    GRN["GRN Line (received)"] --> Acc["accepted_quantity<br/>Sum(allocations) == accepted"]
    GRN --> Hold["held_quantity<br/>(Excluded from Stock)"]
    GRN --> Rej["rejected_quantity<br/>(Never Enters Stock)"]
    Acc --> Sug{"DestinationSuggestionService<br/>isOverride()?"}
    Sug -->|"No (or bin refinement)"| Post["StockPostingService::receive()"]
    Sug -->|"Yes (godown/location changed)"| Perm["Require purchase.approve<br/>+ Reason + AuditLogger"]
    Perm --> Post
    Hold --> QA["QualityService::disposition()"]
```

1. **Line Quantity Partition:** Every `GoodsReceiptItem` partitions incoming goods into three mutually exclusive buckets:
   $$\text{received\_quantity} = \text{accepted\_quantity} + \text{rejected\_quantity} + \text{held\_quantity}$$
   - `accepted_quantity`: Enters usable stock immediately via `StockPostingService::receive()`.
   - `held_quantity`: Quarantined for Quality inspection; **excluded from `stock_balances`** and un-issuable until released by `QualityService`.
   - `rejected_quantity`: Never enters stock.
2. **Split Allocation Identity:** Every GRN line's `GoodsReceiptAllocation` rows (converted to `stock_unit_id` via `UnitConverter`) must satisfy:
   $$\sum \text{allocation.stock\_quantity} = \text{accepted\_quantity}$$
   If `accepted_quantity == 0`, allocations must be empty. Over-allocation or under-allocation is rejected before any ledger write.
3. **5-Tier Destination Suggestion (`DestinationSuggestionService::suggest()`):**
   - Tier 1 (`RULE_PO_LINE_TARGET`): Active `target_godown_id` / `target_location_id` on the linked `PurchaseOrderItem`.
   - Tier 2 (`RULE_PRODUCT_DEFAULT`): Active `default_godown_id` / `default_location_id` on the `Product`.
   - Tier 3 (`RULE_CLASSIFICATION_DEFAULT`): `stage_material` $\rightarrow$ active `DYE` godown; all others $\rightarrow$ active `MAIN` godown.
   - Tier 4 (`RULE_COMPANY_FALLBACK`): First active godown in the company.
   - Tier 5 (`RULE_NONE`): No active godown exists.
4. **Override Governance (`DestinationSuggestionService::isOverride()`):**
   - Changing `godown_id` from the suggestion, or changing `location_id` when a specific `suggestedLocationId` was non-null, is classified as an **override**.
   - Refining `location_id` from `null` to a specific bin inside the suggested godown is **not** an override.
   - Overrides require `purchase.approve` permission, a mandatory reason, and emit an explicit `AuditLogger` record.
5. **GRN Package Birth:** Optional `GoodsReceiptPackage` specs create `InventoryPackage` rows via `PackageService::create()` (`TYPE_RECEIPT`) and address them via `PackageStockBridge::address()` without double-posting stock.

---

### 5.6 Quality Standards & Hold Workbench Equation

`App\Support\Quality\QualityService` governs incoming and in-process quality inspections and controls the release of quarantined GRN holds.

```mermaid
stateDiagram-v2
    [*] --> GRN_Hold: "GRN Posted (held_quantity > 0)"
    GRN_Hold --> Inspected: "Inspection Completed<br/>(accepted + rejected + held == inspected)"
    Inspected --> Released: "disposition='release'<br/>-> StockPostingService::receive()"
    Inspected --> Reworked: "disposition='rework'<br/>-> No Stock Posted"
    Inspected --> Rejected: "disposition='reject'<br/>-> No Stock Posted"
```

#### Standards & Immutable Inspection Snapshots
- **Context Matching (`QualityStandard::appliesToContext()`):** Standards scope cleanly across four axes: `all`, `product_type`, `product`, and `receipt`.
- **Result Snapshot:** `QualityService::saveResults()` copies each `QualityCriterion`'s `criterion_name`, expected band, and `is_pass` evaluation onto `InspectionResult`. Editing or retiring a `QualityCriterion` later never alters historical inspection results.
- **Completion Partition:** `Inspection` completion enforces `inspected_quantity = accepted_quantity + rejected_quantity + held_quantity`, requires all mandatory criteria to be recorded, and blocks verdicts that contradict failed mandatory readings.

#### Hold Workbench Equation & Concurrency
Because GRN `held_quantity` never entered `stock_balances`, `QualityService::disposition()` consumes the hold rather than reversing a stock entry:

$$\text{goods\_receipt\_item.held\_quantity} = \text{released} + \text{reworked} + \text{rejected} + \text{remaining}$$

- **Inspection Gate:** No `release`, `rework`, or `reject` disposition is permitted unless linked to a completed `Inspection` belonging to the **same** company and **same** `GoodsReceiptItem` (foreign, unlinked, or draft inspections throw `QualityException`).
- **Single-Path Stock Entry:** Only `QualityDisposition::DISPOSITION_RELEASE` calls `StockPostingService::receive()` at the chosen `(godown_id, location_id)`. `rework` and `reject` post **zero** stock movements, preventing rework loops from double-counting inventory.
- **Concurrent Hold Lock:** `QualityService::disposition()` locks the `GoodsReceiptItem` row with `lockForUpdate()` inside `DB::transaction()`, guaranteeing that concurrent dispositions serialise and cannot overspend `remaining`. If `StockPostingService::receive()` or the `QualityDisposition` insert fails, the entire transaction rolls back.

| Disposition Type | Stock Ledger Impact | Hold Balance Impact | Required Inputs |
|---|---|---|---|
| `release` | `StockPostingService::receive()` | `released += qty`, `remaining -= qty` | `inspection_id`, `godown_id`, `reason`, `qty` |
| `rework` | None (prevents double-count) | `reworked += qty`, `remaining -= qty` | `inspection_id`, `reason`, `qty` |
| `reject` | None | `rejected += qty`, `remaining -= qty` | `inspection_id`, `reason`, `qty` |

---

### 5.7 Safe Formula AST Lexer/Parser & BOM Explosion

Textile recipes (warp/weft consumption, dye bath percentages, shrinkage allowances) use user-defined mathematical formulas. TextileERP **never uses `eval()`**; instead it compiles expressions through a strict pipeline in `App\Support\Formula\`.

```mermaid
flowchart LR
    Expr["Raw Expression"] --> Lex["FormulaLexer<br/>(<=2000 chars, <=256 tokens,<br/>no $, `, ;, {, }, [, ])"]
    Lex --> Parse["FormulaParser<br/>(AST depth <=32, nodes <=256,<br/>7 allowlisted functions)"]
    Parse --> Eval["FormulaEvaluator<br/>(short-circuit AND/OR,<br/>div-by-zero & finite checks)"]
    Eval --> Pipe["FormulaEngine<br/>(UnitConvert -> Conditions -> Wastage<br/>-> Clamp -> Round -> Snapshot)"]
    Pipe --> BOM["BomExplosionService<br/>(Cycle stack + Multi-level leaves)"]
```

#### Restricted Lexer, Parser & Evaluator (`FormulaLexer`, `FormulaParser`, `FormulaEvaluator`)
1. **Lexical Guardrails (`FormulaLexer`):**
   - Enforces `MAX_EXPRESSION_LENGTH = 2000`, `MAX_TOKENS = 256`, and `MAX_STRING_LENGTH = 64`.
   - Rejects `FORBIDDEN_CHARS` (`$`, `` ` ``, `;`, `{`, `}`, `[`, `]`, `\`, `@`, `#`, `?`, `:`), blocking PHP variables, shell backticks, and statement terminators at tokenization time.
2. **Recursive-Descent AST (`FormulaParser`):**
   - Enforces `MAX_AST_DEPTH = 32` and `MAX_AST_NODES = 256`.
   - Builds typed `AstNode` trees (`NumberNode`, `StringNode`, `BoolNode`, `VariableNode`, `UnaryNode`, `BinaryNode`, `CallNode`).
   - Whitelists only 7 functions in `ALLOWED_FUNCTIONS`: `ROUND(1..2)`, `CEIL(1)`, `FLOOR(1)`, `ABS(1)`, `MIN(2..16)`, `MAX(2..16)`, `IF(3)`. Any other function call (e.g., `eval`, `system`, `exec`) throws `FormulaException`.
3. **Sandboxed Evaluation (`FormulaEvaluator`):**
   - Evaluates AST nodes with short-circuiting `AND`/`OR`, strict division/modulo-by-zero checks, `MAX_EXPONENT = 20` cap, finite-number verification, and explicit unknown-variable rejection.

| AST / Token Class | Namespace | Role in Safe Formula Pipeline |
|---|---|---|
| `FormulaToken` | `App\Support\Formula` | Typed lexical token (`TYPE_OP`, `TYPE_STRING`, `TYPE_NUMBER`, `TYPE_IDENT`, `TYPE_EOF`) |
| `AstNode` | `App\Support\Formula` | Abstract base node exposing `variables(): array` |
| `NumberNode` / `StringNode` / `BoolNode` | `App\Support\Formula` | Immutable literal leaf nodes |
| `VariableNode` | `App\Support\Formula` | Named variable reference resolved against `FormulaVariable` inputs |
| `UnaryNode` / `BinaryNode` | `App\Support\Formula` | Arithmetic (`+`, `-`, `*`, `/`, `%`, `^`), comparison, and `AND`/`OR`/`NOT` operators |
| `CallNode` | `App\Support\Formula` | Function invocation restricted strictly to `FormulaParser::ALLOWED_FUNCTIONS` |

#### 7-Step Formula Evaluation Pipeline (`FormulaEngine`)
`FormulaEngine::evaluate()` executes a `FormulaVersion` deterministically and returns `FormulaEvaluationResult`:
1. **Unit-Aware Variable Resolution:** Converts each input variable from its `input_unit` to the `FormulaVariable`'s target `unit_id` via `UnitConverter`. Incompatible dimensions throw `FormulaException`.
2. **Condition Overrides:** Evaluates active `FormulaCondition` rules ordered by `(priority ASC, id ASC)`; the first truthy condition supplies an `override_expression`.
3. **AST Evaluation:** Parses and evaluates the selected expression to a finite numeric `rawResult`.
4. **Wastage Allowance:** $\text{afterWastage} = \text{rawResult} \times \left(1 + \frac{\text{wastage\_pct}}{100}\right)$.
5. **Min/Max Clamping:** Clamps `afterWastage` against optional `min_result` and `max_result`.
6. **Precision & Rounding:** Applies `rounding_mode` (`ROUNDING_HALF_UP`, etc.) to `precision` ($0\text{–}6$ decimals).
7. **Target Output Conversion & Snapshot:** Optionally converts the result to `$targetOutputUnit` via `UnitConverter` and persists an immutable `FormulaCalculationSnapshot` when `$persistSnapshot = true`.

`FormulaService` enforces lifecycle governance: approving a `FormulaVersion` requires passing `FormulaTestCase` runs, locks the version against edits, and validates non-overlapping effective date windows.

#### Multi-Level BOM Explosion (`BomExplosionService`)
`BomExplosionService::explode()` traverses approved, effective `BomVersion` trees (`BomService`) for a target quantity:
- **Cycle Detection:** Maintains a traversal `$stack` of `product_id:variant_id` node keys (`BomService::nodeKey()`); any cycle throws `BomException` immediately.
- **Fixed & Formula-Linked Items:** Fixed items scale linearly with `targetQty / yieldQty`; formula-linked items resolve inputs from `BomItemFormulaMapping` (or product attributes) and invoke `FormulaEngine::evaluate()`.
- **Unit Conversion & Consolidation:** Converts every component requirement into its stock unit via `UnitConverter`, resolves active `BomSubstitution` rules if configured, and returns both the hierarchical `tree` and `consolidatedLeaves` (`BomExplosionResult`) alongside persisted `snapshotIds`.

---

### 5.8 Sales Availability, Allocations & Dispatches

`App\Support\Sales\` coordinates customer orders, stock reservations, manufacturing shortfall requests, and truck dispatches without touching financial invoicing.

```mermaid
flowchart LR
    SO["Confirmed Sales Order"] --> Avail{"Available >= Qty?<br/>(On-Hand - Reserved)"}
    Avail -->|"Yes"| Alloc["SalesAllocationService::allocate()<br/>-> StockPostingService::reserve()"]
    Avail -->|"Shortfall"| Req["SalesProductionRequirementService<br/>-> Pending Production Request"]
    Alloc --> Disp["DispatchService::post()<br/>1. StockPostingService::release()<br/>2. StockPostingService::issue()<br/>3. PackageService::partialIssue()"]
```

#### Order & Availability Preview (`SalesOrderService`)
- **Lifecycle:** `draft` $\rightarrow$ `confirmed` $\rightarrow$ `partially_dispatched` / `dispatched` $\rightarrow$ `closed` (or `cancelled` when no active allocations/dispatches remain).
- **Live Availability Equation:** `SalesOrderService` exposes the non-mutating availability preview $\text{available} = \text{on-hand} - \text{reserved}$ from `StockPostingService`, ensuring operators see free-to-sell stock before promising delivery.
- **Stock-Unit Guard:** `resolveStockUnit()` mirrors Purchase's unit-drift and packaging-unit guards.

#### Reservations, Dispatches & Shortfalls
1. **Reservations (`SalesAllocationService`):**
   - `allocate()` locks both `SalesOrder` and `SalesOrderItem` (`lockForUpdate()`), verifies the line is `STATUS_OPEN` or `STATUS_PARTIALLY_DISPATCHED` on a confirmed SO, prevents over-allocation against the SO line's remaining quantity, and delegates to `StockPostingService::reserve()`.
   - `release()` delegates to `StockPostingService::release()`, preventing manual releases from dipping below dispatched quantities.
2. **Atomic Dispatch (`DispatchService`):**
   - `post()` processes each `DispatchItem` inside one `DB::transaction()`.
   - If the dispatch consumes allocated stock, it calls `StockPostingService::release()` **before** `StockPostingService::issue()`, ensuring `reserved` and `on-hand` decrement together without leaving phantom reservations. Unallocated dispatches cannot consume stock reserved for other orders.
   - If a physical `InventoryPackage` is dispatched, `PackageService::partialIssue()` runs inside the same transaction.
3. **Production Shortfall Boundary (`SalesProductionRequirementService`):**
   - `recordProductionRequirement()` computes the unallocated remaining shortfall:
     $$\text{maxRequestable} = \max(0, \text{unallocatedRemainingToDispatch} - \text{alreadyPendingProduction})$$
     $$\text{suggestedShortfall} = \max(0, \text{maxRequestable} - \text{available})$$
   - Creates a `SalesProductionRequirement` (`pending`) that Phase 9 Manufacturing binds (`linked_to_production` $\rightarrow$ `fulfilled`).

| Sales Service | Core Methods | Concurrency & Ledger Contract |
|---|---|---|
| `SalesOrderService` | `resolveStockUnit()`, lifecycle & availability preview | Read-only $\text{available} = \text{on-hand} - \text{reserved}$ |
| `SalesAllocationService` | `allocate()`, `release()` | `lockForUpdate()` on `SalesOrder` & `SalesOrderItem`; calls `StockPostingService::reserve()` / `release()` |
| `DispatchService` | `createDraft()`, `post()` | Atomic `release()` $\rightarrow$ `issue()` + `PackageService::partialIssue()` |
| `SalesProductionRequirementService` | `recordProductionRequirement()` | Locks `SalesOrder` & `SalesOrderItem`; computes unallocated shortfall |

---

### 5.9 Production Order Lifecycle & Consumption Identity

`App\Support\Production\` executes manufacturing job cards (`MO-`), linking BOM explosion, department method policies, material consumption, and finished-goods output.

```mermaid
stateDiagram-v2
    [*] --> draft: "create()<br/>(Method Policy + BOM Explosion + Route/Stage Snapshot)"
    draft --> in_progress: "start()<br/>-> WipPostingService::enter()"
    in_progress --> in_progress: "issue / return / consume / completeStage / recordOutput"
    in_progress --> completed: "complete()<br/>(All stages done + Material Identity + Output > 0)"
    draft --> cancelled: "cancel()"
    in_progress --> cancelled: "cancel() (Only if zero output)<br/>-> WipPostingService::closeOnCompletion()"
```

#### Order Creation & Method Policy (`ProductionOrderService`)
- **Department Method Policy:** Departments restrict allowed production methods (`order_based`, `stock_based`, or both). `ProductionOrderService::create()` enforces the department's policy and applies its default method when omitted.
- **Order-Based Sales Link:** Order-based MOs bind to confirmed `SalesOrderItem` claims (`ProductionOrderSalesOrderLink`) and transition bound `SalesProductionRequirement` rows from `pending` to `linked_to_production` (reverting to `pending` if the MO is deleted/cancelled).
- **BOM & Stage Snapshots:** Explodes the approved `BomVersion` into `ProductionMaterialRequirement` rows (in `stock_unit_id`) and snapshots the resolved `ProductionRoute` / `ProductionStage` sequence onto `production_order_stages`.

#### Material Consumption Identity (`ProductionMaterialService`)
- `issue()` posts `outward` stock movements via `StockPostingService::issue()` (`reference = MO number`) and creates `ProductionMaterialIssue` rows.
- `returnMaterials()` posts `inward` stock movements via `StockPostingService::receive()` (permitted even after cancellation so unused floor stock can return to store). Cumulative returns cannot exceed cumulative issues.
- **The Consumption Identity:** `ProductionConsumptionRecord` splits the net issued pool into `consumed_quantity` and `wastage_quantity`. `ProductionOrderService::complete()` refuses completion unless **every** material requirement satisfies:
  $$\text{issued} - \text{returned} - \text{wastage} = \text{consumed}$$
  (verified within `EPSILON = 0.0000005`). Unaccounted issued material blocks order completion.

#### Excess Output & Claim Allocation (`ProductionOutputService`)
`ProductionOutputService::recordOutput()` records `good`, `rejected`, `rework`, and `scrap` quantities:
- **Only Good Output Enters FG Stock:** `good_quantity > 0` posts an `inward` movement via `StockPostingService::receive()`.
- **Excess Output Allocation Identity:** For order-based MOs, good output is allocated to linked `SalesOrderItem` claims first (up to each link's remaining claim), and any surplus stays unallocated balance stock:
  $$\text{good\_received} = \text{allocated\_to\_sales\_claims} + \text{balance\_stock}$$
  For example, $1000\text{ m}$ ordered with $1200\text{ m}$ good output yields $1000\text{ m}$ allocated (fulfilling the bound `SalesProductionRequirement`) and $200\text{ m}$ free balance stock.

| Production Service | Primary Responsibility | Ledger / State Coupling |
|---|---|---|
| `ProductionOrderService` | Order CRUD, method policy, BOM explosion, stage snapshot, `start()`, `completeStage()`, `complete()`, `cancel()` | Triggers `WipPostingService` hooks (`enter`, `advance`, `closeOnCompletion`) |
| `ProductionMaterialService` | `issue()`, `returnMaterials()`, consumption & wastage booking | Calls `StockPostingService::issue()` / `receive()` (`reference = MO number`) |
| `ProductionOutputService` | `recordOutput()`, sales claim allocation, balance stock rollup | Calls `StockPostingService::receive()` (good qty) + `WipPostingService::consumeForOutput()` |

---

### 5.10 WIP Stage/Department Ledger & Rework Loops

`App\Support\Wip\` tracks semi-finished batches across factory stages and departments without overloading physical warehouse balances.

#### Three Distinct Dimensions & Single Order Unit
- **Department $\ne$ Stage $\ne$ Location:** `production_stage_balances` is keyed by `(company_id, production_order_id, production_stage_id, department_id)`. Physical `godown_id`, `location_id`, and `package_id` live only as informational columns on `production_stage_entries`.
- **Single Unit Per Order:** Every WIP entry and balance uses `production_orders.stock_unit_id`. Route stage `input_unit_id` / `output_unit_id` are informational work-instruction labels only, keeping ledger conservation exact.

#### Route Resolution Ladder (`RouteResolver`)
`RouteResolver::resolveFor(ProductionOrder $order)` returns an immutable `ProductionRouteSnapshot` (`RouteStageRow[]`):
1. If the order already has a bound `production_route_id` or copied `production_route_code`, it returns the historical snapshot—editing or deactivating the master `ProductionRoute` never alters in-flight orders (**Invariant I6**).
2. Otherwise, `matchRoute()` evaluates active routes in strict specificity order (newest `id` wins within a tier):
   $$\text{variant} \rightarrow \text{product} \rightarrow \text{product\_type} \rightarrow \text{process (department)} \rightarrow \text{is\_default} \rightarrow \text{all} \rightarrow \text{none}$$
3. When no route matches, `ProductionOrderService` synthesises a single-stage snapshot so no order is invisible on the WIP board.

#### Single-Writer WIP Ledger (`WipPostingService`)
`WipPostingService` mirrors `StockPostingService` for the shop floor, tracking four buckets (`good`, `rework`, `rejected`, `scrap`) in `production_stage_entries` (append-only, throwing `LogicException` on update/delete) and `production_stage_balances`:

```mermaid
flowchart LR
    Start["MO::start() -> enter()"] --> Good["Bucket: good"]
    Good -->|"transfer() / advance()"| NextStage["Next Stage (good)"]
    Good -->|"reject() / rework() / scrap()"| Rej["Buckets: rejected / rework / scrap"]
    Rej -->|"sendReworkBack()"| Good
    Rej -->|"confirmScrap()"| Scrap["Bucket: scrap"]
    Good -->|"consumeForOutput() (+EXCESS_REASON top-up if > plan)"| Out["Finished Output"]
    NextStage -->|"closeOnCompletion()"| Closed["Order Closed"]
```

- **Lifecycle Hooks:**
  - `ProductionOrderService::start()` calls `enter()` to place `planned_quantity` into `good` at stage 1.
  - `ProductionOrderService::completeStage()` calls `advance()` to move all remaining `good` WIP to the next stage.
  - `ProductionOutputService::recordOutput()` calls `consumeForOutput()` from the source stage. If output exceeds planned WIP (e.g., $1200$ produced vs $1000$ planned), `consumeForOutput()` first posts an explicit `inward` top-up with `EXCESS_REASON = 'Excess production above plan'` so WIP never goes negative.
  - `ProductionOrderService::complete()` / `cancel()` call `closeOnCompletion()` to post `outward` entries for any remaining balances.
- **Rework & Rejection Workbench:**
  - `reject()`, `rework()`, and `scrap()` move quantity out of `good` into `rejected`, `rework`, or `scrap` buckets and create a `ProductionStageRejection` record with a mandatory `reason` (and optional Phase 6 `inspection_id`).
  - `sendReworkBack()` returns `rework` WIP back to `good` at a target stage.
  - `confirmScrap()` moves `rejected` or `rework` WIP into `scrap` or finalises `scrap` disposition.
- **Concurrency & NULL-Department Guard:** `transfer()` locks both `(stage_id, department_id)` balance rows in deterministic order via `lockForUpdate()`, using NULL-safe `SELECT`-then-`UPDATE`/`INSERT` for nullable `department_id`.

| WIP Ledger Dimension | Allowed Values (`ProductionStageEntry`) | Purpose |
|---|---|---|
| Entry `type` (8) | `inward`, `outward`, `transfer`, `return`, `reject`, `rework`, `scrap`, `adjust` | Classifies floor movement or adjustment |
| Entry `bucket` (4) | `good`, `rework`, `rejected`, `scrap` | Separates usable WIP from rework, rejected, and scrap lots |
| Balance Key | `(company_id, production_order_id, production_stage_id, department_id)` | Tracks floor quantity per stage & department |
| Physical Annotations | `godown_id`, `location_id`, `package_id` (nullable on entry) | Informational location only; never part of WIP balance key |

- **WIP Invariants (`assertInvariants()`):**
  - **I1:** Every balance row equals $\sum \text{entries}$ per bucket (`good`, `rework`, `rejected`, `scrap`).
  - **I2:** Every `ProductionStageTransfer` writes exactly 2 signed legs sharing `transfer_id` with equal magnitude and opposite signs; no bucket ever goes negative.
  - **I3:** Per-order conservation: $\sum \text{inward} = \sum \text{balance} + \sum \text{outward\_to\_output} + \sum \text{rejected} + \sum \text{scrap}$.
  - **I4:** `ProductionStageEntry` rows are immutable.
  - **I5:** Physical `godown_id`/`location_id` never alters a WIP balance key.
  - **I6:** Route edits/deactivation never mutate started orders.

| `WipPostingService` Method | Bucket(s) Affected | Trigger / Use Case |
|---|---|---|
| `enter()` | `+good` | `ProductionOrderService::start()` puts `planned_quantity` at stage 1 |
| `transfer()` / `advance()` | `-bucket` (source), `+bucket` (dest) | Partial stage/dept move or `completeStage()` full remainder move |
| `returnToStage()` | `+good` | Manual floor return to a stage |
| `adjust()` | `±bucket` | Signed correction with mandatory `reason` |
| `reject()` / `rework()` / `scrap()` | `-good`, `+rejected\|rework\|scrap` | Records `ProductionStageRejection` with mandatory `reason` |
| `sendReworkBack()` | `-rework`, `+good` | Returns reworked lot to a target stage |
| `confirmScrap()` | `-rejected\|rework`, `+scrap` | Finalises scrap disposition |
| `consumeForOutput()` | `-good` (with `+inward` top-up if excess) | `ProductionOutputService::recordOutput()` |
| `closeOnCompletion()` | `-remaining` | `ProductionOrderService::complete()` / `cancel()` |

---

### 5.11 Controls: Approvals, Sequences, Exports & Notifications

`App\Support\Controls\` and `App\Support\Reports\` provide cross-cutting operational governance across all modules.

#### Centralized Approval Queue (`ApprovalService`)
- **State Machine:** `STATUS_PENDING` $\rightarrow$ `STATUS_APPROVED` | `STATUS_REJECTED` | `STATUS_CANCELLED` (terminal states cannot be re-decided).
- **Governance:** Enforces `approvals.approve` permission and company isolation, prevents duplicate pending requests for the same `(approvable_type, approvable_id)`, requires a mandatory reason on `reject()`, and notifies approvers on `submit()` and requesters on decision.

```mermaid
stateDiagram-v2
    [*] --> pending: "ApprovalService::submit()<br/>(DocumentSequenceService APR- + notifyPermission)"
    pending --> approved: "approve() [approvals.approve]"
    pending --> rejected: "reject() [approvals.approve + mandatory reason]"
    pending --> cancelled: "cancel()"
```

#### Atomic Document Sequences (`DocumentSequenceService`)
- `nextNumber(int $companyId, string $documentType, ?string $defaultPrefix, int $defaultPadding)` runs inside `DB::transaction()` with `lockForUpdate()` on the `(company_id, document_type)` `DocumentSequence` row.
- Auto-initialises missing sequences, rejects inactive sequences with `ControlsException`, formats padded numbers (e.g., `APR-000001`), and increments `next_number` atomically to prevent race-condition duplicates.

#### Idempotent Report Exports (`ReportExportService`)
- `queueExport()` validates `$reportKey` against `ReportService::REPORTS`, canonicalises `$filters` with `ksort()`, and computes a SHA-256 `idempotency_key` over `(company_id, user_id, report_key, format, filters)`.
- Inside a `lockForUpdate()` transaction, an existing non-failed `ExportJob` is returned immediately without dispatching a duplicate `ExportReportJob`; failed jobs are reset to `STATUS_QUEUED` and re-dispatched.

#### Scoped Notifications (`NotificationService`) & Attachments (`AttachmentService`)
- `NotificationService` creates `ErpNotification` rows per user (`notify()`) or via `notifyPermission()` (broadcasting to all company-scoped users holding a given ability, such as `approvals.approve`), and enforces ownership on `markRead()`.
- `AttachmentService` backs the `<x-attach-drop>` component with MIME/size validation, company-scoped access checks, soft-detach/restore lifecycle, and full `AuditLogger` coverage.

| Control Service | Key Guarantee | Concurrency / Security Mechanism |
|---|---|---|
| `ApprovalService` | Single pending request per entity; terminal states immutable | `DB::transaction()` + `approvals.approve` gate + company check |
| `DocumentSequenceService` | Gap-free, unique per `(company_id, document_type)` | `lockForUpdate()` on `DocumentSequence` row |
| `ReportExportService` | Idempotent `ExportJob` creation & queue dispatch | SHA-256 `idempotency_key` + `lockForUpdate()` |
| `NotificationService` | Company- & permission-scoped in-app alerts | Ownership check on `markRead()` / `markAllRead()` |
| `AttachmentService` | Safe file upload, preview, soft-detach, and restore | MIME/size validation + `AuditLogger` + company scope |

---

### 5.12 Master Mathematical Invariants Summary

The following invariants are enforced unconditionally at the service and database layers and verified by automated unit and feature tests:

| # | Domain Invariant | Enforcing Service(s) | Verification Test Suite |
|---|---|---|---|
| **1** | $\text{On-Hand} = \sum \text{on-hand ledger}$; $\text{Reserved} = \sum \text{reservation ledger}$ | `StockPostingService` | `StockPostingServiceTest` |
| **2** | $\text{Available} = \text{On-Hand} - \text{Reserved} \ge 0$ | `StockPostingService`, `SalesOrderService` | `StockPostingServiceTest`, `SalesAllocationServiceTest` |
| **3** | No negative stock or package availability (`lockForUpdate()`) | `StockPostingService`, `PackageService` | `StockPostingServiceTest`, `PackageServiceTest` |
| **4** | Cross-dimension conversions (`KG` $\leftrightarrow$ `MTR`) blocked | `UnitConverter` | `UnitConverterTest`, `UnitCatalogueSeederTest` |
| **5** | GRN $\text{received} = \text{accepted} + \text{rejected} + \text{held}$ | `GoodsReceiptService` | `GoodsReceiptServiceTest` |
| **6** | GRN $\sum \text{allocations} = \text{accepted}$ | `GoodsReceiptService` | `GoodsReceiptServiceTest` |
| **7** | Hold $\text{held} = \text{released} + \text{reworked} + \text{rejected} + \text{remaining}$ | `QualityService` | `QualityDispositionServiceTest` |
| **8** | Restricted AST formula evaluation (zero `eval()`) | `FormulaLexer`, `FormulaParser`, `FormulaEvaluator` | `FormulaLexerParserTest`, `FormulaEngineTest` |
| **9** | Acyclic BOM explosion with versioned snapshots | `BomExplosionService`, `BomService` | `BomSchemaAndServiceTest` |
| **10** | MO $\text{issued} - \text{returned} - \text{wastage} = \text{consumed}$ | `ProductionMaterialService`, `ProductionOrderService` | `ProductionMaterialServiceTest` |
| **11** | MO $\text{good\_received} = \text{allocated\_to\_claims} + \text{balance\_stock}$ | `ProductionOutputService` | `ProductionOutputServiceTest` |
| **12** | WIP $\text{balance} = \sum \text{entries}$ per bucket; $\text{Dept} \ne \text{Stage} \ne \text{Location}$ | `WipPostingService`, `RouteResolver` | `WipPostingServiceTest`, `WipIntegrationTest` |

---

## 6. Super-Admin Control Plane & Studio

TextileERP separates platform-level governance from day-to-day tenant operations through a dedicated `x_*` control plane. Every platform setting is stored in `x_*` tables, resolved through cache-backed read services, mutated exclusively inside database transactions that append immutable `x_control_audits` records, and enforced at request time by middleware.

### 6.1 `x_*` Architecture in `textilerp`

The control plane is configured in [`config/superadmin.php`](file:///d:/xampp/htdocs/mywork/textlieserp/config/superadmin.php) and wired into every `App\Models\SuperAdmin\*` model via the [`UsesSuperAdminConnection`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/Concerns/UsesSuperAdminConnection.php) trait:

```php
trait UsesSuperAdminConnection
{
    public function getConnectionName(): ?string
    {
        return config('superadmin.connection') ?: parent::getConnectionName();
    }
}
```

#### Core Architectural Principles

1. **Shared ACID Connection by Default:**
   `config('superadmin.connection')` reads `SUPERADMIN_DB_CONNECTION`, which defaults to `null`. When `null`, all `x_*` models use the primary `textilerp` / SQLite connection, allowing `x_*` tables to:
   - Participate in single-database ACID transactions alongside `companies` and `users`.
   - Enforce real foreign keys directly against `companies`.
   - Be captured in standard single-database backups.
   Setting `SUPERADMIN_DB_CONNECTION` later cleanly splits the control plane onto a separate SaaS database without changing application callers.

2. **Two-Tier Caching in Resolvers:**
   Three read-only resolvers sit in front of the `x_*` tables:
   - [`SuperAdminControlResolver`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminControlResolver.php) — cache key `superadmin.controls.company.{companyId}` (10-minute TTL).
   - [`SuperAdminStudioResolver`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminStudioResolver.php) — cache key `superadmin.studio.company.{companyId}` (10-minute TTL).
   - [`SuperAdminDocumentTemplateResolver`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminDocumentTemplateResolver.php) — cache key `superadmin.template.company.{companyId}` (10-minute TTL).

   Each resolver maintains a per-request in-memory array (`$memory`) layered on top of `Cache::remember(..., now()->addMinutes(10), ...)`, avoiding repeated cache or database hits within the same HTTP request.

   `SuperAdminControlResolver::forCompany(?int $companyId)` returns a normalized structure with the following top-level keys:
   - `business_mode` (`string`, default `'standard_mill'`)
   - `operational_status` (`string`, default `'active'`)
   - `allow_crud` (`bool`, default `true`)
   - `min_bulk_order_qty` (`?float`)
   - `require_pack_only_dispatch` (`bool`)
   - `require_partner_approval` (`bool`)
   - `custom_labels` (`array<string, string>`)
   - `modules` (`array<string, array{is_enabled: bool, disabled_reason: ?string}>`)
   - `limits` (`array<string, mixed>`)
   - `rules` (`array<string, mixed>`)

3. **Graceful Safe Defaults:**
   Before querying, each resolver checks `Schema::connection($connection)->hasTable(...)` and returns safe defaults whenever:
   - `$companyId` is `null` or `<= 0` (console commands, seeders, or unscoped tests).
   - The `x_*` tables have not been migrated yet.
   - A company has no `x_*` rows configured yet.

4. **Mandatory Audit Reason & Immediate Cache Invalidation:**
   Every write method in [`SuperAdminControlService`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminControlService.php), [`SuperAdminStudioService`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminStudioService.php), [`SuperAdminDocumentTemplateService`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminDocumentTemplateService.php), and [`CompanyConnectionService`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/CompanyConnectionService.php):
   - Trims and validates a non-empty `$reason` string, throwing [`SuperAdminException`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminException.php) if blank.
   - Wraps the `x_*` mutation and an immutable `XControlAudit` insert (capturing `company_id`, `actor_id`, `control_area`, `action`, `before_state`, `after_state`, `reason`, `ip_address`, `created_at`) inside `DB::transaction()`.
   - Calls `$this->resolver->forget($company->id)` so both `$memory` and the persistent cache key are cleared immediately.

#### `x_*` Table & Model Inventory

| `x_*` Table | Eloquent Model | Primary Responsibility |
| :--- | :--- | :--- |
| `x_business_profiles` | [`XBusinessProfile`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XBusinessProfile.php) | Business mode, operational status, `allow_crud` switch, dispatch/order rules, custom labels |
| `x_module_toggles` | [`XModuleToggle`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XModuleToggle.php) | Per-company module kill-switches and optional `disabled_reason` |
| `x_tenant_limits` | [`XTenantLimit`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XTenantLimit.php) | Hard numeric quotas (`max_users`, `max_branches`, `max_godowns`, `max_products`, etc.) |
| `x_rule_overrides` | [`XRuleOverride`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XRuleOverride.php) | Manufacturing, QC, reservation, and document prefix overrides |
| `x_tenant_brandings` | [`XTenantBranding`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XTenantBranding.php) | White-label display name, tagline, logo, colors, and footer text |
| `x_custom_menus` | [`XCustomMenu`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XCustomMenu.php) | Tenant-specific sidebar links with permission gating and URL sanitization |
| `x_custom_fields` | [`XCustomField`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XCustomField.php) | Dynamic schema extensions on core entities (`products`, `suppliers`, `customers`, orders) |
| `x_custom_field_values` | [`XCustomFieldValue`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XCustomFieldValue.php) | Persisted per-entity values for `x_custom_fields` |
| `x_dashboard_widgets` | [`XDashboardWidget`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XDashboardWidget.php) | Custom informational or action cards rendered on the tenant dashboard |
| `x_document_templates` | [`XDocumentTemplate`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XDocumentTemplate.php) | 4-preset printable document styling per company and `doc_type` |
| `x_retention_settings` | [`XRetentionSetting`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XRetentionSetting.php) | Per-company soft-delete retention window (`trash_days`, 1–3650 days) |
| `x_company_connections` | [`XCompanyConnection`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XCompanyConnection.php) | Encrypted per-company database connection credentials and probe status |
| `x_user_controls` | [`XUserControl`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XUserControl.php) | Per-login block reason/time/actor, failed-attempt counter and lockout window (Phase 25; lockout enforced by Phase 26) |
| `x_control_audits` | [`XControlAudit`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XControlAudit.php) | Immutable audit log of all Super-Admin control-plane changes |
| `x_login_policies` | [`XLoginPolicy`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XLoginPolicy.php) | Per-company sign-in rules (password length/expiry, lockout, session window, remember-me, change-on-first-login), created lazily on first save (Phase 26) |
| `x_impersonations` | [`XImpersonation`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XImpersonation.php) | One row per Super-Admin "Login As" visit: actor, target, company, `started_at` / `ended_at`, `end_reason`, IP and user agent (Phase 27) |
| `x_subscription_plans` | [`XSubscriptionPlan`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XSubscriptionPlan.php) | Global plan catalogue: module bundle + quota limits as JSON (Phase 28) |
| `x_company_plans` | [`XCompanyPlan`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XCompanyPlan.php) | The plan a company is on: started/trial dates, notes, updater (Phase 28) |
| `x_usage_counters` | [`XUsageCounter`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XUsageCounter.php) | Advisory per-company usage tally per metric + period (Phase 28) |
| `x_ui_themes` | [`XUiTheme`](file:///d:/xampp/htdocs/textile-erp-software/app/Models/SuperAdmin/XUiTheme.php) | One row per company's presentation bundle: theme preset, density, light/dark default, sidebar default, branded sign-in copy/images, locale, date & number formats (Phase 29) |

---

### 6.2 Business Modes & Operational Status

[`XBusinessProfile`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XBusinessProfile.php) governs how a tenant mill operates via `SuperAdminControlService::updateBusinessProfile()`:

#### Business Modes (`XBusinessProfile::MODES`)

- **`standard_mill`** (*Standard Textile Mill*) — Default full-cycle mill operations.
- **`b2b_wholesale`** (*B2B Wholesale & Bulk Mill*) — Supports bulk order thresholds via `min_bulk_order_qty` (cast to `decimal:6`) and `require_pack_only_dispatch` (boolean).
- **`job_work`** (*Job-Work / Commission Processing*) — Commission processing mode with optional `require_partner_approval` (boolean).

#### Operational Statuses (`XBusinessProfile::STATUSES`)

- **`active`** (*Active (Normal)*) — Normal read and write access.
- **`read_only_freeze`** (*Read-Only Freeze*) — [`EnforceTenantControls`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Middleware/EnforceTenantControls.php) aborts any request whose HTTP method is not `GET`, `HEAD`, or `OPTIONS` with `403` (`"This company is in Read-Only Freeze mode. Changes are temporarily locked."`).
- **`suspended`** (*Suspended (Blocked)*) — [`EnforceTenantControls`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Middleware/EnforceTenantControls.php) aborts *all* non-exempt requests (including `GET`) with `403` (`"This company account is currently suspended by Super-Admin."`).

`XBusinessProfile` also stores `custom_labels` (cast to `array`) for per-company terminology overrides and `notes` for operator context.

---

### 6.3 CRUD On/Off Switch (`allow_crud` & `crudEnabled()`)

Phase 23 introduced a dedicated **display/report-only mode** controlled by `XBusinessProfile::$allow_crud` (default `true`), independent of `read_only_freeze`:

1. **Global Helper (`crudEnabled()`):**
   Defined in [`app/helpers.php`](file:///d:/xampp/htdocs/mywork/textlieserp/app/helpers.php):
   ```php
   function crudEnabled(): bool
   {
       return app(SuperAdminControlResolver::class)
           ->isCrudAllowed(app(CurrentCompany::class)->id());
   }
   ```
   - Returns `true` outside a company scope (console, seeders, or unscoped tests) so nothing is hidden accidentally.
   - When `false`, Blade views suppress Create, Edit, and Delete buttons/forms while keeping viewing, reports, printing, and CSV/PDF exports available.

2. **Fail-Safe Middleware Enforcement:**
   In [`EnforceTenantControls::handle()`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Middleware/EnforceTenantControls.php), when `! $this->resolver->isCrudAllowed($companyId)`:
   - Every non-`GET`/`HEAD`/`OPTIONS` request is aborted with HTTP `403` (`"This company is in display-only mode — create, edit and delete are turned off by the platform administrator."`).
   - **Super-Admin Bypass:** Users holding the `super-admin` role are never blocked, allowing the platform administrator to manage settings.
   - **Allow-Listed Read-Only POST Routes (`READ_ONLY_POST_ROUTES`):** Non-mutating POST endpoints continue working in display-only mode:
     - `reports.export` — CSV/PDF export generation
     - `bom.explode` — BOM explosion preview (nothing stored)
     - `formulas.versions.preview` — Formula calculation preview (nothing stored)
     - `notifications.read` and `notifications.read_all` — personal notification read-state
     - `organisation.switch-company` — session company switcher

---

### 6.4 Quotas & Rule Overrides

#### Tenant Quotas (`XTenantLimit`)

[`XTenantLimit`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XTenantLimit.php) stores nullable positive integer caps normalized via `SuperAdminControlService::nullablePositiveInt()` (where `null` or `''` means unlimited, and negative values clamp to `0`):

| Field | Type | Purpose |
| :--- | :--- | :--- |
| `max_users` | `?int` | Maximum user accounts for the company |
| `max_branches` | `?int` | Maximum branches under the company |
| `max_godowns` | `?int` | Maximum storage godowns |
| `max_products` | `?int` | Maximum master products |
| `max_attachment_mb` | `?int` | Attachment storage/size cap in MB |
| `max_daily_orders` | `?int` | Daily order creation cap |
| `allow_negative_stock_exception` | `bool` | Whether negative stock exceptions are permitted |

[`SuperAdminControlResolver`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminControlResolver.php) exposes:
- `quotaLimit(?int $companyId, string $limitKey): ?int`
- `assertWithinQuota(?int $companyId, string $limitKey, int $currentCount, string $resourceLabel): void` — throws [`SuperAdminException`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminException.php) when `$limit !== null && $currentCount >= $limit`.

#### Rule Overrides (`XRuleOverride`)

[`SuperAdminControlService::updateRuleOverrides()`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminControlService.php) persists per-company operational thresholds and document numbering prefixes:

- `max_wastage_pct` (`?float`) — maximum allowed production wastage percentage.
- `formula_precision` (`?int`) — decimal precision for formula calculations.
- `approval_qty_threshold` (`?float`) — quantity threshold triggering approval workflows.
- `require_qc_before_issue` (`bool`) — enforces QA clearance prior to material issue.
- `strict_reservation_before_dispatch` (`bool`) — enforces stock reservation before dispatch.
- `po_prefix`, `mo_prefix`, `so_prefix` (`?string`) — trimmed and uppercased automatically (`null` when blank).

---

### 6.5 Module Kill-Switches

[`config/superadmin.php`](file:///d:/xampp/htdocs/mywork/textlieserp/config/superadmin.php) defines eight toggleable modules in `toggleable_modules`:

| Module Key | Display Label | Enforced Route Prefix (`EnforceTenantControls::MODULE_PREFIXES`) |
| :--- | :--- | :--- |
| `purchase` | *Purchase & GRN* | `purchase.` |
| `quality` | *Quality & Holds* | `quality.` |
| `formulas` | *Formula Engine* | `formulas.` |
| `bom` | *Bill of Materials* | `bom.` |
| `production` | *Manufacturing* | `production.` |
| `sales` | *Sales & Dispatches* | `sales.` |
| `wip` | *WIP & Routes* | `wip.` |
| `reports` | *Reports & Exports* | `reports.` |

[`SuperAdminControlService::updateModuleToggles()`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminControlService.php) updates all eight [`XModuleToggle`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XModuleToggle.php) rows for the company in one transaction (clearing `disabled_reason` to `null` when `is_enabled` is `true`), snapshots before/after states into `XControlAudit`, and clears the resolver cache. At request time, [`EnforceTenantControls`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Middleware/EnforceTenantControls.php) matches the active route name against `MODULE_PREFIXES` and aborts with HTTP `403` displaying the module label and optional `disabled_reason`.

---

### 6.6 Software Studio (Menus, Branding, Custom Fields, Widgets)

[`SuperAdminStudioService`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminStudioService.php) and [`SuperAdminStudioResolver`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminStudioResolver.php) power per-tenant UI customization without code deployments:

1. **White-Label Branding (`XTenantBranding`):**
   `upsertBranding()` stores `display_name`, `tagline`, `logo_path`, `primary_color`, `accent_color`, and `footer_text` (converting empty strings to `null`).

2. **Custom Menus (`XCustomMenu`):**
   `createMenu()` and `deleteMenu()` manage tenant-specific sidebar links (`parent_id`, `group_label`, `label`, `icon` defaulting to `'grid'`, `target_url`, `required_permission`, `sort_order`, `is_active`). Every URL is validated by `SuperAdminStudioResolver::sanitizeUrl()`:
   - Rejects empty strings.
   - Allows relative paths starting with `/` (while rejecting protocol-relative `//` URLs).
   - Allows only `http` or `https` schemes for absolute URLs, blocking `javascript:` or `data:` injection.

3. **Custom Fields (`XCustomField` & `XCustomFieldValue`):**
   - **Supported Entities (`XCustomField::ENTITIES`):** `products`, `suppliers`, `customers`, `purchase_orders`, `sales_orders`, `production_orders`.
   - **Supported Field Types (`XCustomField::TYPES`):** `text`, `number`, `decimal`, `date`, `select`, `checkbox`.
   - `createField()` normalizes `field_key` to lowercase `[a-z0-9_]` and parses comma-separated `options_text` for `select` fields.
   - `saveEntityFieldValues($companyId, $entityType, $entityId, $submitted)` validates dynamic form submissions:
     - `checkbox` normalizes `'1'`, `true`, or `'on'` to `'1'`, else `'0'`.
     - `is_required` rejects `null` or `''` values.
     - `number` validates via `filter_var($val, FILTER_VALIDATE_INT)`.
     - `decimal` validates via `is_numeric($val)`.
     - `select` validates membership against `$field->options`.
     - Validation failures throw `ValidationException::withMessages(...)` keyed by `custom_fields.{field_key}`.
   - `SuperAdminStudioResolver::valuesFor()` loads saved values keyed by `field_key`.

4. **Dashboard Widgets (`XDashboardWidget`):**
   `createWidget()` (with `sanitizeUrl()` on `link_url`) and active widget resolution return ordered cards (`title`, `body`, `tone` defaulting to `'info'`, `link_label`, `link_url`) for the tenant dashboard.
   **Phase 29** added the layout-builder columns — `sort_order`, `is_visible`, `column_span` (1–3) and `area` (`kpi` | `widget`) — plus `SuperAdminStudioService::updateWidgetLayout()`: one audited transaction (`control_area='studio_widget'`, `action='layout_updated'`) that reorders, hides/resizes tiles and moves them between the KPI row and the widget grid, refusing any widget id that belongs to another company.

   `SuperAdminStudioResolver::forCompany(?int $companyId)` returns the cached studio bundle:
   ```php
   [
       'branding' => ['display_name', 'tagline', 'logo_path', 'primary_color', 'accent_color', 'footer_text'],
       'menus'    => [['id', 'parent_id', 'group_label', 'label', 'icon', 'target_url', 'required_permission', 'sort_order']],
       'widgets'  => [['id', 'title', 'body', 'tone', 'link_label', 'link_url', 'sort_order', 'is_visible', 'column_span', 'area']],
       'fields'   => ['<entity_type>' => [['id', 'field_key', 'field_label', 'field_type', 'options', 'is_required', 'show_in_table']]],
   ]
   ```

5. **Company Theme & Branded Sign-in (`XUiTheme`, Phase 29):**
   [`SuperAdminUiThemeService`](file:///d:/xampp/htdocs/textile-erp-software/app/Support/SuperAdmin/SuperAdminUiThemeService.php) writes the one-row-per-company presentation bundle (theme preset, density, light/dark default, sidebar default, login headline/subtext/background/logo, locale, date & number formats) with the §6.1 pattern: required reason, enum whitelist (`SuperAdminException`), one `control_area='ui_theme'` audit row, resolver `forget()` inside the transaction.
   [`SuperAdminUiThemeResolver`](file:///d:/xampp/htdocs/textile-erp-software/app/Support/SuperAdmin/SuperAdminUiThemeResolver.php) resolves it with a 10-minute cache + per-request memory and **safe defaults when no row exists**, so an unthemed install renders byte-identical markup to before Phase 29.
   Rendering is **CSS custom properties only** (§11.6): both layouts emit a `:root` block (`--brand-primary`, `--brand-accent`, `--font-ui`, `--density-row`) only when a theme row exists, `.btn-primary`/SweetAlert read `var(--brand-primary, var(--studio-primary, #4f46e5))`, and `data-density="compact"` on `<html>` tightens `.erp-table` row padding — **one `npm run build` serves every theme**, Tailwind tokens stay authoritative.
   Brand images are stored on the public disk under server-generated `branding/{companyId}/…` paths (JPG/PNG/WebP ≤ 2 MB, UUID names); `sanitizeAssetPath()` refuses anything else, so a hostile `javascript:`/`data:` URL can never be echoed into `src`/`href`/`url()` (§6.6).
   Presentation helpers in `app/helpers.php`: `erp_theme()`, `erp_date($v, $format = null)` and `erp_number($v, $decimals = null, $format = null)` change only the **rendered string** — never a stored value, never the quantity-only invariant.

---

### 6.7 4-Preset Printable Document Studio

[`XDocumentTemplate`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XDocumentTemplate.php), [`SuperAdminDocumentTemplateService`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminDocumentTemplateService.php), and [`SuperAdminDocumentTemplateResolver`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminDocumentTemplateResolver.php) provide quantity-only printable document styling (explicitly omitting price, tax amount, and ledger columns):

- **Document Scopes (`XDocumentTemplate::DOC_TYPES`):**
  - `all` — *All documents*
  - `grn_receipt` — *GRN Receipt*
  - `dispatch_bill` — *Dispatch Bill / Challan*
  - `purchase_slip` — *Purchase Order Slip*
  - `production_jobcard` — *Production Job Card*
- **4 Layout Presets (`XDocumentTemplate::PRESETS`):**
  - `classic_a4` — *Classic A4 Challan* (default)
  - `modern_minimal_saas` — *Modern Minimal SaaS*
  - `thermal_80mm` — *Compact 80mm Thermal*
  - `detailed_traceability` — *Detailed Audit & Traceability*
- **Paper Sizes (`XDocumentTemplate::PAPER_SIZES`):** `A4` (default), `A5`, `80mm`.
- **Configurable Flags & Notes:** `accent_color` (default `#4f46e5`), `show_qr_barcode` (`true`), `show_signature_box` (`true`), `show_batch_lot` (`true`), `show_gst_header_fields` (`false`), `header_note`, `footer_terms`.
- **Resolution Precedence:** `forCompany(?int $companyId, string $docType)` checks the company's exact `$docType` row first, falls back to the company's `all` row, and merges with built-in defaults (`template_preset => 'classic_a4'`, `paper_size => 'A4'`, `accent_color => '#4f46e5'`, `show_qr_barcode => true`, `show_signature_box => true`, `show_batch_lot => true`, `show_gst_header_fields => false`, `header_note => null`, `footer_terms => null`). `presetClass()` returns the validated CSS class for print Blade views.

  `SuperAdminDocumentTemplateService::upsert()` requires a non-empty `$reason`, validates `$docType` against `XDocumentTemplate::DOC_TYPES`, persists the template row alongside an `XControlAudit` (`control_area = 'document_template'`), and calls `$this->resolver->forget($company->id)`.

---

### 6.8 Trash & Permanent JSON Backup Retention

[`TrashService`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Services/TrashService.php) manages unified soft-delete recovery, per-company retention windows, and mandatory JSON backups across five `SoftDeletes` models (`TrashService::TYPES`):

| Type Key | Model Class | Label | Eager-Loaded Relations in Backup |
| :--- | :--- | :--- | :--- |
| `supplier` | `Supplier::class` | *Suppliers* | `[]` |
| `customer` | `Customer::class` | *Customers* | `[]` |
| `purchase_order` | `PurchaseOrder::class` | *Purchase orders* | `['items']` |
| `sales_order` | `SalesOrder::class` | *Sales orders* | `['items']` |
| `attachment` | `Attachment::class` | *Attachments* | `[]` |

#### Key Workflows

1. **Retention Window (`XRetentionSetting`):**
   - `retentionDays($companyId)` defaults to `XRetentionSetting::DEFAULT_TRASH_DAYS` (`30` days).
   - `updateRetentionDays()` clamps `$trashDays` between `MIN_TRASH_DAYS` (`1`) and `MAX_TRASH_DAYS` (`3650`), requires a non-empty reason, and logs `control_area = 'retention'`, `action = 'retention.updated'` in `XControlAudit`.
2. **Unified Trash Listing (`listTrashed()`):**
   Queries `onlyTrashed()` across `TYPES`, joins `AuditLog` (`ACTION_DELETED`) to populate `deleted_by_name`, computes `expires_at` (`deleted_at + retentionDays`), and checks `findExistingBackupPath()` for `has_backup` / `backup_path`.
3. **Restoration (`restore()`):**
   Restores the soft-deleted model inside `DB::transaction()` and writes an `AuditLog` entry with `action = 'restored'`.
4. **Permanent JSON Backup (`createBackup()`):**
   Writes pretty-printed JSON (`JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR`) to `Storage::disk('local')` (`TrashService::BACKUP_DISK`) at `trash-backups/{companyId}/{type}/{id}-{YmdHisv}.json` and verifies existence on disk before returning the path:
   ```json
   {
     "version": 1,
     "type": "purchase_order",
     "company_id": 1,
     "record_id": 42,
     "backed_up_at": "2026-01-15T10:30:00+00:00",
     "backed_up_by": 1,
     "record": {},
     "children": {
       "items": []
     }
   }
   ```
   If `Storage::disk('local')->put()` fails or `exists($path)` returns `false`, `createBackup()` throws `RuntimeException('Trash backup failed — permanent deletion aborted.')`.
5. **Backup-Gated Force Delete & Scheduled Purge:**
   - `forceDeleteWithBackup()` creates or verifies an existing JSON backup before calling `$model->forceDelete()`, aborting with `RuntimeException` if the backup is missing, and records `permanently_deleted = true` + `backup_path` in `AuditLog`.
   - `purgeExpired()` scans expired rows (`deleted_at <= now()->subDays($days)`), **skips** any record lacking an existing JSON backup (`skipped_missing_backup`), purges backed-up rows, and logs a `trash.purged` summary in `XControlAudit`.
   - `listBackups()` enumerates all `.json` files under `trash-backups/{companyId}`.

---

### 6.9 Per-Company DB Config & One-Click Cache Clear

#### Per-Company Database Connections

[`CompanyDatabase`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/CompanyDatabase.php) and [`CompanyConnectionService`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/CompanyConnectionService.php) allow a Super-Admin to bind a company to an existing external database without ever creating, altering, or dropping databases:

- **Connection Naming & Security:** Connections are strictly named `company_{companyId}` (`CompanyDatabase::CONNECTION_PREFIX`). `CompanyDatabase::register()` throws [`SuperAdminException`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminException.php) if the name does not match.
- **Drivers & Encrypted Credentials (`XCompanyConnection`):** Supports `mysql`, `mariadb`, and `sqlite`. `password` uses Laravel's `encrypted` cast (blank password on update preserves the existing secret). MySQL/MariaDB configs enforce `charset = utf8mb4`, `strict = true`, and `PDO::ATTR_TIMEOUT => 5` so an unreachable host never hangs requests.
- **Total Fallback:** `CompanyDatabase::for(?int $companyId)` returns the default connection unless an active `x_company_connections` row exists. `save()` calls `CompanyDatabase::register()` when `is_active` is `true` or `CompanyDatabase::release()` (which purges the PDO and removes the runtime config key) when `false`.
- **Read-Only Connection Probe (`CompanyConnectionService::test()`):** Opens a throwaway connection (`xconn_test_{companyId}`), refuses missing SQLite files before Laravel can auto-create them, executes `SELECT 1 AS ok` plus a table count over `sqlite_master` or `information_schema.tables`, tears down the probe connection in `finally`, and atomically records `last_tested_at`, `last_test_status` (`ok` / `failed`), `last_test_message`, and an `XControlAudit` row (`connection.tested`).

   `CompanyDatabase::configArray(XCompanyConnection $row)` builds the runtime Laravel connection array:
   - For `sqlite`: `driver`, `database`, `prefix => ''`, `prefix_indexes => true`, `foreign_key_constraints => true`.
   - For `mysql` / `mariadb`: adds `host`, `port`, `username`, decrypted `password`, `charset => 'utf8mb4'`, `collation => 'utf8mb4_unicode_ci'`, `strict => true`, `engine => null`, and `options => [PDO::ATTR_TIMEOUT => 5]`.

#### One-Click Cache Clear

[`MaintenanceService::clearAllCaches()`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/MaintenanceService.php) executes three steps in one click:
1. Calls `Cache::flush()` to clear persisted resolver snapshots.
2. Calls `forget($companyId)` on `SuperAdminControlResolver`, `SuperAdminStudioResolver`, and `SuperAdminDocumentTemplateResolver` for every company to clear per-request `$memory`.
3. Appends a `maintenance` / `cache.cleared` row into `XControlAudit` for every company (`after_state: ['cache' => 'flushed', 'resolvers' => ['control', 'studio', 'document_template']]`).

Sessions, queues, jobs, and stored files remain untouched so no user is signed out, and `clearAllCaches()` returns the count of companies whose audit trail was written.

---

### 6.10 3-Month Activity Log

[`SuperAdminActivityService`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminActivityService.php) merges two append-only audit trails—`x_control_audits` (`source = 'control'`) and `audit_logs` (`source = 'audit'`)—into one filterable, chronological feed:

- **Default 3-Month Window:** `DEFAULT_WINDOW_DAYS = 90`, `PER_PAGE = 50`. If `date_to` precedes `date_from`, `normalize()` swaps them automatically.
- **Supported Filters:** `q` (free text), `user_id`, `company_id`, `action`, `area`, `date_from`, `date_to`.
- **Unified Row Shape:** Both queries project identical columns (`row_id`, `source`, `occurred_at`, `user_id`, `company_id`, `action`, `area`, `detail`, `before_state`, `after_state`, `changed`, `ip_address`, `actor_name`, `company_name`, `auditable_id`, `auditable_type`).
- **Cross-Connection Resilience:** When `x_control_audits` and `audit_logs` share the same database connection (`tablesShareOneConnection()`), `sqlPaginator()` runs a SQL `unionAll` subquery ordered by `occurred_at DESC`, `source DESC`, `row_id DESC`. When `SUPERADMIN_DB_CONNECTION` points to a separate database, `paginate()` merges and sorts both collections in PHP.
- **Search Safety & Export:** Free-text queries (`q`) are stripped of SQL `LIKE` wildcards (`%` and `_`) and truncated to 100 characters. `export()` returns all matching formatted rows for `?export=csv`.

---

### 6.11 Company Login Detail Control Center (Phase 25)

Super-Admin finally has a screen for a company's sign-ins at [`/superadmin/companies/{company}/users`](file:///d:/xampp/htdocs/mywork/textlieserp/resources/views/superadmin/users.blade.php) (card **"6. Company Logins & Access"** on the company control panel), backed by [`CompanyUserControlService`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/CompanyUserControlService.php) and [`CompanyUserController`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Controllers/SuperAdmin/CompanyUserController.php):

- **Additive `users` columns** (`2026_12_10_500000`): `last_login_at`, `must_change_password`, `is_active`, `password_changed_at` — the R1-protected `create_users_table` migration is never edited.
- **`x_user_controls`** (`2026_12_10_500001`, model `XUserControl`): one row per login, created lazily on the first block/lock, holding `blocked_reason` / `blocked_at` / `blocked_by` plus the `failed_attempts` / `locked_until` counters that Phase 26 enforces.
- **Nine routes** behind `EnsureSuperAdmin`: `superadmin.users.index`, `.store`, `.update`, `.password`, `.role`, `.block`, `.unblock`, `.revoke-sessions`, `.force-change`.
- **Behaviour:** reset password generates a random password shown **once** in the UI (never written to an audit row) and sets `must_change_password`; block sets `is_active = false` **and** ends the target's open sessions in the same transaction; revoke sessions deletes only the target's `sessions` rows (revoking your own is refused); role changes can never grant `super-admin`; every method `abort_unless($user->company_id === $company->id, 403)` so a cross-company id is a refusal, not a silent no-op.
- **Audit:** one immutable `x_control_audits` row per action with `control_area = 'login'` and a non-empty `reason` (`user.created`, `user.updated`, `password.reset`, `role.changed`, `login.blocked`, `login.unblocked`, `sessions.revoked`, `force_change.set` / `force_change.cleared`). Users are not resolver-cached, so — unlike company-level control writes — no resolver `forget()` is required.
- **Login path:** [`LoginRequest`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Requests/Auth/LoginRequest.php) refuses a blocked login with *"This login has been blocked by the platform administrator."* and stamps `last_login_at` on every successful sign-in.

---

### 6.12 Per-Company Login Policies & Session Rules (Phase 26)

Super-Admin now decides **per company** how people sign in — card **"7. Login & Session Policy"** on [`/superadmin/companies/{company}`](file:///d:/xampp/htdocs/mywork/textlieserp/resources/views/superadmin/show.blade.php), saved through [`LoginPolicyService`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/LoginPolicyService.php) as one immutable `x_control_audits` row with `control_area = 'login_policy'`:

- **`x_login_policies`** (`2026_12_10_500002`, model [`XLoginPolicy`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XLoginPolicy.php)): one row per company, created **lazily on the first save** (so no company ever needs a backfill). Columns: `password_min_length` (8, clamp 6–64), `password_expiry_days` (nullable — `null` = never expires), `lockout_attempts` (5, clamp 3–20), `lockout_minutes` (15, clamp 1–1440), `session_minutes` (120, clamp 5–1440), `allow_remember_me` (true), `require_change_on_first_login` (false).
- **Reads go through [`SuperAdminControlResolver::loginPolicy()`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/SuperAdminControlResolver.php)** — the same four graceful safe-default rules as every other control (null company, `<= 0`, table missing, no row → column defaults), a 10-minute `Cache::remember` plus a per-request memory, flushed by `forget()` on every save. The resolver never writes, so opening a screen or attempting a login can never create a row as a side effect.
- **[`PasswordPolicyService`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/PasswordPolicyService.php)** is the single source of password rules: `rulesFor(?int $companyId)` feeds the Super-Admin create-login form, the profile password change, the e-mail reset and the forced-change screen, so the configured minimum can never drift apart between them.
- **Enforcement:**
  - **Lockout** — a wrong password is counted against `x_user_controls.failed_attempts`; at `lockout_attempts` the account is locked for `lockout_minutes` and even the *correct* password is refused with *"Too many wrong attempts. Try again in N minutes."* A successful sign-in clears the counter. The IP-based `RateLimiter` stays the first line of defence (its *"Too many login attempts"* message still wins on the 6th attempt).
  - **Forced password change** — `must_change_password`, `require_change_on_first_login` (never yet changed) and an expired password all funnel into [`auth/force-password.blade.php`](file:///d:/xampp/htdocs/mywork/textlieserp/resources/views/auth/force-password.blade.php); the `EnforceLoginPolicy` middleware redirects **every other route** there until a new password is saved.
  - **Session window** — each sign-in stamps `login_policy_at`; after `session_minutes` the user is signed out with a plain-English reason instead of the tab living forever.
  - **"Remember me"** — when the company turns it off the checkbox is hidden from the login form (once the identifier resolves to that company) *and* the POST is refused server-side.
- **Isolation:** a policy written for Company A never touches Company B — asserted on both validation and login.

---

### 6.13 Super-Admin "Login As" (Impersonation) (Phase 27)

One click on **"Login as {name}"** (on the Company Logins & Access screen) opens that company login and works as that person until one click brings you back. Everything is reason-stamped, rails-checked and double-audited:

- **`x_impersonations`** (`2026_12_10_500003`, model [`XImpersonation`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XImpersonation.php)): `company_id`, `actor_id` (the real Super-Admin), `impersonated_user_id`, `started_at`, nullable `ended_at` + `end_reason`, `ip_address`, `user_agent`. **"At most one open row per session" is enforced in code, not by a partial unique index** — MySQL ignores `WHERE` on unique indexes while SQLite supports them, so the schema would mean different things on the two engines. [`ImpersonationService`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/ImpersonationService.php) closes anything left open (`Superseded by a newer Login As visit`) before opening the next one.
- **Start / leave:** `POST /superadmin/companies/{company}/users/{user}/login-as` (`superadmin.users.login-as`, inside `EnsureSuperAdmin`) validates a required `reason`, runs every rail, writes the row + its audit in one `DB::transaction`, then swaps the session identity — the swap itself sits **outside** the transaction so a failed write can never leave a half-switched session. `POST /impersonation/leave` (`impersonation.leave`) deliberately lives **outside** the Super-Admin group: while visiting, the operator *is* the target user, so the exit must be reachable with that identity.
- **[`EndImpersonation`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Middleware/EndImpersonation.php)** runs **first** in the `web` group (before `ResolveTabAccount`, which would otherwise hop the session straight back to the real Super-Admin on page two) and refuses `/superadmin` plus every `superadmin.*` route with *"You are inside a company login right now — leave the Login As view before opening the Super-Admin console."*
- **Permanent banner** at the top of `layouts/app.blade.php` naming the person, role and company, with a one-click **"Leave and return to the console"**. It is read through `impersonationContext()` rather than `View::share()` so it can never outlive the visit inside a long-lived process.
- **Rails (Phase 27.3), all checked before anything is written:** never a `super-admin` target, never a cross-company id (`403`), never a `suspended` company, never a blocked login, never without `EnsureSuperAdmin`. Impersonation grants **identity, never privilege** — `crudEnabled()` and `EnforceTenantControls` still apply to the visitor, and `EnforceLoginPolicy` skips only the *forced password change* so the visitor is never pushed into the target's credentials.
- **Nobody gets trapped:** `impersonation.leave` is exempt from the display-only / read-only-freeze / suspended gates, and **logout now ends the whole session** while visiting instead of hopping to the tab vault (which used to re-appear as the Super-Admin and leave the visit dangling). The row is also closed from the `Logout` event, so the Phase 26 `session_minutes` window and the session-settings screen close it too.
- **Dual audit:** one immutable `x_control_audits` row per state change with `control_area = 'impersonation'` and a required `reason` (`impersonation.started`, `impersonation.ended`, `impersonation.superseded`), **plus** every business `audit_logs` row keeps `user_id` = the real Super-Admin and carries a new nullable `acting_as` JSON (`2026_12_11_500000`) naming the login being viewed — so the trail never mistakes the viewed login for the author.
- **Helper functions:** `impersonating()` / `impersonationContext()` in `app/helpers.php` read the session snapshot for middleware, views and the audit logger, and return `false` / `null` outside a request so callers never have to guard.

---

### 6.14 Plans, Feature Bundles & Usage Metering (Phase 28)

A plan is a named bundle of settings, not a permission of its own: picking *Basic / Standard / Enterprise* switches a set of modules on and applies quota levels, shows how much of each limit is already used, and tracks a trial that ends by itself.

- **`x_subscription_plans`** (`2026_12_10_500004`, model [`XSubscriptionPlan`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XSubscriptionPlan.php)): global catalogue — `code` (unique, stored uppercase), `name`, `description`, `module_bundle` JSON (subset of the 8 kill-switch keys) and `limits` JSON (subset of the `x_tenant_limits` keys). `normalize()` drops unknown keys, so a hand-built payload can never smuggle in a key the control plane does not understand.
- **`x_company_plans`** (`2026_12_10_500005`, model [`XCompanyPlan`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XCompanyPlan.php)): one row per company (`company_id` unique) with `plan_id` (`restrictOnDelete`), `started_at`, nullable `trial_ends_at`, `notes` and `updated_by`. Re-picking a plan updates the row; history lives in the audit trail.
- **`x_usage_counters`** (`2026_12_10_500006`, model [`XUsageCounter`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Models/SuperAdmin/XUsageCounter.php)): one row per `(company_id, metric, period)` with a plain `value`. `orders_today` uses `Y-m-d`, `exports_month` uses `Y-m`, the rest use `total`. Counters are **advisory** — the real gate is still `assertWithinQuota()`.
- **[`UsageMeterService`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/SuperAdmin/UsageMeterService.php)** increments only at existing single-writer points (user create, product create, purchase & sales order create, attachment attach in MB, queued report export) and **never throws**, so metering can never fail a real business write. `snapshot()` reports `used / limit / percent` with a soft `warning` at 80% and `blocked` at 100%; `users`/`products` are counted live (they predate the meter), the rest read the counter.
- **Plan application:** `SuperAdminControlResolver::plan()` plus a merge inside `forCompany()` — the plan fills `modules` and `limits` **only where no manual `x_module_toggles` / `x_tenant_limits` row has set a value**. A deliberate kill-switch or quota always wins and is listed in `manual_overrides` (shown on the card as "Manual override wins for…"), so a plan can never silently re-enable something a Super-Admin turned off. An expired trial is computed onto the existing `read_only_freeze` status, so every write guard already in place applies.
- **Card "8. Plan, Trial & Usage"** on `superadmin/show.blade.php`: plan radio cards + started/trial dates and countdown, the manual-override notice, five usage bars (amber at 80%, red at 100%), and the global plan catalogue (create or update by code). Everything writes through `CompanyPlanService` — ONE transaction, ONE immutable `x_control_audits` row (`control_area = plan`), required reason, resolver cache flushed.
- **Routes:** `PUT /superadmin/companies/{company}/plan` (`superadmin.plan.update`) and `POST /superadmin/plans` (`superadmin.plans.store`), both inside the `EnsureSuperAdmin` group.

---

## 7. Staff Management, Shop-Floor Console, Onboarding Wizard & Traceability

### 7.1 Staff Management (Salary, Expense, Company-Split & Role Link)

Staff HR operations live in [`StaffController`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Controllers/Staff/StaffController.php), [`StaffSalaryController`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Controllers/Staff/StaffSalaryController.php), and [`StaffExpenseController`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Controllers/Staff/StaffExpenseController.php):

- **Company-Scoped Master & Super-Admin Split:**
  `StaffController::index()` scopes queries via `Staff::query()->forCompany($this->scope()->id())` and searches `code`, `name`, `designation`, and `phone`. Only a user with `hasRole('super-admin')` can pass `?scope=all` to view staff across all companies; for regular company users, `?scope=all` is silently ignored. Every `show`, `edit`, `update`, `destroy`, `assignRole`, salary store, and expense store verifies `$staff->company_id === CurrentCompany::id()` (aborting with `403` otherwise).
- **History-Preserving Deletion:**
  In `StaffController::destroy()`, if the staff member has any `salaries` or `expenses` rows, the record is deactivated (`is_active = false`) instead of deleted so historical pay and expense records stay readable.
- **Monthly Salary (`StaffSalaryController::store()`):**
  Stores one row per `(staff_id, period_ym)` enforced by a unique key so a double-clicked save triggers a validation error rather than a duplicate payout. `net` is computed by the `StaffSalary` model (`basic + allowances - deductions`), never taken from request input.
- **Staff Expenses (`StaffExpenseController::store()`):**
  Records day-to-day HR expenses (`canteen`, `advance`, `travel`, `medical`, `festival`, `other`) with `created_by` attribution.
- **Role Assignment (`StaffController::assignRole()`):**
  Links a `Staff` record to a company `User` login (`user_id`) and syncs its role via `$staff->user->syncRoles([$validated['role']])`. Valid roles are restricted via `Rule::in(['viewer', 'operator', 'manager', 'admin'])`; `super-admin` is deliberately excluded so tenant admins cannot escalate privileges.

| Staff Controller / Method | Route Action | Company Scope Guard |
| :--- | :--- | :--- |
| `StaffController::index()` | List & search staff (`q`, `?scope=all` for Super-Admin) | `forCompany($id)` unless `super-admin` with `scope=all` |
| `StaffController::store()` | Create staff master record | Injects `CurrentCompany::id()` |
| `StaffController::show()` | Profile, role form, salary & expense history | `denyUnlessInScope($staff)` (`403`) |
| `StaffController::assignRole()` | Sync linked user's Spatie role (`viewer`/`operator`/`manager`/`admin`) | `denyUnlessInScope($staff)` (`403`) |
| `StaffController::destroy()` | Delete or deactivate if history exists | `denyUnlessInScope($staff)` (`403`) |
| `StaffSalaryController::store()` | Store monthly salary `(staff_id, period_ym)` | `abort_unless($staff->company_id === CurrentCompany::id(), 403)` |
| `StaffExpenseController::store()` | Store daily staff expense | `abort_unless($staff->company_id === CurrentCompany::id(), 403)` |

---

### 7.2 Shop-Floor Console (`Ctrl+K`, Slips & Code Lookup)

[`FloorConsoleController`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Controllers/Ui/FloorConsoleController.php) and [`GlobalSearchService`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/Ui/GlobalSearchService.php) power fast shop-floor navigation and printing:

1. **Universal Command Search (`Ctrl+K`):**
   [`GlobalSearchService::search()`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/Ui/GlobalSearchService.php) executes permission-aware, company-scoped queries (capped at `$limit = 15` total results) across:
   - `masters.view` → `Product` (`code`, `name`, limit 4) & `ProductVariant` (`sku`, `barcode`, limit 3)
   - `units.view` → `InventoryPackage` (`package_code`, limit 4)
   - `purchase.view` → `PurchaseOrder` (`po_number`, limit 3) & `GoodsReceipt` (`grn_number`, limit 3)
   - `quality.view` → `Inspection` (`inspection_number`, `lot_reference`, limit 3)
   - `production.view` → `ProductionOrder` (`order_number`, limit 3)
   - `sales.view` → `SalesOrder` (`so_number`, `customer_po_no`, limit 3)

   Each search hit is normalized into a uniform payload:
   ```php
   [
       'type' => string,     // e.g. 'Package / Roll', 'Production Order'
       'code' => string,     // primary document or SKU code
       'title' => string,    // product, supplier, or customer name
       'subtitle' => string, // status, result, or master label
       'url' => string,      // resolved named route URL
   ]
   ```

2. **Floor Console Worklists (`FloorConsoleController::index()`):**
   Supports three `?filter=` modes:
   - `open_orders` (default) — up to 15 latest `ProductionOrder` rows in `STATUS_DRAFT` or `STATUS_IN_PROGRESS`.
   - `low_stock` — up to 15 `StockBalance` rows where `(quantity - reserved) <= 10`, ordered ascending.
   - `qa_hold` — `GoodsReceiptItem` rows with `held_quantity > 0` (limit 25) filtered in PHP to exclude lines fully cleared by `QualityDisposition` sums.

3. **Barcode / Document Code Lookup (`FloorConsoleController::lookup()`):**
   Uppercases the scanned/entered `code` and checks `InventoryPackage` (`package_code`), `ProductionOrder` (`order_number`), `PurchaseOrder` (`po_number`), `GoodsReceipt` (`grn_number`), and `SalesOrder` (`so_number`) in order, gated by `units.view`, `production.view`, `purchase.view`, and `sales.view`.

4. **Printable Floor Slips:**
   - `packageSlip(InventoryPackage $package)` — verifies `company_id`, loads `product`, `variant`, `stockUnit`, `Godown`, and `Location`, and renders `floor.package-slip`.
   - `jobCardSlip(ProductionOrder $productionOrder)` — verifies `company_id`, eager-loads `product`, `variant`, `stockUnit`, `department`, `route`, `bomVersion.header`, `stages`, and `materialRequirements`, and passes `SuperAdminDocumentTemplateResolver::forCompany($companyId, 'production_jobcard')` as `tpl` to `floor.job-card-slip`.

---

### 7.3 Onboarding Wizard

[`OnboardingChecklistService`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/Ui/OnboardingChecklistService.php) evaluates a live 5-step company setup checklist (`evaluate(?int $companyId)`), returning `completed`, `total`, `percent`, `all_done`, and `steps`:

| Step | Key | Completion Criteria (`forCompany($companyId)`) | Action Routes & Permissions |
| :--- | :--- | :--- | :--- |
| 1 | `company_godowns` | `Branch::exists()` **and** `Godown::exists()` | `organisation.branches.index` (`organisation.view`), `inventory.godowns.index` (`inventory.view`) |
| 2 | `suppliers_buyers` | `Supplier::exists()` **and** `Customer::exists()` | `masters.suppliers.index` (`masters.view`), `masters.customers.index` (`masters.view`) |
| 3 | `yarns_fabrics` | `Product::exists()` | `masters.products.index` (`masters.view`), `units.index` (`units.view`) |
| 4 | `opening_stock` | `StockBalance::exists()` **or** `InventoryPackage::exists()` | `inventory.adjustments.create` (`inventory.adjust`), `packages.index` (`units.view`) |
| 5 | `first_order` | `PurchaseOrder::exists()` **or** `ProductionOrder::exists()` **or** `SalesOrder::exists()` | `purchase.orders.index` (`purchase.view`), `production.orders.index` (`production.view`), `sales.orders.index` (`sales.view`) |

---

### 7.4 Yarn-to-Buyer Traceability

[`TraceabilityService`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Support/Ui/TraceabilityService.php) builds a bounded, eager-loaded traceability tree from three entry points—`tracePackage()`, `traceProductionOrder()`, and `traceDispatch()`—all converging on `assembleTree()`:

1. **Stage 1 (`po`) — Supplier PO:** Resolved via `GoodsReceiptItem` (limit 12) → `GoodsReceipt` → `PurchaseOrder` for all involved product IDs (including `ProductionOrder::$materialRequirements`).
2. **Stage 2 (`grn`) — Goods Receipt (GRN):** Distinct `GoodsReceipt` records linked to those receipt items.
3. **Stage 3 (`qc`) — QA Inspection:** `Inspection` records (`whereIn('goods_receipt_id', $grnIds)`, limit 12), displaying `standard->name`, `status`, and `verdict`.
4. **Stage 4 (`mo`) — Dye / Weave Job Card:** `ProductionOrder` records producing or consuming the traced products (limit 10).
5. **Packages & Dispatches:** Linked `InventoryPackage` records (including `parent` and `children` split/merge packages) and `Dispatch` records (via `DispatchItem` matching `inventory_package_id` or `product_id`, limit 10).

`TraceabilityService` returns a uniform tree structure for the UI:
```php
[
    'subject' => [
        'type' => string,     // 'Package / Roll' | 'Production Job Card' | 'Customer Dispatch'
        'code' => string,
        'title' => string,
        'back_url' => string,
    ],
    'stages' => [
        [
            'key' => string,   // 'po' | 'grn' | 'qc' | 'mo' | ...
            'label' => string,
            'nodes' => [
                ['code' => string, 'title' => string, 'status' => string, 'meta' => string, 'url' => ?string],
            ],
        ],
    ],
]
```

---

## 8. Security, Multi-Tab Session Vault, Rate Limiters & Human-Error Protections

### 8.1 Security Boundaries & Input Validation

- **Super-Admin Route Gate:** [`EnsureSuperAdmin`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Middleware/EnsureSuperAdmin.php) guards all `/superadmin` routes, aborting with HTTP `403` (`"Only Super-Admin users may access platform control settings."`) unless `$user && $user->hasRole('super-admin')`.
- **Global Web Middleware Stack:** Registered in [`bootstrap/app.php`](file:///d:/xampp/htdocs/mywork/textlieserp/bootstrap/app.php) in exact execution order:
  1. [`ResolveTabAccount`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Middleware/ResolveTabAccount.php)
  2. [`SetCurrentCompany`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Middleware/SetCurrentCompany.php)
  3. [`EnforceTenantControls`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Middleware/EnforceTenantControls.php)
  4. [`PreventBackHistory`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Middleware/PreventBackHistory.php)
- **EnforceTenantControls Exemptions:** Auth/navigation routes (`home`, `dashboard`, `login`, `logout`, `company.switch`, `superadmin.*`, `profile.*`, `password.*`, `verification.*`, and unnamed routes) are exempt from tenant freeze/suspension checks so users can always sign out or switch companies.
- **EnforceTenantControls Evaluation Order:**
  1. Skip if `isExempt($routeName)` or `CurrentCompany::id()` is `null`.
  2. Abort `403` if `operationalStatus($companyId) === 'suspended'`.
  3. Abort `403` if `operationalStatus($companyId) === 'read_only_freeze'` and HTTP method is not `GET`/`HEAD`/`OPTIONS`.
  4. Abort `403` if `! isCrudAllowed($companyId)`, method is not `GET`/`HEAD`/`OPTIONS`, route is not in `READ_ONLY_POST_ROUTES`, and user is not `super-admin`.
  5. Abort `403` if `$routeName` matches any prefix in `MODULE_PREFIXES` and `! isModuleEnabled($companyId, $moduleKey)`.
- **Connection & URL Hardening:** `CompanyDatabase::register()` rejects any `connection_name` other than `company_{companyId}`; `SuperAdminStudioResolver::sanitizeUrl()` blocks non-relative, protocol-relative `//`, and non-`http`/`https` URLs.

---

### 8.2 Multi-Tab Session Vault (`ResolveTabAccount`)

[`ResolveTabAccount`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Middleware/ResolveTabAccount.php) provides Chrome-profile-style per-tab account isolation within a single browser session:

1. **Per-Tab User Identification:** Each tab identifies its active user via the `X-Erp-User` HTTP header (for `fetch` calls) or `_eu` query/form parameter.
2. **Server-Side Vault Verification:** The middleware reads `$request->session()->get('erp_auth_vault', [])`. Only user IDs already present in the server-side encrypted `erp_auth_vault` may be activated via `Auth::guard('web')->setUser($vaultUser)` and `$request->setUserResolver(...)`, preventing URL spoofing while allowing independent logins per tab.
3. **Automatic Sync & Per-Tab Company Isolation:** Authenticated users are automatically synced into `erp_auth_vault` (`id`, `name`, `username`, `role`). When `erp_tab_user_resolved` is `true`, [`SetCurrentCompany`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Middleware/SetCurrentCompany.php) reads and writes `erp_company_by_user.{user_id}` instead of overwriting the shared `current_company_id` session key, keeping each tab's active company independent.

| Request Signal | Vault Check | Session Company Key Used | Effect |
| :--- | :--- | :--- | :--- |
| `X-Erp-User` header or `_eu` param present & in `erp_auth_vault` | Validated against `erp_auth_vault[$requestedId]` | `erp_company_by_user.{user_id}` | Switches request user & company for this tab only |
| `X-Erp-User` / `_eu` absent or not in `erp_auth_vault` | Ignored (no spoofing) | `current_company_id` (or `$user->company_id`) | Uses primary session user & company |
| Unauthenticated request (`$user === null`) | — | None (`CurrentCompany::none()`) | Binds empty company context |

---

### 8.3 Rate Limiters

[`AppServiceProvider::registerRateLimiters()`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Providers/AppServiceProvider.php) defines two named Laravel rate limiters keyed by `(string) ($request->user()?->id ?? $request->ip())`:

- **`uploads`:** `Limit::perMinute(30)` — throttles attachment upload endpoints per authenticated user or client IP.
- **`exports`:** `Limit::perMinute(20)` — throttles heavy CSV/PDF export endpoints per authenticated user or client IP.

```php
RateLimiter::for('uploads', static fn (Request $request) => Limit::perMinute(30)->by(
    (string) ($request->user()?->id ?? $request->ip())
));

RateLimiter::for('exports', static fn (Request $request) => Limit::perMinute(20)->by(
    (string) ($request->user()?->id ?? $request->ip())
));
```

---

### 8.4 Human-Error Protections

TextileERP layers four dedicated protections against stale browser state, expired forms, deactivated tenants, and accidental data loss:

1. **Back-Button Cache Prevention (`PreventBackHistory`):**
   [`PreventBackHistory`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Middleware/PreventBackHistory.php) sets `Cache-Control: no-store, no-cache, must-revalidate, max-age=0` and `Pragma: no-cache` on every authenticated response that does not carry a `Content-Disposition` header (preserving file downloads), preventing the browser Back button from displaying stale authenticated screens after logout.

2. **Friendly `419` CSRF Expiry Handling:**
   In [`bootstrap/app.php`](file:///d:/xampp/htdocs/mywork/textlieserp/bootstrap/app.php), `withExceptions()` intercepts any `HttpExceptionInterface` with status `419`:
   - JSON/API requests receive a `419` JSON response: `"Your session expired while the page was open. Please refresh and try again."`
   - Browser form submissions redirect to `url()->previous()` (when authenticated) or `route('login')`, flashing an `error` message and preserving form input *except* `password`, `password_confirmation`, and `_token`.

3. **Deactivated-Company Guard (`SetCurrentCompany`):**
   [`SetCurrentCompany`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Middleware/SetCurrentCompany.php) resolves the active company in order (`session('current_company_id')` or `erp_company_by_user.{id}` → `$user->company_id` → `Company::query()->active()->first()`). If the stored company is missing or deactivated (`! $company->is_active`), it falls back to the first active company—or forgets the stale session keys and binds `CurrentCompany::none()`—so an archived company never wedges a user's session.

4. **Backup-Verified Deletion & Mandatory Audit Reasons:**
   `TrashService::forceDeleteWithBackup()` and `purgeExpired()` refuse to permanently delete any record without a verified JSON backup on disk, `StaffController::destroy()` deactivates rather than deletes staff with salary/expense history, and all Super-Admin control-plane writes require a non-empty audit reason.

| Protection Mechanism | Implementation File | Trigger Condition | Outcome |
| :--- | :--- | :--- | :--- |
| Back-button cache block | [`PreventBackHistory.php`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Middleware/PreventBackHistory.php) | Authenticated response without `Content-Disposition` | Sets `no-store, no-cache, must-revalidate, max-age=0` |
| Friendly 419 CSRF recovery | [`bootstrap/app.php`](file:///d:/xampp/htdocs/mywork/textlieserp/bootstrap/app.php) | `HttpExceptionInterface` with status `419` | JSON `419` or redirect back/login with preserved non-secret input |
| Deactivated-company guard | [`SetCurrentCompany.php`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Middleware/SetCurrentCompany.php) | Stored company missing or `! $company->is_active` | Falls back to `Company::active()->first()` or `CurrentCompany::none()` |
| Display-only CRUD lock | [`EnforceTenantControls.php`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Http/Middleware/EnforceTenantControls.php) | `! allow_crud` and non-GET (except `READ_ONLY_POST_ROUTES`) | Aborts with HTTP `403` for non-`super-admin` users |
| Backup-gated permanent delete | [`TrashService.php`](file:///d:/xampp/htdocs/mywork/textlieserp/app/Services/TrashService.php) | `forceDeleteWithBackup()` or `purgeExpired()` | Aborts or skips if JSON backup missing on `local` disk |

---

## 9. Complete Database Schema Reference

This section is the authoritative map of the physical database. It lists every migration, every table, the columns that carry business meaning, the keys that make the single-writer ledger safe, and the precision rules that keep quantities exact. Read it together with §5 (domain engines) — the schema is the last line of defence behind those services.

### 9.1 Schema Conventions

Every table in TextileERP follows the same small set of rules, which is why 113 migrations can be reasoned about as one coherent model:

| Convention | Rule |
|---|---|
| **Primary key** | `id()` — unsigned big integer, auto-increment, on every table. |
| **Timestamps** | `timestamps()` (`created_at`, `updated_at`) on every business table; append-only ledgers expose `created_at` only. |
| **Soft deletes** | `softDeletes()` only where recovery is meaningful: `products`, `suppliers`, `customers`, `purchase_orders`, `sales_orders` and their child rows. Append-only ledgers are never soft-deleted. |
| **Tenant column** | `company_id` on every operational table, indexed (usually first in compound indexes). Global catalogue tables (`unit_categories`, `units`, `unit_conversions`) deliberately have **no** `company_id`. |
| **Branch column** | `branch_id` only on documents that belong to a physical branch: `purchase_orders`, `goods_receipts`, `quality_standards`, `inspections`, `quality_dispositions`, `sales_orders`, `formulas`, `bom_headers`, `approval_requests`. |
| **Quantity precision** | `decimal(20,6)` for every physical quantity (stock, WIP, BOM, allocations, dispatches). `decimal(8,4)` for percentages such as `wastage_pct`. `decimal(14,2)` for Staff payroll/expenses only. |
| **Enum storage** | Enumerated states are `string` columns backed by PHP class constants on the model (e.g. `PurchaseOrder::STATUS_APPROVED`), never database `ENUM` types, so new states ship without a destructive migration. |
| **Naming** | `snake_case`, plural table names, singular foreign keys (`product_id`), and a `_number` suffix for human document numbers (`po_number`, `grn_number`, `mo` → `order_number`, `so_number`, `dispatch_number`, `inspection_number`). |
| **Foreign key policy** | `restrictOnDelete()` for masters referenced by history, `nullOnDelete()` for actor columns (`created_by`, `updated_by`, `approved_by`), `cascadeOnDelete()` only for pure child rows. |
| **Platform prefix** | All Super-Admin control tables use the `x_` prefix and are created on `config('superadmin.connection')` (null = the default connection). |
| **Append-only ledgers** | `stock_movements`, `package_movements`, `production_stage_entries` contain no `updated_at`; their Eloquent models throw `LogicException` on update/delete. |

### 9.2 Migration Inventory (104 Migrations)

The migrations are numbered by timestamp and arrive in phase order. The suffix shown below is the migration filename without its timestamp prefix.

#### 9.2.1 Framework, Authentication & Organisation (Phase 0–1)

| Migration suffix | Creates / Changes | Purpose |
|---|---|---|
| `create_users_table` | `users`, `password_reset_tokens`, `sessions` | Breeze authentication base. |
| `create_cache_table` | `cache`, `cache_locks` | Database cache store (resolver cache, rate limit counters). |
| `create_jobs_table` | `jobs`, `job_batches`, `failed_jobs` | Queued exports (`ExportReportJob`) and batch bookkeeping. |
| `create_permission_tables` | `permissions`, `roles`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` | Spatie RBAC. |
| `add_description_to_permissions_table` | `permissions.description` | Human-readable permission labels in the Roles screen. |
| `create_companies_table` | `companies` | Tenant root record. |
| `create_branches_table` | `branches` | Branch under a company. |
| `create_departments_table` | `departments` | Department under a branch. |
| `create_sections_table` | `sections` | Section under a department. |
| `add_company_id_to_users_table` | `users.company_id` | Binds every login to a tenant. |
| `add_username_to_users_table` | `users.username` | Short login handle (`root`, `admin`, …). |
| `create_audit_logs_table` | `audit_logs` | Append-only before/after audit trail. |
| `widen_audit_logs_action_column` | `audit_logs.action` | Lengthens the action column for compound event names. |

#### 9.2.2 Dynamic Masters (Phase 2)

| Migration suffix | Creates / Changes | Purpose |
|---|---|---|
| `create_product_types_table` | `product_types` | Yarn, grey fabric, dyed fabric, trims, … |
| `create_categories_table` | `categories` | Self-nesting category tree (`parent_id`). |
| `create_products_table` | `products` | Product master with `code` and `barcode`. |
| `create_product_attributes_table` | `product_attributes` | 8 typed attribute definitions and variant flags. |
| `create_attribute_options_table` | `attribute_options` | Dropdown / multiselect option lists. |
| `create_product_attribute_values_table` | `product_attribute_values` | Per-product typed values plus `value_num` mirror. |
| `create_product_variants_table` | `product_variants` | Generated SKUs with `combination`, `combo_hash`. |
| `create_suppliers_table` | `suppliers` | Party master (supplier side). |
| `create_customers_table` | `customers` | Party master (buyer side). |
| `add_default_destination_to_products_table` | `products.default_godown_id`, `products.default_location_id` | Tier-2 GRN destination suggestion. |

#### 9.2.3 Units, Packaging & Inventory (Phase 3–4)

| Migration suffix | Creates / Changes | Purpose |
|---|---|---|
| `create_unit_categories_table` | `unit_categories` | Global physical dimensions with `is_convertible`. |
| `create_units_table` | `units` | Global units (`KG`, `MTR`, `ROLL`, `BALE`, `CONE`, …). |
| `create_unit_conversions_table` | `unit_conversions` | Global standard conversion factors. |
| `create_product_unit_settings_table` | `product_unit_settings` | Per-product purchase/stock/sales/production units. |
| `create_product_unit_conversions_table` | `product_unit_conversions` | Per-product overrides bridging dimensions. |
| `create_inventory_packages_table` | `inventory_packages` | Individual rolls, bales, cones, bags. |
| `create_package_movements_table` | `package_movements` | Append-only package journal (11 movement types). |
| `create_godowns_table` | `godowns` | Store buildings/areas. |
| `create_locations_table` | `locations` | Racks/bins inside a godown. |
| `create_stock_balances_table` | `stock_balances` | Derived on-hand/reserved per address. |
| `create_stock_movements_table` | `stock_movements` | Append-only stock ledger. |

#### 9.2.4 Purchase, Quality & Attachments (Phase 5–6)

| Migration suffix | Creates / Changes | Purpose |
|---|---|---|
| `create_purchase_orders_table` | `purchase_orders` | PO header with lifecycle actor columns. |
| `create_purchase_order_items_table` | `purchase_order_items` | Mixed-classification PO lines and received/accepted/held counters. |
| `create_goods_receipts_table` | `goods_receipts` | Gate GRN header. |
| `create_goods_receipt_items_table` | `goods_receipt_items` | Received/accepted/rejected/held partition per line. |
| `create_goods_receipt_allocations_table` | `goods_receipt_allocations` | Accepted quantity split across godown/location bins. |
| `create_goods_receipt_packages_table` | `goods_receipt_packages` | Optional package birth specifications on receipt. |
| `create_quality_standards_table` | `quality_standards` | Scope-matched inspection standards. |
| `create_quality_criteria_table` | `quality_criteria` | Optional min/max bands per criterion. |
| `create_inspections_table` | `inspections` | Inspection header and quantity partition. |
| `create_inspection_results_table` | `inspection_results` | Immutable reading snapshots per criterion. |
| `create_quality_dispositions_table` | `quality_dispositions` | Release / rework / reject decisions on holds. |
| `create_attachments_table` | `attachments` | Polymorphic file store used by `<x-attach-drop>`. |

#### 9.2.5 Formula Engine & BOM (Phase 7)

| Migration suffix | Creates / Changes | Purpose |
|---|---|---|
| `create_formula_types_table` | `formula_types` | Recipe classification. |
| `create_formulas_table` | `formulas` | Formula header, optionally bound to a product. |
| `create_formula_versions_table` | `formula_versions` | Versioned expression, wastage, clamping, rounding, effective window. |
| `create_formula_variables_table` | `formula_variables` | Typed inputs with target units and sources. |
| `create_formula_conditions_table` | `formula_conditions` | Priority-ordered conditional overrides. |
| `create_formula_tests_table` | `formula_tests` | Mandatory test cases with expected/tolerance. |
| `create_formula_calculation_snapshots_table` | `formula_calculation_snapshots` | Immutable evaluation snapshots. |
| `create_bom_headers_table` | `bom_headers` | Bill-of-materials header per product/variant. |
| `create_bom_versions_table` | `bom_versions` | Versioned base quantity, yield unit, effective dates. |
| `create_bom_items_table` | `bom_items` | Fixed-quantity or formula-linked component lines. |
| `create_bom_item_formula_mappings_table` | `bom_item_formula_mappings` | Maps formula variables to attributes/constants. |
| `create_bom_item_substitutions_table` | `bom_item_substitutions` | Priority-ordered approved substitutes. |

#### 9.2.6 Sales & Manufacturing (Phase 8–9)

| Migration suffix | Creates / Changes | Purpose |
|---|---|---|
| `create_sales_orders_table` | `sales_orders` | Buyer order header. |
| `create_sales_order_items_table` | `sales_order_items` | Ordered / stock / dispatched quantities per line. |
| `create_sales_allocations_table` | `sales_allocations` | Stock reservation rows per address. |
| `create_sales_production_requirements_table` | `sales_production_requirements` | Shortfall requests linked to manufacturing. |
| `create_dispatches_table` | `dispatches` | Dispatch challan header. |
| `create_dispatch_items_table` | `dispatch_items` | Dispatched lines, optional package, ledger movement link. |
| `create_production_orders_table` | `production_orders` | Manufacturing order header with received buckets. |
| `create_production_order_sales_order_links_table` | `production_order_sales_order_links` | Binds order-based MOs to SO claims. |
| `create_production_material_requirements_table` | `production_material_requirements` | Exploded BOM requirements per MO. |
| `create_production_material_issues_table` | `production_material_issues` | Material issue rows linked to stock movements. |
| `create_production_material_returns_table` | `production_material_returns` | Unused material returned to store. |
| `create_production_consumption_records_table` | `production_consumption_records` | Consumed vs wastage split per requirement. |
| `create_production_outputs_table` | `production_outputs` | Good / rejected / rework / scrap output. |
| `create_production_output_allocations_table` | `production_output_allocations` | Excess-output allocation to sales claims. |
| `create_production_stages_table` | `production_stages` | Master stage list (weave, dye, finish, …). |
| `create_production_order_stages_table` | `production_order_stages` | Per-order stage sequence snapshot. |
| `add_production_method_columns_to_departments_table` | `departments.permitted_production_methods`, `default_production_method` | Department method policy. |

#### 9.2.7 Routes, WIP & Controls (Phase 10–11)

| Migration suffix | Creates / Changes | Purpose |
|---|---|---|
| `add_production_order_fk_to_sales_production_requirements_table` | FK `sales_production_requirements.production_order_id` | Links shortfalls to the MO that fulfils them. |
| `create_production_routes_table` | `production_routes` | Configurable route master with specificity axes. |
| `create_production_route_stages_table` | `production_route_stages` | Ordered route stages with instructions and flags. |
| `add_route_to_production_orders_table` | `production_orders.production_route_id`, `production_route_code`, `production_route_name` | Historical route binding. |
| `add_route_snapshot_to_production_order_stages_table` | Snapshot columns on `production_order_stages` | Frozen work instructions per started order. |
| `create_production_stage_assignments_table` | `production_stage_assignments` | Operator/department assignment per stage. |
| `create_production_stage_transfers_table` | `production_stage_transfers` | Stage-to-stage transfer headers. |
| `create_production_stage_entries_table` | `production_stage_entries` | Append-only WIP ledger. |
| `create_production_stage_balances_table` | `production_stage_balances` | Derived WIP balance per stage/department. |
| `create_production_stage_rejections_table` | `production_stage_rejections` | Rejection/rework/scrap decisions with reasons. |
| `create_document_sequences_table` | `document_sequences` | Atomic per-company document numbering. |
| `create_approval_requests_table` | `approval_requests` | Central approval queue. |
| `create_export_jobs_table` | `export_jobs` | Idempotent queued CSV/PDF exports. |
| `create_erp_notifications_table` | `erp_notifications` | In-app notification inbox. |

#### 9.2.8 Super-Admin, Staff & Later Additions (Phase 16–23)

| Migration suffix | Creates / Changes | Purpose |
|---|---|---|
| `create_x_business_profiles_table` | `x_business_profiles` | Business mode, operational status, B2B rules, labels. |
| `create_x_module_toggles_table` | `x_module_toggles` | Per-company module kill-switches. |
| `create_x_tenant_limits_table` | `x_tenant_limits` | Hard numeric quotas. |
| `create_x_rule_overrides_table` | `x_rule_overrides` | Wastage, precision, QC gates, prefixes. |
| `create_x_control_audits_table` | `x_control_audits` | Immutable control-plane audit trail. |
| `create_x_custom_menus_table` | `x_custom_menus` | Tenant sidebar extensions. |
| `create_x_tenant_branding_table` | `x_tenant_branding` | White-label display name, logo, colours. |
| `create_x_custom_fields_table` | `x_custom_fields` | Dynamic typed fields per entity. |
| `create_x_custom_field_values_table` | `x_custom_field_values` | Values for those fields. |
| `create_x_dashboard_widgets_table` | `x_dashboard_widgets` | Announcement/SOP cards on the dashboard. |
| `create_x_document_templates_table` | `x_document_templates` | Per-company print preset and paper options. |
| `create_x_retention_settings_table` | `x_retention_settings` | Trash retention window (`trash_days`). |
| `create_x_company_connections_table` | `x_company_connections` | Encrypted per-company DB connections. |
| `create_staff_tables` | `staff`, `staff_salaries`, `staff_expenses` | Phase 22 HR module. |
| `add_allow_crud_to_x_business_profiles` | `x_business_profiles.allow_crud` | Phase 23 display-only switch. |

---

### 9.3 Table Reference by Module

Columns are listed in migration order. `→` marks a foreign key. Every table also has `id`, `created_at`, and `updated_at` unless stated otherwise.

#### 9.3.1 Organisation, Access & Audit

**`companies`** — tenant root.

`name`, `code` (unique per install in practice), `address`, `phone`, `email`, `tax_id`, `is_active` (indexed).

**`branches`** — physical mill/unit.

`company_id` → `companies`, `name`, `code`, `address`, `phone`, `is_active`.

**`departments`** — production department, also carries the method policy.

`company_id` → `companies`, `branch_id` → `branches`, `name`, `code`, `is_active`, `permitted_production_methods` (JSON array), `default_production_method` (`order_based` / `stock_based`).

**`sections`** — sub-unit of a department.

`company_id`, `department_id` → `departments`, `name`, `code`, `is_active`.

**`users`** — login identity.

`name`, `email`, `email_verified_at`, `password`, `username`, `company_id` → `companies`.

**`audit_logs`** — append-only business audit trail.

`company_id` → `companies`, `user_id` → `users`, `auditable_type` (morph key), `auditable_id`, `action` (`created` / `updated` / `deleted` / custom), `before` (JSON), `after` (JSON), `changed` (JSON), `ip_address`, `user_agent`, `url`, `created_at` (indexed).

#### 9.3.2 Dynamic Masters

**`product_types`** — `company_id`, `name`, `code`, `description`, `is_active`.

**`categories`** — `company_id`, `product_type_id`, `parent_id` (self FK, indexed), `name`, `code`, `description`, `is_active`.

**`products`** — `company_id`, `product_type_id`, `category_id`, `name`, `code`, `barcode`, `description`, `default_godown_id`, `default_location_id`, `is_active`.

**`product_attributes`** — `company_id`, `name`, `code`, `data_type` (`text`, `number`, `decimal`, `measurement`, `dropdown`, `multiselect`, `bool`, `date`), `description`, `unit_hint`, `is_variant`, `is_required`, `is_filterable`, `is_active`.

**`attribute_options`** — `product_attribute_id`, `value`, `code`, `sort_order`.

**`product_attribute_values`** — `company_id`, `product_id`, `product_attribute_id`, `value` (text, JSON-encoded for multiselect), `value_num` (numeric mirror for sorting/filtering).

**`product_variants`** — `company_id`, `product_id`, `sku`, `barcode`, `name`, `description`, `combination` (JSON), `combo_hash` (SHA-1 of ordered attribute/value pairs), `is_active`.

**`suppliers`** — `company_id`, `code`, `name`, `contact_person`, `phone`, `email`, `address`, `city`, `state`, `pincode`, `country`, `tax_number`, `payment_terms`, `notes`, `is_active`.

**`customers`** — same party shape minus `payment_terms`.

#### 9.3.3 Units & Packaging (Global Catalogue)

| Table | Columns | Scope |
|---|---|---|
| `unit_categories` | `code` (unique), `name`, `description`, `is_convertible`, `sort_order`, `is_active` | Global |
| `units` | `unit_category_id`, `code` (unique), `name`, `symbol`, `is_base`, `sort_order`, `is_active` | Global |
| `unit_conversions` | `from_unit_id`, `to_unit_id`, `factor`, `is_active` | Global |
| `product_unit_settings` | `company_id`, `product_id` (unique), `purchase_unit_id`, `stock_unit_id`, `sales_unit_id`, `production_unit_id` | Company |
| `product_unit_conversions` | `company_id`, `product_id`, `from_unit_id`, `to_unit_id`, `factor`, `note`, `is_active` | Company |
| `inventory_packages` | `company_id`, `package_code`, `package_type_id`, `product_id`, `product_variant_id`, `stock_unit_id`, `quantity_type`, `standard_quantity`, `original_quantity`, `available_quantity`, `status`, `parent_package_id`, `lineage`, `godown_id`, `location_id`, `note` | Company |
| `package_movements` | `company_id`, `package_id`, `movement_type`, `quantity`, `available_before`, `available_after`, `related_package_id`, `reference`, `note`, `user_id`, `created_at` | Company |

`quantity_type` is `QUANTITY_STANDARD` or `QUANTITY_ACTUAL`. `status` is `open`, `closed`, or `rejected`. `package_movements` has no `updated_at` — it is append-only.

#### 9.3.4 Central Inventory Ledger

**`godowns`** — `company_id`, `code`, `name`, `is_active`.

**`locations`** — `company_id`, `godown_id`, `code`, `name`, `is_active`.

**`stock_balances`** — the derived physical balance per address.

| Column | Type | Meaning |
|---|---|---|
| `company_id` | FK | Tenant scope. |
| `product_id` | FK | Product. |
| `product_variant_id` | FK nullable | Variant, when the product has axes. |
| `godown_id` | FK | Store. |
| `location_id` | FK nullable | Rack/bin. |
| `quantity` | `decimal(20,6)` | Physical on-hand. |
| `reserved` | `decimal(20,6)` | Promised to buyers. |

**`stock_movements`** — the append-only stock ledger.

| Column | Meaning |
|---|---|
| `company_id` | Tenant scope. |
| `movement_type` | `inward`, `outward`, `transfer`, `correction`, `reserve`, `unreserve`. |
| `product_id`, `product_variant_id` | What moved. |
| `package_id` | Optional package linkage. |
| `godown_id`, `location_id` | Source/destination address of this leg. |
| `related_movement_id` | The paired leg of a transfer. |
| `department_id` | Informational department attribution. |
| `quantity` | Signed or unsigned depending on `movement_type`, `decimal(20,6)`. |
| `balance_before`, `balance_after` | Audit snapshot of the address balance. |
| `reference` | Document number (`PO-…`, `GRN-…`, `MO-…`, `SO-…`). |
| `reason` | Mandatory for corrections. |
| `note`, `user_id` | Operator context. |

---

### 9.4 Purchase & Goods Receipt

**`purchase_orders`** — `company_id`, `branch_id`, `po_number`, `supplier_id`, `order_date`, `expected_date`, `status`, `reference`, `notes`, `created_by`, `submitted_by`, `submitted_at`, `approved_by`, `approved_at`, `closed_by`, `closed_at`.

**`purchase_order_items`** — `company_id`, `purchase_order_id`, `line_no`, `item_classification` (`raw_material`, `stage_material`, `finished_good`, `consumable`), `product_id`, `product_variant_id`, `unit_id`, `ordered_quantity`, `stock_quantity`, `received_quantity`, `accepted_quantity`, `rejected_quantity`, `held_quantity`, `expected_date`, `target_godown_id`, `target_location_id`, `target_department_id`, `specifications`, `status`.

**`goods_receipts`** — `company_id`, `branch_id`, `grn_number`, `purchase_order_id`, `supplier_id`, `receipt_date`, `supplier_challan_no`, `vehicle_no`, `status`, `notes`, `received_by`, `posted_by`, `posted_at`.

**`goods_receipt_items`** — `company_id`, `goods_receipt_id`, `purchase_order_item_id`, `line_no`, `item_classification`, `product_id`, `product_variant_id`, `unit_id`, `stock_unit_id`, `received_quantity`, `accepted_quantity`, `rejected_quantity`, `held_quantity`, `accepted_stock_quantity`, `quality_status`, `hold_reason`, `rejection_reason`, `suggested_godown_id`, `suggested_location_id`, `suggestion_rule`, `notes`.

**`goods_receipt_allocations`** — `company_id`, `goods_receipt_item_id`, `godown_id`, `location_id`, `department_id`, `quantity`, `stock_quantity`, `suggested_godown_id`, `suggested_location_id`, `is_override`, `override_reason`, `overridden_by`, `overridden_at`, `stock_movement_id`.

**`goods_receipt_packages`** — `company_id`, `goods_receipt_item_id`, `goods_receipt_allocation_id`, `inventory_package_id`, `stock_movement_id`, `package_code`, `package_type_id`, `quantity_type`, `standard_quantity`, `quantity`, `note`.

#### 9.4.1 Quality & Attachments

**`quality_standards`** — `company_id`, `branch_id`, `code`, `name`, `applies_to` (`all`, `product_type`, `product`, `receipt`), `product_type_id`, `product_id`, `goods_receipt_id`, `inspection_stage`, `is_active`, `description`.

**`quality_criteria`** — `company_id`, `quality_standard_id`, `name`, `data_type`, `unit_id`, `min_value`, `max_value`, `is_mandatory`, `sort_order`, `help_text`.

**`inspections`** — `company_id`, `branch_id`, `inspection_number`, `quality_standard_id`, `inspection_stage`, `goods_receipt_id`, `goods_receipt_item_id`, `product_id`, `product_variant_id`, `inventory_package_id`, `lot_reference`, `inspected_quantity`, `accepted_quantity`, `rejected_quantity`, `held_quantity`, `unit_id`, `status`, `result`, `defect_summary`, `notes`, `inspected_by`, `inspected_at`, `completed_by`, `completed_at`.

**`inspection_results`** — `company_id`, `inspection_id`, `quality_criterion_id`, `criterion_name`, `data_type`, `unit_id`, `min_value`, `max_value`, `is_mandatory`, `measured_value`, `measured_text`, `is_pass`, `note`. The criterion name and band are **copied** here so later master edits cannot rewrite history.

**`quality_dispositions`** — `company_id`, `branch_id`, `inspection_id`, `goods_receipt_item_id`, `disposition` (`release`, `rework`, `reject`), `quantity`, `godown_id`, `location_id`, `reason`, `notes`, `stock_movement_id`, `disposed_by`, `disposed_at`.

**`attachments`** — `company_id`, `attachable_type`, `attachable_id`, `disk`, `path`, `original_name`, `mime_type`, `size_bytes`, `category`, `caption`, `uploaded_by`.

---

### 9.5 Formula Engine & Bill of Materials

**`formula_types`** — `company_id`, `code`, `name`, `description`, `is_active`.

**`formulas`** — `company_id`, `branch_id`, `formula_type_id`, `product_id`, `code`, `name`, `description`, `is_active`, `created_by`.

**`formula_versions`** — `company_id`, `formula_id`, `version_no`, `status`, `expression`, `output_unit_id`, `wastage_pct`, `min_result`, `max_result`, `precision`, `rounding_mode`, `effective_from`, `effective_to`, `change_notes`, `created_by`, `approved_by`, `approved_at`, `retired_by`, `retired_at`.

**`formula_variables`** — `company_id`, `formula_version_id`, `code`, `label`, `data_type`, `unit_id`, `source_type`, `source_attribute_id`, `default_value`, `min_value`, `max_value`, `is_required`, `sort_order`.

**`formula_conditions`** — `company_id`, `formula_version_id`, `priority`, `label`, `condition_expression`, `override_expression`, `is_active`.

**`formula_tests`** — `company_id`, `formula_version_id`, `name`, `inputs_json`, `expected_result`, `tolerance`, `last_actual_result`, `last_passed`, `last_error`, `last_run_at`.

**`formula_calculation_snapshots`** — `company_id`, `formula_id`, `formula_version_id`, `version_no`, `expression_snapshot`, `matched_condition_label`, `inputs_snapshot`, `raw_result`, `wastage_pct`, `wastage_amount`, `clamped_min`, `clamped_max`, `precision`, `rounding_mode`, `source_output_unit_id`, `output_unit_id`, `final_result`, `context_type`, `context_id`, `calculated_by`, `created_at`.

**`bom_headers`** — `company_id`, `branch_id`, `code`, `name`, `product_id`, `product_variant_id`, `description`, `is_active`, `created_by`.

**`bom_versions`** — `company_id`, `bom_header_id`, `version_no`, `status`, `base_quantity`, `yield_unit_id`, `effective_from`, `effective_to`, `change_notes`, `created_by`, `approved_by`, `approved_at`, `retired_by`, `retired_at`.

**`bom_items`** — `company_id`, `bom_version_id`, `sort_order`, `component_product_id`, `component_variant_id`, `quantity_mode` (`fixed` / `formula`), `fixed_quantity`, `formula_id`, `formula_version_id`, `unit_id`, `wastage_pct`, `stage_hint`, `is_optional`, `notes`.

**`bom_item_formula_mappings`** — `company_id`, `bom_item_id`, `variable_code`, `source_type`, `source_attribute_id`, `constant_value`, `unit_id`.

**`bom_item_substitutions`** — `company_id`, `bom_item_id`, `substitute_product_id`, `substitute_variant_id`, `priority`, `conversion_factor`, `unit_id`, `is_active`, `notes`.

---

### 9.6 Sales & Dispatch

**`sales_orders`** — `company_id`, `branch_id`, `so_number`, `customer_id`, `customer_po_no`, `order_date`, `requested_delivery_date`, `status`, `notes`, `created_by`, `confirmed_by`, `confirmed_at`, `closed_by`, `closed_at`, `cancelled_by`, `cancelled_at`.

**`sales_order_items`** — `company_id`, `sales_order_id`, `line_no`, `product_id`, `product_variant_id`, `unit_id`, `stock_unit_id`, `ordered_quantity`, `stock_quantity`, `dispatched_stock_quantity`, `requested_delivery_date`, `instructions`, `status`.

**`sales_allocations`** — `company_id`, `sales_order_id`, `sales_order_item_id`, `product_id`, `product_variant_id`, `stock_unit_id`, `godown_id`, `location_id`, `allocated_stock_quantity`, `dispatched_stock_quantity`, `released_stock_quantity`, `status`, `reserve_movement_id`, `allocated_by`, `allocated_at`, `released_by`, `released_at`, `note`.

**`sales_production_requirements`** — `company_id`, `sales_order_id`, `sales_order_item_id`, `product_id`, `product_variant_id`, `stock_unit_id`, `required_stock_quantity`, `available_stock_snapshot`, `allocated_stock_snapshot`, `shortfall_quantity`, `fulfilled_quantity`, `status` (`pending`, `linked_to_production`, `fulfilled`, `cancelled`), `production_order_id`, `requested_by`, `requested_at`, `notes`.

**`dispatches`** — `company_id`, `branch_id`, `dispatch_number`, `sales_order_id`, `customer_id`, `dispatch_date`, `delivery_reference`, `vehicle_no`, `status`, `notes`, `dispatched_by`, `posted_by`, `posted_at`.

**`dispatch_items`** — `company_id`, `dispatch_id`, `sales_order_item_id`, `sales_allocation_id`, `line_no`, `product_id`, `product_variant_id`, `unit_id`, `stock_unit_id`, `dispatched_quantity`, `stock_quantity`, `godown_id`, `location_id`, `inventory_package_id`, `stock_movement_id`, `note`.

---

### 9.7 Manufacturing & WIP

**`production_orders`** — `company_id`, `order_number`, `method` (`order_based` / `stock_based`), `status`, `product_id`, `product_variant_id`, `stock_unit_id`, `planned_quantity`, `received_good_quantity`, `received_rejected_quantity`, `received_rework_quantity`, `received_scrap_quantity`, `bom_version_id`, `department_id`, `created_by`, `started_at`, `completed_at`, `completed_by`, `cancelled_at`, `cancelled_by`, `notes`, plus `production_route_id`, `production_route_code`, `production_route_name`.

**`production_order_sales_order_links`** — `company_id`, `production_order_id`, `sales_order_id`, `sales_order_item_id`, `product_id`, `product_variant_id`, `linked_quantity`, `allocated_quantity`.

**`production_material_requirements`** — `company_id`, `production_order_id`, `product_id`, `product_variant_id`, `unit_id`, `required_quantity`, `stock_unit_id`, `required_stock_quantity`, `bom_item_id`, `stage_hint`, `is_optional`, `source`, `notes`.

**`production_material_issues`** — `company_id`, `production_order_id`, `material_requirement_id`, `product_id`, `product_variant_id`, `stock_unit_id`, `quantity`, `godown_id`, `location_id`, `department_id`, `stock_movement_id`, `issued_by`, `issued_at`, `notes`.

**`production_material_returns`** — same shape as issues, ending `returned_by`, `returned_at`, `notes`.

**`production_consumption_records`** — `company_id`, `production_order_id`, `material_requirement_id`, `product_id`, `product_variant_id`, `stock_unit_id`, `consumed_quantity`, `wastage_quantity`, `recorded_by`, `recorded_at`, `notes`.

**`production_outputs`** — `company_id`, `production_order_id`, `product_id`, `product_variant_id`, `stock_unit_id`, `good_quantity`, `rejected_quantity`, `rework_quantity`, `scrap_quantity`, `godown_id`, `location_id`, `department_id`, `stock_movement_id`, `recorded_by`, `recorded_at`, `notes`.

**`production_output_allocations`** — `company_id`, `production_order_id`, `production_output_id`, `sales_order_id`, `sales_order_item_id`, `product_id`, `product_variant_id`, `stock_unit_id`, `allocated_quantity`, `allocated_by`, `allocated_at`, `notes`.

**`production_stages`** — `company_id`, `code`, `name`, `sort_order`, `department_id`, `is_active`.

**`production_order_stages`** — `company_id`, `production_order_id`, `production_stage_id`, `name`, `sort_order`, `status`, `started_at`, `completed_at`, `notes`, `completed_by`, plus the snapshot columns `production_route_stage_id`, `department_id`, `depends_on_production_order_stage_id`, `work_instructions`, `quality_checkpoint`, `allows_partial`, `allows_rework`, `source_unit_label`, `target_unit_label`.

**`production_routes`** — `company_id`, `code`, `name`, `description`, `applies_to`, `product_type_id`, `product_id`, `product_variant_id`, `department_id`, `is_default`, `is_active`, `created_by`.

**`production_route_stages`** — `company_id`, `production_route_id`, `production_stage_id`, `sort_order`, `department_id`, `depends_on_route_stage_id`, `work_instructions`, `input_unit_id`, `output_unit_id`, `quality_checkpoint`, `allows_partial`, `allows_rework`, `is_active`.

**`production_stage_assignments`** — `company_id`, `production_order_id`, `production_order_stage_id`, `department_id`, `assigned_to`, `status`, `assigned_by`, `notes`, `assigned_at`.

**`production_stage_transfers`** — `company_id`, `production_order_id`, `source_stage_id`, `destination_stage_id`, `source_department_id`, `destination_department_id`, `quantity`, `unit_id`, `is_partial`, `reason`, `initiated_by`, `transferred_at`, `notes`, `created_at`.

**`production_stage_entries`** — the append-only WIP ledger.

| Column | Meaning |
|---|---|
| `company_id` | Tenant scope. |
| `production_order_id` | Owning MO. |
| `production_order_stage_id` | Order stage row. |
| `production_stage_id` | Master stage. |
| `department_id` (nullable) | Department bucket; part of the balance key. |
| `type` | `inward`, `outward`, `transfer`, `return`, `reject`, `rework`, `scrap`, `adjust`. |
| `bucket` | `good`, `rework`, `rejected`, `scrap`. |
| `quantity` | `decimal(20,6)`. |
| `unit_id` | Always the order's `stock_unit_id`. |
| `godown_id`, `location_id`, `package_id` | Informational physical placement only. |
| `transfer_id`, `related_entry_id` | Paired legs of a transfer. |
| `reference`, `reason`, `recorded_by`, `recorded_at`, `notes`, `created_at` | Traceability and operator context. |

**`production_stage_balances`** — `company_id`, `production_order_id`, `production_stage_id`, `department_id`, `good_quantity`, `rework_quantity`, `rejected_quantity`, `scrap_quantity`, `unit_id`. Derived only; never edited by hand.

**`production_stage_rejections`** — `company_id`, `production_order_id`, `production_stage_id`, `department_id`, `entry_id`, `disposition`, `quantity`, `unit_id`, `reason`, `inspection_id`, `detected_by`, `decided_by`, `decided_at`, `notes`.

---

### 9.8 Controls, Staff & Platform Tables

**`document_sequences`** — `company_id`, `document_type`, `prefix`, `next_number`, `padding`, `is_active`. Unique per `(company_id, document_type)`.

**`approval_requests`** — `company_id`, `branch_id`, `request_number`, `module`, `approvable_type`, `approvable_id`, `title`, `summary`, `status`, `requested_by`, `requested_at`, `decided_by`, `decided_at`, `decision_reason`, `metadata` (JSON).

**`export_jobs`** — `company_id`, `user_id`, `report_key`, `format`, `filters` (JSON), `idempotency_key`, `status`, `disk`, `file_path`, `file_name`, `row_count`, `error_message`, `completed_at`.

**`erp_notifications`** — `company_id`, `user_id`, `type`, `title`, `body`, `action_url`, `data` (JSON), `read_at`.

**`staff`** — `company_id`, `user_id` (nullable login link), `code`, `name`, `phone`, `designation`, `join_date`, `is_active`. Unique `(company_id, code)`.

**`staff_salaries`** — `staff_id`, `period_ym` (`YYYY-MM`), `basic`, `allowances`, `deductions`, `net`, `paid_on`, `notes`, `created_by`. Unique `(staff_id, period_ym)`; `net` is computed by the model, never accepted from input.

**`staff_expenses`** — `staff_id`, `spent_on`, `category`, `amount`, `note`, `created_by`.

**Platform `x_*` tables** (on `config('superadmin.connection')`):

| Table | Columns |
|---|---|
| `x_business_profiles` | `company_id` (unique), `business_mode`, `operational_status`, `allow_crud`, `min_bulk_order_qty`, `require_pack_only_dispatch`, `require_partner_approval`, `custom_labels` (JSON), `notes`, `updated_by` |
| `x_module_toggles` | `company_id`, `module_key`, `is_enabled`, `disabled_reason`, `updated_by`; unique `(company_id, module_key)` |
| `x_tenant_limits` | `company_id` (unique), `max_users`, `max_branches`, `max_godowns`, `max_products`, `max_attachment_mb`, `max_daily_orders`, `allow_negative_stock_exception`, `updated_by` |
| `x_rule_overrides` | `company_id` (unique), `max_wastage_pct`, `formula_precision`, `require_qc_before_issue`, `strict_reservation_before_dispatch`, `po_prefix`, `mo_prefix`, `so_prefix`, `approval_qty_threshold`, `updated_by` |
| `x_control_audits` | `company_id`, `actor_id`, `control_area`, `action`, `before_state` (JSON), `after_state` (JSON), `reason`, `ip_address`, `created_at` |
| `x_custom_menus` | `company_id`, `parent_id` (self FK), `group_label`, `label`, `icon`, `target_url`, `required_permission`, `sort_order`, `is_active`, `updated_by` |
| `x_tenant_branding` | `company_id` (unique), `display_name`, `tagline`, `logo_path`, `primary_color`, `accent_color`, `footer_text`, `updated_by` |
| `x_custom_fields` | `company_id`, `entity_type`, `field_key`, `field_label`, `field_type`, `options` (JSON), `is_required`, `show_in_table`, `sort_order`, `is_active`, `updated_by`; unique `(company_id, entity_type, field_key)` |
| `x_custom_field_values` | `company_id`, `custom_field_id`, `entity_type`, `entity_id`, `value`; unique `(custom_field_id, entity_id)` |
| `x_dashboard_widgets` | `company_id`, `title`, `body`, `tone`, `link_label`, `link_url`, `sort_order`, `is_active`, `updated_by` |
| `x_document_templates` | `company_id`, `doc_type`, `template_preset`, `paper_size`, `accent_color`, `show_qr_barcode`, `show_signature_box`, `show_batch_lot`, `show_gst_header_fields`, `header_note`, `footer_terms`, `updated_by`; unique `(company_id, doc_type)` |
| `x_retention_settings` | `company_id` (unique), `trash_days` (default `30`), `updated_by` |
| `x_company_connections` | `company_id`, `connection_name` (unique), `driver`, `host`, `port`, `database`, `username`, `password` (encrypted), `is_active`, `last_tested_at`, `last_test_status`, `last_test_message`, `updated_by` |

---

### 9.9 Keys, Uniqueness & Index Strategy

The service layer relies on these constraints for correctness; removing them silently breaks the invariants in §5.12.

| Table | Key / Index | Why It Exists |
|---|---|---|
| `product_variants` | `(company_id, sku)` unique; `(product_id, combo_hash)` unique | No duplicate SKU or duplicate axis combination. |
| `stock_balances` | `(company_id, product_id, product_variant_id, godown_id, location_id)` unique | One balance row per physical address; NULL-safe lookup then update/insert. |
| `stock_movements` | `(company_id, product_id, godown_id, location_id, created_at)` | Fast ledger recomputation and ageing reports. |
| `package_movements` | `(package_id, created_at)`; `related_package_id` indexed | Package lineage and split/merge history. |
| `goods_receipt_allocations` | `goods_receipt_item_id` + `stock_movement_id` indexed | Reconciliation and override auditing. |
| `formula_calculation_snapshots` | `(company_id, formula_version_id)`; `(context_type, context_id)` | Trace any computed quantity back to its inputs. |
| `sales_allocations` | `(sales_order_item_id, status)`; `reserve_movement_id` | Prevent over-allocation and link reservations to ledger rows. |
| `sales_production_requirements` | `(sales_order_item_id, status)` | One pending shortfall per open line. |
| `production_stage_balances` | `(company_id, production_order_id, production_stage_id, department_id)` unique | The WIP balance key; NULL-safe for null departments. |
| `production_stage_entries` | `transfer_id`, `related_entry_id`, `(production_order_id, production_stage_id)` | Paired-leg validation and per-stage sums. |
| `document_sequences` | `(company_id, document_type)` unique | Gap-free numbering under `lockForUpdate()`. |
| `approval_requests` | `(approvable_type, approvable_id, status)` | One pending approval per entity. |
| `export_jobs` | `idempotency_key` indexed | Duplicate export dispatch prevention. |
| `audit_logs` | `(auditable_type, auditable_id)`; `created_at`; `(company_id, created_at)` | Timeline views and filtered audit search. |
| `staff_salaries` | `(staff_id, period_ym)` unique | One salary row per person per month. |
| `x_control_audits` | `(company_id, created_at)`; `(company_id, control_area)` | The 3-month activity log and per-area history. |
| `x_custom_fields` | `(company_id, entity_type, field_key)` unique | No duplicate field key per entity. |
| `x_document_templates` | `(company_id, doc_type)` unique | One active template per document per company. |

**NULL-safe unique behaviour.** MySQL and MariaDB treat `NULL` values as distinct inside unique indexes. The `stock_balances` and `production_stage_balances` keys therefore include nullable columns (`product_variant_id`, `location_id`, `department_id`), which is why the services do a locked `SELECT ... WHERE ... IS NULL` and then `UPDATE` or `INSERT` rather than relying on `upsert()`.

### 9.10 Soft-Delete & Retention Map

| Model | Soft-deletes | Recovery Path | Permanent Delete Gate |
|---|---|---|---|
| `PurchaseOrder`, `PurchaseOrderItem` | Yes | `/trash` → restore | `TrashService::forceDeleteWithBackup()` requires a JSON backup |
| `GoodsReceipt`, `GoodsReceiptItem` | Yes | `/trash` → restore | Same |
| `SalesOrder`, `SalesOrderItem` | Yes | `/trash` → restore | Same |
| `Product`, `Supplier`, `Customer` | Yes | `/trash` → restore | Same |
| `Staff` | No | Deactivate (`is_active = false`) | Blocked entirely when salary/expense history exists |
| `StockMovement`, `PackageMovement`, `ProductionStageEntry` | Never | Compensating entry only | Blocked by model `LogicException` |

Retention is controlled per company by `x_retention_settings.trash_days` (default `30`, possible range 1–3650). The `trash:purge` command permanently deletes only rows past that window **and** only when a verified backup exists.

### 9.11 Precision & Rounding Reference

| Data | Column Type | Rounding Rule |
|---|---|---|
| Stock, package, GRN, allocation, dispatch quantities | `decimal(20,6)` | Half-up to 6 decimals (`StockPostingService::PRECISION`). |
| WIP entries and balances | `decimal(20,6)` | Half-up to 6 decimals (`WipPostingService`). |
| BOM base quantity and component requirements | `decimal(20,6)` | Half-up to 6 decimals (`BomExplosionService`). |
| Formula results | `decimal(20,6)` | Formula's own `precision` (0–6) and `rounding_mode`, then `FormulaEngine` result. |
| Wastage percentages | `decimal(8,4)` | Stored as a percentage (e.g. `2.0000` = 2%). |
| Conversion factors | `decimal(20,6)` | Applied and rounded once at the end of `UnitConverter::convert()`. |
| Staff salary and expenses | `decimal(14,2)` | Currency precision; `net = basic + allowances - deductions`. |
| Tenant quota values | `unsignedInteger` / `boolean` | Whole counts, never fractional. |

### 9.12 Entity Relationship Overview

```mermaid
erDiagram
    COMPANIES ||--o{ BRANCHES : has
    BRANCHES ||--o{ DEPARTMENTS : has
    DEPARTMENTS ||--o{ SECTIONS : has
    COMPANIES ||--o{ PRODUCTS : owns
    PRODUCTS ||--o{ PRODUCT_VARIANTS : generates
    PRODUCTS ||--o{ PRODUCT_UNIT_SETTINGS : configures
    COMPANIES ||--o{ GODOWNS : owns
    GODOWNS ||--o{ LOCATIONS : contains
    PRODUCTS ||--o{ INVENTORY_PACKAGES : packed_as
    INVENTORY_PACKAGES ||--o{ PACKAGE_MOVEMENTS : journals
    GODOWNS ||--o{ STOCK_BALANCES : stores
    PRODUCTS ||--o{ STOCK_BALANCES : balances
    STOCK_BALANCES ||--o{ STOCK_MOVEMENTS : explained_by

    PURCHASE_ORDERS ||--o{ PURCHASE_ORDER_ITEMS : contains
    PURCHASE_ORDERS ||--o{ GOODS_RECEIPTS : received_by
    GOODS_RECEIPTS ||--o{ GOODS_RECEIPT_ITEMS : contains
    GOODS_RECEIPT_ITEMS ||--o{ GOODS_RECEIPT_ALLOCATIONS : allocates
    GOODS_RECEIPT_ITEMS ||--o{ QUALITY_DISPOSITIONS : releases
    INSPECTIONS ||--o{ INSPECTION_RESULTS : records
    INSPECTIONS ||--o{ QUALITY_DISPOSITIONS : decides

    FORMULAS ||--o{ FORMULA_VERSIONS : versions
    FORMULA_VERSIONS ||--o{ FORMULA_VARIABLES : declares
    FORMULA_VERSIONS ||--o{ FORMULA_TESTS : proves
    BOM_HEADERS ||--o{ BOM_VERSIONS : versions
    BOM_VERSIONS ||--o{ BOM_ITEMS : expands

    SALES_ORDERS ||--o{ SALES_ORDER_ITEMS : contains
    SALES_ORDER_ITEMS ||--o{ SALES_ALLOCATIONS : reserves
    SALES_ORDER_ITEMS ||--o{ SALES_PRODUCTION_REQUIREMENTS : shortfall
    SALES_ORDERS ||--o{ DISPATCHES : ships
    DISPATCHES ||--o{ DISPATCH_ITEMS : contains

    PRODUCTION_ORDERS ||--o{ PRODUCTION_MATERIAL_REQUIREMENTS : needs
    PRODUCTION_ORDERS ||--o{ PRODUCTION_MATERIAL_ISSUES : issues
    PRODUCTION_ORDERS ||--o{ PRODUCTION_OUTPUTS : produces
    PRODUCTION_ORDERS ||--o{ PRODUCTION_ORDER_STAGES : snapshots
    PRODUCTION_ORDER_STAGES ||--o{ PRODUCTION_STAGE_ENTRIES : ledger
    PRODUCTION_STAGE_BALANCES ||--o{ PRODUCTION_STAGE_ENTRIES : derived_from
    PRODUCTION_ROUTES ||--o{ PRODUCTION_ROUTE_STAGES : defines

    COMPANIES ||--o{ AUDIT_LOGS : records
    COMPANIES ||--o{ X_BUSINESS_PROFILES : configured_by
    COMPANIES ||--o{ X_DOCUMENT_TEMPLATES : prints_with
    COMPANIES ||--o{ STAFF : employs
    STAFF ||--o{ STAFF_SALARIES : paid
    STAFF ||--o{ STAFF_EXPENSES : spends
```

### 9.13 Adding a Migration Safely

1. **Follow the phase-prefix comment convention** already present in every migration (`// Phase N — …`).
2. **Never edit an applied migration.** Add a new `add_*` or `alter_*` migration instead; the project has precedent in `add_default_destination_to_products_table`, `add_allow_crud_to_x_business_profiles`, and the route snapshot migrations.
3. **Quantities are always `decimal(20,6)`.** Introducing a `float` or `double` for any physical quantity is a review failure.
4. **Index the tenant column first** in compound indexes (`['company_id', 'status', 'created_at']`).
5. **Add new auditable models** to `config/audit.php` (`auditable` + `morph_map`) and a new append-only ledger must be excluded deliberately with a comment.
6. **Super-Admin tables** must use `Schema::connection(config('superadmin.connection'))` and a `x_` prefix.
7. **Run the full check** (`agent/general-check.ps1` or `php artisan test` + Pint) before committing; `migrate:status` must show zero pending migrations.

---

## 10. Route & Controller Namespace Map + RBAC 5-Role Permission Matrix

TextileERP exposes **290 named routes** in [`routes/web.php`](file:///d:/xampp/htdocs/mywork/textlieserp/routes/web.php) plus the Breeze authentication routes in `routes/auth.php`. Every operational route sits behind three gates, in this order: authentication → tenant boundary → Spatie permission. This section maps what exists, where it lives, and who may call it.

### 10.1 Request Lifecycle & Middleware Stack

The global `web` middleware group is composed in [`bootstrap/app.php`](file:///d:/xampp/htdocs/mywork/textlieserp/bootstrap/app.php):

```php
$middleware->alias([
    'permission' => PermissionMiddleware::class,
    'role' => RoleMiddleware::class,
]);

$middleware->web(append: [
    ResolveTabAccount::class,
    SetCurrentCompany::class,
    EnforceTenantControls::class,
    PreventBackHistory::class,
]);
```

| # | Middleware | Responsibility | Failure Mode |
|---|---|---|---|
| 1 | `ResolveTabAccount` | Optional per-tab user from the `erp_auth_vault` session map. | Ignores unknown IDs; never spoofs a user. |
| 2 | `SetCurrentCompany` | Resolves the active company and binds `CurrentCompany`. | Falls back to the first active company or `none()`. |
| 3 | `EnforceTenantControls` | Enforces `suspended`, `read_only_freeze`, `allow_crud`, and module toggles. | `403` with a plain-language message. |
| 4 | `PreventBackHistory` | Adds no-store cache headers on authenticated responses. | Skipped for downloads (`Content-Disposition`). |
| 5 | Route `auth` / `verified` | Requires an authenticated, verified user. | Redirect to login / verification prompt. |
| 6 | Route `permission:<module>.<action>` | Spatie ability check on the current user. | `403`. |
| 7 | `EnsureSuperAdmin` (prefix `/superadmin`) | Requires the `super-admin` role. | `403` for every company user. |

`EnforceTenantControls` evaluates in a fixed order and stops at the first failure:

1. **Exempt route or no company** → allow.
2. **`operational_status = suspended`** → `403` (even for `GET`).
3. **`operational_status = read_only_freeze` and method not `GET`/`HEAD`/`OPTIONS`** → `403`.
4. **`allow_crud = false`, non-GET, route not in `READ_ONLY_POST_ROUTES`, user not `super-admin`** → `403`.
5. **Route prefix belongs to a disabled module** → `403`.

`READ_ONLY_POST_ROUTES` deliberately keeps read-like POSTs working in display-only mode: `reports.export`, `bom.explode`, `formulas.versions.preview`, `notifications.read`, `notifications.read_all`, `organisation.switch-company`, and the search endpoints.

### 10.2 Route File Organisation & Naming

| Group | Prefix | Name prefix | Guarded by | Notes |
|---|---|---|---|---|
| Auth | `/` | — | guest / auth | `routes/auth.php`: login, logout, password reset, email verification, `/super-admin` login portal. |
| Dashboard | `/dashboard` | — | `auth`, `verified` | Single controller closure rendering KPI tiles. |
| Profile | `/profile` | `profile.` | `auth` | Edit, update, delete own account. |
| Units | `/units` | `units.` | `permission:units.*` | Unit catalogue and conversions. |
| Packages | `/packages` | `packages.` | `permission:units.*` | Package journal actions and slips. |
| Inventory | `/inventory` | `inventory.` | `permission:inventory.*` | Godowns, stock, movements, adjustments, reservations. |
| Purchase | `/purchase` | `purchase.` | `permission:purchase.*` | Purchase orders and GRNs. |
| Quality | `/quality` | `quality.` | `permission:quality.*` | Standards, inspections, holds, attachments. |
| Formulas | `/formulas` | `formulas.` | `permission:formulas.*` | Formula versions, preview, tests, approve, retire. |
| BOM | `/bom` | `bom.` | `permission:bom.*` | BOM versions, explosion, attachments. |
| Sales | `/sales` | `sales.` | `permission:sales.*` | Orders, allocations, requirements, dispatches. |
| Production | `/production` | `production.` | `permission:production.*` | MOs, materials, stages, outputs, slips. |
| WIP | `/wip` | `wip.` | `permission:wip.*` | Board, routes, transfers, rejections. |
| Approvals | `/approvals` | `approvals.` | `permission:approvals.*` | Central queue. |
| Audit | `/audit` | `audit.` | `permission:audit.view` | Audit log browser. |
| Settings | `/settings` | `settings.` | `permission:settings.*` | Roles, sequences, attachment restore. |
| Staff | `/staff` | `staff.` | `permission:staff.*` | Staff, salaries, expenses, role link. |
| Trash | `/trash` | `trash.` | `permission:settings.view` | Restore and backup-gated force delete. |
| Reports | `/reports` | `reports.` | `permission:reports.*` | Index, show, export, download. |
| Notifications | `/notifications` | `notifications.` | `auth` | Inbox, mark read, mark all read. |
| Floor | `/floor` | `floor.` | `auth` | Shop-floor console, lookup, slips, search. |
| Onboarding | `/onboarding` | `onboarding.` | `auth` | 5-step setup checklist. |
| Handbooks | `/handbooks` | `handbooks.` | `auth` | Role cheat-sheets. |
| Organisation | `/organisation` | `organisation.` | `permission:organisation.*` | Company → branch → department → section. |
| Masters | `/masters` | `masters.` | `permission:masters.*` | Product types, categories, products, attributes, parties. |
| Super-Admin | `/superadmin` | `superadmin.` | `EnsureSuperAdmin` | Control plane, studio, templates, connections, activity. |

### 10.3 Route Inventory by Module

| Module | Routes | Permission middleware buckets |
|---|---|---|
| Units | 8 | `.view`, `.create`, `.update`, `.delete` |
| Packages | 13 | `.view`, `.create`, `.update` |
| Inventory | 17 | `.view`, `.create`, `.update`, `.adjust` |
| Purchase | 19 | `.view`, `.create`, `.update`, `.approve`, `.delete` |
| Quality | 17 | `.view`, `.create`, `.update`, `.approve` |
| Formulas | 11 | `.view`, `.create`, `.update`, `.approve` |
| BOM | 13 | `.view`, `.create`, `.update`, `.approve` |
| Sales | 25 | `.view`, `.create`, `.update`, `.approve`, `.delete` |
| Production | 23 | `.view`, `.create`, `.update`, `.delete` |
| WIP | 18 | `.view`, `.create`, `.update` |
| Approvals | 4 | `.view`, `.approve` |
| Audit | 1 | `.view` |
| Settings | 4 | `.view`, `.update` |
| Staff | 10 | `.view`, `.create`, `.update`, `.delete` |
| Trash | 3 | `settings.view` |
| Reports | 4 | `.view`, `.export` |
| Notifications | 3 | Authenticated only |
| Floor / search | 3 | Authenticated only |
| Onboarding / handbooks | 2 | Authenticated only |
| Organisation | 25 | `.view`, `.create`, `.update`, `.delete` |
| Masters | 39 | `.view`, `.create`, `.update`, `.delete` |
| Super-Admin | 23 | `EnsureSuperAdmin` + `Gate::before` |
| Auth / dashboard / profile | 5 | guest / `auth` |

**Complete named-route catalogue.** The names below are the canonical strings used by `route()`, `config/navigation.php`, tests, and Blade views.

```text
home dashboard profile.edit profile.update profile.destroy

units.index units.create units.store units.conversions.store units.edit
units.update units.destroy units.conversions.destroy

packages.index packages.create packages.slip packages.trace packages.show
packages.store packages.issue packages.split packages.relabel packages.merge
packages.close packages.reject packages.transfer

inventory.godowns.index inventory.stock.index inventory.movements.index
inventory.reservations.index inventory.godowns.create inventory.godowns.store
inventory.godowns.locations.store inventory.godowns.edit inventory.godowns.update
inventory.locations.update inventory.adjustments.create inventory.adjustments.store
inventory.reservations.create inventory.reservations.store inventory.reservations.release
inventory.godowns.destroy inventory.locations.destroy

purchase.orders.index purchase.grns.index purchase.orders.create purchase.orders.store
purchase.grns.create purchase.grns.store purchase.orders.show purchase.grns.show
purchase.orders.print purchase.grns.print purchase.orders.edit purchase.orders.update
purchase.orders.submit purchase.orders.close purchase.orders.cancel purchase.grns.post
purchase.orders.approve purchase.orders.destroy purchase.grns.destroy

quality.standards.create quality.standards.store quality.inspections.create
quality.inspections.store quality.standards.index quality.inspections.index
quality.holds.index quality.standards.show quality.inspections.show
quality.attachments.download quality.standards.edit quality.standards.update
quality.inspections.results.store quality.attachments.store quality.attachments.destroy
quality.inspections.complete quality.holds.dispose

formulas.create formulas.store formulas.index formulas.show formulas.versions.preview
formulas.versions.edit formulas.versions.update formulas.versions.store
formulas.versions.test formulas.versions.approve formulas.versions.retire

bom.create bom.store bom.index bom.show bom.explode bom.attachments.download
bom.versions.edit bom.versions.update bom.versions.store bom.attachments.store
bom.attachments.destroy bom.versions.approve bom.versions.retire

sales.orders.create sales.orders.store sales.dispatches.create sales.dispatches.store
sales.orders.index sales.orders.show sales.allocations.index sales.requirements.index
sales.availability sales.dispatches.index sales.dispatches.trace sales.dispatches.show
sales.dispatches.print sales.orders.confirm sales.orders.edit sales.orders.update
sales.orders.close sales.orders.cancel sales.allocations.store sales.allocations.release
sales.requirements.store sales.requirements.cancel sales.dispatches.post
sales.orders.destroy sales.dispatches.destroy

production.orders.create production.orders.store production.materials.store
production.materials.returns production.materials.consume production.materials.requirement
production.outputs.store production.stages.store production.orders.index
production.orders.slip production.orders.trace production.orders.show
production.stages.index production.attachments.download production.orders.start
production.orders.complete production.orders.cancel production.orders.stages.complete
production.stages.update production.attachments.store production.attachments.destroy
production.orders.destroy production.stages.destroy

wip.routes.create wip.routes.store wip.routes.stages.store wip.transfers.store
wip.entries.store wip.rejections.store wip.board.index wip.orders.show
wip.routes.index wip.routes.show wip.routes.edit wip.routes.update wip.routes.destroy
wip.routes.stages.update wip.routes.stages.destroy wip.adjustments.store
wip.assignments.store wip.rejections.dispose

approvals.index approvals.approve approvals.reject approvals.cancel
audit.index
settings.roles settings.sequences.update settings.attachments.restore settings.attachments.destroy

staff.index staff.create staff.store staff.salaries.store staff.expenses.store
staff.show staff.edit staff.update staff.role.update staff.destroy

trash.index trash.restore trash.force-delete
reports.index reports.show reports.export reports.exports.download
notifications.index notifications.read notifications.read_all search
floor.index floor.lookup onboarding.index handbooks.index

organisation.companies.index organisation.branches.index organisation.departments.index
organisation.sections.index organisation.switch-company organisation.companies.create
organisation.companies.store organisation.branches.create organisation.branches.store
organisation.departments.create organisation.departments.store organisation.sections.create
organisation.sections.store organisation.companies.edit organisation.companies.update
organisation.branches.edit organisation.branches.update organisation.departments.edit
organisation.departments.update organisation.sections.edit organisation.sections.update
organisation.companies.destroy organisation.branches.destroy organisation.departments.destroy
organisation.sections.destroy

masters.suppliers.index masters.customers.index masters.product-types.index
masters.categories.index masters.products.index masters.attributes.index
masters.suppliers.create masters.suppliers.store masters.customers.create
masters.customers.store masters.product-types.create masters.product-types.store
masters.categories.create masters.categories.store masters.products.create
masters.products.store masters.attributes.create masters.attributes.store
masters.suppliers.edit masters.suppliers.update masters.customers.edit
masters.customers.update masters.product-types.edit masters.product-types.update
masters.categories.edit masters.categories.update masters.products.edit
masters.products.update masters.products.variants.sync masters.products.variants.store
masters.products.variants.update masters.attributes.edit masters.attributes.update
masters.suppliers.destroy masters.customers.destroy masters.product-types.destroy
masters.categories.destroy masters.products.destroy masters.attributes.destroy

superadmin.index superadmin.show superadmin.profile.update superadmin.modules.update
superadmin.limits.update superadmin.rules.update superadmin.retention.update
superadmin.backups.download superadmin.studio.show superadmin.studio.branding.update
superadmin.studio.menus.store superadmin.studio.menus.destroy superadmin.studio.fields.store
superadmin.studio.fields.destroy superadmin.studio.widgets.store
superadmin.studio.widgets.destroy superadmin.templates.show superadmin.templates.preview
superadmin.templates.update superadmin.connection.update superadmin.connection.test
superadmin.cache.clear superadmin.activity
```

### 10.4 Controller Directory & Responsibility Map

Controllers live under `app/Http/Controllers/` in module folders and stay thin: validate with a FormRequest, call one domain service, flash a plain-language message, redirect. There are **67 concrete controllers** plus the base `Controller`.

| Namespace | Controllers | Responsibility |
|---|---|---|
| `Auth\` | `AuthenticatedSessionController`, `SuperAdminSessionController`, `ConfirmablePasswordController`, `EmailVerificationNotificationController`, `EmailVerificationPromptController`, `NewPasswordController`, `PasswordController`, `PasswordResetLinkController`, `SessionSettingsController`, `VerifyEmailController` | Breeze flows, the separate Super-Admin login portal, and per-session display settings. |
| `Organisation\` | `CompanyController`, `BranchController`, `DepartmentController`, `SectionController` | The four-level organisation tree plus company switching. |
| `Masters\` | `ProductTypeController`, `CategoryController`, `ProductController`, `ProductAttributeController`, `SupplierController`, `CustomerController` | Dynamic masters, typed attributes, variant sync. |
| `Units\` | `UnitController`, `PackageController` | Global unit catalogue, conversions, and the package journal UI. |
| `Inventory\` | `GodownController`, `StockController`, `ReservationController` | Godowns/racks, stock enquiry, movements, adjustments, reservations. |
| `Purchase\` | `PurchaseOrderController`, `GoodsReceiptController` | PO lifecycle and GRN draft/post/print. |
| `Quality\` | `QualityStandardController`, `InspectionController`, `HoldController`, `QualityAttachmentController` | Standards, inspections, hold workbench, certificates. |
| `Formula\` | `FormulaController` | Formula CRUD, versions, preview, tests, approve/retire. |
| `Bom\` | `BomController`, `BomAttachmentController` | BOM versions, explosion, attachments. |
| `Sales\` | `SalesOrderController`, `SalesAllocationController`, `SalesProductionRequirementController`, `DispatchController` | Buyer orders, reservations, shortfalls, dispatches. |
| `Production\` | `ProductionOrderController`, `ProductionMaterialController`, `ProductionStageController`, `ProductionOutputController`, `ProductionAttachmentController` | MO lifecycle, material issue/return/consume, stages, outputs, job cards. |
| `Wip\` | `WipBoardController`, `WipRouteController`, `WipMovementController`, `WipAssignmentController`, `WipRejectionController` | WIP board, route master, transfers, assignments, rejections. |
| `Controls\` | `ApprovalController`, `AuditLogController`, `NotificationController`, `SettingsController` | Approvals, audit browser, notifications, roles/sequences. |
| `Reports\` | `ReportController` | Report index, detail, export, download. |
| `Staff\` | `StaffController`, `StaffSalaryController`, `StaffExpenseController` | Phase 22 HR module. |
| `SuperAdmin\` | `ControlPlaneController`, `StudioController`, `TemplateController`, `CompanyConnectionController`, `ActivityController`, `MaintenanceController` | The entire `x_*` control plane. |
| `Ui\` | `FloorConsoleController`, `GlobalSearchController`, `HandbookController`, `OnboardingController`, `TraceabilityController` | Shop floor, `Ctrl+K` search, handbooks, wizard, traceability. |
| root | `ProfileController`, `TrashController` | Own-profile management and the trash UI. |

### 10.5 Route-Model Binding & Tenant Scoping Rules

- **Implicit binding** is used for all resource routes (`{purchase_order}`, `{goods_receipt}`, `{production_order}`, `{package}`, `{staff}`, …).
- **Cross-tenant access returns `404`** at binding time when the model is not found inside the current connection, and `403` when a controller re-checks with an explicit `company_id` comparison (e.g. `StaffController::denyUnlessInScope()`).
- **`CurrentCompany` is authoritative.** A controller may not trust a `company_id` supplied in the request body; every create path injects `CurrentCompany::id()`.
- **Super-Admin routes** take `{company}` explicitly and operate across tenants; they never use `CurrentCompany` for the target.
- **Portal separation:** `/super-admin` login is handled by `SuperAdminSessionController` and is separate from the company login at `/login`.

### 10.6 The 5 RBAC Roles

[`RolePermissionSeeder`](file:///d:/xampp/htdocs/mywork/textlieserp/database/seeders/RolePermissionSeeder.php) defines the roles in ascending authority and grants permissions per module:

| Role | Rank | Intended Persona | Baseline Capability |
|---|---|---|---|
| `viewer` | 1 | Auditor / observer | `*.view` plus `reports.export`. |
| `operator` | 2 | Storekeeper, QA checker, floor supervisor, sales desk | `view`, `create`, `update` on operational modules. |
| `manager` | 3 | Mill owner / manager | Operator plus `approve`, `adjust`, `reports.export`, and `staff.delete`. |
| `admin` | 4 | Company administrator | Full company CRUD including `delete`. |
| `super-admin` | 5 | Platform owner | Everything, plus the entire `/superadmin` plane via `Gate::before`. |

### 10.7 Module × Action Permission Matrix

The naming convention is `{module}.{action}`. A blank cell means the permission is **not** granted by the seeder.

| Module | Actions | viewer | operator | manager | admin | super-admin |
|---|---|---|---|---|---|---|
| `organisation` | view / create / update / delete | view | view, create, update | view, create, update | all | all |
| `masters` | view / create / update / delete | view | view, create, update | view, create, update | all | all |
| `units` | view / create / update / delete | view | view, create, update | view, create, update | all | all |
| `inventory` | view / create / update / adjust | view | view, create, update | view, create, update, adjust | all | all |
| `purchase` | view / create / update / approve / delete | view | view, create, update | view, create, update, approve | all | all |
| `quality` | view / create / update / approve | view | view, create, update | all | all | all |
| `formulas` | view / create / update / approve | view | view, create, update | all | all | all |
| `bom` | view / create / update / approve | view | view, create, update | all | all | all |
| `sales` | view / create / update / approve / delete | view | view, create, update | view, create, update, approve | all | all |
| `production` | view / create / update / delete | view | view, create, update | view, create, update | all | all |
| `wip` | view / create / update | view | all | all | all | all |
| `reports` | view / export | both | view | both | both | both |
| `approvals` | view / approve | view | view | both | both | both |
| `audit` | view | view | view | view | view | view |
| `settings` | view / update | view | view, update | view, update | view, update | view, update |
| `staff` | view / create / update / delete | view | view, create, update | all | all | all |

`manager` additionally receives `staff.delete` through the seeder's `ROLE_MODULE_EXTRA` map, but **not** `purchase.delete` or `masters.delete` — a deliberate separation between operational correction and destructive master maintenance.

### 10.8 Gate Composition & Display-Only Interaction

Phase 23 adds a second gate layer on top of raw permissions. `AppServiceProvider::registerCrudSwitchGate()` denies `.create`, `.update`, `.delete`, `.adjust`, and `.approve` abilities when `crudEnabled()` is `false`, for every non-`super-admin`. The effect is that a company `admin` who normally passes `purchase.create` is denied by the gate instead, and the Blade helpers hide the corresponding buttons.

| Check | Layer | Result in Display-Only Mode |
|---|---|---|
| `@can('purchase.create')` | Gate | `false` → button not rendered |
| `permission:purchase.create` | Route middleware | Passes, but the controller is unreachable because the route is a write route blocked by `EnforceTenantControls`. |
| `GET /purchase/orders` | Route middleware | `200` — viewing stays available. |
| `GET /reports/export?...` | Route middleware | `200` — exports are in `READ_ONLY_POST_ROUTES` and remain available. |
| `POST /purchase/orders` | `EnforceTenantControls` | `403` with the display-only message. |
| Any route, `super-admin` | `Gate::before` | Always allowed. |

### 10.9 Exempt Routes

`EnforceTenantControls::isExempt()` skips tenant freeze/suspension checks for routes that must always work so a user can recover or leave:

`home`, `dashboard`, `login`, `logout`, `company.switch`, every `superadmin.*` route, every `profile.*`, `password.*`, `verification.*`, and any unnamed route.

This is what makes a suspended tenant still able to show the suspension page, sign out, and switch to another company they legitimately belong to.

### 10.10 How the Route Map Is Tested

[`AuthzMatrixTest`](file:///d:/xampp/htdocs/mywork/textlieserp/tests/Feature/Authz/AuthzMatrixTest.php) is the executable version of this section:

- Enumerates the application routes through `Route::getRoutes()` and asserts that every non-public route requires authentication.
- Asserts each role receives `200`, `302`, or `403` consistently for the module routes it should or should not reach.
- Pins the five roles against sensitive write routes (`approve`, `delete`, `adjust`) so an accidental middleware removal fails the suite instead of shipping quietly.
- Complements [`RbacTest`](file:///d:/xampp/htdocs/mywork/textlieserp/tests/Feature/RbacTest.php), which asserts role assignment rules, and [`SecurityHardeningTest`](file:///d:/xampp/htdocs/mywork/textlieserp/tests/Feature/Hardening/SecurityHardeningTest.php), which asserts the tenant and rate-limit boundaries.

When you add a route, add it to the navigation config **and** to the authorization matrix; the test is deliberately exhaustive because a missing permission on one POST endpoint is the most common way a multi-tenant ERP leaks data.

---

## 11. Local Windows/XAMPP Setup, Seeding, Vite Auto-Heal & Testing

TextileERP is developed on **Windows + XAMPP** but runs on any PHP 8.2 host. This section takes a clean clone to a logged-in dashboard, then documents the build and test loop.

### 11.1 Prerequisites

| Requirement | Version / Notes |
|---|---|
| PHP | **8.2+** with `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `gd`, `zip`, `intl` enabled. |
| Composer | 2.x. |
| Node.js | 18+ (Vite 6 requires an active LTS). |
| npm | Ships with Node. |
| Database | **MariaDB 10.4+** or **MySQL 8** for development (the shipped `.env` targets a `textilerp` schema). SQLite is used automatically by the test suite. |
| Web root | XAMPP `htdocs` or any directory served by `php artisan serve`. |
| Browser | Current Chrome/Edge/Firefox. The UI uses Alpine.js and Tailwind 4, no IE support. |

On this machine, PHP is **not** on `PATH`; `serve.ps1` and `run-tests.ps1` point at `D:\xampp\php\php.exe`. Adjust those two scripts if your PHP lives elsewhere.

### 11.2 Quick Start (Five Commands)

```bash
# 1. PHP + JS dependencies
composer install
npm install

# 2. Environment: copy the template, then set DB credentials
cp .env.example .env        # Windows PowerShell: Copy-Item .env.example .env
php artisan key:generate

# 3. Schema + realistic demo data
php artisan migrate --seed

# 4. Frontend production assets
npm run build

# 5. Serve
php artisan serve           # http://127.0.0.1:8000
```

On Windows with XAMPP, the same flow through the provided scripts:

```powershell
.\serve.ps1                 # auto-detects PHP, then runs artisan serve
.\run-tests.ps1             # full PHPUnit suite + Pint check
.\agent\general-check.ps1   # git, npm, migrations, artisan, tests, Pint
```

### 11.3 Environment Configuration

`.env.example` is the committed template; `.env` is gitignored (it is also never read by tooling that could leak a secret). The keys that matter for TextileERP:

| Key | Typical Local Value | Why It Matters |
|---|---|---|
| `APP_NAME` | `TextileERP` | Shown in the shell, print headers, and mails. |
| `APP_ENV` | `local` | Enables debug pages and `@vite` dev assets. |
| `APP_KEY` | generated | Required for encryption and sessions. |
| `APP_URL` | `http://127.0.0.1:8000` | Used in generated URLs and print links. |
| `APP_DEBUG` | `true` locally | **Must be `false` in production**; stack traces can expose tenant data. |
| `DB_CONNECTION` | `mysql` (or `mariadb`) | `sqlite` is supported for throwaway demos. |
| `DB_HOST` / `DB_PORT` | `127.0.0.1` / `3306` | XAMPP defaults. |
| `DB_DATABASE` | `textilerp` | The schema all 113 migrations target. |
| `DB_USERNAME` / `DB_PASSWORD` | `root` / empty on XAMPP | Use a dedicated user in production. |
| `SESSION_DRIVER` | `database` | Required for the per-tab session vault and company scoping. |
| `CACHE_STORE` | `database` | Resolvers cache tenant controls for 10 minutes here. |
| `QUEUE_CONNECTION` | `database` | `ExportReportJob` needs a worker; `sync` works for a quick demo. |
| `FILESYSTEM_DISK` | `local` | Attachments and trash JSON backups are written to `storage/app`. |
| `ROOT_PASSWORD` | empty (falls back to `password`) | Only read by `RootUserSeeder`; **never commit a real value**. |
| `SUPERADMIN_DB_CONNECTION` | empty | Empty = `x_*` tables share the main connection. |

> **Never commit `.env`.** `.env.example` deliberately carries only placeholders. The local `LOGIN.txt` note that documents this machine's root password is also gitignored.

### 11.4 Database Setup

**MariaDB / MySQL (recommended).** Create the schema once:

```sql
CREATE DATABASE textilerp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Then point `.env` at it (`DB_CONNECTION=mysql`, `DB_DATABASE=textilerp`) and run migrations. InnoDB is required for the row-level locking that makes the ledgers safe.

**SQLite (demo only).** Set `DB_CONNECTION=sqlite` and `DB_DATABASE=/absolute/path/database.sqlite`. The project already ships every migration in a form SQLite accepts, so a demo on a laptop works — but SQLite serialises writers globally, so it is not suitable for a real mill with concurrent operators.

**Tests always use `:memory:` SQLite.** [`phpunit.xml`](file:///d:/xampp/htdocs/mywork/textlieserp/phpunit.xml) hard-sets:

```xml
<env name="DB_CONNECTION" value="sqlite"/>
<env name="DB_DATABASE" value=":memory:"/>
<env name="CACHE_STORE" value="array"/>
<env name="QUEUE_CONNECTION" value="sync"/>
<env name="SESSION_DRIVER" value="array"/>
```

This is a deliberate safety rail: the suite can never truncate the development MySQL database. Every feature test uses `RefreshDatabase`, which migrates a fresh in-memory schema per test.

### 11.5 Migrations, Seeders & Demo Data

```bash
php artisan migrate              # apply all 113 migrations
php artisan migrate --seed       # apply + run DatabaseSeeder
php artisan migrate:fresh --seed # rebuild from scratch (destroys dev data)
php artisan db:seed              # re-run seeders only (idempotent)
php artisan db:seed --class=DemoDataSeeder
```

**Seeder order** (`DatabaseSeeder`) is intentional and re-runnable:

1. `RolePermissionSeeder` — five roles and the full permission matrix.
2. `UnitCatalogueSeeder` — 9 global categories, 29 units, 52 conversions.
3. Organisation — company `Aarav Textiles Pvt Ltd` (`ARV`), branch `MILL1`, departments `WEAV` and `DYE`, sections `WARP`, `WEFT`, `FIN1`.
4. `PartySeeder` — demo suppliers and customers (one inactive each).
5. `MasterSeeder` — product types, categories, products, attributes and variants.
6. Demo logins — one account per role.
7. `RootUserSeeder` — the primary `root` login.
8. `DemoDataSeeder` — the full mill story (GRN, quality hold, MO, WIP, SO) created **through the real services**, never with raw balance inserts.

**Demo logins after seeding** (development only):

| Username | Email | Role | Password |
|---|---|---|---|
| `root` | `root@textileerp.test` | `super-admin` | `ROOT_PASSWORD` from `.env`, else `password` |
| `superadmin` | `superadmin@textileerp.test` | `super-admin` | `password` |
| `admin` | `admin@textileerp.test` | `admin` | `password` |
| `manager` | `manager@textileerp.test` | `manager` | `password` |
| `operator` | `operator@textileerp.test` | `operator` | `password` |
| `viewer` | `viewer@textileerp.test` | `viewer` | `password` |

The login form accepts either the email or the username. `RootUserSeeder` is idempotent and **never overwrites an existing password**, so changing the root password locally survives later reseeds.

### 11.6 Frontend Build, Design Tokens & Vite Notes

```bash
npm run dev            # Vite dev server with hot reload
npm run build          # production bundle + manifest in public/build
npm run start          # alias for vite
npm run check:console  # headless-Chrome console sweep across every page (last task)
```

`npm run check:console` (`scripts/console-check.mjs`) drives a real headless Chrome through the app — every parameterless GET route plus all Studio tabs, or only the paths you name — and **exits non-zero** on any console error, uncaught exception, failed request or non-2xx status. It logs in as `root` with `ROOT_PASSWORD` from `.env` (`CHECK_USER` / `CHECK_PASS` override), auto-detects Chrome/Edge (`CHROME_PATH` overrides), and prints the offending Alpine expression when an `x-data` fails to compile:

```bash
npm run check:console                            # full sweep (86 pages)
npm run check:console -- /dashboard /bom/1       # targeted paths
node scripts/console-check.mjs --guest           # logged-out pages only
node scripts/console-check.mjs --modal           # also open each page's first modal form
```

It is wired in as the **last task** of `agent/general-check.ps1` (step 7, right before the summary): the check boots `php artisan serve --port=8000` itself if nothing is already listening, runs the sweep, and tears the server down again. Skip it with `-SkipConsole` or `-Quick`.

`npm run build` is wrapped by a `prebuild` step that deletes `public/hot`:

```json
"prebuild": "node -e \"try{require('fs').unlinkSync('public/hot')}catch{}\""
```

That single line is the **Vite auto-heal**: if a dev-server run was interrupted, a stale `public/hot` file makes Laravel keep pointing at a dead dev server and every page renders unstyled. Deleting it before a production build guarantees `@vite` falls back to the manifest.

**Design tokens** live in [`tailwind.config.js`](file:///d:/xampp/htdocs/mywork/textlieserp/tailwind.config.js):

- `brand.*` — indigo yarn/spool palette used for primary actions.
- `module.*` — per-module accents: `purchase` indigo, `inventory` teal, `production` amber, `sales` rose, `quality` cyan, `formula` violet, `wip` orange.
- `surface.*` — semantic CSS-variable surfaces (`base`, `card`, `muted`, `line`, `ink`, `soft`) so dark mode is a single class switch.
- `shadow.card`, `shadow.pop`, `shadow.innerrail`, and `toast-in` / `fade-up` animations.

**Per-company themes without a rebuild (Phase 29).** `config/superadmin.php` → `ui_theme_presets` defines four preset packs (`default`, `soft`, `contrast`, `compact_dense` — each a primary/accent/font triple). The layouts inject them as `:root` custom properties (`--brand-primary`, `--brand-accent`, `--font-ui`, `--density-row`) **only when the company has a theme row**, and consumers read them through a fallback chain — `.btn-primary` uses `var(--brand-primary, var(--studio-primary, #4f46e5))`, so tenant branding colours and presets override at runtime while an unthemed company keeps the original indigo. Because presets only remap variables, **Tailwind tokens stay authoritative and `npm run build` never runs per theme.** `html[data-density="compact"]` switches `.erp-table` row padding, and `body.font-sans` reads `var(--font-ui)` (unlayered on purpose, so it outranks the utility regardless of specificity).

**Vite watcher guard.** `vite.config.js` ignores `storage/**` and `vendor/**` because on Windows the compiled Blade cache is rewritten constantly by artisan and the test suite, which makes chokidar throw `EBUSY` and kills the dev server mid-run.

**Assets.** Everything under `public/assets/` is public-domain or generated in-repo; [`ASSETS.txt`](file:///d:/xampp/htdocs/mywork/textlieserp/ASSETS.txt) records provenance for every SVG, GIF, and Lottie file. The Lottie player is code-split and only imported when a `<lottie-player>` element exists, so pages without animation never download it.

### 11.7 Running the Application

| Command | What Starts | When to Use |
|---|---|---|
| `php artisan serve` | PHP built-in server on `127.0.0.1:8000` | Simplest local run. |
| `.\serve.ps1` | Resolves PHP, then `artisan serve` | Windows/XAMPP terminals opened before PHP was on `PATH`. |
| `composer dev` | Server + queue listener + Pail logs + Vite, in one terminal | Full development loop with live assets and queued exports. |
| `npm run dev` | Vite only | When the backend is already running. |

`composer dev` uses `concurrently` with four named streams (`server`, `queue`, `logs`, `vite`) and disables the process timeout, so a long queue wait does not kill the session.

### 11.8 Testing

```bash
php artisan test                       # whole suite
php artisan test --filter=StockPosting # one area
php artisan test tests/Feature/Inventory/StockPostingServiceTest.php
php artisan test --parallel            # optional speed-up
vendor/bin/pint --test                 # code style only
```

**Suite layout.** 90 test files across two suites:

| Suite | Location | Focus |
|---|---|---|
| Unit | `tests/Unit` | `FormulaLexerParserTest`, base examples. |
| Feature | `tests/Feature` | Domain services, UI flows, security, seeding, authorization. |

| Area | Representative tests | What They Protect |
|---|---|---|
| Inventory ledger | `StockPostingServiceTest`, `PackageServiceTest`, `PackageTransferTest` | On-hand/reserved math, no-negative guard, transfer pairing. |
| Purchase & GRN | `PurchaseOrderServiceTest`, `GoodsReceiptServiceTest`, `PurchaseEdgeCasesTest` | Header/line partitions, allocation equality, overrides. |
| Quality | `QualityDispositionServiceTest`, `QualityAttachmentTest`, `QualitySchemaTest` | Hold conservation and release-only posting. |
| Formula & BOM | `FormulaLexerParserTest`, `FormulaEngineTest`, `FormulaLifecycleTest`, `BomSchemaAndServiceTest` | No `eval()`, limits, test-gated approval, cycles. |
| Sales | `SalesOrderServiceTest`, `SalesAllocationServiceTest`, `DispatchServiceTest` | Availability, reservation release, atomic dispatch. |
| Production | `ProductionOrderServiceTest`, `ProductionMaterialServiceTest`, `ProductionOutputServiceTest` | Method policy, consumption identity, excess output split. |
| WIP | `WipPostingServiceTest`, `RouteResolverTest`, `WipIntegrationTest` | Stage/dept balance keys, paired transfers, snapshots. |
| Security | `AuthzMatrixTest`, `RbacTest`, `SecurityHardeningTest`, `MultiTabSessionVaultTest` | Route auth, role matrix, tenant isolation, tab vault. |
| Human errors | `HumanLoginMatrixTest`, `HumanInteractionTest` | 419 recovery, deactivated-company login, display-only UX. |
| Super-Admin | `SuperAdminControlPlaneTest`, `SuperAdminStudioTest`, `SuperAdminPrintTemplateTest`, `CompanyCrudSwitchTest`, `CompanyConnectionTest`, `CacheClearTest`, `SuperAdminActivityLogTest` | Every `x_*` control and its audit trail. |
| Seeding | `DemoDataSeederTest`, `MasterSeederTest`, `UnitCatalogueSeederTest` | Idempotency and demo-story integrity. |

**Baseline.** The documented baseline is **684 tests / 12,248 assertions passing**, Pint clean, `npm run build` green, and all 113 migrations applied. Treat any number below that as a regression.

### 11.9 One-Shot Health Check

[`agent/general-check.ps1`](file:///d:/xampp/htdocs/mywork/textlieserp/agent/general-check.ps1) is the pre-commit gate required by project rule R8:

| Stage | Command | Failure Meaning |
|---|---|---|
| Git | `git status`, `git log -1` | Confirms branch and pending changes. |
| Node | `npm ls --depth=0` | Missing or extraneous packages. |
| Build | `npm run build` | Broken Blade/Vite asset graph. |
| Database | MariaDB reachability + `migrate:status` | Pending migrations or a down database. |
| Artisan | `route:list --except-vendor` | Route/config fatal error. |
| Tests | `php artisan test` | Domain or UI regression. |
| Style | `vendor/bin/pint --test` | Formatting drift. |

Use `-Quick` mid-phase to skip the full PHPUnit run while still checking git, npm, migrations, artisan, and Pint. `run-tests.ps1` is the smaller equivalent that runs only PHPUnit and Pint.

### 11.10 Verify the Install in Two Minutes

1. Open `/login` and sign in as `admin` / `password`.
2. The dashboard must show four KPI tiles (on-hand stock, pending receipts, work in progress, open sales orders).
3. Open **Setup wizard** (`/onboarding`) — with demo data, all five steps should be ticked.
4. Open **Stock enquiry** (`/inventory/stock`) — quantities should show on-hand, reserved, and free columns.
5. Press `Ctrl+K` and search for `POP1`; product and variant hits should appear.
6. Open **WIP & routes** (`/wip`) — the seeded route and stage balances should render.
7. Sign in as `viewer` and confirm Create/Edit buttons disappear while reports still export.

### 11.11 Common Setup Failures

| Symptom | Cause | Fix |
|---|---|---|
| Every page unstyled | Stale `public/hot` from an interrupted `npm run dev`. | `npm run build` (the `prebuild` hook removes it) or delete `public/hot`. |
| `Vite manifest not found` | No production build yet. | `npm run build`. |
| `SQLSTATE[HY000] [1045] Access denied` | Wrong DB credentials. | Update `DB_USERNAME` / `DB_PASSWORD`, then `php artisan config:clear`. |
| `Base table or view not found` | Migrations not applied. | `php artisan migrate --seed`. |
| Tests wipe/refuse to run against MySQL | `phpunit.xml` overridden by a stray env var. | Unset `DB_CONNECTION` in the shell; the XML must win. |
| Permission `403` for `admin` | Roles not seeded. | `php artisan db:seed --class=RolePermissionSeeder`. |
| `419 Page Expired` | Stale CSRF token. | Refresh; the app redirects back with a friendly message by design. |
| Login refused for a valid user | Company deactivated. | Super-Admin must reactivate the company (`operational_status`). |
| `Vite EBUSY` on Windows | Watcher touching `storage/framework/views`. | Already ignored in `vite.config.js`; restart `npm run dev` if it persists. |
| Exports stay queued | No queue worker. | `php artisan queue:work` or `composer dev`. |
| `trash:purge` skips rows | Backup file missing. | Run the Super-Admin backup download, then purge again. |

---

## 12. Operations Runbook, Backup/Restore & Troubleshooting FAQ

> **Sources:** [`agent/RUNBOOK.md`](agent/RUNBOOK.md) · [`agent/general-check.ps1`](agent/general-check.ps1) · `app/Console/Commands/PurgeExpiredTrash.php` · `app/Services/TrashService.php` · `.env.example`
> This section is the **operator-facing** half of the guide. Sections 1–11 explain what the system *is*; this section explains how to **run it, protect its data, and unstick it** at 3 a.m.

### 12.1 Canonical Paths & Tooling (Windows / XAMPP)

Every command in this section assumes this exact toolchain. The PHP binary is **not on `PATH`** in a default XAMPP install, so it is always invoked by absolute path (or through `agent/env.ps1`, which auto-locates it from `PATH` → XAMPP → registry).

| Tool | Path / Command | Notes |
|---|---|---|
| Workspace | `D:\xampp\htdocs\mywork\textlieserp` | Repo root; all artisan/npm/git commands run from here. |
| PHP CLI | `D:\xampp\php\php.exe` | Not on `PATH`. `agent/env.ps1` → `Get-PhpExe` finds it. |
| Composer | `D:\xampp\php\composer.bat` | Invoke with `&` so PowerShell runs the `.bat`. |
| MySQL / MariaDB | `D:\xampp\mysql\bin\mysql.exe`, `mysqldump.exe` | Server must listen on `127.0.0.1:3306`. |
| Apache URL | `http://localhost/mywork/textlieserp/public/` | Health endpoint: **`/up`** (Laravel's default). |
| Dev root login | `root` / value of `ROOT_PASSWORD` in `.env` | Seeded by `RootUserSeeder`. Falls back to `password` when empty. |
| PHP host | `D:\xampp\php\php.exe -S localhost:8000 -t public` | Alternative to Apache for a quick serve. |

**PowerShell alias used throughout:**

```powershell
$php = 'D:\xampp\php\php.exe'
& $php artisan <command>
```

### 12.2 Daily Operations Runbook

#### 12.2.1 Morning startup order

Run these in order. Each step gates the next — do not skip ahead.

| # | Action | Command / Where | Pass Criteria |
|---|---|---|---|
| 1 | Start services | XAMPP Control Panel → **Start** Apache + MySQL | Ports 80/443/3306 listening |
| 2 | Confirm DB reachability | `Test-NetConnection 127.0.0.1 -Port 3306` | `TcpTestSucceeded = True` |
| 3 | Confirm schema is current | `& $php artisan migrate:status` | **Zero** `Pending` rows |
| 4 | Confirm routes/config boot | `& $php artisan route:list --except-vendor` | Exit code `0` |
| 5 | Start the queue worker | `& $php artisan queue:work --tries=3 --timeout=120` | Process stays alive; no `failed_jobs` growth |
| 6 | Confirm assets are built | `npm run build` (or check `public/build/manifest.json`) | `Vite manifest found` |
| 7 | Open the app | `http://localhost/mywork/textlieserp/public/login` | Login renders with styles |

> **Why the queue worker matters.** `QUEUE_CONNECTION=database` means every queued CSV/PDF export (`ExportReportJob`) sits in the `jobs` table until a worker picks it up. Without a worker the UI shows exports as **Queued** forever — this is the single most common "the system is broken" report, and it is not a bug (see FAQ §12.7).

#### 12.2.2 Recommended long-running processes

```powershell
# Terminal 1 — queue worker (exports, async jobs)
& D:\xampp\php\php.exe artisan queue:work --tries=3 --timeout=120

# Terminal 2 — log tail (see §12.8)
Get-Content .\storage\logs\laravel.log -Tail 50 -Wait

# Terminal 3 — one-shot health gate before you touch anything
.\agent\general-check.ps1 -Quick
```

For local development there is also a single-command dev harness:

```powershell
& D:\xampp\php\composer.bat dev
```

which runs, via `npx concurrently`: `php artisan serve` · `php artisan queue:listen --tries=1` · `php artisan pail --timeout=0` (live log tail) · `npm run dev` (Vite watcher) — labelled `server`, `queue`, `logs`, `vite`.

#### 12.2.3 Weekly hygiene checklist

- [ ] **Backup taken and verified** — §12.3 (a backup you have never restored is not a backup).
- [ ] **`storage/logs` rotated/pruned** — `laravel.log` grows unbounded on `LOG_CHANNEL=stack`.
- [ ] **`trash:purge` reviewed** — §12.4; confirm the JSON backups it needs actually exist.
- [ ] **`failed_jobs` table empty** (or triaged) — `SELECT COUNT(*) FROM failed_jobs;`
- [ ] **Test baseline re-run** — `.\agent\general-check.ps1` must report **684 passed / 12,248 assertions**.
- [ ] **`npm ls --depth=0`** — no missing/extraneous packages after any branch switch.
- [ ] **Super-Admin activity log skimmed** — `/super-admin` → 3-month activity log (§6.10).

### 12.3 Artisan Command & Scheduled-Task Inventory

#### 12.3.1 Commands this project actually uses

| Command | Purpose | When to run |
|---|---|---|
| `php artisan migrate` | Apply pending migrations | After `git pull`, before testing |
| `php artisan migrate:status` | Show `Ran`/`Pending` per migration | Health gate (step 3) |
| `php artisan migrate --seed` | Migrate + run all seeders | First-time setup |
| `php artisan db:seed --class=RolePermissionSeeder` | Idempotent permission rebuild | After adding a module/permission |
| `php artisan db:seed --class=DemoDataSeeder` | Realistic demo story | Demo/eval environments |
| `php artisan db:seed --class=MasterSeeder` | Core masters | Fresh DB |
| `php artisan db:seed --class=UnitCatalogueSeeder` | Unit catalogue | Fresh DB |
| `php artisan migrate:fresh --seed --force` | Rebuild from zero | **Destructive** — dev/demo only |
| `php artisan route:list --except-vendor` | Route/config sanity | Health gate (step 4) |
| `php artisan test` | Full PHPUnit suite | Before every commit (R8) |
| `vendor/bin/pint --test` | Code style check | Before every commit (R8) |
| `vendor/bin/pint` | Auto-fix style | After a style failure |
| `php artisan config:clear` | Drop cached config | After any `.env` edit |
| `php artisan cache:clear` | Drop cached data | After config/permission changes |
| `php artisan view:clear` | Drop compiled Blade | Stale-blade debugging |
| `php artisan queue:work --tries=3 --timeout=120` | Process queued exports | Continuous |
| `php artisan queue:failed` | List failed jobs | When an export fails |
| `php artisan trash:purge` | Retention purge (§12.4) | Scheduled/daily |
| `php artisan key:generate` | New `APP_KEY` | Never on a live DB (invalidates sessions) |
| `php artisan serve` | PHP dev server | Quick smoke tests |

#### 12.3.2 The single custom command

The project ships exactly **one** bespoke artisan command:

```
trash:purge {--company= : Limit purge to a single company ID}
```

> **Definition** (`app/Console/Commands/PurgeExpiredTrash.php`): *"Permanently delete soft-deleted records past the Super-Admin retention window when a JSON backup exists."*

Behaviour contract:

1. Reads the per-company retention window from `x_retention_settings.trash_days` (default **30**, range 1–3650) via `TrashService::retentionDays()`.
2. Considers only `deleted_at IS NOT NULL` rows older than that window.
3. **Refuses** to `forceDelete()` any row that has no permanent JSON backup on disk — this is why "backup first, delete second" is non-negotiable.
4. With `--company=N`, scopes the purge to one company; without it, every company is evaluated.
5. Returns a summary array (`purged`, `skipped`, reasons) written to the activity log.

```powershell
# Purge everything eligible, all companies
& D:\xampp\php\php.exe artisan trash:purge

# Purge one company only (safer during a per-company review)
& D:\xampp\php\php.exe artisan trash:purge --company=3
```

#### 12.3.3 Scheduling

`routes/console.php` currently contains **only** the framework's `inspire` command — **there is no scheduler entry yet**. In production you would add a Laravel scheduler entry and a Windows Task Scheduler / cron line:

```php
// routes/console.php — future addition
use Illuminate\Support\Facades\Schedule;

Schedule::command('trash:purge')->dailyAt('01:30');
Schedule::command('queue:retry --failed')->dailyAt('02:00');
```

```powershell
# Windows Task Scheduler action (every day at 01:30)
Program:  D:\xampp\php\php.exe
Arguments: artisan schedule:run
Start in: D:\xampp\htdocs\mywork\textlieserp
```

> **Operational note.** Until a scheduler exists, run `trash:purge` manually from the weekly checklist. It is safe to run repeatedly — it is idempotent and only ever deletes rows that qualify.

### 12.4 Database Backup & Restore

#### 12.4.1 Full-database backup (default shared DB)

```powershell
$stamp = Get-Date -Format "yyyyMMdd-HHmmss"
& D:\xampp\mysql\bin\mysqldump.exe -u root --single-transaction --routines --triggers textilerp > "backup-textilerp-$stamp.sql"
```

| Flag | Why it matters |
|---|---|
| `--single-transaction` | Consistent InnoDB snapshot without locking tables — safe while the app is live. |
| `--routines` | Includes stored procedures/functions (schema completeness). |
| `--triggers` | Includes triggers so a restore is faithful. |
| `--no-tablespaces` | *(Add if you hit `PROCESS` privilege errors on locked-down MySQL.)* |

> **Database name.** `.env.example` ships `DB_CONNECTION=sqlite`; the live dev database named in `agent/RUNBOOK.md` and `agent/STATUS.md` is **`textilerp`** (older runbook text says `textile_erp`). Always confirm with `& $php artisan migrate:status`, which prints the connection it is checking.

#### 12.4.2 Restore the full database

```powershell
# 1. Recreate with the right charset/collation
& D:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS textilerp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

# 2. Pipe the dump back in
Get-Content "backup-textilerp-<timestamp>.sql" | & D:\xampp\mysql\bin\mysql.exe -u root textilerp

# 3. Verify
& D:\xampp\php\php.exe artisan migrate:status   # expect: all Ran, 0 Pending
```

#### 12.4.3 Per-company separated database (Phase 20)

Configured at **Super-Admin → Super-Admin Control → Configure → "5. Per-Company Database Connection (`x_company_connections`)"**. Full field-by-field detail is in [`agent/RUNBOOK.md` §4B](agent/RUNBOOK.md); the operational summary:

- The form **only stores** what you type — the password is held by the model's `encrypted` cast, never in plaintext in the table, audit trail, or screen.
- **Test connection** is strictly read-only: `SELECT 1` + a table count, then the throwaway connection is closed. It never creates/alters/drops a database, and it refuses to open a SQLite file that does not already exist.
- **Use this database** registers the row as connection `company_{id}`; switching it off drops the registration so the company instantly falls back to `.env` `DB_DATABASE`.
- `CompanyDatabase::for($companyId)` is the seam every feature calls. No row / inactive row / unsupported driver → default connection. **Nothing breaks by leaving the card empty.**
- Platform tables (`x_*`, `companies`, `users`) stay in the default database; per-company routing adopts the seam feature by feature.

**Backup one company database:**

```powershell
$stamp = Get-Date -Format "yyyyMMdd-HHmmss"
& D:\xampp\mysql\bin\mysqldump.exe -u root --single-transaction --routines --triggers textile_erp_alpha > "backup-textile_erp_alpha-$stamp.sql"
```

**Restore one company database:**

```powershell
& D:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS textile_erp_alpha CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
Get-Content "backup-textile_erp_alpha-<timestamp>.sql" | & D:\xampp\mysql\bin\mysql.exe -u root textile_erp_alpha
```

**Create the database yourself first — the software will not do it:**

```sql
CREATE DATABASE IF NOT EXISTS textile_erp_alpha CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- Optional: dedicated user instead of root
CREATE USER 'erp_alpha'@'localhost' IDENTIFIED BY 'choose-a-strong-password';
GRANT ALL PRIVILEGES ON textile_erp_alpha.* TO 'erp_alpha'@'localhost';
FLUSH PRIVILEGES;
```

#### 12.4.4 Backup verification drill (do this quarterly)

A backup that has never been restored is a hope, not a backup. Run this drill on a scratch database:

| # | Step | Expected |
|---|---|---|
| 1 | Take a fresh dump | File size > 0, non-trivial |
| 2 | `CREATE DATABASE textilerp_restore_test ...` | Created |
| 3 | Pipe the dump into it | No `ERROR` lines in output |
| 4 | Point a throwaway `.env` at it, run `migrate:status` | All `Ran`, 0 `Pending` |
| 5 | Log in as `viewer`, open Stock Enquiry | On-hand/reserved/free columns render |
| 6 | Drop `textilerp_restore_test` | Gone |
| 7 | Record the drill date in `agent/STATUS.md` | Auditable |

#### 12.4.5 What is *not* in a `mysqldump`

Back up these separately — they are on disk, not in MySQL:

| Artefact | Location | Why |
|---|---|---|
| `.env` | repo root | DB credentials, `APP_KEY`, `ROOT_PASSWORD`. **Never commit.** |
| Trash JSON backups | `storage/app/trash-backups/` | Required before `trash:purge` can delete anything (§12.4) |
| Export artefacts | `storage/app/exports/{companyId}/` | Generated CSV/PDF; regenerable, but often needed as evidence |
| Uploaded attachments | `storage/app/...` (attachment disk) | Job cards, inspection photos, document scans |
| `public/build/` | Vite output | Regenerable via `npm run build`, but required to serve the UI |

```powershell
# Fast whole-storage tar (PowerShell 5.1+ / tar.exe on Windows 10+)
$stamp = Get-Date -Format "yyyyMMdd-HHmmss"
tar -a -c -f "storage-backup-$stamp.zip" storage\app .env
```

### 12.5 Trash, Restore & Permanent JSON Backup Retention (Phase 19)

This is the **data-safety loop** that sits between a user pressing Delete and a row vanishing forever.

```
soft delete ──► /trash (list) ──► restore  ──► row comes back (deleted_at cleared)
                                └─► permanent delete
                                        │
                                        ├─ JSON backup written to storage/app/trash-backups/  (mandatory)
                                        └─ forceDelete() / trash:purge  (only if backup verified)
```

#### 12.5.1 `TrashService` API surface

| Method | Responsibility |
|---|---|
| `retentionDays($companyId)` | Reads `x_retention_settings.trash_days` (default 30). |
| `updateRetentionDays(...)` | Super-Admin edits the window (1–3650), audited. |
| `listTrashed($companyId, $filterType)` | Unified `/trash` list across all 5 `SoftDeletes` models. |
| `restore($type, $id, $companyId, $actor)` | Clears `deleted_at`, writes an audit row. |
| `createBackup($type, $id, $companyId, $actor)` | Writes the permanent JSON snapshot. |
| `forceDeleteWithBackup(...)` | Backup **then** hard delete — never one without the other. |
| `purgeExpired(?$companyId, ?$actor)` | Backing for `trash:purge`; returns purged/skipped summary. |
| `listBackups($companyId)` | Lists available JSON backups for the company. |
| `findExistingBackupPath(...)` | Reuses an existing backup instead of duplicating it. |

#### 12.5.2 Retention configuration

| Setting | Column | Default | Range | Effect |
|---|---|---|---|---|
| Trash retention | `x_retention_settings.trash_days` | `30` | 1–3650 | Rows soft-deleted longer than this become eligible for `trash:purge` |

> **Safety rule:** `trash:purge` deletes **only** rows past the window **and** only when a verified JSON backup exists. If the backup file is missing, the row is **skipped**, not deleted — which is exactly the `trash:purge skips rows` FAQ entry in §11.11.

#### 12.5.3 Operating the loop

```powershell
# 1. Review what is in trash (UI: /trash, or via Super-Admin)
# 2. Restore anything deleted by mistake (one click, fully reversible)
# 3. Ensure permanent backups exist for what you intend to purge
# 4. Purge
& D:\xampp\php\php.exe artisan trash:purge --company=3
# 5. Confirm the summary: purged = N, skipped = 0 (skipped > 0 ⇒ go find the missing backups)
```

### 12.6 Pre-Handoff / Deployment Checklist (Rule R8)

`agent/general-check.ps1` is the **binding** pre-commit gate (project rule **R8**). It must pass before any phase is closed or any handoff is made.

| Stage | Check | Failure meaning |
|---|---|---|
| 1 | `git rev-parse --abbrev-ref HEAD`, `git log -1`, `git status --short` | Wrong branch, or uncommitted work you forgot |
| 2 | `npm ls --depth=0` | Missing/extraneous packages → `npm install` |
| 2 | `npm run build` | Broken Blade/Vite asset graph |
| 3 | MariaDB reachable on `127.0.0.1:3306` | XAMPP MySQL not running, or wrong port |
| 3 | `artisan migrate:status` | **Pending migrations** → schema out of sync |
| 4 | `artisan route:list --except-vendor` | Route/config fatal error (boot failure) |
| 5 | `vendor/bin/pint --test` | Formatting drift → run `vendor/bin/pint` |
| 6 | `php artisan test` | Domain or UI regression vs. **684 / 12,248** |

```powershell
# Full gate (all six stages, includes the whole PHPUnit suite)
.\agent\general-check.ps1

# Mid-phase fast path: skips stage 6 (PHPUnit) only
.\agent\general-check.ps1 -Quick
```

Exit code `0` + `ALL GENERAL CHECKS PASSED!` = safe to commit. Any failure prints a red `FAIL:` line and exits `1`.

The smaller equivalent for a pure test/style loop:

```powershell
.\agent\run-tests.ps1     # PHPUnit + Pint only
```

#### 12.6.1 Deployment / handoff sequence

1. `git status` — only intended files changed.
2. `.\agent\general-check.ps1` — **all green**.
3. Confirm `migrate:status` on the **target** database (not just dev).
4. `npm run build` on the target machine (never copy `node_modules`).
5. Start/restart the queue worker on the target.
6. Smoke: `/login` → dashboard KPIs → Stock Enquiry → `Ctrl+K`.
7. Commit per **R7** and push per **R9** (§15.1).

### 12.7 Troubleshooting FAQ

> Organised by symptom. Each entry: **symptom → cause → fix**. Section 11.11 covers *setup-time* failures; this section covers *running-system* failures.

#### A. Login, sessions & access

| # | Symptom | Cause | Fix |
|---|---|---|---|
| A1 | `419 Page Expired` on any form submit | CSRF token expired or session regenerated mid-submit | Refresh and resubmit. The app **intentionally** redirects back with a friendly message (`bootstrap/app.php` `HttpExceptionInterface` handler) instead of a raw error page. |
| A2 | Valid credentials refused at login | Company `operational_status` is deactivated | Super-Admin → company → reactivate. Non-`super-admin` users are deliberately refused (`LoginRequest`). |
| A3 | Password works in one tab but not another | Multi-tab session vault (`ResolveTabAccount`) keeps tab identities separate | Use the tab you originally authenticated in, or log in again in the new tab (§8.2). |
| A4 | Redirected to login immediately after logging in | `SESSION_DOMAIN`/`APP_URL` mismatch, or session driver unreachable | Align `APP_URL` with the URL you browse; confirm `SESSION_DRIVER=database` has its tables migrated. |
| A5 | `403` on a page the docs say exists | Role lacks the module permission, **or** Display-Only Mode is on | Check `RolePermissionSeeder` module matrix (§3); check `allow_crud` — mutation abilities are denied for non-`super-admin` when CRUD is off (§6.3). |
| A6 | Back button shows a stale form after logout | Browser serving from bfcache | Already handled by `PreventBackHistory` (`no-store, no-cache, must-revalidate, max-age=0`); if you see it, confirm the header is present in devtools. |
| A7 | New permission added but nothing changes | Permission cache not flushed | `php artisan cache:clear`, then re-login so the session reloads abilities. |

#### B. Frontend & assets

| # | Symptom | Cause | Fix |
|---|---|---|---|
| B1 | Every page unstyled | Stale `public/hot` from an interrupted `npm run dev` | `npm run build` (the `prebuild` hook removes it) or delete `public/hot`. |
| B2 | `Vite manifest not found` | No production build yet | `npm run build`. |
| B3 | `Vite EBUSY` on Windows | Watcher touching `storage/framework/views` | Already ignored in `vite.config.js`; restart `npm run dev` if it persists. |
| B4 | Changed a Blade file, no effect | Compiled view cache | `php artisan view:clear`. |
| B5 | Assets 404 after moving the folder | `APP_URL` still points at the old path | Update `APP_URL`, then `php artisan config:clear`. |
| B6 | Charts/pickers missing | Partial build or CDN blocked | Re-run `npm run build`; ApexCharts + flatpickr are bundled, not CDN. |

#### C. Database & migrations

| # | Symptom | Cause | Fix |
|---|---|---|---|
| C1 | `Base table or view not found` | Migrations not applied on this DB | `php artisan migrate --seed`. |
| C2 | `SQLSTATE[HY000] [1045] Access denied` | Wrong DB credentials | Fix `DB_USERNAME`/`DB_PASSWORD`, then `php artisan config:clear`. |
| C3 | Tests refuse to run / wipe data | Stray `DB_CONNECTION` env var overriding `phpunit.xml` | Unset `DB_CONNECTION` in the shell; the XML **must** win (`sqlite` / `:memory:`). |
| C4 | `migrate:status` shows Pending you did not add | `git pull` brought new migrations | `php artisan migrate` — never hand-edit the `migrations` table. |
| C5 | Migration fails halfway | Partial application | `php artisan migrate:rollback --step=1`, fix, re-run. For a destructive failure, restore from backup (§12.4). |
| C6 | Duplicate key on an index name | SQLite index names are **database-global** (hit `po_company_status_idx`) | Rename the index in the migration — a real Phase 9 gotcha. |
| C7 | Unique index allows multiple `NULL`s | MySQL/MariaDB treats `NULL` as distinct in unique indexes | Enforce non-nullability in the form request, not just the index. |
| C8 | Charset/collation mismatch after restore | DB created without `utf8mb4` | `CREATE DATABASE ... CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`, then restore (§12.4.2). |

#### D. Exports, queue & notifications

| # | Symptom | Cause | Fix |
|---|---|---|---|
| D1 | Exports stay `Queued` forever | No queue worker running | `php artisan queue:work --tries=3 --timeout=120` or `composer dev`. |
| D2 | Export job silently disappears | Job marked completed but file missing | Check `storage/app/exports/{companyId}/` and `laravel.log`; re-run the export. |
| D3 | `failed_jobs` growing | Report throws (bad filters, missing table) | `php artisan queue:failed` → inspect → `php artisan queue:retry all` after fixing. |
| D4 | Exports slow / memory errors on big reports | Very large result sets rendered in memory | Export CSV rather than PDF; narrow the date filter; consider chunked rendering. |
| D5 | Notification bell never updates | Polling/cached view | Refresh; confirm `ErpNotification` rows exist for the company. |

#### E. Permissions, tenancy & read-only mode

| # | Symptom | Cause | Fix |
|---|---|---|---|
| E1 | `admin` gets `403` | Roles not seeded | `php artisan db:seed --class=RolePermissionSeeder`. |
| E2 | User sees another company's data | Missing `company_id` scoping on a new query | Every query must go through `CompanyScoped`/`SetCurrentCompany`; `AuthzMatrixTest` + tenant tests exist to catch this. |
| E3 | Buttons vanished app-wide | Display-Only Mode (`allow_crud = false`) | Super-Admin → company → CRUD switch (§6.3). A banner is shown by design. |
| E4 | POST returns `403` but GET works | `EnforceTenantControls` blocking non-GET writes in read-only mode | Expected. Whitelisted read-only POST routes: `reports.export`, `bom.explode`, `formulas.versions.preview`, `notifications.read*`, `organisation.switch-company`. |
| E5 | Super-Admin-only toggle missing for a normal user | Scope toggle is rendered only for `super-admin` | Expected — `?scope=all` is silently ignored for company users (no widening). |

#### F. Performance & concurrency

| # | Symptom | Cause | Fix |
|---|---|---|---|
| F1 | Pages slow with data volume | Missing indexes / N+1 eager-loading gaps | Check §9.9 key strategy; add `with()` eager loads; verify with `DB::enableQueryLog()`. |
| F2 | Deadlock errors on stock transfers | Lock ordering | `StockPostingService::transfer()` locks both sides in **deterministic order** by design — a raw hand-written transfer that doesn't is the bug. |
| F3 | Stock balance disagrees with ledger | A write bypassed the single writer | Only `StockPostingService` may write stock. Run `violations()`/`assertInvariants()` and fix the caller — never patch the balance row. |
| F4 | Two buyers promised the same roll | Reservation bypassed | Reservations must go through `SalesAllocationService`; `reserved ≤ on-hand` is enforced. |
| F5 | Cache shows stale company settings | Cached resolvers | Super-Admin → **Clear cache** (`MaintenanceService::clearAllCaches`), or `php artisan cache:clear`. |

#### G. Windows / XAMPP environment

| # | Symptom | Cause | Fix |
|---|---|---|---|
| G1 | `'php' is not recognized` | PHP not on `PATH` | Use the full path `D:\xampp\php\php.exe`, or `.\agent\env.ps1` → `Get-PhpExe`. |
| G2 | Port 80 in use | Another web server (IIS/SQL Server Reporting) | Stop it in Services, or change Apache's `Listen` port. |
| G3 | `permission denied` writing `storage/` | ACL on `storage\framework\cache\|views\|sessions` | Grant `IIS_IUSRS`/`wwwsvc`/your PHP user **Modify** on `storage\` and `bootstrap\cache\`. |
| G4 | `composer` runs but installs nothing | Wrong PHP for Composer | Run `& D:\xampp\php\composer.bat` so it uses XAMPP's PHP. |
| G5 | `npm` errors after a branch switch | `node_modules` out of sync | `npm install` then `npm run build`. |
| G6 | Line-ending warnings from the commit hook | CRLF vs LF in `.githooks/commit-msg` | Keep `.gitattributes` defaults; run the hook through `sh` (Git Bash ships with Git for Windows). |

### 12.8 Logs, Diagnostics & Recovery Scenarios

#### 12.8.1 Where to look, in order

| Order | Source | Command / Path | What it tells you |
|---|---|---|---|
| 1 | App log | `storage\logs\laravel.log` | Exceptions, failed jobs, deprecations |
| 2 | Live tail | `php artisan pail --timeout=0` (or `composer dev`) | Real-time log stream |
| 3 | Queue failures | `php artisan queue:failed` | Which export/job died and why |
| 4 | Audit trail | `audit_logs` table / Super-Admin activity log | *Who changed what, when, from where* |
| 5 | Control audits | `x_control_audits` | Super-Admin control-plane changes |
| 6 | Migrations | `php artisan migrate:status` | Schema drift |
| 7 | Routes | `php artisan route:list --except-vendor` | Boot/config fatal errors |
| 8 | Health endpoint | `GET /up` | Is Laravel serving at all |

Configured by `.env`: `LOG_CHANNEL=stack`, `LOG_STACK=single`, `LOG_LEVEL=debug`. **Set `LOG_LEVEL=warning` (or `error`) in production** — `debug` writes everything and grows the file fast.

```powershell
# Tail the log live
Get-Content .\storage\logs\laravel.log -Tail 100 -Wait

# Errors only (after raising LOG_LEVEL)
Select-String -Path .\storage\logs\laravel.log -Pattern 'ERROR|CRITICAL' | Select-Object -Last 20
```

#### 12.8.2 Recovery scenario 1 — failed migration on a live database

| Step | Action |
|---|---|
| 1 | **Stop writes.** Ask users to hold; the app may be half-migrated. |
| 2 | Identify the last good state: `php artisan migrate:status` → note the first `Pending`. |
| 3 | Roll back only what applied: `php artisan migrate:rollback --step=1` (repeat as needed). |
| 4 | Read the migration for the failing statement; common causes: index-name collision (C6), missing column on an existing table, non-`utf8mb4` charset. |
| 5 | Fix the migration (it has not been committed yet — never edit an already-`Ran` migration on a shared DB). |
| 6 | `php artisan migrate` → `migrate:status` all `Ran`. |
| 7 | Run `.\agent\general-check.ps1` before resuming. |
| 8 | If rollback is impossible → **restore from backup** (§12.4.2) and re-apply. |

#### 12.8.3 Recovery scenario 2 — corrupted/missing frontend build

```powershell
Remove-Item .\public\hot -ErrorAction SilentlyContinue     # kill a stale dev pointer
Remove-Item -Recurse .\public\build -ErrorAction SilentlyContinue
npm ci            # or: npm install
npm run build
```

If it still fails: `npm ls --depth=0` (broken tree) → delete `node_modules` → `npm install` → `npm run build`.

#### 12.8.4 Recovery scenario 3 — point-in-time data restore

| Step | Action |
|---|---|
| 1 | Freeze writes (queue worker off; tell users). |
| 2 | Take a **current** dump first, even of a broken state — `backup-...-preRestore.sql`. You may need it. |
| 3 | Create a scratch DB and restore the candidate dump into it (§12.4.2). |
| 4 | Verify: `migrate:status` all `Ran`; log in; open Stock Enquiry and one order. |
| 5 | Only then swap: rename/replace the live DB, or repoint `.env`. |
| 6 | `php artisan config:clear && php artisan cache:clear`. |
| 7 | Restart the queue worker. |
| 8 | Re-run `.\agent\general-check.ps1` and record the incident in `agent/STATUS.md`. |

#### 12.8.5 Recovery scenario 4 — "everything looks right but numbers don't add up"

This is an **invariant** problem, not a display problem. Work the chain in order:

1. **Ledger is truth.** `stock_balances` is derived; `stock_movements` is append-only (updates/deletes throw `LogicException`).
2. Recompute: `StockPostingService::violations()` / `assertInvariants()` — the first mismatch names the address.
3. Look for a writer that bypassed the service (F3). Every stock write must be `post/receive/issue/reserve/release/transfer`.
4. Check paired legs: a transfer writes **two** linked rows (`related_movement_id`). A half-written pair means a transaction that didn't roll back — investigate the log for that timestamp.
5. Same discipline for WIP: `production_stage_entries` ↔ `production_stage_balances` (invariants I1–I6, §5.10).
6. Never "fix" a balance by hand. If a correction is genuinely needed, post a **reason-stamped correcting entry** — corrections are new rows, not edits.

#### 12.8.6 Escalation path

| Level | Trigger | Action |
|---|---|---|
| 0 | Cosmetic/unclear wording | Note it; fix in the docs pass |
| 1 | Single-user UI issue | Reproduce → check log → fix → test |
| 2 | Data-math discrepancy | Stop the bleeding, run invariants (12.8.5), escalate to owner |
| 3 | Data loss / security event | Restore (12.8.4), preserve `storage/logs` + `audit_logs`, notify owner immediately |
| 4 | Schema blocked | Never improvise on a shared DB — restore + re-apply (12.8.2) |

---

### 12.9 Operations Quick-Reference Card

```text
START      XAMPP (Apache+MySQL) → migrate:status → route:list → queue:work → /login
HEALTH     .\agent\general-check.ps1          (-Quick to skip PHPUnit)
TEST       php artisan test                   baseline: 684 passed / 12,248 assertions
STYLE      vendor/bin/pint --test             (fix: vendor/bin/pint)
BUILD      npm run build                      (prebuild removes public/hot)
BACKUP     mysqldump -u root --single-transaction --routines --triggers textilerp > backup-<stamp>.sql
RESTORE    CREATE DATABASE ... utf8mb4;  Get-Content dump.sql | mysql -u root textilerp
TRASH      php artisan trash:purge [--company=N]     (needs JSON backup first)
EXPORTS    php artisan queue:work --tries=3 --timeout=120
LOGS       Get-Content storage\logs\laravel.log -Tail 100 -Wait
CLEAR      php artisan config:clear && php artisan cache:clear && php artisan view:clear
```

---

## 13. Appendices — Env Vars, Cheat-Sheets, Project Rules & Cross-Reference

### 13.1 Appendix A — Environment Variable Reference (`.env.example`)

`.env.example` is committed (55 keys); **`.env` is not**. Copy it, then edit `.env`.

#### 13.1.1 Safety-critical keys — read this first

| Key | Default | Why it matters |
|---|---|---|
| `APP_KEY` | *(empty)* | Encrypts sessions/cookies/encrypted casts (incl. per-company DB passwords). **Generate once** (`php artisan key:generate`); regenerating it on a live system invalidates every session and undecrypts encrypted columns. |
| `ROOT_PASSWORD` | *(empty)* | Password for the `root` Super-Admin seeded by `RootUserSeeder`. Empty ⇒ falls back to `password` (demo only). **Never put a real value in `.env.example`** — it is committed; `.env` is not. |
| `SESSION_ENCRYPT` | `false` | Set `true` in production so session payloads are encrypted at rest. |
| `SESSION_DRIVER` | `database` | Sessions live in the `sessions` table ⇒ needs migrations applied. |
| `SESSION_LIFETIME` | `120` | Minutes of inactivity before logout. |
| `DB_CONNECTION` | `sqlite` | **`.env` must be `mysql`** for the XAMPP setup; `phpunit.xml` forces `sqlite`/`:memory:` for tests regardless. |
| `QUEUE_CONNECTION` | `database` | Exports are queued in the `jobs` table ⇒ a worker is mandatory (§12.2). |
| `APP_DEBUG` | `true` | **Must be `false` in production** — `true` leaks env/stack traces. |
| `APP_URL` | `http://localhost` | Must match the URL you browse, or links/CSRF/session paths break. |

#### 13.1.2 Full key inventory

| Group | Keys | Notes |
|---|---|---|
| **Application** | `APP_NAME`, `APP_ENV`, `APP_KEY`, `APP_DEBUG`, `APP_URL` | `APP_ENV=local` vs `production`. |
| **Locale** | `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE` | `en` / `en` / `en_US`. |
| **Maintenance** | `APP_MAINTENANCE_DRIVER` (`file`), `#APP_MAINTENANCE_STORE` | `php artisan down --render=...`. |
| **Runtime** | `PHP_CLI_SERVER_WORKERS=4`, `BCRYPT_ROUNDS=12` | Tests override bcrypt to `4` for speed. |
| **Logging** | `LOG_CHANNEL=stack`, `LOG_STACK=single`, `LOG_DEPRECATIONS_CHANNEL=null`, `LOG_LEVEL=debug` | Raise to `warning` in production (§12.8.1). |
| **Database** | `DB_CONNECTION`, `#DB_HOST`, `#DB_PORT`, `#DB_DATABASE`, `#DB_USERNAME`, `#DB_PASSWORD` | Commented defaults in the example; uncomment for MySQL. |
| **Session** | `SESSION_DRIVER`, `SESSION_LIFETIME`, `SESSION_ENCRYPT`, `SESSION_PATH`, `SESSION_DOMAIN` | `SESSION_DOMAIN=null` for a single host. |
| **Broadcast / FS / Queue / Cache** | `BROADCAST_CONNECTION=log`, `FILESYSTEM_DISK=local`, `QUEUE_CONNECTION=database`, `CACHE_STORE=database` | All three default to DB-backed drivers — zero external services required. |
| **Memcached / Redis** | `MEMCACHED_HOST`, `REDIS_CLIENT`, `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT` | Unused by default; only relevant if you switch `CACHE_STORE`. |
| **Mail** | `MAIL_MAILER=log`, `MAIL_SCHEME`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | `log` driver ⇒ mails are written to the log, not sent. |
| **AWS/S3** | `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_USE_PATH_STYLE_ENDPOINT` | Only if you move exports/attachments to S3 (`FILESYSTEM_DISK=s3`). |
| **Vite** | `VITE_APP_NAME="${APP_NAME}"` | Exposed to the client bundle. |
| **Seeder** | `ROOT_PASSWORD` | See 13.1.1. |

#### 13.1.3 `.env` change procedure

1. Edit `.env`.
2. `php artisan config:clear` (a cached config silently ignores your edit).
3. Restart the queue worker — it reads config at boot.
4. Re-run `.\agent\general-check.ps1`.

> **Never** commit `.env`. If it leaks, rotate `APP_KEY` *and* DB passwords, then audit `audit_logs`.

### 13.2 Appendix B — Command Cheat-Sheet

#### 13.2.1 Git (project rules R7/R9)

```bash
git status --short                     # what changed
git log -n 5 --oneline                 # recent history
git add <files>                        # stage deliberately — never `git add .` blindly
git commit -m "feat(phase-10.2): add WipPostingService paired transfers"   # R7 format
git push origin main                   # R9: push on phase completion
git config core.hooksPath .githooks    # enable the commit-msg hook (once per clone)
```

**Allowed commit types:** `feat` `fix` `docs` `test` `refactor` `chore` `style` `perf` `build` `ci`
**Allowed scopes:** `phase-<N>.<point>` (e.g. `phase-9.2`, `phase-10.2.1`) · `project-setup` · `extra-work`

```bash
# Rejected by .githooks/commit-msg:
git commit -m "updates"                      # ✗ no type, no scope
git commit -m "feat(phase-10): add WIP"       # ✗ missing .<point>
# Accepted:
git commit -m "docs(extra-work): expand README to full guide"   # ✓ non-phase docs
```

#### 13.2.2 npm / frontend

```bash
npm install            # dependency install
npm run build          # production Vite build (prebuild removes public/hot)
npm run dev            # Vite watcher + HMR
npm ls --depth=0       # dependency tree sanity (part of R8)
```

#### 13.2.3 Composer

```powershell
& D:\xampp\php\composer.bat install --no-interaction   # install
& D:\xampp\php\composer.bat dev                        # serve + queue + pail + vite
```

#### 13.2.4 PowerShell helpers (agent scripts)

| Script | Purpose |
|---|---|
| `.\agent\general-check.ps1` | Full R8 gate (git, npm, build, DB, routes, Pint, tests). `-Quick` skips PHPUnit. |
| `.\agent\general-check.ps1 -Quick` | Mid-phase fast path. |
| `.\agent\run-tests.ps1` | PHPUnit + Pint only. |
| `.\agent\env.ps1` | Auto-locates the PHP binary (`Get-PhpExe`); dot-sourced by the check script. |

#### 13.2.5 Database one-liners

```powershell
$php='D:\xampp\php\php.exe'
& $php artisan migrate:status                       # schema state
& $php artisan migrate --seed                       # build + seed
& $php artisan migrate:fresh --seed --force         # DESTROY and rebuild (dev only)
& $php artisan db:seed --class=RolePermissionSeeder # idempotent permissions
```

### 13.3 Appendix C — Project Rules & Conventions (R1–R9)

The binding rules live in `agent/PLAN.md` §0 and `.agents/rules/`. Summary:

| # | Rule | In practice |
|---|---|---|
| **R1** | **No change without owner permission.** | Never modify/delete an existing file until the owner says "approved". New files + `PLAN.md`/`STATUS.md` updates are allowed. Anything else ⇒ ask first. |
| **R2** | **Test every logical detail.** | No task is done until its logical test cases pass. Tests are written **with** the feature, not after. |
| **R3** | **No repeated work.** | Check `STATUS.md` first. If a task is `DONE`, do not redo it — **extend** it, never rebuild. |
| **R4** | **Full plan before work, always noted.** | `agent/PLAN.md`. Any scope change gets a dated `CHANGE` entry — never silently. |
| **R5** | **Handoff continuity.** | The session that stops **must** update `STATUS.md` → "Where I stopped" + "Next action" and commit it. |
| **R6** | **Advanced work.** | No throwaway/prototype code. Production patterns: services, form requests, policies, migrations, seeders, tests, indexed queries, UI polish. |
| **R7** | **Phase-wise dotted git commits.** | `<type>(phase-<N>.<point>): <summary>` — enforced by `.githooks/commit-msg`. |
| **R8** | **General health check before commit/handoff.** | Run `.\agent\general-check.ps1`; resolve pending migrations/errors. |
| **R9** | **Commit & push on phase completion.** | Green check ⇒ commit (R7) and push `origin/main` immediately. |

**Rule files:**

| File | Lines | Enforces |
|---|---|---|
| `.agents/rules/commit-phase-rule.md` | 13 | R7 commit subject format |
| `.agents/rules/general-check-rule.md` | 13 | R8 pre-handoff gate |
| `.agents/rules/phase-end-commit-push-rule.md` | 5 | R9 push-on-completion |
| `.githooks/commit-msg` | shell | The actual R7 regex gate (rejects non-conforming subjects) |

#### 13.3.1 Documentation set — the four files that must stay in sync

| File | Role | Updated when |
|---|---|---|
| `agent/PLAN.md` | Master plan + CHANGE log (v1.57) | Scope changes, phase open/close |
| `agent/STATUS.md` | Task board + "Where I stopped" / "Next action" | **Every session stop** (R5) |
| `agent/TESTPLAN.md` | Living test matrix (PLAN §8) | Tests added/changed per phase |
| `README.md` | This guide — module/phase status | Phase completes |

#### 13.3.2 Code conventions

| Concern | Convention |
|---|---|
| Tenancy | Every business model uses `CompanyScoped`; routes sit behind `SetCurrentCompany`. |
| Stock writes | **Only** `App\Support\Inventory\StockPostingService` may write stock. |
| WIP writes | **Only** `App\Support\Wip\WipPostingService`. |
| Formula evaluation | Lexer/parser AST — **`eval()` is forbidden** and tested for. |
| Auditing | Add the class to `config/audit.php` → `auditable` (+ `morph_map`); the global `AuditObserver` does the rest. |
| Permissions | Modules/roles live in `RolePermissionSeeder`; `AuthzMatrixTest` derives assertions from real routes. |
| Validation | Form requests under `app/Http/Requests/<Module>/`. |
| Style | Laravel Pint, enforced `--test` in R8. |
| Tests | In-memory SQLite (`phpunit.xml`), `RefreshDatabase`, so the dev MySQL DB can never be wiped. |
| UI | Blade + Tailwind 4 + Alpine.js. **No Bootstrap, no jQuery.** |

### 13.4 Appendix D — Document Maintenance Notes

**This README is a living document.** When you ship a phase:

1. Update the **Platform Status** banner (line 3–4) with the new test/assertion/migration counts.
2. Add the phase row to **§4 Complete Phase 0–27 Catalog** (and extend the heading if phases exceed 25).
3. If the phase touched a domain engine, update the matching **§5.x** subsection.
4. If it added tables, add them to **§9** and bump the migration count in §9.2.
5. If it added routes, update **§10.3** and the permission matrix in §10.7.
6. If it changed setup/ops behaviour, update **§11** or **§12**.
7. Re-verify the **TOC anchors** (every `#…` link must resolve).
8. Run `.\agent\general-check.ps1` — docs changes still go through the gate (R8).

**Verification checklist for any README edit:**

- [ ] Heading levels are continuous (`##` → `###` → `####`, no skips)
- [ ] Every table row has matching pipe counts
- [ ] Code fences are balanced (``` pairs)
- [ ] All TOC anchors resolve to a real heading
- [ ] Numbers match `agent/STATUS.md` (tests / assertions / migrations)
- [ ] File links (`agent/…`, `app/…`) point at files that exist
- [ ] UTF-8, no mojibake (`—` `→` `✓` render correctly)

---

### 13.5 Appendix E — Module ↔ Phase ↔ Test Cross-Reference

| Module / Area | Phases | Primary services | Representative tests |
|---|---|---|---|
| Organisation & RBAC | 0–1 | `RolePermissionSeeder`, `Gate::before` | `RbacTest`, `AuthzMatrixTest`, `OrganisationMasterTest` |
| Dynamic masters & variants | 2 | `Masters/*` | `MasterSchemaTest`, `VariantEngineTest`, `TypedAttributeValidatorTest` |
| Units & packaging | 3 | `UnitConverter`, `PackageService` | `UnitConverterTest`, `PackageServiceTest`, `PackageTransferTest` |
| Inventory ledger | 4 | **`StockPostingService`** | `StockPostingServiceTest`, `StockUiTest`, `GodownUiTest` |
| Purchase & GRN | 5 | `PurchaseOrderService`, `GoodsReceiptService` | `PurchaseOrderServiceTest`, `GoodsReceiptServiceTest`, `PurchaseEdgeCasesTest` |
| Quality | 6 | `QualityDispositionService` | `QualityDispositionServiceTest`, `QualityAttachmentTest` |
| Formula & BOM | 7 | `FormulaLexerParser`, `BomExplosionService` | `FormulaLexerParserTest`, `FormulaEngineTest`, `BomSchemaAndServiceTest` |
| Sales & dispatch | 8 | `SalesAllocationService`, `DispatchService` | `SalesAllocationServiceTest`, `DispatchServiceTest` |
| Production | 9 | `ProductionOrderService`, `ProductionOutputService` | `ProductionOrderServiceTest`, `ProductionMaterialServiceTest` |
| Routes & WIP | 10 | `RouteResolver`, **`WipPostingService`** | `RouteResolverTest`, `WipPostingServiceTest`, `WipIntegrationTest` |
| Controls, exports & notifications | 11 | `ApprovalService`, `ExportReportJob`, `NotificationService` | `ControlsSchemaAndServiceTest`, `ReportServiceTest` |
| Super-Admin control plane | 12–21 | `SuperAdminControlService`, `MaintenanceService`, `TrashService` | `SuperAdminControlPlaneTest`, `SuperAdminStudioTest`, `CacheClearTest`, `TrashRestoreTest` |
| Staff / HR | 22 | `Staff`, `StaffSalary`, `StaffExpense` | `StaffManagementTest` (19 tests / 132 assertions) |
| Display-only mode | 23 | `crudEnabled()`, `EnforceTenantControls` | `CompanyCrudSwitchTest` |
| Human-error sweep | 24 | `PreventBackHistory`, 419 redirect, login guard | `HumanLoginMatrixTest`, `HumanInteractionTest` |

> **Adding a module?** Add its row here in the same commit that adds its tests — this table is how a reader finds your work.

---

## 14. Performance, Audit & Observability Deep-Dive

> Sections 5 and 9 explain *what* the invariants are. This section explains how the system **stays fast, stays accountable, and stays visible** as data grows.

### 14.1 Query Strategy & Index Economics

#### 14.1.1 The three rules that keep queries fast

| # | Rule | Mechanism |
|---|---|---|
| 1 | **Every business query is tenant-scoped** | `company_id` is the leading column of essentially every index (§9.9) — isolation and performance come from the same design decision. |
| 2 | **Balances are derived, never summed on read** | `stock_balances` / `production_stage_balances` are materialised rows updated inside the same transaction as their ledger. Reading a balance is an indexed point lookup, not a `SUM()` over millions of movements. |
| 3 | **Ledger recomputation is the exception, not the norm** | `violations()` / `assertInvariants()` (§5.12) scan the ledger — run them in tests and on demand, never in a request cycle. |

#### 14.1.2 N+1 avoidance

Blade grids (`.erp-table`) are **server-side paginated**: each page renders one query plus its eager loads, not one query per row.

```php
// Good — one query for the page + one for relations
SalesOrder::query()
    ->with(['customer', 'items.product', 'allocations'])
    ->where('company_id', $companyId)
    ->latest()
    ->paginate(50);

// Bad — N+1: one extra query per row just to show the buyer name
SalesOrder::query()->latest()->paginate(50);   // then $order->customer inside the loop
```

**Where to check for regressions:** any `@foreach` inside `resources/views/**` that calls `$model->relation` without an eager-loaded `with()`. `DB::enableQueryLog()` during local testing makes the pattern obvious — query count should be **flat** as page size grows.

#### 14.1.3 Locking & concurrency discipline

| Operation | Locking approach | Why |
|---|---|---|
| Stock post/transfer | `lockForUpdate()` on the balance row, **both sides in deterministic order** | Prevents deadlock between opposite-direction transfers (§5.4). |
| Document numbering | `lockForUpdate()` on the `document_sequences` row | Gap-free `MO-000001`-style sequences under concurrency (§9.9). |
| Ledger writes | Single `DB::transaction()` covering ledger **and** balance | A rollback removes both; there is no window where they disagree. |
| WIP transfers | Paired legs in one transaction | `related_entry_id` pairs are written or rolled back together (§5.10). |

> **Never** introduce a second writer that locks in a different order. Deterministic ordering is what makes the no-deadlock guarantee true.

#### 14.1.4 Hot-path summary

| Screen | Read pattern | Cost |
|---|---|---|
| Dashboard KPIs | 4 indexed aggregates over balances/orders/WIP | O(page) |
| Stock Enquiry | Point lookups per address, paginated | O(page) |
| Reports | Filtered aggregates, exported via queue | Off-request (§14.4) |
| Audit timeline | `(company_id, created_at)` index | O(page) |
| `Ctrl+K` search | Indexed `LIKE`/prefix over products, variants, packages | Bounded by index, not table size |

### 14.2 Cache, Config & Build Strategy

#### 14.2.1 What is cached, and what clears it

| Layer | Driver (default) | Cleared by | Stale symptom |
|---|---|---|---|
| Config | `bootstrap/cache/config.php` | `php artisan config:clear` | `.env` edits ignored |
| Routes | `bootstrap/cache/routes-v7.php` | `php artisan route:clear` | New route 404s |
| Views | `storage/framework/views/*` | `php artisan view:clear` | Blade edits invisible |
| Application cache | `CACHE_STORE=database` | `php artisan cache:clear` **or** Super-Admin → Clear cache | Old company settings/permissions |
| Vite assets | `public/build/manifest.json` | `npm run build` | `Vite manifest not found` |

**One-click cache clear** (Super-Admin, §6.9) calls `MaintenanceService::clearAllCaches($actor, $ip)` — it wipes cached settings **without touching sessions or queued work**, refreshes every company setting from the database, re-reads each resolver, and writes an audit row. It is the safe answer to "the screen shows old data" for a non-technical operator.

#### 14.2.2 Cache invalidation principles used here

1. **Company settings are DB-backed, cache-as-accelerator.** The cache is never the source of truth; `SuperAdminControlResolver` re-reads from the DB after a clear.
2. **Resolvers are re-read, not patched.** `clearAllCaches()` refreshes the whole resolver set rather than guessing which key changed.
3. **No cache in the write path.** Invariants (§5.12) are enforced by transactions and constraints, not by cached counters — a stale cache can never corrupt stock.
4. **Tests run with `CACHE_STORE=array`** (`phpunit.xml`), so no test depends on persisted cache state and no test can leak cache into the next.

#### 14.2.3 Vite / Tailwind build notes

- `npm run build` is the **production** path; its `prebuild` hook removes a stale `public/hot` (the #1 cause of "every page unstyled", §11.11/B1).
- Tailwind CSS 4 scans Blade templates for class names — a class added but not appearing means the file wasn't in the content glob or the build didn't run.
- `vite.config.js` already ignores `storage/framework/views` to avoid the Windows `EBUSY` watcher loop.
- Never copy `node_modules` between machines; run `npm install` (or `npm ci`) on the target.

### 14.3 Audit Trail & Accountability Architecture

#### 14.3.1 The three audit layers

| Layer | Table | Written by | Captures |
|---|---|---|---|
| **Domain audit** | `audit_logs` | `AuditObserver` (globally attached in `AppServiceProvider`) | `before` / `after` / `changed` JSON, actor `user_id`, `company_id`, IP, user agent, URL |
| **Control-plane audit** | `x_control_audits` | `SuperAdminControlService` | Every Super-Admin toggle/quota/CRUD switch with a reason |
| **Operational logs** | `storage/logs/laravel.log` | Laravel | Exceptions, queue failures, deprecations |

#### 14.3.2 How auditing works (and how to extend it)

```php
// config/audit.php
'auditable'  => [ Company::class, Branch::class, /* … */ StaffExpense::class ],
'redact'     => [ 'password', 'password_confirmation', 'remember_token', 'email_verified_at' ],
'morph_map'  => [ Company::class => 'company', /* … */ ],
```

- **Adding a model to `auditable` is all it takes** — the observer boots on every listed class. No per-model wiring.
- **Morph maps** store short, stable keys (`product_variant`) instead of fully-qualified class names, so a namespace refactor never rewrites history.
- **Redacted keys** are never written — `password` and friends are structurally excluded.
- **Transaction-coupled:** audit rows share the model's DB transaction. A rollback removes the change *and* its audit row — you can never have an audited change that didn't happen.
- **Timestamp-only saves are skipped** — touching `updated_at` does not spam the timeline.
- **Append-only ledgers are deliberately excluded** (`stock_movements`, `production_stage_entries`, `formula_calculation_snapshots`): the ledger *is* the record, and double-writing would blur the single source of truth.

**Current coverage:** organisation (Phase 1), masters (2), units/packaging (3), purchase/GRN (5), quality (6), formula/BOM (7), sales/dispatch (8), production (9), routes/WIP (10), controls (11), staff/HR (22) — see the full class list in `config/audit.php`.

#### 14.3.3 Reading the audit trail

| Need | Where |
|---|---|
| "Who changed this product?" | `audit_logs WHERE auditable_type='product' AND auditable_id=?` ordered by `created_at` |
| "What did Super-Admin change last month?" | Super-Admin → 3-month Activity Log (§6.10), backed by `x_control_audits (company_id, created_at)` |
| "Why is this number different?" | Diff `before` vs `after` JSON in the audit row for the exact field |
| "From which machine?" | Audit rows carry IP + user agent + URL |

> **Retention:** audit rows are **not** soft-deleted and are not part of `trash:purge`. They are the accountability record; prune only under an explicit, owner-approved policy.

### 14.4 Exports at Scale (`ExportReportJob`)

#### 14.4.1 The pipeline

```
UI (reports/index) ──POST reports.export──► ExportJob row (queued)
        │                                        │
        │   status = queued                      ▼
        │                        ExportReportJob (ShouldQueue, database driver)
        │                                        │
        │                    status = processing ──► ReportService::run(company, key, filters)
        │                                        │
        │                    Storage::disk()->put("exports/{companyId}/{id}-{key}-{ts}.{ext}")
        ▼                                        ▼
  NotificationService ◄────────── status = completed (+ file path)
```

| Aspect | Implementation |
|---|---|
| Idempotency | `export_jobs.idempotency_key` (§9.9) prevents duplicate dispatch of the same request |
| Formats | `csv` → `renderCsv()`; `pdf` → `renderPrintableHtml()` (DomPDF-compatible printable HTML) |
| Storage | `storage/app/exports/{companyId}/{id}-{report_key}-{YmdHis}.{ext}` on the job's configured disk |
| Failure | Job marks the export failed; `queue:failed` shows it; retry with `queue:retry` |
| Worker requirement | `QUEUE_CONNECTION=database` ⇒ **no worker, no exports** (FAQ D1) |

#### 14.4.2 Operating exports

```powershell
# Run a worker (continuous)
& D:\xampp\php\php.exe artisan queue:work --tries=3 --timeout=120

# See and retry failures
& D:\xampp\php\php.exe artisan queue:failed
& D:\xampp\php\php.exe artisan queue:retry all

# Drain the queue once (scripted / scheduled use)
& D:\xampp\php\php.exe artisan queue:work --once
```

**Scale guidance:**

| Situation | Recommendation |
|---|---|
| Report > ~50k rows | Prefer CSV; narrow the date/company filter |
| Multiple simultaneous exports | One worker processes serially — add `--max-jobs=100` recycling, or run 2 workers on separate terminals |
| Memory errors during export | The job renders the full report in memory; split the period into smaller ranges |
| Exports must survive restarts | The `jobs` table persists — a restart resumes rather than loses them |

### 14.5 Monitoring Signals & Health Checks

#### 14.5.1 The signal board

| Signal | How to read it | Healthy | Action if unhealthy |
|---|---|---|---|
| HTTP health | `GET /up` | `200` | Check Apache + `.env` + `storage` permissions |
| Migration state | `php artisan migrate:status` | 0 `Pending` | `php artisan migrate` (§12.8.2) |
| Route boot | `php artisan route:list --except-vendor` | exit `0` | Read the exception — usually a service-provider/config error |
| Test baseline | `.\agent\general-check.ps1` | **684 / 12,248** | A lower count is a regression — find the failing suite |
| Code style | `vendor/bin/pint --test` | clean | `vendor/bin/pint` then re-run |
| Frontend build | `npm run build` | green | §12.8.3 |
| Queue depth | `SELECT COUNT(*) FROM jobs;` | ~0 | Worker not running (D1) |
| Failed jobs | `SELECT COUNT(*) FROM failed_jobs;` | 0 | `queue:failed` → fix → `queue:retry` |
| Stock integrity | `StockPostingService::violations()` | empty | §12.8.5 — **stop and escalate (level 2)** |
| Log errors | `laravel.log` `ERROR`/`CRITICAL` | none new | Triage by timestamp |
| DB port | `Test-NetConnection 127.0.0.1 -Port 3306` | `True` | Start XAMPP MySQL |

#### 14.5.2 The test suite as a regression alarm

The suite is the project's most valuable monitoring tool because it asserts **domain invariants, not just code paths**:

| Suite area | Counts | Guards |
|---|---|---|
| Security | `AuthzMatrixTest`, `RbacTest`, `SecurityHardeningTest`, `MultiTabSessionVaultTest` | Route auth, role matrix, tenant isolation, tab vault |
| Human errors | `HumanLoginMatrixTest`, `HumanInteractionTest` | 419 recovery, deactivated-company login, display-only UX |
| Math/domain | `StockPostingServiceTest`, `WipPostingServiceTest`, `FormulaLexerParserTest` | No negative stock, no `eval()`, balance ≡ Σ entries |
| Super-Admin | 7 suites covering every `x_*` control | Every control switch and its audit row |

**Baseline discipline:** treat **684 tests / 12,248 assertions** as a floor. A drop is always a regression, never an improvement — unless a test was deliberately deleted with owner approval (R1), in which case `PLAN.md` must record why.

#### 14.5.3 Production hardening checklist

- [ ] `APP_DEBUG=false`
- [ ] `LOG_LEVEL=warning` (or `error`)
- [ ] `SESSION_ENCRYPT=true`
- [ ] `APP_URL` correct and HTTPS-terminated
- [ ] `.env` not web-accessible (docroot points at `public/` only)
- [ ] Queue worker running under a process supervisor
- [ ] Scheduler registered (§12.3.3) if `trash:purge` should be automatic
- [ ] Nightly `mysqldump` + **quarterly restore drill** (§12.4.4)
- [ ] `storage/` and `bootstrap/cache/` writable by the PHP user only
- [ ] `npm run build` run on the server (no dev watcher)
- [ ] `general-check.ps1` green immediately before go-live
- [ ] `audit_logs` retention policy agreed with the owner

### 14.6 Hardening Re-Verification Matrix

Run this matrix after any security-adjacent change. Each row maps to an existing test that should still be green.

| Control | Mechanism | Proof |
|---|---|---|
| Authentication | Breeze session auth, password reset, email verification | `AuthenticationTest`, `PasswordResetTest` |
| Authorisation | Route-derived `permission:` middleware + `Gate::before` super-admin override | `AuthzMatrixTest`, `RbacTest` |
| Tenant isolation | `SetCurrentCompany` + `CompanyScoped` on every business model | `SecurityHardeningTest` (cross-company `403`s) |
| CSRF | Laravel token + friendly `419` redirect in `bootstrap/app.php` | `HumanLoginMatrixTest` |
| Session fixation / multi-tab | `ResolveTabAccount` tab vault | `MultiTabSessionVaultTest` |
| Rate limiting | Laravel rate limiters on auth/sensitive routes (§8.3) | `SecurityHardeningTest` |
| Brute force / back-navigation | `PreventBackHistory` cache headers on authenticated responses | `HumanInteractionTest` |
| Deactivated-tenant login | `LoginRequest` refusal for non-`super-admin` | `HumanLoginMatrixTest` |
| Read-only enforcement | `EnforceTenantControls` + `crudEnabled()` Gate composition | `CompanyCrudSwitchTest` |
| Input validation | Form requests with per-company `Rule::unique` | Per-module `*SchemaTest` suites |
| Mass-assignment | `$fillable` / `$guarded` on every model | Schema tests |
| Password storage | `BCRYPT_ROUNDS=12` (4 in tests) | Framework default |
| Secret redaction | `config/audit.redact` | `AuditLogTest` |
| Encrypted secrets | `encrypted` cast on per-company DB passwords | `CompanyConnectionTest` |
| Formula injection | AST lexer/parser — **no `eval()`** | `FormulaLexerParserTest` |
| Ledger immutability | `StockMovement::booted()` throws on update/delete | `StockPostingServiceTest` |

---

## 15. Contribution Workflow & Phase Delivery Playbook

> How work actually moves through this repository — from "owner says start" to "pushed and green".

### 15.1 Branching, Hooks & Commit Conventions

#### 15.1.1 Hook setup (once per clone)

```bash
git config core.hooksPath .githooks
```

Without this, `.githooks/commit-msg` never runs and rule **R7** is unenforced.

#### 15.1.2 The commit contract (R7)

```text
<type>(<scope>): <summary>

types : feat | fix | docs | test | refactor | chore | style | perf | build | ci
scope : phase-<N>.<point>[.<point>] | project-setup | extra-work
```

Enforced by the regex in `.githooks/commit-msg`:

```regex
^(feat|fix|docs|test|refactor|chore|style|perf|build|ci)\((phase-[0-9]+\.[0-9]+(\.[0-9]+)?|project-setup|extra-work)\): .+
```

`Merge *` and `Revert *` subjects are exempted (so Git's own operations still work).

**Real subjects from this repository's history:**

```text
docs(phase-24.3): sync README module status to Phases 0-24 live
docs(phase-24.3): close Phase 24 and mark all roadmap phases 0-24 complete
feat(phase-24.2): add display-only mode banner and plain-language report ergonomics
feat(phase-24.1): add human-error session/CSRF/login guards and test suites
test(phase-23.3): verify Company CRUD On/Off switch and close Phase 23
```

**Scope choice guide:**

| Change | Scope |
|---|---|
| New feature inside a phase task | `phase-<N>.<point>` |
| Bug fix found during a phase | `phase-<N>.<point>` |
| Tests for a phase task | `phase-<N>.<point>` |
| Docs tied to a phase | `phase-<N>.<point>` |
| Repo tooling, hooks, CI, initial setup | `project-setup` |
| Owner-requested extras outside the phase ladder | `extra-work` |

> **This README change** falls under `extra-work` (owner-requested documentation expansion, not a roadmap phase).

#### 15.1.3 Push policy (R9)

When a phase completes and `.\agent\general-check.ps1` passes: **commit all task-wise changes (R7) and push to `origin/main` immediately** so the remote never lags the local task board.

### 15.2 Anatomy of a Phase

Every phase follows the same seven-beat rhythm. Phase 24 is the worked example:

| Beat | What happens | Phase 24 example |
|---|---|---|
| **1. Open** | Owner approves (R1) → plan written into `agent/PLAN.md` with tasks, decisions, and commit subjects | 24.1 / 24.2 / 24.3 tasks defined |
| **2. Build** | Production-quality code only (R6) — services, form requests, migrations, seeders, views | `PreventBackHistory`, 419 handler, `LoginRequest` guard |
| **3. Test** | Tests written **with** the feature (R2), on in-memory SQLite | `HumanLoginMatrixTest` + `HumanInteractionTest` (10 tests / 91 assertions) |
| **4. Gate** | `.\agent\general-check.ps1` must be green (R8) | **684 passed / 12,248 assertions**, Pint clean, build green, 113 migrations `Ran` |
| **5. Commit** | Task-wise commits in R7 format, then push (R9) | `feat(phase-24.1): …`, `feat(phase-24.2): …`, `docs(phase-24.3): …` |
| **6. Sync docs** | `PLAN.md` (CHANGE + heading DONE), `STATUS.md` (task board), `TESTPLAN.md` (row ✓), `README.md` (phase row) | All four updated in 24.3 |
| **7. Handoff** | `STATUS.md` → "Where I stopped" + "Next action" (R5), committed | *"ALL PHASES 0–27 COMPLETE"* |

#### 15.2.1 Definition of Done (DoD)

A phase/task is **DONE** only when all of the following are true:

- [ ] All planned tasks implemented with production patterns (R6)
- [ ] Test cases written with the feature and passing (R2)
- [ ] `.\agent\general-check.ps1` exits `0` (R8)
- [ ] Full suite at or above baseline: **684 tests / 12,248 assertions**
- [ ] `vendor/bin/pint --test` clean
- [ ] `npm run build` green
- [ ] All **104** migrations `Ran` on the target database, 0 `Pending`
- [ ] `migrate:fresh --seed` runs twice idempotently (where applicable)
- [ ] Apache smoke test on the phase's screens (HTTP 200 as the right role)
- [ ] `agent/PLAN.md` — phase heading marked DONE + dated CHANGE entry (R4)
- [ ] `agent/STATUS.md` — task board + "Where I stopped" + "Next action" (R5)
- [ ] `agent/TESTPLAN.md` — phase row checked off
- [ ] `README.md` — phase row/status updated (§4)
- [ ] Commits follow R7 and are pushed (R9)

### 15.3 Test-First Expectations

#### 15.3.1 Where tests live

```text
tests/
├── TestCase.php                 # base: RefreshDatabase on sqlite :memory:
├── Feature/
│   ├── Audit/       AuditLogTest
│   ├── Auth/        Authentication, Password*, SessionSettings, MultiTabSessionVault
│   ├── Authz/       AuthzMatrixTest          ← route-derived permission matrix
│   ├── Bom/         BomSchemaAndServiceTest
│   ├── Controls/    ControlsAndReportsUiTest, ControlsSchemaAndServiceTest
│   ├── Formula/     FormulaEngineTest, FormulaLifecycleTest
│   ├── Hardening/   SecurityHardeningTest
│   ├── HumanError/  HumanLoginMatrixTest, HumanInteractionTest
│   ├── Inventory/   StockPostingServiceTest, PackageTransferTest, *UiTest
│   ├── Masters/     9 suites + PartyMasterCases trait
│   ├── Organisation/ OrganisationMasterTest
│   ├── Production/  5 suites
│   ├── Purchase/    6 suites
│   ├── Quality/     4 suites
│   ├── Reports/     ReportServiceTest
│   ├── Sales/       6 suites
│   ├── Seeding/     DemoDataSeederTest
│   ├── Staff/       StaffManagementTest
│   ├── SuperAdmin/  7 suites
│   ├── Trash/       TrashRestoreTest
│   ├── Ui/          ShellTest, MenuSearchTest, FloorConsoleAndSearchTest, …
│   ├── Units/       7 suites
│   └── Wip/         5 suites
└── Unit/
    └── Formula/     FormulaLexerParserTest   ← proves no eval()
```

**88 test files** across Unit (2) + Feature (86), plus `tests/TestCase.php`.

#### 15.3.2 Why tests run on SQLite, not MySQL

`phpunit.xml` pins:

```xml
<env name="DB_CONNECTION" value="sqlite"/>
<env name="DB_DATABASE" value=":memory:"/>
<env name="QUEUE_CONNECTION" value="sync"/>
<env name="CACHE_STORE" value="array"/>
<env name="SESSION_DRIVER" value="array"/>
<env name="BCRYPT_ROUNDS" value="4"/>
```

| Setting | Reason |
|---|---|
| `sqlite` / `:memory:` | **`RefreshDatabase` can never wipe the dev MySQL database.** This is a standing rule (PLAN v1.2). |
| `QUEUE_CONNECTION=sync` | Jobs run inline — no worker needed during tests, results are deterministic. |
| `CACHE_STORE=array` | No persisted cache leaks between tests. |
| `SESSION_DRIVER=array` | No session rows accumulate. |
| `BCRYPT_ROUNDS=4` | 10× faster password hashing; irrelevant to assertions. |
| `APP_URL=http://localhost` | Stable absolute URL generation. |

> **Gotcha:** a stray `DB_CONNECTION` environment variable in your shell **overrides** `phpunit.xml` and can point tests at MySQL. Symptom: tests wipe data or refuse to run (FAQ C3). Fix: unset it.

#### 15.3.3 The route-derived authz matrix

`AuthzMatrixTest` does not hard-code a permission list. It reads `permission:` middleware off **every registered route** and asserts guest/deny/allow per role — so a new module is covered the moment its routes exist. It also pins:

- the **route count per namespace** (e.g. `staff => 10`, `production => 21`) — silent route shrinkage fails the build
- the **permission set per namespace**
- cross-company `403`s for every pinned route

This is why "add a route, forget a permission" cannot slip through: the matrix test fails on the count/pin mismatch.

### 15.4 Docs-Sync Checklist

After every phase, these four files move together:

| File | Exact updates |
|---|---|
| `agent/PLAN.md` | Phase heading → `✅ DONE (date)` · append dated `CHANGE` entry · bump version header |
| `agent/STATUS.md` | Task-board rows → `✅` · rewrite **"Where I stopped"** · set **"Next action"** · refresh Tests/Phase/Last-updated fields |
| `agent/TESTPLAN.md` | Phase row → `✓` with final test/assertion counts |
| `README.md` | Phase row in §4 · any new module/engine/route/table sections · **status banner numbers** (line 3–4) |

**Banner numbers that must stay truthful:**

```text
684 automated tests / 12,248 assertions passing, 113 migrations applied,
Laravel Pint clean, Vite production build green.
```

If any of those four numbers changes, the banner changes in the same commit.

### 15.5 Worked Example — Adding a New Module

A condensed, end-to-end recipe following every rule above:

| Step | Action | Rule |
|---|---|---|
| 1 | Owner approves scope; append tasks to `agent/PLAN.md` with commit subjects | R1, R4 |
| 2 | Write migrations (additive, indexed, `company_id`-scoped) | R6 |
| 3 | Add `CompanyScoped` models; register in `config/audit.php` (`auditable` + `morph_map`) | §14.3.2 |
| 4 | Build `app/Http/Controllers/<Module>/` + `app/Http/Requests/<Module>/` form requests | R6 |
| 5 | Add domain services under `app/Support/<Module>/` — **never write stock directly** | §5.4 |
| 6 | Register routes in `routes/web.php` with `permission:` middleware | §10.2 |
| 7 | Add module + role matrix to `RolePermissionSeeder` (idempotent) | §3 |
| 8 | Add nav entry in `config/navigation.php` gated by `<module>.view` | §2 |
| 9 | Build Blade views under `resources/views/<module>/` (Tailwind 4 + Alpine) | R6 |
| 10 | Write tests: `*SchemaTest`, service tests, `*UiTest`, and let `AuthzMatrixTest` pick up the routes | R2 |
| 11 | Update `AuthzMatrixTest` namespace pins (route count + permissions) | §15.3.3 |
| 12 | `.\agent\general-check.ps1` → all green | R8 |
| 13 | Commit task-wise in R7 format → push | R7, R9 |
| 14 | Sync `PLAN` / `STATUS` / `TESTPLAN` / `README` | R5, §15.4 |

### 15.6 Session Handoff Protocol (R5)

When a work session ends — successfully or not — the next agent must be able to resume with **zero re-discovery**:

```markdown
## WHERE I STOPPED
<one paragraph: what is DONE, with final numbers>

## Next action
<the single next concrete step>
```

Plus, in the same commit:

1. `agent/STATUS.md` task board rows updated.
2. `agent/TESTPLAN.md` rows updated.
3. Latest green numbers recorded (tests / assertions / migrations).
4. Commit in R7 format and push (R9).

> **Why this matters:** `STATUS.md` is read first in every session (its own instruction). A stale handoff is how work gets repeated (R3) or silently lost.

---

## 16. Free Cloud Deployment (Portfolio Showcase)

TextileERP can also run as a free, publicly viewable **portfolio/recruiter demo**, completely
separate from local XAMPP development, with ₹0/month target cost. This is additive
infrastructure only — it changes no business logic and no Phase 0–28 behaviour.

| | |
|---|---|
| **Source repo** | GitHub (private), branches `main` / `develop` / `deploy` |
| **Hosting** | Render (free Docker web service), watches only the `deploy` branch |
| **Database** | Aiven free-tier external MySQL, TLS |
| **CI** | GitHub Actions (`.github/workflows/ci.yml`) — Pint, full test suite, `npm run build` |
| **Demo mode** | `DEMO_MODE=true` → login-screen disclaimer banner + demo-role quick-fill (`config/demo.php`) |
| **Demo data** | One-time `php artisan demo:seed` (safe to invoke more than once — it skips if already seeded) |

Full setup, environment variable reference, release flow and rollback procedure are documented
in `agent/DEPLOYMENT.md`, `agent/RELEASE.md` and `agent/ROLLBACK.md`. Pushing the `develop`/
`deploy` branches and provisioning the actual Render/Aiven resources remain manual, owner-approved
steps — see `agent/DEPLOYMENT.md` §7 for exactly what is done versus still pending.

---

## Closing Notes

This guide covers the system as of **Phases 0–27 complete** (`agent/PLAN.md` v1.57):

| | |
|---|---|
| **Tests** | 684 passing / 12,248 assertions |
| **Migrations** | 104 applied, 0 pending |
| **Routes** | 310 application routes |
| **Test files** | 88 (86 Feature + 2 Unit) |
| **Modules** | 13 core + Super-Admin control plane |
| **Roles** | 5 (viewer, operator, manager, admin, super-admin) |
| **Rules** | R1–R9, enforced by `.githooks/commit-msg` + `agent/general-check.ps1` |

**Where to go next:**

- New to the system → [§1 Executive Overview](#1-executive-overview--quantity-only-operational-scope-guardrails) then [§2 End-to-End Flow](#2-how-your-mill-runs-end-to-end)
- Daily operator → [§3 Role-by-Role Handbook](#3-role-by-role-daily-mill-handbook)
- Developer → [§5 Domain Engines](#5-core-domain-engines--mathematical-invariants), [§9 Schema](#9-complete-database-schema-reference), [§10 Routes & RBAC](#10-route--controller-namespace-map--rbac-5-role-permission-matrix)
- First-time setup → [§11 Setup & Testing](#11-local-windowsxampp-setup-seeding-vite-auto-heal--testing)
- On call / ops → [§12 Operations Runbook & FAQ](#12-operations-runbook-backuprestore--troubleshooting-faq)
- Contributing → [§15 Contribution Workflow](#15-contribution-workflow--phase-delivery-playbook)

> **Remember the scope guardrail:** TextileERP is the **quantity-only operational mill system** — stock, quality, production, WIP, dispatch. Accounting ledgers, GST/tax billing, payables/receivables and P&L stay in your separate accounting software (§1).
