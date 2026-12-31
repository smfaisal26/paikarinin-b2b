<?php

namespace App\Support;

/** Staff permissions an admin can grant. Admins always have all of them. */
class Permissions
{
    public const ALL = [
        'vendors.manage' => 'ভেন্ডর তৈরি ও এডিট',
        'products.approve' => 'ভেন্ডরের পণ্য অনুমোদন',
        'orders.courier' => 'কুরিয়ার বুকিং (Steadfast)',
        'orders.delete' => 'অর্ডার ডিলিট',
        'vendors.finance' => 'ভেন্ডরের হিসাব ও পেমেন্ট',
        'vendors.pickup' => 'ভেন্ডর পিকআপ ও ওয়্যারহাউজ',
        'courses.manage' => 'কোর্স, শিক্ষার্থী ও ভর্তি পরিচালনা',
        'blog.manage' => 'ব্লগ পোস্ট লেখা ও এডিট',
        'expenses.manage' => 'খরচ (এক্সপেন্স) লেখা ও এডিট',
        'sms.manage' => 'কাস্টমারদের SMS পাঠানো',
        'reports.view' => 'লাভ, ক্রয়মূল্য ও বিজনেস রিপোর্ট দেখা',
    ];

    public static function keys(): array
    {
        return array_keys(self::ALL);
    }
}
