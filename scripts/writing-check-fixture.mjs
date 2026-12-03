// Gera tests/fixtures/writing-check.json: frases de anotação com o resultado do verificador da
// tela (resources/js/lib/writing-check.ts). O WritingCheckParityTest exige o mesmo resultado da
// versão em PHP (app/Services/WritingCheck.php). Rode de novo ao mudar uma regra:
//   node scripts/writing-check-fixture.mjs
import { transform } from 'esbuild';
import { readFileSync, writeFileSync } from 'node:fs';

const source = readFileSync(new URL('../resources/js/lib/writing-check.ts', import.meta.url), 'utf8');
const { code } = await transform(source, { loader: 'ts', format: 'esm' });
const { checkWriting } = await import(`data:text/javascript;base64,${Buffer.from(code).toString('base64')}`);

const sentences = [
    // Passam
    'no contrato aleatório a parte assume o risco de não receber nada e mesmo assim deve pagar o preço combinado',
    'o contrato preliminar obriga as partes a celebrar o contrato definitivo e o juiz pode suprir a vontade de quem se recusar',
    'quem compra a colheita futura paga mesmo que nada venha, porque o risco era o objeto do negócio',
    'vc paga msm q n venha nada pq o risco faz parte do contrato que as partes fecharam',
    'a promessa de compra e venda já precisa ter tudo o que importa no negócio, só a forma fica para depois',
    'o vendedor só devolve o preço quando agiu com dolo ou culpa e escondeu do comprador o risco real',
    'segundo o art. 458 do CC, o comprador assume o risco e o preço continua valendo mesmo sem a coisa',
    'é um contrato em que uma das partes aceita correr um risco de propósito e por isso não pode reclamar depois',
    // Curtas, mas com frase de verdade (o mínimo é de 6 palavras)
    'a vulnerabilidade do consumidor é sempre presumida',
    'o fornecedor responde pelo defeito mesmo sem culpa',
    'no contrato aleatório o comprador assume o risco',
    // Curtas demais
    'o risco é do comprador',
    'aprendi bastante coisa hoje',
    '',
    // Digitação aleatória
    'asdf qwer contrato risco preço pagar coisa futura que a parte assume no negócio sempre',
    'o comprador paga o preço e o vendedor entrega a coisa mas qwerty não é uma palavra',
    // Palavras que não são português
    'xkcd zzpt bfgh vvxq contrato risco preço paga a parte quando o negócio dá errado para ela',
    'o comprador paga o preço e o vendedor entrega bzzt prwq tlkv mnbq a coisa combinada no fim',
    // Repetição
    'risco risco risco risco risco é o que o comprador assume no contrato quando paga o preço',
    'o comprador paga o preço o comprador paga o preço o comprador paga o preço sempre',
    // Lista de palavras soltas
    'contrato aleatório risco preço comprador vendedor coisa futura dolo culpa promessa definitivo forma',
    // Sem verbo
    'o risco da coisa futura e o preço do contrato com a promessa da outra parte no negócio',
    // Longa demais
    'no contrato aleatório a parte assume o risco de não receber nada e mesmo assim deve pagar o preço combinado com a outra parte, porque o risco era justamente o que estava sendo vendido no negócio entre elas',
    // Acentos, maiúsculas e espaços
    '  O COMPRADOR   assume o risco e paga o preço\nmesmo que a colheita não venha, porque aceitou a aposta  ',
    'Ação, opção e condição são palavras que existem, e o juiz decide quando há dúvida sobre o negócio',
];

const results = sentences.map((text) => {
    const verdict = checkWriting(text);
    return { text, ok: verdict.ok, message: verdict.message };
});

writeFileSync(new URL('../tests/fixtures/writing-check.json', import.meta.url), JSON.stringify(results, null, 4) + '\n');
console.log(`${results.length} frases, ${results.filter((r) => r.ok).length} passam`);
