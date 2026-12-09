# Textile ERP — Operations & Deployment Runbook

> **Applies to:** Phases 0–12 (Laravel 12.75.0 · PHP 8.2 · MariaDB 10.4 / MySQL 8 · Vite 6 + Tailwind 4 + Alpine).

---

## 1. Local & Production Paths (XAMPP Windows)
- **Workspace:** `d:\xampp\htdocs\mywork\textlieserp`
- **PHP:** `D:\xampp\php\php.exe` *(not on PATH — always invoke with full path)*
- **Composer:** `D:\xampp\php\composer.bat`
- **MySQL / MariaDB:** `D:\xampp\mysql\bin\mysql.exe` / `mysqldump.exe`
- **Apache URL:** `http://localhost/mywork/textlieserp/public/` (health endpoint: `/up`)
- **Dev Root Login:** `root` / value of `ROOT_PASSWORD` in `.env`

---

## 2. First-Time Setup & Environment
1. Copy `.env.example` → `.env` and configure:
   - `APP_URL=http://localhost/mywork/textlieserp/public`
   - `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=textile_erp`, `DB_USERNAME=root`, `DB_PASSWORD=`
   - `QUEUE_CONNECTION=database`
   - **Important:** `phpunit.xml` must keep `<env name="APP_URL" value="http://localhost"/>` and `:memory:` SQLite so tests never touch the dev/prod database.
2. Install dependencies & build assets:
   ```powershell
   & D:\xampp\php\composer.bat install --no-interaction
   npm install
   npm run build
   ```
3. Run migrations & seeders:
   ```powershell
   & D:\xampp\php\php.exe artisan migrate --seed
   ```
4. Enable phase-wise commit hook:
   ```powershell
   git config core.hooksPath .githooks
   ```

---

## 3. Queue Worker (Exports & Async Jobs)
Queued report exports (`ExportReportJob`) use the `database` queue driver:
```powershell
& D:\xampp\php\php.exe artisan queue:work --tries=3 --timeout=120
```

---

## 4. Database Backup & Restore (MariaDB / MySQL)
**Backup:**
```powershell
$stamp = Get-Date -Format "yyyyMMdd-HHmmss"
& D:\xampp\mysql\bin\mysqldump.exe -u root --single-transaction --routines --triggers textile_erp > "backup-textile_erp-$stamp.sql"
```

**Restore:**
```powershell
& D:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS textile_erp CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
Get-Content "backup-textile_erp-<timestamp>.sql" | & D:\xampp\mysql\bin\mysql.exe -u root textile_erp
```

---

## 5. Pre-Handoff Verification (`Rule R8`)
Run the one-shot general health check before closing any phase or deploying:
```powershell
.\agent\general-check.ps1
```
Verifies: Git status, `npm ls` + `npm run build`, MariaDB `127.0.0.1:3306` reachability + `migrate:status` (0 pending), `route:list`, Laravel Pint (`--test`), and the full PHPUnit suite.
