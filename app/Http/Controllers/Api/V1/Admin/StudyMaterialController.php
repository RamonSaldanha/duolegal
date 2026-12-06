<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\BetaPlayController;
use App\Http\Controllers\Controller;
use App\Models\Legislation;
use App\Models\LegislationSegment;
use App\Models\PhaseFichamento;
use App\Models\StudyMaterial;
use App\Models\StudyQuestion;
use App\Services\FichamentoService;
use App\Services\StudyMaterialService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Rotas REST do agente de IA que grava material de estudo (ver a skill
 * `.claude/skills/gerar-material-estudo`). As mensagens de erro são escritas para o agente
 * conseguir se corrigir sozinho.
 */
class StudyMaterialController extends Controller
{
    public function __construct(private StudyMaterialService $service, private FichamentoService $fichamentos) {}

    public function legislations(): JsonResponse
    {
        $legislations = Legislation::where('status', 'published')->orderBy('title')->get();

        $counts = StudyMaterial::whereIn('legislation_id', $legislations->pluck('id'))
            ->selectRaw('legislation_id, status, COUNT(*) as total')
            ->groupBy('legislation_id', 'status')
            ->get()
            ->groupBy('legislation_id');

        return response()->json([
            'legislations' => $legislations->map(function (Legislation $legislation) use ($counts) {
                $layout = $this->service->layout($legislation);
                $byStatus = ($counts->get($legislation->id) ?? collect())->pluck('total', 'status');

                return [
                    'uuid' => $legislation->uuid,
                    'title' => $legislation->title,
                    'total_blocks' => count($layout),
                    'pending_blocks' => $this->service->pendingCount($layout),
                    'materials' => [
                        'draft' => (int) ($byStatus[StudyMaterial::STATUS_DRAFT] ?? 0),
                        'published' => (int) ($byStatus[StudyMaterial::STATUS_PUBLISHED] ?? 0),
                        'skipped' => (int) ($byStatus[StudyMaterial::STATUS_SKIPPED] ?? 0),
                    ],
                ];
            })->values(),
        ]);
    }

    public function next(Request $request): JsonResponse
    {
        $legislation = $this->findLegislation($request->query('legislation'));

        $layout = $this->service->layout($legislation);
        // O próximo quadrado do mapa (ou o que falta dele): o trecho do próximo material
        $run = $this->service->nextRange($layout);

        $base = [
            'legislation' => ['uuid' => $legislation->uuid, 'title' => $legislation->title],
            'total_blocks' => count($layout),
            'pending_blocks' => $this->service->pendingCount($layout),
        ];

        if (! $run) {
            return response()->json($base + [
                'complete' => true,
                'message' => 'Lei completa: não há blocos pendentes. Não há mais nada a gerar para esta lei.',
                'blocks' => [],
            ]);
        }

        $blocks = LegislationSegment::whereIn('id', $run)->orderBy('char_start')->orderBy('id')->get();

        $previous = StudyMaterial::where('study_materials.legislation_id', $legislation->id)
            ->where('study_materials.status', '!=', StudyMaterial::STATUS_SKIPPED)
            ->join('legislation_segments', 'legislation_segments.id', '=', 'study_materials.last_block_id')
            ->where('legislation_segments.char_start', '<', $blocks->first()->char_start)
            ->orderByDesc('legislation_segments.char_start')
            ->value('study_materials.title');

        return response()->json($base + [
            'complete' => false,
            'first_block_id' => $run[0],
            'previous_material_title' => $previous,
            // O trecho é sempre o quadrado inteiro: todos os blocos abaixo, do primeiro ao último
            'last_block_id' => end($run),
            'limits' => [
                'min_questions' => StudyMaterialService::MIN_QUESTIONS,
                'max_questions' => StudyMaterialService::MAX_QUESTIONS,
            ],
            'blocks' => $this->formatBlocks($legislation, $blocks),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'legislation' => ['required', 'string'],
            'first_block_id' => ['required', 'integer'],
            'last_block_id' => ['required', 'integer'],
            'block_ids' => ['required', 'array'],
            'block_ids.*' => ['integer'],
            'generated_by_model' => ['nullable', 'string', 'max:100'],
            'skill_version' => ['nullable', 'string', 'max:30'],
            // Entra publicado; o agente só manda "draft" quando o usuário pede para revisar antes
            'status' => ['nullable', 'in:draft,published'],
        ], [
            'status.in' => 'status aceita "published" (padrão) ou "draft".',
            'block_ids.required' => 'block_ids não pode ficar vazio: informe os blocos do trecho que o material cobre.',
        ]);

        $legislation = $this->findLegislation($request->input('legislation'));
        $content = $this->service->validateContent($request->all());

        $material = DB::transaction(function () use ($request, $legislation, $content) {
            // Trava a lei: dois agentes ao mesmo tempo não gravam o mesmo trecho
            Legislation::whereKey($legislation->id)->lockForUpdate()->first();

            $range = $this->service->validateRange(
                $legislation,
                (int) $request->input('first_block_id'),
                (int) $request->input('last_block_id'),
            );
            $covered = $this->service->validateCoveredBlocks($range, $request->input('block_ids'));

            $material = StudyMaterial::create([
                'legislation_id' => $legislation->id,
                'first_block_id' => $range[0],
                'last_block_id' => end($range),
                'block_ids' => $covered,
                'content_hash' => $this->service->contentHash($covered),
                'title' => $content['title'],
                'summary' => $content['summary'],
                'status' => $request->input('status', StudyMaterial::STATUS_PUBLISHED),
                'published_at' => $request->input('status', StudyMaterial::STATUS_PUBLISHED) === StudyMaterial::STATUS_PUBLISHED ? now() : null,
                'generated_by_model' => $request->input('generated_by_model'),
                'skill_version' => $request->input('skill_version'),
            ]);

            $this->service->replaceQuestions($material, $content['questions']);

            return $material;
        });

        return response()->json([
            'message' => $material->status === StudyMaterial::STATUS_PUBLISHED
                ? 'Material gravado e publicado: já aparece no mapa.'
                : 'Material gravado como rascunho. O admin revisa e publica.',
            'material' => [
                'uuid' => $material->uuid,
                'status' => $material->status,
                'title' => $material->title,
                'first_block_id' => $material->first_block_id,
                'last_block_id' => $material->last_block_id,
                'covered_blocks' => count($material->block_ids),
            ],
            'pending_blocks' => $this->service->pendingCount($this->service->layout($legislation)),
        ], 201);
    }

    /**
     * GET /materials?legislation=: os materiais (Aulas) já gravados da lei, na ordem da lei, com o
     * tamanho de cada resumo. Serve para achar os que precisam ser reescritos.
     */
    public function listMaterials(Request $request): JsonResponse
    {
        $legislation = $this->findLegislation($request->query('legislation'));

        $materials = StudyMaterial::where('study_materials.legislation_id', $legislation->id)
            ->leftJoin('legislation_segments', 'legislation_segments.id', '=', 'study_materials.first_block_id')
            ->orderBy('legislation_segments.char_start')
            ->orderBy('study_materials.id')
            ->select('study_materials.*')
            ->get();

        return response()->json([
            'legislation' => ['uuid' => $legislation->uuid, 'title' => $legislation->title],
            'limits' => $this->materialLimits(),
            'materials' => $materials->map(fn (StudyMaterial $m) => [
                'uuid' => $m->uuid,
                'status' => $m->status,
                'first_block_id' => $m->first_block_id,
                'last_block_id' => $m->last_block_id,
                'title' => $m->title,
                'words' => $m->isSkipped() ? 0 : $this->fichamentos->summaryWords($m->summary),
                'skill_version' => $m->skill_version,
            ]),
        ]);
    }

    /**
     * GET /materials/{uuid}: um material já gravado, com o resumo, os blocos que ele cobre e as
     * questões (só para leitura: o resumo reescrito não pode contradizê-las).
     */
    public function showMaterial(string $material): JsonResponse
    {
        $model = StudyMaterial::with(['legislation', 'questions'])->where('uuid', $material)->first();

        if (! $model) {
            return response()->json(['message' => 'Material não encontrado. Use o uuid devolvido por GET /materials.'], 404);
        }

        $legislation = $model->legislation;
        $blocks = LegislationSegment::whereIn('id', $model->coveredBlockIds())->orderBy('char_start')->orderBy('id')->get();

        return response()->json([
            'legislation' => ['uuid' => $legislation->uuid, 'title' => $legislation->title],
            'material' => [
                'uuid' => $model->uuid,
                'status' => $model->status,
                'first_block_id' => $model->first_block_id,
                'last_block_id' => $model->last_block_id,
                'title' => $model->title,
                'summary' => $model->summary,
                'words' => $model->isSkipped() ? 0 : $this->fichamentos->summaryWords($model->summary),
                'stale' => ! $model->isSkipped() && $this->service->isStale($model),
            ],
            'blocks' => $blocks->isEmpty() ? [] : $this->formatBlocks($legislation, $blocks),
            'questions' => $model->questions->sortBy('position')->values()->map(fn (StudyQuestion $q) => [
                'board' => $q->board,
                'statement' => $q->statement,
                'options' => $q->options,
                'correct_answer' => $q->correct_answer,
                'explanation' => $q->explanation,
            ]),
            'limits' => $this->materialLimits(),
        ]);
    }

    /**
     * PUT /materials/{uuid}: reescreve só o título e o resumo (a Aula) de um material já gravado.
     * As questões, o uuid, o status e o progresso dos alunos ficam como estão: quem já concluiu o
     * desafio continua com ele concluído (e com o XP), e ninguém ganha o XP de novo.
     */
    public function updateMaterial(Request $request, string $material): JsonResponse
    {
        $model = StudyMaterial::where('uuid', $material)->first();

        if (! $model) {
            return response()->json(['message' => 'Material não encontrado. Use o uuid devolvido por GET /materials.'], 404);
        }
        if ($model->isSkipped()) {
            throw ValidationException::withMessages(['material' => 'Este trecho foi pulado e não tem resumo para reescrever.']);
        }

        $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'summary' => ['required', 'string', 'max:'.StudyMaterialService::MAX_SUMMARY_CHARS],
            'generated_by_model' => ['nullable', 'string', 'max:100'],
            'skill_version' => ['nullable', 'string', 'max:30'],
        ], [
            'title.required' => 'Informe o título do material (title).',
            'summary.required' => 'Informe o resumo em markdown (summary).',
            'summary.max' => 'O resumo (summary) pode ter até '.StudyMaterialService::MAX_SUMMARY_CHARS.' caracteres.',
        ]);

        // O hash fica como está: as questões foram escritas sobre o texto de quando o material foi
        // gravado, e o "Revisei e confirmo" do admin continua sendo quem aceita um texto novo.
        $model->update([
            'title' => trim($request->input('title')),
            'summary' => trim($request->input('summary')),
            'generated_by_model' => $request->input('generated_by_model', $model->generated_by_model),
            'skill_version' => $request->input('skill_version', $model->skill_version),
        ]);

        return response()->json([
            'message' => 'Aula reescrita. As questões e o progresso dos alunos não mudaram.',
            'material' => [
                'uuid' => $model->uuid,
                'status' => $model->status,
                'title' => $model->title,
                'words' => $this->fichamentos->summaryWords($model->summary),
            ],
        ]);
    }

    /** @return array{max_chars: int, target_words: string} */
    private function materialLimits(): array
    {
        return [
            'max_chars' => StudyMaterialService::MAX_SUMMARY_CHARS,
            'target_words' => StudyMaterialService::TARGET_SUMMARY_WORDS,
        ];
    }

    public function skip(Request $request): JsonResponse
    {
        $request->validate([
            'legislation' => ['required', 'string'],
            'first_block_id' => ['required', 'integer'],
            'last_block_id' => ['required', 'integer'],
            'skip_reason' => ['required', 'string', 'max:500'],
        ], [
            'skip_reason.required' => 'Informe skip_reason: um motivo curto para pular o trecho.',
        ]);

        $legislation = $this->findLegislation($request->input('legislation'));

        $material = DB::transaction(function () use ($request, $legislation) {
            Legislation::whereKey($legislation->id)->lockForUpdate()->first();

            $range = $this->service->validateRange(
                $legislation,
                (int) $request->input('first_block_id'),
                (int) $request->input('last_block_id'),
            );

            return StudyMaterial::create([
                'legislation_id' => $legislation->id,
                'first_block_id' => $range[0],
                'last_block_id' => end($range),
                'block_ids' => [],
                'status' => StudyMaterial::STATUS_SKIPPED,
                'skip_reason' => trim($request->input('skip_reason')),
            ]);
        });

        return response()->json([
            'message' => 'Trecho marcado como pulado.',
            'material' => [
                'uuid' => $material->uuid,
                'status' => $material->status,
                'first_block_id' => $material->first_block_id,
                'last_block_id' => $material->last_block_id,
            ],
            'pending_blocks' => $this->service->pendingCount($this->service->layout($legislation)),
        ], 201);
    }

    public function status(Request $request): JsonResponse
    {
        $legislation = $this->findLegislation($request->query('legislation'));
        $layout = $this->service->layout($legislation);

        $byStatus = StudyMaterial::where('legislation_id', $legislation->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $byBoard = StudyQuestion::query()
            ->join('study_materials', 'study_materials.id', '=', 'study_questions.study_material_id')
            ->where('study_materials.legislation_id', $legislation->id)
            ->selectRaw('study_questions.board, COUNT(*) as total')
            ->groupBy('study_questions.board')
            ->pluck('total', 'board');

        $pending = $this->service->pendingCount($layout);

        return response()->json([
            'legislation' => ['uuid' => $legislation->uuid, 'title' => $legislation->title],
            'total_blocks' => count($layout),
            'pending_blocks' => $pending,
            'complete' => $pending === 0,
            'materials' => [
                'draft' => (int) ($byStatus[StudyMaterial::STATUS_DRAFT] ?? 0),
                'published' => (int) ($byStatus[StudyMaterial::STATUS_PUBLISHED] ?? 0),
                'skipped' => (int) ($byStatus[StudyMaterial::STATUS_SKIPPED] ?? 0),
            ],
            'questions_by_board' => collect(StudyQuestion::BOARDS)
                ->mapWithKeys(fn ($board) => [$board => (int) ($byBoard[$board] ?? 0)]),
            'fichamentos' => $this->fichamentoCounts($legislation),
        ]);
    }

    /**
     * GET /fichamentos/next: as fases de um quadrado que ainda não têm fichamento, cada uma com
     * os seus blocos, e a Aula do quadrado (se houver) como referência. Sem parâmetros, é o
     * primeiro quadrado da lei com fase por fazer; `block` escolhe o quadrado desse bloco (o do
     * material recém-gravado); `with_aula=1`, o primeiro que já tem Aula publicada.
     */
    public function nextFichamentos(Request $request): JsonResponse
    {
        $legislation = $this->findLegislation($request->query('legislation'));
        $phases = $this->fichamentos->phasesOf($legislation);
        $pending = $this->fichamentos->pendingBySquare($legislation, $phases);
        $perSquare = BetaPlayController::PHASES_PER_GROUP;

        $base = [
            'legislation' => ['uuid' => $legislation->uuid, 'title' => $legislation->title],
            'fichamentos' => $this->fichamentoCounts($legislation, $phases),
            'limits' => [
                'min_words' => FichamentoService::MIN_SUMMARY_WORDS,
                'max_words' => FichamentoService::MAX_SUMMARY_WORDS,
                'target_words' => FichamentoService::TARGET_SUMMARY_WORDS,
            ],
        ];

        $square = null;
        if ($request->filled('block')) {
            $blockId = (int) $request->query('block');
            foreach ($phases as $index => $blocks) {
                if (in_array($blockId, $blocks, true)) {
                    $square = intdiv($index, $perSquare) + 1;
                    break;
                }
            }
            if ($square === null) {
                throw ValidationException::withMessages(['block' => "O bloco {$blockId} não é desta lei."]);
            }
        } elseif ($request->boolean('with_aula')) {
            foreach (array_keys($pending) as $candidate) {
                if ($this->fichamentos->aulaFor($legislation, $phases[($candidate - 1) * $perSquare])) {
                    $square = $candidate;
                    break;
                }
            }
        } else {
            $square = array_key_first($pending);
        }

        $indexes = $square !== null ? ($pending[$square] ?? []) : [];

        if ($indexes === []) {
            return response()->json($base + [
                'complete' => true,
                'message' => match (true) {
                    $request->filled('block') => 'As fases deste quadrado já têm fichamento (ou foram puladas).',
                    $request->boolean('with_aula') => 'Os quadrados com Aula desta lei já têm os fichamentos. Nada a completar.',
                    default => 'Lei completa: todas as fases têm fichamento (ou foram puladas).',
                },
                'phases' => [],
            ]);
        }

        $aula = $this->fichamentos->aulaFor($legislation, $phases[$indexes[0]]);
        $blocks = LegislationSegment::whereIn('id', array_merge(...array_map(fn ($i) => $phases[$i], $indexes)))
            ->orderBy('char_start')->orderBy('id')->get()->keyBy('id');

        return response()->json($base + [
            'complete' => false,
            'square' => $square,
            'aula' => $aula ? ['uuid' => $aula->uuid, 'title' => $aula->title, 'summary' => $aula->summary] : null,
            // Um fichamento por fase: do first_block_id ao last_block_id, sempre a fase inteira
            'phases' => array_map(fn (int $index) => [
                'phase' => $index + 1,
                'first_block_id' => $phases[$index][0],
                'last_block_id' => end($phases[$index]),
                'blocks' => $this->formatBlocks($legislation, collect($phases[$index])->map(fn ($id) => $blocks->get($id))->filter()->values()),
            ], $indexes),
        ]);
    }

    /**
     * POST /fichamentos: grava os fichamentos de uma ou mais fases (o resumo curto) ou pula a
     * fase (`skip_reason`). Cada fase é conferida: inteira, desta lei e ainda sem fichamento.
     */
    public function storeFichamentos(Request $request): JsonResponse
    {
        $request->validate([
            'legislation' => ['required', 'string'],
            'fichamentos' => ['required', 'array', 'min:1', 'max:8'],
            'fichamentos.*' => ['array'],
            'generated_by_model' => ['nullable', 'string', 'max:100'],
            'skill_version' => ['nullable', 'string', 'max:30'],
            'status' => ['nullable', 'in:draft,published'],
        ], [
            'fichamentos.required' => 'Envie em "fichamentos" a lista de fases: first_block_id, last_block_id, title e summary (ou skip_reason).',
            'fichamentos.max' => 'Envie no máximo 8 fichamentos por vez (as fases de um ou dois quadrados).',
            'status.in' => 'status aceita "published" (padrão) ou "draft".',
        ]);

        $legislation = $this->findLegislation($request->input('legislation'));
        $status = $request->input('status', PhaseFichamento::STATUS_PUBLISHED);

        $created = DB::transaction(function () use ($request, $legislation, $status) {
            Legislation::whereKey($legislation->id)->lockForUpdate()->first();

            $items = $this->fichamentos->validateBatch($legislation, $request->input('fichamentos'));

            return array_map(function (array $item) use ($request, $legislation, $status) {
                $skipped = isset($item['skip_reason']);

                return PhaseFichamento::create([
                    'legislation_id' => $legislation->id,
                    'study_material_id' => $skipped ? null : $this->fichamentos->aulaFor($legislation, $item['blocks'])?->id,
                    'first_block_id' => $item['blocks'][0],
                    'last_block_id' => end($item['blocks']),
                    'block_ids' => $skipped ? [] : $item['blocks'],
                    'content_hash' => $skipped ? null : $this->fichamentos->contentHash($item['blocks']),
                    'title' => $item['title'] ?? null,
                    'summary' => $item['summary'] ?? null,
                    'status' => $skipped ? PhaseFichamento::STATUS_SKIPPED : $status,
                    'skip_reason' => $item['skip_reason'] ?? null,
                    'published_at' => ! $skipped && $status === PhaseFichamento::STATUS_PUBLISHED ? now() : null,
                    'generated_by_model' => $request->input('generated_by_model'),
                    'skill_version' => $request->input('skill_version'),
                ]);
            }, $items);
        });

        return response()->json([
            'message' => count($created).' fichamento(s) gravado(s).'.($status === PhaseFichamento::STATUS_PUBLISHED ? ' Os publicados já aparecem na bolinha da etapa.' : ''),
            'fichamentos' => array_map(fn (PhaseFichamento $f) => [
                'uuid' => $f->uuid,
                'status' => $f->status,
                'first_block_id' => $f->first_block_id,
                'last_block_id' => $f->last_block_id,
            ], $created),
            'counts' => $this->fichamentoCounts($legislation),
        ], 201);
    }

    /**
     * GET /fichamentos?legislation=: os fichamentos já gravados da lei, na ordem da lei, com o
     * tamanho de cada resumo. Serve para achar os que precisam ser reescritos.
     */
    public function listFichamentos(Request $request): JsonResponse
    {
        $legislation = $this->findLegislation($request->query('legislation'));
        $order = array_flip(array_merge(...$this->fichamentos->phasesOf($legislation) ?: [[]]));

        $fichamentos = PhaseFichamento::where('legislation_id', $legislation->id)
            ->get()
            ->sortBy(fn (PhaseFichamento $f) => $order[$f->first_block_id] ?? PHP_INT_MAX)
            ->values();

        return response()->json([
            'legislation' => ['uuid' => $legislation->uuid, 'title' => $legislation->title],
            'limits' => [
                'min_words' => FichamentoService::MIN_SUMMARY_WORDS,
                'max_words' => FichamentoService::MAX_SUMMARY_WORDS,
                'target_words' => FichamentoService::TARGET_SUMMARY_WORDS,
            ],
            'fichamentos' => $fichamentos->map(fn (PhaseFichamento $f) => [
                'uuid' => $f->uuid,
                'status' => $f->status,
                'first_block_id' => $f->first_block_id,
                'last_block_id' => $f->last_block_id,
                'title' => $f->title,
                'words' => $f->isSkipped() ? 0 : $this->fichamentos->summaryWords($f->summary),
                'skill_version' => $f->skill_version,
            ]),
        ]);
    }

    /**
     * GET /fichamentos/{uuid}: um fichamento já gravado, com os blocos da fase e a Aula do
     * quadrado, para o agente reescrevê-lo.
     */
    public function showFichamento(string $fichamento): JsonResponse
    {
        $model = PhaseFichamento::with('legislation')->where('uuid', $fichamento)->first();

        if (! $model) {
            return response()->json(['message' => 'Fichamento não encontrado. Use o uuid devolvido por GET /fichamentos.'], 404);
        }

        $legislation = $model->legislation;
        $phase = collect($this->fichamentos->phasesOf($legislation))
            ->first(fn (array $blocks) => $blocks[0] === (int) $model->first_block_id) ?? [];
        $blocks = LegislationSegment::whereIn('id', $phase)->orderBy('char_start')->orderBy('id')->get();
        $aula = $phase ? $this->fichamentos->aulaFor($legislation, $phase) : null;

        return response()->json([
            'legislation' => ['uuid' => $legislation->uuid, 'title' => $legislation->title],
            'fichamento' => [
                'uuid' => $model->uuid,
                'status' => $model->status,
                'first_block_id' => $model->first_block_id,
                'last_block_id' => $model->last_block_id,
                'title' => $model->title,
                'summary' => $model->summary,
                'words' => $this->fichamentos->summaryWords($model->summary),
            ],
            // Vazio se a fase mudou de lugar (um bloco entrou ou saiu): então o fichamento está desatualizado
            'blocks' => $blocks->isEmpty() ? [] : $this->formatBlocks($legislation, $blocks),
            'aula' => $aula ? ['uuid' => $aula->uuid, 'title' => $aula->title, 'summary' => $aula->summary] : null,
            'limits' => [
                'min_words' => FichamentoService::MIN_SUMMARY_WORDS,
                'max_words' => FichamentoService::MAX_SUMMARY_WORDS,
                'target_words' => FichamentoService::TARGET_SUMMARY_WORDS,
            ],
        ]);
    }

    /**
     * PUT /fichamentos/{uuid}: reescreve o título e o resumo de um fichamento já gravado. Quem já o
     * fez continua com ele feito (e com o XP); o conteúdo passa a valer para os próximos.
     */
    public function updateFichamento(Request $request, string $fichamento): JsonResponse
    {
        $model = PhaseFichamento::where('uuid', $fichamento)->first();

        if (! $model) {
            return response()->json(['message' => 'Fichamento não encontrado. Use o uuid devolvido por GET /fichamentos.'], 404);
        }
        if ($model->isSkipped()) {
            throw ValidationException::withMessages(['fichamento' => 'Esta fase foi pulada e não tem resumo para reescrever.']);
        }

        $request->validate([
            'generated_by_model' => ['nullable', 'string', 'max:100'],
            'skill_version' => ['nullable', 'string', 'max:30'],
        ]);

        $problems = $this->fichamentos->contentErrors($request->only('title', 'summary'));
        if ($problems) {
            throw ValidationException::withMessages($problems);
        }

        $blocks = $model->coveredBlockIds();
        $model->update([
            'title' => trim($request->input('title')),
            'summary' => trim($request->input('summary')),
            // O texto foi reescrito sobre os blocos de hoje
            'content_hash' => $blocks ? $this->fichamentos->contentHash($blocks) : $model->content_hash,
            'generated_by_model' => $request->input('generated_by_model', $model->generated_by_model),
            'skill_version' => $request->input('skill_version', $model->skill_version),
        ]);

        return response()->json([
            'message' => 'Fichamento reescrito.',
            'fichamento' => [
                'uuid' => $model->uuid,
                'status' => $model->status,
                'title' => $model->title,
                'words' => $this->fichamentos->summaryWords($model->summary),
            ],
        ]);
    }

    /** @return array{phases: int, published: int, draft: int, skipped: int, missing: int} */
    private function fichamentoCounts(Legislation $legislation, ?array $phases = null): array
    {
        $phases ??= $this->fichamentos->phasesOf($legislation);
        $byStatus = PhaseFichamento::where('legislation_id', $legislation->id)
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'phases' => count($phases),
            'published' => (int) ($byStatus[PhaseFichamento::STATUS_PUBLISHED] ?? 0),
            'draft' => (int) ($byStatus[PhaseFichamento::STATUS_DRAFT] ?? 0),
            'skipped' => (int) ($byStatus[PhaseFichamento::STATUS_SKIPPED] ?? 0),
            'missing' => max(0, count($phases) - (int) $byStatus->sum()),
        ];
    }

    private function findLegislation(mixed $uuid): Legislation
    {
        $legislation = is_string($uuid) && $uuid !== '' ? Legislation::where('uuid', $uuid)->first() : null;

        if (! $legislation) {
            throw ValidationException::withMessages([
                'legislation' => 'Lei não encontrada. Informe em "legislation" o uuid devolvido por GET /legislations.',
            ]);
        }

        return $legislation;
    }

    /**
     * Blocos para o agente. `heading_before` é o texto da lei entre o bloco anterior e este
     * (títulos, capítulos e seções costumam ficar ali), quando existe e é curto.
     */
    private function formatBlocks(Legislation $legislation, $blocks): array
    {
        $previousEnd = LegislationSegment::where('legislation_id', $legislation->id)
            ->where('is_block', true)
            ->where('char_start', '<', $blocks->first()->char_start)
            ->orderByDesc('char_start')
            ->value('char_end');

        $formatted = [];
        foreach ($blocks as $block) {
            $heading = null;
            if ($previousEnd !== null && $block->char_start > $previousEnd) {
                $between = trim(mb_substr((string) $legislation->raw_text, $previousEnd, $block->char_start - $previousEnd));
                $heading = $between !== '' && mb_strlen($between) <= 400 ? $between : null;
            }

            $formatted[] = [
                'id' => $block->id,
                'article_reference' => $block->article_reference,
                'structural_marker' => $block->structural_marker,
                'segment_type' => $block->segment_type,
                'heading_before' => $heading,
                'text' => $block->original_text,
            ];

            $previousEnd = $block->char_end;
        }

        return $formatted;
    }
}
