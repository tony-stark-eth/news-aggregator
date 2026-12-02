/**
 * Tailwind CSS build of the UI (replaces the Tailwind Play CDN and the daisyUI CDN stylesheet).
 * Output: assets/styles/tailwind.css (build output, not in the repository) — `make css-build`.
 * Classes are found by scanning the files below; build class names whole, never as `'btn-' ~ x`.
 *
 * @type {import('tailwindcss').Config}
 */
module.exports = {
    content: ['./templates/**/*.twig', './assets/ts/**/*.ts', './src/**/*.php'],
    // components/_stat_widget.html.twig builds `text-{{ color }}` from its `color` parameter.
    safelist: [{ pattern: /^text-(primary|secondary|accent|neutral|base-content|info|success|warning|error)$/ }],
    plugins: [require('daisyui')],
    daisyui: {
        // The presets of assets/ts/theme-toggle.ts; the first one is the default theme.
        themes: ['night', 'dracula', 'forest', 'winter', 'lemonade', 'valentine'],
        logs: false,
    },
};
