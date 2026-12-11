@extends('layouts.public')

@section('content')
    @php($isAula = $post['type'] === \App\Services\PublicStudyService::TYPE_AULA)
    <div class="mx-auto max-w-6xl px-5 pb-20 pt-10">
        @include('public.partials.breadcrumbs', ['items' => [['Início', route('home')], ['Estudos', route('public.studies')], [$law->title, route('public.studies.law', ['law' => $law->slug])], [$typeLabel, null]]])

        <div class="mt-6 grid gap-12 lg:grid-cols-[minmax(0,1fr)_320px]">
            <article class="min-w-0">
                <header class="max-w-[68ch]">
                    <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
                        <span class="rounded-md px-2 py-0.5 font-bold {{ $isAula ? 'bg-brand-soft text-brand-soft-ink' : 'bg-choice-soft text-choice-ink' }}">{{ $typeLabel }}</span>
                        <a href="{{ route('public.studies.law', ['law' => $law->slug]) }}" class="text-gray-500 dark:text-gray-400 hover:text-gray-900 dark:hover:text-white hover:underline">{{ $law->title }}</a>
                        <span class="text-gray-500 dark:text-gray-400">· {{ $post['minutes'] }} min de leitura</span>
                    </p>
                    <h1 class="mt-4 font-display text-3xl font-bold leading-tight tracking-tight text-gray-900 dark:text-white sm:text-4xl">{{ $post['title'] }}</h1>
                    @include('public.partials.topics', ['topics' => $topics, 'class' => 'mt-4'])
                </header>

                <div @class(['texto mt-8 max-w-[68ch]', 'texto-corte' => $truncated])>
                    {!! $html !!}
                </div>

                @if ($truncated)
                    {{-- Entrar ou criar a conta daqui volta ao texto, já no ponto do corte (#continuar). --}}
                    @php($back = \App\Support\AuthReturn::here(request(), 'continuar'))
                    <section aria-labelledby="continue" class="relative max-w-[68ch] rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-8 text-center">
                        <h2 id="continue" class="font-display text-2xl font-bold text-gray-900 dark:text-white">Continue lendo de graça</h2>
                        <p class="mx-auto mt-3 max-w-md leading-relaxed text-gray-600 dark:text-gray-300">
                            Crie sua conta para ler {{ $isAula ? 'a aula inteira' : 'o fichamento inteiro' }} e praticar os artigos que {{ $isAula ? 'ela comenta' : 'ele comenta' }} no jogo.
                        </p>
                        <div class="mt-6 flex flex-col items-center justify-center gap-4 sm:flex-row">
                            <a href="{{ route('register', ['voltar' => $back]) }}" rel="nofollow" class="mz-btn mz-lg mz-main px-8">Criar conta grátis</a>
                            <a href="{{ route('login', ['voltar' => $back]) }}" rel="nofollow" class="font-semibold text-gray-700 dark:text-gray-200 underline decoration-brand decoration-2 underline-offset-4 hover:decoration-4">Já tenho conta</a>
                        </div>
                    </section>
                @endif

                @include('public.partials.questions', ['title' => $isAula ? 'Questões desta aula' : 'Questões sobre estes artigos', 'more' => ['Todas as questões '.$of.' '.$law->title, route('public.questions.law', ['law' => $law->slug])]])

                <nav aria-label="Outros textos {{ $of }} {{ $law->title }}" class="mt-12 grid max-w-[68ch] gap-3 border-t border-gray-200 dark:border-gray-700 pt-8 sm:grid-cols-2">
                    @if ($previous)
                        <a href="{{ route('public.study', ['law' => $law->slug, 'slug' => $previous['slug']]) }}" rel="prev" class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-5 py-4 transition-colors hover:border-gray-300 dark:hover:border-gray-600">
                            <span class="block text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Anterior · {{ \App\Services\PublicStudyService::typeLabel($previous['type']) }}</span>
                            <span class="mt-1 block font-semibold leading-snug text-gray-900 dark:text-white">{{ $previous['title'] }}</span>
                        </a>
                    @else
                        <span class="hidden sm:block"></span>
                    @endif
                    @if ($next)
                        <a href="{{ route('public.study', ['law' => $law->slug, 'slug' => $next['slug']]) }}" rel="next" class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-5 py-4 text-right transition-colors hover:border-gray-300 dark:hover:border-gray-600">
                            <span class="block text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Próximo · {{ \App\Services\PublicStudyService::typeLabel($next['type']) }}</span>
                            <span class="mt-1 block font-semibold leading-snug text-gray-900 dark:text-white">{{ $next['title'] }}</span>
                        </a>
                    @endif
                </nav>
            </article>

            <aside class="space-y-6 lg:sticky lg:top-24 lg:max-h-[calc(100vh-7rem)] lg:self-start lg:overflow-y-auto">
                @if (count($articles))
                    <section aria-labelledby="artigos" class="rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-6">
                        <h2 id="artigos" class="font-display text-xl font-bold text-gray-900 dark:text-white">{{ count($articles) === 1 ? 'O artigo deste texto' : 'Os '.count($articles).' artigos deste texto' }}</h2>
                        <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ $of === 'da' ? 'Da' : 'Do' }} {{ $law->title }}, na íntegra.</p>
                        <ul class="mt-4 flex flex-wrap gap-2">
                            @foreach ($articles as $article)
                                <li>
                                    <a href="{{ route('public.article', ['slug' => $law->slug, 'article' => $article['key']]) }}" class="inline-flex min-h-9 items-center rounded-lg border border-gray-200 dark:border-gray-700 bg-gray-50 dark:bg-gray-900 px-3 font-display font-semibold text-gray-900 dark:text-white transition-colors hover:border-gray-400 dark:hover:border-gray-500 hover:bg-white dark:hover:bg-gray-800">{{ $article['label'] }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @if ($related->isNotEmpty())
                    <section aria-labelledby="relacionados" class="rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-6">
                        <h2 id="relacionados" class="font-display text-xl font-bold text-gray-900 dark:text-white">{{ $isAula ? 'Fichamentos deste trecho' : 'A aula deste trecho' }}</h2>
                        <ul class="mt-4 space-y-4">
                            @foreach ($related as $item)
                                <li>
                                    <a href="{{ route('public.study', ['law' => $law->slug, 'slug' => $item['slug']]) }}" class="group block">
                                        <span class="text-xs font-bold uppercase tracking-wide {{ $item['type'] === 'aula' ? 'text-brand-soft-ink' : 'text-choice-ink' }}">{{ \App\Services\PublicStudyService::typeLabel($item['type']) }} · {{ $item['minutes'] }} min</span>
                                        <span class="mt-1 block font-semibold leading-snug text-gray-900 dark:text-white group-hover:underline">{{ $item['title'] }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <section class="rounded-2xl bg-gray-900 p-6 text-white">
                    <h2 class="font-display text-xl font-bold">Pratique estes artigos</h2>
                    <p class="mt-2 leading-relaxed text-gray-300">Na trilha, você completa as lacunas {{ $of }} {{ $law->title }} e responde às questões {{ $isAula ? 'desta aula' : 'do trecho' }}.</p>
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
