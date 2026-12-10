# TextileERP — Plain-English Mill Handbook & System Guide

**Run your entire textile mill on one clear, honest operational ledger — no spreadsheets, no guesswork, and no silent stock mistakes.**

TextileERP connects your **Purchasing, Quality Testing, Store/Godowns, Formulas & BOM, Weaving/Dyeing/Finishing Production, and Sales Despatch** in one place. Every movement of yarn, dye, grey fabric, or finished rolls is recorded automatically in a single stock passbook.

> **Important scope note:** TextileERP is the **operational mill system** (quantities, rolls, lots, quality holds, job cards, dispatches). Accounting ledgers, GST/tax billing, payables/receivables, and P&L stay in your separate accounting software.

---

## How Your Mill Runs in TextileERP (6 Simple Steps)

```
1. Masters        →  Set up yarns, fabrics, colours, units (kg, m, roll), racks, suppliers & buyers once
       ↓
2. Purchase (PO)  →  Order raw material → Receive delivery (GRN) → Put accepted bags/rolls into racks
       ↓
3. Quality (QC)   →  Damaged or suspect stock stays in QA Hold until Quality releases, reworks, or rejects it
       ↓
4. Inventory      →  Live Store Passbook: On-Hand Stock = Free Available + Promised (Reserved for orders)
       ↓
5. Production     →  Follow approved Formula/BOM recipe → Issue yarn/dye → Record output → Put fabric in stock
       ↓
6. Sales          →  Take buyer order → Reserve available rolls → Dispatch trucks cleanly
```

---

## Who Uses What on the Mill Floor?

| Your Role | Daily Screens Used | What You Can Do |
|---|---|---|
| **Mill Owner / Admin** | Dashboard, Organisation, Masters, All Modules | Switch companies/branches, oversee stock & open orders, control user permissions |
| **Storekeeper** | Purchase & GRN, Inventory, Packages/Rolls | Receive deliveries into racks, split/transfer rolls, issue raw yarn to production |
| **Quality Checker** | Quality Standards, Inspections, Hold Workbench | Inspect incoming or in-process lots and release, rework, or reject held quantities |
| **Production Supervisor** | Formulas, Bill of Materials, Production Orders | Issue yarn against job cards, track returns/wastage, record finished good output |
| **Sales Desk** | Sales Orders, Reservations, Dispatches | Check free available stock, promise rolls to buyers, and dispatch trucks |
| **Viewer** | Read-only views across allowed screens | View live stock, orders, and movement history without changing records |

---

## Current Module Status (Phases 0–18 Live · Phases 19–24 Planned)

| Phase | Module | Plain-English Meaning | Status |
|---|---|---|---|
| **0–1** | Platform, Auth & Organisation | Login, light/dark mode, Company → Branch → Department → Section, roles & permissions | ✅ Live |
| **2** | Dynamic Masters | Product types, categories, yarns/fabrics, colours/counts/widths (variants), suppliers & buyers | ✅ Live |
| **3** | Units & Packaging | Safe unit math (`kg ↔ g` ok, `kg ↔ m` blocked), variable rolls/bales/cones, split & merge | ✅ Live |
| **4** | Central Inventory | Godowns, rack locations, live balances, append-only movement passbook, reasoned adjustments | ✅ Live |
| **5** | Purchase & GRN | Purchase orders, gate receipts, split accepted/rejected/QA-held qty, smart rack suggestions | ✅ Live |
| **6** | Quality | Test standards, lot inspections, and Hold Workbench (`release` / `rework` / `reject`) | ✅ Live |
| **7** | Formula Engine & BOM | Safe unit-aware recipes, versioning/approvals, and multi-level Bill of Materials | ✅ Live |
| **8** | Sales & Dispatches | Sales orders, real-time availability check, stock reservations, and dispatch posting | ✅ Live |
| **9** | Manufacturing | Production orders (`MO-`), yarn/fabric issue, return/wastage tracking, good & excess output | ✅ Live |
| **10** | Routes & WIP | Department-by-department stage moves (Knitting → Dyeing → Finishing) and WIP balances | ✅ Live |
| **11** | Reports & Approvals | Management KPI reports, Excel/PDF exports, approval queues, notifications & attachments | ✅ Live |
| **12** | Hardening & UAT | Security audit, query tuning, backup runbook, and full mill-team rehearsal | ✅ Live |
| **13** | Human-First UI (Extra) | Plain-English next-action banners, status steppers & zero-jargon inline help on every screen | ✅ Live |
| **14** | Quick Floor Console (Extra) | `Ctrl+K` universal search, printable QR/barcode roll slips & tablet big-button floor mode | ✅ Live |
| **15** | Onboarding & Traceability (Extra) | 5-step first-mill wizard & visual "Yarn Supplier → Buyer Dispatch" lot traceability tree | ✅ Live |
| **16** | Super-Admin Control Plane (Extra) | Customize B2B/mill modes, formal rule/formula overrides, limits & module controls (`x_*` tables in `textilerp`) | ✅ Live |
| **17** | Super-Admin Software Studio (Extra) | E-com-style custom extra sidebar menus, company branding/colours, custom form fields & dashboard widgets (`x_*`) | ✅ Live |
| **18** | Bills & Receipts 4-Preset Print UI (Extra) | Super-Admin printable document studio: 4 design presets, paper/QR/signature/batch toggles & live WYSIWYG preview for GRNs, dispatch bills, PO slips & job cards (`x_document_templates`) | ✅ Live |
| **19** | Trash, Restore & Backup Retention (Extra) | Unified `/trash` restore + permanent JSON backups on disk + Super-Admin retention days (`x_retention_settings`) | ⏳ Next |
| **20** | Per-Company DB & Cache Clear (Extra) | Manual separated DB config + safe Test Connection (`x_company_connections`) & Super-Admin one-click cache clear | ⏳ Planned |
| **21** | Menu Search & 3-Month Activity Log (Extra) | Sidebar menu search for all logins + 3-month Super-Admin activity log with user/company/date filters & CSV | ⏳ Planned |
| **22** | Staff Management (Extra) | Dedicated `Staff` module (`staff`, `staff_salaries`, `staff_expenses`), company-split button, role link & detail view | ⏳ Planned |
| **23** | Company CRUD On/Off Switch (Extra) | Display/report-only mode (`allow_crud`) hiding Create/Edit/Delete buttons while keeping View/Reports/Print/Export active | ⏳ Planned |
| **24** | Human-Error & Ergonomics Pass (Extra) | All-login human-error test sweep & fixes + screen-by-screen plain-English ergonomics polish | ⏳ Planned |

---

## Local Development Setup (Windows / XAMPP)

- **PHP:** `E:\xampp\php\php.exe`
- **Database:** Local MariaDB/MySQL (`127.0.0.1:3306`, schema `textilerp`)
- **Automated Tests:** Run on isolated in-memory SQLite (`phpunit.xml`) so test runs never touch your live `textilerp` database.

### Useful Commands

```powershell
# 1. Start the local Laravel server
E:\xampp\php\php.exe artisan serve

# 2. Rebuild UI CSS/JS assets (Tailwind + Alpine via Vite)
npm run build

# 3. Reset database and load understandable sample mill data (run with caution on dev DB!)
E:\xampp\php\php.exe artisan migrate:fresh --seed

# 4. Run the full automated test suite
E:\xampp\php\php.exe artisan test

# 5. Check PHP code formatting (Laravel Pint)
E:\xampp\php\php.exe vendor/bin/pint --test
```

---

## Project Documentation & Planning Docs

- Master plan & plain-English guide: [agent/PLAN.md](agent/PLAN.md)
- Live task board & session log: [agent/STATUS.md](agent/STATUS.md)
- Logical test matrix & invariants: [agent/TESTPLAN.md](agent/TESTPLAN.md)
- Commit naming rule (`phase-X.Y`): [.agents/rules/commit-phase-rule.md](.agents/rules/commit-phase-rule.md)
