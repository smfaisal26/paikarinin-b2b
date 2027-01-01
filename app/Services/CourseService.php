<?php

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\CourseAssignmentSubmission;
use App\Models\CourseDay;
use App\Models\CourseEnrollment;
use App\Models\CourseLesson;
use App\Models\CourseLessonProgress;
use App\Models\CourseQuizAttempt;
use App\Models\User;
use App\Support\Activity;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Course rules: enrollment + manual payment approval, partner status, day-by-day
 * unlocking (a day opens when every lesson of the previous day is >= 90% watched,
 * plus its quiz if the admin made it required), completion and certificates.
 */
class CourseService
{
    public function __construct(private WalletService $wallet, private ClubService $club) {}

    public function enabled(): bool
    {
        return (bool) Settings::get('courses_enabled', true);
    }

    public function completePercent(): int
    {
        return (int) min(100, max(1, (int) Settings::get('course_complete_percent', 90)));
    }

    /** The student's current (pending or usable) enrollment in a course, if any. */
    public function currentEnrollment(User $user, Course $course): ?CourseEnrollment
    {
        return CourseEnrollment::where('user_id', $user->id)->where('course_id', $course->id)
            ->whereIn('status', [EnrollmentStatus::Pending, EnrollmentStatus::Active])
            ->latest('id')->get()
            ->first(fn (CourseEnrollment $e) => $e->status === EnrollmentStatus::Pending || ! $e->isExpired());
    }

    /**
     * Student asks to join. Free courses open at once; paid ones wait for the admin to
     * check the bKash/Nagad transaction.
     *
     * @param  array{payment_method?: ?string, sender_number?: ?string, trx_id?: ?string}  $payment
     */
    public function enroll(User $user, Course $course, array $payment = []): CourseEnrollment
    {
        if (! $this->enabled() || ! $course->is_active) {
            throw ValidationException::withMessages(['course' => 'এই কোর্সে এখন ভর্তি বন্ধ আছে।']);
        }
        if (! $user->isCustomer() || ! $user->is_active) {
            throw ValidationException::withMessages(['course' => 'শুধু কাস্টমার অ্যাকাউন্ট দিয়ে কোর্সে ভর্তি হওয়া যাবে।']);
        }

        return DB::transaction(function () use ($user, $course, $payment) {
            // A double tap on the button must not file two applications.
            User::whereKey($user->id)->lockForUpdate()->first();
            if ($this->currentEnrollment($user, $course)) {
                throw ValidationException::withMessages(['course' => 'আপনি এই কোর্সে আগেই ভর্তি হয়েছেন বা আবেদন যাচাই চলছে।']);
            }

            if ($course->isFree()) {
                $enrollment = CourseEnrollment::create([
                    'user_id' => $user->id, 'course_id' => $course->id, 'fee' => 0, 'payment_method' => 'free', 'status' => EnrollmentStatus::Pending,
                ]);

                return $this->approve($enrollment);
            }

            $trx = strtoupper(trim((string) ($payment['trx_id'] ?? '')));
            if (blank($payment['payment_method'] ?? null) || blank($payment['sender_number'] ?? null) || $trx === '') {
                throw ValidationException::withMessages(['trx_id' => 'পেমেন্টের মাধ্যম, যে নম্বর থেকে পাঠিয়েছেন এবং ট্রানজেকশন আইডি দিন।']);
            }
            if (CourseEnrollment::where('trx_id', $trx)->whereIn('status', [EnrollmentStatus::Pending, EnrollmentStatus::Active])->exists()) {
                throw ValidationException::withMessages(['trx_id' => 'এই ট্রানজেকশন আইডি আগেই ব্যবহার হয়েছে।']);
            }

            return CourseEnrollment::create([
                'user_id' => $user->id, 'course_id' => $course->id, 'fee' => $course->fee, 'status' => EnrollmentStatus::Pending,
                'payment_method' => $payment['payment_method'], 'sender_number' => trim((string) $payment['sender_number']), 'trx_id' => $trx,
            ]);
        });
    }

    /** Admin/staff enrolls a student directly (payment taken offline). */
    public function adminEnroll(User $user, Course $course, ?float $fee = null, ?string $method = 'cash', ?string $note = null): CourseEnrollment
    {
        if ($this->currentEnrollment($user, $course)) {
            throw ValidationException::withMessages(['user_id' => 'এই শিক্ষার্থী আগেই এই কোর্সে ভর্তি আছে।']);
        }
        $enrollment = CourseEnrollment::create([
            'user_id' => $user->id, 'course_id' => $course->id, 'fee' => $fee ?? $course->fee, 'payment_method' => $method,
            'status' => EnrollmentStatus::Pending, 'admin_note' => $note,
        ]);

        return $this->approve($enrollment, $note);
    }

    /** Payment verified: course opens, student becomes a partner, upline gets the fee share. */
    public function approve(CourseEnrollment $enrollment, ?string $note = null): CourseEnrollment
    {
        if ($enrollment->status !== EnrollmentStatus::Pending) {
            throw ValidationException::withMessages(['status' => 'শুধু অপেক্ষমাণ ভর্তি অনুমোদন করা যায়।']);
        }

        return DB::transaction(function () use ($enrollment, $note) {
            $this->lockStatus($enrollment, EnrollmentStatus::Pending);
            $course = $enrollment->course;
            $enrollment->update([
                'status' => EnrollmentStatus::Active,
                'approved_at' => now(),
                'approved_by' => auth()->id(),
                'expires_at' => $course->duration_days ? now()->addDays($course->duration_days) : null,
                'admin_note' => $note ?? $enrollment->admin_note,
            ]);
            $student = $enrollment->user;
            if ($course->makes_partner && ! $student->isPartner()) {
                $student->forceFill(['partner_since' => now()])->save();
            }
            $this->wallet->creditCourseReferral($enrollment);
            $this->club->collect($enrollment);
            Activity::log('course.enrollment_approved', "{$student->name}: কোর্স \"{$course->title}\" ভর্তি অনুমোদন", $enrollment);

            return $enrollment->fresh();
        });
    }

    public function reject(CourseEnrollment $enrollment, ?string $note = null): CourseEnrollment
    {
        if ($enrollment->status !== EnrollmentStatus::Pending) {
            throw ValidationException::withMessages(['status' => 'শুধু অপেক্ষমাণ ভর্তি বাতিল করা যায়।']);
        }

        return DB::transaction(function () use ($enrollment, $note) {
            $this->lockStatus($enrollment, EnrollmentStatus::Pending);
            $enrollment->update(['status' => EnrollmentStatus::Rejected, 'admin_note' => $note]);

            return $enrollment;
        });
    }

    /** Cancel/refund an approved enrollment: commissions are taken back, partner status removed if nothing else qualifies. */
    public function cancel(CourseEnrollment $enrollment, ?string $note = null): CourseEnrollment
    {
        if ($enrollment->status !== EnrollmentStatus::Active) {
            throw ValidationException::withMessages(['status' => 'শুধু চালু ভর্তি বাতিল করা যায়।']);
        }

        return DB::transaction(function () use ($enrollment, $note) {
            $this->lockStatus($enrollment, EnrollmentStatus::Active);
            $enrollment->update(['status' => EnrollmentStatus::Cancelled, 'admin_note' => $note ?? $enrollment->admin_note]);
            $this->wallet->reverseCourseReferral($enrollment);
            $this->club->refund($enrollment);
            $student = $enrollment->user;
            $stillPartner = CourseEnrollment::where('user_id', $student->id)->active()
                ->whereHas('course', fn ($q) => $q->where('makes_partner', true))->exists();
            if (! $stillPartner && $student->isPartner()) {
                $student->forceFill(['partner_since' => null])->save();
            }
            Activity::log('course.enrollment_cancelled', "{$student->name}: কোর্স \"{$enrollment->course->title}\" ভর্তি বাতিল", $enrollment);

            return $enrollment;
        });
    }

    /**
     * Per-day state for the student's course page.
     *
     * @return Collection<int, array{day: CourseDay, unlocked: bool, lessons_done: int, lessons_total: int, has_quiz: bool, quiz_passed: bool, complete: bool}>
     */
    public function dayStates(CourseEnrollment $enrollment): Collection
    {
        $days = $enrollment->course->days()->with('lessons')->withCount('questions')->get();
        $done = $enrollment->progress()->whereNotNull('completed_at')->pluck('course_lesson_id')->flip();
        $passed = $enrollment->quizAttempts()->where('passed', true)->pluck('course_day_id')->flip();

        $states = collect();
        $previousOpensNext = true;
        foreach ($days as $day) {
            $lessonsDone = $day->lessons->filter(fn ($l) => $done->has($l->id))->count();
            $hasQuiz = $day->questions_count > 0;
            $quizPassed = $hasQuiz && $passed->has($day->id);
            $lessonsComplete = $lessonsDone >= $day->lessons->count();
            $unlocked = $previousOpensNext || $day->day_number <= $enrollment->unlocked_day;
            $states->push([
                'day' => $day,
                'unlocked' => $unlocked,
                'lessons_done' => $lessonsDone,
                'lessons_total' => $day->lessons->count(),
                'has_quiz' => $hasQuiz,
                'quiz_passed' => $quizPassed,
                'complete' => $unlocked && $lessonsComplete && (! $hasQuiz || $quizPassed),
            ]);
            $previousOpensNext = $unlocked && $lessonsComplete && (! $day->quiz_required || ! $hasQuiz || $quizPassed);
        }

        return $states;
    }

    public function isDayUnlocked(CourseEnrollment $enrollment, CourseDay $day): bool
    {
        return (bool) ($this->dayStates($enrollment)->firstWhere('day.id', $day->id)['unlocked'] ?? false);
    }

    /** @return array{done: int, total: int, percent: int} lessons completed out of all lessons */
    public function summary(CourseEnrollment $enrollment): array
    {
        $total = $enrollment->course->lessons()->count();
        $done = $enrollment->progress()->whereNotNull('completed_at')
            ->whereIn('course_lesson_id', $enrollment->course->lessons()->select('course_lessons.id'))->count();

        return ['done' => $done, 'total' => $total, 'percent' => $total ? (int) floor($done * 100 / $total) : 0];
    }

    /**
     * Player reports which seconds of the video were played. New seconds are capped by the
     * real time passed since the last report, so skipping ahead or faking requests doesn't count.
     *
     * @param  array<int, int>  $seconds
     */
    public function recordProgress(CourseEnrollment $enrollment, CourseLesson $lesson, array $seconds, ?int $duration = null): CourseLessonProgress
    {
        $this->assertCanOpen($enrollment, $lesson->day);
        if (! $lesson->duration_seconds && $duration && $duration > 0 && $duration < 86400) {
            $lesson->update(['duration_seconds' => $duration]);
        }

        return DB::transaction(function () use ($enrollment, $lesson, $seconds) {
            $progress = CourseLessonProgress::where('course_enrollment_id', $enrollment->id)
                ->where('course_lesson_id', $lesson->id)->lockForUpdate()->first()
                ?? new CourseLessonProgress(['course_enrollment_id' => $enrollment->id, 'course_lesson_id' => $lesson->id, 'watched_seconds' => 0]);
            if ($progress->completed_at) {
                return $progress;
            }
            $length = (int) ($lesson->duration_seconds ?: 0);
            $elapsed = $progress->exists ? (int) max(0, $progress->updated_at->diffInSeconds(now())) : 0;
            $valid = array_values(array_filter(array_map('intval', $seconds), fn ($s) => $s >= 0 && ($length === 0 || $s <= $length)));
            $progress->addSeconds($valid, $elapsed * 2 + 15);
            $percent = $length > 0 ? (int) min(100, floor($progress->watched_seconds * 100 / $length)) : 0;
            $progress->percent = $percent;
            if ($length > 0 && $percent >= $this->completePercent()) {
                $progress->completed_at = now();
            }
            $progress->updated_at = now();
            $progress->save();
            if ($progress->completed_at) {
                $this->checkCompletion($enrollment);
            }

            return $progress;
        });
    }

    /**
     * @param  array<int|string, int|string|null>  $answers  question id => chosen option index
     */
    public function submitQuiz(CourseEnrollment $enrollment, CourseDay $day, array $answers): CourseQuizAttempt
    {
        $this->assertCanOpen($enrollment, $day);
        $questions = $day->questions;
        if ($questions->isEmpty()) {
            throw ValidationException::withMessages(['quiz' => 'এই ক্লাসে কোনো কুইজ নেই।']);
        }
        $score = $questions->filter(fn ($q) => isset($answers[$q->id]) && (int) $answers[$q->id] === $q->correct_option)->count();
        $percent = (int) floor($score * 100 / $questions->count());
        $attempt = CourseQuizAttempt::create([
            'course_enrollment_id' => $enrollment->id, 'course_day_id' => $day->id,
            'answers' => $questions->mapWithKeys(fn ($q) => [$q->id => isset($answers[$q->id]) ? (int) $answers[$q->id] : null])->all(),
            'score' => $score, 'total' => $questions->count(), 'percent' => $percent, 'passed' => $percent >= $day->quiz_pass_percent,
        ]);
        if ($attempt->passed) {
            $this->checkCompletion($enrollment);
        }

        return $attempt;
    }

    public function submitAssignment(CourseEnrollment $enrollment, CourseDay $day, ?string $body, ?UploadedFile $file = null): CourseAssignmentSubmission
    {
        $this->assertCanOpen($enrollment, $day);
        if (! $day->hasAssignment()) {
            throw ValidationException::withMessages(['assignment' => 'এই ক্লাসে কোনো অ্যাসাইনমেন্ট নেই।']);
        }
        if (blank($body) && ! $file) {
            throw ValidationException::withMessages(['body' => 'উত্তর লিখুন অথবা ফাইল দিন।']);
        }

        return CourseAssignmentSubmission::create([
            'course_enrollment_id' => $enrollment->id, 'course_day_id' => $day->id, 'body' => $body,
            'file' => $file?->store('course-assignments', 'local'), 'status' => 'submitted',
        ]);
    }

    public function reviewAssignment(CourseAssignmentSubmission $submission, ?int $marks, ?string $feedback): CourseAssignmentSubmission
    {
        $submission->update([
            'status' => 'reviewed', 'marks' => $marks, 'feedback' => $feedback, 'reviewed_by' => auth()->id(), 'reviewed_at' => now(),
        ]);

        return $submission;
    }

    /** Admin: open every day up to and including $dayNumber, whatever the progress. */
    public function unlockThrough(CourseEnrollment $enrollment, int $dayNumber): void
    {
        $enrollment->update(['unlocked_day' => max(0, $dayNumber)]);
    }

    /** Admin: mark lessons as watched (all lessons of a day, or one lesson). */
    public function markComplete(CourseEnrollment $enrollment, CourseDay $day, ?CourseLesson $lesson = null): void
    {
        $lessons = $lesson ? collect([$lesson]) : $day->lessons;
        foreach ($lessons as $l) {
            CourseLessonProgress::updateOrCreate(
                ['course_enrollment_id' => $enrollment->id, 'course_lesson_id' => $l->id],
                ['watched_seconds' => (int) $l->duration_seconds, 'percent' => 100, 'completed_at' => now(), 'updated_at' => now()],
            );
        }
        $this->checkCompletion($enrollment);
    }

    /** Admin: wipe progress, quiz attempts and manual unlocks (certificate kept unless revoked). */
    public function resetProgress(CourseEnrollment $enrollment): void
    {
        DB::transaction(function () use ($enrollment) {
            $enrollment->progress()->delete();
            $enrollment->quizAttempts()->delete();
            $enrollment->update(['unlocked_day' => 0, 'completed_at' => null]);
        });
    }

    /** Course done when every day's lessons are watched and every quiz is passed. */
    public function checkCompletion(CourseEnrollment $enrollment): void
    {
        $enrollment->refresh();
        if ($enrollment->completed_at) {
            return;
        }
        $states = $this->dayStates($enrollment);
        if ($states->isEmpty() || $states->contains(fn ($s) => ! ($s['lessons_done'] >= $s['lessons_total'] && (! $s['has_quiz'] || $s['quiz_passed'])))) {
            return;
        }
        $enrollment->update(['completed_at' => now()]);
        if ($enrollment->course->certificate_enabled) {
            $this->issueCertificate($enrollment);
        }
    }

    public function issueCertificate(CourseEnrollment $enrollment): CourseEnrollment
    {
        if ($enrollment->certificate_code) {
            return $enrollment;
        }
        do {
            $code = 'PK-'.now()->format('y').'-'.strtoupper(Str::random(6));
        } while (CourseEnrollment::where('certificate_code', $code)->exists());
        $enrollment->update(['certificate_code' => $code, 'certificate_issued_at' => now()]);

        return $enrollment;
    }

    public function revokeCertificate(CourseEnrollment $enrollment): void
    {
        $enrollment->update(['certificate_code' => null, 'certificate_issued_at' => null]);
    }

    /** Throws 403-style validation error when the student may not open this day. */
    /** Re-reads the enrollment under a lock so two admins (or a double click) can't approve/cancel it twice. */
    private function lockStatus(CourseEnrollment $enrollment, EnrollmentStatus $expected): void
    {
        $fresh = CourseEnrollment::whereKey($enrollment->id)->lockForUpdate()->firstOrFail();
        if ($fresh->status !== $expected) {
            throw ValidationException::withMessages(['status' => 'এই ভর্তি আগেই প্রসেস হয়েছে।']);
        }
        $enrollment->setRawAttributes($fresh->getAttributes(), true);
    }

    public function assertCanOpen(CourseEnrollment $enrollment, CourseDay $day): void
    {
        if ($day->course_id !== $enrollment->course_id) {
            abort(404);
        }
        if (! $enrollment->canLearn()) {
            throw ValidationException::withMessages(['course' => $enrollment->isExpired() ? 'কোর্সের মেয়াদ শেষ হয়ে গেছে।' : 'কোর্সটি এখনো চালু হয়নি।']);
        }
        if (! $this->isDayUnlocked($enrollment, $day)) {
            throw ValidationException::withMessages(['course' => 'আগের দিনের ক্লাস শেষ করলে এই ক্লাস খুলবে।']);
        }
    }

    /**
     * Partner's team by level (who they referred, who those referred, and one more level).
     *
     * @return array<int, Collection<int, User>>
     */
    public function team(User $user): array
    {
        $levels = [];
        $ids = [$user->id];
        $seen = [$user->id];
        foreach (range(1, WalletService::LEVELS) as $level) {
            $members = User::whereIn('referred_by', $ids)->whereNotIn('id', $seen)->orderBy('name')
                ->get(['id', 'name', 'phone', 'partner_since', 'created_at', 'referred_by']);
            $levels[$level] = $members;
            $ids = $members->pluck('id')->all();
            $seen = array_merge($seen, $ids);
            if (! $ids) {
                break;
            }
        }

        return $levels;
    }
}
