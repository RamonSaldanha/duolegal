<?php

namespace App\Services;

use App\Models\Legislation;
use App\Models\OutlineItem;
use App\Models\StudyMaterial;
use App\Models\StudyQuestion;
use App\Services\Concerns\RemembersPerRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * As questões das aulas nas páginas abertas: no artigo, no bloco, na aula e no fichamento.
 *
 * Só entram as questões das aulas que aparecem em /estudos (publicadas, numa lei publicada e
 * não desatualizadas). Cada questão vai para os artigos que a base legal dela cita ("CC, arts.
 * 478 e 479", "CP, art. 139, parágrafo único"), desde que estejam no trecho da aula; a que
 * não cita nenhum deles aparece só na aula.
 *
 * O gabarito não sai na página. "Verificar" é um GET para a própria página
 * (?questao=uuid&resposta=B): quem entrou recebe o resultado; quem não entrou, o convite para
 * criar a conta, que volta a esse mesmo endereço já com o resultado.
 */
class PublicQuestionService
{
    use RemembersPerRequest;

    public function __construct(private PublicLawService $laws, private PublicStudyService $studies, private OutlineService $outline) {}

    /**
     * Todas as questões visíveis, sem o gabarito, na ordem da lei. Em cache até uma aula, uma
     * questão ou uma lei mudar.
     *
     * @return Collection<int, array{uuid: string, slug: string, board: string, type: string, statement: string, options: array<string, string>, material_id: int, material_slug: string, material_title: string, law_id: int, law_slug: string, law_title: string, keys: array<int, string>, articles: array<int, array{key: string, label: string}>}>
     */
    public function all(): Collection
    {
        return $this->perRequest('public-questions', fn () => $this->loadAll());
    }

    private function loadAll(): Collection
    {
        $aulas = $this->studies->posts()->where('type', PublicStudyService::TYPE_AULA)->values();
        if ($aulas->isEmpty()) {
            return collect();
        }

        // Muda com as aulas, as questões e os blocos das leis (o corte em artigos sai deles)
        $questions = DB::table('study_questions')->selectRaw('count(*) as total, max(updated_at) as changed')->first();
        $blocks = DB::table('legislation_segments')->whereIn('legislation_id', $aulas->pluck('law_id')->unique())
            ->where('is_block', true)->selectRaw('count(*) as total, max(updated_at) as changed')->first();
        $key = 'public-questions:v4:'.md5(implode('|', [
            $aulas->map(fn ($p) => $p['id'].':'.$p['from'].':'.$p['to'])->implode(','),
            "{$questions->total}:{$questions->changed}",
            "{$blocks->total}:{$blocks->changed}",
        ]));

        return collect(Cache::remember($key, now()->addHour(), function () use ($aulas) {
            $laws = Legislation::whereIn('id', $aulas->pluck('law_id')->unique())->get()->keyBy('id');
            $materials = StudyMaterial::with(['questions' => fn ($q) => $q->orderBy('position')])
                ->whereIn('id', $aulas->pluck('id'))
                ->get()
                ->keyBy('id');

            $questions = [];
            $positions = [];
            foreach ($aulas as $post) {
                $material = $materials[$post['id']] ?? null;
                $law = $laws[$post['law_id']] ?? null;
                if (! $material || ! $law) {
                    continue;
                }

                $covered = collect($this->studies->articles($material, $law))->keyBy('key');
                $positions[$law->id] ??= array_flip(array_column($this->laws->articles($law), 'key'));
                foreach ($material->questions as $question) {
                    $keys = array_values(array_intersect(self::articleKeys($question->legal_basis), $covered->keys()->all()));
                    $questions[] = [
                        'uuid' => $question->uuid,
                        'slug' => self::slug($question->statement, $question->uuid),
                        'board' => $question->board,
                        'type' => $question->type,
                        'statement' => $question->statement,
                        'options' => $this->options($question),
                        'material_id' => $material->id,
                        'material_slug' => $post['slug'],
                        'material_title' => $post['title'],
                        'law_id' => $law->id,
                        'law_slug' => $law->slug,
                        'law_title' => $law->title,
                        'keys' => $keys,
                        'articles' => array_map(fn ($key) => $covered[$key], $keys),
                        // A ordem na lei: o primeiro artigo citado (sem nenhum, o começo da aula)
                        'order' => [$law->title, $positions[$law->id][$keys[0] ?? $covered->keys()->first()] ?? PHP_INT_MAX, count($questions)],
                    ];
                }
            }

            usort($questions, fn ($a, $b) => $a['order'] <=> $b['order']);

            return $questions;
        }));
    }

    /**
     * O endereço da questão: o começo do enunciado e os 8 primeiros caracteres do uuid
     * ("em-relacao-ao-crime-de-homicidio-assinale-2a290501"). O uuid acha a questão; o texto é
     * para o Google e para quem lê o link. Se o enunciado mudar, o endereço velho redireciona.
     */
    public static function slug(string $statement, string $uuid): string
    {
        $words = Str::slug(Str::words($statement, 10, ''));
        $words = rtrim(Str::limit($words, 70, ''), '-') ?: 'questao';

        return $words.'-'.substr($uuid, 0, 8);
    }

    /** A questão pelo endereço. Com `redirect`, o endereço certo, se o pedido veio por outro. */
    public function find(string $lawSlug, string $slug): ?array
    {
        if (! preg_match('/(?:^|-)([0-9a-f]{8})$/', $slug, $match)) {
            return null;
        }

        $found = $this->all()
            ->filter(fn ($q) => $q['law_slug'] === $lawSlug && str_starts_with($q['uuid'], $match[1]))
            ->sortByDesc(fn ($q) => $q['slug'] === $slug)
            ->first();

        return $found ? $found + ['redirect' => $found['slug'] !== $slug] : null;
    }

    /** As questões de uma lei, na ordem do texto. */
    public function forLaw(int $lawId): Collection
    {
        return $this->all()->where('law_id', $lawId)->values();
    }

    /** As questões que citam o artigo. */
    public function forArticle(int $lawId, string $key, int $limit = 6): Collection
    {
        return $this->forArticles($lawId, [$key], $limit);
    }

    /** As questões que citam algum dos artigos (o fichamento usa os artigos do trecho dele). */
    public function forArticles(int $lawId, array $keys, int $limit = 6): Collection
    {
        return $this->all()
            ->filter(fn ($q) => $q['law_id'] === $lawId && array_intersect($q['keys'], $keys))
            ->take($limit)
            ->values();
    }

    /** As questões da própria aula. */
    public function forMaterial(int $materialId): Collection
    {
        return $this->all()->where('material_id', $materialId)->values();
    }

    /**
     * As questões prontas para a tela, com o estado do "Verificar" que a página recebeu:
     * `chosen` (a resposta marcada), `ask` (quem não entrou: pedir a conta) e `result` (quem
     * entrou: acerto, gabarito e comentário). Resposta de questão que não está na página é
     * ignorada.
     */
    public function present(Collection $questions, Request $request): Collection
    {
        $uuid = $request->query('questao');
        $answer = $this->normalize((string) $request->query('resposta', ''));
        $target = is_string($uuid) ? $questions->firstWhere('uuid', $uuid) : null;
        $valid = $target && array_key_exists($answer, $target['options']);

        // Os assuntos do sumário de cada questão (só das disciplinas visíveis)
        $ids = StudyQuestion::whereIn('uuid', $questions->pluck('uuid'))->pluck('id', 'uuid');
        $topics = $this->outline->publicTopics(OutlineItem::TYPE_QUESTION, $ids->values()->all());

        return $questions->map(function (array $question) use ($target, $answer, $valid, $request, $ids, $topics) {
            $here = $valid && $question['uuid'] === $target['uuid'];

            return $question + [
                'chosen' => $here ? $answer : null,
                'ask' => $here && ! $request->user(),
                'result' => $here && $request->user() ? $this->check($question['uuid'], $answer) : null,
                'topics' => $topics[$ids[$question['uuid']] ?? 0] ?? [],
            ];
        });
    }

    /** Se a página recebeu uma resposta (o endereço com ?questao fica fora do Google). */
    public static function answering(Request $request): bool
    {
        return $request->has('questao');
    }

    /** A correção, feita no servidor. */
    public function check(string $uuid, string $answer): ?array
    {
        $question = StudyQuestion::where('uuid', $uuid)->first();
        if (! $question) {
            return null;
        }

        $correct = $this->normalize($question->correct_answer);

        return [
            'correct' => $answer === $correct,
            'correct_answer' => $correct,
            'explanation' => $question->explanation,
            'legal_basis' => $question->legal_basis,
        ];
    }

    /**
     * Os artigos que a base legal cita, como as chaves do endereço ("121", "121-a"). Lê os
     * números depois de "art." ou "arts.", sem os de parágrafo ("§ 2º"), de lei ("Lei 7.210/1984")
     * nem os incisos em romano.
     *
     * @return array<int, string>
     */
    public static function articleKeys(?string $basis): array
    {
        $keys = [];
        $parts = preg_split('/\barts?\.\s*/iu', (string) $basis);

        foreach (array_slice($parts ?: [], 1) as $part) {
            // Outra lei ("do CP", "da Lei 8.072/1990") encerra o trecho; os parágrafos ("§§ 1º e
            // 2º", "§ 6º-I") e alíneas saem, para o número deles não virar artigo
            $part = preg_split('/\bda\b|\bdo\b|\bLei\b|\bDecreto/iu', $part)[0];
            $part = preg_replace('/§§?\s*\d+\s*[ºo°]?(?:-[A-Z])?(?:\s*(?:,|e|a)\s*\d+\s*[ºo°]?(?:-[A-Z])?)*|al[íi]neas?\s+\S+/iu', ' ', $part);

            preg_match_all('/(?<![\d.\/])(\d{1,3}(?:\.\d{3})*)\s*[ºo°]?(?:-([A-Z]))?(?![\d\/]|\.\d)/u', $part, $matches, PREG_SET_ORDER);
            foreach ($matches as $match) {
                $key = str_replace('.', '', $match[1]).(! empty($match[2]) ? '-'.strtolower($match[2]) : '');
                $keys[$key] = true;
            }
        }

        return array_map('strval', array_keys($keys));
    }

    /** As escolhas da questão: as alternativas, ou Certo e Errado. */
    private function options(StudyQuestion $question): array
    {
        if ($question->type === StudyQuestion::TYPE_TRUE_FALSE) {
            return ['certo' => 'Certo', 'errado' => 'Errado'];
        }

        return collect($question->options ?? [])
            ->filter(fn ($text, $key) => in_array($key, StudyQuestion::OPTION_KEYS, true))
            ->all();
    }

    private function normalize(string $answer): string
    {
        $answer = trim($answer);

        return in_array(mb_strtolower($answer), StudyQuestion::TRUE_FALSE_ANSWERS, true) ? mb_strtolower($answer) : mb_strtoupper($answer);
    }
}
