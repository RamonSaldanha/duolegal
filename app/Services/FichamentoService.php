<?php

namespace App\Services;

use App\Http\Controllers\BetaPlayController;
use App\Models\Legislation;
use App\Models\PhaseFichamento;
use App\Models\StudyMaterial;
use App\Models\User;
use App\Models\UserFichamento;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Fichamento: o resumo curto de uma fase de lei seca e as 2 anotações que o aluno escreve
 * depois de lê-lo. Fica na bolinha paralela de cada etapa do mapa (uma por etapa).
 *
 * - **Um por fase.** A fase são 10 blocos contados do início da lei (como o mapa corta), então
 *   ela é a mesma para todo aluno. O fichamento vale para a fase cujo primeiro e último bloco
 *   são os dele.
 * - **Liberado** para quem concluiu a fase (contado no progresso dos blocos, nada a gravar).
 *   Fase sem fichamento publicado não libera nada.
 * - **Desatualizado:** se o texto de um bloco muda, um bloco some ou um bloco novo desloca a
 *   fase, ele sai do mapa (o `content_hash` e o corte da fase deixam de bater).
 * - **Não trava nada:** nem a trilha nem o Dia da prova.
 * - **Grava só no fim:** as 2 anotações juntas, conferidas pelo WritingCheck. A primeira (e única)
 *   conclusão dá o XP (leitura + anotações) e a energia (custa 3, rende 5; EnergyService).
 */
class FichamentoService
{
    /** XP da primeira conclusão: a leitura vale mais, cada anotação vale pouco. */
    public const XP_READING = 20;

    public const XP_PER_NOTE = 5;

    /** Origem do XP em `xp_transactions`. */
    public const XP_SOURCE = 'fichamento';

    /** A frase que cada anotação continua. */
    public const NOTE_PROMPTS = ['Sobre o conteúdo, eu aprendi que', 'Sobre o conteúdo, eu também aprendi que'];

    /** Tamanho do resumo, em palavras: o agente mira em TARGET_SUMMARY_WORDS (desde 06/12/2026, uma aula de uns 4 minutos). */
    public const MIN_SUMMARY_WORDS = 450;

    public const MAX_SUMMARY_WORDS = 1100;

    public const TARGET_SUMMARY_WORDS = '700 a 900';

    public function __construct(private StudyMaterialService $materials) {}

    public static function xpTotal(): int
    {
        return self::XP_READING + self::XP_PER_NOTE * count(self::NOTE_PROMPTS);
    }

    // ==================== FASES DA LEI ====================

    /**
     * As fases da lei, na ordem: os ids dos blocos de cada uma (10 a 10, do início da lei).
     *
     * @return array<int, array<int, int>>
     */
    public function phasesOf(Legislation $legislation): array
    {
        $ids = DB::table('legislation_segments')
            ->where('legislation_id', $legislation->id)
            ->where('is_block', true)
            ->orderBy('char_start')
            ->orderBy('id')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_chunk($ids, BetaPlayController::BETA_BLOCKS_PER_PHASE);
    }

    /**
     * As fases da lei que ainda não têm fichamento (nem pulado), agrupadas por quadrado do
     * mapa (4 fases).
     *
     * @return array<int, array<int, int>> número do quadrado (a partir de 1) => índices das fases pendentes
     */
    public function pendingBySquare(Legislation $legislation, array $phases): array
    {
        $taken = PhaseFichamento::where('legislation_id', $legislation->id)->pluck('first_block_id')->filter()->flip();

        $squares = [];
        foreach ($phases as $index => $blocks) {
            if (! $taken->has($blocks[0])) {
                $squares[intdiv($index, BetaPlayController::PHASES_PER_GROUP) + 1][] = $index;
            }
        }

        return $squares;
    }

    /**
     * Confere o que o agente mandou e devolve os dados limpos, um por fase: a fase tem de ser da
     * lei, estar inteira (do primeiro ao último bloco dela) e ainda sem fichamento.
     *
     * @return array<int, array<string, mixed>>
     *
     * @throws ValidationException
     */
    public function validateBatch(Legislation $legislation, array $items): array
    {
        $phases = $this->phasesOf($legislation);
        $byFirst = [];
        foreach ($phases as $index => $blocks) {
            $byFirst[$blocks[0]] = $index;
        }
        $taken = PhaseFichamento::where('legislation_id', $legislation->id)->pluck('first_block_id')->filter()->flip();

        $errors = [];
        $clean = [];
        $seen = [];

        foreach (array_values($items) as $i => $item) {
            $first = (int) ($item['first_block_id'] ?? 0);
            $last = (int) ($item['last_block_id'] ?? 0);
            $index = $byFirst[$first] ?? null;

            if ($index === null) {
                $errors["fichamentos.{$i}.first_block_id"] = "O bloco {$first} não abre uma fase desta lei. Cada fase são 10 blocos contados do início da lei: use os first_block_id devolvidos por GET /fichamentos/next.";

                continue;
            }

            $blocks = $phases[$index];
            if ($last !== end($blocks)) {
                $errors["fichamentos.{$i}.last_block_id"] = 'A fase que começa no bloco '.$first.' termina no bloco '.end($blocks).". Recebido: {$last}. O fichamento cobre a fase inteira.";

                continue;
            }

            if ($taken->has($first) || isset($seen[$first])) {
                $errors["fichamentos.{$i}.first_block_id"] = "A fase que começa no bloco {$first} já tem fichamento (ou foi pulada). Use GET /fichamentos/next para ver as que faltam.";

                continue;
            }
            $seen[$first] = true;

            if (filled($item['skip_reason'] ?? null)) {
                $clean[] = ['blocks' => $blocks, 'skip_reason' => mb_substr(trim($item['skip_reason']), 0, 500)];

                continue;
            }

            $problems = $this->contentErrors($item);
            if ($problems) {
                foreach ($problems as $field => $message) {
                    $errors["fichamentos.{$i}.{$field}"] = $message;
                }

                continue;
            }

            $clean[] = ['blocks' => $blocks, 'title' => trim($item['title']), 'summary' => trim($item['summary'])];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $clean;
    }

    /**
     * O que está errado no título e no resumo de um fichamento (campo => mensagem); vazio se está
     * tudo certo. Vale para a gravação e para a reescrita.
     *
     * @return array<string, string>
     */
    public function contentErrors(array $item): array
    {
        $validator = Validator::make($item, [
            'title' => ['required', 'string', 'max:255'],
            'summary' => ['required', 'string', 'max:12000'],
        ], [
            'title.required' => 'Informe o título do fichamento (title), ou skip_reason para pular a fase.',
            'title.max' => 'O título (title) pode ter até 255 caracteres.',
            'summary.required' => 'Informe o resumo em markdown (summary), ou skip_reason para pular a fase.',
            'summary.max' => 'O resumo (summary) pode ter até 12000 caracteres.',
        ]);

        if ($validator->fails()) {
            return array_map(fn (array $messages) => $messages[0], $validator->errors()->messages());
        }

        $words = $this->summaryWords($item['summary']);
        if ($words < self::MIN_SUMMARY_WORDS || $words > self::MAX_SUMMARY_WORDS) {
            return ['summary' => "O resumo do fichamento tem {$words} palavras; precisa ter de ".self::MIN_SUMMARY_WORDS.' a '.self::MAX_SUMMARY_WORDS.' (o alvo é de '.self::TARGET_SUMMARY_WORDS.').'];
        }

        return [];
    }

    /** Palavras do resumo, contadas no texto que o aluno lê. */
    public function summaryWords(?string $summary): int
    {
        return (int) preg_match_all('/\p{L}+/u', strip_tags($this->materials->renderSummary($summary)));
    }

    /** A Aula publicada do quadrado em que a fase cai, se houver. */
    public function aulaFor(Legislation $legislation, array $phaseBlocks): ?StudyMaterial
    {
        return StudyMaterial::where('legislation_id', $legislation->id)
            ->where('status', StudyMaterial::STATUS_PUBLISHED)
            ->whereIn('last_block_id', $this->squareBlocksOf($legislation, $phaseBlocks[0]))
            ->first();
    }

    /** @return array<int, int> os blocos do quadrado que contém o bloco */
    public function squareBlocksOf(Legislation $legislation, int $blockId): array
    {
        $ids = array_merge(...$this->phasesOf($legislation) ?: [[]]);
        $position = array_search($blockId, $ids, true);
        if ($position === false) {
            return [];
        }
        $size = BetaPlayController::BETA_BLOCKS_PER_PHASE * BetaPlayController::PHASES_PER_GROUP;

        return array_slice($ids, intdiv($position, $size) * $size, $size);
    }

    // ==================== NO MAPA ====================

    /**
     * O fichamento de cada fase da trilha, quando há um publicado e atual, e se a pessoa já o
     * fez. Uma consulta para os fichamentos e uma para os feitos.
     *
     * @param  array<int, array<string, mixed>>  $phases  fases da trilha (com `id` e `block_ids`)
     * @return array<int, array{fichamento: PhaseFichamento, done: bool}> id da fase => fichamento
     */
    public function forPhases(User $user, array $phases): array
    {
        $phases = array_filter($phases, fn (array $phase) => ! empty($phase['block_ids']));
        if ($phases === []) {
            return [];
        }

        $lastOf = [];
        foreach ($phases as $phase) {
            $lastOf[(int) end($phase['block_ids'])] = $phase;
        }

        $found = collect();
        foreach (array_chunk(array_keys($lastOf), 5000) as $chunk) {
            $found = $found->merge(
                PhaseFichamento::where('status', PhaseFichamento::STATUS_PUBLISHED)->whereIn('last_block_id', $chunk)->get()
            );
        }

        // Só os que ainda cobrem exatamente a fase, com o mesmo texto
        $found = $found->filter(fn (PhaseFichamento $f) => (int) $lastOf[$f->last_block_id]['block_ids'][0] === (int) $f->first_block_id);
        $stale = array_flip($this->staleIds($found));
        $found = $found->reject(fn (PhaseFichamento $f) => isset($stale[$f->id]));

        $done = $found->isEmpty() ? collect() : UserFichamento::where('user_id', $user->id)
            ->whereIn('phase_fichamento_id', $found->pluck('id'))
            ->pluck('phase_fichamento_id')
            ->flip();

        $result = [];
        foreach ($found as $fichamento) {
            $result[$lastOf[$fichamento->last_block_id]['id']] = [
                'fichamento' => $fichamento,
                'done' => $done->has($fichamento->id),
            ];
        }

        return $result;
    }

    /**
     * A bolinha da etapa: quantos fichamentos a etapa tem, quantos a pessoa liberou (fases
     * concluídas) e fez, e o próximo a fazer (o mais antigo liberado, na ordem da trilha).
     * Nula se a etapa não tem nenhum fichamento publicado.
     *
     * @param  array<int, array<string, mixed>>  $groups  os quadrados da etapa (com `phases`)
     * @param  array<int, array{fichamento: PhaseFichamento, done: bool}>  $byPhase
     * @return array<string, mixed>|null
     */
    public function sectionBall(array $groups, array $byPhase): ?array
    {
        $total = 0;
        $released = 0;
        $done = 0;
        $next = null;

        foreach ($groups as $gi => $group) {
            foreach ($group['phases'] as $pi => $phase) {
                $own = $byPhase[$phase['id']] ?? null;
                if (! $own) {
                    continue;
                }
                $total++;
                $done += $own['done'] ? 1 : 0;
                if ($phase['is_complete']) {
                    $released++;
                    if (! $own['done'] && $next === null) {
                        $next = ['key' => $own['fichamento']->uuid, 'group_number' => $gi + 1, 'phase_number' => $pi + 1];
                    }
                }
            }
        }

        if ($total === 0) {
            return null;
        }

        return [
            // locked: nenhum liberado · open: há o que fazer · caught_up: fez todos os liberados · complete: fez todos
            'state' => match (true) {
                $done >= $total => 'complete',
                $released === 0 => 'locked',
                $done >= $released => 'caught_up',
                default => 'open',
            },
            'total' => $total,
            'released' => $released,
            'done' => $done,
            'next' => $next,
        ];
    }

    // ==================== DESATUALIZADO ====================

    /** sha256 dos textos dos blocos, na ordem da lei (a mesma conta do material). */
    public function contentHash(array $blockIds): string
    {
        return $this->materials->contentHash($blockIds);
    }

    /**
     * Ids dos fichamentos desatualizados: o texto de algum bloco mudou ou um bloco sumiu.
     *
     * @param  Collection<int, PhaseFichamento>  $fichamentos
     * @return array<int, int>
     */
    public function staleIds(Collection $fichamentos): array
    {
        $fichamentos = $fichamentos->reject(fn (PhaseFichamento $f) => $f->isSkipped());
        $blockIds = $fichamentos->flatMap(fn (PhaseFichamento $f) => $f->coveredBlockIds())->unique()->values();

        $texts = collect();
        foreach ($blockIds->chunk(5000) as $chunk) {
            $texts = $texts->union(
                DB::table('legislation_segments')->whereIn('id', $chunk->all())->where('is_block', true)
                    ->get(['id', 'char_start', 'original_text'])->keyBy('id')
            );
        }

        $stale = [];
        foreach ($fichamentos as $fichamento) {
            $covered = collect($fichamento->coveredBlockIds())->map(fn ($id) => $texts->get($id));

            if (
                $covered->isEmpty()
                || $covered->contains(null)
                || hash('sha256', implode("\n", $covered->sortBy([['char_start', 'asc'], ['id', 'asc']])->pluck('original_text')->all())) !== $fichamento->content_hash
            ) {
                $stale[] = $fichamento->id;
            }
        }

        return $stale;
    }

    // ==================== A TELA ====================

    /**
     * Palavras do resumo (sem acento, 5 letras ou mais) que, se a pessoa usar na anotação,
     * aparecem como "Você usou: ...". Não reprova nada.
     *
     * @return array<int, string>
     */
    public function themeWords(?string $summary): array
    {
        $text = mb_strtolower(strip_tags($this->materials->renderSummary($summary)));
        preg_match_all('/\p{L}{5,}/u', $text, $found);
        $plain = fn (string $word) => strtr($word, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i',
            'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c',
        ]);

        return array_values(array_unique(array_map($plain, $found[0])));
    }

    // ==================== GRAVAR ====================

    /**
     * Grava o fichamento feito, com as 2 anotações já conferidas, e dá o XP e a energia (só
     * nesta primeira e única conclusão).
     *
     * @param  array<int, string>  $notes
     * @return array{xp_gained: int, energy_gained: int}
     */
    public function complete(User $user, PhaseFichamento $fichamento, array $notes): array
    {
        return DB::transaction(function () use ($user, $fichamento, $notes) {
            // Dois envios ao mesmo tempo não dão o prêmio duas vezes
            User::whereKey($user->id)->lockForUpdate()->first();
            if (UserFichamento::where('user_id', $user->id)->where('phase_fichamento_id', $fichamento->id)->exists()) {
                return ['xp_gained' => 0, 'energy_gained' => 0];
            }

            UserFichamento::create([
                'user_id' => $user->id,
                'phase_fichamento_id' => $fichamento->id,
                'note_1' => $notes[0],
                'note_2' => $notes[1],
                'completed_at' => now(),
            ]);

            $xp = $user->boostedXp(self::xpTotal());
            $user->addXp($xp, self::XP_SOURCE, $fichamento->id, $fichamento->legislation_id);

            return ['xp_gained' => $xp, 'energy_gained' => app(EnergyService::class)->fichamento($user)];
        });
    }
}
