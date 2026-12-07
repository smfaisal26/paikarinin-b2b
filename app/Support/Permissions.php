<?php

namespace App\Support;

/** Staff permissions an admin can grant. Admins always have all of them. */
class Permissions
{
    public const ALL = [
        'vendors.manage' => 'ভেন্ডর তৈরি ও এডিট',
        'products.approve' => 'ভেন্ডরের পণ্য অনুমোদন',
        'orders.courier' => 'কুরিয়ার বুকিং (Steadfast)',
        'vendors.finance' => 'ভেন্ডরের হিসাব ও পেমেন্ট',
    ];

    public static function keys(): array
    {
        return array_keys(self::ALL);
    }
}
