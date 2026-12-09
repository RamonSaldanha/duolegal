@php
    // As leis do rodapé: links fixos para as páginas mais buscadas (vêm do PublicLawService, em cache)
    $footerLaws = app(\App\Services\PublicLawService::class)->laws()->take(8);
@endphp
<footer class="bg-gray-900 text-white dark:border-t dark:border-gray-800">
    <div class="mx-auto grid max-w-7xl gap-10 px-4 py-12 sm:grid-cols-2 sm:px-6 lg:grid-cols-4">
        <div>
            <img src="/img/logomemorize.svg" alt="Memorize Direito" width="134" height="80" class="h-20 w-[134px]" loading="lazy">
            <p class="mt-4 text-sm leading-relaxed text-gray-400">Lei seca em fases curtas, para quem estuda para concursos e para a OAB.</p>
            <div class="mt-5 flex gap-4">
                <a href="https://www.instagram.com/memorizedireitoapp/" target="_blank" rel="noopener noreferrer" class="text-gray-400 transition-colors hover:text-white" aria-label="Instagram">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="20" height="20" x="2" y="2" rx="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><path d="M17.5 6.5h.01"/></svg>
                </a>
                <a href="https://www.facebook.com/reel/1036534338539492" target="_blank" rel="noopener noreferrer" class="text-gray-400 transition-colors hover:text-white" aria-label="Facebook">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M18 2h-3a5 5 0 0 0-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 0 1 1-1h3z"/></svg>
                </a>
            </div>
        </div>
        <div class="lg:col-span-2">
            <h2 class="font-semibold text-white">Leis</h2>
            <ul class="mt-4 grid gap-x-6 gap-y-2 text-sm sm:grid-cols-2">
                @foreach ($footerLaws as $law)
                    <li><a href="{{ route('public.law', ['slug' => $law['slug']]) }}" class="text-gray-400 transition-colors hover:text-white">{{ $law['title'] }}</a></li>
                @endforeach
                <li><a href="{{ route('public.laws') }}" class="font-semibold text-gray-200 transition-colors hover:text-white">Todas as leis</a></li>
            </ul>
        </div>
        <div>
            <h2 class="font-semibold text-white">Links</h2>
            <ul class="mt-4 space-y-2 text-sm">
                <li><a href="{{ route('public.studies') }}" class="text-gray-400 transition-colors hover:text-white">Aulas e fichamentos</a></li>
                <li><a href="{{ route('public.questions') }}" class="text-gray-400 transition-colors hover:text-white">Questões</a></li>
                <li><a href="{{ route('public.search') }}" class="text-gray-400 transition-colors hover:text-white">Buscar na lei</a></li>
                <li><a href="{{ route('terms') }}" class="text-gray-400 transition-colors hover:text-white">Termos de uso</a></li>
                <li><a href="{{ route('privacy-policy') }}" class="text-gray-400 transition-colors hover:text-white">Políticas de privacidade</a></li>
                <li><a href="{{ route('cookies') }}" class="text-gray-400 transition-colors hover:text-white">Cookies</a></li>
            </ul>
        </div>
    </div>
    <div class="border-t border-gray-800">
        <p class="mx-auto max-w-7xl px-4 py-6 text-center text-sm text-gray-400 sm:px-6">© {{ date('Y') }} Memorize Direito. Todos os direitos reservados.</p>
    </div>
</footer>
