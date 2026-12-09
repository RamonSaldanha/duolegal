@extends('layouts.public')

@section('content')
    <div class="mx-auto max-w-3xl px-5 pb-20 pt-10">
        @include('public.partials.breadcrumbs', ['items' => [['Início', route('home')], ['Leis', route('public.laws')], ['Busca', null]]])

        <h1 class="mt-6 font-display text-4xl font-bold leading-tight text-gray-900 dark:text-white">Buscar na lei seca</h1>
        <div class="mt-6">
            @include('public.partials.search-form', ['value' => $query])
        </div>

        @if (mb_strlen($query) >= 2)
            <p class="mt-10 text-sm font-semibold text-gray-500 dark:text-gray-400">
                @if (count($results))
                    {{ count($results) }} {{ count($results) === 1 ? 'artigo' : 'artigos' }} com “{{ $query }}”
                @else
                    Nenhum artigo com “{{ $query }}”.
                @endif
            </p>

            @if (count($results))
                <ol class="mt-4 space-y-3">
                    @foreach ($results as $result)
                        <li class="relative rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-6 py-5 transition-colors hover:border-gray-300 dark:hover:border-gray-600">
                            <h2 class="font-semibold text-gray-900 dark:text-white">
                                <a href="{{ $result['url'] }}" class="after:absolute after:inset-0 hover:underline"><span class="font-display text-lg font-bold">{{ $result['label'] }}</span></a>
                                <span class="text-gray-500 dark:text-gray-400"> · {{ $result['law_title'] }}</span>
                            </h2>
                            <p class="mt-1 leading-relaxed text-gray-600 dark:text-gray-300">{!! preg_replace('/('.preg_quote(e($query), '/').')/iu', '<mark class="rounded bg-yellow-200 px-0.5 text-inherit">$1</mark>', e($result['preview'])) !!}</p>
                        </li>
                    @endforeach
                </ol>
            @else
                <p class="mt-3 text-gray-600 dark:text-gray-300">Tente outra palavra, o número do artigo ou <a href="{{ route('public.laws') }}" class="font-semibold text-gray-900 dark:text-white underline decoration-brand decoration-2 underline-offset-2">veja todas as leis</a>.</p>
            @endif
        @endif
    </div>
@endsection
