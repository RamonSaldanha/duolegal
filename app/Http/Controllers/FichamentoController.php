<?php

namespace App\Http\Controllers;

use App\Models\PhaseFichamento;
use App\Models\User;
use App\Models\UserFichamento;
use App\Services\EnergyService;
use App\Services\FichamentoService;
use App\Services\StudyMaterialService;
use App\Services\WritingCheck;
use App\Services\XpService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Fichamento: o que a bolinha paralela de cada etapa abre. O resumo curto de uma fase de lei
 * seca já concluída, na leitura guiada, e 2 anotações que continuam a frase "Sobre o conteúdo,
 * eu aprendi que". Grava só no fim, com as duas anotações conferidas (WritingCheck); a primeira
 * e única conclusão dá o XP e a energia (custa 3, rende 5). Não trava nada. Ver FichamentoService.
 */
class FichamentoController extends BetaPlayController
{
    public function show(string $fichamento): Response|RedirectResponse
    {
        $payload = $this->fichamentoPayload(Auth::user(), $fichamento);

        return match ($payload) {
            'unavailable' => redirect()->route('play.map'),
            'no_energy' => redirect()->route('beta.play.energy'),
            default => Inertia::render('BetaPlay/Fichamento', $payload),
        };
    }

    /**
     * Os dados do fichamento, ou por que ele não abre: 'unavailable' (a fase dele não está
     * concluída, ele já foi feito ou saiu do mapa) ou 'no_energy'. 404 se não existe. Com
     * `$withBlocks`, leva também `summary_blocks`, o resumo em blocos para o app desenhar.
     *
     * @return array<string, mixed>|'unavailable'|'no_energy'
     */
    protected function fichamentoPayload(User $user, string $key, bool $withBlocks = false): array|string
    {
        $found = $this->findFichamento($user, $key);

        if (! is_array($found)) {
            return $found;
        }

        $energy = app(EnergyService::class);
        $rules = config('energy.fichamento');
        if (! $energy->has($user, (int) $rules['cost'])) {
            return 'no_energy';
        }

        /** @var PhaseFichamento $fichamento */
        $fichamento = $found['fichamento'];
        $materials = app(StudyMaterialService::class);
        $service = app(FichamentoService::class);

        return [
            'fichamento' => [
                'key' => $fichamento->uuid,
                'title' => $fichamento->title,
                'legislation_title' => $fichamento->legislation->title,
                'section_number' => $found['section_number'],
                'group_number' => $found['group_number'],
                'phase_number' => $found['phase_number'],
                'summary_html' => $materials->renderSummary($fichamento->summary),
            ] + ($withBlocks ? ['summary_blocks' => $materials->summaryBlocks($fichamento->summary)] : []) + [
                // Palavras do resumo que, usadas na anotação, aparecem como "Você usou"
                'theme_words' => $service->themeWords($fichamento->summary),
            ],
            'notes' => [
                'prompts' => FichamentoService::NOTE_PROMPTS,
                'min_words' => WritingCheck::MIN_WORDS,
                'max_chars' => WritingCheck::MAX_CHARS,
            ],
            'xp' => [
                'reading' => FichamentoService::XP_READING,
                'note' => FichamentoService::XP_PER_NOTE,
            ],
            'energy' => $energy->payload($user),
            // 1 por passo, cobrado no fim junto com o prêmio (que pode já ter acabado hoje)
            'energy_cost' => (int) $rules['cost'],
            'energy_reward' => $energy->fichamentoRewardsLeft($user) > 0 ? (int) $rules['reward'] : 0,
        ];
    }

    /**
     * Fim do fichamento: confere as 2 anotações e grava tudo de uma vez, com o XP e a energia.
     * Anotação que não passa no verificador: 422, com a mensagem em `errors.notes.{n}`.
     */
    public function finish(Request $request, string $fichamento): JsonResponse
    {
        $count = count(FichamentoService::NOTE_PROMPTS);
        $validated = $request->validate([
            'notes' => ['required', 'array', "size:{$count}"],
            'notes.*' => ['required', 'string', 'max:400'],
        ]);

        $user = Auth::user();
        $found = $this->findFichamento($user, $fichamento);

        if (! is_array($found)) {
            return response()->json(['message' => 'Este fichamento não está disponível.', 'code' => 'unavailable'], 409);
        }

        $notes = array_map(fn (string $note) => trim((string) preg_replace('/\s+/u', ' ', $note)), array_values($validated['notes']));
        $errors = [];
        foreach ($notes as $i => $note) {
            $verdict = WritingCheck::check($note);
            if (! $verdict['ok']) {
                $errors["notes.{$i}"] = $verdict['message'];
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        /** @var PhaseFichamento $model */
        $model = $found['fichamento'];
        $result = app(FichamentoService::class)->complete($user, $model, $notes);

        $levelUp = $result['xp_gained'] > 0
            ? app(XpService::class)->detectDisciplineLevelUp($user, $model->legislation_id, $result['xp_gained'])
            : null;

        return response()->json($result + [
            'discipline_level_up' => $levelUp,
            'user' => [
                'xp' => $user->xp,
                'energy' => app(EnergyService::class)->payload($user),
            ],
        ]);
    }

    // ==================== PRIVATE METHODS ====================

    /**
     * O fichamento na trilha do usuário, com a posição da fase dele (etapa, quadrado e fase), ou
     * 'unavailable' se a fase não está concluída, se ele já foi feito ou se saiu do mapa
     * (desatualizado, fora das leis da pessoa). 404 se não existe ou não está publicado.
     *
     * @return array<string, mixed>|'unavailable'
     */
    private function findFichamento(User $user, string $key): array|string
    {
        $fichamento = PhaseFichamento::where('uuid', $key)->where('status', PhaseFichamento::STATUS_PUBLISHED)->first();

        abort_if(! $fichamento, 404);

        $trail = $this->trail($user);
        $phase = collect($trail['phases'])->first(
            fn (array $phase) => (int) ($phase['block_ids'][0] ?? 0) === (int) $fichamento->first_block_id
                && (int) end($phase['block_ids']) === (int) $fichamento->last_block_id
        );

        if (
            ! $phase
            || ! $phase['is_complete']
            || app(FichamentoService::class)->staleIds(collect([$fichamento])) !== []
            || UserFichamento::where('user_id', $user->id)->where('phase_fichamento_id', $fichamento->id)->exists()
        ) {
            return 'unavailable';
        }

        foreach ($trail['sections'] as $section) {
            foreach ($section['groups'] as $gi => $group) {
                foreach ($group['phases'] as $pi => $own) {
                    if ($own['id'] === $phase['id']) {
                        return [
                            'fichamento' => $fichamento,
                            'section_number' => $section['number'],
                            'group_number' => $gi + 1,
                            'phase_number' => $pi + 1,
                        ];
                    }
                }
            }
        }

        return 'unavailable';
    }
}
