/**
 * Tailwind CSS build of the UI (replaces the Tailwind Play CDN and the daisyUI CDN stylesheet).
 * Output: assets/styles/tailwind.css (build output, not in the repository) — `make css-build`.
 * Classes are found by scanning the files below; build class names whole, never as `'btn-' ~ x`.
 *
 * @type {import('tailwindcss').Config}
 */
const defaultTheme = require('tailwindcss/defaultTheme');

// Shape tokens shared by both themes (redesign variant B, "Control Room": flat, small radii).
const shape = {
    '--rounded-box': '0.5rem',
    '--rounded-btn': '0.375rem',
    '--rounded-badge': '0.25rem',
    '--animation-btn': '0.15s',
    '--btn-focus-scale': '1',
    '--tab-radius': '0.375rem',
};

// Every text colour below passes WCAG AA (4.5:1) on base-100 and base-200 of its theme.
const controlDark = {
    'color-scheme': 'dark',
    primary: '#F0B44C',
    'primary-content': '#14110A',
    secondary: '#9BA4B0',
    'secondary-content': '#0E1116',
    accent: '#E58FB6',
    'accent-content': '#14110A',
    neutral: '#2A323D',
    'neutral-content': '#E6E9EE',
    'base-100': '#161B22',
    'base-200': '#0E1116',
    'base-300': '#232A33',
    'base-content': '#E6E9EE',
    info: '#5AB0F0',
    'info-content': '#0E1116',
    success: '#4CC38A',
    'success-content': '#0E1116',
    warning: '#F0B44C',
    'warning-content': '#14110A',
    error: '#F28B6B',
    'error-content': '#14110A',
    ...shape,
};

const controlLight = {
    'color-scheme': 'light',
    primary: '#8A5A00',
    'primary-content': '#FFFFFF',
    secondary: '#5B6573',
    'secondary-content': '#FFFFFF',
    accent: '#A33D6E',
    'accent-content': '#FFFFFF',
    neutral: '#E4E7EB',
    'neutral-content': '#1A1F26',
    'base-100': '#FFFFFF',
    'base-200': '#F3F4F6',
    'base-300': '#D9DEE4',
    'base-content': '#1A1F26',
    info: '#1F67A8',
    'info-content': '#FFFFFF',
    success: '#1B7A4B',
    'success-content': '#FFFFFF',
    warning: '#8A5A00',
    'warning-content': '#FFFFFF',
    error: '#B6401F',
    'error-content': '#FFFFFF',
    ...shape,
};

module.exports = {
    content: ['./templates/**/*.twig', './assets/ts/**/*.ts', './src/**/*.php'],
    // components/_stat_widget.html.twig builds `text-{{ color }}` from its `color` parameter.
    safelist: [{ pattern: /^text-(primary|secondary|accent|neutral|base-content|info|success|warning|error)$/ }],
    theme: {
        extend: {
            // Self-hosted in assets/fonts (assets/styles/tailwind.src.css).
            fontFamily: {
                sans: ['"IBM Plex Sans"', ...defaultTheme.fontFamily.sans],
                mono: ['"IBM Plex Mono"', ...defaultTheme.fontFamily.mono],
            },
        },
    },
    plugins: [require('daisyui')],
    daisyui: {
        // Without a data-theme attribute the page follows prefers-color-scheme: the first theme is the
        // default, darkTheme applies when the system is dark (assets/ts/theme-toggle.ts, "System").
        themes: [{ 'control-light': controlLight }, { 'control-dark': controlDark }],
        darkTheme: 'control-dark',
        logs: false,
    },
};
