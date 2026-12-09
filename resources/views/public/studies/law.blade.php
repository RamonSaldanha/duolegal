@extends('layouts.public')

@section('content')
    <div class="mx-auto max-w-6xl px-5 pb-20 pt-10">
        @include('public.partials.breadcrumbs', ['items' => [['Início', route('home')], ['Estudos', route('public.studies')], [$law->title, null]]])

        <header class="mt-6 max-w-3xl">
            <h1 class="font-display text-4xl font-bold leading-tight tracking-tight text-gray-900 dark:text-white sm:text-5xl">Aulas e fichamentos {{ $of }} {{ $law->title }}</h1>
            <p class="mt-4 text-lg leading-relaxed text-gray-600 dark:text-gray-300">
                @if ($aulas){{ $aulas }} {{ $aulas === 1 ? 'aula' : 'aulas' }}@endif{{ $aulas && $fichamentos ? ' e ' : '' }}@if ($fichamentos){{ $fichamentos }} {{ $fichamentos === 1 ? 'fichamento' : 'fichamentos' }}@endif,
                na ordem dos artigos.
            </p>
            <div class="mt-6">
                <a href="{{ route('public.law', ['slug' => $law->slug]) }}" class="mz-btn mz-md mz-outline">Ler o texto {{ $of }} {{ $law->title }}</a>
            </div>
        </header>

        <ul class="mt-12 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
            @foreach ($posts as $post)
                <li>@include('public.studies.card', ['post' => $post])</li>
            @endforeach
        </ul>

        @if ($lastPage > 1)
            <nav aria-label="Páginas" class="mt-10 flex flex-wrap items-center justify-center gap-2">
                @if ($page > 1)
                    <a href="{{ $pageUrl($page - 1) }}" rel="prev" class="mz-btn mz-sm mz-second">Anteriores</a>
                @endif
                @for ($n = 1; $n <= $lastPage; $n++)
                    @if ($n === $page)
                        <span aria-current="page" class="mz-btn mz-sm mz-tonal-brand min-w-10">{{ $n }}</span>
                    @else
                        <a href="{{ $pageUrl($n) }}" class="mz-btn mz-sm mz-ghost min-w-10">{{ $n }}</a>
                    @endif
                @endfor
                @if ($page < $lastPage)
                    <a href="{{ $pageUrl($page + 1) }}" rel="next" class="mz-btn mz-sm mz-second">Próximos</a>
                @endif
            </nav>
        @endif
    </div>

    @include('public.partials.cta', ['title' => 'Estude '.($of === 'da' ? 'a ' : 'o ').$law->title.' no jogo'])
@endsection
