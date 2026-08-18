<?php

use App\Http\Controllers\Admin\RatesController as AdminRatesController;
use App\Http\Controllers\Hod\ApprovalsController as HodApprovalsController;
use App\Http\Controllers\Lecturer\DashboardController as LecturerDashboardController;
use App\Http\Controllers\ProfileController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware(['auth', 'role:lecturer'])->prefix('lecturer')->name('lecturer.')->group(function () {
    Route::get('/dashboard', [LecturerDashboardController::class, 'index'])->name('dashboard');
    Route::post('/timetable/refresh', [LecturerDashboardController::class, 'refresh'])->name('timetable.refresh');

    Route::view('/claims/create', 'placeholder', [
        'title' => 'New claim',
        'description' => 'Submitting a claim from your timetable hours is coming soon.',
    ])->name('claims.create');

    Route::view('/claims/track', 'placeholder', [
        'title' => 'Track claim',
        'description' => 'Following a claim through approval is coming soon.',
    ])->name('claims.track');
});

Route::middleware(['auth', 'role:hod'])->prefix('hod')->name('hod.')->group(function () {
    Route::get('/approvals', [HodApprovalsController::class, 'index'])->name('approvals');
});

Route::middleware(['auth', 'role:dean'])->prefix('dean')->name('dean.')->group(function () {
    Route::view('/approvals', 'placeholder', [
        'title' => 'Approvals',
        'description' => 'Reviewing claims forwarded by Heads of Department is coming soon.',
    ])->name('approvals');
});

Route::middleware(['auth', 'role:finance'])->prefix('finance')->name('finance.')->group(function () {
    Route::view('/claims', 'placeholder', [
        'title' => 'Claims',
        'description' => 'Releasing payment for approved claims is coming soon.',
    ])->name('claims');
});

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::view('/', 'placeholder', [
        'title' => 'Admin',
        'description' => 'System administration tools are coming soon.',
    ])->name('dashboard');

    Route::get('/rates', [AdminRatesController::class, 'index'])->name('rates.index');
    Route::post('/rates', [AdminRatesController::class, 'store'])->name('rates.store');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__.'/auth.php';
