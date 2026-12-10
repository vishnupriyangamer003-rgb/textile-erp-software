# Textile ERP — Operations & Deployment Runbook

> **Applies to:** Phases 0–20 (Laravel 12.75.0 · PHP 8.2 · MariaDB 10.4 / MySQL 8 · Vite 6 + Tailwind 4 + Alpine).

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

## 4B. Per-Company Separated Database (Phase 20)

Super-Admin → **Super-Admin Control** → *Configure* a company → card
**"5. Per-Company Database Connection (`x_company_connections`)"**.

**How it works**
- The form only ever **stores** what you type (password encrypted by the model's
  `encrypted` cast — never plaintext in the table, the audit trail or the screen).
- **Test connection** is read-only: it runs `SELECT 1` and counts tables, then
  tears the throwaway connection down. It **never** creates, alters or drops a
  database, and it refuses to open a SQLite file that does not already exist.
- **Use this database** (switch on) registers the row as connection
  `company_{id}`; switching it off drops that registration again, so the company
  immediately falls back to the default database (`.env` `DB_DATABASE`).
- `CompanyDatabase::for($companyId)` is the seam features call to resolve the
  connection name — with no row, an inactive row or an unsupported driver it
  returns the default connection, so nothing can break by leaving this card empty.

**1. Create the company database yourself (the software will not do it):**
```powershell
& D:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS textile_erp_alpha CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

**2. Optional: a dedicated user instead of `root`:**
```sql
CREATE USER 'erp_alpha'@'localhost' IDENTIFIED BY 'choose-a-strong-password';
GRANT ALL PRIVILEGES ON textile_erp_alpha.* TO 'erp_alpha'@'localhost';
FLUSH PRIVILEGES;
```

**3. Enter host `127.0.0.1`, port `3306`, database `textile_erp_alpha`, the
username and password, give a reason, Save — then press Test connection.**

**4. Manual backup of one company database (`mysqldump`):**
```powershell
$stamp = Get-Date -Format "yyyyMMdd-HHmmss"
& D:\xampp\mysql\bin\mysqldump.exe -u root --single-transaction --routines --triggers textile_erp_alpha > "backup-textile_erp_alpha-$stamp.sql"
```

**5. Manual restore / import of one company database (`mysqlimport` via `mysql`):**
```powershell
& D:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS textile_erp_alpha CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
Get-Content "backup-textile_erp_alpha-<timestamp>.sql" | & D:\xampp\mysql\bin\mysql.exe -u root textile_erp_alpha
```

> **Scope:** Phase 20 stores the connection, proves it connects and provides the
> `CompanyDatabase::for()` fallback seam. Platform-level tables (`x_*` control
> tables, `companies`, `users`) stay in the default database; per-company query
> routing adopts the seam feature by feature.

---

## 5. Pre-Handoff Verification (`Rule R8`)
Run the one-shot general health check before closing any phase or deploying:
```powershell
.\agent\general-check.ps1
```
Verifies: Git status, `npm ls` + `npm run build`, MariaDB `127.0.0.1:3306` reachability + `migrate:status` (0 pending), `route:list`, Laravel Pint (`--test`), and the full PHPUnit suite.
