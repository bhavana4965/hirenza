# Hirenza: deploying a QA instance and production on GoDaddy

**For:** the developer or admin who sets up the servers. **Version:** 28 December 2026.

This guide assumes **GoDaddy Linux hosting with cPanel** (shared "Web Hosting" Deluxe/Ultimate, Web Hosting Plus, or a cPanel VPS). Windows/Plesk hosting is not covered. Where GoDaddy's screens differ between plans, look for the same cPanel tool by name.

## 1. What you are deploying

| Part | What it needs |
|---|---|
| Code | PHP app (`index.php`, `config.php`, `ai.php`, `css/`, `assets/`, `scripts/`), Apache `.htaccess` rules |
| PHP | 8.2 or newer (tested on 8.3) with extensions: `pdo_mysql`, `mbstring`, `curl`, `openssl`, `fileinfo`, `gd`, `zip` (recommended, for Word files) |
| Database | MySQL 8 or MariaDB 10.6+; the core tables come from `mysql_schema.sql` (or a copy of an existing database), and the app adds and updates the rest itself on the first page load (self-migrations) |
| Files | `uploads/` must be writable (resumes, JDs, LinkedIn files, profile pictures) |
| Email | SendGrid Web API over HTTPS (`SENDGRID_*` in `.env`). GoDaddy shared hosting restricts outgoing SMTP; the SendGrid API avoids that. |
| AI | Groq API over HTTPS (`GROQ_API_KEY` in `.env`); without a key the app falls back to built-in questions and scoring |
| Scheduled job | Daily audit-log purge: `scripts/purge_audit_log.php` (cron) |

Branches: work flows **dev → QA → UAT → Production**. Today `main` and `dev` hold all fixes; the QA, UAT and Production branches are still at the older commit `b9410f1` and must be moved up before deploying them.

## 2. Code changes for hosting (done)

These three changes were made and tested on 28 December 2026 and are in `main` and `dev`. Deploy a commit that includes them (the QA, UAT and Production branches must be moved up first):

0. **Fresh install on an empty database fails today.** The code that creates the `onboarding_feedback` table indexes the column `cycle_number` but does not define it (older databases got it later through an update), so the first page load on a new database stops with "Key column 'cycle_number' doesn't exist". Fixed: both columns are now defined in that CREATE TABLE. With the fix, an empty database built from `mysql_schema.sql` ends with the same 21 tables and 289 columns as the current server. (Moving the existing database, as in section 4, is not affected.)

1. **Database name from `.env`.** cPanel puts your account name in front of every database (for example `cpuser_hirenza`). `config.php` has the name fixed as `talentAssessmentDB`. Done: `DB_NAME` in `.env` now sets the database (falling back to `talentAssessmentDB`), like `DB_USER`/`DB_PASS`.
2. **PDF reading without shell commands.** `extract_pdf_text()` runs the Windows command `where pdftotext`. On Linux it simply finds nothing, but many shared hosts disable `shell_exec`/`exec`, and calling a disabled function stops the request with an error. Done: the app now checks that these functions exist, uses the right lookup command and null device for Windows or Linux, and otherwise goes straight to its built-in PDF reader (tested with the functions disabled: same text as before).

To check a new server the same way locally, run `bash tests/tools/fresh-install.sh`.

Also check on the QA instance (Linux is case-sensitive, Windows is not): table names in the code are lower case and match the schema; the database name must be written exactly as cPanel shows it.

## 3. Set up the QA instance (for example `qa.yourdomain.com`)

### 3.1 Subdomain and PHP
1. cPanel → **Domains** (or Subdomains) → create `qa.yourdomain.com`. Note its document root (for example `/home/<cpanel-user>/qa.yourdomain.com`).
2. cPanel → **Select PHP Version** (or MultiPHP Manager) → choose PHP 8.3 (or 8.2) for that domain → **Extensions**: tick `pdo_mysql`, `mbstring`, `curl`, `openssl`, `fileinfo`, `gd`, `zip`.
3. **Options** (or MultiPHP INI Editor) for that domain:
   - `display_errors = Off`, `log_errors = On`
   - `upload_max_filesize = 10M`, `post_max_size = 12M` (the app checks sizes itself and shows a clear message)
   - `memory_limit = 256M`, `max_execution_time = 120` (bulk resume uploads and AI calls)
   - `date.timezone = Asia/Kolkata` (the app also sets its business time zone itself, `APP_TIMEZONE`)
4. **SSL/TLS Status** → run AutoSSL for the subdomain, so it opens over `https://`.

### 3.2 Database
1. cPanel → **MySQL Database Wizard**:
   - Database: e.g. `hirenza_qa` (cPanel shows it as `<cpanel-user>_hirenza_qa`).
   - User: e.g. `hzqa` with a long generated password (use the wizard's generator; store it only in `.env` and your password manager).
   - Privileges: **ALL PRIVILEGES** on that one database (the app needs to create and alter its own tables on updates). The user has no access to other databases.
2. Load data. **QA must not hold real candidate data.** Two options:
   - **Empty start (simplest):** in phpMyAdmin, select the QA database and import `mysql_schema.sql` from the repository **after deleting its first two lines** (`CREATE DATABASE …` and `USE talentAssessmentDB;`, which point at the wrong database and are not allowed on shared hosting). After deploying the code, open `https://qa.yourdomain.com/setup`: the app adds its remaining tables and asks for the first Admin account. Then add fictional clients, jobs and candidates.
   - **Scrubbed copy:** on the local machine, build a QA copy with `bash tests/build-qa.sh` (it clones the live database and replaces every email address with `@example.test`), then export **that** database (`hz_qa`) with phpMyAdmin or `mysqldump`, and import it in GoDaddy's **phpMyAdmin** into the QA database. Also replace real names if testers outside the team will see it. Never export the live database to QA.

### 3.3 Code
Choose one way and use it for every update.

- **Git (recommended):** cPanel → **Git Version Control** → Create → Clone URL `https://github.com/bhavana4965/hirenza.git` (public; for the private PamTen or Azure repositories add an SSH deploy key under cPanel → SSH Access first) → repository path = the subdomain's document root → branch **QA**.
- **Upload:** download the QA branch as a ZIP (GitHub → Code → Download ZIP), upload it in **File Manager** to the document root and extract it.

After either way:
1. Create the folders `uploads/`, `uploads/profiles/` if missing (the `.htaccess` files inside them come from git). Permissions: folders 755, files 644.
2. Create `.env` in the document root (File Manager → New File), permissions 600 (or 640 if the site then fails to read it). Contents, with your values:
   ```
   DB_NAME=<cpanel-user>_hirenza_qa
   DB_USER=<cpanel-user>_hzqa
   DB_PASS=<the generated password>
   DB_HOST=localhost
   APP_TIMEZONE=Asia/Kolkata
   SENDGRID_API_KEY=                     # leave empty on QA, or a separate key used only for email tests
   SENDGRID_FROM_EMAIL=<verified sender>
   SENDGRID_FROM_NAME=Hirenza QA
   GROQ_API_KEY=<a separate key for QA>
   GROQ_MODEL=<model name used in production>
   ```
   Use **separate** SendGrid/Groq keys for QA, never the production ones. With `SENDGRID_API_KEY` empty, no email is sent (the app shows "could not send" messages, which is expected on QA).
3. Open `https://qa.yourdomain.com/login`. The first request runs the database migrations.

### 3.4 Scheduled job
cPanel → **Cron Jobs** → once a day (e.g. 02:30):
```
/usr/local/bin/php /home/<cpanel-user>/qa.yourdomain.com/scripts/purge_audit_log.php
```
(Check the PHP path shown in cPanel; with MultiPHP it can be `/opt/cpanel/ea-php83/root/usr/bin/php`.) Optional `.env` line: `AUDIT_RETENTION_DAYS=730` (whole number 30–3650).

### 3.5 Check the QA instance is up
| Check | Expected |
|---|---|
| `https://qa.yourdomain.com/login` | Sign-in page |
| `https://qa.yourdomain.com/.env` | 403 Forbidden |
| `/scripts/purge_audit_log.php`, `/docs/`, `/tests/`, `/uploads/` | 403 Forbidden |
| Sign in as Admin; open every menu item | Pages open, no error text |
| Upload a fictional resume (PDF and Word) on a fictional job | Text read, match score shown |
| cPanel → Errors (or `error_log` in the document root) | No new PHP errors |

### 3.6 Test on QA and sign off
1. Testers follow `docs/Release Notes/` and `docs/Workflow/Hirenza_QA_Test_Workflow` role by role, using fictional accounts and data.
2. Record results in `docs/UI Review/Hirenza_UI_Issue_Tracker.xlsx` (Verified by / Verified on).
3. Fix problems on `dev`, merge to `main`, move the `QA` branch up, and in cPanel → Git Version Control → **Manage → Pull or Deploy → Update from Remote**. Repeat until QA signs off.

## 4. UAT and production

Repeat section 3 for **UAT** (`uat.yourdomain.com`, branch `UAT`) if business users test separately, then for **production** (`yourdomain.com` or `app.yourdomain.com`, branch `Production`), with these differences:

1. **Database:** its own database and user. To move the current data from the local XAMPP server: back it up (`mysqldump --routines talentAssessmentDB > hirenza-prod.sql`), import it in GoDaddy phpMyAdmin (for large files use cPanel → Backup or ask GoDaddy support). Copy the local `uploads/` folder (resumes, JDs, profile pictures) to the server with File Manager or SFTP; these files are not in git.
2. **`.env`:** production SendGrid key (restricted to Mail Send) with the verified sender, production Groq key, production database credentials.
3. **Freeze the local server** while moving data (no new uploads), and point users to the new address afterwards.
4. **Backups:** cPanel → Backup (or JetBackup): daily database backup and weekly files backup; keep a copy off the server.
5. **Monitoring:** check cPanel → Errors and the Audit Log after go-live; test one invitation email to a team mailbox.

## 5. Deploying updates later
1. Merge to the target branch (QA → UAT → Production, after each sign-off).
2. Back up the database (phpMyAdmin → Export) before updating production.
3. cPanel → Git Version Control → Update from Remote (or upload the changed files).
4. Open the site once; new migrations run on that first request.
5. Run the checks in 3.5.

**Rollback:** in cPanel Git, check out the previous commit (or re-upload the previous ZIP) and restore the database backup taken in step 2 if a migration changed data.

## 6. Troubleshooting
| Problem | Likely cause / fix |
|---|---|
| White page or "500" | PHP version/extension missing; see cPanel → Errors. Check `pdo_mysql`, `mbstring`, `curl`. |
| "Database connection failed" | `.env` values (`DB_NAME`/`DB_USER` include the cPanel prefix); user added to the database with privileges |
| PDF upload fails with an error | The deployed commit is older than 28 Dec 2026 (before the PDF reading change); deploy the current branch |
| Pages without styling | Document root points to the wrong folder; `.htaccess` missing (hidden files not uploaded) |
| `/.env` downloads | `.htaccess` missing or not allowed; fix before anything else |
| Emails not sent | `SENDGRID_API_KEY` empty or wrong; sender not verified in SendGrid |
| Times off by hours | `APP_TIMEZONE` (default Asia/Kolkata) |
| Upload "file too large" | Raise `upload_max_filesize` / `post_max_size` in the INI editor |
