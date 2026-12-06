@props(['title'])
<x-app-layout :title="$title">
    <div class="mx-auto max-w-md">
        <div class="card p-6 sm:p-8">
            <h1 class="mb-5 text-2xl font-bold">{{ $title }}</h1>
            {{ $slot }}
        </div>
    </div>
</x-app-layout>
