{{--
    Layout das páginas públicas (landing, /leis, /estudos, /buscar). HTML feito no servidor, para
    o Google ler tudo sem rodar JavaScript. Carrega o public.css e as fontes (sem bloquear o
    texto): nada de Vue, Stripe ou AdSense. $meta: title, description, canonical e, se houver,
    robots, prev, next, type, image e json_ld (array ou lista de arrays do schema.org).
--}}
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $meta['title'] }}</title>
    <meta name="description" content="{{ $meta['description'] }}">
    <link rel="canonical" href="{{ $meta['canonical'] }}">
    @if (! empty($meta['prev']))<link rel="prev" href="{{ $meta['prev'] }}">@endif
    @if (! empty($meta['next']))<link rel="next" href="{{ $meta['next'] }}">@endif
    <meta name="robots" content="{{ $meta['robots'] ?? 'index, follow, max-snippet:-1, max-image-preview:large' }}">
    <meta name="theme-color" content="#f8f6f1" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#1b1a17" media="(prefers-color-scheme: dark)">
    <link rel="icon" href="/favicon.ico" sizes="any">

    {{-- O mesmo tema do site (Configurações > Aparência, ou o do aparelho), antes de pintar a página --}}
    <script>
        (function () {
            try {
                var a = localStorage.getItem('appearance') || 'system';
                if (a === 'dark' || (a === 'system' && matchMedia('(prefers-color-scheme: dark)').matches)) {
                    document.documentElement.classList.add('dark');
                }
            } catch (e) {}
        })();
    </script>

    <meta property="og:site_name" content="Memorize Direito">
    <meta property="og:locale" content="pt_BR">
    <meta property="og:type" content="{{ $meta['type'] ?? 'website' }}">
    <meta property="og:title" content="{{ $meta['title'] }}">
    <meta property="og:description" content="{{ $meta['description'] }}">
    <meta property="og:url" content="{{ $meta['canonical'] }}">
    <meta property="og:image" content="{{ $meta['image'] ?? url('/img/logotipo.png') }}">
    <meta name="twitter:card" content="summary">

    @vite('resources/css/public.css')

    {{-- Fontes sem bloquear: o texto aparece na fonte do aparelho e troca quando elas chegam --}}
    <link rel="preconnect" href="https://fonts.bunny.net" crossorigin>
    <link rel="stylesheet" href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700|poppins:600,700,800&display=swap" media="print" onload="this.media='all'">
    <noscript><link rel="stylesheet" href="https://fonts.bunny.net/css?family=instrument-sans:400,500,600,700|poppins:600,700,800&display=swap"></noscript>

    @if (! empty($meta['json_ld']))
        <script type="application/ld+json">{!! json_encode($meta['json_ld'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    @endif

    {{-- Meta Pixel, carregado depois da página (não atrasa o texto) --}}
    <script>
        window.addEventListener('load', function () {
            !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
            fbq('init', '2107356850051241');
            fbq('track', 'PageView');
        });
    </script>
</head>
<body class="min-h-screen bg-gray-50 text-gray-800 dark:bg-gray-900 dark:text-gray-100">
    <a href="#conteudo" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-gray-900 focus:px-4 focus:py-2 focus:text-white">Pular para o conteúdo</a>

    @include('public.partials.header')

    <main id="conteudo">
        @yield('content')
    </main>

    @include('public.partials.footer')
</body>
</html>
