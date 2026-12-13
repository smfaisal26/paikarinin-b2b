<?php

namespace App\Http\Controllers;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Category;
use App\Models\Product;
use App\Support\SkillSite;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/** sitemap.xml for Google: home, product list, categories, every visible product (with images) and blog posts. */
class SitemapController extends Controller
{
    public function __invoke(): Response
    {
        abort_if(SkillSite::isCurrent(), 404);

        $xml = Cache::remember('sitemap.xml', now()->addMinutes(30), function () {
            $products = Product::active()
                ->when(Schema::hasColumn('products', 'noindex'), fn ($q) => $q->where('products.noindex', false))
                ->orderByDesc('id')->limit(45000)
                ->get(['id', 'name', 'slug', 'image', 'gallery', 'updated_at']);

            return view('sitemap', [
                'products' => $products,
                'categories' => Category::active()->whereHas('products', fn ($q) => $q->active())->get(['id', 'slug', 'updated_at']),
                'latest' => $products->max('updated_at'),
                'posts' => $posts = Schema::hasTable('blog_posts')
                    ? BlogPost::published()->where('noindex', false)->orderByDesc('published_at')->limit(5000)
                        ->get(['id', 'slug', 'cover_image', 'published_at', 'updated_at'])
                    : collect(),
                'blogCategories' => $posts->isNotEmpty()
                    ? BlogCategory::active()->whereHas('posts', fn ($q) => $q->published())->get(['id', 'slug']) : collect(),
            ])->render();
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
