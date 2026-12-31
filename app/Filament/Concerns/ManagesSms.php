<?php

namespace App\Filament\Concerns;

/** SMS screens: admins, and staff given the "sms.manage" permission. */
trait ManagesSms
{
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('sms.manage');
    }
}
