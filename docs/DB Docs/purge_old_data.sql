-- =====================================================================
-- Hirenza (talentAssessmentDB) - routine data-retention clean-up
-- ---------------------------------------------------------------------
-- Run periodically (for example monthly) or schedule it with Windows Task Scheduler:
--    C:\xampp\mysql\bin\mysql -u root talentAssessmentDB < scripts\purge_old_data.sql
-- Adjust the retention periods to match your organisation's data-retention policy
-- before running. Take a backup first.
-- =====================================================================

-- No USE statement: the script runs against the database named on the mysql command line
-- (see "Run with" above), so it can also be run safely against a test copy.

-- 1) Read in-app notifications older than 180 days
DELETE FROM recruiter_notifications
 WHERE is_read = 1
   AND created_at < NOW() - INTERVAL 180 DAY;

-- 2) OPTIONAL - personal data retention for candidates who were not taken forward.
--    Resumes that were Rejected / Disqualified and not touched for 365 days.
--    Related match results and invitations are removed automatically (ON DELETE CASCADE / SET NULL).
--    Uncomment only after agreeing the retention period with HR / compliance.
-- DELETE FROM candidate_resumes
--  WHERE screening_status IN ('Rejected', 'Disqualified')
--    AND COALESCE(status_updated_at, created_at) < NOW() - INTERVAL 365 DAY;

-- 3) Audit log retention is NOT done here. Use scripts/purge_audit_log.php (schedule it daily):
--    it reads AUDIT_RETENTION_DAYS from .env (default 730 days), keeps entries about candidates
--    who are still active, and records each run in the audit log.
--    php scripts/purge_audit_log.php

-- Check what remains
SELECT 'recruiter_notifications' AS table_name, COUNT(*) AS row_count FROM recruiter_notifications
UNION ALL SELECT 'candidate_resumes', COUNT(*) FROM candidate_resumes
UNION ALL SELECT 'audit_log', COUNT(*) FROM audit_log;
