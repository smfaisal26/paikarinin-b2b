<?php

namespace App\Models;

use App\Models\Concerns\LogsBackofficeChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CourseDay extends Model
{
    use LogsBackofficeChanges;

    protected $fillable = [
        'course_id', 'day_number', 'title', 'description', 'quiz_required', 'quiz_pass_percent',
        'assignment_title', 'assignment_instructions',
    ];

    protected function casts(): array
    {
        return ['course_id' => 'integer', 'day_number' => 'integer', 'quiz_required' => 'boolean', 'quiz_pass_percent' => 'integer'];
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(CourseLesson::class)->orderBy('sort_order')->orderBy('id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(CourseQuizQuestion::class)->orderBy('sort_order')->orderBy('id');
    }

    public function files(): HasMany
    {
        return $this->hasMany(CourseFile::class);
    }

    public function label(): string
    {
        return 'Day '.str_pad((string) $this->day_number, 2, '0', STR_PAD_LEFT);
    }

    public function hasAssignment(): bool
    {
        return filled($this->assignment_title);
    }
}
