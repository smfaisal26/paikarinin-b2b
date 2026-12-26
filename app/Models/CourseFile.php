<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Study material, kept on the private "local" disk and streamed only to enrolled students. */
class CourseFile extends Model
{
    protected $fillable = ['course_id', 'course_day_id', 'title', 'path'];

    protected function casts(): array
    {
        return ['course_id' => 'integer', 'course_day_id' => 'integer'];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function day(): BelongsTo
    {
        return $this->belongsTo(CourseDay::class, 'course_day_id');
    }
}
