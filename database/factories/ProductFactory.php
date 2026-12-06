<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ProductFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->words(3, true);

        return [
            'name' => ucfirst($name),
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'sku' => strtoupper(Str::random(8)),
            'unit' => 'pcs',
            'base_price' => 100,
            'moq' => 1,
            'order_step' => 1,
            'stock_qty' => 1000,
            'track_stock' => true,
            'is_active' => true,
        ];
    }
}
