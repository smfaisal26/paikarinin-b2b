<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CategoryResource;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Product;
use App\Services\PricingService;
use App\Support\Settings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CatalogController extends Controller
{
    public function categories()
    {
        return CategoryResource::collection(
            Category::active()->withCount(['products' => fn ($q) => $q->active()])->orderBy('sort_order')->get()
        );
    }

    public function products(Request $request)
    {
        $products = Product::active()
            ->with(['category', 'groupPrices', 'priceTiers', 'activeVariants'])
            ->search($request->string('search')->toString())
            ->when($request->filled('category'), fn ($q) => $q->whereHas('category', fn ($c) => $c->where('slug', $request->category)))
            ->when($request->boolean('featured'), fn ($q) => $q->where('is_featured', true))
            ->latest('id')
            ->paginate(min(50, $request->integer('per_page', 20)));

        return ProductResource::collection($products);
    }

    public function show(Product $product)
    {
        abort_unless($product->isAvailable(), 404);

        return new ProductResource($product->load(['category', 'groupPrices', 'priceTiers', 'activeVariants']));
    }

    public function quote(Request $request, Product $product, PricingService $pricing): JsonResponse
    {
        abort_unless($product->isAvailable(), 404);
        $data = $request->validate(['qty' => ['required', 'integer', 'min:1', 'max:1000000'], 'variant_id' => ['nullable', 'integer']]);
        $variant = filled($data['variant_id'] ?? null) ? $product->activeVariants()->findOrFail($data['variant_id']) : null;

        return response()->json(['data' => $pricing->quote($product, $request->user('sanctum'), (int) $data['qty'], $variant)]);
    }

    public function settings(): JsonResponse
    {
        return response()->json(['data' => collect(Settings::all())->only([
            'site_name', 'site_phone', 'site_email', 'site_address', 'currency_symbol', 'product_units', 'verification_method',
        ])]);
    }
}
