@extends('layouts.public')

{{-- Um bloco do artigo sozinho, como o jogo o divide: em cima, apagado, o que ele completa
     (o caput e os dispositivos-pai); embaixo, os outros blocos do mesmo artigo. --}}
@section('content')
    <div class="mx-auto max-w-6xl px-5 pb-20 pt-10">
        @include('public.partials.breadcrumbs', ['items' => [['Início', route('home')], ['Leis', route('public.laws')], [$law->title, $lawUrl], [$article['label'], $articleUrl], [ucfirst($item['label']), null]]])

        <div class="mt-6 grid gap-12 lg:grid-cols-[minmax(0,1fr)_320px]">
            <article>
                <h1 class="font-display text-3xl font-bold leading-tight tracking-tight text-gray-900 dark:text-white sm:text-4xl">
                    {{ $item['title'] }}, <span class="text-gray-500 dark:text-gray-400">{{ $of }} {{ $law->title }}</span>
                </h1>

                @include('public.partials.topics', ['topics' => $topics, 'class' => 'mt-4'])

                <div class="lei mt-8 max-w-[68ch] font-serif">
                    @foreach ($item['context'] as $i => $line)
                        <p class="text-[1.05rem] leading-[1.7] text-gray-500 dark:text-gray-400">
                            @if ($i === 0)
                                <a href="{{ $articleUrl }}" class="hover:underline">{{ $line }}</a>
                            @else
                                {{ $line }}
                            @endif
                        </p>
                    @endforeach
                    <p class="whitespace-pre-line text-[1.25rem] leading-[1.75] text-gray-900 dark:text-white {{ $item['historical'] ? 'is-gone' : '' }}">{{ $item['text'] }}@if ($item['historical'])<span class="font-sans text-sm"> (vetado ou revogado)</span>@endif</p>
                </div>

                @if ($law->source_url)
                    <p class="mt-6 text-sm text-gray-500 dark:text-gray-400">
                        Confira sempre a versão vigente no <a href="{{ $law->source_url }}" target="_blank" rel="noopener nofollow" class="mz-mark">Planalto</a>.
                    </p>
                @endif

                @include('public.partials.questions', ['title' => 'Questões sobre o '.$article['label'], 'more' => ['Todas as questões '.$of.' '.$law->title, route('public.questions.law', ['law' => $law->slug])]])

                <section aria-labelledby="blocos" class="mt-10 max-w-[68ch]">
                    <h2 id="blocos" class="text-sm font-bold text-gray-500 dark:text-gray-400">Os blocos do {{ $article['label'] }}</h2>
                    <ul class="mt-3 flex flex-wrap gap-2">
                        @foreach ($siblings as $sibling)
                            <li>
                                @if ($sibling['current'])
                                    <span aria-current="page" class="mz-btn mz-xs mz-tonal-brand">{{ $sibling['label'] }}</span>
                                @else
                                    <a href="{{ $sibling['url'] }}" class="mz-btn mz-xs mz-outline">{{ $sibling['label'] }}</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </section>

                <nav aria-label="Anterior e seguinte" class="mt-10 grid max-w-[68ch] gap-3 border-t border-gray-200 pt-8 dark:border-gray-700 sm:grid-cols-2">
                    <a href="{{ $previous['url'] }}" rel="prev" class="rounded-xl border border-gray-200 px-5 py-4 transition-colors hover:border-gray-400 dark:border-gray-700 dark:hover:border-gray-500">
                        <span class="block text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Anterior</span>
                        <span class="font-display font-bold text-gray-900 dark:text-white">{{ $previous['label'] }}</span>
                    </a>
                    @if ($next)
                        <a href="{{ $next['url'] }}" rel="next" class="rounded-xl border border-gray-200 px-5 py-4 text-right transition-colors hover:border-gray-400 dark:border-gray-700 dark:hover:border-gray-500">
                            <span class="block text-xs font-bold uppercase tracking-wide text-gray-500 dark:text-gray-400">Seguinte</span>
                            <span class="font-display font-bold text-gray-900 dark:text-white">{{ $next['label'] }}</span>
                        </a>
                    @endif
                </nav>
            </article>

            <aside class="space-y-6 lg:sticky lg:top-24 lg:self-start">
                @if ($posts->isNotEmpty())
                    <section aria-labelledby="estudos-do-bloco" class="rounded-2xl border border-gray-200 p-6 dark:border-gray-700">
                        <h2 id="estudos-do-bloco" class="font-display text-xl font-bold text-gray-900 dark:text-white">Para estudar este trecho</h2>
                        <ul class="mt-4 space-y-4">
                            @foreach ($posts as $post)
                                <li>
                                    <a href="{{ route('public.study', ['law' => $post['law_slug'], 'slug' => $post['slug']]) }}" class="group block">
                                        <span class="text-xs font-bold uppercase tracking-wide {{ $post['type'] === 'aula' ? 'text-brand-soft-ink' : 'text-choice-ink' }}">{{ $post['type'] === 'aula' ? 'Aula' : 'Fichamento' }} · {{ $post['minutes'] }} min</span>
                                        <span class="mt-1 block font-semibold leading-snug text-gray-900 group-hover:underline dark:text-white">{{ $post['title'] }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                <section class="rounded-2xl bg-gray-900 p-6 text-white dark:border dark:border-gray-700">
                    <h2 class="font-display text-xl font-bold">Memorize este trecho</h2>
                    <p class="mt-2 leading-relaxed text-gray-300">No jogo, este bloco é um desafio: você completa as lacunas {{ $of }} {{ $law->title }} na ordem da lei e revisa o que errou.</p>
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
