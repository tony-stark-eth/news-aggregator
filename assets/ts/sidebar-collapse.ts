/**
 * Collapses the sidebar to a rail (from lg, see assets/styles/app.css). The state is a class on <html>,
 * which the inline script of base.html.twig sets before the first paint from the same storage key.
 */
const STORAGE_KEY = 'sidebar-collapsed';
const COLLAPSED_CLASS = 'sidebar-collapsed';

function setCollapsed(collapsed: boolean): void {
    try {
        localStorage.setItem(STORAGE_KEY, String(collapsed));
    } catch {
        // Private mode without storage: the state lasts for this page only.
    }
}

function applyState(toggle: HTMLElement, collapsed: boolean): void {
    document.documentElement.classList.toggle(COLLAPSED_CLASS, collapsed);
    toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    const label = toggle.querySelector<HTMLElement>('[data-sidebar-toggle-label]');
    if (label !== null) {
        label.textContent = collapsed ? 'Expand' : 'Collapse';
    }
}

function init(): void {
    const toggle = document.querySelector<HTMLElement>('[data-sidebar-toggle]');
    if (toggle === null) {
        return;
    }

    applyState(toggle, document.documentElement.classList.contains(COLLAPSED_CLASS));

    requestAnimationFrame(() => {
        document.documentElement.classList.add('sidebar-ready');
    });

    toggle.addEventListener('click', () => {
        const collapsed = !document.documentElement.classList.contains(COLLAPSED_CLASS);
        setCollapsed(collapsed);
        applyState(toggle, collapsed);
    });
}

init();
