<?php

namespace App\Filament\Concerns;

/** Blog screens: admins, and staff given the "blog.manage" permission. */
trait ManagesBlog
{
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('blog.manage');
    }
}
