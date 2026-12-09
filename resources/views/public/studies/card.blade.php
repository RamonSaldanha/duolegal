{{-- Cartão de um post da área de estudos. $post vem do PublicStudyService::posts(); com
     $post['range'] ("Arts. 121 a 128"), mostra os artigos no lugar do nome da lei. --}}
@php($isAula = $post['type'] === \App\Services\PublicStudyService::TYPE_AULA)
<article class="relative flex h-full flex-col rounded-2xl border border-gray-200 dark:border-gray-700 bg-white dark:bg-gray-800 p-6 transition-colors hover:border-gray-300 dark:hover:border-gray-600">
    <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
        <span class="rounded-md px-2 py-0.5 font-bold {{ $isAula ? 'bg-brand-soft text-brand-soft-ink' : 'bg-choice-soft text-choice-ink' }}">{{ $isAula ? 'Aula' : 'Fichamento' }}</span>
        <span class="text-gray-500 dark:text-gray-400">{{ $post['range'] ?? $post['law_title'] }} · {{ $post['minutes'] }} min</span>
    </p>
    <h3 class="mt-4 font-display text-xl font-bold leading-snug text-gray-900 dark:text-white">
        <a href="{{ route('public.study', ['law' => $post['law_slug'], 'slug' => $post['slug']]) }}" class="after:absolute after:inset-0 hover:underline">{{ $post['title'] }}</a>
    </h3>
    <p class="mt-3 flex-1 leading-relaxed text-gray-600 dark:text-gray-300">{{ $post['excerpt'] }}</p>
</article>
