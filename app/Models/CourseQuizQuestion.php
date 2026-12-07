<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseQuizQuestion extends Model
{
    protected $fillable = ['course_day_id', 'question', 'options', 'correct_option', 'sort_order'];

    protected function casts(): array
    {
        return ['options' => 'array', 'correct_option' => 'integer', 'sort_order' => 'integer'];
    }

    public function day(): BelongsTo
    {
        return $this->belongsTo(CourseDay::class, 'course_day_id');
    }
}
