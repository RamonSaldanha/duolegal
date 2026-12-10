# Reels da Black Friday

20,6 s, 1080x1920, 30 fps, com trilha. Entre as cenas, a passagem de marca-texto do fim de fase do jogo (quatro riscos que cobrem a tela e saem pela direita). O que importa fica entre y=220 e y=1500, fora do que o Instagram cobre no topo e no pé.

Cenas: o raio azul do combo de quem assina (a tela pisca, os raios cruzam e as faíscas estouram), BLACK FRIDAY batendo na tela com as letras do combo, a lacuna do "Art. 1º Fica concedido ___ de desconto" completada com 30%, os três planos com o preço descendo até o da Black Friday, "Seja Plus" com as vantagens e o fim "Só até quarta, 2/12".

## Como refazer

Precisa do Chromium do Playwright (`%LOCALAPPDATA%/ms-playwright/chromium-1243`), do `playwright-core` (aponte `PLAYWRIGHT_CORE` para a pasta dele se não estiver instalado ao lado) e do ffmpeg.

- `node render.mjs stills 1.5,5.6,11.8` tira fotos nesses segundos (`saida/stills`).
- `node render.mjs video` gera `saida/reels-sem-audio.mp4`.
- `python audio.py` gera `saida/trilha.wav`. Se mudar os tempos das cenas em `reels.html`, mude os de cá também.
- Juntar: `ffmpeg -i saida/reels-sem-audio.mp4 -i saida/trilha.wav -c:v copy -c:a aac -b:a 192k -shortest -movflags +faststart saida/memorize-black-friday-reels.mp4`.

`ui.css` é cópia do de `docs/divulgacao-nova-versao`. `a/nomeado-*.png` são os quadros de `public/img/premium-nomeado.gif`.

## Legenda

Art. 1º Fica concedido 30% de desconto em todos os planos do Plus.

É a Black Friday do Memorize Direito: mensal por R$ 8,39, trimestral por R$ 21,40 e anual por R$ 75,54 (R$ 6,30 por mês). O desconto já vem aplicado na página, sem cupom.

Com o Plus você tem energia infinita, cada combo vale XP, todas as legislações e nada de anúncios. Garantia de 7 dias.

Só até quarta, 2/12, às 23h59. Link na bio.

O desconto vale na primeira cobrança; a renovação volta ao preço normal.

#blackfriday #direito #oab #concursos #estudantededireito #memorizedireito
