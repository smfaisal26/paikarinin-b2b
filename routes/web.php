<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\VendorRegisterController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\LearnController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PickupListController;
use App\Http\Controllers\RewardController;
use App\Http\Controllers\SeminarController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\StorefrontController;
use App\Support\SkillSite;
use Illuminate\Support\Facades\Route;

// Digital Skill academy: its own subdomain, same database and login (see App\Support\SkillSite).
// Registered first so its home page wins over the shop's on the academy host.
Route::domain(SkillSite::host())->group(function () {
    Route::get('/', [CourseController::class, 'index'])->name('courses.index');
    Route::permanentRedirect('/skill', '/');
    Route::get('/skill/{course}', [CourseController::class, 'show'])->name('courses.show');
    Route::get('/certificate/{code}', [CourseController::class, 'certificate'])->name('certificates.show');
    Route::get('/start', [CourseController::class, 'landing'])->name('courses.landing');
    Route::get('/start/enroll', [CourseController::class, 'startEnroll'])->name('courses.start-enroll');
    Route::get('/seminar', [SeminarController::class, 'create'])->name('seminar.create');
    Route::post('/seminar', [SeminarController::class, 'store'])->middleware('throttle:30,1')->name('seminar.store');
    Route::get('/seminar/thanks', [SeminarController::class, 'thanks'])->name('seminar.thanks');
    Route::get('/live', [SeminarController::class, 'live'])->name('seminar.live');
    Route::post('/live', [SeminarController::class, 'join'])->middleware('throttle:120,1')->name('seminar.join');

    Route::middleware('auth')->group(function () {
        Route::post('/skill/{course}/enroll', [CourseController::class, 'enroll'])->middleware(['verified', 'throttle:10,1'])->name('courses.enroll');
        Route::get('/partner', [LearnController::class, 'partner'])->name('partner.index');
        Route::prefix('my-courses')->name('learn.')->group(function () {
            Route::get('/', [LearnController::class, 'index'])->name('index');
            Route::get('/{enrollment}', [LearnController::class, 'course'])->name('course');
            Route::get('/{enrollment}/day/{day}', [LearnController::class, 'day'])->name('day');
            Route::post('/{enrollment}/lessons/{lesson}/progress', [LearnController::class, 'progress'])->middleware('throttle:60,1')->name('progress');
            Route::post('/{enrollment}/day/{day}/quiz', [LearnController::class, 'quiz'])->middleware('throttle:20,1')->name('quiz');
            Route::post('/{enrollment}/day/{day}/assignment', [LearnController::class, 'assignment'])->middleware('throttle:10,1')->name('assignment');
            Route::get('/{enrollment}/files/{file}', [LearnController::class, 'file'])->name('file');
        });
    });
});

Route::get('/', [StorefrontController::class, 'home'])->name('home');
Route::get('/privacy', [PageController::class, 'privacy'])->name('privacy');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/blog', [BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/{post}', [BlogController::class, 'show'])->name('blog.show');
Route::get('/account/delete', [PageController::class, 'deleteAccount'])->name('account.delete');
Route::delete('/account/delete', [PageController::class, 'destroyAccount'])->middleware(['auth', 'throttle:6,1'])->name('account.destroy');
Route::get('/products', [StorefrontController::class, 'products'])->name('products.index');
Route::get('/products/{product}', [StorefrontController::class, 'show'])->name('products.show');
Route::get('/products/{product}/quote/{variant?}', [StorefrontController::class, 'quote'])->name('products.quote')->middleware('throttle:60,1');

Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'create'])->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:10,1');
    Route::get('/vendor-register', [VendorRegisterController::class, 'create'])->name('vendor.register');
    Route::post('/vendor-register', [VendorRegisterController::class, 'store'])->middleware('throttle:6,1');
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->name('password.email')->middleware('throttle:6,1');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:6,1')->name('verification.send');
    Route::post('/email/verify-otp', [EmailVerificationController::class, 'verifyOtp'])->middleware('throttle:10,1')->name('verification.otp');
    Route::post('/email/verify-phone', [EmailVerificationController::class, 'changePhone'])->middleware('throttle:6,1')->name('verification.phone');

    Route::get('/products/{product}/images', [StorefrontController::class, 'images'])->middleware('throttle:30,1')->name('products.images');
    Route::get('/orders/{order}/invoice', [OrderController::class, 'invoice'])->name('orders.invoice');
    Route::get('/admin-tools/pickup-list', PickupListController::class)->name('admin.pickup-list');

    Route::middleware('verified')->group(function () {
        Route::get('/cart', [CartController::class, 'index'])->name('cart.index');
        Route::post('/cart/{product}', [CartController::class, 'add'])->name('cart.add');
        Route::patch('/cart', [CartController::class, 'update'])->name('cart.update');
        Route::delete('/cart/{product}', [CartController::class, 'remove'])->name('cart.remove');
        Route::get('/checkout', [CartController::class, 'checkout'])->name('checkout');
        Route::post('/checkout', [CartController::class, 'placeOrder'])->middleware('throttle:10,1')->name('checkout.place');
    });

    Route::get('/my-orders', [OrderController::class, 'index'])->name('orders.index');
    Route::get('/my-orders/{order}', [OrderController::class, 'show'])->name('orders.show');

    Route::get('/rewards', [RewardController::class, 'index'])->name('rewards.index');
    Route::post('/rewards/{reward}/claim', [RewardController::class, 'claim'])->middleware(['verified', 'throttle:10,1'])->name('rewards.claim');

    Route::get('/account', [AccountController::class, 'edit'])->name('account.edit');
    Route::put('/account', [AccountController::class, 'update'])->name('account.update');
    Route::put('/account/password', [AccountController::class, 'password'])->name('account.password');
});
