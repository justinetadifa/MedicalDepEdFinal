# DepEd Regional Office I — Employee Health Portal
## Official User Manual

**Agency:** Department of Education — Regional Office I (San Fernando City, La Union)  
**Operating Unit:** Medical & Dental Unit (Clinic) and Office of the Regional Director — ICT Unit  
**Data Privacy Notice:** All personal and medical records in this portal are protected under the **Data Privacy Act of 2012 (Republic Act No. 10173)**.

---

## Table of Contents

1. [About the Portal & User Roles](#1-about-the-portal--user-roles)
2. [Signing In, First-Time Setup & Privacy Consent](#2-signing-in-first-time-setup--privacy-consent)
3. [Guide for DepEd Employees (My Health Workspace)](#3-guide-for-deped-employees-my-health-workspace)
4. [Guide for the Clinic Team — Doctor & Nurses (Clinic Workspace)](#4-guide-for-the-clinic-team--doctor--nurses-clinic-workspace)
5. [Guide for ICT Administrators (User Directory & Security Audit)](#5-guide-for-ict-administrators-user-directory--security-audit)
6. [Account Security, Privacy & Session Rules](#6-account-security-privacy--session-rules)
7. [Quick Reference: File Limits & Supported Formats](#7-quick-reference-file-limits--supported-formats)
8. [Troubleshooting & Frequently Asked Questions](#8-troubleshooting--frequently-asked-questions)

---

## 1. About the Portal & User Roles

The DepEd RO I Employee Health Portal centralizes Annual Physical Examination (APE) profiles, laboratory/ECG/X-Ray reports, Daily Blood Pressure (BP) Rounds, official clinic consultations, and treatment visits in one private system.

Every portal account is provisioned by the **DepEd RO I – ICT Unit (ORD)**. Public self-registration is disabled.

| Role | Workspace | What You Can Do | Privacy Boundary |
|---|---|---|---|
| **DepEd Employee** (`personnel`) | **My Health** | View your own APE profile, approved lab/ECG/X-Ray results, biomarker trends, BP history, and Past Medical History; upload scans; message the clinic; print your approved lab reports and APE profile. | Can view **only your own** records. Cannot view clinic internal notes or other employees' data. |
| **Clinic Team — Doctor & Nurses** (`doctor`, `nurse`) | **Clinic** *(Shared Workspace)* | Identical full clinic access for the 3-person Medical & Dental Unit (1 Doctor + 2 Nurses): review and approve uploaded reports, track paper originals, run Daily BP Rounds, manage APE profiles and assessments, record official SOAP visits (with prescriptions and License/PTR), manage/diagnose/close consultations, track overdue/upcoming follow-ups and preventive recalls, print F010/F023/APE/Lab forms, and export clinic CSVs. | Cannot approve your own personal lab report or triage your own personal consultation. Every action records your exact name and role. |
| **ICT Admin** (`ict`) | **User Directory & Audit** | Provision DepEd accounts, assign Permanent / COS / JO classification, assign workspace roles, issue unique temporary passwords, enable/disable accounts, unlock password lockouts, and review/export metadata-only RA 10173 audit and email logs. | **Zero access to clinical records.** ICT can never view lab results, scans, visits, diagnoses, or consultations. |

> **Switching Workspaces (Doctor, Nurses & ICT Admin):** Every DepEd RO I Doctor, Nurse, and ICT Admin has a linked employee record and a one-click workspace switcher (**My Health** ↔ **Clinic Workspace** / **ICT Workspace**) in the top bar, Account & security page, mobile menus, and Welcome screen. Use **My Health** whenever you need to upload or view your *own* personal laboratory, ECG, X-Ray, or APE records.

---

## 2. Signing In, First-Time Setup & Privacy Consent

### 2.1 Signing In with Password or 6-Digit Email Code

1. Open the portal URL in a modern browser (Chrome, Edge, or Safari on desktop or mobile).
2. On mobile, tap **Continue with DepEd email**. On desktop, the sign-in form appears immediately on the right side.
3. Enter your official DepEd username (the `@deped.gov.ph` suffix is attached automatically, or you may paste your full email address).
4. Choose one of two sign-in methods:
   - **Password Sign-In:** Enter your password and click **Sign in**.
   - **6-Digit Email Code (OTP):** Click **Sign in with 6-digit email code**, check your DepEd email inbox for the single-use code (valid for 5 minutes), enter the 6 digits, and click **Verify & sign in**.

### 2.2 Post-Login Prompts (First-Time Users)

1. **Login Confirmation:** After signing in, a confirmation dialog displays your signed-in account. If you are still using a temporary password issued by ICT, you will be prompted to **Change password** or **Change later**.
2. **RA 10173 Data Privacy Consent (`Your privacy matters.`):**
   - On your first sign-in (or whenever the privacy notice version is updated), review the privacy statement.
   - Click **Read our Privacy Notice →** to expand and read how your health data is collected, encrypted, and protected.
   - Check **I agree to the collection and processing of my data**, then click **Agree & continue**.
   - Your consent timestamp and notice version are recorded on your account and shown in **Account & security**. Click **Sign out** if you decline.
3. **Quick-Jump Welcome Screen:** Choose a shortcut (such as *Complete APE profile* or *Upload lab reports*) or click **Open workspace**.

### 2.3 Changing Your Temporary Password

1. Click your **profile photo / name** in the top-right corner (or the **Update** banner at the top) to open **Account & security**.
2. Under **Update password**, enter your current temporary password and choose a personal password that meets all three rules:
   - At least **8 characters**
   - At least **1 uppercase letter (A–Z)**
   - At least **1 number (0–9)**
3. Click **Update password**. Changing your password automatically signs out any other browsers or devices using your account.

---

## 3. Guide for DepEd Employees (My Health Workspace)

### 3.1 My Health Dashboard
Your home screen summarizes:
- **APE Progress Card:** Shows how many of the 3 annual steps are complete (*Health Profile*, *Lab Results*, and *Clinic Assessment*) for the selected year (`2026`, `2025`, `2024`).
- **Latest Vitals & Blood Pressure Trend:** Displays your latest clinician-recorded BP, pulse/BMI, and interactive Blood Pressure trend chart combining clinic visits and Daily BP Rounds.
- **Biomarker Snapshot & Quick Actions:** One-tap shortcuts to **Scan & upload**, **Ask clinic**, **Laboratory**, **ECG**, **X-Ray**, **Treatment**, and **APE Profile**.

### 3.2 Completing & Printing Your APE Health Profile
1. Open **APE Profile** (from the dashboard card or **Medical history**).
2. Select the **APE year** near the top of the page.
3. Review **Personal details**, **Measurements** and **Medical history**. Enter weight in kilograms. For height, select **cm** for whole centimeters or **m** for meters with up to two decimal places. Switching units converts the current value automatically. For example, 162 cm is 1.62 m.
4. Choose **Save health profile**. On a phone, the button stays above the navigation bar after an edit. Dismiss the keyboard to see it.
5. Choose **Print / Save PDF** at the top right, labelled **PDF** on smaller screens. Select **Save as PDF** in your browser’s print dialog to save a copy.

### 3.3 Uploading Laboratory, ECG, or X-Ray Reports
1. Open **Upload results** (bottom dock on mobile, top navigation on desktop).
2. Select the **Document Type** (*Laboratory*, *ECG*, or *X-Ray*) and **APE Year**.
3. Choose either:
   - **Capture with camera** *(uses your phone rear camera or webcam with a full-page preview and Retake option before submitting)*, or
   - **Choose files** *(select one or more PDF, JPG, or PNG files up to 8 MB each)*.
4. Click **Upload**. The portal validates the file, checks for duplicates (identical files already uploaded are linked automatically without creating duplicates), encrypts the scan on the server, and extracts readings automatically when OCR is available.
5. For laboratory reports, open **View original scan** and check the extracted values, units and reference ranges. Leave unclear values blank. Choose **Save draft** to finish later under **Records**, or **Submit to clinic** to send the report and original scan. Submit each file separately. ECG and X-ray uploads go directly to the clinic.
6. Check highlighted fields against the original. A highlight may indicate an unclear digit, a missing decimal point or a unit that differs from the printed range. The portal leaves the value unchanged.
7. Follow **Draft → Submitted → Under review → Approved** on the report. While **Edit readings** is available, use it to fix a submitted reading and choose **Submit corrections**. Starting clinic review pauses employee edits.
8. Open the bell in **My Health** for review, correction and approval updates. If the clinic requests a correction, open the alert or find the report under **Records**. Read **Message from the clinic**, compare your entries with **View original scan**, then choose **Resubmit to clinic**. The same report and scan go back to the clinic.

> **Tips for clear camera scans:** Place the report flat on a well-lit surface, capture the entire page including test names, values, units, and reference ranges, and retake if the preview looks blurry or cut off.

### 3.4 Viewing Approved Results, Biomarker Trends & Past Medical History
- **Records & results (`Diagnostics`):** Browse your approved **Laboratory** panels (*Chemistry*, *Hematology*, *Urinalysis*, *Endocrinology*), **ECG** records (with digital summary), **X-Ray** records (with zoomable lightbox viewer), and **Treatment** summaries.
- **Interactive Biomarker Trends:** Open the **Trends** view under Laboratory to inspect multi-date SVG charts with shaded printed reference bands. Hover, tap, or use keyboard arrows on any point to view exact values, change from the previous reading, laboratory name, source report link, and a direct **Discuss with clinic** button.
- **Printing Approved Lab Results:** Open any approved laboratory report and click **Print / Save as PDF**. *(Pending unreviewed drafts cannot be printed.)*
- **Medical History:** View your chronological timeline across APE cycles, visits, labs, and confirmed Daily BP Rounds.

### 3.5 Requesting an Online Consultation (Typing or Voice Dictation)
1. Open **My consultations** → click **New consultation** *(or click **Discuss with clinic** directly from an approved lab result or biomarker chart)*.
2. Select your reason for consultation and review your prefilled health history summary (updating any current symptoms, medications, or allergies for this check-in).
3. You may either **type** your concern or click **Dictate** (choose **EN** for English or **FIL** for Filipino/Tagalog in Chrome, Edge, or Safari over HTTPS) to transcribe your voice directly into the editable box. Always review and edit transcribed text before submitting.
4. If you report urgent red-flag symptoms (such as chest pain, shortness of breath, severe headache with blurred vision, or fainting), follow the on-screen urgent medical notice immediately.
5. Submit your request. You can read clinic replies (or click **Listen** to hear clinic guidance read aloud offline) and send follow-up replies in **My consultations**. *(Private clinic internal notes and unshared working drafts are never mixed into your thread.)*

---

## 4. Guide for the Clinic Team — Doctor & Nurses (Clinic Workspace)

The **Doctor** and **2 Nurses** share the exact same **Clinic Workspace** and capabilities. Every saved review, visit, diagnosis, and printout automatically attributes the staff member's name and role.

### 4.1 Clinic Overview & Quick Jump (`Ctrl + K`)
- **Overview (`?page=clinic`):** Displays pending laboratory reviews, monthly clinic visits, active consultations, APE completion metrics, and activity charts.
- **Quick Jump (`Ctrl + K` or `Find employee` button):** Press `Ctrl + K` from any clinic page to search any employee by name, Employee ID, or office and jump directly to their **Chart**, **APE Profile**, **Medical History**, or **New Visit**.

### 4.2 Reviewing & Approving Lab, ECG, and X-Ray Reports
> **Strict Workspace Separation:** Employees upload their own Lab, ECG, and X-Ray scans inside **My Health**. The Clinic Workspace focuses strictly on reviewing, approving, interpreting, and tracking submitted results. When a Doctor or Nurse needs to upload their *own* personal lab result, click **My Health** in the top bar to switch to their personal Employee Workspace (another clinic teammate will review and approve it).

1. Open **Overview** or **Laboratory results → Division Review Queue**. **Latest lab submissions** shows the three most recent submissions or corrections. The bell shows the employee’s photo or initials and division. With four or more updates, use **All**, **Unread**, **Submitted** or **Corrections**. Corrections includes resubmissions. Choose **Show more** for older updates. **Mark all read** applies to all pages in your own workspace and leaves the review queue unchanged. Unsent employee drafts are private.
2. Click **Review** on any `Pending` report to open the side-by-side workspace:
   - **Left side:** Zoomable original scan or PDF preview (decrypted transparently from encrypted storage).
   - **Right side:** Editable report metadata (date, lab name, report number, panel) and extracted test rows.
3. For an employee lab scan, choose **Start review** to notify the employee and pause their edits. Opening the report alone leaves it unchanged. Compare every value, unit and printed reference range with the scan, including highlighted fields.
4. If the Python OCR service was offline during upload, click **Retry OCR** while the report is still pending.
5. Click **Save draft** to preserve work in progress. If the employee needs to correct the report, expand **Return for correction**, describe what to check and choose **Return to employee**. Track it under **Returned** until the employee resubmits. When verification is complete, check the confirmation box and click **Approve report** to release the results.
6. **Paper Original Tracking:** Once the employee submits the hard-copy lab result to the clinic, open the report and click **Mark paper original received** (tracked independently of digital approval).
7. **Interpretations:** Use **Laboratory / ECG / X-Ray → Interpretation** to record and update clinical impressions per report.

> **Self-Approval Safeguard:** Clinic staff cannot approve their own personal laboratory reports. Another member of the clinic team must review and approve them.

### 4.3 Running Daily BP Rounds (`Treatment & Consults → Daily BP Rounds`)
1. Open **Daily BP Rounds** (`?page=bp_rounds`).
2. Select an optional fallback office and measurement date, then click **Upload BP sheet** or **Use camera** (supports multi-office printed or handwritten sheets with combined `118/76` or separate Systolic/Diastolic columns). You can also click **Start manual draft** if no paper sheet is attached.
3. Review the **Split Division Review** screen:
   - **Desktop:** Zoomable original sheet on the left, editable division cards on the right.
   - **Mobile:** Toggle between **Original** and **Review** tabs without losing edits.
4. Resolve any rows marked **Needs review** (ambiguous employee names, name/ID conflicts, unclear handwritten digits, missing dates, or same-day repeat checks):
   - Use the searchable employee picker to assign the exact employee.
   - Fill in any blank unclear digits by reading the original scan.
   - For legitimate same-day repeat BP measurements, check **Record repeat**.
   - Exclude stray/non-employee rows or add a missed row as needed.
5. Click **Mark division reviewed** on each verified division card (editing a reviewed row automatically reopens the card for re-confirmation).
6. Click **Save reviewed readings** once to commit all reviewed divisions into employees' `vital_readings` history. Unreviewed cards remain safely saved as drafts, and retries cannot create duplicate readings.

### 4.4 Managing APE Roster, Employee Charts & Clinic Visits
- **Annual Physical Exams (`Exams & Summaries → Annual Physical Exams`):** Filter by year, search by name/ID/office, track profile/lab/assessment checkpoints, open any employee's APE profile to record **Clinician assessment** notes, or click **Export CSV**.
- **Employee Directory & Chart (`Employees → Open chart`):** Search the DepEd RO I roster to inspect an employee's complete history across labs, biomarker trends, ECGs, X-Rays, BP readings, and clinic visits. *(New DepEd employees are provisioned exclusively through **ICT → User Directory**.)*
- **Recording Official SOAP Visits (`Treatment & Consults → Record Treatment / Visit`):**
  1. Select the employee, visit date, reason, chief complaint, and vital signs.
  2. Document Subjective, Objective, Assessment, Plan, Treatment, **Prescribed medicines**, Disposition, Follow-up date, **Physician license no. / PTR no.**, and optional **Shared guidance** (only shared guidance and follow-up date appear in the employee's workspace; clinical SOAP notes remain private to clinic staff).
  3. Click **Save visit**.
- **Official Printouts (`Print / Save as PDF`):**
  - **F023 Health Examination Record:** Open any visit → **Print F023-style record**.
  - **F010 Treatment Register:** Open **Treatment Records** or a visit → **Print F010-style register** (daily or monthly).
  - **APE Health Profile & Assessment:** Open an employee's APE Profile → **Print / Save PDF**.
  - **Approved Lab Results:** Open an approved lab report → **Print / Save as PDF**.

### 4.5 Managing Employee Consultations (`Treatment & Consults → Consultations Queue`)
1. Open the **Consultations Queue** (automatically prioritized with urgent/red-flag cases at the top). Filter by *Active*, *Urgent*, *Escalated*, *Waiting employee*, or *Resolved*, or click **Export CSV**.
2. Open a case to view the employee's concern, attached lab/BP finding snapshot (plus newer readings if available), and prefilled APE health history.
3. Available clinic actions (all private documentation stays hidden from employees):
   - **Send guidance to employee:** Posts a public reply and optionally sets status to *Waiting on employee* with a follow-up date.
   - **Private Clinical Assessment:** Record private assessment notes, working or confirmed diagnosis, clinical plan, prescribed medicines, and follow-up date. Use **Copy plan to guidance box** when ready to share patient-friendly advice.
   - **Internal Clinic Note / Escalate to Doctor:** Coordinate privately among the 3-person clinic team (employees never see internal notes).
   - **Disposition:** Click **Open prefilled SOAP visit** to convert the consultation into an official clinic visit (auto-links and closes the consultation once saved), or click **Close consultation** with an optional closing message.

### 4.6 Tracking Follow-Ups & Preventive Recall (`Treatment & Consults → Follow-Ups & Recall`)
1. Check the **Follow-ups & preventive recall** panel on the **Clinic Overview** dashboard (or open **Treatment & Consults → Follow-Ups & Recall** / `?page=followups`).
2. The queue automatically prioritizes:
   - **Overdue & Due Within 7 Days:** Scheduled follow-up dates from clinic visits and active consultations.
   - **Preventive Recall:** Employees with a recent elevated BP reading (≥ 140/90 mmHg within 90 days) or a recently approved laboratory report flagged outside its printed reference range (pending unreviewed drafts are excluded).
   - **Upcoming:** Scheduled follow-ups beyond 7 days.
3. Filter by priority bucket, DepEd Division, or employee name/ID/finding, or click **Export CSV** to download an outreach list.
4. Click **Record visit** on any row to open a prefilled clinic visit form for that employee. Recording a newer clinic visit (or a newer normal BP reading for BP recalls) automatically clears the item from the queue.

---

## 5. Guide for ICT Administrators (User Directory & Security Audit)

ICT Administrators manage accounts, role assignments, and RA 10173 security compliance with **zero access to clinical records**.

### 5.1 Provisioning a New DepEd Employee Account (`Directory`)
1. Open **User directory** (`?page=accounts`).
2. In the **ICT Provisioning Console**, enter:
   - **First name, Middle name (optional), Last name** *(automatically formatted in ALL CAPS)*
   - **DepEd Email Username** *(paired with `@deped.gov.ph`)*
   - **Sex** and optional **Employee ID** *(auto-generated if left blank)*
   - **Employment Classification:** Choose **Permanent** (Plantilla) or **Non-Plantilla** (*COS* or *Job Order*)
   - **Designated Office (DepEd RO I)** and **Assigned Workspace Access** (*Employee*, *Clinic Nurse*, *Clinic Doctor*, or *ICT Admin*)
   - **Unique Temporary Password:** Pre-filled with a cryptographically random `Dep-XXXX-XXXX` password (click **New** to generate another).
3. Click **Add DepEd Account** and securely hand the unique temporary password to the employee. They will be prompted to replace it upon first sign-in.

### 5.2 Managing Existing Accounts (`Directory`)
Use the search bar and classification filters (*All*, *Permanent*, *Non-Plantilla*, *COS*, *JO*) to locate accounts and perform:
- **Update Employment Classification:** Change between Permanent, COS, and JO and click **Set**.
- **Assign Workspace Access:** Update role (`personnel`, `nurse`, `doctor`, `ict`) and click **Save** *(automatically revokes the user's active sessions so the role change takes effect immediately; the system prevents removing the last active ICT Admin)*.
- **Link / Unlink Employee Record:** Connect a Clinic or ICT staff account to their personal employee row so they can switch into **My Health**.
- **Issue Temp PW:** Generates a brand-new unique temporary password, forces a password change on next sign-in, and revokes existing sessions.
- **Disable / Enable:** Disabling an account immediately terminates its active sessions.

### 5.3 Security & RA 10173 Audit Console (`Security & audit`)
Open **Security & audit** (`?page=audit`) from the top navigation bar (or **Audit** in the mobile bottom dock):
- **KPI Summary Strip:** Tracks active password lockouts, 24-hour/7-day record accesses, 7-day CSV exports, and 7-day outbound email delivery totals.
- **Active Password Lockouts:** Displays accounts currently throttled by brute-force protection (5 failures from one IP or 12 failures across rotating IPs trigger a 15-minute cooldown). Click **Unlock** beside a verified employee's email to restore immediate sign-in access.
- **RA 10173 Record Access Trail:** Search and filter metadata-only logs of record views, original scan views/downloads, printable views, and CSV exports by actor, role, activity type, and date range. Click **Export Audit CSV** to download a compliance report for Data Privacy Officer or COA review. *(Zero clinical values, notes, or diagnoses ever appear here.)*
- **Outbound Email Delivery Log:** Diagnose OTP and clinic notification delivery (`Sent`, `Failed`, `Demo`) by recipient domain, transport, and non-sensitive error code without exposing OTP codes or email bodies.

---

## 6. Account Security, Privacy & Session Rules

Open **Account & settings** (click your profile photo/name in the top-right corner) at any time to manage:

- **Display & Accessibility (Dark Mode, Text Size, High-Contrast & Colorblind-Safe):**
  - Switch between **Light**, **Dark**, and **System** appearance and adjust text size across **Compact (14px)**, **Default (15px)**, **Large (16.5px)**, and **Extra Large (18px)**.
  - Toggle **High-contrast mode** for sharp borders, solid headers, and maximum readability in low-vision or bright outdoor conditions.
  - Toggle **Colorblind-safe palette & indicators** to switch status pills and charts to an Okabe-Ito colorblind-safe palette paired with non-color symbols (`✓`, `▲`, `◆`, `▼`), distinct borders, and dashed vs. solid BP trend lines so meaning never relies on color alone. Preferences save automatically on your device without affecting official white-paper printouts.
- **Profile Photo:** Upload or change your profile photo (JPG, PNG, or WebP up to **10 MB**; automatically center-cropped and re-encoded to a compact square JPEG with EXIF metadata stripped) or click **Remove**.
- **Password Management:** Update your personal password anytime using the live strength meter and rule checklist.
- **Device Sessions (`Sign out others`):** Sessions automatically lock after **30 minutes of inactivity** (and expire after **12 hours** maximum). If you ever leave the portal open on a shared clinic or office workstation, click **Sign out others** to immediately revoke every other active browser session while keeping your current session signed in.
- **Data Privacy Consent Status:** Displays the date and notice version of your recorded RA 10173 consent.
- **Record Access Log (Employees):** Under **My Health → Account & security**, employees can view the **Record access log (RA 10173)** listing recent views, reviews, scan opens, and printouts of their health records by DepEd RO I clinic personnel.

---

## 7. Quick Reference: File Limits & Supported Formats

| Feature | Accepted Formats | Max Size / Limits | Notes |
|---|---|---|---|
| **Lab, ECG, X-Ray & BP Sheet Scans** | PDF, JPG, PNG | **8 MB** per file; up to **5 pages** per PDF | Validated by real MIME type (`finfo`), hashed (SHA-256) for duplicate detection, and encrypted at rest (AES-256-GCM). |
| **Profile Photo (Avatar)** | JPG, PNG, WebP | **10 MB** per photo (up to 64 MP) | Center-cropped to 480×480 JPEG with EXIF orientation corrected and metadata stripped. |
| **Printable Official Forms** | Browser Print / Save as PDF | A4 Portrait (F023, APE, Lab) / A4 Landscape (F010) | Uses clean white paper print styling automatically. |
| **CSV Exports** | `.csv` (UTF-8) | Clinic & ICT Audit only | Formula-injection protected (`=`, `+`, `-`, `@` prefixed safely). |

---

## 8. Troubleshooting & Frequently Asked Questions

| Situation | What to Do |
|---|---|
| **"Email not registered" or "Account disabled" at sign-in** | Public registration is closed. Contact the **DepEd RO I – ICT Unit (ORD)** to provision or re-enable your `@deped.gov.ph` account. |
| **Locked out after wrong password attempts** | Wait 15 minutes for the automatic cooldown, sign in using a **6-digit email code**, or ask **ICT Admin** to click **Unlock** in **Security & audit**. |
| **Did not receive the 6-digit email code** | Wait 60 seconds and click **Resend code**. Check your Spam/Junk folder. If it still does not arrive, ask ICT to check the **Outbound email delivery log** under **Security & audit**. |
| **"Your session timed out after inactivity"** | For medical privacy on shared PCs, sessions auto-lock after 30 minutes idle. Simply sign in again to continue. |
| **Camera button does not open on mobile phone** | Mobile Safari and Chrome require **HTTPS** for live camera access. Confirm the URL starts with `https://`, allow camera permission in browser settings, or use **Choose files** (which opens the phone's native camera/photo picker directly). |
| **Uploaded scan says OCR unavailable or opens blank rows** | Your scan is still safely saved and encrypted. Clinic staff can transcribe values side-by-side right away or click **Retry OCR** once the local OCR service is online. |
| **"This file was already uploaded earlier"** | Duplicate detection matched an identical SHA-256 file already in your record and linked directly to the existing report instead of creating a duplicate. |
| **Blurry scan rejected (`Try again`)** | Retake the photo in bright, even lighting with the full page flat and in focus, or upload the original digital PDF from the laboratory. |
| **Employee cannot see an uploaded lab report in Trends or Print** | Check **Records** for unsent drafts. After **Submit to clinic**, the report stays **Pending** until a nurse or doctor selects **Approve report**. |
| **Profile photo rejected for size** | Confirm the photo is JPG, PNG, or WebP and **10 MB or smaller**. |
