<?php

namespace App\Filament\Support;

use App\Models\Category;
use App\Services\Ai\ProductDescriptionWriter;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\RateLimiter;

/** "AI দিয়ে লিখুন" button on the detailed-description field (admin and vendor product forms). */
class AiDescriptionAction
{
    public static function make(): Action
    {
        return Action::make('aiDescription')->label('AI দিয়ে লিখুন')->icon(Heroicon::OutlinedSparkles)->color('primary')
            ->visible(fn () => app(ProductDescriptionWriter::class)->isEnabled())
            ->requiresConfirmation(fn (Get $get) => filled($get('description')))
            ->modalHeading('বিস্তারিত বিবরণ নতুন করে লিখবো?')
            ->modalDescription('এখন বিস্তারিত ঘরে যা লেখা আছে তার জায়গায় AI-এর লেখা বসবে। সেভ করার আগে আপনি চাইলে বদলাতে পারবেন।')
            ->modalSubmitActionLabel('হ্যাঁ, লিখুন')
            ->action(function (Get $get, Set $set) {
                $name = trim((string) $get('name'));
                $short = trim((string) $get('short_description'));
                if ($name === '' || $short === '') {
                    Notification::make()->title('আগে পণ্যের নাম আর সংক্ষিপ্ত বিবরণ লিখুন')->warning()->send();

                    return;
                }
                $key = 'ai-description:'.auth()->id();
                if (RateLimiter::tooManyAttempts($key, 30)) {
                    Notification::make()->title('এক ঘণ্টায় অনেকবার চাওয়া হয়েছে, একটু পরে চেষ্টা করুন')->warning()->send();

                    return;
                }
                RateLimiter::hit($key, 3600);

                $category = $get('category_id') ? Category::find($get('category_id'))?->name : null;
                try {
                    $text = app(ProductDescriptionWriter::class)->write($name, $category, $short);
                } catch (\RuntimeException $e) {
                    Notification::make()->title('লেখা যায়নি')->body($e->getMessage())->danger()->send();

                    return;
                }
                $set('description', $text);
                Notification::make()->title('বিবরণ লেখা হয়েছে ✔')->body('একবার পড়ে দেখুন, দরকার হলে ঠিক করে সেভ করুন।')->success()->send();
            });
    }
}
