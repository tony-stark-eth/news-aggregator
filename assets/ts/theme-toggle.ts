/**
 * Colour scheme: "System" follows prefers-color-scheme (no data-theme attribute, daisyUI's darkTheme
 * applies in dark mode), "Light" and "Dark" pin one of the two themes of tailwind.config.js.
 * The inline script in base.html.twig applies the stored choice before the first paint.
 */
type ThemePreference = 'system' | 'light' | 'dark';
type Scheme = 'light' | 'dark';

const THEME_KEY = 'theme';

const THEMES: Record<Scheme, string> = { light: 'control-light', dark: 'control-dark' };

// base-200 of each theme: the browser UI colour (meta theme-color).
const THEME_COLORS: Record<Scheme, string> = { light: '#F3F4F6', dark: '#0E1116' };

const LABELS: Record<ThemePreference, string> = { system: 'System', light: 'Light', dark: 'Dark' };

// Presets of the six stock daisyUI themes the app offered before the redesign.
const LEGACY_THEMES: Record<string, Scheme> = {
    night: 'dark',
    dracula: 'dark',
    forest: 'dark',
    winter: 'light',
    lemonade: 'light',
    valentine: 'light',
};

function isPreference(value: string | undefined | null): value is ThemePreference {
    return value === 'system' || value === 'light' || value === 'dark';
}

function readPreference(): ThemePreference {
    const stored = localStorage.getItem(THEME_KEY);
    if (isPreference(stored)) {
        return stored;
    }
    const legacy = stored === null ? undefined : LEGACY_THEMES[stored];
    if (legacy !== undefined) {
        localStorage.setItem(THEME_KEY, legacy);
        return legacy;
    }

    return 'system';
}

function applyPreference(preference: ThemePreference): void {
    const root = document.documentElement;
    if (preference === 'system') {
        root.removeAttribute('data-theme');
    } else {
        root.setAttribute('data-theme', THEMES[preference]);
    }

    document.querySelectorAll<HTMLMetaElement>('meta[name="theme-color"]').forEach((meta) => {
        const scheme: Scheme = meta.dataset.scheme === 'light' ? 'light' : 'dark';
        meta.content = THEME_COLORS[preference === 'system' ? scheme : preference];
    });

    document.querySelectorAll<HTMLElement>('[data-theme-choice]').forEach((el) => {
        const active = el.dataset.themeChoice === preference;
        el.classList.toggle('active', active);
        el.setAttribute('aria-checked', active ? 'true' : 'false');
    });

    const label = document.getElementById('theme-current-label');
    if (label !== null) {
        label.textContent = LABELS[preference];
    }
}

applyPreference(readPreference());

document.querySelectorAll<HTMLElement>('[data-theme-choice]').forEach((el) => {
    el.addEventListener('click', () => {
        const choice = el.dataset.themeChoice;
        if (isPreference(choice)) {
            localStorage.setItem(THEME_KEY, choice);
            applyPreference(choice);
            (document.activeElement as HTMLElement | null)?.blur();
        }
    });
});
