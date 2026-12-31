<?php

namespace App\Http\Controllers;

use App\Models\SeminarGuest;
use App\Services\FacebookConversions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Public seminar registration form (Facebook ad landing page). Guests are listed in the admin panel. */
class SeminarController extends Controller
{
    public function create(): View
    {
        return view('seminar.create');
    }

    public function store(Request $request, FacebookConversions $facebook): RedirectResponse
    {
        // Hidden field that only bots fill in.
        if ($request->filled('website')) {
            return redirect()->route('seminar.thanks');
        }

        foreach (['phone', 'whatsapp'] as $field) {
            $request->merge([$field => SeminarGuest::cleanPhone($request->string($field)->toString())]);
        }

        $phoneRule = ['required', 'string', 'regex:/^01[3-9]\d{8}$/'];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'phone' => $phoneRule,
            'whatsapp' => $phoneRule,
            'address' => ['required', 'string', 'max:255'],
            'occupation' => ['required', 'string', 'max:100'],
        ], [
            'required' => 'এই ঘরটি পূরণ করুন।',
            'max' => 'লেখাটি বেশি বড় হয়েছে।',
            'regex' => 'সঠিক ১১ ডিজিটের নাম্বার দিন, যেমন 01712345678।',
        ]);

        $guest = SeminarGuest::updateOrCreate(['phone' => $data['phone']], $data);
        if ($guest->wasRecentlyCreated) {
            $facebook->track('Lead', ['content_name' => 'Seminar'], 'seminar-'.$guest->id, null, $request);
        }

        return redirect()->route('seminar.thanks');
    }

    public function thanks(): View
    {
        return view('seminar.thanks');
    }
}
