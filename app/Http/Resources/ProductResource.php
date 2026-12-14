<?php

namespace App\Http\Resources;

use App\Services\PricingService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/** Price fields are only present when the requesting user is allowed to see them. */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $detail = $request->route('product') !== null;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'sku' => $this->sku,
            'unit' => $this->unit,
            'short_description' => $this->short_description,
            'description' => $this->when($detail, $this->description),
            'image' => $this->imageUrl(),
            'images' => $this->when($detail, fn () => $this->imageUrls()),
            'gallery' => $this->when($detail, fn () => collect($this->gallery ?? [])->map(fn ($p) => Storage::disk('public')->url($p))),
            'seo' => $this->when($detail, fn () => [
                'title' => $this->seoTitle(),
                'description' => $this->seoDescription(),
                'keywords' => $this->seoKeywords(),
                'url' => route('products.show', $this->resource),
            ]),
            'in_stock' => $this->inStock(),
            'orderable' => $this->canOrder(),
            'category' => new CategoryResource($this->whenLoaded('category')),
            'pricing' => app(PricingService::class)->quote($this->resource, $request->user('sanctum')),
            // Products with variants must be ordered with a variant_id. Price null = product price.
            'variants' => $this->activeVariants->map(fn ($v) => [
                'id' => $v->id, 'name' => $v->name, 'sku' => $v->sku, 'in_stock' => ! $this->is_stock_out && (! $this->track_stock || $v->stock_qty > 0), 'orderable' => $this->canOrder($v),
                'pricing' => $detail && $request->user('sanctum')?->canViewPrices()
                    ? app(PricingService::class)->quote($this->resource, $request->user('sanctum'), null, $v) : null,
            ])->values(),
        ];
    }
}
