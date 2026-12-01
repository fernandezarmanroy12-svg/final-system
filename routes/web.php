<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MapImageController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ServiceRequestController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/', [PageController::class, 'index']);

Route::prefix('api')->group(function () {
    Route::post('login.php', [AuthController::class, 'login']);
    Route::post('logout.php', [AuthController::class, 'logout']);
    Route::post('verify_admin_2fa.php', [AuthController::class, 'verifyAdminTwoFactor']);
    Route::post('send_registration_otp.php', [AuthController::class, 'sendRegistrationOtp']);
    Route::post('register.php', [AuthController::class, 'register']);

    Route::get('get_members.php', [MemberController::class, 'index']);
    Route::get('get_member_details.php', [MemberController::class, 'show']);
    Route::get('get_current_member.php', [MemberController::class, 'current']);
    Route::get('view_document.php', [MemberController::class, 'viewDocument'])->name('api.view_document');
    Route::post('update_member_status.php', [MemberController::class, 'updateStatus']);
    Route::post('update_member_profile.php', [MemberController::class, 'updateProfile']);
    Route::post('delete_member.php', [MemberController::class, 'destroy']);

    Route::get('get_payments.php', [PaymentController::class, 'index']);
    Route::get('get_payment_status.php', [PaymentController::class, 'status']);
    Route::get('get_payment_analytics.php', [PaymentController::class, 'analytics']);
    Route::get('get_payment_settings.php', [PaymentController::class, 'paymentSettings']);
    Route::get('get_payment_monitoring.php', [PaymentController::class, 'monitoring']);
    Route::get('get_payment_user_profile.php', [PaymentController::class, 'userProfile']);
    Route::get('get_member_tracking.php', [PaymentController::class, 'getMemberTracking']);
    Route::post('send_payment_reminder.php', [PaymentController::class, 'sendReminder']);
    Route::get('export_payment_report.php', [PaymentController::class, 'export']);
    Route::post('record_payment.php', [PaymentController::class, 'record']);
    Route::post('verify_payment.php', [PaymentController::class, 'verify']);

    Route::get('get_dashboard_stats.php', [DashboardController::class, 'stats']);
    Route::get('get_eligible_check.php', [DashboardController::class, 'eligibilityCheck']);

    Route::get('get_requests.php', [ServiceRequestController::class, 'index']);
    Route::get('get_member_requests.php', [ServiceRequestController::class, 'memberRequests']);
    Route::post('add_service_request.php', [ServiceRequestController::class, 'store']);
    Route::post('update_request.php', [ServiceRequestController::class, 'update']);

    Route::get('get_office.php', [SettingsController::class, 'getOffice']);
    Route::post('update_office.php', [SettingsController::class, 'updateOffice']);
    Route::get('get_policies.php', [SettingsController::class, 'getPolicies']);
    Route::post('update_policies.php', [SettingsController::class, 'updatePolicies']);
    Route::get('get_gcash_settings.php', [SettingsController::class, 'getGcashSettings']);
    Route::get('get_gcash_info.php', [SettingsController::class, 'getGcashInfo']);
    Route::post('update_gcash_settings.php', [SettingsController::class, 'updateGcashSettings']);

    Route::get('get_map_images.php', [MapImageController::class, 'index']);
    Route::post('upload_map_image.php', [MapImageController::class, 'store']);
    Route::post('delete_map_image.php', [MapImageController::class, 'destroy']);

    Route::get('get_audit_logs.php', [AuditLogController::class, 'index']);
    Route::get('get_audit_log_deletions.php', [AuditLogController::class, 'deletionHistory']);
    Route::post('delete_audit_log.php', [AuditLogController::class, 'destroy']);

    Route::get('get_csrf_token.php', fn () => response()->json(['csrf_token' => csrf_token()]));
    Route::post('send_password_reset_otp.php', function (): void {
        require base_path('api/send_password_reset_otp.php');
        exit;
    });
    Route::post('reset_password.php', function (): void {
        require base_path('api/reset_password.php');
        exit;
    });
    Route::post('upload_profile_image.php', [MemberController::class, 'uploadProfileImage']);
});
