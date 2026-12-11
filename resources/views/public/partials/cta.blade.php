{{-- Faixa do fim das páginas públicas. $title e $text opcionais. --}}
<section class="bg-gray-900 text-white dark:border-t dark:border-gray-800">
    <div class="mx-auto max-w-3xl px-5 py-16 text-center">
        <h2 class="font-display text-3xl font-bold leading-tight sm:text-4xl">{{ $title ?? 'Estude a lei seca todo dia, alguns minutos por vez' }}</h2>
        <p class="mx-auto mt-4 max-w-xl text-lg text-gray-300">{{ $text ?? 'Complete as lacunas dos artigos, revise o que errou e leia as aulas de cada trecho. Começar é grátis.' }}</p>
        <div class="mt-8 flex flex-col items-center justify-center gap-4 sm:flex-row">
            @auth
                <a href="{{ route('play.map') }}" class="mz-btn mz-lg mz-main px-8">Continuar estudando</a>
            @else
                <a href="{{ route('register') }}" rel="nofollow" class="mz-btn mz-lg mz-main px-8">Criar conta grátis</a>
                <a href="{{ route('login') }}" rel="nofollow" class="font-semibold text-gray-300 underline-offset-4 hover:text-white hover:underline">Já tenho conta</a>
            @endauth
        </div>
    </div>
</section>
