# DepEd Regional Office I — Employee Health Portal

An internal employee health records portal for the Department of Education, Regional Office I. Built with PHP 8, MariaDB, vanilla JavaScript/CSS under a strict Content Security Policy, and a local Python OCR service for laboratory reports and blood pressure monitoring sheets.

---

## Workspaces and Access Boundaries

All users are DepEd employees linked to a single roster (`employees`), with operational roles assigned by ICT (`accounts`). Server-side allowlists in `public/index.php` and `app/actions.php` enforce access on every request:

| Role | Workspace | Capabilities |
|---|---|---|
| **DepEd Employee** (`personnel`) | My Health | View own APE profile, approved lab/ECG/X-Ray results, blood pressure trends, Past Medical History, and clinic guidance; upload scans; submit and reply to consultations. Strictly scoped to own record. |
| **Clinic Nurse** (`nurse`) | Clinic | Review and approve pending reports, retry OCR, track paper originals, manage APE profiles and clinic visits, triage/escalate consultations, run Daily BP Rounds, and export clinic CSVs. |
| **Clinic Doctor** (`doctor`) | Clinic | All clinic nurse capabilities plus prescriptions, license/PTR entry, working/confirmed consultation diagnoses, consultation closure, and linked official SOAP visits. |
| **ICT Admin** (`ict`) | User Directory | Provision DepEd email accounts, classify Permanent / COS / JO staff, assign workspace roles, link employee records, issue temporary passwords, and enable/disable accounts. Zero access to clinical records. |

Linked Clinic and ICT staff can switch between their operational workspace and their personal **My Health** view. Self-approval of personal lab reports and self-triage of personal consultations are blocked on the server.

---

## Implemented Workflows

- **Laboratory, ECG, and X-Ray Intake (`?page=intake`, `?page=reports`, `?page=review`)**
  - Multi-file upload and in-browser camera capture (PDF, JPG, PNG up to 8 MB) with full-page preview and retake.
  - Files are validated by `finfo` MIME type, hashed (SHA-256) for per-employee duplicate detection, and stored outside Apache `DOCUMENT_ROOT`.
  - Reports stay `Pending` (`needs_review`) until a nurse or doctor compares extracted values beside the original scan and explicitly approves them (`reviewed`). Physical paper original receipt is tracked separately.
- **Daily BP Rounds (`?page=bp_rounds`, `?page=bp_round`)**
  - Clinic-only capture and parsing of multi-office blood pressure round sheets (combined `118/76` or separate Systolic/Diastolic columns).
  - Resolves office aliases (such as `ICT U` to `ORD – ICT Unit`), matches exact employee IDs first then office-scoped names, flags unclear digits or ambiguous rows, and commits reviewed divisions atomically into `vital_readings`.
- **Annual Physical Exams and Clinic Visits (`?page=ape`, `?page=profile`, `?page=visits`, `?page=visit_new`)**
  - Tracks employee APE health profiles, lab submissions, and clinician assessments separately per cycle year.
  - Records official SOAP clinic visits with printable **F010** treatment register, **F023** health examination record, and approved laboratory result views (`Print / Save as PDF`).
- **Online Employee Consultations (`?page=consult_new`, `?page=consults`, `?page=consult`)**
  - Supports general requests and result-linked check-ins with APE-prefilled health history, urgent red-flag warnings, urgency-sorted clinic triage, and SQL-level exclusion of private clinic internal notes and unshared diagnoses from employee views.
- **Traceable Clinical Findings (`app/clinical_flags.php`, `app/clinical_policy.php`)**
  - Compares approved laboratory results strictly against clinician-confirmed printed reference ranges. Pending clinic-wide threshold policies (`bp_classification`, `bmi_classification`, fallback adult lab ranges, and symptom escalation rules) remain marked `pending_clinic_signoff` and fall back conservatively to `Needs clinician review`.

---

## Architecture

```text
Browser  ──►  public/index.php (PHP 8 front controller, CSP, CSRF, RBAC)
                 ├──► MariaDB / MySQL (14 InnoDB tables, native PDO prepared statements)
                 ├──► Private storage directory (outside web root: scans, previews, avatars)
                 └──► Local Python OCR service (http://127.0.0.1:8765 via cURL)
                         ├── GET  /health
                         ├── POST /extract          (ocr/server.py — lab, ECG, X-Ray)
                         └── POST /extract-bp-sheet (ocr/bp_sheet.py — Daily BP Rounds)
```

If the Python OCR service is offline or times out, uploads still succeed and open as editable manual-review drafts beside the attached original scan. Clinic staff can run **Retry OCR** on pending drafts once the service is started.

---

## Local Setup (XAMPP + Python OCR)

### Requirements

- **PHP 8.1+** with `pdo_mysql`, `fileinfo`, `curl`, `gd`, and `mbstring` enabled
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
C:\xampp\php\php.exe tools\test-next-phase.php
C:\xampp\php\php.exe tools\test-bp-rounds.php
python -m unittest ocr\test_server.py
```

Current test coverage:
- `tools/test-next-phase.php` — 65 integration checks (reference-range boundary rules, clinical policy sign-off guards, consultations, internal-note SQL isolation, SOAP visit linking, RBAC, CSV formula protection, login lockout).
- `tools/test-bp-rounds.php` — 38 end-to-end checks (multi-office parsing, office alias mapping, ID/name conflict flags, duplicate scan alerts, repeat-reading guards, idempotent commits, RBAC).
- `ocr/test_server.py` — 7 OCR parser unit tests.

---

## Documentation and Deployment

- **[DEVELOPER_GUIDE.md](DEVELOPER_GUIDE.md)** — Full technical handover: architecture, directory layout, PHP-to-Python OCR contracts, database relationships, RBAC rules, cPanel deployment checklist, troubleshooting, extension guide, and pending institutional items.
- **[DEPLOY.md](DEPLOY.md)** — HTTPS mobile camera testing via Cloudflare Quick Tunnel and container deployment (Railway / Docker).
- **[evaluation/README.md](evaluation/README.md)** — Fictional OCR benchmark corpus and accuracy evaluation harness.

### Upgrading Existing Installations

Fresh installs using `database/install.sql` include the complete schema. Existing `deped_medical_v2` databases can apply the additive migrations in order (`upgrade-employee-chart.sql`, `upgrade-next-phase.sql`, `upgrade-consult-intake.sql`, `upgrade-bp-rounds.sql`); all four scripts are safe to rerun. For v1 record migration, see `database/import-v1.sql`.

### Pilot / Production Checklist

Before handling real employee records:
1. Set `'demo_mode' => false` in `app/config.local.php` and start from a clean `database/install.sql` import without `demo.sql`.
2. Point Apache's `DocumentRoot` to `public/` and keep `storage_dir` outside web root.
3. Configure HTTPS, `email_domains`, `mail_from`, and an approved email relay for 6-digit OTP sign-in.
4. Obtain written Clinic Physician sign-off before activating pending policies in `app/clinical_policy.php`.

---

## Attribution and Licenses

- `app/Database.php` and `app/security.php` adapt MIT-licensed database and CSRF code from [Ahmed-Al-Aini/Hospital-Management-System](https://github.com/Ahmed-Al-Aini/Hospital-Management-System). See [reference/UPSTREAM.md](reference/UPSTREAM.md) and [reference/UPSTREAM-LICENSE.txt](reference/UPSTREAM-LICENSE.txt).
- Local `DM Sans` fonts are licensed under the SIL Open Font License ([public/assets/dm-sans-OFL.txt](public/assets/dm-sans-OFL.txt)).
