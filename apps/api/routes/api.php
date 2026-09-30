<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\Auth\AuthController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;

// Public Auth Routes
Route::prefix('v1/auth')->group(function () {
    
    Route::middleware(['throttle:auth'])->group(function () {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('login', [AuthController::class, 'login']);
        Route::post('forgot-password', [PasswordResetController::class, 'forgot']);
        Route::post('reset-password', [PasswordResetController::class, 'reset']);
    });

    // Verification Routes
    // We use the 'signed' middleware to let Laravel handle the signature verification
    Route::get('verify-email/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->name('verification.verify')
        ->middleware(['signed']);
        
    Route::middleware(['auth:sanctum'])->post('resend-verification', [EmailVerificationController::class, 'resend']);

    // Protected Auth Routes
    Route::middleware(['auth:sanctum'])->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
    });
});

// Protected endpoints that REQUIRE verified email
Route::middleware(['auth:sanctum', 'verified'])->group(function () {
    Route::get('v1/auth/me', [AuthController::class, 'me']);
});

// Legacy / User route
Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');
