<?php

namespace App\Filament\Concerns;

use Illuminate\Database\Eloquent\Model;

/** Staff can view/create/edit, only admins can delete. */
trait StaffCannotDelete
{
    public static function canDelete(Model $record): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }

    public static function canDeleteAny(): bool
    {
        return (bool) auth()->user()?->isAdmin();
    }
}
