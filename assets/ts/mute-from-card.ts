/**
 * Muting from the article card's overflow menu (templates/components/_article_card.html.twig).
 *
 * The server answers with a toast (templates/mute_rule/_toast.html.twig) in #mute-toast. Its data-mute-target
 * ("source:7", "category:3") names the cards to hide: every card whose data-mute-source or data-mute-category
 * matches leaves the feed. Undo deletes the rule again and brings those cards back.
 */

function cardsFor(target: string): HTMLElement[] {
    return Array.from(document.querySelectorAll<HTMLElement>('[data-article-card]')).filter(
        (card) => card.dataset.muteSource === target || card.dataset.muteCategory === target,
    );
}

function closeMenus(except: Element | null = null): void {
    for (const menu of document.querySelectorAll<HTMLDetailsElement>('details[data-card-menu][open]')) {
        if (menu !== except) {
            menu.open = false;
        }
    }
}

function hideCards(toast: HTMLElement): void {
    const target = toast.dataset.muteTarget;
    if (target === undefined) {
        return;
    }

    for (const card of cardsFor(target)) {
        card.hidden = true;
        card.dataset.mutedBy = target;
    }
    // The menu that had the focus is gone with its card
    toast.querySelector<HTMLElement>('[data-mute-undo]')?.focus();
}

function restoreCards(toast: HTMLElement): void {
    const target = toast.dataset.muteTarget;
    if (target === undefined) {
        return;
    }

    const restored = Array.from(document.querySelectorAll<HTMLElement>('[data-article-card][data-muted-by]')).filter(
        (card) => card.dataset.mutedBy === target,
    );
    for (const card of restored) {
        card.hidden = false;
        delete card.dataset.mutedBy;
    }
    toast.remove();
    restored[0]?.querySelector<HTMLElement>('summary')?.focus();
}

document.addEventListener('click', (event: Event) => {
    const element = event.target as HTMLElement;
    closeMenus(element.closest('details[data-card-menu]'));

    if (element.closest('[data-mute-action]')) {
        closeMenus();
    }
    element.closest<HTMLElement>('[data-mute-dismiss]')?.closest('[data-mute-toast]')?.remove();
});

document.addEventListener('keydown', (event: KeyboardEvent) => {
    if (event.key !== 'Escape') {
        return;
    }
    const open = document.querySelector<HTMLDetailsElement>('details[data-card-menu][open]');
    if (open) {
        open.open = false;
        open.querySelector<HTMLElement>('summary')?.focus();
    }
});

document.body.addEventListener('htmx:load', (event: Event) => {
    const element = event.target as HTMLElement;
    const toast = element.matches('[data-mute-toast]') ? element : element.querySelector<HTMLElement>('[data-mute-toast]');
    if (toast) {
        hideCards(toast);
    }
});

document.body.addEventListener('htmx:afterRequest', (event: Event) => {
    const detail = (event as CustomEvent<{ elt: HTMLElement; successful: boolean }>).detail;
    const toast = detail.elt.closest<HTMLElement>('[data-mute-toast]');
    if (detail.successful && detail.elt.matches('[data-mute-undo]') && toast) {
        restoreCards(toast);
    }
});
