{{-- Cartão de uma questão na lista (PublicQuestionService::all): os artigos, a banca e o começo do enunciado. --}}
<article class="relative flex h-full flex-col rounded-2xl border border-gray-200 bg-white p-6 transition-colors hover:border-gray-300 dark:border-gray-700 dark:bg-gray-800 dark:hover:border-gray-600">
    <p class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm">
        <span class="rounded-md bg-choice-soft px-2 py-0.5 font-bold text-choice-ink">{{ $question['type'] === 'true_false' ? 'Certo ou errado' : 'Múltipla escolha' }}</span>
        <span class="text-gray-500 dark:text-gray-400">{{ collect($question['articles'])->pluck('label')->take(3)->implode(', ') ?: $question['law_title'] }} · {{ $boards[$question['board']] ?? $question['board'] }}</span>
    </p>
    <h3 class="mt-4 flex-1 leading-relaxed text-gray-900 dark:text-white">
        <a href="{{ route('public.question', ['law' => $question['law_slug'], 'slug' => $question['slug']]) }}" class="after:absolute after:inset-0 hover:underline">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', $question['statement']), 220) }}</a>
    </h3>
</article>
