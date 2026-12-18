<<<<<<< HEAD
# Hirenza — AI Talent Assessment & Hiring Platform

**"Where Talent Meets Intelligence."** *(A PamTen Product)*

Hirenza is a role-based hiring intelligence application built with PHP 8, MySQL/MariaDB, PDO, semantic HTML/CSS, and vanilla JavaScript. This release applies the modernized Hirenza design system (`.hz-root.au` & `.hz-root.ap.v3`) consistently across **Authentication** and **all user roles** (`Account Manager`, `Recruiter`, `HR`, `Executive / Admin`, and `Candidate`), while preserving the exact functional workflows, validations, database schema, and role permissions.

---

## Updated Modules & UI Modernization

1. **Design System & Scoped Stylesheets (`css/`, `assets/`)**
   - `css/tokens.css`: Hirenza color tokens (`--hz-primary: #7659D9`, `--hz-deep-purple: #473582`), WCAG AA semantic/status badges, typography (`Open Sans`), radii, and layout variables.
   - `css/components.css`: Shared `.hz-btn`, `.hz-field`, `.hz-input`, `.hz-choice`, `.hz-card`, `.hz-badge`, `.hz-table`, `.hz-pagination`.
   - `css/auth.css` & `css/auth-animation.css`: Responsive split-screen auth layout with zero vertical scroll on standard laptop/desktop viewports (`1366x768`, `1920x1080`), tablet header mode, mobile layout, and pure CSS keyframe glow/ring animations.
   - `css/app-shell.css`, `css/app-v3.css`, `css/app-v3-extras.css`: Unified `.hz-root.ap.v3` shell across **all logged-in roles** (`.sb.sidebar` gradient sidebar with `#sidebarCollapseBtn` desktop collapse, `72px` tablet icon rail at `<= 1100px`, mobile top bar at `<= 720px`, `.hero3` banners, pastel `.kc3` / `.stats` / `.cards` metric tiles, `.sec3` / `.panel` rounded containers, `.hz-table` styling, modals, and notification bell popover).
   - `assets/`: Updated vector brand & UI assets (`hirenza-logo-color.svg`, `hirenza-logo-white.svg`, `hirenza-icon-color.svg`, `hirenza-icon-white.svg`, `hirenza-hiring-art.svg`).

2. **Authentication (`login`, `register`, `forgot`)**
   - Uses `.hz-root.au`, `css/auth-animation.css`, and vector SVG branding (`hirenza-logo-color.svg`, `hirenza-logo-white.svg`, `hirenza-hiring-art.svg`).
   - Preserves inline custom validation (`novalidate` + accessible error hints), error highlighting (`hz-input--error`), show/hide password toggles, Portal/Role selector (`Account Manager`, `HR`, `Recruiter`, `Candidate`), and 3-step OTP password reset.

3. **All-Role Workspace UI (`.hz-root.ap.v3`)**
   - **Account Manager** (`dashboard`, `role-templates`, `opportunities` / `source`, `reports`, `onboarding-feedback`, `notifications`): Unified `.v3` UI preserving exact workflow structure (`My dashboard` with `#notifBellBtn`, `Assigned Jobs & Status View` and `Assessed Candidates — Pending Recruiter Selection`; `Opportunities` with `+ New Opportunity` inside `Assigned Jobs` and 3-panel gated Upload JD / Role Template / Assign Jobs flow; `Role Templates` with directory search/filters, dimensions/skills inspection modals, and centered `#templateEditorModal`; `Evaluation Reports` checkbox selection + `Status` + `Feedback Status` icons; monthly `Onboarding Feedback` tracker; `Notifications`).
   - **Recruiter & HR** (`dashboard`, `match`, `submitted-resumes`, `generate`, `assessment`, `reports`, `notifications`, `tech`): Unified `.sb.sidebar` + `.hero3` + pastel KPI cards + `.v3` panels/tables for Assigned Jobs, Bulk Job-Candidate Match, Past Submitted Resumes, Assessment Configuration, Candidate Assessment links & Submit on Behalf, Evaluation Reports, and Notifications.
   - **Executive / Admin & HR Executive Suite** (`admin-dashboard`, `team-matrix`, `recruiters-list`, `yearly-performance`): Unified `.v3` Executive Dashboard, Team Matrix, Recruiters Directory cards, and Yearly/Weekly/Daily Performance views.
   - **Candidate** (`candidate-dashboard`, `candidate-assessments`, `candidate-reports`, standalone `candidate-assessment`, `public-report`): Unified `.v3` workspace, KPI cards, assessment tables, and modernized `.v3` tokenized assessment-taking and public report pages.

---

## Dependencies & Prerequisites

- **PHP**: 8.0+ with `pdo_mysql`, `mbstring`, `json`, `openssl`, `curl`, and `fileinfo` extensions enabled (tested with XAMPP PHP 8.x).
- **Database**: MySQL 8.0+ or MariaDB 10.4+.
- **Web Server**: Apache (`mod_rewrite` enabled for clean `.htaccess` routes) or Nginx.
- **No Node/npm runtime build required**: Frontend styles and SVG assets are static CSS/SVG and vanilla JS.

---

## Setup & Running Locally (XAMPP / Apache)

1. **Place the project files** into your web root (e.g., `C:\xampp\htdocs\talentAssessmentAI`).
2. **Create and initialize the database**:
   - Create database `talentAssessmentDB` in MySQL/MariaDB.
   - Import `mysql_schema.sql` (or `talentAssessmentDB.sql`), or ensure credentials match `config.php` (`DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`).
3. **Configure environment variables**:
   - Copy `.env.example` to `.env` and fill in your `SENDGRID_API_KEY` or SMTP credentials and optional `GROQ_API_KEY`.
4. **Enable `.htaccess` clean routes**:
   - Ensure Apache `AllowOverride All` is enabled for the document directory so `.htaccess` routes `/login`, `/register`, `/forgot`, `/dashboard`, `/role-templates`, `/opportunities`, `/reports`, `/onboarding-feedback`, `/notifications`, `/profile`, `/change-password` to `index.php`.
5. **Open in browser**:
   - Navigate to `http://localhost/talentAssessmentAI/login` (adjust base path if hosted at root `/` or another subfolder).
=======
# Introduction 
TODO: Give a short introduction of your project. Let this section explain the objectives or the motivation behind this project. 

# Getting Started
TODO: Guide users through getting your code up and running on their own system. In this section you can talk about:
1.	Installation process
2.	Software dependencies
3.	Latest releases
4.	API references

# Build and Test
TODO: Describe and show how to build your code and run the tests. 

# Contribute
TODO: Explain how other users and developers can contribute to make your code better. 

If you want to learn more about creating good readme files then refer the following [guidelines](https://docs.microsoft.com/en-us/azure/devops/repos/git/create-a-readme?view=azure-devops). You can also seek inspiration from the below readme files:
- [ASP.NET Core](https://github.com/aspnet/Home)
- [Visual Studio Code](https://github.com/Microsoft/vscode)
- [Chakra Core](https://github.com/Microsoft/ChakraCore)
>>>>>>> azure/main
