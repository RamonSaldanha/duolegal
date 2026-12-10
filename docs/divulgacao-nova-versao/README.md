# Divulgação da nova versão

O material da versão com o mapa novo: o vídeo dos stories, o carrossel do feed e o e-mail do Brevo. As novidades são cinco: o mapa novo, os desafios (resumo e questões), a leitura dinâmica, a energia que recarrega (mesmo sem o Plus) e a jogabilidade.

## O que sai em `saida/`

- `memorize-nova-versao-stories.mp4`: o vídeo dos stories (34,6 s, 1080x1920, 30 fps, com trilha).
- `carrossel/01-capa.png` a `07-jogue.png`: o carrossel do feed (1080x1350, na ordem).
- `email/memorize-direito-nova-versao.yaml`: o e-mail, no formato do editor do Brevo.
- `email/email-topo.png` e `email/email-leitura.png`: as imagens do e-mail. No Brevo, troque por elas os dois espaços reservados (o de cima e o que vem depois da leitura dinâmica).
- `email/previa.html`: a prévia do e-mail, já com as imagens.

## Como refazer

- `ui.css` e `ui.js`: as peças da interface (barra do topo, mapa, desafio, leitura guiada, fase e bateria), usadas pelo vídeo e pelo carrossel. Cores chapadas, sem degradê.
- `stories.html`: as cenas do vídeo. `window.seek(t)` desenha o quadro do segundo `t`, então cada quadro sai sempre igual.
- `carrossel.html`: os slides e as imagens do e-mail.
- `render.mjs`: abre as páginas no Chromium do Playwright (`%LOCALAPPDATA%/ms-playwright/chromium-1243`). Precisa do `playwright-core`; se não estiver instalado ao lado, aponte `PLAYWRIGHT_CORE` para a pasta dele.
  - `node render.mjs stills 2.5,6.5` tira fotos do vídeo nesses segundos.
  - `node render.mjs video` gera `saida/stories-sem-audio.mp4`.
  - `node render.mjs carrossel` e `node render.mjs email` geram os PNGs.
- `audio.py`: a trilha (batida sintetizada e os sons do app nos momentos das cenas), em `saida/trilha.wav`. Se mudar os tempos das cenas em `stories.html`, mude os de cá também.
- Juntar: `ffmpeg -i saida/stories-sem-audio.mp4 -i saida/trilha.wav -c:v copy -c:a aac -b:a 192k -shortest -movflags +faststart saida/memorize-nova-versao-stories.mp4`.
- `email/build.mjs`: gera o YAML e a prévia (`node email/build.mjs`). Os textos ficam nele.
