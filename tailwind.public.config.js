import base from './tailwind.config.js';

/**
 * Tailwind das páginas públicas em Blade (landing, /leis, /estudos). Mesmo tema do site (tom
 * papel, brand, xp, modo escuro pela classe .dark), mas só lê as views públicas e não guarda as
 * classes mz-* que ninguém usa: o CSS sai pequeno, e é o único arquivo que essas páginas carregam.
 *
 * @type {import('tailwindcss').Config}
 */
export default {
    ...base,
    safelist: [],
    content: ['./resources/views/layouts/public.blade.php', './resources/views/public/**/*.blade.php'],
    theme: {
        ...base.theme,
        extend: {
            ...base.theme.extend,
            fontFamily: {
                // Instrument Sans no texto (a do site) e Poppins nos títulos (a da landing antiga).
                // Chegam depois da página (ver o layout); até lá, a fonte do aparelho
                sans: ['"Instrument Sans"', 'system-ui', '-apple-system', '"Segoe UI"', 'Roboto', 'Arial', 'sans-serif'],
                display: ['Poppins', '"Instrument Sans"', 'system-ui', '-apple-system', '"Segoe UI"', 'Roboto', 'Arial', 'sans-serif'],
                // Só o texto corrido da lei, como no Planalto
                serif: ['Georgia', 'Cambria', '"Times New Roman"', 'serif'],
            },
        },
    },
};
