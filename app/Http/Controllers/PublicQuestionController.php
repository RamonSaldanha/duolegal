<?php

namespace App\Http\Controllers;

use App\Services\PublicLawService;
use App\Services\PublicQuestionService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * As questões das aulas em páginas próprias (/questoes), em Blade: a lista por lei e cada
 * questão sozinha, com o artigo que ela cita, a aula de onde vem e as outras do mesmo artigo.
 * O "Verificar" é o mesmo das outras páginas (PublicQuestionService::present): o gabarito só
 * sai para quem entrou e respondeu.
 */
class PublicQuestionController extends Controller
{
    public const PER_PAGE = 30;

    private const BOARDS = ['cebraspe' => 'Cebraspe', 'fgv' => 'FGV', 'fcc' => 'FCC', 'vunesp' => 'Vunesp'];

    public function __construct(private PublicLawService $laws, private PublicQuestionService $questions) {}

    public function index()
    {
        $laws = $this->questions->all()->groupBy('law_id')
            ->map(fn (Collection $items) => [
                'slug' => $items[0]['law_slug'],
                'title' => $items[0]['law_title'],
                'count' => $items->count(),
            ])
            ->sortBy('title')
            ->values();

        return view('public.questions.index', [
            'laws' => $laws,
            'total' => $laws->sum('count'),
            'meta' => [
                'title' => 'Questões de lei seca no estilo das bancas, por artigo | Memorize Direito',
                'description' => 'Questões inéditas no estilo Cebraspe, FGV, FCC e Vunesp sobre os artigos da Constituição, do Código Penal, do Código Civil e de outras leis, com gabarito comentado.',
                'canonical' => route('public.questions'),
                'json_ld' => [
                    '@context' => 'https://schema.org',
                    '@type' => 'CollectionPage',
                    'name' => 'Questões',
                    'url' => route('public.questions'),
                    'inLanguage' => 'pt-BR',
                    'hasPart' => $laws->map(fn ($law) => [
                        '@type' => 'CollectionPage',
                        'name' => "Questões: {$law['title']}",
                        'url' => route('public.questions.law', ['law' => $law['slug']]),
                    ])->all(),
                ],
            ],
        ]);
    }

    public function law(Request $request, string $law)
    {
        $legislation = $this->laws->findLaw($law);
        abort_unless($legislation, 404);

        $questions = $this->questions->forLaw($legislation->id);
        abort_if($questions->isEmpty(), 404);

        $lastPage = max(1, (int) ceil($questions->count() / self::PER_PAGE));
        $page = (int) $request->query('pagina', 1);
        if ($page < 1 || $page > $lastPage || ($request->has('pagina') && $page === 1)) {
            return redirect()->route('public.questions.law', ['law' => $legislation->slug], 301);
        }

        $of = $this->laws->of($legislation);
        $url = fn (int $n) => route('public.questions.law', array_filter(['law' => $legislation->slug, 'pagina' => $n > 1 ? $n : null]));
        $suffix = $page > 1 ? " (página {$page})" : '';

        return view('public.questions.law', [
            'law' => $legislation,
            'of' => $of,
            'questions' => $questions->forPage($page, self::PER_PAGE)->values(),
            'total' => $questions->count(),
            'from' => ($page - 1) * self::PER_PAGE + 1,
            'boards' => self::BOARDS,
            'page' => $page,
            'lastPage' => $lastPage,
            'pageUrl' => $url,
            'meta' => [
                'title' => "Questões {$of} {$legislation->title}{$suffix} | Memorize Direito",
                'description' => $this->laws->excerpt("{$questions->count()} questões {$of} {$legislation->title} no estilo das bancas, na ordem dos artigos, com gabarito comentado."),
                'canonical' => $url($page),
                'prev' => $page > 1 ? $url($page - 1) : null,
                'next' => $page < $lastPage ? $url($page + 1) : null,
                'json_ld' => [
                    '@context' => 'https://schema.org',
                    '@graph' => [
                        [
                            '@type' => 'CollectionPage',
                            'name' => "Questões {$of} {$legislation->title}",
                            'url' => $url($page),
                            'inLanguage' => 'pt-BR',
                            'about' => ['@type' => 'Legislation', 'name' => $legislation->title, 'url' => route('public.law', ['slug' => $legislation->slug])],
                        ],
                        $this->breadcrumbs([['Questões', route('public.questions')], [$legislation->title, $url(1)]]),
                    ],
                ],
            ],
        ]);
    }

    public function show(Request $request, string $law, string $slug)
    {
        $question = $this->questions->find($law, $slug);
        abort_unless($question, 404);

        if ($question['redirect']) {
            // O enunciado mudou (ou o endereço veio cortado): vai para o endereço de agora
            return redirect()->route('public.question', ['law' => $law, 'slug' => $question['slug']] + $request->query(), 301);
        }

        $legislation = $this->laws->findLaw($law);
        abort_unless($legislation, 404);

        $of = $this->laws->of($legislation);
        $canonical = route('public.question', ['law' => $legislation->slug, 'slug' => $question['slug']]);
        $board = self::BOARDS[$question['board']] ?? $question['board'];
        $about = $question['articles'][0] ?? null;
        $subject = $about ? "{$about['label']} {$of} {$legislation->title}" : "{$of} {$legislation->title}";

        // O texto do primeiro artigo citado, para ler depois de responder (fechado)
        $article = $about ? $this->laws->findArticle($legislation, $about['key']) : null;
        $articleText = $article
            ? collect($this->laws->dispositivos($legislation, $article))->map(fn ($item, $i) => $this->laws->splitLabel($item, $i === 0) + ['historical' => $item['historical'], 'type' => $item['segment']->segment_type])
            : collect();

        // As outras do mesmo artigo; sem artigo, as da mesma aula
        $siblings = $this->questions->forLaw($legislation->id);
        $index = $siblings->search(fn ($q) => $q['uuid'] === $question['uuid']);
        $related = $siblings
            ->filter(fn ($q) => $q['uuid'] !== $question['uuid'] && ($about ? in_array($about['key'], $q['keys'], true) : $q['material_id'] === $question['material_id']))
            ->take(6)
            ->values();

        $statement = $this->laws->clean($question['statement']);

        return view('public.questions.show', [
            'law' => $legislation,
            'of' => $of,
            'question' => $question,
            'questions' => $this->questions->present(collect([$question]), $request),
            'board' => $board,
            'about' => $about,
            'article' => $article,
            'articleText' => $articleText,
            'related' => $related,
            'previous' => $index > 0 ? $siblings[$index - 1] : null,
            'next' => $siblings[$index + 1] ?? null,
            'meta' => [
                'title' => $this->laws->excerpt($statement, 70)." | Questão {$board}, {$subject}",
                'description' => $this->laws->excerpt("Questão estilo {$board} sobre o {$subject}: {$statement}", 158),
                'canonical' => $canonical,
                'robots' => PublicQuestionService::answering($request) ? 'noindex, follow' : null,
                'json_ld' => [
                    '@context' => 'https://schema.org',
                    '@graph' => [
                        array_filter([
                            '@type' => 'Question',
                            'name' => $this->laws->excerpt($statement, 110),
                            'text' => $statement,
                            'url' => $canonical,
                            'inLanguage' => 'pt-BR',
                            'eduQuestionType' => $question['type'] === 'true_false' ? 'Certo ou errado' : 'Múltipla escolha',
                            'about' => $about ? ['@type' => 'Legislation', 'name' => $subject, 'url' => route('public.article', ['slug' => $legislation->slug, 'article' => $about['key']])] : null,
                        ]),
                        $this->breadcrumbs([
                            ['Questões', route('public.questions')],
                            [$legislation->title, route('public.questions.law', ['law' => $legislation->slug])],
                            [$about ? "Questão sobre o {$about['label']}" : 'Questão', $canonical],
                        ]),
                    ],
                ],
            ],
        ]);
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
