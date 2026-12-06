# Fichamento na bolinha paralela da etapa

Plano de 02/12/2026, que substitui o de 01/12 (o fichamento dentro da fase de lei seca).

**Implementado em 02/12** (ainda sem commit nem deploy): o banco, o verificador em PHP, a bolinha
no mapa da web e do app, a tela do fichamento nos dois, o XP, a energia com o limite de 5 por dia,
as rotas do agente e a skill 4.0.0. Falta: gerar o conteúdo com a skill, a tela do admin para os
fichamentos e apagar a prévia. O resumo técnico está no `CLAUDE.md`, seção "Fichamento".

O conceito jogável continua em `/play/previa/fichamento`, só para administradores, e não grava
nada:

- `PreviewFichamentoMap.vue`: o mapa de verdade da pessoa, com fases a mais simuladas e a
  bolinha.
- `PreviewFichamentoPhase.vue`: a fase fictícia de lei seca (`/fase`) e o fichamento
  (`/fichar`).
- `components/summary-concept/`: o conteúdo de exemplo, o verificador e o que a prévia guarda
  no navegador.

## O que foi decidido (Ramon)

- **Nomes dos tipos de fase:**
    - Lei seca: as 4 fases de lacunas do quadrado.
    - Aula: o atual "desafio do quadrado", com resumo e 6 questões.
    - Fichamento.
    - Dia da prova.
- **O fichamento fica numa bolinha na paralela de cada etapa (02/12).** É uma só por etapa,
  ao lado do segundo quadrado, porque a paralela do último quadrado é do Dia da prova. Não tem
  caminho até ela, porque serve a todos os quadrados em volta.
    - A fase de lei seca volta a ser como hoje: termina no 10º bloco.
    - Foram testadas e recusadas o fichamento dentro da fase e a bola no caminho entre os
      quadrados como barreira.
- **Cada fase de lei seca concluída libera um fichamento na bolinha da etapa dela.** Cada
  fichamento tem o resumo curto daquela fase (os 10 blocos) e 2 anotações. Uma etapa tem 4
  quadrados de 4 fases, então a bolinha junta no máximo 16 fichamentos.
- **Como a bolinha aparece:**
    - Cinza enquanto nenhuma fase da etapa foi concluída, como o Dia da prova bloqueado.
    - Amarela com um fichamento liberado.
    - Com dois ou mais liberados, ganha o anel de progresso ("feitos/liberados"), como o dos
      quadrados.
    - Verde, com o check, quando todos os fichamentos da etapa estão feitos.
- **Anotação:** continua a frase "Sobre o conteúdo, eu aprendi que" (a segunda é "eu também
  aprendi que").
    - É escrita numa folha pautada de 5 linhas, sem caixa de texto.
    - O mínimo é de 10 palavras (era 12, desceu a 6 e subiu a 10 em 02/12), mostrado na tela, e o
      máximo é o fim da folha.
    - É conferida pelo verificador, sem IA.
- **O fichamento grava só no fim:** o resumo lido e as 2 anotações vão juntos, depois da
  segunda anotação. Quem sai no meio recomeça aquele fichamento. A fase de lei seca já grava
  só no fim hoje, e isso não muda.
- **A mesma skill gera a Aula e os fichamentos do quadrado.**
- **XP:** a leitura do resumo vale mais; a anotação vale pouco.
- **Energia (02/12):** o fichamento custa 3 de energia (1 pelo resumo e 1 por anotação) e rende
  +5 na primeira conclusão, para incentivar a fazer a bolinha. Fica +2 por fichamento.
  Substitui o bônus por combo no fim da fase de lei seca, que saiu.
- **Quem já passou** encontra os fichamentos das fases que já fez nas bolinhas das etapas, e
  ganha o XP ao fazê-los.

## Como funciona para o aluno

1. A pessoa joga as fases de lei seca como hoje. Ao concluir uma pela primeira vez, a bolinha
   da etapa ganha um fichamento. O fim da fase pode avisar "Fichamento liberado", uma linha a
   mais na tela de resultado.
2. Ao tocar na bolinha, abre um cartão, como o do Dia da prova, com:
    - quantos fichamentos estão liberados;
    - quantos estão feitos nesta etapa;
    - o botão "Fazer o fichamento".
3. O botão abre o fichamento mais antigo por fazer, na ordem da trilha: quadrado 1, fase 1;
   depois quadrado 1, fase 2; e assim por diante. O topo da tela diz de qual fase ele é.
4. O fichamento tem 3 passos, contados na barra do topo:
    - o resumo curto na leitura guiada, com "Concluir" só depois da leitura;
    - a anotação 1;
    - a anotação 2.
5. No fim aparece "Fichamento feito!", com as 2 anotações e o XP, e a pessoa volta ao mapa. A
   bolinha passa de, por exemplo, "1/16" para "2/16".

**A bolinha não trava nada (decidido em 02/12).** Ela fica fora do avanço da trilha. A pessoa
pode seguir para o próximo quadrado e deixar fichamentos acumulados, e nem o Dia da prova
depende deles. A pilha na bolinha é o que lembra que há o que fichar.

**Custa 3 de energia e rende +5.** São 3 passos (o resumo e 2 anotações), 1 de energia cada, e
o +5 vem na conclusão: fica +2 por fichamento. Cada fase libera um só, e o +5 vem só na
primeira conclusão, então não há como repetir o fichamento para ganhar energia ou XP (ver
"Energia").

## Fase sem fichamento publicado (o "ponto 2")

O resumo curto de cada fase é escrito pelo agente, quadrado a quadrado. São cerca de 1.890
fases nas 15 leis, então durante meses haverá fases com resumo publicado e fases sem.

- **Fase com resumo publicado:** ao ser concluída, libera o fichamento dela na bolinha.
- **Fase ainda sem resumo:** não libera nada; ela termina como hoje e a bolinha não conta essa
  fase. Quando o resumo for publicado, o fichamento aparece na bolinha para quem já tinha
  concluído a fase.

O total da bolinha ("de 16") é o número de fases da etapa que têm fichamento publicado. Uma
etapa sem nenhum resumo publicado não mostra a bolinha.

## Conteúdo

### Modelo de dados

A tabela nova `phase_fichamentos` segue o molde de `study_materials`. Colunas:

- `uuid` e `legislation_id`;
- `study_material_id`: a Aula do mesmo quadrado, ou nulo se o quadrado não tem Aula;
- `first_block_id`, `last_block_id`, `block_ids` e `content_hash`;
- `title` e `summary` (markdown);
- `status` (`draft`, `published` ou `skipped`) e `skip_reason`;
- `generated_by_model`, `skill_version` e `published_at`.

Como funciona:

- **Um fichamento por fase.** Cada um cobre os 10 blocos da fase (`BETA_BLOCKS_PER_PHASE`),
  contados do início da lei, do mesmo jeito que o mapa corta. A fase acha o seu pelo
  `last_block_id`, que cai dentro dos blocos dela.
- **`content_hash`:** funciona como o do material. Se o texto de um bloco muda ou um bloco
  some, o fichamento fica desatualizado, sai da bolinha e espera o admin conferir. O cuidado é
  o mesmo da Aula: inserir ou remover um bloco no meio da lei desloca as fases seguintes.
- **Resumo:** é renderizado por `StudyMaterialService::renderSummary`, o mesmo HTML seguro. Na
  API, vai também em `summary_blocks`, para a leitura guiada do app.

As respostas dos alunos ficam em `user_fichamentos`, com uma linha por aluno e fichamento:

- `user_id` e `phase_fichamento_id`;
- `note_1` e `note_2`;
- `completed_at`.

**Quem conta como liberado:** o fichamento está liberado para a pessoa se a fase dele está
concluída para ela, contando por `user_segment_progress`, como o mapa já conta. Não é preciso
gravar a liberação. O que se grava é só o fichamento feito.

### No mapa (`mapPayload`)

Cada etapa ganha `fichamento: { released, done, total, next }`, ou `null` se não tem nenhum
publicado. `next` é o uuid do mais antigo liberado e por fazer, para o botão. A conta usa os
blocos que o mapa já carrega, com uma consulta a mais (os fichamentos feitos da pessoa nas
etapas do trecho).

### A skill (`gerar-material-estudo`)

- `/next` continua devolvendo o quadrado (40 blocos). Na mesma chamada, o agente passa a
  escrever a Aula (resumo e até 6 questões, como hoje) e **os 4 fichamentos**, um por fase de
  10 blocos: `fichamentos: [{ first_block_id, last_block_id, title, summary }]`. O servidor
  confere que cada um é exatamente uma fase do quadrado.
- **Resumo do fichamento:** de 700 a 900 palavras desde 06/12/2026 (era de 80 a 120 até 02/12 e de 200 a 300 até 06/12; os dois ficaram curtos e pouco didáticos). O formato atual está na skill: uma aula voltada para a prova, com um caso depois de cada tema, a armadilha da banca e uma lista "Para revisar" no fim (comparação dos estilos em `docs/planos/fichamento-estilos.html`). O formato de 02/12 a 06/12 era o da Aula em miniatura (o conceito, por que existe e
  dois casos no fim), e acabava recontando a lei em frases curtas.

- O agente pode pular uma fase inteira vetada ou revogada (`skipped`, com o motivo), como já
  faz com o quadrado. Fase pulada não entra na bolinha.
- Atualizar a skill, a cópia em `.agents/skills/`, o número de versão e a página de
  instalação.

### As Aulas que já foram geradas (123 publicadas)

Não refazer. Elas já têm progresso de alunos e XP dado, e as questões delas alimentam o Dia da
prova. Refazer apagaria isso. Em vez disso:

- Um modo da skill só para completar: `GET /next-fichamentos` devolve um quadrado que já tem
  Aula publicada e ainda não tem os 4 fichamentos. Vêm junto os blocos e o resumo da Aula, como
  referência, para os resumos curtos não contradizerem a Aula, sem copiá-la.
- O agente grava só os fichamentos (`POST /{uuid da Aula}/fichamentos`). A Aula, as questões e
  o progresso dos alunos não são tocados.
- São 123 x 4, cerca de 490 fichamentos. Dá para rodar em lotes, como foi feito com as Aulas.

### Ordem de geração

1. Primeiro, as fases que os alunos ativos já fizeram ou vão fazer logo: a etapa de cada aluno
   ativo nos últimos 30 dias (107 no banco local). Como a bolinha também mostra as fases já
   feitas, aqui vale gerar para trás, não só à frente.
2. Depois, os quadrados que já têm Aula.
3. Por último, o resto das leis.

O `/next` pode ordenar por essa demanda em vez de seguir a lei do começo ao fim.

## Verificador da anotação no servidor

O `writing-check.ts` vira também uma classe PHP, com as mesmas regras e os mesmos números:
mínimo de 10 palavras, máximo em letras, pares de letras do português, digitação aleatória,
repetição, palavras de ligação e verbo. A tela confere antes, para responder na hora. O
servidor confere de novo ao gravar, porque é ele quem grava. Um teste roda as mesmas frases
nas duas versões e exige o mesmo resultado.

## XP

| O quê                           | XP                                           | Quando                           |
| ------------------------------- | -------------------------------------------- | -------------------------------- |
| Blocos da fase de lei seca      | como hoje: por bloco, `max(10, lacunas x 5)` | primeira conclusão do bloco      |
| Leitura do resumo do fichamento | 20                                           | primeira conclusão do fichamento |
| Cada anotação                   | 5 (10 as duas)                               | primeira conclusão do fichamento |

São 30 por fichamento, e até 480 numa etapa inteira. A origem nova em `xp_transactions` é
`fichamento`, com o `legislation_id`, para contar nas estrelas da disciplina. Os números ficam
em constantes, para ajustar depois.

## Energia: o fichamento custa 3 e rende +5

Decidido em 02/12, no lugar do bônus por combo na fase de lei seca, que saiu do plano. O
prêmio fica no fichamento para incentivar a fazer a bolinha.

- **Custo:** 3 de energia, 1 por passo (o resumo, a anotação 1 e a anotação 2). Abrir pede ao
  menos 3; sem isso, o botão da bolinha leva à tela sem energia, como a fase.
- **Prêmio:** ao concluir um fichamento pela primeira vez, quem não assina recebe **+5 de
  energia**, além do XP. Saldo: +2 por fichamento.
- **Quando é cobrado:** a bateria do topo desce 1 a cada passo, para a pessoa ver o custo, mas
  o servidor cobra os 3 e paga os 5 juntos, na gravação do fim. Como o fichamento só é
  guardado no fim, quem sai no meio não perde energia (e também não leva nada).

- **A fase de lei seca não muda:** o combo dela continua como hoje (+1 a cada 3 acertos
  seguidos), sem bônus no fim.
- **Limite:** a barra normal (25). Não entra na supercarga, que é só do Dia da prova. Com a
  barra cheia, o fichamento ainda dá o XP, e a energia que passaria do limite se perde.
- **Só uma vez:** cada fase libera um fichamento, e ele rende energia só na primeira
  conclusão.
- **Quem assina** tem energia infinita: não gasta os 3 nem ganha os 5.
- **Registro:** duas linhas em `energy_transactions` (`fichamento.cost` e
  `fichamento.reward`), para acompanhar.
- **Tela:** a bateria aparece no topo do fichamento. O +5 aparece só na comemoração do fim
  (`PhaseCompleteScene`), numa coluna "Energia" ao lado de "Anotações" e "XP recebido"; a
  barra de "Fichamento feito!" não fala de energia. O fichamento não tem a coluna de precisão,
  porque não tem acerto e erro. Quem assina não vê a coluna de energia.

**Impacto nos números, para decidir de olhos abertos.** Acertando tudo, uma fase custa 7
(-10 dos blocos, +3 dos combos).

- **Hoje:** a barra cheia rende 2 fases (25, 18, 11), e a terceira não abre, porque precisa
  de 12.
- **Com o fichamento depois de cada fase:** a fase custa 7 e o fichamento rende +2 (-3 +5),
  então o par custa 5. A barra cheia rende 3 fases, cada uma com o seu fichamento: 25, fase,
  18, fichamento, 20, fase, 13, fichamento, 15, fase, 8, fichamento, 10, e a quarta fase não
  abre.

A regra de ouro continua valendo para quem joga em dia: mesmo acertando tudo e fazendo todos os
fichamentos, a energia acaba. Os dois testes da regra de ouro no `EnergyTest` precisam passar a
fazer o fichamento depois de cada fase.

**O ponto de atenção é a pilha de quem já passou.** Quem concluiu muitas fases antes do
lançamento recebe de uma vez dezenas de fichamentos, e cada um vale +2. Quem tem 100 deles
guarda o equivalente a 200 de energia, e o Plus perde parte do apelo. Para conter isso, a
sugestão é um limite por dia: o fichamento rende os 5 até 5 vezes no dia de Brasília (+10 de
saldo). Depois disso, custa os 3 e dá só o XP, como o anúncio para de render com o
`ad_daily`.

## Quem já passou

- O que foi concluído continua concluído. Ninguém é travado nem volta atrás.
- Quando o resumo de uma fase é publicado, quem já a concluiu encontra o fichamento dela na
  bolinha da etapa, com o XP inteiro (30). É isso que resolve "quem já passou pode revisar e
  ganhar mais XP", sem precisar refazer a fase.
- Quem está adiantado vai ver pilhas grandes nas etapas antigas (até 16 em cada). É de
  propósito: é o que fica para revisar.
- Para avisar essa gente, um aviso único no mapa resolve: "As fases agora têm fichamento: veja
  a bolinha ao lado de cada etapa". Fica em aberto.

## App (memorize-mobile)

- `mapPayload` (web e API `/trail`) ganha `fichamento` em cada etapa, como no mapa da web.
- Rotas novas, nos dois lados:

    - na web, `GET /play/fichamento/{uuid}` e `POST /play/fichamento/{uuid}`;
    - na API, `GET /api/v1/trail/fichamentos/{uuid}` e `POST /api/v1/trail/fichamentos/{uuid}`.

    O `GET` devolve o título, `summary_html`, `summary_blocks`, as frases de começo e o mínimo
    de palavras. O `POST` recebe `notes: [..]`, confere as anotações, grava e dá o XP. Recusa
    fichamento não liberado (409 `unavailable`) e anotação que não passa no verificador (422,
    com a mensagem).

- **Builds antigos** não conhecem a bolinha e simplesmente não a mostram. Nada quebra, e a
  fase de lei seca é a mesma.
- **No app novo:**
    - a bolinha no mapa, com o mesmo desenho;
    - a leitura guiada que já existe no desafio;
    - a folha pautada;
    - o fim do fichamento.

## Admin

- Na página de materiais, cada quadrado mostra a Aula e os 4 fichamentos, com publicar,
  despublicar, editar o resumo, "Revisei e confirmo" (desatualizado) e apagar.
- Contagem de fichamentos por lei (publicados, pulados, faltando), como já existe para as
  Aulas.
- As anotações dos alunos não aparecem no admin por padrão, porque são o caderno deles. Se for
  preciso olhá-las para calibrar o verificador, só em amostra e sem o nome.

## Ordem de implementação e lançamento

1. **Banco e regras:**
    - as tabelas;
    - o verificador em PHP, com o teste de paridade;
    - a conta da bolinha no `mapPayload`;
    - as rotas do fichamento e o XP;
    - a energia do fichamento (custa 3, rende +5), com o limite por dia e o `EnergyTest`
      atualizado.
2. **Skill:** a Aula e os 4 fichamentos no mesmo `/next`; o modo `/next-fichamentos` para as
   Aulas existentes; versão nova.
3. **Conteúdo:** rodar a skill na ordem de demanda (as etapas dos ativos, depois as Aulas
   existentes).
4. **Web, só administradores:** a bolinha no `BetaPlay/Map.vue` e a tela do fichamento, a
   partir do conceito da prévia. Fazer alguns fichamentos de cada lei.
5. **Web para todos.** A bolinha aparece nas etapas com fichamento publicado.
6. **App:** a API e um build novo.
7. **Limpeza:** atualizar o `CLAUDE.md` (seções de material de estudo e de energia) e apagar a
   prévia.

## O que acompanhar depois do lançamento

- **Uso:** quantos alunos ativos fazem ao menos um fichamento por semana.
- **Tamanho da pilha:** liberados e por fazer, por aluno. Isso diz se a bolinha, sem travar
  nada, é usada.
- **Abandono:** quantos abrem o fichamento e não chegam ao fim, e em que passo param (resumo,
  anotação 1 ou anotação 2).
- **Verificador:** anotações recusadas, por motivo, para ajustar o mínimo de 10 palavras.
- **Energia:** fases por dia por aluno, quanto da energia vem dos fichamentos e quantos batem
  no limite por dia.

## Em aberto

- **Valores de XP:** 20 pela leitura e 5 por anotação.
- **Limite por dia do +5:** 5 fichamentos (+10 de saldo), para a pilha de quem já passou não
  virar energia sem fim. Alternativa: só os fichamentos de fases concluídas depois do lançamento rendem
  energia (os antigos dão só XP).
- **Aviso único no mapa** para quem já passou.
