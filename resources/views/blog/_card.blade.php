<a href="{{ route('blog.show', $post) }}" class="card group flex flex-col overflow-hidden transition hover:shadow-md">
    <div class="blog-cover overflow-hidden bg-gray-100">
        @if($post->coverUrl())
            <img src="{{ $post->coverUrl() }}" alt="{{ $post->title }}" loading="lazy" class="h-full w-full object-cover">
        @else
            <div class="flex h-full items-center justify-center text-4xl text-gray-300">📝</div>
        @endif
    </div>
    <div class="flex flex-1 flex-col gap-2 p-4">
        @if($post->category)<span class="text-xs font-semibold text-brand-700">{{ $post->category->name }}</span>@endif
        <h2 class="line-clamp-2 text-lg font-bold group-hover:text-brand-700">{{ $post->title }}</h2>
        <p class="blog-clamp3 text-sm text-gray-600">{{ $post->summary(180) }}</p>
        <p class="mt-auto pt-2 text-xs text-gray-500">{{ $post->published_at?->format('d M Y') }} · {{ $post->readingMinutes() }} মিনিটে পড়া</p>
    </div>
</a>
