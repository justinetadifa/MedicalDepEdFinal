# DepEd Employee Health

A PHP and XAMPP baseline for DepEd Regional Office I. The Clinic, Personnel, and ICT workspaces use one employee roster. This package uses fictional practice data.

## Start in XAMPP

Use XAMPP with PHP 8.1 or newer. Enable PDO MySQL and Fileinfo. Enable cURL for Python extraction.

1. Extract the ZIP. Move the **deped-medical-v2** folder to **C:\xampp\htdocs\deped-medical-v2**.
2. Start **Apache** and **MySQL** in XAMPP Control Panel.
3. Open [phpMyAdmin](http://localhost/phpmyadmin/). Use **Import** to run **database/install.sql**. Import **database/demo.sql** next. This creates the **deped_medical_v2** database and a small fictional roster. You can rerun the installer and the demo import after setup.
4. Open [Employee Health](http://localhost/deped-medical-v2/public/). Choose **Nurse**, **Doctor**, **Personnel**, or **ICT staff**, then enter the local practice code shown on the next page.

If you use a custom MariaDB password or port, copy **app/config.local.example.php** to **app/config.local.php**. Set the needed values and keep the file private. For port 8080 on Apache, add **:8080** to the localhost URLs. Report originals default to **C:\xampp\deped-medical-v2-data**, outside **htdocs**.

To allow uploads up to 8 MB, check **upload_max_filesize** and **post_max_size** in XAMPP's PHP settings. Use **8M** and **12M** respectively if your current limits are lower. For image OCR, use a PHP **max_execution_time** of at least **60** seconds. Restart Apache after editing **php.ini**.

## Practice the clinic workflow

1. Sign in as **Personnel**. Open **Upload lab report → Load sample report** to submit Mara Santos's fictional lab file. It shows **Pending**.
2. Sign out and select **Nurse**. Open the sample from the review queue. Compare the original to the editable fields. Make a correction if needed. Confirm that you checked the employee and values, then select **Approve report**.
3. Open **Details** to mark the paper original received. You can record receipt before or after digital approval. Sign in as Personnel to see **Submitted**, the reviewed readings, and **Print / Save PDF**.
4. Open **Annual physical exams** in the clinic workspace. Use year **2026** for the provided examples. The profile, lab submission, and clinician assessment remain separate.
5. Choose **Record visit** to see the vital signs, clinical notes, disposition, and guidance fields. Use the saved visit's print views for the F010-style register and F023-style examination record. Signatures have fields for clinic completion. Use **Reports & exports** for APE totals by office and monthly services and referrals.

Personnel accounts are restricted to their linked record. The ICT workspace is a read-only account directory. Only the guidance entered for the employee and the follow-up date are displayed from a clinic visit. The doctor workspace can record prescribed medicines in the visit.

### Employee chart and report review

Go to **Clinic → Employees → Open chart**. **Medical History** opens the APE profile and clinician assessment. **Laboratory Results** groups approved readings by panel and test, with test-name and inclusive result-date filters. SI and conventional readings for one test share a report entry and retain their own units and references. **Treatment Record** opens existing clinic visits and follow-ups.

**Upload report** accepts a laboratory report, X-ray, ECG, or other clinical report such as cytology. Use the same form for a file or camera capture. The review queue labels unfamiliar layouts and unavailable extraction as **Manual review**. X-ray, ECG, and other clinical reports use **Attachment review**. Open the original to verify the employee, type, date, and any printed results. Use **Save draft** to keep edits Pending. **Approve report** changes the report to Submitted. Record paper receipt separately in report details.

### Upgrade an existing MariaDB installation in phpMyAdmin

1. Export a database backup and back up the configured private originals directory.
2. In phpMyAdmin, select **deped_medical_v2**, open **Import**, and run **database/upgrade-employee-chart.sql**. For a custom database name, update the script's `USE` statement to match.
3. Confirm that `reports` has `document_type` and `document_check`, and that `report_results` has `panel`, `reference_range`, and `remark`. Reopen the portal. The migration is safe to rerun.

The installer includes these columns for new installations. Existing result rows keep their original fields. The chart infers a panel from familiar test names for earlier records and shows **Unclassified** when the panel is ambiguous.

### Demo commands for a new local practice database

From **Command Prompt**, start Apache and MySQL if they are stopped. Import the installer and seed only on a practice installation. The seed adds fictional data when the roster and accounts are empty.

~~~bat
cd /d C:\xampp\htdocs\deped-medical-v2
start "" C:\xampp\xampp-control.exe
C:\xampp\mysql\bin\mysql.exe -u root < database\install.sql
C:\xampp\mysql\bin\mysql.exe -u root < database\upgrade-employee-chart.sql
C:\xampp\mysql\bin\mysql.exe -u root < database\demo.sql
start "" http://localhost/deped-medical-v2/public/
~~~

Use the XAMPP control panel to start **Apache** and **MySQL** before the import commands. For an existing Conda environment with Tesseract installed, run the following in **Anaconda Prompt**. The Python setup below covers first-time installation.

~~~bat
cd /d C:\xampp\htdocs\deped-medical-v2
conda activate deped-ocr
python ocr\server.py --engine tesseract
~~~

## Run Python from VS Code

The demo opens without Python. A regular upload can still be reviewed manually whenever the extraction service is offline. Load the supplied sample in a fresh database if you want to test its extraction and save it as a new report.

1. In VS Code, open **C:\xampp\htdocs\deped-medical-v2** using **File → Open Folder**. Install the recommended Microsoft **Python** extension when prompted.
2. Open **Anaconda Prompt** and run these commands. An existing compatible Conda environment also works.

~~~bat
cd /d C:\xampp\htdocs\deped-medical-v2
conda create -n deped-ocr python=3.12
conda activate deped-ocr
python -m pip install -r ocr\requirements.txt
python ocr\server.py
~~~

3. Keep that terminal open. [OCR health check](http://127.0.0.1:8765/health) should return **ready**. To run it inside VS Code, choose **Python: Select Interpreter** from the Command Palette with **Ctrl + Shift + P**, choose **deped-ocr**, then use **Run and Debug → Run local clinic OCR**.

Python and PHP run as separate local programs. PHP sends the file to **POST /extract** on port **8765**. Python returns the report fields, result rows, and warnings as JSON. The clinic verifies them before approval.

If a Pending laboratory draft went to manual review while OCR was offline, start the service and reopen the draft as a nurse or doctor. Select **Retry OCR** beside **Editable results** before entering readings. It reads the attached original on the same draft. The button is available while the draft has no saved result rows.

### Photos, USB document cameras, and scanned PDFs

The base Python setup extracts text from PDFs. For photos and scanned PDFs, install an image OCR engine. With an existing Tesseract installation on PATH, start **python ocr\server.py --engine tesseract**. For PaddleOCR, use the same Conda environment.

~~~bat
python -m pip install paddlepaddle==3.2.0 -i https://www.paddlepaddle.org.cn/packages/stable/cpu/
python -m pip install -r ocr\requirements-paddle.txt
python ocr\server.py --engine paddle
~~~

Stop an earlier Python server with **Ctrl + C** before switching. PaddleOCR can download its pretrained models on the first image pass. Upload **samples/northstar-report.png** to try image extraction. If the same PDF sample is already in your records, use the PNG to try another file.

Connect the camera and choose **Use camera** on the upload screen. Allow the browser to use it. Select the USB camera in the camera list, then use **Capture page**. A flatbed scanner can save a PDF or image for upload. Image OCR checks for obviously blurry, blank, or low-resolution pages. Use the manual-entry form for a readable report whose layout the parser does not recognize. Larger reports can be split into up to five pages per upload for extraction.

## Enable DepEd email OTP with your ICT team

Practice accounts use **example.test**. For an approved local pilot, start with **database/install.sql** on a clean database. Set **demo_mode** to **false** in **app/config.local.php**, confirm the allowed **email_domains**, and set **mail_from** to the authorized sender. Configure the machine's PHP mail transport to use the approved relay. The code expires after five minutes and allows five verification attempts. Test delivery to a pilot mailbox with ICT before use.

Provision accounts from the project folder. First create a nurse or doctor account, sign in, and use the clinic's employee directory to add any personnel records. Link each personnel account to the correct employee ID.

~~~bat
C:\xampp\php\php.exe tools\provision-account.php nurse@deped.gov.ph nurse "Clinic nurse"
C:\xampp\php\php.exe tools\provision-account.php employee@deped.gov.ph personnel "Employee Name" EMP-0147
~~~

The examples use sample addresses. This starter runs on localhost. Review server configuration, backups, approved email delivery, upload storage, and role assignments before using employee records. Trial OCR against de-identified reports from the actual labs, checking the test name, value, unit, and date before measuring against the 97% target.

## Moving records from the first ZIP

The v2 folder and database use different names so you can keep the first ZIP and its records. If you saved reports in the first version, back up its database and originals. Run **database/import-v1.sql** on a fresh v2 database after **install.sql**, before adding demo data. Copy the old original reports and their previews from **C:\xampp\deped-medical-data** to the configured v2 storage folder. The import preserves records and previous review labels. Provision the new role-based accounts afterward.

For a future export from the legacy clinic system, use the stable employee number and the legacy report ID as external keys. Scope report IDs by source system if combining multiple exports. Stage files in private storage and retain the mapping to the generated portal report ID.

| Legacy export | Portal import mapping |
|---|---|
| Employee ID, name, office, position | Match `employees.employee_no`, then use `employees.id` as the employee foreign key. Reconcile unmatched or duplicate IDs before importing. |
| Employee ID, APE year, APE date, history, clinician assessment and assessment date | Map to `ape_profiles` by `employee_id + ape_year`, including `assessment_date`, history fields, `clinical_assessment`, and `assessed_at`. |
| Employee ID, report ID, printed report number, result date, facility, type, review date, paper receipt date | Map to `reports` by employee and source report ID. Keep the source-to-portal ID lookup, then map to `report_no`, `report_date`, `laboratory`, `document_type`, `reviewed_at`, and `paper_received_at`. Use Reviewed only when the legacy approval is documented. |
| Report ID, row order, panel, printed test, measured value, unit, reference, flag or remark | Map to `report_results` by portal `report_id + row_order`. Put SI and conventional values on separate rows with the same test name. Preserve blank cells and printed text. |
| Report ID, original filename, MIME type, binary file, SHA-256 | Keep the binary in the configured private directory under a generated `storage_key`, and store `source_name`, `source_mime`, and `source_hash` on the report. Keep a manifest linking each legacy report ID to its original file and checksum. |
| Employee ID, legacy visit ID, visit date, clinical notes, treatment, disposition, follow-up date | Map to `visits` using the resolved employee ID and keep a legacy visit ID to portal visit ID lookup. |

## Key modules and recent upgrades

- **Unified DepEd Sign-In & Account Security (`?page=login`, `?page=security`)**: Supports DepEd email + password (with temporary lockout after 5 consecutive failed attempts) or 6-digit email OTP sign-in, employee-first self-registration across the 21 official DepEd RO I offices, and an in-app Change/Set Password screen.
- **Swiss MedTech Employee Dashboard & Mobile Bottom Navigation (`?page=health`)**: Interactive anatomy overview, traceable clinician-verified findings with explicit reference-range comparisons, and a floating mobile bottom navigation dock across Employee, Clinic, and ICT workspaces.
- **Pre-Consultation Check-In & Clinic Consultations (`?page=checkin`, `?page=consults`, `?page=consult`)**: Finding-anchored employee check-in with urgent red-flag banner, conversational triage workspace with strict SQL exclusion of private clinic internal notes from employee views, doctor escalation, quick-reply composer, and transactional prefilled SOAP visit linkage.
- **Division & Office Categorized Clinical Reports (`?page=reports`)**: Clinic reports organized hierarchically by DepEd Regional Office I Division → Specific Office/Unit with live pending counts, division category pills, grouped office filter, and collapsible queue cards.
- **Clinic CSV Exports & ICT User Directory (`?page=accounts`)**: Role-scoped clinic CSV exports (`export_ape`, `export_summary`, `export_consults`) with formula-injection protection, plus ICT controls for role assignment, employee linking, and account enable/disable.
- **Local RapidOCR Service (`ocr/server.py`)**: Geometry-aware laboratory table extraction with panel inference, uncertainty flags, and offline manual-review fallback (`python ocr\server.py --engine auto`).

### Database upgrades & verification tests

For an existing `deped_medical_v2` installation, run **database/upgrade-employee-chart.sql** and **database/upgrade-next-phase.sql** (both additive and safe to rerun). Fresh installations using **database/install.sql** already include the complete schema.

~~~bat
C:\xampp\php\php.exe tools\test-next-phase.php
python -m unittest ocr\test_server.py
~~~

## Main files

| File | Purpose |
|---|---|
| public/index.php | Session and role checks, route loading, and clinic CSV exports |
| app/actions.php | Form handlers for reports, APE, visits, consultations, ICT directory, and password updates |
| app/clinical.php | APE and official SOAP visit logic |
| app/clinical_flags.php & app/clinical_policy.php | Traceable lab/vital reference-range comparisons and versioned clinical policies |
| app/consultations.php | Atomic check-in creation, triage queue, strict internal-note separation, and SOAP linkage |
| app/records.php | Lab report drafts, division/office grouping, review, search, and comparisons |
| app/screens and public/assets | Workspace screens, conversational consultation UI, forms, and print styles |
| app/scans.php and ocr/server.py | Local scan intake and geometry-aware RapidOCR/PDF extraction |
| database/install.sql & upgrade-*.sql | MariaDB / MySQL schema and additive upgrades |
| tools/test-next-phase.php | 52-test integration suite covering findings, consultations, RBAC, exports, and auth |
| reference/UPSTREAM.md | Pinned MIT PHP repository, source, and license |

- [Apache Friends XAMPP Windows FAQ](https://www.apachefriends.org/faq_windows.html)
- [VS Code Python environments](https://code.visualstudio.com/docs/python/environments)
- [PHP mail configuration](https://www.php.net/manual/en/mail.configuration.php)
- [PaddleOCR installation and quick start](https://www.paddleocr.ai/v3.3.0/en/quick_start.html)
