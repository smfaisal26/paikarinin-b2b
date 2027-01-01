<?php

namespace App\Http\Controllers;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Services\CourseService;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Public course catalogue, enrollment form and certificate check. */
class CourseController extends Controller
{
    public function index(CourseService $courses): View
    {
        abort_unless($courses->enabled(), 404);

        return view('courses.index', [
            'courses' => Course::active()->withCount(['days', 'lessons'])->get(),
        ]);
    }

    /** Landing page for ads: sells the first active course. */
    public function landing(CourseService $courses): View
    {
        abort_unless($courses->enabled(), 404);

        return view('courses.landing', [
            'course' => Course::active()->withCount('days')->firstOrFail(),
        ]);
    }

    /** "Enroll" on the landing page: new visitors sign up first, then come back to the course to pay. */
    public function startEnroll(Request $request, CourseService $courses): RedirectResponse
    {
        abort_unless($courses->enabled(), 404);
        $url = route('courses.show', Course::active()->firstOrFail()).'#enroll';
        $request->session()->reflash(); // keep the message from login or signup
        if ($request->user()) {
            return redirect()->to($url);
        }
        $request->session()->put('url.intended', $url);

        return redirect()->route($request->boolean('login') ? 'login' : 'register');
    }

    public function show(Request $request, Course $course, CourseService $courses): View
    {
        abort_unless($courses->enabled() && $course->is_active, 404);
        $user = $request->user();
        if (! $user) {
            // Signup or login from here comes back to this course.
            $request->session()->put('url.intended', route('courses.show', $course).'#enroll');
        }

        return view('courses.show', [
            'course' => $course->load(['days' => fn ($q) => $q->withCount('lessons')]),
            'enrollment' => $user ? $courses->currentEnrollment($user, $course) : null,
            'paymentNumbers' => (string) Settings::get('course_payment_numbers', ''),
            'paymentInstructions' => (string) Settings::get('course_payment_instructions', ''),
            'methods' => collect(CourseEnrollment::PAYMENT_METHODS)->only(['bkash', 'nagad', 'rocket'])->all(),
        ]);
    }

    public function enroll(Request $request, Course $course, CourseService $courses): RedirectResponse
    {
        $data = $course->isFree() ? [] : $request->validate([
            'payment_method' => ['required', Rule::in(['bkash', 'nagad', 'rocket'])],
            'sender_number' => ['required', 'string', 'max:20'],
            'trx_id' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9]+$/'],
        ], ['trx_id.regex' => 'ট্রানজেকশন আইডিতে শুধু ইংরেজি অক্ষর ও সংখ্যা থাকবে।']);

        $enrollment = $courses->enroll($request->user(), $course, $data);

        return $enrollment->status === EnrollmentStatus::Active
            ? redirect()->route('learn.course', $enrollment)->with('status', 'ভর্তি সম্পন্ন! ক্লাস শুরু করুন।')
            : redirect()->route('learn.index')->with('status', 'আবেদন জমা হয়েছে। পেমেন্ট যাচাই করে অ্যাডমিন কোর্সটি চালু করে দেবেন।');
    }

    public function certificate(string $code): View
    {
        $enrollment = CourseEnrollment::active()->with(['user', 'course'])->where('certificate_code', strtoupper($code))->firstOrFail();

        return view('courses.certificate', ['enrollment' => $enrollment]);
    }
}
