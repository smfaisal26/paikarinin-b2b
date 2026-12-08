<?php

namespace App\Services;

use App\Models\User;
use App\Support\Activity;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Customer-requested account deletion (Google Play requirement).
 * Personal details are erased and the account is closed for good. Orders, invoices,
 * payments and wallet/point history stay (accounting), but no longer point to a person.
 */
class AccountDeletionService
{
    public function delete(User $user, bool $byAdmin = false): void
    {
        DB::transaction(function () use ($user, $byAdmin) {
            $id = $user->id;
            $user->tokens()->delete();
            $user->forceFill([
                'name' => "মুছে ফেলা অ্যাকাউন্ট #{$id}",
                'email' => "deleted-{$id}-".Str::lower(Str::random(6)).'@deleted.invalid',
                'phone' => null,
                'business_name' => null,
                'address' => null,
                'city' => null,
                'password' => Str::random(40),
                'remember_token' => null,
                'is_active' => false,
                'account_deleted_at' => now(),
            ])->save();
            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $id)->delete();
            }

            Activity::log('account.deleted', $byAdmin ? "অ্যাডমিন কাস্টমার অ্যাকাউন্ট #{$id} মুছে দিয়েছেন (অর্ডার/হিসাব রাখা হয়েছে)" : "কাস্টমার অ্যাকাউন্ট #{$id} নিজে মুছে দিয়েছেন", $user);
        });
    }
}
