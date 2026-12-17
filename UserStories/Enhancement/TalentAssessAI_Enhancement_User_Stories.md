# TalentAssess AI — Enhancement User Stories & Phased Delivery Plan

**Document Date:** December 3, 2026  
**Scope:** Staffing Team Enhancement Feedback (Modules 1–10) & Phased Prioritization Roadmap

---

## Prioritization & Phased Delivery Roadmap

### Phase 1: Quick Wins, Core Staffing Data & Interview Tracking (High Impact / Low Integration Risk)
- **Modules Covered:** Module 1 (Upload JD), Module 2 (Dimensions & Skills), Module 7 (Multi-Select Question Types), Modules 9 & 10 (Interview Scheduling, Status Progression & Offer Outcome).
- **Why Phase 1:** Zero external telephony/WhatsApp/media-storage dependencies; immediately aligns the platform with client-specific hiring (Dexcom, Kforce, IBM, PamTen, etc.), adds the 10 domain templates, fixes multi-type assessment generation, and closes the post-assessment interview-to-onboarding loop.

### Phase 2: Candidate Repository, Smart Sourcing, Fit Scoring & Proctoring (Medium-High Complexity)
- **Modules Covered:** Module 3 (Automated DB Search, Bulk Screening Comparison, LinkedIn PDF Ingestion), Module 4 (Centralised Candidate DB, Deduplication, Resume Versioning & Editing), Module 5.1 (Multi-Parameter Fit Scoring), Module 8 (Tab-Switch Detection & Consented Screen Recording).
- **Why Phase 2:** Establishes the reusable candidate repository and comparative screening engine, upgrades match scoring into 5 dimensions, and adds browser-based proctoring + video storage on evaluation reports.

### Phase 3: Omnichannel Messaging, In-App Telephony & AI Voice Evaluation (External Provider Integrations)
- **Modules Covered:** Module 5.2 (In-App "Call Candidate" & Two-Way Recruiter Contact), Module 5.3 (Consented Call Recording & AI Voice Evaluation), Module 6 (Email & WhatsApp Integration, Automated Reminders & Communication History).
- **Why Phase 3:** Requires third-party vendor setup (VoIP/telephony provider, WhatsApp Business API, speech-to-text/audio AI pipeline, and legal/compliance sign-off on voice recording consent).

---

## Module 1: Upload JD

### US-1.1: Client Name & Dynamic Organization Dropdown *(Phase 1 — P0)*
- **As a** Recruiter, HR, or Account Manager
- **I want to** capture a **Client Name** and select from an **Organization Name** dropdown populated with active clients (defaulting to a text field with `"Pamten"` when no clients exist)
- **So that** job descriptions and downstream interview workflows are accurately tied to the hiring client.
- **Acceptance Criteria:**
  - Add a **Client Name** field on the Upload JD screen.
  - Seed/support active clients: `Dexcom`, `Kforce`, `Gemini Shippers`, `IBM`, `Health Equity`, and `PamTen`.
  - When at least one client exists in the system, **Organization Name** renders as a dropdown list of active clients.
  - When no clients exist, **Organization Name** renders as a text input with `"Pamten"` as the default value.

### US-1.2: AI JD Analysis & Structured Skill Extraction *(Phase 1 — P0)*
- **As a** Recruiter
- **I want** the AI to automatically analyze an uploaded JD and present structured requirements immediately
- **So that** I can confirm mandatory vs. preferred qualifications before screening candidates.
- **Acceptance Criteria:**
  - Upon JD upload or text submission, automatically extract and display:
    - Mandatory skills
    - Preferred / good-to-have skills
    - Short summary of what the client is looking for
    - Key responsibilities
    - Experience requirements and other critical qualifications
  - Extracted fields are persisted with the JD record for reuse in Dimensions & Skills and Job–Candidate Match.

---

## Module 2: Dimensions & Skills

### US-2.1: Additional Role Logistics Fields (CTC, Notice Period, Location, Shift Timings) *(Phase 1 — P0)*
- **As a** Recruiter
- **I want to** specify **CTC**, **Notice Period**, **Location**, and **Shift Timings** in Dimensions & Skills
- **So that** candidate sourcing and screening account for logistical fit alongside technical skills.
- **Acceptance Criteria:**
  - Add input fields for `CTC`, `Notice Period`, `Location`, and `Shift Timings` on the Dimensions & Skills configuration.
  - Persist values with the JD/matrix so they can be referenced in candidate matching and screening.

### US-2.2: Domain Role Templates with Search & Filter *(Phase 1 — P0)*
- **As a** Recruiter, HR, or Account Manager
- **I want to** search and filter ready-made domain role templates and select from 10 staffing-specific templates
- **So that** I can spin up standardized competency matrices quickly across IT, Healthcare, Finance, and Logistics roles.
- **Acceptance Criteria:**
  - Add a search box and filter control on the Role Templates list/popup.
  - Include the following 10 initial ready-made templates with their core skills:
    - **AI Engineer:** Agentic AI, Shipping, Context Management
    - **Clinical Data Analyst:** Clinical Data Analysis, Cloud and Data Visualization, Veeva
    - **Business Systems Analyst – GCP Cloud:** GCP, Requirements Gathering, User Stories, SQL/Data Analysis
    - **Salesforce Service Cloud Lead:** Salesforce Development, Service Cloud, CTI Integration, Omni Channel, Case Management
    - **Enterprise Architect:** Enterprise Architecture, Business Architecture, Stakeholder Management, TOGAF, Procurement/Manufacturing Domain
    - **Logistics Support Specialist:** Supply Chain Management, Ocean Freight, Air Freight, Export Documentation, Import Documentation
    - **Accounts Payable:** Accountant, Accounts Payable, Invoice, Ocean Freight Payments, TMS
    - **Sourcing Specialist:** US IT Recruitment, Visa Terms, Job Portals
    - **System Administrator:** Office 365, Windows OS Troubleshooting, Basic Networking
    - **US IT Resource Marketing Executive:** Bench Sales Experience, Visa Terms, US Tax Terms, Job Portals

---

## Module 3: Candidate Sourcing & Screening

### US-3.1: Automated Candidate Database Scan on JD Upload *(Phase 2 — P1)*
- **As a** Recruiter
- **I want** the AI to automatically scan the existing candidate database when a JD is uploaded and surface matching candidates
- **So that** I can reuse previously sourced talent and avoid duplicate sourcing effort.
- **Acceptance Criteria:**
  - Automatically match existing database candidates against the JD using skills, experience, location, and configured parameters.
  - Display each matched candidate's match percentage and clearly highlight that they already exist in the database.
  - Allow one-click shortlisting/linking of matched database candidates to the current JD.

### US-3.2: Bulk Resume Screening & Comparative Ranking *(Phase 2 — P1)*
- **As a** Recruiter
- **I want to** upload multiple resumes against a single JD and view an AI-ranked comparative summary
- **So that** I can quickly shortlist top candidates based on objective skill alignment.
- **Acceptance Criteria:**
  - Support uploading multiple resumes in one batch against a single JD.
  - AI screens and ranks all uploaded resumes with individual match scores, matching skills, missing skills, and skill gaps.
  - Provide a side-by-side comparative view of shortlisted candidates.

### US-3.3: LinkedIn Profile Document/PDF Ingestion *(Phase 2 — P1)*
- **As a** Recruiter
- **I want to** upload a candidate's exported LinkedIn profile document/PDF while keeping the LinkedIn URL as a reference field
- **So that** restricted LinkedIn profile data can still be parsed into the candidate database and matched to JDs.
- **Acceptance Criteria:**
  - Provide a LinkedIn Profile PDF/document upload option alongside an optional LinkedIn URL reference field (without attempting automated URL scraping).
  - AI extracts work history, skills, certifications, and summary from the uploaded profile, maps it into the candidate database, and makes it available for JD matching and evaluation.

---

## Module 4: Candidate Database Management

### US-4.1: Centralised Searchable Candidate Database & Evaluation History *(Phase 2 — P1)*
- **As a** Recruiter, HR, or Account Manager
- **I want** a centralised database of all sourced, screened, and evaluated candidates with full evaluation history
- **So that** I can search talent across past requirements and retrieve prior assessment results.
- **Acceptance Criteria:**
  - Searchable candidate directory supporting filters for skills, experience, location, and other profile parameters.
  - Each candidate profile displays historical JD matches, assessment results, and evaluation reports.
  - Recruiters can retrieve and assign previously evaluated candidates to new JDs.

### US-4.2: Duplicate Candidate Profile Detection *(Phase 2 — P1)*
- **As a** Recruiter
- **I want** the system to detect and alert me to duplicate candidate profiles
- **So that** the database stays clean and recruiters do not create conflicting records for the same person.
- **Acceptance Criteria:**
  - Detect potential duplicates (e.g., matching email, phone, or name + LinkedIn/resume fingerprint) on resume/profile upload.
  - Highlight duplicate matches and allow linking/updating the existing record instead of creating a duplicate.

### US-4.3: Resume Versioning & Candidate Profile Editing *(Phase 2 — P1)*
- **As a** Recruiter
- **I want to** upload a revised resume and edit a candidate's project details, technical skills, experience, and certifications
- **So that** the candidate profile always reflects their latest verified information.
- **Acceptance Criteria:**
  - Allow uploading a newer resume version against an existing candidate profile while retaining version history and marking the newest upload as active.
  - Provide editable fields for project details, technical skills, experience, certifications, and contact info, always displaying the latest version in matching and reports.

---

## Module 5: Job–Candidate Match & Candidate Fit Analysis

### US-5.1: Multi-Parameter Candidate Fit Scoring *(Phase 2 — P1)*
- **As a** Recruiter
- **I want to** see multi-parameter fit scores instead of a single overall match score
- **So that** I can evaluate candidate suitability across technical, communication, behavioral, and experience dimensions.
- **Acceptance Criteria:**
  - Display individual scores for:
    - Technical Skills
    - Communication Skills
    - Behavioral Skills
    - Experience Relevance
    - Role Fit
  - Display an overall candidate score along with **Key Strengths** and **Areas of Improvement**.

### US-5.2: In-App "Call Candidate" Telephony & Recruiter Contact Options *(Phase 3 — P2)*
- **As a** Recruiter
- **I want to** call candidates directly inside the platform via a telephony integration and let candidates contact me back by mobile or email
- **So that** all screening calls happen without switching applications and call history is logged automatically.
- **Acceptance Criteria:**
  - Provide a **"Call Candidate"** button that initiates an in-app VoIP call through the configured telephony provider (not an external `tel:` dialer launch).
  - Automatically log call timestamps, duration, and status in the candidate's profile history.
  - Provide recruiter contact details/options so candidates can reach back out via mobile or email.

### US-5.3: Consented AI Voice-Based Screening Call Evaluation *(Phase 3 — P2)*
- **As a** Recruiter
- **I want** the AI to analyze recorded recruiter–candidate screening calls (with candidate consent) and score the candidate
- **So that** screening calls produce structured, objective evaluation notes automatically.
- **Acceptance Criteria:**
  - Require explicit candidate consent and provide clear recording start/stop controls before recording a screening call.
  - AI transcribes/analyzes candidate responses for technical knowledge and communication effectiveness.
  - Generates a structured evaluation summary and overall score aligned with the defined role parameters and saves it to the candidate profile.

---

## Module 6: Candidate Communication

### US-6.1: Integrated Email & WhatsApp Messaging with Communication History *(Phase 3 — P2)*
- **As a** Recruiter
- **I want to** send assessment invitations, automated reminders, interview schedules/updates, and follow-ups via both Email and WhatsApp inside the platform
- **So that** candidate outreach is faster and every interaction is tracked in one timeline.
- **Acceptance Criteria:**
  - Support sending messages through integrated Email and WhatsApp channels for:
    - Assessment invitations
    - Automated assessment reminders
    - Interview schedules and status updates
    - Follow-up messages
  - Log all sent/delivered Email and WhatsApp messages in a unified communication history tab on each candidate profile.

---

## Module 7: Assessment Generation Controls

### US-7.1: Multi-Select Question Type Control *(Phase 1 — P0)*
- **As a** Recruiter, HR, or Account Manager
- **I want** the **Question Type** control to support multi-select instead of single-select
- **So that** I can combine multiple question formats (e.g., MCQ + Short Answer + Scenario/Coding) within a single assessment.
- **Acceptance Criteria:**
  - Replace the single-select Question Type dropdown on Assessment Configuration with a multi-select control.
  - Validate that at least one question type is selected.
  - Generate assessment questions distributed across all chosen question types and persist the selected types with the assessment.

---

## Module 8: Candidate Assessment (Proctoring)

### US-8.1: Multiple-Tab Restriction & Tab-Switch Flagging *(Phase 2 — P1)*
- **As a** Recruiter
- **I want** candidates restricted from switching or opening multiple browser tabs during an assessment, with violations flagged in the evaluation report
- **So that** assessment integrity is maintained.
- **Acceptance Criteria:**
  - Monitor `visibilitychange` / window focus and multi-tab activity during active candidate assessments.
  - Warn the candidate immediately on tab switch/blur and record violation timestamps and total switch count.
  - Display a tab-switch integrity flag and count on the Recruiter Evaluation Report.

### US-8.2: Consented Screen Recording & Report Playback *(Phase 2 — P1)*
- **As a** Recruiter
- **I want** the candidate's screen recorded from assessment start until submission (with prior consent) and saved on the evaluation report
- **So that** I can review proctoring recordings directly when evaluating a candidate.
- **Acceptance Criteria:**
  - Prompt for explicit candidate consent and screen-share permission before starting the assessment timer/questions.
  - Record screen stream continuously from assessment start until submission (or timer expiry) and upload securely.
  - Attach the saved recording to the candidate's Evaluation Report with an embedded playback viewer for authorized recruiters/managers.

---

## Modules 9 & 10: Evaluation Report, Interview Scheduling & Status Progression

### US-9.1: Client-Aware Action ("Mark Onboarded" vs. "Schedule Interview") *(Phase 1 — P0)*
- **As a** Recruiter
- **I want** the Evaluation Report to show **"Schedule Interview"** instead of **"Mark Onboarded"** whenever the organization is anything other than Pamten
- **So that** external client placements follow the multi-stage client interview pipeline before onboarding.
- **Acceptance Criteria:**
  - When Organization is `Pamten` / `PamTen` (internal), retain the existing onboarding workflow.
  - When Organization is any other client (e.g., Dexcom, Kforce, Gemini Shippers, IBM, Health Equity), replace the **"Mark Onboarded"** section on the Evaluation Report with **"Schedule Interview"**.

### US-9.2: Multi-Level Interview Scheduling, Progress Tracking & Offer Outcome *(Phase 1 — P0)*
- **As a** Recruiter
- **I want to** schedule and update `L1`, `L2`, and `L3` interview rounds, unlock **"Mark Onboarded"** after `L2 Select`, and record the Offer outcome after `L3 Select`
- **So that** I can track every candidate from evaluation through final client offer and onboarding.
- **Acceptance Criteria:**
  - Clicking **Schedule Interview** allows adding/updating interview rounds (`L1`, `L2`, `L3`), each with **Date**, **Time**, and **Status**.
  - Display a visual progress tracker across all interview levels (`L1` → `L2` → `L3` → `Offer` → `Onboarded`).
  - **"Mark Onboarded"** remains hidden/locked until **L2** reaches `Selected` (`L2 Select`).
  - Once **L3** reaches `Selected` (`L3 Select`), present the Offer outcome selector (**Offer Accepted** / **Offer Declined**) and reflect the selected outcome in the interview progress view.

### US-10.1: Standardized Interview & Offer Status Lists *(Phase 1 — P0)*
- **As a** Recruiter
- **I want** each interview level and post-L3 offer stage to enforce its approved status options
- **So that** pipeline reporting is consistent across the staffing team.
- **Acceptance Criteria:**
  - **L1 Statuses:** `Scheduled`, `Selected / Proceed to Next Level`, `Rejected`, `On Hold`, `Cancelled`, `Rescheduled`
  - **L2 Statuses:** `Scheduled`, `Selected`, `Rejected`, `On Hold`, `Rescheduled`, `Cancelled`
  - **L3 Statuses:** `Scheduled`, `Selected`, `Rejected`, `On Hold`
  - **Offer Statuses (available after L3 `Selected`):** `Offer Accepted`, `Offer Declined`
