<?php

use App\Http\Controllers\Api\Admin\AlertController as AdminAlertController;
use App\Http\Controllers\Api\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Api\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Api\Admin\SupportController as AdminSupportController;
use App\Http\Controllers\Api\Admin\UserController as AdminUserController;
use App\Http\Controllers\Api\AlertController;
use App\Http\Controllers\Api\PaymentController as UserPaymentController;
use App\Http\Controllers\Api\MedicalController;
use App\Http\Controllers\Api\ProfilePhotoController;
use App\Http\Controllers\Api\PaymentAccessController;
use App\Http\Controllers\Api\PaymentCardController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\DeviceReadingController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\ProfileController;
use App\Http\Controllers\Api\SiteContentController;
use App\Http\Controllers\Api\SupportController;
use Illuminate\Support\Facades\Route;

Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/watch-login', [AuthController::class, 'loginWithWatchCode'])->middleware('throttle:watch-login');
    Route::post('/check-email', [AuthController::class, 'checkEmail']);
    Route::post('/verify-code', [AuthController::class, 'verifyCode'])->middleware('throttle:auth-codes');
    Route::post('/activate', [AuthController::class, 'activate']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/verify-reset-code', [AuthController::class, 'verifyResetCode'])->middleware('throttle:auth-codes');
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
});

// Public routes
Route::get('/plans', [PlanController::class, 'index']);
Route::post('/contacts/{id}/verify', [ContactController::class, 'verify'])->middleware('throttle:20,1');
Route::post('/contacts/{id}/decline', [ContactController::class, 'decline'])->middleware('throttle:20,1');
Route::get('/site-content', [SiteContentController::class, 'show']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/change-password', [AuthController::class, 'changePassword']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::get('/auth/profile', [ProfileController::class, 'show']);
    Route::put('/auth/profile', [ProfileController::class, 'update']);
    Route::put('/auth/payment-method', [ProfileController::class, 'updatePaymentMethod']);
    Route::put('/auth/auto-renew', [ProfileController::class, 'updateAutoRenew']);
    Route::put('/auth/medical', [MedicalController::class, 'update']);
    Route::get('/auth/photo', [ProfilePhotoController::class, 'show']);
    Route::put('/auth/photo', [ProfilePhotoController::class, 'update']);
    Route::delete('/auth/photo', [ProfilePhotoController::class, 'destroy']);
    Route::post('/auth/payment-access/send', [PaymentAccessController::class, 'send']);
    Route::post('/auth/payment-access/verify', [PaymentAccessController::class, 'verify'])->middleware('throttle:5,1');
    Route::get('/auth/cards', [PaymentCardController::class, 'index']);
    Route::post('/auth/cards', [PaymentCardController::class, 'store']);
    Route::post('/auth/cards/{id}/default', [PaymentCardController::class, 'setDefault']);
    Route::delete('/auth/cards/{id}', [PaymentCardController::class, 'destroy']);
    Route::put('/auth/devices', [ProfileController::class, 'updateDevice']);
    Route::get('/auth/watch-code', [AuthController::class, 'generateWatchCode']);
    Route::post('/auth/watch-code/regenerate', [AuthController::class, 'regenerateWatchCode']);

    Route::apiResource('contacts', ContactController::class);
    Route::post('/contacts/{id}/resend-verification', [ContactController::class, 'resendVerification']);

    Route::get('/alerts', [AlertController::class, 'index']);
    Route::post('/alerts/sos', [AlertController::class, 'trigger']);
    Route::post('/alerts/clear', [AlertController::class, 'clear']);
    Route::post('/alerts/restore', [AlertController::class, 'restore']);
    Route::delete('/alerts/{id}', [AlertController::class, 'destroy']);
    Route::post('/alerts/{id}/cancel', [AlertController::class, 'cancel']);
    Route::post('/alerts/{id}/audio', [AlertController::class, 'uploadAudio'])->middleware('throttle:10,1');
    Route::get('/alerts/{id}/audio', [AlertController::class, 'audio']);

    Route::post('/readings', [DeviceReadingController::class, 'store'])->middleware('throttle:120,1');
    Route::get('/readings/latest', [DeviceReadingController::class, 'latest']);
    Route::get('/readings', [DeviceReadingController::class, 'index']);

    Route::get('/payments', [UserPaymentController::class, 'index']);

    Route::post('/plans/change', [PlanController::class, 'change']);

    Route::get('/support/messages', [SupportController::class, 'index']);
    Route::get('/support/unread', [SupportController::class, 'unread']);
    Route::get('/support/inbox', [SupportController::class, 'inbox']);
    Route::post('/support/new-chat', [SupportController::class, 'startNew']);
    Route::post('/support/messages', [SupportController::class, 'store'])->middleware('throttle:30,1');

    Route::prefix('admin')->middleware('admin')->group(function () {
        Route::get('/dashboard', [AdminDashboardController::class, 'index']);

        Route::get('/users', [AdminUserController::class, 'index']);
        Route::post('/users', [AdminUserController::class, 'store']);
        Route::get('/users/{id}', [AdminUserController::class, 'show']);
        Route::put('/users/{id}', [AdminUserController::class, 'update']);
        Route::delete('/users/{id}', [AdminUserController::class, 'destroy']);
        Route::post('/users/{id}/reset-password', [AdminUserController::class, 'resetPassword']);
        Route::post('/users/{id}/revert-plan', [AdminUserController::class, 'revertPlan']);
        Route::post('/users/{id}/resend-welcome', [AdminUserController::class, 'resendWelcome']);
        Route::delete('/users/{userId}/contacts/{contactId}', [AdminUserController::class, 'destroyContact']);

        Route::get('/site-content/defaults', [SiteContentController::class, 'defaults']);
        Route::put('/site-content', [SiteContentController::class, 'update']);
        Route::put('/plans/{planId}', [PlanController::class, 'adminUpdate']);

        Route::get('/payments', [AdminPaymentController::class, 'index']);
        Route::post('/payments/{id}/refund', [AdminPaymentController::class, 'refund']);
        Route::delete('/payments/{id}', [AdminPaymentController::class, 'destroy']);

        Route::get('/alerts', [AdminAlertController::class, 'index']);
        Route::delete('/alerts/{id}', [AdminAlertController::class, 'destroy']);

        Route::get('/support/conversations', [AdminSupportController::class, 'conversations']);
        Route::get('/support/unread', [AdminSupportController::class, 'unread']);
        Route::get('/support/conversations/{userId}', [AdminSupportController::class, 'show']);
        Route::post('/support/conversations/{userId}', [AdminSupportController::class, 'reply']);
        Route::post('/support/conversations/{userId}/close', [AdminSupportController::class, 'close']);
    });
});
