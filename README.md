# DepEd Regional Office I — Employee Health Portal

An internal employee health records portal for the Department of Education, Regional Office I. Built with PHP 8, MariaDB, vanilla JavaScript/CSS under a strict Content Security Policy, and a local Python OCR service for laboratory reports and blood pressure monitoring sheets.

---

## Workspaces and Access Boundaries

All users are DepEd employees linked to a single roster (`employees`), with operational roles assigned by ICT (`accounts`). Server-side allowlists in `public/index.php` and `app/actions.php` enforce access on every request:

| Role | Workspace | Capabilities |
|---|---|---|
| **DepEd Employee** (`personnel`) | My Health | View own APE profile, approved lab/ECG/X-Ray results, blood pressure trends, Past Medical History, and clinic guidance; upload scans; submit and reply to consultations. Strictly scoped to own record. |
| **Clinic Nurse & Clinic Doctor** (`nurse`, `doctor`) | Clinic (Shared) | Identical full Clinic Workspace for the DepEd RO I medical team (1 Doctor + 2 Nurses): review/approve employee-submitted lab/ECG/X-Ray reports, retry OCR, track paper originals, run Daily BP Rounds, manage APE profiles/assessments, record official SOAP visits (with prescriptions & license/PTR), manage consultations (diagnosis, prescriptions, linked SOAP visits, closure), manage the follow-up & preventive recall queue, and export clinic CSVs. Staff name and role are attributed on every record. |
| **ICT Admin** (`ict`) | User Directory & Audit | Exclusively provisions DepEd employee roster records and `@deped.gov.ph` email accounts, classifies Permanent / COS / JO staff, assigns workspace roles, links employee records, issues temporary passwords, enables/disables accounts, clears password lockouts, and reviews/exports metadata-only RA 10173 audit and mail delivery logs. Zero access to clinical records. |

Every Clinic Doctor, Clinic Nurse, and ICT Admin with a linked DepEd employee record has a one-click **Workspace Switcher** (**My Health** ↔ **Clinic Workspace** / **ICT Workspace**) across desktop, mobile, Account & Security, and the post-login Welcome screen so they can manage and upload their own personal health records strictly inside **My Health**. Clinic accounts cannot create employee roster records or upload lab/ECG/X-Ray reports inside the Clinic workspace, and self-approval / self-triage of personal records remain blocked on the server.

---

## Implemented Workflows

- **Laboratory, ECG, and X-Ray Intake (`?page=intake`, `?page=reports`, `?page=review`)**
  - Multi-file upload and in-browser camera capture (PDF, JPG, PNG up to 8 MB) with full-page preview and retake.
  - Files are validated by `finfo` MIME type, hashed (SHA-256) for per-employee duplicate detection, encrypted at rest with **AES-256-GCM**, and stored outside Apache `DOCUMENT_ROOT`.
  - Reports stay `Pending` (`needs_review`) until a nurse or doctor compares extracted values beside the original scan and explicitly approves them (`reviewed`). Physical paper original receipt is tracked separately.
- **Longitudinal Biomarker Trends & Diagnostics Hub (`?page=diagnostics`, `?page=chart`)**
  - Interactive CSP-compliant SVG Trend Studio with auto-scaled axes, shaded printed reference bands, hover/tap/keyboard reading inspector, panel/flagged filters, and direct consultation deep-links.
- **Daily BP Rounds (`?page=bp_rounds`, `?page=bp_round`)**
  - Clinic-only capture and parsing of multi-office blood pressure round sheets (combined `118/76` or separate Systolic/Diastolic columns).
  - Resolves office aliases (such as `ICT U` to `ORD – ICT Unit`), matches exact employee IDs first then office-scoped names, flags unclear digits or ambiguous rows, and commits reviewed divisions atomically into `vital_readings`.
- **Annual Physical Exams and Clinic Visits (`?page=ape`, `?page=profile`, `?page=visits`, `?page=visit_new`)**
  - Tracks employee APE health profiles, lab submissions, and clinician assessments separately per cycle year.
  - Records official SOAP clinic visits with printable **F010** treatment register, **F023** health examination record, **APE health profile & assessment** (`?page=print_ape`), and approved laboratory result views (`Print / Save as PDF`).
- **Online Employee Consultations & Voice Dictation (`?page=consult_new`, `?page=consults`, `?page=consult`)**
  - Supports general requests and result-linked check-ins with APE-prefilled health history, urgent red-flag warnings, urgency-sorted clinic triage, browser Web Speech API voice dictation (`en-PH` / `fil-PH` review-before-send) plus offline read-aloud (`speechSynthesis`) on clinic replies, and SQL-level exclusion of private clinic internal notes and unshared diagnoses from employee views.
- **Display & Accessibility Settings (`?page=security`)**
  - Zero-flash Light / Dark / System appearance modes (with matching iOS frosted-glass desktop & mobile navigation and always-white official print styles), 4-step Dynamic Type font scaling (`14px`–`18px`), WCAG AAA **High-contrast mode**, and an Okabe-Ito **Colorblind-safe palette & non-color indicators** (`✓ / ▲ / ◆ / ▼` symbols + dashed vs. solid chart patterns).
- **Clinic Follow-Ups & Preventive Recall (`?page=followups`, `?page=export_followups`)**
  - Aggregates overdue/upcoming scheduled follow-ups (from visits and consultations) alongside 90-day preventive recalls for elevated BP (≥ 140/90 mmHg) and approved out-of-range lab findings, auto-clearing items once a subsequent visit or normal BP reading is recorded.
- **Traceable Clinical Findings (`app/clinical_flags.php`, `app/clinical_policy.php`)**
  - Compares approved laboratory results strictly against clinician-confirmed printed reference ranges. Pending clinic-wide threshold policies (`bp_classification`, `bmi_classification`, fallback adult lab ranges, and symptom escalation rules) remain marked `pending_clinic_signoff` and fall back conservatively to `Needs clinician review`.

- **Security, Data Privacy (RA 10173), and Operational Controls**
  - Persistent MariaDB password brute-force lockouts (account + IP hash), server-side idle (30 min) and absolute (12 h) session expiration, `session_version` remote session revocation (including **Sign out others** on `?page=security`), and cryptographically random per-user temporary passwords.
  - Zero-dependency TLS SMTP mailer (`STARTTLS` / `SMTPS`) for 6-digit OTP sign-in and privacy-safe clinic notifications (`report_approved`, `clinic_reply`) with metadata-only delivery logging (`mail_outbox_log`).
  - Transparent **AES-256-GCM** encryption at rest for clinical scans and PDF previews, RA 10173 read-access audit logging (`access_audit_log`), an ICT **Security & Audit Console** (`?page=audit`, `?page=export_audit`, one-click lockout unlock), an Employee **Record access log** on `?page=security`, shared-secret (`X-OCR-Secret`) + bounded concurrency protection on the Python OCR service, and CLI migration, security-audit, and backup tools.

---

## Architecture

```text
Browser  ──►  public/index.php (PHP 8 front controller, CSP, CSRF, RBAC, idle/revocation checks)
                 ├──► MariaDB / MySQL (18 InnoDB tables, native PDO prepared statements)
                 ├──► Private storage directory (outside web root: AES-256-GCM scans/previews, avatars)
                 ├──► Authenticated TLS SMTP relay (app/mailer.php — OTP + privacy-safe notifications)
                 └──► Local Python OCR service (http://127.0.0.1:8765 via cURL + optional X-OCR-Secret)
                         ├── GET  /health
                         ├── POST /extract          (ocr/server.py — lab, ECG, X-Ray)
                         └── POST /extract-bp-sheet (ocr/bp_sheet.py — Daily BP Rounds)
```

If the Python OCR service is offline or times out, uploads still succeed and open as editable manual-review drafts beside the attached original scan. Clinic staff can run **Retry OCR** on pending drafts once the service is started.

---

## Local Setup (XAMPP + Python OCR)

### Requirements

- **PHP 8.1+** with `pdo_mysql`, `fileinfo`, `curl`, `gd`, `mbstring`, and `openssl` enabled
- **MariaDB 10.4+ / MySQL 8.0+** (InnoDB)
- **PHP `php.ini` limits**: `upload_max_filesize = 8M` (or higher), `post_max_size = 12M` (or higher), `max_execution_time = 60`
- **Python 3.11 / 3.12** (optional for manual-only review; required for automated OCR)

### 1. Database Setup

Start **Apache** and **MySQL** in XAMPP, then import the schema into MariaDB:

```bat
cd /d C:\xampp\htdocs\deped-medical-v2
C:\xampp\mysql\bin\mysql.exe -u root < database\install.sql
```

For local training or testing only, you can also import the fictional practice dataset (do not import on a production database):

```bat
C:\xampp\mysql\bin\mysql.exe -u root < database\demo.sql
```

If MariaDB uses a non-default port or password, copy `app/config.local.example.php` to `app/config.local.php` and set only the values you need to override. Uploaded scans default to `C:\xampp\deped-medical-v2-data` (outside `htdocs`).

### 2. Local Python OCR Service

```bat
conda create -n deped-ocr python=3.12
conda activate deped-ocr
python -m pip install -r ocr\requirements.txt
python ocr\server.py --engine auto
```

`--engine auto` resolves `PaddleOCR` → `RapidOCR (PP-OCRv4 ONNX)` → `Tesseract`. Confirm the service is ready at `http://127.0.0.1:8765/health`.

### 3. Open the Portal

Open `http://localhost/deped-medical-v2/public/`.

To provision accounts on a clean non-demo database from the command line:

```bat
C:\xampp\php\php.exe tools\provision-account.php nurse@deped.gov.ph nurse "Clinic Nurse"
C:\xampp\php\php.exe tools\provision-account.php employee@deped.gov.ph personnel "Employee Name" EMP-0147
```

### Docker Alternative

A `Dockerfile` and `docker-compose.yml` bundling Apache, PHP 8.2, Python RapidOCR, and MariaDB are included:

```bash
docker compose up --build
```

---

## Testing

Run the automated PHP integration suites and Python OCR unit tests from the project root:

```bat
C:\xampp\php\php.exe tools\test-security-hardening.php
C:\xampp\php\php.exe tools\test-privacy-operations.php
C:\xampp\php\php.exe tools\test-followups.php
C:\xampp\php\php.exe tools\test-next-phase.php
C:\xampp\php\php.exe tools\test-bp-rounds.php
python -m unittest ocr\test_server.py
```

Current test coverage:
- `tools/test-security-hardening.php` — 27 security & reliability checks (versioned migrations, unique temp passwords, persistent MariaDB login lockouts surviving session wipes, cross-IP lockouts, `session_version` revocation, idle/absolute timeouts, AES-256-GCM encryption/tamper/wrong-key/legacy fallback, RA 10173 read-access audits, TLS SMTP client + header-injection guard + dot-stuffing, OCR `X-OCR-Secret` auth & encrypted scan round-trip).
- `tools/test-privacy-operations.php` — 15 privacy & operations checks (Daily BP Round vs. Visit BP findings superseding fix, ICT lockout detection/unlock, metadata-only ICT audit filtering, RA 10173 employee access-log isolation, mail delivery ledger KPIs).
- `tools/test-followups.php` — 11 follow-up & preventive recall checks (overdue/due-soon/upcoming classification, auto-clear on subsequent visit, elevated BP recall + auto-clear on normal BP, approved flagged lab recall excluding pending drafts, priority sorting, and bucket filtering).
- `tools/test-next-phase.php` — 65 integration checks (reference-range boundary rules, clinical policy sign-off guards, consultations, internal-note SQL isolation, SOAP visit linking, RBAC, CSV formula protection, login lockout).
- `tools/test-bp-rounds.php` — 38 end-to-end checks (multi-office parsing, office alias mapping, ID/name conflict flags, duplicate scan alerts, repeat-reading guards, idempotent commits, RBAC).
- `ocr/test_server.py` — 7 OCR parser unit tests.

---

## Documentation and Deployment

- **[USER_MANUAL.md](USER_MANUAL.md)** — Official step-by-step operational guide for DepEd Employees, the shared Clinic Team (Doctor & Nurses), and ICT Administrators, including sign-in, RA 10173 consent, scanning, Daily BP Rounds, printing, and troubleshooting.
- **[DEVELOPER_GUIDE.md](DEVELOPER_GUIDE.md)** — Full technical handover: architecture, directory layout, PHP-to-Python OCR contracts, database relationships, RBAC rules, cPanel deployment checklist, troubleshooting, extension guide, and pending institutional items.
- **[DEPLOY.md](DEPLOY.md)** — HTTPS mobile camera testing via Cloudflare Quick Tunnel and container deployment (Railway / Docker).
- **[evaluation/README.md](evaluation/README.md)** — Fictional OCR benchmark corpus and accuracy evaluation harness.

### Upgrading Existing Installations

Fresh installs using `database/install.sql` include the complete schema. Existing `deped_medical_v2` databases can apply legacy additive upgrades (`upgrade-employee-chart.sql`, `upgrade-next-phase.sql`, `upgrade-consult-intake.sql`, `upgrade-bp-rounds.sql`), then apply versioned migrations and encrypt any legacy plaintext scans:

```bat
C:\xampp\php\php.exe tools\migrate.php
C:\xampp\php\php.exe tools\encrypt-existing-scans.php
```

For v1 record migration, see `database/import-v1.sql`.

### Pilot / Production Checklist

Before handling real employee records:
1. Copy `app/config.production.example.php` to `app/config.local.php`, set `'demo_mode' => false`, configure a dedicated non-root database user, and start from a clean `database/install.sql` import without `demo.sql`.
2. Point Apache's `DocumentRoot` to `public/`, keep `storage_dir` outside web root, and store `STORAGE_ENCRYPTION_KEY` (32-byte hex/base64) outside the backup archive.
3. Configure HTTPS, `email_domains`, `smtp_host`/`smtp_port`/`smtp_encryption`/`smtp_user`/`smtp_pass`, `mail_from`, and a shared `OCR_SHARED_SECRET` (passing `--secret` or `OCR_SHARED_SECRET` to `ocr/server.py`).
4. Run the pre-flight audit and verify automated backups before go-live:
   ```bat
   C:\xampp\php\php.exe tools\security-check.php
   C:\xampp\php\php.exe tools\backup-portal.php --dest=C:\backups\deped-health --encrypt
   ```
5. Obtain written Clinic Physician sign-off before activating pending policies in `app/clinical_policy.php`.

---

## Attribution and Licenses

- `app/Database.php` and `app/security.php` adapt MIT-licensed database and CSRF code from [Ahmed-Al-Aini/Hospital-Management-System](https://github.com/Ahmed-Al-Aini/Hospital-Management-System). See [reference/UPSTREAM.md](reference/UPSTREAM.md) and [reference/UPSTREAM-LICENSE.txt](reference/UPSTREAM-LICENSE.txt).
- Local `DM Sans` fonts are licensed under the SIL Open Font License ([public/assets/dm-sans-OFL.txt](public/assets/dm-sans-OFL.txt)).
