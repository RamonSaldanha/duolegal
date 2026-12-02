<?php

namespace App\Services;

/**
 * O verificador da anotação do fichamento, sem IA. É a mesma regra de
 * `resources/js/lib/writing-check.ts`, que a tela roda antes para responder na hora; o servidor
 * confere de novo ao gravar. Os dois têm de dar o mesmo resultado (WritingCheckParityTest, com as
 * frases de `tests/fixtures/writing-check.json`). Mudou uma regra aqui, mude lá também.
 *
 * Não julga se o que a pessoa escreveu está certo. Só confere se é um texto em português com o
 * mínimo de estrutura de frase: palavras que existem na língua, palavras de ligação, um verbo,
 * sem repetição nem digitação aleatória.
 */
class WritingCheck
{
    public const MIN_CHARS = 35;

    public const MAX_CHARS = 150;

    public const MIN_WORDS = 12;

    // Pares de letras que aparecem pelo menos 5 vezes nas leis e nos resumos do site. "^" marca
    // o começo e "$" o fim da palavra. Uma palavra com um par fora desta lista não é português.
    private const PAIRS = '^a ^b ^c ^d ^e ^f ^g ^h ^i ^j ^k ^l ^m ^n ^o ^p ^q ^r ^s ^t ^u ^v ^w ^x ^y ^z a$ ab ac ad ae af ag ah ai aj al am an '
        .'ao ap aq ar as at au av ax ay az b$ ba bc be bi bj bl bm bo br bs bt bu bv bz c$ ca cc ce ch ci ck cl cn co cr ct cu cy d$ '
        .'da de di dj dm do dq dr ds du dv e$ ea eb ec ed ee ef eg ei ej el em en eo ep eq er es et eu ev ex ey ez fa fe ff fi fl '
        .'fo fr fu g$ ga ge gi gl gm gn go gr gu h$ ha he hi ho hu i$ ia ib ic id ie if ig ih ii ij il im in io ip iq ir is it iu '
        .'iv ix iz ja je jo ju k$ ka ke ki l$ la lb lc ld le lf lg lh li ll lm ln lo lp lq ls lt lu lv ly m$ ma mb me mi mo mp mu '
        .'n$ na nc nd ne nf ng nh ni nj nl nn no nq nr ns nt nu nv nz o$ oa ob oc od oe of og oi oj ol om on oo op oq or os ot ou '
        .'ov ox oy oz pa pc pe pi pl po pr ps pt pu qu r$ ra rb rc rd re rf rg ri rl rm rn ro rp rq rr rs rt ru rv rz s$ sa sb sc '
        .'sd se sf sg si sl sm sn so sp sq sr ss st su sv t$ ta td te th ti tn to tr ts tt tu u$ ua ub uc ud ue uf ug ui uj ul um '
        .'un uo up ur us ut uv ux uz va ve vi vl vo vr vu wa x$ xa xc xe xi xo xp xt xu y$ ya ys yu z$ za ze zi zo zu '
        .'pn mn tm ok sh';

    // Siglas e abreviações que o aluno pode usar e que não passariam pelos pares
    private const ABBREVIATIONS = 'art arts inc par cc cf cp cpc cpp clt cdc ctn eca lep oab stf stj tst tse mp pj pf ex etc sr sra dr dra vs rs cnpj cpf inss sus ok';

    // Abreviações de conversa: valem como a palavra inteira
    private const CHAT = [
        'vc' => 'voce', 'vcs' => 'voces', 'q' => 'que', 'pq' => 'porque', 'n' => 'nao', 'tb' => 'tambem', 'tbm' => 'tambem',
        'msm' => 'mesmo', 'qdo' => 'quando', 'qd' => 'quando', 'p' => 'para', 'hj' => 'hoje', 'td' => 'tudo', 'mt' => 'muito',
        'mto' => 'muito', 'ngm' => 'ninguem', 'cmg' => 'comigo', 'dps' => 'depois',
    ];

    // Palavras de ligação, sem acento
    private const LINKING = 'a o as os um uma uns umas de do da dos das dum duma em no na nos nas num numa por pelo pela pelos pelas para pra pro '
        .'pros com sem sob sobre entre ate ao aos e ou mas porem porque pois que se como quando onde quem qual quais cujo cuja '
        .'mesmo mesma ainda tambem ja nao sim so apenas mais menos muito muita muitos muitas pouco pouca todo toda todos todas '
        .'tudo nada algo alguem ninguem cada outro outra outros outras isso isto aquilo esse essa esses essas este esta estes '
        .'estas aquele aquela aqueles aquelas ele ela eles elas eu voce voces nos me te lhe lhes seu sua seus suas meu minha '
        .'meus minhas nosso nossa depois antes entao assim logo nem la aqui ali bem mal sempre nunca caso embora enquanto apos '
        .'desde contra conforme segundo tal tais qualquer quaisquer quanto quanta tanto tanta inclusive exceto salvo senao';

    // Formas verbais comuns, com acento
    private const VERBS = 'é são era eram foi foram será serão seria ser sendo sido está estão estar estava estavam fica ficam ficar ficou tem têm '
        .'ter tinha teve tiver há havia houve haver houver pode podem poder podia puder deve devem dever devia precisa precisam '
        .'vale valem paga pagam pagar pagou recebe recebem receber recebeu compra compram comprar comprou vende vendem vender '
        .'vendeu assume assumem assumir assumiu corre correm correr existe existem existir depende dependem significa quer '
        .'querem diz dizem faz fazem fez vem vêm vier vir dá dão dar deu perde perdem perder perdeu ganha ganham ganhar ganhou '
        .'sabe sabem saber sabia entende entendi aprendi aprendeu acho acha parece continua devolve devolvem restitui anula '
        .'protege garante exige permite aceita combina combinam chama acontece ocorre vira torna cabe consiste vai vão sai entra '
        .'cobra responde deixa segue serve envolve inclui implica for forem estiver souber quiser nasce morre mata furta rouba';

    private const VERB_ENDING = '/(?:ar|er|ir|ou|aram|eram|iram|avam|ava|iam|ando|endo|indo|ado|ada|ados|adas|ido|ida|idos|idas|asse|esse|isse|arem|erem|irem|aria|eria|iria|am|em)$/';

    private const KEYBOARD_ROWS = ['qwertyuiop', 'asdfghjkl', 'zxcvbnm'];

    private const ACCENTS = [
        'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e',
        'í' => 'i', 'ì' => 'i', 'î' => 'i', 'ï' => 'i', 'ó' => 'o', 'ò' => 'o', 'ô' => 'o', 'õ' => 'o', 'ö' => 'o',
        'ú' => 'u', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n', 'ý' => 'y', 'ÿ' => 'y',
    ];

    /** @var array<string, array<string, true>> */
    private static array $sets = [];

    /**
     * Confere a anotação (o que vem depois da frase de começo).
     *
     * @return array{ok: bool, message: string}
     */
    public static function check(string $text): array
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', $text));
        $chars = mb_strlen($clean);
        preg_match_all('/\p{L}+/u', $clean, $found);
        $tokens = array_map(fn (string $t) => self::CHAT[self::plain($t)] ?? $t, $found[0]);
        $plains = array_map(fn (string $t) => self::plain($t), $tokens);
        $count = count($tokens);

        $wordsOk = $count >= self::MIN_WORDS;
        $keyboardOk = ! array_filter($tokens, fn ($t) => self::isKeyboardWalk($t));

        $strange = array_values(array_filter($tokens, fn ($t) => ! self::isPortugueseWord($t)));
        $realShare = $count ? ($count - count($strange)) / $count : 0;
        $portugueseOk = $count > 0 && $realShare >= 0.8 && count($strange) <= 3;

        $counts = [];
        foreach ($plains as $word) {
            if (! isset(self::set('linking')[$word])) {
                $counts[$word] = ($counts[$word] ?? 0) + 1;
            }
        }
        $repeated = array_filter($counts, fn ($n) => $n > 3);
        $distinct = count(array_unique($plains)) / max(1, count($plains));
        $loop = (bool) preg_match('/\b(\w+(?:\s+\w+){2,})\s+\1\b/', implode(' ', $plains));
        $repetitionOk = ! $repeated && $distinct >= 0.5 && ! $loop;

        $linking = array_filter($plains, fn ($w) => isset(self::set('linking')[$w]));
        $linkingOk = count($linking) >= 2 && count($linking) / max(1, count($plains)) >= 0.15;

        $verbOk = (bool) array_filter($tokens, fn ($t) => self::isVerb($t));

        $message = match (true) {
            $chars < self::MIN_CHARS || ! $wordsOk => 'Escreva pelo menos '.self::MIN_WORDS.' palavras.',
            ! $keyboardOk => 'Isso parece digitação aleatória. Escreva com as suas palavras o que você entendeu.',
            ! $portugueseOk => 'Algumas palavras não parecem português: '
                .implode(' e ', array_map(fn ($w) => "“{$w}”", array_slice($strange, 0, 2))).'. Confira a digitação.',
            ! $repetitionOk => 'Você repetiu as mesmas palavras. Explique com frases diferentes.',
            ! $linkingOk => 'Parece uma lista de palavras soltas. Escreva uma frase, como se explicasse a um colega.',
            ! $verbOk => 'Falta dizer o que acontece. Use um verbo, como “o comprador paga” ou “o vendedor devolve”.',
            $chars > self::MAX_CHARS => 'Ficou longa: resuma um pouco.',
            default => '',
        };

        return ['ok' => $message === '', 'message' => $message];
    }

    private static function plain(string $word): string
    {
        return strtr(mb_strtolower($word), self::ACCENTS);
    }

    /** A palavra tem a forma de uma palavra do português? */
    private static function isPortugueseWord(string $raw): bool
    {
        $word = self::plain($raw);

        if (! preg_match('/^[a-z]+$/', $word)) {
            return false;
        }
        if (isset(self::set('abbreviations')[$word])) {
            return true;
        }
        if (strlen($word) === 1) {
            return (bool) preg_match('/^[aeo]$/', $word);
        }
        if (strlen($word) > 24
            || ! preg_match('/[aeiouy]/', $word)
            || preg_match('/(.)\1\1/', $word)
            || preg_match('/[^aeiouy]{5,}/', $word)
            || preg_match('/[aeiou]{5,}/', $word)) {
            return false;
        }

        $marked = "^{$word}$";
        for ($i = 0; $i < strlen($marked) - 1; $i++) {
            if (! isset(self::set('pairs')[substr($marked, $i, 2)])) {
                return false;
            }
        }

        return true;
    }

    private static function isKeyboardWalk(string $word): bool
    {
        $w = self::plain($word);
        for ($i = 0; $i + 4 <= mb_strlen($w); $i++) {
            $piece = mb_substr($w, $i, 4);
            foreach (self::KEYBOARD_ROWS as $row) {
                if (str_contains($row, $piece) || str_contains(strrev($row), $piece)) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function isVerb(string $raw): bool
    {
        if (isset(self::set('verbs')[mb_strtolower($raw)])) {
            return true;
        }
        $word = self::plain($raw);
        if (isset(self::set('linking')[$word]) || mb_strlen($word) < 4) {
            return false;
        }

        return (bool) preg_match(self::VERB_ENDING, $word);
    }

    /** @return array<string, true> */
    private static function set(string $name): array
    {
        return self::$sets[$name] ??= array_fill_keys(explode(' ', match ($name) {
            'pairs' => self::PAIRS,
            'abbreviations' => self::ABBREVIATIONS,
            'linking' => self::LINKING,
            'verbs' => self::VERBS,
        }), true);
    }
}
