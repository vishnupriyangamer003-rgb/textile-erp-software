# SPEC — Phase 33: User-Friendliness Audit & Close-Out (U1 → U3)

> **Status:** ⏳ AWAITING R1 APPROVAL (owner has approved the *study* U1+U2 and asked for the plan to be saved; implementation of 33.1–33.7 is NOT yet approved).
> **Raised:** 2026-12-14 — owner instruction: "study project test this user firendly or not find out that" → "all add phase's for steps" → "save in plans" / "update plan".
> **Derived from:** U1 heuristic audit (static scan of all 211 Blade views) + U2 live task walkthrough (headless Chrome against the seeded demo on `127.0.0.1:8000`, read-only, 0 console errors).
> **Audience:** an executing agent under `agent/PLAN.md` §0 rules (R1 permission gate, R2 tests-with-feature, R4 dated CHANGE entry, R5 STATUS handoff, R7 commit subject, R8 general-check, R9 push).
> **This file is documentation only.** It does not edit `PLAN.md`, `STATUS.md`, `TESTPLAN.md`, routes, controllers or views. Those edits happen in the implementation commit, after the owner approves the phase.

---

## 1. Why this spec exists

Phases 0–32 closed the product's features. The owner's question was different: *is it actually
user-friendly?* U1 + U2 answered it with evidence instead of opinion:

**Verdict: 78 / 100 — genuinely friendly on the 5 core mill flows, inconsistent elsewhere.**

Three real defects and four coverage gaps were found. This document is the work order to close
them as **Phase 33 (33.1 → 33.7)**, each step pinned by a new test so the score cannot regress.

---

## 2. U1 + U2 findings (evidence, 2026-12-14)

### 2.1 Scorecard

| # | Axis | Score | Evidence |
|---|------|-------|----------|
| 1 | Plain language | **70** | Excellent everyday copy on core flows (`"Approved for receiving — create a Goods Receipt…"`, `"+ what was found, − what is missing"`), **but 17 visible strings leak internals**: `x_control_audits`, `audit_logs`, `doc §7`, `append-only ledger`, `"Immutable record of creates, updates, deletes"` — e.g. `superadmin/show.blade.php:4`, `inventory/movements.blade.php:4`, `units/index.blade.php:128` |
| 2 | Self-explanation | **62** | 5/5 core detail pages show **"What happens next" + a numbered stepper** (live-verified: `1. Draft → 2. Submitted → 3. Approved → 4. Receiving → 5. Received`). **11 of 16 detail screens have neither** (§2.3 G1) |
| 3 | Error friendliness | **92** | Branded 401–503, no stack traces, friendly lockout copy, 56 plain empty states, `500` says *"No partial ledger changes were saved"* |
| 4 | Efficiency | **82** | `Ctrl+K` global search, `/` menu search, shop-floor console, printable slips, 23/37 lists searchable, 19/37 paginated |
| 5 | Safety | **93** | 54 `data-confirm` forms, **0** inline `confirm(` (pinned by `ShellTest`), immutable ledgers, trash/restore with mandatory JSON backup, corrections need a reason |
| 6 | Accessibility / devices | **74** | `viewport` ✅, dark mode ✅, `lang` ✅, 170 `aria-label`s, but **no skip-to-content link** and `/production/orders/{id}` labels only **12 of 26** inputs |

**Composite: 78 / 100.**

### 2.2 Defects (must fix — these are bugs, not polish)

| ID | Defect | Proof |
|----|--------|-------|
| **D1** | **The app's only glossary tooltip never renders.** `resources/views/components/next-action.blade.php` never outputs `{{ $slot }}`, so the `<x-help-tip>` passed at `purchase/orders/show.blade.php:103` is silently discarded. `HumanFirstUiTest` still passes because it renders the component **standalone** — false confidence. | Live `/purchase/orders/1`: `aria-label="Explain …"` absent; only the `Short-Close` *button* text appears |
| **D2** | **`/production/orders/{id}` half-labels its forms** — 14 of 26 inputs rely on placeholder alone (issue / return / output / wastage forms). `formulas/show` is 4/5. | Live DOM count 12/26 |
| **D3** | **Jargon leaks into mill-facing copy** — ~17 visible strings naming DB tables, doc sections and engineering terms (full list §5, 33.5). | 23 grep hits, ~17 outside Blade comments |

### 2.3 Coverage gaps

| ID | Gap | Measured |
|----|-----|----------|
| **G1** | "What happens next" + status stepper only on **5 of 16** detail screens | 31% |
| **G2** | `<x-help-tip>` glossary used **once** in 211 views (PLAN §13.3 promised textile terms) | 1 usage |
| **G3** | List screens with no search/filter | **14 of 37**: `bom`, `controls/approvals`, `controls/notifications`, `formulas`, `handbooks`, `masters/customers`, `masters/suppliers`, `onboarding`, `production/stages`, `quality/holds`, `quality/standards`, `reports`, `wip/board`, `wip/routes` |
| **G4** | Skip-to-content link missing from `layouts/app.blade.php` | 0 |
| **G5** | No automated test asserts friendliness *on the rendered page* (existing UI tests render components standalone or assert structure only) | 0 |

### 2.4 Measurement-bug disclaimers (do not re-litigate)

Two "gaps" flagged during U1 were **wrong** and are withdrawn:

1. Field components **do** emit `<label for>` (`text-field`, `select-field`, `textarea-field`) — the
   raw `<label for>` count of 91 vs 313 `placeholder=` was a false alarm; association is handled by
   the components. Only the **raw-input** pages (D2) are genuinely unlabelled.
2. GRN and inspection steppers are **2-step by design**, not missing; my first DOM probe used a
   `stepper` class selector and CSS `text-transform: uppercase` corrupts `innerText` — all final
   numbers in §2.1–2.3 were re-measured with raw `innerHTML` matching.

---

## 3. Scope & guardrails

- **In scope:** Blade views, one shared component (`next-action.blade.php`), copy rewrites, a
  server-side `q` filter on 14 index screens, one new test file, docs (`TESTPLAN`, `PLAN`, `STATUS`,
  `CHANGELOG`).
- **Out of scope:** business logic, quantity math, permissions, routes/method signatures beyond
  adding an optional `?q=` request parameter, migrations, schema.
- **Discipline:** same presentation-only rule as Phases 13/24. Every step is one commit
  `feat(phase-33.x): …` (R7), each closed by `.\agent\general-check.ps1` (R8) and pushed (R9).
- **Branch:** run on `agent/opencode` (worktree `E:\xampp\htdocs\textile-erp-software-opencode`,
  start `7a770d4`) unless the owner says otherwise.
- **R1:** every file listed below already exists → the owner must reply `approved 33.x` before that
  step's edits start. New files (the test, this spec) are allowed without that gate.

---

## 4. Phased plan (steps → files → pinning test)

### 33.1 Fix D1 — the dead tooltip
| | |
|---|---|
| Steps | ① Add `{{ $slot }}` (or `{{ $attributes }}`-safe slot output) to `resources/views/components/next-action.blade.php` ② Verify the `Short-Close` help-tip renders on the **real** `/purchase/orders/1` page, not standalone |
| Files | `resources/views/components/next-action.blade.php` (R1) |
| Pin | `UserFriendlinessTest::test_help_tip_renders_on_the_real_screen` — HTTP GET the PO show route, `assertSee('Explain Short-Close')` |

### 33.2 Self-explanation on all 16 detail screens (G1)
| | |
|---|---|
| Steps | ① Add `<x-next-action>` with plain-English status-derived copy + `<x-status-stepper>` to the **11** screens missing them: `bom/show`, `formulas/show`, `packages/show`, `quality/standards/show`, `reports/show`, `sales/dispatches/show`, `staff/show`, `superadmin/show`, `traceability/show`, `wip/orders/show`, `wip/routes/show` ② Back-link/breadcrumb where absent |
| Files | 11 `show.blade.php` views (R1) |
| Pin | assert `What happens next` **and** a stepper `<ol>` present on every authenticated `*.show` route in the seeded DB |

### 33.3 Textile glossary (G2)
| | |
|---|---|
| Steps | ① 15–20 `<x-help-tip>` terms where the term first appears: on-hand vs available, QA hold, GRN, WIP, reservation, offcut, wastage, offcut, short-close, GSM, cone, roll↔m conversion, ledger/correction, approval queue, traceability ② Keep `meaning` copy in one partial or a config array so wording stays consistent |
| Files | ~10 views + optional new `resources/views/partials/glossary.blade.php` (new file, no R1 gate) |
| Pin | count ≥ 20 `<x-help-tip>` usages, each with non-empty `term` and `meaning` |

### 33.4 Label sweep + skip link (D2, G4)
| | |
|---|---|
| Steps | ① Label the 14 bare inputs on `production/orders/show` (issue/return/output/wastage forms) ② Fix `formulas/show` 4/5 ③ Add a skip-to-content link as the first focusable element in `layouts/app.blade.php` |
| Files | `production/orders/show.blade.php`, `formulas/show.blade.php`, `layouts/app.blade.php` (R1) |
| Pin | for every `show` route: every non-`hidden` `input/select/textarea` has `aria-label`, `aria-labelledby`, an associated `<label for>` or a wrapping `<label>` |

### 33.5 Jargon sweep (D3, G5)
| | |
|---|---|
| Steps | ① Rewrite the ~17 visible strings; banned in user-visible copy: `x_control_audits`, `audit_logs`, `doc §`, `append-only`, `Immutable record`, `idempoten*`, `payload`, `rollback`, `foreign key`, `cascade`, `invariant`, `SQLSTATE`, `derived balance`, `restricted grammar`, `no eval` ② Engineering wording stays allowed **inside Blade comments only** |
| Files | ~14 views (R1): `superadmin/show`, `inventory/movements`, `inventory/stock`, `inventory/adjustments/create`, `controls/audit/index`, `formulas/index`, `formulas/show`, `units/index`, `wip/orders/show`, `dashboard`, `errors/500`, … |
| Pin | `assertDontSee` the banned-term list on all list + detail routes (case-insensitive) |

### 33.6 Search on the 14 lists (G3)
| | |
|---|---|
| Steps | ① Server-side `q` filter per controller (`where company-scoped … like %q%`) ② Keep `x-empty` copy with `"No … matches '<q>'"` ③ Preserve existing pagination |
| Files | 14 `index.blade.php` views + ~10 controllers (R1 — **touches controllers**, owner should approve explicitly) |
| Pin | for each of the 14 indexes: submitting `?q=` narrows the result set and stays company-scoped; a no-match query renders the friendly empty state |

### 33.7 Close-out
| | |
|---|---|
| Steps | ① Full `UserFriendlinessTest` matrix green ② `agent/TESTPLAN.md` §1 row + §6 entry ③ `agent/PLAN.md` v1.66 status header + roadmap `0–33` + dated CHANGE entry (R4) ④ `agent/STATUS.md` CURRENT STATE / WHERE I STOPPED / NEXT ACTION / SESSION LOG (R5) ⑤ `CHANGELOG.md` Unreleased entry ⑥ `.\agent\general-check.ps1 -Mode full` (R8) ⑦ commit `feat(phase-33.7): …` + push (R7/R9) |
| Files | docs + `tests/Feature/Ui/UserFriendlinessTest.php` (new) |

**Estimated size:** ~45 files, ~40 of them views. No schema or business-logic change.

---

## 5. D3 jargon hit-list (working copy, 23 grep hits → ~17 visible)

| File:line | Current copy (truncated) | Direction |
|---|---|---|
| `dashboard.blade.php:32` | `hint="Create a company to start the ledger"` | → "Add a company to start recording stock" |
| `superadmin/show.blade.php:4` | `subtitle="Immutable record of creates, updates, deletes, and governance overrides."` | → "Every change made in the Studio — who, what, when" |
| `inventory/movements.blade.php:4` | `"The append-only ledger - signed quantities, balance before → after…"` | → "Stock movement history — quantities in/out and why" |
| `inventory/stock.blade.php:4` | `"Derived balances per address - … sum of its append-only ledger rows (doc §7)"` | → "Stock on hand at each location" |
| `inventory/adjustments/create.blade.php:4,67` | `"The ledger row is written…"` / `"Stored on the immutable ledger row."` | → "Recorded in the stock history" |
| `controls/audit/index.blade.php:4` | see superadmin/show | → plain "Activity history" |
| `formulas/index.blade.php:4` | `"restricted grammar (no eval), stored test cases, effective wind…"` | → "Versioned calculations with saved test cases" |
| `formulas/show.blade.php:264` | `"Approved versions are immutable. Clone a new draft…"` | keep — "immutable" here is meaningful to an approver; reword only if the test's banned list includes it |
| `units/index.blade.php:128` | `"(kg ↔ g yes, kg ↔ m never) … (doc §6.2)"` | → drop `doc §6.2` |
| `errors/500.blade.php:5` | `"No partial ledger changes were saved."` | → "No changes were saved — everything is as it was" |
| `wip/orders/show.blade.php:252,382,385,577,750` | `doc §2.1`, `doc §12.4` in **subtitles/user copy** | → drop doc refs in copy; comments may keep them |
| `super-admin-login.blade.php:55,70` | `module kill-switches`, `formal rule overrides`, `Immutable` | platform-marketing copy — owner's call, default = leave (super-admin audience) |

---

## 6. Risks / decisions for the owner

1. **R1 gate:** reply `approved 33.1–33.5` (views + component only), or
   `approved 33.1–33.7` (includes 33.6 controller edits).
2. **33.6 controller scope** is the only step touching PHP outside tests — approve separately if preferred.
3. `super-admin-login` / super-admin facing copy (platform admin, not mill staff) is **excluded by
   default** from the jargon sweep; say the word to include it.
4. `formulas/show:264 "Approved versions are immutable"` — decide keep vs reword (§5).
5. Branch: everything lands on `agent/opencode`; merging to `main` is a separate owner decision.

---

## 7. Definition of done

- Re-scored audit ≥ **90/100** with the same six axes and before/after table.
- `UserFriendlinessTest` green inside `.\agent\general-check.ps1` (full mode).
- Console sweep still **86 pages · 0 failed · 0 warnings**.
- PLAN v1.66 CHANGE entry, STATUS handoff, TESTPLAN row, CHANGELOG entry, commit pushed (R4/R5/R7/R8/R9).
