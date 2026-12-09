---
name: gerar-material-estudo
description: Gera material de estudo (um resumo em markdown e até seis questões inéditas e difíceis no estilo Cebraspe, FGV, FCC ou Vunesp) para os dispositivos de uma lei do Memorize Direito, mais os fichamentos (a aula de cada fase, voltada para a prova), e grava no site pelas rotas REST do admin. Use quando o usuário pedir, por exemplo, "faça questões e resumos para a CF88", "gere material de estudo para o Código Penal", "continue o material da Constituição" ou "complete os fichamentos do Código Civil". Também mantém o sumário de assuntos do site (as disciplinas e os assuntos do QConcursos) e classifica nele os artigos, as questões, as Aulas e os fichamentos de uma lei: "cadastre Direito Civil no sumário", "classifique o Código Civil no sumário". Não use para criar ou editar lacunas, blocos ou o texto das leis.
---

# Gerar material de estudo

Versão da skill: **4.7.0** (envie este valor em `skill_version`).

Você vai ler os dispositivos de uma lei, um quadrado do mapa por vez (até 40 blocos), escrever
para cada quadrado um resumo e até seis questões, e gravar tudo no site. No jogo, o material é o
desafio que fecha o quadrado: o aluno memoriza os dispositivos nas fases de lacunas e depois lê o
resumo e responde as questões. Como ele já sabe a letra da lei, o resumo não a repete: explica a
teoria por trás dela e mostra a regra funcionando em casos. As mesmas questões voltam depois numa prova com tempo (o Dia da
prova). O que você grava entra **publicado** e aparece no mapa na hora, então cada material
precisa estar pronto para o aluno.
Se o usuário pedir para revisar antes de publicar, envie `"status": "draft"` em cada material. Você pode parar a qualquer momento: da próxima vez,
o site devolve o ponto em que você parou.

Cada quadrado tem também **4 fichamentos**, um por fase (10 blocos cada): uma aula de 700 a 900
palavras voltada para a prova, que o aluno lê depois de concluir a fase e sobre o qual escreve duas anotações com as
próprias palavras. Ficam numa bolinha ao lado do mapa. Escreva os 4 fichamentos logo depois de
gravar o material do quadrado (seção "Fichamentos").

A skill também mantém o **sumário** de assuntos do site (no modelo do QConcursos). O conteúdo novo
entra nele na hora: depois dos fichamentos, você classifica o quadrado que acabou de gravar (passo 10
do ciclo). O que já existia antes é classificado num pedido à parte: veja a seção "Sumário".

## Configuração

Leia duas variáveis de ambiente:

- `MEMORIZE_URL`: endereço do site, sem barra no fim (ex.: `https://memorizedireito.com.br`).
- `MEMORIZE_TOKEN`: token de acesso do administrador.

Se alguma faltar, pare e peça ao usuário para abrir, no site, **Admin → Material de estudo →
Instalar a skill** (`/admin/study-materials/instalar`), que gera o token e mostra como definir as
variáveis. **Nunca peça o token no chat** e nunca o escreva em arquivos, mensagens ou respostas.

Todas as rotas ficam em `$MEMORIZE_URL/api/v1/admin/study-materials` e exigem os cabeçalhos:

```
Authorization: Bearer $MEMORIZE_TOKEN
Accept: application/json
```

- `401`: token ausente ou inválido. `403`: o token não é de administrador ou não tem a habilidade
  `study-materials`. Nos dois casos, pare e mande o usuário à página de instalação.
- `422`: erro de validação. O corpo traz `message` e `errors` por campo, em português, dizendo o
  que era esperado. Corrija e reenvie; não desista no primeiro erro.
- `429`: muitas requisições. Espere um minuto e continue.

## Ciclo de trabalho

1. **Listar as leis:** `GET /legislations`.
2. **Identificar a lei pedida** pelo título ("CF88" é a Constituição Federal de 1988). Se houver
   mais de uma candidata, ou nenhuma, pergunte ao usuário qual é.
3. **Ver o andamento:** `GET /status?legislation={uuid}`. Guarde `questions_by_board` para
   equilibrar as bancas. Veja também o sumário: `GET /outline` lista as disciplinas cadastradas.
   Se alguma trata da lei (para o Código Civil, Direito Civil), leia a árvore dela com
   `GET /outline/disciplines/{id}` e guarde-a para o passo 10. Se nenhuma trata, pule o passo 10
   e diga ao usuário, no fim, que o conteúdo ficou sem assunto até a disciplina ser cadastrada.
4. **Buscar os próximos blocos:** `GET /next?legislation={uuid}`. Se vier `"complete": true`, a
   lei terminou: avise o usuário e pare.
5. **Ler o trecho inteiro** e decidir o que ele cobre (regras abaixo).
6. **Escolher os temas** do resumo (seção "Resumo"); se tiver ferramenta de pesquisa na web,
   conferir a jurisprudência desses temas. **Gerar** o resumo e as questões, ou
   decidir pular o trecho.
7. **Conferir** cada gabarito contra o texto recebido.
8. **Gravar:** `POST /` (material) ou `POST /skip` (trecho pulado).
9. **Fichamentos do quadrado:** `GET /fichamentos/next?legislation={uuid}&block={last_block_id}`
   devolve as fases do quadrado que ainda não têm fichamento. Escreva um para cada fase (seção
   "Fichamentos") e grave todos de uma vez com `POST /fichamentos`. Quadrado pulado também tem
   fases: pule-as em `POST /fichamentos` com `skip_reason`.
10. **Classificar o quadrado no sumário** (se a disciplina da lei está cadastrada):
   `GET /outline/next?legislation={uuid}&block={last_block_id}` devolve o quadrado que você acabou
   de gravar, com os artigos, a Aula, as questões e os fichamentos dele. Classifique todos os itens
   e grave com `POST /outline/classify`, pelas regras da seção "Classificar uma lei no sumário"
   (passo 4 dela). Você acabou de ler esses blocos e de escrever esse conteúdo: aproveite para
   escolher os assuntos mais específicos. Material gravado como rascunho (`"status": "draft"`) não
   vem para classificar; ele entra quando for publicado, num pedido de classificação à parte.
11. **Repetir** a partir do passo 4. Atualize de cabeça a contagem de bancas a cada material; a
   cada 10 materiais, chame `GET /status` de novo.

**Só os fichamentos.** Quando o usuário pedir para completar os fichamentos (por exemplo,
"complete os fichamentos da CF88"), ou quando a lei já tem material e faltam fichamentos
(`fichamentos.missing` em `GET /status`), não escreva material novo: repita
`GET /fichamentos/next?legislation={uuid}&with_aula=1`, que devolve o próximo quadrado que já tem
Aula (o material) e ainda tem fase sem fichamento, com o resumo da Aula em `aula.summary` como
referência. Quando vier `"complete": true`, chame sem `with_aula` para completar o resto da lei.
Não mexa na Aula, nas questões nem no progresso dos alunos: só os fichamentos são gravados.
Depois de gravar os fichamentos de cada quadrado, classifique-o no sumário como no passo 10
(com `&square=` e o `square` que `GET /fichamentos/next` devolveu), se a disciplina da lei está cadastrada.

**Reescrever fichamentos.** Quando o usuário pedir para reescrever, aumentar ou corrigir
fichamentos já gravados (por exemplo, os curtos demais, gravados antes da 4.3.0), liste-os com
`GET /fichamentos?legislation={uuid}`, que traz o `uuid`, as fases e o tamanho (`words`) de cada
um. Para cada fichamento a reescrever, `GET /fichamentos/{uuid}` devolve o resumo atual, os
blocos da fase e a Aula do quadrado (como referência, sem copiar). Escreva de novo seguindo a
seção "Fichamentos" e grave com `PUT /fichamentos/{uuid}` (título e resumo). Quem já fez o
fichamento continua com ele feito. Se `blocks` vier vazio, a fase mudou de lugar na lei: não
reescreva esse, e avise o usuário.

**Reescrever Aulas.** Quando o usuário pedir para reescrever as Aulas já gravadas no modelo
atual (por exemplo, as gravadas antes da 4.3.0), liste-as com `GET /materials?legislation={uuid}`,
que traz o `uuid`, o trecho e o tamanho (`words`) de cada uma. Para cada Aula a reescrever,
`GET /materials/{uuid}` devolve o resumo atual, os blocos que ela cobre e as questões do
material (só para ler: a Aula nova não pode contradizê-las). Escreva de novo seguindo a seção
"Resumo" e grave com `PUT /materials/{uuid}` (título e resumo). As questões, o desafio e o
progresso dos alunos ficam como estão. Nunca apague um material para refazê-lo: quem já o fez
perderia o desafio concluído e poderia ganhar o XP de novo. Se `material.stale` vier `true`, o
texto da lei mudou depois do material: reescreva mesmo assim, mas avise o usuário, porque as
questões precisam da revisão do admin. Quando o usuário pedir as duas coisas, reescreva a Aula
e os 4 fichamentos de cada quadrado juntos, quadrado por quadrado.

Trabalhe um trecho por vez: só busque o próximo depois que o atual foi gravado.

Ao parar, por qualquer motivo, informe: quantos materiais e quantos fichamentos foram gravados,
quantos trechos e fases foram pulados (com os motivos), quantos blocos ainda faltam
(`pending_blocks` da última resposta) e quantas fases ainda estão sem fichamento
(`fichamentos.missing`).

## O trecho é o quadrado

`GET /next` devolve o próximo quadrado do mapa: até 40 blocos pendentes em sequência. Cada bloco é
um dispositivo (ou um grupo pequeno deles) com `id`, `article_reference`, `structural_marker`,
`segment_type`, `heading_before` (título, capítulo ou seção que aparece logo antes dele, quando
houver) e `text`.

**Você não escolhe onde o trecho começa nem onde termina.** O trecho é exatamente o que veio: do
`first_block_id` ao `last_block_id` da resposta. O site recusa qualquer outro intervalo, porque
cada quadrado do mapa tem um único material. O corte segue o mapa, não o assunto, então o trecho
pode começar ou terminar no meio de um capítulo, ou até de um artigo longo.

- **Títulos, capítulos e seções** podem vir em `heading_before` ou, o que é mais comum, no fim
  do `text` do bloco anterior (o art. 5º termina com "TÍTULO II / Competência Tributária"). Um
  cabeçalho no fim de um bloco anuncia o assunto do bloco seguinte, não o daquele.
- **Trecho com mais de um assunto:** os temas do resumo saem dos vários assuntos, e
  as questões se distribuem entre eles.
- **Trecho que começa ou termina no meio de um artigo:** trate só dos blocos recebidos. Não
  adivinhe o texto que vem antes ou depois, e não faça questão sobre regra que depende de um
  dispositivo que não veio.
- **Deixe fora de `block_ids`** os blocos do trecho que não têm matéria: revogados, vetados,
  meramente remissivos ou o cabeçalho da lei (ementa e preâmbulo, que costumam ser o bloco 1). Eles continuam dentro do intervalo, só não são cobertos pelo material.
- **Pule o trecho** (`POST /skip`), com um motivo curto, só quando o quadrado inteiro não tiver
  matéria para questão: disposições transitórias já esgotadas, sequência de dispositivos
  revogados. O pulo também vai do `first_block_id` ao `last_block_id` recebidos.
- O último quadrado da lei pode ter poucos blocos; vale igual. O trecho também fica menor que o
  quadrado quando parte dele já tem material antigo.

`previous_material_title` é o título do material anterior: use-o para manter a continuidade e não
repetir o mesmo título.

## Resumo

Campo `summary`, em **markdown**: a **Aula** do quadrado, que o aluno lê antes das questões do
desafio. Segue o mesmo modelo dos fichamentos (seção "Fichamentos"), só que cobre o quadrado
inteiro: **de 1600 a 2200 palavras** para um quadrado cheio (40 blocos), cerca de 10 minutos de
leitura; trecho menor pede menos, na mesma proporção, com pelo menos 600. O limite do site é de
24000 caracteres. Sem HTML (o site remove). Até 06/12/2026 o alvo era de 1000 a 1600 palavras,
sem armadilhas nem revisão no fim.

### O que a Aula é

Quando chega à Aula, o aluno já memorizou a letra de cada dispositivo do quadrado nas fases de
lacunas e pode ter lido os fichamentos de cada fase. Agora ele quer **entender o conjunto e
acertar as questões**: o que é cada instituto, para que existe, como funciona, como as regras do
quadrado se ligam e onde a banca costuma tentar enganá-lo. É uma **aula escrita para ser lida**,
em texto corrido, como um bom professor preparando a turma para a prova. Não é ficha de revisão.

- **Não repita a lei.** Cite o dispositivo pelo número, entre parênteses, quando ajudar o aluno
  a se localizar, e siga para a explicação. Nada de listar incisos, transcrever ou parafrasear
  artigo por artigo. Teste de cada parágrafo: se ele pudesse ser trocado pelo texto do artigo
  sem perda, reescreva.
- **Todo termo técnico é explicado** na primeira vez em que aparece, em palavras comuns
  ("**condição suspensiva**: o negócio só passa a valer quando o fato acontece").
- **Não fale do quadrado nem do estudo.** Nada de "neste trecho estudamos os arts. 31 a 37",
  "vimos que", "a fase termina apresentando". A Aula é um texto sobre o **assunto**, com título
  e abertura próprios, como um capítulo de livro.
- **Não dê o mesmo peso a tudo.** Escolha os 3 a 6 temas que mais precisam de explicação (os
  que têm conceito, lógica, exceções, prazos ou institutos que se confundem) e dê a eles quase
  todo o espaço. O que é simples entra numa frase, dentro do tema a que pertence, ou fica de fora.
- **Ligue os temas.** Os fichamentos explicam fase por fase; a Aula mostra o desenho do
  quadrado: o que os institutos têm em comum, onde se separam, qual regra é a geral e qual é a
  exceção. Não é a soma dos fichamentos.

### A ordem dentro de cada tema

Cada tema tem um `##` com título que diz o assunto ("Preempção: a primeira chance de comprar de
volta") e segue a ordem de uma aula:

1. **O que é.** O conceito, em linguagem simples, como se o aluno nunca tivesse ouvido falar. A
   palavra comum vem antes do nome técnico. Nunca abra um tema com caso, tabela ou lista: o
   aluno precisa saber do que se trata antes de ver a regra funcionando.
2. **Por que existe.** Que problema a regra resolve, o que ela protege, que tensão equilibra. É
   o que faz o aluno lembrar da regra e resolver o caso que nunca viu.
3. **Como funciona.** As regras explicadas pela lógica delas, com as exceções e o que as
   justifica. Quando há regras que se confundem (dois prazos, duas consequências, dois
   institutos parecidos), diga com todas as letras qual é a diferença e de onde ela vem.
4. **O caso**, logo depois da explicação daquele tema, em citação (`> **Caso.** ...`): um
   personagem com nome, os números do caso (datas, valores, prazos contados), o desfecho e o
   motivo. Quando houver exceção, mude um fato do mesmo caso e mostre o que muda
   (`> **Se mudar um fato.** ...`). Um ou dois casos por tema; os casos não ficam todos no fim.
5. **A armadilha da prova**, num parágrafo que começa com `**Na prova.**`: a afirmação errada
   que a banca costuma fazer sobre aquele tema, entre aspas, e por que está errada. Uma por tema,
   nos temas que têm uma armadilha real; não invente pegadinha. Não use a afirmação de uma das
   questões deste material: a armadilha ensina o raciocínio, não entrega o gabarito.

### Perguntas que puxam o raciocínio

Use, com moderação, perguntas que o próprio texto responde logo em seguida, como faz o professor
em sala: "Mas por que a Constituição exige dois terços, e não maioria simples?", "E se o
Estado simplesmente se recusar a cumprir a decisão?". Elas abrem um parágrafo, despertam a
dúvida certa e preparam a explicação. Uma ou duas por tema, nunca uma lista de perguntas, e
nunca pergunta sem resposta.

### Doutrina

A explicação teórica é o centro do resumo: conceito, natureza, razão de ser e a diferença para o
instituto vizinho. Use só doutrina **pacífica**, a que qualquer manual traz. Fica fora:
história, direito comparado, corrente minoritária, classificação que nunca virou alternativa,
filosofia. Não cite nome de autor, salvo quando o próprio nome é cobrado ("escada ponteana"). Se
não tiver certeza de um conceito, deixe-o de fora.

O conceito pode depender de um dispositivo que está fora do trecho. Explique o conceito mesmo
assim, mas só escreva o número de um artigo que não veio nos blocos se o confirmou na fonte.

### Jurisprudência: só confirmada

Súmula, tese ou julgado **só entra se você tiver ferramenta de pesquisa na web e confirmar o
conteúdo e o número em fonte oficial** (site do tribunal, planalto.gov.br) nesta sessão. Faça
poucas buscas, dirigidas aos temas escolhidos. Entra no próprio tema, em texto corrido, no ponto
em que muda a leitura do dispositivo.

- Confirmou conteúdo e número: escreva em linguagem direta.
- Confirmou o conteúdo, mas não o número: descreva sem numerar ("o STF decidiu que...").
- Não confirmou, ou não tem ferramenta de pesquisa: **não escreva**. Nunca cite de memória.

Jurisprudência fica só no resumo. As questões continuam com gabarito sustentado pelo texto dos
blocos (ver "Regras de qualidade").

### Tabelas

Tabela entra **no meio da explicação**, quando o aluno já entendeu os elementos e ela organiza
uma comparação (dois ou três institutos lado a lado, os modos de uma mesma figura). Nunca na
abertura, nunca como lista de artigos, e no máximo duas por resumo. Células curtas, para caber
no celular. O raciocínio fica no texto, não na tabela.

### Estrutura da Aula

1. **Abertura** (sem subtítulo, um ou dois parágrafos): situa o assunto no direito, não no
   material, de preferência a partir de um problema concreto ("Imagine vender um bem de que você
   gosta e..."). Diga qual é o grande tema e por que ele importa. Nada de lista do que vem a
   seguir, nada de número de artigo, nada de tabela.
2. **Um `##` por tema**, na ordem acima: o que é, por que existe, como funciona, caso,
   armadilha.
3. **`## Para revisar`** no fim: uma frase que amarra os temas e aponta a confusão mais comum do
   assunto, e depois uma lista de 8 a 12 itens curtos, um por regra que cai em prova, no formato
   `- **Termo:** a regra.`. Não traz nada que não tenha sido explicado antes.

As questões não entram no `summary`; elas vêm depois, no campo próprio.

### Trecho-modelo

Um tema no padrão esperado (o trecho era o começo do Estatuto da Advocacia). Use para calibrar o
tom e a ordem, não para copiar frases. O fecho `## Para revisar` segue o exemplo da seção
"Fichamentos".

```markdown
## Nulidade: quando o ato do advogado não vale

Um ato **nulo** é um ato que o direito trata como se não produzisse efeito: a petição existe no
papel, mas o processo não pode se apoiar nela. O Estatuto usa essa consequência para proteger a
própria ideia de advocacia como atividade reservada. Se qualquer pessoa pudesse peticionar em
nome de outra, a exigência de inscrição na OAB seria só uma formalidade.

Por isso a regra básica é direta: o ato privativo de advogado praticado por quem não é inscrito
é nulo, e a nulidade não apaga as outras consequências (a pessoa ainda responde nas esferas
civil, penal e administrativa).

Mas e o advogado inscrito que, por algum motivo, não podia atuar naquele momento? O Estatuto
estende a nulidade a ele, e aqui entra uma distinção que organiza todo o tema: a diferença entre
**impedimento** e **incompatibilidade**. Impedimento é uma proibição **parcial**: o advogado
continua advogando, menos em certo campo (o servidor público, por exemplo, contra o ente que o
remunera). Incompatibilidade é uma proibição **total**: enquanto exerce certa função, a pessoa
não advoga em causa nenhuma. Suspensão e licença também afastam o advogado por inteiro.

A nulidade acompanha o tamanho da proibição. Por isso só o impedido tem a ressalva "no âmbito
do impedimento": fora daquele campo ele está plenamente habilitado, e não haveria razão para
anular o que fez.

> **Caso.** Bruno é analista da prefeitura de Aurora e advogado. No mesmo dia, assina uma ação de
> cobrança contra o Município de Aurora e uma ação de divórcio. Só a primeira é nula: o
> impedimento dele alcança apenas as causas contra o ente que o remunera.

> **Se mudar um fato.** Bruno toma posse como delegado de polícia e assina outro divórcio. Agora
> o ato é nulo, embora a causa seja igual à anterior, porque a função de delegado é incompatível
> com a advocacia e a proibição passou a ser total.

**Na prova.** "O ato praticado por advogado impedido é nulo" aparece como certo, sem ressalva.
Está incompleto: só é nulo o ato praticado **no âmbito do impedimento**. Fora dele, o advogado
impedido atua normalmente.
```

Repare na ordem: primeiro o conceito (o que é nulidade), depois a razão (proteger a atividade
reservada), depois a distinção que explica a regra, os casos e, por último, a armadilha.

## Fichamentos

O fichamento é a aula de **uma fase**: os 10 blocos entre o `first_block_id` e o
`last_block_id` que `GET /fichamentos/next` devolve para ela. O aluno acabou de preencher as
lacunas desses blocos, então já sabe a letra; o fichamento explica o que ela significa e o deixa
pronto para **acertar as questões** sobre ela. Depois de ler, ele continua a frase "Sobre o
conteúdo, eu aprendi que" com as próprias palavras, duas vezes; o texto tem de dar assunto para
essas duas anotações.

O defeito a evitar é o fichamento que só reconta a lei em frases curtas ("o prazo é de 180 dias;
sem prazo, caduca em três dias"): o aluno relê o que acabou de preencher e não entende nada a
mais. Se um parágrafo pudesse ser trocado pelos artigos sem perda, reescreva.

- **Tamanho:** de 700 a 900 palavras, cerca de 4 minutos de leitura (o site recusa menos de 450
  e mais de 1100). Fase com pouca matéria pede menos, sem descer de 450. Até 06/12/2026 o alvo
  era de 200 a 300, e o aluno achou curto e pouco didático.
- **Objetivo: resolver questão.** Escreva como um professor que prepara para a prova: claro,
  direto, explicando o que a banca cobra e por que a resposta é aquela. Nada de história do
  instituto, corrente minoritária ou citação de autor.
- **Todo termo técnico é explicado** na primeira vez em que aparece, em palavras comuns
  ("**caduca**, ou seja, se perde de vez"; "**tanto por tanto**: o mesmo preço e as mesmas
  condições"). Nunca use "condição suspensiva", "comodatário", "decadência", "solidariamente"
  e afins sem dizer o que significam.
- **Escolha de 2 a 4 temas** da fase e dê a eles o espaço. O que é simples entra numa frase,
  dentro do tema a que pertence, ou fica de fora. Bloco que só termina um assunto da fase
  anterior (o parágrafo único que sobrou do artigo de antes) não abre o texto: entra numa frase,
  no tema a que pertence, ou fica de fora.

**Estrutura** (markdown):

1. **Abertura** (sem subtítulo, um parágrafo): o problema que a fase resolve, em linguagem de
   gente ("Imagine vender um bem de que você gosta e..."), e o conceito central com o termo-chave
   em **negrito**.
2. **Um `##` por tema**, com título que diz o assunto ("Os dois prazos: o teto do contrato e o
   prazo da lei"). Dentro de cada tema, nesta ordem:
    - **a explicação:** o que é, por que existe e como funciona, pela lógica da regra. Quando
      a fase tem regras que se confundem (dois prazos, duas consequências, dois institutos
      parecidos), diga com todas as letras qual é a diferença e de onde ela vem. Pode citar o
      artigo entre parênteses, "(art. 516)", para o aluno se localizar;
    - **o caso**, logo depois da explicação daquele tema, em citação (`> **Caso.** Ramon …`):
      um personagem com nome, os números do caso (datas, valores, prazos contados) e o desfecho
      com o motivo. Um caso por tema; dois só quando a exceção muda o resultado
      (`> **Se mudar um fato.** …`). Os casos não ficam todos no fim;
    - **a armadilha da prova**, num parágrafo que começa com `**Na prova.**`: a afirmação errada
      que a banca costuma fazer sobre aquele tema, entre aspas, e por que está errada. Uma por
      tema, nos temas que têm uma armadilha real; não invente pegadinha.
3. **`## Para revisar`** no fim: lista de 5 a 8 itens curtos, um por regra que cai em prova,
   no formato `- **Termo:** a regra.`. É a única lista longa do texto e não traz nada que não
   tenha sido explicado antes.

- **Comparar com o vizinho:** para separar o instituto da fase de outro parecido (a retrovenda
  e a preempção; a preferência do condômino e a do contrato), pode citá-lo mesmo que esteja em
  outra fase da mesma lei, numa ou duas frases e com o número do artigo conferido nos blocos ou
  na fonte. Fora isso, fale só dos blocos da fase. Se `aula.summary` vier, use-o como referência
  para não contradizer a Aula, mas não copie trechos dele.
- **Com as suas palavras:** nunca copie a lei nem liste incisos. Sem tabela, sem título `#`
  (só `##`). Sem "—", "–" nem " - ".
- **Título** (`title`): curto, o assunto da fase ("Preempção: a primeira chance de comprar de
  volta").
- **Pule a fase** (`skip_reason`) só quando os 10 blocos não tiverem matéria: só revogados,
  vetados ou o cabeçalho da lei.

Trecho de `summary` no padrão esperado (um tema e o fecho do fichamento da preempção, arts. 513
a 521 do Código Civil; o texto inteiro tem a abertura, quatro temas e cerca de 900 palavras):

```markdown
## Os dois prazos: o teto do contrato e o prazo da lei

Aqui está a maior fonte de confusão, porque a lei fala em 180 dias e em três dias para a mesma coisa móvel. Os dois números medem o mesmo tempo: **quanto o antigo dono tem para responder depois de avisado da proposta**. A diferença está em quem fixa o prazo.

- O **contrato** pode fixá-lo, mas com teto: no máximo **180 dias** para coisa móvel e **dois anos** para imóvel (art. 513, parágrafo único).
- Se o contrato **não fixar nada**, vale o prazo da lei, bem mais curto: **três dias** para móvel e **sessenta dias** para imóvel, contados da notificação (art. 516).

Por que o prazo da lei é tão curto? Porque, enquanto o antigo dono pensa, o comprador está com um negócio parado e um interessado esperando. Quem quiser mais tempo deve negociar isso no contrato. Passado o prazo sem resposta, o direito **caduca**: se perde de vez, e o comprador vende a quem quiser.

> **Caso.** Ramon e Alex combinaram 90 dias para a resposta. Alex avisa Ramon da proposta de Bruno em 1º de março, e Ramon pode responder até o fim de maio. Se nada tivessem combinado, Ramon teria 60 dias; se a coisa fosse um quadro, só três.

**Na prova.** Duas armadilhas. "Não havendo prazo estipulado, o direito caduca em 180 dias" é errado: 180 dias é o teto do contrato, e o prazo da lei é de três dias (móvel). E o prazo da lei começa na **notificação**, não na data da venda original.

## Para revisar

- **Preempção:** se o comprador vender, oferece primeiro ao antigo dono; não é obrigado a vender.
- **Tanto por tanto:** mesmo preço e mesmas condições do terceiro, sob pena de perder o direito.
- **Prazo combinado:** até 180 dias (móvel) ou dois anos (imóvel).
- **Sem prazo combinado:** três dias (móvel) ou sessenta dias (imóvel), contados da notificação.
- **Venda sem aviso:** vale; cabem perdas e danos, e o terceiro de má-fé responde junto.
- **Direito pessoal:** não se cede nem passa aos herdeiros.
```

## Estilo do texto

Vale para o resumo, os enunciados, as alternativas e os comentários.

- **Não use travessão (—), meia-risca (–) nem hífen para intercalar ou explicar.** Intercale com
  vírgulas ou parênteses; para introduzir uma explicação ou lista, use dois-pontos.
  - Errado: "O prazo — que é decadencial — conta da posse."
  - Certo: "O prazo, que é decadencial, conta da posse." ou "O prazo (decadencial) conta da posse."
- Hífen só onde a ortografia exige ("vice-presidente", "decreto-lei", "dar-se-á") ou numa
  referência legal ("art. 45-A").
- Em listas markdown, o marcador é `-` no começo da linha; dentro do item, a mesma regra vale.

`title`: curto e específico, com até 80 caracteres ("Nacionalidade: brasileiros natos e
naturalizados"). Sem o nome da lei e sem numeração de material.

## Questões

**Seis questões por material**, o máximo que o site aceita: uma de cada banca (Cebraspe, FGV, FCC
e Vunesp) e mais duas das bancas com menor contagem em `questions_by_board`. Só faça menos quando
o trecho não tiver matéria para seis questões que não se repitam (trecho curto, com poucos
dispositivos); nesse caso, faça quantas couberem, duas no mínimo, começando pelas bancas com menor
contagem. Cada questão cobra um ponto diferente, e juntas elas cobrem o trecho inteiro, não só o
começo dele.

As questões voltam no Dia da prova com tempo contado (15 segundos por item de certo/errado, 35 por
questão de múltipla escolha). Escreva enunciados e alternativas enxutos: sem contexto que não
decide a resposta.

| Banca | `board` | `type` | Estilo |
|---|---|---|---|
| Cebraspe | `cebraspe` | `true_false` | Item único para julgar certo ou errado; afirmação assertiva, com troca sutil de termos quando errado. |
| FGV | `fgv` | `multiple_choice` | Enunciado com caso concreto e personagens; 5 alternativas. |
| FCC | `fcc` | `multiple_choice` | Cobrança próxima da literalidade do texto legal; 5 alternativas. |
| Vunesp | `vunesp` | `multiple_choice` | Enunciado direto; 5 alternativas de tamanho parecido. |

Regras de formato, que o site valida:

- Cebraspe é sempre `true_false`: `options` é `null` e `correct_answer` é `"certo"` ou `"errado"`.
- FGV, FCC e Vunesp são sempre `multiple_choice`: `options` é um objeto com exatamente as chaves
  `"A"`, `"B"`, `"C"`, `"D"`, `"E"`, nessa ordem, e `correct_answer` é uma única letra.
- `explanation` e `legal_basis` são obrigatórios em toda questão.

## Dificuldade

O padrão é de prova de carreira (magistratura, Ministério Público, procuradorias, tribunais), não
de prova de nível médio. Questão que se resolve lendo só o caput, ou que tem a resposta óbvia
para quem nunca leu a lei, está fácil demais: reescreva.

- **Cobre o detalhe, não a ideia geral:** exceções, ressalvas ("salvo", "exceto", "ressalvado"),
  parágrafos e incisos, prazos, quóruns, legitimados, competência, a consequência exata de cada
  hipótese.
- **Combine dispositivos:** pelo menos três questões por material exigem ligar dois ou mais
  dispositivos do trecho (o caput com o parágrafo que o excepciona, dois incisos que se
  confundem, a regra geral e a especial).
- **Distratores plausíveis:** cada alternativa errada é algo que um aluno que leu a lei por cima
  marcaria. Troque um único elemento do texto (prazo, sujeito, verbo, "poderá" por "deverá",
  "ou" por "e", "maioria absoluta" por "dois terços"), use a regra de um dispositivo vizinho ou
  aplique a regra geral onde vale a exceção. Nada de alternativa absurda ou fora do assunto.
- **Casos concretos com mais de um fato relevante** (FGV e Vunesp): o aluno precisa enquadrar a
  situação antes de aplicar a regra, e um dos fatos pode ser irrelevante de propósito.
- **Cebraspe:** o item erra por um detalhe, nunca pela ideia toda; quando certo, use a redação
  menos óbvia do dispositivo (paráfrase fiel, não cópia literal).
- **FCC:** literalidade, mas com as cinco alternativas parecidas com o texto da lei, diferindo
  em uma palavra ou expressão.
- Prefira enunciados que pedem a alternativa **incorreta** ou que combinam afirmações (I, II e III)
  em parte das questões de múltipla escolha, como as bancas fazem.

Antes de gravar, pergunte para cada questão: um aluno que só leu o resumo por cima acertaria?
Se sim, aumente a dificuldade.

## Regras de qualidade

- Toda questão é **respondível só com os dispositivos cobertos** e traz em `legal_basis` o
  dispositivo que fundamenta o gabarito ("CF, art. 12, I, a").
- O comentário (`explanation`) explica por que a correta está certa **e por que cada errada está
  errada**. Em certo/errado, aponta o termo trocado.
- **Nas questões, nada de súmula, julgado ou doutrina:** o gabarito se sustenta só no texto dos
  blocos, mesmo quando o resumo trouxe jurisprudência confirmada. A questão pode (e deve) exigir
  o raciocínio que o resumo ensinou, aplicado a um caso novo.
- Questões **inéditas**, nunca atribuídas a prova real: nada de "FGV 2023", "(Cebraspe/TJ-XX)" ou
  nome de concurso.
- **Varie a posição da alternativa correta** entre os materiais; não repita a mesma letra em
  sequência. Alterne também itens certos e errados no Cebraspe.
- Só uma alternativa pode estar correta. Evite "todas as anteriores", "nenhuma das anteriores" e
  alternativas absurdas.
- Não escreva a letra dentro do texto da alternativa ("A) ..."); a letra é a chave.

## Conferência antes de enviar

Antes de cada `POST /` (o material vai direto para o mapa):

1. Releia cada gabarito contra o `text` dos blocos recebidos, palavra por palavra nos pontos que a
   questão explora (prazos, números, sujeitos, verbos).
2. Confirme que cada alternativa errada está errada pelo texto, e não só "menos certa".
3. Confirme que o dispositivo de `legal_basis` está entre os blocos de `block_ids`.
4. Releia o resumo parágrafo por parágrafo: o que puder ser trocado pelo texto do artigo sem
   perda sai ou é reescrito. Confirme que não há lista de incisos copiada, que cada ponto do
   tema segue a ordem conceito, razão de ser, funcionamento, caso e armadilha (`**Na prova.**`),
   que todo termo técnico foi explicado, que nenhum tema abre com caso
   ou tabela, que a abertura fala do assunto, não do material nem de números de artigo, e que o
   texto termina em `## Para revisar`. Vale também antes de cada `PUT /materials/{uuid}`.
5. Confira cada caso: a resposta decorre do texto dos blocos e todo fato de que ela depende está
   na narrativa. Caso com resposta errada é o pior defeito do material.
6. Confira o que não veio dos blocos: a doutrina é pacífica, nenhum número de artigo de fora do
   trecho foi escrito sem confirmação, e toda súmula ou julgado foi confirmado em fonte oficial
   nesta sessão. O que não foi confirmado sai.
7. Procure "—", "–" e " - " no resumo, nos enunciados, nas alternativas e nos comentários, e
   reescreva com vírgulas, parênteses ou dois-pontos.
8. Confira a dificuldade (seção acima).

Se não conseguir sustentar um gabarito no texto, reescreva a questão.

## Rotas e formatos

Nos exemplos, `$BASE` é `$MEMORIZE_URL/api/v1/admin/study-materials`. No PowerShell, use
`curl.exe` e `$env:MEMORIZE_URL` / `$env:MEMORIZE_TOKEN`. Grave o JSON num arquivo temporário e
envie com `--data-binary @arquivo.json`, para não ter problema com aspas e acentos; apague o
arquivo depois.

### Listar leis

```bash
curl -s -H "Authorization: Bearer $MEMORIZE_TOKEN" -H "Accept: application/json" "$BASE/legislations"
```

```json
{ "legislations": [ { "uuid": "…", "title": "Constituição Federal de 1988", "total_blocks": 1840,
  "pending_blocks": 1650, "materials": { "draft": 12, "published": 6, "skipped": 1 } } ] }
```

### Andamento de uma lei

```bash
curl -s -H "Authorization: Bearer $MEMORIZE_TOKEN" -H "Accept: application/json" "$BASE/status?legislation=UUID_DA_LEI"
```

```json
{ "legislation": { "uuid": "…", "title": "…" }, "total_blocks": 1840, "pending_blocks": 1650,
  "complete": false, "materials": { "draft": 12, "published": 6, "skipped": 1 },
  "questions_by_board": { "cebraspe": 9, "fgv": 9, "fcc": 9, "vunesp": 9 } }
```

### Próximos blocos

```bash
curl -s -H "Authorization: Bearer $MEMORIZE_TOKEN" -H "Accept: application/json" "$BASE/next?legislation=UUID_DA_LEI"
```

```json
{ "legislation": { "uuid": "…", "title": "…" }, "total_blocks": 1840, "pending_blocks": 1650,
  "complete": false, "first_block_id": 5012, "previous_material_title": "Direitos sociais",
  "last_block_id": 5051, "limits": { "min_questions": 1, "max_questions": 6 },
  "blocks": [ { "id": 5012, "article_reference": "12", "structural_marker": "Art. 12",
    "segment_type": "caput", "heading_before": "CAPÍTULO III\nDA NACIONALIDADE", "text": "Art. 12. São brasileiros: …" } ] }
```

Quando a lei terminou: `{ "complete": true, "blocks": [], "message": "Lei completa: …" }`.

### Gravar um material

```bash
curl -s -X POST -H "Authorization: Bearer $MEMORIZE_TOKEN" -H "Accept: application/json" -H "Content-Type: application/json" --data-binary @material.json "$BASE"
```

```json
{
  "legislation": "UUID_DA_LEI",
  "first_block_id": 5012,
  "last_block_id": 5051,
  "block_ids": [5012, 5013, 5014, 5015, 5016, 5017, 5018, 5019, 5021, 5022, 5023, 5024, "… até 5051"],
  "title": "Nacionalidade: brasileiros natos e naturalizados",
  "summary": "Todo Estado precisa dizer quem são os seus nacionais …\n\n## Brasileiro nato: o sangue e o solo\n\n…",
  "generated_by_model": "nome-do-modelo-que-você-é",
  "skill_version": "4.7.0",
  "questions": [
    {
      "board": "cebraspe",
      "type": "true_false",
      "statement": "É brasileiro nato o nascido no estrangeiro, de pai brasileiro, …",
      "options": null,
      "correct_answer": "errado",
      "explanation": "Errado. O art. 12, I, b, exige que … O item troca …",
      "legal_basis": "CF, art. 12, I, b"
    },
    {
      "board": "fgv",
      "type": "multiple_choice",
      "statement": "Pierre, francês, reside no Brasil há … Nessa situação, é correto afirmar que",
      "options": {
        "A": "…",
        "B": "…",
        "C": "…",
        "D": "…",
        "E": "…"
      },
      "correct_answer": "D",
      "explanation": "D está correta porque … A erra ao … B erra ao … C erra ao … E erra ao …",
      "legal_basis": "CF, art. 12, II, b"
    }
  ]
}
```

- `first_block_id` e `last_block_id` são os devolvidos por `/next`, sem mudar.
- `block_ids` lista os ids (números) de todos os blocos cobertos. No exemplo a lista está
  abreviada e o bloco 5020, revogado, ficou de fora.
- `generated_by_model` é o identificador do modelo que você é.

- `status` é opcional: o padrão é `"published"`. Mande `"draft"` só se o usuário pedir para
  revisar antes de publicar.
- O exemplo mostra duas questões para ficar curto; o material normal tem seis.

Resposta `201`: `{ "message": "…", "material": { "uuid": "…", "status": "published", … }, "pending_blocks": 1637 }`.

### Pular um trecho

```bash
curl -s -X POST -H "Authorization: Bearer $MEMORIZE_TOKEN" -H "Accept: application/json" -H "Content-Type: application/json" --data-binary @pular.json "$BASE/skip"
```

```json
{
  "legislation": "UUID_DA_LEI",
  "first_block_id": 6200,
  "last_block_id": 6239,
  "skip_reason": "Disposições transitórias já esgotadas (ADCT, arts. 1º a 12)"
}
```

Resposta `201`: `{ "message": "Trecho marcado como pulado.", "material": { "status": "skipped", … }, "pending_blocks": 1605 }`.

### Listar e reescrever Aulas

```bash
curl -s -H "Authorization: Bearer $MEMORIZE_TOKEN" -H "Accept: application/json" "$BASE/materials?legislation=UUID_DA_LEI"
```

```json
{
  "legislation": { "uuid": "…", "title": "Código Civil (2002)" },
  "limits": { "max_chars": 24000, "target_words": "1600 a 2200" },
  "materials": [ { "uuid": "…", "status": "published", "first_block_id": 3046, "last_block_id": 3151,
    "title": "Cláusulas especiais da compra e venda", "words": 1350, "skill_version": "4.1.0" } ]
}
```

Trecho pulado vem com `"status": "skipped"` e `"words": 0`: não tem Aula para reescrever.
`GET /materials/{uuid}` traz `material` (com `summary`, `words` e `stale`), os `blocks` que ele
cobre, no mesmo formato de `/next`, e as `questions` (banca, enunciado, alternativas, gabarito e
comentário). Para gravar:

```bash
curl -s -X PUT -H "Authorization: Bearer $MEMORIZE_TOKEN" -H "Accept: application/json" -H "Content-Type: application/json" --data-binary @aula.json "$BASE/materials/UUID_DO_MATERIAL"
```

```json
{ "title": "Cláusulas especiais da compra e venda", "summary": "Imagine vender …", "generated_by_model": "nome-do-modelo-que-você-é", "skill_version": "4.7.0" }
```

Resposta `200`: `{ "message": "Aula reescrita. …", "material": { "uuid": "…", "words": 1980, … } }`.
Só `title` e `summary` mudam; as questões não vão neste corpo.

### Fases sem fichamento

```bash
curl -s -H "Authorization: Bearer $MEMORIZE_TOKEN" -H "Accept: application/json" "$BASE/fichamentos/next?legislation=UUID_DA_LEI&block=5051"
```

- `block`: o quadrado desse bloco (use o `last_block_id` do material que acabou de gravar).
- `with_aula=1`: o primeiro quadrado que já tem Aula e ainda tem fase sem fichamento.
- Sem nenhum dos dois: o primeiro quadrado da lei com fase sem fichamento.

```json
{ "legislation": { "uuid": "…", "title": "…" },
  "fichamentos": { "phases": 184, "published": 40, "draft": 0, "skipped": 2, "missing": 142 },
  "limits": { "min_words": 450, "max_words": 1100, "target_words": "700 a 900" },
  "complete": false, "square": 13,
  "aula": { "uuid": "…", "title": "Nacionalidade", "summary": "…" },
  "phases": [ { "phase": 49, "first_block_id": 5012, "last_block_id": 5021,
    "blocks": [ { "id": 5012, "article_reference": "12", "text": "Art. 12. São brasileiros: …" } ] } ] }
```

`aula` é `null` quando o quadrado ainda não tem material. Quando não há mais fase sem fichamento:
`{ "complete": true, "phases": [], "message": "…" }`.

### Gravar os fichamentos

```bash
curl -s -X POST -H "Authorization: Bearer $MEMORIZE_TOKEN" -H "Accept: application/json" -H "Content-Type: application/json" --data-binary @fichamentos.json "$BASE/fichamentos"
```

```json
{
  "legislation": "UUID_DA_LEI",
  "generated_by_model": "nome-do-modelo-que-você-é",
  "skill_version": "4.7.0",
  "fichamentos": [
    { "first_block_id": 5012, "last_block_id": 5021, "title": "Brasileiro nato", "summary": "**Brasileiro nato** é …\n\n> **Caso.** …" },
    { "first_block_id": 5022, "last_block_id": 5031, "skip_reason": "Só dispositivos revogados" }
  ]
}
```

- Um item por fase, com o `first_block_id` e o `last_block_id` dela, sem mudar. Até 8 por envio.
- `status` é opcional, como no material (`"draft"` só se o usuário pedir para revisar antes).

Resposta `201`: `{ "message": "…", "fichamentos": [ … ], "counts": { "published": 42, "missing": 140, … } }`.

### Listar e reescrever fichamentos

```bash
curl -s -H "Authorization: Bearer $MEMORIZE_TOKEN" -H "Accept: application/json" "$BASE/fichamentos?legislation=UUID_DA_LEI"
```

```json
{ "legislation": { "uuid": "…", "title": "…" },
  "limits": { "min_words": 450, "max_words": 1100, "target_words": "700 a 900" },
  "fichamentos": [ { "uuid": "…", "status": "published", "first_block_id": 5012, "last_block_id": 5021,
    "title": "Brasileiro nato", "words": 104, "skill_version": "4.0.1" } ] }
```

`GET /fichamentos/{uuid}` traz o fichamento (com `summary`), os `blocks` da fase, no mesmo formato de
`GET /next`, a `aula` do quadrado (ou `null`) e os `limits`.

```bash
curl -s -X PUT -H "Authorization: Bearer $MEMORIZE_TOKEN" -H "Accept: application/json" -H "Content-Type: application/json" --data-binary @reescrita.json "$BASE/fichamentos/UUID_DO_FICHAMENTO"
```

```json
{ "title": "Brasileiro nato", "summary": "**Brasileiro nato** é …", "generated_by_model": "nome-do-modelo-que-você-é", "skill_version": "4.7.0" }
```

Resposta `200`: `{ "message": "Fichamento reescrito.", "fichamento": { "uuid": "…", "words": 248, … } }`.
Fase pulada não tem resumo para reescrever (`422`).

## Sumário

O site tem **um sumário só**: a árvore de assuntos de todas as disciplinas, no modelo do
QConcursos. Na raiz fica a disciplina ("Direito Civil"); abaixo, os assuntos numerados
("4. Contratos em Geral") e os subassuntos ("4.6 Contrato Aleatório e Contrato Preliminar"). Você
faz duas coisas com ele: **cadastrar** os assuntos de uma disciplina e **classificar** uma lei,
dizendo a que assuntos pertence cada artigo, questão, Aula e fichamento publicado dela. Cada
disciplina entra **oculta** para os alunos; só o administrador a vê, no admin (Material de estudo
→ Sumário), e decide quando mostrar.

Neste trabalho você não escreve material, questão nem fichamento, e não mexe em nada do que já
existe: só cadastra a árvore e grava as ligações.

### Cadastrar uma disciplina

Pedido típico: "cadastre Direito Civil no sumário", com o texto da página da disciplina no
QConcursos colado na conversa.

1. **Pegue a lista de assuntos do QConcursos.** Cada disciplina tem uma página como
   `https://www.qconcursos.com/questoes-de-concursos/disciplinas/direito-direito-civil`. O site
   bloqueia acesso automático (Cloudflare): não tente contornar. Se o usuário não colou o texto,
   peça que abra a página no navegador, selecione tudo (Ctrl+A), copie e cole na conversa, ou
   mande um print ou PDF dela.
2. **Monte a árvore exatamente como no QConcursos**: a mesma ordem, os mesmos números e os
   mesmos títulos. Não junte, não divida, não reescreva nem invente assuntos.
   - Cada linha "4. Contratos em Geral" é um assunto (`number` "4"); cada "4.6 Contrato
     Aleatório e Contrato Preliminar" é um subassunto dele (`number` "4.6"). Se houver um nível a
     mais ("4.6.1"), ele fica embaixo do "4.6". No máximo 6 níveis, contando a disciplina.
   - `number` vai sem o ponto final; `title` vai sem o número.
   - `incidence` é o **nível de incidência** do assunto: o número de **Questões** que o
     QConcursos mostra embaixo dele (não o de "Comentadas"), como inteiro, sem o ponto de milhar:
     "Questões 1.625" vira `1625`. Serve só para ordenar os assuntos pelo que mais cai em prova;
     não tem nada a ver com as questões do Memorize. O total da disciplina (o "Questões" do topo
     da página, "20.206") vai no `incidence` da raiz do pedido. Se o texto não traz o número de um
     assunto, deixe `incidence` de fora nele.
   - Ignore o resto: "Comentadas", "Aulas", os links, os botões e as chamadas do site
     ("Cadastre-se grátis", "O QC cobre toda matéria do concurso", "ESTUDE DE GRAÇA", "Hora de
     praticar!"), o menu, o cabeçalho e o rodapé (Bancas, Concursos, Disciplinas...).
   - O `title` da disciplina é o nome que o QConcursos dá ("Direito Civil"), e o `source` é o
     endereço da página.
3. **Confira** com o texto colado: nenhum assunto esquecido, a numeração em ordem, cada
   subassunto embaixo do assunto certo, cada nível de incidência no assunto certo.
4. **Grave** com `PUT /outline/disciplines`. Diga ao usuário quantos assuntos entraram.

Mandar uma disciplina que já existe (achada pelo título, sem diferença de maiúsculas) **atualiza**
a árvore dela: o assunto que já existe é achado pelo título, debaixo do mesmo pai, e fica com o
mesmo `id` e com o que foi classificado nele (o número e a ordem passam a ser os novos). O assunto
novo é criado, e o que não veio é apagado, mas só se nada foi classificado nele. Se algum assunto
que ficou de fora já tem itens, o site recusa tudo (`422`) e lista quais. Então, para corrigir,
mande sempre a disciplina inteira, não só o assunto mudado.

### Classificar uma lei no sumário

Pedido típico: "classifique o Código Civil no sumário". Serve para o que já existia antes de o
conteúdo novo passar a ser classificado na hora (passo 10 do ciclo), ou que foi gravado sem a
disciplina cadastrada: o site devolve só os quadrados que ainda têm item por classificar, então
o que já foi classificado não volta.

1. `GET /outline` lista as disciplinas, com o `id` de cada uma. Leia a árvore das que tratam da
   lei com `GET /outline/disciplines/{id}` (para o Código Civil, Direito Civil; se a lei toca outra
   área, como o consumidor ou o processo, leia essa também). Guarde as árvores: você vai usá-las
   em todos os quadrados. Se nenhuma disciplina cadastrada trata da lei, avise o usuário e peça
   para cadastrá-la antes (tudo sairia sem assunto).
2. Ache a lei em `GET /legislations`.
3. `GET /outline/next?legislation={uuid}` devolve o próximo quadrado (40 blocos) com item por
   classificar: os `articles` (o texto de cada artigo que começa no quadrado), as `aulas` (com os
   temas e o começo do texto), as `questions` (enunciado, alternativas e base legal) e os
   `fichamentos`. Cada item tem uma `key`. Quando vier sem `square` (com `"complete": true`), a lei
   terminou.
4. **Classifique todos os itens do quadrado.** Para cada um, escolha de 1 a 5 assuntos, sempre os
   **mais específicos** que cabem: o artigo sobre contrato aleatório vai para "4.6 Contrato
   Aleatório e Contrato Preliminar", não para "Direito Civil" nem para "4. Contratos em Geral".
   Não marque também os pais (o site já sabe que 4.6 está dentro de 4). Use mais de um assunto só
   quando o item trata de fato de mais de um tema; pode ser de outra disciplina. Se nada no
   sumário corresponde ao item, mande `"topics": []`: ele conta como revisado e não volta.
   - **Artigo:** pelo que a regra diz, não só pelo título do capítulo da lei. O art. 458 (contrato
     aleatório) fica em "4.6 Contrato Aleatório e Contrato Preliminar" mesmo estando no capítulo
     das disposições gerais dos contratos.
   - **Questão:** pelo que ela cobra (o enunciado e a alternativa correta), não pelo artigo citado
     na base legal.
   - **Aula e fichamento:** pelos temas que eles ensinam (`topics`, os títulos das seções), até 5.
5. Grave com `POST /outline/classify` e volte ao passo 3. A resposta traz o andamento
   (`squares_done` de `squares`).

Ao parar, informe quantos quadrados e itens foram classificados, quantos ficaram sem assunto e
quantos quadrados ainda faltam. Para refazer um quadrado (o usuário achou uma classificação
errada, ou cadastrou depois a disciplina que faltava), peça-o com `&square=N`: os itens vêm com
`"reviewed": true` e o novo envio substitui o anterior.

O que entra na classificação: só o que está publicado e em dia. Aula, questão ou fichamento
gravado depois volta a aparecer em `next`, no quadrado dele, para você classificar.

### Rotas do sumário

Todas em `$BASE` (`$MEMORIZE_URL/api/v1/admin/study-materials`), com os mesmos cabeçalhos.

```bash
curl -s -X PUT -H "Authorization: Bearer $MEMORIZE_TOKEN" -H "Accept: application/json" -H "Content-Type: application/json" --data-binary @disciplina.json "$BASE/outline/disciplines"
```

```json
{
  "title": "Direito Civil",
  "source": "https://www.qconcursos.com/questoes-de-concursos/disciplinas/direito-direito-civil",
  "skill_version": "4.7.0",
  "incidence": 20206,
  "topics": [
    { "number": "1", "title": "Lei de Introdução às Normas do Direito Brasileiro (LINDB)", "incidence": 1625, "children": [
      { "number": "1.1", "title": "Princípios Gerais de Direito Civil", "incidence": 403 }
    ] },
    { "number": "4", "title": "Contratos em Geral", "incidence": 1546, "children": [
      { "number": "4.6", "title": "Contrato Aleatório e Contrato Preliminar", "incidence": 57 },
      { "number": "4.7", "title": "Vícios Redibitórios e Evicção", "incidence": 276 }
    ] }
  ]
}
```

Resposta `201` (disciplina nova) ou `200` (atualizada): `{ "message": "Disciplina cadastrada (oculta para os alunos): 5 assuntos.", "discipline": { "id": 1, "title": "Direito Civil", "visible": false, "incidence": 20206, "topics_count": 5, "classified_items": 0 }, "topics": [ … ] }`.
Cada assunto em `topics`: `{ "id": 17, "number": "4.6", "title": "Contrato Aleatório e Contrato Preliminar", "incidence": 57, "path": "Direito Civil › 4. Contratos em Geral › 4.6 Contrato Aleatório e Contrato Preliminar", "children": [] }`.

- `GET /outline`: as disciplinas (`id`, `title`, `source`, `visible`, `incidence`, `topics_count`,
  `classified_items`), sem a árvore.
- `GET /outline/disciplines/{id}`: a disciplina e a árvore dela.
- `GET /outline/status?legislation={uuid}`: `squares`, `squares_done`, `next_square`, `complete`
  e `items` (`total`, `reviewed`).
- `GET /outline/next?legislation={uuid}`: o próximo quadrado com item por classificar. Com
  `&block={last_block_id}`, o quadrado desse bloco (o que você acabou de gravar, passo 10 do
  ciclo); com `&square=N`, o quadrado N (para refazer). Nos dois, os itens já classificados vêm
  com `"reviewed": true`, e o envio substitui o anterior.

```bash
curl -s -H "Authorization: Bearer $MEMORIZE_TOKEN" -H "Accept: application/json" "$BASE/outline/next?legislation=UUID_DA_LEI"
```

```json
{ "square": 12, "squares": 51, "squares_done": 11, "max_topics_per_item": 5,
  "articles": [ { "key": "article:5012", "article_reference": "458", "text": "Art. 458. Se o contrato for aleatório…", "reviewed": false } ],
  "aulas": [ { "key": "aula:9b1e…", "title": "Contratos aleatórios", "topics": ["Venda da esperança", "Venda da coisa esperada"], "excerpt": "…", "reviewed": false } ],
  "questions": [ { "key": "question:4c2d…", "aula": "aula:9b1e…", "statement": "…", "options": { "A": "…" }, "legal_basis": "CC, art. 458", "reviewed": false } ],
  "fichamentos": [ { "key": "fichamento:77aa…", "title": "…", "topics": ["…"], "excerpt": "…", "reviewed": false } ] }
```

```bash
curl -s -X POST -H "Authorization: Bearer $MEMORIZE_TOKEN" -H "Accept: application/json" -H "Content-Type: application/json" --data-binary @classificacao.json "$BASE/outline/classify"
```

```json
{ "legislation": "UUID_DA_LEI", "square": 12,
  "items": [
    { "key": "article:5012", "topics": [17] },
    { "key": "question:4c2d…", "topics": [17, 18] },
    { "key": "aula:9b1e…", "topics": [17] },
    { "key": "fichamento:77aa…", "topics": [] }
  ] }
```

Resposta `200`: `{ "message": "Quadrado 12 classificado: 4 itens, 4 ligações a assuntos.", "squares_done": 12, … }`.

## Erros comuns e como corrigir

- **"O trecho deve começar no primeiro bloco pendente"**: outro agente gravou antes, ou você
  reaproveitou blocos antigos. Chame `GET /next` de novo e refaça o trecho.
- **"O trecho deve terminar no bloco N"**: o trecho é o quadrado inteiro. Use o `last_block_id`
  devolvido por `GET /next`; o que não tem matéria fica fora de `block_ids`, não fora do trecho.
- **"O material precisa de 1 a 6 questões"**: mande no máximo seis.
- **"block_ids só pode ter blocos do trecho"**: há um id fora do intervalo; a mensagem lista
  quais.
- **Erro em `questions.N.*`**: `N` começa em 0. Ajuste banca, tipo, alternativas ou gabarito
  conforme a tabela de bancas.
- **"A fase que começa no bloco N termina no bloco M"** (em `fichamentos.N.last_block_id`): o
  fichamento cobre a fase inteira. Use os ids de `GET /fichamentos/next`.
- **"já tem fichamento"**: outro agente gravou antes. Chame `GET /fichamentos/next` de novo.
- **"O resumo do fichamento tem N palavras"**: reescreva entre 700 e 900 palavras (o site aceita de 450 a 1100).
- **"não é um item do quadrado N"** (em `items.N.key`): use só as chaves que `GET /outline/next`
  devolveu para aquele quadrado, e mande o `square` que veio com elas.
- **"Faltam itens do quadrado"**: mande todos os itens do quadrado de uma vez, com `[]` nos que não
  cabem em nenhum assunto.
- **"Estes assuntos não existem no sumário"**: use os `id` de `GET /outline/disciplines/{id}`, não
  os números do QConcursos ("4.6").
- **"no máximo 5 assuntos"**: fique com os mais específicos.
- **"aparece duas vezes no mesmo nível"**: dois irmãos com o mesmo título. Confira o texto colado;
  se o QConcursos repete mesmo, deixe só um.
- **"incidence" é o nível de incidência** (em `topics.N.incidence` ou `incidence`): mande um
  inteiro (`1625`), não texto ("1.625 questões").
- **"Estes assuntos já têm itens classificados e não vieram na lista"**: você mandou a disciplina
  sem um assunto que já tem itens (ou mudou o título dele). Mande-o de novo com o mesmo título; se
  o usuário quer mesmo tirá-lo, reclassifique antes os quadrados que o usam, sem ele.
