<?php

namespace App\Models;

use App\Enums\EnrollmentStatus;
use App\Models\Concerns\LogsBackofficeChanges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourseEnrollment extends Model
{
    use LogsBackofficeChanges;

    public const PAYMENT_METHODS = ['bkash' => 'বিকাশ', 'nagad' => 'নগদ', 'rocket' => 'রকেট', 'cash' => 'নগদ টাকা/অফিসে', 'free' => 'ফ্রি'];

    protected $fillable = [
        'user_id', 'course_id', 'fee', 'payment_method', 'sender_number', 'trx_id', 'status', 'admin_note',
        'approved_by', 'approved_at', 'expires_at', 'unlocked_day', 'completed_at', 'certificate_code', 'certificate_issued_at',
    ];

    protected function casts(): array
    {
        return [
            'user_id' => 'integer', 'course_id' => 'integer', 'fee' => 'decimal:2', 'status' => EnrollmentStatus::class, 'approved_at' => 'datetime', 'expires_at' => 'datetime',
            'unlocked_day' => 'integer', 'completed_at' => 'datetime', 'certificate_issued_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function progress(): HasMany
    {
        return $this->hasMany(CourseLessonProgress::class);
    }

    public function quizAttempts(): HasMany
    {
        return $this->hasMany(CourseQuizAttempt::class);
    }

    public function submissions(): HasMany
    {
        return $this->hasMany(CourseAssignmentSubmission::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', EnrollmentStatus::Active);
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    /** Can the student watch classes right now? */
    public function canLearn(): bool
    {
        return $this->status === EnrollmentStatus::Active && ! $this->isExpired();
    }

    public function paymentMethodLabel(): string
    {
        return self::PAYMENT_METHODS[$this->payment_method] ?? (string) $this->payment_method;
    }
}
