<?php

namespace App\Filament\Support;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Services\Ai\BlogSeoWriter;
use App\Support\Seo;
use App\Support\Uploads;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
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

/** "SEO (গুগল সার্চ)" block on the blog post form; blank fields fall back to the title/summary. */
class BlogSeoSection
{
    public static function make(): Section
    {
        return Section::make('SEO (গুগল সার্চ)')->columnSpan(2)->collapsible()
            ->description('খালি রাখলে শিরোনাম আর সারসংক্ষেপ থেকে অটো SEO হবে। নিজে লিখলে বা "AI দিয়ে SEO" চাপলে সেটাই গুগলে দেখাবে।')
            ->schema([
                TextEntry::make('seo_preview')->label('গুগলে যেমন দেখাবে')
                    ->state(fn (Get $get, ?BlogPost $record) => self::preview($get, $record)),
                TextInput::make('meta_title')->label('SEO টাইটেল')->maxLength(255)->live(onBlur: true)
                    ->placeholder(fn (Get $get) => Seo::defaultPostTitle($get('title')))
                    ->helperText(fn (?string $state) => mb_strlen((string) $state).' / '.Seo::TITLE_MAX.' অক্ষর (খালি = অটো)')
                    ->hintActions([self::autoFillAction(), self::aiAction()]),
                Textarea::make('meta_description')->label('SEO ডেসক্রিপশন')->rows(3)->maxLength(500)->live(onBlur: true)
                    ->placeholder(fn (Get $get) => self::autoDescription($get))
                    ->helperText(fn (?string $state) => mb_strlen((string) $state).' / '.Seo::DESCRIPTION_MAX.' অক্ষর (খালি = অটো)'),
                TagsInput::make('meta_keywords')->label('কীওয়ার্ড')->separator(',')->reorderable()
                    ->placeholder('শব্দ লিখে Enter চাপুন')->helperText('খালি = ট্যাগগুলো'),
                FileUpload::make('og_image')->label('শেয়ার ছবি (ফেসবুক/গুগল, ঐচ্ছিক)')->image()
                    ->acceptedFileTypes(Uploads::IMAGE_TYPES)->disk('public')->directory('blog/seo')->maxSize(4096)
                    ->helperText('খালি = কভার ছবি। ভালো মাপ 1200×630।'),
                Toggle::make('noindex')->label('গুগলে দেখাবে না (noindex)')
                    ->helperText('চালু করলে পোস্টটা সাইটে থাকবে, কিন্তু গুগল সার্চে আর সাইটম্যাপে আসবে না।'),
                TextEntry::make('seo_check')->label('SEO চেকলিস্ট')->state(fn (Get $get) => self::checklist($get)),
            ]);
    }

    private static function category(Get $get): ?string
    {
        return $get('blog_category_id') ? BlogCategory::find($get('blog_category_id'))?->name : null;
    }

    /** The editor keeps its state as a document array while typing; turn it into HTML. */
    private static function html(mixed $content): string
    {
        if (is_array($content)) {
            return RichContentRenderer::make($content)->toHtml();
        }

        return (string) $content;
    }

    private static function autoDescription(Get $get): string
    {
        return Seo::plain($get('excerpt') ?: BlogPost::textOf(self::html($get('content'))));
    }

    private static function preview(Get $get, ?BlogPost $record): HtmlString
    {
        $title = filled($get('meta_title')) ? $get('meta_title') : Seo::defaultPostTitle($get('title'));
        $desc = filled($get('meta_description')) ? Seo::plain($get('meta_description'), 300) : self::autoDescription($get);
        $slug = $get('slug') ?: $record?->slug ?: Str::slug((string) $get('title')) ?: '…';
        $url = rtrim(route('blog.index'), '/').'/'.$slug;

        return new HtmlString(
            '<div style="max-width:600px;font-family:Arial,sans-serif;line-height:1.4">'
            .'<div style="font-size:12px;color:#4d5156">'.e(urldecode($url)).'</div>'
            .'<div style="font-size:18px;color:#1a0dab">'.e(Str::limit($title, Seo::TITLE_MAX + 5, '…')).'</div>'
            .'<div style="font-size:13px;color:#4d5156">'.e(Str::limit($desc, Seo::DESCRIPTION_MAX, '…')).'</div>'
            .'</div>'
        );
    }

    /** @return array<int, array{0: bool, 1: string}> */
    public static function rows(array $s): array
    {
        $title = filled($s['meta_title'] ?? null) ? (string) $s['meta_title'] : Seo::defaultPostTitle($s['title'] ?? '');
        $desc = filled($s['meta_description'] ?? null) ? (string) $s['meta_description'] : Seo::plain(($s['excerpt'] ?? null) ?: BlogPost::textOf($s['content'] ?? ''));
        $tLen = mb_strlen($title);
        $dLen = mb_strlen($desc);
        $html = (string) ($s['content'] ?? '');
        $words = count(preg_split('/\s+/u', trim(BlogPost::textOf($html)), -1, PREG_SPLIT_NO_EMPTY));
        $headings = preg_match_all('/<h[23][\s>]/i', $html);

        return [
            [$tLen >= 20 && $tLen <= 70, "টাইটেল {$tLen} অক্ষর (ভালো: ২০-৬০)"],
            [$dLen >= 70 && $dLen <= 170, "ডেসক্রিপশন {$dLen} অক্ষর (ভালো: ৭০-১৬০)"],
            [$words >= 300, "লেখা {$words} শব্দ (ভালো: ৩০০+)"],
            [$headings >= 2, "উপ-শিরোনাম (H2/H3) {$headings}টি (ভালো: ২+)"],
            [filled($s['cover_image'] ?? null), 'কভার ছবি দেওয়া আছে'],
            [filled($s['blog_category_id'] ?? null), 'ক্যাটাগরি বাছাই করা আছে'],
        ];
    }

    private static function checklist(Get $get): HtmlString
    {
        $content = $get('content');
        $rows = self::rows([
            'title' => $get('title'), 'meta_title' => $get('meta_title'), 'meta_description' => $get('meta_description'),
            'excerpt' => $get('excerpt'), 'content' => self::html($content), 'cover_image' => $get('cover_image'),
            'blog_category_id' => $get('blog_category_id'),
        ]);
        $ok = count(array_filter($rows, fn ($r) => $r[0]));
        $html = '<div style="font-weight:600;margin-bottom:4px">স্কোর: '.$ok.'/'.count($rows).'</div><ul style="margin:0;padding:0;list-style:none">';
        foreach ($rows as [$pass, $text]) {
            $html .= '<li>'.($pass ? '✅' : '⚠️').' '.e($text).'</li>';
        }

        return new HtmlString($html.'</ul>');
    }

    private static function autoFillAction(): Action
    {
        return Action::make('seoAutoFill')->label('অটো পূরণ')->icon(Heroicon::OutlinedBolt)->color('gray')
            ->action(function (Get $get, Set $set) {
                if (blank($get('title'))) {
                    Notification::make()->title('আগে শিরোনাম লিখুন')->warning()->send();

                    return;
                }
                $set('meta_title', Seo::defaultPostTitle($get('title')));
                $set('meta_description', self::autoDescription($get));
                $set('meta_keywords', array_values((array) $get('tags')));
            });
    }

    private static function aiAction(): Action
    {
        return Action::make('seoAi')->label('AI দিয়ে SEO')->icon(Heroicon::OutlinedSparkles)->color('primary')
            ->visible(fn () => app(BlogSeoWriter::class)->isEnabled())
            ->requiresConfirmation(fn (Get $get) => filled($get('meta_title')) || filled($get('meta_description')))
            ->modalHeading('SEO নতুন করে লিখবো?')
            ->modalDescription('এখন SEO ঘরগুলোতে যা আছে তার জায়গায় AI-এর লেখা বসবে। সেভ করার আগে বদলাতে পারবেন।')
            ->modalSubmitActionLabel('হ্যাঁ, লিখুন')
            ->action(function (Get $get, Set $set, ?BlogPost $record) {
                $title = trim((string) $get('title'));
                if ($title === '') {
                    Notification::make()->title('আগে শিরোনাম লিখুন')->warning()->send();

                    return;
                }
                $key = 'ai-seo:'.auth()->id();
                if (RateLimiter::tooManyAttempts($key, 30)) {
                    Notification::make()->title('এক ঘণ্টায় অনেকবার চাওয়া হয়েছে, একটু পরে চেষ্টা করুন')->warning()->send();

                    return;
                }
                RateLimiter::hit($key, 3600);

                $content = $get('content');
                try {
                    $seo = app(BlogSeoWriter::class)->writePost($title, self::category($get), $get('excerpt'), self::html($content));
                } catch (\RuntimeException $e) {
                    Notification::make()->title('SEO লেখা যায়নি')->body($e->getMessage())->danger()->send();

                    return;
                }
                $set('meta_title', $seo['meta_title']);
                $set('meta_description', $seo['meta_description']);
                $set('meta_keywords', $seo['keywords']);
                if (blank($get('slug')) && ($record === null || ! $record->isPublished()) && $seo['slug'] !== '') {
                    $set('slug', BlogPost::uniqueSlug(BlogPost::class, $seo['slug'], $record?->getKey(), 'post'));
                }
                Notification::make()->title('SEO লেখা হয়েছে ✔')->body('একবার দেখে নিন, তারপর সেভ করুন।')->success()->send();
            });
    }
}
