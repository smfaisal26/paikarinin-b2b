<?php

namespace App\Models;

use App\Models\Concerns\LogsBackofficeChanges;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

class Reward extends Model
{
    use HasFactory, LogsBackofficeChanges;

    protected $fillable = ['title', 'description', 'image', 'points_required', 'stock', 'is_active', 'sort_order'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'points_required' => 'integer', 'stock' => 'integer', 'sort_order' => 'integer'];
    }

    public function claims(): HasMany
    {
        return $this->hasMany(RewardClaim::class);
    }

    public function scopeAvailable(Builder $q): Builder
    {
        return $q->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('stock')->orWhere('stock', '>', 0))
            ->orderBy('sort_order')->orderBy('points_required');
    }

    public function inStock(): bool
    {
        return $this->stock === null || $this->stock > 0;
    }

    public function imageUrl(): ?string
    {
        return $this->image ? Storage::disk('public')->url($this->image) : null;
    }
}
