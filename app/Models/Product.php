<?php

namespace App\Models;

use App\Models\Concerns\LogsBackofficeChanges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class Product extends Model
{
    use HasFactory, LogsBackofficeChanges, SoftDeletes;

    protected $fillable = [
        'category_id', 'name', 'slug', 'sku', 'short_description', 'description', 'unit',
        'base_price', 'mrp', 'moq', 'order_step', 'stock_qty', 'track_stock', 'image', 'gallery',
        'is_active', 'is_featured',
    ];

    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'mrp' => 'decimal:2',
            'moq' => 'integer',
            'order_step' => 'integer',
            'stock_qty' => 'integer',
            'track_stock' => 'boolean',
            'gallery' => 'array',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
        ];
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

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function groupPrices(): HasMany
    {
        return $this->hasMany(ProductGroupPrice::class);
    }

    public function priceTiers(): HasMany
    {
        return $this->hasMany(ProductPriceTier::class)->orderBy('min_qty');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function scopeSearch(Builder $q, ?string $term): Builder
    {
        if (blank($term)) {
            return $q;
        }

        return $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")->orWhere('sku', 'like', "%{$term}%"));
    }

    public function inStock(): bool
    {
        return ! $this->track_stock || $this->stock_qty > 0;
    }

    public function imageUrl(): ?string
    {
        return $this->image ? Storage::disk('public')->url($this->image) : null;
    }

    /** Main image first, then gallery; only files that exist on the public disk. */
    public function imagePaths(): array
    {
        return collect([$this->image, ...((array) $this->gallery)])
            ->filter(fn ($p) => is_string($p) && $p !== '')
            ->unique()
            ->filter(fn ($p) => Storage::disk('public')->exists($p))
            ->values()->all();
    }

    public function imageUrls(): array
    {
        return array_map(fn ($p) => Storage::disk('public')->url($p), $this->imagePaths());
    }
}
