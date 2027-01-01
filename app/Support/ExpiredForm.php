<?php

namespace App\Support;

use App\Http\Controllers\Auth\RegisterController;
use App\Models\Course;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Turns the "419 Page Expired" screen (old tab, back button after signup) into a page people can go on from. */
class ExpiredForm
{
    public static function recover(Request $request): ?RedirectResponse
    {
        if ($request->expectsJson() || $request->hasHeader('X-Livewire') || $request->is('admin', 'admin/*', 'vendor', 'vendor/*', 'livewire*')) {
            return null;
        }
        $input = $request->except(['_token', 'password', 'password_confirmation', 'current_password']);

        if ($request->is('register', 'login')) {
            if ($request->user()) {
                return redirect()->to(self::homeAfterLogin($request))->with('status', 'আপনার রেজিস্ট্রেশন আগেই করা আছে এবং লগইন করা আছে।');
            }

            $id = $request->is('register') ? RegisterController::existingId($request) : null;

            return $id ? RegisterController::toLogin($id) : redirect()->to($request->path())->withInput($input)->withErrors(['password' => 'পেজটি অনেকক্ষণ খোলা ছিল। পাসওয়ার্ড দিয়ে আবার চেষ্টা করুন।']);
        }

        return back()->withInput($input)->withErrors(['form' => 'পেজটি অনেকক্ষণ খোলা ছিল। আবার চেষ্টা করুন।']);
    }

    /** Where someone who is already logged in goes instead of the signup or login form. */
    public static function homeAfterLogin(Request $request): string
    {
        return SkillSite::isCurrent($request) && $request->is('register', 'login') && Course::active()->exists()
            ? route('courses.start-enroll') : route('home');
    }
}
