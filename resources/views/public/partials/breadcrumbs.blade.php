{{-- $items: [[rótulo, url|null], ...]; o último é a página atual --}}
<nav aria-label="Você está em" class="text-sm text-gray-500 dark:text-gray-400">
    <ol class="flex flex-wrap items-center gap-x-2 gap-y-1">
        @foreach ($items as $i => [$label, $url])
            @if ($i > 0)<li aria-hidden="true" class="text-gray-300 dark:text-gray-600">/</li>@endif
            @if ($url && ! $loop->last)
                <li><a href="{{ $url }}" class="hover:text-gray-900 dark:hover:text-white hover:underline">{{ $label }}</a></li>
            @else
                <li aria-current="page" class="font-semibold text-gray-700 dark:text-gray-200">{{ $label }}</li>
            @endif
        @endforeach
    </ol>
</nav>
