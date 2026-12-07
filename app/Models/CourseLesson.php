<?php

namespace App\Models;

use App\Models\Concerns\LogsBackofficeChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseLesson extends Model
{
    use LogsBackofficeChanges;

    protected $fillable = ['course_day_id', 'title', 'youtube_id', 'duration_seconds', 'sort_order'];

    protected function casts(): array
    {
        return ['duration_seconds' => 'integer', 'sort_order' => 'integer'];
    }

    public function day(): BelongsTo
    {
        return $this->belongsTo(CourseDay::class, 'course_day_id');
    }

    /** Accepts a full YouTube URL (watch, youtu.be, shorts, embed, live) or a bare 11-char ID. */
    public static function parseYoutubeId(?string $input): ?string
    {
        $input = trim((string) $input);
        if (preg_match('/^[A-Za-z0-9_-]{11}$/', $input)) {
            return $input;
        }
        if (preg_match('~(?:youtu\.be/|v=|/embed/|/shorts/|/live/|/v/)([A-Za-z0-9_-]{11})~', $input, $m)) {
            return $m[1];
        }

        return null;
    }
}
