<?php

namespace App\Services;

use App\Models\Legislation;
use App\Models\PhaseFichamento;
use App\Models\StudyMaterial;
use App\Services\Concerns\RemembersPerRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Parser\MarkdownParser;

/**
 * A área de estudos (/estudos): as aulas (study_materials) e os fichamentos (phase_fichamentos)
 * publicados, como posts abertos ao Google e ligados aos artigos que comentam.
 *
 * Só entra o que está publicado, numa lei publicada e não desatualizado (o mesmo critério do
 * mapa: o texto dos blocos ainda bate com o content_hash). Quem não entrou lê o começo do texto
 * (LIMIT_SHARE); o resto nem sai do servidor.
 */
class PublicStudyService
{
    use RemembersPerRequest;

    public const TYPE_AULA = 'aula';

    public const TYPE_FICHAMENTO = 'fichamento';

    /** Parte do texto liberada para quem não entrou (o resto pede o cadastro) */
    public const LIMIT_SHARE = 0.3;

    /** Mínimo de caracteres liberados, para o trecho não ficar sem sentido */
    public const LIMIT_MIN_CHARS = 700;

    public const PER_PAGE = 24;

    public function __construct(private PublicLawService $laws) {}

    /** O slug do título, sem repetir entre aulas e fichamentos. */
    public static function uniqueSlug(string $title): string
    {
        $base = Str::limit(Str::slug($title), 80, '') ?: 'estudo';
        $base = rtrim($base, '-');
        $slug = $base;

        for ($n = 2; DB::table('study_materials')->where('slug', $slug)->exists() || DB::table('phase_fichamentos')->where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }

    /**
     * Todos os posts visíveis, na ordem da lei (e da posição no texto). Em cache até alguma aula
     * ou fichamento mudar.
     *
     * @return Collection<int, array{type: string, id: int, slug: string, title: string, law_id: int, law_slug: string, law_title: string, excerpt: string, minutes: int, from: int, to: int, published_at: ?string}>
     */
    public function posts(): Collection
    {
        return $this->perRequest('public-study-posts', fn () => $this->loadPosts());
    }

    private function loadPosts(): Collection
    {
        $version = collect(['study_materials', 'phase_fichamentos'])
            ->map(fn ($table) => DB::table($table)->selectRaw('count(*) as total, max(updated_at) as changed')->first())
            ->map(fn ($row) => "{$row->total}:{$row->changed}")
            ->implode('|');
        $lawsVersion = Legislation::selectRaw('count(*) as total, max(updated_at) as changed')->first();

        return collect(Cache::remember("public-study-posts:{$version}:{$lawsVersion->total}:{$lawsVersion->changed}", now()->addHour(), function () {
            $laws = Legislation::where('status', 'published')->whereNotNull('slug')->get(['id', 'slug', 'title'])->keyBy('id');

            $materials = StudyMaterial::where('status', StudyMaterial::STATUS_PUBLISHED)
                ->whereIn('legislation_id', $laws->keys())->whereNotNull('slug')->get();
            $fichamentos = PhaseFichamento::where('status', PhaseFichamento::STATUS_PUBLISHED)
                ->whereIn('legislation_id', $laws->keys())->whereNotNull('slug')->get();

            $staleMaterials = array_flip(app(StudyMaterialService::class)->staleIds($materials));
            $staleFichamentos = array_flip(app(FichamentoService::class)->staleIds($fichamentos));

            $blockIds = $materials->pluck('first_block_id')->merge($materials->pluck('last_block_id'))
                ->merge($fichamentos->pluck('first_block_id'))->merge($fichamentos->pluck('last_block_id'))
                ->filter()->unique();
            $starts = $blockIds->isEmpty() ? collect() : DB::table('legislation_segments')->whereIn('id', $blockIds)->pluck('char_start', 'id');

            $posts = [];
            foreach ([[self::TYPE_AULA, $materials, $staleMaterials], [self::TYPE_FICHAMENTO, $fichamentos, $staleFichamentos]] as [$type, $items, $stale]) {
                foreach ($items as $item) {
                    if (isset($stale[$item->id]) || ! isset($starts[$item->first_block_id], $starts[$item->last_block_id])) {
                        continue;
                    }

                    $law = $laws[$item->legislation_id];
                    $plain = $this->plain($item->summary);
                    $posts[] = [
                        'type' => $type,
                        'id' => $item->id,
                        'slug' => $item->slug,
                        'title' => $item->title,
                        'law_id' => $law->id,
                        'law_slug' => $law->slug,
                        'law_title' => $law->title,
                        'excerpt' => $this->laws->excerpt($plain, 190),
                        'minutes' => max(1, (int) round(str_word_count($plain, 0, 'ÁÀÂÃÉÊÍÓÔÕÚÇáàâãéêíóôõúç') / 200)),
                        'from' => (int) $starts[$item->first_block_id],
                        'to' => (int) $starts[$item->last_block_id],
                        'published_at' => $item->published_at?->toAtomString(),
                    ];
                }
            }

            usort($posts, fn ($a, $b) => [$a['law_title'], $a['from'], $a['type']] <=> [$b['law_title'], $b['from'], $b['type']]);

            return $posts;
        }));
    }

    /** O post pelo endereço, com o model (aula ou fichamento). */
    public function find(string $lawSlug, string $slug): ?array
    {
        $post = $this->posts()->first(fn ($p) => $p['law_slug'] === $lawSlug && $p['slug'] === $slug);
        if (! $post) {
            return null;
        }

        $model = $post['type'] === self::TYPE_AULA ? StudyMaterial::find($post['id']) : PhaseFichamento::find($post['id']);

        return $model ? $post + ['model' => $model] : null;
    }

    /** Posts de uma lei, na ordem do texto. */
    public function forLaw(int $lawId): Collection
    {
        return $this->posts()->where('law_id', $lawId)->values();
    }

    /** Posts que comentam o trecho [start, end) da lei: os que tocam o artigo. */
    public function forRange(int $lawId, int $start, ?int $end): Collection
    {
        return $this->posts()
            ->where('law_id', $lawId)
            ->filter(fn ($p) => $p['to'] >= $start && ($end === null || $p['from'] < $end))
            ->sortBy(fn ($p) => $p['type'] === self::TYPE_AULA ? 0 : 1)
            ->values();
    }

    /** Os mais recentes, para a landing. */
    public function latest(int $count, ?string $type = null): Collection
    {
        return $this->posts()
            ->when($type, fn ($posts) => $posts->where('type', $type))
            ->sortByDesc('published_at')
            ->take($count)
            ->values();
    }

    /**
     * O HTML do texto. Com $limited, só o começo: os blocos do markdown (parágrafos, títulos,
     * listas) até passar de LIMIT_SHARE do texto, cortando sempre entre blocos.
     *
     * @return array{html: string, truncated: bool}
     */
    public function html(StudyMaterial|PhaseFichamento $model, bool $limited): array
    {
        $markdown = (string) $model->summary;
        $render = fn (string $md) => app(StudyMaterialService::class)->renderSummary($md);
        $kept = $this->cut($markdown);

        if ($kept === null) {
            return ['html' => $render($markdown), 'truncated' => false];
        }

        if ($limited) {
            return ['html' => $render(implode("\n", $kept)), 'truncated' => true];
        }

        // Texto inteiro, com a marca #continuar onde o corte estaria: quem entrou ou
        // criou a conta pelo convite volta para cá e segue de onde parou.
        $rest = array_slice(preg_split('/\R/', $markdown), count($kept));

        return [
            'html' => $render(implode("\n", $kept)).'<span id="continuar" style="display:block;scroll-margin-top:6rem"></span>'.$render(implode("\n", $rest)),
            'truncated' => false,
        ];
    }

    /**
     * As linhas do markdown que quem não entrou pode ler, ou null se o texto é curto
     * demais para cortar.
     *
     * @return list<string>|null
     */
    private function cut(string $markdown): ?array
    {
        $target = max(self::LIMIT_MIN_CHARS, (int) (mb_strlen($markdown) * self::LIMIT_SHARE));

        $environment = new Environment(['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $environment->addExtension(new CommonMarkCoreExtension);
        $environment->addExtension(new GithubFlavoredMarkdownExtension);
        $document = (new MarkdownParser($environment))->parse($markdown);

        $lines = preg_split('/\R/', $markdown);
        $lastLine = null;
        foreach ($document->children() as $node) {
            if (! $node instanceof AbstractBlock || $node->getEndLine() === null) {
                continue;
            }
            $lastLine = $node->getEndLine();
            $sofar = mb_strlen(implode("\n", array_slice($lines, 0, $lastLine)));
            if ($sofar >= $target) {
                break;
            }
        }

        if ($lastLine === null || $lastLine >= count($lines)) {
            return null;
        }

        // Um título solto no fim do trecho fica feio: corta antes dele
        $kept = array_slice($lines, 0, $lastLine);
        while ($kept && (trim(end($kept)) === '' || str_starts_with(ltrim(end($kept)), '#'))) {
            array_pop($kept);
        }

        return $kept ?: null;
    }

    /**
     * Os artigos que o post comenta, na ordem da lei: [key, label].
     *
     * @return array<int, array{key: string, label: string}>
     */
    public function articles(StudyMaterial|PhaseFichamento $model, Legislation $law): array
    {
        $starts = DB::table('legislation_segments')
            ->whereIn('id', $model->coveredBlockIds())
            ->orderBy('char_start')
            ->pluck('char_start');

        $articles = [];
        foreach ($starts as $start) {
            $article = $this->laws->articleAt($law, (int) $start);
            if ($article && ! isset($articles[$article['key']])) {
                $articles[$article['key']] = ['key' => $article['key'], 'label' => $article['label']];
            }
        }

        return array_values($articles);
    }

    /** "Aula" ou "Fichamento", para a tela. */
    public static function typeLabel(string $type): string
    {
        return $type === self::TYPE_AULA ? 'Aula' : 'Fichamento';
    }

    /** O texto sem a marcação do markdown (para o resumo da lista e a contagem de palavras). */
    private function plain(?string $markdown): string
    {
        $text = strip_tags(app(StudyMaterialService::class)->renderSummary($markdown));

        return $this->laws->clean(html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
