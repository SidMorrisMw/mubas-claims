<?php

use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\NonTeachingPeriodsController as AdminNonTeachingPeriodsController;
use App\Http\Controllers\Admin\AuditLogController as AdminAuditLogController;
use App\Http\Controllers\Admin\RatesController as AdminRatesController;
use App\Http\Controllers\Admin\SemestersController as AdminSemestersController;
use App\Http\Controllers\Admin\UsersController as AdminUsersController;
use App\Http\Controllers\Approvals\ApprovalsController;
use App\Http\Controllers\Approvals\ClaimDecisionController;
use App\Http\Controllers\Auth\InviteAcceptanceController;
use App\Http\Controllers\BankDetailsController;
use App\Http\Controllers\ClaimDocumentController;
use App\Http\Controllers\ClaimEvidenceController;
use App\Http\Controllers\ClaimVerificationController;
use App\Http\Controllers\Finance\ExportController as FinanceExportController;
use App\Http\Controllers\Hod\PartTimeLecturersController;
use App\Http\Controllers\Lecturer\ClaimBuilderController;
use App\Http\Controllers\Lecturer\ClaimController;
use App\Http\Controllers\Lecturer\ClaimDraftController;
use App\Http\Controllers\Lecturer\ClaimSubmissionController;
use App\Http\Controllers\Lecturer\ClaimSummaryController;
use App\Http\Controllers\Lecturer\DashboardController as LecturerDashboardController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SignatureController;
use Illuminate\Support\Facades\Route;

/**
 * A signed-out visitor goes straight to login — there's no public landing
 * page for this app. A signed-in one goes to their own role's dashboard,
 * not back to login: redirecting to login() here directly would loop,
 * since the guest middleware bounces an authenticated user hitting /login
 * back to '/' (no 'dashboard'/'home' route exists for it to prefer instead).
 */
Route::get('/', function () {
    return auth()->check()
        ? redirect(auth()->user()->role->dashboardRoute())
        : redirect()->route('login');
});

// Unauthenticated by definition — an invitee has no account to log into
// yet. Only the GET carries the signed URL's own guarantees (untampered,
// not past its 7-day expiry); the POST independently re-checks the token
// against what's currently on the user, since a resend can move it on
// before that expiry and a signature can't be carried through a form post.
// Public, signed and throttled: the page a claim form's QR code opens.
Route::get('/verify/{reference}', [ClaimVerificationController::class, 'show'])->middleware(['signed', 'throttle:30,1'])->name('claims.verify');

Route::get('/invite/{lecturer}/accept', [InviteAcceptanceController::class, 'show'])->middleware('signed')->name('invite.accept');
Route::post('/invite/{lecturer}/accept', [InviteAcceptanceController::class, 'store'])->name('invite.accept.store');

Route::middleware(['auth', 'role:lecturer'])->prefix('lecturer')->name('lecturer.')->group(function () {
    Route::get('/dashboard', [LecturerDashboardController::class, 'index'])->name('dashboard');
    Route::post('/timetable/refresh', [LecturerDashboardController::class, 'refresh'])->name('timetable.refresh');

    Route::get('/claims/create', [ClaimBuilderController::class, 'selectPeriod'])->name('claims.create');
    Route::get('/claims/create/sessions', [ClaimBuilderController::class, 'confirmSessions'])->name('claims.sessions');
    Route::post('/claims/create/sessions/roster-import', [ClaimBuilderController::class, 'importRoster'])->name('claims.rosterImport');
    Route::post('/claims/create/sessions/evidence', [ClaimBuilderController::class, 'uploadEvidence'])->name('claims.uploadEvidence');

    Route::post('/claims/{claim}/autosave', [ClaimDraftController::class, 'autosave'])->name('claims.autosave');
    Route::post('/claims/{claim}/refresh-sessions', [ClaimDraftController::class, 'refreshSessions'])->name('claims.refreshSessions');
    Route::delete('/claims/{claim}/sessions/{session}', [ClaimDraftController::class, 'destroySession'])->name('claims.destroySession');
    Route::delete('/claims/{claim}', [ClaimDraftController::class, 'destroy'])->name('claims.destroy');
    Route::post('/claims/{claim}/archive', [ClaimDraftController::class, 'archive'])->name('claims.archive');

    Route::get('/claims/{claim}/summary', [ClaimSummaryController::class, 'show'])->name('claims.summary');
    Route::post('/claims/{claim}/submit', [ClaimSubmissionController::class, 'store'])->name('claims.submit');

    Route::get('/claims/track', [ClaimController::class, 'track'])->name('claims.track');

    // Single-segment and must stay last in this group — anything above
    // with a literal second path segment (create, track, {claim}/summary,
    // ...) would otherwise be swallowed by {claim} if this came first.
    Route::get('/claims/{claim}', [ClaimController::class, 'show'])->name('claims.show');
});

// HOD, Dean and Finance all share the same Approvals/ClaimDecision
// controllers — which stage a request acts at is inferred from the
// authenticated user's role, not from separate per-role controllers.
Route::middleware(['auth', 'role:hod'])->prefix('hod')->name('hod.')->group(function () {
    Route::get('/approvals', [ApprovalsController::class, 'index'])->name('approvals');
    Route::get('/approvals/history', [ApprovalsController::class, 'history'])->name('approvals.history');

    Route::post('/approvals/{claim}/approve', [ClaimDecisionController::class, 'approve'])->name('approvals.approve');
    Route::post('/approvals/{claim}/reject', [ClaimDecisionController::class, 'reject'])->name('approvals.reject');
    Route::post('/approvals/bulk-approve', [ClaimDecisionController::class, 'bulkApprove'])->name('approvals.bulkApprove');

    // Single-segment — must stay after /approvals/history above, or that
    // literal second segment would be swallowed by {claim} instead.
    Route::get('/approvals/{claim}', [ApprovalsController::class, 'show'])->name('approvals.show');

    Route::get('/lecturers', [PartTimeLecturersController::class, 'search'])->name('lecturers');
    Route::get('/lecturers/onboarded', [PartTimeLecturersController::class, 'onboarded'])->name('lecturers.onboarded');

    Route::get('/lecturers/onboard/{username?}', [PartTimeLecturersController::class, 'create'])->name('lecturers.onboard.create');
    Route::post('/lecturers/onboard', [PartTimeLecturersController::class, 'store'])->name('lecturers.onboard.store');

    // Single-segment — must stay after the /lecturers/onboard* and
    // /lecturers/onboarded routes above, or their literal second segments
    // would be swallowed by {lecturer} instead.
    Route::get('/lecturers/{lecturer}', [PartTimeLecturersController::class, 'show'])->name('lecturers.show');
    Route::post('/lecturers/{lecturer}/resend-invite', [PartTimeLecturersController::class, 'resendInvite'])->name('lecturers.resendInvite');
    Route::patch('/lecturers/{lecturer}/teaches-odel', [PartTimeLecturersController::class, 'updateTeachesOdel'])->name('lecturers.teachesOdel.update');
});

Route::middleware(['auth', 'role:dean'])->prefix('dean')->name('dean.')->group(function () {
    Route::get('/approvals', [ApprovalsController::class, 'index'])->name('approvals');
    Route::get('/approvals/history', [ApprovalsController::class, 'history'])->name('approvals.history');

    Route::post('/approvals/{claim}/approve', [ClaimDecisionController::class, 'approve'])->name('approvals.approve');
    Route::post('/approvals/{claim}/reject', [ClaimDecisionController::class, 'reject'])->name('approvals.reject');
    Route::post('/approvals/bulk-approve', [ClaimDecisionController::class, 'bulkApprove'])->name('approvals.bulkApprove');

    // Single-segment — must stay after /approvals/history above, or that
    // literal second segment would be swallowed by {claim} instead.
    Route::get('/approvals/{claim}', [ApprovalsController::class, 'show'])->name('approvals.show');
});

Route::middleware(['auth', 'role:finance'])->prefix('finance')->name('finance.')->group(function () {
    Route::get('/approvals', [ApprovalsController::class, 'index'])->name('approvals');
    Route::get('/approvals/history', [ApprovalsController::class, 'history'])->name('approvals.history');

    Route::post('/approvals/{claim}/approve', [ClaimDecisionController::class, 'approve'])->name('approvals.approve');
    Route::post('/approvals/{claim}/reject', [ClaimDecisionController::class, 'reject'])->name('approvals.reject');
    Route::post('/approvals/bulk-approve', [ClaimDecisionController::class, 'bulkApprove'])->name('approvals.bulkApprove');

    // Single-segment — must stay after /approvals/history above, or that
    // literal second segment would be swallowed by {claim} instead.
    Route::get('/approvals/{claim}', [ApprovalsController::class, 'show'])->name('approvals.show');

    Route::get('/exports/payment-run', [FinanceExportController::class, 'paymentRun'])->name('exports.paymentRun');
    Route::get('/exports/paid', [FinanceExportController::class, 'paid'])->name('exports.paid');
});

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', [AdminDashboardController::class, 'index'])->name('dashboard');

    Route::get('/rates', [AdminRatesController::class, 'index'])->name('rates.index');
    Route::post('/rates', [AdminRatesController::class, 'store'])->name('rates.store');
    Route::patch('/rates/scripts-per-hour', [AdminRatesController::class, 'updateScriptsPerHour'])->name('rates.scriptsPerHour.update');
    Route::patch('/rates/remind-after', [AdminRatesController::class, 'updateRemindAfterDays'])->name('rates.remindAfter.update');
    Route::patch('/rates/claim-deadline-day', [AdminRatesController::class, 'updateClaimDeadlineDay'])->name('rates.claimDeadlineDay.update');

    Route::get('/semesters', [AdminSemestersController::class, 'index'])->name('semesters.index');
    Route::patch('/semesters/{semester}', [AdminSemestersController::class, 'update'])->name('semesters.update');

    Route::get('/non-teaching-days', [AdminNonTeachingPeriodsController::class, 'index'])->name('periods.index');
    Route::post('/non-teaching-days', [AdminNonTeachingPeriodsController::class, 'store'])->name('periods.store');
    Route::delete('/non-teaching-days/{period}', [AdminNonTeachingPeriodsController::class, 'destroy'])->name('periods.destroy');

    Route::get('/users', [AdminUsersController::class, 'index'])->name('users.index');
    Route::post('/users', [AdminUsersController::class, 'store'])->name('users.store');
    Route::get('/users/{user}', [AdminUsersController::class, 'edit'])->name('users.edit');
    Route::patch('/users/{user}', [AdminUsersController::class, 'update'])->name('users.update');
    Route::post('/users/{user}/deactivate', [AdminUsersController::class, 'deactivate'])->name('users.deactivate');
    Route::post('/users/{user}/reactivate', [AdminUsersController::class, 'reactivate'])->name('users.reactivate');
    Route::post('/users/{user}/resend-invite', [AdminUsersController::class, 'resendInvite'])->name('users.resendInvite');

    Route::get('/audit-log', [AdminAuditLogController::class, 'index'])->name('audit.index');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile/bank-details', [BankDetailsController::class, 'update'])->name('profile.bankDetails.update');
    Route::patch('/profile/signature', [SignatureController::class, 'update'])->name('profile.signature.update');

    // Lecturer, HOD, Dean and Finance each get their own scoped report; the
    // controller reads the scope from the signed-in user, never the URL.
    Route::middleware('role:lecturer,hod,dean,finance')->group(function () {
        Route::get('/reports', [ReportController::class, 'show'])->name('reports.show');
        Route::get('/reports/pdf', [ReportController::class, 'pdf'])->name('reports.pdf');
    });

    Route::get('/signatures/{user}', [SignatureController::class, 'show'])->name('signatures.show');

    // Shared across all four roles that may reach a given claim — the
    // policy (not this middleware) does the real per-claim authorisation.
    Route::get('/claims/{claim}/document', [ClaimDocumentController::class, 'download'])->name('claims.document');

    // Uploaded duty evidence: private disk, streamed after ClaimPolicy::viewEvidence().
    Route::get('/claims/{claim}/evidence/{session}', [ClaimEvidenceController::class, 'show'])->name('claims.evidence');
});

require __DIR__.'/auth.php';
