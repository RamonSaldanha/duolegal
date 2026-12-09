<?php

use App\Models\LawArticle;
use App\Models\LegalReference;
use App\Models\Legislation;
use App\Models\LegislationSegment;
use App\Models\PhaseFichamento;
use App\Models\StudyMaterial;
use App\Models\StudyQuestion;
use App\Models\User;
use App\Services\FichamentoService;
use App\Services\PublicLawService;
use App\Services\PublicQuestionService;
use App\Services\StudyMaterialService;

/**
 * Lei com: Art. 1º (caput + inciso marcado com o artigo errado), Art. 1º-A, Art. 2º e,
 * depois, um "Art. 1º" repetido (como o ADCT no fim da Constituição).
 */
function publicLaw(string $title = 'Constituição Federal de 1988', string $status = 'published'): Legislation
{
    $law = Legislation::create(['title' => $title, 'raw_text' => '-', 'status' => $status]);

    $blocks = [
        ['caput', 'Art. 1º A República Federativa do Brasil é um Estado Democrático de Direito.', '1'],
        ['inciso', 'I - a soberania;', '9'],
        ['caput', 'Art. 1º-A Artigo acrescentado depois.
CAPÍTULO II
Dos Poderes', '1'],
        ['caput', 'Art. 2º São Poderes da União o Legislativo, o Executivo e o Judiciário.', '2'],
        ['caput', 'Art. 1º O Presidente prestará compromisso.', '1'],
    ];

    $start = 0;
    foreach ($blocks as $i => [$type, $text, $ref]) {
        LegislationSegment::create([
            'legislation_id' => $law->id,
            'original_text' => $text,
            'char_start' => $start,
            'char_end' => $start + mb_strlen($text),
            'segment_type' => $type,
            'article_reference' => $ref,
            'position' => $i + 1,
            'is_block' => true,
        ]);
        $start += mb_strlen($text) + 1;
    }

    return $law;
}

/** Os ids dos blocos da lei, na ordem do texto. */
function publicBlocks(Legislation $law): array
{
    return LegislationSegment::where('legislation_id', $law->id)->orderBy('char_start')->pluck('id')->all();
}

/** Aula longa (para o corte da leitura) sobre os blocos dados. */
function publicAula(Legislation $law, array $blocks, string $status = 'published'): StudyMaterial
{
    $paragraphs = collect(range(1, 12))->map(fn ($n) => "Parágrafo {$n} da aula. ".str_repeat('O fundamento da República é a soberania popular. ', 5));
    $summary = "## Começo\n\n".$paragraphs->take(6)->implode("\n\n")."\n\n## Fim\n\n".$paragraphs->slice(6)->implode("\n\n")."\n\nÚLTIMA FRASE DA AULA.";

    return StudyMaterial::create([
        'legislation_id' => $law->id,
        'first_block_id' => $blocks[0],
        'last_block_id' => end($blocks),
        'block_ids' => $blocks,
        'content_hash' => app(StudyMaterialService::class)->contentHash($blocks),
        'title' => 'Fundamentos da República',
        'summary' => $summary,
        'status' => $status,
        'published_at' => now(),
    ]);
}

function publicFichamento(Legislation $law, array $blocks): PhaseFichamento
{
    return PhaseFichamento::create([
        'legislation_id' => $law->id,
        'first_block_id' => $blocks[0],
        'last_block_id' => end($blocks),
        'block_ids' => $blocks,
        'content_hash' => app(FichamentoService::class)->contentHash($blocks),
        'title' => 'Fundamentos da República',
        'summary' => 'Resumo curto dos **Poderes**.',
        'status' => 'published',
        'published_at' => now(),
    ]);
}

test('a lei ganha slug ao ser criada, sem repetir', function () {
    $a = Legislation::create(['title' => 'Código Penal', 'raw_text' => '-', 'status' => 'published']);
    $b = Legislation::create(['title' => 'Código Penal', 'raw_text' => '-', 'status' => 'published']);

    expect($a->slug)->toBe('codigo-penal')->and($b->slug)->toBe('codigo-penal-2');
});

test('/leis lista só as leis publicadas, com o total de artigos', function () {
    publicLaw();
    publicLaw('Rascunho', 'draft');

    $response = $this->get('/leis')->assertOk()->assertViewIs('public.laws.index')
        ->assertSee('Constituição Federal de 1988')->assertDontSee('Rascunho');

    expect($response->viewData('laws'))->toHaveCount(1)
        ->and($response->viewData('laws')[0]['articles_count'])->toBe(4)
        ->and($response->viewData('totalArticles'))->toBe(4);
});

test('a página da lei lista os artigos pelo número, com o repetido em -2', function () {
    publicLaw();

    $response = $this->get('/leis/constituicao-federal-de-1988')->assertOk()->assertViewIs('public.laws.show')
        ->assertSee('<link rel="canonical" href="'.route('public.law', ['slug' => 'constituicao-federal-de-1988']).'">', false);

    expect(array_column($response->viewData('articles'), 'key'))->toBe(['1', '1-a', '2', '1-2'])
        ->and(array_column($response->viewData('articles'), 'label'))->toBe(['Art. 1º', 'Art. 1º-A', 'Art. 2º', 'Art. 1º']);

    // Texto corrido: o título da lei sai do fim do bloco, e cada artigo leva à página dele
    $response->assertSee('<p class="rubrica">CAPÍTULO II'.'
'.'Dos Poderes</p>', false)
        ->assertSee('href="'.route('public.article', ['slug' => 'constituicao-federal-de-1988', 'article' => '1-a']).'" class="dispositivo">Art. 1º-A</a> Artigo acrescentado depois.', false);

    $this->get('/leis/constituicao-federal-de-1988?pagina=1')->assertRedirect('/leis/constituicao-federal-de-1988');
    $this->get('/leis/constituicao-federal-de-1988?pagina=9')->assertRedirect('/leis/constituicao-federal-de-1988');
});

test('o artigo mostra o texto cru até o próximo caput, mesmo com article_reference errado', function () {
    publicLaw();

    $response = $this->get('/leis/constituicao-federal-de-1988/artigo/1')->assertOk()->assertViewIs('public.laws.article')
        ->assertSee('<title>Art. 1º da Constituição Federal de 1988</title>', false)
        ->assertSee('I - a soberania;')
        ->assertDontSee('Verificar');

    expect($response->viewData('blocks'))->toHaveCount(2)
        ->and($response->viewData('article')['previous'])->toBeNull()
        ->and($response->viewData('article')['next']['key'])->toBe('1-a');

    $this->get('/leis/constituicao-federal-de-1988/artigo/1-a')->assertOk()->assertSee('Artigo acrescentado depois.')->assertDontSee('CAPÍTULO II');
    $this->get('/leis/constituicao-federal-de-1988/artigo/99')->assertNotFound();
});

test('rascunho e lei desconhecida não abrem', function () {
    publicLaw('Rascunho', 'draft');

    $this->get('/leis/rascunho')->assertNotFound();
    $this->get('/leis/nao-existe/artigo/1')->assertNotFound();
});

test('endereços do sistema antigo redirecionam para o novo (301)', function () {
    $law = publicLaw();
    $law->update(['slug' => 'constituicao-federal-1988']);

    $reference = LegalReference::create(['name' => 'Constituição', 'slug' => 'constituicao-federal-1988', 'is_active' => true]);
    $article = LawArticle::create([
        'legal_reference_id' => $reference->id,
        'article_reference' => '1-A',
        'original_content' => 'Art. 1º-A ...',
        'practice_content' => 'Art. 1º-A _____',
        'is_active' => true,
        'slug' => 'art-1-a-igualdade',
    ]);
    $onlyLegacy = LegalReference::create(['name' => 'LGPD', 'slug' => 'lei-geral-protecao-dados-lgpd', 'is_active' => true]);

    $this->get('/leis/constituicao-federal-1988/artigo/art-1-a-igualdade')
        ->assertStatus(301)->assertRedirect('/leis/constituicao-federal-1988/artigo/1-a');
    $this->get("/leis/{$reference->uuid}/artigo/{$article->uuid}")
        ->assertStatus(301)->assertRedirect('/leis/constituicao-federal-1988/artigo/1-a');
    $this->get("/leis/{$reference->uuid}")->assertStatus(301)->assertRedirect('/leis/constituicao-federal-1988');
    $this->get('/leis/lei-geral-protecao-dados-lgpd')->assertStatus(301)->assertRedirect('/leis');
    $this->get("/leis/{$onlyLegacy->uuid}")->assertStatus(301)->assertRedirect('/leis');
});

test('a busca acha pelo texto e pelo número do artigo, fora do Google', function () {
    publicLaw();

    $response = $this->get('/buscar?q=soberania')->assertOk()->assertViewIs('public.search')
        ->assertSee('<meta name="robots" content="noindex, follow">', false);
    expect($response->viewData('results'))->toHaveCount(1)
        ->and($response->viewData('results')[0]['url'])->toBe(route('public.article', ['slug' => 'constituicao-federal-de-1988', 'article' => '1']));

    expect($this->get('/buscar?q=art. 2')->viewData('results')[0]['label'])->toBe('Art. 2º')
        ->and($this->get('/buscar?q=100%')->viewData('results'))->toBe([]);
});

test('o sitemap traz as leis, os artigos e os estudos', function () {
    $law = publicLaw();
    publicAula($law, array_slice(publicBlocks($law), 0, 2));

    $this->get('/sitemap.xml')->assertOk()->assertSee(route('sitemap.studies'), false);
    $this->get('/sitemap-laws.xml')->assertOk()->assertSee(route('public.law', ['slug' => 'constituicao-federal-de-1988']), false);
    $this->get('/sitemap-articles.xml')->assertOk()
        ->assertSee(route('public.article', ['slug' => 'constituicao-federal-de-1988', 'article' => '1-2']), false);
    $this->get('/sitemap-studies.xml')->assertOk()
        ->assertSee(route('public.studies.law', ['law' => 'constituicao-federal-de-1988']), false)
        ->assertSee(route('public.study', ['law' => 'constituicao-federal-de-1988', 'slug' => 'fundamentos-da-republica']), false);
});

test('a landing é Blade, com as leis do mapa e a pesquisa', function () {
    publicLaw();

    $response = $this->get('/')->assertOk()->assertViewIs('public.home')
        ->assertSee('89%')
        ->assertSee('77,8%')
        ->assertSee(route('public.law', ['slug' => 'constituicao-federal-de-1988']), false)
        ->assertDontSee('data-page=', false);

    expect($response->viewData('articlesCount'))->toBe(4);

    $this->actingAs(User::factory()->create())->get('/')->assertRedirect(route('play.map'));
});

test('aula e fichamento ganham slugs que não se repetem entre as duas tabelas', function () {
    $law = publicLaw();
    $blocks = publicBlocks($law);

    $aula = publicAula($law, array_slice($blocks, 0, 2));
    $ficha = publicFichamento($law, array_slice($blocks, 2, 2));

    expect($aula->slug)->toBe('fundamentos-da-republica')
        ->and($ficha->slug)->toBe('fundamentos-da-republica-2');
});

test('quem não entrou lê só o começo do post; quem entrou lê tudo', function () {
    $law = publicLaw();
    publicAula($law, array_slice(publicBlocks($law), 0, 2));
    $url = route('public.study', ['law' => 'constituicao-federal-de-1988', 'slug' => 'fundamentos-da-republica']);

    $this->get($url)->assertOk()->assertViewIs('public.studies.show')
        ->assertSee('Parágrafo 1 da aula')
        ->assertDontSee('ÚLTIMA FRASE DA AULA')
        ->assertSee('Continue lendo de graça')
        ->assertSee('"isAccessibleForFree":false', false);

    $this->actingAs(User::factory()->create())->get($url)->assertOk()
        ->assertSee('ÚLTIMA FRASE DA AULA')
        ->assertDontSee('Continue lendo de graça')
        ->assertSee('id="continuar"', false);
});

test('entrar pelo limite de leitura volta ao texto, no ponto do corte', function () {
    $law = publicLaw();
    publicAula($law, array_slice(publicBlocks($law), 0, 2));
    $path = '/estudos/constituicao-federal-de-1988/fundamentos-da-republica';
    $user = User::factory()->create(['password' => bcrypt('senha-secreta')]);

    $this->get($path)->assertSee(e(route('login', ['voltar' => $path.'#continuar'])), false);

    $this->get(route('login', ['voltar' => $path.'#continuar']));
    $this->post('/login', ['email' => $user->email, 'password' => 'senha-secreta'])
        ->assertRedirect($path.'#continuar');
});

test('criar a conta pelo limite volta ao texto; o onboarding vem ao abrir o mapa', function () {
    $law = publicLaw();
    publicAula($law, array_slice(publicBlocks($law), 0, 2));
    $path = '/estudos/constituicao-federal-de-1988/fundamentos-da-republica';

    // Abre o cadastro pelo convite e passa pela tela de login antes ("Já tenho conta" e volta).
    $this->get(route('register', ['voltar' => $path.'#continuar']));
    $this->get(route('login'));
    $this->post('/register', [
        'name' => 'Leitora Nova',
        'email' => 'leitora@example.com',
        'password' => 'senha-secreta-123',
        'password_confirmation' => 'senha-secreta-123',
    ])->assertRedirect($path.'#continuar');

    $this->get($path)->assertSee('ÚLTIMA FRASE DA AULA');
    $this->get(route('play.map'))->assertRedirect(route('onboarding.show'));
    $this->get(route('onboarding.show'))->assertOk();
    $this->get(route('play.map'))->assertOk();
});

test('o cadastro comum segue para o onboarding, e o voltar só aceita caminho do site', function () {
    $this->get(route('register', ['voltar' => '//golpe.example/x']));
    $this->post('/register', [
        'name' => 'Aluno Novo',
        'email' => 'aluno@example.com',
        'password' => 'senha-secreta-123',
        'password_confirmation' => 'senha-secreta-123',
    ])->assertRedirect(route('onboarding.show'));

    foreach (['https://golpe.example', '//golpe.example', '/\\golpe.example', 'estudos', "/a\nb"] as $bad) {
        expect(\App\Support\AuthReturn::clean($bad))->toBeNull();
    }
    expect(\App\Support\AuthReturn::clean('/leis/codigo-penal?pagina=2#art-121'))->toBe('/leis/codigo-penal?pagina=2#art-121');
});

test('o post leva aos artigos que comenta, e o artigo leva ao post', function () {
    $law = publicLaw();
    $blocks = publicBlocks($law);
    publicAula($law, array_slice($blocks, 0, 3));

    $this->get(route('public.study', ['law' => 'constituicao-federal-de-1988', 'slug' => 'fundamentos-da-republica']))
        ->assertSee(route('public.article', ['slug' => 'constituicao-federal-de-1988', 'article' => '1']), false)
        ->assertSee(route('public.article', ['slug' => 'constituicao-federal-de-1988', 'article' => '1-a']), false)
        ->assertDontSee(route('public.article', ['slug' => 'constituicao-federal-de-1988', 'article' => '2']).'"', false);

    $post = route('public.study', ['law' => 'constituicao-federal-de-1988', 'slug' => 'fundamentos-da-republica']);
    $this->get('/leis/constituicao-federal-de-1988/artigo/1-a')->assertSee($post, false);
    $this->get('/leis/constituicao-federal-de-1988/artigo/2')->assertDontSee($post, false);
});

test('rascunho e texto desatualizado ficam fora dos estudos', function () {
    $law = publicLaw();
    $blocks = publicBlocks($law);
    publicAula($law, array_slice($blocks, 0, 2), 'draft');
    publicFichamento($law, array_slice($blocks, 2, 2));
    LegislationSegment::whereKey($blocks[2])->update(['original_text' => 'Art. 1º-A Texto novo.']);

    $this->get('/estudos/constituicao-federal-de-1988/fundamentos-da-republica')->assertNotFound();
    $this->get('/estudos/constituicao-federal-de-1988/fundamentos-da-republica-2')->assertNotFound();
    $this->get('/estudos/constituicao-federal-de-1988')->assertNotFound();
});

test('/estudos lista as leis e a página da lei traz os posts na ordem do texto', function () {
    $law = publicLaw();
    $blocks = publicBlocks($law);
    publicFichamento($law, array_slice($blocks, 2, 2));
    publicAula($law, array_slice($blocks, 0, 2));

    $this->get('/estudos')->assertOk()->assertViewIs('public.studies.index')
        ->assertSee(route('public.studies.law', ['law' => 'constituicao-federal-de-1988']), false);

    $posts = $this->get('/estudos/constituicao-federal-de-1988')->assertOk()->assertViewIs('public.studies.law')
        ->assertSee('Arts. 1º-A a 2º')
        ->viewData('posts');

    expect($posts->pluck('type')->all())->toBe(['aula', 'fichamento'])
        ->and($posts[0]['range'])->toBe('Art. 1º');

    $this->get('/estudos/constituicao-federal-de-1988?pagina=1')->assertRedirect('/estudos/constituicao-federal-de-1988');
});

/** Artigo com os blocos como o jogo os divide: incisos juntos, parágrafo com inciso e alínea. */
function publicBlockLaw(): Legislation
{
    $law = Legislation::create(['title' => 'Código Penal', 'raw_text' => '-', 'status' => 'published']);

    $blocks = [
        ['caput', 'Art. 121. Matar alguém:'],
        ['inciso', "I - primeiro;\nII - segundo;\nIII - terceiro;"],
        ['inciso', 'IV - quarto;'],
        ['paragrafo', '§ 2º Se o homicídio é cometido:'],
        ['inciso', "I - mediante paga;\nII - por motivo fútil;"],
        ['inciso', 'VII - contra:'],
        ['alinea', 'a) autoridade;'],
        ['paragrafo', 'Parágrafo único. Texto final.'],
        ['caput', 'Art. 122. Induzir alguém.'],
    ];

    $start = 0;
    foreach ($blocks as $i => [$type, $text]) {
        LegislationSegment::create([
            'legislation_id' => $law->id,
            'original_text' => $text,
            'char_start' => $start,
            'char_end' => $start + mb_strlen($text),
            'segment_type' => $type,
            'article_reference' => '121',
            'position' => $i + 1,
            'is_block' => true,
        ]);
        $start += mb_strlen($text) + 1;
    }

    return $law;
}

test('cada bloco do artigo ganha o endereço e o nome dos dispositivos que traz', function () {
    $law = publicBlockLaw();
    $service = app(\App\Services\PublicLawService::class);
    $items = $service->dispositivos($law, $service->findArticle($law, '121'));

    expect(array_column($items, 'key'))->toBe([
        null,
        'incisos-i-a-iii',
        'inciso-iv',
        'paragrafo-2',
        'paragrafo-2-incisos-i-e-ii',
        'paragrafo-2-inciso-vii',
        'paragrafo-2-inciso-vii-alinea-a',
        'paragrafo-unico',
    ])->and(array_column($items, 'title'))->toBe([
        'Art. 121',
        'Art. 121, incisos I a III',
        'Art. 121, inciso IV',
        'Art. 121, § 2º',
        'Art. 121, § 2º, incisos I e II',
        'Art. 121, § 2º, inciso VII',
        'Art. 121, § 2º, inciso VII, alínea a',
        'Art. 121, parágrafo único',
    ])->and($items[6]['context'])->toBe(['Art. 121. Matar alguém:', '§ 2º Se o homicídio é cometido:', 'VII - contra:']);
});

test('o bloco tem página própria, com o que ele completa em cima', function () {
    publicBlockLaw();
    $url = '/leis/codigo-penal/artigo/121/paragrafo-2-inciso-vii-alinea-a';

    $this->get($url)->assertOk()->assertViewIs('public.laws.dispositivo')
        ->assertSee('<title>Art. 121, § 2º, inciso VII, alínea a, do Código Penal</title>', false)
        ->assertSee('<link rel="canonical" href="'.url($url).'">', false)
        ->assertSeeInOrder(['Art. 121. Matar alguém:', '§ 2º Se o homicídio é cometido:', 'VII - contra:', 'a) autoridade;'])
        ->assertSee(route('public.dispositivo', ['slug' => 'codigo-penal', 'article' => '121', 'bloco' => 'paragrafo-unico']), false);

    // O endereço que não existe mais volta para o artigo
    $this->get('/leis/codigo-penal/artigo/121/inciso-xx')->assertRedirect('/leis/codigo-penal/artigo/121');
});

test('o texto da lei e o artigo levam à página de cada bloco', function () {
    publicBlockLaw();
    $link = fn (string $bloco, string $label) => 'href="'.route('public.dispositivo', ['slug' => 'codigo-penal', 'article' => '121', 'bloco' => $bloco]).'" class="dispositivo">'.$label.'</a>';

    $this->get('/leis/codigo-penal')->assertOk()
        ->assertSee('data-lei', false)
        ->assertSee($link('incisos-i-a-iii', 'I'), false)
        ->assertSee($link('paragrafo-2', '§ 2º'), false)
        ->assertSee($link('paragrafo-2-inciso-vii-alinea-a', 'a)'), false)
        ->assertSee($link('paragrafo-unico', 'Parágrafo único'), false);

    $this->get('/leis/codigo-penal/artigo/121')->assertOk()->assertSee($link('inciso-iv', 'IV'), false);

    $this->get('/sitemap.xml')->assertSee(route('sitemap.dispositivos'), false);
    $this->get('/sitemap-dispositivos.xml')->assertOk()
        ->assertSee(route('public.dispositivo', ['slug' => 'codigo-penal', 'article' => '121', 'bloco' => 'paragrafo-2-incisos-i-e-ii']), false)
        ->assertDontSee('/artigo/122/', false);
});

test('o Inertia pedindo uma página Blade recebe a ordem de carregar a página inteira', function () {
    publicLaw();

    // Um <Link> do app para /leis: sem isso, o Inertia mostraria o HTML num modal.
    $this->get('/leis', ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', url('/leis'));

    // O "Sair" volta para a landing, que também é Blade.
    $this->actingAs(User::factory()->create())
        ->post('/logout', [], ['X-Inertia' => 'true'])
        ->assertRedirect('/');
    $this->get('/', ['X-Inertia' => 'true'])
        ->assertStatus(409)
        ->assertHeader('X-Inertia-Location', url('/'));

    // Fora do Inertia, a página sai normal.
    $this->get('/leis')->assertOk()->assertViewIs('public.laws.index');
});

test('a base legal da questão vira os artigos que ela cita', function () {
    expect(PublicQuestionService::articleKeys('CC, arts. 478, 479 e 480'))->toBe(['478', '479', '480'])
        ->and(PublicQuestionService::articleKeys('CC, art. 1.210, § 2º'))->toBe(['1210'])
        ->and(PublicQuestionService::articleKeys('CC, art. 1.510-D, caput e §§ 1º e 2º'))->toBe(['1510-d'])
        ->and(PublicQuestionService::articleKeys('CP, arts. 213, § 1º, e 226, II'))->toBe(['213', '226'])
        ->and(PublicQuestionService::articleKeys('Lei 7.210/1984, arts. 66, IV e VIII, 63 e 68, III'))->toBe(['66', '63', '68'])
        ->and(PublicQuestionService::articleKeys('CF, art. 5º, XLIII, e art. 1º da Lei 8.072/1990'))->toBe(['5', '1']);
});

test('"Art. 3º - A lei..." é o artigo 3º, e não o 3º-A', function () {
    $law = Legislation::create(['title' => 'Código Penal', 'raw_text' => '-', 'status' => 'published']);
    foreach (['Art. 3º - A lei excepcional ou temporária.', 'Art. 3º-A. Artigo novo.'] as $i => $text) {
        LegislationSegment::create([
            'legislation_id' => $law->id, 'original_text' => $text, 'char_start' => $i * 100, 'char_end' => $i * 100 + 50,
            'segment_type' => 'caput', 'article_reference' => '3', 'position' => $i + 1, 'is_block' => true,
        ]);
    }

    expect(array_column(app(PublicLawService::class)->articles($law), 'label'))->toBe(['Art. 3º', 'Art. 3º-A']);
});

/** Aula sobre o Art. 1º e o Art. 1º-A, com uma questão do Art. 1º e outra sem artigo do trecho. */
function publicQuestions(Legislation $law): array
{
    $aula = publicAula($law, array_slice(publicBlocks($law), 0, 3));

    $about = StudyQuestion::create([
        'study_material_id' => $aula->id, 'position' => 1, 'board' => 'cebraspe', 'type' => 'true_false',
        'statement' => 'A soberania é fundamento da República.', 'correct_answer' => 'certo',
        'explanation' => 'COMENTÁRIO DO GABARITO.', 'legal_basis' => 'CF, art. 1º, I',
    ]);
    $other = StudyQuestion::create([
        'study_material_id' => $aula->id, 'position' => 2, 'board' => 'fgv', 'type' => 'multiple_choice',
        'statement' => 'Sobre os Poderes da União, assinale a correta.', 'options' => ['A' => 'São quatro.', 'B' => 'São três.'],
        'correct_answer' => 'B', 'explanation' => 'Outro comentário.', 'legal_basis' => 'CF, art. 2º',
    ]);

    return [$aula, $about, $other];
}

test('a questão aparece no artigo que ela cita e na aula', function () {
    $law = publicLaw();
    publicQuestions($law);

    $this->get('/leis/constituicao-federal-de-1988/artigo/1')->assertOk()
        ->assertSee('Questões sobre o Art. 1º')
        ->assertSee('A soberania é fundamento da República.')
        ->assertDontSee('Sobre os Poderes da União')
        ->assertDontSee('COMENTÁRIO DO GABARITO');

    // O Art. 2º não está no trecho da aula: a questão dele fica só na aula
    $this->get('/leis/constituicao-federal-de-1988/artigo/2')->assertOk()->assertDontSee('Questões sobre');
    $this->get('/leis/constituicao-federal-de-1988/artigo/1/inciso-i')->assertOk()->assertSee('A soberania é fundamento da República.');

    $this->get(route('public.study', ['law' => 'constituicao-federal-de-1988', 'slug' => 'fundamentos-da-republica']))->assertOk()
        ->assertSee('Questões desta aula')
        ->assertSee('A soberania é fundamento da República.')
        ->assertSee('Sobre os Poderes da União')
        ->assertDontSee('Outro comentário');
});

test('o fichamento traz as questões dos artigos dele', function () {
    $law = publicLaw();
    publicQuestions($law);
    $ficha = publicFichamento($law, array_slice(publicBlocks($law), 0, 2));
    $ficha->update(['title' => 'Fichamento do Art. 1º']);

    $this->get(route('public.study', ['law' => 'constituicao-federal-de-1988', 'slug' => $ficha->fresh()->slug]))->assertOk()
        ->assertSee('Questões sobre estes artigos')
        ->assertSee('A soberania é fundamento da República.')
        ->assertDontSee('Sobre os Poderes da União');
});

test('verificar sem conta pede o cadastro, sem mostrar o gabarito', function () {
    $law = publicLaw();
    [, $question] = publicQuestions($law);
    $url = "/leis/constituicao-federal-de-1988/artigo/1?questao={$question->uuid}&resposta=errado";

    $this->get($url)->assertOk()
        ->assertSee('Crie sua conta para ver o resultado')
        ->assertSee('<meta name="robots" content="noindex, follow">', false)
        ->assertSee(e(route('register', ['voltar' => "/leis/constituicao-federal-de-1988/artigo/1?questao={$question->uuid}&resposta=errado#questao-{$question->uuid}"])), false)
        ->assertDontSee('COMENTÁRIO DO GABARITO')
        ->assertDontSee('Gabarito:');
});

test('quem entrou verifica e vê o resultado com o comentário', function () {
    $law = publicLaw();
    [, $question] = publicQuestions($law);
    $user = User::factory()->create();

    $this->actingAs($user)->get("/leis/constituicao-federal-de-1988/artigo/1?questao={$question->uuid}&resposta=errado")->assertOk()
        ->assertSee('Não foi dessa vez')
        ->assertSee('Gabarito: Certo')
        ->assertSee('COMENTÁRIO DO GABARITO')
        ->assertDontSee('Crie sua conta para ver o resultado');

    $this->actingAs($user)->get("/leis/constituicao-federal-de-1988/artigo/1?questao={$question->uuid}&resposta=certo")
        ->assertSee('Você acertou!');

    // Resposta que não é uma das opções, ou questão de outra página, não corrige nada
    $this->actingAs($user)->get("/leis/constituicao-federal-de-1988/artigo/1?questao={$question->uuid}&resposta=Z")
        ->assertDontSee('COMENTÁRIO DO GABARITO');
});

test('entrar pelo convite da questão volta à questão, com a resposta marcada', function () {
    $law = publicLaw();
    [, $question] = publicQuestions($law);
    $user = User::factory()->create(['password' => bcrypt('senha-secreta')]);
    $back = "/leis/constituicao-federal-de-1988/artigo/1?questao={$question->uuid}&resposta=certo#questao-{$question->uuid}";

    $this->get(route('login', ['voltar' => $back]))->assertOk();
    $this->post(route('login'), ['email' => $user->email, 'password' => 'senha-secreta'])->assertRedirect($back);
});

test('cada questão tem página própria, com o artigo, a aula e as outras do artigo', function () {
    $law = publicLaw();
    [, $question, $other] = publicQuestions($law);
    $slug = PublicQuestionService::slug($question->statement, $question->uuid);
    $url = route('public.question', ['law' => 'constituicao-federal-de-1988', 'slug' => $slug]);

    expect($slug)->toBe('a-soberania-e-fundamento-da-republica-'.substr($question->uuid, 0, 8));

    $this->get($url)->assertOk()->assertViewIs('public.questions.show')
        ->assertSee('Questão sobre o Art. 1º')
        ->assertSee('A soberania é fundamento da República.')
        ->assertSee('Ler o Art. 1º da Constituição Federal de 1988')
        ->assertSee(route('public.study', ['law' => 'constituicao-federal-de-1988', 'slug' => 'fundamentos-da-republica']), false)
        ->assertSee('"@type":"Question"', false)
        ->assertDontSee('COMENTÁRIO DO GABARITO');

    // O "Verificar" funciona igual na página da questão
    $this->actingAs(User::factory()->create())->get($url."?questao={$question->uuid}&resposta=certo")
        ->assertSee('Você acertou!')->assertSee('COMENTÁRIO DO GABARITO');

    // Questão sem artigo do trecho também tem página
    $this->get(route('public.question', ['law' => 'constituicao-federal-de-1988', 'slug' => PublicQuestionService::slug($other->statement, $other->uuid)]))
        ->assertOk()->assertSee('Sobre os Poderes da União');
});

test('o endereço velho da questão redireciona, e o desconhecido dá 404', function () {
    $law = publicLaw();
    [, $question] = publicQuestions($law);
    $right = route('public.question', ['law' => 'constituicao-federal-de-1988', 'slug' => PublicQuestionService::slug($question->statement, $question->uuid)]);

    $this->get('/questoes/constituicao-federal-de-1988/enunciado-antigo-'.substr($question->uuid, 0, 8))->assertRedirect($right)->assertStatus(301);
    $this->get('/questoes/constituicao-federal-de-1988/nada-00000000')->assertNotFound();
    $this->get('/questoes/codigo-penal/a-soberania-'.substr($question->uuid, 0, 8))->assertNotFound();
});

test('/questoes lista as leis, a lei lista as questões, e as páginas levam a cada uma', function () {
    $law = publicLaw();
    [, $question] = publicQuestions($law);
    $page = route('public.question', ['law' => 'constituicao-federal-de-1988', 'slug' => PublicQuestionService::slug($question->statement, $question->uuid)]);

    $this->get('/questoes')->assertOk()->assertSee('Constituição Federal de 1988')->assertSee('2 questões');
    $this->get('/questoes/constituicao-federal-de-1988')->assertOk()->assertSee($page, false);
    $this->get('/questoes/constituicao-federal-de-1988?pagina=1')->assertRedirect('/questoes/constituicao-federal-de-1988');
    $this->get('/leis/constituicao-federal-de-1988/artigo/1')->assertSee($page, false)
        ->assertSee(route('public.questions.law', ['law' => 'constituicao-federal-de-1988']), false);

    $this->get('/sitemap.xml')->assertSee(route('sitemap.questions'), false);
    $this->get('/sitemap-questions.xml')->assertOk()->assertSee($page, false);
});

test('as páginas públicas mostram os assuntos do sumário, só das disciplinas visíveis', function () {
    $law = publicLaw();
    [$aula, $about] = publicQuestions($law);
    $ficha = publicFichamento($law, array_slice(publicBlocks($law), 0, 2));
    $service = app(App\Services\OutlineService::class);
    $visible = $service->saveDiscipline('Direito Constitucional', null, null, $service->cleanTree([
        ['number' => '3', 'title' => 'Princípios Fundamentais', 'children' => [['number' => '3.1', 'title' => 'Fundamentos da República']]],
    ]))['discipline'];
    $hidden = $service->saveDiscipline('Direito Penal', null, null, $service->cleanTree([['number' => '1', 'title' => 'Assunto escondido']]))['discipline'];
    $visible->update(['is_visible' => true]);
    $topic = App\Models\OutlineTopic::where('title', 'Fundamentos da República')->value('id');
    $secret = App\Models\OutlineTopic::where('title', 'Assunto escondido')->value('id');

    $caput = publicBlocks($law)[0];
    foreach ([['article', $caput], ['question', $about->id], ['aula', $aula->id], ['fichamento', $ficha->id]] as [$type, $id]) {
        foreach ([$topic, $secret] as $topicId) {
            App\Models\OutlineItem::create(['outline_topic_id' => $topicId, 'legislation_id' => $law->id, 'item_type' => $type, 'item_id' => $id]);
        }
    }

    $pages = [
        '/leis/constituicao-federal-de-1988/artigo/1',
        '/leis/constituicao-federal-de-1988/artigo/1/inciso-i',
        route('public.study', ['law' => 'constituicao-federal-de-1988', 'slug' => 'fundamentos-da-republica']),
        route('public.study', ['law' => 'constituicao-federal-de-1988', 'slug' => $ficha->fresh()->slug]),
        route('public.question', ['law' => 'constituicao-federal-de-1988', 'slug' => App\Services\PublicQuestionService::slug($about->statement, $about->uuid)]),
    ];
    foreach ($pages as $page) {
        $this->get($page)->assertOk()
            ->assertSeeInOrder(['aria-label="Assunto"', '>Direito Constitucional</li>', '>Princípios Fundamentais</li>', '>Fundamentos da República</li>'], false)
            ->assertDontSee('Assunto escondido')
            ->assertDontSee('3.1 Fundamentos');
    }

    // Com a disciplina oculta, nada aparece
    $visible->update(['is_visible' => false]);
    $this->get($pages[0])->assertOk()->assertDontSee('aria-label="Assunto"', false);
});
