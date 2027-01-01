<?php

namespace App\Http\Controllers;

use App\Models\CourseDay;
use App\Models\CourseEnrollment;
use App\Models\CourseFile;
use App\Models\CourseLesson;
use App\Models\CourseNotice;
use App\Models\WalletTransaction;
use App\Services\ClubService;
use App\Services\CourseService;
use App\Services\WalletService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Student panel ("আমার কোর্স") and the partner section of the customer account. */
class LearnController extends Controller
{
    public function index(Request $request, CourseService $courses): View
    {
        $user = $request->user();
        $enrollments = $user->enrollments()->with('course')->latest('id')->get();

        return view('learn.index', [
            'enrollments' => $enrollments->map(fn (CourseEnrollment $e) => ['enrollment' => $e, 'summary' => $courses->summary($e)]),
            'notices' => CourseNotice::forCourses($enrollments->filter->canLearn()->pluck('course_id')->all())->limit(10)->get(),
        ]);
    }

    public function partner(Request $request, CourseService $courses, WalletService $wallet, ClubService $club): View
    {
        $user = $request->user();

        return view('learn.partner', [
            'user' => $user,
            'team' => $courses->team($user),
            'orderPercents' => $wallet->percents(),
            'club' => $club->percent() > 0 ? ['count' => $club->paidReferrals($user), 'target' => $club->target(), 'member' => $club->isMember($user)] : null,
            'clubEarned' => (float) WalletTransaction::where('user_id', $user->id)->where('type', 'club_commission')->sum('amount'),
            'coursePercents' => $wallet->percents('course_referral_level_'),
            'earnings' => WalletTransaction::where('user_id', $user->id)
                ->whereIn('type', ['referral', 'course_referral', 'course_reversal'])
                ->selectRaw('level, sum(amount) as total')->groupBy('level')->pluck('total', 'level'),
            'history' => WalletTransaction::where('user_id', $user->id)->latest('id')->limit(30)->get(),
        ]);
    }

    public function course(Request $request, CourseEnrollment $enrollment, CourseService $courses): View
    {
        $this->own($request, $enrollment);
        $course = $enrollment->course;

        return view('learn.course', [
            'enrollment' => $enrollment,
            'course' => $course,
            'states' => $courses->dayStates($enrollment),
            'summary' => $courses->summary($enrollment),
            'files' => $course->files()->whereNull('course_day_id')->get(),
            'notices' => CourseNotice::forCourses([$course->id])->limit(10)->get(),
        ]);
    }

    public function day(Request $request, CourseEnrollment $enrollment, CourseDay $day, CourseService $courses): View|RedirectResponse
    {
        $this->own($request, $enrollment);
        abort_unless($day->course_id === $enrollment->course_id, 404);
        if (! $enrollment->canLearn() || ! $courses->isDayUnlocked($enrollment, $day)) {
            return redirect()->route('learn.course', $enrollment)->withErrors(['course' => $enrollment->canLearn() ? 'আগের দিনের ক্লাস শেষ করলে এই ক্লাস খুলবে।' : 'কোর্সটি এখন চালু নেই।']);
        }
        $states = $courses->dayStates($enrollment);
        $index = $states->search(fn ($s) => $s['day']->id === $day->id);
        $next = $states->get($index + 1);

        return view('learn.day', [
            'enrollment' => $enrollment,
            'day' => $day->load(['lessons', 'questions', 'files']),
            'state' => $states->get($index),
            'next' => $next,
            'progress' => $enrollment->progress()->whereIn('course_lesson_id', $day->lessons->pluck('id'))->get()->keyBy('course_lesson_id'),
            'lastAttempt' => $enrollment->quizAttempts()->where('course_day_id', $day->id)->latest('id')->first(),
            'submissions' => $enrollment->submissions()->where('course_day_id', $day->id)->latest('id')->get(),
            'completePercent' => $courses->completePercent(),
        ]);
    }

    public function progress(Request $request, CourseEnrollment $enrollment, CourseLesson $lesson, CourseService $courses): JsonResponse
    {
        $this->own($request, $enrollment);
        $data = $request->validate([
            'seconds' => ['present', 'array', 'max:900'],
            'seconds.*' => ['integer', 'min:0', 'max:86400'],
            'duration' => ['nullable', 'integer', 'min:1', 'max:86400'],
        ]);
        $progress = $courses->recordProgress($enrollment, $lesson, $data['seconds'], $data['duration'] ?? null);

        return response()->json(['percent' => $progress->percent, 'completed' => $progress->completed_at !== null]);
    }

    public function quiz(Request $request, CourseEnrollment $enrollment, CourseDay $day, CourseService $courses): RedirectResponse
    {
        $this->own($request, $enrollment);
        $answers = $request->validate(['answers' => ['nullable', 'array'], 'answers.*' => ['nullable', 'integer', 'min:0', 'max:20']])['answers'] ?? [];
        $attempt = $courses->submitQuiz($enrollment, $day, $answers);

        return redirect()->route('learn.day', [$enrollment, $day])->with('status', $attempt->passed
            ? "অভিনন্দন! কুইজে পাস করেছেন ({$attempt->score}/{$attempt->total})।"
            : "কুইজে {$attempt->score}/{$attempt->total} পেয়েছেন। পাস করতে {$day->quiz_pass_percent}% লাগবে, আবার চেষ্টা করুন।");
    }

    public function assignment(Request $request, CourseEnrollment $enrollment, CourseDay $day, CourseService $courses): RedirectResponse
    {
        $this->own($request, $enrollment);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,txt,zip'],
        ]);
        $courses->submitAssignment($enrollment, $day, $data['body'] ?? null, $request->file('file'));

        return redirect()->route('learn.day', [$enrollment, $day])->with('status', 'অ্যাসাইনমেন্ট জমা হয়েছে।');
    }

    public function file(Request $request, CourseEnrollment $enrollment, CourseFile $file, CourseService $courses): StreamedResponse
    {
        $this->own($request, $enrollment);
        abort_unless($file->course_id === $enrollment->course_id && $enrollment->canLearn(), 404);
        if ($file->day) {
            abort_unless($courses->isDayUnlocked($enrollment, $file->day), 403);
        }
        abort_unless(Storage::disk('local')->exists($file->path), 404);

        // A slash in the title would make the download fail.
        $name = str_replace(['/', '\\'], '-', $file->title).'.'.pathinfo($file->path, PATHINFO_EXTENSION);

        return Storage::disk('local')->download($file->path, $name);
    }

    private function own(Request $request, CourseEnrollment $enrollment): void
    {
        abort_unless($enrollment->user_id === $request->user()->id, 404);
    }
}
