<?php

namespace App\Models\Concerns;

use App\Support\Activity;

/**
 * Logs create/update/delete done by staff or admin, with changed fields,
 * so the owner can see who changed prices, stock, customers, etc.
 */
trait LogsBackofficeChanges
{
    protected static function bootLogsBackofficeChanges(): void
    {
        $label = fn ($m) => class_basename($m).' "'.($m->name ?? $m->order_number ?? $m->getKey()).'"';
        $shouldLog = fn () => (bool) (auth()->user()?->isBackoffice() || auth()->user()?->isVendor());

        static::created(function ($m) use ($label, $shouldLog) {
            if ($shouldLog()) {
                Activity::log(strtolower(class_basename($m)).'.created', $label($m).' তৈরি', $m);
            }
        });

        static::updated(function ($m) use ($label, $shouldLog) {
            if (! $shouldLog()) {
                return;
            }
            $changes = collect($m->getChanges())->except(['updated_at', 'password', 'remember_token', 'last_login_at']);
            if ($changes->isEmpty()) {
                return;
            }
            $old = collect($m->getOriginal())->only($changes->keys());
            Activity::log(strtolower(class_basename($m)).'.updated', $label($m).' আপডেট: '.$changes->keys()->implode(', '), $m, [
                'old' => $old->all(), 'new' => $changes->all(),
            ]);
        });

        static::deleted(function ($m) use ($label, $shouldLog) {
            if ($shouldLog()) {
                Activity::log(strtolower(class_basename($m)).'.deleted', $label($m).' ডিলিট', $m);
            }
        });
    }
}
