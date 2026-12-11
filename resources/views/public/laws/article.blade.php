@extends('layouts.public')

@section('content')
    <div class="mx-auto max-w-6xl px-5 pb-20 pt-10">
        @include('public.partials.breadcrumbs', ['items' => [['Início', route('home')], ['Leis', route('public.laws')], [$law->title, $lawUrl], [$article['label'], null]]])

        <div class="mt-6 grid gap-12 lg:grid-cols-[minmax(0,1fr)_320px]">
            <article>
                <h1 class="font-display text-3xl font-bold leading-tight tracking-tight text-gray-900 dark:text-white sm:text-4xl">
                    {{ $article['label'] }} <span class="text-gray-500 dark:text-gray-400">{{ $of }} {{ $law->title }}</span>
                </h1>

                @include('public.partials.topics', ['topics' => $topics, 'class' => 'mt-4'])

                <div class="lei mt-8 max-w-[68ch] font-serif text-[1.2rem] leading-[1.75] text-gray-900 dark:text-white">
                    @foreach ($blocks as $block)
                        <p class="whitespace-pre-line {{ $block['type'] !== 'caput' ? 'is-sub' : '' }} {{ $block['historical'] ? 'is-gone' : '' }}">@if ($block['label'] !== null && $block['key'] !== null)<a href="{{ route('public.dispositivo', ['slug' => $law->slug, 'article' => $article['key'], 'bloco' => $block['key']]) }}" class="dispositivo">{{ $block['label'] }}</a> @elseif ($block['label'] !== null)<strong>{{ $block['label'] }}</strong> @endif{{ $block['text'] }}@if ($block['historical'])<span class="font-sans text-sm"> (vetado ou revogado)</span>@endif</p>
                    @endforeach
                </div>

                @if ($law->source_url)
                    <p class="mt-6 text-sm text-gray-500 dark:text-gray-400">
                        Confira sempre a versão vigente no <a href="{{ $law->source_url }}" target="_blank" rel="noopener nofollow" class="font-semibold text-gray-700 dark:text-gray-200 underline decoration-brand decoration-2 underline-offset-2 hover:decoration-4">Planalto</a>.
                    </p>
                @endif

                @include('public.partials.questions', ['title' => 'Questões sobre o '.$article['label'], 'more' => ['Todas as questões '.$of.' '.$law->title, route('public.questions.law', ['law' => $law->slug])]])

                <nav aria-label="Outros artigos" class="mt-10 grid gap-3 border-t border-gray-200 dark:border-gray-700 pt-8 sm:grid-cols-2">
                    @if ($article['previous'])
                        <a href="{{ route('public.article', ['slug' => $law->slug, 'article' => $article['previous']['key']]) }}" rel="prev" class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-5 py-4 transition-colors hover:border-gray-300 dark:hover:border-gray-600">
                            <span class="block text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Anterior</span>
                            <span class="font-display text-lg font-bold text-gray-900 dark:text-white">{{ $article['previous']['label'] }}</span>
                        </a>
                    @else
                        <span class="hidden sm:block"></span>
                    @endif
                    @if ($article['next'])
                        <a href="{{ route('public.article', ['slug' => $law->slug, 'article' => $article['next']['key']]) }}" rel="next" class="rounded-xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 px-5 py-4 text-right transition-colors hover:border-gray-300 dark:hover:border-gray-600">
                            <span class="block text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Próximo</span>
                            <span class="font-display text-lg font-bold text-gray-900 dark:text-white">{{ $article['next']['label'] }}</span>
                        </a>
                    @endif
                </nav>
            </article>

            <aside class="space-y-6 lg:sticky lg:top-24 lg:self-start">
                @if ($posts->isNotEmpty())
                    <section aria-labelledby="estudos-do-artigo" class="rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-6">
                        <h2 id="estudos-do-artigo" class="font-display text-xl font-bold text-gray-900 dark:text-white">Para estudar o {{ $article['label'] }}</h2>
                        <ul class="mt-4 space-y-4">
                            @foreach ($posts as $post)
                                <li>
                                    <a href="{{ route('public.study', ['law' => $post['law_slug'], 'slug' => $post['slug']]) }}" class="group block">
                                        <span class="text-xs font-bold uppercase tracking-wide {{ $post['type'] === 'aula' ? 'text-brand-soft-ink' : 'text-choice-ink' }}">{{ $post['type'] === 'aula' ? 'Aula' : 'Fichamento' }} · {{ $post['minutes'] }} min</span>
                                        <span class="mt-1 block font-semibold leading-snug text-gray-900 dark:text-white group-hover:underline">{{ $post['title'] }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <section class="rounded-2xl bg-gray-900 p-6 text-white">
                    <h2 class="font-display text-xl font-bold">Memorize este artigo</h2>
                    <p class="mt-2 leading-relaxed text-gray-300">Na trilha, você completa as lacunas {{ $of }} {{ $law->title }} na ordem da lei e revisa o que errou.</p>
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
