@extends('layouts.public')

@section('content')
    <div class="mx-auto max-w-3xl px-5 pb-20 pt-10">
        @include('public.partials.breadcrumbs', ['items' => [['Início', route('home')], ['Leis', route('public.laws')], [$law->title, null]]])

        <header class="mt-6">
            <h1 class="font-display text-4xl font-bold leading-tight tracking-tight text-gray-900 dark:text-white sm:text-5xl">{{ $law->title }}</h1>
            <p class="mt-4 text-lg text-gray-600 dark:text-gray-300">
                {{ number_format($total, 0, ',', '.') }} artigos, no texto da trilha do Memorize Direito. Toque no número de um artigo, inciso, parágrafo ou alínea para abri-lo sozinho.
            </p>
            <div class="mt-6 flex flex-wrap items-center gap-3">
                @if ($postsCount)
                    <a href="{{ route('public.studies.law', ['law' => $law->slug]) }}" class="mz-btn mz-md mz-main">
                        {{ $postsCount }} {{ $postsCount === 1 ? 'aula ou fichamento' : 'aulas e fichamentos' }}
                    </a>
                @endif
                @if ($law->source_url)
                    <a href="{{ $law->source_url }}" target="_blank" rel="noopener nofollow" class="mz-btn mz-md mz-outline">Texto no Planalto</a>
                @endif
            </div>
        </header>

        @if ($page > 1)
            <p class="mt-10">
                <a href="{{ $pageUrl($page - 1) }}" rel="prev" class="mz-btn mz-sm mz-second">Ver os artigos anteriores</a>
            </p>
        @endif

        {{-- O texto corrido, como no Planalto: os títulos da lei e o rótulo de cada bloco ("Art. 5º",
             "I", "§ 1º", "a)") com o link para a página dele. A próxima parte da lei entra sozinha
             quando a leitura chega perto do fim (o script abaixo); sem JavaScript, ficam as páginas. --}}
        <div class="lei mt-10 font-serif text-[1.1rem] leading-[1.8] text-gray-900 dark:text-gray-100" data-lei>
            @foreach ($lawText as $item)
                @if ($item['type'] === 'heading')
                    <p class="rubrica">{{ $item['text'] }}</p>
                @elseif ($item['label'] !== null)
                    @php($url = $item['block'] === null
                        ? route('public.article', ['slug' => $law->slug, 'article' => $item['key']])
                        : route('public.dispositivo', ['slug' => $law->slug, 'article' => $item['key'], 'bloco' => $item['block']]))
                    <p @if ($item['block'] === null) id="art-{{ $item['key'] }}" @endif class="whitespace-pre-line scroll-mt-24 {{ $item['historical'] ? 'is-gone' : '' }}"><a href="{{ $url }}" class="dispositivo">{{ $item['label'] }}</a> {{ $item['text'] }}@if ($item['historical'])<span class="font-sans text-sm"> (vetado ou revogado)</span>@endif</p>
                @else
                    <p class="whitespace-pre-line {{ $item['historical'] ? 'is-gone' : '' }}">{{ $item['text'] }}</p>
                @endif
            @endforeach
        </div>

        @if ($page < $lastPage)
            <nav aria-label="Continuação da lei" class="mt-8 flex justify-center" data-lei-next>
                <a href="{{ $pageUrl($page + 1) }}" rel="next" class="mz-btn mz-md mz-second">Continuar a leitura</a>
            </nav>
        @endif
    </div>

    @include('public.partials.cta', ['title' => 'Estude '.($of === 'da' ? 'a ' : 'o ').$law->title.' jogando'])

    {{-- Rolagem contínua: quando a leitura chega a 1.500 px do fim (ou passa dele, num salto),
         busca a página seguinte (?pagina=N) e acrescenta o texto dela --}}
    <script>
        (() => {
            const lei = document.querySelector('[data-lei]');
            const nav = document.querySelector('[data-lei-next]');
            if (!lei || !nav) return;

            const link = nav.querySelector('a');
            let loading = false;
            // Sem isso, quem está vendo o rodapé continua nele quando o texto cresce em cima,
            // e a página puxa uma parte atrás da outra
            document.documentElement.style.overflowAnchor = 'none';
            let queued = false;

            const load = async () => {
                loading = true;
                link.textContent = 'Carregando...';
                try {
                    const response = await fetch(link.href, { headers: { Accept: 'text/html' } });
                    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
                    lei.append(...page.querySelector('[data-lei]').children);
                    const next = page.querySelector('[data-lei-next] a');
                    if (!next) {
                        window.removeEventListener('scroll', check);
                        nav.remove();
                        return;
                    }
                    link.href = next.href;
                } catch (error) {
                    // Sem conexão: o botão fica, e a próxima rolagem tenta de novo
                    link.textContent = 'Continuar a leitura';
                    loading = false;
                    return;
                }
                link.textContent = 'Continuar a leitura';
                loading = false;
                check();
            };

            const check = () => {
                if (queued) return;
                queued = true;
                requestAnimationFrame(() => {
                    queued = false;
                    if (!loading && nav.isConnected && nav.getBoundingClientRect().top < window.innerHeight + 1500) load();
                });
            };

            window.addEventListener('scroll', check, { passive: true });
            check();
        })();
    </script>
@endsection
