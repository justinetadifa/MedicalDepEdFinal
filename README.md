<p align="center">
  <img src="public/assets/medical-logo.png" alt="DepEd Regional Office I" width="96">
</p>

# Employee Health Portal

**Department of Education · Regional Office I**

Employees use the portal to complete their Annual Physical Examination (APE) profile, submit medical reports and ask the clinic about their results. Nurses and doctors review the original documents, record assessments and follow up with employees. ICT administrators manage accounts without access to clinical charts through the ICT workspace.

[User manual](USER_MANUAL.md) · [Local setup](#local-setup) · [Developer guide](DEVELOPER_GUIDE.md) · [Deployment guide](DEPLOY.md) · [OCR evaluation](evaluation/README.md)

## How a report moves through the portal

1. **Submit.** In **My health**, an employee selects **Upload results**, chooses the report type and confirms the APE year where applicable. The portal accepts PDF, JPG and PNG files up to 8 MB each, including phone camera captures.
2. **Review.** The report stays pending. Optical character recognition (OCR) can prepare a draft of laboratory readings. A nurse or doctor compares the draft with the original, corrects errors and approves the report. The clinic tracks receipt of paper originals separately.
3. **Follow up.** The employee opens **Records & results** to read approved results, compare measurements over time or start a consultation about a particular finding.

If OCR is unavailable, the clinic can review the original manually or retry extraction later. **Extraction never counts as clinical approval.**

## Workspaces

| Workspace | Who uses it | Main tasks |
| --- | --- | --- |
| **My health** | Employees | Track annual requirements, update a health profile, submit laboratory, ECG and X-ray reports, view personal history and exchange messages with the clinic. |
| **Clinic** | Nurses and doctors | Review reports by division, confirm daily blood pressure readings, document visits and APE assessments, manage consultations and follow-ups, and print clinic records. |
| **ICT** | Administrators | Provision accounts, assign roles, archive personnel, resolve lockouts and inspect audit and mail delivery logs. |

Staff with a linked employee record can switch to **My health** for their own care. Another clinic team member must review their submissions.

## Local setup

> [!IMPORTANT]
> Use fictional records for local testing. Demo mode displays sign-in codes on screen. Keep the demo on a trusted development machine and separate from any database containing employee records.

### Option A · Docker Compose

From the repository root, run the following command on a machine with Docker Compose installed.

```sh
docker compose up --build
```

Open [localhost:8080](http://localhost:8080/) after initialization. The [Compose configuration](docker-compose.yml) starts the portal, OCR and MariaDB with persistent volumes. It enables demo mode, uses development credentials and publishes port 8080 on all interfaces. For local-only access, change the port mapping to `127.0.0.1:8080:8080` before starting.

### Option B · Windows with XAMPP

Use PHP 8.1+ with `pdo_mysql`, `fileinfo`, `curl`, `gd`, `mbstring` and `openssl`, plus MariaDB 10.4+ or MySQL 8.0+. For uploads, set `upload_max_filesize` to at least `8M` and `post_max_size` to at least `12M`. Restart Apache after changing PHP settings.

1. Place the repository in `C:\xampp\htdocs\deped-medical-v2`. Start Apache and MySQL in XAMPP.
2. For a **fresh local demo**, run these commands in **Command Prompt** (`cmd.exe`). The SQL scripts target `deped_medical_v2`. The practice data loads only when both the employee and account tables are empty.

```bat
cd /d C:\xampp\htdocs\deped-medical-v2
C:\xampp\mysql\bin\mysql.exe -u root < database\install.sql
C:\xampp\mysql\bin\mysql.exe -u root < database\demo.sql
```

3. If your database settings differ, copy [the local configuration example](app/config.local.example.php) to `app/config.local.php` and edit the overrides. Keep this file out of Git.
4. Open [the XAMPP portal](http://localhost/deped-medical-v2/public/). The default private storage folder for this layout is `C:\xampp\deped-medical-v2-data`.

### Try the demo

Enter a practice username and choose the six-digit email code option. Enter the **Local practice code** displayed on the verification screen. No mailbox is needed in demo mode.

| Username | Try this first |
| --- | --- |
| `personnel` | Check APE progress and upload a fictional laboratory report. |
| `nurse` or `doctor` | Open **Laboratory results → Division Review Queue** and review the submission. |
| `ict` | Open **User directory** and inspect a fictional employee account. |

Sign out between roles. After clinic approval, sign back in as `personnel` and check **Records & results**.

### Enable OCR on XAMPP

Docker includes OCR. For XAMPP, use Python 3.11 or 3.12 in an isolated environment. Run the following commands from the project root in an Anaconda Prompt.

```bat
conda create -n deped-ocr python=3.12
conda activate deped-ocr
python -m pip install -r ocr\requirements.txt
python ocr\server.py --engine auto
```

Keep the terminal open and check [OCR service health](http://127.0.0.1:8765/health). If the service starts but a report has no extracted values, check the active engine and review the original before retrying.

## Architecture

```text
Browser → public/index.php → PHP application
                             ├── MariaDB or MySQL     accounts, records and audit events
                             ├── Private storage      scans, previews and avatars
                             ├── Python OCR service   reports and blood pressure sheets
                             └── SMTP relay           sign-in codes and notifications
```

The [front controller](public/index.php) checks sessions, workspace permissions and record ownership. [Application modules](app/) handle clinical workflows and server-rendered screens. [Browser assets](public/assets/) provide camera capture, interactive charts and appearance settings. The [OCR service](ocr/server.py) exposes `/health`, `/extract` and `/extract-bp-sheet`.

## Testing

Use an isolated development database server. Run the PHP integration suites from the project root with MariaDB running. The suites exercise account security, privacy controls, follow-ups, consultation workflows and blood pressure rounds.

```bat
C:\xampp\php\php.exe tools\test-security-hardening.php
C:\xampp\php\php.exe tools\test-privacy-operations.php
C:\xampp\php\php.exe tools\test-followups.php
C:\xampp\php\php.exe tools\test-next-phase.php
C:\xampp\php\php.exe tools\test-bp-rounds.php
```

Run the parser tests and challenge cases in the Python environment. The final command also requires the running OCR service.

```bat
python -m unittest ocr.test_server
python tools\evaluate-ocr-challenges.py
python tools\evaluate-ocr.py --split held_out
```

The included reports are fictional. Use the [evaluation protocol](evaluation/README.md) to measure accuracy on authorized, de-identified clinic reports before drawing conclusions about real-world performance.

## Deployment and maintenance

### Before using employee records

- Start with a clean schema. Skip `demo.sql`, disable demo mode and use a dedicated database account. Review the [production configuration example](app/config.production.example.php).
- Serve only `public/` over HTTPS. Keep scans outside the web root, enable storage encryption and store the recovery key separately from backups.
- Configure allowed email domains and SMTP delivery. Set the same `OCR_SHARED_SECRET` in PHP and the OCR service.
- Verify workspace access and test backup restoration. Obtain clinic approval before enabling pending rules in [clinical policy](app/clinical_policy.php).

For a clean installation with demo mode disabled, replace the example email and name below with the authorized ICT administrator’s details. The new account signs in by email code. Use **User directory** to provision additional accounts.

```bat
C:\xampp\php\php.exe tools\provision-account.php ict@deped.gov.ph ict "ICT Administrator"
C:\xampp\php\php.exe tools\security-check.php
C:\xampp\php\php.exe tools\backup-portal.php --dest=C:\backups\deped-health --encrypt
```

### Upgrade an existing installation

Back up the database, private files and recovery key before changing the schema. Review [database scripts](database/) for any legacy upgrades your installation needs. Check migration status first, then apply pending migrations and encrypt legacy plaintext scans where applicable.

```bat
C:\xampp\php\php.exe tools\migrate.php --status
C:\xampp\php\php.exe tools\migrate.php
C:\xampp\php\php.exe tools\encrypt-existing-scans.php
```

For older v1 records, review [the v1 import script](database/import-v1.sql) separately. See the [developer guide](DEVELOPER_GUIDE.md) for database relationships, service contracts and troubleshooting.

## Attribution

- The database and CSRF helpers adapt MIT-licensed code from [Ahmed-Al-Aini/Hospital-Management-System](https://github.com/Ahmed-Al-Aini/Hospital-Management-System). See the [upstream notes](reference/UPSTREAM.md) and [license](reference/UPSTREAM-LICENSE.txt).
- DM Sans is distributed under the [SIL Open Font License](public/assets/dm-sans-OFL.txt).
