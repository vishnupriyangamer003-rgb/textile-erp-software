# Changelog

All notable releases of TextileERP are documented here. Format loosely follows
[Keep a Changelog](https://keepachangelog.com/) and [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added
- **Phase 38 — 3D Isometric SVG Landing Pages:** replaced Lottie/GIF animations on both login landings with pure animated 3D-isometric SVG scenes inside interactive 3D CSS perspective tilt stages (`.erp-3d-stage` on `/login` and `.sa-3d-stage` on `/super-admin`) with `.no-motion` / `prefers-reduced-motion` support (`LandingAnimationTest`).
- **Phase 37 — Bulk Import & Export (Excel `.xlsx` & `.csv`):** added `/data-transfer` hub (`DataTransferController`, `BulkTransferService`, native `ZipArchive`+`SimpleXML` `SpreadsheetReader`/`SpreadsheetWriter`) for Products, Suppliers, Customers, Categories, and Staff with `.xlsx`/`.csv` templates, exports, validated upserts, and `BulkImportExportTest`.
- **Phase 36 — Animated Textile & Developer Landing Pages:** upgraded Company `/login` (`layouts/guest.blade.php`) with animated warp/weft thread flow and `Live Mill Pipeline`, and `/super-admin` (`super-admin-login.blade.php`) with concentric radar rings and animated Developer Telemetry Console (`LandingAnimationTest`).
- **Phase 35 — Dedicated Super-Admin LeaseFlow UI CSS:** added `resources/css/superadmin.css` scoped to `superadmin.*` (`data-superadmin-ui="true"`), Control Plane KPI strip, and sidebar `Platform Control` highlight card (`SuperAdminUiCssTest`).
- **Phase 34 — Super-Admin Custom Products & Catalog Controls:** added `x_product_controls`, Software Studio `?tab=products` (`Products & Controls`) with Custom Product Builder + catalog lock/rule toggles, and Masters enforcement (`StudioProductControlTest`).
- **Phase 33 — User-Friendliness Audit & Close-Out (33.1 → 33.7):** rendered `<x-next-action>` slot tips on live detail routes, added next-action + status stepper guidance across all 16 detail screens, expanded textile glossary `<x-help-tip>` usage, added accessible control labels + skip-to-content link, removed internal jargon from mill-facing screens, added `<x-list-search>` server-side search across all list views, and pinned with `UserFriendlinessTest`.
- **Phase 32 — Super-Admin Custom Full Theme Design System & Custom Root Colors:** added per-company `design_style` (`default`, `flat`, `claymorphism`, `soft_ui`, `dimensional`) with dedicated `resources/css/themes/*` & `resources/js/themes/*` Vite bundles, `16:10` preview gallery + modal customizer (`#theme-customize-modal`), and Super-Admin Single/Gradient custom root colors (`--brand-primary`, `--brand-accent`, `--brand-gradient`).
- **Extra-Work Upgrades:** Finance module (`Invoice`, `PartyLedger`, `ProductionCost`), Two-Factor Auth (`TotpService`), `SecurityHeaders`, `SetLocale` (`en|hi|gu|ta`), `ArchiveAuditLogsCommand`, `HealthCheckCommand`, staff salary/payslip upgrades, theme-aware `<x-preloader />`, and complete Phase 26/28/29/32 `DemoDataSeeder` defaults.
- **Browser console sweep (last task of the health check):** `npm run check:console`
  (`scripts/console-check.mjs` + `puppeteer-core`) drives a real headless Chrome/Edge through every
  parameterless `GET` route plus every Studio tab and fails on any console error, uncaught
  exception, failed request or non-2xx status — printing the offending Alpine expression when an
  `x-data` fails to compile. It is wired in as step 7 of `agent/general-check.ps1` (boots
  `php artisan serve --port=8000` itself, skips with `-SkipConsole` / `-Quick`), documented in
  `README.md` §11.6 and `agent/TESTPLAN.md` §6, and pinned by
  `tests/Feature/Ui/ConsoleSweepToolingTest` (3 tests / 22 assertions). Baseline: **86 pages,
  0 failed, 0 warnings**; three Blade/Alpine defects it caught are fixed
  (`quality/inspections/show.blade.php` nested quotes in `:messages`, the sidebar `@keydown.window`
  expression, and `theme-dashboard.blade.php` `@json` → `@js`).
- **Phase 29 — Custom UI Studio II:** per-company presentation bundle (`x_ui_themes`) with theme
  presets, comfortable/compact density, light/dark default, sidebar default, branded sign-in
  headline/subtext/logo/background, and locale + date/number formats — rendered as CSS custom
  properties so one `npm run build` serves every theme. Studio tab **"9. Theme & Layout"** adds a
  dashboard layout builder (`sort_order`, `is_visible`, `column_span`, `area` on
  `x_dashboard_widgets`) with an Alpine live sample; every save is reason-stamped into
  `x_control_audits` (`control_area = ui_theme` / `studio_widget`). New helpers `erp_theme()`,
  `erp_date()`, `erp_number()`, `erp_branding_image_url()` — presentation only, stored values and
  the quantity-only invariant are never touched.
- Deployment scaffolding for a free-tier portfolio showcase: `Dockerfile`, `docker/start.sh`,
  `docker/apache.conf`, `.dockerignore`, `render.yaml`, `.github/workflows/ci.yml`,
  `agent/DEPLOYMENT.md`, `agent/RELEASE.md`, `agent/ROLLBACK.md`.
- Local `develop` and `deploy` git branches (not yet pushed to GitHub — pending owner approval).
- `config/demo.php` (`DEMO_MODE`, release version, portfolio link) plus a `DEMO_MODE`-aware
  banner and demo-role quick-fill list on the login screen.
- Idempotent `php artisan demo:seed` command safely wrapping `DemoDataSeeder` for first-time
  showcase initialization (never reseeds on a second run or container restart).
- Commented-out production/demo environment reference block appended to `.env.example`.

### Pending (needs real GitHub/Render/Aiven account access, not something this agent can do alone)
- Pushing `develop`/`deploy` to `origin` and enabling branch protection.
- Creating the Render service and Aiven MySQL database from `render.yaml`.
- Setting real Render environment values and running the first `migrate --force` / `demo:seed`
  against the live database.
- Tagging the first showcase release, `v1.0.0`, after the live URL is verified.

<!-- v1.0.0 will be added here once the showcase deployment is verified live. -->
