{{-- Busca na lei (GET /buscar). $value opcional. --}}
<form action="{{ route('public.search') }}" method="get" role="search" class="flex gap-2">
    <label for="busca" class="sr-only">Buscar um artigo ou uma palavra</label>
    <input id="busca" type="search" name="q" value="{{ $value ?? '' }}" minlength="2" required
           placeholder="Ex.: art. 5, usucapião, habeas corpus"
           class="min-h-12 min-w-0 flex-1 rounded-xl border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-800 px-4 text-base text-gray-900 dark:text-white placeholder:text-gray-400 focus:border-gray-900 dark:focus:border-gray-300 focus:outline-none focus:ring-2 focus:ring-brand">
    <button type="submit" class="mz-btn mz-md mz-second">Buscar</button>
</form>
