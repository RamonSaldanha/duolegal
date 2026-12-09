<?php

use App\Http\Middleware\StudyMaterialAgent;
use App\Models\OutlineItem;
use App\Models\OutlineTopic;
use App\Models\StudyMaterial;
use App\Models\User;

const OUTLINE_API = '/api/v1/admin/study-materials/outline';

function outlineToken(): string
{
    return studyAdmin()->createToken('agente', [StudyMaterialAgent::ABILITY])->plainTextToken;
}

/** Direito Civil no QConcursos, recortado: assunto numerado > subassunto. */
function civilTopics(): array
{
    return [
        ['number' => '2', 'title' => 'Parte Geral', 'children' => [
            ['number' => '2.11', 'title' => 'Prescrição e Decadência'],
        ]],
        ['number' => '4', 'title' => 'Contratos em Geral', 'children' => [
            ['number' => '4.6', 'title' => 'Contrato Aleatório e Contrato Preliminar'],
            ['number' => '4.7', 'title' => 'Vícios Redibitórios e Evicção'],
        ]],
    ];
}

/** Cadastra uma disciplina e devolve [id da disciplina, ids dos assuntos pelo título]. */
function saveDiscipline($test, string $token, string $title = 'Direito Civil', ?array $topics = null): array
{
    $json = $test->withToken($token)->putJson(OUTLINE_API.'/disciplines', ['title' => $title, 'topics' => $topics ?? civilTopics()])->assertSuccessful()->json();

    return [$json['discipline']['id'], outlineTopicIds($json['topics'])];
}

/** Os ids dos assuntos, pelo título. */
function outlineTopicIds(array $topics, array &$ids = []): array
{
    foreach ($topics as $topic) {
        $ids[$topic['title']] = $topic['id'];
        outlineTopicIds($topic['children'] ?? [], $ids);
    }

    return $ids;
}

test('o agente cadastra uma disciplina, oculta, com os assuntos numerados', function () {
    $token = outlineToken();
    $this->withToken($token)->putJson(OUTLINE_API.'/disciplines', [
        'title' => 'Direito Civil', 'source' => 'QConcursos', 'topics' => civilTopics(),
    ])->assertCreated()
        ->assertJsonPath('discipline.visible', false)
        ->assertJsonPath('discipline.topics_count', 5)
        ->assertJsonPath('topics.1.children.0.path', 'Direito Civil › 4. Contratos em Geral › 4.6 Contrato Aleatório e Contrato Preliminar');

    saveDiscipline($this, $token, 'Direito Penal', [['number' => '1', 'title' => 'Crimes contra a vida']]);

    $list = $this->withToken($token)->getJson(OUTLINE_API)->assertOk()->assertJsonCount(2, 'disciplines')->json('disciplines');
    expect($list[0]['title'])->toBe('Direito Civil')->and(OutlineTopic::count())->toBe(8);

    $this->withToken($token)->getJson(OUTLINE_API.'/disciplines/'.$list[0]['id'])->assertOk()
        ->assertJsonCount(2, 'topics')->assertJsonPath('topics.0.children.0.title', 'Prescrição e Decadência');
});

test('o nível de incidência de cada assunto (as questões do QConcursos) é gravado e aparece no admin', function () {
    $token = outlineToken();
    $topics = civilTopics();
    $topics[1]['incidence'] = 1546;
    $topics[1]['children'][0]['incidence'] = '57';
    $topics[1]['children'][1]['incidence'] = '1.276';
    $json = $this->withToken($token)->putJson(OUTLINE_API.'/disciplines', ['title' => 'Direito Civil', 'incidence' => '20.206', 'topics' => $topics])
        ->assertCreated()
        ->assertJsonPath('discipline.incidence', 20206)
        ->assertJsonPath('topics.1.incidence', 1546)
        ->assertJsonPath('topics.1.children.1.incidence', 1276)
        ->assertJsonMissingPath('topics.0.incidence')
        ->json();

    // Texto no lugar do número é recusado, e nada muda
    $bad = $topics;
    $bad[1]['children'][0]['incidence'] = '57 questões';
    $this->withToken($token)->putJson(OUTLINE_API.'/disciplines', ['title' => 'Direito Civil', 'topics' => $bad])
        ->assertStatus(422)->assertJsonValidationErrors(['topics.1.children.0.incidence']);

    $this->actingAs(studyAdmin())->get(route('admin.outline.show', ['assunto' => $json['topics'][1]['children'][1]['id']]))
        ->assertInertia(fn ($page) => $page->where('topic.incidence', ['level' => 1276, 'total' => 20206, 'discipline' => 'Direito Civil'])
            ->where('tree.0.children.1.children.0.incidence', 57));
});

test('mandar a disciplina de novo mantém os ids e acrescenta, sem apagar o que tem itens', function () {
    $legislation = studyLegislation(3);
    $token = outlineToken();
    [$civil, $ids] = saveDiscipline($this, $token);

    // Classifica um artigo em 4.6
    $next = $this->withToken($token)->getJson(OUTLINE_API."/next?legislation={$legislation->uuid}")->json();
    $items = array_map(fn ($a) => ['key' => $a['key'], 'topics' => [$ids['Contrato Aleatório e Contrato Preliminar']]], $next['articles']);
    $this->withToken($token)->postJson(OUTLINE_API.'/classify', ['legislation' => $legislation->uuid, 'square' => 1, 'items' => $items])->assertOk();

    // Outro número, assunto novo, 4.7 fora (sem itens): mantém o id de 4.6, cria e apaga
    $topics = civilTopics();
    $topics[1]['children'] = [
        ['number' => '4.5', 'title' => 'contrato aleatório e contrato preliminar.'],
        ['number' => '4.6', 'title' => 'Formação dos Contratos'],
    ];
    $json = $this->withToken($token)->putJson(OUTLINE_API.'/disciplines', ['title' => 'direito civil', 'topics' => $topics])->assertOk()
        ->assertJsonPath('discipline.id', $civil)->json();
    $after = outlineTopicIds($json['topics']);
    expect($after['contrato aleatório e contrato preliminar.'])->toBe($ids['Contrato Aleatório e Contrato Preliminar'])
        ->and($after)->toHaveKey('Formação dos Contratos')
        ->and($after)->not->toHaveKey('Vícios Redibitórios e Evicção')
        ->and(OutlineItem::where('outline_topic_id', $ids['Contrato Aleatório e Contrato Preliminar'])->count())->toBe(3)
        ->and(OutlineTopic::whereNull('parent_id')->count())->toBe(1);

    // Tirar o assunto que tem itens é recusado, e nada muda
    $topics[1]['children'] = [];
    $this->withToken($token)->putJson(OUTLINE_API.'/disciplines', ['title' => 'Direito Civil', 'topics' => $topics])
        ->assertStatus(422)->assertJsonValidationErrors(['topics']);
    expect(OutlineTopic::where('title', 'Formação dos Contratos')->exists())->toBeTrue();
});

test('a árvore mal formada volta com o erro explicado', function () {
    $token = outlineToken();
    $this->withToken($token)->putJson(OUTLINE_API.'/disciplines', ['title' => 'X', 'topics' => [['number' => '1', 'children' => []]]])
        ->assertStatus(422)->assertJsonValidationErrors(['topics.0.title']);
    $this->withToken($token)->putJson(OUTLINE_API.'/disciplines', ['title' => 'X', 'topics' => []])
        ->assertStatus(422)->assertJsonValidationErrors(['topics']);
    $this->withToken($token)->putJson(OUTLINE_API.'/disciplines', ['title' => 'X', 'topics' => [['title' => 'A'], ['title' => 'a.']]])
        ->assertStatus(422)->assertJsonValidationErrors(['topics.1.title']);
    expect(OutlineTopic::count())->toBe(0);
});

test('o agente classifica um quadrado por vez, com todos os itens dele', function () {
    $legislation = studyLegislation(45);
    $material = studyMaterial($legislation, 0, 39);
    $token = outlineToken();
    [, $topics] = saveDiscipline($this, $token);
    [, $penal] = saveDiscipline($this, $token, 'Direito Penal', [['number' => '1', 'title' => 'Crimes contra a vida']]);

    $next = $this->withToken($token)->getJson(OUTLINE_API."/next?legislation={$legislation->uuid}")->assertOk()
        ->assertJsonPath('square', 1)
        ->assertJsonPath('squares', 2)
        ->assertJsonCount(40, 'articles')
        ->assertJsonCount(1, 'aulas')
        ->assertJsonPath('aulas.0.key', 'aula:'.$material->uuid)
        ->json();
    expect($next['articles'][0]['text'])->toContain('Art. 0 A União')
        ->and(count($next['questions']))->toBe($material->questions()->count());

    $items = collect([...$next['articles'], ...$next['aulas'], ...$next['questions']])
        ->map(fn ($item, $i) => ['key' => $item['key'], 'topics' => $i === 0 ? [$topics['Contrato Aleatório e Contrato Preliminar'], $topics['Contratos em Geral']] : []])
        ->values()->all();

    // Faltando item, ou com assunto de fora, não grava
    $this->withToken($token)->postJson(OUTLINE_API.'/classify', ['legislation' => $legislation->uuid, 'square' => 1, 'items' => array_slice($items, 1)])
        ->assertStatus(422)->assertJsonValidationErrors(['items']);
    $wrong = $items;
    $wrong[0]['topics'] = [999999];
    $this->withToken($token)->postJson(OUTLINE_API.'/classify', ['legislation' => $legislation->uuid, 'square' => 1, 'items' => $wrong])
        ->assertStatus(422)->assertJsonValidationErrors(['items.0.topics']);

    $this->withToken($token)->postJson(OUTLINE_API.'/classify', ['legislation' => $legislation->uuid, 'square' => 1, 'items' => $items])
        ->assertOk()->assertJsonPath('squares_done', 1)->assertJsonPath('next_square', 2);

    expect(OutlineItem::where('outline_topic_id', $topics['Contrato Aleatório e Contrato Preliminar'])->count())->toBe(1)
        ->and(OutlineItem::whereNull('outline_topic_id')->count())->toBe(count($items) - 1);

    $this->withToken($token)->getJson(OUTLINE_API."/next?legislation={$legislation->uuid}")
        ->assertJsonPath('square', 2)->assertJsonCount(5, 'articles')->assertJsonCount(0, 'aulas');

    // Refazer um quadrado troca a classificação dos itens (pode usar assunto de outra disciplina)
    $items[0]['topics'] = [$penal['Crimes contra a vida']];
    $this->withToken($token)->postJson(OUTLINE_API.'/classify', ['legislation' => $legislation->uuid, 'square' => 1, 'items' => $items])->assertOk();
    expect(OutlineItem::where('outline_topic_id', $topics['Contrato Aleatório e Contrato Preliminar'])->count())->toBe(0)
        ->and(OutlineItem::where('outline_topic_id', $penal['Crimes contra a vida'])->count())->toBe(1);
});

test('o material recém-gravado é classificado na hora, pelo bloco do quadrado', function () {
    $legislation = studyLegislation(85);
    $token = outlineToken();
    saveDiscipline($this, $token);
    studyMaterial($legislation, 0, 39);
    $fresh = studyMaterial($legislation, 40, 79);
    $blocks = App\Models\LegislationSegment::where('legislation_id', $legislation->id)->orderBy('char_start')->pluck('id');

    // O quadrado 1 ainda tem item por classificar, mas o block leva ao quadrado do material novo
    $this->withToken($token)->getJson(OUTLINE_API."/next?legislation={$legislation->uuid}")->assertJsonPath('square', 1);
    $this->withToken($token)->getJson(OUTLINE_API."/next?legislation={$legislation->uuid}&block={$fresh->last_block_id}")->assertOk()
        ->assertJsonPath('square', 2)
        ->assertJsonPath('aulas.0.key', 'aula:'.$fresh->uuid);
    $this->withToken($token)->getJson(OUTLINE_API."/next?legislation={$legislation->uuid}&block={$blocks[80]}")->assertJsonPath('square', 3);

    $other = studyLegislation(5, 'Outra lei');
    $foreign = App\Models\LegislationSegment::where('legislation_id', $other->id)->value('id');
    $this->withToken($token)->getJson(OUTLINE_API."/next?legislation={$legislation->uuid}&block={$foreign}")
        ->assertStatus(422)->assertJsonValidationErrors(['block']);
});

test('rascunho não entra na classificação, e a lei termina quando tudo foi revisado', function () {
    $legislation = studyLegislation(3);
    studyMaterial($legislation, 0, 2, StudyMaterial::STATUS_DRAFT);
    $token = outlineToken();
    saveDiscipline($this, $token);

    $next = $this->withToken($token)->getJson(OUTLINE_API."/next?legislation={$legislation->uuid}")
        ->assertJsonCount(3, 'articles')->assertJsonCount(0, 'aulas')->json();

    $this->withToken($token)->postJson(OUTLINE_API.'/classify', [
        'legislation' => $legislation->uuid, 'square' => 1,
        'items' => array_map(fn ($a) => ['key' => $a['key'], 'topics' => []], $next['articles']),
    ])->assertOk()->assertJsonPath('complete', true);

    $this->withToken($token)->getJson(OUTLINE_API."/next?legislation={$legislation->uuid}")
        ->assertJsonPath('complete', true)->assertJsonMissingPath('square');
});

test('o admin vê a árvore com os itens de cada assunto, mostra, oculta e apaga a disciplina', function () {
    $legislation = studyLegislation(4);
    $token = outlineToken();
    [$civil, $topics] = saveDiscipline($this, $token);
    $next = $this->withToken($token)->getJson(OUTLINE_API."/next?legislation={$legislation->uuid}")->json();
    $items = array_map(fn ($a) => ['key' => $a['key'], 'topics' => [$topics['Contrato Aleatório e Contrato Preliminar']]], $next['articles']);
    $this->withToken($token)->postJson(OUTLINE_API.'/classify', ['legislation' => $legislation->uuid, 'square' => 1, 'items' => $items])->assertOk();

    $admin = studyAdmin();
    $this->actingAs($admin)->get(route('admin.outline.show', ['assunto' => $topics['Contrato Aleatório e Contrato Preliminar']]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/StudyMaterials/Outline')
            ->where('topic.label', '4.6 Contrato Aleatório e Contrato Preliminar')
            ->where('topic.discipline', null)
            ->has('topic.articles', count($items))
            ->where('progress.0.squares_done', 1)
            ->where('tree.0.title', 'Direito Civil')
            ->where('tree.0.visible', false));

    $this->actingAs($admin)->get(route('admin.outline.show', ['assunto' => $civil]))
        ->assertInertia(fn ($page) => $page->where('topic.discipline.visible', false));

    $this->actingAs(User::factory()->createOne())->get(route('admin.outline.show'))->assertRedirect(route('play.map'));

    $this->actingAs($admin)->post(route('admin.outline.visibility', $civil))->assertRedirect();
    expect(OutlineTopic::find($civil)->is_visible)->toBeTrue();

    $this->actingAs($admin)->delete(route('admin.outline.destroy', $civil))->assertRedirect(route('admin.outline.show'));
    expect(OutlineTopic::count())->toBe(0)->and(OutlineItem::count())->toBe(0);
});
