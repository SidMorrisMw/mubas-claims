# MUBAS Claims: system as built

Derived from the code only (39 migration files, models, observers, casts, sync command). Where the code does not settle a point it is marked "unverified". The project `.env` was not read. Part 1 only: Parts 2 onward were not received (see the note at the end).

Conventions: "ts" = timestamp. "null" = nullable. "FK" = a real database foreign key. Enum columns on SQLite are TEXT with a CHECK; on MySQL they are native ENUMs.

## Part 1. Database and ERD

### 1.1 Data dictionary (final state after all 39 migrations)

#### (a) Core domain tables

##### users
Everyone who logs in (lecturer, HOD, Dean, Finance, admin), plus bank details and onboarding state.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id | bigint unsigned, auto | no | | PK |
| name | string | no | | |
| email | string | no | | UNIQUE |
| email_verified_at | ts | yes | | |
| password | string | no | | cast `hashed` |
| role | enum(lecturer, hod, dean, finance, admin) | no | lecturer | |
| is_active | boolean | no | true | added 2026_10_22 |
| timetable_username | string | yes | | UNIQUE |
| department_code | string | yes | | no FK, matches departments.code |
| school_code | string | yes | | no FK, matches schools.code |
| qualification | enum(PhD, Masters, Bachelors) | yes | | narrowed to 3 values on MySQL only; on SQLite the original 5-value CHECK (adds Diploma, Other) remains and the PHP enum `Qualification` enforces the 3 |
| teaches_odel | boolean | no | false | set by the HOD |
| bank_name | string | yes | | |
| bank_branch | string | yes | | |
| account_number | text | yes | | **ENCRYPTED** (cast `EncryptedBankField`, Laravel Crypt) |
| account_holder_name | text | yes | | **ENCRYPTED** (same cast) |
| signature_path | string | yes | | path to an uploaded signature file |
| synced_at | ts | yes | | |
| remember_token | string(100) | yes | | hidden |
| invite_token | string | yes | | UNIQUE; hidden |
| invited_at | ts | yes | | |
| invite_accepted_at | ts | yes | | |
| onboarded_by_id | bigint unsigned | yes | | FK users.id, ON DELETE SET NULL |
| created_at, updated_at | ts | yes | | |

Indexes: PK id; UNIQUE email; UNIQUE timetable_username; UNIQUE invite_token; FK index on onboarded_by_id. Notes: `account_number` and `account_holder_name` were widened to text so ciphertext fits. The cast tolerates legacy plaintext; the `claims:bank-encrypt` command converts it.

##### claims
One payment claim for one lecturer and one period (a month or a whole semester).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id | bigint unsigned, auto | no | | PK |
| lecturer_id | bigint unsigned | no | | FK users.id (no cascade, restrict) |
| period_type | enum(monthly, semester) | no | | |
| period_start | date | no | | |
| period_end | date | no | | |
| period_label | string | yes | | e.g. "October 2026" or "Semester 2 (2025/2026)"; used to tell concurrent semester claims apart |
| status | enum(draft, submitted, hod_approved, dean_approved, paid, rejected) | no | draft | |
| qualification_snapshot | enum(PhD, Masters, Bachelors) | yes | | **SNAPSHOT** |
| rate_snapshot | decimal(10,2) | yes | | **SNAPSHOT** |
| scripts_per_hour_snapshot | unsigned smallint | yes | | **SNAPSHOT** (from app_settings at submit) |
| bank_name_snapshot | string | yes | | **SNAPSHOT** |
| bank_branch_snapshot | string | yes | | **SNAPSHOT** |
| account_number_snapshot | text | yes | | **SNAPSHOT, ENCRYPTED** |
| account_holder_name_snapshot | text | yes | | **SNAPSHOT, ENCRYPTED** |
| total_hours | decimal(6,2) | no | 0 | stored total, frozen at submission |
| total_amount | decimal(12,2) | no | 0 | stored total, frozen at submission |
| lecturer_note | text | yes | | |
| reference | string | yes | | UNIQUE; set at first submission, format `CLM-YYYY-MM-NNNN` (from tests) |
| submitted_at | ts | yes | | |
| paid_at | ts | yes | | |
| archived_at | ts | yes | | set when a returned claim is removed from the lecturer's list or superseded |
| created_at, updated_at | ts | yes | | |

Indexes: PK; UNIQUE reference; INDEX (lecturer_id, status); INDEX (lecturer_id, period_start); FK index on lecturer_id.
Freeze rule (application, `ClaimObserver`): once a claim has left draft or rejected, changing lecturer_id, period_type, period_start, period_end, any snapshot column, total_hours or total_amount throws `ClaimNotEditableException`. status, reference, submitted_at, paid_at, archived_at and lecturer_note stay writable.

##### claim_sessions
The rows of a claim: dated timetable teaching sessions and manual duties (marking, invigilation, consultation, other, ODeL).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id | bigint unsigned, auto | no | | PK |
| claim_id | bigint unsigned | no | | FK claims.id, ON DELETE CASCADE |
| source | enum(timetable, manual) | no | | |
| activity_type | enum(teaching, marking, invigilation, consultation, other) | no | | |
| is_odel | boolean | no | false | ODeL sessions are `manual` rows with this flag |
| invigilation_type | string | yes | | PHP enum values: exam, deferred, supplementary |
| session_date | date | yes | | marking rows have none |
| day | string | yes | | |
| time | string | yes | | single text such as "07:30 - 09:20" (start and end together) |
| module_code | string | yes | | copied text |
| module_name | string | yes | | copied text |
| class_code | string | yes | | copied text |
| room | string | yes | | |
| semester_id | bigint unsigned | yes | | no FK; matches semesters.external_id |
| semester_name | string | yes | | copied label |
| hours | decimal(5,2) | no | | |
| student_count | unsigned int | yes | | for HOD verification only |
| script_count | unsigned int | yes | | marking input; hours worked out from it |
| description | text | yes | | |
| confirmed | boolean | no | true | ticked by the lecturer |
| stale | boolean | no | false | no longer on the live timetable |
| lecturer_note | text | yes | | |
| evidence_path | string | yes | | private-disk path |
| evidence_filename | string | yes | | |
| override_reason | string(255) | yes | | non-teaching day override |
| override_period_name | string | yes | | |
| created_at, updated_at | ts | yes | | |

Indexes: PK; FK index on claim_id. There is no unique key on the session identity: duplicate protection is application logic (`ClaimDraftService`, `ClaimOverlapGuard`, `ClaimSubmissionService`), not a database constraint.
Freeze rule (application, `ClaimSessionObserver`): creating, saving or deleting a session on a claim that is not editable (not draft or rejected) throws.

##### claim_approvals
One decision slot per approval stage attempt (HOD, Dean, Finance). A pending slot has no approver and no decision.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id | bigint unsigned, auto | no | | PK |
| claim_id | bigint unsigned | no | | FK claims.id, ON DELETE CASCADE |
| approver_id | bigint unsigned | yes | | FK users.id (no cascade); null while pending |
| stage | enum(hod, dean, finance) | no | | |
| decision | enum(approved, rejected) | yes | | null while pending |
| comment | text | yes | | "comment required on rejection" is a form-request rule, not a constraint |
| decided_at | ts | yes | | |
| reference | string | yes | | UNIQUE; `APR-YYYY-MM-NNNN` for HOD and Dean decisions (backfilled by migration for older rows) |
| payment_reference | string(100) | yes | | INDEX; transaction or voucher number entered by Finance (required for Finance approvals per `ApproveClaimRequest`) |
| created_at, updated_at | ts | yes | | |

Indexes: PK; UNIQUE reference; INDEX payment_reference; FK indexes on claim_id and approver_id. There is no unique (claim_id, stage): a resubmitted claim gains new rows (SemesterClaimTest shows a second approval row after resubmission).

##### claim_views
Records that an approver opened a claim (the evidence bulk approval relies on).

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id | bigint unsigned, auto | no | | PK |
| claim_id | bigint unsigned | no | | FK claims.id, ON DELETE CASCADE |
| user_id | bigint unsigned | no | | FK users.id, ON DELETE CASCADE |
| viewed_at | ts | no | | no created_at or updated_at |

Indexes: PK; UNIQUE (claim_id, user_id).

##### hourly_rates
Rate per hour by qualification and effective date; the claim copies the resolved rate into rate_snapshot at submission.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id | bigint unsigned, auto | no | | PK |
| qualification | enum(PhD, Masters, Bachelors) | no | | |
| rate_per_hour | decimal(10,2) | no | | |
| effective_from | date | no | | |
| created_by | bigint unsigned | no | | FK users.id (no cascade) |
| created_at, updated_at | ts | yes | | |

Indexes: PK; INDEX (qualification, effective_from); FK index on created_by.

##### semesters
Academic semesters. Rows are synced from the university API (`upsertSemester`, keyed on external_id); the admin sets `semester_number`.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id | bigint unsigned, auto | no | | PK |
| external_id | bigint unsigned | no | | UNIQUE; the id the timetable API and claim_sessions.semester_id use |
| name | string | no | | e.g. "Semester , 2025/2026"; the label shown is built by the model from name and semester_number |
| start_date | string | yes | | **text, not a date column**; may hold a plain date or an ISO timestamp in UTC (parsed in Africa/Blantyre by `ClaimSessionExpander::parseDate`) |
| end_date | string | yes | | same |
| academic_year_id | bigint unsigned | yes | | no FK |
| status | enum(upcoming, active, closed) | no | active | |
| semester_number | unsigned tinyint | yes | | |
| synced_at | ts | yes | | no created_at or updated_at |

Indexes: PK; UNIQUE external_id. Two rows can share the same label and dates (the code treats them as one group).

##### non_teaching_periods
Dates (holidays, breaks) on which teaching sessions are not claimed by default. Seeded once with public holidays by a data migration.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id | bigint unsigned, auto | no | | PK |
| name | string | no | | |
| start_date | date | no | | |
| end_date | date | no | | |
| created_at, updated_at | ts | yes | | |

Indexes: PK; INDEX (start_date, end_date).

##### app_settings
Key/value settings editable by the admin.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| key | string(100) | no | | PK (non-incrementing) |
| value | string | no | | |
| updated_by | bigint unsigned | yes | | FK users.id, ON DELETE SET NULL |
| created_at, updated_at | ts | yes | | |

Keys found in code: `scripts_per_hour` (default 6), `remind_after_days` (default 7).

##### audit_logs
Append-only record of notable actions.

| Column | Type | Null | Default | Notes |
|---|---|---|---|---|
| id | bigint unsigned, auto | no | | PK |
| actor_id | bigint unsigned | yes | | FK users.id, ON DELETE SET NULL |
| action | string | no | | INDEX; e.g. `claim.deleted`, `claim.archived` |
| subject_type | string | yes | | model class name; polymorphic, no FK |
| subject_id | bigint unsigned | yes | | polymorphic, no FK |
| summary | string | no | | |
| meta | json | yes | | **JSON** (cast `array`) |
| created_at | ts | yes | | INDEX; no updated_at |

#### (b) Timetable reference tables (synced from the university API by `SyncTimetableData`)
None of these has created_at or updated_at; each has `synced_at` (ts, null). Ids for schools, departments, modules, programs and classes are the API's ids (primary key, not auto-increment).

| Table | Columns (type, null) | Keys |
|---|---|---|
| schools | id bigint PK; code string; name string; email string null; synced_at | UNIQUE code |
| departments | id bigint PK; code string; code_2 string null; code_3 string null; name string; email string null; school_code string null; synced_at | UNIQUE code; school_code has no FK |
| modules | id bigint PK; code string; name string; department_code string null; department_name string null; department_id bigint null; synced_at | UNIQUE code; no FKs |
| programs | id bigint PK; code string; name string; synced_at | UNIQUE code |
| classes | id bigint PK; code string; name string; synced_at | UNIQUE code |
| timetable_lecturers | id bigint auto PK; username string; teacher_name string null; email string null; department_code string null; department_code_2 string null; modules **JSON** null (array of module_code, class_code, semester_id); synced_at | UNIQUE username; INDEX department_code |

Notes: the sync keeps a department's locally edited email when one is already set (code at `upsertDepartment`). `semesters` (listed above) is also synced from the same API.

#### (c) Framework tables (brief)
- `password_reset_tokens` (email PK, token, created_at).
- `sessions` (id PK, user_id null indexed with no FK, ip_address, user_agent, payload, last_activity indexed).
- `cache`, `cache_locks`.
- `jobs`, `job_batches`, `failed_jobs`.
- `migrations`: created by the framework, no migration file in the project.
- Whether sessions, cache and queue actually use these tables depends on the live `.env`: **unverified**. `.env.example` sets all three to `database` and `DB_CONNECTION=sqlite`; the production database engine is **unverified** (a migration branches on `mysql`, which suggests MySQL).

### 1.2 Relationships

"FK" means a real database foreign key. "Application" means joined or checked only in PHP, with nothing in the schema.

| # | Relationship | Cardinality | Enforced by | On delete |
|---|---|---|---|---|
| 1 | users (lecturer) to claims via claims.lecturer_id | 1 to many | FK | restrict (no cascade) |
| 2 | claims to claim_sessions via claim_id | 1 to many | FK | cascade |
| 3 | claims to claim_approvals via claim_id | 1 to many | FK | cascade |
| 4 | users (approver) to claim_approvals via approver_id | 1 to many, optional | FK | restrict; null while pending |
| 5 | claims to claim_views, users to claim_views | many to many through the table, one row per pair | FK both sides, plus UNIQUE (claim_id, user_id) | cascade both |
| 6 | users to hourly_rates via created_by | 1 to many | FK | restrict |
| 7 | users to app_settings via updated_by | 1 to many | FK | set null |
| 8 | users to audit_logs via actor_id | 1 to many | FK | set null |
| 9 | users to users via onboarded_by_id (HOD who onboarded a lecturer) | 1 to many, self-reference | FK | set null |
| 10 | audit_logs to any model via subject_type and subject_id | many to one, polymorphic | Application only | none |
| 11 | claims to its single latest finance approval (`paymentApproval`) | 1 to 1 (latest by decided_at, id) | Application (hasOne of many on claim_approvals) | |
| 12 | users.timetable_username to timetable_lecturers.username | 1 to 1 | Application only (both UNIQUE, no FK) | |
| 13 | users.department_code to departments.code | many to 1 | Application only | |
| 14 | users.school_code to schools.code | many to 1 | Application only | |
| 15 | departments.school_code to schools.code | many to 1 | Application only | |
| 16 | timetable_lecturers.department_code (and department_code_2) to departments.code | many to 1 | Application only | |
| 17 | modules.department_code or department_id to departments | many to 1 | Application only; no FK; which of the two the code uses: **unverified** | |
| 18 | claim_sessions.semester_id to semesters.external_id (not semesters.id) | many to 1 | Application only; a reference with no semesters row simply gets no label | |
| 19 | claims.period_label to a semester label (`Semester::fullLabel()`) | many to 1 by text match | Application only (`ClaimOverlapGuard`, `ClaimDraftService` compare labels) | |
| 20 | claim_sessions.module_code and class_code to modules.code and classes.code | many to 1 | Not related in the schema; they are copied text | |
| 21 | timetable_lecturers.modules (JSON) to modules, classes, semesters | many to many | Application only (JSON entries; no table) | |
| 22 | claim_approvals.stage to the user's role | stage hod, dean, finance matches role hod, dean, finance | Application (`ApprovalStage::forRole`, policies) | |
| 23 | A lecturer cannot hold two live claims over overlapping dates | rule across claims | Application only (`ClaimOverlapGuard`); no database constraint | |
| 24 | A timetable session or dated duty appears on at most one live claim | rule across claim_sessions | Application only (`ClaimDraftService`, `ClaimSubmissionService`); no unique key | |
| 25 | A claim past draft or rejected cannot change its frozen fields, nor its sessions | rule | Application only (`ClaimObserver`, `ClaimSessionObserver`); a direct SQL update bypasses it | |

Tables with no relationship to the others: non_teaching_periods, programs, classes (no table refers to them by key), and the framework tables.

### Notes on what the schema does not enforce
- No FK links claim_sessions to semesters, modules or classes, nor users to departments or schools.
- No unique key on session identity, on (claim_id, stage), or on claims by lecturer and period.
- Enum membership is enforced by the database (MySQL ENUM or SQLite CHECK) and again by PHP enums.

### Incomplete request
The pasted brief ended mid-sentence in Part 1, item 2 ("mark each as 'enforced by a"). I read it as "enforced by a foreign key, by the application, or not at all" and labelled the table accordingly. Nothing after that point arrived, so any further parts (and any other items you wanted in this file) are not covered.

## Part 1, continued: diagrams

### 1.3 Entity relationship diagram

Solid line = a real database foreign key. Dotted line = an application-only link (no FK in the schema). At most 8 columns are shown per entity; the full lists are in 1.1. `semesters` links by `external_id`, not `id`. `audit_logs` points at any model by `subject_type` and `subject_id`; it is drawn to `claims` only as the commonest example (the code records claim actions such as `claim.deleted` and `claim.archived`).

```mermaid
erDiagram
    users {
        bigint id PK
        string email UK
        string role
        string timetable_username UK
        string department_code
        string school_code
        string qualification
        bigint onboarded_by_id FK
    }
    claims {
        bigint id PK
        bigint lecturer_id FK
        string period_type
        date period_start
        date period_end
        string period_label
        string status
        string reference UK
    }
    claim_sessions {
        bigint id PK
        bigint claim_id FK
        string source
        string activity_type
        date session_date
        bigint semester_id
        decimal hours
        boolean confirmed
    }
    claim_approvals {
        bigint id PK
        bigint claim_id FK
        bigint approver_id FK
        string stage
        string decision
        timestamp decided_at
        string reference UK
        string payment_reference
    }
    claim_views {
        bigint id PK
        bigint claim_id FK
        bigint user_id FK
        timestamp viewed_at
    }
    hourly_rates {
        bigint id PK
        string qualification
        decimal rate_per_hour
        date effective_from
        bigint created_by FK
    }
    semesters {
        bigint id PK
        bigint external_id UK
        string name
        string start_date
        string end_date
        string status
        tinyint semester_number
    }
    app_settings {
        string key PK
        string value
        bigint updated_by FK
    }
    audit_logs {
        bigint id PK
        bigint actor_id FK
        string action
        string subject_type
        bigint subject_id
        string summary
        json meta
        timestamp created_at
    }
    non_teaching_periods {
        bigint id PK
        string name
        date start_date
        date end_date
    }
    schools {
        bigint id PK
        string code UK
        string name
        string email
    }
    departments {
        bigint id PK
        string code UK
        string name
        string email
        string school_code
    }
    timetable_lecturers {
        bigint id PK
        string username UK
        string teacher_name
        string department_code
        json modules
    }

    users ||--o{ claims : "1 to N, lecturer_id"
    claims ||--o{ claim_sessions : "1 to N, cascade"
    claims ||--o{ claim_approvals : "1 to N, cascade"
    users |o--o{ claim_approvals : "1 to N, approver_id, null while pending"
    claims ||--o{ claim_views : "1 to N, cascade"
    users ||--o{ claim_views : "1 to N, cascade, unique per claim and user"
    users ||--o{ hourly_rates : "1 to N, created_by"
    users |o--o{ app_settings : "1 to N, updated_by, set null"
    users |o--o{ audit_logs : "1 to N, actor_id, set null"
    users |o--o{ users : "1 to N, onboarded_by_id, set null"

    schools ||..o{ departments : "1 to N, school_code"
    schools |o..o{ users : "1 to N, school_code"
    departments |o..o{ users : "1 to N, department_code"
    departments |o..o{ timetable_lecturers : "1 to N, department_code"
    users |o..o| timetable_lecturers : "1 to 1, timetable_username = username"
    semesters |o..o{ claim_sessions : "1 to N, semester_id = external_id"
    semesters |o..o{ claims : "1 to N, period_label text match"
    claims |o..o{ audit_logs : "1 to N, polymorphic subject"
```

`non_teaching_periods` has no link to any table in the schema (the code compares its dates with session dates when a claim is built).

### 1.4 Claim status lifecycle

Derived from `ClaimDraftService`, `ClaimSubmissionService`, `ClaimDecisionService`, `ApprovalStage` and `Claim::isEditable()`. Only draft and rejected claims can be edited. Approval at Finance means marking the claim paid. A rejected claim keeps its id and reference when it is revised and resubmitted, and each resubmission opens a new HOD approval slot. A claim is rejected by whichever stage is holding it. "Archived" is a timestamp (`archived_at`) on a rejected claim, not a status.

```mermaid
stateDiagram-v2
    [*] --> draft : lecturer starts a period (startOrResume)
    draft --> [*] : lecturer deletes the draft
    draft --> submitted : lecturer submits (rate, bank and totals frozen, reference issued)

    submitted --> hod_approved : HOD approves
    submitted --> rejected : HOD rejects (comment required)

    hod_approved --> dean_approved : Dean approves
    hod_approved --> rejected : Dean rejects (comment required)

    dean_approved --> paid : Finance approves (payment reference required)
    dean_approved --> rejected : Finance rejects (comment required)

    rejected --> submitted : lecturer revises and resubmits (same id and reference)
    rejected --> rejected : lecturer removes it from the list (archived_at set) or a newer claim covers the period (archived, no longer revisable)

    paid --> [*]
```

## Part 2. Functional requirements as built

Every requirement below is something the code does today, found in the routes, controllers, services, commands and mail classes. "Route" is the route name (HOD, Dean, Finance, lecturer and admin routes are prefixed `hod.`, `dean.`, `finance.`, `lecturer.`, `admin.`). Tests are under `tests/Feature/`. "PARTIAL" and "unverified" mark gaps in what the code or tests confirm. Test classes were matched by name and subject; where I could not match one it says "none found".

### A. Access and accounts

| ID | Requirement | Role | Route or command | Main class | Test class |
|---|---|---|---|---|---|
| FR1 | The system shall let a user sign in with email and password and lock further attempts for a given email after five failures, with a clear message. | All | `login` (GET, POST) | AuthenticatedSessionController, LoginRequest | Auth/AuthenticationTest, Security/SessionAndLoginHardeningTest |
| FR2 | The system shall keep sessions for 60 minutes, encrypted, with no remember-me option, and show an inactivity message when an expired session lands on login. | All | `login` | AuthenticatedSessionController, config/session.php | Security/SessionAndLoginHardeningTest |
| FR3 | The system shall sign a user out, and send a signed-in user at `/` to their own role dashboard and a guest to login. | All | `logout`, `/` | AuthenticatedSessionController, routes/web.php | Auth/AuthenticationTest |
| FR4 | The system shall let a user reset a forgotten password by an emailed link, throttle requests to five a minute per IP, and sign the user out of other sessions after a reset when sessions are stored in the database. | Guest | `forgot-password`, `reset-password/{token}` (route names unverified) | PasswordResetLinkController, NewPasswordController | Auth/PasswordResetTest, Security/SessionAndLoginHardeningTest |
| FR5 | The system shall let a signed-in user change their password and re-confirm it before sensitive actions. | All | `password.update`, `confirm-password` | PasswordController, ConfirmablePasswordController | Auth/PasswordUpdateTest, Auth/PasswordConfirmationTest |
| FR6 | The system shall provide email verification routes and a resend throttle. **PARTIAL:** `MustVerifyEmail` is commented out in `User` and no route uses the `verified` middleware, so verification is not enforced. | All | `verify-email`, `verify-email/{id}/{hash}`, `email/verification-notification` | EmailVerificationPromptController, VerifyEmailController | Auth/EmailVerificationTest |
| FR7 | The system shall end the session of a deactivated user on their next request and show an inactive-account message. | All | middleware on authenticated routes | EnsureUserIsActive | Admin/UserManagementTest (unverified that it covers this request path) |
| FR8 | The system shall restrict every route group to its role (lecturer, hod, dean, finance, admin) and return 403 to other roles. | All | middleware `role:` | CheckRole | 403 checks inside ClaimsOverviewTest, SchoolOverviewTest, ClaimSearchAndDashboardTest, ReportsTest |
| FR9 | The system shall let an HOD search the timetable lecturers of their own department, onboard a lecturer, list and view onboarded lecturers, resend an invite, and set whether a lecturer teaches ODeL. | HOD | `hod.lecturers`, `hod.lecturers.onboard.create`, `hod.lecturers.onboard.store`, `hod.lecturers.onboarded`, `hod.lecturers.show`, `hod.lecturers.resendInvite`, `hod.lecturers.teachesOdel.update` | PartTimeLecturersController, LecturerOnboardingService | Hod/PartTimeLecturersTest, Hod/LecturerOnboardingTest |
| FR10 | The system shall let an invited lecturer set a password from a signed seven-day link, sign them in, and refuse an expired, replaced or already used link. | Invitee | `invite.accept`, `invite.accept.store` | InviteAcceptanceController, AcceptInviteRequest | Auth/InviteAcceptanceTest |
| FR11 | The system shall let a user view and update their own profile details. | All | `profile.edit`, `profile.update` | ProfileController, ProfileUpdateRequest | ProfileTest, ProfileNavigationTest |
| FR12 | The system shall let a user save bank name, branch, account number and holder name (all or none, account number digits only), store the account number and holder name encrypted, and email the user when bank details change. | Lecturer (any user with the form) | `profile.bankDetails.update` | BankDetailsController, UpdateBankDetailsRequest, EncryptedBankField, BankDetailsChangedMail | BankDetailsTest, BankProtectionTest |
| FR13 | The system shall let a user upload a PNG or JPG signature up to 2 MB and serve it only to users allowed to see it. | HOD, Dean, Finance (signers); viewers per UserPolicy | `profile.signature.update`, `signatures.show` | SignatureController, UserPolicy | SignatureAccessTest |
| FR14 | The system shall provide a command that encrypts legacy plaintext bank fields, with a dry-run option and a reverse option. | Operator | `claims:bank-encrypt [--dry-run] [--decrypt]` | BankEncrypt | BankEncryptCommandTest |

### B. Administration

| ID | Requirement | Role | Route or command | Main class | Test class |
|---|---|---|---|---|---|
| FR15 | The system shall show the admin counts of users by role and claims by status plus setup health checks (current semester, hourly rates, next non-teaching day). | Admin | `admin.dashboard` | Admin DashboardController, AdminDashboardService | Admin/DashboardTest |
| FR16 | The system shall let the admin add hourly rates per qualification with an effective date and list the history. | Admin | `admin.rates.index`, `admin.rates.store` | RatesController, StoreHourlyRateRequest | HourlyRateTest |
| FR17 | The system shall let the admin set the scripts-per-hour value used for marking hours. | Admin | `admin.rates.scriptsPerHour.update` | RatesController, AppSetting | Admin/ScriptsPerHourSettingTest |
| FR18 | The system shall let the admin set the number of days after which a stalled claim is reminded. | Admin | `admin.rates.remindAfter.update` | RatesController, AppSetting | none found for the action; the setting is read in ClaimRemindersTest (unverified) |
| FR19 | The system shall let the admin set the semester number of each synced semester. | Admin | `admin.semesters.index`, `admin.semesters.update` | SemestersController | Admin/SemestersControllerTest, SemesterLabelTest |
| FR20 | The system shall let the admin add and remove non-teaching periods (holidays and breaks); public holidays are loaded once by a data migration. | Admin | `admin.periods.index`, `admin.periods.store`, `admin.periods.destroy` | NonTeachingPeriodsController, NonTeachingPeriods | Admin/NonTeachingPeriodsControllerTest, NonTeachingPeriodsTest |
| FR21 | The system shall let the admin list and search users, invite staff, change a user role or unit, deactivate and reactivate users, and resend an invite, refusing invalid changes with a plain message. | Admin | `admin.users.index`, `admin.users.store`, `admin.users.edit`, `admin.users.update`, `admin.users.deactivate`, `admin.users.reactivate`, `admin.users.resendInvite` | UsersController, UserAdministration | Admin/UserManagementTest |
| FR22 | The system shall record an audit entry for rate, semester, holiday, setting, user, bank-change, claim deletion, claim archive and reminder events, and let the admin filter and read the log. | Admin | `admin.audit.index` | AuditLogController, AuditLog | Admin/AuditLogTest |

### C. Timetable integration

| ID | Requirement | Role | Route or command | Main class | Test class |
|---|---|---|---|---|---|
| FR23 | The system shall sync schools, departments, semesters, modules, programs, classes and lecturers from the university timetable API once a day, keeping a locally edited department email. | Scheduler | `timetable:sync` (daily) | SyncTimetableData, TimetableApiClient | TimetableSyncTest, ScheduleTest |
| FR24 | The system shall fetch class timetables for each lecturer class and semester pair, keep only that lecturer slots, and collapse the same physical class tagged under several semesters into one session. | System | used by dashboard and claim builder | TimetableApiClient | TimetableApiClientTest |
| FR25 | The system shall keep cached sessions warm on a schedule whose cadence follows how settled the semester is, and let an operator refresh one lecturer. | Scheduler | `timetable:refresh [username]` | RefreshTimetableSessions, TimetableFreshnessPolicy | ScheduleTest, TimetableApiClientTest |
| FR26 | The system shall let a lecturer refresh their timetable from the dashboard, limited to five refreshes an hour. | Lecturer | `lecturer.timetable.refresh` | Lecturer DashboardController | Lecturer/DashboardTest |
| FR27 | The system shall show a lecturer their weekly timetable by day with hours, semester, modules assigned, qualification and current rate. | Lecturer | `lecturer.dashboard` | Lecturer DashboardController, LecturerDashboardService | Lecturer/DashboardTest |
| FR28 | The system shall expand weekly slots into dated sessions inside each session own semester window, never later than today, and flag sessions with no known window. | System | claim builder | ClaimSessionExpander | ClaimSessionExpanderTest, SemesterDateTimezoneTest |
| FR29 | The system shall fall back to the last known sessions, with a notice, when the timetable service is unreachable. | Lecturer | `lecturer.claims.sessions` | ClaimSessionExpander::expandWithFallback | Lecturer/TimetableOutageFallbackTest |
| FR30 | The system shall detect when a draft no longer matches the live timetable, flag removed sessions as stale, let the lecturer refresh sessions and drop stale ones, and never overwrite the lecturer ticks and notes on refresh. | Lecturer | `lecturer.claims.refreshSessions`, `lecturer.claims.destroySession` | ClaimDraftService, ClaimDraftController | Lecturer/TimetableChangeDetectionTest |
| FR31 | The system shall label each session semester from its own semester reference, not from its date. | All | n/a | Semester::labelsFor | SemesterLabelTest |

### D. Claim building

| ID | Requirement | Role | Route or command | Main class | Test class |
|---|---|---|---|---|---|
| FR32 | The system shall offer a lecturer only claimable periods: months that are over or current within their semesters (plus earlier months for duties), and whole semesters only after they have ended, hiding periods already covered by a live claim. | Lecturer | `lecturer.claims.create` | ClaimBuilderController::selectPeriod, ClaimSessionExpander::availablePeriods, ClaimOverlapGuard::free | Lecturer/ClaimBuilderTest, Lecturer/SemesterClaimTest |
| FR33 | The system shall start a draft for a period or resume the existing draft or returned claim for it, one per period. | Lecturer | `lecturer.claims.sessions` | ClaimDraftService::startOrResume | Lecturer/ClaimDraftTest |
| FR34 | The system shall let the lecturer tick sessions, add notes and student counts per class, and save automatically while editing. | Lecturer | `lecturer.claims.autosave` | ClaimDraftController, ClaimAutosaveService | ClaimAutosaveServiceTest, Lecturer/ClaimBuilderTest |
| FR35 | The system shall let the lecturer upload a CSV class roster and preview matched class codes and student counts before accepting them (summary or per-student files, header synonyms). | Lecturer | `lecturer.claims.rosterImport` | ClaimBuilderController::importRoster, RosterImporter | RosterImporterTest |
| FR36 | The system shall untick sessions that fall in non-teaching periods by default and accept a tick only with a reason, in autosave and at submission. | Lecturer | `lecturer.claims.autosave`, `lecturer.claims.submit` | NonTeachingSessionGuard | Lecturer/NonTeachingSessionTest, NonTeachingFlagTest |
| FR37 | The system shall refuse to tick, keep or submit a timetable session dated after today. | Lecturer | autosave, submit | ClaimAutosaveService, ClaimSubmissionService, ClaimDraftService::pruneFutureSessions | Lecturer/FutureSessionRuleTest |
| FR38 | The system shall let the lecturer add extra duties: marking (script count; hours worked out from total scripts and scripts per hour, rounded once), invigilation (sitting type exam, deferred or supplementary), consultation and other. | Lecturer | `lecturer.claims.autosave` | ClaimAutosaveService, MarkingHours, InvigilationType | Lecturer/MarkingBuilderTest, Lecturer/InvigilationTypeTest, MarkingHoursTest, ClaimMarkingTotalsTest |
| FR39 | The system shall let a lecturer upload duty evidence (PDF, JPG or PNG up to 5 MB) to private storage. | Lecturer | `lecturer.claims.uploadEvidence` | ClaimBuilderController::uploadEvidence | Security/EvidenceDownloadTest covers download only; upload test none found |
| FR40 | The system shall let a lecturer flagged as teaching ODeL enter ODeL sessions (date, hours, module, class with an O suffix) that must fall in the claim period and not be in the future. | Lecturer | `lecturer.claims.autosave` | ClaimAutosaveService::saveOdelSessions, OdelSessionDateException | Lecturer/OdelEntryTest |
| FR41 | The system shall allow a claim made only of duties and ODeL sessions, with no timetable sessions. | Lecturer | `lecturer.claims.sessions` | ClaimBuilderController | Lecturer/DutiesOnlyClaimTest |
| FR42 | The system shall work out hours and amount with one formula (confirmed sessions plus duties at the lecturer rate, student counts never a multiplier) for the builder, summary, submission and review. | All | n/a | ClaimTotalCalculator | ClaimTotalCalculatorTest |
| FR43 | The system shall check that a claim has at least one confirmed item and valid duty hours and descriptions before it can be submitted. Student counts are deliberately not enforced at submit. | Lecturer | `lecturer.claims.submit` | ClaimReadinessChecker | ClaimReadinessCheckerTest |
| FR44 | The system shall let a lecturer delete a draft with all its sessions and evidence, and record it in the audit log. | Lecturer | `lecturer.claims.destroy` | ClaimDraftController, ClaimDraftService::deleteDraft | Lecturer/ClaimCleanupTest, Lecturer/ClaimDraftTest |
| FR45 | The system shall refuse a claim whose dates overlap another live claim (any status except rejected, not archived), except that a semester claim conflicts only with another claim of the same semester. | Lecturer | `lecturer.claims.sessions`, `lecturer.claims.submit` | ClaimOverlapGuard | ClaimOverlapGuardTest, Lecturer/SemesterClaimTest |
| FR46 | The system shall treat a timetable session as already claimed when another live claim has a confirmed row with the same date, module and class and an overlapping time range, leaving it out of a semester draft and refusing the claim at submit. Back-to-back sessions do not count as the same. | Lecturer | `lecturer.claims.sessions`, `lecturer.claims.submit` | ClaimDraftService::limitToClaim, claimedRowsOf; ClaimSubmissionService::assertNotClaimedElsewhere | Lecturer/SemesterClaimTest |
| FR47 | The system shall refuse a dated duty or ODeL session on a semester claim when another live claim holds one with the same type, date, hours, sitting and ODeL flag (autosave returns 422, submit throws). **PARTIAL:** marking has no date and is not blocked; the draft and its review page show a plain line naming the other claim and its scripts instead. | Lecturer | `lecturer.claims.autosave`, `lecturer.claims.submit` | ClaimAutosaveService, ClaimDraftService::dutyEntryClaimed, markingElsewhere | Lecturer/SemesterClaimTest |

### E. Submission and bank details

| ID | Requirement | Role | Route or command | Main class | Test class |
|---|---|---|---|---|---|
| FR48 | The system shall show a read-only review page with rate, qualification, bank details, totals and, for a semester claim, the month-by-month breakdown, before submission. | Lecturer | `lecturer.claims.summary` | ClaimSummaryController, ClaimSummaryBuilder | Lecturer/ClaimSubmissionTest, Lecturer/SemesterClaimTest |
| FR49 | The system shall submit a claim only with bank details present, a resolvable rate and valid dates, freezing qualification, rate, scripts per hour, bank snapshot, hours and amount, issuing a unique reference and opening the HOD approval, all inside one locked transaction. | Lecturer | `lecturer.claims.submit` | ClaimSubmissionController, ClaimSubmissionService | Lecturer/ClaimSubmissionTest, ClaimSnapshotImmutabilityTest |
| FR50 | The system shall give each claim a unique reference even under concurrent submissions. | Lecturer | `lecturer.claims.submit` | ClaimReferenceGenerator | Lecturer/ClaimSubmissionTest |
| FR51 | The system shall refuse changes to frozen claim fields and to sessions once a claim has left draft or returned status. | All | n/a | ClaimObserver, ClaimSessionObserver | ClaimImmutabilityTest |
| FR52 | The system shall let a lecturer revise and resubmit a returned claim under the same id and reference, starting a new HOD approval. | Lecturer | `lecturer.claims.sessions`, `lecturer.claims.submit` | ClaimDraftService, ClaimSubmissionService | Lecturer/ClaimRevisionTest |
| FR53 | The system shall let a lecturer remove a returned claim from their own list, and hide a returned claim that a newer live claim replaces, without affecting reviewer records. | Lecturer | `lecturer.claims.archive` | ClaimDraftController, ClaimDraftService::archive, archiveSuperseded | Lecturer/ClaimCleanupTest |
| FR54 | The system shall list a lecturer own claims with search by reference or period, status filter and paging, and show a banner with the reviewer, reason and a fix link for each returned claim. | Lecturer | `lecturer.dashboard` | Lecturer DashboardController, LecturerClaimsOverviewBuilder | Lecturer/ClaimsOverviewTest, Lecturer/DashboardTest |
| FR55 | The system shall show a lecturer where each claim is (a timeline of stages and earlier attempts), with a single-claim shortcut, and a page for a paid claim. | Lecturer | `lecturer.claims.track`, `lecturer.claims.show` | Lecturer ClaimController, ClaimTimelineBuilder | Lecturer/ClaimTrackingTest, Lecturer/ClaimTrackRedirectTest, Lecturer/PaidClaimPageTest |

### F. Approvals

| ID | Requirement | Role | Route or command | Main class | Test class |
|---|---|---|---|---|---|
| FR56 | The system shall show each approver a queue of claims waiting at their stage, with search: the HOD sees their own department, the Dean their own school grouped by department (oldest first, group totals), Finance every claim at the Finance stage. | HOD, Dean, Finance | `hod.approvals`, `dean.approvals`, `finance.approvals` | ApprovalsController, DeanOverviewBuilder | Hod/ApprovalsQueueTest, Dean/ApprovalsQueueTest, Finance/ApprovalsQueueTest, Hod/ClaimSearchAndDashboardTest, Dean/SchoolOverviewTest |
| FR57 | The system shall show a reviewer one claim from its frozen snapshot, including sessions, duties, ODeL, marking and months, and record that the reviewer opened it. | HOD, Dean, Finance | `hod.approvals.show`, `dean.approvals.show`, `finance.approvals.show` | ApprovalsController::show, ClaimReviewBuilder, ClaimView | Hod/ClaimDecisionTest, Dean/ClaimDecisionTest, Finance/ClaimDecisionTest, ReviewMarkingDisplayTest |
| FR58 | The system shall let an approver approve a claim at their own stage, moving it to the next status and opening the next stage pending approval, re-checking permission and status inside a locked transaction. | HOD, Dean, Finance | `*.approvals.approve` | ClaimDecisionController, ClaimDecisionService | Hod/ClaimDecisionTest, Dean/ClaimDecisionTest, Finance/ClaimDecisionTest |
| FR59 | The system shall let an approver reject a claim at their stage only with a comment of at most 2000 characters, returning it to the lecturer. | HOD, Dean, Finance | `*.approvals.reject` | ClaimDecisionService, RejectClaimRequest | Hod/ClaimDecisionTest, Dean/ClaimDecisionTest, Finance/ClaimDecisionTest, Security/SessionAndLoginHardeningTest (blank and long comments) |
| FR60 | The system shall give each HOD and Dean decision a unique reference `APR-YYYY-MM-NNNN`. | HOD, Dean | decision routes | ApprovalReferenceGenerator | ApprovalReferenceTest |
| FR61 | The system shall let an approver approve several claims at once, one transaction per claim, only for claims they have opened and are allowed to review, reporting which succeeded and which failed and why. | HOD, Dean, Finance | `*.approvals.bulkApprove` | ClaimDecisionController::bulkApprove, ClaimBulkApprovalService | Approvals/BulkApprovalTest |
| FR62 | The system shall show each approver the claims they personally decided, with search and a status filter. | HOD, Dean, Finance | `*.approvals.history` | ApprovalsController::history | Hod/DecisionHistoryTest, Dean/DecisionHistoryTest, Finance/DecisionHistoryTest |
| FR63 | The system shall tell an earlier approver when a later stage rejects a claim they approved. **PARTIAL:** the mail and its trigger exist (`ClaimApprovalOverriddenMail`); a dedicated test was not matched. | HOD, Dean | on rejection | ClaimDecisionService, ClaimApprovalOverriddenMail | none found by name; ClaimProgressMailTest may cover (unverified) |
| FR64 | The system shall let the owner and the reviewers the claim policy permits open duty evidence, and nobody else, never exposing the stored path. | Lecturer, HOD, Dean, Finance | `claims.evidence` | ClaimEvidenceController, ClaimPolicy::viewEvidence | Security/EvidenceDownloadTest |
| FR65 | The system shall show ODeL sessions and marking to reviewers on the review page. | HOD, Dean, Finance | `*.approvals.show` | ClaimReviewBuilder | Hod/OdelClaimReviewTest, Dean/OdelClaimReviewTest, Finance/OdelClaimReviewTest, ReviewMarkingDisplayTest |

### G. Payment

| ID | Requirement | Role | Route or command | Main class | Test class |
|---|---|---|---|---|---|
| FR66 | The system shall let Finance mark a Dean-approved claim paid only with a payment transaction or voucher number (up to 100 characters), recording the paid time. | Finance | `finance.approvals.approve`, `finance.approvals.bulkApprove` | ClaimDecisionService, ApproveClaimRequest | Finance/PaymentReferenceTest, Finance/ClaimDecisionTest |
| FR67 | The system shall let Finance search claims and history by claim reference, approval id, lecturer and payment reference. | Finance | `finance.approvals`, `finance.approvals.history` | ApprovalsController, Claim::search | Finance/SearchSummaryAndExportsTest |
| FR68 | The system shall show Finance a summary of what is waiting for payment and what was paid this and last month, overall and by department. | Finance | `finance.approvals` | FinanceOverviewBuilder | Finance/SearchSummaryAndExportsTest |
| FR69 | The system shall let Finance download a payment-run CSV of claims awaiting payment (UTF-8 with BOM, two-decimal amounts, text neutralised against spreadsheet formulas, streamed in chunks). | Finance | `finance.exports.paymentRun` | Finance ExportController, FinanceCsvExport | Finance/SearchSummaryAndExportsTest |
| FR70 | The system shall let Finance download a CSV of claims paid in a date range (defaults to the current month; the end date may not be before the start). | Finance | `finance.exports.paid` | Finance ExportController, FinanceCsvExport | Finance/SearchSummaryAndExportsTest |

### H. Notifications

| ID | Requirement | Role | Route or command | Main class | Test class |
|---|---|---|---|---|---|
| FR71 | The system shall email the department address when a claim is submitted and email the lecturer a progress notice at submission. | Lecturer | on submit | ClaimSubmissionService, ClaimSubmittedMail, ClaimProgressMail | Lecturer/ClaimSubmissionTest (unverified for the mail), Approvals/ClaimProgressMailTest |
| FR72 | The system shall email the Dean when the HOD approves, Finance when the Dean approves, and the lecturer on each approval, on payment and on rejection (with the reason). | HOD, Dean, Finance | on decision | ClaimDecisionService, ClaimApprovedByHodMail, ClaimApprovedByDeanMail, ClaimPaidMail, ClaimRejectedMail, ClaimProgressMail | Hod/ClaimDecisionTest, Dean/ClaimDecisionTest, Finance/ClaimDecisionTest, Approvals/ClaimProgressMailTest |
| FR73 | The system shall send invite, bank-details-changed and password-reset emails in a shared layout. | Various | onboarding, bank save, reset | LecturerInviteMail, BankDetailsChangedMail, password-reset template | EmailLayoutTest, Hod/LecturerOnboardingTest, BankDetailsTest |
| FR74 | The system shall log a failed email and carry on, so a mail failure never undoes a decision or submission. | System | n/a | ClaimDecisionService::send, ClaimSubmissionService | failure paths in the decision tests (unverified) |

### I. Documents and verification

| ID | Requirement | Role | Route or command | Main class | Test class |
|---|---|---|---|---|---|
| FR75 | The system shall produce the claim form (Form R.2704) as a PDF with the weekly contact-hours grid, duties, ODeL, totals, bank snapshot and a signature block per approving stage, for the owner and the reviewers the policy allows. | Lecturer, HOD, Dean, Finance | `claims.document` | ClaimDocumentController, ClaimDocumentBuilder, ClaimPolicy::download | ClaimFormLayoutAndLabelsTest, ClaimDocumentOdelTest |
| FR76 | The system shall produce a whole-semester claim as a summary page plus one section per month. | Same as FR75 | `claims.document` | ClaimDocumentBuilder, semester-claim-form view | Lecturer/SemesterClaimTest |
| FR77 | The system shall print a QR code on the form that opens a public, signed, throttled (30 a minute) verification page showing only reference, period, status and paid date, with one neutral page for a bad signature, unknown reference or draft. | Public | `claims.verify` | ClaimVerificationController, ClaimVerification | ClaimVerificationTest |

### J. Reports and exports

| ID | Requirement | Role | Route or command | Main class | Test class |
|---|---|---|---|---|---|
| FR78 | The system shall give each lecturer, HOD, Dean and Finance user a Reports page scoped by role (own claims, department, school, everything), excluding drafts, with filters for semester, month, month meaning (claimed for or paid) and, for Dean and Finance, department; an HOD cannot widen the scope by URL. | Lecturer, HOD, Dean, Finance | `reports.show` | ReportController, ReportBuilder, ReportFilters | Reports/ReportsTest |
| FR79 | The system shall give the same report as a PDF from the same builder, so page and PDF show the same figures. | Same | `reports.pdf` | ReportController, ReportBuilder | Reports/ReportsTest |
| FR80 | The system shall report per role. Lecturer: paid, pending, average days to paid, last payment with reference, status counts, paid by month, claims table. HOD: waiting list and waiting by lecturer, status counts, average days to paid, paid by month, per-lecturer totals, rejection reasons. Dean: stage counts, average days per stage, oldest waiting, committed spend, hours by duty type, paid by month, per-department totals. Finance: backlog with ageing, paid totals, paid by month and by department, reconciliation list. | Same | `reports.show` | ReportBuilder | Reports/ReportsTest |
| FR81 | The system shall deny Reports to the admin and send guests to login. | Admin, Guest | `reports.show`, `reports.pdf` | role middleware | Reports/ReportsTest |
| FR82 | The system shall keep the lecturer, HOD and Dean dashboards to what needs action (lecturer: claims list and returned banner; HOD and Dean: queue, search, history link, bulk approve, waiting count) and show a Reports link in the navigation. | Lecturer, HOD, Dean | `lecturer.dashboard`, `hod.approvals`, `dean.approvals` | views, DeanOverviewBuilder | Lecturer/ClaimsOverviewTest, Hod/ClaimSearchAndDashboardTest, Dean/SchoolOverviewTest, Reports/ReportsTest (sidebar link) |

### K. Semester claims

| ID | Requirement | Role | Route or command | Main class | Test class |
|---|---|---|---|---|---|
| FR83 | The system shall offer a whole-semester claim only after the semester has ended and only while some session in it is still unclaimed, and refuse to submit one before the semester end. | Lecturer | `lecturer.claims.create`, `lecturer.claims.submit` | ClaimSessionExpander::availablePeriods, ClaimBuilderController::withClaimableSessions, ClaimSubmissionService | Lecturer/SemesterClaimTest |
| FR84 | The system shall keep concurrent semesters in separate claims, limiting each semester claim to its own semester sessions and allowing it beside monthly claims and other semester claims. | Lecturer | `lecturer.claims.sessions` | ClaimDraftService::limitToClaim, ClaimOverlapGuard | Lecturer/SemesterClaimTest |
| FR85 | The system shall show a semester claim month by month with a subtotal per month and a grand total, spreading marking hours over the months by running total, to the lecturer and to every reviewer. | Lecturer, HOD, Dean, Finance | `lecturer.claims.summary`, `*.approvals.show` | SemesterClaimMonths | Lecturer/SemesterClaimTest |
| FR86 | The system shall leave out of a semester claim any session already claimed on another live claim, and refuse the submit if one remains (see FR46 and FR47). | Lecturer | `lecturer.claims.sessions`, `lecturer.claims.submit` | ClaimDraftService, ClaimSubmissionService | Lecturer/SemesterClaimTest |

### L. Reminders

| ID | Requirement | Role | Route or command | Main class | Test class |
|---|---|---|---|---|---|
| FR87 | The system shall, daily at 08:00 Blantyre time, send each approver one digest of claims stalled at their stage and remind the lecturer of each stalled claim, once a claim has waited the configured number of whole days since it entered its stage and again no sooner than that many days after the last reminder, recording each reminder in the audit log. | Scheduler (approvers and lecturers receive) | `claims:remind [--dry-run]` | RemindStalledClaims, ClaimReminders, StalledClaimsDigestMail, ClaimStalledMail | ClaimRemindersTest, ScheduleTest |
| FR88 | The system shall log a warning when a claim is stalled at Finance and no Finance user exists. | Scheduler | `claims:remind` | ClaimReminders::recipients | ClaimRemindersTest (unverified) |

### Items marked partial or unverified
- FR6: email verification is wired but not enforced.
- FR39: no dedicated test for the evidence upload action was found.
- FR47: marking is reported but deliberately not blocked.
- FR18, FR63, FR71, FR74, FR88: test coverage could not be matched by name.
- FR4: route names for the password reset pages were not read; paths come from `routes/auth.php`.

## Part 3. Non-functional requirements as built

Values come from code and config. Where the live `.env` would decide the value, the code default is given and the live value is marked unverified (the `.env` was not read; `.env.example` is quoted where it differs).

### Security

| ID | Requirement and mechanism | Value found | Where |
|---|---|---|---|
| NFR1 | The system shall lock login attempts after repeated failures. | 5 failed attempts per key `lower(email) + "|" + IP`; counter cleared on success; lockout message with seconds remaining. | LoginRequest (RateLimiter) |
| NFR2 | The system shall throttle password reset requests and expire reset links. | Forgot-password: `throttle:5,1` (5 a minute per IP) plus the broker throttle of 60 seconds; reset link expires after 60 minutes (`config/auth.php`). Email verification routes: `throttle:6,1`. | routes/auth.php, config/auth.php |
| NFR3 | The system shall store passwords hashed. | `Hash::make` and the `hashed` cast on `User.password`. No `config/hashing.php` is published, so the framework default driver applies; `.env.example` sets `BCRYPT_ROUNDS=12`. Live value unverified. | User, PasswordController, NewPasswordController, InviteAcceptanceController |
| NFR4 | The system shall protect sessions. | Code defaults: lifetime 60 minutes, payload encrypted (`SESSION_ENCRYPT` default true), HTTP-only cookie, `SameSite=lax`, not expired on browser close, driver `database`. No remember-me. Session id regenerated at login; session invalidated and token regenerated at logout. **Conflict:** `.env.example` sets `SESSION_LIFETIME=120` and `SESSION_ENCRYPT=false`; the live values are unverified. A test asserts the 60-minute and encrypted defaults. | config/session.php, AuthenticatedSessionController, Security/SessionAndLoginHardeningTest |
| NFR5 | The system shall protect forms against cross-site request forgery. | Laravel web middleware (`PreventRequestForgery` appears in the request stack); all state-changing routes are POST, PATCH, PUT or DELETE. | framework, routes/web.php |
| NFR6 | The system shall encrypt bank account data at rest. | Encrypted with Laravel `Crypt` (keyed by `APP_KEY`): `users.account_number`, `users.account_holder_name`, `claims.account_number_snapshot`, `claims.account_holder_name_snapshot`. Not encrypted: bank name and branch (and their snapshots). Display masks all but the last four digits. Legacy plaintext is tolerated on read until `claims:bank-encrypt` converts it. | EncryptedBankField, BankEncrypt |
| NFR7 | The system shall enforce role and ownership access in code. | Route middleware `role:` for lecturer, hod, dean, finance, admin. `ClaimPolicy`: `manageOwn` (owner lecturer), `review` (HOD same department, Dean same school, Finance only once the claim reached Finance, drafts never reviewable), `download`, `viewEvidence`. `UserPolicy::viewSignature`. Deactivated users are signed out on the next request. | CheckRole, ClaimPolicy, UserPolicy, EnsureUserIsActive |
| NFR8 | The system shall keep uploaded evidence private. | Stored on the private `local` disk, streamed only through `claims.evidence` after `ClaimPolicy::viewEvidence`; the stored path is never printed; paths outside the evidence folder are refused. Limits: evidence PDF, JPG, PNG up to 5 MB; signature PNG or JPG up to 2 MB. | ClaimEvidenceController, ClaimBuilderController, UpdateSignatureRequest, Security/EvidenceDownloadTest |
| NFR9 | The system shall limit what the public verification page reveals. | Signed URL without expiry, `throttle:30,1`; shows reference, period, status and paid date only; one neutral 404 page for a bad signature, unknown reference or draft; responses sent with `Cache-Control: no-store, no-cache, must-revalidate, private`. | ClaimVerificationController, ClaimVerification |
| NFR10 | The system shall issue onboarding links safely. | Signed route valid for 7 days (`User::INVITE_EXPIRY_DAYS`); resending replaces the token so the old link stops working; an accepted link cannot be reused; an expired or tampered link shows a friendly page, not a signature error. | InviteAcceptanceController, bootstrap/app.php |
| NFR11 | The system shall re-check authority server-side rather than trust the browser. | Approve, reject and bulk approve re-check policy and status inside the transaction; bulk approval does not trust the posted id list; autosave and submit re-run the double-claim and non-teaching checks. | ClaimDecisionService, ClaimBulkApprovalService, ClaimAutosaveService |
| NFR12 | The system shall guard output and input against injection. | CSV exports neutralise formula-leading text; search treats `%` and `_` literally; user text is escaped in empty-state messages; models use explicit `Fillable` lists. | FinanceCsvExport, Claim::searchTerm, models |
| NFR13 | The system shall not enforce HTTPS or send security headers from code. | No `forceScheme`, HSTS, CSP or X-Frame-Options found in `app`, `bootstrap` or `config`. `SESSION_SECURE_COOKIE` is unset (null). Transport security therefore depends on the web server and `.env`: **unverified**. | config/session.php |

### Data integrity

| ID | Requirement and mechanism | Value found | Where |
|---|---|---|---|
| NFR14 | The system shall perform multi-step changes atomically and prevent double actions. | Submit, approve and reject run in `DB::transaction` with `lockForUpdate` on the claim row; bulk approval runs one transaction per claim. | ClaimSubmissionService, ClaimDecisionService |
| NFR15 | The system shall freeze a claim at submission. | `ClaimObserver` blocks changes to lecturer, period, qualification, rate, scripts-per-hour, bank snapshots, hours and amount once a claim is past draft or returned; `ClaimSessionObserver` blocks session create, save and delete on such a claim. A direct SQL update bypasses both. | ClaimObserver, ClaimSessionObserver |
| NFR16 | The system shall use database keys where the schema has them. | Unique: `claims.reference`, `claim_approvals.reference`, `claim_views (claim_id, user_id)`, `users.email`, `users.timetable_username`, `users.invite_token`, `semesters.external_id`, reference-table `code`s. Foreign keys with cascade on `claim_sessions`, `claim_approvals`, `claim_views`. | migrations |
| NFR17 | The system shall guard double claiming in application code, not in the database. | Overlap guard by date range, session and duty keys, all in services; there is no unique key on session identity. | ClaimOverlapGuard, ClaimDraftService |
| NFR18 | The system shall store money and hours with fixed precision. | `hours` decimal(5,2) per session; `total_hours` decimal(6,2); `rate_per_hour` and `rate_snapshot` decimal(10,2); `total_amount` decimal(12,2); marking hours = total scripts divided by scripts-per-hour (default 6), half-up rounded once per claim. Reports use stored totals. | migrations, MarkingHours, ClaimTotalCalculator |
| NFR19 | The system shall restrict status, role, stage and decision values. | Database ENUM or CHECK plus PHP backed enums (`ClaimStatus`, `UserRole`, `ApprovalStage`, `ApprovalDecision`, `ActivityType`, `InvigilationType`, `Qualification`, `SessionSource`). | migrations, app/Enums |
| NFR20 | The system shall use one timezone rule for business dates. | Storage and framework timezone is UTC (`config/app.php`). Business dates (today, semester ends, month buckets, paid month, reminders) use Africa/Blantyre via `ClaimDay::TIMEZONE`; semester timestamps are read as Blantyre dates. | ClaimDay, ClaimSessionExpander::parseDate |
| NFR21 | The system shall give claim and approval references that are unique and sequential per month. | `CLM-YYYY-MM-NNNN` with up to 20 generation attempts on a clash; `APR-YYYY-MM-NNNN` for HOD and Dean decisions. | ClaimReferenceGenerator, ApprovalReferenceGenerator |

### Reliability

| ID | Requirement and mechanism | Value found | Where |
|---|---|---|---|
| NFR22 | The system shall bound each call to the university timetable API. | 10 second timeout per request, requests pooled; any failure (connection, timeout, non-2xx, bad JSON) becomes `TimetableRefreshFailedException`. | TimetableApiClient (`REQUEST_TIMEOUT = 10`) |
| NFR23 | The system shall keep working when the timetable is down. | Dashboard serves cached sessions; the claim builder falls back to the last known sessions, stored without expiry per lecturer, with a visible notice; with no stored copy the error propagates. The daily sync leaves local data untouched for an endpoint that is unreachable and returns failure. | TimetableApiClient, ClaimSessionExpander::expandWithFallback, SyncTimetableData |
| NFR24 | The system shall never lose a lecturer edit because the timetable changed. | Refresh inserts new sessions, updates display fields, and marks removed ones `stale` instead of deleting; ticks and notes are kept. | ClaimDraftService::reconcileSessions |
| NFR25 | The system shall treat email as best effort. | Every send is wrapped in try and catch; failure is logged with claim id and address and never undoes a submission or decision; a missing HOD email is logged as a warning. Mail is sent synchronously (no mailable implements `ShouldQueue`), so there is no retry. `.env.example` sets `MAIL_MAILER=log`; the live mailer is unverified. | ClaimDecisionService::send, ClaimSubmissionService |
| NFR26 | The system shall run its background work on a schedule. | `timetable:sync` daily; `timetable:refresh` on a cron chosen by `TimetableFreshnessPolicy` (`0 */6 * * *` while a semester is settling, `0 2 * * *` once stable, `0 2 * * 0` with no active semester); `claims:remind` daily at 08:00 Africa/Blantyre. A running scheduler is required: **unverified** for the deployment. | routes/console.php, TimetableFreshnessPolicy |
| NFR27 | The system shall expose a health check. | `/up` (Laravel health route). | bootstrap/app.php |

### Performance and caching

| ID | Requirement and mechanism | Value found | Where |
|---|---|---|---|
| NFR28 | The system shall cache each lecturer's class-timetable sessions by semester age. | TTL 1440 minutes (24 hours) while the semester is settling (until 21 days after it starts), 10080 minutes (7 days) while running, 43200 minutes (30 days) after it ends; the shortest across a lecturer's semesters applies. A claim build or manual refresh always fetches live. | config/timetable.php, TimetableFreshnessPolicy |
| NFR29 | The system shall serve reference data from local tables, not the API, on the request path. | Schools, departments, semesters, modules, programs, classes and lecturers are synced to tables; period pickers and labels read the tables. Default cache store `database` (`CACHE_STORE`); live store unverified. | SyncTimetableData, config/cache.php |
| NFR30 | The system shall keep query counts flat as data grows on its main pages. | Aggregate queries and eager loading; tests assert that query counts do not grow with the number of claims (lecturer dashboard, HOD and Dean queues). Public holidays and non-teaching periods are loaded once per request (scoped binding). | ClaimsOverviewTest, ClaimSearchAndDashboardTest, SchoolOverviewTest, AppServiceProvider |
| NFR31 | The system shall page long lists and stream large exports. | Page size 15 for lecturer claims and approval queues, 25 for the audit log and user list; CSV exports streamed in chunks of 200 rows with no temp file. | ApprovalsController, AuditLog, UserAdministration, FinanceCsvExport |
| NFR32 | The system shall update large drafts efficiently. | Semester drafts of 60 or more session rows are updated by primary key and never deleted and recreated. | ClaimAutosaveService |

### Usability

| ID | Requirement and mechanism | Value found | Where |
|---|---|---|---|
| NFR33 | The system shall work on phones and desktops. | Tailwind responsive layouts; tables switch to stacked cards below `sm` or `xl` breakpoints; 246 uses of the 44 px `min-h-11` touch-target class across views. | resources/views |
| NFR34 | The system shall save work as the user types and guard destructive actions. | Autosave on the claim page; confirmation dialogs before deleting a draft or removing a returned claim; submit confirmation dialog. | ClaimDraftController, views |
| NFR35 | The system shall explain refusals and empty states in plain language. | Domain exceptions carry readable messages shown on the page; each list has an empty-state message; blocked actions offer a next step (add bank details, edit duties). | ClaimSubmissionController, views |
| NFR36 | The system shall show dates and months in the university's local time. | Blantyre dates for sessions, payments, reminders and report months. | ClaimDay |

### Compatibility and deployment

| ID | Requirement and mechanism | Value found | Where |
|---|---|---|---|
| NFR37 | The system shall run on current PHP and Laravel. | `composer.json` requires PHP `^8.3` and `laravel/framework ^13.17`; locked at Laravel v13.25.0; this machine runs PHP 8.4.24. | composer.json, composer.lock |
| NFR38 | The system shall produce PDFs and QR codes without external services. | `barryvdh/laravel-dompdf` v3.1.2 and `bacon/bacon-qr-code ^3.1`. | composer.json |
| NFR39 | The system shall build its front end with Vite. | Vite `^8.0.0`, Alpine.js `^3.4.2`, Tailwind CSS (package.json declares `tailwindcss ^3.1.0` and `@tailwindcss/vite ^4.0.0`, which differ in major version; which one the build uses is unverified); built assets in `public/build`. | package.json |
| NFR40 | The system shall support SQLite and MySQL. | `.env.example` and the test suite use SQLite; one migration branches on the MySQL driver (enum narrowing) and the other SQL is portable; the production engine and other engines are unverified. | migrations, ReportBuilder, tests |
| NFR41 | The system shall depend on one external service. | University timetable API, URL from `TIMETABLE_API_URL` (`.env.example` value `https://timetable.example.com/api/v1`). | config/services.php, TimetableApiClient |
| NFR42 | The system shall be configurable by environment. | `APP_ENV`, `APP_DEBUG`, session, mail, queue, cache and database settings via `.env`; `.env.example` shows `APP_ENV=local`, `APP_DEBUG=true`, `LOG_LEVEL=debug`, which must be changed for production (live values unverified). Default queue connection is `database` but no job or queued mail was found. | .env.example, config |

### Maintainability and testing

| ID | Requirement and mechanism | Value found | Where |
|---|---|---|---|
| NFR43 | The system shall have an automated test suite that passes. | **836 tests, 6046 assertions, all passing** (last full run, PHPUnit 12.5.33, about 72 seconds), across 118 test class files; tests use in-memory SQLite, never the project database. | tests/, phpunit.xml |
| NFR44 | The system shall keep business rules in single services rather than controllers. | One formula for totals (`ClaimTotalCalculator`), one overlap rule (`ClaimOverlapGuard`), one non-teaching rule (`NonTeachingSessionGuard`), one marking rule (`MarkingHours`), one report builder for page and PDF. | app/Services |
| NFR45 | The system shall be linted and continuously tested. | Laravel Pint is a dev dependency. `.github/workflows/tests.yml` runs `php artisan test` on PHP 8.3, 8.4 and 8.5 (the Laravel starter workflow; whether it is active on the project remote is unverified). No static analysis tool was found. | composer.json, .github |
| NFR46 | The system shall use Laravel conventions. | Form requests for validation, policies, observers, enums, scoped services, Blade views, Artisan commands with attribute signatures. | app/ |

### Auditability

| ID | Requirement and mechanism | Value found | Where |
|---|---|---|---|
| NFR47 | The system shall keep an audit log. | `audit_logs` with actor, action, subject, summary and JSON meta, 25 per page, filterable by the admin; no route edits or deletes entries. Actions recorded: `rate.created`, `semester.updated`, `holiday.added`, `holiday.removed`, `settings.scripts_per_hour`, `settings.remind_after_days`, `user.created`, `user.field_changed`, `user.role_changed`, `user.deactivated`, `user.reactivated`, `user.invite_resent`, `user.bank_changed`, `claim.deleted`, `claim.archived`, and `claim.reminded`. | AuditLog, AuditLogController |
| NFR48 | The system shall record every approval decision. | One `claim_approvals` row per stage attempt with approver, decision, comment, time, `APR-` reference and payment reference; a resubmission adds new rows and keeps the old ones. | ClaimDecisionService, ClaimTimelineBuilder |
| NFR49 | The system shall record who opened a claim before deciding. | `claim_views` (one row per claim and user, refreshed on each visit); bulk approval only accepts claims the approver opened. | ApprovalsController::show, ClaimBulkApprovalService |
| NFR50 | The system shall freeze what was paid. | Rate, qualification, scripts-per-hour, bank snapshot, hours and amount stored on the claim at submission. | ClaimSubmissionService |
| NFR51 | The system shall let anyone with the form check a claim's status. | QR verification page (NFR9). | ClaimVerificationController |
| NFR52 | The system shall log operational failures. | Laravel `stack` channel to a single file (`.env.example`); failed mails, missing recipients, unmapped semesters and timetable fallbacks are logged. | Log calls in services |

Note: claim submission and approval are not written to `audit_logs`; their record is the claim and `claim_approvals` rows.

## Part 4. Deliberately not built, or only partly built

- Email verification is wired (routes, views) but not enforced: `MustVerifyEmail` is off and no route uses `verified`.
- HTTPS, HSTS and security headers are not enforced from code; they depend on the web server.
- Duplicate-claim protection is application logic only; there is no database constraint, and a direct SQL change bypasses it.
- A timetable change to module, class or date (not just time) after a claim was made is not recognised as the same session.
- A live semester claim blocks every monthly claim for the months it covers, even for the other semester's class, and blocks submitting a monthly draft that was started earlier.
- Marking is not checked for repeats across claims; the lecturer sees a notice naming the other claim and its scripts.
- Student counts are collected but not required to submit; they are for HOD verification only.
- Mail is sent synchronously with no queue, retry or resend screen; a failed mail is only logged.
- Notifications are email only; there are no in-app notifications.
- Only the account number and holder name are encrypted; bank name and branch are plain text, and bank changes are announced by email but not approved by anyone.
- Payment is recorded by Finance entering a payment reference; there is no bank or payment-gateway integration.
- Claim submission and approval are not duplicated in the audit log (they live in the claim and approval rows), and the audit log is read-only through the app with no export.
- The Dean's per-department status split (submitted, awaiting, approved, paid, rejected) is no longer shown anywhere; the Report has stage totals and per-department claims, hours and amount.
- Reports are not offered to the admin, and there is no CSV export of the Reports (only the Finance payment-run and paid CSVs).
- The HOD identifies part-time lecturers manually; the timetable API part-time flag is deliberately not used because it was unreliable.
- Only English is supported (`locale` is `en`).
- Several live-environment facts are unverified because `.env` was not read: production database engine, session lifetime and encryption, mail transport, cache and queue stores, scheduler running, HTTPS.
