# TalentAssess AI — User Stories (Current Flow)

**Document Date:** December 3, 2026  
**Application:** TalentAssess AI (PHP + MySQL)

---

## Epic 1: Authentication, Registration & Account Security

### US-1.1: Role-Based Sign In
- **As a** registered user (Admin, Account Manager, HR, Recruiter, or Candidate)
- **I want to** sign in using my email and password (with an eye toggle to show/hide my password)
- **So that** I am routed directly to my role-specific workspace.
- **Acceptance Criteria:**
  - Validates active user email (`is_active = 1`) and `password_verify()` hash.
  - Password field includes a show/hide visibility toggle icon.
  - Routes `candidate` to Candidate Dashboard, `admin` to Executive Dashboard, and `account_manager`, `hr`, or `recruiter` to Dashboard.

### US-1.2: Portal & Role-Based Account Creation
- **As a** new user on the Create Account page
- **I want to** choose between Recruiter Portal and Candidate Portal, and select a recruiter role when registering for the Recruiter Portal
- **So that** my account is provisioned with the right permissions.
- **Acceptance Criteria:**
  - Selecting **Recruiter Portal** displays the Role dropdown with options: `Account Manager`, `HR`, and `Recruiter`.
  - Selecting **Candidate Portal** hides and disables the Role dropdown and creates a `candidate` account.
  - Enforces valid email format, duplicate email check, and minimum 6-character password.

### US-1.3: OTP-Based Password Reset Flow
- **As a** user who forgot my password
- **I want to** verify my registered email with a 6-digit OTP and set a new password
- **So that** I can securely regain access without exposing a temporary password on screen.
- **Acceptance Criteria:**
  - **Step 1 (Email):** Verifies an active account exists; rejects unknown emails. Generates a 6-digit OTP (hashed in session, 10-minute expiry, max 5 attempts) and emails it via SendGrid Web API or SMTP without displaying the OTP on screen.
  - **Step 2 (Verify OTP):** Validates the 6-digit OTP and provides **Resend OTP** and **Change email** options.
  - **Step 3 (New Password):** Prompts for **New Password** and **Confirm Password** (both with show/hide eye icons, minimum 6 characters, must match).
  - **Step 4 (Success Page):** Displays **Password Reset Successful** with a **Sign in to TalentAssess AI** button.

### US-1.4: Profile & Change Password Management
- **As a** logged-in user
- **I want to** access Profile and Change Password from the sidebar footer menu
- **So that** I can update my name, organization, profile picture, or password.
- **Acceptance Criteria:**
  - Sidebar footer displays user avatar/initials, name, role, and vertical links for **Profile**, **Change Password**, and **Logout**.
  - Profile allows uploading JPG/PNG/GIF/WebP (up to 5 MB) and updating full name/organization.
  - Change Password verifies current password and requires matching new passwords (minimum 6 characters).

---

## Epic 2: Role-Based Access & Team Hierarchy Matrix

### US-2.1: Role-Based Navigation & Admin Restrictions
- **As an** Admin or Recruitment Operations user
- **I want** sidebar menus and route permissions enforced by role
- **So that** Admins focus on executive oversight while operational roles run assessments.
- **Acceptance Criteria:**
  - **Account Manager**, **HR**, and **Recruiter** have access to: Dashboard, Upload JD, Dimensions & Skills, Job Match, Assessment Config, Candidate Assessment, Evaluation Report, and Tech Stack & R&D.
  - **Admin** has access only to **Executive Suite** (Executive Dashboard, Team Matrix & Performance, Recruiters Directory, Yearly Performance) and **Evaluation Report**, and receives HTTP `403` on direct access to assessment operations (`Upload JD`, `Dimensions & Skills`, `Job Match`, `Assessment Config`, `Candidate Assessment`, `Tech Stack & R&D`).

### US-2.2: Hierarchy Team Matrix & Recruitment Performance
- **As an** Admin, Account Manager, or HR user
- **I want to** view a team matrix filtered to my reporting hierarchy with candidate submissions and onboarding counts
- **So that** I can track recruitment performance across my team.
- **Acceptance Criteria:**
  - **Admin** sees metrics for `Account Manager`, `HR`, and `Recruiter`.
  - **Account Manager** sees metrics for `HR` and `Recruiter`.
  - **HR** sees metrics for `Recruiter`.
  - **Recruiter** retains standard recruiter menus without executive hierarchy views (`403` if accessed directly).
  - Displays summary KPIs, role-tier breakdown cards, searchable/filterable team performance matrix (JDs, Invitations, Submissions, Onboarded, Onboard Rate, Avg Score), and recent candidate recruitment performance.

---

## Epic 3: JD Ingestion & Dimensions / Skills Matrix

### US-3.1: Job Description Upload & Extraction
- **As an** Account Manager, HR, or Recruiter
- **I want to** upload a JD file (`.pdf`, `.docx`, `.txt`, `.md`, `.csv`) or paste JD text with a role title
- **So that** the system stores the JD and extracts reference skills for matching and assessments.
- **Acceptance Criteria:**
  - Supports pure-PHP `.docx` (`word/document.xml`) and `.pdf` (`FlateDecode`, `ToUnicode` CMap, or `pdftotext`) text extraction as well as plain text formats.
  - Shows specific error messages for unsupported formats, upload size errors, or unreadable/scanned files.
  - Stores the JD in `jd_uploads`, extracts reference skills, and advances to **Dimensions & Skills**.

### US-3.2: Read-Only Dimensions & Skills Matrix View
- **As an** Account Manager, HR, or Recruiter
- **I want to** select a role template and inspect its dimensions and skills in a clean read-only view
- **So that** I can review evaluation criteria and filter skills before proceeding to Job Match.
- **Acceptance Criteria:**
  - Main page displays the **Selected Role Template** selector, read-only role summary, KPI cards (Dimensions, Skills Tracked, Weight Sum, Critical Skills), Search/Dimension/Proficiency/Importance filters, and read-only dimension/skill tables.
  - No create, edit, or delete controls for templates, dimensions, or skills appear directly on the main page.
  - Selecting a template updates the active session matrix and allows proceeding to **Job Match**.

### US-3.3: View All Templates & Manage Templates in Popups
- **As an** Account Manager, HR, or Recruiter
- **I want to** open popups from the Dimensions & Skills page to view all templates and create, edit, or delete custom templates along with their dimensions and skills
- **So that** I can maintain reusable role matrices without cluttering the main view.
- **Acceptance Criteria:**
  - **View All Templates Popup:** Lists all system and user-created templates with their dimensions and skills, search bar, **View on Page**, **Edit**, and **Delete** (for custom templates) on templates, dimensions, and skills.
  - **Create / Edit Template Popup:** Lets non-admin roles create new templates or edit existing ones with inline forms for adding, editing, and deleting dimensions and skills, enforcing a 100% dimension weight total before saving.

---

## Epic 4: Bulk Resume Upload & Job–Candidate Match

### US-4.1: Bulk / Single Resume Ingestion
- **As a** Recruiter, HR, or Account Manager
- **I want to** upload one or multiple candidate resumes (`.pdf`, `.docx`, `.txt`, `.md`, `.csv`) against the active JD
- **So that** all candidate profiles are extracted and queued for matching.
- **Acceptance Criteria:**
  - Extracts resume text and automatically parses candidate name and email from resume content/filename when not explicitly submitted.
  - Stores uploaded files under `uploads/resumes/` and records entries in `candidate_resumes`.

### US-4.2: Job–Candidate Match Analysis
- **As a** Recruiter, HR, or Account Manager
- **I want to** run **Analyze Match** for any uploaded candidate resume
- **So that** I can review match percentage, matched skills, skill gaps, and seniority evaluation before creating an assessment.
- **Acceptance Criteria:**
  - Compares active JD and selected resume (via Groq AI if configured, or deterministic fallback matching) and saves results to `job_match_results`.
  - Displays match score %, JD vs. candidate skill chips, matched skills, skill gaps, and seniority narrative, with a **Proceed to Assessment Configuration** CTA.

---

## Epic 5: Assessment Configuration & Invitation Management

### US-5.1: Configure & Generate Role Assessment
- **As a** Recruiter, HR, or Account Manager
- **I want to** configure question count (2–50), question type (`MCQ`, `Mixed`, `Short_Answer`), difficulty (`Entry-Level`, `Mid-Level`, `Senior-Level`), duration, marks per question, and shuffle/auto-save options
- **So that** a tailored assessment is generated and previewed.
- **Acceptance Criteria:**
  - Generates questions via Groq AI or deterministic fallback tied to JD skills and stores the assessment payload in `assessment_generations`.
  - Displays the generated questions preview and **Start Assessment** button.

### US-5.2: Candidate Assessment Delivery & Bulk Resume Links
- **As a** Recruiter, HR, or Account Manager
- **I want to** run a live session, generate unique links for all uploaded resumes in one click, submit on a candidate's behalf, or create candidate portal credentials
- **So that** every candidate can complete the assessment through their preferred channel.
- **Acceptance Criteria:**
  - **Create links for all uploaded resumes:** Uses the generated assessment's configured duration and creates one unique invitation link per uploaded resume without skipping resumes due to unrelated ad-hoc tests.
  - **Recruiter submits for candidate:** Creates an in-progress token link and opens the timed assessment view.
  - **Candidate login credentials:** Creates/links a `candidate` user account with temporary password and portal invitation.

### US-5.3: Candidate Invitations List & Resend Email
- **As a** Recruiter, HR, or Account Manager
- **I want to** manage all created candidate invitations in a table and resend email invitations to pending candidates
- **So that** candidates receive their assessment links reliably.
- **Acceptance Criteria:**
  - Pending/in-progress rows display **Name**, **Email** (with inline email entry if placeholder), **Status**, **Email Status**, **Open Link** / **Copy Link**, and a **Resend Email** button (via SendGrid/SMTP).
  - For **submitted** candidates, **Email Status**, **Assessment Link**, and **Actions** are hidden (`—`) and server-side resend is blocked.

---

## Epic 6: Candidate Assessment Execution & Candidate Portal

### US-6.1: Timed Token-Based Candidate Assessment
- **As an** invited Candidate (or Recruiter submitting on behalf)
- **I want to** answer one question at a time with progress tracking, auto-saved answers, and a live countdown timer
- **So that** my responses are safely submitted when finished or when time expires.
- **Acceptance Criteria:**
  - Renders Previous / Next / Submit controls, progress bar, and countdown timer; auto-saves answers in `localStorage` and auto-submits at `0:00`.
  - Evaluates MCQ and subjective/communication responses, saves `candidate_evaluation_reports`, marks invitation `submitted`, creates a `recruiter_notifications` entry, and redirects to the report.

### US-6.2: Post-Submission Report & Candidate Portal
- **As a** Candidate
- **I want to** see my submission report with a **Dashboard** button and access my assigned assessments and reports in the Candidate Portal
- **So that** I can track my evaluation scores and pending tests.
- **Acceptance Criteria:**
  - Post-submission report displays total score, max score, job knowledge %, communication %, question feedback, and a **Dashboard** button (`dashboard` for recruiters/guests, `candidate-dashboard` for candidates, `admin-dashboard` for admins).
  - Logged-in candidates have **Dashboard**, **My Assessments**, and **My Evaluation Reports**.

---

## Epic 7: Evaluation Reports, Onboarding & Notifications

### US-7.1: Evaluation Report Review & Candidate Onboarding
- **As an** Admin, Account Manager, HR, or Recruiter
- **I want to** view consolidated evaluation reports with AI recommendations, score breakdowns, and onboarding toggles
- **So that** I can make and record hiring decisions.
- **Acceptance Criteria:**
  - Shows overall score, recommendation badge (`Strong Match`, `Potential Match`, `Needs Review`), progress bars (Job Match, Technical Score, Communication Score), strengths/skill gaps, previous employment verification, and question-by-question feedback.
  - Supports **Mark as onboarded / not onboarded** (`is_onboarded` reflected in the Team Hierarchy Matrix) and **Reset & Start New Assessment** for operational roles.

### US-7.2: Recruiter Notifications
- **As a** Recruiter, HR, or Account Manager
- **I want to** view invitation and candidate submission notifications and mark them as read
- **So that** I stay informed when candidates complete assessments.
- **Acceptance Criteria:**
  - Lists notifications from `recruiter_notifications` with read/unread badges, direct **View report** links when applicable, and **Mark all as read**.
