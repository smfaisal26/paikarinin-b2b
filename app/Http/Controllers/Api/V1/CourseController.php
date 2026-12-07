<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\CourseDay;
use App\Models\CourseEnrollment;
use App\Models\CourseLesson;
use App\Models\CourseNotice;
use App\Models\User;
use App\Services\CourseService;
use App\Services\WalletService;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Courses, student panel and partner team for the mobile app. */
class CourseController extends Controller
{
    public function index(CourseService $courses): JsonResponse
    {
        abort_unless($courses->enabled(), 404);

        return response()->json(['data' => Course::active()->withCount(['days', 'lessons'])->get()->map(fn (Course $c) => $this->course($c))]);
    }

    public function show(Request $request, Course $course, CourseService $courses): JsonResponse
    {
        abort_unless($courses->enabled() && $course->is_active, 404);
        $course->loadCount(['days', 'lessons'])->load(['days' => fn ($q) => $q->withCount('lessons')]);
        $user = $request->user('sanctum');
        $enrollment = $user ? $courses->currentEnrollment($user, $course) : null;

        return response()->json(['data' => $this->course($course) + [
            'description' => $course->description,
            'days' => $course->days->map(fn (CourseDay $d) => ['id' => $d->id, 'label' => $d->label(), 'title' => $d->title, 'lessons' => $d->lessons_count]),
            'payment_numbers' => (string) Settings::get('course_payment_numbers', ''),
            'payment_instructions' => (string) Settings::get('course_payment_instructions', ''),
            'enrollment' => $enrollment ? $this->enrollmentData($enrollment, $courses) : null,
        ]]);
    }

    public function enroll(Request $request, Course $course, CourseService $courses): JsonResponse
    {
        $data = $course->isFree() ? [] : $request->validate([
            'payment_method' => ['required', Rule::in(['bkash', 'nagad', 'rocket'])],
            'sender_number' => ['required', 'string', 'max:20'],
            'trx_id' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9]+$/'],
        ]);
        $enrollment = $courses->enroll($request->user(), $course, $data);

        return response()->json(['data' => $this->enrollmentData($enrollment, $courses)], 201);
    }

    public function mine(Request $request, CourseService $courses): JsonResponse
    {
        $enrollments = $request->user()->enrollments()->with('course')->latest('id')->get();

        return response()->json([
            'data' => $enrollments->map(fn ($e) => $this->enrollmentData($e, $courses)),
            'notices' => CourseNotice::forCourses($enrollments->filter->canLearn()->pluck('course_id')->all())->limit(20)->get()
                ->map(fn (CourseNotice $n) => ['id' => $n->id, 'title' => $n->title, 'body' => $n->body, 'course_id' => $n->course_id, 'created_at' => $n->created_at?->toIso8601String()]),
        ]);
    }

    public function showEnrollment(Request $request, CourseEnrollment $enrollment, CourseService $courses): JsonResponse
    {
        $this->own($request, $enrollment);

        return response()->json(['data' => $this->enrollmentData($enrollment, $courses) + [
            'days' => $courses->dayStates($enrollment)->map(fn ($s) => [
                'id' => $s['day']->id, 'label' => $s['day']->label(), 'title' => $s['day']->title,
                'unlocked' => $s['unlocked'], 'complete' => $s['complete'], 'lessons_done' => $s['lessons_done'],
                'lessons_total' => $s['lessons_total'], 'has_quiz' => $s['has_quiz'], 'quiz_passed' => $s['quiz_passed'],
            ])->values(),
            'files' => $enrollment->canLearn() ? $enrollment->course->files()->whereNull('course_day_id')->get()
                ->map(fn ($f) => ['id' => $f->id, 'title' => $f->title, 'url' => route('learn.file', [$enrollment, $f])]) : [],
        ]]);
    }

    public function day(Request $request, CourseEnrollment $enrollment, CourseDay $day, CourseService $courses): JsonResponse
    {
        $this->own($request, $enrollment);
        $courses->assertCanOpen($enrollment, $day);
        $day->load(['lessons', 'questions', 'files']);
        $progress = $enrollment->progress()->whereIn('course_lesson_id', $day->lessons->pluck('id'))->get()->keyBy('course_lesson_id');
        $attempt = $enrollment->quizAttempts()->where('course_day_id', $day->id)->latest('id')->first();

        return response()->json(['data' => [
            'id' => $day->id, 'label' => $day->label(), 'title' => $day->title, 'description' => $day->description,
            'complete_percent' => $courses->completePercent(),
            'lessons' => $day->lessons->map(fn (CourseLesson $l) => [
                'id' => $l->id, 'title' => $l->title, 'youtube_id' => $l->youtube_id, 'duration_seconds' => $l->duration_seconds,
                'percent' => (int) ($progress[$l->id]->percent ?? 0), 'completed' => (bool) ($progress[$l->id]->completed_at ?? false),
            ]),
            'quiz' => $day->questions->isEmpty() ? null : [
                'required' => $day->quiz_required, 'pass_percent' => $day->quiz_pass_percent,
                'last_attempt' => $attempt ? ['score' => $attempt->score, 'total' => $attempt->total, 'passed' => $attempt->passed] : null,
                'questions' => $day->questions->map(fn ($q) => ['id' => $q->id, 'question' => $q->question, 'options' => $q->options]),
            ],
            'assignment' => $day->hasAssignment() ? [
                'title' => $day->assignment_title, 'instructions' => $day->assignment_instructions,
                'submissions' => $enrollment->submissions()->where('course_day_id', $day->id)->latest('id')->get()
                    ->map(fn ($s) => ['id' => $s->id, 'body' => $s->body, 'status' => $s->status, 'marks' => $s->marks, 'feedback' => $s->feedback, 'created_at' => $s->created_at?->toIso8601String()]),
            ] : null,
            'files' => $day->files->map(fn ($f) => ['id' => $f->id, 'title' => $f->title, 'url' => route('learn.file', [$enrollment, $f])]),
        ]]);
    }

    public function progress(Request $request, CourseEnrollment $enrollment, CourseLesson $lesson, CourseService $courses): JsonResponse
    {
        $this->own($request, $enrollment);
        $data = $request->validate([
            'seconds' => ['present', 'array', 'max:900'],
            'seconds.*' => ['integer', 'min:0', 'max:86400'],
            'duration' => ['nullable', 'integer', 'min:1', 'max:86400'],
        ]);
        $p = $courses->recordProgress($enrollment, $lesson, $data['seconds'], $data['duration'] ?? null);

        return response()->json(['data' => ['percent' => $p->percent, 'completed' => $p->completed_at !== null]]);
    }

    public function quiz(Request $request, CourseEnrollment $enrollment, CourseDay $day, CourseService $courses): JsonResponse
    {
        $this->own($request, $enrollment);
        $answers = $request->validate(['answers' => ['required', 'array'], 'answers.*' => ['nullable', 'integer', 'min:0', 'max:20']])['answers'];
        $a = $courses->submitQuiz($enrollment, $day, $answers);

        return response()->json(['data' => ['score' => $a->score, 'total' => $a->total, 'percent' => $a->percent, 'passed' => $a->passed]]);
    }

    public function assignment(Request $request, CourseEnrollment $enrollment, CourseDay $day, CourseService $courses): JsonResponse
    {
        $this->own($request, $enrollment);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:5000'],
            'file' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx,xls,xlsx,txt,zip'],
        ]);
        $s = $courses->submitAssignment($enrollment, $day, $data['body'] ?? null, $request->file('file'));

        return response()->json(['data' => ['id' => $s->id, 'status' => $s->status]], 201);
    }

    public function partner(Request $request, CourseService $courses, WalletService $wallet): JsonResponse
    {
        $user = $request->user();
        $team = $courses->team($user);

        return response()->json(['data' => [
            'is_partner' => $user->isPartner(),
            'partner_since' => $user->partner_since?->toIso8601String(),
            'wallet_balance' => (float) $user->wallet_balance,
            'order_percent_a' => (float) ($wallet->percents()[1] ?? 0),
            'course_percent_a' => (float) ($wallet->percents('course_referral_level_')[1] ?? 0),
            'team' => collect([1, 2, 3])->mapWithKeys(fn ($l) => [$l => ($team[$l] ?? collect())->map(fn (User $m) => [
                'name' => $m->name, 'is_partner' => $m->partner_since !== null, 'joined' => $m->created_at?->toDateString(),
            ])->values()]),
        ]]);
    }

    private function own(Request $request, CourseEnrollment $enrollment): void
    {
        abort_unless($enrollment->user_id === $request->user()->id, 404);
    }

    /** @return array<string, mixed> */
    private function course(Course $c): array
    {
        return [
            'id' => $c->id, 'slug' => $c->slug, 'title' => $c->title, 'short_description' => $c->short_description,
            'image' => $c->imageUrl(), 'fee' => (float) $c->fee, 'duration_days' => $c->duration_days,
            'days' => $c->days_count, 'lessons' => $c->lessons_count, 'makes_partner' => $c->makes_partner,
        ];
    }

    /** @return array<string, mixed> */
    private function enrollmentData(CourseEnrollment $e, CourseService $courses): array
    {
        return [
            'id' => $e->id, 'course' => ['id' => $e->course_id, 'title' => $e->course?->title, 'slug' => $e->course?->slug],
            'status' => $e->isExpired() ? 'expired' : $e->status->value, 'status_label' => $e->isExpired() ? 'মেয়াদ শেষ' : $e->status->label(),
            'fee' => (float) $e->fee, 'expires_at' => $e->expires_at?->toIso8601String(), 'completed_at' => $e->completed_at?->toIso8601String(),
            'progress' => $courses->summary($e),
            'certificate_url' => $e->certificate_code ? route('certificates.show', $e->certificate_code) : null,
            'admin_note' => $e->admin_note,
        ];
    }
}
