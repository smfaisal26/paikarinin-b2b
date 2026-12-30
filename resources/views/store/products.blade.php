<x-app-layout :title="$category ? $category->name.' পাইকারি দামে' : 'সব পণ্য পাইকারি দামে'" :seo="\App\Support\Seo::listing($category, $products->currentPage())">
    <div class="flex flex-col gap-6 lg:flex-row">
        <aside class="lg:w-56 lg:shrink-0">
            <h2 class="mb-2 font-bold">ক্যাটাগরি</h2>
            <div class="flex gap-2 overflow-x-auto pb-2 lg:flex-col lg:gap-1">
                <a href="{{ route('products.index', request()->only('q')) }}" class="shrink-0 rounded-lg px-3 py-2 {{ ! $category ? 'bg-brand-600 text-white' : 'bg-white hover:bg-gray-100' }}">সব</a>
                @foreach($categories as $cat)
                    <a href="{{ route('products.index', ['category' => $cat->slug] + request()->only('q')) }}"
                       class="shrink-0 rounded-lg px-3 py-2 {{ $category?->id === $cat->id ? 'bg-brand-600 text-white' : 'bg-white hover:bg-gray-100' }}">{{ $cat->name }}</a>
                @endforeach
            </div>
        </aside>

        <div class="flex-1">
            <div class="mb-4 flex items-baseline justify-between">
                <h1 class="text-2xl font-bold">{{ $category?->name ?? (request()->boolean('featured') ? 'বিশেষ পণ্য' : 'সব পণ্য') }}</h1>
                <span class="text-sm text-gray-500">{{ $products->total() }}টি পণ্য</span>
            </div>
            @if(request('q'))<p class="mb-4 text-gray-600">"{{ request('q') }}" এর ফলাফল</p>@endif

            @if($products->isEmpty())
                <div class="card p-10 text-center text-gray-500">কোনো পণ্য পাওয়া যায়নি।</div>
            @else
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
                    @foreach($products as $product)<x-product-card :product="$product" />@endforeach
                </div>
                <div class="mt-6">{{ $products->links() }}</div>
            @endif
        </div>
    </div>
</x-app-layout>
