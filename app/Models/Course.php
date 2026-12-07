<?php

namespace App\Models;

use App\Models\Concerns\LogsBackofficeChanges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Course extends Model
{
    use LogsBackofficeChanges;

    protected $fillable = [
        'title', 'slug', 'short_description', 'description', 'image', 'fee', 'duration_days',
        'makes_partner', 'certificate_enabled', 'is_active', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'fee' => 'decimal:2', 'duration_days' => 'integer', 'makes_partner' => 'boolean',
            'certificate_enabled' => 'boolean', 'is_active' => 'boolean', 'sort_order' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (Course $course) {
            if (blank($course->slug)) {
                $base = Str::slug($course->title) ?: 'course';
                $slug = $base;
                $i = 2;
                while (static::where('slug', $slug)->whereKeyNot($course->id)->exists()) {
                    $slug = $base.'-'.$i++;
                }
                $course->slug = $slug;
            }
        });
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function days(): HasMany
    {
        return $this->hasMany(CourseDay::class)->orderBy('day_number');
    }

    public function lessons(): HasManyThrough
    {
        return $this->hasManyThrough(CourseLesson::class, CourseDay::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(CourseEnrollment::class);
    }

    public function files(): HasMany
    {
        return $this->hasMany(CourseFile::class);
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    public function isFree(): bool
    {
        return (float) $this->fee <= 0;
    }

    public function imageUrl(): ?string
    {
        return $this->image ? Storage::disk('public')->url($this->image) : null;
    }

    public function durationLabel(): string
    {
        return $this->duration_days ? "{$this->duration_days} দিন" : 'আজীবন';
    }
}
