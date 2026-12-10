// Renderiza o reels da Black Friday no Chromium do Playwright (o mesmo do vídeo da nova versão).
//   node render.mjs stills 1.5,5,10        fotos do reels.html nos segundos pedidos (saida/stills)
//   node render.mjs video                  reels.html quadro a quadro para o ffmpeg (saida/reels-sem-audio.mp4)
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

const page = await browser.newPage({ viewport: { width: 1080, height: 1920 }, deviceScaleFactor: 1 });
page.on('pageerror', (e) => console.error('PAGE ERROR', e.message));
await page.goto(pathToFileURL(path.join(dir, 'reels.html')).href);
await page.evaluate(async () => {
    await document.fonts.ready;
    await Promise.all([...document.images].map((i) => (i.complete ? 0 : new Promise((r) => (i.onload = i.onerror = r)))));
});
await page.evaluate(() => window.init());
const settle = () => page.evaluate(() => new Promise((r) => requestAnimationFrame(() => requestAnimationFrame(r))));

if (mode === 'stills') {
    const times = (process.argv[3] || '1.5,4,5.8,7.5,11.5,15,18.5').split(',').map(Number);
    fs.mkdirSync(path.join(out, 'stills'), { recursive: true });
    for (const t of times) {
        await page.evaluate((t) => window.seek(t), t);
        await settle();
        await page.screenshot({ path: path.join(out, 'stills', `t${t.toFixed(2)}.png`) });
    }
} else {
    const fps = 30;
    const n = Math.round((await page.evaluate(() => window.DURATION)) * fps);
    fs.mkdirSync(out, { recursive: true });
    const ff = spawn('ffmpeg', ['-y', '-v', 'error', '-f', 'image2pipe', '-framerate', String(fps), '-i', '-', '-c:v', 'libx264', '-preset', 'medium', '-crf', '18', '-pix_fmt', 'yuv420p', path.join(out, 'reels-sem-audio.mp4')], {
        stdio: ['pipe', 'inherit', 'inherit'],
    });
    for (let i = 0; i < n; i++) {
        await page.evaluate((t) => window.seek(t), i / fps);
        await settle();
        const buf = await page.screenshot({ type: 'png' });
        if (!ff.stdin.write(buf)) await new Promise((r) => ff.stdin.once('drain', r));
        if (i % 90 === 0) console.log('quadro', i, '/', n);
    }
    ff.stdin.end();
    await new Promise((r) => ff.on('close', r));
}
await browser.close();
