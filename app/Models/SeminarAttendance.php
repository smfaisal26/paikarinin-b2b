<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A guest who pressed "join" on /live for a seminar, with the time of the first press. */
class SeminarAttendance extends Model
{
    public $timestamps = false;

    protected $fillable = ['seminar_id', 'seminar_guest_id', 'joined_at'];

    protected function casts(): array
    {
        return ['joined_at' => 'datetime'];
    }

    public function seminar(): BelongsTo
    {
        return $this->belongsTo(Seminar::class);
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(SeminarGuest::class, 'seminar_guest_id');
    }
}
