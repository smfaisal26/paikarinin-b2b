<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** Blog post for the app. The list sends the summary; the single-post endpoint adds content_html. */
class BlogPostResource extends JsonResource
{
    public bool $withContent = false;

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'slug' => $this->slug,
            'excerpt' => $this->summary(200),
            'cover_image' => $this->coverUrl(),
            'category' => $this->whenLoaded('category', fn () => $this->category ? [
                'id' => $this->category->id, 'name' => $this->category->name, 'slug' => $this->category->slug,
            ] : null),
            'tags' => array_values((array) $this->tags),
            'is_featured' => (bool) $this->is_featured,
            'reading_minutes' => $this->readingMinutes(),
            'views' => (int) $this->views,
            'published_at' => $this->published_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'url' => route('blog.show', $this->resource),
            'author' => $this->when($this->withContent, fn () => $this->author?->name),
            'content_html' => $this->when($this->withContent, fn () => $this->contentHtml()),
            'seo' => $this->when($this->withContent, fn () => [
                'title' => $this->seoTitle(), 'description' => $this->seoDescription(),
                'image' => $this->og_image ? Storage::disk('public')->url($this->og_image) : $this->coverUrl(),
            ]),
        ];
    }
}
