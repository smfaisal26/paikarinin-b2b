<?php

namespace App\Filament\Support;

use App\Models\Category;
use App\Models\Product;
use App\Services\Ai\ProductSeoWriter;
use App\Support\Seo;
use App\Support\Uploads;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * "SEO (গুগল সার্চ)" block on the admin and vendor product forms: Google preview, title,
 * description, keywords, share image, a health checklist, and auto / AI fill buttons.
 * Blank fields fall back to defaults at render time (App\Support\Seo), so SEO is never empty.
 */
class SeoSection
{
    public static function make(bool $admin): Section
    {
        return Section::make('SEO (গুগল সার্চ)')->columnSpan(2)->collapsible()
            ->description('খালি রাখলে পণ্যের নাম, ক্যাটাগরি আর বিবরণ থেকে অটো SEO হবে (ধূসর লেখাটা)। নিজে লিখলে বা "AI দিয়ে SEO" চাপলে সেটাই গুগলে দেখাবে।')
            ->schema([
                TextEntry::make('seo_preview')->label('গুগলে যেমন দেখাবে')
                    ->state(fn (Get $get, ?Product $record) => self::preview($get, $record)),
                TextInput::make('meta_title')->label('SEO টাইটেল')->maxLength(255)->live(onBlur: true)
                    ->placeholder(fn (Get $get) => Seo::defaultProductTitle($get('name'), self::category($get)))
                    ->helperText(fn (?string $state) => mb_strlen((string) $state).' / '.Seo::TITLE_MAX.' অক্ষর (খালি = অটো)')
                    ->hintActions([self::autoFillAction(), self::aiAction($admin)]),
                Textarea::make('meta_description')->label('SEO ডেসক্রিপশন')->rows(3)->maxLength(500)->live(onBlur: true)
                    ->placeholder(fn (Get $get) => Seo::defaultProductDescription($get('name'), $get('short_description'), $get('description')))
                    ->helperText(fn (?string $state) => mb_strlen((string) $state).' / '.Seo::DESCRIPTION_MAX.' অক্ষর (খালি = অটো)'),
                TagsInput::make('meta_keywords')->label('কীওয়ার্ড')->separator(',')->reorderable()
                    ->placeholder('শব্দ লিখে Enter চাপুন')
                    ->helperText(fn (Get $get) => 'খালি = '.Seo::defaultKeywords($get('name'), self::category($get))),
                FileUpload::make('og_image')->label('শেয়ার ছবি (ফেসবুক/গুগল, ঐচ্ছিক)')->image()
                    ->acceptedFileTypes(Uploads::IMAGE_TYPES)->disk('public')->directory('products/seo')->maxSize(4096)
                    ->helperText('খালি = প্রধান ছবি। ভালো মাপ 1200×630।'),
                Toggle::make('noindex')->label('গুগলে দেখাবে না (noindex)')->visible($admin)
                    ->helperText('চালু করলে পণ্যটা ওয়েবসাইটে থাকবে, কিন্তু গুগল সার্চে আর সাইটম্যাপে আসবে না।'),
                TextEntry::make('seo_check')->label('SEO চেকলিস্ট')
                    ->state(fn (Get $get) => self::checklist($get)),
            ]);
    }

    private static function category(Get $get): ?string
    {
        return $get('category_id') ? Category::find($get('category_id'))?->name : null;
    }

    private static function preview(Get $get, ?Product $record): HtmlString
    {
        $title = filled($get('meta_title')) ? $get('meta_title') : Seo::defaultProductTitle($get('name'), self::category($get));
        $desc = filled($get('meta_description')) ? Seo::plain($get('meta_description'), 300)
            : Seo::defaultProductDescription($get('name'), $get('short_description'), $get('description'));
        $slug = $get('slug') ?: $record?->slug ?: Str::slug((string) $get('name')) ?: '…';
        $url = rtrim(route('products.index'), '/').'/'.$slug;

        return new HtmlString(
            '<div style="max-width:600px;font-family:Arial,sans-serif;line-height:1.4">'
            .'<div style="font-size:12px;color:#4d5156">'.e(urldecode($url)).'</div>'
            .'<div style="font-size:18px;color:#1a0dab">'.e(Str::limit($title, Seo::TITLE_MAX + 5, '…')).'</div>'
            .'<div style="font-size:13px;color:#4d5156">'.e(Str::limit($desc, Seo::DESCRIPTION_MAX, '…')).'</div>'
            .'</div>'
        );
    }

    private static function checklist(Get $get): HtmlString
    {
        $rows = Seo::checklist([
            'name' => $get('name'), 'category' => self::category($get), 'category_id' => $get('category_id'),
            'meta_title' => $get('meta_title'), 'meta_description' => $get('meta_description'),
            'short_description' => $get('short_description'), 'description' => $get('description'), 'image' => $get('image'),
        ]);
        $ok = count(array_filter($rows, fn ($r) => $r[0]));
        $html = '<div style="font-weight:600;margin-bottom:4px">স্কোর: '.$ok.'/'.count($rows).'</div><ul style="margin:0;padding:0;list-style:none">';
        foreach ($rows as [$pass, $text]) {
            $html .= '<li>'.($pass ? '✅' : '⚠️').' '.e($text).'</li>';
        }

        return new HtmlString($html.'</ul>');
    }

    /** Fills the boxes with the automatic values, ready to edit. */
    private static function autoFillAction(): Action
    {
        return Action::make('seoAutoFill')->label('অটো পূরণ')->icon(Heroicon::OutlinedBolt)->color('gray')
            ->action(function (Get $get, Set $set) {
                if (blank($get('name'))) {
                    Notification::make()->title('আগে পণ্যের নাম লিখুন')->warning()->send();

                    return;
                }
                $category = self::category($get);
                $set('meta_title', Seo::defaultProductTitle($get('name'), $category));
                $set('meta_description', Seo::defaultProductDescription($get('name'), $get('short_description'), $get('description')));
                $set('meta_keywords', Seo::defaultKeywordList($get('name'), $category));
            });
    }

    private static function aiAction(bool $admin): Action
    {
        return Action::make('seoAi')->label('AI দিয়ে SEO')->icon(Heroicon::OutlinedSparkles)->color('primary')
            ->visible(fn () => app(ProductSeoWriter::class)->isEnabled())
            ->requiresConfirmation(fn (Get $get) => filled($get('meta_title')) || filled($get('meta_description')))
            ->modalHeading('SEO নতুন করে লিখবো?')
            ->modalDescription('এখন SEO ঘরগুলোতে যা আছে তার জায়গায় AI-এর লেখা বসবে। সেভ করার আগে বদলাতে পারবেন।')
            ->modalSubmitActionLabel('হ্যাঁ, লিখুন')
            ->action(function (Get $get, Set $set, ?Product $record) use ($admin) {
                $name = trim((string) $get('name'));
                if ($name === '') {
                    Notification::make()->title('আগে পণ্যের নাম লিখুন')->warning()->send();

                    return;
                }
                $key = 'ai-seo:'.auth()->id();
                if (RateLimiter::tooManyAttempts($key, 30)) {
                    Notification::make()->title('এক ঘণ্টায় অনেকবার চাওয়া হয়েছে, একটু পরে চেষ্টা করুন')->warning()->send();

                    return;
                }
                RateLimiter::hit($key, 3600);

                try {
                    $seo = app(ProductSeoWriter::class)->write($name, self::category($get), $get('short_description'), $get('description'));
                } catch (\RuntimeException $e) {
                    Notification::make()->title('SEO লেখা যায়নি')->body($e->getMessage())->danger()->send();

                    return;
                }
                $set('meta_title', $seo['meta_title']);
                $set('meta_description', $seo['meta_description']);
                $set('meta_keywords', $seo['keywords']);

                // English link (URL) only for a new product or a blank slug: changing a live link breaks old shares.
                if ($admin && blank($get('slug')) && $record === null && $seo['slug'] !== '') {
                    $set('slug', self::uniqueSlug($seo['slug']));
                }
                Notification::make()->title('SEO লেখা হয়েছে ✔')->body('একবার দেখে নিন, তারপর সেভ করুন।')->success()->send();
            });
    }

    private static function uniqueSlug(string $base): string
    {
        $slug = $base;
        $i = 2;
        while (Product::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }
}
