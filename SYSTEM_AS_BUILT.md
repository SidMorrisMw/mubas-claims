# MUBAS Payment Claims System: System as Built

The database design and code structure of the system. For what it does and the rules it enforces, see [`docs/PROJECT_OVERVIEW.md`](docs/PROJECT_OVERVIEW.md).

Built with Laravel 13 on PHP 8.3+. Production uses MySQL; local work and tests use SQLite. Enum columns are native ENUMs on MySQL and text with a CHECK on SQLite. The schema comes from 39 migrations.

## 1. Entity relationships

```mermaid
erDiagram
    users ||--o{ claims : "lecturer_id"
    claims ||--o{ claim_sessions : has
    claims ||--o{ claim_approvals : has
    users ||--o{ claim_approvals : "approver_id"
    users ||--o{ claim_views : reads
    claims ||--o{ claim_views : "read by"
    users ||--o{ hourly_rates : "created_by"
    users ||--o{ audit_logs : "actor_id"
    users ||--o{ app_settings : "updated_by"
    users ||--o{ users : "onboarded_by_id"
    schools ||--o{ departments : "school_code"
    departments ||--o{ users : "department_code"
    departments ||--o{ modules : "department_id"
    timetable_lecturers ||--o| users : "timetable_username"
```

Links between the synced reference tables and `users` are by code (`department_code`, `school_code`, `timetable_username`), not database foreign keys, because the reference data is replaced on every sync.

## 2. Core tables

### users
Everyone who logs in, plus bank details and onboarding state.

| Column | Type | Notes |
|---|---|---|
| id | bigint | PK |
| name, email | string | email unique |
| password | string | hashed |
| role | enum | `lecturer`, `hod`, `dean`, `finance`, `admin` |
| is_active | boolean | default true; inactive users are blocked |
| timetable_username | string, null | unique; links to `timetable_lecturers.username` |
| department_code, school_code | string, null | scope for HOD and Dean |
| qualification | enum, null | `PhD`, `Masters`, `Bachelors`, `Diploma`, `Other` |
| teaches_odel | boolean | default false |
| bank_name, bank_branch | string, null | |
| account_number, account_holder_name | text, null | encrypted at rest |
| signature_path | string, null | private disk |
| invite_token | string, null | unique |
| invited_at, invite_accepted_at | timestamp, null | |
| onboarded_by_id | FK users, null | the HOD who onboarded them |
| synced_at, email_verified_at, remember_token | | |

### claims
One claim per lecturer per period.

| Column | Type | Notes |
|---|---|---|
| id | bigint | PK |
| lecturer_id | FK users | |
| period_type | enum | `monthly`, `semester` |
| period_start, period_end | date | |
| period_label | string, null | shown to users |
| status | enum | `draft`, `submitted`, `hod_approved`, `dean_approved`, `paid`, `rejected` |
| reference | string, null | unique, `CLM-YYYY-MM-NNNN` |
| qualification_snapshot, rate_snapshot | | rate frozen at submission |
| scripts_per_hour_snapshot | smallint, null | frozen at submission |
| bank_*_snapshot | string/text, null | bank name, branch, account number, holder name, frozen at submission |
| total_hours | decimal(6,2) | |
| total_amount | decimal(12,2) | |
| lecturer_note | text, null | |
| submitted_at, paid_at, archived_at | timestamp, null | `archived_at` hides a returned claim from the lecturer |

Indexes on `(lecturer_id, status)` and `(lecturer_id, period_start)`.

### claim_sessions
One row per timetable session or extra duty on a claim. Deleted with the claim.

| Column | Type | Notes |
|---|---|---|
| claim_id | FK claims | cascade delete |
| source | enum | `timetable`, `manual` |
| activity_type | enum | `teaching`, `marking`, `invigilation`, `consultation`, `other` |
| is_odel | boolean | |
| invigilation_type | string, null | `exam`, `deferred`, `supplementary` |
| session_date, day, time | date / string, null | |
| module_code, module_name, class_code, room | string, null | |
| semester_id, semester_name | | |
| hours | decimal(5,2) | |
| student_count, script_count | uint, null | |
| description | text, null | |
| confirmed | boolean | ticked by the lecturer |
| stale | boolean | no longer on the live timetable |
| lecturer_note | text, null | |
| evidence_path, evidence_filename | string, null | private disk |
| override_reason, override_period_name | string, null | reason for claiming a session in a non-teaching period |

### claim_approvals
One row per approval stage. A pending stage has no approver and no decision until someone acts.

| Column | Type | Notes |
|---|---|---|
| claim_id | FK claims | cascade delete |
| approver_id | FK users, null | |
| stage | enum | `hod`, `dean`, `finance` |
| decision | enum, null | `approved`, `rejected` |
| comment | text, null | |
| decided_at | timestamp, null | |
| reference | string, null | unique, `APR-YYYY-MM-NNNN` |
| payment_reference | string(100), null | indexed; set at the finance stage |

### claim_views
Which approvers have opened which claim. Unique on `(claim_id, user_id)`.

## 3. Configuration tables

| Table | Purpose | Key columns |
|---|---|---|
| hourly_rates | Pay rate history | qualification (`PhD`, `Masters`, `Bachelors`), rate_per_hour decimal(10,2), effective_from, created_by |
| non_teaching_periods | Public holidays and other non-teaching days | name, start_date, end_date |
| app_settings | Key/value settings | key (PK), value, updated_by. Keys: `scripts_per_hour` (default 6), `remind_after_days` (default 7), `claim_deadline_day` (default 15) |
| audit_logs | Record of sensitive actions | actor_id, action (indexed), subject_type, subject_id, summary, meta (json), created_at |

## 4. Reference data synced from the MUBAS timetable API

These tables are filled by the daily sync and are not edited by hand, except `semesters.semester_number`, which the admin sets.

| Table | Key columns |
|---|---|
| schools | id (PK), code (unique), name, email |
| departments | id (PK), code (unique), code_2, code_3, name, email, school_code |
| semesters | external_id (unique), name, start_date, end_date, academic_year_id, status (`upcoming`, `active`, `closed`), semester_number |
| modules | id (PK), code (unique), name, department_code, department_name, department_id |
| programs | id (PK), code (unique), name |
| classes | id (PK), code (unique), name |
| timetable_lecturers | username (unique), teacher_name, email, department_code, department_code_2, modules (json) |

## 5. Framework tables

`password_reset_tokens`, `sessions` (database driver), `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`.

## 6. Enums (`app/Enums`)

`UserRole`, `ClaimStatus`, `ApprovalStage`, `ApprovalDecision`, `ActivityType`, `InvigilationType`, `SessionSource`, `Qualification`, `InviteStatus`, `TimelineStageState`.

## 7. Code structure

| Path | Contents |
|---|---|
| `app/Models` | Eloquent models for the tables above |
| `app/Http/Controllers` | `Lecturer`, `Approvals` (shared by HOD, Dean and Finance), `Hod`, `Finance`, `Admin`, `Auth`, plus claim document, evidence, verification, report, bank details and signature controllers |
| `app/Services` | Business logic: claim building and totals, submission, decisions and bulk approval, reminders and deadline nudges, timetable client and freshness policy, roster import, reports, finance CSV export, user administration, audit log |
| `app/Policies` | `ClaimPolicy`, `UserPolicy` |
| `app/Http/Middleware` | `CheckRole`, `EnsureUserIsActive` |
| `app/Console/Commands` | `SyncTimetableData`, `RefreshTimetableSessions`, `RemindStalledClaims`, `RemindClaimDeadline`, `BankEncrypt`, `SeedDemoClaims` |
| `routes/web.php`, `routes/auth.php`, `routes/console.php` | Web routes, authentication routes, scheduled tasks |
| `tests` | PHPUnit feature and unit tests |

### Main routes

| Area | Prefix | Examples |
|---|---|---|
| Lecturer | `/lecturer` | dashboard, claim builder, autosave, summary, submit, track |
| HOD | `/hod` | approvals, history, bulk approve, lecturer onboarding |
| Dean | `/dean` | approvals, history, bulk approve |
| Finance | `/finance` | approvals, bulk payment, CSV exports |
| Admin | `/admin` | users, rates, semesters, non-teaching days, audit log |
| Shared | | `/profile`, `/reports`, `/claims/{claim}/document` |
| Public | | `/verify/{reference}` (signed link), `/invite/{lecturer}/accept` (signed link) |
