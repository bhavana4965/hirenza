CREATE DATABASE IF NOT EXISTS talentAssessmentDB CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE talentAssessmentDB;

CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(255) NOT NULL UNIQUE,
  hashed_password VARCHAR(255) NOT NULL,
  full_name VARCHAR(255),
  organization_name VARCHAR(255),
  profile_image VARCHAR(255),
  role VARCHAR(50) NOT NULL DEFAULT 'recruiter',
  must_reset_password BOOLEAN DEFAULT FALSE,
  is_active BOOLEAN DEFAULT TRUE,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS jd_uploads (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  organization_name VARCHAR(255),
  filename VARCHAR(255),
  role_or_topic TEXT,
  job_ref_code VARCHAR(40) NULL,
  extracted_text LONGTEXT NOT NULL,
  priority VARCHAR(30) NOT NULL DEFAULT 'Medium',
  time_limit VARCHAR(60) NOT NULL DEFAULT '30 Days',
  job_type VARCHAR(40) NOT NULL DEFAULT 'Full-Time',
  budget VARCHAR(80) NULL,
  vacancies INT NOT NULL DEFAULT 1,
  job_status VARCHAR(30) NOT NULL DEFAULT 'Open',
  screening_questions TEXT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS candidate_resumes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  source_material_id INT NOT NULL,
  uploaded_by_user_id INT NULL,
  candidate_name VARCHAR(255),
  candidate_email VARCHAR(255),
  filename VARCHAR(255),
  resume_file_path VARCHAR(255),
  resume_text LONGTEXT NOT NULL,
  linkedin_url VARCHAR(500),
  linkedin_filename VARCHAR(255),
  linkedin_file_path VARCHAR(255),
  linkedin_text LONGTEXT,
  linkedin_extracted JSON,
  is_bulk_upload TINYINT(1) NOT NULL DEFAULT 0,
  screening_status VARCHAR(50) NOT NULL DEFAULT 'Pending',
  assessment_status VARCHAR(50) NOT NULL DEFAULT 'Not Started',
  screening_notes VARCHAR(500) NULL,
  status_updated_at DATETIME NULL,
  status_updated_by INT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (source_material_id) REFERENCES jd_uploads(id) ON DELETE CASCADE,
  FOREIGN KEY (uploaded_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (status_updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS jd_assignments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  source_material_id INT NOT NULL,
  assigned_to_user_id INT NOT NULL,
  assigned_by_user_id INT NOT NULL,
  notes VARCHAR(500) NULL,
  assigned_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  due_at DATETIME NULL,
  sla_reminder_sent_at DATETIME NULL,
  sla_overdue_sent_at DATETIME NULL,
  UNIQUE KEY uniq_jd_assignee (source_material_id, assigned_to_user_id),
  FOREIGN KEY (source_material_id) REFERENCES jd_uploads(id) ON DELETE CASCADE,
  FOREIGN KEY (assigned_to_user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (assigned_by_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assessment_generations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  source_material_id INT NOT NULL,
  num_questions INT NOT NULL,
  difficulty VARCHAR(100) NOT NULL,
  question_type VARCHAR(100) NOT NULL,
  questions JSON NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (source_material_id) REFERENCES jd_uploads(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS job_match_results (
  id INT AUTO_INCREMENT PRIMARY KEY,
  source_material_id INT NOT NULL,
  candidate_resume_id INT NOT NULL,
  match_score DOUBLE NOT NULL,
  base_match_score DOUBLE NULL,
  linkedin_penalty DOUBLE NOT NULL DEFAULT 0,
  score_breakdown JSON,
  matched_skills JSON NOT NULL,
  skill_gaps JSON NOT NULL,
  seniority_assessment TEXT,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (source_material_id) REFERENCES jd_uploads(id) ON DELETE CASCADE,
  FOREIGN KEY (candidate_resume_id) REFERENCES candidate_resumes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS candidate_evaluation_reports (
  id INT AUTO_INCREMENT PRIMARY KEY,
  assessment_generation_id INT NOT NULL,
  candidate_name VARCHAR(255),
  candidate_answers JSON NOT NULL,
  evaluations JSON NOT NULL,
  total_score DOUBLE NOT NULL,
  max_score DOUBLE NOT NULL,
  job_knowledge_match DOUBLE,
  communication_score DOUBLE,
  previous_employers JSON,
  meets_employer_criteria VARCHAR(50),
  is_selected BOOLEAN NOT NULL DEFAULT FALSE,
  selected_at DATETIME,
  selected_by_user_id INT,
  onboarding_decision VARCHAR(30) DEFAULT 'pending',
  onboarding_notes VARCHAR(500) NULL,
  selection_reminder_sent_at DATETIME NULL,
  onboarding_reminder_sent_at DATETIME NULL,
  is_onboarded BOOLEAN,
  onboarded_at DATETIME,
  onboarded_by_user_id INT,
  candidate_user_id INT,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (assessment_generation_id) REFERENCES assessment_generations(id) ON DELETE CASCADE,
  FOREIGN KEY (selected_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (onboarded_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (candidate_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS assessment_invitations (
  id INT AUTO_INCREMENT PRIMARY KEY,
  assessment_generation_id INT NOT NULL,
  candidate_resume_id INT NULL,
  candidate_name VARCHAR(255) NOT NULL,
  candidate_email VARCHAR(255) NOT NULL,
  invitation_token VARCHAR(255) NOT NULL UNIQUE,
  status VARCHAR(50),
  email_sent BOOLEAN,
  email_delivery_status VARCHAR(100),
  email_sent_at DATETIME,
  evaluation_report_id INT NULL,
  duration_minutes INT,
  invited_by_user_id INT,
  candidate_user_id INT,
  candidate_temp_password VARCHAR(255),
  is_onboarded BOOLEAN,
  onboarded_at DATETIME,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  submitted_at DATETIME,
  FOREIGN KEY (assessment_generation_id) REFERENCES assessment_generations(id) ON DELETE CASCADE,
  FOREIGN KEY (candidate_resume_id) REFERENCES candidate_resumes(id) ON DELETE SET NULL,
  FOREIGN KEY (evaluation_report_id) REFERENCES candidate_evaluation_reports(id) ON DELETE SET NULL,
  FOREIGN KEY (invited_by_user_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY (candidate_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS recruiter_notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  invitation_id INT,
  report_id INT,
  type VARCHAR(100),
  title VARCHAR(255) NOT NULL,
  message TEXT NOT NULL,
  candidate_name VARCHAR(255),
  candidate_email VARCHAR(255),
  job_title VARCHAR(255),
  score_percentage DOUBLE,
  is_read BOOLEAN DEFAULT FALSE,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (invitation_id) REFERENCES assessment_invitations(id) ON DELETE SET NULL,
  FOREIGN KEY (report_id) REFERENCES candidate_evaluation_reports(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS role_templates (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  template_key VARCHAR(255),
  role_title VARCHAR(255) NOT NULL,
  description TEXT,
  dimensions JSON NOT NULL,
  is_system BOOLEAN DEFAULT FALSE,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS skill_matrices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  source_material_id INT NULL,
  role_title VARCHAR(255),
  dimensions JSON NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (source_material_id) REFERENCES jd_uploads(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS jd_parameters_data (
  id INT AUTO_INCREMENT PRIMARY KEY,
  category VARCHAR(60) NOT NULL,
  label VARCHAR(120) NOT NULL,
  value VARCHAR(120) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_jd_param_cat_val (category, value)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS jd_screening_questions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  source_material_id INT NOT NULL,
  question_key VARCHAR(120) NOT NULL,
  question_label VARCHAR(500) NOT NULL,
  is_generated TINYINT(1) NOT NULL DEFAULT 0,
  is_custom TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL DEFAULT 0,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uniq_jd_screen_key (source_material_id, question_key),
  FOREIGN KEY (source_material_id) REFERENCES jd_uploads(id) ON DELETE CASCADE
) ENGINE=InnoDB;
