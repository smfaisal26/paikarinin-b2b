<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseQuizAttempt extends Model
{
    protected $fillable = ['course_enrollment_id', 'course_day_id', 'answers', 'score', 'total', 'percent', 'passed'];

    protected function casts(): array
    {
        return ['answers' => 'array', 'score' => 'integer', 'total' => 'integer', 'percent' => 'integer', 'passed' => 'boolean'];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class, 'course_enrollment_id');
    }

    public function day(): BelongsTo
    {
        return $this->belongsTo(CourseDay::class, 'course_day_id');
    }
}
