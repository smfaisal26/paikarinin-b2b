<?php

namespace App\Support;

class Phone
{
    /** Bangladeshi mobile in local form 01XXXXXXXXX, or null if it isn't one. */
    public static function local(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (str_starts_with($digits, '880')) {
            $digits = substr($digits, 2);
        }

        return preg_match('/^01[3-9]\d{8}$/', $digits) ? $digits : null;
    }
}
