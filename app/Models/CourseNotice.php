<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseNotice extends Model
{
    protected $fillable = ['course_id', 'title', 'body', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    /** @param  array<int, int>  $courseIds */
    public function scopeForCourses(Builder $q, array $courseIds): Builder
    {
        return $q->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('course_id')->orWhereIn('course_id', $courseIds))
            ->latest();
    }
}
