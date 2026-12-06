<?php

namespace App\Models;

use App\Models\Concerns\LogsBackofficeChanges;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerGroup extends Model
{
    use HasFactory, LogsBackofficeChanges;

    protected $fillable = ['name', 'slug', 'description', 'discount_percent', 'is_default', 'is_active'];

    protected function casts(): array
    {
        return [
            'discount_percent' => 'decimal:2',
            'is_default' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Only one default group at a time.
        static::saved(function (CustomerGroup $group) {
            if ($group->is_default) {
                static::whereKeyNot($group->getKey())->where('is_default', true)->update(['is_default' => false]);
            }
        });
    }

    public static function default(): ?self
    {
        return static::where('is_default', true)->first();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}
