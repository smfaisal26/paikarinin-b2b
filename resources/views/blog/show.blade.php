<x-app-layout :seo="$seo">
    @push('head')<link rel="stylesheet" href="{{ asset('css/blog.css') }}?v=1">@endpush
    <article class="blog-article mx-auto">
        @unless($post->isPublished())
            <div class="mb-4 rounded-lg bg-amber-50 px-4 py-2 text-sm text-amber-800">এটা প্রিভিউ: পোস্টটা এখনো প্রকাশ হয়নি, শুধু অ্যাডমিন দেখতে পাচ্ছেন।</div>
        @endunless
        <nav class="mb-3 text-sm text-gray-500" aria-label="breadcrumb">
            <a href="{{ route('home') }}" class="hover:text-brand-700">হোম</a> ›
            <a href="{{ route('blog.index') }}" class="hover:text-brand-700">ব্লগ</a>
            @if($post->category) › <a href="{{ route('blog.index', ['category' => $post->category->slug]) }}" class="hover:text-brand-700">{{ $post->category->name }}</a>@endif
        </nav>

        <h1 class="text-2xl font-bold sm:text-3xl">{{ $post->title }}</h1>
        <p class="mt-2 text-sm text-gray-500">
            {{ $post->published_at?->format('d M Y') }} · {{ $post->readingMinutes() }} মিনিটে পড়া
            @if($post->author) · {{ $post->author->name }}@endif
        </p>

        @if($post->coverUrl())
            <img src="{{ $post->coverUrl() }}" alt="{{ $post->title }}" class="blog-hero mt-4 w-full rounded-xl object-cover" width="1200" height="630">
        @endif

        <div class="blog-content mt-6">{!! $post->contentHtml() !!}</div>

        @if($post->tags)
            <div class="mt-6 flex flex-wrap gap-2">
                @foreach((array) $post->tags as $tag)
                    <a href="{{ route('blog.index', ['q' => $tag]) }}" class="rounded-lg bg-white px-3 py-1 text-sm text-gray-600 hover:bg-gray-100">#{{ $tag }}</a>
                @endforeach
            </div>
        @endif

        <div class="blog-cta card mt-8 flex flex-col items-start gap-3 p-5">
            <p class="font-semibold">দোকান বা ব্যবসার জন্য পাইকারি দামে পণ্য খুঁজছেন?</p>
            <a href="{{ route('products.index') }}" class="btn-primary">সব পণ্য দেখুন</a>
        </div>
    </article>

    @if($related->isNotEmpty())
        <section class="mx-auto mt-8 max-w-7xl">
            <h2 class="mb-4 text-xl font-bold">আরও পড়ুন</h2>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($related as $item)@include('blog._card', ['post' => $item])@endforeach
            </div>
        </section>
    @endif
</x-app-layout>
