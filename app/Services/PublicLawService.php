<?php

namespace App\Services;

use App\Models\LawArticle;
use App\Models\Legislation;
use App\Models\LegislationSegment;
use App\Services\Concerns\RemembersPerRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * As leis públicas (/leis), montadas a partir do texto do mapa (legislations e os blocos).
 *
 * Um artigo começa em cada bloco "caput" ("Art. 5º ...") e vai até o próximo, na ordem do
 * texto (char_start). Não dá para agrupar pelo article_reference dos blocos: ele perde o
 * "-A" (Art. 121-A vira 121) e há incisos e parágrafos marcados com o artigo errado.
 *
 * O endereço do artigo é o número dele ("5", "1358-a"). Quando o número se repete na mesma
 * lei (o ADCT, que recomeça do Art. 1º no fim da Constituição), a repetição ganha "-2", "-3".
 *
 * A importação deixa os títulos da lei (Livro, Título, Capítulo...) grudados no fim do bloco
 * anterior; splitHeading os separa, para o texto corrido e para a página do artigo.
 */
class PublicLawService
{
    use RemembersPerRequest;

    /** Artigos por página na lista de uma lei */
    public const ARTICLES_PER_PAGE = 100;

    /** Linha que abre um título da lei (Parte, Livro, Título, Capítulo, Seção...) */
    private const HEADING = '/^\s*(P\s*A\s*R\s*T\s*E\b|PARTE\b|LIVRO\b|T[ÍI]TULO\b|CAP[ÍI]TULO\b|SE[ÇC][ÃA]O\b|Se[çc][ãa]o\b|SUBSE[ÇC][ÃA]O\b|Subse[çc][ãa]o\b|DISPOSI[ÇC][ÕO]ES\b|ATO DAS DISPOSI)/u';

    // A letra vem colada no número ("Art. 18-A."); "Art. 3º - A lei..." é o artigo 3º
    private const ARTICLE_LABEL = '/^Art\.?\s*(\d+(?:\.\d+)*)\s*([º°o])?(?:(?<=[\dº°o])[-–]([A-Z]{1,3})\b)?/u';

    /**
     * Marcas que abrem uma linha de dispositivo, da mais alta para a mais baixa: parágrafo
     * ("§ 1º", "§ 2º-A", "Parágrafo único"), inciso ("IX-A -"), alínea ("a)") e item ("1.").
     * O grupo "mark" é o rótulo sem o travessão, que vira o link no texto corrido.
     */
    private const MARKS = [
        'paragrafo' => '/^(?<mark>§\s*(?<n>\d+)\s*[º°o]?(?:\s*[-–]\s*(?<s>[A-Z]{1,3})\b)?|(?<u>Par[áa]grafo\s+[úu]nico))/u',
        'inciso' => '/^(?<mark>(?<n>[IVXLCDM]+)(?:\s*-\s*(?<s>[A-Z]{1,3}))?)\s*[-–—]/u',
        'alinea' => '/^(?<mark>(?<n>[a-z])\))/u',
        'item' => '/^(?<mark>(?<n>\d{1,2})[.)])\s/u',
    ];

    /** Leis publicadas, com o total de artigos, em ordem de título. */
    public function laws(): Collection
    {
        return $this->perRequest('public-laws', fn () => $this->loadLaws());
    }

    private function loadLaws(): Collection
    {
        // Em cache por 10 minutos: o rodapé de toda página pública usa a lista
        return collect(Cache::remember('public-laws', now()->addMinutes(10), fn () => Legislation::where('status', 'published')
            ->whereNotNull('slug')
            ->orderBy('title')
            ->get(['id', 'uuid', 'slug', 'title', 'updated_at'])
            ->map(fn (Legislation $law) => [
                'id' => $law->id,
                'slug' => $law->slug,
                'title' => $law->title,
                'articles_count' => count($this->articles($law)),
            ])
            ->all()));
    }

    public function findLaw(string $slug): ?Legislation
    {
        return Legislation::where('status', 'published')->where('slug', $slug)->first();
    }

    /**
     * O índice dos artigos da lei: [key, label, start, end, preview], com start e end em
     * char_start (end é o início do artigo seguinte, ou null no último). Fica em cache até
     * algum bloco da lei mudar.
     *
     * @return array<int, array{key: string, label: string, start: int, end: ?int, preview: string}>
     */
    public function articles(Legislation $law): array
    {
        return $this->perRequest("public-law-articles:{$law->id}", fn () => $this->loadArticles($law));
    }

    private function loadArticles(Legislation $law): array
    {
        $version = LegislationSegment::where('legislation_id', $law->id)
            ->where('is_block', true)
            ->selectRaw('count(*) as total, max(updated_at) as changed')
            ->first();

        $cacheKey = "public-law-articles:v3:{$law->id}:{$version->total}:{$version->changed}";

        return Cache::remember($cacheKey, now()->addDay(), function () use ($law) {
            $caputs = LegislationSegment::where('legislation_id', $law->id)
                ->where('is_block', true)
                ->where('segment_type', 'caput')
                ->orderBy('char_start')
                ->get(['char_start', 'original_text']);

            $articles = [];
            $seen = [];
            foreach ($caputs as $caput) {
                $text = $this->clean($this->splitHeading($caput->original_text)['text']);
                if (! preg_match(self::ARTICLE_LABEL, $text, $match)) {
                    continue;
                }

                $key = str_replace('.', '', $match[1]).(! empty($match[3]) ? '-'.strtolower($match[3]) : '');
                $seen[$key] = ($seen[$key] ?? 0) + 1;
                if ($seen[$key] > 1) {
                    $key .= '-'.$seen[$key];
                }

                if ($articles) {
                    $articles[count($articles) - 1]['end'] = $caput->char_start;
                }

                $articles[] = [
                    'key' => $key,
                    'label' => 'Art. '.$match[1].(! empty($match[2]) ? 'º' : '').(! empty($match[3]) ? '-'.$match[3] : ''),
                    'start' => $caput->char_start,
                    'end' => null,
                    'preview' => $this->excerpt(trim(mb_substr($text, mb_strlen($match[0])), " .:-–\t")),
                ];
            }

            return $articles;
        });
    }

    /** O artigo pelo endereço, com a posição dele no índice (para anterior e próximo). */
    public function findArticle(Legislation $law, string $key): ?array
    {
        $articles = $this->articles($law);
        foreach ($articles as $i => $article) {
            if ($article['key'] === $key) {
                return $article + [
                    'index' => $i,
                    'previous' => $articles[$i - 1] ?? null,
                    'next' => $articles[$i + 1] ?? null,
                ];
            }
        }

        return null;
    }

    /** Os blocos do artigo, na ordem do texto. */
    public function blocks(Legislation $law, array $article): Collection
    {
        return LegislationSegment::where('legislation_id', $law->id)
            ->where('is_block', true)
            ->where('char_start', '>=', $article['start'])
            ->when($article['end'] !== null, fn ($q) => $q->where('char_start', '<', $article['end']))
            ->orderBy('char_start')
            ->get();
    }

    /**
     * Separa os títulos que a importação deixou grudados no fim do bloco ("TÍTULO II", "Dos
     * Direitos da Personalidade"...): ficam entre um artigo e o seguinte, como no Planalto.
     *
     * @return array{text: string, heading: ?string}
     */
    public function splitHeading(?string $text): array
    {
        $lines = preg_split('/\R/u', trim(mb_scrub((string) $text, 'UTF-8')));

        foreach ($lines as $i => $line) {
            if ($i > 0 && preg_match(self::HEADING, $line)) {
                $heading = collect(array_slice($lines, $i))
                    ->map(fn ($l) => $this->clean(preg_match('/^(\S\s+){3,}\S$/u', trim($l)) ? preg_replace(['/(?<=\S) (?=\S)/u', '/\s{2,}/u'], ['', ' '], trim($l)) : $l))
                    ->filter()
                    ->implode("\n");

                return ['text' => $this->tidy(implode("\n", array_slice($lines, 0, $i))), 'heading' => $heading ?: null];
            }
        }

        return ['text' => $this->tidy(implode("\n", $lines)), 'heading' => null];
    }

    /**
     * O texto corrido de uma página da lei: os títulos e os blocos dos artigos dados, na ordem.
     * Na primeira página entram também os títulos que vêm antes do Art. 1º. O rótulo do começo
     * de cada bloco vira o link da página dele: "Art. 5º" a do artigo, "I", "§ 1º" ou "a)" a do
     * bloco (ver dispositivos).
     *
     * @param  array<int, array{key: string, label: string, start: int, end: ?int}>  $articles
     * @return array<int, array{type: string, text: string, key?: ?string, block?: ?string, label?: ?string, historical?: bool}>
     */
    public function lawText(Legislation $law, array $articles, bool $firstPage): array
    {
        if (! $articles) {
            return [];
        }

        $last = end($articles);

        $blocks = LegislationSegment::where('legislation_id', $law->id)
            ->where('is_block', true)
            ->when(! $firstPage, fn ($q) => $q->where('char_start', '>=', $articles[0]['start']))
            ->when($last['end'] !== null, fn ($q) => $q->where('char_start', '<', $last['end']))
            ->orderBy('char_start')
            ->get(['id', 'uuid', 'char_start', 'segment_type', 'original_text']);

        $items = [];

        // Antes do Art. 1º (o cabeçalho da lei no Planalto): só os títulos
        foreach ($blocks->filter(fn ($b) => $b->char_start < $articles[0]['start']) as $block) {
            if ($heading = $this->splitHeading($block->original_text)['heading']) {
                $items[] = ['type' => 'heading', 'text' => $heading];
            }
        }

        foreach ($this->byArticle($articles, $blocks) as [$article, $own]) {
            foreach ($this->dispositivos($law, $article, $own) as $i => $item) {
                ['label' => $label, 'text' => $rest] = $this->splitLabel($item, $i === 0);

                $items[] = [
                    'type' => 'block',
                    'text' => $rest,
                    'key' => $label !== null ? $article['key'] : null,
                    'block' => $label !== null ? $item['key'] : null,
                    'label' => $label,
                    'historical' => $item['historical'],
                ];

                if ($heading = $this->splitHeading($item['segment']->original_text)['heading']) {
                    $items[] = ['type' => 'heading', 'text' => $heading];
                }
            }
        }

        return $items;
    }

    /**
     * Os blocos do artigo como o jogo os divide (cada bloco é um desafio), cada um com o seu
     * endereço. O primeiro, o do caput, é a própria página do artigo (key null). Os outros levam
     * o nome dos dispositivos que trazem: "inciso-i", "paragrafo-unico", "incisos-i-a-iv",
     * "paragrafo-2-inciso-iii". O inciso escrito depois de um parágrafo é desse parágrafo e a
     * alínea é do inciso de cima, então o caminho segue a ordem do texto. Bloco que não começa
     * por uma marca vira "trecho-N" (N é a posição dele no artigo).
     *
     * @return array<int, array{key: ?string, label: string, title: string, mark: ?string, text: string, context: array<int, string>, segment: LegislationSegment, historical: bool}>
     */
    public function dispositivos(Legislation $law, array $article, ?Collection $blocks = null): array
    {
        $blocks ??= $this->blocks($law, $article);
        $levels = array_keys(self::MARKS);
        $state = [];
        $lineOf = [];
        $used = [];
        $items = [];

        foreach ($blocks->values() as $i => $segment) {
            $text = $this->splitHeading($segment->original_text)['text'];
            $paths = [];
            $mark = null;
            $context = [];

            foreach (preg_split('/\R/u', $text) as $n => $line) {
                $line = trim($line);
                if (preg_match(self::ARTICLE_LABEL, $line)) {
                    $state = [];
                    $lineOf = ['' => $line];

                    continue;
                }

                $found = $this->mark($line);
                if (! $found) {
                    continue;
                }

                $depth = array_search($found['t'], $levels, true);
                $state = array_values(array_filter($state, fn ($p) => array_search($p['t'], $levels, true) < $depth));

                if ($paths === []) {
                    // O que vem em cima, para ler o bloco sozinho: o caput e os dispositivos-pai
                    $context = array_values(array_filter([
                        $lineOf[''] ?? null,
                        ...array_map(fn ($k) => $lineOf[$this->pathKey(array_slice($state, 0, $k + 1))] ?? null, array_keys($state)),
                    ]));
                    $mark = $n === 0 ? $found['mark'] : null;
                }

                $state[] = $found;
                $lineOf[$this->pathKey($state)] = $line;
                $paths[] = $state;
            }

            if ($i === 0) {
                [$key, $label] = [null, $article['label']];
            } elseif ($paths === []) {
                [$key, $label] = ['trecho-'.($i + 1), 'trecho '.($i + 1)];
            } else {
                [$key, $label] = $this->describe($paths);
            }

            if ($key !== null) {
                $used[$key] = ($used[$key] ?? 0) + 1;
                $key .= $used[$key] > 1 ? '-'.$used[$key] : '';
            }

            $items[] = [
                'key' => $key,
                'label' => $label,
                'title' => $i === 0 ? $article['label'] : "{$article['label']}, {$label}",
                'mark' => $i === 0 ? null : $mark,
                'text' => $text,
                'context' => $i === 0 ? [] : $context,
                'segment' => $segment,
                'historical' => $segment->historicalLabel() !== null,
            ];
        }

        return $items;
    }

    /**
     * Separa o rótulo do começo do bloco, que vira o link da página dele: "Art. 10." (com o
     * ponto que às vezes vem separado) no caput, "I", "§ 1º" ou "a)" nos outros.
     *
     * @return array{label: ?string, text: string}
     */
    public function splitLabel(array $item, bool $caput): array
    {
        $text = $item['text'];
        $label = null;

        if ($caput && preg_match(self::ARTICLE_LABEL, $text, $match)) {
            $label = rtrim($match[0]);
            if (preg_match('/^\s*\./u', mb_substr($text, mb_strlen($label)))) {
                $label = rtrim($label).'.';
            }
        } elseif (! $caput && $item['mark'] !== null) {
            $label = $item['mark'];
        }

        if ($label === null) {
            return ['label' => null, 'text' => $text];
        }

        // O "." colado a "Art. 10" pode ter vindo com espaço antes: tira o rótulo pelo tamanho do texto até ele
        $rest = $caput ? preg_replace('/^'.preg_quote(rtrim($label, '.'), '/').'\s*\.?/u', '', $text, 1) : mb_substr($text, mb_strlen($label));

        return ['label' => $label, 'text' => ltrim($rest)];
    }

    /**
     * Os blocos de todos os artigos da lei, um artigo por vez (para o sitemap).
     *
     * @return \Generator<int, array{0: array, 1: array}>
     */
    public function lawDispositivos(Legislation $law): \Generator
    {
        $blocks = LegislationSegment::where('legislation_id', $law->id)
            ->where('is_block', true)
            ->orderBy('char_start')
            ->get(['id', 'uuid', 'char_start', 'segment_type', 'original_text']);

        foreach ($this->byArticle($this->articles($law), $blocks) as [$article, $own]) {
            yield [$article, $this->dispositivos($law, $article, $own)];
        }
    }

    /**
     * Junta os blocos (em ordem de char_start) ao artigo de cada um, numa passada só.
     *
     * @return array<int, array{0: array, 1: Collection}>
     */
    private function byArticle(array $articles, Collection $blocks): array
    {
        $groups = array_map(fn ($article) => [$article, []], $articles);
        $a = 0;
        foreach ($blocks as $block) {
            while (isset($articles[$a + 1]) && $block->char_start >= $articles[$a + 1]['start']) {
                $a++;
            }
            if (isset($articles[$a]) && $block->char_start >= $articles[$a]['start']) {
                $groups[$a][1][] = $block;
            }
        }

        return array_map(fn ($group) => [$group[0], collect($group[1])], $groups);
    }

    /** Um bloco do artigo pelo endereço, com o anterior e o seguinte dentro do artigo. */
    public function findDispositivo(Legislation $law, array $article, string $key): ?array
    {
        $items = $this->dispositivos($law, $article);
        foreach ($items as $i => $item) {
            if ($i > 0 && $item['key'] === $key) {
                return $item + ['previous' => $items[$i - 1], 'next' => $items[$i + 1] ?? null, 'all' => $items];
            }
        }

        return null;
    }

    /**
     * A marca que abre a linha: tipo, valor ("1", "unico", "IX-A", "a") e o rótulo escrito.
     *
     * @return array{t: string, v: string, mark: string}|null
     */
    private function mark(string $line): ?array
    {
        foreach (self::MARKS as $type => $pattern) {
            if (preg_match($pattern, $line, $m)) {
                $value = ! empty($m['u']) ? 'unico' : $m['n'].(! empty($m['s']) ? '-'.$m['s'] : '');

                return ['t' => $type, 'v' => $value, 'mark' => trim($m['mark'])];
            }
        }

        return null;
    }

    private function pathKey(array $path): string
    {
        return implode('/', array_map(fn ($p) => $p['t'].':'.$p['v'], $path));
    }

    /**
     * O endereço e o nome de um bloco a partir dos dispositivos que ele traz, do primeiro ao
     * último: ["incisos-i-a-iv", "incisos I a IV"], ["paragrafo-2-inciso-iii", "§ 2º, inciso III"].
     *
     * @return array{0: string, 1: string}
     */
    private function describe(array $paths): array
    {
        $first = $paths[0];
        $last = end($paths);

        $common = 0;
        while (isset($first[$common], $last[$common]) && $first[$common] == $last[$common]) {
            $common++;
        }

        $slugs = array_map(fn ($p) => $this->partSlug($p), array_slice($first, 0, $common));
        $labels = array_map(fn ($p) => $this->partLabel($p), array_slice($first, 0, $common));
        $a = $first[$common] ?? null;
        $b = $last[$common] ?? null;

        if ($a && $b && $a['t'] === $b['t']) {
            // Vários do mesmo tipo: "incisos I a IV", ou "incisos I e II" quando são só dois
            $siblings = collect($paths)->filter(fn ($p) => count($p) > $common && $p[$common]['t'] === $a['t'])->map(fn ($p) => $p[$common]['v'])->unique()->count();
            [$word, $plural] = ['paragrafo' => ['paragrafos', '§§'], 'inciso' => ['incisos', 'incisos'], 'alinea' => ['alineas', 'alíneas'], 'item' => ['itens', 'itens']][$a['t']];
            $slugs[] = $word.'-'.$this->valueSlug($a).($siblings === 2 ? '-e-' : '-a-').$this->valueSlug($b);
            $labels[] = $plural.' '.$this->valueLabel($a).($siblings === 2 ? ' e ' : ' a ').$this->valueLabel($b);
        } elseif ($a && $b) {
            $slugs[] = $this->partSlug($a).'-a-'.$this->partSlug($b);
            $labels[] = $this->partLabel($a).' a '.$this->partLabel($b);
        } elseif ($a) {
            // O primeiro dispositivo e os de baixo dele (o inciso e as alíneas dele): o nome é o dele
            $slugs[] = $this->partSlug($a);
            $labels[] = $this->partLabel($a);
        }

        return [implode('-', $slugs), implode(', ', $labels)];
    }

    private function partSlug(array $part): string
    {
        $word = ['paragrafo' => 'paragrafo', 'inciso' => 'inciso', 'alinea' => 'alinea', 'item' => 'item'][$part['t']];

        return $word.'-'.$this->valueSlug($part);
    }

    private function valueSlug(array $part): string
    {
        return strtolower($part['v']);
    }

    private function partLabel(array $part): string
    {
        if ($part['t'] === 'paragrafo' && $part['v'] === 'unico') {
            return 'parágrafo único';
        }

        return ['paragrafo' => '§', 'inciso' => 'inciso', 'alinea' => 'alínea', 'item' => 'item'][$part['t']].' '.$this->valueLabel($part);
    }

    private function valueLabel(array $part): string
    {
        if ($part['t'] === 'paragrafo') {
            // § 1º a § 9º com o ordinal; do 10 em diante, sem ("§ 10")
            return preg_replace_callback('/^\d+/', fn ($n) => (int) $n[0] < 10 ? $n[0].'º' : $n[0], $part['v']);
        }

        return $part['v'];
    }

    /** Uma quebra por linha, sem o recuo nem as linhas em branco do texto importado. */
    public function tidy(string $text): string
    {
        return preg_replace(['/[\s\x{00A0}]*\R[\s\x{00A0}]*/u', '/^[\s\x{00A0}]+|[\s\x{00A0}]+$/u'], ["\n", ''], $text) ?? $text;
    }

    /** O artigo que contém a posição do texto (char_start de um bloco). */
    public function articleAt(Legislation $law, int $charStart): ?array
    {
        $found = null;
        foreach ($this->articles($law) as $article) {
            if ($article['start'] > $charStart) {
                break;
            }
            $found = $article;
        }

        return $found;
    }

    /**
     * Para onde vai um artigo do sistema antigo (/leis/{slug}/artigo/art-5-igualdade): o
     * mesmo número na lei nova, ou null se ela não o tem.
     */
    public function keyForLegacyArticle(Legislation $law, string $legacySlug): ?string
    {
        $legacy = LawArticle::where('slug', $legacySlug)
            ->whereHas('legalReference', fn ($q) => $q->where('slug', $law->slug))
            ->first();

        if (! $legacy || ! preg_match('/^\s*(\d[\d.]*)\s*(?:[-–]\s*([A-Za-z]{1,3})\b)?/u', (string) $legacy->article_reference, $match)) {
            return null;
        }

        $number = str_replace('.', '', $match[1]);
        $keys = array_column($this->articles($law), 'key');

        foreach (array_filter([! empty($match[2]) ? $number.'-'.strtolower($match[2]) : null, $number]) as $key) {
            if (in_array($key, $keys, true)) {
                return $key;
            }
        }

        return null;
    }

    /** Total de artigos de todas as leis publicadas (o número da landing). */
    public function totalArticles(): int
    {
        return $this->laws()->sum('articles_count');
    }

    /** "do" ou "da" antes do nome da lei ("Art. 5º da Constituição", "Art. 121 do Código Penal"). */
    public function of(Legislation $law): string
    {
        return preg_match('/^(Constitui|Lei\b|Consolida|Medida|Emenda|Portaria|Resolu|Instru)/iu', $law->title) ? 'da' : 'do';
    }

    public function clean(?string $text): string
    {
        // Há blocos importados com bytes fora do UTF-8, que fariam o preg_replace (/u) falhar
        $text = mb_scrub((string) $text, 'UTF-8');

        return trim(preg_replace('/[\s\x{00A0}]+/u', ' ', $text) ?? $text);
    }

    public function excerpt(string $text, int $length = 160): string
    {
        $text = $this->clean($text);

        return mb_strlen($text) > $length ? rtrim(mb_substr($text, 0, $length - 1), ' ,;.').'…' : $text;
    }
}
