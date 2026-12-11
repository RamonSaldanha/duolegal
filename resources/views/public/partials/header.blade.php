@php
    $home = request()->routeIs('home') ? '' : route('home');
    $links = [
        ['Como funciona', $home.'#como-funciona', false],
        ['Pesquisa', $home.'#pesquisa', false],
        ['Leis', route('public.laws'), request()->routeIs('public.law*', 'public.article', 'public.search')],
        ['Estudos', route('public.studies'), request()->routeIs('public.studies*', 'public.study')],
        ['Questões', route('public.questions'), request()->routeIs('public.question*')],
    ];
    // "Entrar" numa lei ou num estudo volta para a mesma página (AuthReturn); na landing, vai para o mapa.
    $login = $home === '' ? route('login') : route('login', ['voltar' => \App\Support\AuthReturn::here(request())]);
    $phone = '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="14" height="20" x="5" y="2" rx="2"/><path d="M12 18h.01"/></svg>';
@endphp
<header class="sticky top-0 z-40 border-b border-gray-200 bg-white dark:border-gray-800 dark:bg-gray-900">
    <div class="mx-auto flex h-16 max-w-7xl items-center justify-between gap-6 px-4 sm:px-6">
        {{-- logo-memorize*.svg: o mesmo desenho dos logomemorize*.svg, com o
             viewBox justo no desenho, para centralizar sem margem sobrando. --}}
        <a href="{{ route('home') }}" class="flex shrink-0 items-center" aria-label="Memorize Direito, página inicial">
            <img src="/img/logo-memorize-black.svg" alt="Memorize Direito" width="71" height="43" class="h-[43px] w-[71px] dark:hidden">
            <img src="/img/logo-memorize.svg" alt="" width="71" height="43" class="hidden h-[43px] w-[71px] dark:block">
        </a>

        <nav aria-label="Principal" class="hidden items-center gap-6 lg:flex">
            @foreach ($links as [$label, $href, $active])
                <a href="{{ $href }}" @if ($active) aria-current="page" @endif
                   class="font-medium transition-colors hover:text-gray-900 dark:hover:text-white {{ $active ? 'text-gray-900 dark:text-white' : 'text-gray-600 dark:text-gray-300' }}">{{ $label }}</a>
            @endforeach
            <a href="{{ $home }}#android" class="inline-flex items-center gap-1.5 font-medium text-blue-600 transition-colors hover:text-blue-700 dark:text-blue-400 dark:hover:text-blue-300">{!! $phone !!} Android (novo)</a>
            <span class="h-5 w-px bg-gray-300 dark:bg-gray-700" aria-hidden="true"></span>
            @auth
                <a href="{{ route('play.map') }}" class="mz-btn mz-md mz-main">Continuar estudando</a>
            @else
                <a href="{{ $login }}" rel="nofollow" class="font-medium text-gray-600 transition-colors hover:text-gray-900 dark:text-gray-300 dark:hover:text-white">Entrar</a>
                <a href="{{ route('register') }}" rel="nofollow" class="mz-btn mz-md mz-main">Começar grátis</a>
            @endauth
        </nav>

        <details class="menu-celular relative lg:hidden">
            <summary class="mz-btn mz-sm mz-ghost" aria-label="Abrir o menu">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            </summary>
            <div class="absolute right-0 top-12 w-72 rounded-2xl border-2 border-gray-200 bg-white p-2 shadow-lg dark:border-gray-700 dark:bg-gray-800">
                @foreach ($links as [$label, $href])
                    <a href="{{ $href }}" class="block rounded-xl px-4 py-3 font-semibold text-gray-800 hover:bg-gray-100 dark:text-gray-100 dark:hover:bg-gray-700">{{ $label }}</a>
                @endforeach
                <a href="{{ $home }}#android" class="flex items-center gap-2 rounded-xl px-4 py-3 font-semibold text-blue-600 hover:bg-gray-100 dark:text-blue-400 dark:hover:bg-gray-700">{!! $phone !!} Android (novo)</a>
                <div class="my-2 h-px bg-gray-200 dark:bg-gray-700"></div>
                @auth
                    <a href="{{ route('play.map') }}" class="mz-btn mz-md mz-main w-full">Continuar estudando</a>
                @else
                    <a href="{{ $login }}" rel="nofollow" class="block rounded-xl px-4 py-3 text-center font-semibold text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-gray-700">Entrar</a>
                    <a href="{{ route('register') }}" rel="nofollow" class="mz-btn mz-md mz-main mt-1 w-full">Começar grátis</a>
                @endauth
            </div>
        </details>
    </div>
</header>
