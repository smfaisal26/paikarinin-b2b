<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Category;
use App\Models\CustomerGroup;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $retail = CustomerGroup::create(['name' => 'সাধারণ পাইকার', 'slug' => 'regular', 'discount_percent' => 0, 'is_default' => true]);
        $silver = CustomerGroup::create(['name' => 'সিলভার', 'slug' => 'silver', 'discount_percent' => 3]);
        $gold = CustomerGroup::create(['name' => 'গোল্ড', 'slug' => 'gold', 'discount_percent' => 5]);

        User::create([
            'name' => 'Admin', 'email' => env('SEED_ADMIN_EMAIL', 'admin@paikarinin.com'),
            'password' => env('SEED_ADMIN_PASSWORD', 'ChangeMe@123'),
            'role' => Role::Admin, 'email_verified_at' => now(), 'is_active' => true,
        ]);

        if (! app()->isProduction()) {
            User::create([
                'name' => 'Demo Staff', 'email' => 'staff@paikarinin.test', 'password' => 'password',
                'role' => Role::Staff, 'email_verified_at' => now(),
            ]);
            User::create([
                'name' => 'Demo Customer', 'email' => 'customer@paikarinin.test', 'password' => 'password',
                'role' => Role::Customer, 'email_verified_at' => now(), 'customer_group_id' => $silver->id,
                'business_name' => 'রহিম স্টোর', 'phone' => '01700000000', 'credit_limit' => 50000,
            ]);

            $cats = collect(['কসমেটিকস', 'গৃহস্থালি', 'ইলেকট্রনিক্স', 'কাপড়'])->map(fn ($n, $i) => Category::create([
                'name' => $n, 'slug' => 'cat-'.($i + 1), 'sort_order' => $i,
            ]));

            foreach (range(1, 12) as $i) {
                $p = Product::create([
                    'category_id' => $cats[$i % 4]->id,
                    'name' => "ডেমো পণ্য {$i}",
                    'slug' => 'demo-product-'.$i,
                    'sku' => 'PK-'.str_pad((string) $i, 4, '0', STR_PAD_LEFT),
                    'short_description' => 'পাইকারি দামে সেরা মানের পণ্য।',
                    'unit' => $i % 3 === 0 ? 'ডজন' : 'পিস',
                    'base_price' => 100 + $i * 10,
                    'mrp' => 150 + $i * 15,
                    'moq' => $i % 2 ? 10 : 5,
                    'stock_qty' => 500,
                    'is_featured' => $i <= 4,
                ]);
                $p->priceTiers()->createMany([
                    ['min_qty' => 50, 'price' => 95 + $i * 10],
                    ['min_qty' => 100, 'price' => 90 + $i * 10],
                ]);
                $p->groupPrices()->create(['customer_group_id' => $gold->id, 'price' => 92 + $i * 10]);
            }
        }
    }
}
