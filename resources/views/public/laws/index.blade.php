@extends('layouts.public')

@section('content')
    <div class="mx-auto max-w-6xl px-5 pb-20 pt-10">
        @include('public.partials.breadcrumbs', ['items' => [['Início', route('home')], ['Leis', null]]])

        <div class="mt-6 grid gap-8 lg:grid-cols-[1.3fr_1fr] lg:items-end">
            <div>
                <h1 class="font-display text-4xl font-bold leading-tight tracking-tight text-gray-900 dark:text-white sm:text-5xl">Lei seca, artigo por artigo</h1>
                <p class="mt-4 max-w-2xl text-lg leading-relaxed text-gray-600 dark:text-gray-300">
                    {{ number_format($totalArticles, 0, ',', '.') }} artigos de {{ $laws->count() }} leis, no mesmo texto da trilha do Memorize Direito. Abra uma lei para ler os artigos e as aulas sobre eles.
                </p>
            </div>
            @include('public.partials.search-form')
        </div>

        <ul class="mt-12 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($laws as $law)
                <li class="relative flex flex-col rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-6 transition-colors hover:border-gray-300 dark:hover:border-gray-600">
                    <h2 class="font-display text-xl font-bold text-gray-900 dark:text-white">
                        <a href="{{ route('public.law', ['slug' => $law['slug']]) }}" class="after:absolute after:inset-0 hover:underline">{{ $law['title'] }}</a>
                    </h2>
                    <p class="mt-2 text-gray-600 dark:text-gray-300">
                        {{ number_format($law['articles_count'], 0, ',', '.') }} artigos
                        @if ($law['posts_count'])
                            · {{ $law['posts_count'] }} {{ $law['posts_count'] === 1 ? 'estudo' : 'estudos' }}
                        @endif
                    </p>
                </li>
            @endforeach
        </ul>
    </div>

    @include('public.partials.cta')
@endsection
