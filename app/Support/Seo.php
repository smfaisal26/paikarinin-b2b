<?php

namespace App\Support;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Search-engine tags for the shop: <title>, meta description, canonical, Open Graph and
 * schema.org JSON-LD. Products use their own SEO fields when filled, otherwise defaults
 * built from the name, category and description, so every product has SEO from day one.
 */
class Seo
{
    /** Google shows about this many characters; longer text is cut with "…". */
    public const TITLE_MAX = 60;

    public const DESCRIPTION_MAX = 160;

    public static function siteName(): string
    {
        return (string) Settings::get('site_name', 'Paikarinin.com');
    }

    /** Plain one-line text: no HTML, no markdown bullets, collapsed spaces, cut at a word. */
    public static function plain(?string $text, int $limit = self::DESCRIPTION_MAX): string
    {
        $text = strip_tags((string) $text);
        $text = preg_replace('/[•*#]+/u', ' ', $text);
        $text = trim(preg_replace('/\s+/u', ' ', $text));

        return Str::limit($text, $limit, '…', preserveWords: true);
    }

    /** Default title from the admin template (সাইট সেটিংস › SEO). */
    public static function defaultProductTitle(?string $name, ?string $category = null): string
    {
        $template = (string) (Settings::get('seo_product_title_template') ?: '{name} | {site}');
        $title = strtr($template, ['{name}' => trim((string) $name), '{category}' => trim((string) $category), '{site}' => self::siteName()]);

        return trim(preg_replace('/\s+/u', ' ', str_replace(['()', '| |', '- -'], ['', '|', '-'], $title)), ' |-');
    }

    public static function defaultProductDescription(?string $name, ?string $short = null, ?string $description = null): string
    {
        foreach ([$short, $description] as $text) {
            if (filled(self::plain($text))) {
                return self::plain($text);
            }
        }

        return self::plain(trim((string) $name).' পাইকারি দামে কিনুন '.self::siteName().' থেকে।');
    }

    /** @return array<int, string> */
    public static function defaultKeywordList(?string $name, ?string $category = null): array
    {
        $name = trim((string) $name);
        $category = trim((string) $category);

        return collect([$name, $name ? $name.' পাইকারি' : null, $category, $category ? $category.' পাইকারি' : null])
            ->filter()->unique()->values()->all();
    }

    public static function defaultKeywords(?string $name, ?string $category = null): string
    {
        return implode(', ', self::defaultKeywordList($name, $category));
    }

    /** Tags for the product page. */
    public static function product(Product $p): array
    {
        $url = route('products.show', $p);
        $images = $p->imageUrls();
        $image = $p->og_image && Storage::disk('public')->exists($p->og_image)
            ? Storage::disk('public')->url($p->og_image) : ($images[0] ?? null);

        $schema = [
            '@context' => 'https://schema.org',
            '@type' => 'Product',
            'name' => $p->name,
            'description' => self::plain($p->description ?: $p->short_description ?: $p->seoDescription(), 5000),
            'sku' => $p->sku,
            'url' => $url,
        ];
        if ($images) {
            $schema['image'] = $images;
        }
        if ($p->category) {
            $schema['category'] = $p->category->name;
        }
        if (Settings::get('seo_schema_mrp') && (float) $p->mrp > 0) {
            $schema['offers'] = [
                '@type' => 'Offer',
                'url' => $url,
                'price' => number_format((float) $p->mrp, 2, '.', ''),
                'priceCurrency' => 'BDT',
                'itemCondition' => 'https://schema.org/NewCondition',
                'availability' => $p->canOrder() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'seller' => ['@type' => 'Organization', 'name' => self::siteName()],
            ];
        }

        $crumbs = [['হোম', route('home')]];
        if ($p->category) {
            $crumbs[] = [$p->category->name, route('products.index', ['category' => $p->category->slug])];
        }
        $crumbs[] = [$p->name, $url];

        return [
            'title' => $p->seoTitle(),
            'description' => $p->seoDescription(),
            'keywords' => $p->seoKeywords(),
            'canonical' => $url,
            'image' => $image,
            'type' => 'product',
            'robots' => $p->noindex ? 'noindex, follow' : null,
            'schema' => [$schema, self::breadcrumbs($crumbs)],
        ];
    }

    public static function breadcrumbs(array $items): array
    {
        return [
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => collect($items)->values()->map(fn ($c, $i) => [
                '@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1],
            ])->all(),
        ];
    }

    /** Organization + site search box for the home page. */
    public static function home(): array
    {
        $org = ['@context' => 'https://schema.org', '@type' => 'Organization', 'name' => self::siteName(),
            'url' => route('home'), 'logo' => asset('images/icon-256.png')];
        if ($phone = Settings::get('site_phone')) {
            $org['telephone'] = $phone;
        }

        return [
            'title' => Settings::get('seo_home_title') ?: self::siteName(),
            'description' => Settings::get('seo_home_description'),
            'canonical' => route('home'),
            'schema' => [
                $org,
                ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => self::siteName(), 'url' => route('home'),
                    'potentialAction' => ['@type' => 'SearchAction',
                        'target' => ['@type' => 'EntryPoint', 'urlTemplate' => route('products.index').'?q={search_term_string}'],
                        'query-input' => 'required name=search_term_string']],
            ],
        ];
    }

    /** Product list / category page. Search results are kept out of Google (thin, endless pages). */
    public static function listing(?Category $category, int $page = 1): array
    {
        if (filled(request('q'))) {
            return ['robots' => 'noindex, follow', 'canonical' => null];
        }
        $params = array_filter(['category' => $category?->slug, 'page' => $page > 1 ? $page : null]);

        return [
            'description' => $category
                ? $category->name.' পাইকারি দামে কিনুন '.self::siteName().' থেকে। দোকানদার ও ব্যবসায়ীদের জন্য যত বেশি অর্ডার, দাম তত কম।'
                : null,
            'canonical' => route('products.index', $params),
        ];
    }

    public static function defaultPostTitle(?string $title): string
    {
        return trim((string) $title).' | '.self::siteName();
    }

    /** Blog list (/blog), optionally one category. Search results stay out of Google. */
    public static function blogIndex(?BlogCategory $category, int $page = 1): array
    {
        if (filled(request('q'))) {
            return ['robots' => 'noindex, follow', 'canonical' => null];
        }
        $params = array_filter(['category' => $category?->slug, 'page' => $page > 1 ? $page : null]);
        $crumbs = [['হোম', route('home')], ['ব্লগ', route('blog.index')]];
        if ($category) {
            $crumbs[] = [$category->name, route('blog.index', ['category' => $category->slug])];
        }

        return [
            'title' => $category
                ? $category->name.' | ব্লগ | '.self::siteName()
                : (Settings::get('seo_blog_title') ?: 'ব্লগ: পাইকারি ব্যবসার গাইড | '.self::siteName()),
            'description' => $category?->description ?: Settings::get('seo_blog_description'),
            'canonical' => route('blog.index', $params),
            'schema' => [self::breadcrumbs($crumbs)],
        ];
    }

    /** Tags for one article: Article (BlogPosting) + breadcrumbs. */
    public static function blogPost(BlogPost $post): array
    {
        $url = route('blog.show', $post);
        $image = $post->og_image && Storage::disk('public')->exists($post->og_image)
            ? Storage::disk('public')->url($post->og_image) : $post->coverUrl();

        $article = [
            '@context' => 'https://schema.org',
            '@type' => 'BlogPosting',
            'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $url],
            'headline' => Str::limit($post->title, 110, '…'),
            'description' => $post->seoDescription(),
            'url' => $url,
            'inLanguage' => 'bn-BD',
            'datePublished' => $post->published_at?->toAtomString(),
            'dateModified' => ($post->updated_at ?? $post->published_at)?->toAtomString(),
            'author' => $post->author
                ? ['@type' => 'Person', 'name' => $post->author->name]
                : ['@type' => 'Organization', 'name' => self::siteName(), 'url' => route('home')],
            'publisher' => ['@type' => 'Organization', 'name' => self::siteName(),
                'logo' => ['@type' => 'ImageObject', 'url' => asset('images/icon-256.png')]],
        ];
        if ($image) {
            $article['image'] = [$image];
        }
        if ($post->category) {
            $article['articleSection'] = $post->category->name;
        }
        if ($post->tags) {
            $article['keywords'] = implode(', ', (array) $post->tags);
        }

        $crumbs = [['হোম', route('home')], ['ব্লগ', route('blog.index')]];
        if ($post->category) {
            $crumbs[] = [$post->category->name, route('blog.index', ['category' => $post->category->slug])];
        }
        $crumbs[] = [$post->title, $url];

        return [
            'title' => $post->seoTitle(),
            'description' => $post->seoDescription(),
            'keywords' => $post->seoKeywords(),
            'canonical' => $url,
            'image' => $image,
            'type' => 'article',
            'robots' => $post->noindex ? 'noindex, follow' : null,
            'schema' => [$article, self::breadcrumbs($crumbs)],
        ];
    }

    /** Final head tags for any shop page: page values first, then the layout title/description, then site defaults. */
    public static function page(array $seo, ?string $title, ?string $description): array
    {
        $request = request();

        return [
            'title' => $seo['title'] ?? ($title ? $title.' | '.self::siteName() : (Settings::get('seo_home_title') ?: self::siteName())),
            'description' => self::plain($seo['description'] ?? $description ?? Settings::get('seo_home_description'), 300),
            'keywords' => $seo['keywords'] ?? null,
            'canonical' => array_key_exists('canonical', $seo) ? $seo['canonical']
                : ($request->query() === [] ? $request->url() : null),
            'image' => $seo['image'] ?? asset('images/logo.png'),
            'type' => $seo['type'] ?? 'website',
            'robots' => $seo['robots'] ?? null,
            'schema' => $seo['schema'] ?? [],
        ];
    }

    /** Search Console code; the whole <meta ...> tag pasted from Google also works. */
    public static function verificationCode(): ?string
    {
        $v = trim((string) Settings::get('google_site_verification'));
        if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $v, $m)) {
            $v = $m[1];
        }

        return preg_match('/^[A-Za-z0-9_\-]{10,100}$/', $v) ? $v : null;
    }

    /** JSON for a <script type="application/ld+json"> tag; safe inside HTML. */
    public static function json(array $data): string
    {
        return json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    }

    /**
     * Quick SEO health check for the product form: [ok?, message] rows.
     *
     * @return array<int, array{0: bool, 1: string}>
     */
    public static function checklist(array $s): array
    {
        $title = filled($s['meta_title'] ?? null) ? (string) $s['meta_title'] : self::defaultProductTitle($s['name'] ?? '', $s['category'] ?? null);
        $desc = filled($s['meta_description'] ?? null) ? (string) $s['meta_description']
            : self::defaultProductDescription($s['name'] ?? '', $s['short_description'] ?? null, $s['description'] ?? null);
        $tLen = mb_strlen($title);
        $dLen = mb_strlen($desc);
        $words = count(preg_split('/\s+/u', trim(strip_tags((string) ($s['description'] ?? ''))), -1, PREG_SPLIT_NO_EMPTY));
        $firstWord = mb_strtolower(Str::before(trim((string) ($s['name'] ?? '')), ' '));

        return [
            [$tLen >= 20 && $tLen <= 70, "টাইটেল {$tLen} অক্ষর (ভালো: ২০-৬০)"],
            [$dLen >= 70 && $dLen <= 170, "ডেসক্রিপশন {$dLen} অক্ষর (ভালো: ৭০-১৬০)"],
            [$firstWord !== '' && str_contains(mb_strtolower($title), $firstWord), 'টাইটেলে পণ্যের নাম আছে'],
            [$words >= 80, "বিস্তারিত বিবরণ {$words} শব্দ (ভালো: ৮০+)"],
            [filled($s['image'] ?? null), 'প্রধান ছবি দেওয়া আছে'],
            [filled($s['category_id'] ?? null), 'ক্যাটাগরি বাছাই করা আছে'],
        ];
    }
}
