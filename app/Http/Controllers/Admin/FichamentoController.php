<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\BetaPlayController;
use App\Http\Controllers\Controller;
use App\Models\Legislation;
use App\Models\LegislationSegment;
use App\Models\PhaseFichamento;
use App\Models\UserFichamento;
use App\Services\FichamentoService;
use App\Services\StudyMaterialService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Os fichamentos (a bolinha paralela de cada etapa) no admin: listar por lei, revisar, editar,
 * publicar, despublicar, confirmar o desatualizado e apagar. Quem escreve é o agente; aqui o
 * admin corrige. Editar não tira o fichamento de quem já o fez; apagar tira.
 */
class FichamentoController extends Controller
{
    public function __construct(private FichamentoService $fichamentos, private StudyMaterialService $materials) {}

    public function index(Request $request): Response
    {
        $legislations = Legislation::orderBy('title')->get(['id', 'uuid', 'title', 'status']);
        $counts = PhaseFichamento::selectRaw('legislation_id, COUNT(*) as total')->groupBy('legislation_id')->pluck('total', 'legislation_id');

        $selected = $legislations->firstWhere('uuid', $request->query('legislation'))
            ?? $legislations->first(fn ($legislation) => $counts->has($legislation->id))
            ?? $legislations->firstWhere('status', 'published')
            ?? $legislations->first();

        $rows = [];
        $progress = null;

        if ($selected) {
            $phases = $this->fichamentos->phasesOf($selected);
            $phaseIndex = [];
            foreach ($phases as $index => $blocks) {
                $phaseIndex[$blocks[0]] = $index;
            }

            $fichamentos = PhaseFichamento::where('legislation_id', $selected->id)->withCount('userFichamentos')->get();
            $stale = array_flip($this->staleIds($fichamentos, $phases));
            $label = $this->blockLabeler($fichamentos->pluck('first_block_id')->merge($fichamentos->pluck('last_block_id')));

            $rows = $fichamentos
                ->sortBy(fn (PhaseFichamento $f) => $phaseIndex[$f->first_block_id] ?? PHP_INT_MAX)
                ->map(function (PhaseFichamento $f) use ($phaseIndex, $stale, $label) {
                    $index = $phaseIndex[$f->first_block_id] ?? null;

                    return [
                        'uuid' => $f->uuid,
                        'title' => $f->title,
                        'status' => $f->status,
                        'skip_reason' => $f->skip_reason,
                        'is_stale' => isset($stale[$f->id]),
                        'phase' => $index !== null ? $index + 1 : null,
                        'square' => $index !== null ? intdiv($index, BetaPlayController::PHASES_PER_GROUP) + 1 : null,
                        'first_label' => $label($f->first_block_id),
                        'last_label' => $label($f->last_block_id),
                        'words' => $f->isSkipped() ? 0 : $this->fichamentos->summaryWords($f->summary),
                        'done_count' => $f->user_fichamentos_count,
                        'skill_version' => $f->skill_version,
                    ];
                })
                ->values();

            $progress = [
                'phases' => count($phases),
                'missing' => max(0, count($phases) - $fichamentos->count()),
            ];
        }

        return Inertia::render('admin/StudyMaterials/Fichamentos', [
            'legislations' => $legislations->map(fn ($legislation) => [
                'uuid' => $legislation->uuid,
                'title' => $legislation->title,
                'fichamentos' => (int) ($counts[$legislation->id] ?? 0),
            ])->values(),
            'selected' => $selected ? ['uuid' => $selected->uuid, 'title' => $selected->title] : null,
            'progress' => $progress,
            'fichamentos' => $rows,
            'limits' => $this->limits(),
        ]);
    }

    public function edit(PhaseFichamento $fichamento): Response|RedirectResponse
    {
        $legislation = $fichamento->legislation;

        if ($fichamento->isSkipped()) {
            return redirect()->route('admin.fichamentos.index', ['legislation' => $legislation->uuid]);
        }

        $phases = $this->fichamentos->phasesOf($legislation);
        $phase = collect($phases)->first(fn (array $blocks) => $blocks[0] === (int) $fichamento->first_block_id);
        $misplaced = ! $phase || $phase !== $fichamento->coveredBlockIds();
        $blocks = LegislationSegment::whereIn('id', $phase ?: $fichamento->coveredBlockIds())->orderBy('char_start')->orderBy('id')->get();
        $aula = $phase ? $this->fichamentos->aulaFor($legislation, $phase) : null;
        $index = $phase ? array_search($phase, $phases, true) : false;

        return Inertia::render('admin/StudyMaterials/FichamentoEdit', [
            'legislation' => $legislation->only(['uuid', 'title']),
            'fichamento' => [
                'uuid' => $fichamento->uuid,
                'title' => $fichamento->title,
                'summary' => $fichamento->summary,
                'status' => $fichamento->status,
                'is_stale' => in_array($fichamento->id, $this->staleIds(collect([$fichamento]), $phases), true),
                'misplaced' => $misplaced,
                'phase' => $index !== false ? $index + 1 : null,
                'square' => $index !== false ? intdiv($index, BetaPlayController::PHASES_PER_GROUP) + 1 : null,
                'generated_by_model' => $fichamento->generated_by_model,
                'skill_version' => $fichamento->skill_version,
                'done_count' => UserFichamento::where('phase_fichamento_id', $fichamento->id)->count(),
            ],
            'summaryHtml' => $this->materials->renderSummary($fichamento->summary),
            'blocks' => $blocks->map(fn (LegislationSegment $block) => [
                'id' => $block->id,
                'text' => $block->original_text,
            ])->values(),
            'aula' => $aula ? ['uuid' => $aula->uuid, 'title' => $aula->title] : null,
            'limits' => $this->limits(),
        ]);
    }

    /**
     * Salva título e resumo. O tamanho fica livre (o admin pode corrigir um fichamento antigo,
     * curto); a tela avisa quando sai do alvo. O hash não muda: aceitar um texto de lei novo é
     * com o "Revisei e confirmo".
     */
    public function update(Request $request, PhaseFichamento $fichamento): RedirectResponse
    {
        abort_if($fichamento->isSkipped(), 404);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'summary' => ['required', 'string', 'max:12000'],
        ], [
            'title.required' => 'Informe o título.',
            'summary.required' => 'O resumo não pode ficar vazio.',
            'summary.max' => 'O resumo pode ter até 12000 caracteres.',
        ]);

        $fichamento->update(['title' => trim($validated['title']), 'summary' => trim($validated['summary'])]);

        return back()->with('success', 'Fichamento salvo. Quem já o fez continua com ele feito.');
    }

    public function publish(PhaseFichamento $fichamento): RedirectResponse
    {
        abort_if($fichamento->isSkipped(), 404);

        $phases = $this->fichamentos->phasesOf($fichamento->legislation);
        if ($this->staleIds(collect([$fichamento]), $phases)) {
            return back()->with('error', 'O texto da lei mudou ou a fase mudou de lugar depois que este fichamento foi gerado. Revise e confirme antes de publicar.');
        }

        $fichamento->update(['status' => PhaseFichamento::STATUS_PUBLISHED, 'published_at' => now()]);

        return back()->with('success', 'Fichamento publicado: já aparece na bolinha da etapa.');
    }

    public function unpublish(PhaseFichamento $fichamento): RedirectResponse
    {
        abort_if($fichamento->isSkipped(), 404);

        $fichamento->update(['status' => PhaseFichamento::STATUS_DRAFT, 'published_at' => null]);

        return back()->with('success', 'Fichamento voltou a ser rascunho e saiu do mapa.');
    }

    /**
     * "Revisei e confirmo": o admin conferiu o fichamento contra o texto atual da fase. Só vale
     * se a fase ainda é a mesma (começa e termina nos mesmos blocos); se ela mudou de lugar, o
     * resumo fala de outros dispositivos e o caminho é apagar e gerar de novo.
     */
    public function confirm(PhaseFichamento $fichamento): RedirectResponse
    {
        abort_if($fichamento->isSkipped(), 404);

        $phase = collect($this->fichamentos->phasesOf($fichamento->legislation))
            ->first(fn (array $blocks) => $blocks[0] === (int) $fichamento->first_block_id);

        if (! $phase || end($phase) !== (int) $fichamento->last_block_id) {
            return back()->with('error', 'A fase mudou de lugar na lei (um dispositivo entrou ou saiu antes dela). Este fichamento não corresponde mais a uma fase: apague-o para o agente gerar de novo.');
        }

        $fichamento->update(['block_ids' => $phase, 'content_hash' => $this->fichamentos->contentHash($phase)]);

        return back()->with('success', 'Fichamento confirmado com o texto atual da lei.');
    }

    public function destroy(PhaseFichamento $fichamento): RedirectResponse
    {
        $legislation = $fichamento->legislation;
        $fichamento->delete();

        return redirect()
            ->route('admin.fichamentos.index', ['legislation' => $legislation->uuid])
            ->with('success', 'Fichamento apagado. A fase voltou a ficar sem fichamento, e o agente pode gerar de novo.');
    }

    /**
     * Desatualizados: o texto de um bloco mudou, um bloco sumiu, ou a fase não começa e termina
     * mais nos mesmos blocos (o mapa deixa de mostrá-los nos três casos).
     *
     * @return array<int, int>
     */
    private function staleIds($fichamentos, array $phases): array
    {
        $lastByFirst = [];
        foreach ($phases as $blocks) {
            $lastByFirst[$blocks[0]] = end($blocks);
        }

        $misplaced = $fichamentos
            ->reject(fn (PhaseFichamento $f) => $f->isSkipped())
            ->filter(fn (PhaseFichamento $f) => ($lastByFirst[(int) $f->first_block_id] ?? null) !== (int) $f->last_block_id)
            ->pluck('id')
            ->all();

        return array_values(array_unique(array_merge($misplaced, $this->fichamentos->staleIds($fichamentos))));
    }

    /** "Art. 499" (ou o marcador do bloco) para mostrar onde a fase começa e termina. */
    private function blockLabeler($ids): \Closure
    {
        $blocks = LegislationSegment::whereIn('id', $ids->filter()->unique()->values())
            ->get(['id', 'structural_marker', 'article_reference'])
            ->keyBy('id');

        return function (?int $id) use ($blocks) {
            $block = $id ? $blocks->get($id) : null;

            return $block ? ($block->structural_marker ?: ($block->article_reference ? "Art. {$block->article_reference}" : "Bloco {$block->id}")) : null;
        };
    }

    /** @return array{min_words: int, max_words: int, target_words: string} */
    private function limits(): array
    {
        return [
            'min_words' => FichamentoService::MIN_SUMMARY_WORDS,
            'max_words' => FichamentoService::MAX_SUMMARY_WORDS,
            'target_words' => FichamentoService::TARGET_SUMMARY_WORDS,
        ];
    }
}
