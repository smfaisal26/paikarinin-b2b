<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One monthly payout of the club fund. */
class ClubDistribution extends Model
{
    protected $fillable = ['month', 'total', 'share', 'members_count', 'created_by'];

    protected function casts(): array
    {
        return ['total' => 'decimal:2', 'share' => 'decimal:2', 'members_count' => 'integer'];
    }
}
