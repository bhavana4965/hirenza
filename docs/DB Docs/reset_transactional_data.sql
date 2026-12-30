-- =====================================================================
-- Hirenza (talentAssessmentDB) - delete ALL transactional data
-- ---------------------------------------------------------------------
-- KEEPS (master / configuration data):
--   roles                -> role master (admin, account_manager, recruiter, hr, candidate);
--                           users.role is a foreign key to roles.role_key
--   users                -> login accounts (Admin, Account Manager, Recruiter, HR)
--   clients              -> client master with the per-client
--                           "client interviews required" setting
--   jd_parameters_data   -> master dropdowns (priority, CTC ranges, notice period,
--                           shift timings, interview statuses ...)
--   location_master      -> countries / states / cities
--   role_templates       -> system role templates (is_system = 1)
--   schema_migrations    -> applied database migrations (never delete)
--   audit_log            -> audit trail (who changed users, clients, candidate closures/reopens);
--                           kept by default, and this reset itself is recorded in it.
--                           To clear it too, see OPTIONAL 0) below.
--
-- DELETES (transactional data), child tables first:
--   recruiter_notifications, onboarding_feedback, candidate_interviews,
--   assessment_invitations, candidate_evaluation_reports,
--   assessment_generations, job_match_results, candidate_resumes,
--   jd_screening_questions, jd_assignments, skill_matrices, jd_uploads,
--   user-created role templates (is_system = 0)
--
-- !! IRREVERSIBLE. Take a backup first, for example:
--    C:\xampp\mysql\bin\mysqldump -u root talentAssessmentDB > backup_before_reset.sql
-- Run with:
--    C:\xampp\mysql\bin\mysql -u root talentAssessmentDB < scripts\reset_transactional_data.sql
-- =====================================================================

-- No USE statement: the script runs against the database named on the mysql command line
-- (see "Run with" above), so it can also be run safely against a test copy.

-- Uses DELETE (not TRUNCATE) in child-before-parent order, so it works with
-- foreign key checks ON (e.g. phpMyAdmin's "Enable foreign key checks" option).

-- Notifications and post-selection data
DELETE FROM recruiter_notifications;
DELETE FROM onboarding_feedback;
DELETE FROM candidate_interviews;

-- Assessments, invitations and evaluation reports
DELETE FROM assessment_invitations;
DELETE FROM candidate_evaluation_reports;
DELETE FROM assessment_generations;

-- Candidates / resumes and match results
DELETE FROM job_match_results;
DELETE FROM candidate_resumes;

-- Job descriptions (opportunities) and their assignments
DELETE FROM jd_screening_questions;
DELETE FROM jd_assignments;
DELETE FROM skill_matrices;
DELETE FROM jd_uploads;
-- Sign-in lockout state (FIX19): failure counts for unknown emails, and any current lock on kept users.
DELETE FROM login_throttle;
UPDATE users SET failed_login_count = 0, locked_until = NULL;

-- User-created role templates (system templates are kept)
DELETE FROM role_templates WHERE is_system = 0;

-- Restart ID numbering at 1 for the emptied tables
ALTER TABLE recruiter_notifications AUTO_INCREMENT = 1;
ALTER TABLE onboarding_feedback AUTO_INCREMENT = 1;
ALTER TABLE candidate_interviews AUTO_INCREMENT = 1;
ALTER TABLE assessment_invitations AUTO_INCREMENT = 1;
ALTER TABLE candidate_evaluation_reports AUTO_INCREMENT = 1;
ALTER TABLE assessment_generations AUTO_INCREMENT = 1;
ALTER TABLE job_match_results AUTO_INCREMENT = 1;
ALTER TABLE candidate_resumes AUTO_INCREMENT = 1;
ALTER TABLE jd_screening_questions AUTO_INCREMENT = 1;
ALTER TABLE jd_assignments AUTO_INCREMENT = 1;
ALTER TABLE skill_matrices AUTO_INCREMENT = 1;
ALTER TABLE jd_uploads AUTO_INCREMENT = 1;

-- Record the reset in the (kept) audit trail.
INSERT INTO audit_log (action, entity_type, details, created_at)
VALUES ('transactional_data_reset', 'system', '{"source":"scripts/reset_transactional_data.sql"}', NOW());

-- ---------------------------------------------------------------------
-- OPTIONAL (uncomment only if needed)
-- ---------------------------------------------------------------------
-- 0) Also clear the audit trail. Only if your retention policy allows it; the app already
--    removes entries older than the retention period every day (Admin > Audit Log).
-- DELETE FROM audit_log;
-- ALTER TABLE audit_log AUTO_INCREMENT = 1;

-- 1) Remove clients added later (from Upload JD or the Admin > Clients screen);
--    keep only the 4 original clients. Safe after the deletes above (no jobs refer to them):
-- DELETE FROM clients
--  WHERE name NOT IN ('Dexcom', 'Kforce', 'Gemini Shippers', 'PamTen');

-- 2) Remove candidate-portal login accounts (if any exist). Run after the deletes above:
-- DELETE FROM users WHERE role = 'candidate';

-- 3) Staff accounts are never deleted by this script. To retire a staff user, deactivate
--    them in Admin > User Management instead (keeps their history).

-- ---------------------------------------------------------------------
-- Verify: every transactional table should return 0 (audit_log is kept: it shows its row count)
-- ---------------------------------------------------------------------
SELECT 'jd_uploads' AS table_name, COUNT(*) AS row_count FROM jd_uploads
UNION ALL SELECT 'jd_assignments', COUNT(*) FROM jd_assignments
UNION ALL SELECT 'jd_screening_questions', COUNT(*) FROM jd_screening_questions
UNION ALL SELECT 'skill_matrices', COUNT(*) FROM skill_matrices
UNION ALL SELECT 'candidate_resumes', COUNT(*) FROM candidate_resumes
UNION ALL SELECT 'job_match_results', COUNT(*) FROM job_match_results
UNION ALL SELECT 'assessment_generations', COUNT(*) FROM assessment_generations
UNION ALL SELECT 'assessment_invitations', COUNT(*) FROM assessment_invitations
UNION ALL SELECT 'candidate_evaluation_reports', COUNT(*) FROM candidate_evaluation_reports
UNION ALL SELECT 'candidate_interviews', COUNT(*) FROM candidate_interviews
UNION ALL SELECT 'onboarding_feedback', COUNT(*) FROM onboarding_feedback
UNION ALL SELECT 'recruiter_notifications', COUNT(*) FROM recruiter_notifications
UNION ALL SELECT 'audit_log (kept)', COUNT(*) FROM audit_log;

-- NOTE: uploaded files are stored on disk, not in the database. To clear them too,
-- empty these folders (keep the folders themselves):
--   uploads\jds   uploads\resumes   uploads\linkedin   uploads\profiles
