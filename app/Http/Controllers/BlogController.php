<?php

namespace App\Http\Controllers;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Support\Seo;
use App\Support\SkillSite;
use Illuminate\Http\Request;
use Illuminate\View\View;

class BlogController extends Controller
{
    public function index(Request $request): View
    {
        abort_if(SkillSite::isCurrent(), 404);

        $category = $request->filled('category')
            ? BlogCategory::active()->where('slug', $request->string('category')->toString())->firstOrFail() : null;
        $q = trim($request->string('q')->toString());

        $posts = BlogPost::published()->with('category')
            ->when($category, fn ($query) => $query->where('blog_category_id', $category->id))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('title', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('excerpt', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('content', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->orderByDesc('is_featured')->orderByDesc('published_at')->orderByDesc('id')
            ->paginate(12)->withQueryString();

        return view('blog.index', [
            'posts' => $posts,
            'category' => $category,
            'categories' => BlogCategory::active()->whereHas('posts', fn ($p) => $p->published())->orderBy('sort_order')->orderBy('name')->get(),
            'seo' => Seo::blogIndex($category, $posts->currentPage()),
        ]);
    }

    public function show(Request $request, BlogPost $post): View
    {
        abort_if(SkillSite::isCurrent(), 404);
        // Drafts and scheduled posts: only the back office can preview them.
        abort_unless($post->isPublished() || $request->user()?->hasPermission('blog.manage'), 404);

        if ($post->isPublished() && ! $request->user()?->isBackoffice()) {
            BlogPost::whereKey($post->id)->increment('views');
        }
        $post->load(['category', 'author']);

        $related = BlogPost::published()->whereKeyNot($post->id)
            ->when($post->blog_category_id, fn ($q) => $q->orderByRaw('blog_category_id = ? desc', [$post->blog_category_id]))
            ->orderByDesc('published_at')->limit(3)->get();

        $seo = Seo::blogPost($post);
        if (! $post->isPublished()) {
            $seo['robots'] = 'noindex, nofollow';
        }

        return view('blog.show', ['post' => $post, 'related' => $related, 'seo' => $seo]);
    }
}
