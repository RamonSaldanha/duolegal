@extends('layouts.public')

{{--
    A landing. O desenho é o da landing antiga (Vue), enxugado: as telas do jogo (fase, trilha,
    leitura guiada e ranking) são HTML parado, com no máximo um movimento leve em CSS cada, e o
    resto é estático. Nada de JavaScript além do anel da pesquisa, que enche ao aparecer.
--}}

@php
    $avatars = [['M', 'bg-pink-400'], ['R', 'bg-blue-500'], ['J', 'bg-amber-400'], ['P', 'bg-green-500']];
    $fmt = fn ($n) => number_format($n, 0, ',', '.');
    $reading = ['No roubo,', 'a subtração vem', 'com violência', 'ou grave ameaça', 'à pessoa.', 'É isso', 'que o separa', 'do furto.', 'Se a violência', 'vem depois,', 'para garantir', 'a coisa', 'ou a impunidade,', 'é o roubo', 'impróprio', '(§ 1º).'];
@endphp

@section('content')
    {{-- ===== Hero ===== --}}
    <section class="overflow-hidden bg-gray-50 dark:bg-[#1e1e1e]">
        <div class="mx-auto grid max-w-7xl items-center gap-16 px-4 pb-24 pt-10 sm:px-6 sm:pt-14 lg:grid-cols-[1.05fr_1fr] lg:gap-12 lg:pb-28 lg:pt-16">
            <div class="text-center lg:text-left">
                <h1 class="font-display text-[2.75rem] font-extrabold leading-[1.08] tracking-tight text-gray-900 dark:text-white sm:text-6xl lg:text-[4.3rem]">
                    Estudar lei seca virou
                    <span class="lp-mark lp-mark-swipe">jogo.</span>
                </h1>

                <p class="mx-auto mt-7 max-w-xl text-lg leading-relaxed text-gray-600 dark:text-gray-300 sm:text-xl lg:mx-0">
                    Complete as lacunas dos artigos, leia a aula de cada trecho e responda questões de banca. Poucos minutos por dia, do jeito que os aprovados estudam.
                </p>

                <div class="mt-9 flex flex-col items-center gap-4 sm:flex-row sm:justify-center lg:justify-start">
                    <a href="{{ route('register') }}" rel="nofollow" class="mz-btn mz-lg mz-main px-9 text-lg">Começar grátis</a>
                    <a href="{{ route('login') }}" rel="nofollow" class="px-2 py-2 font-semibold text-gray-600 underline-offset-4 transition-colors hover:text-gray-900 hover:underline dark:text-gray-300 dark:hover:text-white">Já tenho conta</a>
                </div>

                <div class="mt-10 flex items-center justify-center gap-3 lg:justify-start">
                    <div class="flex -space-x-3" aria-hidden="true">
                        @foreach ($avatars as [$letter, $color])
                            <span class="flex h-10 w-10 items-center justify-center rounded-full font-display text-sm font-bold text-white ring-[3px] ring-gray-50 dark:ring-[#1e1e1e] {{ $color }}">{{ $letter }}</span>
                        @endforeach
                    </div>
                    <p class="text-left text-sm leading-snug text-gray-500 dark:text-gray-400">
                        <span class="font-bold text-gray-900 dark:text-white">Mais de 9 mil estudantes já jogando</span><br>
                        {{ $fmt($articlesCount) }} artigos de {{ $laws->count() }} leis
                    </p>
                </div>
            </div>

            {{-- A fase do jogo, como em BetaPlay/Phase.vue e ActiveChallenge.vue: ao abrir, a palavra
                 vai para a lacuna e a pessoa verifica. O estado normal é o verificado; as animações
                 (resources/css/public.css, .lp-phase) desenham os passos antes dele. --}}
            <div class="mx-auto w-full max-w-[460px]" aria-hidden="true">
                <div class="lp-phase flex flex-col overflow-hidden rounded-3xl border-2 border-gray-200 bg-white shadow-[0_8px_0_theme(colors.gray.200)] dark:border-gray-700 dark:bg-gray-900 dark:shadow-[0_8px_0_theme(colors.gray.700)]">
                    {{-- Topo: sair, progresso da fase, energia --}}
                    <div class="px-3 pt-4 sm:px-4">
                        <div class="flex items-center gap-3">
                            <span class="mz-btn mz-sm mz-sq mz-ghost -ml-1 shrink-0">@include('public.partials.icon', ['name' => 'x', 'class' => 'h-6 w-6'])</span>
                            <div class="h-3 flex-1 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                                <div class="lp-progress h-full w-[60%] rounded-full bg-green-500"></div>
                            </div>
                            <span class="inline-flex items-center gap-1 font-bold text-gray-900 dark:text-white">
                                @include('public.partials.icon', ['name' => 'battery-charging', 'class' => 'lp-energy h-5 w-5'])
                                <span class="tabular-nums">18</span>
                            </span>
                        </div>
                        <p class="mt-2 truncate text-xs font-medium text-gray-400 dark:text-gray-500">Constituição Federal · Passo 2 de 4</p>
                    </div>

                    {{-- Texto: o bloco feito em cima, apagado, e o da vez --}}
                    <div class="px-3 pb-6 pt-3 sm:px-4">
                        <div class="flex max-h-[5.6rem] flex-col justify-end overflow-hidden opacity-60 [mask-image:linear-gradient(to_bottom,transparent,#000_65%)]">
                            <p class="text-lg leading-relaxed text-gray-400 dark:text-gray-600">
                                <span class="font-bold text-gray-500">Art. 5º</span> Todos são <span class="lp-done">iguais</span> perante a lei, sem distinção de qualquer natureza, garantindo-se aos brasileiros e aos estrangeiros residentes no País a inviolabilidade do direito à <span class="lp-done">vida</span>, à liberdade, à igualdade, à segurança e à propriedade, nos termos seguintes:
                            </p>
                        </div>
                        <p class="mt-5 text-xl font-medium leading-relaxed text-gray-900 dark:text-white">
                            <span class="font-bold text-black dark:text-white">I -</span> homens e mulheres são <span class="lp-slot lp-slot-1">iguais</span> em direitos e <span class="lp-slot lp-slot-2"><span class="lp-slot-dots">(...)</span><span class="lp-slot-word">obrigações</span></span>, nos termos desta Constituição;
                        </p>
                    </div>

                    {{-- Embaixo: as palavras e o Verificar, e depois a barra do resultado no lugar deles --}}
                    <div class="mt-auto grid">
                        <div class="lp-controls self-end border-t-2 border-gray-200 px-3 pb-5 dark:border-gray-800 sm:px-4 [grid-area:1/1]">
                            <div class="mb-5 flex flex-wrap gap-3 pt-4">
                                <span class="inline-flex rounded-lg"><span class="lp-chip">deveres</span></span>
                                <span class="inline-flex rounded-lg bg-gray-200 dark:bg-gray-700"><span class="lp-chip invisible">iguais</span></span>
                                <span class="inline-flex rounded-lg"><span class="lp-chip">garantias</span></span>
                                <span class="lp-bank-slot inline-flex rounded-lg"><span class="lp-chip lp-bank-word">obrigações</span></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="mz-btn mz-sm mz-second gap-2">@include('public.partials.icon', ['name' => 'refresh', 'class' => 'h-4 w-4']) Limpar</span>
                                <span class="lp-verify mz-btn mz-sm mz-main">Verificar</span>
                            </div>
                        </div>

                        <div class="lp-result border-t-2 border-green-200 bg-green-100 px-3 pb-5 pt-4 dark:border-green-900 dark:bg-green-950 sm:px-4 [grid-area:1/1]">
                            <div class="flex items-center gap-2.5">
                                <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-green-500 text-white">@include('public.partials.icon', ['name' => 'check', 'class' => 'h-4 w-4', 'stroke' => 3.5])</span>
                                <p class="text-lg font-bold text-green-700 dark:text-green-300">Você acertou!</p>
                            </div>
                            <div class="mt-2 text-sm text-green-800 dark:text-green-200">
                                <p class="mb-1 flex items-center gap-1 font-bold">Sequência de 3! @include('public.partials.icon', ['name' => 'battery-charging', 'class' => 'h-4 w-4']) +1</p>
                                <p>2 de 2 corretas</p>
                            </div>
                            <span class="mz-btn mz-lg mz-success mt-4 w-full">Continuar</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== Leis ===== --}}
    @php
        // Repete a lista até encher a tela, para a fileira nunca mostrar buraco.
        $lawRow = collect($laws)->values();
        while ($lawRow->isNotEmpty() && $lawRow->count() < 10) {
            $lawRow = $lawRow->concat($laws)->values();
        }
        $rows = [[$lawRow, 'mz-second', ''], [$lawRow->reverse()->values(), 'mz-tonal-brand', 'lp-marquee-reverse']];
    @endphp
    <section aria-label="Leis disponíveis" class="border-y-2 border-gray-100 bg-white py-6 dark:border-gray-800 dark:bg-gray-900">
        <div class="lp-marquee-wrap space-y-3 overflow-hidden">
            @foreach ($rows as $r => [$row, $variant, $extra])
                <div class="lp-marquee {{ $extra }} flex w-max gap-3" @if ($r) aria-hidden="true" @endif>
                    @foreach ($row->concat($row) as $i => $law)
                        @php $copy = $r || $i >= count($laws); @endphp
                        <a href="{{ route('public.law', ['slug' => $law['slug']]) }}" class="mz-btn mz-sm {{ $variant }} shrink-0" @if ($copy) tabindex="-1" @endif @if (! $r && $copy) aria-hidden="true" @endif>{{ $law['title'] }}</a>
                    @endforeach
                </div>
            @endforeach
        </div>
    </section>

    {{-- ===== Android ===== --}}
    <section id="android" class="scroll-mt-16 bg-blue-50 py-16 dark:bg-[#1e1e1e]">
        <div class="mx-auto flex max-w-5xl flex-col items-center gap-8 px-4 text-center sm:px-6 lg:flex-row lg:text-left">
            <div class="flex h-24 w-24 shrink-0 items-center justify-center rounded-3xl bg-blue-100 text-blue-600 dark:bg-gray-800 dark:text-blue-400 sm:h-32 sm:w-32">
                @include('public.partials.icon', ['name' => 'phone', 'class' => 'h-14 w-14 sm:h-16 sm:w-16'])
            </div>
            <div class="flex-1 space-y-3">
                <div class="flex items-center justify-center gap-3 lg:justify-start">
                    <h2 class="font-display text-2xl font-bold text-gray-800 dark:text-white sm:text-3xl">App Android disponível</h2>
                    <span class="rounded-full bg-blue-200 px-2.5 py-0.5 text-xs font-semibold text-blue-700 dark:bg-blue-800 dark:text-blue-300">Beta</span>
                </div>
                <p class="max-w-xl text-gray-600 dark:text-gray-300 sm:text-lg">
                    Baixe o Memorize Direito no seu Android e estude a lei seca onde estiver, com o mesmo progresso da web. No iPhone, jogue pelo navegador.
                </p>
            </div>
            <a href="/memorize-app.apk" download class="mz-btn mz-lg mz-second shrink-0 gap-3">
                @include('public.partials.icon', ['name' => 'download', 'class' => 'h-6 w-6']) Baixar grátis
            </a>
        </div>
    </section>

    {{-- ===== Como funciona: a trilha ===== --}}
    <section id="como-funciona" class="scroll-mt-16 bg-white py-20 dark:bg-gray-900">
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <div class="mb-14 text-center">
                <h2 class="font-display text-4xl font-bold text-gray-800 dark:text-white sm:text-5xl">
                    Como o <span class="lp-mark">Memorize Direito</span> funciona?
                </h2>
                <p class="mx-auto mt-5 max-w-3xl text-xl text-gray-600 dark:text-gray-300">A lei na ordem do código, em fases curtas, com aula, questões de banca e prova no fim de cada etapa.</p>
            </div>

            <div class="grid items-center gap-12 lg:grid-cols-2">
                <div>
                    <h3 class="font-display text-3xl font-bold text-gray-800 dark:text-white sm:text-4xl">
                        Uma trilha que <span class="lp-mark">não te deixa parar</span>
                    </h3>
                    <p class="mt-4 text-lg text-gray-600 dark:text-gray-300">Cada fase concluída pinta o caminho e destrava a próxima. Quatro fases fecham um quadrado, e cada etapa termina no Dia da prova.</p>
                    <ul class="mt-8 space-y-4">
                        @foreach ([
                            ['Fases curtas', 'Dez dispositivos por fase. Cabem no intervalo do café.'],
                            ['Desafio do quadrado', 'A aula do trecho e questões no estilo da banca, depois das fases.'],
                            ['Várias leis ao mesmo tempo', 'As leis se alternam na trilha, como num edital de verdade.'],
                        ] as [$title, $text])
                            <li class="rounded-2xl border-2 border-gray-200 bg-white px-5 py-4 dark:border-gray-700 dark:bg-gray-800">
                                <h4 class="font-bold text-gray-800 dark:text-white">{{ $title }}</h4>
                                <p class="text-gray-600 dark:text-gray-300">{{ $text }}</p>
                            </li>
                        @endforeach
                    </ul>
                </div>

                {{-- O mapa, como em BetaPlay/Map.vue, com U = 50: quadrados de 1,5U nas colunas 3, 5, 3
                     e 1, uma linha a cada 2,6U, caminho em cotovelo; o fichamento ao lado do 2º quadrado
                     e o Dia da prova ao lado do último, ligado por um pontilhado. --}}
                <div class="flex justify-center" aria-hidden="true">
                    <div class="w-full max-w-[336px] rounded-3xl border-2 border-gray-200 bg-gray-50 p-2 dark:border-gray-700 dark:bg-gray-900 sm:p-4">
                        <div class="lp-section-card rounded-2xl border-2 border-gray-200 bg-white px-5 py-4 dark:border-gray-700 dark:bg-gray-800">
                            <p class="text-sm text-gray-500 dark:text-gray-400">Etapa 1</p>
                            <p class="mt-0.5 truncate text-lg font-bold leading-snug text-gray-900 dark:text-white">Constituição Federal</p>
                            <div class="mt-3 h-2 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700">
                                <div class="h-full w-[62%] rounded-full bg-green-500"></div>
                            </div>
                        </div>

                        <div class="relative mx-auto h-[540px] w-[300px]">
                            <svg class="absolute inset-0" width="300" height="540" viewBox="0 0 300 540" fill="none" stroke-linecap="round" stroke-width="10">
                                <path d="M 150 75 H 225 Q 250 75 250 100 V 205" class="stroke-green-300 dark:stroke-green-800"/>
                                <path d="M 250 205 V 310 Q 250 335 225 335 H 150" class="stroke-green-300 dark:stroke-green-800"/>
                                <path d="M 150 335 H 75 Q 50 335 50 360 V 465" class="stroke-gray-200 dark:stroke-gray-700"/>
                                <path d="M 50 465 H 175" stroke-dasharray="0 19" class="stroke-gray-200 dark:stroke-gray-700"/>
                            </svg>

                            {{-- Quadrados concluídos --}}
                            @foreach ([[150, 75], [250, 205]] as [$x, $y])
                                <span class="lp-node" style="left: {{ $x }}px; top: {{ $y }}px">
                                    <span class="lp-face lp-face-done">@include('public.partials.icon', ['name' => 'check', 'class' => 'h-2/5 w-2/5', 'stroke' => 3.5])</span>
                                </span>
                            @endforeach

                            {{-- Fichamento: 7 dos 10 liberados pelas fases da etapa --}}
                            <span class="lp-node" style="left: 125px; top: 205px">
                                <span class="lp-face lp-face-fich">
                                    <svg class="absolute h-[78%] w-[78%]" viewBox="0 0 80 80"><circle cx="40" cy="40" r="30" fill="none" stroke-width="7" class="lp-fich-track"/><circle cx="40" cy="40" r="30" fill="none" stroke-width="7" stroke-linecap="round" class="lp-fich-ring" stroke-dasharray="188.5" stroke-dashoffset="56.5" transform="rotate(-90 40 40)"/></svg>
                                    <span class="relative text-[15px] font-bold">7/10</span>
                                </span>
                            </span>

                            {{-- Quadrado atual: 2 de 4 passos --}}
                            <span class="lp-node lp-node-current" style="left: 150px; top: 335px">
                                <span class="lp-frame"></span>
                                <span class="lp-face lp-face-current">
                                    <svg class="absolute h-[78%] w-[78%]" viewBox="0 0 80 80"><circle cx="40" cy="40" r="30" fill="none" stroke-width="7" class="stroke-blue-700"/><circle cx="40" cy="40" r="30" fill="none" stroke-width="7" stroke-linecap="round" class="stroke-white" stroke-dasharray="188.5" stroke-dashoffset="94.25" transform="rotate(-90 40 40)"/></svg>
                                    <span class="relative text-[15px] font-bold text-white">2/4</span>
                                </span>
                            </span>

                            {{-- Bloqueados: o último quadrado e o Dia da prova da etapa --}}
                            <span class="lp-node" style="left: 50px; top: 465px">
                                <span class="lp-face lp-face-locked">@include('public.partials.icon', ['name' => 'lock', 'class' => 'h-1/3 w-1/3', 'stroke' => 2.5])</span>
                            </span>
                            <span class="lp-node" style="left: 175px; top: 465px">
                                <span class="lp-face lp-face-locked">@include('public.partials.icon', ['name' => 'timer', 'class' => 'h-2/5 w-2/5', 'stroke' => 2.5])</span>
                            </span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    {{-- ===== Aula com leitura guiada ===== --}}
    <section class="bg-gray-50 py-20 dark:bg-[#1e1e1e]">
        <div class="mx-auto grid max-w-6xl items-center gap-12 px-4 sm:px-6 lg:grid-cols-2">
            {{-- A leitura guiada, desenhada em HTML: o trecho lido acende e o resto fica apagado --}}
            <div class="order-2 flex justify-center lg:order-1" aria-hidden="true">
                <div class="relative w-full max-w-[460px] rounded-3xl border-2 border-gray-200 bg-white p-6 pr-20 shadow-[0_8px_0_theme(colors.gray.200)] dark:border-gray-700 dark:bg-gray-800 dark:shadow-[0_8px_0_theme(colors.gray.700)]">
                    <p class="text-xs font-bold uppercase tracking-wide text-purple-600 dark:text-purple-300">Aula · Código Penal</p>
                    <p class="mt-1 font-display text-xl font-bold text-gray-900 dark:text-white">Roubo próprio e impróprio</p>
                    <p class="lp-reading mt-4 text-[1.1rem] leading-[1.75] text-gray-900 dark:text-gray-100">
                        @foreach ($reading as $i => $chunk)<span style="--i: {{ $i }}">{{ $chunk }}</span> @endforeach
                    </p>
                    <p class="mt-4 rounded-xl border-l-4 border-brand bg-brand-soft/60 px-3 py-2 text-sm text-gray-800 dark:bg-yellow-900/30 dark:text-gray-100"><strong>Na prova.</strong> A banca troca a ordem: violência depois da subtração ainda é roubo.</p>

                    <div class="absolute right-3 top-6 flex flex-col items-center gap-1 rounded-xl border-2 border-gray-200 bg-white p-1 dark:border-gray-700 dark:bg-gray-800">
                        <span class="mz-btn mz-sm mz-main h-9 w-9 p-0">@include('public.partials.icon', ['name' => 'play', 'fill' => true, 'class' => 'h-4 w-4'])</span>
                        <span class="mz-btn mz-sm mz-tonal h-9 w-9 p-0">@include('public.partials.icon', ['name' => 'plus', 'class' => 'h-4 w-4'])</span>
                        <span class="flex flex-col items-center py-0.5 leading-none"><span class="text-xs font-bold text-gray-900 dark:text-white">240</span><span class="mt-0.5 text-[9px] text-gray-500 dark:text-gray-400">ppm</span></span>
                        <span class="mz-btn mz-sm mz-tonal h-9 w-9 p-0">@include('public.partials.icon', ['name' => 'minus', 'class' => 'h-4 w-4'])</span>
                        <span class="mz-btn mz-sm mz-tonal h-9 w-9 p-0">@include('public.partials.icon', ['name' => 'rows', 'class' => 'h-4 w-4'])</span>
                    </div>
                </div>
            </div>
            <div class="order-1 lg:order-2">
                <h2 class="font-display text-4xl font-bold text-gray-800 dark:text-white sm:text-5xl">
                    Uma aula para cada trecho, com <span class="lp-mark">leitura guiada</span>
                </h2>
                <p class="mt-5 text-xl text-gray-600 dark:text-gray-300">
                    Antes das questões, a aula explica o trecho com um caso para cada tema e as armadilhas da banca. A leitura guiada acende o texto no seu ritmo, de 100 a 800 palavras por minuto.
                </p>
                @if ($postsCount)
                    <a href="{{ route('public.studies') }}" class="mt-8 inline-flex items-center gap-1 font-semibold text-purple-600 transition-colors hover:text-purple-700 dark:text-purple-400 dark:hover:text-purple-300">
                        Ler as {{ $fmt($postsCount) }} aulas e fichamentos @include('public.partials.icon', ['name' => 'chevron-right', 'class' => 'h-4 w-4'])
                    </a>
                @endif
            </div>
        </div>
    </section>

    {{-- ===== Ranking ===== --}}
    <section class="bg-white py-20 dark:bg-gray-900">
        <div class="mx-auto grid max-w-6xl items-center gap-12 px-4 sm:px-6 lg:grid-cols-2">
            <div>
                <h2 class="font-display text-4xl font-bold text-gray-800 dark:text-white sm:text-5xl">
                    Cada artigo vale <span class="text-xp">XP</span>
                </h2>
                <p class="mt-5 text-xl text-gray-600 dark:text-gray-300">Suba no ranking estudando lei seca. Monte seu avatar, mantenha a ofensiva e conquiste as estrelas de cada disciplina.</p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <span class="inline-flex items-center gap-2 rounded-xl bg-blue-50 px-3 py-2 font-bold text-xp dark:bg-blue-950/50">@include('public.partials.icon', ['name' => 'zap', 'fill' => true, 'class' => 'h-4 w-4']) XP por fase</span>
                    <span class="inline-flex items-center gap-2 rounded-xl bg-orange-50 px-3 py-2 font-bold text-orange-600 dark:bg-orange-950/50 dark:text-orange-300">@include('public.partials.icon', ['name' => 'flame', 'fill' => true, 'class' => 'h-4 w-4']) Ofensiva diária</span>
                    <span class="inline-flex items-center gap-2 rounded-xl bg-yellow-50 px-3 py-2 font-bold text-yellow-700 dark:bg-yellow-950/50 dark:text-yellow-300">@include('public.partials.icon', ['name' => 'trophy', 'class' => 'h-4 w-4']) Ranking</span>
                </div>
            </div>

            {{-- O ranking, desenhado em HTML --}}
            <div class="w-full max-w-md justify-self-center rounded-3xl border-2 border-gray-200 bg-white p-5 shadow-[0_8px_0_theme(colors.gray.200)] dark:border-gray-700 dark:bg-gray-800 dark:shadow-[0_8px_0_theme(colors.gray.700)]" aria-hidden="true">
                <div class="mb-4 flex items-center justify-between">
                    <p class="font-display text-lg font-bold text-gray-900 dark:text-white">Ranking da semana</p>
                    <span class="rounded-lg bg-gray-100 px-2 py-1 text-xs font-bold text-gray-500 dark:bg-gray-700 dark:text-gray-300">faltam 3 dias</span>
                </div>
                <ol class="space-y-2">
                    @foreach ([
                        ['Marina', 'M', 'bg-pink-400', 1240, 'text-yellow-500'],
                        ['Rafael', 'R', 'bg-blue-500', 1180, 'text-gray-400'],
                        ['Júlia', 'J', 'bg-amber-400', 995, 'text-orange-400'],
                        ['Você', 'V', 'bg-green-500', 860, ''],
                        ['Pedro', 'P', 'bg-purple-500', 720, ''],
                    ] as $i => [$name, $letter, $color, $xp, $medal])
                        <li class="flex items-center gap-3 rounded-2xl px-3 py-2 {{ $name === 'Você' ? 'border-2 border-blue-300 bg-blue-50 dark:border-blue-800 dark:bg-blue-950/40' : '' }}">
                            <span class="w-6 text-center font-display font-bold {{ $medal ?: 'text-gray-400' }}">{{ $i + 1 }}</span>
                            <span class="flex h-10 w-10 items-center justify-center rounded-full font-display text-sm font-bold text-white {{ $color }}">{{ $letter }}</span>
                            <span class="flex-1 font-semibold text-gray-800 dark:text-gray-100">{{ $name }}</span>
                            <span class="flex items-center gap-1 font-bold tabular-nums text-xp">@include('public.partials.icon', ['name' => 'zap', 'fill' => true, 'class' => 'h-4 w-4']) {{ $fmt($xp) }}</span>
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>
    </section>

    {{-- ===== Pesquisa ===== --}}
    <section id="pesquisa" class="scroll-mt-16 bg-gray-50 py-20 dark:bg-[#1e1e1e]">
        <div class="mx-auto max-w-6xl px-4 sm:px-6">
            <h2 class="mb-12 text-center font-display text-3xl font-bold text-gray-800 dark:text-white sm:text-4xl">
                Dados que <span class="lp-mark">comprovam</span> a eficácia
            </h2>

            <div class="rounded-3xl border-2 border-gray-200 bg-white p-8 dark:border-gray-700 dark:bg-gray-800">
                <div class="grid items-center gap-8 lg:grid-cols-2">
                    <div class="text-center lg:text-left">
                        <p class="font-display text-6xl font-extrabold tabular-nums text-green-600 dark:text-green-400 sm:text-7xl">151</p>
                        <p class="mt-2 text-xl text-gray-600 dark:text-gray-300">de 194 juízes aprovados</p>
                        <h3 class="mt-6 font-display text-2xl font-bold text-gray-800 dark:text-white">Liam lei seca <span class="lp-mark">3 vezes ou mais</span> por semana</h3>
                        <p class="mt-4 leading-relaxed text-gray-600 dark:text-gray-300">
                            Na pesquisa da <strong>Magistratura Estadual em Foco</strong>, 142 juízes contaram que liam lei seca todos os dias, e outros 9 liam de três a cinco vezes por semana. Só 23 deixavam para o mês antes da prova.
                        </p>
                        <a href="https://magistraturaestadualemfoco.com/pesquisa" target="_blank" rel="noopener noreferrer" class="mt-6 inline-flex items-center gap-1 font-medium text-green-600 transition-colors hover:text-green-700 dark:text-green-400 dark:hover:text-green-300">
                            Consultar pesquisa completa @include('public.partials.icon', ['name' => 'chevron-right', 'class' => 'h-4 w-4'])
                        </a>
                    </div>
                    <div class="flex justify-center">
                        <div class="relative h-64 w-64">
                            <svg class="absolute inset-0 h-full w-full -rotate-90" viewBox="0 0 200 200" aria-hidden="true">
                                <circle cx="100" cy="100" r="90" fill="none" stroke-width="16" class="stroke-gray-100 dark:stroke-gray-700"/>
                                <circle cx="100" cy="100" r="90" fill="none" stroke-width="16" stroke-linecap="round" class="lp-ring stroke-green-500 dark:stroke-green-400" stroke-dasharray="565.48" stroke-dashoffset="125.3" data-ring/>
                            </svg>
                            <div class="absolute inset-0 flex flex-col items-center justify-center text-center">
                                <p class="font-display text-4xl font-extrabold text-green-700 dark:text-green-400">77,8%</p>
                                <p class="text-sm font-medium text-green-600 dark:text-green-300">dos aprovados</p>
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">liam 3 ou mais vezes<br>por semana</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-6 flex flex-col items-center gap-4 rounded-3xl bg-gray-900 p-8 text-center text-white dark:bg-gray-800 sm:flex-row sm:gap-8 sm:text-left">
                <p class="shrink-0 font-display text-6xl font-extrabold text-brand">89%</p>
                <p class="text-lg leading-relaxed text-gray-200">Um estudo recente destacou que <strong class="text-white">89% das questões</strong> que caem em provas de concurso são advindas de <strong class="text-white">lei seca</strong>.</p>
            </div>
        </div>
    </section>

    {{-- ===== Aulas ===== --}}
    @if ($latestPosts->isNotEmpty())
        <section class="bg-white py-20 dark:bg-gray-900">
            <div class="mx-auto max-w-6xl px-4 sm:px-6">
                <div class="flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h2 class="font-display text-3xl font-bold text-gray-800 dark:text-white sm:text-4xl">Aulas para ler antes de jogar</h2>
                        <p class="mt-3 text-lg text-gray-600 dark:text-gray-300">Abertas a todos: comece a ler aqui e continue com a conta grátis.</p>
                    </div>
                    <a href="{{ route('public.studies') }}" class="mz-btn mz-md mz-second">Ver todas</a>
                </div>
                <ul class="mt-8 grid gap-4 md:grid-cols-3">
                    @foreach ($latestPosts as $post)
                        <li>@include('public.studies.card', ['post' => $post])</li>
                    @endforeach
                </ul>
            </div>
        </section>
    @endif

    {{-- ===== Perguntas ===== --}}
    <section id="perguntas" class="scroll-mt-16 bg-gray-50 py-20 dark:bg-[#1e1e1e]">
        <div class="mx-auto max-w-3xl px-4 sm:px-6">
            <div class="mb-12 text-center">
                <h2 class="font-display text-3xl font-bold text-gray-800 dark:text-white sm:text-4xl">Perguntas <span class="lp-mark">frequentes</span></h2>
                <p class="mt-4 text-xl text-gray-600 dark:text-gray-300">Tire suas dúvidas sobre a plataforma</p>
            </div>
            <div class="space-y-3">
                @foreach ($faqs as [$question, $answer])
                    <details class="faq rounded-2xl border-2 border-gray-200 bg-white open:border-green-300 open:bg-green-50/60 dark:border-gray-700 dark:bg-gray-800 dark:open:border-green-900 dark:open:bg-green-950/20" @if ($loop->first) open @endif>
                        <summary class="flex items-center justify-between gap-4 p-5 font-bold text-gray-800 transition-colors hover:text-green-600 dark:text-white dark:hover:text-green-400">
                            {{ $question }}
                            <svg class="faq-sinal h-5 w-5 shrink-0 transition-transform" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                        </summary>
                        <p class="px-5 pb-5 leading-relaxed text-gray-600 dark:text-gray-300">{{ $answer }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    {{-- ===== Chamada final ===== --}}
    <section class="bg-gray-900 py-20 text-white dark:border-t dark:border-gray-800">
        <div class="mx-auto max-w-4xl px-4 text-center sm:px-6">
            <h2 class="font-display text-4xl font-extrabold sm:text-6xl">
                Comece a estudar <span class="lp-mark lp-mark-on-dark">hoje mesmo!</span>
            </h2>
            <p class="mx-auto mt-6 max-w-2xl text-xl leading-relaxed text-gray-300">Junte-se aos estudantes que já descobriram uma nova forma de aprender a lei seca.</p>
            <div class="mt-10">
                <a href="{{ route('register') }}" rel="nofollow" class="mz-btn mz-lg mz-main px-10 text-xl">Começar gratuitamente</a>
            </div>
            <ul class="mt-10 flex flex-wrap justify-center gap-8 text-sm text-gray-300">
                @foreach (['Acesso gratuito', 'Sem compromisso', 'No celular e no computador'] as $item)
                    <li class="flex items-center gap-2">@include('public.partials.icon', ['name' => 'check-circle', 'class' => 'h-5 w-5']) {{ $item }}</li>
                @endforeach
            </ul>
        </div>
    </section>

    {{-- O anel da pesquisa enche quando aparece na tela (o único JavaScript da página) --}}
    <script>
        (function () {
            var ring = document.querySelector('[data-ring]');
            if (!ring || !('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            ring.classList.add('is-waiting');
            new IntersectionObserver(function (entries, observer) {
                if (entries[0].isIntersecting) {
                    ring.classList.remove('is-waiting');
                    observer.disconnect();
                }
            }, { threshold: 0.4 }).observe(ring);
        })();
    </script>
@endsection
