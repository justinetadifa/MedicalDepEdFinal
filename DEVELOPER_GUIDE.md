# DepEd Regional Office I Employee Health Portal — Developer Guide

This guide documents the architecture, data flow, security boundaries, local setup, deployment requirements, and maintenance guidelines for the DepEd RO I Employee Health Portal (`deped-medical-v2`).

All technical descriptions below reflect the current implementation in this repository. Unfinished or pending institutional items are identified explicitly in [Pending Institutional Items and Maintainability Notes](#13-pending-institutional-items-and-maintainability-notes).

---

## 1. System Architecture

The application is a server-rendered PHP 8 web portal backed by MariaDB/MySQL, private out-of-webroot file storage, and a separate local Python HTTP service for document OCR.

```text
Browser (Desktop / Mobile)
   |  HTTPS / HTTP (strict CSP, HttpOnly Lax session cookie, CSRF token)
   v
Apache -> public/index.php (Front Controller)
   |-- Unauthenticated requests --> app/signin.php + app/screens/login.php
   |-- Authenticated POST writes -> app/actions.php (workspace/role allowlist)
   |-- Authenticated GET pages ---> app/view.php -> app/screens/*.php
   |-- Printable PDF views -------> app/screens/print.php (browser Print / Save as PDF)
   |-- File streaming ------------> app/scans.php (deliver_scan, deliver_avatar)
   |
   +---> MariaDB / MySQL (18 InnoDB tables, utf8mb4, native PDO prepared statements)
   +---> Private Storage Directory (outside Apache DOCUMENT_ROOT: AES-256-GCM scans/previews, avatars)
   +---> Authenticated TLS SMTP Relay (app/mailer.php: 6-digit OTP + privacy-safe clinic notifications)
   +---> Local Python OCR Service (http://127.0.0.1:8765 via PHP cURL + optional X-OCR-Secret)
            |-- GET  /health
            |-- POST /extract          (ocr/server.py — lab reports, ECG, X-Ray)
            +-- POST /extract-bp-sheet (ocr/bp_sheet.py — multi-office Daily BP Rounds sheets)
```

### Core Architectural Properties

- **Single Front Controller (`public/index.php`)**: Every web request enters through `public/index.php?page=<route>`. Network guards, HTTP security headers, session startup, CSRF verification, workspace allowlists, and record ownership checks run centrally before any screen renders or file streams.
- **No Framework or External Frontend Dependencies**: The portal uses native PHP 8 + PDO, vanilla ES6 JavaScript (`public/assets/app.js`), custom CSS, and locally hosted `DM Sans` webfonts. There is no Composer vendor tree or Node build pipeline.
- **Strict Content Security Policy (CSP)**: `public/index.php` sends `Content-Security-Policy: default-src 'self'; img-src 'self' blob:; media-src 'self' blob:; frame-ancestors 'none'; base-uri 'none'; form-action 'self'; object-src 'none'`. Inline `<script>` tags, inline `style="..."` attributes, and external CDNs are intentionally prohibited.
- **Decoupled OCR Process**: Python OCR runs out-of-process over loopback HTTP (`127.0.0.1:8765`). If Python is offline or times out, PHP gracefully saves the scan as a pending manual-review draft so clinic operations continue uninterrupted.
- **Upstream Attribution**: `app/Database.php` and `app/security.php` adapt MIT-licensed database and CSRF primitives from `Ahmed-Al-Aini/Hospital-Management-System` (details and license preserved in `reference/UPSTREAM.md` and `reference/UPSTREAM-LICENSE.txt`). Local fonts include `public/assets/dm-sans-OFL.txt`.

---

## 2. Project Directory Structure

```text
deped-medical-v2/
|-- .htaccess                      # Denies web access to internal folders & dotfiles
|-- DEVELOPER_GUIDE.md             # This technical handover document
|-- README.md                      # Quickstart guide and legacy import mapping
|-- DEPLOY.md                      # Phone tunnel preview and Docker/Railway instructions
|-- Dockerfile / docker-compose.yml# Container build bundling Apache/PHP 8.2 + Python RapidOCR
|-- public/                        # Apache DocumentRoot (only public-facing directory)
|   |-- index.php                  # Front controller, RBAC allowlists, loaders, CSV exports
|   +-- assets/
|       |-- app.js                 # All client-side controllers (camera, uploads, viewers, pickers)
|       |-- app.css                # Main workspace stylesheet
|       |-- auth.css               # Landing, sign-in, OTP, and welcome screen styles
|       |-- dashboard.css          # Clinic & employee dashboard and SVG chart styles
|       |-- print.css              # Print / Save as PDF styles for F010, F023, and lab printouts
|       +-- font.css / *.woff2     # Local DM Sans fonts and license (dm-sans-OFL.txt)
|-- app/                           # Private PHP backend modules (blocked from HTTP via .htaccess)
|   |-- config.php                 # Environment-aware default configuration
|   |-- config.local.example.php   # Template for machine-local overrides (config.local.php)
|   |-- config.production.example.php # Hardened production configuration template
|   |-- Database.php               # Request-scoped PDO singleton
|   |-- security.php               # CSRF token checks, sign_in(), session expiry, escaping, PRG
|   |-- auth.php                   # Roles, workspaces, 6-digit OTP, persistent DB lockouts, temp PWs
|   |-- mailer.php                 # Native TLS SMTP client (STARTTLS/SMTPS) & privacy-safe alerts
|   |-- crypto.php                 # Transparent AES-256-GCM encryption at rest (DEPDENC1 envelope)
|   |-- signin.php                 # Unauthenticated sign-in and OTP controller
|   |-- actions.php                # Central authenticated POST action dispatcher
|   |-- records.php                # PDO helpers, division grouping, report review, RA 10173 audits
|   |-- audit.php                  # ICT security/audit queries, lockout unlock, employee access log
|   |-- scans.php                  # Private encrypted file storage, MIME checks, OCR bridge, avatars
|   |-- clinical.php               # APE storage, SOAP visits, CSV exports, medical history
|   |-- clinical_policy.php        # Versioned clinical policy registry (sign-off governance)
|   |-- clinical_flags.php         # Server-side traceable reference-range findings evaluator
|   |-- consultations.php          # Employee check-ins, triage queue, internal-note separation
|   |-- followups.php              # Clinic follow-up & preventive recall queue aggregator
|   |-- bp_rounds.php              # Daily BP Rounds matching, review workflow, vital commits
|   |-- ecg_view.php               # Digital ECG metrics, companion summary, waveform renderer
|   |-- xray_view.php              # Chest X-Ray parser, anatomical summary, lightbox markup
|   |-- swiss_widgets.php          # CSP-compliant inline SVG chart renderers
|   |-- ui.php                     # Shared HTML form/table helpers, SVG icons, scan stage UI
|   |-- view.php                   # Shared authenticated HTML shell and navigation chrome
|   +-- screens/                   # Page-level view templates rendered by view.php / print.php
|-- ocr/                           # Local Python OCR service (blocked from HTTP via .htaccess)
|   |-- server.py                  # HTTP daemon (/health, /extract, /extract-bp-sheet)
|   |-- bp_sheet.py                # Daily BP Rounds multi-office sheet parser
|   |-- test_server.py             # Python unit tests for OCR parsing rules
|   +-- requirements*.txt          # Python package dependencies
|-- database/                      # MariaDB/MySQL schema, migrations, and practice seed
|   |-- install.sql                # Complete fresh-install schema (18 InnoDB tables)
|   |-- migrations/                # Versioned SQL migrations tracked by schema_migrations
|   |   |-- 001_security_hardening.sql # session_version, login_attempts, access_audit_log, mail_outbox_log
|   |   +-- 002_privacy_consent.sql    # accounts.privacy_consent_at & privacy_consent_version (RA 10173)
|   |-- upgrade-employee-chart.sql # Additive migration for report types, panels, remarks
|   |-- upgrade-next-phase.sql     # Additive migration for consultations & review_reasons
|   |-- upgrade-consult-intake.sql # Additive migration for structured health history & diagnosis
|   |-- upgrade-bp-rounds.sql      # Additive migration for bp_rounds* and vital_readings
|   |-- import-v1.sql              # Legacy v1 database migration helper
|   +-- demo.sql                   # Fictional practice roster and accounts (dev/demo only)
|-- docker/                        # Container Apache vhost, startup script, DB bootstrapper
|-- tools/                         # CLI provisioning, migrations, security audit, backups, tests
|-- evaluation/                    # Fictional OCR evaluation corpus and answer key
|-- samples/                       # Bundled fictional lab report PDF & PNG for practice mode
+-- reference/                     # Pinned MIT upstream repository archive and license files
```

---

## 3. Responsibilities of Important Files

### Core Backend Modules (`app/` and `public/`)

| File | Responsibility |
|---|---|
| `public/index.php` | Entry point: enforces loopback guard (`ALLOW_REMOTE`), security headers/CSP, session settings, server-side idle/absolute expiration, `session_version` verification, CSRF validation, workspace route allowlists, file ownership checks, RA 10173 read-access audits, page query loading, CSV exports, and view routing. |
| `app/config.php` | Loads database, storage, encryption, session timeout, OCR URL/secret, domain, SMTP mail, and timezone settings from environment variables with local XAMPP fallbacks. Overridden by git-ignored `app/config.local.php`. |
| `app/Database.php` | Singleton PDO connector using `utf8mb4`, `ERRMODE_EXCEPTION`, associative fetches, and native prepared statements (`ATTR_EMULATE_PREPARES => false`). |
| `app/security.php` | Generates/validates CSRF tokens (`check_csrf()`), rotates session IDs and pins `session_version`/timestamps on login (`sign_in()`), checks idle/absolute expiration (`session_expiry_reason()`), hashes client IPs, escapes HTML (`h()`), parses input (`post()`, `query()`), and issues HTTP 303 PRG redirects. |
| `app/auth.php` | Role definitions, 21 official DepEd RO I offices, employment classification parsers, workspace switcher logic, 6-digit email OTP issuance/verification, password complexity validation, unique CSPRNG temporary password generation (`generate_temp_password()`), `session_version` revocation, and persistent MariaDB login lockout (`login_attempts`). |
| `app/mailer.php` | Zero-dependency RFC-compliant TLS SMTP client (`STARTTLS`/`SMTPS`/plain relay with CRLF header sanitization and RFC 5321 dot-stuffing), `mail_outbox_log` metadata ledger, and RA 10173 privacy-safe outbound notifications (`report_approved`, `clinic_reply`). |
| `app/crypto.php` | Transparent AES-256-GCM encryption at rest (`DEPDENC1` binary envelope) with automatic key management outside web root (`.storage.key` or `STORAGE_ENCRYPTION_KEY`), atomic writes, and legacy plaintext read compatibility. |
| `app/signin.php` | Handles unauthenticated `signin`, `send_code`, and `verify_code` actions; explicitly blocks legacy `register_*` self-registration attempts. |
| `app/actions.php` | Handles all authenticated POST mutations behind a strict per-workspace action allowlist (including `revoke_other_sessions` and `notify_employee_*` hooks). Pins personnel mutations to `$ownId` so posted `employee_id` values cannot target another employee. |
| `app/audit.php` | Metadata-only RA 10173 audit queries, active brute-force lockout detection & unlock (`ict_unlock_login_attempts`), outbound mail ledger queries, and employee-scoped record access transparency (`employee_record_access_log`). |
| `app/scans.php` | Enforces private storage outside `DOCUMENT_ROOT`, validates uploads (8 MB max, `finfo` real MIME, pixel bounds), hashes plaintext before AES-256-GCM encryption, implements multipart and base64 fallback staging, calls Python `POST /extract` (with optional `X-OCR-Secret`), decrypts and streams scans/previews, and crops/re-encodes avatars via GD. |
| `app/records.php` | Parameterized PDO helpers (`execute`, `rows`, `row`), mutation audit logger (`record_event`), RA 10173 read/stream audit logger (`record_access_audit`), DepEd RO I division grouping, lab panel inference, transactional report creation/approval with optimistic locking (`edit_version`), and numeric lab trend calculations. |
| `app/clinical.php` | Form validators, transactional APE profile/assessment upsert (`store_ape`), transactional official SOAP visit recording (`save_visit`) with doctor-only consultation linking, formula-safe CSV export (`deliver_csv`), and Past Medical History aggregation. |
| `app/clinical_policy.php` | Registry of versioned clinical evaluation policies. Only clinician-confirmed printed lab ranges are `approved`; BP, BMI, fallback lab ranges, and symptom escalation rules remain `pending_clinic_signoff`. |
| `app/clinical_flags.php` | Evaluates approved lab results and clinician-recorded vitals into traceable findings (`within_range`, `above_range`, `below_range`, `needs_clinician_review`), keeping printed lab flags, range comparisons, and urgency strictly separate. |
| `app/consultations.php` | APE-prefilled employee consultation intake, server-side validation, idempotent creation, clinic urgency-sorted triage queue, SQL-layer internal-note separation (`is_internal_note = 0`), role-enforced triage actions, and SOAP visit prefill. |
| `app/followups.php` | Clinic-only aggregator for overdue/due-soon/upcoming visit and consultation follow-ups plus 90-day preventive recalls (elevated BP ≥ 140/90 mmHg and approved out-of-range labs), with automatic clearing on newer clinic visits or normal BP readings. |
| `app/bp_rounds.php` | Office alias resolution, hierarchical employee matching (exact ID -> conflict check -> office-scoped name match), Python `/extract-bp-sheet` bridge, duplicate-scan and same-day repeat detection, draft editing with review reopen-on-edit, and atomic commit to `vital_readings`. |
| `app/ui.php` & `app/view.php` | Shared HTML shell, navigation menus, icon helper, mobile lab grouping, scan progress overlay markup, and standardized HTTP error pages (`problem()`). |

### Screen Templates (`app/screens/`)

| Template | Routes Served |
|---|---|
| `login.php` / `login-art.php` | `login`, `verify`, `welcome`, `setup`, `problem` |
| `home.php` | `clinic` (Clinic dashboard), `accounts` (ICT directory), `health` (Employee dashboard) |
| `labs.php` | `reports` (Division queue / employee list), `intake` (Upload & camera), `review` (Side-by-side clinic review), `report` (Report details & paper receipt) |
| `bp-rounds.php` | `bp_rounds` (BP sheet capture deck), `bp_round` (Split division review workspace) |
| `diagnostics.php` | `diagnostics` (Laboratory, ECG, X-Ray, and Treatment hub) |
| `chart.php` / `chart-heading.php` | `chart` (Clinic employee chart: lab results and treatment/BP history) |
| `history.php` | `history` (Longitudinal Past Medical History timeline and APE archive) |
| `ape.php` | `ape` (Clinic annual APE roster), `profile` (Employee/clinic APE form & clinician assessment) |
| `visits.php` | `visit_new`, `visits`, `visit`, `employees`, `summary` |
| `consults.php` / `consult-request-form.php` | `consults`, `consult`, `consult_new`, `checkin` |
| `followups.php` | `followups` (Clinic follow-up & preventive recall queue + CSV export link) |
| `audit.php` | `audit` (ICT Security & RA 10173 Audit Console: lockouts, access trail, mail ledger) |
| `security.php` | `security` (Account & settings: profile photo, Light/Dark/System theme, Dynamic Type font scale, High-Contrast mode, Okabe-Ito Colorblind-Safe indicators, password, workspace switcher, device session revocation, and employee RA 10173 access log) |
| `print.php` | `print_result`, `print_visit` (F023), `print_register` (F010), `print_ape` (APE Profile & Assessment) |

### Python OCR & Client Assets

| File | Responsibility |
|---|---|
| `ocr/server.py` | Threaded local HTTP daemon (`127.0.0.1:8765`) with optional shared-secret authentication (`--secret` / `OCR_SHARED_SECRET` checked via `hmac.compare_digest` on `X-OCR-Secret`) and bounded concurrency (`--max-workers 4`, HTTP 503 when saturated). Reads digital PDF text first, falls back to image OCR (`auto`: PaddleOCR -> RapidOCR -> Tesseract), detects paired SI/conventional chemistry tables, side-by-side urinalysis panels, imaging/ECG headers, ambiguous dates, and non-clinical receipts. |
| `ocr/bp_sheet.py` | Extracts positioned text tokens (PDF coordinates first, RapidOCR fallback), clusters horizontal rows, detects combined (`118/76`) vs. split Systolic/Diastolic columns, segments multi-office pages, leaves unclear digits blank (`None`), and rejects blurry or unrelated uploads. |
| `public/assets/app.js` | Manages camera media tracks, shot preview/retake, multi-file XHR upload queue with automatic base64 fallback, double-submit locks, scan progress overlay, consultation conditional forms, ECG waveform canvas, radiology lightbox, BP round editor/employee picker, clinic `Ctrl+K` quick-jump, unsaved-form guard, and print triggers. |

---

## 4. PHP-to-Python OCR Communication

PHP (`app/scans.php` and `app/bp_rounds.php`) communicates with `ocr/server.py` over local HTTP using `cURL` with `CURLOPT_CONNECTTIMEOUT => 2`, `CURLOPT_TIMEOUT => 60`, `CURLOPT_FOLLOWLOCATION => false`, and `CURLOPT_NOPROXY => '127.0.0.1,localhost,::1'` (preventing corporate/system proxies from intercepting loopback traffic).

### Endpoints

| Method & Path | Caller | Request Body & Headers | Response Contract |
|---|---|---|---|
| `GET /health` | Manual / startup checks | None | HTTP 200 JSON: `{"status": "ready", "image_engine": "...", "active_image_engine": "...", "auth_required": bool, "max_concurrent": int}` |
| `POST /extract` | `read_scan()` in `app/scans.php` | Raw PDF/JPG/PNG bytes (<= 8 MB); headers `Content-Type: <mime>`, `X-Document-Type: laboratory\|ecg\|xray\|other`, and `X-OCR-Secret` (when configured) | HTTP 200 JSON: `fields`, `results[]` (with `review_reasons[]`), `warnings[]`, `engine`, `document_check` (`recognized` \| `manual_review` \| `attachment_review` \| `wrong_document`), optional `preview_png` (base64 PNG of PDF page 1, <= 2 MB). |
| `POST /extract-bp-sheet` | `read_bp_sheet_scan()` in `app/bp_rounds.php` | Raw PDF/JPG/PNG bytes (<= 8 MB); headers `Content-Type: <mime>` and `X-OCR-Secret` (when configured) | HTTP 200 JSON: `document_check`, `ocr_status` (`parsed` \| `manual_draft` \| `partial`), `engine`, `sheet_date`, `divisions[]` (each containing `heading` and positioned `rows[]` with `page_num`, `y_pos`, `raw_name`, `raw_employee_no`, `systolic`, `diastolic`, `pulse`, `measured_time`, `unclear_digits`), `warnings[]`, optional `preview_png`. |

### Error & Fallback Handling

- **HTTP 422 with `retry: true`** (blurry, blank, corrupted, encrypted PDF, or > 5 PDF pages): PHP throws `RuntimeException`, deletes the staged file from private storage, and prompts the user to retake or split the file.
- **`document_check: "wrong_document"`** (e.g., payment receipt uploaded as lab report, or non-BP sheet uploaded to Daily BP Rounds): PHP deletes the staged file and rejects intake with a clear error message.
- **Connection refused, cURL disabled, or 60-second timeout**: PHP does **not** fail the upload. Instead, it retains the staged scan in private storage and opens an editable `manual_review` / `manual_draft` record beside the original file, allowing clinic staff to transcribe values or click **Retry OCR** once the Python service is running.
- **PDF Preview Caching**: When Python returns `preview_png` for a PDF, PHP verifies the PNG magic header (`\x89PNG\r\n\x1a\n`) and writes `<storage_key>.preview.png` beside the original PDF for fast inline viewing on review screens.

---

## 5. Database Relationships

Schema source of truth: `database/install.sql` (18 InnoDB tables, `utf8mb4_unicode_ci`). Versioned post-install migrations live in `database/migrations/` and are applied via `php tools/migrate.php`.

### Core Entity Map

- **`employees` (master roster)**: Central person record referenced by `accounts`, `ape_profiles`, `reports`, `visits`, `consultations`, `vital_readings`, and `bp_round_rows`.
- **`accounts` -> `employees` (1:0..1 via `UNIQUE(employee_id)`)**: Provisioned login accounts (`personnel`, `nurse`, `doctor`, `ict`). Linking a staff account to an employee row enables the Staff <-> My Health workspace switcher.
- **`login_codes` -> `accounts` (1:1, `ON DELETE CASCADE`)**: Stores active bcrypt/argon2 hashed 6-digit OTPs, request timestamp (resend cooldown), 5-minute expiration, and failed attempt counter (max 5).
- **`ape_profiles` -> `employees` (N:1, composite PK `(employee_id, ape_year)`)**: Stores one APE record per employee per cycle year; `assessed_by` references `accounts.id`.
- **`reports` -> `employees` (N:1)** & **`report_results` -> `reports` (N:1, `ON DELETE CASCADE`)**:
  - `UNIQUE(employee_id, source_hash)` enforces per-employee SHA-256 duplicate file detection at both application and database layers.
  - `edit_version` enforces optimistic concurrency control during clinic review.
  - `submitted_by`, `reviewed_by`, `received_by`, and `interpretation_by` reference `accounts.id`.
- **`visits` -> `employees` (N:1)**: Official clinic SOAP visits (`created_by` references `accounts.id`). `UNIQUE(consultation_id)` ensures at most one official visit can be linked to a consultation.
- **`consultations` -> `employees` (N:1)** & **`consultation_messages` -> `consultations` (N:1, `ON DELETE CASCADE`)**:
  - `UNIQUE(idempotency_key)` prevents duplicate cases on double-click or retry.
  - `linked_visit_id` references `visits.id` (`UNIQUE`).
  - `consultation_messages.is_internal_note` separates private clinic discussion (`1`) from employee-visible replies (`0`).
- **`bp_rounds` -> `bp_round_divisions` -> `bp_round_rows` (`ON DELETE CASCADE`)**: Clinic-only multi-office BP scan batches.
  - `bp_rounds.idempotency_key` (`UNIQUE`) blocks duplicate scan batches.
  - `bp_rounds.source_hash` (indexed) alerts clinic staff when the exact same sheet file was previously scanned.
- **`vital_readings` -> `employees` (N:1)**: Confirmed individual BP readings visible to employees in their own health history.
  - `UNIQUE(source_row_id)` ensures committing reviewed BP round divisions is strictly idempotent.
  - `bp_round_rows.saved_vital_id` links back to the committed `vital_readings.id`.
- **`record_events` -> `accounts` (N:1)**: Metadata-only mutation audit log recording `record_kind`, `record_id`, `event_name`, and timestamp without storing sensitive clinical note text.
- **`access_audit_log` -> `accounts` (N:1)**: RA 10173 read-access and file-stream audit trail recording viewer, role, workspace, action (`view_chart`, `stream_source`, `export_csv`, etc.), target resource, hashed IP, and timestamp.
- **`login_attempts`**: Persistent failed password attempt log keyed by lowercase email and SHA-256 hashed IP address (5 failures per IP/account or 12 cross-IP failures trigger a 15-minute lockout independent of browser cookies).
- **`mail_outbox_log`**: Metadata-only email delivery ledger (event type, recipient, transport, status, non-sensitive error code) — never stores OTP codes or clinical body text.
- **`schema_migrations`**: Version ledger for SQL migrations applied by `tools/migrate.php`.

---

## 6. User Roles and Permissions

Access control is enforced strictly on the server in `public/index.php` (route allowlist + record ownership), `app/actions.php` (POST action allowlist), and SQL queries in domain modules.

| Role | Default Workspace | Permitted Capabilities | Strict Restrictions |
|---|---|---|---|
| `personnel` (DepEd Employee) | `employee` ("My health") | View own dashboard, APE profile, approved labs, ECG/X-Ray results, Past Medical History, confirmed `vital_readings`, upload own reports, submit/reply to own consultations, update own password/avatar. | Cannot view other employees' records (`$ownId` pinned on server). Cannot access pending clinic-uploaded source files, private consultation internal notes/diagnosis/plan/prescriptions, clinic visits SOAP notes (sees only `share_guidance` and `followup_date`), `bp_rounds*`, or CSV exports. |
| `nurse` / `doctor` (Clinic Team) | `staff` (Shared Clinic) | Identical full Clinic Workspace capabilities tailored to DepEd RO I's 3-person Medical & Dental Unit (1 Doctor + 2 Nurses): review/approve employee-submitted lab/ECG/X-Ray reports, retry OCR, mark paper originals received, manage APE profiles/assessments, record official SOAP visits (including prescriptions and license/PTR), triage/diagnose/prescribe/reply/escalate/resolve consultations, open consultation-linked SOAP visits, run Daily BP Rounds, manage Follow-Ups & Recall, and export clinic CSVs. Every record records the exact actor name and role. | Cannot add employee roster records (ICT-only), cannot upload Lab/ECG/X-Ray reports from Clinic mode (personal uploads happen in `My Health`), and cannot approve own personal lab report or clinically triage/link visits for own personal consultation (self-triage guard). Cannot manage ICT user provisioning or ICT security/audit administration. |
| `ict` (ICT Admin) | `staff` (ICT Directory) | Exclusively provisions DepEd employee roster rows and `@deped.gov.ph` accounts (`ict_provision_account`), assigns employment classification (Permanent / COS / JO), issues temporary passwords, assigns workspace roles, links/unlinks employee records, enables/disables accounts (with last-active-ICT-admin guard), and operates the RA 10173 Security & Audit Console. | **Zero clinical access**: blocked from all clinical routes, actions, scans, reports, visits, consultations, BP rounds, follow-ups, and clinical exports. |

**Dual-Access Workspace Switching**: Every `nurse`, `doctor`, or `ict` account linked to an `employees.id` row has a one-click Workspace Switcher (`action=switch_workspace`) across the desktop topbar, personal-mode context ribbon, mobile menus/dock, `?page=security`, and `?page=welcome` to toggle between their operational `staff` workspace and their personal `employee` ("My Health") view. In `employee` mode, all clinic/ICT actions are disabled and queries are scoped strictly to `$ownId`.

---

## 7. Laboratory Report & Daily BP Rounds Workflows

### Laboratory / Imaging / ECG Report Lifecycle

1. **Intake (`?page=intake` -> `upload_batch_item` or `upload`)**:
   - Client JS (`app.js`) captures pages via rear/USB camera (with full-page preview + Retake) or file picker, validates extension/MIME and 8 MB limit, and submits files sequentially via XHR (`multipart/form-data`, automatically falling back to URL-encoded base64 if mobile WebKit/proxy drops multipart bodies).
   - Server (`app/scans.php`) re-validates size, real MIME type (`finfo`), and image pixel dimensions (`>= 350px` per side, `<= 30 MP`), moves the file to private storage outside `DOCUMENT_ROOT`, and hashes it (SHA-256).
2. **Duplicate Detection**:
   - `reports` is checked by `(employee_id, source_hash)`. Duplicates immediately delete the newly staged temp file and link back to the existing report ID.
3. **OCR Extraction & Auto-Classification**:
   - `read_scan()` posts raw file bytes to Python `POST /extract`.
   - If a `laboratory` upload yields ECG or X-Ray detection with no lab rows, `actions.php` reclassifies the draft to `ecg` or `xray` (`attachment_review`).
   - `create_report()` writes the report, result rows and audit event together. Employee laboratory scans start as `employee_draft` (migration 004). Other document types enter `needs_review` directly.
   - Only the uploader in their linked employee workspace can open or save a private draft. **Submit to clinic** changes its status to `needs_review`. The employee can send corrections until a clinic update or paper receipt. Each save checks `edit_version` and preserves the original scan.
   - Migration 005 adds the `returned` status, an event index and per-account, per-workspace read positions in `lab_notification_reads`. Apply it with `php tools/migrate.php` before serving the updated portal.
   - `app/lab_workflow.php` derives progress from `record_events`. Starting a review and returning a report require versioned POSTs. Returning removes the report from the pending queue. Only the original uploader in the linked employee workspace can resubmit the same scan. Resubmission begins a new review cycle on the existing report.
   - `public/assets/lab-notifications.js` polls `?page=lab_notifications` every eight seconds in visible tabs. The endpoint validates the active account and workspace, leaves idle expiry and form state untouched, and accepts CSRF-protected POSTs to mark events read. It returns one update per report, 20 at a time, with full inbox counts. Older pages use the last event ID as `before` and the active `category`. Photos use the authenticated avatar route. The payload excludes readings, storage keys and correction instructions.
   - `lab_scan_checks()` highlights possible transcription problems when editors render. It never modifies a reading. Run `php tools/test-lab-submission.php` to test the workflow against a disposable sample database.
4. **Clinic Review & Approval (`?page=review` -> `save_report` / `retry_ocr`)**:
   - Staff compare the original scan/preview on the left against editable metadata and result rows on the right.
   - If OCR was offline at intake, staff can click **Retry OCR** while the report remains `needs_review`.
   - **Save draft** persists edits and increments `edit_version` (optimistic locking prevents silent overwrites by concurrent reviewers).
   - **Approve report** requires explicit confirmation checkbox, valid report date, at least one named test (for lab reports), and blocks self-approval. It transitions `review_status` to `reviewed`, clears OCR `review_reasons`, and unlocks employee visibility, traceable findings (`clinical_flags.php`), and **Print / Save PDF** (`?page=print_result`).
5. **Paper Original Tracking (`receive_paper`)**:
   - Tracked independently via `paper_received_at` and `received_by` without altering digital `review_status`.

### Daily BP Rounds Workflow (`?page=bp_rounds`, `?page=bp_round`)

1. Clinic staff capture or upload a multi-office BP sheet (`bp_scan_upload`). PHP calls `POST /extract-bp-sheet`, maps office aliases (`ICT U` -> `ORD – ICT Unit`, etc.), matches employees (exact ID first -> ID/name conflict check -> office-scoped name match), and flags ambiguous names, unfamiliar offices, unclear digits, missing dates, and same-day existing readings.
2. Staff review division cards beside the zoomable original canvas, resolve flagged rows with the searchable employee picker, optionally check **Record repeat** for legitimate same-day repeat checks, and click **Mark division reviewed**. Editing any confirmed division automatically reopens it to `draft`.
3. Clicking **Save reviewed readings** (`bp_save_reviewed_readings`) atomically commits only `reviewed` divisions into `vital_readings` (using `UNIQUE(source_row_id)` for idempotency) while leaving unreviewed cards as drafts (`partial_saved`). Employees see only their own confirmed readings in their health history, never the clinic round sheet.

---

## 8. Configuration Requirements

### Runtime Configuration (`app/config.php` and `app/config.local.php`)

Copy `app/config.local.example.php` to `app/config.local.php` (never commit `config.local.php`). Environment variables take precedence in `config.php`; `config.local.php` overrides `config.php`.

| Key | Environment Variable(s) | Purpose |
|---|---|---|
| `db_host`, `db_port`, `db_name`, `db_user`, `db_password` | `DATABASE_URL` / `MYSQL_URL` / `MYSQL_PRIVATE_URL` or `DB_*` / `MYSQL*` | MariaDB/MySQL connection settings. |
| `storage_dir` | `STORAGE_DIR` | Absolute path to private scan/avatar directory. **Must sit outside Apache `DOCUMENT_ROOT`** (`scan_root()` rejects paths inside web root). |
| `storage_encrypt`, `storage_encryption_key` | `STORAGE_ENCRYPT`, `STORAGE_ENCRYPTION_KEY` | Enables transparent AES-256-GCM encryption at rest (`true` by default). Uses explicit 32-byte key (`hex:` or `base64:`) or auto-manages `<storage_dir>/.storage.key` (`0600`). |
| `ocr_url`, `ocr_shared_secret` | `OCR_URL`, `OCR_SHARED_SECRET` | Base URL of Python OCR service (default `http://127.0.0.1:8765`) and optional shared secret sent via `X-OCR-Secret`. |
| `session_idle_minutes`, `session_absolute_hours` | `SESSION_IDLE_MINUTES`, `SESSION_ABSOLUTE_HOURS` | Server-side session inactivity timeout (default `30` min) and maximum session lifetime (default `12` h). |
| `demo_mode` | `DEMO_MODE` | `true` enables practice `@example.test` accounts, on-screen OTP display, and demo sample loader. **Must be `false` in production.** |
| `email_domains` | `EMAIL_DOMAINS` | Comma-separated allowed email domains (default `deped.gov.ph`). |
| `mail_from`, `mail_from_name`, `smtp_*`, `notify_emails` | `MAIL_FROM`, `MAIL_FROM_NAME`, `SMTP_HOST`, `SMTP_PORT`, `SMTP_ENCRYPTION`, `SMTP_USER`, `SMTP_PASS`, `NOTIFY_EMAILS` | Outbound TLS SMTP relay configuration for 6-digit OTPs and privacy-safe clinic notifications (`report_approved`, `clinic_reply`). |
| `timezone` | `TIMEZONE` | PHP timezone (default `Asia/Manila`). |
| *(Network guard)* | `ALLOW_REMOTE` | Set `1` on non-localhost hosts (Docker, VPS, cPanel). Default blocks non-loopback IPs with HTTP 403. |

### PHP & Server Requirements

- **PHP 8.1+** (tested on PHP 8.2) with extensions: `pdo_mysql`, `fileinfo`, `curl` (for Python OCR bridge), `gd` (for avatar cropping/JPEG re-encoding), `mbstring`, `openssl` (for AES-256-GCM encryption at rest and TLS SMTP), and optionally `exif` (smartphone avatar orientation).
- **`php.ini` minimums**: `upload_max_filesize = 8M` (or `20M`), `post_max_size = 12M` (or `25M`), `max_execution_time = 60` (or `120` for multi-page OCR).
- **MariaDB 10.4+ / MySQL 8.0+** with InnoDB enabled.
- **Python 3.11 / 3.12** (optional for manual-only mode; required for OCR): dependencies listed in `ocr/requirements.txt` (`pypdf`, `Pillow`, `pypdfium2`, `rapidocr-onnxruntime`).

---

## 9. Local Development Setup (XAMPP + Python OCR)

1. Place the project in `C:\xampp\htdocs\deped-medical-v2`.
2. Start **Apache** and **MySQL** via XAMPP Control Panel.
3. Import the schema into MariaDB (phpMyAdmin or CLI):
   ```bat
   C:\xampp\mysql\bin\mysql.exe -u root < database\install.sql
   ```
   For local training/testing only, optionally import the fictional practice dataset (`database/demo.sql`). Do **not** import `demo.sql` on a production database.
4. If using a custom MySQL port or local overrides, copy `app/config.local.example.php` to `app/config.local.php`.
5. Set up and start the Python OCR service (for example in a dedicated Conda or `venv` environment):
   ```bat
   python -m pip install -r ocr\requirements.txt
   python ocr\server.py --engine auto
   ```
   Verify readiness at `http://127.0.0.1:8765/health`.
6. Open `http://localhost/deped-medical-v2/public/` in a browser.
7. Provision accounts from CLI when setting up a clean non-demo database:
   ```bat
   C:\xampp\php\php.exe tools\provision-account.php <email> <role> "<Display Name>" [EMP-ID]
   ```

### Running Automated Verification Tests & Operations CLI

```bat
C:\xampp\php\php.exe tools\migrate.php --status
C:\xampp\php\php.exe tools\security-check.php
C:\xampp\php\php.exe tools\test-security-hardening.php
C:\xampp\php\php.exe tools\test-privacy-operations.php
C:\xampp\php\php.exe tools\test-followups.php
C:\xampp\php\php.exe tools\test-next-phase.php
C:\xampp\php\php.exe tools\test-bp-rounds.php
python -m unittest ocr\test_server.py
```

Operational maintenance scripts:
- `tools/migrate.php` — applies pending SQL migrations in `database/migrations/` transactionally (`--status`, `--db=NAME`).
- `tools/encrypt-existing-scans.php` — encrypts legacy plaintext scans and previews inside `storage_dir` to AES-256-GCM with SHA-256 round-trip verification (`--dry-run` supported).
- `tools/security-check.php` — pre-flight production readiness audit (config, permissions, schema migrations, encryption state, SMTP, OCR reachability).
- `tools/backup-portal.php` — creates a timestamped `mysqldump` + `storage-files.zip` + SHA-256 `manifest.json` snapshot (supports `--dest=`, `--keep=14`, `--encrypt`, and excludes `.storage.key`).

---

## 10. cPanel Deployment Considerations

Before deploying to cPanel shared hosting or a managed VPS:

1. **Point Domain Document Root to `public/`**: Configure the domain or subdomain root directly to `.../deped-medical-v2/public` so `app/`, `database/`, `ocr/`, `tools/`, and documentation files sit outside public web root. If deploying inside a subdirectory of `public_html`, verify Apache honors `.htaccess` (`AllowOverride All`) and add `DEVELOPER_GUIDE.md` / `DEPLOY.md` to the `<FilesMatch>` deny rule.
2. **Enable Remote Access Safely**: `public/index.php` restricts requests to loopback IPs unless `ALLOW_REMOTE=1`. In cPanel Apache, add `SetEnv ALLOW_REMOTE 1` in the `public/.htaccess` or domain vhost configuration (do not remove HTTPS/session checks).
3. **Private Storage Directory Outside `public_html`**: Create a directory such as `/home/<cpanel-user>/deped-medical-v2-data` with permissions `0700` (or `0750` matching the PHP user) and configure `storage_dir` in `app/config.local.php`. `scan_root()` refuses any path under `DOCUMENT_ROOT`.
4. **Database & Migrations**: Create the MariaDB database and dedicated least-privilege database user in cPanel MySQL Databases. Import `database/install.sql` (strip the `CREATE DATABASE` / `USE` lines if cPanel prefixes database names). Never import `database/demo.sql` in production.
5. **Production Configuration (`app/config.local.php`)**:
   - Start from `app/config.production.example.php`.
   - Set `'demo_mode' => false`, `'storage_encrypt' => true`, and a 32-byte `'storage_encryption_key'` stored outside backups.
   - Set `'email_domains' => ['deped.gov.ph']` (or the officially approved domain list).
   - Configure `'smtp_host'`, `'smtp_port'`, `'smtp_encryption'` (`tls` or `ssl`), `'smtp_user'`, `'smtp_pass'`, and an SPF/DKIM-verified `'mail_from'`; verify OTP and notification delivery before rollout.
   - Set `'ocr_shared_secret'` to match `OCR_SHARED_SECRET` / `--secret` on the OCR host.
   - Force HTTPS via cPanel Force HTTPS Redirect so session cookies set `Secure` (`cookie_secure = true`) and mobile browsers permit `getUserMedia()` camera scanning.
6. **PHP Extensions & Limits (cPanel MultiPHP INI Editor / Select PHP Version)**:
   - Enable `pdo_mysql`, `fileinfo`, `curl`, `gd`, `mbstring`, `openssl`, `exif`.
   - Set `upload_max_filesize = 12M`, `post_max_size = 16M`, `max_execution_time = 90`, `display_errors = Off`, `log_errors = On`.
7. **Python OCR Service on cPanel**:
   - Standard shared cPanel accounts typically cannot run persistent background Python daemons bound to `127.0.0.1:8765` or install native ONNX runtimes due to memory/process caps.
   - **Recommended options**:
     - Run the portal on a VPS/Docker host (using the included `Dockerfile`), OR
     - Host `ocr/server.py` on a private internal/VPS server reachable only over private network/TLS with `--secret <OCR_SHARED_SECRET>` (required on `X-OCR-Secret`) and point `ocr_url` in `app/config.local.php` to it, OR
     - Operate without live OCR: the portal's built-in fallback stores scans cleanly and opens them in side-by-side manual review.
8. **Backups**: Schedule automated backups using `php tools/backup-portal.php --dest=<offsite-dir> --encrypt` covering **both** the MariaDB database (`mysqldump`) and the private `storage_dir` directory together; store `STORAGE_ENCRYPTION_KEY` separately from the backup archive.

---

## 11. Common Troubleshooting Procedures

| Symptom | Likely Cause | Resolution |
|---|---|---|
| HTTP 403 `"Open this local starter with http://localhost..."` | Accessing via LAN/domain without `ALLOW_REMOTE=1`. | Set `ALLOW_REMOTE=1` in the web server / container environment, or open via `http://localhost/...` locally. |
| HTTP 503 `"Connect the database"` | MariaDB stopped, wrong `config.local.php` credentials, or `install.sql` not imported. | Start MySQL, verify `db_host`/`db_port`/`db_name` in `app/config.local.php`, and confirm `accounts` table exists. |
| `"Choose a report storage folder outside htdocs"` | `storage_dir` resolves inside Apache `DOCUMENT_ROOT`. | Set `storage_dir` in `app/config.local.php` to a path outside `htdocs` / `public_html`. |
| `"The local Python OCR service is unavailable"` | `ocr/server.py` is not running, crashed, or blocked on port 8765. | Start `python ocr/server.py --engine auto`, test `http://127.0.0.1:8765/health`, and click **Retry OCR** on pending drafts. |
| HTTP 413 `"exceeds the 8 MB upload limit or PHP post_max_size"` | File > 8 MB or PHP `post_max_size` / `upload_max_filesize` too low. | Increase `upload_max_filesize` (>= 8M) and `post_max_size` (>= 12M) in `php.ini` and restart Apache. |
| `"This form expired or was already submitted"` (HTTP 403) | Session expired, stale browser tab, or duplicate POST after CSRF rotation. | Reload the form page and resubmit. For mobile previews over HTTP (non-HTTPS), verify cookie `Secure` flag matches protocol. |
| Camera button fails on mobile browser | Mobile Safari/Chrome blocks `navigator.mediaDevices.getUserMedia` on non-HTTPS origins (except `localhost`). | Serve over HTTPS (or use `tools/start-phone-preview.bat` for local HTTPS testing). The native file/camera picker fallback remains usable. |
| OCR returns blurry / blank / > 5 pages HTTP 422 | Image resolution < 350 px, severely blurred photo, encrypted PDF, or PDF > 5 pages. | Retake a well-lit flat photo of the full page, unlock the PDF, or split PDFs into <= 5-page files. |
| Local cURL/Node requests hang or fail with 502 on Windows | System `HTTP_PROXY` / `HTTPS_PROXY` intercepting loopback. | `app/scans.php` and `app/bp_rounds.php` already set `CURLOPT_NOPROXY` for loopback; clear proxy env vars in local CLI test shells. |

---

## 12. Where Future Developers Should Add New Features

| Feature Area | Primary Files to Modify | Key Conventions |
|---|---|---|
| **New Page / Route** | `public/index.php` (add to `$available` per role + data loader), `app/ui.php` (`PAGE_TITLES`), `app/view.php` (nav + screen `require`), `app/screens/<name>.php` | Enforce workspace allowlist and `$ownId` ownership check in `public/index.php` before querying data. |
| **New Form Write / POST Action** | `app/actions.php` (add to `$permitted` allowlist), domain module (`app/*.php`), `app/screens/*.php` (use `form_action('<name>')`) | Always wrap multi-table writes in a PDO transaction, validate inputs server-side, log metadata via `record_event()`, and redirect via PRG (`redirect()`). |
| **New Lab Test Alias or Panel** | `ocr/server.py` (`TESTS`, `CANONICAL_DISPLAY`, `PAREN_CODE_MAP`), `app/records.php` (`lab_panel()`, `lab_test_key()`), `ocr/test_server.py` | Keep `TESTS` ordered longest-first; add regression test cases in `ocr/test_server.py`. |
| **Clinical Threshold Policy Sign-Off** | `app/clinical_policy.php` | Populate approved thresholds, source citation, `approved_by`, `approved_at`, and change `approval_status` to `'approved'` only after written Clinic Physician sign-off. |
| **New Office / Division Mapping** | `app/auth.php` (`DEPED_OFFICES`), `app/records.php` (`DEPED_DIVISIONS`, `office_division()`), `app/bp_rounds.php` (`bp_match_office()`), `ocr/bp_sheet.py` (`OFFICE_HEADING_RE`) | Keep all four locations synchronized so ICT provisioning, division queues, and BP round OCR agree. |
| **New Database Table or Column** | `database/install.sql` + a new numbered `database/migrations/NNN_<name>.sql` | Keep `install.sql` in sync with new migrations and verify idempotency with `php tools/migrate.php`. Never drop existing clinical data. |
| **New Client Interaction** | `public/assets/app.js` + `public/assets/app.css` | Bind via `data-*` attributes and toggle CSS classes only; never inject inline `<script>` or `element.style` mutations (strict CSP). |
| **New Clinic CSV Export** | `public/index.php` (`$available` clinic list + `export_*` handler) | Always stream via `deliver_csv()` (applies `csv_safe_cell()` formula-injection protection) and log to `record_events`. |

---

## 13. Pending Institutional Items and Maintainability Notes

The following items were identified during codebase inspection and should be tracked by the inheriting engineering and clinical governance teams:

### Unfinished / Pending Institutional Configuration

1. **Pending Clinical Policies (`app/clinical_policy.php`)**: Four of five policies (`bp_classification`, `bmi_classification`, `fallback_adult_lab_ranges`, and `symptom_escalation`) remain in `pending_clinic_signoff` status awaiting DepEd RO I Clinic Physician sign-off. Until approved, BP and BMI findings conservatively report `needs_clinician_review`.
2. **Standardized Diagnosis Catalog (`app/consultations.php`)**: `CLINIC_APPROVED_DIAGNOSES` is currently an empty array (`[]`) pending an institutionally approved diagnosis list; clinicians currently enter custom diagnosis text directly.
3. **Production SMTP Credentials (`app/config.local.php`)**: The portal now includes a native TLS SMTP client (`app/mailer.php`), but DepEd RO I ICT must supply production `smtp_host`, `smtp_user`, `smtp_pass`, and SPF/DKIM-verified `mail_from` values before pilot launch.
4. **Server-Side PDF Generation**: Official F010, F023, and Lab Result PDFs are currently generated client-side via browser Print / Save as PDF (`app/screens/print.php` + `public/assets/print.css`). No server-side PDF generator library is installed.

### Codebase Maintainability Notes

1. **Demo Bootstrap Constant (`app/auth.php`, `docker/init-db.php`)**: Production ICT provisioning and resets now generate unique cryptographic per-user temporary passwords via `generate_temp_password()` (`Dep-XXXX-XXXX`). `DEFAULT_GENERAL_PASSWORD` remains only for local demo/container seed compatibility (`demo_mode = true`).
2. **Retained Legacy Self-Registration Functions (`app/auth.php`)**: `resolve_registration_office()`, `resolve_registration_account()`, `verify_registration_code()`, and `REGISTRATION_ROLES` remain in `app/auth.php` even though public self-registration is blocked in `app/signin.php`. Once confirmed no longer needed, they can be retired safely.
3. **Large Monolithic Assets**: `public/assets/app.css` (~18,700 lines), `public/assets/app.js` (~5,400 lines), `ocr/server.py` (~2,700 lines), `app/consultations.php` (~1,860 lines), and `app/screens/home.php` (~1,885 lines) aggregate multiple features in single files. Section headers have been added for immediate navigation; new subsystems (such as `app/audit.php`, `app/crypto.php`, `app/mailer.php`, and `app/screens/audit.php`) are split cleanly into dedicated modules.
