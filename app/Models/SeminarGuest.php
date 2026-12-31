<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Someone who filled in the public seminar registration form. One row per mobile number. */
class SeminarGuest extends Model
{
    protected $fillable = ['name', 'phone', 'whatsapp', 'address', 'occupation'];

    /** Bangla digits, spaces, dashes and the 88 prefix removed: 01XXXXXXXXX. */
    public static function cleanPhone(string $phone): string
    {
        $phone = str_replace(['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'], range(0, 9), $phone);

        return preg_replace('/^(\+?88)(?=01)/', '', preg_replace('/[\s\-()]+/u', '', $phone));
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(SeminarAttendance::class);
    }

    public function whatsappUrl(): string
    {
        return 'https://wa.me/88'.$this->whatsapp;
    }
}
