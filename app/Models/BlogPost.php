<?php

namespace App\Models;

use App\Support\Seo;
use Filament\Forms\Components\RichEditor\RichContentRenderer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Blog article (guides like "where to find wholesale goods") for Google ranking.
 * Visible when status is "published" and published_at has come (a future date = scheduled).
 */
class BlogPost extends Model
{
    use HasFactory;

    public const STATUSES = ['draft' => 'ড্রাফট', 'published' => 'পাবলিশড'];

    protected $fillable = [
        'blog_category_id', 'author_id', 'title', 'slug', 'excerpt', 'content', 'cover_image', 'tags',
        'status', 'published_at', 'is_featured', 'meta_title', 'meta_description', 'meta_keywords', 'og_image', 'noindex',
    ];

    protected function casts(): array
    {
        return ['tags' => 'array', 'published_at' => 'datetime', 'is_featured' => 'boolean', 'noindex' => 'boolean', 'views' => 'integer'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $m) {
            $m->slug = self::uniqueSlug(static::class, $m->slug ?: $m->title, $m->getKey(), 'post');
            if ($m->status === 'published' && ! $m->published_at) {
                $m->published_at = now();
            }
        });
        // New or changed posts show up in sitemap.xml right away.
        static::saved(fn () => Cache::forget('sitemap.xml'));
        static::deleted(fn () => Cache::forget('sitemap.xml'));
    }

    /** URL-safe, unique slug. Bengali text is transliterated; admins can type an English one. */
    public static function uniqueSlug(string $model, ?string $text, $ignoreId, string $fallback): string
    {
        $base = Str::limit(Str::slug((string) $text), 80, '') ?: $fallback;
        $base = trim($base, '-') ?: $fallback;
        $slug = $base;
        $i = 2;
        while ($model::query()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class, 'blog_category_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('blog_posts.status', 'published')->whereNotNull('blog_posts.published_at')->where('blog_posts.published_at', '<=', now());
    }

    public function isPublished(): bool
    {
        return $this->status === 'published' && $this->published_at && $this->published_at->lte(now());
    }

    public function coverUrl(): ?string
    {
        return $this->cover_image ? Storage::disk('public')->url($this->cover_image) : null;
    }

    /** Article body as safe HTML (rich editor output, sanitized). */
    public function contentHtml(): string
    {
        return RichContentRenderer::make((string) $this->content)
            ->fileAttachmentsDisk('public')->fileAttachmentsVisibility('public')->toHtml();
    }

    /** Plain text of editor HTML, keeping a space between paragraphs, headings and list items. */
    public static function textOf(?string $html): string
    {
        return strip_tags(preg_replace('/<(\/?(p|h[1-6]|li|ul|ol|blockquote|div|td|th|tr)\b[^>]*|br\s*\/?)>/i', ' $0', (string) $html));
    }

    public function summary(int $limit = 160): string
    {
        return Seo::plain($this->excerpt ?: self::textOf($this->content), $limit);
    }

    public function readingMinutes(): int
    {
        $words = count(preg_split('/\s+/u', trim(self::textOf($this->content)), -1, PREG_SPLIT_NO_EMPTY));

        return max(1, (int) ceil($words / 200));
    }

    public function seoTitle(): string
    {
        return filled($this->meta_title) ? trim($this->meta_title) : Seo::defaultPostTitle($this->title);
    }

    public function seoDescription(): string
    {
        return filled($this->meta_description) ? Seo::plain($this->meta_description, 300) : $this->summary();
    }

    public function seoKeywords(): ?string
    {
        return filled($this->meta_keywords) ? $this->meta_keywords : (implode(', ', (array) $this->tags) ?: null);
    }
}
