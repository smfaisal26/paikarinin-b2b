<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BlogController;
use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\CourseController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\RewardController;
use App\Http\Controllers\Webhooks\SteadfastWebhookController;
use Illuminate\Support\Facades\Route;

// Courier webhooks (server-to-server, Bearer token checked in the controller).
Route::post('webhooks/steadfast', SteadfastWebhookController::class)->middleware('throttle:120,1')->name('webhooks.steadfast');

/*
| Versioned REST API used by the future mobile app. Auth: Sanctum bearer tokens.
| Catalog routes are public; prices appear only for users allowed to see them.
*/
Route::prefix('v1')->group(function () {
    Route::prefix('auth')->middleware('throttle:10,1')->group(function () {
        Route::post('register', [AuthController::class, 'register']);
        Route::post('login', [AuthController::class, 'login']);
        Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
    });

    Route::middleware('auth:sanctum')->prefix('auth')->group(function () {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::post('delete-account', [AuthController::class, 'deleteAccount'])->middleware('throttle:6,1');
        Route::post('email/resend', [AuthController::class, 'resendVerification'])->middleware('throttle:6,1');
        Route::post('verification/resend', [AuthController::class, 'resendVerification'])->middleware('throttle:6,1');
        Route::post('otp/verify', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1');
    });

    Route::middleware(['auth:sanctum', 'verified'])->group(function () {
        Route::get('orders/options', [OrderController::class, 'options']);
        Route::get('orders', [OrderController::class, 'index']);
        Route::post('orders', [OrderController::class, 'store'])->middleware('throttle:20,1');
        Route::get('orders/{order}', [OrderController::class, 'show']);
        Route::post('rewards/{reward}/claim', [RewardController::class, 'claim'])->middleware('throttle:10,1');
        Route::post('courses/{course}/enroll', [CourseController::class, 'enroll'])->middleware('throttle:10,1');
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::get('points', [RewardController::class, 'points']);
        Route::get('wallet', [RewardController::class, 'wallet']);
        Route::get('rewards', [RewardController::class, 'index']);
        Route::get('reward-claims', [RewardController::class, 'claims']);
        Route::get('partner', [CourseController::class, 'partner']);
        Route::get('my-courses', [CourseController::class, 'mine']);
        Route::get('my-courses/{enrollment}', [CourseController::class, 'showEnrollment']);
        Route::get('my-courses/{enrollment}/days/{day}', [CourseController::class, 'day']);
        Route::post('my-courses/{enrollment}/lessons/{lesson}/progress', [CourseController::class, 'progress'])->middleware('throttle:60,1');
        Route::post('my-courses/{enrollment}/days/{day}/quiz', [CourseController::class, 'quiz'])->middleware('throttle:20,1');
        Route::post('my-courses/{enrollment}/days/{day}/assignment', [CourseController::class, 'assignment'])->middleware('throttle:10,1');
    });

    Route::get('courses', [CourseController::class, 'index']);
    Route::get('courses/{course}', [CourseController::class, 'show']);

    Route::get('settings', [CatalogController::class, 'settings']);

    Route::get('blog/categories', [BlogController::class, 'categories']);
    Route::get('blog/posts', [BlogController::class, 'index']);
    Route::get('blog/posts/{post}', [BlogController::class, 'show'])->middleware('throttle:60,1');
    Route::get('categories', [CatalogController::class, 'categories']);
    Route::get('products', [CatalogController::class, 'products']);
    Route::get('products/{product}', [CatalogController::class, 'show']);
    Route::get('products/{product}/quote', [CatalogController::class, 'quote']);
});
