<?php

namespace App\Models;

use App\Models\Concerns\LogsBackofficeChanges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Category extends Model
{
    use HasFactory, LogsBackofficeChanges;

    protected $fillable = ['parent_id', 'name', 'slug', 'image', 'sort_order', 'is_active', 'show_on_home'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'show_on_home' => 'boolean'];
    }

    /** The "নতুন পণ্য" row in the admin list: a switch for a home page section, not a real category. */
    public const LATEST = 'latest';

    protected static function booted(): void
    {
        static::addGlobalScope('real', fn (Builder $q) => $q->whereNull('categories.kind'));

        static::saving(function (self $m) {
            if (blank($m->slug)) {
                $base = Str::slug($m->name) ?: 'item';
                $slug = $base;
                $i = 2;
                while (static::withoutGlobalScopes()->where('slug', $slug)->whereKeyNot($m->getKey())->exists()) {
                    $slug = $base.'-'.$i++;
                }
                $m->slug = $slug;
            }
        });
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function isLatestRow(): bool
    {
        return $this->kind === self::LATEST;
    }

    public static function latestShownOnHome(): bool
    {
        return static::withoutGlobalScope('real')->where('kind', self::LATEST)->where('show_on_home', true)->exists();
    }

    /** Categories with their own product section on the shop's home page. */
    public function scopeForHome(Builder $q): Builder
    {
        return $q->active()->where('show_on_home', true)
            ->whereHas('products', fn ($p) => $p->active())
            ->orderBy('sort_order')->orderBy('id');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }
}
