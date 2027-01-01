<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Money in (+) and out (-) of the club fund. The balance is the sum of all rows. */
class ClubFundEntry extends Model
{
    protected $fillable = ['type', 'amount', 'course_enrollment_id', 'club_distribution_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
