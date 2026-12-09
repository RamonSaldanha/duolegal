# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

Gamified law study application ("Memorize Direito") built with Laravel 12 and Vue 3. Law students memorize legal articles through Duolingo/Anki-style fill-in-the-blank exercises, progressing through phases with lives and XP.

## Development Commands

```bash
composer run dev          # Start all services (Laravel + queue + Vite) concurrently
php artisan migrate       # Run database migrations
php artisan migrate:fresh --seed  # Fresh migration with seeding
vendor/bin/pest           # Run Pest tests (preferred over php artisan test)
php artisan test --filter=testName  # Run specific test
vendor/bin/pint           # Run Laravel Pint (PHP CS Fixer)
npm run dev               # Start Vite dev server (HMR)
npm run build             # Build for production
npm run lint              # ESLint with auto-fix
npm run format            # Prettier formatting
```

## Architecture Overview

**Tech Stack:** Laravel 12 / PHP 8.2+, Vue 3 + TypeScript + Inertia.js, Tailwind CSS + shadcn-vue, SQLite (dev), Laravel Cashier (Stripe), Laravel Queue.

**No API pattern:** Inertia.js renders data directly from controllers — no separate REST API endpoints. All data flows through `Inertia::render()` responses and `router.post()` form submissions.

### Dual System Architecture

There are two coexisting game systems:

- **Legacy system** (`/legado` prefix, `routes/legado.php`): Original phase-based game using `PlayController` and `LearnController`. Most active users are here.
- **New system** (root routes, `routes/web.php`): Challenges, subscriptions, disciplines, and newer legislation editor/player features.

### Route Files

| File                  | Purpose                                                       |
| --------------------- | ------------------------------------------------------------- |
| `routes/web.php`      | Public pages, challenges, subscriptions, ranking, disciplines |
| `routes/legado.php`   | Legacy game: map, phase, review, progress, lives              |
| `routes/admin.php`    | Content management (behind AdminMiddleware)                   |
| `routes/settings.php` | User profile and password settings                            |
| `routes/auth.php`     | Authentication scaffolding (Breeze)                           |
| `routes/beta.php`     | Experimental features                                         |

### Core Game Logic — `PlayController.php`

This is the most complex file. The phase system is **fully stateless** — phases are recalculated from articles and constants on every request, never stored in the database.

**Phase generation constants:**

```php
const ARTICLES_PER_PHASE = 6;         // Articles per regular phase
const REVIEW_PHASE_INTERVAL = 3;      // Insert review phase every N regular phases
const PHASES_PER_MODULE_PER_LAW = 6;  // Max regular phases per law per module (intercalation control)
const PHASES_PER_JOURNEY = 24;        // UI pagination — phases per journey
```

**Critical pattern — double calculation:** The `map()` method and `findPhaseDetailsById()` both contain identical PASSO 1 (structure building) + PASSO 2 (progress calculation) logic. If you change phase generation in one place, you **must** update both. This duplication is intentional — `findPhaseDetailsById()` recalculates from scratch for individual phase/review routes without needing the full map context.

**Phase structure algorithm:**

1. **PASSO 1:** Build phase structure with law intercalation. Phases distribute across modules so users alternate between multiple laws rather than completing one law fully before starting another.
2. **PASSO 2:** Walk phases sequentially: calculate progress per phase, find the first incomplete unblocked phase (marked `is_current`), block all phases after it. Regular phases require all articles attempted; review phases require all in-scope articles ≥ 100%.

**Revoked article handling:** Articles containing only a header like "Art. 123." (no content, no gaps) auto-complete as 100%. This handles repealed Brazilian legal articles without requiring deletion. In the map (`/play`, the former beta trail) the same idea applies to blocks: `LegislationSegment::historicalLabel()` detects a block left with only its label ("IX-A -;", "Art. 194."), because the import strips the "(VETADO)"/"(Revogado)" text. The beta still plays it as a normal challenge (it must be verified to finish the phase), but gives no XP for it and shows a note explaining it was vetoed or revoked. The legacy map (`/legado/leis`) and the old app API are unchanged.

**Progress rules:**

- Pass threshold: ≥ 70% correct → `UserProgress.is_completed = true`, life preserved
- Fail: < 70% → decrement life (unless subscriber with infinite lives)
- XP awarded only on first pass (not retakes): `difficulty_level * 5` = 5–25 XP
- Review phases require 100% on all in-scope articles to advance

### Key Models

**User:** `hasLives()`, `hasInfiniteLives()` (active subscriber), `decrementLife()`, `incrementLife()` (max 5). XP stored as immutable `xp_transactions` records; the `xp` attribute sums them. `addXp($amount, $sourceType, $sourceId)` creates transactions.

**LawArticle:** `practice_content` uses `_____` placeholders for fill-in gaps. `article_reference` is a string (e.g., "45-A") always queried with `CAST(article_reference AS UNSIGNED) ASC` for proper numeric ordering — never sort articles alphabetically.

**UserProgress:** `updateProgress()` static method increments `attempts`, tracks `wrong_answers`, sets `is_completed` at ≥70%, increments `revisions` on subsequent passes of already-completed articles.

**Challenge:** `selected_articles` is a JSON array of article IDs. Participants tracked via pivot table with per-article scores. Separate from global `UserProgress` records.

**Legislation / LegislationSegment:** Newer model for full legislation text with "lacunas" (gaps). Editor and player components exist in `components/legislation-editor/` and `components/legislation-play/` but system is still in development.

### Conquistas: estrelas por disciplina

`DisciplineStarService` calcula de 0 a 5 estrelas a partir do XP em cada disciplina. O "Nível Global" continua em `XpService::calculateLevel`, sem limite.

- **Metas:** ficam fixas em `disciplines.star_thresholds` (`72,52 × √XP potencial`; 2, 3 e 4 estrelas valem 3%, 15% e 45% dessa meta). Cadastrar uma lei não as altera.
- **Estrela não se perde:** `user_discipline_stars` guarda o maior valor conquistado, e a tela mostra sempre o maior.
- **XP antigo:** a origem `migration` foi distribuída por área em `discipline_xp_credits`. O ranking e o XP do usuário não mudam.
- **App já instalado:** a API mantém `level`, `current_xp_in_level`, `xp_for_next_level` e `progress_percent`, porque builds antigas desenham o badge antigo com eles. Os campos novos (`stars`, `next_star_xp`, `badge_url`) são só acréscimos; não remova nem mude o formato dos antigos.
- **Conversão:** `php artisan disciplines:convert-to-stars` simula; `--force` grava; `--recalculate` recalcula metas fixadas sem tirar estrelas.
- **Artes:** `public/img/badges/{badge_key}-{estrelas}.png` (0 = bloqueado) são as originais. A URL leva `?v=` (`DisciplineStarService::ORIGINAL_BADGES_VERSION`); suba o número ao redesenhá-las, senão o app e o navegador mostram a imagem antiga do cache. Disciplina sem arte usa o `DisciplineBadge` antigo.
- **Estilo chapado:** desde 20/11/2026 a arte é chapada (sem sombra, brilho nem degradê) e usa a paleta do editor (`SHIELD_SWATCHES`). Badge gerado no admin antes disso (`Discipline::BADGE_STYLE_SINCE`) aparece na lista de disciplinas com o botão "Redesenhar no estilo novo", que desenha de novo no navegador e envia para `PUT /admin/disciplines/{uuid}/badge`.
- **Criar ou editar badge:** o formulário do admin (`StarBadgeEditor`) desenha os 6 PNGs no navegador com `resources/js/lib/badges/art.ts` e os envia. Eles ficam em `storage/app/private/discipline-badges/{uuid}`, são servidos por `/discipline-badges/{uuid}/{estrelas}` e têm prioridade sobre as originais. Ilustração nova exige mudar `art.ts` e `BADGE_ILLUSTRATIONS` em `Admin\DisciplineController`.

### Guia de componentes

`docs/design/componentes.html` é onde se decide como cada componente do site e do app deve ser (por enquanto botões e avisos). Cada componente tem a proposta em discussão e o inventário do que existe hoje, com o CSS real. Abra com a configuração `docs-design` do `.claude/launch.json` (`php -S 127.0.0.1:8090 -t docs/design`, depois `/componentes.html`). O arquivo também é publicado como o artefato "Componentes do Memorize" no claude.ai (https://claude.ai/artifact/EetaJVoZ2ySAeUGaoCz7uP): ao editá-lo, publique de novo nesse link (passe a URL como `url`) a versão sem `<!doctype>`, `<html>`, `<head>` e `<body>`.

A proposta de botões e avisos foi aplicada no site em 20/11/2026, no tom papel. O app ainda não.

- **Tom papel:** a escala `gray` do `tailwind.config.js` é a do papel (o 50 é o fundo, o 200 o contorno, o 900 o fundo escuro), e as variáveis do shadcn em `resources/css/app.css` têm o amarelo do logo como principal. Fundo de página é `bg-background`, não `bg-white`. Cores da família no Tailwind: `brand`, `danger`, `choice`, `ok`, `bad`, `paper` (nunca uma cor chamada `right`, que gera `text-right`).
- **Botão:** sempre `GameButton` (ou o `Button` do shadcn no admin), que usam as classes `.mz-*` de `app.css`. Onde um componente não cabe, use as classes direto: `mz-btn` + tamanho (`mz-xs` 32, `mz-sm` 40, `mz-md` 48, `mz-lg` 56) + variante. De ação, afundam: `main` (amarelo, um por tela), `second`, `danger`, `success` (só acerto) e `premium` (roxo, só Premium e Dia da prova). Calmos: `tonal`, `tonal-brand`, `tonal-danger`, `outline`, `dashed`, `ghost`. Link é `mz-mark` (marca-texto). Não escreva botão com borda, sombra ou cor próprias.
- **Escolha:** alternativa, opção, plano e item do avatar usam `ChoiceCard` ou a classe `mz-choice` com `is-selected` (azul), `is-right`, `is-wrong`, `is-dim` ou `is-premium`. Ícone sozinho é `IconButton`; filtro é `FilterChip`; alternador é `SegmentedControl`.
- **Aviso:** `Notice` (`tone` success, error, warning, info, offer; `short` para o erro de uma linha). A barra depois da resposta continua sendo o `ResultBar`.
- Só o que se aperta tem 3D (base embaixo e afundar ao toque). Aviso, cartão de informação, selo e painel ficam chapados.
- Animação em botão não usa `transform`, porque apaga o afundar. Use `scale` ou `translate`. Classes `.mz-*` não funcionam com `@apply` dentro do `<style>` de um `.vue`: ponha no template.

### Páginas públicas (landing, `/leis`, `/estudos`) em Blade

Desde 08/12/2026 a parte aberta ao Google é Blade puro, fora do Inertia: o HTML sai pronto do servidor, sem Node nem SSR, e a página carrega o `resources/css/public.css` e as fontes, sem Vue, Stripe ou AdSense. O texto vem do mapa (`legislations` publicadas e os blocos), não mais de `legal_references`/`law_articles`.

- **Inertia para Blade:** um `<Link>` ou o "Sair" do app que leva a uma página Blade receberia HTML comum, e o Inertia o mostraria num modal com a página dentro. O middleware `LeaveInertiaForBlade` (no grupo `web`) responde a esse pedido com `Inertia::location`, e o navegador carrega a página inteira. Não precisa trocar os links do Vue por `<a>`.
- **Onde:** `WelcomeController` (landing, quem entrou vai para o mapa), `PublicController` (leis, artigos, busca), `PublicStudyController` (estudos), `PublicLawService` (corte em artigos, cache), `PublicStudyService` (posts, corte da leitura) e as views em `resources/views/public/` com o layout `layouts/public.blade.php` (o `<head>` sai do `$meta`: título, descrição, canonical, prev/next, robots e o JSON-LD). Sitemaps em `SitemapController` (`sitemap-studies.xml` para os estudos).
- **Visual:** o da landing antiga (Vue), enxugado: Poppins nos títulos (`font-display`), Instrument Sans no texto e serifa só no texto da lei. As fontes vêm do bunny.net sem bloquear a página. O tema segue o do site (Aparência ou o do aparelho, por um script no `<head>`), então toda classe de cor leva a variante `dark:`. `public.css` importa o `app.css` (tom papel, família `mz-*`) e compila com `tailwind.public.config.js`, que só lê as views públicas: classe nova numa view pública entra sozinha; uma do Vue não chega lá.
- **Pouco JavaScript:** menu do celular e perguntas frequentes são `<details>`; o Meta Pixel carrega depois do `load`; na landing, só o anel da pesquisa (enche ao aparecer). As telas do jogo na landing (fase, trilha, leitura guiada, ranking) são HTML parado com um movimento leve em CSS, desligado com `prefers-reduced-motion`. Não ponha Vue nem script de terceiros nessas páginas.
- **Artigo:** começa em cada bloco `caput` e vai até o próximo, pela ordem de `char_start`. Não agrupe pelo `article_reference` dos blocos (perde o "-A" e há incisos com o artigo errado). O endereço é o número (`/leis/codigo-penal/artigo/121-a`); número repetido na mesma lei (o ADCT na CF) ganha `-2`. A lei tem 100 artigos por página (`?pagina=2`), mas quem lê não vê páginas: um script curto na própria view busca a seguinte quando a leitura chega perto do fim (rolagem contínua); as páginas ficam para o Google e para quem está sem JavaScript. A página da lei é o texto corrido, como no Planalto, sem cartão em volta: os títulos da lei e o rótulo de cada bloco ("Art. 5º", "I", "§ 1º", "a)") com o link para a página dele (`PublicLawService::lawText`). A importação deixa os títulos (Livro, Título, Capítulo...) grudados no fim do bloco anterior; `splitHeading` os separa. O artigo mostra o texto cru, sem jogo, e as aulas e fichamentos que tocam nele.
- **Bloco:** cada bloco do artigo tem página, do jeito que o jogo divide os desafios (`PublicLawService::dispositivos`, `/leis/codigo-penal/artigo/121/paragrafo-2-inciso-i`, `sitemap-dispositivos.xml`). O caput é a página do artigo. O nome sai das marcas que abrem as linhas do bloco, seguindo a ordem do texto (o inciso depois de um parágrafo é dele, a alínea é do inciso de cima): `incisos-i-a-iv`, `paragrafo-2-incisos-i-e-ii`, `paragrafo-unico`; bloco sem marca vira `trecho-N`. A página mostra em cima, apagado, o que o bloco completa (o caput e os dispositivos-pai). Endereço que deixou de existir (o texto mudou) redireciona para o artigo.
- **Slug da lei:** `legislations.slug`, criado no `creating` e fixo depois. As leis que já existiam no sistema antigo herdaram o slug de lá, então os endereços indexados não mudaram.
- **Endereços antigos:** `/leis/{slug}/artigo/art-5-igualdade` e os por uuid redirecionam (301) para o mesmo número no novo; lei que só existe no antigo (LGPD, Marco Civil) vai para `/leis`.
- **Estudos:** as Aulas (`study_materials`) e os fichamentos (`phase_fichamentos`) publicados, numa lei publicada e não desatualizados (o mesmo critério do mapa), viram posts em `/estudos/{lei}/{slug}`. O `slug` é único entre as duas tabelas (`PublicStudyService::uniqueSlug`), criado no `saving` a partir do título e fixo depois. Cada post lista os artigos dos blocos que cobre, com link para o artigo.
- **Questões:** as questões das aulas visíveis em `/estudos` aparecem no artigo (até 6), no bloco (até 3, as do artigo), na aula (as dela) e no fichamento (as dos artigos dele), por `PublicQuestionService` (`partials/questions.blade.php`). Cada questão vai para os artigos que a base legal cita (`articleKeys`: "CC, arts. 478 e 479", sem os números de parágrafo e de lei), se estiverem no trecho da aula. "Verificar" é um GET para a própria página (`?questao=uuid&resposta=B`, fora do Google): quem entrou vê o resultado e o comentário; quem não entrou recebe o convite para criar a conta, que volta a esse endereço já corrigido. O gabarito não sai na página antes disso.
- **Página de cada questão:** `/questoes` (as leis), `/questoes/{lei}` (30 por página, na ordem do primeiro artigo citado) e `/questoes/{lei}/{começo-do-enunciado}-{8 primeiros do uuid}` (`PublicQuestionController`, `sitemap-questions.xml`). O uuid acha a questão; se o enunciado mudar, o endereço velho redireciona (301). A página traz a questão, o artigo citado (fechado num `<details>`, para ler depois de responder), a aula de onde ela vem e as outras do mesmo artigo. O "Questão N" das listas dentro do artigo, do bloco e dos estudos leva a ela.
- **Limite de leitura:** quem não entrou recebe só os primeiros blocos do markdown até passar de 30% do texto (mínimo de 700 caracteres, sem terminar num título), com o convite para criar a conta; o resto não sai do servidor. Quem entrou lê tudo. O JSON-LD marca `isAccessibleForFree: false` quando cortou.
- **Voltar ao texto:** o convite leva `?voltar=/estudos/...#continuar` ao login e ao cadastro (`App\Support\AuthReturn`, guardado na sessão por 1 hora, só caminho do próprio site). Quem entra volta ao texto, já no ponto do corte (`#continuar`, que o texto inteiro traz). Quem cria a conta também volta ao texto, sem passar pelo onboarding: a sessão ganha `OnboardingController::PENDING`, e o onboarding abre quando a pessoa entra no mapa (`BetaPlayController::betaMap`). O "Entrar" do cabeçalho numa lei ou num estudo também volta à página; na landing, e no "Começar grátis", segue para o mapa e o onboarding.

### Perfil público

Cada linha do ranking abre o perfil: na web, `/perfil/{uuid}` (`PublicProfileController`); no app, `GET /api/v1/profiles/{uuid}`, que usa o mesmo `payload()`. O ranking da API traz o `uuid` de cada linha. As Configurações do app usam `GET /api/v1/settings`, `PUT /api/v1/settings/achievements` e `PUT /api/v1/settings/emails`; a descrição é salva por `PATCH /api/v1/profile` (`bio`).

- **Campos:** o controller escolhe um a um o que sai (primeiro e último nome, `publicAvatarConfig()`, `bio`, ofensiva atual e as conquistas com estrela, sem XP). Não mande o model inteiro para a tela.
- **Conquistas exibidas:** `users.hidden_achievements` guarda as disciplinas que a pessoa escondeu em Configurações, então uma conquista nova aparece sozinha. As escondidas não saem do servidor.
- **`uuid`, `bio` e `hidden_achievements`:** ficam em `$hidden` para não vazar em `GET /api/user` e no criador dos desafios. A URL usa `uuid` para ninguém listar os usuários percorrendo ids; não mude o `getRouteKeyName` do `User`, porque o admin usa o id.
- **Descrição:** até 160 caracteres, editada em Configurações e exibida como texto puro. O admin apaga na ficha do usuário.

### Material de estudo

Resumo em markdown + questões no estilo de banca, escritos por um agente de IA (Claude Code, Codex, OpenCode) na máquina do admin e gravados por rotas REST. O site não gera conteúdo. No mapa beta vira o desafio do quadrado (o último passo dele) e, ao fim de cada etapa, o Dia da prova.

- **Um material por quadrado:** cada linha de `study_materials` é um intervalo contínuo de blocos de uma lei (`first_block_id` a `last_block_id`), sempre do primeiro bloco pendente até o fim do quadrado do mapa beta (40 blocos; `StudyMaterialService::nextRange`). O agente não escolhe o corte: `/next` devolve o quadrado e o site recusa outro intervalo. `block_ids` são os blocos que o material cobre; o agente pode deixar alguns de fora ou pular o quadrado inteiro (`skipped`, com `skip_reason`). Até 6 questões. A posição é medida por `char_start`. As regras ficam em `StudyMaterialService` e valem igual para a API e para a edição no admin.
- **Por que o quadrado é fixo:** as fases são cortadas de 10 em 10 blocos desde o início da lei e a troca de lei acontece em múltiplos de 16 fases, então o quadrado N de uma lei é o mesmo para todo usuário. Inserir ou remover um bloco no meio da lei desloca os quadrados seguintes; o material continua no quadrado em que o último bloco dele cair.
- **Rascunho, publicado, pulado:** o agente grava como `published` (manda `"status": "draft"` só se o usuário pedir revisão antes); só `published` aparece no mapa, e o admin pode despublicar. Apagar um material ou um trecho pulado devolve os blocos a pendente.
- **Hash:** `content_hash` é o sha256 dos textos dos blocos cobertos. Se o texto muda ou um bloco some, o material fica "desatualizado": sai do mapa e não publica até o admin usar "Revisei e confirmo" ou apagar.
- **Rotas do agente:** `/api/v1/admin/study-materials` (`routes/api.php`), com `auth:sanctum` e o middleware `study-materials.agent`, que exige admin e a habilidade `study-materials` conferida na lista literal do token. Não troque por `tokenCan()`: o token do app (`mobile`) tem `*` e passaria. Os erros dessas rotas saem sempre em JSON (`bootstrap/app.php`) e são escritos para o agente se corrigir.
- **Reescrever sem apagar:** a Aula e o fichamento seguem o mesmo modelo desde 06/12/2026 (aula voltada para a prova: um caso depois de cada tema, a armadilha `**Na prova.**` e um `## Para revisar` no fim). Para trocar o texto de um já gravado, o agente usa `PUT /materials/{uuid}` (só título e resumo; questões, hash e progresso ficam) e `PUT /fichamentos/{uuid}`. Não apague para refazer: apagar leva junto (em cascata) o `user_study_materials` e o `user_fichamentos` de quem já fez, e o material novo, com outro id, faz o desafio e o fichamento valerem XP de novo.
- **Desafio do quadrado:** o quadrado que tem material publicado ganha um passo a mais (5 em vez de 4), feito em `BetaCheckpointController` (`/play/desafio/{uuid do último bloco do quadrado}`). Abre com as fases do quadrado feitas (e energia, se ainda está por fazer); cada questão nova gasta energia. Ele trava só a passagem para o quadrado seguinte: se a próxima fase a jogar é a primeira de um quadrado e o desafio do anterior está por fazer, o passo atual é o desafio (`BetaPlayController::trail`). Quem já passou adiante (material publicado depois) não é puxado de volta: o desafio fica aberto no quadrado concluído, com uma marca roxa. Quadrado sem material tem só as 4 fases. Material antigo que termina no mesmo quadrado de outro entra no mesmo desafio.
- **Progresso do desafio:** cada passo é gravado na hora: `summary` guarda o resumo lido e `answer` guarda cada resposta (vale a primeira dada a cada questão). Sair no meio não perde nada. Fica em `user_beta_checkpoints`, uma linha por quadrado (o último bloco dele): `done_material_ids` e `in_progress`. Material já concluído é revisão: só corrige, não grava nem dá XP.
- **XP do desafio:** `10 + 15 por acerto` (constantes em `BetaCheckpointController`), dado quando o material é concluído e só na primeira conclusão, origem `study_material` com o `legislation_id`.
- **Dia da prova:** fase paralela ao lado do último quadrado de cada etapa (`BetaExamController`, `/play/prova/{uuid do último bloco da etapa}`). Prova com tempo, só com as questões dos desafios dos quadrados da etapa, em ordem sorteada, sem resumo. Estados: `locked` (faltam fases ou desafios da etapa), `empty` (sem questões), `available`, `complete` (já entregou uma prova). Fica fora do avanço da trilha, não gasta energia e rende energia.
- **Tempo da prova:** 15 s por questão de certo/errado e 35 s por múltipla escolha, somados (constantes `EXAM_*` em `BetaPlayController`). Quem manda é o servidor: `user_beta_exams.deadline_at`; resposta fora do prazo (com 3 s de folga) não entra e a prova é entregue. O relógio da tela só mostra. Prova esquecida aberta é entregue quando a pessoa volta.
- **XP da prova:** soma dos acertos, 15 por acerto, origem `beta_exam`. A tela mostra o XP somado ao lado do relógio, mas ele só é creditado na entrega (última resposta, fim do tempo ou "Entregar a prova"). Errar não tira nada. Cada questão dá XP uma vez só, no primeiro acerto (`rewarded_question_ids`), então refazer rende só o que ainda não foi acertado.
- **Sem regra de assinante:** o desafio do quadrado e o Dia da prova são de qualquer usuário. O que será exclusivo do Premium ainda vai ser definido.
- **Gabarito:** nunca vai para o navegador antes da resposta; a correção é no servidor. Na prova, o comentário de cada questão só chega no resultado.
- **Sons:** `resources/js/lib/sounds.ts` gera os sons com a Web Audio API. `ResultBar` toca o de acerto sempre que aparece como acerto; o erro é silencioso.
- **Resumo:** guardado em markdown puro e convertido por `StudyMaterialService::renderSummary` (`Str::markdown`, HTML embutido removido, links inseguros bloqueados). A tela só usa `v-html` com esse HTML, pelo componente `StudySummary`.
- **Skill:** `.claude/skills/gerar-material-estudo/SKILL.md`, com cópia idêntica em `.agents/skills/` (um teste falha se divergirem). A página `/admin/study-materials/instalar` gera o token, monta o `.zip` a partir dessa pasta e traz os comandos por ferramenta. Mudou uma rota ou regra de validação: atualize a skill e o número de versão dela.

### Fichamento (a bolinha paralela da etapa)

Plano e decisões em `docs/planos/fichamento.md`. Cada fase de lei seca (10 blocos contados do início da lei) tem um fichamento: uma aula de 700 a 900 palavras (uns 4 minutos) escrita pelo agente e voltada para a prova, com um caso depois de cada tema, a armadilha da banca e um "Para revisar" no fim (até 06/12/2026 eram 200 a 300 palavras, curtas e pouco didáticas; os estilos comparados estão em `docs/planos/fichamento-estilos.html`). A fase concluída o libera numa bolinha ao lado do 2º quadrado da etapa (no 1º, se a etapa tem 2 quadrados), sem caminho; a etapa sem fichamento publicado não mostra a bolinha.

- **Onde:** `FichamentoService` (regras, bolinha, desatualizado, gravar), `FichamentoController` (`/play/fichamento/{uuid}`, tela `BetaPlay/Fichamento.vue`) e `Api\V1\TrailFichamentoController` (`/api/v1/trail/fichamentos/{uuid}`, com `summary_blocks`). Tabelas `phase_fichamentos` (um por fase, achado pelo primeiro e último bloco) e `user_fichamentos` (as 2 anotações). A bolinha sai em `mapPayload` como `sections.*.fichamento` (só para as etapas na tela, porque confere o texto dos blocos).
- **Não trava nada:** nem a trilha nem o Dia da prova. Não sugira travas.
- **Grava só no fim:** o resumo lido na leitura guiada e as 2 anotações ("Sobre o conteúdo, eu aprendi que", folha de 5 linhas, mínimo de 10 palavras) vão juntos. No celular, a tela encolhe para caber acima do teclado (`visualViewport`), e a folha rola para o meio. A primeira e única conclusão dá 30 XP (20 da leitura e 5 por anotação, origem `fichamento`) e a energia. Feito, não abre de novo.
- **Verificador:** `resources/js/lib/writing-check.ts` (a tela) e `App\Services\WritingCheck` (o servidor, que é quem grava) têm a mesma regra. `WritingCheckParityTest` roda as frases de `tests/fixtures/writing-check.json` (geradas pela versão JS com `node scripts/writing-check-fixture.mjs`) nas duas. Mudou uma, mude a outra e gere o arquivo de novo. O app tem uma cópia idêntica do `.ts`.
- **Energia:** custa 3 (1 por passo; a bateria desce na tela, mas o servidor cobra no fim, junto com o prêmio) e rende 5, só nos `fichamento.reward_daily` (5) primeiros do dia de Brasília; depois custa e dá só o XP. A tela do fim mostra a energia numa coluna no lugar da precisão. Com a barra cheia, quem acerta tudo e ficha cada fase joga 3 fases (o `FichamentoTest` confere).
- **Desatualizado:** se o texto de um bloco muda ou um bloco desloca a fase, o fichamento sai do mapa (o `content_hash` ou o corte deixam de bater).
- **Agente:** `GET /api/v1/admin/study-materials/fichamentos/next` (`block` para o quadrado de um bloco, `with_aula=1` para os quadrados que já têm Aula) e `POST .../fichamentos` (até 8 fases, ou `skip_reason`). Para reescrever: `GET .../fichamentos?legislation=` lista com o tamanho de cada um, `GET .../fichamentos/{uuid}` traz os blocos da fase e `PUT .../fichamentos/{uuid}` troca título e resumo, sem tirar de quem já o fez. A skill grava os 4 fichamentos depois de cada material.
- **Admin:** em Material de estudo, a aba Fichamentos (`Admin\FichamentoController`, `/admin/study-materials/fichamentos`) lista por lei, com quantos alunos fizeram cada um e o filtro "Modelo antigo (curto)", e abre a edição (título e resumo, com a prévia e os dispositivos da fase), publicar, despublicar, "Revisei e confirmo" e apagar. Editar não tira de quem já fez; apagar tira. A página "Instalar a skill" termina com os pedidos prontos ("Como usar").

### Sumário (os assuntos, no modelo do QConcursos)

O site tem **um sumário só**: uma árvore com a disciplina na raiz ("Direito Civil") e os assuntos e subassuntos numerados do QConcursos abaixo ("4. Contratos em Geral" › "4.6 Contrato Aleatório e Contrato Preliminar"). O agente da skill `gerar-material-estudo` (seção "Sumário") cadastra uma disciplina por vez, a partir do texto da página dela no QConcursos colado pelo usuário (o site do QConcursos bloqueia robôs), e classifica na árvore o que já existe de cada lei. Até 08/12/2026 o plano era um sumário por livro (OAB, ENAM); foi trocado por este, porque os assuntos se repetiam.

- **Onde:** `OutlineService` (validar e gravar a disciplina, o conteúdo de cada quadrado, classificar, os itens de cada assunto), `Api\V1\Admin\OutlineController` (rotas do agente em `/api/v1/admin/study-materials/outline`, mesmo middleware do material) e `Admin\OutlineController` (Material de estudo → aba Sumário, `/admin/study-materials/sumario`: a árvore fechada com as contagens, os itens de cada assunto; escolhida a disciplina, mostrar/ocultar e apagar). Tabelas `outline_topics` (árvore por `parent_id`, até 6 níveis; a raiz guarda `source` e `is_visible`) e `outline_items`.
- **Visível:** cada disciplina nasce com `is_visible = false`. Marcada como visível no admin, os assuntos dela aparecem nas páginas públicas (Blade): no artigo e nos blocos dele (os assuntos do caput), em cada questão (`PublicQuestionService::present`, também na página da questão) e na aula e no fichamento. É o partial `public/partials/topics.blade.php`, em forma de trilha, como um breadcrumb, da disciplina até o assunto (Direito Civil › Parte Geral › Aspectos Introdutórios), sem os números do sumário; vem de `OutlineService::publicTopics`/`articleTopics`. O site logado e o app não mostram os assuntos.
- **Nível de incidência:** `outline_topics.incidence_level` guarda quantas questões o **QConcursos** tem em cada assunto (e o total, na disciplina), copiado da página dele; o agente manda em `incidence`. Não é contagem das questões deste site (`study_questions`); por isso o nome não fala em "questions". O admin tem o ranking de assuntos e de subassuntos (`OutlineRanking.vue`, os mais específicos) com a fatia de cada um no total da disciplina. O número é o do dia do cadastro; mandar a disciplina de novo atualiza.
- **Mandar a disciplina de novo** (`PUT /outline/disciplines`, achada pelo título) atualiza a árvore sem perder a classificação: o assunto é achado pelo título debaixo do mesmo pai e mantém o id; o que não veio é apagado só se não tem itens (senão 422 e nada muda).
- **Itens:** artigo (o bloco `caput`, chave `article:{id}`), questão, Aula e fichamento (`question:`, `aula:`, `fichamento:` + uuid). Só os publicados entram. O agente classifica um quadrado (40 blocos) por vez e manda todos os itens dele, cada um com até 5 assuntos (os mais específicos, de qualquer disciplina) ou `[]`; o item com `outline_topic_id` nulo foi revisado e não cabe em nenhum. A Aula e as questões dela contam no quadrado do `last_block_id`; o fichamento, no do `first_block_id`. Apagar uma disciplina leva os assuntos e as ligações, não o conteúdo.
- **Dois jeitos de classificar:** o conteúdo novo é classificado na hora, porque a skill, depois de gravar o material e os fichamentos de um quadrado, pede esse quadrado com `GET /outline/next?block={last_block_id}` e o classifica (passo 10 do ciclo; só se a disciplina da lei está cadastrada). O que já existia, ou foi gravado sem a disciplina, é classificado num pedido à parte ("classifique o Código Civil no sumário"), em que `next` sem `block` devolve só os quadrados com item por classificar.
- **Próximo passo possível:** página por assunto (para o Google), reunindo o que foi classificado nele. Ainda não existe; por isso os assuntos nas páginas não são links.

### Mapa novo no app (API `/trail`)

No app novo (`memorize-mobile`), o mapa beta é o único mapa, jogado pelas rotas `/api/v1/trail` (`routes/api.php`): mapa, fase, `attempt`, `finish`, energia, desafio do quadrado e Dia da prova.

- **Mesma regra da web:** `Api\V1\TrailController`, `TrailChallengeController` e `TrailExamController` herdam os controllers do beta. Os dados saem de `mapPayload`, `phasePayload`, `checkpointPayload` e `examPayload`, que a web também usa; as rotas JSON (`betaAttempt`, `betaFinish`, `betaEnergyReward`, `summary`, `answer`, `start`, `finish`) são as mesmas. Mudou a regra no beta, vale para o app.
- **Quem vê:** todo aluno logado, pela API e pela web. Desde 22/11/2026 o mapa beta é o padrão da web, em `/play` (`play.map`; as outras rotas mantêm os nomes `beta.play.*`), e `/beta/play/*` redireciona para lá. O mapa anterior (por legislação, com vidas, `LegislationPlayController`) ficou em `/legado/leis`, fora do menu; a aba "Leis" (`/play/preferences`) continua. A prévia `/play/previa/fim` segue só para administradores.
- **Recusas em JSON:** onde a web redireciona, a API responde `403 no_energy` ou `409 unavailable`.
- **Resumo:** o desafio da API manda também `summary_blocks` (`StudyMaterialService::summaryBlocks`), o resumo em blocos tirado da mesma árvore do CommonMark, para o app desenhar e fazer a leitura guiada.
- **App antigo:** as rotas `/api/v1/play/*` continuam; quem tem build antiga segue no mapa atual.

### Plus, a barra do topo e o XP azul

O plano pago se chama **Plus** (antes Premium) nos textos da web, do app e dos e-mails; nomes de código (`isPremium`, `PremiumButton`, `premium-nomeado.gif`) e a coluna `is_premium` continuam como estavam. As escolhas estão em `docs/design/plus-barra-combo.html` (combo A3, barra B4, XP azul, Plus magenta).

- **Cores:** XP em azul (`--mz-xp`, `xp` no Tailwind; no app `colors.family.xp` e `xpInk`) e Plus em magenta (`--mz-plus`, `plus`; no app `colors.family.plus` e `plusInk`). O roxo `--mz-premium` segue nos botões do Premium antigo e do Dia da prova.
- **Barra do topo (B4, sem caixas):** energia, ofensiva, XP (raio e número em azul, `XpCounter`) e o Plus em magenta ("Seja Plus" ou o selo "Plus", leva a `/subscription`), espalhados de ponta a ponta. Na web o avatar fica (é o menu da conta); no app saiu, porque o Perfil já está na barra de baixo, e o Plus abre a assinatura no navegador (`useSubscriptionCheckout`).

### Telas de Premium e de fim de fase (o padrão do convite)

As telas que vendem ou comemoram seguem o convite Premium do fim de fase (`components/beta-preview/PremiumInviteScene.vue`): fundo sólido, uma ilustração em GIF numa moldura do mesmo tamanho, a frase com marca-texto e uma ação principal.
- **Peças:** `components/premium/HighlightMark.vue` (o traço de marca-texto), `PerkList.vue` (as vantagens em etiquetas, sem ícone nem descrição, entrando uma a uma) e `PremiumButton.vue` (o botão azul de assinar). Preço do anual e a lista de vantagens em `resources/js/lib/premium.ts`.
- **GIFs:** `premium-nomeado.gif` (pessoa sendo nomeada) em tudo que é do Premium (convite, `/subscription`); `presente.gif` (boneca recebendo o presente) na oferta de boas-vindas do onboarding; `vencedora.gif` no resultado; `sem-energia.gif` na tela sem energia.
- **Oferta da temporada:** `subscription.seasonal_offer` (Black Friday 2026: 30% em todos os planos, até 2/12) aplica o desconto sozinho em `/subscription` e mostra a faixa no mapa (`WelcomeOfferBanner`, prop `seasonalOffer`) para quem não assina, só na primeira cobrança (`SeasonalOfferService`, cupom criado no Stripe no primeiro uso). Ganha da oferta de boas-vindas quando é maior. As telas do jogo (`premium.ts`) seguem com o preço normal. O e-mail fica em `docs/black-friday-2026/`.
- **`/subscription`:** uma coluna só. GIF, "Seja Premium", as vantagens, os planos (`mz-choice`, o escolhido em azul, abre no anual ou no `?plan=`), o cartão do Stripe, o cupom fechado em "Tenho um cupom", o total e o botão azul. Quem já assina vê o mesmo desenho com o plano, a próxima cobrança e o cancelamento.
- **Fim de fase (`PhaseEnd.vue`):** resultado → (se a fase deu estrela) conquista → (quem não assina) convite → mapa, sempre com a passagem de marca-texto. A estrela não é mais sobreposição: `AchievementScene.vue` é uma tela própria. A fase e o desafio passam `level-up` para o `PhaseEnd`; o Dia da prova ainda usa o `LevelUpOverlay`.

### Energia (mapa novo)

O mapa (`/play` na web e o app, para todos) usa energia no lugar das vidas, no estilo do Duolingo. As vidas continuam no mapa anterior (`/legado/leis`) e nos builds velhos do app; as duas coisas são separadas (`users.lives` e `users.energy`).

- **Onde:** os números em `config/energy.php`, as regras em `EnergyService`, o livro em `energy_transactions` (gastos e ganhos, para ajustar os números; a recarga por tempo fica de fora). A fase ou o desafio em jogo fica em `users.energy_run` (sequência do combo e se a energia acabou no meio).
- **Regras:** barra de 25, +1 por hora até cheia (calculado na leitura a partir de `energy_updated_at`, sem cron). Fase nova abre com 12 (ou o custo de errar cada bloco uma vez, se tem poucos blocos); cada bloco verificado chama `attempt`: certo custa 1, errado 2, e 3 certos seguidos devolvem 1 (com a barra cheia, quem acerta tudo joga no máximo 2 fases: 25, 18, 11 e a 3ª não abre). Se a energia chega a 0 com bloco por fazer, a pessoa sai e o `finish` responde 409. Revisão: abre com 1, custa como a fase nova e não tem combo (revisar não recarrega); zerada no meio, a pessoa sai também. Desafio do quadrado: abre com 1, cada questão nova custa 1, 3 certas seguidas devolvem 2; refazer material já feito custa 1 por questão, sem combo. Dia da prova: a primeira vez é de graça, +1 por acerto novo (a mesma regra do XP), combo de 3 só na primeira entrega, nota de 80% na primeira entrega completa a barra, e pode levar até 50 (supercarga); refazer custa 5 ao começar (`exam.retake`, 403 `no_energy` sem ela) e não rende.
- **Regra de ouro: mesmo acertando tudo, a energia acaba.** Tudo o que se repete custa mais do que o combo devolve (`combo_gain` < `combo_every` x custo do acerto); só a primeira entrega do Dia da prova de cada etapa rende, uma vez. O `EnergyTest` joga tudo certo até zerar; ao mexer nos números, mantenha os dois testes dessa regra passando. Anúncio: +3, no máximo 3 por dia, o dia de Brasília (`betaEnergyReward`, `ad_daily`; pouco de propósito, para o anúncio não virar energia sem fim; depois do limite, 429 `ad_limit`). O nosso anúncio (o vídeo do Premium em `public/ads/memorize-premium.mp4`, feito a partir de `docs/anuncio-premium/`) e o do Google se revezam, começando pelo nosso (`adStatus` conta os anúncios já vistos). Os dois em tela cheia, sem botão de pegar o prêmio: a energia entra sozinha quando o vídeo acaba ou a contagem do Google (`ad_google_seconds`) zera, e só então aparecem o "Você ganhou" e o fechar (`components/beta-play/RewardedAd.vue`; no app, `RewardedAdOverlay`). Presente do e-mail: enche até 25. Assinante: infinita (nada gasta nem ganha); o combo dele vale XP no lugar da energia (`subscriber_combo_xp`, 5 por combo, origem `combo` em `xp_transactions`, `combo.xp` na resposta). Na fase, os combos ficam em `energy_run.combos` e são pagos no `finish`, só na primeira conclusão e no máximo um a cada 3 blocos da fase (sem isso, com energia infinita, abrir e largar a fase renderia XP sem fim); no desafio, saem na hora, porque cada questão só é respondida uma vez. O `finish` manda à parte quanto veio do combo (`combo_xp`), e o fim da fase e do desafio mostra "+15 XP dos combos, por ser Plus". A festa de quem assina é a tempestade azul: "+5 XP" no meio, que se parte em 5 faíscas que descem até o "+5 XP" da barra de resultado (`[data-combo-xp]`; no app, `ComboLine`) e o acendem. A fase não tem contador de XP, e não é para ter.
- **Telas:** `EnergyMeter.vue` (bateria com raio; o raio sozinho é o XP) no cabeçalho do site e nas telas de fase, desafio e prova; `BetaPlay/NoEnergy.vue` no desenho do convite Premium do fim de fase (o corredor cansado `sem-energia.gif`, a frase com marca-texto, a contagem do próximo +1, o anual com `PremiumYearly.vue`, o anúncio e "Esperar a recarga"). O preço do anual das telas do jogo fica em `resources/js/lib/premium.ts`. O combo da fase e do desafio vira a festa do raio (`components/beta-play/ComboBurst.vue`: a tela pisca, raios cruzam, "COMBO x3" salta e um raiozinho voa até o `[data-energy-meter]`; x6 laranja "Pegando fogo!", x9 "Imparável!"), e a energia do combo só entra quando o raio chega. No app, `EnergyPill`, `NoEnergyScreen` e `ComboBurst`.
- **Build antigo:** `/trail/fail` (e `out_of_lives: false`) só existe para os builds do app anteriores à energia.

### Shared Data via Middleware

`HandleInertiaRequests.php` injects into every Vue page via `usePage().props`:

- User object: `id`, `name`, `email`, `lives`, `xp`, `is_admin`, `has_infinite_lives` e `energy` (o cabeçalho mostra a energia no lugar das vidas)
- Flash messages: `success`, `error`, `info`
- Daily quote

### Frontend Pages

| Page        | Path                         | Purpose                                                                       |
| ----------- | ---------------------------- | ----------------------------------------------------------------------------- |
| Map         | `Legado/Play/Map.vue`        | Phase list with journey pagination, progress display, auto-scroll to current  |
| Phase       | `Legado/Play/Phase.vue`      | Fill-in-the-blank game loop with XP/life notifications                        |
| DebugPanel  | `Legado/Play/DebugPanel.vue` | Admin tool showing phase structure and progress details                       |
| Challenges  | `Challenges/`                | Create, browse, join custom article challenges                                |
| Disciplines | `Disciplines/Index.vue`      | Completion % by legal topic                                                   |

### Database Conventions

- Always filter with `.where('is_active', true)` on articles and legal references
- Always order articles with `CAST(article_reference AS UNSIGNED) ASC`
- UUIDs used in routes for security (no sequential guessing); slugs used for public SEO URLs
- Stripe subscription data managed entirely by Laravel Cashier; check `User::subscribed('default')` for active subscription
