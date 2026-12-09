<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Legislation;
use App\Models\OutlineItem;
use App\Models\OutlineTopic;
use App\Services\OutlineService;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * O sumário do site no admin (Material de estudo → Sumário): a árvore, com as disciplinas na
 * raiz, o que o agente classificou em cada assunto, mostrar ou ocultar cada disciplina e apagá-la.
 * Quem cadastra e classifica é o agente (ver a seção "Sumário" da skill gerar-material-estudo).
 */
class OutlineController extends Controller
{
    public function __construct(private OutlineService $service) {}

    public function show(Request $request)
    {
        $topic = $request->filled('assunto') ? OutlineTopic::find((int) $request->query('assunto')) : null;

        // O andamento de cada lei já começada
        $laws = Legislation::whereIn('id', OutlineItem::distinct()->pluck('legislation_id'))->orderBy('title')->get();

        return Inertia::render('admin/StudyMaterials/Outline', [
            'tree' => $this->service->tree(null, $this->service->topicCounts()),
            'progress' => $laws->map(fn (Legislation $law) => ['title' => $law->title] + $this->service->status($law))->values(),
            'topic' => $topic ? [
                'id' => $topic->id,
                'label' => $topic->label(),
                // Escolhida a disciplina, a tela mostra os botões dela
                'discipline' => $topic->parent_id === null ? ['visible' => $topic->is_visible, 'source' => $topic->source] : null,
                'incidence' => $this->incidence($topic),
            ] + $this->service->topicItems($topic) : null,
        ]);
    }

    /** O nível de incidência do assunto (questões no QConcursos) e o da disciplina dele, para a porcentagem. */
    private function incidence(OutlineTopic $topic): ?array
    {
        if ($topic->incidence_level === null) {
            return null;
        }
        $root = $topic;
        while ($root->parent_id !== null) {
            $root = $root->parent;
        }

        return ['level' => $topic->incidence_level, 'total' => $root->incidence_level, 'discipline' => $root->title];
    }

    public function visibility(int $discipline)
    {
        $discipline = OutlineTopic::whereNull('parent_id')->findOrFail($discipline);
        $discipline->update(['is_visible' => ! $discipline->is_visible]);

        return back()->with('success', $discipline->is_visible ? "{$discipline->title}: marcada como visível." : "{$discipline->title}: oculta para os alunos.");
    }

    public function destroy(int $discipline)
    {
        $discipline = OutlineTopic::whereNull('parent_id')->findOrFail($discipline);
        $discipline->delete();

        return redirect()->route('admin.outline.show')->with('success', "{$discipline->title} apagada do sumário, com as classificações. Os artigos, questões e aulas continuam no site.");
    }
}
