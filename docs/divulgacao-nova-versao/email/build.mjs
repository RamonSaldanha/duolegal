// Gera o e-mail da nova versão no formato do editor do Brevo (YAML) e uma prévia em HTML
// a partir das mesmas linhas, para revisar o visual.
//
//   node email/build.mjs        (grava em saida/email)
//
// As duas imagens (saida/email/email-topo.png e email-leitura.png, geradas por
// `node render.mjs email`) entram no editor do Brevo no lugar dos espaços reservados.

import { randomUUID } from 'node:crypto';
import { mkdirSync, writeFileSync } from 'node:fs';

const OUT = new URL('../saida/email/', import.meta.url);
mkdirSync(OUT, { recursive: true });

// ---------------------------------------------------------------- cores (as do jogo)

const INK = '#2B2925';
const TEXT = '#47433C';
const MUTED = '#78726A';
const PAPER = '#F4F1EA';
const LINE = '#E4DED2';
const YELLOW = '#EFC12F';
const YELLOW_EDGE = '#B38C17';
const MARK = '#F3D873';
const GREEN = '#2B8A52';
const BLUE = '#3B82F6';
const PURPLE = '#8B5CC7';
const PLUS = '#D6438D';
const FONT = "font-family:'Instrument Sans','Trebuchet MS',Helvetica,Arial,sans-serif;";
const FONT_LIST = "'Instrument Sans','Trebuchet MS',helvetica,sans-serif";

const SIDE = '32px';
const SIDE_MOBILE = '20px';
const APP = 'https://memorizedireito.com';

// Ficha preenchida, como as lacunas completas da fase.
const filled = (word) =>
    `<span style="display:inline-block; background-color:#FFFFFF; color:${INK}; padding:0 12px; border-radius:10px; border:2px solid #DCD6CA; border-bottom:4px solid #DCD6CA; line-height:1.3;">${word}</span>`;

// Botão 3D, do jeito dos botões do jogo.
const button = (label, href, bg = YELLOW, edge = YELLOW_EDGE, color = INK) =>
    `<a href="${href}" style="display:inline-block; background-color:${bg}; color:${color}; ${FONT} font-size:18px; font-weight:700; line-height:1.2; text-decoration:none; padding:16px 30px; border-radius:14px; border-bottom:5px solid ${edge};">${label}</a>`;

const p = (html, style = '') => `<p style="margin:0; ${FONT} ${style}">${html}</p>`;

// Marca-texto atrás da palavra.
const mark = (html) => `<span style="background-color:${MARK}; padding:0 4px;">${html}</span>`;

// Cartão de cada novidade: número, título e texto, com a base colorida.
const feature = (n, color, title, body) =>
    `<div style="background-color:#FFFFFF; border:2px solid ${LINE}; border-bottom:6px solid ${color}; border-radius:20px; padding:22px 22px 24px;">` +
    `<table role="presentation" cellpadding="0" cellspacing="0" style="border-collapse:collapse;"><tr>` +
    `<td valign="middle" style="width:44px; padding-right:14px;"><span style="display:inline-block; width:40px; height:40px; line-height:40px; text-align:center; border-radius:20px; background-color:${INK}; color:${YELLOW}; ${FONT} font-size:19px; font-weight:700;">${n}</span></td>` +
    `<td valign="middle">${p(title, `font-size:21px; line-height:1.3; font-weight:700; color:${INK};`)}</td>` +
    `</tr></table>` +
    p(body, `font-size:16px; line-height:1.6; color:${TEXT}; margin-top:12px;`) +
    `</div>`;

// ---------------------------------------------------------------- blocos do Brevo

const nid = () => randomUUID();
const meta = { customBlockId: null, isCustomBlock: null, moduleName: null, sidebarSection: null, 'sync-module-id': null, thumbnail: null };

function text(html, layout = {}) {
    return { ...meta, id: nid(), title: null, type: 'text', layout: { '320px': { width: '100%' }, default: { width: '100%', ...layout } }, content: html };
}

function image({ id = nid(), src, alt, width, mobileWidth, height, align = 'left', radius = '0px', imgSize }) {
    return {
        ...meta,
        id,
        title: null,
        type: 'image',
        layout: {
            '320px': { width: mobileWidth },
            default: { align, 'canvas-height': height, dynamic: false, embed: false, 'img-border-radius': radius, ...(imgSize ? { imgSize } : {}), width },
        },
        content: { alt, src },
    };
}

function column(blocks, padding = ['0px', '0px']) {
    return {
        ...meta,
        id: nid(),
        isEmpty: false,
        title: null,
        type: 'grid-column',
        layout: { '320px': [], default: { 'padding-left': padding[0], 'padding-right': padding[1], valign: 'top' } },
        content: blocks,
    };
}

function row(title, columns, { id = nid(), background, top, bottom, side = SIDE, sideMobile = SIDE_MOBILE, fullWidth = false, dist = '100', gutter = '0px' } = {}) {
    return {
        ...meta,
        dist,
        gutter,
        id,
        title,
        type: 'grid-row',
        layout: {
            '320px': { 'padding-left': sideMobile, 'padding-right': sideMobile },
            default: {
                align: 'center',
                ...(background ? { 'background-color': background } : {}),
                'full-width': fullWidth,
                'padding-bottom': bottom,
                'padding-left': side,
                'padding-right': side,
                'padding-top': top,
                valign: 'top',
                width: '100%',
            },
        },
        content: columns,
    };
}

// ---------------------------------------------------------------- conteúdo

const FEATURES = [
    [
        GREEN,
        'Mapa novo',
        'Um mapa com etapas e quadrados. Cada quadrado junta as fases de um trecho da lei, e cada etapa termina no Dia da prova, uma prova com tempo para testar tudo o que você estudou.',
    ],
    [
        PURPLE,
        'Novos desafios',
        'O último passo de cada quadrado é um desafio: um resumo didático do trecho da lei e até 6 questões inéditas no estilo Cebraspe, FGV, FCC e Vunesp.',
    ],
    [
        BLUE,
        'Leitura dinâmica',
        'A leitura guiada ilumina o resumo no ritmo que você escolher (em blocos de palavras ou linha a linha). Você aprende a ler mais rápido enquanto aprende a lei.',
    ],
    [
        YELLOW_EDGE,
        'Energia que recarrega',
        'A energia volta sozinha (+1 por hora, até encher os 25) e 3 acertos seguidos devolvem energia. Um anúncio dá +3, e no Dia da prova ela chega a 50. Tudo isso sem o Plus.',
    ],
    [
        '#F97316',
        'Jogabilidade melhor',
        'Combo com raio na tela, som de acerto e a energia voltando enquanto você joga. Ficou mais rápido (e mais gostoso) seguir de fase em fase.',
    ],
];

const rows = [
    // A logo do e-mail de sempre (mesmos ids e imagem).
    row(
        'Logo',
        [
            {
                ...column([
                    image({
                        id: '1e127454-853c-4089-8403-91b320da5612',
                        src: 'https://img.mailinblue.com/7793425/images/content_library/original/6892d4d3e0117a2b4eeb50bc.png',
                        alt: 'Memorize Direito',
                        width: '170px',
                        mobileWidth: '150px',
                        height: '101px',
                        imgSize: '7366',
                    }),
                ]),
                id: '64248570-0b27-462a-b363-f8b83e26a74b',
            },
        ],
        { id: '5fd2a2e6-1c98-4cb3-bf63-7d9ed605dd83', background: '#FFFFFF', top: '32px', bottom: '8px' },
    ),

    // Destaque: a novidade escrita como um artigo, com as lacunas preenchidas.
    row(
        'Hero - Artigo',
        [
            column([
                text(
                    `<p style="margin:0 0 22px 0;"><span style="display:inline-block; background-color:${YELLOW}; color:${INK}; ${FONT} font-size:14px; font-weight:700; line-height:1.2; padding:7px 14px; border-radius:999px;">Nova versão no ar</span></p>` +
                        p(`Art. 1º Estudar a lei ficou mais ${filled('leve')} e bem mais ${filled('divertido')}.`, `font-size:30px; line-height:1.5; font-weight:700; color:${INK};`) +
                        p(
                            'O Memorize Direito ganhou um mapa novo, desafios com resumo e questões, leitura dinâmica, energia que recarrega e uma jogabilidade bem melhor. Veja o que mudou:',
                            `font-size:17px; line-height:1.6; color:${TEXT}; margin-top:20px;`,
                        ),
                ),
                text(`<p style="margin:0;">${button('Jogar a nova versão', `${APP}/play`)}</p>`, { 'padding-top': '26px' }),
            ]),
        ],
        { background: '#FFFFFF', top: '12px', bottom: '36px' },
    ),

    // Imagem do topo: troque no editor do Brevo por saida/email/email-topo.png.
    row(
        'Imagem - Telas novas',
        [
            column([
                image({
                    src: 'https://placehold.co/1200x760/EFC12F/2B2925/png?text=email-topo.png+(1200x760)',
                    alt: 'O mapa novo, um desafio e uma fase do Memorize Direito',
                    width: '536px',
                    mobileWidth: '280px',
                    height: '340px',
                    radius: '18px',
                    align: 'center',
                }),
            ]),
        ],
        { background: PAPER, top: '36px', bottom: '12px', fullWidth: true },
    ),

    row(
        'Novidades - Titulo',
        [column([text(p(`As ${mark('5 novidades')} desta versão`, `font-size:26px; line-height:1.3; font-weight:700; color:${INK};`))])],
        { background: PAPER, top: '24px', bottom: '8px', fullWidth: true },
    ),

    // Um cartão por novidade (a leitura dinâmica leva a segunda imagem logo depois).
    ...FEATURES.flatMap(([color, title, body], i) => {
        const card = row(`Novidade ${i + 1}`, [column([text(feature(i + 1, color, title, body))])], { background: PAPER, top: '10px', bottom: '10px', fullWidth: true });
        if (i !== 2) return [card];
        return [
            card,
            row(
                'Imagem - Leitura dinamica',
                [
                    column([
                        image({
                            src: 'https://placehold.co/1200x620/EFE6FA/643F96/png?text=email-leitura.png+(1200x620)',
                            alt: 'A leitura guiada iluminando o resumo palavra a palavra',
                            width: '536px',
                            mobileWidth: '280px',
                            height: '277px',
                            radius: '18px',
                            align: 'center',
                        }),
                    ]),
                ],
                { background: PAPER, top: '4px', bottom: '10px', fullWidth: true },
            ),
        ];
    }),

    row(
        'Novidades - Botao',
        [column([text(`<p style="margin:0; text-align:center;">${button('Abrir o mapa novo', `${APP}/play`)}</p>`)])],
        { background: PAPER, top: '22px', bottom: '44px', fullWidth: true },
    ),

    // O Plus: uma faixa curta, sem tirar o foco das novidades.
    row(
        'Plus',
        [
            column([
                text(
                    `<p style="margin:0 0 16px 0;"><span style="display:inline-block; background-color:${PLUS}; color:#FFFFFF; ${FONT} font-size:14px; font-weight:700; line-height:1.2; padding:7px 14px; border-radius:999px;">+ Plus</span></p>` +
                        p('Parágrafo único. Quem assina o Plus joga com energia infinita, e cada combo ainda rende +5 XP.', 'font-size:24px; line-height:1.4; font-weight:700; color:#FFFFFF;') +
                        p('Para quem quer estudar sem parar, fase atrás de fase.', 'font-size:17px; line-height:1.6; color:#D8D2C6; margin-top:10px;'),
                ),
                text(`<p style="margin:0;">${button('Conhecer o Plus', `${APP}/subscription`, PLUS, '#A8306C', '#FFFFFF')}</p>`, { 'padding-top': '22px' }),
            ]),
        ],
        { background: INK, top: '40px', bottom: '44px', fullWidth: true },
    ),

    // O app Android.
    row(
        'App Android',
        [
            column([
                text(
                    p('Prefere estudar no celular?', `font-size:26px; line-height:1.3; font-weight:700; color:${INK};`) +
                        p(
                            'O app Android novo já tem tudo isso. Baixe direto no site (o arquivo é gratuito) e entre com a mesma conta.',
                            `font-size:17px; line-height:1.6; color:${INK}; margin-top:10px;`,
                        ),
                ),
                text(`<p style="margin:0;">${button('Baixar o app Android', `${APP}/#app-android`, INK, '#000000', '#FFFFFF')}</p>`, { 'padding-top': '22px' }),
            ]),
        ],
        { background: YELLOW, top: '40px', bottom: '44px', fullWidth: true },
    ),

    // Rodapé: a logo clara, contato e os links obrigatórios (mesmos ids).
    row(
        'Rodape',
        [
            column([
                image({
                    id: '8b48b42a-29d2-46f4-a6ce-9593d9a42a3e',
                    src: 'https://img.mailinblue.com/7793425/images/content_library/original/689376dde1e72a05477c574b.png',
                    alt: 'Memorize Direito',
                    width: '130px',
                    mobileWidth: '120px',
                    height: '78px',
                    imgSize: '7366',
                }),
                text(
                    p(
                        `<a href="mailto:contato@memorizedireito.com" style="color:#FFFFFF; text-decoration:none;">contato@memorizedireito.com</a>&nbsp;&nbsp;&nbsp;&nbsp;<a href="${APP}" style="color:#FFFFFF; text-decoration:none;">memorizedireito.com</a>&nbsp;&nbsp;&nbsp;&nbsp;<a href="https://www.instagram.com/memorizedireitoapp" style="color:#FFFFFF; text-decoration:none;">Instagram</a>`,
                        'font-size:14px; line-height:1.6; color:#FFFFFF;',
                    ) +
                        p('Você recebeu este e-mail porque tem uma conta no Memorize Direito.', 'font-size:13px; line-height:1.6; color:#B5AD9F; margin-top:14px;') +
                        p(
                            `<a href="${APP}/privacy-policy" style="color:#D8D2C6; text-decoration:underline;">Política de Privacidade</a>&nbsp;&nbsp;&nbsp;&nbsp;<a href="${APP}/terms" style="color:#D8D2C6; text-decoration:underline;">Termos de Uso</a>&nbsp;&nbsp;&nbsp;&nbsp;<a href="{{ unsubscribe }}" style="color:#D8D2C6; text-decoration:underline;">Descadastrar</a>`,
                            'font-size:13px; line-height:1.6; color:#D8D2C6; margin-top:6px;',
                        ),
                    { 'padding-top': '16px' },
                ),
            ]),
        ],
        { id: '8f114261-9587-4782-b59d-eaa2bc6fe1fe', background: '#1B1A17', top: '32px', bottom: '32px', fullWidth: true },
    ),
];

const email = {
    author: 'Memorize Direito',
    brandUpdateTime: '2025-03-22T10:00:00.000+02:00',
    brevo_settings: {
        category: 'marketing',
        sender_domain: 'memorizedireito.com',
        tags: ['nova-versao', 'mapa-novo', 'app'],
        template_id: 'memorize_direito_nova_versao',
    },
    campaignType: 'classic',
    fields: [],
    fieldsHistory: [],
    firstLoadSocialIcons: false,
    fonts: ['https://fonts.googleapis.com/css2?family=Instrument+Sans:wght@400;700&display=swap'],
    from_email: 'noreply@memorizedireito.com',
    from_name: 'Memorize Direito',
    hideSwapBanner: false,
    id: 'dfa0da71-467b-4e6c-8dbe-e68111ff3dee',
    name: 'memorize-direito-nova-versao',
    subject: 'Chegou a nova versão: mapa novo, desafios e energia que recarrega',
    ui: { showDeleteOption: false, showMoreOption: false },
    'user-hash': 'c954697b8131a8b8a6eaea560867915c',
    version: '3.0.1',
    body: {
        id: '9af47608-87f4-4c29-8ff6-d2bfe4e20595',
        type: 'body',
        layout: { '320px': [], default: { 'background-color': '#FFFFFF', direction: 'ltr', 'wrapper-width': '600px' } },
        content: [
            {
                'content-type': 'wrapper',
                ...meta,
                id: 'a9d72721-e59e-4c71-866d-7c00050c5c41',
                title: null,
                type: 'rows',
                layout: { '320px': [], default: { align: 'center', valign: 'top' } },
                content: rows,
            },
        ],
    },
    media: { '320px': { 'max-width': 600, 'min-width': 0 } },
    styles: {
        'compact-text': { properties: { color: TEXT, 'font-family': FONT_LIST, 'font-size': '15px', 'line-height': '1.4' }, title: 'Compact Text' },
        default: { properties: { color: TEXT, 'font-family': FONT_LIST, 'font-size': '17px', 'line-height': '1.6' }, title: 'Paragraph' },
        'default-button': {
            properties: {
                'background-color': YELLOW,
                'border-radius': '14px',
                'border-width': '0px',
                color: INK,
                'font-family': FONT_LIST,
                'font-size': '18px',
                'font-weight': 700,
                'remove-vml-button': 'optional',
                width: '50%',
            },
            title: 'Button',
        },
        'default-heading1': { properties: { color: INK, 'font-family': FONT_LIST, 'font-size': '30px' }, title: 'Heading 1' },
        'default-heading2': { properties: { color: INK, 'font-family': FONT_LIST, 'font-size': '24px' }, title: 'Heading 2' },
    },
};

// ---------------------------------------------------------------- YAML

// No mesmo estilo do export do Brevo: item de lista num "-" sozinho, com as
// chaves logo abaixo; objeto vazio vira [].
const scalar = (v) => {
    if (v === null) return 'null';
    if (typeof v === 'boolean' || typeof v === 'number') return String(v);
    return `'${String(v).replace(/'/g, "''")}'`;
};

function yaml(value, indent = 0) {
    const pad = ' '.repeat(indent);
    const lines = [];
    for (const [key, v] of Object.entries(value)) {
        const isEmpty = v !== null && typeof v === 'object' && Object.keys(v).length === 0;
        if (isEmpty) lines.push(`${pad}${key}: []`);
        else if (Array.isArray(v)) {
            lines.push(`${pad}${key}:`);
            for (const item of v) {
                if (item !== null && typeof item === 'object') lines.push(`${pad}  -`, yaml(item, indent + 4));
                else lines.push(`${pad}  - ${scalar(item)}`);
            }
        } else if (v !== null && typeof v === 'object') lines.push(`${pad}${key}:`, yaml(v, indent + 2));
        else lines.push(`${pad}${key}: ${scalar(v)}`);
    }
    return lines.join('\n');
}

writeFileSync(new URL('memorize-direito-nova-versao.yaml', OUT), yaml(email) + '\n');

// ---------------------------------------------------------------- prévia

// Aproximação da renderização do Brevo: cada linha é uma faixa (larga quando
// full-width), com as colunas lado a lado dentro dos 600px. Na prévia, as imagens
// já aparecem com os PNGs gerados.
const LOCAL = { 'email-topo': 'email-topo.png', 'email-leitura': 'email-leitura.png' };
function renderBlock(block) {
    const l = block.layout.default;
    if (block.type === 'text') return `<div style="padding-top:${l['padding-top'] ?? '0px'}; padding-bottom:${l['padding-bottom'] ?? '0px'};">${block.content}</div>`;
    const key = Object.keys(LOCAL).find((k) => block.content.src.includes(k));
    const src = key ? LOCAL[key] : block.content.src;
    return `<div style="text-align:${l.align};"><img src="${src}" alt="${block.content.alt}" width="${parseInt(l.width)}" style="display:inline-block; max-width:100%; height:auto; border-radius:${l['img-border-radius']};"></div>`;
}
function renderRow(r) {
    const l = r.layout.default;
    const weights = r.dist === '100' ? [12] : r.dist.split('-').map(Number);
    const cols = r.content
        .map((c, i) => `<td valign="top" width="${Math.round((100 * weights[i]) / 12)}%" style="padding-left:${c.layout.default['padding-left']}; padding-right:${c.layout.default['padding-right']};">${c.content.map(renderBlock).join('')}</td>`)
        .join('');
    const inner = `<table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:600px; max-width:100%; margin:0 auto; background-color:${l['background-color'] ?? 'transparent'};"><tr><td style="padding:${l['padding-top']} ${l['padding-right']} ${l['padding-bottom']} ${l['padding-left']};"><table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>${cols}</tr></table></td></tr></table>`;
    return `<div style="background-color:${l['full-width'] ? l['background-color'] : 'transparent'};">${inner}</div>`;
}
writeFileSync(
    new URL('previa.html', OUT),
    `<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Prévia: e-mail da nova versão</title>` +
        `<link rel="stylesheet" href="${email.fonts[0]}"><style>body{margin:0;background:#fff} td p{margin:0}</style></head><body>` +
        rows.map(renderRow).join('') +
        `</body></html>`,
);

console.log('ok:', rows.length, 'linhas');
