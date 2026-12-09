@extends('layouts.public')

@section('content')
    <div class="mx-auto max-w-6xl px-5 pb-20 pt-10">
        @include('public.partials.breadcrumbs', ['items' => [['Início', route('home')], ['Questões', null]]])

        <header class="mt-6 max-w-3xl">
            <h1 class="font-display text-4xl font-bold leading-tight tracking-tight text-gray-900 dark:text-white sm:text-5xl">Questões de lei seca, artigo por artigo</h1>
            <p class="mt-4 text-lg leading-relaxed text-gray-600 dark:text-gray-300">
                {{ number_format($total, 0, ',', '.') }} questões inéditas no estilo do Cebraspe, da FGV, da FCC e da Vunesp, cada uma ligada aos artigos que cobra. Marque a resposta e veja o gabarito comentado.
            </p>
        </header>

        <section aria-labelledby="por-lei" class="mt-12">
            <h2 id="por-lei" class="text-sm font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Por lei</h2>
            <ul class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($laws as $law)
                    <li class="relative flex flex-col rounded-2xl border border-gray-200 bg-white p-6 transition-colors hover:border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:hover:border-gray-600">
                        <h3 class="font-display text-xl font-bold text-gray-900 dark:text-white">
                            <a href="{{ route('public.questions.law', ['law' => $law['slug']]) }}" class="after:absolute after:inset-0 hover:underline">{{ $law['title'] }}</a>
                        </h3>
                        <p class="mt-2 text-gray-600 dark:text-gray-300">{{ number_format($law['count'], 0, ',', '.') }} {{ $law['count'] === 1 ? 'questão' : 'questões' }}</p>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    @include('public.partials.cta', ['title' => 'Responda e veja o gabarito comentado', 'text' => 'Com a conta grátis, você corrige as questões, lê as aulas inteiras e completa as lacunas dos artigos no jogo.'])
@endsection
