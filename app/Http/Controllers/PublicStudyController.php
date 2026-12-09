<?php

namespace App\Http\Controllers;

use App\Models\Legislation;
use App\Services\OutlineService;
use App\Services\PublicLawService;
use App\Services\PublicQuestionService;
use App\Services\PublicStudyService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * A área de estudos (/estudos), em Blade: as aulas e os fichamentos do mapa como posts, cada um
 * ligado aos artigos que comenta. Quem não entrou lê o começo do texto e é chamado a criar a
 * conta; quem entrou lê tudo. As regras (o que aparece, o corte) ficam em PublicStudyService.
 */
class PublicStudyController extends Controller
{
    public function __construct(
        private PublicLawService $laws,
        private PublicStudyService $studies,
        private PublicQuestionService $questions,
        private OutlineService $outline,
    ) {}

    public function index()
    {
        $posts = $this->studies->posts();
        $laws = $posts->groupBy('law_id')
            ->map(fn (Collection $items) => [
                'slug' => $items[0]['law_slug'],
                'title' => $items[0]['law_title'],
                'aulas' => $items->where('type', PublicStudyService::TYPE_AULA)->count(),
                'fichamentos' => $items->where('type', PublicStudyService::TYPE_FICHAMENTO)->count(),
            ])
            ->sortBy('title')
            ->values();

        return view('public.studies.index', [
            'laws' => $laws,
            'latest' => $this->studies->latest(6, PublicStudyService::TYPE_AULA),
            'total' => $posts->count(),
            'meta' => [
                'title' => 'Aulas e fichamentos de lei seca para concursos e OAB | Memorize Direito',
                'description' => 'Aulas e fichamentos dos artigos da Constituição, do Código Penal, do Código Civil e de outras leis, escritos para a prova: o que a banca cobra e as armadilhas de cada tema.',
                'canonical' => route('public.studies'),
                'json_ld' => [
                    '@context' => 'https://schema.org',
                    '@type' => 'CollectionPage',
                    'name' => 'Estudos',
                    'url' => route('public.studies'),
                    'inLanguage' => 'pt-BR',
                    'hasPart' => $laws->map(fn ($law) => [
                        '@type' => 'CollectionPage',
                        'name' => "Aulas e fichamentos: {$law['title']}",
                        'url' => route('public.studies.law', ['law' => $law['slug']]),
                    ])->all(),
                ],
            ],
        ]);
    }

    public function law(Request $request, string $law)
    {
        $legislation = $this->laws->findLaw($law);
        abort_unless($legislation, 404);

        $posts = $this->studies->forLaw($legislation->id);
        abort_if($posts->isEmpty(), 404);

        $lastPage = max(1, (int) ceil($posts->count() / PublicStudyService::PER_PAGE));
        $page = (int) $request->query('pagina', 1);
        if ($page < 1 || $page > $lastPage || ($request->has('pagina') && $page === 1)) {
            return redirect()->route('public.studies.law', ['law' => $legislation->slug], 301);
        }

        $slice = $posts->forPage($page, PublicStudyService::PER_PAGE)->values()
            ->map(fn ($post) => $post + ['range' => $this->range($legislation, $post)]);
        $of = $this->laws->of($legislation);
        $url = fn (int $n) => route('public.studies.law', array_filter(['law' => $legislation->slug, 'pagina' => $n > 1 ? $n : null]));
        $suffix = $page > 1 ? " (página {$page})" : '';

        return view('public.studies.law', [
            'law' => $legislation,
            'of' => $of,
            'posts' => $slice,
            'aulas' => $posts->where('type', PublicStudyService::TYPE_AULA)->count(),
            'fichamentos' => $posts->where('type', PublicStudyService::TYPE_FICHAMENTO)->count(),
            'page' => $page,
            'lastPage' => $lastPage,
            'pageUrl' => $url,
            'meta' => [
                'title' => "Aulas e fichamentos {$of} {$legislation->title}{$suffix} | Memorize Direito",
                'description' => $this->laws->excerpt("{$posts->count()} aulas e fichamentos {$of} {$legislation->title}, na ordem dos artigos, escritos para concursos e OAB."),
                'canonical' => $url($page),
                'prev' => $page > 1 ? $url($page - 1) : null,
                'next' => $page < $lastPage ? $url($page + 1) : null,
                'json_ld' => [
                    '@context' => 'https://schema.org',
                    '@graph' => [
                        [
                            '@type' => 'CollectionPage',
                            'name' => "Aulas e fichamentos {$of} {$legislation->title}",
                            'url' => $url($page),
                            'inLanguage' => 'pt-BR',
                            'about' => ['@type' => 'Legislation', 'name' => $legislation->title, 'url' => route('public.law', ['slug' => $legislation->slug])],
                        ],
                        $this->breadcrumbs([['Estudos', route('public.studies')], [$legislation->title, $url(1)]]),
                    ],
                ],
            ],
        ]);
    }

    public function show(Request $request, string $law, string $slug)
    {
        $post = $this->studies->find($law, $slug);
        abort_unless($post, 404);

        $legislation = $this->laws->findLaw($law);
        abort_unless($legislation, 404);

        $model = $post['model'];
        $guest = ! auth()->check();
        $text = $this->studies->html($model, $guest);
        $of = $this->laws->of($legislation);
        $typeLabel = PublicStudyService::typeLabel($post['type']);
        $canonical = route('public.study', ['law' => $legislation->slug, 'slug' => $post['slug']]);
        $articles = $this->studies->articles($model, $legislation);

        // A aula traz as questões dela; o fichamento, as das aulas sobre os mesmos artigos
        $questions = $post['type'] === PublicStudyService::TYPE_AULA
            ? $this->questions->forMaterial($post['id'])
            : $this->questions->forArticles($legislation->id, array_column($articles, 'key'));

        $siblings = $this->studies->forLaw($legislation->id);
        $index = $siblings->search(fn ($p) => $p['type'] === $post['type'] && $p['id'] === $post['id']);
        $previous = $index > 0 ? $siblings[$index - 1] : null;
        $next = $siblings[$index + 1] ?? null;

        unset($post['model']);

        return view('public.studies.show', [
            'post' => $post,
            'law' => $legislation,
            'of' => $of,
            'typeLabel' => $typeLabel,
            'html' => $text['html'],
            'truncated' => $text['truncated'],
            'articles' => $articles,
            'questions' => $this->questions->present($questions, $request),
            // Os assuntos do sumário (só das disciplinas visíveis); o tipo do post é o do item
            'topics' => $this->outline->publicTopics($post['type'], [$post['id']])[$post['id']] ?? [],
            'previous' => $previous,
            'next' => $next,
            'related' => $siblings->filter(fn ($p) => $p['type'] !== $post['type'] && $p['to'] >= $post['from'] && $p['from'] <= $post['to'])->take(4)->values(),
            'meta' => [
                'title' => "{$post['title']} | {$typeLabel} {$of} {$legislation->title}",
                'description' => $post['excerpt'],
                'canonical' => $canonical,
                'robots' => PublicQuestionService::answering($request) ? 'noindex, follow' : null,
                'type' => 'article',
                'json_ld' => [
                    '@context' => 'https://schema.org',
                    '@graph' => [
                        array_filter([
                            '@type' => 'Article',
                            'headline' => $post['title'],
                            'description' => $post['excerpt'],
                            'url' => $canonical,
                            'inLanguage' => 'pt-BR',
                            'datePublished' => $post['published_at'],
                            'dateModified' => $model->updated_at?->toAtomString(),
                            'author' => ['@type' => 'Organization', 'name' => 'Memorize Direito', 'url' => route('home')],
                            'publisher' => ['@type' => 'Organization', 'name' => 'Memorize Direito', 'url' => route('home')],
                            'about' => ['@type' => 'Legislation', 'name' => $legislation->title, 'url' => route('public.law', ['slug' => $legislation->slug])],
                            'isAccessibleForFree' => ! $text['truncated'],
                        ], fn ($value) => $value !== null),
                        $this->breadcrumbs([
                            ['Estudos', route('public.studies')],
                            [$legislation->title, route('public.studies.law', ['law' => $legislation->slug])],
                            [$post['title'], $canonical],
                        ]),
                    ],
                ],
            ],
        ]);
    }

    /** "Art. 121" ou "Arts. 121 a 128": os artigos do começo e do fim do post. */
    private function range(Legislation $law, array $post): ?string
    {
        // Trecho que começa antes do Art. 1º (o título da lei, a "Parte Geral") conta do primeiro
        $first = $this->laws->articleAt($law, $post['from']) ?? ($this->laws->articles($law)[0] ?? null);
        $last = $this->laws->articleAt($law, $post['to']);
        if (! $first) {
            return null;
        }
        if (! $last || $last['key'] === $first['key']) {
            return $first['label'];
        }

        return 'Arts. '.preg_replace('/^Art\.?\s*/u', '', $first['label']).' a '.preg_replace('/^Art\.?\s*/u', '', $last['label']);
    }

    private function breadcrumbs(array $items): array
    {
        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn ($item, $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $item[0],
                'item' => $item[1],
            ], $items, array_keys($items)),
        ];
    }
}
