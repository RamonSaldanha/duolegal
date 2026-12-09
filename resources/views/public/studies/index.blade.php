@extends('layouts.public')

@section('content')
    <div class="mx-auto max-w-6xl px-5 pb-20 pt-10">
        @include('public.partials.breadcrumbs', ['items' => [['Início', route('home')], ['Estudos', null]]])

        <header class="mt-6 max-w-3xl">
            <h1 class="font-display text-4xl font-bold leading-tight tracking-tight text-gray-900 dark:text-white sm:text-5xl">Aulas e fichamentos da lei seca</h1>
            <p class="mt-4 text-lg leading-relaxed text-gray-600 dark:text-gray-300">
                {{ number_format($total, 0, ',', '.') }} textos escritos para a prova, na ordem dos artigos: o que a banca cobra, um caso para cada tema e as armadilhas mais comuns. Cada um leva aos artigos que comenta.
            </p>
        </header>

        <section aria-labelledby="por-lei" class="mt-12">
            <h2 id="por-lei" class="text-sm font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Por lei</h2>
            <ul class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($laws as $law)
                    <li class="relative flex flex-col rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-6 transition-colors hover:border-gray-300 dark:hover:border-gray-600">
                        <h3 class="font-display text-xl font-bold text-gray-900 dark:text-white">
                            <a href="{{ route('public.studies.law', ['law' => $law['slug']]) }}" class="after:absolute after:inset-0 hover:underline">{{ $law['title'] }}</a>
                        </h3>
                        <p class="mt-2 text-gray-600 dark:text-gray-300">
                            @if ($law['aulas']){{ $law['aulas'] }} {{ $law['aulas'] === 1 ? 'aula' : 'aulas' }}@endif
                            @if ($law['aulas'] && $law['fichamentos']) · @endif
                            @if ($law['fichamentos']){{ $law['fichamentos'] }} {{ $law['fichamentos'] === 1 ? 'fichamento' : 'fichamentos' }}@endif
                        </p>
                    </li>
                @endforeach
            </ul>
        </section>

        @if ($latest->isNotEmpty())
            <section aria-labelledby="recentes" class="mt-16">
                <h2 id="recentes" class="font-display text-3xl font-bold text-gray-900 dark:text-white">Aulas mais recentes</h2>
                <ul class="mt-6 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                    @foreach ($latest as $post)
                        <li>@include('public.studies.card', ['post' => $post])</li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="mt-16 grid gap-6 rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-8 md:grid-cols-2">
            <div>
                <h2 class="font-display text-xl font-bold text-gray-900 dark:text-white"><span class="rounded-md bg-brand-soft px-2 py-0.5 font-sans text-sm font-bold text-brand-soft-ink">Aula</span> <span class="ml-1">o trecho inteiro</span></h2>
                <p class="mt-3 leading-relaxed text-gray-600 dark:text-gray-300">Cobre um bloco de uns 40 dispositivos: explica cada tema, traz um caso e termina com uma lista para revisar. No jogo, abre o desafio de questões do trecho.</p>
            </div>
            <div>
                <h2 class="font-display text-xl font-bold text-gray-900 dark:text-white"><span class="rounded-md bg-choice-soft px-2 py-0.5 font-sans text-sm font-bold text-choice-ink">Fichamento</span> <span class="ml-1">uma fase</span></h2>
                <p class="mt-3 leading-relaxed text-gray-600 dark:text-gray-300">Uns 4 minutos sobre os 10 dispositivos de uma fase da trilha, com a armadilha da banca. No jogo, você lê e escreve o que aprendeu.</p>
            </div>
        </section>
    </div>

    @include('public.partials.cta', ['title' => 'Leia tudo e pratique no jogo', 'text' => 'Com a conta grátis, você lê as aulas e os fichamentos inteiros e completa as lacunas dos artigos que eles comentam.'])
@endsection
