@extends('layouts.public')

{{-- Uma questão sozinha: o enunciado e o "Verificar" (partials/questions), o artigo que ela
     cita (fechado, para ler depois de responder), a aula de onde vem e as outras do mesmo artigo. --}}
@section('content')
    @php
        $articleUrl = $about ? route('public.article', ['slug' => $law->slug, 'article' => $about['key']]) : null;
        $aulaUrl = route('public.study', ['law' => $law->slug, 'slug' => $question['material_slug']]);
    @endphp
    <div class="mx-auto max-w-6xl px-5 pb-20 pt-10">
        @include('public.partials.breadcrumbs', ['items' => [['Início', route('home')], ['Questões', route('public.questions')], [$law->title, route('public.questions.law', ['law' => $law->slug])], [$about ? 'Questão sobre o '.$about['label'] : 'Questão', null]]])

        <div class="mt-6 grid gap-12 lg:grid-cols-[minmax(0,1fr)_320px]">
            <article class="min-w-0">
                <header class="max-w-[68ch]">
                    <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                        <span class="font-bold text-gray-700 dark:text-gray-200">{{ $question['articles'] ? (count($question['articles']) === 1 ? 'Cobra o' : 'Cobra os') : 'Questão '.$of.' '.$law->title }}</span>
                        @foreach ($question['articles'] as $cited)
                            <a href="{{ route('public.article', ['slug' => $law->slug, 'article' => $cited['key']]) }}" class="text-gray-500 hover:text-gray-900 hover:underline dark:text-gray-400 dark:hover:text-white">{{ $cited['label'] }}</a>
                        @endforeach
                    </p>
                    <h1 class="mt-4 font-display text-3xl font-bold leading-tight tracking-tight text-gray-900 dark:text-white sm:text-4xl">
                        {{ $about ? 'Questão sobre o '.$about['label'] : 'Questão' }} <span class="text-gray-500 dark:text-gray-400">{{ $of }} {{ $law->title }}</span>
                    </h1>
                </header>

                <div class="mt-8">
                    @include('public.partials.questions', ['questions' => $questions])
                </div>

                @if ($article && $articleText->isNotEmpty())
                    <details class="mt-8 max-w-[68ch] rounded-2xl border border-gray-200 bg-white dark:border-gray-700 dark:bg-gray-800">
                        <summary class="cursor-pointer list-none px-5 py-4 font-semibold text-gray-900 dark:text-white sm:px-6">Ler o {{ $about['label'] }} {{ $of }} {{ $law->title }}</summary>
                        <div class="lei border-t border-gray-200 px-5 py-5 font-serif text-[1.1rem] leading-[1.7] text-gray-900 dark:border-gray-700 dark:text-white sm:px-6">
                            @foreach ($articleText as $block)
                                <p class="whitespace-pre-line {{ $block['type'] !== 'caput' ? 'is-sub' : '' }} {{ $block['historical'] ? 'is-gone' : '' }}">@if ($block['label'] !== null)<strong>{{ $block['label'] }}</strong> @endif{{ $block['text'] }}</p>
                            @endforeach
                            <p class="mt-4 font-sans text-sm"><a href="{{ $articleUrl }}" class="mz-mark font-semibold">Abrir a página do {{ $about['label'] }}</a></p>
                        </div>
                    </details>
                @endif

                <nav aria-label="Outras questões {{ $of }} {{ $law->title }}" class="mt-12 grid max-w-[68ch] gap-3 border-t border-gray-200 pt-8 dark:border-gray-700 sm:grid-cols-2">
                    @if ($previous)
                        <a href="{{ route('public.question', ['law' => $law->slug, 'slug' => $previous['slug']]) }}" rel="prev" class="rounded-xl border border-gray-200 bg-white px-5 py-4 transition-colors hover:border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:hover:border-gray-600">
                            <span class="block text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Anterior{{ $previous['articles'] ? ' · '.$previous['articles'][0]['label'] : '' }}</span>
                            <span class="mt-1 line-clamp-2 leading-snug text-gray-900 dark:text-white">{{ \Illuminate\Support\Str::limit($previous['statement'], 120) }}</span>
                        </a>
                    @else
                        <span class="hidden sm:block"></span>
                    @endif
                    @if ($next)
                        <a href="{{ route('public.question', ['law' => $law->slug, 'slug' => $next['slug']]) }}" rel="next" class="rounded-xl border border-gray-200 bg-white px-5 py-4 text-right transition-colors hover:border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:hover:border-gray-600">
                            <span class="block text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Próxima{{ $next['articles'] ? ' · '.$next['articles'][0]['label'] : '' }}</span>
                            <span class="mt-1 line-clamp-2 leading-snug text-gray-900 dark:text-white">{{ \Illuminate\Support\Str::limit($next['statement'], 120) }}</span>
                        </a>
                    @endif
                </nav>
            </article>

            <aside class="space-y-6 lg:sticky lg:top-24 lg:max-h-[calc(100vh-7rem)] lg:self-start lg:overflow-y-auto">
                @if ($related->isNotEmpty())
                    <section aria-labelledby="mais-questoes" class="rounded-2xl border border-gray-200 bg-white p-6 dark:border-gray-700 dark:bg-gray-800">
                        <h2 id="mais-questoes" class="font-display text-xl font-bold text-gray-900 dark:text-white">{{ $about ? 'Mais questões sobre o '.$about['label'] : 'Mais questões desta aula' }}</h2>
                        <ul class="mt-4 space-y-4">
                            @foreach ($related as $item)
                                <li>
                                    <a href="{{ route('public.question', ['law' => $law->slug, 'slug' => $item['slug']]) }}" class="group block">
                                        <span class="text-xs font-bold uppercase tracking-wide text-choice-ink">{{ $item['type'] === 'true_false' ? 'Certo ou errado' : 'Múltipla escolha' }}</span>
                                        <span class="mt-1 line-clamp-3 leading-snug text-gray-900 group-hover:underline dark:text-white">{{ \Illuminate\Support\Str::limit($item['statement'], 160) }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <section aria-labelledby="aula" class="rounded-2xl border border-gray-200 bg-white p-6 dark:border-gray-700 dark:bg-gray-800">
                    <h2 id="aula" class="font-display text-xl font-bold text-gray-900 dark:text-white">Estude antes de responder</h2>
                    <a href="{{ $aulaUrl }}" class="group mt-4 block">
                        <span class="text-xs font-bold uppercase tracking-wide text-brand-soft-ink">Aula</span>
                        <span class="mt-1 block font-semibold leading-snug text-gray-900 group-hover:underline dark:text-white">{{ $question['material_title'] }}</span>
                    </a>
                    <a href="{{ route('public.questions.law', ['law' => $law->slug]) }}" class="mz-mark mt-5 inline-block font-semibold text-gray-800 dark:text-gray-100">Todas as questões {{ $of }} {{ $law->title }}</a>
                </section>

                <section class="rounded-2xl bg-gray-900 p-6 text-white">
                    <h2 class="font-display text-xl font-bold">Pratique no jogo</h2>
                    <p class="mt-2 leading-relaxed text-gray-300">Na trilha, você completa as lacunas {{ $of }} {{ $law->title }} e responde às questões de cada trecho.</p>
                    @auth
                        <a href="{{ route('play.map') }}" class="mz-btn mz-md mz-main mt-5 w-full">Continuar estudando</a>
                    @else
                        <a href="{{ route('register') }}" rel="nofollow" class="mz-btn mz-md mz-main mt-5 w-full">Começar grátis</a>
                    @endauth
                </section>
            </aside>
        </div>
    </div>
@endsection
