<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CourseLessonProgress extends Model
{
    protected $table = 'course_lesson_progress';

    protected $fillable = ['course_enrollment_id', 'course_lesson_id', 'watched_seconds', 'watched_ranges', 'percent', 'completed_at'];

    protected function casts(): array
    {
        return ['watched_seconds' => 'integer', 'watched_ranges' => 'array', 'percent' => 'integer', 'completed_at' => 'datetime'];
    }

    /**
     * Adds watched seconds to the merged ranges and returns how many of them were new.
     *
     * @param  array<int, int>  $seconds
     */
    public function addSeconds(array $seconds, int $limit): int
    {
        $ranges = $this->watched_ranges ?? [];
        $covered = function (int $s) use (&$ranges): bool {
            foreach ($ranges as [$a, $b]) {
                if ($s >= $a && $s <= $b) {
                    return true;
                }
            }

            return false;
        };
        $added = 0;
        foreach (array_unique($seconds) as $s) {
            if ($added >= $limit) {
                break;
            }
            if ($s < 0 || $covered($s)) {
                continue;
            }
            $ranges[] = [$s, $s];
            $added++;
        }
        usort($ranges, fn ($x, $y) => $x[0] <=> $y[0]);
        $merged = [];
        foreach ($ranges as [$a, $b]) {
            $last = count($merged) - 1;
            if ($last >= 0 && $a <= $merged[$last][1] + 1) {
                $merged[$last][1] = max($merged[$last][1], $b);
            } else {
                $merged[] = [$a, $b];
            }
        }
        $this->watched_ranges = $merged;
        $this->watched_seconds = array_sum(array_map(fn ($r) => $r[1] - $r[0] + 1, $merged));

        return $added;
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class, 'course_enrollment_id');
    }

    public function lesson(): BelongsTo
    {
        return $this->belongsTo(CourseLesson::class, 'course_lesson_id');
    }
}
