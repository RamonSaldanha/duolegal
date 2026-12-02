<?php

namespace App\Services;

use App\Models\EnergyTransaction;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Energia do mapa novo (app e /play), no lugar das vidas. Os números ficam em
 * config/energy.php.
 *
 * - Fase nova: precisa de `phase.open` para abrir; cada tentativa custa (a errada custa mais)
 *   e a cada `combo_every` blocos certos seguidos volta um tanto. Se a energia acaba no meio,
 *   a pessoa sai e perde a fase (o finish é recusado).
 * - Revisão: custa como a fase nova, abre com `review.open` e não tem combo (não recarrega).
 * - Desafio do quadrado: cada questão nova custa e também tem combo; refazer material já
 *   feito custa o mesmo, sem combo.
 * - Fichamento: custa `fichamento.cost` e rende `fichamento.reward`, os dois no fim (ele só
 *   é gravado no fim) e só na primeira conclusão; o prêmio, até `reward_daily` por dia.
 * - Dia da prova: a primeira vez não custa; rende energia e pode passar da barra cheia
 *   (`super_max`). Refazer custa `exam.retake` ao começar e não rende.
 * - Mesmo acertando tudo, a energia acaba: o combo nunca paga o que os acertos custaram.
 * - O tempo devolve +1 a cada `regen_minutes`, até a barra cheia. A conta é feita na leitura,
 *   a partir de `energy_updated_at` (não há cron).
 * - Quem assina tem energia infinita: nada é gasto nem ganho. O combo dele vale XP
 *   (`subscriber_combo_xp`): na fase, fica guardado em `combos` e sai no fim, só na primeira
 *   conclusão (BetaPlayController::betaFinish); no desafio, sai na hora, porque cada questão
 *   só é respondida uma vez.
 *
 * A fase ou o desafio em jogo fica em `users.energy_run` (a sequência do combo e se a energia
 * acabou no meio).
 */
class EnergyService
{
    /** Origem do XP do combo de quem assina, em `xp_transactions`. */
    const COMBO_XP_SOURCE = 'combo';

    public function max(): int
    {
        return (int) config('energy.max');
    }

    public function infinite(User $user): bool
    {
        return $user->hasActiveSubscription();
    }

    /** A energia agora, já com a recarga que o tempo deu (sem gravar). */
    public function current(User $user): int
    {
        return $this->regenerated($user)[0];
    }

    /** Tem pelo menos `$need` (ou energia infinita). */
    public function has(User $user, int $need): bool
    {
        return $this->infinite($user) || $this->current($user) >= $need;
    }

    /** Quando vem o próximo +1, ou null se a barra está cheia (ou é infinita). */
    public function nextAt(User $user): ?CarbonInterface
    {
        [$energy, $since] = $this->regenerated($user);

        if ($energy >= $this->max() || $since === null || $this->infinite($user)) {
            return null;
        }

        return $since->copy()->addMinutes((int) config('energy.regen_minutes'));
    }

    /**
     * A energia para as telas.
     *
     * @return array{value: int, max: int, next_at: string|null, infinite: bool}
     */
    public function payload(User $user): array
    {
        return [
            'value' => $this->current($user),
            'max' => $this->max(),
            'next_at' => $this->nextAt($user)?->toIso8601String(),
            'infinite' => $this->infinite($user),
        ];
    }

    /**
     * Soma (ou tira, se negativo) energia e escreve no livro. O gasto para em 0; o ganho para
     * em `$cap` (a barra cheia, por padrão), sem nunca tirar o que já passa dele. Quem assina
     * não gasta nem ganha.
     *
     * @return int o quanto a energia mudou de fato
     */
    public function apply(User $user, int $delta, string $reason, ?int $cap = null): int
    {
        if ($delta === 0 || $this->infinite($user)) {
            return 0;
        }

        return DB::transaction(function () use ($user, $delta, $reason, $cap) {
            $row = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            [$energy, $since] = $this->regenerated($row);

            $new = $delta < 0
                ? max(0, $energy + $delta)
                : max($energy, min($cap ?? $this->max(), $energy + $delta));

            // A recarga conta da hora em que a barra deixou de estar cheia
            if ($new >= $this->max()) {
                $since = null;
            } elseif ($energy >= $this->max() || $since === null) {
                $since = now();
            }

            $this->store($row, $user, ['energy' => $new, 'energy_updated_at' => $since]);

            if ($new !== $energy) {
                EnergyTransaction::create(['user_id' => $user->id, 'amount' => $new - $energy, 'reason' => $reason]);
            }

            return $new - $energy;
        });
    }

    /** Completa a energia até `$level`, se estiver abaixo. */
    public function fillTo(User $user, int $level, string $reason): int
    {
        $missing = $level - $this->current($user);

        return $missing > 0 ? $this->apply($user, $missing, $reason, $level) : 0;
    }

    /** Começa a fase ou o desafio em jogo (a sequência do combo zera). */
    public function startRun(User $user, array $run): void
    {
        $this->store(null, $user, ['energy_run' => $run]);
    }

    public function clearRun(User $user): void
    {
        $this->store(null, $user, ['energy_run' => null]);
    }

    /**
     * Uma tentativa de bloco na fase em jogo: cobra, conta a sequência e dá o combo (só na fase
     * nova; a revisão não recarrega). Se a energia chega a 0 e ainda falta bloco, a pessoa está
     * fora (`out`) e a fase (ou a revisão) é perdida.
     *
     * @param  array{kind: string, id: int, review: bool, pending: int, corrects: int, streak: int, out: bool, combos?: int}  $run
     * @return array{energy: array<string, mixed>, combo: array{streak: int, gained: int, xp: int}|null, out_of_energy: bool}
     */
    public function phaseAttempt(User $user, array $run, bool $correct): array
    {
        $review = (bool) $run['review'];
        $rules = config($review ? 'energy.review' : 'energy.phase');

        if (! $run['out']) {
            $this->apply($user, -$rules[$correct ? 'correct' : 'wrong'], match (true) {
                $review => EnergyTransaction::REVIEW,
                $correct => EnergyTransaction::PHASE,
                default => EnergyTransaction::FAIL,
            });
        }

        $combo = null;
        if ($correct) {
            $run['corrects']++;
            $combo = $review ? null : $this->streak($user, $run, $rules, EnergyTransaction::COMBO);
            // O XP do combo de quem assina sai no fim da fase (phaseComboXp)
            if ($combo && $combo['xp'] > 0) {
                $run['combos'] = ($run['combos'] ?? 0) + 1;
            }
        } else {
            $run['streak'] = 0;
        }

        $run['out'] = $run['out'] || (! $this->has($user, 1) && $run['corrects'] < $run['pending']);
        $this->startRun($user, $run);

        return ['energy' => $this->payload($user), 'combo' => $combo, 'out_of_energy' => $run['out']];
    }

    /**
     * Uma questão respondida no desafio do quadrado. `$remaining`: ainda falta questão no
     * desafio depois desta (se a energia acabou, a pessoa sai e volta depois de onde parou).
     * `$review`: material já feito; custa o mesmo e não tem combo. O combo de quem assina vale
     * XP na hora, com origem `combo` no material respondido (`$material`, `$legislationId`).
     *
     * @return array{energy: array<string, mixed>, combo: array{streak: int, gained: int, xp: int}|null, out_of_energy: bool}
     */
    public function challengeAnswer(User $user, string $key, bool $correct, bool $remaining, bool $review = false, ?int $material = null, ?int $legislationId = null): array
    {
        $rules = config('energy.challenge');
        $run = $user->energy_run;

        if (($run['kind'] ?? null) !== 'challenge' || ($run['id'] ?? null) !== $key) {
            $run = ['kind' => 'challenge', 'id' => $key, 'streak' => 0];
        }

        $this->apply($user, -$rules['question'], EnergyTransaction::CHALLENGE);

        $combo = null;
        if ($correct) {
            $combo = $review ? null : $this->streak($user, $run, $rules, EnergyTransaction::COMBO);
            if ($combo && $combo['xp'] > 0) {
                $user->addXp($combo['xp'], self::COMBO_XP_SOURCE, $material, $legislationId);
            }
        } else {
            $run['streak'] = 0;
        }

        $this->startRun($user, $run);

        return [
            'energy' => $this->payload($user),
            'combo' => $combo,
            'out_of_energy' => $remaining && ! $this->has($user, 1),
        ];
    }

    /**
     * A energia que uma tentativa do Dia da prova rende: um tanto por questão acertada pela
     * primeira vez e, só na primeira entrega, o combo de acertos seguidos (na ordem em que
     * foram respondidas).
     *
     * @param  array<int, array{correct: bool}>  $answers
     */
    public function examGain(array $answers, int $newlyCorrect, bool $first): int
    {
        $rules = config('energy.exam');
        $gain = $newlyCorrect * $rules['correct'];

        if ($first) {
            $streak = 0;
            foreach ($answers as $given) {
                $streak = $given['correct'] ? $streak + 1 : 0;
                if ($streak > 0 && $streak % $rules['combo_every'] === 0) {
                    $gain += $rules['combo_gain'];
                }
            }
        }

        return $gain;
    }

    /**
     * O XP dos combos de quem assina na fase em jogo, a pagar no fim dela. Nunca mais combos
     * do que os blocos da fase permitem (cada bloco só fecha uma vez com acerto).
     */
    public function phaseComboXp(User $user, array $run): int
    {
        $rules = config('energy.phase');
        $combos = min((int) ($run['combos'] ?? 0), intdiv((int) ($run['pending'] ?? 0), $rules['combo_every']));

        return $combos > 0 ? $user->boostedXp($combos * (int) $rules['subscriber_combo_xp']) : 0;
    }

    /**
     * Fichamento concluído (a primeira vez): cobra o custo e paga o prêmio, se ainda há prêmio
     * hoje (`fichamento.reward_daily`, o dia de Brasília). Devolve quanto o prêmio rendeu de fato.
     */
    public function fichamento(User $user): int
    {
        $rules = config('energy.fichamento');

        $this->apply($user, -$rules['cost'], EnergyTransaction::FICHAMENTO_COST);

        return $this->fichamentoRewardsLeft($user) > 0
            ? $this->apply($user, $rules['reward'], EnergyTransaction::FICHAMENTO_REWARD)
            : 0;
    }

    /** Quantos fichamentos ainda rendem energia hoje (o dia de Brasília). */
    public function fichamentoRewardsLeft(User $user): int
    {
        $dayStart = now(config('energy.ad_timezone'))->startOfDay()->setTimezone(config('app.timezone'));
        $today = EnergyTransaction::where('user_id', $user->id)
            ->where('reason', EnergyTransaction::FICHAMENTO_REWARD)
            ->where('created_at', '>=', $dayStart)
            ->count();

        return max(0, (int) config('energy.fichamento.reward_daily') - $today);
    }

    /** Cobra o começo de uma prova refeita. Falso se não há energia para isso. */
    public function examRetake(User $user): bool
    {
        $cost = (int) config('energy.exam.retake');

        if (! $this->has($user, $cost)) {
            return false;
        }

        $this->apply($user, -$cost, EnergyTransaction::EXAM_RETAKE);

        return true;
    }

    /** Credita o Dia da prova (pode passar da barra cheia) e, com nota alta, completa a barra. */
    public function creditExam(User $user, int $gain, bool $fill): int
    {
        $gained = $this->apply($user, $gain, EnergyTransaction::EXAM, (int) config('energy.super_max'));

        return $gained + ($fill ? $this->fillTo($user, $this->max(), EnergyTransaction::EXAM) : 0);
    }

    // ==================== PRIVATE METHODS ====================

    /**
     * Conta mais um acerto na sequência e dá o combo quando ela fecha um múltiplo de
     * `combo_every`: energia para quem não assina, XP (`xp`, ainda não creditado) para quem
     * assina.
     *
     * @return array{streak: int, gained: int, xp: int}|null
     */
    private function streak(User $user, array &$run, array $rules, string $reason): ?array
    {
        $run['streak'] = ($run['streak'] ?? 0) + 1;

        if ($run['streak'] % $rules['combo_every'] !== 0) {
            return null;
        }

        if ($this->infinite($user)) {
            return ['streak' => $run['streak'], 'gained' => 0, 'xp' => $user->boostedXp((int) $rules['subscriber_combo_xp'])];
        }

        return ['streak' => $run['streak'], 'gained' => $this->apply($user, $rules['combo_gain'], $reason), 'xp' => 0];
    }

    /**
     * A energia com a recarga do tempo, e a partir de quando conta a próxima.
     *
     * @return array{0: int, 1: CarbonInterface|null}
     */
    private function regenerated(User $user): array
    {
        $energy = (int) ($user->energy ?? $this->max());
        $since = $user->energy_updated_at;

        if ($energy >= $this->max() || $since === null) {
            return [$energy, $since];
        }

        $minutes = (int) config('energy.regen_minutes');
        $steps = intdiv(max(0, now()->getTimestamp() - $since->getTimestamp()), $minutes * 60);

        if ($steps === 0) {
            return [$energy, $since];
        }

        $energy = min($this->max(), $energy + $steps);

        return [$energy, $energy >= $this->max() ? null : $since->copy()->addMinutes($steps * $minutes)];
    }

    /** Grava na linha (a travada, se houver) e deixa o model de quem chamou igual. */
    private function store(?User $row, User $user, array $values): void
    {
        ($row ?? $user)->forceFill($values)->save();

        if ($row !== null) {
            $user->forceFill($values)->syncOriginalAttributes(array_keys($values));
        }
    }
}
