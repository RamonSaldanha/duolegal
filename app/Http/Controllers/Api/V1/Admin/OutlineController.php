<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\Legislation;
use App\Models\OutlineItem;
use App\Models\OutlineTopic;
use App\Services\OutlineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Rotas do agente para o sumário do site (ver a seção "Sumário" da skill gerar-material-estudo):
 * cadastrar os assuntos de cada disciplina, no modelo do QConcursos, e classificar neles os
 * artigos, as questões, as aulas e os fichamentos de cada lei, um quadrado por vez. As mensagens
 * de erro são escritas para o agente conseguir se corrigir sozinho.
 */
class OutlineController extends Controller
{
    public function __construct(private OutlineService $service) {}

    /** As disciplinas do sumário, sem a árvore. */
    public function index(): JsonResponse
    {
        $disciplines = OutlineTopic::disciplines()->get();

        return response()->json([
            'disciplines' => $disciplines->map(fn (OutlineTopic $discipline) => $this->summary($discipline))->values(),
        ]);
    }

    /** A árvore de uma disciplina, com o id de cada assunto (os ids que o classify recebe). */
    public function show(string $discipline): JsonResponse
    {
        $discipline = $this->findDiscipline($discipline);

        return response()->json([
            'discipline' => $this->summary($discipline),
            'topics' => $this->service->tree($discipline->id)[0]['children'] ?? [],
        ]);
    }

    /**
     * Cadastra uma disciplina ou atualiza os assuntos dela (achada pelo título). A disciplina
     * nova nasce oculta para os alunos.
     */
    public function save(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:300'],
            'source' => ['nullable', 'string', 'max:300'],
            'skill_version' => ['nullable', 'string', 'max:30'],
        ], [
            'title.required' => 'Informe em "title" o nome da disciplina, como no QConcursos ("Direito Civil").',
        ]);
        $incidence = $this->service->cleanIncidence($request->input('incidence'));
        if ($incidence === false) {
            throw ValidationException::withMessages(['incidence' => '"incidence" é o nível de incidência da disciplina: o total de questões que o QConcursos mostra no topo da página dela, um inteiro (20206), ou fica de fora.']);
        }
        $tree = $this->service->cleanTree($request->input('topics'));
        $isNew = $this->service->findDiscipline($data['title']) === null;

        $result = $this->service->saveDiscipline($data['title'], $data['source'] ?? null, $data['skill_version'] ?? null, $tree, $incidence);
        $discipline = $result['discipline'];

        return response()->json([
            'message' => $isNew
                ? "Disciplina cadastrada (oculta para os alunos): {$result['created']} assuntos."
                : "Disciplina atualizada: {$result['created']} assuntos novos, {$result['removed']} apagados; os demais mantiveram o id.",
            'discipline' => $this->summary($discipline),
            'topics' => $this->service->tree($discipline->id)[0]['children'] ?? [],
        ], $isNew ? 201 : 200);
    }

    public function status(Request $request): JsonResponse
    {
        $law = $this->findLegislation($request->query('legislation'));

        return response()->json([
            'legislation' => ['uuid' => $law->uuid, 'title' => $law->title],
        ] + $this->service->status($law));
    }

    /**
     * O próximo quadrado da lei com item por classificar, o `square` pedido (para refazer) ou o
     * quadrado do `block` (o last_block_id do material recém-gravado, para classificá-lo na hora).
     */
    public function next(Request $request): JsonResponse
    {
        $law = $this->findLegislation($request->query('legislation'));
        $status = $this->service->status($law);
        $square = $request->filled('square') ? (int) $request->query('square') : $status['next_square'];
        if ($request->filled('block')) {
            $square = $this->service->squareOfBlock($law, (int) $request->query('block'))
                ?? throw ValidationException::withMessages(['block' => 'Este bloco não é da lei. Use o last_block_id devolvido por GET /next da mesma lei.']);
        }

        $base = ['legislation' => ['uuid' => $law->uuid, 'title' => $law->title]] + $status;

        if ($square === null) {
            return response()->json($base + ['message' => 'Lei completa no sumário: todos os itens publicados foram classificados.']);
        }
        if ($square < 1 || $square > $status['squares']) {
            throw ValidationException::withMessages(['square' => "A lei tem {$status['squares']} quadrados; peça um de 1 a {$status['squares']}."]);
        }

        return response()->json($base + [
            'square' => $square,
            'max_topics_per_item' => OutlineService::MAX_TOPICS_PER_ITEM,
        ] + $this->service->squareContent($law, $square, $this->service->reviewedKeys($law)));
    }

    public function classify(Request $request): JsonResponse
    {
        $law = $this->findLegislation($request->input('legislation'));
        if (! is_numeric($request->input('square'))) {
            throw ValidationException::withMessages(['square' => 'Informe em "square" o número do quadrado devolvido por GET /outline/next.']);
        }

        $result = $this->service->classify($law, (int) $request->input('square'), $request->input('items'));

        return response()->json([
            'message' => "Quadrado {$request->input('square')} classificado: {$result['items']} itens, {$result['links']} ligações a assuntos.",
        ] + $this->service->status($law));
    }

    private function summary(OutlineTopic $discipline): array
    {
        $ids = [$discipline->id, ...$this->service->descendantIds($discipline->id)];

        return [
            'id' => $discipline->id,
            'title' => $discipline->title,
            'source' => $discipline->source,
            'visible' => $discipline->is_visible,
            'incidence' => $discipline->incidence_level,
            'topics_count' => count($ids) - 1,
            'classified_items' => OutlineItem::whereIn('outline_topic_id', $ids)->distinct()->get(['item_type', 'item_id'])->count(),
        ];
    }

    private function findDiscipline(string $id): OutlineTopic
    {
        $discipline = ctype_digit($id) ? OutlineTopic::whereNull('parent_id')->find((int) $id) : $this->service->findDiscipline($id);
        if (! $discipline) {
            throw ValidationException::withMessages(['discipline' => 'Disciplina não encontrada. Use o id devolvido por GET /outline.']);
        }

        return $discipline;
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
}
