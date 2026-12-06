<?php

use App\Http\Middleware\StudyMaterialAgent;
use App\Models\EnergyTransaction;
use App\Models\LegislationSegment;
use App\Models\PhaseFichamento;
use App\Models\User;
use App\Models\UserFichamento;
use App\Models\UserSegmentProgress;
use App\Services\FichamentoService;
use Laravel\Sanctum\Sanctum;

// Fichamento: a bolinha paralela de cada etapa. Cada fase de lei seca concluída libera ali o
// resumo curto dela e 2 anotações; grava só no fim, dá 30 XP e a energia (custa 3, rende 5, até
// 5 por dia). Não trava nada. Testado pela API do app, que usa os mesmos controllers da web.

const FICHA_NOTES = [
    'no contrato aleatório a parte assume o risco de não receber nada e mesmo assim deve pagar o preço combinado',
    'o contrato preliminar obriga as partes a celebrar o contrato definitivo e o juiz pode suprir a vontade de quem se recusar',
];

/** Grava direto no banco o fichamento da fase $phase (a partir de 0) da lei. */
function fichamento($legislation, int $phase, string $status = 'published'): PhaseFichamento
{
    $blocks = array_slice(studyBlockIds($legislation), $phase * 10, 10);

    return PhaseFichamento::create([
        'legislation_id' => $legislation->id,
        'first_block_id' => $blocks[0],
        'last_block_id' => end($blocks),
        'block_ids' => $blocks,
        'content_hash' => app(FichamentoService::class)->contentHash($blocks),
        'title' => "Fase {$phase}",
        'summary' => "Resumo da fase **{$phase}**.\n\n> **Caso.** Ana paga e o risco é dela.",
        'status' => $status,
        'published_at' => $status === 'published' ? now() : null,
    ]);
}

function fichaPlayer(int $energy = 25): User
{
    $user = User::factory()->createOne();
    $user->forceFill(['energy' => $energy, 'energy_updated_at' => $energy < 25 ? now() : null])->save();
    Sanctum::actingAs($user);

    return $user;
}

/** Conclui as fases $from a $to (a partir de 0) da lei para o usuário. */
function fichaCompletePhases(User $user, $legislation, int $from, int $to): void
{
    foreach (array_slice(studyBlockIds($legislation), $from * 10, ($to - $from + 1) * 10) as $blockId) {
        UserSegmentProgress::create([
            'user_id' => $user->id,
            'legislation_segment_id' => $blockId,
            'correct_answers' => 1,
            'attempts' => 1,
            'best_score' => 100,
            'is_completed' => true,
            'completed_at' => now(),
        ]);
    }
}

function fichaBall($test): ?array
{
    return $test->getJson('/api/v1/trail')->assertOk()->json('sections.0.fichamento');
}

test('a etapa sem fichamento publicado não tem bolinha', function () {
    $legislation = studyLegislation(80);
    fichamento($legislation, 0, 'draft');
    fichaPlayer();

    expect(fichaBall($this))->toBeNull();
});

test('a bolinha conta os fichamentos publicados e libera os das fases concluídas', function () {
    $legislation = studyLegislation(80);
    $first = fichamento($legislation, 0);
    $second = fichamento($legislation, 1);
    fichamento($legislation, 5);
    $user = fichaPlayer();

    expect(fichaBall($this))->toBe(['state' => 'locked', 'total' => 3, 'released' => 0, 'done' => 0, 'next' => null]);

    // A fase 3 (sem fichamento) concluída não libera nada; as fases 1 e 2 liberam as delas
    fichaCompletePhases($user, $legislation, 0, 2);
    expect(fichaBall($this))->toBe([
        'state' => 'open', 'total' => 3, 'released' => 2, 'done' => 0,
        'next' => ['key' => $first->uuid, 'group_number' => 1, 'phase_number' => 1],
    ]);

    UserFichamento::create(['user_id' => $user->id, 'phase_fichamento_id' => $first->id, 'note_1' => 'a', 'note_2' => 'b', 'completed_at' => now()]);
    expect(fichaBall($this)['next']['key'])->toBe($second->uuid);

    UserFichamento::create(['user_id' => $user->id, 'phase_fichamento_id' => $second->id, 'note_1' => 'a', 'note_2' => 'b', 'completed_at' => now()]);
    expect(fichaBall($this))->toMatchArray(['state' => 'caught_up', 'released' => 2, 'done' => 2, 'next' => null]);
});

test('o fichamento só abre com a fase concluída e com energia para os 3 passos', function () {
    $legislation = studyLegislation(80);
    $fichamento = fichamento($legislation, 0);
    $user = fichaPlayer(2);

    $this->getJson("/api/v1/trail/fichamentos/{$fichamento->uuid}")->assertStatus(409)->assertJsonPath('code', 'unavailable');

    fichaCompletePhases($user, $legislation, 0, 0);
    $this->getJson("/api/v1/trail/fichamentos/{$fichamento->uuid}")->assertForbidden()->assertJsonPath('code', 'no_energy');

    $user->forceFill(['energy' => 3])->save();
    $this->getJson("/api/v1/trail/fichamentos/{$fichamento->uuid}")
        ->assertOk()
        ->assertJsonPath('fichamento.title', 'Fase 0')
        ->assertJsonPath('fichamento.section_number', 1)
        ->assertJsonPath('fichamento.group_number', 1)
        ->assertJsonPath('fichamento.phase_number', 1)
        ->assertJsonPath('fichamento.summary_blocks.0.type', 'paragraph')
        ->assertJsonPath('notes.prompts', FichamentoService::NOTE_PROMPTS)
        ->assertJsonPath('notes.min_words', 10)
        ->assertJsonPath('energy_cost', 3)
        ->assertJsonPath('energy_reward', 5);

    $this->getJson('/api/v1/trail/fichamentos/'.Illuminate\Support\Str::uuid())->assertNotFound();
});

test('anotação que não passa no verificador é recusada e nada é gravado', function () {
    $legislation = studyLegislation(80);
    $fichamento = fichamento($legislation, 0);
    $user = fichaPlayer();
    fichaCompletePhases($user, $legislation, 0, 0);

    $this->postJson("/api/v1/trail/fichamentos/{$fichamento->uuid}", ['notes' => [FICHA_NOTES[0], 'asdf qwer zxcv']])
        ->assertStatus(422)
        ->assertJsonPath('errors', ['notes.1' => ['Escreva pelo menos 10 palavras.']]);

    $this->postJson("/api/v1/trail/fichamentos/{$fichamento->uuid}", ['notes' => [FICHA_NOTES[0]]])->assertStatus(422);

    expect(UserFichamento::count())->toBe(0)->and($user->fresh()->xp)->toBe(0);
});

test('o fichamento feito grava as anotações, dá 30 XP e +5 de energia por 3, uma vez só', function () {
    $legislation = studyLegislation(80);
    $fichamento = fichamento($legislation, 0);
    $user = fichaPlayer(10);
    fichaCompletePhases($user, $legislation, 0, 0);

    $this->postJson("/api/v1/trail/fichamentos/{$fichamento->uuid}", ['notes' => FICHA_NOTES])
        ->assertOk()
        ->assertJsonPath('xp_gained', 30)
        ->assertJsonPath('energy_gained', 5)
        ->assertJsonPath('user.xp', 30)
        ->assertJsonPath('user.energy.value', 12);

    expect(UserFichamento::sole())
        ->note_1->toBe(FICHA_NOTES[0])
        ->note_2->toBe(FICHA_NOTES[1])
        ->and($user->xpTransactions()->sole())
        ->source_type->toBe('fichamento')
        ->legislation_id->toBe($legislation->id)
        ->and(EnergyTransaction::where('user_id', $user->id)->pluck('amount', 'reason')->all())
        ->toBe(['fichamento.cost' => -3, 'fichamento.reward' => 5]);

    // Feito, não abre de novo nem dá o prêmio outra vez
    $this->getJson("/api/v1/trail/fichamentos/{$fichamento->uuid}")->assertStatus(409);
    $this->postJson("/api/v1/trail/fichamentos/{$fichamento->uuid}", ['notes' => FICHA_NOTES])->assertStatus(409);
    expect($user->fresh()->xp)->toBe(30)->and(fichaBall($this))->toMatchArray(['state' => 'complete', 'done' => 1]);
});

test('só os 5 primeiros fichamentos do dia rendem energia; depois custam e dão só o XP', function () {
    $legislation = studyLegislation(80);
    $user = fichaPlayer(3);
    fichaCompletePhases($user, $legislation, 0, 5);

    foreach (range(0, 5) as $phase) {
        $response = $this->postJson('/api/v1/trail/fichamentos/'.fichamento($legislation, $phase)->uuid, ['notes' => FICHA_NOTES])
            ->assertOk()
            ->assertJsonPath('xp_gained', 30);
    }

    // 3 + 5 x 2 = 13; o sexto só custa
    $response->assertJsonPath('energy_gained', 0)->assertJsonPath('user.energy.value', 10);
    $this->getJson('/api/v1/trail/fichamentos/'.fichamento($legislation, 6)->uuid)->assertStatus(409);
});

test('quem assina não gasta nem ganha energia no fichamento', function () {
    $legislation = studyLegislation(80);
    $fichamento = fichamento($legislation, 0);
    $user = fichaPlayer(0);
    giveActiveSubscription($user);
    fichaCompletePhases($user, $legislation, 0, 0);

    $this->getJson("/api/v1/trail/fichamentos/{$fichamento->uuid}")->assertOk();
    $this->postJson("/api/v1/trail/fichamentos/{$fichamento->uuid}", ['notes' => FICHA_NOTES])
        ->assertOk()
        ->assertJsonPath('xp_gained', 30)
        ->assertJsonPath('energy_gained', 0);

    expect(EnergyTransaction::count())->toBe(0);
});

test('o fichamento sai do mapa quando o texto da fase muda ou um bloco desloca a fase', function () {
    $legislation = studyLegislation(80);
    $fichamento = fichamento($legislation, 1);
    $user = fichaPlayer();
    fichaCompletePhases($user, $legislation, 0, 1);

    expect(fichaBall($this)['total'])->toBe(1);

    LegislationSegment::findOrFail(studyBlockIds($legislation)[12])->update(['original_text' => 'Art. 12 Texto novo.']);
    expect(fichaBall($this))->toBeNull();
    $this->getJson("/api/v1/trail/fichamentos/{$fichamento->uuid}")->assertStatus(409);
});

test('a bolinha não trava a trilha', function () {
    $legislation = studyLegislation(80);
    fichamento($legislation, 0);
    $user = fichaPlayer();
    fichaCompletePhases($user, $legislation, 0, 0);

    $this->getJson('/api/v1/trail/phases/2')->assertOk();
});

test('acertando tudo e fichando cada fase, a barra cheia rende 3 fases e a energia acaba', function () {
    $legislation = studyLegislation(80);
    foreach (range(0, 7) as $phase) {
        fichamento($legislation, $phase);
    }
    $user = fichaPlayer();

    $played = 0;
    while ($this->getJson('/api/v1/trail/phases/'.($played + 1))->status() === 200) {
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/trail/attempt', ['phase_id' => $played + 1, 'correct' => true])->assertOk();
        }
        $this->postJson('/api/v1/trail/finish', [
            'phase_id' => $played + 1,
            'results' => array_map(fn ($id) => [
                'segment_uuid' => LegislationSegment::findOrFail($id)->uuid,
                'answers' => [],
                'correct_count' => 1,
                'total_count' => 1,
            ], array_slice(studyBlockIds($legislation), $played * 10, 10)),
        ])->assertOk();

        $key = fichaBall($this)['next']['key'];
        $this->postJson("/api/v1/trail/fichamentos/{$key}", ['notes' => FICHA_NOTES])->assertOk();
        expect(++$played)->toBeLessThan(8);
    }

    // 25, fase, 18, fichamento, 20, fase, 13, fichamento, 15, fase, 8, fichamento, 10: a 4ª não abre
    expect($played)->toBe(3)->and($user->fresh()->energy)->toBe(10);
});

// ==================== Rotas do agente ====================

function fichaAgent(): string
{
    return studyAdmin()->createToken('agente', [StudyMaterialAgent::ABILITY])->plainTextToken;
}

/** Um resumo com o número de palavras pedido. */
function fichaSummary(int $words = 800): string
{
    return '**Contrato aleatório.** '.implode(' ', array_fill(0, $words - 2, 'risco'));
}

test('o agente recebe as fases do quadrado que faltam e grava os fichamentos delas', function () {
    $legislation = studyLegislation(80);
    $ids = studyBlockIds($legislation);
    $aula = studyMaterial($legislation, 0, 39);
    fichamento($legislation, 1);
    $token = fichaAgent();

    $next = $this->withToken($token)->getJson("/api/v1/admin/study-materials/fichamentos/next?legislation={$legislation->uuid}")
        ->assertOk()
        ->assertJsonPath('complete', false)
        ->assertJsonPath('square', 1)
        ->assertJsonPath('aula.uuid', $aula->uuid)
        ->assertJsonPath('fichamentos.phases', 8)
        ->assertJsonPath('fichamentos.published', 1);

    expect(array_column($next->json('phases'), 'first_block_id'))->toBe([$ids[0], $ids[20], $ids[30]])
        ->and($next->json('phases.0.blocks'))->toHaveCount(10);

    // A fase tem de estar inteira
    $this->withToken($token)->postJson('/api/v1/admin/study-materials/fichamentos', [
        'legislation' => $legislation->uuid,
        'fichamentos' => [['first_block_id' => $ids[0], 'last_block_id' => $ids[8], 'title' => 'T', 'summary' => fichaSummary()]],
    ])->assertStatus(422)->assertJsonValidationErrors('fichamentos.0.last_block_id');

    // O resumo tem de ter tamanho de fichamento
    $this->withToken($token)->postJson('/api/v1/admin/study-materials/fichamentos', [
        'legislation' => $legislation->uuid,
        'fichamentos' => [['first_block_id' => $ids[0], 'last_block_id' => $ids[9], 'title' => 'T', 'summary' => fichaSummary(20)]],
    ])->assertStatus(422)->assertJsonValidationErrors('fichamentos.0.summary');

    $this->withToken($token)->postJson('/api/v1/admin/study-materials/fichamentos', [
        'legislation' => $legislation->uuid,
        'generated_by_model' => 'claude-teste',
        'skill_version' => '2.0.0',
        'fichamentos' => [
            ['first_block_id' => $ids[0], 'last_block_id' => $ids[9], 'title' => 'Fase 1', 'summary' => fichaSummary()],
            ['first_block_id' => $ids[20], 'last_block_id' => $ids[29], 'skip_reason' => 'Artigos revogados'],
            ['first_block_id' => $ids[30], 'last_block_id' => $ids[39], 'title' => 'Fase 4', 'summary' => fichaSummary()],
        ],
    ])->assertCreated()->assertJsonPath('counts.published', 3)->assertJsonPath('counts.skipped', 1)->assertJsonPath('counts.missing', 4);

    expect(PhaseFichamento::where('first_block_id', $ids[0])->sole())
        ->study_material_id->toBe($aula->id)
        ->status->toBe('published')
        ->skill_version->toBe('2.0.0');

    // A mesma fase não entra duas vezes
    $this->withToken($token)->postJson('/api/v1/admin/study-materials/fichamentos', [
        'legislation' => $legislation->uuid,
        'fichamentos' => [['first_block_id' => $ids[0], 'last_block_id' => $ids[9], 'title' => 'T', 'summary' => fichaSummary()]],
    ])->assertStatus(422)->assertJsonValidationErrors('fichamentos.0.first_block_id');

    // O próximo quadrado; com with_aula, não há mais o que completar
    $this->withToken($token)->getJson("/api/v1/admin/study-materials/fichamentos/next?legislation={$legislation->uuid}")
        ->assertJsonPath('square', 2);
    $this->withToken($token)->getJson("/api/v1/admin/study-materials/fichamentos/next?legislation={$legislation->uuid}&with_aula=1")
        ->assertJsonPath('complete', true);
});

test('o agente lista os fichamentos da lei e reescreve um sem tirar de quem já o fez', function () {
    $legislation = studyLegislation(80);
    $ids = studyBlockIds($legislation);
    $first = fichamento($legislation, 0);
    fichamento($legislation, 1);
    // Um aluno que já fez o fichamento (sem entrar como ele: quem chama a rota é o agente)
    $user = User::factory()->createOne();
    UserFichamento::create(['user_id' => $user->id, 'phase_fichamento_id' => $first->id, 'note_1' => 'a', 'note_2' => 'b', 'completed_at' => now()]);
    $token = fichaAgent();

    $list = $this->withToken($token)->getJson("/api/v1/admin/study-materials/fichamentos?legislation={$legislation->uuid}")
        ->assertOk()
        ->assertJsonPath('limits.target_words', '700 a 900')
        ->assertJsonPath('fichamentos.0.uuid', $first->uuid)
        ->assertJsonPath('fichamentos.0.first_block_id', $ids[0]);
    expect($list->json('fichamentos'))->toHaveCount(2)
        ->and($list->json('fichamentos.0.words'))->toBeLessThan(450);

    $this->withToken($token)->getJson("/api/v1/admin/study-materials/fichamentos/{$first->uuid}")
        ->assertOk()
        ->assertJsonPath('fichamento.title', 'Fase 0')
        ->assertJsonPath('blocks.0.id', $ids[0])
        ->assertJsonPath('aula', null);

    // Curto demais continua recusado na reescrita
    $this->withToken($token)->putJson("/api/v1/admin/study-materials/fichamentos/{$first->uuid}", ['title' => 'Novo', 'summary' => fichaSummary(60)])
        ->assertStatus(422)
        ->assertJsonValidationErrors('summary');

    $this->withToken($token)->putJson("/api/v1/admin/study-materials/fichamentos/{$first->uuid}", [
        'title' => 'Consumidor e fornecedor',
        'summary' => fichaSummary(),
        'skill_version' => '4.2.0',
    ])->assertOk()->assertJsonPath('fichamento.words', 800);

    expect($first->fresh())
        ->title->toBe('Consumidor e fornecedor')
        ->skill_version->toBe('4.2.0')
        ->and(UserFichamento::where('phase_fichamento_id', $first->id)->count())->toBe(1);

    $this->withToken($token)->putJson('/api/v1/admin/study-materials/fichamentos/'.Illuminate\Support\Str::uuid(), [
        'title' => 'X', 'summary' => fichaSummary(),
    ])->assertNotFound();
});

test('o token do app não entra nas rotas de fichamento do agente', function () {
    $legislation = studyLegislation(20);
    $admin = studyAdmin();

    $this->withToken($admin->createToken('mobile', ['*'])->plainTextToken)
        ->getJson("/api/v1/admin/study-materials/fichamentos/next?legislation={$legislation->uuid}")
        ->assertForbidden();
});

test('na web a bolinha vai para o mapa e o fichamento abre a tela dele', function () {
    $legislation = studyLegislation(80);
    $fichamento = fichamento($legislation, 0);
    $user = fichaPlayer();
    fichaCompletePhases($user, $legislation, 0, 0);

    $this->actingAs($user)->get('/play')->assertInertia(fn ($page) => $page
        ->component('BetaPlay/Map')
        ->where('sections.0.fichamento.state', 'open')
        ->where('sections.0.fichamento.next.key', $fichamento->uuid));

    $this->actingAs($user)->get("/play/fichamento/{$fichamento->uuid}")->assertInertia(fn ($page) => $page
        ->component('BetaPlay/Fichamento')
        ->where('fichamento.key', $fichamento->uuid)
        ->missing('fichamento.summary_blocks')
        ->where('energy_reward', 5));

    // Sem energia, a tela de sem energia; já feito, de volta ao mapa
    $user->forceFill(['energy' => 0, 'energy_updated_at' => now()])->save();
    $this->actingAs($user)->get("/play/fichamento/{$fichamento->uuid}")->assertRedirect(route('beta.play.energy'));
    UserFichamento::create(['user_id' => $user->id, 'phase_fichamento_id' => $fichamento->id, 'note_1' => 'a', 'note_2' => 'b', 'completed_at' => now()]);
    $this->actingAs($user)->get("/play/fichamento/{$fichamento->uuid}")->assertRedirect(route('play.map'));
});

test('o admin lista os fichamentos da lei, com quem já fez e o modelo antigo', function () {
    $legislation = studyLegislation(40);
    $first = fichamento($legislation, 0);
    fichamento($legislation, 1, 'draft');
    UserFichamento::create(['user_id' => User::factory()->createOne()->id, 'phase_fichamento_id' => $first->id, 'note_1' => 'a', 'note_2' => 'b', 'completed_at' => now()]);

    $this->actingAs(studyAdmin())
        ->get(route('admin.fichamentos.index', ['legislation' => $legislation->uuid]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/StudyMaterials/Fichamentos')
            ->where('progress.phases', 4)
            ->where('progress.missing', 2)
            ->where('fichamentos.0.uuid', $first->uuid)
            ->where('fichamentos.0.phase', 1)
            ->where('fichamentos.0.done_count', 1)
            ->where('fichamentos.1.status', 'draft')
            ->where('limits.min_words', FichamentoService::MIN_SUMMARY_WORDS));
});

test('quem não é admin não entra na tela de fichamentos', function () {
    $this->actingAs(User::factory()->createOne())->get(route('admin.fichamentos.index'))->assertRedirect(route('play.map'));
});

test('o admin edita, despublica, publica e apaga um fichamento sem tirar de quem fez ao editar', function () {
    $legislation = studyLegislation(40);
    $fichamento = fichamento($legislation, 0);
    $user = User::factory()->createOne();
    UserFichamento::create(['user_id' => $user->id, 'phase_fichamento_id' => $fichamento->id, 'note_1' => 'a', 'note_2' => 'b', 'completed_at' => now()]);
    $admin = studyAdmin();

    $this->actingAs($admin)->get(route('admin.fichamentos.edit', $fichamento->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('admin/StudyMaterials/FichamentoEdit')
            ->where('fichamento.done_count', 1)
            ->where('fichamento.is_stale', false)
            ->has('blocks', 10));

    // Curto continua aceito no admin (correção de um antigo); vazio não
    $this->actingAs($admin)->put(route('admin.fichamentos.update', $fichamento->uuid), ['title' => 'Novo título', 'summary' => 'Texto **corrigido**.'])
        ->assertRedirect()->assertSessionHas('success');
    $this->actingAs($admin)->put(route('admin.fichamentos.update', $fichamento->uuid), ['title' => 'X', 'summary' => ''])
        ->assertSessionHasErrors('summary');

    expect($fichamento->fresh())->title->toBe('Novo título')->summary->toBe('Texto **corrigido**.')
        ->and(UserFichamento::where('phase_fichamento_id', $fichamento->id)->count())->toBe(1);

    $this->actingAs($admin)->post(route('admin.fichamentos.unpublish', $fichamento->uuid));
    expect($fichamento->fresh())->status->toBe('draft')->published_at->toBeNull();

    $this->actingAs($admin)->post(route('admin.fichamentos.publish', $fichamento->uuid));
    expect($fichamento->fresh()->status)->toBe('published');

    $this->actingAs($admin)->delete(route('admin.fichamentos.destroy', $fichamento->uuid))
        ->assertRedirect(route('admin.fichamentos.index', ['legislation' => $legislation->uuid]));
    expect(PhaseFichamento::count())->toBe(0);
});

test('fichamento desatualizado não publica até o admin confirmar', function () {
    $legislation = studyLegislation(40);
    $fichamento = fichamento($legislation, 0, 'draft');
    $admin = studyAdmin();

    LegislationSegment::whereKey($fichamento->first_block_id)->update(['original_text' => 'Art. 1º Texto que mudou.']);

    $this->actingAs($admin)->post(route('admin.fichamentos.publish', $fichamento->uuid))->assertSessionHas('error');
    expect($fichamento->fresh()->status)->toBe('draft');

    $this->actingAs($admin)->post(route('admin.fichamentos.confirm', $fichamento->uuid))->assertSessionHas('success');
    $this->actingAs($admin)->post(route('admin.fichamentos.publish', $fichamento->uuid))->assertSessionHas('success');
    expect($fichamento->fresh()->status)->toBe('published');
});
