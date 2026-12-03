/**
 * Article reader (docs/ux/audit-2026-12.md, UX-11).
 *
 * "Read" on a card ([data-reader-open]) loads components/_article_content.html.twig:
 * - from 1280px, when the page has a reader pane (#reader-pane), into the pane next to the feed;
 * - otherwise inline below the card, where the button becomes "Close" and the card footer stays in view.
 *
 * A story's "N sources" badge ([data-story-open], a link to /stories/{id}) opens story/_story.html.twig in the pane
 * the same way; without the pane it stays a link to the story page.
 *
 * Keys (not while typing in a field): j / k move to the next / previous card (and open it when the reader
 * is open), o opens or closes the reader of the current card, Escape closes the reader.
 */

const PANE_QUERY = '(min-width: 1280px)';
const SCROLL_OFFSET_PX = 72;

let currentCard: HTMLElement | null = null;

function cards(): HTMLElement[] {
    return Array.from(document.querySelectorAll<HTMLElement>('[data-article-card]:not([hidden])'));
}

function pane(): HTMLElement | null {
    const element = document.getElementById('reader-pane');
    return element !== null && window.matchMedia(PANE_QUERY).matches ? element : null;
}

function openButton(card: HTMLElement): HTMLButtonElement | null {
    return card.querySelector<HTMLButtonElement>('[data-reader-open]');
}

function inlineArea(card: HTMLElement): HTMLElement | null {
    return card.querySelector<HTMLElement>('.article-content-area');
}

async function load(url: string): Promise<string> {
    const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    if (!response.ok) {
        return '<p class="text-sm text-secondary">The article could not be loaded.</p>';
    }

    return response.text();
}

function markCurrent(card: HTMLElement | null): void {
    for (const other of document.querySelectorAll<HTMLElement>('[data-article-card].is-reading')) {
        if (other !== card) {
            other.classList.remove('is-reading');
        }
    }
    card?.classList.add('is-reading');
    currentCard = card;
}

function scrollToCard(card: HTMLElement): void {
    const top = card.getBoundingClientRect().top + window.scrollY - SCROLL_OFFSET_PX;
    window.scrollTo({ top, behavior: 'smooth' });
}

function closeInline(card: HTMLElement): void {
    const area = inlineArea(card);
    if (area) {
        area.innerHTML = '';
    }
    card.classList.remove('is-expanded', 'is-reading');
    const button = openButton(card);
    if (button) {
        button.textContent = 'Read';
        button.setAttribute('aria-expanded', 'false');
    }
}

function closePane(): void {
    const element = document.getElementById('reader-pane');
    const body = document.getElementById('reader-pane-body');
    const empty = document.getElementById('reader-pane-empty');
    if (!element || !body) {
        return;
    }
    body.innerHTML = '';
    empty?.classList.remove('hidden');
    element.removeAttribute('data-reader-article');
    element.removeAttribute('data-reader-story');
    markCurrent(null);
}

function close(): void {
    const expanded = document.querySelector<HTMLElement>('[data-article-card].is-expanded');
    if (expanded) {
        closeInline(expanded);
        scrollToCard(expanded);
    }
    closePane();
}

function isOpen(): boolean {
    return document.querySelector('[data-article-card].is-expanded') !== null
        || document.getElementById('reader-pane')?.hasAttribute('data-reader-article') === true
        || document.getElementById('reader-pane')?.hasAttribute('data-reader-story') === true;
}

/** Shows $url (an article or a story) in the reader pane for $card; $attribute names what the pane shows. */
async function showInPane(target: HTMLElement, card: HTMLElement, url: string, attribute: string): Promise<void> {
    const body = document.getElementById('reader-pane-body');
    if (!body) {
        return;
    }
    markCurrent(card);
    target.removeAttribute('data-reader-article');
    target.removeAttribute('data-reader-story');
    target.setAttribute(attribute, card.dataset.articleId ?? '');
    document.getElementById('reader-pane-empty')?.classList.add('hidden');
    body.innerHTML = await load(url);
    target.scrollTop = 0;
    body.querySelector<HTMLElement>('[data-reader-title]')?.focus({ preventScroll: true });
}

async function open(card: HTMLElement): Promise<void> {
    const button = openButton(card);
    const url = button?.dataset.readerOpen;
    if (!button || !url) {
        return;
    }

    // Opening counts as reading the article (mark-as-read.ts listens for it)
    card.dispatchEvent(new CustomEvent('article:opened', { bubbles: true }));

    const target = pane();
    if (target) {
        await showInPane(target, card, url, 'data-reader-article');

        return;
    }

    // Inline: one reader at a time
    const expanded = document.querySelector<HTMLElement>('[data-article-card].is-expanded');
    if (expanded && expanded !== card) {
        closeInline(expanded);
    }
    const area = inlineArea(card);
    if (!area) {
        return;
    }
    markCurrent(card);
    card.classList.add('is-expanded');
    button.textContent = 'Close';
    button.setAttribute('aria-expanded', 'true');
    area.innerHTML = await load(url);
    scrollToCard(card);
}

function toggle(card: HTMLElement): void {
    if (card.classList.contains('is-expanded')) {
        closeInline(card);
        return;
    }
    void open(card);
}

/** Moves to the next (1) or previous (-1) card; opens it when the reader is open. */
function step(direction: 1 | -1): void {
    const list = cards();
    if (list.length === 0) {
        return;
    }
    const index = currentCard ? list.indexOf(currentCard) : -1;
    const next = list[Math.min(Math.max(index + direction, 0), list.length - 1)];
    if (!next || next === currentCard) {
        return;
    }

    const reading = isOpen();
    if (reading && openButton(next)) {
        void open(next);
    } else {
        if (reading) {
            close();
        }
        markCurrent(next);
    }
    scrollToCard(next);
    next.querySelector<HTMLElement>('.article-link, [data-reader-open]')?.focus({ preventScroll: true });
}

document.addEventListener('click', (event: Event) => {
    const target = event.target as HTMLElement;

    // A story in the pane; a new tab or window (modifier keys, middle button) stays the browser's
    const story = target.closest<HTMLAnchorElement>('a[data-story-open]');
    if (story) {
        const card = story.closest<HTMLElement>('[data-article-card]');
        const mouse = event as MouseEvent;
        const readerPane = pane();
        if (card && readerPane && !mouse.ctrlKey && !mouse.metaKey && !mouse.shiftKey && !mouse.altKey) {
            event.preventDefault();
            void showInPane(readerPane, card, story.href, 'data-reader-story');
        }

        return;
    }

    const opener = target.closest<HTMLElement>('[data-reader-open]');
    if (opener) {
        const card = opener.closest<HTMLElement>('[data-article-card]');
        if (card) {
            event.preventDefault();
            if (pane()) {
                void open(card);
            } else {
                toggle(card);
            }
        }

        return;
    }

    // A member of a story closes its own reader (story-page.ts)
    if (target.closest('[data-reader-close]') && !target.closest('[data-story-member]')) {
        close();
        return;
    }

    if (target.closest('[data-reader-next]')) {
        step(1);
        return;
    }

    if (target.closest('[data-reader-previous]')) {
        step(-1);
    }
});

document.addEventListener('keydown', (event: KeyboardEvent) => {
    if (event.altKey || event.ctrlKey || event.metaKey || event.defaultPrevented) {
        return;
    }
    const target = event.target as HTMLElement;
    if (target.closest('input, textarea, select, [contenteditable="true"]')) {
        return;
    }
    if (cards().length === 0) {
        return;
    }

    switch (event.key) {
        case 'j':
            event.preventDefault();
            step(1);
            break;
        case 'k':
            event.preventDefault();
            step(-1);
            break;
        case 'o': {
            const card = currentCard ?? cards()[0];
            if (card && openButton(card)) {
                event.preventDefault();
                if (pane() || !card.classList.contains('is-expanded')) {
                    void open(card);
                } else {
                    closeInline(card);
                }
            }
            break;
        }
        case 'Escape':
            if (isOpen()) {
                event.preventDefault();
                close();
            }
            break;
    }
});

// A feed reload (filters, mood) replaces the cards: forget the old current card and empty the pane
document.addEventListener('htmx:afterSwap', ((event: CustomEvent) => {
    const target = event.detail.target as HTMLElement;
    if (target.id === 'article-feed' && event.detail.requestConfig?.verb === 'get' && !target.contains(currentCard)) {
        closePane();
    }
}) as EventListener);
