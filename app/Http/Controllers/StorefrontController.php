<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Services\PricingService;
use App\Support\Settings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class StorefrontController extends Controller
{
    /** Products shown per home page section; the rest are behind "see more". */
    private const HOME_SECTION_SIZE = 8;

    public function home(): View
    {
        $sections = collect([
            $this->homeSection('বিশেষ পণ্য', Product::active()->where('is_featured', true), ['featured' => 1]),
        ]);

        if (Settings::get('home_latest_enabled')) {
            $sections->push($this->homeSection('নতুন পণ্য', Product::active()));
        }

        if (Settings::get('home_categories_enabled')) {
            foreach (Category::forHome()->get() as $category) {
                $sections->push($this->homeSection($category->name, Product::active()->where('category_id', $category->id), ['category' => $category->slug]));
            }
        }

        return view('store.home', [
            'categories' => Category::active()->whereNull('parent_id')->orderBy('sort_order')->get(),
            'sections' => $sections->filter(fn (array $section) => $section['products']->isNotEmpty()),
        ]);
    }

    private function homeSection(string $heading, Builder $products, array $filter = []): array
    {
        // One extra row tells us whether there is more to see, without a count query.
        $rows = $products->with(['groupPrices', 'priceTiers'])->latest('id')->take(self::HOME_SECTION_SIZE + 1)->get();

        return [
            'heading' => $heading,
            'products' => $rows->take(self::HOME_SECTION_SIZE),
            'hasMore' => $rows->count() > self::HOME_SECTION_SIZE,
            'url' => route('products.index', $filter),
        ];
    }

    public function products(Request $request): View
    {
        $category = $request->filled('category')
            ? Category::active()->where('slug', $request->category)->firstOrFail()
            : null;

        $products = Product::active()
            ->with(['groupPrices', 'priceTiers'])
            ->search($request->string('q')->toString())
            ->when($category, fn ($q) => $q->where('category_id', $category->id))
            ->when($request->boolean('featured'), fn ($q) => $q->where('is_featured', true))
            ->latest('id')
            ->paginate(24)
            ->withQueryString();

        return view('store.products', [
            'products' => $products,
            'category' => $category,
            'categories' => Category::active()->orderBy('sort_order')->get(),
        ]);
    }

    public function show(Product $product, PricingService $pricing): View
    {
        abort_unless($product->isAvailable(), 404);
        $product->load(['category', 'groupPrices', 'priceTiers', 'activeVariants']);

        return view('store.product', [
            'product' => $product,
            'quote' => $pricing->quote($product, auth()->user()),
        ]);
    }

    /** Logged-in users can download all product photos (one file, or a zip). */
    public function images(Product $product)
    {
        abort_unless($product->isAvailable(), 404);
        $paths = $product->imagePaths();
        abort_if($paths === [], 404, 'এই পণ্যের কোনো ছবি নেই।');

        $disk = Storage::disk('public');
        $base = Str::slug($product->sku ?: $product->slug) ?: 'product';
        if (count($paths) === 1) {
            return response()->download($disk->path($paths[0]), $base.'.'.pathinfo($paths[0], PATHINFO_EXTENSION));
        }

        $zipPath = tempnam(sys_get_temp_dir(), 'pkimg');
        $zip = new \ZipArchive;
        abort_unless($zip->open($zipPath, \ZipArchive::OVERWRITE) === true, 500);
        foreach ($paths as $i => $path) {
            $zip->addFile($disk->path($path), sprintf('%s-%02d.%s', $base, $i + 1, pathinfo($path, PATHINFO_EXTENSION)));
        }
        $zip->close();

        return response()->download($zipPath, $base.'-images.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
    }

    public function quote(Request $request, Product $product, PricingService $pricing, ?int $variant = null): JsonResponse
    {
        abort_unless($product->isAvailable(), 404);
        $qty = (int) $request->validate(['qty' => ['required', 'integer', 'min:1', 'max:1000000']])['qty'];
        $v = $variant ? $product->activeVariants()->findOrFail($variant) : null;

        return response()->json($pricing->quote($product, $request->user(), $qty, $v));
    }
}
