<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** One Google Meet seminar. The public /live page always serves the current one. */
class Seminar extends Model
{
    /** The join button opens this long before the start... */
    public const OPENS_MINUTES_BEFORE = 15;

    /** ...and the page moves on to the next seminar this long after it. */
    public const ENDS_HOURS_AFTER = 4;

    protected $fillable = ['title', 'starts_at', 'meet_url', 'completed_at'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(SeminarAttendance::class);
    }

    /** The running seminar, or else the next one. Completed seminars are skipped. */
    public static function current(): ?self
    {
        return static::whereNull('completed_at')
            ->where('starts_at', '>=', now()->subHours(self::ENDS_HOURS_AFTER))->orderBy('starts_at')->first();
    }

    /** @return array<int, string> Newest first, for admin filters. */
    public static function options(): array
    {
        return static::orderByDesc('starts_at')->get()
            ->mapWithKeys(fn (self $s) => [$s->id => $s->title.' ('.$s->starts_at->format('d M Y').')'])->all();
    }

    public function opensAt(): Carbon
    {
        return $this->starts_at->copy()->subMinutes(self::OPENS_MINUTES_BEFORE);
    }

    public function isOpen(): bool
    {
        return ! $this->completed_at && now()->between($this->opensAt(), $this->starts_at->copy()->addHours(self::ENDS_HOURS_AFTER));
    }
}
