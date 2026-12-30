# Hirenza automated tests

These suites check the fixes made in the December 2026 review rounds, plus a 104-check regression suite covering the main workflows. They run against an **isolated QA copy** of the app, never against the live site or the live database.

## What you need

- XAMPP in `C:\xampp` (Apache and MySQL running). The scripts use `C:/xampp/php/php.exe`, `C:/xampp/mysql/bin` and the session folder `C:/xampp/tmp`.
- Git Bash, to run the `.sh` scripts.
- Microsoft Edge, for the 390 px phone-width check and the click-through checks in suite Q (which also needs Node 22+).

## Run everything

From the repository folder, in Git Bash:

```bash
bash tests/run-all.sh          # build the QA copy, run all suites, remove the copy
bash tests/run-all.sh --keep   # same, but keep the QA copy to look at in a browser
```

It prints one line per suite and every `FAIL` line, and ends with `ALL PASSED` or `SOME CHECKS FAILED`. Full logs are in `tests/results/` (not committed). A full run takes about 10–15 minutes.

## What the QA copy is

`bash tests/build-qa.sh [folder] [db]` (defaults `talentAssessmentAI_qa`, `hz_qa`) creates:

- `C:\xampp\htdocs\talentAssessmentAI_qa`: the code from this working tree, with empty `uploads/` folders that have the same `.htaccess` protection as live.
- Database `hz_qa`: a copy of the live database in which **every email address is replaced** by `qa-…@example.test`.
- **A restricted database account.** The copy connects as `hz_qa_app`, which has the same limited privileges as the production account and only on `hz_qa`, made by `scripts/create_db_app_user.php`. The copy's `.env` holds only that account's credentials. So it never sends email (SendGrid) and never calls the AI service. Messages about failed email sends are expected there.

The scripts refuse to use the live folder or the live database name. Run `tests/build-qa.sh` again for a clean copy; the suites leave tagged test rows behind.

## Run one suite

With a QA copy built:

```bash
cd tests/suites/F
C:/xampp/php/php.exe tests.php http://localhost/talentAssessmentAI_qa hz_qa
```

Each prints `PASS|FAIL <id> <title> | <what it saw>` per case and a summary line. Suites create their own test data (invented names, `@example.test` addresses, generated files) and don't depend on each other.

The regression suite only works on `talentAssessmentAI_qa` / `hz_qa` and needs the fixture admin that `build-qa.sh` adds:

```bash
cd tests/regression && C:/xampp/php/php.exe tests.php ../results/regression.json
```

## Suites

The IDs match `docs/UI Review/Hirenza_UI_Issue_Tracker.xlsx`.

| Folder | Round | Covers |
|---|---|---|
| `suites/A` – `D` | High issues | A: organisation and role scoping. B: accounts and assessments. C: pipeline rules and status. D: speed and file reading (uses the invented résumés in `D/pdf`) |
| `suites/E` – `I` | Medium issues | E: sessions and account messages. F: pipeline actions and concurrent edits. G: candidate experience. H: dashboards, notifications and admin tools. I: paging, uploads and mobile layout |
| `suites/P` | Medium follow-up | Send assessment links from the job panel, invite-by-email double submit, admin alerts for failed invitation emails |
| `suites/K` – `O` | Low issues | K: Admin screens, audit retention, time zone. L: Account Manager screens. M: Recruiter screens, interviews, LinkedIn. N: candidate screens and test session. O: file uploads and CSV export (O generates its test files) |
| `suites/Q` | Handover follow-up | Initials with brackets, one 5 MB profile-picture limit, assessment summary after earlier links, Unassign confirmation, the app's own confirmation window instead of the browser's (uses headless Edge through `Q/browser.js`, Node 22+) |
| `suites/R` | Executive Suite tabs | Executive Dashboard, Team Matrix and Performance show one table at a time under tabs; Recruiters Directory role tabs (uses `Q/browser.js`) |
| `suites/S` | Lists, tabs and messages (Dec 2026) | All Templates 10 per page; Closed Candidates tabs; Recruiters Directory Cards/List view; Team Matrix opens no table until a tab is pressed, Executive Dashboard opens on Recent Team Submissions; app window instead of browser alerts; screening Disqualified asks first and notes are optional; short OK labels on client settings (uses `Q/browser.js`) |
| `suites/T` | Performance paging and assessment table (Dec 2026) | Performance opens on its Breakdown tab; Performance tables show 5 rows at a time with a page bar once they have more than 5 (search and filters count only matching rows); Candidate assessment status table fits its box at 1200 and 1400 px (uses `Q/browser.js`) |
| `suites/U` | Admin job setup menus and Administration pages (Dec 2026) | Admin sidebar: Dashboard, Role Templates, Onboarding Feedback and Notifications under Job Setup & Oversight; Admin opens those pages over every organisation (Recruiters still refused); Admin can manage any custom template; Administration row actions are icon buttons and forms line up; Recruiters Directory Cards/List toggle above the cards (uses `Q/browser.js`) |
| `suites/V` | Admin decisions, template delete message, Clients checkboxes (Dec 2026) | Admin has the Account Manager's decision buttons on Evaluation Reports for every organisation (Schedule Interview, Mark Onboarded, Hold / Resume, Reject with reason) and the decisions are saved; the Account Manager page is unchanged; deleting a template you may not delete (someone else's or built-in) says nothing was removed; Clients form checkboxes and labels sit on the centre line of the row |
| `suites/W` | Admin roles, create-Admin script, Apply buttons, view toggle (Dec 2026) | An Admin's role is read-only in User Management and refused by the server; `scripts/create_admin.php` creates an Admin with a temporary password (must change it, audit entry) and refuses duplicates and bad input; every Apply-filter button is disabled until a filter changes (Recruiter dashboard, Audit Log, Team Matrix, Recruiters Directory, Performance); the Recruiters Directory toggle shows icons only and is compact |
| `suites/X` | Rejection wording, Audit Log filter line (Dec 2026) | A rejection names who decided ("Rejected by Admin: …" or "Rejected by Account Manager: …"); the status filter names the stage; the unreachable "Make another user an Admin first" message is gone; Audit Log filters and buttons share one line from 1024 to 1600 px |
| `suites/Y` | DB review follow-ups (Dec 2026) | A reopened candidate shows where to resume (Admin and Account Manager); audit_log.details only accepts valid JSON; the reset script keeps the audit log by default and records the reset; the Python backend is archived and blocked from the web; State / City are hidden for countries without states |
| `regression/` | All | 104 checks across registration, setup, user management, clients, screening, interview rules, reopen, offer declined, candidate emails and audit retention |

## Other tools

- `tools/smoke.php <base_url> <db>`: opens every sidebar page for one user of each staff role and reports PHP errors. Read-only; it can also be pointed at live (`http://localhost/talentAssessmentAI talentAssessmentDB`) to check a deploy.
- `tools/fresh-install.sh [code-dir]`: new-server check. Builds an empty database from `mysql_schema.sql`, opens the app once so it adds the rest of its tables, and compares the result with the live database's structure. The database name comes only from `.env`, as on cPanel hosting. Run it after any change to the schema code.
- `tools/overflow390.sh [folder] [db]`: phone-width check. Opens every staff page at 390 px in headless Edge and lists pages that scroll sideways.

## When a test fails

1. Read the `FAIL` line: it says what the test saw.
2. Check whether the change was intended (new wording, a new rule). If so, update the test's expectation, and say why in the commit message.
3. Otherwise it's a regression: fix the code, not the test.

This folder is blocked from the web by `tests/.htaccess`.
