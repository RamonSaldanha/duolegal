<?php

namespace App\Http\Controllers;

use App\Models\LawArticle;
use App\Models\LegalReference;
use App\Models\Legislation;
use App\Models\LegislationSegment;
use App\Services\OutlineService;
use App\Services\PublicLawService;
use App\Services\PublicQuestionService;
use App\Services\PublicStudyService;
use Illuminate\Http\Request;

/**
 * As páginas abertas das leis (/leis), em Blade: HTML pronto do servidor, para o Google e
 * para quem chega sem conta. Mostram o texto da lei, cru, e levam às aulas e fichamentos
 * de cada artigo (/estudos).
 *
 * O texto vem do mapa (legislations e os blocos), o mesmo que a pessoa joga depois de
 * entrar; as regras de corte em artigos ficam em PublicLawService.
 *
 * Os endereços do sistema antigo (legal_references e law_articles) redirecionam (301)
 * para o mesmo lugar no novo; lei que só existe no antigo leva à lista de leis.
 */
class PublicController extends Controller
{
    public function __construct(
        private PublicLawService $laws,
        private PublicStudyService $studies,
        private PublicQuestionService $questions,
        private OutlineService $outline,
    ) {}

    public function index()
    {
        $laws = $this->laws->laws();
        $postsByLaw = $this->studies->posts()->countBy('law_id');

        return view('public.laws.index', [
            'laws' => $laws->map(fn ($law) => $law + ['posts_count' => $postsByLaw[$law['id']] ?? 0]),
            'totalArticles' => $laws->sum('articles_count'),
            'meta' => [
                'title' => 'Lei seca atualizada: leia as leis artigo por artigo | Memorize Direito',
                'description' => 'Constituição Federal, Código Civil, Código Penal, CPC, CPP, CLT e mais: o texto de cada lei, artigo por artigo, com aulas e fichamentos para concursos e OAB.',
                'canonical' => route('public.laws'),
                'json_ld' => [
                    '@context' => 'https://schema.org',
                    '@type' => 'CollectionPage',
                    'name' => 'Leis',
                    'url' => route('public.laws'),
                    'inLanguage' => 'pt-BR',
                    'hasPart' => $laws->map(fn ($law) => [
                        '@type' => 'Legislation',
                        'name' => $law['title'],
                        'url' => route('public.law', ['slug' => $law['slug']]),
                    ])->values()->all(),
                ],
            ],
        ]);
    }

    public function showLaw(Request $request, string $slug)
    {
        $law = $this->laws->findLaw($slug);
        if (! $law) {
            return $this->legacyLawRedirect($slug);
        }

        $articles = $this->laws->articles($law);
        $lastPage = max(1, (int) ceil(count($articles) / PublicLawService::ARTICLES_PER_PAGE));
        $page = (int) $request->query('pagina', 1);

        if ($page < 1 || $page > $lastPage || ($request->has('pagina') && $page === 1)) {
            // Uma página só por endereço: ?pagina=1 e números fora da lista voltam para a lei
            return redirect()->route('public.law', ['slug' => $law->slug], 301);
        }

        $slice = array_slice($articles, ($page - 1) * PublicLawService::ARTICLES_PER_PAGE, PublicLawService::ARTICLES_PER_PAGE);
        $first = $slice[0]['label'] ?? null;
        $last = $slice ? end($slice)['label'] : null;
        $suffix = $page > 1 ? " ({$first} a {$last})" : '';
        $of = $this->laws->of($law);

        return view('public.laws.show', [
            'law' => $law,
            'of' => $of,
            'articles' => $slice,
            'lawText' => $this->laws->lawText($law, $slice, $page === 1),
            'page' => $page,
            'lastPage' => $lastPage,
            'total' => count($articles),
            'from' => ($page - 1) * PublicLawService::ARTICLES_PER_PAGE + 1,
            'postsCount' => $this->studies->forLaw($law->id)->count(),
            'pageUrl' => fn (int $n) => $this->lawUrl($law, $n),
            'meta' => [
                'title' => "{$law->title}: texto completo, artigo por artigo{$suffix}",
                'description' => $this->laws->excerpt('Leia os '.count($articles)." artigos {$of} {$law->title}, artigo por artigo, com aulas e fichamentos para concursos e OAB."),
                'canonical' => $this->lawUrl($law, $page),
                'prev' => $page > 1 ? $this->lawUrl($law, $page - 1) : null,
                'next' => $page < $lastPage ? $this->lawUrl($law, $page + 1) : null,
                'json_ld' => [
                    '@context' => 'https://schema.org',
                    '@graph' => [
                        array_filter([
                            '@type' => 'Legislation',
                            'name' => $law->title,
                            'url' => route('public.law', ['slug' => $law->slug]),
                            'inLanguage' => 'pt-BR',
                            'legislationJurisdiction' => 'BR',
                            'sameAs' => $law->source_url,
                        ]),
                        $this->breadcrumbs([['Leis', route('public.laws')], [$law->title, route('public.law', ['slug' => $law->slug])]]),
                    ],
                ],
            ],
        ]);
    }

    public function showArticle(Request $request, string $slug, string $article)
    {
        $law = $this->laws->findLaw($slug);
        if (! $law) {
            return $this->legacyLawRedirect($slug);
        }

        $found = $this->laws->findArticle($law, $article);
        if (! $found) {
            // Endereço do sistema antigo (art-5-igualdade): vai para o mesmo número no novo
            $key = $this->laws->keyForLegacyArticle($law, $article);
            if ($key) {
                return redirect()->route('public.article', ['slug' => $law->slug, 'article' => $key], 301);
            }

            abort_unless(LawArticle::where('slug', $article)->exists(), 404);

            return redirect()->route('public.law', ['slug' => $law->slug], 301);
        }

        // Os blocos como o jogo os divide (sem o título da lei que a importação deixou no fim);
        // o rótulo de cada um, fora o do caput, leva à página dele
        $blocks = collect($this->laws->dispositivos($law, $found))->map(fn (array $item, int $i) => [
            'type' => $item['segment']->segment_type,
            'key' => $item['key'],
            'full' => $item['text'],
            'historical' => $item['historical'],
        ] + $this->laws->splitLabel($item, $i === 0));
        $text = $this->laws->clean($blocks->pluck('full')->implode(' '));
        $of = $this->laws->of($law);
        $canonical = route('public.article', ['slug' => $law->slug, 'article' => $found['key']]);
        $page = intdiv($found['index'], PublicLawService::ARTICLES_PER_PAGE) + 1;

        return view('public.laws.article', [
            'law' => $law,
            'of' => $of,
            'article' => $found,
            'blocks' => $blocks,
            'posts' => $this->studies->forRange($law->id, $found['start'], $found['end']),
            'questions' => $this->questions->present($this->questions->forArticle($law->id, $found['key']), $request),
            // Os assuntos do sumário (só das disciplinas visíveis)
            'topics' => $this->outline->articleTopics($law, (int) $found['start']),
            'lawUrl' => $this->lawUrl($law, $page).'#art-'.$found['key'],
            'meta' => [
                'title' => "{$found['label']} {$of} {$law->title}",
                'description' => $this->laws->excerpt("{$found['label']} {$of} {$law->title}: ".mb_substr($text, mb_strlen($found['label'])), 158),
                'canonical' => $canonical,
                'robots' => PublicQuestionService::answering($request) ? 'noindex, follow' : null,
                'type' => 'article',
                'json_ld' => [
                    '@context' => 'https://schema.org',
                    '@graph' => [
                        [
                            '@type' => 'Legislation',
                            'name' => "{$found['label']} {$of} {$law->title}",
                            'url' => $canonical,
                            'inLanguage' => 'pt-BR',
                            'legislationJurisdiction' => 'BR',
                            'text' => $text,
                            'isPartOf' => ['@type' => 'Legislation', 'name' => $law->title, 'url' => route('public.law', ['slug' => $law->slug])],
                        ],
                        $this->breadcrumbs([
                            ['Leis', route('public.laws')],
                            [$law->title, route('public.law', ['slug' => $law->slug])],
                            [$found['label'], $canonical],
                        ]),
                    ],
                ],
            ],
        ]);
    }

    /**
     * Um bloco do artigo sozinho (/leis/codigo-penal/artigo/121/paragrafo-2-inciso-i), do jeito
     * que o jogo o divide. Mostra em cima o que ele completa (o caput e os dispositivos-pai).
     * O endereço que deixou de existir (o texto mudou) volta para o artigo.
     */
    public function showDispositivo(Request $request, string $slug, string $article, string $bloco)
    {
        $law = $this->laws->findLaw($slug);
        if (! $law) {
            return $this->legacyLawRedirect($slug);
        }

        $found = $this->laws->findArticle($law, $article);
        if (! $found) {
            return redirect()->route('public.law', ['slug' => $law->slug], 301);
        }

        $item = $this->laws->findDispositivo($law, $found, $bloco);
        if (! $item) {
            return redirect()->route('public.article', ['slug' => $law->slug, 'article' => $found['key']], 301);
        }

        $of = $this->laws->of($law);
        $articleUrl = route('public.article', ['slug' => $law->slug, 'article' => $found['key']]);
        $canonical = route('public.dispositivo', ['slug' => $law->slug, 'article' => $found['key'], 'bloco' => $item['key']]);
        $blockUrl = fn (array $other) => $other['key'] === null
            ? $articleUrl
            : route('public.dispositivo', ['slug' => $law->slug, 'article' => $found['key'], 'bloco' => $other['key']]);

        // O seguinte é o próximo bloco do artigo; no último, o artigo seguinte
        $next = $item['next']
            ? ['label' => $item['next']['title'], 'url' => $blockUrl($item['next'])]
            : ($found['next'] ? ['label' => $found['next']['label'], 'url' => route('public.article', ['slug' => $law->slug, 'article' => $found['next']['key']])] : null);
        $text = $this->laws->clean($item['text']);
        $start = $item['segment']->char_start;

        return view('public.laws.dispositivo', [
            'law' => $law,
            'of' => $of,
            'article' => $found,
            'item' => $item,
            'articleUrl' => $articleUrl,
            'lawUrl' => $this->lawUrl($law, intdiv($found['index'], PublicLawService::ARTICLES_PER_PAGE) + 1).'#art-'.$found['key'],
            'previous' => ['label' => $item['previous']['title'], 'url' => $blockUrl($item['previous'])],
            'next' => $next,
            'siblings' => collect($item['all'])->map(fn ($other) => ['label' => $other['key'] === null ? 'Caput' : ucfirst($other['label']), 'url' => $blockUrl($other), 'current' => $other['key'] === $item['key']]),
            'posts' => $this->studies->forRange($law->id, $start, $start + 1),
            'questions' => $this->questions->present($this->questions->forArticle($law->id, $found['key'], 3), $request),
            // Os assuntos do artigo de que o bloco faz parte
            'topics' => $this->outline->articleTopics($law, (int) $found['start']),
            'meta' => [
                'title' => "{$item['title']}, {$of} {$law->title}",
                'description' => $this->laws->excerpt("{$item['title']} {$of} {$law->title}: {$text}", 158),
                'canonical' => $canonical,
                'robots' => PublicQuestionService::answering($request) ? 'noindex, follow' : null,
                'type' => 'article',
                'json_ld' => [
                    '@context' => 'https://schema.org',
                    '@graph' => [
                        [
                            '@type' => 'Legislation',
                            'name' => "{$item['title']} {$of} {$law->title}",
                            'url' => $canonical,
                            'inLanguage' => 'pt-BR',
                            'legislationJurisdiction' => 'BR',
                            'text' => $text,
                            'isPartOf' => ['@type' => 'Legislation', 'name' => "{$found['label']} {$of} {$law->title}", 'url' => $articleUrl],
                        ],
                        $this->breadcrumbs([
                            ['Leis', route('public.laws')],
                            [$law->title, route('public.law', ['slug' => $law->slug])],
                            [$found['label'], $articleUrl],
                            [ucfirst($item['label']), $canonical],
                        ]),
                    ],
                ],
            ],
        ]);
    }

    public function search(Request $request)
    {
        $query = trim((string) $request->query('q', ''));
        $results = mb_strlen($query) >= 2 ? $this->searchArticles($query) : [];

        return view('public.search', [
            'query' => $query,
            'results' => $results,
            'meta' => [
                'title' => $query !== '' ? "Busca por \"{$query}\" na lei seca | Memorize Direito" : 'Buscar na lei seca | Memorize Direito',
                'description' => 'Busque um artigo ou uma palavra nas leis do Memorize Direito.',
                'canonical' => route('public.search'),
                // Resultado de busca não entra no Google (repete o conteúdo das páginas das leis)
                'robots' => $query !== '' ? 'noindex, follow' : null,
            ],
        ]);
    }

    /** BreadcrumbList do schema.org a partir de [nome, url]. */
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

    /** Endereço antigo por uuid da lei (legal_references). */
    public function redirectLaw(string $uuid)
    {
        $reference = LegalReference::where('uuid', $uuid)->firstOrFail();

        return $this->legacyLawRedirect($reference->slug);
    }

    /** Endereço antigo por uuid da lei e do artigo (law_articles). */
    public function redirectArticle(string $lawUuid, string $articleUuid)
    {
        $reference = LegalReference::where('uuid', $lawUuid)->firstOrFail();
        $article = LawArticle::where('uuid', $articleUuid)->where('legal_reference_id', $reference->id)->firstOrFail();

        $law = $this->laws->findLaw($reference->slug);
        if (! $law) {
            return redirect()->route('public.laws', [], 301);
        }

        $key = $article->slug ? $this->laws->keyForLegacyArticle($law, $article->slug) : null;

        return $key
            ? redirect()->route('public.article', ['slug' => $law->slug, 'article' => $key], 301)
            : redirect()->route('public.law', ['slug' => $law->slug], 301);
    }

    /**
     * Até 20 artigos que têm o termo, um por artigo. "art 5" ou "5" também acham o artigo
     * com esse número em cada lei.
     */
    private function searchArticles(string $query): array
    {
        $laws = Legislation::where('status', 'published')->whereNotNull('slug')->get()->keyBy('id');
        $results = [];

        if (preg_match('/^(?:art(?:igo)?\.?\s*)?(\d[\d.]*)(?:\s*[-–]\s*([a-z]{1,3}))?\s*[º°o]?$/iu', $query, $match)) {
            $key = str_replace('.', '', $match[1]).(! empty($match[2]) ? '-'.strtolower($match[2]) : '');
            foreach ($laws->sortBy('title') as $law) {
                if ($article = $this->laws->findArticle($law, $key)) {
                    $results[$law->slug.'/'.$key] = $this->searchResult($law, $article, $article['preview']);
                }
            }
        }

        $like = '%'.addcslashes($query, '%_\\').'%';
        $hits = LegislationSegment::whereIn('legislation_id', $laws->keys())
            ->where('is_block', true)
            ->where('original_text', 'like', $like)
            ->orderBy('legislation_id')
            ->orderBy('char_start')
            ->limit(200)
            ->get(['legislation_id', 'char_start', 'original_text']);

        foreach ($hits as $hit) {
            if (count($results) >= 20) {
                break;
            }

            $law = $laws[$hit->legislation_id];
            $article = $this->laws->articleAt($law, $hit->char_start);
            if (! $article) {
                continue;
            }

            $id = $law->slug.'/'.$article['key'];
            if (isset($results[$id])) {
                continue;
            }

            $results[$id] = $this->searchResult($law, $article, $this->around($hit->original_text, $query));
        }

        return array_values(array_slice($results, 0, 20));
    }

    private function searchResult(Legislation $law, array $article, string $preview): array
    {
        return [
            'id' => $law->slug.'/'.$article['key'],
            'law_title' => $law->title,
            'label' => $article['label'],
            'preview' => $preview,
            'url' => route('public.article', ['slug' => $law->slug, 'article' => $article['key']]),
        ];
    }

    /** O trecho do bloco em volta do termo buscado. */
    private function around(string $text, string $query): string
    {
        $text = $this->laws->clean($text);
        $at = mb_stripos($text, $query);
        if ($at === false || $at < 60) {
            return $this->laws->excerpt($text, 200);
        }

        return '…'.$this->laws->excerpt(mb_substr($text, $at - 60), 200);
    }

    /** Lei que não está no mapa novo: a do sistema antigo vai para a lista; o resto, 404. */
    private function legacyLawRedirect(string $slug)
    {
        $law = $this->laws->findLaw($slug);
        if ($law) {
            return redirect()->route('public.law', ['slug' => $law->slug], 301);
        }

        abort_unless(LegalReference::where('slug', $slug)->exists(), 404);

        return redirect()->route('public.laws', [], 301);
    }

    private function lawUrl(Legislation $law, int $page): string
    {
        return route('public.law', array_filter(['slug' => $law->slug, 'pagina' => $page > 1 ? $page : null]));
    }
}
