<?php

namespace App\Filament\Concerns;

/** Restrict a resource/page to admins; staff won't see it in the menu. */
trait AdminOnly
{
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }
}
