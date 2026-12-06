@props(['status'])
@php($colors = ['warning' => 'bg-amber-100 text-amber-800', 'info' => 'bg-sky-100 text-sky-800', 'primary' => 'bg-brand-100 text-brand-800', 'success' => 'bg-green-100 text-green-800', 'danger' => 'bg-red-100 text-red-700'])
<span class="inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $colors[$status->color()] ?? '' }}">{{ $status->label() }}</span>
