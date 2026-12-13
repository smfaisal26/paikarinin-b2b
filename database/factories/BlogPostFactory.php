<?php

namespace Database\Factories;

use App\Models\BlogPost;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<BlogPost> */
class BlogPostFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => 'পাইকারি পণ্য কোথায় পাবেন '.$this->faker->unique()->numberBetween(1, 99999),
            'excerpt' => 'ঢাকার পাইকারি বাজার আর অনলাইনে পাইকারি পণ্য কেনার সহজ গাইড।',
            'content' => '<h2>শুরু</h2><p>প্রথমে বাজার চিনুন।</p><h2>শেষ</h2><p>অল্প অর্ডার দিয়ে শুরু করুন।</p>',
            'status' => 'published',
            'published_at' => now()->subDay(),
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => 'draft', 'published_at' => null]);
    }
}
