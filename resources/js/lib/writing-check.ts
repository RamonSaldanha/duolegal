/**
 * O verificador da anotação do fichamento (a frase que a pessoa continua depois de "Sobre o
 * conteúdo, eu aprendi que").
 *
 * Não usa IA e não julga se o que a pessoa escreveu está certo. Só confere se é um texto
 * em português com o mínimo de estrutura de frase: palavras que existem na língua, palavras
 * de ligação, um verbo, sem repetição nem digitação aleatória. Quem escreve "o comprador
 * paga mesmo que nada venha" passa; quem digita "asdkj qwe contrato risco" não.
 *
 * A tela confere antes, para responder na hora; o servidor confere de novo ao gravar, com a
 * mesma regra em PHP (app/Services/WritingCheck.php). As frases de
 * tests/fixtures/writing-check.json têm de dar o mesmo resultado nas duas versões
 * (WritingCheckParityTest; o arquivo é gerado por scripts/writing-check-fixture.mjs).
 */

// Na folha do Fichamento (22rem de largura, 5 linhas), uma linha tem cerca de 33 letras e o
// começo da frase ("Sobre o conteúdo, eu aprendi que") ocupa a primeira. O mínimo para passar é
// em palavras, mostrado na tela; o máximo é o fim da folha, que a tela confere nas linhas de
// verdade e o servidor, em letras. O mínimo é de 10 palavras (02/12/2026; foi de 12, depois
// de 6): uma ideia bem resumida cabe numa frase curta, e o que importa é a frase ter sentido.
export const LINE_CHARS = 33;
export const MIN_CHARS = 40;
export const MAX_CHARS = 150;
export const MIN_WORDS = 10;

/** Palavras da anotação, contadas como o verificador conta */
export function countWords(text: string): number {
    return (text.match(/\p{L}+/gu) ?? []).length;
}

// Pares de letras que aparecem pelo menos 5 vezes nas leis e nos resumos do site (cerca de
// 600 mil palavras, sem siglas nem algarismos romanos). "^" marca o começo e "$" o fim da
// palavra: "^q" existe, "q$" não. Uma palavra com um par fora desta lista não é português.
const PAIRS = new Set(
    (
        '^a ^b ^c ^d ^e ^f ^g ^h ^i ^j ^k ^l ^m ^n ^o ^p ^q ^r ^s ^t ^u ^v ^w ^x ^y ^z a$ ab ac ad ae af ag ah ai aj al am an ' +
        'ao ap aq ar as at au av ax ay az b$ ba bc be bi bj bl bm bo br bs bt bu bv bz c$ ca cc ce ch ci ck cl cn co cr ct cu cy d$ ' +
        'da de di dj dm do dq dr ds du dv e$ ea eb ec ed ee ef eg ei ej el em en eo ep eq er es et eu ev ex ey ez fa fe ff fi fl ' +
        'fo fr fu g$ ga ge gi gl gm gn go gr gu h$ ha he hi ho hu i$ ia ib ic id ie if ig ih ii ij il im in io ip iq ir is it iu ' +
        'iv ix iz ja je jo ju k$ ka ke ki l$ la lb lc ld le lf lg lh li ll lm ln lo lp lq ls lt lu lv ly m$ ma mb me mi mo mp mu ' +
        'n$ na nc nd ne nf ng nh ni nj nl nn no nq nr ns nt nu nv nz o$ oa ob oc od oe of og oi oj ol om on oo op oq or os ot ou ' +
        'ov ox oy oz pa pc pe pi pl po pr ps pt pu qu r$ ra rb rc rd re rf rg ri rl rm rn ro rp rq rr rs rt ru rv rz s$ sa sb sc ' +
        'sd se sf sg si sl sm sn so sp sq sr ss st su sv t$ ta td te th ti tn to tr ts tt tu u$ ua ub uc ud ue uf ug ui uj ul um ' +
        'un uo up ur us ut uv ux uz va ve vi vl vo vr vu wa x$ xa xc xe xi xo xp xt xu y$ ya ys yu z$ za ze zi zo zu ' +
        // Raros nas leis, mas comuns na língua: pneu, amnésia, ritmo, ok, show
        'pn mn tm ok sh'
    ).split(' '),
);

// Siglas e abreviações que o aluno pode usar e que não passariam pelos pares
const ABBREVIATIONS = new Set([
    'art',
    'arts',
    'inc',
    'par',
    'cc',
    'cf',
    'cp',
    'cpc',
    'cpp',
    'clt',
    'cdc',
    'ctn',
    'eca',
    'lep',
    'oab',
    'stf',
    'stj',
    'tst',
    'tse',
    'mp',
    'pj',
    'pf',
    'ex',
    'etc',
    'sr',
    'sra',
    'dr',
    'dra',
    'vs',
    'rs',
    'cnpj',
    'cpf',
    'inss',
    'sus',
    'ok',
]);

// Abreviações de conversa: valem como a palavra inteira ("vc paga msm q n venha nada" é frase)
const CHAT: Record<string, string> = {
    vc: 'voce',
    vcs: 'voces',
    q: 'que',
    pq: 'porque',
    n: 'nao',
    tb: 'tambem',
    tbm: 'tambem',
    msm: 'mesmo',
    qdo: 'quando',
    qd: 'quando',
    p: 'para',
    hj: 'hoje',
    td: 'tudo',
    mt: 'muito',
    mto: 'muito',
    ngm: 'ninguem',
    cmg: 'comigo',
    dps: 'depois',
};

// Palavras de ligação (artigos, preposições, conjunções, pronomes, advérbios comuns), sem
// acento. Toda frase em português tem várias; uma lista de palavras soltas não tem nenhuma.
const LINKING = new Set(
    (
        'a o as os um uma uns umas de do da dos das dum duma em no na nos nas num numa por pelo pela pelos pelas para pra pro ' +
        'pros com sem sob sobre entre ate ao aos e ou mas porem porque pois que se como quando onde quem qual quais cujo cuja ' +
        'mesmo mesma ainda tambem ja nao sim so apenas mais menos muito muita muitos muitas pouco pouca todo toda todos todas ' +
        'tudo nada algo alguem ninguem cada outro outra outros outras isso isto aquilo esse essa esses essas este esta estes ' +
        'estas aquele aquela aqueles aquelas ele ela eles elas eu voce voces nos me te lhe lhes seu sua seus suas meu minha ' +
        'meus minhas nosso nossa depois antes entao assim logo nem la aqui ali bem mal sempre nunca caso embora enquanto apos ' +
        'desde contra conforme segundo tal tais qualquer quaisquer quanto quanta tanto tanta inclusive exceto salvo senao'
    ).split(' '),
);

// Formas verbais comuns, com acento ("é" sem acento seria a conjunção "e")
const VERBS = new Set(
    (
        'é são era eram foi foram será serão seria ser sendo sido está estão estar estava estavam fica ficam ficar ficou tem têm ' +
        'ter tinha teve tiver há havia houve haver houver pode podem poder podia puder deve devem dever devia precisa precisam ' +
        'vale valem paga pagam pagar pagou recebe recebem receber recebeu compra compram comprar comprou vende vendem vender ' +
        'vendeu assume assumem assumir assumiu corre correm correr existe existem existir depende dependem significa quer ' +
        'querem diz dizem faz fazem fez vem vêm vier vir dá dão dar deu perde perdem perder perdeu ganha ganham ganhar ganhou ' +
        'sabe sabem saber sabia entende entendi aprendi aprendeu acho acha parece continua devolve devolvem restitui anula ' +
        'protege garante exige permite aceita combina combinam chama acontece ocorre vira torna cabe consiste vai vão sai entra ' +
        'cobra responde deixa segue serve envolve inclui implica for forem estiver souber quiser nasce morre mata furta rouba'
    ).split(' '),
);

// Terminações que, numa palavra que não é de ligação, quase sempre indicam verbo
const VERB_ENDING =
    /(?:ar|er|ir|ou|aram|eram|iram|avam|ava|iam|ando|endo|indo|ado|ada|ados|adas|ido|ida|idos|idas|asse|esse|isse|arem|erem|irem|aria|eria|iria|am|em)$/;

// Fileiras do teclado: quatro letras seguidas de uma fileira ("asdf", "lkjh") é digitação aleatória
const KEYBOARD_ROWS = ['qwertyuiop', 'asdfghjkl', 'zxcvbnm'];

export type CheckId = 'length' | 'words' | 'keyboard' | 'portuguese' | 'repetition' | 'linking' | 'verb';

export interface CheckResult {
    id: CheckId;
    label: string;
    ok: boolean;
    detail: string;
}

export interface WritingVerdict {
    ok: boolean;
    /** A frase que a pessoa vê quando não passa; vazia quando passa */
    message: string;
    checks: CheckResult[];
    /** Palavras do resumo que a pessoa usou. Não reprova: só para mostrar que ligou ao tema. */
    themeWords: string[];
    chars: number;
}

function plain(word: string): string {
    return word.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '');
}

interface WordVerdict {
    ok: boolean;
    why?: string;
}

/** A palavra tem a forma de uma palavra do português? */
export function judgeWord(raw: string): WordVerdict {
    const word = plain(raw);
    if (!/^[a-z]+$/.test(word)) return { ok: false, why: 'tem caracteres estranhos' };
    if (ABBREVIATIONS.has(word)) return { ok: true };
    if (word.length === 1) return /^[aeo]$/.test(word) ? { ok: true } : { ok: false, why: 'letra solta' };
    if (word.length > 24) return { ok: false, why: 'comprida demais' };
    if (!/[aeiouy]/.test(word)) return { ok: false, why: 'sem vogal' };
    if (/(.)\1\1/.test(word)) return { ok: false, why: 'letra repetida' };
    if (/[^aeiouy]{5,}/.test(word)) return { ok: false, why: 'consoantes demais seguidas' };
    if (/[aeiou]{5,}/.test(word)) return { ok: false, why: 'vogais demais seguidas' };

    const marked = `^${word}$`;
    for (let i = 0; i < marked.length - 1; i++) {
        const pair = marked.slice(i, i + 2);
        if (!PAIRS.has(pair)) {
            return { ok: false, why: `“${pair.replace('^', 'começa com ').replace('$', ' no fim')}” não existe em português` };
        }
    }
    return { ok: true };
}

function isKeyboardWalk(word: string): boolean {
    const w = plain(word);
    for (let i = 0; i + 4 <= w.length; i++) {
        const piece = w.slice(i, i + 4);
        for (const row of KEYBOARD_ROWS) {
            if (row.includes(piece) || [...row].reverse().join('').includes(piece)) return true;
        }
    }
    return false;
}

function isVerb(raw: string): boolean {
    const lower = raw.toLowerCase();
    if (VERBS.has(lower)) return true;
    const word = plain(raw);
    if (LINKING.has(word) || word.length < 4) return false;
    return VERB_ENDING.test(word);
}

function list(words: string[]): string {
    const unique = [...new Set(words)];
    const shown = unique.slice(0, 3).map((w) => `“${w}”`);
    return unique.length > 3 ? `${shown.join(', ')} e outras` : shown.join(', ');
}

/**
 * Confere a frase. `themeWords` são palavras do resumo (sem acento) usadas só para o
 * retorno positivo "você usou: ...".
 */
export function checkWriting(text: string, themeWords: string[] = []): WritingVerdict {
    const clean = text.replace(/\s+/g, ' ').trim();
    const chars = clean.length;
    const tokens = (clean.match(/\p{L}+/gu) ?? []).map((t) => CHAT[plain(t)] ?? t);
    const plains = tokens.map(plain);
    const checks: CheckResult[] = [];

    // 1. Tamanho
    const lines = (chars / LINE_CHARS).toLocaleString('pt-BR', { maximumFractionDigits: 1 });
    checks.push({
        id: 'length',
        label: 'Cabe na folha',
        ok: chars >= MIN_CHARS && chars <= MAX_CHARS,
        detail: `${chars} letras, cerca de ${lines} ${chars / LINE_CHARS >= 2 ? 'linhas' : 'linha'} depois do começo (de ${MIN_CHARS} a ${MAX_CHARS})`,
    });

    // 2. Quantidade de palavras
    checks.push({
        id: 'words',
        label: `Pelo menos ${MIN_WORDS} palavras`,
        ok: tokens.length >= MIN_WORDS,
        detail: `${tokens.length} ${tokens.length === 1 ? 'palavra' : 'palavras'}`,
    });

    // 3. Digitação aleatória
    const walks = tokens.filter(isKeyboardWalk);
    checks.push({
        id: 'keyboard',
        label: 'Sem digitação aleatória',
        ok: walks.length === 0,
        detail: walks.length ? `Sequência de teclado em ${list(walks)}` : 'Nenhuma sequência de teclas vizinhas',
    });

    // 4. Palavras com forma de português
    const judged = tokens.map((t) => ({ t, v: judgeWord(t) }));
    const strange = judged.filter((j) => !j.v.ok);
    const realShare = tokens.length ? (tokens.length - strange.length) / tokens.length : 0;
    checks.push({
        id: 'portuguese',
        label: 'Palavras que existem em português',
        ok: tokens.length > 0 && realShare >= 0.8 && strange.length <= 3,
        detail: strange.length
            ? `${Math.round(realShare * 100)}% parecem português. Estranhas: ${strange
                  .slice(0, 3)
                  .map((s) => `“${s.t}” (${s.v.why})`)
                  .join('; ')}`
            : 'Todas têm a forma de palavras do português',
    });

    // 5. Repetição
    const counts = new Map<string, number>();
    plains.filter((w) => !LINKING.has(w)).forEach((w) => counts.set(w, (counts.get(w) ?? 0) + 1));
    const repeated = [...counts.entries()].filter(([, n]) => n > 3).map(([w]) => w);
    const distinct = new Set(plains).size / Math.max(1, plains.length);
    const loop = /\b(\w+(?:\s+\w+){2,})\s+\1\b/.test(plains.join(' '));
    checks.push({
        id: 'repetition',
        label: 'Sem repetir palavras em série',
        ok: repeated.length === 0 && distinct >= 0.5 && !loop,
        detail: repeated.length
            ? `Repetiu ${list(repeated)} mais de três vezes`
            : loop
              ? 'O mesmo trecho aparece duas vezes seguidas'
              : distinct < 0.5
                ? 'Poucas palavras diferentes'
                : `${Math.round(distinct * 100)}% das palavras são diferentes`,
    });

    // 6. Palavras de ligação: é o que separa uma frase de uma lista de termos
    const linking = plains.filter((w) => LINKING.has(w));
    const linkingShare = linking.length / Math.max(1, plains.length);
    checks.push({
        id: 'linking',
        label: 'Frase ligada, não palavras soltas',
        ok: linking.length >= 2 && linkingShare >= 0.15,
        detail: `${linking.length} de ligação (${Math.round(linkingShare * 100)}%)${linking.length ? `: ${list(linking)}` : ''}`,
    });

    // 7. Um verbo
    const verbs = tokens.filter(isVerb);
    checks.push({
        id: 'verb',
        label: 'Tem um verbo',
        ok: verbs.length > 0,
        detail: verbs.length ? `Verbo: ${list(verbs)}` : 'Nenhum verbo reconhecido',
    });

    // Como a pessoa escreveu, com acento
    const theme = [...new Set(tokens.filter((t) => themeWords.includes(plain(t))).map((t) => t.toLowerCase()))];
    const failed = (id: CheckId) => !checks.find((c) => c.id === id)!.ok;

    let message = '';
    if (chars < MIN_CHARS || failed('words')) {
        message = `Escreva pelo menos ${MIN_WORDS} palavras.`;
    } else if (failed('keyboard')) {
        message = 'Isso parece digitação aleatória. Escreva com as suas palavras o que você entendeu.';
    } else if (failed('portuguese')) {
        message = `Algumas palavras não parecem português: ${strange
            .slice(0, 2)
            .map((s) => `“${s.t}”`)
            .join(' e ')}. Confira a digitação.`;
    } else if (failed('repetition')) {
        message = 'Você repetiu as mesmas palavras. Explique com frases diferentes.';
    } else if (failed('linking')) {
        message = 'Parece uma lista de palavras soltas. Escreva uma frase, como se explicasse a um colega.';
    } else if (failed('verb')) {
        message = 'Falta dizer o que acontece. Use um verbo, como “o comprador paga” ou “o vendedor devolve”.';
    } else if (chars > MAX_CHARS) {
        message = 'Ficou longa: resuma um pouco.';
    }

    return { ok: message === '', message, checks, themeWords: theme, chars };
}
