/**
 * CONCEITO (só a prévia /play/previa/fichamento): uma fase fictícia de lei seca com o fichamento
 * no fim. Nada daqui vem do banco nem é gravado. Os 10 blocos são os arts. 458 a 463 do Código
 * Civil, com lacunas como as de hoje; depois deles vêm o resumo curto e as 2 anotações.
 */
import type { ActiveSegmentData } from '@/types/legislation-play';

/* ---------- Os 10 blocos da fase ---------- */

type BlockSeed = [type: string, marker: string, text: string, gaps: string[], distractors: string[]];

const SEEDS: BlockSeed[] = [
    ['section', 'Seção VIII', 'Seção VIII Dos Contratos Aleatórios', ['Aleatórios'], ['Preliminares', 'Onerosos']],
    [
        'article',
        'Art. 458.',
        'Art. 458. Se o contrato for aleatório, por dizer respeito a coisas ou fatos futuros, cujo risco de não virem a existir um dos contratantes assuma, terá o outro direito de receber integralmente o que lhe foi prometido, desde que de sua parte não tenha havido dolo ou culpa, ainda que nada do avençado venha a existir.',
        ['risco', 'integralmente', 'dolo', 'nada'],
        ['parcialmente', 'lucro', 'tudo'],
    ],
    [
        'article',
        'Art. 459.',
        'Art. 459. Se for aleatório, por serem objeto dele coisas futuras, tomando o adquirente a si o risco de virem a existir em qualquer quantidade, terá também direito o alienante a todo o preço, desde que de sua parte não tiver concorrido culpa, ainda que a coisa venha a existir em quantidade inferior à esperada.',
        ['adquirente', 'qualquer', 'alienante', 'inferior'],
        ['superior', 'nenhuma'],
    ],
    [
        'paragraph',
        'Parágrafo único.',
        'Parágrafo único. Mas, se da coisa nada vier a existir, alienação não haverá, e o alienante restituirá o preço recebido.',
        ['nada', 'restituirá'],
        ['pouco', 'reterá'],
    ],
    [
        'article',
        'Art. 460.',
        'Art. 460. Se for aleatório o contrato, por se referir a coisas existentes, mas expostas a risco, assumido pelo adquirente, terá igualmente direito o alienante a todo o preço, posto que a coisa já não existisse, em parte, ou de todo, no dia do contrato.',
        ['expostas', 'igualmente', 'todo', 'dia'],
        ['futuras', 'metade', 'mês'],
    ],
    [
        'article',
        'Art. 461.',
        'Art. 461. A alienação aleatória a que se refere o artigo antecedente poderá ser anulada como dolosa pelo prejudicado, se provar que o outro contratante não ignorava a consumação do risco, a que no contrato se considerava exposta a coisa.',
        ['anulada', 'dolosa', 'ignorava'],
        ['confirmada', 'culposa', 'conhecia'],
    ],
    ['section', 'Seção IX', 'Seção IX Do Contrato Preliminar', ['Preliminar'], ['Aleatório', 'Definitivo']],
    [
        'article',
        'Art. 462.',
        'Art. 462. O contrato preliminar, exceto quanto à forma, deve conter todos os requisitos essenciais ao contrato a ser celebrado.',
        ['exceto', 'requisitos', 'essenciais'],
        ['inclusive', 'acidentais'],
    ],
    [
        'article',
        'Art. 463.',
        'Art. 463. Concluído o contrato preliminar, com observância do disposto no artigo antecedente, e desde que dele não conste cláusula de arrependimento, qualquer das partes terá o direito de exigir a celebração do definitivo, assinando prazo à outra para que o efetive.',
        ['cláusula', 'exigir', 'prazo'],
        ['multa', 'dispensar'],
    ],
    [
        'paragraph',
        'Parágrafo único.',
        'Parágrafo único. O contrato preliminar deverá ser levado ao registro competente.',
        ['registro'],
        ['protesto', 'arquivo'],
    ],
];

/** Embaralha sempre do mesmo jeito, para a prévia não mudar a cada visita */
function shuffled<T>(list: T[], seed: number): T[] {
    const out = [...list];
    let s = seed;
    for (let i = out.length - 1; i > 0; i--) {
        s = (s * 9301 + 49297) % 233280;
        const j = Math.floor((s / 233280) * (i + 1));
        [out[i], out[j]] = [out[j], out[i]];
    }
    return out;
}

export const PHASE_BLOCKS: ActiveSegmentData[] = SEEDS.map(([type, marker, text, gaps, distractors], bi) => {
    const words = text.split(/\s+/).filter(Boolean);
    const skip = marker.split(/\s+/).length;
    const positions = gaps.map((gap) => {
        const at = words.indexOf(gap, skip);
        if (at < 0) throw new Error(`Lacuna "${gap}" não está no bloco ${marker}`);
        return { word: gap, word_position: at };
    });
    positions.sort((a, b) => a.word_position - b.word_position);
    return {
        uuid: `previa-bloco-${bi + 1}`,
        original_text: text,
        position: 4580 + bi,
        segment_type: type,
        article_reference: marker.startsWith('Art.') ? marker.replace(/\D/g, '') : null,
        structural_marker: marker,
        historical_label: null,
        lacunas: positions.map((p, i) => ({ gap_order: i + 1, word: p.word, word_position: p.word_position })),
        options: shuffled([...gaps, ...distractors], bi + 7),
        total_gaps: gaps.length,
    };
});

/* ---------- O fichamento: resumo curto e anotações ---------- */

// O HTML é o que o StudyMaterialService::renderSummary faz do markdown, no formato do resumo da
// Aula (conceito, depois o caso em citação), só que curto: é o resumo de uma fase (10 blocos),
// não de um quadrado. Escrito com as próprias palavras: explica a lei, não a repete.
export const SUMMARY = {
    title: 'Contrato aleatório e contrato preliminar',
    html: `<p><strong>Contrato aleatório é aquele em que uma das partes aceita, de propósito, correr um risco</strong>: paga sem saber se vai receber alguma coisa, ou quanto. Se vier pouco ou nada, o preço continua valendo, porque o risco era o que estava à venda. Só não vale se quem vendeu agiu com <strong>dolo ou culpa</strong>.</p>
<blockquote>
<p><strong>Caso.</strong> Ana paga R$ 500 a um pescador por tudo o que ele pescar amanhã. A rede volta vazia. Ana não recebe o dinheiro de volta: ela comprou a pescaria, não os peixes.</p>
</blockquote>
<p><strong>Contrato preliminar é a promessa de assinar, depois, o contrato definitivo.</strong> Ele já precisa ter tudo o que importa no negócio; só a forma pode ficar para depois. Sem cláusula de arrependimento, qualquer das partes pode exigir o definitivo, dando um prazo à outra.</p>`,
};

/** O começo de cada anotação: genérico, sem dizer o assunto */
export const NOTE_PROMPTS = ['Sobre o conteúdo, eu aprendi que', 'Sobre o conteúdo, eu também aprendi que'];

/** Palavras do resumo (sem acento) que, se a pessoa usar, aparecem como "você usou" */
export const THEME_WORDS = [
    'risco',
    'riscos',
    'aleatorio',
    'aposta',
    'chance',
    'preco',
    'nada',
    'pouco',
    'esperanca',
    'esperada',
    'futura',
    'futuro',
    'quantidade',
    'dolo',
    'culpa',
    'pescaria',
    'existe',
    'sorte',
    'incerto',
    'devolve',
    'devolver',
    'assume',
    'assumiu',
    'vendedor',
    'comprador',
    'venda',
    'vender',
    'comprar',
];
