// Renderiza as peças da divulgação no Chromium do Playwright.
//   node render.mjs stills 1,5,12         fotos do stories.html nos segundos pedidos (saida/stills)
//   node render.mjs video                  stories.html quadro a quadro para o ffmpeg (saida/stories-sem-audio.mp4)
//   node render.mjs carrossel              cada slide do carrossel.html em PNG (saida/carrossel)
//   node render.mjs email                  as imagens do e-mail (saida/email)
// PLAYWRIGHT_CORE aponta para o playwright-core se ele não estiver instalado ao lado.
import { spawn } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';

const dir = path.dirname(fileURLToPath(import.meta.url));
const pw = process.env.PLAYWRIGHT_CORE ? await import(pathToFileURL(path.join(process.env.PLAYWRIGHT_CORE, 'index.mjs')).href) : await import('playwright-core');
const { chromium } = pw.default ?? pw;
const exe = process.env.LOCALAPPDATA + '/ms-playwright/chromium-1243/chrome-win64/chrome.exe';
const browser = await chromium.launch({ executablePath: exe });
const out = path.join(dir, 'saida');
const mode = process.argv[2] || 'stills';

async function open(file, viewport) {
    const page = await browser.newPage({ viewport, deviceScaleFactor: 1 });
    page.on('pageerror', (e) => console.error('PAGE ERROR', e.message));
    await page.goto(pathToFileURL(path.join(dir, file)).href);
    await page.evaluate(async () => { await document.fonts.ready; await Promise.all([...document.images].map((i) => (i.complete ? 0 : new Promise((r) => (i.onload = i.onerror = r))))); });
    return page;
}
const settle = (page) => page.evaluate(() => new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r))));

if (mode === 'stills' || mode === 'video') {
    const page = await open('stories.html', { width: 1080, height: 1920 });
    await page.evaluate(() => window.init());
    if (mode === 'stills') {
        const times = (process.argv[3] || '2.5,6.5,10.5,14.5,18.5,24.5,29.5,33').split(',').map(Number);
        fs.mkdirSync(path.join(out, 'stills'), { recursive: true });
        for (const t of times) {
            await page.evaluate((t) => window.seek(t), t); await settle(page);
            await page.screenshot({ path: path.join(out, 'stills', `t${t.toFixed(2)}.png`) });
        }
    } else {
        const fps = 30;
        const n = Math.round((await page.evaluate(() => window.DURATION)) * fps);
        const ff = spawn('ffmpeg', ['-y', '-v', 'error', '-f', 'image2pipe', '-framerate', String(fps), '-i', '-', '-c:v', 'libx264', '-preset', 'medium', '-crf', '18', '-pix_fmt', 'yuv420p', path.join(out, 'stories-sem-audio.mp4')], { stdio: ['pipe', 'inherit', 'inherit'] });
        for (let i = 0; i < n; i++) {
            await page.evaluate((t) => window.seek(t), i / fps); await settle(page);
            const buf = await page.screenshot({ type: 'png' });
            if (!ff.stdin.write(buf)) await new Promise((r) => ff.stdin.once('drain', r));
            if (i % 90 === 0) console.log('quadro', i, '/', n);
        }
        ff.stdin.end();
        await new Promise((r) => ff.on('close', r));
    }
} else if (mode === 'carrossel' || mode === 'email') {
    const page = await open('carrossel.html', { width: 1200, height: 1400 });
    await page.evaluate(() => window.init && window.init());
    const sel = mode === 'carrossel' ? '.slide' : '.mail';
    const folder = path.join(out, mode);
    fs.mkdirSync(folder, { recursive: true });
    const items = await page.$$(sel);
    for (const item of items) {
        const name = await item.getAttribute('data-name');
        await item.screenshot({ path: path.join(folder, name + '.png') });
        console.log(name);
    }
}
await browser.close();
