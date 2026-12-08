<?php

namespace App\Http\Controllers;

use App\Services\AccountDeletionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PageController extends Controller
{
    public function privacy(): View
    {
        return view('pages.privacy');
    }

    public function deleteAccount(): View
    {
        if (Auth::guest()) {
            session()->put('url.intended', route('account.delete'));
        }

        return view('pages.delete-account', ['user' => Auth::user()]);
    }

    public function destroyAccount(Request $request, AccountDeletionService $service): RedirectResponse
    {
        $request->validate([
            'password' => ['required', 'current_password'],
            'confirm' => ['accepted'],
        ], [
            'password.current_password' => 'পাসওয়ার্ড সঠিক নয়।',
            'confirm.accepted' => 'মুছে ফেলার আগে টিক দিয়ে নিশ্চিত করুন।',
        ]);
        $user = $request->user();
        if (! $user->isCustomer()) {
            throw ValidationException::withMessages(['password' => 'স্টাফ বা এডমিন অ্যাকাউন্ট এখান থেকে মোছা যায় না।']);
        }

        Auth::logout();
        $service->delete($user);
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('account.delete')->with('status', 'আপনার অ্যাকাউন্ট মুছে ফেলা হয়েছে। Paikarinin ব্যবহারের জন্য ধন্যবাদ।');
    }
}
