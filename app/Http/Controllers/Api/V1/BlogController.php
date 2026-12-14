<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BlogPostResource;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public blog endpoints for the mobile app. Only published posts are returned. */
class BlogController extends Controller
{
    public function categories(): JsonResponse
    {
        $categories = BlogCategory::active()
            ->withCount(['posts' => fn ($q) => $q->published()])
            ->orderBy('sort_order')->orderBy('name')->get()
            ->filter(fn ($c) => $c->posts_count > 0)->values()
            ->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'slug' => $c->slug, 'description' => $c->description, 'posts_count' => $c->posts_count]);

        return response()->json(['data' => $categories]);
    }

    public function index(Request $request)
    {
        $q = trim($request->string('search')->toString());

        $posts = BlogPost::published()->with('category')
            ->when($request->filled('category'), fn ($query) => $query->whereHas('category', fn ($c) => $c->active()->where('slug', $request->string('category')->toString())))
            ->when($request->boolean('featured'), fn ($query) => $query->where('is_featured', true))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->where('title', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('excerpt', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->orWhere('content', 'like', '%'.addcslashes($q, '%_\\').'%')))
            ->orderByDesc('published_at')->orderByDesc('id')
            ->paginate(min(50, max(1, $request->integer('per_page', 20))));

        return BlogPostResource::collection($posts);
    }

    public function show(BlogPost $post): BlogPostResource
    {
        abort_unless($post->isPublished(), 404);
        BlogPost::whereKey($post->id)->increment('views');

        $resource = new BlogPostResource($post->load(['category', 'author']));
        $resource->withContent = true;

        return $resource;
    }
}
