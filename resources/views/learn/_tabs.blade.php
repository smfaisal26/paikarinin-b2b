@php($tabs = ['courses.index' => '📚 সব কোর্স', 'learn.index' => '🎓 আমার কোর্স', 'partner.index' => '🤝 পার্টনার ও টিম'])
@auth
    @if(auth()->user()->isCustomer())
        <div class="mb-5 flex gap-2 overflow-x-auto border-b border-gray-200">
            @foreach($tabs as $route => $label)
                <a href="{{ route($route) }}" class="whitespace-nowrap border-b-2 px-3 py-2 font-medium {{ request()->routeIs($route) ? 'border-brand-600 text-brand-700' : 'border-transparent text-gray-600 hover:text-brand-700' }}">{{ $label }}</a>
            @endforeach
        </div>
    @endif
@endauth
