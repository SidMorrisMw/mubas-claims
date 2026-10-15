# MUBAS Payment Claims System: Project Overview

Prepared from the repository as of the last commit (e29a81c, 2026-10-08). Everything below was checked against code, routes, migrations, tests or git history. Where the code does not settle a point, the text says "unclear from code".

Test status when this report was written: 377 tests passing (1184 assertions).

---

## 1. Overview

### What the system is

A web application for part-time and full-time lecturers at MUBAS (Malawi University of Business and Applied Sciences) to claim payment for teaching hours and related duties. A lecturer builds a claim from their timetable, adds extra duties, submits it, and the claim passes through three approval stages (Head of Department, Dean, Finance) until it is marked as paid. A PDF claim form (labelled Form R.2704 in a commit message) is generated for each claim.

### Who uses it

| Role | Purpose |
|---|---|
| Lecturer | Builds, submits, revises and tracks claims |
| HOD (Head of Department) | Approves or rejects claims from their department, onboards part-time lecturers |
| Dean | Approves or rejects claims from their school |
| Finance | Marks claims as paid (or rejects them), across all schools |
| Admin | Manages hourly rates, semester numbers and public holidays |

### Stack

| Layer | Choice | Evidence |
|---|---|---|
| Language | PHP 8.4 in deployment (composer.json requires ^8.3) | composer.json |
| Framework | Laravel 13 (^13.17) | composer.json |
| Database | MySQL (local `.env` uses MySQL; `.env.example` defaults to SQLite) | .env.example, migrations use MySQL `ALTER TABLE ... ENUM` |
| Front end | Blade views, Tailwind CSS, Vite | tailwind.config.js, vite.config.js, resources/views |
| Auth scaffolding | Laravel Breeze (dev dependency), heavily customised | composer.json, Auth controllers |
| PDF | barryvdh/laravel-dompdf | composer.json |
| External data | MUBAS timetable API (`TIMETABLE_API_URL`) | .env.example, TimetableApiClient |
| Tests | PHPUnit 12 | composer.json |

### Deployed setup

- Hosted on cPanel (stated by the project owner; the repo has no deployment config).
- Outgoing mail uses SMTP with a cPanel mailbox, configured through `.env` keys only (`MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME=smtps`, and so on). Documented in `.env.example`.
- Mail is sent synchronously. No mailable implements `ShouldQueue`. A queue was considered during Phase I and deliberately not adopted (decision recorded in the conversation, not in the code). A `jobs` migration and `QUEUE_CONNECTION=database` exist from the Laravel skeleton but nothing dispatches jobs. Unclear from code whether any scheduler cron is configured on the server; `routes/console.php` defines the schedule but the server crontab is not in the repo.

---

## 2. Actors and roles

### Roles

Defined in `App\Enums\UserRole` and stored as `users.role` (enum column): `lecturer`, `hod`, `dean`, `finance`, `admin`.

| Role | Can do | Landing page |
|---|---|---|
| Lecturer | View dashboard and timetable, build and autosave claim drafts, enter extra duties, import class rosters, enter ODeL sessions (if flagged), save bank details and signature, submit, track, revise and resubmit rejected claims, download the PDF of their own claim | `lecturer.dashboard` |
| HOD | Review queue for own department, approve or reject, bulk approve, decision history, search and onboard part-time lecturers, resend invites, toggle `teaches_odel`, download PDFs for department claims | `hod.approvals` |
| Dean | Review queue for own school, approve or reject, bulk approve, decision history, download PDFs for school claims | `dean.approvals` |
| Finance | Queue of every Dean-approved claim, mark as paid with a payment reference, reject, bulk mark as paid, decision history, download any PDF | `finance.approvals` |
| Admin | Hourly rates, semester numbers, public holidays | `admin.dashboard` (a placeholder page saying tools are coming soon) |

All roles can edit their profile, change password, and (HOD, Dean, Finance, and also lecturers) upload a signature image.

### How access is enforced

| Mechanism | Where | What it does |
|---|---|---|
| `auth` middleware | routes/web.php | Requires a signed-in user |
| `role:xxx` middleware | `App\Http\Middleware\CheckRole`, alias in bootstrap/app.php | Aborts 403 unless the user's role is in the list. Applied per route group (`lecturer`, `hod`, `dean`, `finance`, `admin` prefixes) |
| `ClaimPolicy::review` | app/Policies/ClaimPolicy.php | HOD: same `department_code` as the claim's lecturer. Dean: the lecturer's department belongs to the Dean's `school_code`. Finance: any claim. Others: no |
| `ClaimPolicy::download` | same | The claim's lecturer, or any reviewer who passes `review` (not limited to the current stage) |
| `UserPolicy::viewSignature` | app/Policies/UserPolicy.php | Only the signature's owner may load the image. Lecturers cannot see an approver's signature on screen (deliberate removal, noted in the policy comment) |
| Query scopes | `Claim::awaitingHodDecision`, `awaitingDeanDecision`, `awaitingFinanceDecision` | Queue contents are scoped in the query, not only in the controller |
| Re-authorisation in service | `ClaimDecisionService::approve/reject` calls `Gate::forUser($approver)->authorize('review', ...)` inside the transaction | Checks against fresh database state |
| `signed` middleware plus token check | invite acceptance route | Signed URL (7 day expiry) plus a matching `invite_token` |
| Login throttle | `LoginRequest` | Rate limit of 5 attempts per throttle key |

No public registration route exists. Users are created by seeders (`DatabaseSeeder`), by HOD onboarding (lecturers only), or by the timetable-driven sync. How production HOD, Dean, Finance and Admin accounts are created is unclear from code beyond the seeder.

A local-only route `/__dev-login/{user}` exists, registered only when `app()->environment('local')`.

---

## 3. Features built

Test counts below are `test_` methods per file and are approximate groupings. Commit hashes refer to `git log` in this repository (34 commits, 2026-08-18 to 2026-10-08).

### 3.0 Phase list check against the history

The roadmap in the brief matches the history with these corrections:

| Roadmap item | What the history shows |
|---|---|
| 0 setup, A timetable API | Both are in the first two commits (913e181, 1abf374). There is no separate Phase 0 or Phase A label |
| B lecturer dashboard | 72846b2 (2026-08-18) |
| C claim schema and rates | 873cc86, labelled "Part C" |
| D1, D2b, D2c | 083c9b2, 07bbd20, 13c1c3a. There is no D2a commit. Student counts and extra duties are built within D1 to D2b (roster importer first appears in 07bbd20) |
| D3 tracking | d1b0663 and c7ac0b9 (two commits with near identical messages) |
| G1, G2 | 26fcfb2 to d942938 (G1), c18a4b1 to fb00ed8 (G2) |
| E onboarding | a5121d1 (part 1) and 507e48b (complete) |
| H PDF claim form | No commit is labelled Phase H. The PDF view `documents/claim-form.blade.php` first appears in 604fe90, whose message is about the login redesign. Unclear from code why |
| M public holidays | fb25140 |
| N ODeL | 214a6e2 (steps 1 to 2) and 38b6654 (steps 3 to 5) |
| Bulk approval with view tracking | c179c86 |
| Approval references, payment reference | 26b1ca0 |
| Mail hardening | e29a81c, labelled "Phase I" |
| UI redesigns | 604fe90 (login), b80bca2 (password and verification pages), e6bd6d2 and 3c72607 (dashboard), plus clean-ups ce2e86b, f1bc9d3, 7b09dcf |

Phases F (transaction PIN and bank security), J (analytics) and L (hardening, admin landing page) have no commits. See section 10.

### 3.1 Timetable API client (Phase A)

**What it does.** Pulls reference data (schools, departments, semesters, modules, programs, classes, lecturers) and each lecturer's class sessions from the MUBAS timetable API, and caches it.

**How built.**
- `app/Services/TimetableApiClient.php`: parallel fetching, a duration parser (`parseDuration`), per-semester de-duplication, cache keys per entity (`timetable:lecturers` and so on), 10 second request timeout, 6 hour base cache TTL, `getLecturerSessions($username, $fresh)`, `cachedSessionsOnly`, `lastFetchedAt`.
- `app/Services/TimetableFreshnessPolicy.php`: semester-aware freshness. During the first 21 days of a semester the cache TTL is 60 minutes and sync runs every 6 hours; afterwards TTL is 24 hours and sync is nightly; with no semester it is weekly.
- Artisan commands `SyncTimetableData` (daily) and `RefreshTimetableSessions` (cron expression chosen by the freshness policy), scheduled in `routes/console.php`.
- Local tables: `schools`, `departments`, `semesters`, `modules`, `programs`, `classes`, `timetable_lecturers`. API ids are used as primary keys; `synced_at` records freshness.
- A `TimetableRefreshFailedException` exists for failed manual refreshes.

**Origin.** First commits, 913e181 and 1abf374 (2026-08-18). No supervisor feedback recorded.

**Tests.** `TimetableApiClientTest` (8), `SemesterLabelTest` (2).

### 3.2 Lecturer dashboard (Phase B)

**What it does.** Shows the lecturer their weekly timetable, stat cards (claims in progress, paid claims) and a claims table with actions such as Revise.

**How built.** `Lecturer\DashboardController`, `LecturerDashboardService` (builds the view model: resolves the local timetable record, fetches sessions from cache by default, resolves department, school and module names), `LecturerDashboardData`, view `lecturer/dashboard.blade.php`. A manual refresh route (`lecturer.timetable.refresh`) forces a fresh fetch. Stat cards were wired to real data in a5121d1.

**Origin.** 72846b2; stat cards in a5121d1; redesigned in e6bd6d2 (fix horizontal scroll and day ordering) and 3c72607 (responsive claims table, wording, "Revise" button).

**Tests.** `Lecturer/DashboardTest` (13).

### 3.3 Hourly rates admin (Phase C)

**What it does.** Admin sets the hourly rate per qualification (PhD, Masters, Bachelors) with an effective-from date. New rates are added, never edited in place.

**How built.** `hourly_rates` table (`qualification`, `rate_per_hour`, `effective_from`, `created_by`), `HourlyRate::resolveFor` and `resolveRatePerHourOrFail` (latest rate on or before a date; throws `NoApplicableRateException`), `Admin\RatesController`, `StoreHourlyRateRequest`, `HourlyRateSeeder`. Admin also has a semester screen (`Admin\SemestersController`, added 083c9b2) to set the semester number on a semester.

**Origin.** 873cc86 "Part C: claim schema, hourly rates, admin rates screen".

**Tests.** `HourlyRateTest` (4), `Admin/SemestersControllerTest` (3).

### 3.4 Claim builder and session expansion (Phase D1)

**What it does.** The lecturer picks a period (a month or a semester) and the system turns the recurring weekly timetable slots into dated sessions inside that period, with live hour and amount totals.

**How built.**
- `ClaimSessionExpander`: expands "Monday 07:30 to 09:20" into dated occurrences, offers `availablePeriods`, groups by week, finds distinct classes, applies student counts, checks duty overlap with sessions, and trims the period end (`effectivePeriodEnd`).
- `ClaimTotalCalculator`: single formula used for page render and submission. Duty hours are paid at the teaching rate; student and script counts never affect the total.
- `ClaimOverlapGuard`: a lecturer cannot hold two non-rejected claims whose date ranges overlap (range based, not calendar-month based).
- Views `lecturer/claims/create.blade.php` (period picker) and `confirm.blade.php` (session confirmation page). Controller `Lecturer\ClaimBuilderController`.
- Public holidays remove sessions (see 3.17).

**Origin.** 083c9b2 "D1 complete".

**Tests.** `ClaimSessionExpanderTest` (14), `ClaimTotalCalculatorTest` (3), `ClaimOverlapGuardTest` (4), `Lecturer/ClaimBuilderTest` (11).

### 3.5 Student counts, extra duties and roster import (Phase D2a)

**What it does.** For each class the lecturer enters a student count (or imports it from a CSV roster). The lecturer can add extra duties (marking, invigilation, consultation, other) with date, hours and description, and upload evidence.

**How built.**
- Student counts live on `claim_sessions.student_count`; duties are `claim_sessions` rows with `source = manual` and `is_odel = false` (`Claim::duties()`). Activity types come from `ActivityType`. Script counts, description, `lecturer_note`, `evidence_path` and `evidence_filename` are columns on the same table.
- `RosterImporter` parses a CSV defensively: accepts a one-row-per-class summary or a one-row-per-student roster, matches headers against synonyms, and falls back to column positions. Returns a `RosterImportResult`.
- `ClaimReadinessChecker` is the server-side version of the "can I continue" rules (at least one confirmed session or duty, a student count per class, valid duty hours and description).

**Origin.** No separate D2a commit. The roster importer arrives in 07bbd20 (D2b); the schema for counts and duties was created in the Part C migration (873cc86).

**Tests.** `RosterImporterTest` (6), `ClaimReadinessCheckerTest` (5), plus `ClaimBuilderTest`.

### 3.6 Drafts and autosave (Phase D2b)

**What it does.** A claim in progress is saved as a draft. Edits on the confirmation page autosave. Reopening the same period resumes the draft. Timetable changes since the draft was started are reconciled.

**How built.**
- `ClaimDraftService::startOrResume` finds a draft or rejected claim for the exact period or creates one; `reconcileSessions` and `hasDrift` compare the saved sessions to the live timetable without deleting and recreating rows (a semester draft can hold 60+ sessions). Sessions that vanish from the timetable are flagged `stale`.
- `ClaimAutosaveService::save`: updates sessions by primary key, diffs only duty rows for deletion, accepts incomplete duty rows (completeness is checked at submission).
- Routes `claims/{claim}/autosave`, `refresh-sessions`, session delete, draft delete in `Lecturer\ClaimDraftController`.

**Origin.** 07bbd20 "D2b".

**Tests.** `ClaimAutosaveServiceTest` (3), `Lecturer/ClaimDraftTest` (9).

### 3.7 Bank details (Phase D2c)

**What it does.** The lecturer stores bank name, branch, account number and account holder name in their profile. A claim cannot be submitted without them.

**How built.** Columns on `users` (initial `bank_name`, `account_number`; `bank_branch`, `account_holder_name` added 2026-08-21), `User::hasBankDetails()`, `BankDetailsController`, `UpdateBankDetailsRequest`, profile partial. Invited lecturers enter bank details when accepting the invite. Submission throws `BankDetailsMissingException` if absent.

**Origin.** 13c1c3a "D2c".

**Tests.** `ProfileTest` (3), `ProfileNavigationTest` (7), covered further in submission tests.

### 3.8 Summary, submission and frozen snapshots (Phase D2c)

**What it does.** A summary page shows exactly what will be submitted. Submitting locks the claim and records a reference (CLM-YYYY-MM-NNNN).

**How built.**
- `ClaimSummaryBuilder` / `ClaimSummaryData` (shared by the pre-submit summary and the post-submit detail page, so they cannot drift apart).
- `ClaimSubmissionService::submit` runs in a transaction with a row lock on the claim and re-verifies everything: ownership, bank details, draft or rejected status, overlap, ODeL dates, qualification, rate. It then freezes `qualification_snapshot`, `rate_snapshot`, the four bank snapshot columns, `total_hours` and `total_amount`, sets status `submitted` and `submitted_at`, and creates a pending HOD row in `claim_approvals`.
- Reference: `ClaimReferenceGenerator` produces count-based candidates `CLM-{YYYY}-{MM}-{sequence}`. `saveWithUniqueReference` retries with an incrementing offset against the unique index on `claims.reference` (up to 20 attempts) so concurrent submissions cannot collide. A resubmission keeps its existing reference.
- Immutability: `ClaimObserver` blocks changes to protected fields (lecturer, period, snapshots, totals) once a claim is past draft or rejected; `ClaimSessionObserver` blocks creating, changing or deleting sessions of a non-editable claim.
- After the transaction commits, `notifyHod` emails the department address.

**Origin.** 13c1c3a.

**Tests.** `Lecturer/ClaimSubmissionTest` (9), `ClaimImmutabilityTest` (6), `ClaimSnapshotImmutabilityTest` (1).

### 3.9 Claim tracking timeline (Phase D3)

**What it does.** The lecturer sees a step-by-step timeline of the claim (submitted, HOD, Dean, Finance) with plain-language messages, rejection reasons and previous attempts.

**How built.** `ClaimTimelineBuilder` builds `ClaimTimelineData` with `ClaimTimelineStage` and `ClaimTimelineAttempt` objects, using `TimelineStageState` (completed, current, upcoming, rejected). A resubmission opens a fresh HOD row, so the most recent HOD row onward is the current attempt and earlier rows are closed attempts; no attempt counter is stored. Views `lecturer/claims/track.blade.php`, `partials/claim-timeline.blade.php`, `claim-overview.blade.php`. A track route redirects sensibly when the lecturer has one or several claims.

**Origin.** d1b0663 and c7ac0b9 (2026-08-23). A later change, 7b09dcf, reduced the view of a paid claim to period, amount, reference and the PDF button, "per supervisor feedback" (the only explicit supervisor feedback in the commit history).

**Tests.** `Lecturer/ClaimTrackingTest` (7), `ClaimTrackRedirectTest` (7).

### 3.10 HOD approval, rejection, revision and resubmission (Phase G1)

**What it does.** The HOD sees submitted claims from their department, opens a claim, and approves (optional comment, signature shown in a confirmation dialog) or rejects (comment required). A rejected claim returns to the lecturer, who revises it and resubmits. A decision history page lists claims the HOD has processed.

**How built.**
- `Approvals\ApprovalsController` (shared by HOD, Dean, Finance: the stage is inferred from the user's role via `ApprovalStage::forRole`), `Approvals\ClaimDecisionController`, `ApproveClaimRequest`, `RejectClaimRequest`, views under `resources/views/hod/approvals`.
- `ClaimDecisionService::approve/reject`: transaction, row lock, re-authorise, check the claim is at the right status for the stage, update the pending `claim_approvals` row, change claim status, create the next stage's pending row.
- Revision: a rejected claim is "editable" (`Claim::isEditable`). `ClaimDraftService::startOrResume` resumes it. The lecturer's claim page shows the rejection comment. On resubmit, `ClaimSubmissionService` re-runs the overlap check (because another claim may now cover the same period) and creates a new pending HOD row.
- Signatures: lecturers upload a signature (`SignatureController`, `signature_path` on `users`, stored on the private disk and served through an authorised route).
- Decision history: `Claim::decidedByAt` scope.

**Origin.** 26fcfb2, 5e3e437, b4c9143, d942938.

**Tests.** `Hod/ClaimDecisionTest` (16), `Hod/ApprovalsQueueTest` (5), `Hod/DecisionHistoryTest` (6), `Lecturer/ClaimRevisionTest` (13), `SignatureAccessTest` (9).

### 3.11 Dean and Finance stages (Phase G2)

**What it does.** After HOD approval, the claim goes to the Dean of the lecturer's school. After Dean approval it goes to Finance, which marks it as paid.

**How built.** The G1 code was generalised to a multi-stage chain (c18a4b1). `ApprovalStage` holds the chain rules (`requiredCurrentStatus`, `statusAfterApproval`, `nextStage`). The Dean is resolved in three tiers: a Dean user mapped to the school by `school_code`, else the school's contact email (`schools.email`), else logged for admin attention. Finance queue is unscoped (all schools). Rejection at a later stage also notifies earlier approvers (see 3.15). Views under `dean/approvals` and `finance/approvals`.

**Origin.** c18a4b1, 2195c34, fb00ed8 ("symmetric test coverage").

**Tests.** `Dean/ClaimDecisionTest` (5), `Dean/ApprovalsQueueTest` (4), `Dean/DecisionHistoryTest` (6), `Finance/ClaimDecisionTest` (6), `Finance/ApprovalsQueueTest` (4), `Finance/DecisionHistoryTest` (5).

### 3.12 Mark as paid with payment reference

**What it does.** Finance cannot mark a claim paid without entering a payment transaction ID or voucher number. The reference appears in the lecturer's paid email, the Finance history and the PDF.

**How built.** `claim_approvals.payment_reference` (string 100, indexed, added 2026-10-06). `ApproveClaimRequest` requires it when the user is Finance. `ClaimDecisionService::approve` throws `ClaimDecisionNotAllowedException` if a Finance approval has none, trims it, and stores it only for the Finance stage. `claims.paid_at` is set at the same time. `ClaimPaidMail` reads the reference from the Finance approval row.

**Origin.** 26b1ca0.

**Tests.** `Finance/PaymentReferenceTest` (19), plus the paid-mail assertions in `Finance/ClaimDecisionTest` (recipient, subject, reference).

### 3.13 Bulk approval and view tracking

**What it does.** HOD, Dean or Finance can tick several claims in their queue and approve them in one action, but only claims they have opened. For Finance, one payment reference is applied to the selected claims.

**How built.** `claim_views` table (unique on `claim_id` + `user_id`, `viewed_at`) written by `ApprovalsController::show` on every visit. `ClaimBulkApprovalService` loops over the posted ids and calls `ClaimDecisionService::approve` per claim, each in its own transaction, re-checking authorisation and "has been viewed" from the database (a disabled checkbox is only a hint). It returns a `ClaimBulkApprovalResult` listing successes and failures with reasons. Component `components/bulk-approval.blade.php`.

**Origin.** c179c86 (2026-09-04).

**Tests.** `Approvals/BulkApprovalTest` (9).

### 3.14 Approval references and signature visibility rules

**What it does.** Each HOD and Dean approval or rejection gets a unique reference `APR-YYYY-MM-NNNN`. Finance decisions get no APR reference (they carry the payment reference instead). On screen, an approver's signature image is shown only to that approver.

**How built.** `claim_approvals.reference` (unique, nullable, added 2026-10-03). `ApprovalReferenceGenerator` produces candidates; `ClaimDecisionService::assignReferenceIfApprovalStage` retries up to 20 times on a unique-constraint violation (SQLSTATE 23000) and throws `ApprovalReferenceGenerationException` if it cannot. `UserPolicy::viewSignature` allows only the owner; `components/approval-signature.blade.php` shows the image only if the file exists and the gate passes. The PDF embeds signatures as data URIs (dompdf fetches nothing over HTTP), so the PDF can show all stage signatures independently of the on-screen rule.

**Origin.** 26b1ca0.

**Tests.** `ApprovalReferenceTest` (30), `SignatureAccessTest` (9).

### 3.15 Onboarding invites and acceptance (Phase E)

**What it does.** An HOD searches for a lecturer in the synced timetable data, onboards them (qualification, optional "teaches ODeL"), and the lecturer receives an invite email with a link. On the link they set a password and bank details and are signed in. The HOD can see invite status (pending, accepted, expired), resend an invite, and change the ODeL flag.

**How built.** `Hod\PartTimeLecturersController`, `LecturerOnboardingService` (search, onboarded list, `onboard`, `resendInvite`, `setTeachesOdel`), `OnboardLecturerRequest`, `AcceptInviteRequest`. The timetable `part_timer` flag is deliberately not used for search (comment says it is unreliable). Invite columns on `users`: `invite_token` (unique), `invited_at`, `invite_accepted_at`, `onboarded_by_id`. The link is a temporary signed route valid 7 days; the POST re-checks the token because a resend replaces it. A tampered or expired link renders `auth/invite-unavailable` with HTTP 403 (handler in bootstrap/app.php). `InviteStatus` enum and `User::inviteStatus()` derive the status. Views `hod/lecturers/*`, `auth/invite-accept.blade.php`.

**Origin.** a5121d1 (search, dashboard stat cards) and 507e48b (complete).

**Tests.** `Hod/LecturerOnboardingTest` (15), `Hod/PartTimeLecturersTest` (16), `Auth/InviteAcceptanceTest` (7).

### 3.16 Emails

All mail is sent synchronously with `Mail::to(...)->send(...)`. Each send is wrapped in try/catch that logs the failure so the main action is never affected, except the password reset (see below).

| Mailable | Trigger | Recipient | Subject |
|---|---|---|---|
| `ClaimSubmittedMail` | Lecturer submits | Department email (HOD) | "Claim {ref} submitted for review" |
| `ClaimApprovedByHodMail` | HOD approves | Dean (school's Dean user, else school email) | "Claim {ref} approved by HOD, awaiting your review" |
| `ClaimApprovedByDeanMail` | Dean approves | Every Finance user, one mail each | "Claim {ref} approved by Dean, ready for payment" |
| `ClaimPaidMail` | Finance marks paid | Lecturer | "Claim {ref} has been paid" (body includes payment reference) |
| `ClaimRejectedMail` | Any stage rejects | Lecturer | "Claim {ref} returned for changes" |
| `ClaimApprovalOverriddenMail` | Dean or Finance rejects | Earlier approvers (HOD, and Dean if Finance rejects) | "Claim {ref} was rejected after your approval" |
| `LecturerInviteMail` | Onboard or resend invite | Lecturer | "You have been added to MUBAS Payment Claims" |
| Laravel `ResetPassword` notification | Forgot password | User | Laravel default |

Missing recipients (no department email, no Finance users, no resolvable Dean) are logged as warnings. Phase I (e29a81c) wrapped the password reset send so an SMTP failure is logged and shows a friendly error, replaced the em dashes in two subjects, and tightened the paid-mail test.

**Tests.** Mail assertions are spread across the decision, submission and onboarding tests; `Auth/PasswordResetTest` (5).

### 3.17 Public holidays (Phase M)

**What it does.** Sessions that fall on a public holiday are excluded from claims. Admin can add or remove holidays.

**How built.** No table or model, by design (comment: informational configuration). `config/holidays.php` holds the default 2026 list (ten holidays; two dates are flagged in comments as not fully verified). `PublicHolidayCalendar` returns the list and `match($date)`. The first admin add or remove moves the effective list into `storage/app/private/public-holidays.json`, which is outside version control, and the config is no longer consulted. `Admin\PublicHolidaysController`, `StorePublicHolidayRequest`, view `admin/public-holidays`. Single dates only; midsemester breaks are noted in the config as a separate undecided concern.

**Origin.** fb25140 (2026-09-15). A later fix (62eac97) stopped a test reading a stale local JSON file.

**Tests.** `Admin/PublicHolidaysControllerTest` (5), `Unit/Services/PublicHolidayCalendarTest` (6), `Lecturer/PublicHolidaySessionTest` (4).

### 3.18 ODeL manual session entry (Phase N)

**What it does.** For lecturers the HOD has flagged `teaches_odel`, the claim builder shows an extra section to enter ODeL (open, distance and e-learning) sessions manually (date, hours, module code and name, class, description). Reviewers see them in a labelled block, the reviewer banner calls ODeL hours out separately, and the PDF has a separate ODeL section.

**How built.** `users.teaches_odel` and `claim_sessions.is_odel` (both additive boolean columns, default false). `Claim::odelSessions()` and `duties()` split manual rows. `ClaimAutosaveService` normalises ODeL input: module code upper-cased, and the class code gets an "O" suffix when it matches a synced regular class (BIS2 becomes BIS2O). `ClaimSubmissionService::assertOdelSessionDatesAreValid` requires every ODeL session to have a date inside the claim period and not in the future (`OdelSessionDateException`). Non-ODeL lecturers see no ODeL UI anywhere.

**Origin.** 214a6e2, 38b6654, and the date and class rules in 26b1ca0.

**Tests.** `Lecturer/OdelEntryTest` (19), `Hod/OdelClaimReviewTest` (4), `Dean/OdelClaimReviewTest` (2), `Finance/OdelClaimReviewTest` (2), `ClaimDocumentOdelTest` (4).

### 3.19 PDF claim form (Phase H)

**What it does.** Generates the claim form PDF (labelled Form R.2704 in commit 38b6654) for download by the lecturer and by reviewers who may see the claim.

**How built.** `ClaimDocumentController::download` (authorised by `ClaimPolicy::download`), `ClaimDocumentBuilder` (reuses `ClaimSummaryBuilder`, adds a weekly contact-hours grid of 5 working days by 5 weeks per page and each stage's signature block), `ClaimDocumentData`, view `documents/claim-form.blade.php`, rendered with dompdf. The MUBAS crest and signatures are embedded as data URIs. Later commits added the logo and class codes (c179c86), the ODeL section (38b6654) and the references (26b1ca0).

**Origin.** First appears in 604fe90 (unclear from code why it sits in a login redesign commit).

**Tests.** `ClaimDocumentOdelTest` (4). General PDF download authorisation tests: unclear from code beyond that file and `SignatureAccessTest`.

### 3.20 Auth, profile and redirects

- Login by email and password (`AuthenticatedSessionController`), throttled. Role-based redirect after login and at `/` (`UserRole::dashboardRoute`). Sign-out and the root URL were fixed in f1bc9d3 after falling through to the stock welcome page.
- Password reset and confirm-password flows from Breeze; reset now fails gracefully.
- Email verification routes exist, but `MustVerifyEmail` is commented out in `User`, so verification is not enforced.
- Account deletion was removed (b80bca2).
- Profile page: details, password, bank details, signature.

**Tests.** `Auth/AuthenticationTest` (6), `PasswordResetTest` (5), `PasswordUpdateTest` (2), `PasswordConfirmationTest` (3), `EmailVerificationTest` (3).

### 3.21 UI redesigns

| Commit | Change |
|---|---|
| 2e140a7 | Login banner image replaced with a MUBAS lecturers photo |
| 604fe90 | Login page redesign with MUBAS crest and instructions link |
| b80bca2 | Password and verification pages restyled; account deletion removed |
| e6bd6d2 | Dashboard timetable horizontal scroll and day ordering fixed |
| 3c72607 | Lecturer dashboard redesign: responsive claims table, wording, "Revise" button, aligned columns |
| ce2e86b | Leftover viewport debug widget removed from the app layout |
| 7b09dcf | Paid claim view reduced to essentials plus PDF download (supervisor feedback) |

Shared Blade components exist (`auth-card-layout`, `primary-button`, `text-input`, `bulk-approval`, `approval-signature`, and others). The invite acceptance page and invite email were still on default styling at the time of this report (a restyle task is pending).

---

## 4. Claim lifecycle

### 4.1 Statuses

`ClaimStatus`: `draft`, `submitted`, `hod_approved`, `dean_approved`, `paid`, `rejected`.

### 4.2 Transitions

| # | From | To | Triggered by | Recorded | Email sent |
|---|---|---|---|---|---|
| 1 | (none) | draft | Lecturer starts a period | `claims` row, `claim_sessions` rows | None |
| 2 | draft | submitted | Lecturer submits | Snapshots and totals frozen, `reference` (CLM-...), `submitted_at`; new pending `claim_approvals` row (stage hod, approver and decision null) | `ClaimSubmittedMail` to department email |
| 3 | submitted | hod_approved | HOD approves | HOD row filled (decision approved, approver, `decided_at`, comment, `reference` APR-...); new pending Dean row | `ClaimApprovedByHodMail` to Dean |
| 4 | hod_approved | dean_approved | Dean approves | Dean row filled (with APR reference); new pending Finance row | `ClaimApprovedByDeanMail` to each Finance user |
| 5 | dean_approved | paid | Finance marks as paid | Finance row filled (decision approved, approver, `decided_at`, comment, `payment_reference`); `claims.paid_at` set; no next row, no APR reference | `ClaimPaidMail` to lecturer (includes payment reference) |
| 6 | submitted | rejected | HOD rejects | HOD row filled (decision rejected, comment required, APR reference) | `ClaimRejectedMail` to lecturer |
| 7 | hod_approved | rejected | Dean rejects | Dean row filled (rejected, APR reference) | `ClaimRejectedMail` to lecturer; `ClaimApprovalOverriddenMail` to HOD who approved |
| 8 | dean_approved | rejected | Finance rejects | Finance row filled (rejected, comment) | `ClaimRejectedMail` to lecturer; `ClaimApprovalOverriddenMail` to HOD and Dean who approved |
| 9 | rejected | submitted | Lecturer revises and resubmits | Snapshots refreshed, same CLM reference kept, overlap re-checked, ODeL dates re-checked; a new pending HOD row is added (old rows kept as history) | `ClaimSubmittedMail` to department email |

A rejected claim re-enters at the HOD stage regardless of which stage rejected it.

### 4.3 How Finance is stored and what it does

Finance is not a separate table or status flag. It is the third `stage` value in `claim_approvals` (`stage` enum: `hod`, `dean`, `finance`).

- When the Dean approves, `ClaimDecisionService::approve` creates a `claim_approvals` row with `stage = finance`, `approver_id = null`, `decision = null`, `decided_at = null` (the pending state; these columns were made nullable by the 2026-08-21 migration).
- The Finance queue (`Claim::awaitingFinanceDecision`) is every claim with status `dean_approved` that has a pending Finance row, across all schools.
- "Mark as paid" is the Finance stage's approve action: the row gets `decision = approved`, `approver_id`, `decided_at`, `comment`, and a required `payment_reference`. The claim moves to `paid` and `claims.paid_at` is set. Finance rows get no `APR-` reference.
- Finance can also reject, which sets status `rejected` and fills the Finance row with `decision = rejected`.
- Finance sees every claim (policy returns true) but only acts on `dean_approved` claims (`ApprovalStage::Finance->requiredCurrentStatus()`).
- Whether Finance performs the actual bank transfer is outside the system. The system records only that Finance confirmed payment and the reference they entered. Unclear from code whether the reference is verified against any bank system (it is not; it is free text up to 100 characters).

### 4.4 State diagram

```
                    submit                 HOD approve              Dean approve            Finance marks paid
   [draft] ---------------> [submitted] ----------------> [hod_approved] ----------------> [dean_approved] ----------------> [paid]
      ^                         |                              |                                |
      |                         | HOD reject                   | Dean reject                    | Finance reject
      |                         v                              v                                v
      |                                              [rejected]  <-------------------------------+
      |                                                  |
      +--------------------------------------------------+
        lecturer revises (claim editable again), then resubmit:
        rejected -> submitted (new pending HOD row)
```

---

## 5. Data model

### 5.1 Tables

| Table | Key columns | Relationships and notes |
|---|---|---|
| `users` | `id`, `name`, `email` (unique), `password`, `role` (enum), `timetable_username` (unique, nullable), `department_code`, `school_code`, `qualification` (enum PhD, Masters, Bachelors, Diploma, Other), `teaches_odel`, bank fields (`bank_name`, `bank_branch`, `account_number`, `account_holder_name`), `signature_path`, `invite_token` (unique), `invited_at`, `invite_accepted_at`, `onboarded_by_id` (FK users, null on delete), `synced_at` | Has many claims. Self-reference for onboarding. Department and school link by code strings, not foreign keys |
| `schools` | `id` (API id), `code` (unique), `name`, `email`, `synced_at` | Referenced by `departments.school_code` and `users.school_code` (by code) |
| `departments` | `id` (API id), `code` (unique), `code_2`, `code_3`, `name`, `email`, `school_code` | `email` is the HOD notification address |
| `semesters` | `id`, `external_id` (unique), `name`, `start_date`, `end_date`, `academic_year_id`, `status` (upcoming, active, closed), `semester_number` | Synced; admin sets `semester_number` |
| `modules` | `id` (API id), `code` (unique), `name`, `department_code`, `department_name`, `department_id` | Synced |
| `programs` | `id` (API id), `code` (unique), `name` | Synced |
| `classes` | `id` (API id), `code` (unique), `name` | Synced; model `SchoolClass` |
| `timetable_lecturers` | `id`, `username` (unique), `teacher_name`, `email`, `department_code`, `department_code_2`, `modules` (json) | Synced lecturers, source for HOD onboarding search |
| `hourly_rates` | `id`, `qualification` (enum), `rate_per_hour`, `effective_from`, `created_by` (FK users) | Index on (qualification, effective_from) |
| `claims` | `id`, `lecturer_id` (FK users), `period_type` (monthly, semester), `period_start`, `period_end`, `period_label`, `status` (enum), snapshot columns (`qualification_snapshot`, `rate_snapshot`, `bank_name_snapshot`, `bank_branch_snapshot`, `account_number_snapshot`, `account_holder_name_snapshot`), `total_hours`, `total_amount`, `lecturer_note`, `reference` (unique), `submitted_at`, `paid_at` | Indexes on (lecturer_id, status) and (lecturer_id, period_start). Protected by `ClaimObserver` |
| `claim_sessions` | `id`, `claim_id` (FK, cascade delete), `source` (timetable, manual), `activity_type`, `is_odel`, `session_date`, `day`, `time`, `module_code`, `module_name`, `class_code`, `room`, `semester_id`, `semester_name`, `hours`, `student_count`, `script_count`, `description`, `confirmed`, `stale`, `lecturer_note`, `evidence_path`, `evidence_filename` | Holds timetable sessions, duties and ODeL sessions in one table |
| `claim_approvals` | `id`, `claim_id` (FK, cascade), `approver_id` (FK users, nullable), `stage` (hod, dean, finance), `decision` (approved, rejected, nullable), `comment`, `decided_at`, `reference` (unique, nullable), `payment_reference` (indexed, nullable) | One row per stage per attempt. Null `approver_id` and `decision` mean pending |
| `claim_views` | `id`, `claim_id` (FK, cascade), `user_id` (FK, cascade), `viewed_at`; unique (`claim_id`, `user_id`) | Evidence a reviewer opened a claim |
| `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs` | Laravel framework tables | `jobs` tables unused by the app |

Public holidays are not in the database (JSON file on the private disk, see 3.17).

### 5.2 ERD

```mermaid
erDiagram
    USERS ||--o{ CLAIMS : "lecturer_id"
    USERS ||--o{ USERS : "onboarded_by_id"
    USERS ||--o{ CLAIM_APPROVALS : "approver_id"
    USERS ||--o{ CLAIM_VIEWS : "user_id"
    USERS ||--o{ HOURLY_RATES : "created_by"
    CLAIMS ||--o{ CLAIM_SESSIONS : "claim_id"
    CLAIMS ||--o{ CLAIM_APPROVALS : "claim_id"
    CLAIMS ||--o{ CLAIM_VIEWS : "claim_id"
    SCHOOLS ||--o{ DEPARTMENTS : "school_code (by code)"
    DEPARTMENTS ||--o{ USERS : "department_code (by code)"
    SCHOOLS ||--o{ USERS : "school_code (by code)"
    TIMETABLE_LECTURERS ||--o| USERS : "username = timetable_username (by value)"

    USERS {
        bigint id PK
        string email UK
        enum role
        string department_code
        string school_code
        enum qualification
        bool teaches_odel
        string invite_token UK
        string signature_path
    }
    CLAIMS {
        bigint id PK
        bigint lecturer_id FK
        enum period_type
        date period_start
        date period_end
        enum status
        decimal rate_snapshot
        decimal total_hours
        decimal total_amount
        string reference UK
        timestamp submitted_at
        timestamp paid_at
    }
    CLAIM_SESSIONS {
        bigint id PK
        bigint claim_id FK
        enum source
        enum activity_type
        bool is_odel
        date session_date
        string class_code
        decimal hours
        int student_count
        bool confirmed
        bool stale
    }
    CLAIM_APPROVALS {
        bigint id PK
        bigint claim_id FK
        bigint approver_id FK
        enum stage
        enum decision
        text comment
        timestamp decided_at
        string reference UK
        string payment_reference
    }
    CLAIM_VIEWS {
        bigint id PK
        bigint claim_id FK
        bigint user_id FK
        timestamp viewed_at
    }
    HOURLY_RATES {
        bigint id PK
        enum qualification
        decimal rate_per_hour
        date effective_from
        bigint created_by FK
    }
    SCHOOLS {
        bigint id PK
        string code UK
        string email
    }
    DEPARTMENTS {
        bigint id PK
        string code UK
        string email
        string school_code
    }
    TIMETABLE_LECTURERS {
        bigint id PK
        string username UK
        string department_code
    }
```

Notable constraints: unique `claims.reference` and `claim_approvals.reference` (backed by retry loops), unique (`claim_id`, `user_id`) on views, cascade delete of sessions, approvals and views with their claim, and the immutability observers described in 3.8.

---

## 6. Architecture and conventions

- **Layering.** Routes, then thin controllers, then services in `app/Services`. Controllers validate through Form Requests (`app/Http/Requests`), authorise through policies or gates, call a service, and redirect. Business rules (state transitions, snapshots, overlap, references, totals) sit in services. Example: `ClaimDecisionController` delegates to `ClaimDecisionService` and `ClaimBulkApprovalService`.
- **Enums.** Backed enums for roles, statuses, stages, decisions, qualification, session source, activity type, invite status and timeline state. `ApprovalStage` encodes the approval chain (required status, resulting status, next stage), so adding or reordering stages is a change in one place.
- **Policies.** `ClaimPolicy` (review, download) and `UserPolicy` (viewSignature). Authorisation is repeated inside services against fresh database state.
- **Read models.** Page data is built by builder classes returning plain data objects: `LecturerDashboardService`/`LecturerDashboardData`, `ClaimSummaryBuilder`/`ClaimSummaryData` (lecturer pages, pre- and post-submit), `ClaimReviewBuilder`/`ClaimReviewData` (reviewer pages, always from frozen snapshots), `ClaimTimelineBuilder`/`ClaimTimelineData`, `ClaimDocumentBuilder`/`ClaimDocumentData` (PDF). Blade views contain no queries (stated in service docblocks).
- **Shared controllers.** HOD, Dean and Finance share `ApprovalsController` and `ClaimDecisionController`; the stage comes from the user's role, while each role keeps its own view folder.
- **Observers.** `ClaimObserver` and `ClaimSessionObserver` enforce immutability at the model level.
- **Concurrency and integrity.** Transactions with `lockForUpdate` on submit and on every decision; unique indexes plus bounded retry loops for references; per-claim transactions in bulk approval.
- **Naming.** Services named for the act (`ClaimSubmissionService`), exceptions named for the failure (`ClaimOverlapException`, `BankDetailsMissingException`), route names prefixed by role (`hod.approvals.show`), additive migrations for later columns (`add_is_odel_to_claim_sessions_table`).
- **External calls.** All timetable API access goes through `TimetableApiClient`: parallel requests, 10 second timeout, cache with semester-aware TTL, a "last fetched" marker per lecturer, scheduled refresh commands, and cached-only reads for the dashboard so a slow API does not block page loads. A failed manual refresh raises `TimetableRefreshFailedException`.
- **Mail.** Plain `Mailable` classes with Blade views in `resources/views/emails`, sent synchronously through one `send` helper per service that catches and logs failures.
- **Comments.** Class docblocks explain design decisions in prose (why, not what), which makes the code a useful source for the write-up.

---

## 7. Requirements derived from the code

"Enforced" means a test or code path blocks the behaviour. "Inferred" means it is a reasonable expectation not enforced in code.

### 7.1 Functional requirements

| ID | Requirement | Feature | Status |
|---|---|---|---|
| FR1 | Users sign in with email and password and land on their role's page | 3.20 | Enforced |
| FR2 | Reference data and lecturer timetables are imported from the MUBAS timetable API and kept fresh | 3.1 | Enforced |
| FR3 | A lecturer can build a claim for a month or a semester from their timetable | 3.4 | Enforced |
| FR4 | Recurring slots are expanded into dated sessions inside the period | 3.4 | Enforced |
| FR5 | Sessions on public holidays are excluded | 3.17 | Enforced |
| FR6 | The lecturer records a student count per class, manually or by CSV roster import | 3.5 | Enforced |
| FR7 | The lecturer can add extra duties (marking, invigilation, consultation, other) with hours and description, and attach evidence | 3.5 | Enforced |
| FR8 | Drafts autosave and can be resumed; timetable changes are reconciled | 3.6 | Enforced |
| FR9 | Bank details are required before submission | 3.7, 3.8 | Enforced |
| FR10 | The system computes claim totals from confirmed hours and the rate for the lecturer's qualification | 3.4, 3.8 | Enforced |
| FR11 | Two non-rejected claims for one lecturer cannot overlap in dates | 3.4, 3.10 | Enforced (also re-checked on resubmission) |
| FR12 | Submitting freezes rate, qualification, bank details, hours and amount | 3.8 | Enforced |
| FR13 | Each claim gets a unique CLM reference | 3.8 | Enforced |
| FR14 | The lecturer can track a claim through the approval stages | 3.9 | Enforced |
| FR15 | The HOD approves or rejects claims from their department; rejection needs a comment | 3.10 | Enforced |
| FR16 | The Dean approves or rejects claims from their school | 3.11 | Enforced |
| FR17 | Finance marks claims as paid and must supply a payment reference | 3.12 | Enforced |
| FR18 | A rejected claim can be revised and resubmitted, returning to the HOD | 3.10 | Enforced |
| FR19 | HOD and Dean decisions carry a unique APR reference | 3.14 | Enforced |
| FR20 | Reviewers can approve several claims at once, but only ones they have opened | 3.13 | Enforced |
| FR21 | Each reviewer can see a history of claims they processed | 3.10, 3.11 | Enforced |
| FR22 | The HOD can onboard a part-time lecturer, who receives a time-limited invite link and sets a password and bank details | 3.15 | Enforced |
| FR23 | The HOD can resend an invite, which invalidates the previous link | 3.15 | Enforced |
| FR24 | The HOD can flag a lecturer as teaching ODeL; only then can ODeL sessions be entered | 3.18 | Enforced |
| FR25 | ODeL sessions must be dated inside the claim period and not in the future | 3.18 | Enforced |
| FR26 | A PDF claim form can be downloaded by the claim's lecturer and by authorised reviewers | 3.19 | Enforced |
| FR27 | Email notifications are sent at submission, each approval, payment, rejection and invite | 3.16 | Enforced (failures logged, not retried) |
| FR28 | Admin maintains hourly rates by qualification with effective dates | 3.3 | Enforced |
| FR29 | Admin maintains public holidays and semester numbers | 3.17, 3.3 | Enforced |
| FR30 | Approvers and lecturers can upload a signature that appears on the PDF | 3.10, 3.19 | Enforced |
| FR31 | Users can reset a forgotten password | 3.20 | Enforced |

### 7.2 Non functional requirements

| ID | Category | Requirement | Evidence | Status |
|---|---|---|---|---|
| NFR1 | Security | Access is role based and, for claims, scoped by department or school | `CheckRole`, `ClaimPolicy`, query scopes | Enforced |
| NFR2 | Security | Direct URL access to another department's claim is refused | Policy plus tests per role | Enforced |
| NFR3 | Security | Signature images are served only to their owner | `UserPolicy`, `SignatureAccessTest` | Enforced |
| NFR4 | Security | Invite links are signed, expire after 7 days and are single-use via token | Route `signed`, token check | Enforced |
| NFR5 | Security | Login attempts are rate limited | `LoginRequest` | Enforced |
| NFR6 | Security | Posted claim ids in bulk approval are not trusted | `ClaimBulkApprovalService` | Enforced |
| NFR7 | Auditability | Every decision records approver, time, comment and reference | `claim_approvals` | Enforced |
| NFR8 | Auditability | Rejected attempts are kept; resubmission adds rows rather than overwriting | Timeline design | Enforced |
| NFR9 | Auditability | The system records that an approver opened a claim | `claim_views` | Enforced |
| NFR10 | Data integrity | Submitted claim data cannot change | Observers, immutability tests | Enforced |
| NFR11 | Data integrity | References are unique under concurrent use | Unique indexes plus retry loops | Enforced |
| NFR12 | Data integrity | Decisions and status changes are atomic and race-safe | Transactions with row locks | Enforced |
| NFR13 | Usability | Draft work is not lost (autosave) and pages work at phone width | Autosave; responsive redesigns | Autosave enforced; responsive behaviour inferred from commits (3c72607), not tested |
| NFR14 | Usability | Plain-language tracking messages and error pages for expired invites | Timeline builder, `invite-unavailable` | Enforced |
| NFR15 | Maintainability | Thin controllers, services, enums and policies; tests accompany each phase | Layering, 377 tests | Convention, followed throughout |
| NFR16 | Reliability | A mail failure must not break the user action | try/catch around sends, Phase I tests | Enforced (no retry) |
| NFR17 | Reliability | Timetable API slowness or outage should not block the dashboard | Cached reads, scheduled refresh | Enforced for reads |
| NFR18 | Performance | Cache TTL adapts to semester stage | `TimetableFreshnessPolicy` | Enforced |
| NFR19 | Security | Production must not expose the dev login route | Registered only in `local` environment | Enforced by environment check; depends on correct `APP_ENV` |
| NFR20 | Reliability | Scheduled sync runs on the server | `routes/console.php` | Inferred; server cron not in repo |

---

## 8. Inputs for diagrams

### 8.1 Use cases per actor

**Lecturer**
- Sign in, sign out, reset password
- View dashboard and weekly timetable
- Refresh timetable
- Start a claim (choose period)
- Confirm sessions and enter student counts
- Import class roster (CSV)
- Add extra duties and upload evidence
- Enter ODeL sessions (if flagged)
- Autosave, resume or delete a draft
- Update bank details and signature
- Review summary and submit claim
- Track claim status
- View rejection reason, revise and resubmit
- Download claim PDF
- Accept invite and set password (first time)

**HOD**
- Sign in
- View department approval queue
- Open and review a claim (recorded as viewed)
- Approve claim, reject claim with comment
- Bulk approve opened claims
- View decision history
- Search timetable lecturers
- Onboard a part-time lecturer, set ODeL flag
- View onboarded lecturers and invite status
- Resend invite
- Download claim PDF
- Manage signature

**Dean**
- Sign in
- View school approval queue
- Open and review a claim
- Approve, reject with comment
- Bulk approve opened claims
- View decision history
- Download claim PDF, manage signature

**Finance**
- Sign in
- View all Dean-approved claims
- Open and review a claim
- Mark as paid with payment reference, or reject with comment
- Bulk mark as paid with one reference
- View decision history
- Download claim PDF, manage signature

**Admin**
- Sign in
- Add hourly rates
- Set semester numbers
- Add and remove public holidays

**External actors**
- Timetable API (supplies data on request)
- SMTP mail server (delivers notifications)

### 8.2 Data flow (DFD inputs)

**External entities:** Lecturer, HOD, Dean, Finance, Admin, Timetable API, SMTP mail server.

**Data stores:**

| ID | Store | Holds |
|---|---|---|
| D1 | Users | Accounts, roles, bank details, signature path, invite state |
| D2 | Timetable reference data | Schools, departments, semesters, modules, programs, classes, timetable lecturers |
| D3 | Claims | Claims and claim sessions |
| D4 | Approvals | Claim approvals and claim views |
| D5 | Rates | Hourly rates |
| D6 | Public holidays | JSON file / config |
| D7 | Cache | Cached timetable API responses |
| D8 | File storage | Signatures, evidence uploads |

**Level 0 (single process "MUBAS Payment Claims System"):**
- Lecturer sends timetable requests, claim data, bank details; receives dashboard, claim status, PDF, notifications.
- HOD, Dean, Finance send decisions and payment references; receive queues, claim details, PDFs.
- HOD sends onboarding data; the system sends an invite via the mail server.
- Admin sends rates and holidays.
- Timetable API sends reference data and sessions in response to requests.
- The system sends all notification emails to the SMTP server.

**Level 1 processes:**

| # | Process | Inputs | Outputs / stores touched |
|---|---|---|---|
| 1.0 | Authenticate and route by role | Credentials | Session, D1 |
| 2.0 | Sync timetable data | Timetable API responses | D2, D7 |
| 3.0 | Build claim | Period choice, counts, duties, ODeL entries, roster CSV, evidence | Reads D2, D5, D6, D7; writes D3, D8 |
| 4.0 | Submit claim | Lecturer confirmation | Reads D1, D5; writes D3 (snapshots), D4 (pending HOD row); email to HOD |
| 5.0 | Review and decide (HOD, Dean, Finance) | Approve, reject, comment, payment reference | Reads D3, D4; writes D3 (status), D4 (decision, references, next pending row); emails |
| 6.0 | Bulk approve | List of claim ids | Same as 5.0 per claim; reads D4 views |
| 7.0 | Track claim | Claim id | Reads D3, D4 |
| 8.0 | Generate PDF | Claim id | Reads D3, D4, D1, D8 |
| 9.0 | Onboard lecturer | Timetable lecturer, qualification, ODeL flag | Reads D2; writes D1; invite email |
| 10.0 | Accept invite | Signed link, password, bank details | Writes D1 |
| 11.0 | Administer rates, holidays, semesters | Admin input | Writes D5, D6, D2 (semester number) |
| 12.0 | Send notifications | Events from 4.0, 5.0, 9.0, password reset | SMTP server |

### 8.3 Sequence diagram: submit, approve, pay

```mermaid
sequenceDiagram
    actor L as Lecturer
    actor H as HOD
    actor D as Dean
    actor F as Finance
    participant App as Claims System
    participant DB as Database
    participant Mail as SMTP

    L->>App: Submit claim
    App->>DB: Lock claim, re-check overlap, rate, bank details
    App->>DB: Freeze snapshots, status = submitted, add pending HOD row
    App->>Mail: ClaimSubmittedMail to department email
    App-->>L: Redirect to dashboard

    H->>App: Open claim
    App->>DB: Record claim view
    H->>App: Approve
    App->>DB: Fill HOD row (APR ref), status = hod_approved, add pending Dean row
    App->>Mail: ClaimApprovedByHodMail to Dean

    D->>App: Open claim, then approve
    App->>DB: Fill Dean row (APR ref), status = dean_approved, add pending Finance row
    App->>Mail: ClaimApprovedByDeanMail to each Finance user

    F->>App: Open claim, enter payment reference, mark as paid
    App->>DB: Fill Finance row (payment_reference), status = paid, paid_at = now
    App->>Mail: ClaimPaidMail to Lecturer (with reference)
    L->>App: Track claim or download PDF
```

---

## 9. Testing and quality

- **Count.** 377 tests, 1184 assertions, all passing. Test files: 52 under `tests/Feature` and `tests/Unit` (including two framework example tests).
- **Organisation.** Feature tests are grouped by role (`Lecturer`, `Hod`, `Dean`, `Finance`, `Admin`, `Approvals`, `Auth`) and by cross-cutting concern at the top level (`ClaimImmutabilityTest`, `ApprovalReferenceTest`, `SignatureAccessTest`). `phpunit.xml` uses the `array` mailer and `sync` queue, and tests fake `Mail`, `Notification` and `Storage` where needed.
- **Well covered.**
  - Approval chain for all three roles, with symmetric tests per role (queue, decision, history)
  - Approval references (30 tests) and payment references (19 tests)
  - Immutability and snapshots
  - ODeL entry and review (about 31 tests across roles and PDF)
  - Invite flow and HOD onboarding (about 38 tests)
  - Session expansion (14 tests) and bulk approval (9 tests)
  - Revise and resubmit (13 tests)
  - Authorisation (role and department or school scoping, signatures)
- **Thinner or absent.**
  - PDF output: only the ODeL document tests (4) are named for the PDF; layout and general content checks are unclear from code
  - Mail content: assertions mostly check recipient and a few subjects; the paid mail is the only one asserting body content
  - Real SMTP delivery is untested (manual check only)
  - Browser and phone-width behaviour (no browser tests); JavaScript behaviour of autosave and the builder is not unit tested
  - Scheduled commands (`SyncTimetableData`, `RefreshTimetableSessions`) have no dedicated test files; `TimetableApiClientTest` covers the client
  - Admin rates and semester screens have light coverage (`HourlyRateTest` 4, `SemestersControllerTest` 3)
  - Evidence upload: covered inside builder tests only (unclear from code how deep)
  - No test for the local-only dev login route being absent outside `local`
- **Quality practices seen.** Laravel Pint is installed. Code comments record decisions. Defensive re-validation at the service layer is consistent.

---

## 10. Gaps and not built

### Planned but not built (no commits or code found)

| Item | Notes |
|---|---|
| Phase F: transaction PIN and bank security | No PIN column, request or route. Bank details are plain columns with no `encrypted` cast in `User::casts()` |
| Phase J: analytics | No reports or analytics routes or views |
| Phase L: hardening and admin landing page | The admin dashboard route renders a placeholder page ("coming soon") |

### Other gaps and leftovers observed

- **Email verification** routes exist, but `MustVerifyEmail` is commented out, so unverified addresses can sign in.
- **Mail is synchronous with no retry.** A failed send is logged and lost; there is no outbox or resend. The invite flash message says an invite was sent even if the send failed (the HOD would need to resend).
- **Unused skeleton pieces.** `welcome.blade.php`, `ExampleTest` files, the `jobs` and `job_batches` tables, and the stock Laravel `CHANGELOG.md` and `README.md` (no project documentation in the README).
- **Dev-only route** `/__dev-login/{user}` is guarded only by `APP_ENV=local`.
- **Account provisioning.** No screen to create HOD, Dean, Finance or Admin users; only `DatabaseSeeder` and the timetable sync are visible. Unclear from code how production accounts are meant to be created.
- **Department and school links by code strings**, not foreign keys, so data consistency depends on the sync.
- **Public holidays** are single dates only; midsemester breaks and study weeks are noted in `config/holidays.php` as not yet decided. Two seeded 2026 dates are flagged there as not fully verified.
- **Qualification set.** The original `users.qualification` enum listed five values (including Diploma and Other). Migration `narrow_qualification_enum_on_users_table` narrows it to PhD, Masters and Bachelors on MySQL only (it refuses to run if rows use the other two values; SQLite tests rely on the PHP `Qualification` enum instead). A lecturer without a qualification cannot be priced and submission fails with `NoApplicableRateException`.
- **Phase H attribution.** The PDF form was added inside a commit titled as a login redesign (604fe90), so the history does not show the PDF as its own phase.
- **No `TODO` or `FIXME` markers** were found in `app`, `resources`, `routes` or `config`.
- **Untracked file** `build.zip` in the repo folder at the time of writing (not committed).
- **Supervisor feedback** is explicit in only one commit message (7b09dcf). Other requirements came from the roadmap and are not attributed in the history.
