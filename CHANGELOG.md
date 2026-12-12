# Changelog

All notable releases of TextileERP are documented here. Format loosely follows
[Keep a Changelog](https://keepachangelog.com/) and [Semantic Versioning](https://semver.org/).

## [Unreleased]

### Added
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
