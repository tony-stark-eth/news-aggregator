/**
 * The dashboard's Subscribe menu (templates/dashboard/_filter_bar.html.twig): closes on a click outside it and on
 * Escape, like the Mood menu.
 */

function openMenu(): HTMLDetailsElement | null {
    return document.querySelector<HTMLDetailsElement>('details[data-subscribe][open]');
}

document.addEventListener('click', (event: Event) => {
    const menu = openMenu();
    if (menu && !menu.contains(event.target as Node)) {
        menu.open = false;
    }
});

document.addEventListener('keydown', (event: KeyboardEvent) => {
    const menu = openMenu();
    if (event.key === 'Escape' && menu) {
        menu.open = false;
        menu.querySelector<HTMLElement>('summary')?.focus();
    }
});
