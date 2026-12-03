/**
 * A link to a closed daisyUI collapse (checkbox variant, e.g. the sections of the pipeline page) opens it:
 * the browser scrolls to the target, but only the checkbox decides whether its content is shown.
 */
function openCollapse(hash: string): void {
    if (hash.length < 2) {
        return;
    }
    const target = document.getElementById(decodeURIComponent(hash.slice(1)));
    const toggle = target?.classList.contains('collapse')
        ? target.querySelector<HTMLInputElement>(':scope > input[type="checkbox"]')
        : null;
    if (toggle) {
        toggle.checked = true;
    }
}

document.addEventListener('click', (event: Event) => {
    const link = (event.target as HTMLElement).closest<HTMLAnchorElement>('a[href^="#"]');
    if (link) {
        openCollapse(link.hash);
    }
});
window.addEventListener('hashchange', () => openCollapse(window.location.hash));
openCollapse(window.location.hash);
