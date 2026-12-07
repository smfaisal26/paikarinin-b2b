<?php

namespace App\Filament\Concerns;

/** Course screens: admins, and staff given the "courses.manage" permission. */
trait ManagesCourses
{
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasPermission('courses.manage');
    }
}
