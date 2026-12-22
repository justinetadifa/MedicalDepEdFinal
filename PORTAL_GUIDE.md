# Employee Health Portal
Department of Education • Regional Office I

## 1. Overview of the system
The Employee Health Portal connects Regional Office I personnel with the clinic that maintains their health records. Employees can complete their Annual Physical Examination (APE) profile, submit reports and follow up with the clinic from a phone or computer.

The portal tracks three parts of each APE cycle separately. The employee supplies a health profile and laboratory reports. The clinic reviews the submissions and records its assessment. Employees can check their progress for the selected year and see what still needs attention.

## 2. Features
- **Annual health record.** The dashboard shows the next step for the selected year. Medical history brings together previous examinations, visits and confirmed blood pressure readings.
- **Report submission and review.** Employees can submit laboratory, electrocardiogram (ECG) and X-ray reports. Optical character recognition (OCR) can copy laboratory readings from a scan into a draft for the clinic to check.
- **Results and consultations.** Employees can compare approved readings over time and ask the clinic about a specific result. The clinic can reply, document a visit and schedule follow-up.
- **Clinic and administrative tools.** Clinic staff can review blood pressure sheets and produce registers and summaries. ICT staff manage accounts and review security events.

## 3. Users
- **Employee • My health.** Employees can update their own profile, submit their own reports, view approved results and read replies the clinic shares with them.
- **Clinic nurse and clinic doctor • Clinic workspace.** Both roles have access to report review, visits, assessments and consultations. Staff should perform only duties authorized for their professional role.
- **ICT administrator • User directory.** ICT manages personnel accounts, access and audit information. The ICT workspace does not provide access to clinical charts.

> Staff with a linked employee record should switch to **My health** for personal tasks. Another clinic team member must review a staff member’s own report.

---

## 4. How to use it
### Employee guide
Use the portal address supplied by your office. Have your official DepEd email and the report you intend to submit ready. On a phone, some navigation labels are shorter.

### Sign in and choose the correct year
1. Open the portal. If prompted, select **Continue with DepEd email**. Enter your official email address and sign in with your password or request a six-digit email code.
2. If you choose a code, retrieve it from your DepEd inbox and enter it on the verification screen. Contact ICT if you have no account or cannot access it.
3. Read the privacy notice when it appears. If you agree, select the consent checkbox and **Agree & continue**. If you decline, sign out. Replace a temporary password in **Account & security**.
4. Open **My health** and check the APE year. Open the health profile, review your details and medical history, then select **Save health profile**. Use **Print / Save PDF** if you need a copy.

### Submit a report
1. Open **Upload results** or **Upload** on mobile. Choose Laboratory, ECG or X-ray. Check the APE year for laboratory reports.
2. Select **Choose files** for PDF, JPG or PNG files up to 8 MB each. Alternatively, select **Scan with camera** and allow camera access. Include all four corners and retake any page with glare or missing text.
3. Check the preview and document type. Select **Upload & extract** for selected files or **Use & upload** from the camera preview. Wait for confirmation and check **My uploads**.

> **Pending** means the clinic still needs to review your submission. If the connection drops, check My uploads before trying again. A digital upload does not confirm receipt of a paper original.

### Find results and contact the clinic
Open **Records & results** and choose the report category. For approved laboratory readings, use **Trends** to compare dates. To ask a question, select **Request consultation**, describe your concern and choose **Send to clinic**. Return to **My consultations** to read and answer replies. Sign out when finished, especially on a shared device.

---

## 4. How to use it • Staff guide
### Clinic nurses and doctors
Before opening a chart, check that you are in the Clinic workspace. Match the employee’s identity and the report date to the record you intend to update.

### Review a laboratory submission
1. Open **Laboratory results** and select **Division Review Queue**. Locate the employee’s division and open the pending report.
2. Compare the draft with the original page. Check each test name, result, decimal point, unit and printed reference range. Pay particular attention to entries the system flags as uncertain.
3. Correct transcription errors. If the original is unclear, choose **Save draft** and obtain clarification. If extraction fails, enter the verified values manually where available.
4. Choose **Approve report** only after verification. Check the report status and record receipt of the paper original separately when applicable.

> **Example.** A report for the current APE year appears in My uploads, but its results are missing from the employee’s chart. Check whether it is pending before asking the employee to upload another copy.

### Record readings and follow up
- **Daily BP Rounds.** Open the round and review the sheet by division. Check employee matches and blood pressure values against the source. Resolve uncertain rows, mark the division reviewed and select **Save reviewed readings**.
- **Consultations and visits.** Open the consultation queue, select the employee and review the request. Keep internal notes separate from the reply you send. Document any visit in the employee’s chart and check scheduled items in **Follow-Ups & Recall**.

### ICT administrators
1. Open **User directory**. Search for the employee first to avoid creating a second account. Verify the employee record, official address and authorized role.
2. For a new account, complete the required personnel and access fields and select **Add DepEd Account**. For an existing account, update access or clear a lockout after verifying the request.
3. Open **Security & audit** to check account events or email delivery records. Direct questions about report contents to the clinic.

---

## 5. Future features
These proposals are for planning. They are separate from the functions described in the user guide.

- **Faster mobile access.** Load only the files each screen needs. Keep gentle background motion on slower phones and offer controls for reduced motion and data use.
- **Interrupted uploads.** Resume a partially transferred file and show which pages the server has received. Verify that a retry creates only one submission.
- **Better scan quality.** Warn about glare, blur and cropped pages before upload. Let reviewers select an uncertain value to see the corresponding area on the original.
- **Stronger staff sign-in.** Require an independent second factor for privileged accounts and let users revoke individual device sessions.

## 6. Functional and non-functional requirements
### Functional requirements
- **FR-01 • Access.** The portal shall authenticate provisioned users and restrict each workspace to its authorized actions and records.
- **FR-02 • Annual examination.** It shall save profiles by employee and year and track profile, laboratory and assessment progress separately.
- **FR-03 • Reports.** It shall validate uploads, identify duplicate files for the same employee, retain the source and require clinic approval before displaying results as approved.
- **FR-04 • Care records.** It shall support consultations, visit documentation, reviewed blood pressure readings, follow-up tracking and authorized printing or export.
- **FR-05 • Administration.** ICT shall be able to manage accounts and inspect audit events without opening clinical charts.

### Non-functional requirements
The following are acceptance criteria. They require verification in the intended deployment.
- **NFR-01 • Privacy.** Use HTTPS, encrypt stored scans, enforce session expiry and prevent access to another employee’s records from My health.
- **NFR-02 • Accuracy.** Test OCR against independently checked, de-identified reports. Count missing fields, incorrect values and wrong-row matches separately.
- **NFR-03 • Usability.** At 360 pixels wide, sign-in must fit without horizontal scrolling. Users must be able to identify submission status without relying on color alone.
- **NFR-04 • Speed.** Proposed target for a first visit with an empty cache at 1 Mbps and 150 ms latency is a visible sign-in screen within 3.5 seconds.
