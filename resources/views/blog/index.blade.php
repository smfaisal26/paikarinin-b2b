<x-app-layout :seo="$seo">
    @push('head')<link rel="stylesheet" href="{{ asset('css/blog.css') }}?v=1">@endpush
    <nav class="mb-3 text-sm text-gray-500" aria-label="breadcrumb">
        <a href="{{ route('home') }}" class="hover:text-brand-700">হোম</a> ›
        @if($category)
            <a href="{{ route('blog.index') }}" class="hover:text-brand-700">ব্লগ</a> › <span>{{ $category->name }}</span>
        @else
            <span>ব্লগ</span>
        @endif
    </nav>

    <div class="blog-head mb-5 flex flex-col gap-3">
        <div>
            <h1 class="text-2xl font-bold">{{ $category?->name ?? 'ব্লগ' }}</h1>
            <p class="mt-1 text-gray-600">{{ $category?->description ?: 'পাইকারি ব্যবসার গাইড, টিপস আর পণ্য কেনার সহজ বাংলা লেখা।' }}</p>
        </div>
        <form action="{{ route('blog.index') }}" class="sm:w-72">
            @if($category)<input type="hidden" name="category" value="{{ $category->slug }}">@endif
            <input name="q" value="{{ request('q') }}" placeholder="ব্লগে খুঁজুন..." class="input py-2">
        </form>
    </div>

    @if($categories->isNotEmpty())
        <div class="mb-5 flex gap-2 overflow-x-auto pb-2">
            <a href="{{ route('blog.index') }}" class="shrink-0 rounded-lg px-3 py-2 {{ ! $category ? 'bg-brand-600 text-white' : 'bg-white hover:bg-gray-100' }}">সব</a>
            @foreach($categories as $cat)
                <a href="{{ route('blog.index', ['category' => $cat->slug]) }}"
                   class="shrink-0 rounded-lg px-3 py-2 {{ $category?->id === $cat->id ? 'bg-brand-600 text-white' : 'bg-white hover:bg-gray-100' }}">{{ $cat->name }}</a>
            @endforeach
        </div>
    @endif

    @if(request('q'))<p class="mb-4 text-gray-600">"{{ request('q') }}" এর ফলাফল</p>@endif

    @if($posts->isEmpty())
        <div class="card p-10 text-center text-gray-500">শীঘ্রই নতুন লেখা আসছে।</div>
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach($posts as $post)@include('blog._card', ['post' => $post])@endforeach
        </div>
        <div class="mt-6">{{ $posts->links() }}</div>
    @endif
</x-app-layout>
