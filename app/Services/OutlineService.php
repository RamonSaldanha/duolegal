<?php

namespace App\Services;

use App\Models\Legislation;
use App\Models\OutlineItem;
use App\Models\OutlineTopic;
use App\Models\PhaseFichamento;
use App\Models\StudyMaterial;
use App\Models\StudyQuestion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * O sumário do site (um só) e a classificação do conteúdo nos assuntos dele.
 *
 * O sumário é uma árvore com a disciplina na raiz e os assuntos numerados abaixo, no modelo do
 * QConcursos ("Direito Civil" > "4. Contratos em Geral" > "4.6 Contrato Aleatório e Contrato
 * Preliminar"). O agente cadastra uma disciplina por vez e pode mandá-la de novo para acrescentar
 * ou corrigir assuntos: os que já existem são achados pelo título e mantêm o id (e o que foi
 * classificado neles).
 *
 * Depois o agente percorre cada lei um quadrado do mapa por vez (os mesmos 40 blocos do material
 * de estudo): para cada artigo (o bloco caput), questão, aula e fichamento publicados do quadrado,
 * diz em quais assuntos ele entra, ou que não entra em nenhum. Cada item revisado ganha uma linha
 * em outline_items (uma por assunto; sem assunto, uma linha com o assunto nulo), e o quadrado fica
 * feito quando todos os itens dele foram revisados.
 *
 * Os itens são identificados por uma chave de texto: "article:{id do bloco caput}",
 * "question:{uuid}", "aula:{uuid}" e "fichamento:{uuid}".
 */
class OutlineService
{
    /** Assuntos por disciplina, no máximo. */
    public const MAX_TOPICS = 1500;

    /** Níveis da árvore, contando a disciplina. */
    public const MAX_DEPTH = 6;

    /** Assuntos por item, no máximo. */
    public const MAX_TOPICS_PER_ITEM = 5;

    /** Tamanho máximo do texto de um artigo mandado ao agente. */
    private const ARTICLE_CHARS = 4000;

    /**
     * Confere os assuntos de uma disciplina mandados pelo agente e devolve-os limpos.
     *
     * @param  array<int, mixed>  $topics  [{number?, title, children?}]
     * @return array<int, array{title: string, number: ?string, children: array}>
     *
     * @throws ValidationException
     */
    public function cleanTree(mixed $topics): array
    {
        $errors = [];
        $count = 0;
        $tree = is_array($topics) && array_is_list($topics) ? $this->cleanNodes($topics, 'topics', 2, $errors, $count) : [];

        if (! is_array($topics) || ! array_is_list($topics) || $tree === []) {
            $errors['topics'][] = 'Mande em "topics" os assuntos da disciplina, como lista: [{"number": "4", "title": "Contratos em Geral", "children": [{"number": "4.6", "title": "Contrato Aleatório e Contrato Preliminar"}]}].';
        }
        if ($count > self::MAX_TOPICS) {
            $errors['topics'][] = "A disciplina tem {$count} assuntos; o máximo é ".self::MAX_TOPICS.'.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $tree;
    }

    private function cleanNodes(array $nodes, string $path, int $depth, array &$errors, int &$count): array
    {
        $clean = [];
        $seen = [];
        foreach ($nodes as $i => $node) {
            $at = "{$path}.{$i}";
            $count++;
            if (! is_array($node)) {
                $errors[$at][] = 'Cada assunto é um objeto com "title" (e, se tiver, "number" e "children").';

                continue;
            }

            $title = preg_replace('/\s+/u', ' ', trim((string) ($node['title'] ?? '')));
            $number = isset($node['number']) && trim((string) $node['number']) !== '' ? trim((string) $node['number'], " \t.") : null;
            if ($title === '' || mb_strlen($title) > 300) {
                $errors["{$at}.title"][] = 'O título do assunto é obrigatório e tem até 300 caracteres.';
            }
            if ($number !== null && mb_strlen($number) > 20) {
                $errors["{$at}.number"][] = 'O número do assunto tem até 20 caracteres ("4", "4.6").';
            }
            $key = self::titleKey($title);
            if ($title !== '' && isset($seen[$key])) {
                $errors["{$at}.title"][] = "\"{$title}\" aparece duas vezes no mesmo nível; cada assunto tem um título diferente dos irmãos.";
            }
            $seen[$key] = true;
            $incidence = $this->cleanIncidence($node['incidence'] ?? null);
            if ($incidence === false) {
                $errors["{$at}.incidence"][] = '"incidence" é o nível de incidência do assunto: o número de questões que o QConcursos mostra nele, um inteiro (1625, não "1.625 questões"), ou fica de fora.';
                $incidence = null;
            }

            $children = $node['children'] ?? [];
            if (! is_array($children) || ($children !== [] && ! array_is_list($children))) {
                $errors["{$at}.children"][] = '"children" é uma lista de assuntos.';
                $children = [];
            }
            if ($children && $depth >= self::MAX_DEPTH) {
                $errors["{$at}.children"][] = 'O sumário tem no máximo '.self::MAX_DEPTH.' níveis, contando a disciplina.';
                $children = [];
            }

            $clean[] = [
                'title' => $title,
                'number' => $number,
                'incidence' => $incidence,
                'children' => $this->cleanNodes($children, "{$at}.children", $depth + 1, $errors, $count),
            ];
        }

        return $clean;
    }

    /**
     * O nível de incidência (as questões que o QConcursos mostra no assunto): inteiro, ou nulo se
     * não veio. Aceita "1.625" (o ponto de milhar do QConcursos). Devolve false se não for número.
     */
    public function cleanIncidence(mixed $value): int|false|null
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_int($value)) {
            return $value >= 0 ? $value : false;
        }
        if (is_string($value) && preg_match('/^\d{1,3}(\.\d{3})*$|^\d+$/', trim($value))) {
            return (int) str_replace('.', '', trim($value));
        }

        return false;
    }

    /** O título comparável: sem caixa, espaços repetidos nem ponto final. */
    public static function titleKey(string $title): string
    {
        return rtrim(mb_strtolower(preg_replace('/\s+/u', ' ', trim($title))), ' .');
    }

    /** A disciplina com este título, se já existe. */
    public function findDiscipline(string $title): ?OutlineTopic
    {
        $key = self::titleKey($title);

        return OutlineTopic::disciplines()->get()->first(fn (OutlineTopic $topic) => self::titleKey($topic->title) === $key);
    }

    /**
     * Grava os assuntos (já limpos) de uma disciplina, criando-a se ainda não existe (oculta).
     * Assunto que já existe é achado pelo título, sob o mesmo pai, e fica com o id e com o que
     * foi classificado nele; o número e a ordem passam a ser os mandados. Assunto que não veio é
     * apagado, mas só se nada foi classificado nele (nem nos de baixo).
     *
     * @return array{discipline: OutlineTopic, created: int, removed: int}
     *
     * @throws ValidationException
     */
    public function saveDiscipline(string $title, ?string $source, ?string $skillVersion, array $tree, ?int $incidence = null): array
    {
        return DB::transaction(function () use ($title, $source, $skillVersion, $tree, $incidence) {
            $discipline = $this->findDiscipline($title);
            $created = 0;
            if (! $discipline) {
                $discipline = OutlineTopic::create([
                    'parent_id' => null,
                    'position' => (int) OutlineTopic::whereNull('parent_id')->max('position') + 1,
                    'depth' => 1,
                    'title' => trim($title),
                    'is_visible' => false,
                ]);
            }
            $discipline->update(array_filter(['title' => trim($title), 'source' => $source, 'skill_version' => $skillVersion], fn ($v) => $v !== null) + ['incidence_level' => $incidence]);

            $before = $this->descendantIds($discipline->id);
            $kept = [];
            $this->syncNodes($discipline->id, $tree, 2, $kept, $created);

            $removed = array_values(array_diff($before, $kept));
            if ($removed) {
                $used = OutlineItem::whereIn('outline_topic_id', $removed)->distinct()->pluck('outline_topic_id');
                if ($used->isNotEmpty()) {
                    $labels = OutlineTopic::whereIn('id', $used)->get()->map(fn (OutlineTopic $topic) => "{$topic->id} ({$topic->label()})")->take(15)->implode('; ');
                    throw ValidationException::withMessages([
                        'topics' => "Estes assuntos já têm itens classificados e não vieram na lista: {$labels}. Mande-os de novo com o mesmo título (podem mudar de número e de lugar entre os irmãos), ou reclassifique antes os quadrados que os usam.",
                    ]);
                }
                OutlineTopic::whereIn('id', $removed)->delete();
            }

            return ['discipline' => $discipline->fresh(), 'created' => $created, 'removed' => count($removed)];
        });
    }

    private function syncNodes(int $parentId, array $nodes, int $depth, array &$kept, int &$created): void
    {
        $existing = OutlineTopic::where('parent_id', $parentId)->get()->keyBy(fn (OutlineTopic $topic) => self::titleKey($topic->title));

        foreach ($nodes as $position => $node) {
            $values = ['position' => $position + 1, 'depth' => $depth, 'number' => $node['number'], 'title' => $node['title'], 'incidence_level' => $node['incidence']];
            $topic = $existing[self::titleKey($node['title'])] ?? null;
            if ($topic) {
                $topic->update($values);
            } else {
                $topic = OutlineTopic::create($values + ['parent_id' => $parentId]);
                $created++;
            }
            $kept[] = $topic->id;
            $this->syncNodes($topic->id, $node['children'], $depth + 1, $kept, $created);
        }
    }

    /** Os ids de todos os assuntos abaixo deste. */
    public function descendantIds(int $topicId): array
    {
        $ids = [];
        $level = [$topicId];
        while ($level) {
            $level = OutlineTopic::whereIn('parent_id', $level)->pluck('id')->all();
            array_push($ids, ...$level);
        }

        return $ids;
    }

    /**
     * A árvore para o agente e para a tela: [{id, number, title, path, children}]. Com
     * `$disciplineId`, só a daquela disciplina (a disciplina na raiz).
     *
     * @param  array<int, array<string, int>>  $counts  id do assunto => contagem por tipo
     */
    public function tree(?int $disciplineId = null, array $counts = []): array
    {
        $topics = OutlineTopic::orderBy('position')->get()->groupBy(fn ($t) => $t->parent_id ?? 0);

        $build = function (int $parent, string $path) use (&$build, $topics, $counts) {
            return ($topics[$parent] ?? collect())->map(function (OutlineTopic $topic) use ($build, $path, $counts) {
                $here = $path === '' ? $topic->label() : "{$path} › {$topic->label()}";

                return array_filter([
                    'id' => $topic->id,
                    'number' => $topic->number,
                    'title' => $topic->title,
                    'incidence' => $topic->incidence_level,
                    'path' => $here,
                    'visible' => $topic->parent_id === null ? $topic->is_visible : null,
                    'counts' => $counts ? ($counts[$topic->id] ?? []) : null,
                    'children' => $build($topic->id, $here),
                ], fn ($value) => $value !== null);
            })->values()->all();
        };

        $roots = $build(0, '');

        return $disciplineId === null ? $roots : array_values(array_filter($roots, fn ($root) => $root['id'] === $disciplineId));
    }

    /** Quantos itens de cada tipo cada assunto recebeu: id => [tipo => n]. */
    public function topicCounts(): array
    {
        $counts = [];
        $rows = OutlineItem::whereNotNull('outline_topic_id')
            ->selectRaw('outline_topic_id, item_type, count(*) as total')
            ->groupBy('outline_topic_id', 'item_type')
            ->get();
        foreach ($rows as $row) {
            $counts[$row->outline_topic_id][$row->item_type] = (int) $row->total;
        }

        return $counts;
    }

    /** Os assuntos das disciplinas visíveis, na ordem da árvore: id => {title, trail}: a trilha vai da disciplina até o assunto. */
    private function visibleTopics(): array
    {
        $topics = OutlineTopic::orderBy('position')->get(['id', 'parent_id', 'title', 'is_visible'])->groupBy(fn ($t) => $t->parent_id ?? 0);
        $visible = [];
        $walk = function (int $parent, array $path) use (&$walk, &$visible, $topics) {
            foreach ($topics[$parent] ?? [] as $topic) {
                $here = [...$path, $topic->title];
                $visible[$topic->id] = ['title' => $topic->title, 'trail' => $here];
                $walk($topic->id, $here);
            }
        };
        foreach ($topics[0] ?? [] as $discipline) {
            if ($discipline->is_visible) {
                $walk($discipline->id, [$discipline->title]);
            }
        }

        return $visible;
    }

    /**
     * Os assuntos de cada item nas páginas públicas: só os das disciplinas visíveis, sem os
     * números do sumário. `$ids` são os ids internos (o bloco caput, a questão, a aula ou o
     * fichamento). Devolve id => [{title, trail}], na ordem da árvore.
     *
     * @return array<int, array<int, array{title: string, trail: array<int, string>}>>
     */
    public function publicTopics(string $type, array $ids): array
    {
        $visible = $this->visibleTopics();
        if (! $ids || ! $visible) {
            return [];
        }

        $order = array_flip(array_keys($visible));
        $rows = OutlineItem::where('item_type', $type)->whereIn('item_id', array_unique($ids))
            ->whereIn('outline_topic_id', array_keys($visible))->get(['item_id', 'outline_topic_id']);

        return $rows->groupBy('item_id')->map(fn ($group) => $group->pluck('outline_topic_id')->unique()
            ->sortBy(fn ($id) => $order[$id])->map(fn ($id) => $visible[$id])->values()->all())->all();
    }

    /** Os assuntos públicos de um artigo (achado pelo começo do caput). */
    public function articleTopics(Legislation $law, int $caputStart): array
    {
        $id = DB::table('legislation_segments')->where('legislation_id', $law->id)->where('is_block', true)
            ->where('segment_type', 'caput')->where('char_start', $caputStart)->value('id');

        return $id ? ($this->publicTopics(OutlineItem::TYPE_ARTICLE, [$id])[$id] ?? []) : [];
    }

    /**
     * As chaves dos itens de cada quadrado da lei: número do quadrado (a partir de 1) => chaves.
     * Só entra o que está publicado: aula e questões pelo quadrado do último bloco da aula,
     * fichamento pelo do primeiro bloco da fase, artigo pelo do bloco caput.
     *
     * @return array<int, array<int, string>>
     */
    public function inventory(Legislation $law): array
    {
        $blocks = DB::table('legislation_segments')
            ->where('legislation_id', $law->id)
            ->where('is_block', true)
            ->orderBy('char_start')
            ->orderBy('id')
            ->get(['id', 'segment_type']);

        $squareOf = [];
        $squares = [];
        foreach ($blocks->values() as $i => $block) {
            $square = intdiv($i, StudyMaterialService::SQUARE_BLOCKS) + 1;
            $squareOf[$block->id] = $square;
            $squares[$square] ??= [];
            if ($block->segment_type === 'caput') {
                $squares[$square][] = 'article:'.$block->id;
            }
        }

        $materials = StudyMaterial::where('legislation_id', $law->id)->where('status', StudyMaterial::STATUS_PUBLISHED)
            ->with(['questions' => fn ($q) => $q->orderBy('position')])->orderBy('id')->get();
        foreach ($materials as $material) {
            $square = $squareOf[$material->last_block_id] ?? null;
            if ($square) {
                $squares[$square][] = 'aula:'.$material->uuid;
                foreach ($material->questions as $question) {
                    $squares[$square][] = 'question:'.$question->uuid;
                }
            }
        }

        $fichamentos = PhaseFichamento::where('legislation_id', $law->id)->where('status', PhaseFichamento::STATUS_PUBLISHED)->orderBy('id')->get(['uuid', 'first_block_id']);
        foreach ($fichamentos as $fichamento) {
            $square = $squareOf[$fichamento->first_block_id] ?? null;
            if ($square) {
                $squares[$square][] = 'fichamento:'.$fichamento->uuid;
            }
        }

        return $squares;
    }

    /** O quadrado (a partir de 1) em que fica o bloco da lei, ou null se o bloco não é dela. */
    public function squareOfBlock(Legislation $law, int $blockId): ?int
    {
        $ids = DB::table('legislation_segments')->where('legislation_id', $law->id)->where('is_block', true)
            ->orderBy('char_start')->orderBy('id')->pluck('id')->all();
        $index = array_search($blockId, $ids, true);

        return $index === false ? null : intdiv($index, StudyMaterialService::SQUARE_BLOCKS) + 1;
    }

    /** As chaves já revisadas no sumário, para a lei. */
    public function reviewedKeys(Legislation $law): array
    {
        $rows = OutlineItem::where('legislation_id', $law->id)
            ->select('item_type', 'item_id')->distinct()->get();

        $uuids = [
            OutlineItem::TYPE_QUESTION => StudyQuestion::whereIn('id', $rows->where('item_type', OutlineItem::TYPE_QUESTION)->pluck('item_id'))->pluck('uuid', 'id'),
            OutlineItem::TYPE_AULA => StudyMaterial::whereIn('id', $rows->where('item_type', OutlineItem::TYPE_AULA)->pluck('item_id'))->pluck('uuid', 'id'),
            OutlineItem::TYPE_FICHAMENTO => PhaseFichamento::whereIn('id', $rows->where('item_type', OutlineItem::TYPE_FICHAMENTO)->pluck('item_id'))->pluck('uuid', 'id'),
        ];

        $keys = [];
        foreach ($rows as $row) {
            $id = $row->item_type === OutlineItem::TYPE_ARTICLE ? $row->item_id : ($uuids[$row->item_type][$row->item_id] ?? null);
            if ($id !== null) {
                $keys[$row->item_type.':'.$id] = true;
            }
        }

        return $keys;
    }

    /** O andamento da lei no sumário: quadrados e itens revisados. */
    public function status(Legislation $law): array
    {
        $inventory = $this->inventory($law);
        $reviewed = $this->reviewedKeys($law);

        $items = ['total' => 0, 'reviewed' => 0];
        $done = 0;
        $next = null;
        foreach ($inventory as $square => $keys) {
            $missing = array_filter($keys, fn ($key) => ! isset($reviewed[$key]));
            $items['total'] += count($keys);
            $items['reviewed'] += count($keys) - count($missing);
            if ($missing) {
                $next ??= $square;
            } else {
                $done++;
            }
        }

        return [
            'squares' => count($inventory),
            'squares_done' => $done,
            'next_square' => $next,
            'complete' => $next === null,
            'items' => $items,
        ];
    }

    /**
     * O conteúdo de um quadrado para o agente classificar: os artigos (com o texto inteiro, até
     * o próximo caput), as aulas (título, temas e começo), as questões e os fichamentos.
     */
    public function squareContent(Legislation $law, int $square, array $reviewed = []): array
    {
        $keys = $this->inventory($law)[$square] ?? [];
        $byType = collect($keys)->groupBy(fn ($key) => Str::before($key, ':'))->map(fn ($group) => $group->map(fn ($key) => Str::after($key, ':'))->all());

        $articles = [];
        $caputIds = array_map('intval', $byType[OutlineItem::TYPE_ARTICLE] ?? []);
        if ($caputIds) {
            $first = DB::table('legislation_segments')->where('id', $caputIds[0])->value('char_start');
            $wanted = array_flip($caputIds);
            $current = null;
            $texts = [];
            $refs = [];
            $rows = DB::table('legislation_segments')->where('legislation_id', $law->id)->where('is_block', true)
                ->where('char_start', '>=', $first)->orderBy('char_start')->orderBy('id')
                ->select(['id', 'segment_type', 'article_reference', 'original_text'])->cursor();
            foreach ($rows as $row) {
                if ($row->segment_type === 'caput') {
                    if (! isset($wanted[$row->id]) && count($texts) === count($caputIds)) {
                        break;
                    }
                    $current = isset($wanted[$row->id]) ? $row->id : null;
                    if ($current) {
                        $texts[$current] = '';
                        $refs[$current] = $row->article_reference;
                    }
                }
                if ($current && mb_strlen($texts[$current]) < self::ARTICLE_CHARS) {
                    $texts[$current] = trim($texts[$current]."\n".trim((string) $row->original_text));
                }
            }
            foreach ($caputIds as $id) {
                $articles[] = [
                    'key' => "article:{$id}",
                    'article_reference' => $refs[$id] ?? null,
                    'text' => Str::limit($texts[$id] ?? '', self::ARTICLE_CHARS),
                    'reviewed' => isset($reviewed["article:{$id}"]),
                ];
            }
        }

        $aulas = [];
        $questions = [];
        $materials = StudyMaterial::whereIn('uuid', $byType[OutlineItem::TYPE_AULA] ?? [])->with(['questions' => fn ($q) => $q->orderBy('position')])->orderBy('id')->get();
        foreach ($materials as $material) {
            $aulas[] = [
                'key' => "aula:{$material->uuid}",
                'title' => $material->title,
                'topics' => $this->headings($material->summary),
                'excerpt' => Str::limit($this->plain($material->summary), 600),
                'reviewed' => isset($reviewed["aula:{$material->uuid}"]),
            ];
            foreach ($material->questions as $question) {
                $questions[] = [
                    'key' => "question:{$question->uuid}",
                    'aula' => "aula:{$material->uuid}",
                    'statement' => $question->statement,
                    'options' => $question->options,
                    'legal_basis' => $question->legal_basis,
                    'reviewed' => isset($reviewed["question:{$question->uuid}"]),
                ];
            }
        }

        $fichamentos = PhaseFichamento::whereIn('uuid', $byType[OutlineItem::TYPE_FICHAMENTO] ?? [])->orderBy('id')->get()->map(fn ($fichamento) => [
            'key' => "fichamento:{$fichamento->uuid}",
            'title' => $fichamento->title,
            'topics' => $this->headings($fichamento->summary),
            'excerpt' => Str::limit($this->plain($fichamento->summary), 600),
            'reviewed' => isset($reviewed["fichamento:{$fichamento->uuid}"]),
        ])->all();

        return compact('articles', 'aulas', 'questions', 'fichamentos');
    }

    /**
     * Grava a classificação de um quadrado. Tem de vir com todos os itens dele, cada um com os
     * ids dos assuntos (lista vazia: revisado, não cabe em nenhum). Refazer um quadrado troca a
     * classificação anterior dos itens mandados.
     *
     * @param  array<int, mixed>  $items  [{key, topics: [id, ...]}]
     * @return array{items: int, links: int}
     *
     * @throws ValidationException
     */
    public function classify(Legislation $law, int $square, mixed $items): array
    {
        $inventory = $this->inventory($law);
        if (! isset($inventory[$square])) {
            throw ValidationException::withMessages(['square' => 'A lei tem '.count($inventory).' quadrados; o quadrado '.$square.' não existe.']);
        }

        $expected = array_flip($inventory[$square]);
        $topicIds = OutlineTopic::pluck('id')->flip();
        $errors = [];
        $clean = [];

        if (! is_array($items) || ! array_is_list($items)) {
            throw ValidationException::withMessages(['items' => 'Mande "items" como uma lista: [{"key": "article:5012", "topics": [17, 18]}].']);
        }

        foreach ($items as $i => $item) {
            $key = is_array($item) ? (string) ($item['key'] ?? '') : '';
            $topics = is_array($item) ? ($item['topics'] ?? null) : null;
            if (! isset($expected[$key])) {
                $errors["items.{$i}.key"][] = "\"{$key}\" não é um item do quadrado {$square}. Use as chaves de GET /outline/next.";

                continue;
            }
            if (! is_array($topics) || ! array_is_list($topics)) {
                $errors["items.{$i}.topics"][] = 'Mande "topics" como lista de ids de assuntos ([] se o item não cabe em nenhum).';

                continue;
            }
            $topics = array_values(array_unique(array_map('intval', $topics)));
            if (count($topics) > self::MAX_TOPICS_PER_ITEM) {
                $errors["items.{$i}.topics"][] = 'Cada item vai para no máximo '.self::MAX_TOPICS_PER_ITEM.' assuntos: escolha os mais específicos.';
            }
            $unknown = array_filter($topics, fn ($id) => ! $topicIds->has($id));
            if ($unknown) {
                $errors["items.{$i}.topics"][] = 'Estes assuntos não existem no sumário: '.implode(', ', $unknown).'.';
            }
            $clean[$key] = $topics;
        }

        $missing = array_diff(array_keys($expected), array_keys($clean));
        if ($missing && ! $errors) {
            $errors['items'][] = 'Faltam itens do quadrado (mande todos, com [] nos que não cabem em nenhum assunto): '.implode(', ', array_slice($missing, 0, 20)).(count($missing) > 20 ? '…' : '').'.';
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $ids = $this->internalIds(array_keys($clean));
        $links = 0;
        DB::transaction(function () use ($law, $clean, $ids, &$links) {
            $now = now();
            $rows = [];
            foreach ($clean as $key => $topics) {
                [$type, $id] = [Str::before($key, ':'), $ids[$key]];
                OutlineItem::where('item_type', $type)->where('item_id', $id)->delete();
                foreach ($topics ?: [null] as $topic) {
                    $rows[] = ['outline_topic_id' => $topic, 'legislation_id' => $law->id, 'item_type' => $type, 'item_id' => $id, 'created_at' => $now, 'updated_at' => $now];
                    $links += $topic ? 1 : 0;
                }
            }
            foreach (array_chunk($rows, 500) as $chunk) {
                OutlineItem::insert($chunk);
            }
        });

        return ['items' => count($clean), 'links' => $links];
    }

    /** A chave do item ("question:uuid") => o id dele na tabela. */
    private function internalIds(array $keys): array
    {
        $grouped = collect($keys)->groupBy(fn ($key) => Str::before($key, ':'))->map(fn ($group) => $group->map(fn ($key) => Str::after($key, ':')));
        $lookup = [
            OutlineItem::TYPE_QUESTION => fn ($uuids) => StudyQuestion::whereIn('uuid', $uuids)->pluck('id', 'uuid'),
            OutlineItem::TYPE_AULA => fn ($uuids) => StudyMaterial::whereIn('uuid', $uuids)->pluck('id', 'uuid'),
            OutlineItem::TYPE_FICHAMENTO => fn ($uuids) => PhaseFichamento::whereIn('uuid', $uuids)->pluck('id', 'uuid'),
        ];

        $ids = [];
        foreach ($grouped as $type => $values) {
            $map = $type === OutlineItem::TYPE_ARTICLE ? $values->combine($values->map(fn ($v) => (int) $v)) : $lookup[$type]($values);
            foreach ($values as $value) {
                $ids["{$type}:{$value}"] = (int) $map[$value];
            }
        }

        return $ids;
    }

    /**
     * Os itens de um assunto, para a tela do admin, por tipo e com o que identifica cada um.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function topicItems(OutlineTopic $topic): array
    {
        $rows = OutlineItem::where('outline_topic_id', $topic->id)->get(['item_type', 'item_id', 'legislation_id']);
        $ids = fn (string $type) => $rows->where('item_type', $type)->pluck('item_id')->all();
        $laws = Legislation::whereIn('id', $rows->pluck('legislation_id')->unique())->get(['id', 'title', 'slug'])->keyBy('id');
        $public = app(PublicLawService::class);

        $articles = DB::table('legislation_segments')->whereIn('id', $ids(OutlineItem::TYPE_ARTICLE))
            ->orderBy('legislation_id')->orderBy('char_start')->get(['id', 'legislation_id', 'char_start', 'original_text'])
            ->map(function ($block) use ($laws, $public) {
                $law = $laws[$block->legislation_id] ?? null;
                $article = $law ? $public->articleAt($law, (int) $block->char_start) : null;

                return [
                    'label' => $article['label'] ?? Str::limit(trim((string) $block->original_text), 40),
                    'law' => $law?->title,
                    // Sem o "Art. 5º", que já está no rótulo
                    'excerpt' => Str::limit(preg_replace('/^Art\.?\s*[\d.]+\s*[ºo°]?(?:\s*-\s*[A-Z]{1,3}\b)?\.?\s*/u', '', preg_replace('/\s+/u', ' ', trim((string) $block->original_text))), 160),
                    'url' => $law && $article && $law->slug ? route('public.article', ['slug' => $law->slug, 'article' => $article['key']]) : null,
                ];
            })->all();

        $questions = StudyQuestion::whereIn('id', $ids(OutlineItem::TYPE_QUESTION))->with('material:id,legislation_id')->orderBy('study_material_id')->orderBy('position')->get()
            ->map(fn ($question) => [
                'statement' => Str::limit(preg_replace('/\s+/u', ' ', $question->statement), 220),
                'law' => $laws[$question->material?->legislation_id]->title ?? null,
                'legal_basis' => $question->legal_basis,
                'url' => ($law = $laws[$question->material?->legislation_id] ?? null) && $law->slug
                    ? route('public.question', ['law' => $law->slug, 'slug' => PublicQuestionService::slug($question->statement, $question->uuid)])
                    : null,
            ])->all();

        $aulas = StudyMaterial::whereIn('id', $ids(OutlineItem::TYPE_AULA))->orderBy('legislation_id')->orderBy('id')->get(['uuid', 'title', 'legislation_id'])
            ->map(fn ($material) => ['title' => $material->title, 'law' => $laws[$material->legislation_id]->title ?? null, 'url' => route('admin.study-materials.edit', $material->uuid)])->all();

        $fichamentos = PhaseFichamento::whereIn('id', $ids(OutlineItem::TYPE_FICHAMENTO))->orderBy('legislation_id')->orderBy('id')->get(['uuid', 'title', 'legislation_id'])
            ->map(fn ($fichamento) => ['title' => $fichamento->title, 'law' => $laws[$fichamento->legislation_id]->title ?? null, 'url' => route('admin.fichamentos.edit', $fichamento->uuid)])->all();

        return compact('articles', 'questions', 'aulas', 'fichamentos');
    }

    /** Os títulos (## e ###) do markdown: os temas da aula. */
    private function headings(?string $markdown): array
    {
        preg_match_all('/^#{2,3}\s+(.+)$/mu', (string) $markdown, $matches);

        return array_values(array_map(fn ($title) => trim($title, ' *#'), $matches[1]));
    }

    private function plain(?string $markdown): string
    {
        $text = preg_replace(['/^#+\s+.*$/mu', '/[*_`>|]/u', '/\s+/u'], ['', '', ' '], (string) $markdown);

        return trim((string) $text);
    }
}
