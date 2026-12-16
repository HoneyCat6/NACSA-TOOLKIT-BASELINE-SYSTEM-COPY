<?php

use App\Http\Controllers\Admin\AuditLogController;
use App\Http\Controllers\Admin\SectorConstructController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\AssessmentController;
use App\Http\Controllers\AssessmentDraftController;
use App\Http\Controllers\AuditTrailController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeadlineAcknowledgementController;
use App\Http\Controllers\DeadlineController;
use App\Http\Controllers\HeatmapController;
use App\Http\Controllers\NcsbTemplateController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SimulatorController;
use App\Http\Controllers\TrendController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:5,15');

    Route::get('/otp', [AuthController::class, 'showOtp'])->name('otp.show');
    Route::post('/otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:5,15')->name('otp.verify');
    Route::post('/otp/resend', [AuthController::class, 'resendOtp'])->middleware('throttle:3,15')->name('otp.resend');

    Route::get('/forgot-password', [PasswordResetController::class, 'showForgot'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->middleware('throttle:3,15')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->name('password.update');
});

// FR-43: the reminder email's acknowledgement link works without signing in; the controller checks the signature (D-45).
Route::get('/deadlines/{deadline}/acknowledge/{user}', [DeadlineAcknowledgementController::class, 'show'])->name('deadlines.acknowledge-link');
Route::post('/deadlines/{deadline}/acknowledge/{user}', [DeadlineAcknowledgementController::class, 'store'])->middleware('throttle:10,1');

Route::middleware(['auth', 'mfa'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/password/change', [AuthController::class, 'showChangePassword'])->name('password.change');
    Route::post('/password/change', [AuthController::class, 'changePassword'])->name('password.change.update');

    Route::middleware('password.fresh')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

        Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
            Route::get('/users', [UserController::class, 'index'])->name('users.index');
            Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
            Route::post('/users', [UserController::class, 'store'])->name('users.store');
            Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
            Route::patch('/users/{user}', [UserController::class, 'update'])->name('users.update');
            Route::delete('/users/{user}', [UserController::class, 'deactivate'])->name('users.deactivate');
            Route::post('/users/{user}/reactivate', [UserController::class, 'reactivate'])->name('users.reactivate');
            Route::post('/users/{user}/password-reset', [UserController::class, 'sendPasswordReset'])
                ->middleware('throttle:6,1')
                ->name('users.password-reset');

            Route::get('/audit-logs', [AuditLogController::class, 'technical'])->name('audit-logs.index');

            Route::get('/constructs/{sector?}', [SectorConstructController::class, 'index'])->name('constructs.index');
            Route::post('/sectors', [SectorConstructController::class, 'storeSector'])->name('sectors.store');
            Route::patch('/constructs/{sector}/core/{element}', [SectorConstructController::class, 'updateCore'])->name('constructs.core.update');
            Route::post('/constructs/{sector}', [SectorConstructController::class, 'storeConstruct'])->name('constructs.store');

            Route::get('/settings', [SettingsController::class, 'edit'])->name('settings.edit');
            Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
        });

        Route::middleware('role:compliance_officer')->group(function () {
            Route::get('/assessments', [AssessmentController::class, 'index'])->name('assessments.index');
            Route::get('/assessments/upload', [AssessmentController::class, 'showUpload'])->name('assessments.upload');
            Route::post('/assessments', [AssessmentController::class, 'store'])->name('assessments.store');

            Route::get('/assessments/drafts/create', [AssessmentDraftController::class, 'create'])->name('assessments.drafts.create');
            Route::post('/assessments/drafts', [AssessmentDraftController::class, 'store'])->name('assessments.drafts.store');
            Route::get('/assessments/drafts/{draft}', [AssessmentDraftController::class, 'show'])->name('assessments.drafts.show');
            Route::patch('/assessments/drafts/{draft}', [AssessmentDraftController::class, 'update'])->name('assessments.drafts.update');
            Route::post('/assessments/drafts/{draft}/submit', [AssessmentDraftController::class, 'submit'])->name('assessments.drafts.submit');
            Route::delete('/assessments/drafts/{draft}', [AssessmentDraftController::class, 'destroy'])->name('assessments.drafts.destroy');

            Route::get('/assessments/{assessment}', [AssessmentController::class, 'show'])->name('assessments.show');
            Route::delete('/assessments/{assessment}', [AssessmentController::class, 'destroy'])->name('assessments.destroy');
            Route::post('/alerts/acknowledge-all', [AlertController::class, 'acknowledgeAll'])->name('alerts.acknowledge-all');
            Route::post('/alerts/{alert}/acknowledge', [AlertController::class, 'acknowledge'])->name('alerts.acknowledge');
            Route::post('/reports/{assessment}/generate', [ReportController::class, 'generate'])->name('reports.generate');

            Route::get('/deadlines', [DeadlineController::class, 'index'])->name('deadlines.index');
            Route::get('/deadlines/create', [DeadlineController::class, 'create'])->name('deadlines.create');
            Route::post('/deadlines', [DeadlineController::class, 'store'])->name('deadlines.store');
            Route::get('/deadlines/{deadline}/edit', [DeadlineController::class, 'edit'])->name('deadlines.edit');
            Route::patch('/deadlines/{deadline}', [DeadlineController::class, 'update'])->name('deadlines.update');
            Route::delete('/deadlines/{deadline}', [DeadlineController::class, 'destroy'])->name('deadlines.destroy');
            Route::post('/deadlines/{deadline}/acknowledge', [DeadlineController::class, 'acknowledge'])->name('deadlines.acknowledge');
            Route::post('/deadlines/{deadline}/met', [DeadlineController::class, 'markMet'])->name('deadlines.met');
            Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
            Route::get('/audit-trail', [AuditTrailController::class, 'index'])->name('audit-trail.index');
        });

        Route::middleware('role:compliance_officer,admin')->group(function () {
            Route::get('/templates', [NcsbTemplateController::class, 'index'])->name('templates.index');
            Route::post('/templates', [NcsbTemplateController::class, 'store'])->middleware('throttle:10,1')->name('templates.store');
            Route::get('/templates/{template}', [NcsbTemplateController::class, 'show'])->name('templates.show');
            Route::post('/templates/{template}/current', [NcsbTemplateController::class, 'makeCurrent'])->name('templates.current');
        });

        Route::middleware('role:compliance_officer,executive_reviewer')->group(function () {
            Route::get('/trends', [TrendController::class, 'index'])->name('trends.index');
            Route::get('/heatmap', [HeatmapController::class, 'index'])->name('heatmap.index');
            Route::get('/heatmap/element/{code}', [HeatmapController::class, 'detail'])->name('heatmap.detail');
            Route::get('/simulator', [SimulatorController::class, 'index'])->name('simulator.index');
            Route::post('/simulator/project', [SimulatorController::class, 'project'])->name('simulator.project');
            Route::post('/simulator/sessions', [SimulatorController::class, 'store'])->name('simulator.sessions.store');
            Route::get('/simulator/sessions/{session}', [SimulatorController::class, 'show'])->name('simulator.sessions.show');
            Route::delete('/simulator/sessions/{session}', [SimulatorController::class, 'destroy'])->name('simulator.sessions.destroy');
            Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
            Route::get('/reports/{report}/download', [ReportController::class, 'download'])->name('reports.download');
        });
    });
});
