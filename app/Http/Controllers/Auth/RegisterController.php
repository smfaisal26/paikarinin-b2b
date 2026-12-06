<?php

namespace App\Http\Controllers\Auth;

use App\Actions\RegisterCustomer;
use App\Http\Controllers\Controller;
use App\Services\FacebookConversions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

    public function store(Request $request, RegisterCustomer $action): RedirectResponse
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $user = $action->handle($request->validate(RegisterCustomer::rules()));
        Auth::login($user);
        app(FacebookConversions::class)->track('CompleteRegistration', ['status' => 'registered'], 'reg-'.$user->id, $user, $request);
        $request->session()->regenerate();

        return redirect()->route('verification.notice');
    }
}
