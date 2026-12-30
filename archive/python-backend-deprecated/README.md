# Deprecated: Python backend (do not deploy)

This folder holds an early FastAPI prototype of Hirenza. **It is not used by the application.**
The live app is the PHP application in the repository root (`index.php`), which talks to the
MySQL/MariaDB database directly.

Do not deploy or run this code:

- It is out of date with the database. For example, `app/models.py` and `app/main.py` still
  reference `assessment_invitations.candidate_temp_password`, a column removed in the Round 13
  security hardening (temporary passwords are no longer stored in plain text).
- It has not been tested against the current schema, access rules or password policy.
- Some scratch test scripts contain hard-coded test values; treat any credential found here as
  compromised and never reuse it.

It is kept only as a historical reference. The folder is blocked from the web by
`archive/.htaccess`. It can be deleted once nobody needs the history.
