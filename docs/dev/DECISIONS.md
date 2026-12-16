# Decisions Log
## NACSA Toolkit Baseline System

**Companion to:** `PRD.md` v1.1, `TECH_SPEC.md` v1.1
**Date:** 24 September 2026
**Status:** Accepted by author (spec review, 24 Sep 2026)

These decisions resolve gaps and contradictions found while reviewing the PRD and Tech Spec against the actual project and the official toolkit (`docs/reference/NCSB-SelfAssessment-v1.4.xlsx`). **Where this log conflicts with the PRD or Tech Spec, this log wins.**

---

## 1. Platform

| ID | Decision | Supersedes |
|---|---|---|
| D-01 | **Laravel 13.x on PHP 8.3** (the installed project). Nothing in the spec depends on Laravel 11. | TS §0, PRD §5 |
| D-02 | **No Laravel Breeze.** Breeze does not support Laravel 13. Authentication (login, OTP, password change/expiry, password reset) is hand-written in `AuthController` and related classes. Password reset uses Laravel's built-in password broker. | TS §2.2, PRD §5 |
| D-03 | **MariaDB 11.4** (WampServer) on port **3307**, Laravel `mariadb` driver, `utf8mb4` / `utf8mb4_unicode_ci`. Tests run against a separate MariaDB database `nacsa_toolkit_test`, not SQLite. The connection forces **InnoDB** (`DB_ENGINE`, default `InnoDB`) because WampServer's MariaDB `my.ini` defaults to MyISAM, which has no foreign keys or transactions and a 1000-byte key limit. *Revised 11 Oct 2026 — was MySQL 8 on 3306.* | PRD v1.1 §9.4, TS v1.1 §1.3 (confirmed) |
| D-04 | **Bootstrap 5.3 + Alpine.js 3 + Chart.js 4 bundled through Vite** (npm). Tailwind removed. Bundling means the demo works offline. | TS §13.1 (CDN) |
| D-05 | Development server is `php artisan serve` (project lives at `P:\LARAVEL\nacsa-toolkit-baseline`, not `C:\wamp64\www`). | TS §1.5 |
| D-06 | Laravel Boost installed as a dev dependency (per repository `CLAUDE.md`). | — |
| D-07 | `maatwebsite/excel` 3.1 and `barryvdh/laravel-dompdf` 3.x as specified — both confirmed compatible with Laravel 13. The parser reads fixed cell addresses through the PhpSpreadsheet reader bundled with `maatwebsite/excel`. | — |
| D-08 | Tests use **PHPUnit** (installed), not Pest. | PRD §5 |

## 2. Toolkit structure and parsing

| ID | Decision | Supersedes |
|---|---|---|
| D-10 | **Template identification.** The workbook has **no version marker cell** — "v1.4" appears only in the filename. A file is accepted as NCSB v1.4 when: (a) all six sheet names match exactly; (b) the questionnaire sheet has 125 question rows at `G3:G127`; (c) each question text matches the seeded text (whitespace-normalised); (d) each element name appears at its expected start row in column E. Errors name the first failing item, e.g. *"Sheet 'CS Baseline Questionnaires' missing"*, *"Question 37 (row 39) does not match the NCSB v1.4 template"*. | PRD §7.2 step 2, FR-11, TS §7.2 `config/ncsb.php` |
| D-11 | **Element codes** are our convention: domain prefix + sequence within the domain, in questionnaire order (`GV-01`…`GV-07`, `ID-01`, `PR-01`…`PR-19`, …). The workbook has no codes. | PRD §6.2, §7.2 step 2d |
| D-12 | **Accepted answers:** `Yes` / `No`, case-insensitive, trimmed — matching the toolkit's `COUNTIF(…,"Yes")`. Any other non-blank value is treated as **No** and raises a parse warning. | TS §7.2 `normalise()` |
| D-13 | **Yes-count = every "Yes" in the element's range**, as the toolkit's scoring does. If a "Yes" appears after a "No" in the same element (the toolkit instructions say to stop at the first "No"), a warning is raised but the answer is still counted. | PRD §7.2 step 3 |
| D-14 | **Defaulted cells** = blank cells that come *before* the first "No" in an element. Blanks after a "No" are the toolkit's intended skips and are not counted. A fully blank element is **Unanswered** (FR-13) and its blanks are not counted as defaulted. | FR-12 |
| D-15 | **Thresholds come from the Scoring Dashboard formulas** (column E), not the Model sheet text. Two elements disagree between the two — see Appendix A §A.4. We follow the formulas so our scores match NACSA's own tool. | PRD R2 |
| D-16 | Question texts are stored on `ncsb_elements.questions` (JSON array) — used for template validation (D-10) and heatmap drill-down. | PRD §9.1 |

## 3. Scoring and simulation

| ID | Decision | Supersedes |
|---|---|---|
| D-20 | **Overall score = elements with ≥ 1 "Yes" ÷ 33**, exactly the toolkit's `COUNTIF(D3:D35,">0")/33`. Unanswered elements count as not implemented; the divisor stays 33. | PRD §7.3 (confirmed), FR-13 wording |
| D-21 | **Simulator "implemented" rule:** for an element whose slider is untouched, keep the baseline status (≥ 1 Yes). For an element the user has moved, implemented = level ≥ 1. With no changes, the projection equals the baseline exactly. | PRD §7.7 |
| D-22 | **Unanswered elements in the simulator** are left out of domain averages (as in scoring) until the user moves their slider. | TS §7.5 (`?? 0`) |
| D-23 | **Live projection runs in the browser** (same algorithm in JS). `POST /simulator/project` stays as the authoritative server calculation, used when saving and in tests. Meets FR-62's 300 ms budget. | TS §13.2 |
| D-24 | **A slider moved back to its baseline level is no longer a change.** Only elements that differ from the baseline are kept as overrides and saved in `modified_responses`, so D-21's "untouched" status comes back (an element at Level 0 with one "Yes" stays implemented). An Unanswered element keeps any level the user gives it, including 0, until it is reset. Unknown element codes are rejected, and levels must be 0–3. Saving needs at least one change. *Added 18 Oct 2026.* | D-21, TS §7.5 |
| D-25 | **Saved scenarios are private to their author.** Officers and executives see, reload and delete only the scenarios they saved. Opening someone else's scenario returns 403. *Added 18 Oct 2026.* | FR-64 |
| D-26 | **Scenarios are saved as new records and can be deleted by their author.** There is no editing in place: to change a scenario, reload it, adjust it and save it under a name. Saves and deletions are audited (`simulation.save`, `simulation.deleted`, compliance category). Deleting a baseline cycle (D-35) also deletes the scenarios built on it. *Added 18 Oct 2026.* | FR-64, FR-06 |

## 4. Assessments

| ID | Decision | Supersedes |
|---|---|---|
| D-30 | **Uploads are processed synchronously** in the request. No "Validating" state. | Fig 5.2 pills, PRD §5.2 `ParseAssessmentJob` |
| D-31 | **Rejected uploads are not persisted as assessments.** Each rejection writes an `audit_logs` row (`assessment.rejected`, with filename and reason). The upload screen lists recent rejections from the audit log. The `validation_status` column is dropped. | PRD §9.1, FR-17 |
| D-32 | **Assessment dates must be strictly later than the latest existing cycle.** Back-dated uploads are rejected, so trend and alert history never goes stale. | PRD Assumption 3 |
| D-33 | **Duplicate files (same SHA-256) are blocked** with *"This exact file was already uploaded as {cycle} on {date}."* | PRD §13.1, TS §14 |
| D-34 | **Degradation alert emails go to all active Compliance Officers.** | FR-19 |
| D-35 | **A Compliance Officer can permanently delete the latest cycle only** ("undo last upload"), giving a required reason. The assessment, its elements, trend, alerts and stored file are removed; an `audit_logs` row (`assessment.deleted`) keeps the cycle label, date, file name, score, band and reason. Earlier cycles cannot be deleted, so no other cycle's trend is ever recomputed; once the latest is deleted, the previous cycle becomes deletable. The same file and label can be uploaded again. *Added 11 Oct 2026.* | PRD §4.2 (new capability) |
| D-36 | **Degradation is detected per domain and per element.** Each element stores `level_delta` (current level − previous level; null when either cycle left it Unanswered). Every element whose level fell raises its own `DegradationAlert` (`ncsb_element_id` set, `score_drop` = levels lost), alongside the existing one-per-domain alerts, and is listed in the alert email. This catches an element decline hidden by a flat domain average. The trend dashboard shows all 33 elements' levels in every cycle, and officers can acknowledge all active alerts at once (one audit row per alert). Matches proposal Table 3.2 ("flags control elements whose maturity score has declined") and the Table 5.2 metrics. *Added 11 Oct 2026.* | PRD §7.4, FR-19, FR-21 |
| D-37 | **Executive Reviewers do not see assessment history or cycle results** (`/assessments`, `/assessments/{id}`): proposal Table 3.4 limits them to "dashboards and PDF reports only". They keep their dashboard and the trend dashboard (read-only, no links to cycle results). *Added 11 Oct 2026.* | PRD §4.2 row "View assessment history", §10 |

## 5. Deadlines

| ID | Decision | Supersedes |
|---|---|---|
| D-40 | **"Met":** a validated upload marks every open deadline (not overdue, due date ≥ upload date) as met, linking `met_by_assessment_id`. The officer can also mark any deadline met manually. Met or acknowledged deadlines never escalate. | FR-42 |
| D-41 | **Status rules:** *Met* if met; else *Overdue* if due date has passed; else *Due Soon* if days remaining ≤ the smallest lead day (default 7); else *Upcoming*. The stored `status` column is re-derived on every save and hourly by `deadlines:refresh-status`; screens always derive it live. | FR-44 |
| D-42 | **Escalation notifications are stored with `lead_day = 0`** (not NULL), so the unique index guarantees exactly-once escalation on MySQL. | TS §5.8 |
| D-43 | **A reminder is sent for the interval the deadline is in now**, i.e. the smallest lead day ≥ days remaining. It does not need an exact day match. A missed daily sweep, or a deadline created 10 days out, therefore sends one reminder (the 14-day one) and not every interval it skipped. Each (deadline, interval) still fires exactly once. *Added 18 Oct 2026.* | TS §8.2 (`$daysRemaining !== $lead`) |
| D-44 | **Changing a due date re-arms the reminders and escalation.** `deadline_notifications` stores the `due_date` each email was sent for, and the exactly-once key is (deadline, type, lead day, due date). Reminders already sent stay in the history. The acknowledgement is cleared, and links from earlier reminders stop working. *Added 18 Oct 2026.* | TS §5.8 unique index |
| D-45 | **Acknowledgement link (FR-43):** a temporary signed URL naming the deadline, the recipient and the due date. It expires at the end of the due date. It works without signing in, and the recipient is recorded as the acknowledger. Opening the link shows a confirm button, and only the button press (POST) acknowledges, so mail scanners that prefetch links cannot acknowledge. Officers can also acknowledge from the Deadlines page. **Acknowledging suppresses escalation only; reminders continue until the deadline is met.** *Added 18 Oct 2026.* | PRD §10 `/deadlines/acknowledge/{token}` |
| D-46 | **Deleting a cycle (D-35) reopens the deadlines its upload met.** Deadlines marked met by hand stay met. Each reopening is audited (`deadline.reopened`). *Added 18 Oct 2026.* | D-35, D-40 |
| D-47 | **Contacts and ownership:** the primary contact (reminders) is any active Compliance Officer and defaults to the creator. The escalation contact is required: any active Compliance Officer or Executive Reviewer other than the primary contact. Every officer can see and manage every deadline. A deadline can be deleted only until its first email goes out; after that it is kept so FR-45's history stays complete, and is closed by marking it met. *Added 18 Oct 2026.* | FR-40 |
| D-48 | **Delivery (FR-46):** each email is a queued `SendDeadlineNotificationJob`, sent on the first attempt plus 3 retries with backoff of 60 s, 120 s and 240 s. If it still fails, the row keeps `delivered = false` with a `failure_reason`, and the officer's dashboard and the Deadlines page show the count. A deactivated recipient is recorded as a failure without sending. The scheduled sweeps are the queued jobs in TS §8.1, so the queue worker must be running. *Added 18 Oct 2026.* | FR-46, TS §8 |

## 6. Reporting and settings

| ID | Decision | Supersedes |
|---|---|---|
| D-50 | **Cyber Security Act 2024 compliance status** (FR-33) — author design rule, stated as indicative, not a legal determination: **Non-compliant** if any domain is Critical or the overall band is Initial; **Compliant** if the overall band is Advanced, every domain is Moderate or Acceptable, and no element is unanswered; otherwise **Partially compliant**. The report footnote says so. | FR-33 |
| D-51 | **Settings** live in a key–value `settings` table editable by the Admin: organisation name (used on the PDF cover) and report footer text. NCSB reference data is seed-only; mail server settings stay in `.env`. | PRD §4.2 "System configuration" |
| D-52 | **Encryption at rest covers the raw responses, report payloads and simulation responses** (`encrypted:array` casts). Scores, bands and trend deltas stay plain numeric columns because the trend charts, heatmap and sorting query them. Thesis Table 3.4 is to be reworded to say this. *Added 11 Oct 2026.* | SEC-05, proposal Table 3.4 wording |
| D-53 | **User management (FR-07)** at `/admin/users`: the Admin creates accounts with name, email and role; the account gets an unusable random password and the user is emailed a password-broker link to set their own. The Admin can edit name, email and role, deactivate or reactivate, and resend the password link. Accounts are never deleted. An Admin cannot deactivate themselves or change their own role, so one active Admin always remains. Deactivated users are signed out on their next request. All changes are audited (`user.*`, technical category). *Added 11 Oct 2026, built as a Sprint 1 follow-up.* | PRD §14 (FR-07 had no sprint) |
| D-54 | **The Admin's audit log view shows the technical category only** (sign-in, OTP, password, access-denied, account and settings events), filterable by action, user and date. The compliance trail stays with the Compliance Officer (`/audit-trail`, Sprint 3). Application errors are not written to `audit_logs`; the Admin dashboard shows queued and failed job counts instead. *Added 11 Oct 2026.* | PRD §4.2 "View technical audit logs (logins, errors)" |
| D-55 | **Executive reports are generated synchronously** in the request, the same way uploads are (D-30). A report takes about 1 s in DomPDF, inside FR-35's 5 s limit. Each generation records its time as `duration_ms` in the `report.generate` audit row, which is the evidence for FR-35 / NFR-01. No `GenerateExecutiveReportJob`, no `reports` queue, no progress state. *Added 16 Oct 2026.* | FR-35 (queued branch), TS §8 `GenerateExecutiveReportJob` |
| D-56 | **Every generation is a new report version; earlier versions are kept unchanged.** The PDF is rendered once from the encrypted payload, stored on the private disk and always served as stored. It is never re-rendered, so a later settings change does not alter an old PDF. Generating for a cycle that already has a report requires ticking a confirmation box. Downloads are audited (`report.downloaded`). Deleting a cycle (D-35) also deletes its reports and their PDF files. Executives see only cycles that have a report, with download links and no links to cycle results (D-37). *Added 16 Oct 2026.* | FR-34 |
| D-57 | **Narratives use plain-language area names** instead of NCSB domain names (FR-31): GOVERN → *Cybersecurity governance*, IDENTIFY → *Asset and risk identification*, PROTECT → *Protective security*, DETECT → *Threat detection*, RESPOND → *Incident response*, RECOVER → *Recovery and continuity*. The NCSB domain name appears only in small text in the report's risk table. *Added 16 Oct 2026.* | PRD §7.6 `{DOMAIN}` placeholder |
| D-58 | **A domain with no score (every element Unanswered) is "Not assessed"**, in grey and never Critical (as FR-52 does for the heatmap). Its narrative says exposure cannot be judged until the area is assessed. Unanswered elements are left out of the remediation ranking (TS §7.6) and listed in their own section of the report. *Added 16 Oct 2026.* | PRD §7.6 (no row for a null score) |

## 7. Dashboards

| ID | Decision | Supersedes |
|---|---|---|
| D-60 | **"Last scheduler run" (FR-70) is an every-minute heartbeat.** A scheduled callback (`scheduler-heartbeat`) writes the time to the cache each minute. The Admin dashboard shows that time and **Not running** when it is more than 5 minutes old or was never recorded. This works the same with `schedule:work` and the Task Scheduler entry in TS §12.3, and catches a stopped scheduler within minutes rather than at the next hourly task. Queue depth and failed jobs are counted from the `jobs` and `failed_jobs` tables. *Added 18 Oct 2026.* | FR-70 |
| D-61 | **Deadline countdown timers (FR-71)** tick live in the browser down to the **end of the due date** (23:59:59, app timezone), the same cut-off as the acknowledgement link (D-45). The day-based wording ("3 days left", "Due today", "2 days overdue") and the D-41 status pill stay alongside it, and an overdue deadline shows only its days overdue. The dashboard lists the five open deadlines due soonest and links to the Deadlines page for the rest. *Added 18 Oct 2026.* | FR-71 |
| D-62 | **Officer dashboard contents (FR-71):** the notification summary counts reminders, escalations and delivered / pending / failed emails **dispatched in the last 30 days**, and lists the five most recent. The all-time failed count stays in the warning banner (D-48). The five most recent active degradation alerts are listed with Acknowledge buttons. **Per-domain trend charts** are six small line charts, one per domain on a 0–3 scale, each showing its latest score and change vs the previous cycle; a declining domain is drawn dashed in red with ▼, as on the trend dashboard (FR-21). Deadlines and notifications still show before the first upload. *Added 18 Oct 2026.* | FR-71 |
| D-63 | **Executive dashboard (FR-72):** the posture indicator is the indicative Cyber Security Act 2024 status (D-50), worked out from the latest cycle when the page loads, with the overall band and score. The domain risk summary uses the report's plain-language area names (D-57), risk category, change since the previous cycle and narrative. Shortcuts link to the heatmap, simulator and trends. **First run (FR-73):** executives cannot upload, so the call to action is a `mailto:` button addressed to every active Compliance Officer. If no officer is active, the page says to ask the administrator. *Added 18 Oct 2026.* | FR-72, FR-73 |
| D-64 | **Admin first run (FR-73):** the Admin dashboard has no assessment data, so its first-run state is a prompt to add a Compliance Officer, shown while no active officer exists. *Added 18 Oct 2026.* | FR-73 |

## 8. In-system assessments and template versions

| ID | Decision | Supersedes |
|---|---|---|
| D-70 | **NCSB reference data is versioned.** `ncsb_templates` holds each toolkit version and owns its `ncsb_elements`; each assessment records the template it was answered with, so past cycles keep their questions and thresholds. One template is current and is the default for new assessments. An element with the same domain and name keeps its code (D-11) in a new version, and so do its history and its sector N/A setting; a new element gets the next unused number. A renamed element counts as new. *Added 16 Dec 2026.* | D-51 ("reference data is seed-only"), D-10 (v1.4 only) |
| D-71 | **Compliance Officers and Admins can upload a blank toolkit** as a new version at `/templates`; it becomes current at once and any version can be made current again. Columns are found by their headings, and thresholds by evaluating the dashboard formulas (D-15). Only plain Yes-count comparisons are evaluated. The sheets `CS Baseline Questionnaires`, `CS Baseline Model` and `CS Baseline Scoring Dashboard` must keep their names. The overall score (D-20) and bands are not read from the toolkit. Templates cannot be deleted. *Added 16 Dec 2026.* | D-51 |
| D-72 | **Officers can answer the questionnaire in the system.** Unfinished answers are kept, encrypted, in `assessment_drafts`, apart from `assessments`, so no dashboard, trend or report sees them. Answers autosave per element, and any officer can continue any draft. *Added 16 Dec 2026.* | PRD §3.1 S1 (upload only) |
| D-73 | **Submitting a draft uses the same scoring, trend, alert and deadline steps as an upload** and creates an assessment with no file (`stored_path`, `original_filename` and `file_hash` are null). Uploading a completed workbook still works; it is matched against every known version, the current one first. *Added 16 Dec 2026.* | — |
| D-74 | **Answer rules in the system follow the toolkit's instructions:** questions are answered in order, and a "No" skips the rest of the element. Every applicable element must be complete before submission, so these cycles never have unanswered elements or defaulted cells. *Added 16 Dec 2026.* | D-13, D-14 (uploads only) |
| D-75 | **Cycles answered on different versions are compared only if both versions score the same elements the same way** (same codes, domains, question counts and thresholds). Otherwise no trend, alert or forecast is produced for that step, as a threshold change could look like a decline. *Added 16 Dec 2026.* | D-36 |
