// Peças da interface do Memorize em HTML, usadas pelo vídeo (stories.html) e pelo carrossel (carrossel.html)

const PATHS = {
    battery: '<path d="m11 7-3 5h4l-3 5"/><path d="M14.856 6H16a2 2 0 0 1 2 2v8a2 2 0 0 1-2 2h-2.935"/><path d="M5.14 18H4a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h2.936"/><path d="M22 14v-4"/>',
    flame: '<path d="M8.5 14.5A2.5 2.5 0 0 0 11 12c0-1.38-.5-2-1-3-1.072-2.143-.224-4.054 2-6 .5 2.5 2 4.9 4 6.5 2 1.6 3 3.5 3 5.5a7 7 0 1 1-14 0c0-1.153.433-2.294 1-3a2.5 2.5 0 0 0 2.5 2.5z"/>',
    zap: '<path d="M4 14a1 1 0 0 1-.78-1.63l9.9-10.2a.5.5 0 0 1 .86.46l-1.92 6.02A1 1 0 0 0 13 10h7a1 1 0 0 1 .78 1.63l-9.9 10.2a.5.5 0 0 1-.86-.46l1.92-6.02A1 1 0 0 0 11 14z"/>',
    check: '<path d="M20 6 9 17l-5-5"/>',
    lock: '<rect x="4" y="11" width="16" height="10" rx="2.5"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
    timer: '<line x1="10" x2="14" y1="2" y2="2"/><line x1="12" x2="15" y1="14" y2="11"/><circle cx="12" cy="14" r="8"/>',
    plus: '<path d="M5 12h14"/><path d="M12 5v14"/>',
    minus: '<path d="M5 12h14"/>',
    x: '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
    clock: '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
    play: '<path d="M6 3 20 12 6 21 6 3z"/>',
    pause: '<rect x="14" y="4" width="4" height="16" rx="1"/><rect x="6" y="4" width="4" height="16" rx="1"/>',
    book: '<path d="M12 21V7"/><path d="m16 12 2 2 4-4"/><path d="M22 6V4a1 1 0 0 0-1-1h-5a4 4 0 0 0-4 4 4 4 0 0 0-4-4H3a1 1 0 0 0-1 1v13a1 1 0 0 0 1 1h6a3 3 0 0 1 3 3 3 3 0 0 1 3-3h6a1 1 0 0 0 1-1v-1.3"/>',
    video: '<rect x="2" y="4" width="20" height="16" rx="3"/><path d="m10 9 5 3-5 3z"/>',
    undo: '<path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/>',
    map: '<path d="M14.106 5.553a2 2 0 0 0 1.788 0l3.659-1.83A1 1 0 0 1 21 4.619v12.764a1 1 0 0 1-.553.894l-4.553 2.277a2 2 0 0 1-1.788 0l-4.212-2.106a2 2 0 0 0-1.788 0l-3.659 1.83A1 1 0 0 1 3 19.381V6.618a1 1 0 0 1 .553-.894l4.553-2.277a2 2 0 0 1 1.788 0z"/><path d="M15 5.764v15"/><path d="M9 3.236v15"/>',
    rows: '<rect width="18" height="18" x="3" y="3" rx="2"/><path d="M21 9H3"/><path d="M21 15H3"/>',
};

function icon(name, { size = 24, color = 'currentColor', fill = 'none', sw = 2.4, cls = '' } = {}) {
    return `<svg class="${cls}" width="${size}" height="${size}" viewBox="0 0 24 24" fill="${fill}" stroke="${color}" stroke-width="${sw}" stroke-linecap="round" stroke-linejoin="round">${PATHS[name]}</svg>`;
}

function el(tag, cls, html = '', style = '') {
    const e = document.createElement(tag);
    if (cls) e.className = cls;
    if (style) e.style.cssText = style;
    e.innerHTML = html;
    return e;
}

/* ---------- barra do topo */
function buildTopbar(screen, { energy = '18', streak = 12, xp = '1.240', plus = 'Seja Plus' } = {}) {
    const bar = el('div', 'topbar');
    const ep = el('span', 'epill', `${icon('battery', { size: 28, sw: 2.2 })}<b class="ev">${energy}</b>`);
    bar.append(
        ep,
        el('span', 'it', `${icon('flame', { color: '#f97316', fill: '#f97316', sw: 2 })}<span style="color:#f97316">${streak}</span>`),
        el('span', 'it', `${icon('zap', { color: '#3b82f6', fill: '#3b82f6', sw: 2 })}<span style="color:#1e4fae">${xp}</span>`),
        el('span', 'it', `${icon('plus', { color: '#d6438d', sw: 3.4, size: 26 })}<span style="color:#b02d72;font-weight:800">${plus}</span>`),
    );
    screen.append(bar);
    return { bar, pill: ep, value: ep.querySelector('.ev') };
}

/* ---------- mapa: cartão da etapa, quadrados na trilha e o Dia da prova */
const MAP_NODES = [0, 1, 2, 3, 4, 5].map((i) => ({ x: 292 + 128 * Math.sin(i * 0.95), y: 390 + i * 150 }));
const MAP_STATES = ['done', 'done', 'cur', 'lock', 'lock', 'lock'];
const MAP_EXAM = { x: 450, y: 1150 };
const RING = 2 * Math.PI * 30;

function buildMap(screen, { title = 'Constituição Federal', etapa = 'Etapa 1', current = '2/5' } = {}) {
    const NS = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(NS, 'svg');
    svg.setAttribute('width', 584); svg.setAttribute('height', 1224);
    svg.style.cssText = 'position:absolute;left:0;top:0';
    screen.append(svg);

    const paths = [];
    for (let i = 0; i < MAP_NODES.length - 1; i++) {
        const p = MAP_NODES[i], q = MAP_NODES[i + 1];
        const path = document.createElementNS(NS, 'path');
        path.setAttribute('d', `M ${p.x} ${p.y} C ${p.x} ${p.y + 80} ${q.x} ${q.y - 80} ${q.x} ${q.y}`);
        path.setAttribute('fill', 'none');
        path.setAttribute('stroke', i < 2 ? '#bfe3c9' : '#e4ded2');
        path.setAttribute('stroke-width', 24);
        path.setAttribute('stroke-linecap', 'round');
        path.setAttribute('pathLength', 1);
        path.setAttribute('stroke-dasharray', '1 1');
        svg.append(path);
        paths.push(path);
    }
    const last = MAP_NODES[MAP_NODES.length - 1];
    const dots = document.createElementNS(NS, 'path');
    dots.setAttribute('d', `M ${last.x + 30} ${last.y} L ${MAP_EXAM.x - 30} ${MAP_EXAM.y}`);
    dots.setAttribute('fill', 'none');
    dots.setAttribute('stroke', '#cdb6ea');
    dots.setAttribute('stroke-width', 20);
    dots.setAttribute('stroke-linecap', 'round');
    dots.setAttribute('stroke-dasharray', '0 40');
    svg.append(dots);

    const card = el('div', 'secard', `<p class="k">${etapa}</p><p class="t">${title}</p><div class="bar"><i></i></div>`, 'top:144px');
    screen.append(card);

    const nodes = MAP_NODES.map((pt, i) => {
        const st = MAP_STATES[i];
        let n;
        if (st === 'done') n = el('div', 'node n-done', `<span class="face">${icon('check', { color: '#fff', sw: 3.6, cls: 'ic' })}</span>`);
        else if (st === 'lock') n = el('div', 'node n-lock', `<span class="face">${icon('lock', { color: '#b5ad9f', sw: 2.6, cls: 'ic' })}</span>`);
        else
            n = el(
                'div',
                'node n-cur',
                `<span class="frame"></span><span class="face"><svg viewBox="0 0 80 80"><circle cx="40" cy="40" r="30" fill="none" stroke="#1d4ed8" stroke-width="7"/><circle class="ring" cx="40" cy="40" r="30" fill="none" stroke="#fff" stroke-width="7" stroke-linecap="round" stroke-dasharray="${RING}" stroke-dashoffset="${RING}" transform="rotate(-90 40 40)"/></svg><b>${current}</b></span>`,
            );
        n.style.left = pt.x + 'px';
        n.style.top = pt.y + 'px';
        screen.append(n);
        return n;
    });
    const exam = el('div', 'node n-exam', `<span class="face">${icon('timer', { color: '#fff', sw: 2.6, cls: 'ic' })}</span>`, `left:${MAP_EXAM.x}px;top:${MAP_EXAM.y}px`);
    screen.append(exam);
    const tag = el('div', 'tag', 'Dia da prova', `left:${MAP_EXAM.x - 92}px;top:${MAP_EXAM.y - 118}px`);
    screen.append(tag);
    const cur = nodes[MAP_STATES.indexOf('cur')];
    return { svg, paths, dots, card, bar: card.querySelector('.bar i'), nodes, exam, tag, cur, ring: cur.querySelector('.ring') };
}
function setRing(ring, k) {
    ring.setAttribute('stroke-dashoffset', RING * (1 - k));
}

/* ---------- desafio do quadrado: resumo, depois a questão */
const SUMMARY_HTML = `
<span class="pill-soft" style="background:var(--purple-soft);color:var(--purple-edge)">Resumo</span>
<div class="md" style="margin-top:22px">
<h3>Inviolabilidade do domicílio</h3>
<p>A <b>casa é asilo inviolável</b> do indivíduo: ninguém entra sem o consentimento do morador. As exceções são só quatro:</p>
<ul><li><b>flagrante delito</b>;</li><li><b>desastre</b>;</li><li>para <b>prestar socorro</b>;</li><li><b>durante o dia</b>, por ordem judicial.</li></ul>
<p style="margin-top:14px">À noite, nem com ordem do juiz.</p>
</div>`;

function buildChallenge(screen) {
    // Topo do desafio: fechar, progresso roxo e o nome
    screen.append(
        el('div', 'abs', icon('x', { size: 34, color: '#78726a' }), 'left:34px;top:54px'),
        el('div', 'abs', '<i class="cprog" style="display:block;height:100%;width:8%;border-radius:11px;background:var(--purple)"></i>', 'left:92px;top:60px;width:440px;height:22px;border-radius:11px;background:var(--line)'),
        el('p', 'abs', 'Desafio do quadrado · Constituição', 'left:34px;top:112px;font-size:22px;color:var(--muted);font-weight:600'),
    );
    const sum = el('div', 'abs', SUMMARY_HTML, 'left:34px;right:34px;top:170px');
    const go = el('div', 'btn btn-main', 'Ir para as questões', 'left:34px;right:34px;top:900px');
    const q = el(
        'div',
        'abs',
        `<div style="display:flex;justify-content:space-between;align-items:center">
            <b style="font-size:26px">Questão 1 de 6</b>
            <span class="pill-soft" style="background:var(--purple-soft);color:var(--purple-edge)">Estilo Cebraspe</span>
         </div>
         <p style="margin-top:22px;font-size:24px;color:var(--muted);font-weight:600">Julgue o item a seguir.</p>
         <p style="margin-top:12px;font-size:33px;line-height:1.5;font-weight:600">Com ordem judicial, a polícia pode entrar na casa de alguém durante a noite, mesmo sem o consentimento do morador.</p>`,
        'left:34px;right:34px;top:170px',
    );
    const certo = el('div', 'choice', '<span class="l">C</span>Certo', 'top:660px');
    const errado = el('div', 'choice', '<span class="l">E</span>Errado', 'top:784px');
    const verify = el('div', 'btn btn-off', 'Verificar', 'left:34px;right:34px;top:1080px');
    const result = el(
        'div',
        'result',
        `<div class="hd"><div class="ok">${icon('check', { size: 38, color: '#fff', sw: 3.2 })}</div><b class="t">Muito bem!</b><span class="xp" style="font-size:34px;margin-left:8px">${icon('zap', { size: 32, color: '#3b82f6', fill: '#3b82f6', sw: 2 })}+15 XP</span></div>
         <p style="position:absolute;left:34px;right:34px;top:116px;font-size:25px;line-height:1.5;color:var(--green-ink)">Só durante o dia (art. 5º, XI). À noite, a ordem do juiz não basta.</p>
         <div class="btn" style="left:34px;right:34px;top:214px;height:80px;background:var(--green-edge);box-shadow:0 7px 0 #1d5f38;color:#fff;font-size:30px">Continuar</div>`,
        'top:1224px;height:330px',
    );
    const qwrap = el('div', 'abs', '', 'left:0;top:0;width:584px;height:1224px');
    qwrap.append(q, certo, errado, verify);
    const swrap = el('div', 'abs', '', 'left:0;top:0;width:584px;height:1224px');
    swrap.append(sum, go);
    screen.append(swrap, qwrap, result);
    return { swrap, qwrap, go, certo, errado, verify, result, prog: screen.querySelector('.cprog') };
}

/* ---------- leitura guiada */
const READING_TEXT =
    'A casa é asilo inviolável do indivíduo: ninguém nela pode entrar sem o consentimento do morador. As exceções são o flagrante delito, o desastre, a prestação de socorro e, durante o dia, a ordem judicial. À noite, nem com ordem do juiz.';

function buildReading(host, text = READING_TEXT) {
    const words = [];
    text.split(' ').forEach((w, i) => {
        if (i) host.append(document.createTextNode(' '));
        const s = el('span', 'rw', w);
        host.append(s);
        words.push(s);
    });
    return words;
}
// Janela de leitura como a do app: 1 palavra antes e 8 depois da atual
function setReading(words, pos) {
    words.forEach((w, i) => {
        w.className = 'rw' + (i === pos ? ' cur on' : i >= pos - 1 && i <= pos + 8 ? ' on' : i < pos ? ' done' : '');
    });
}

/* ---------- fase: texto da lei com lacunas, banco de palavras e o Verificar */
function buildPhase(screen, { energy = '17' } = {}) {
    const pill = el('span', 'epill', `${icon('battery', { size: 28, sw: 2.2 })}<b class="ev">${energy}</b>`, 'position:absolute;left:446px;top:46px');
    screen.append(
        el('div', 'abs', icon('x', { size: 34, color: '#78726a' }), 'left:34px;top:52px'),
        el('div', 'abs', '<i class="pprog" style="display:block;height:100%;width:30%;border-radius:11px;background:var(--green-edge)"></i>', 'left:92px;top:58px;width:320px;height:22px;border-radius:11px;background:var(--line)'),
        pill,
        el('p', 'abs', 'Constituição Federal · Passo 2 de 5', 'left:34px;top:112px;font-size:22px;color:var(--muted);font-weight:600'),
        el('p', 'law faded', '<b>Parágrafo único.</b> Todo o poder emana do povo, que o exerce por meio de representantes eleitos ou diretamente, nos termos desta Constituição.', 'top:160px'),
    );
    const law = el(
        'p',
        'law',
        '<b>Art. 5º</b> Todos são iguais perante a <span class="gap" id="g1" style="width:96px">(...)</span>, sem distinção de qualquer natureza, garantindo-se aos brasileiros e aos estrangeiros residentes no País a inviolabilidade do direito à <span class="gap" id="g2" style="width:122px">(...)</span>, à liberdade, à igualdade, à segurança e à propriedade.',
        'top:430px',
    );
    screen.append(law, el('div', 'abs', '', 'left:0;right:0;top:964px;height:2px;background:var(--line)'));
    const bankWords = [
        { w: 'vida', x: 34 },
        { w: 'honra', x: 158 },
        { w: 'lei', x: 302 },
        { w: 'justiça', x: 394 },
    ];
    const bank = bankWords.map((b) => {
        const slot = el('div', 'slot', '', `left:${b.x}px;top:1000px`);
        const chip = el('div', 'chip', b.w, `left:${b.x}px;top:1000px`);
        screen.append(slot, chip);
        return { ...b, slot, chip };
    });
    screen.append(el('div', 'btn btn-white', `${icon('undo', { size: 28 })}Limpar`, 'left:34px;top:1100px;width:200px'));
    const verify = el('div', 'btn btn-off', 'Verificar', 'left:330px;top:1100px;width:220px');
    const result = el(
        'div',
        'result',
        `<div class="hd"><div class="ok">${icon('check', { size: 38, color: '#fff', sw: 3.2 })}</div><b class="t">Muito bem!</b></div>
         <div class="btn" style="left:34px;right:34px;top:130px;height:80px;background:var(--green-edge);box-shadow:0 7px 0 #1d5f38;color:#fff;font-size:30px">Continuar</div>`,
        'top:1224px;height:300px',
    );
    screen.append(verify, result);
    bank.forEach((b) => (b.slot.style.width = b.chip.offsetWidth + 'px'));
    return { law, bank, verify, result, pill, value: pill.querySelector('.ev'), g1: screen.querySelector('#g1'), g2: screen.querySelector('#g2'), prog: screen.querySelector('.pprog') };
}

/* ---------- bateria grande (SVG) */
function batterySvg(id = 'bat') {
    return `<svg id="${id}" viewBox="0 0 540 280" width="540" height="280">
        <rect class="bfill" x="38" y="38" width="0" height="204" rx="22" fill="#3fb36b"/>
        <rect x="14" y="14" width="472" height="252" rx="48" fill="none" stroke="#2b2925" stroke-width="22"/>
        <rect x="498" y="98" width="30" height="84" rx="12" fill="#2b2925"/>
        <path class="bbolt" d="M268 54 L196 150 H262 L232 228 L322 124 H256 L290 54 Z" fill="#2b2925" stroke="#2b2925" stroke-width="8" stroke-linejoin="round"/>
    </svg>`;
}
