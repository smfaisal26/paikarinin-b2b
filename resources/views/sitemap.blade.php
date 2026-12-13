{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>' !!}
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">
    <url><loc>{{ route('home') }}</loc>@if($latest)<lastmod>{{ $latest->toAtomString() }}</lastmod>@endif</url>
    <url><loc>{{ route('products.index') }}</loc>@if($latest)<lastmod>{{ $latest->toAtomString() }}</lastmod>@endif</url>
@foreach($categories as $category)
    <url><loc>{{ route('products.index', ['category' => $category->slug]) }}</loc></url>
@endforeach
@foreach($products as $product)
    <url>
        <loc>{{ route('products.show', $product) }}</loc>
        @if($product->updated_at)<lastmod>{{ $product->updated_at->toAtomString() }}</lastmod>@endif
        @foreach(array_slice(array_filter([$product->image, ...((array) $product->gallery)], 'is_string'), 0, 5) as $img)
        <image:image><image:loc>{{ \Illuminate\Support\Facades\Storage::disk('public')->url($img) }}</image:loc></image:image>
        @endforeach
    </url>
@endforeach
</urlset>
