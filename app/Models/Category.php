<?php

namespace App\Models;

use App\Models\Concerns\LogsBackofficeChanges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Category extends Model
{
    use HasFactory, LogsBackofficeChanges;

    protected $fillable = ['parent_id', 'name', 'slug', 'image', 'sort_order', 'is_active', 'show_on_home'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'show_on_home' => 'boolean'];
    }

    protected static function booted(): void
    {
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

    /** Newest visible product with a photo: stands in when the category has no picture of its own. */
    public function photoProduct(): HasOne
    {
        return $this->hasOne(Product::class)
            ->ofMany(['id' => 'max'], fn (Builder $q) => $q->active()->whereNotNull('products.image')->where('products.image', '!=', ''));
    }

    public function imageUrl(): ?string
    {
        return $this->image ? Storage::disk('public')->url($this->image) : $this->photoProduct?->imageUrl();
    }

    /** Tiles on the shop's home page: top-level categories the admin has switched on. */
    public function scopeForHome(Builder $q): Builder
    {
        return $q->active()->where('show_on_home', true)->whereNull('parent_id')->orderBy('sort_order')->orderBy('id');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }
}
