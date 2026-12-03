/**
 * Keyboard shortcuts beyond the reader (templates/components/_shortcuts_dialog.html.twig lists them all;
 * j / k / o / Esc belong to article-reader.ts):
 * - ? opens the list, / goes to the search field,
 * - g then a key goes to a page (the targets come from the [data-shortcut-go] links of the list),
 * - b bookmarks and v opens the original of the current card (the focused one, else the one j / k chose),
 *   s opens its story (the "N sources" badge; article-reader.ts puts it in the reader pane from 1280px).
 *
 * Not while typing in a field, and not with Ctrl, Alt or Meta, so browser shortcuts stay as they are.
 */

const GO_TIMEOUT_MS = 1500;

let goPending = false;
let goTimer: number | undefined;

function dialog(): HTMLDialogElement | null {
    return document.querySelector<HTMLDialogElement>('[data-shortcuts-dialog]');
}

function isTyping(target: EventTarget | null): boolean {
    return target instanceof HTMLElement && target.closest('input, textarea, select, [contenteditable="true"]') !== null;
}

function currentCard(): HTMLElement | null {
    const focused = document.activeElement?.closest<HTMLElement>('[data-article-card]');

    return focused ?? document.querySelector<HTMLElement>('[data-article-card].is-reading');
}

function focusSearch(): void {
    const field = Array.from(document.querySelectorAll<HTMLInputElement>('input[type="search"][name="q"]'))
        .find((input) => input.offsetParent !== null);
    if (field) {
        field.focus();
        field.select();
        return;
    }
    // Phones: the top bar has no search field
    window.location.assign('/search');
}

function cancelGo(): void {
    goPending = false;
    window.clearTimeout(goTimer);
}

function go(key: string): boolean {
    const link = document.querySelector<HTMLAnchorElement>(`[data-shortcut-go="${CSS.escape(key)}"]`);
    if (!link) {
        return false;
    }
    window.location.assign(link.href);

    return true;
}

function openHelp(): void {
    const element = dialog();
    if (element && !element.open) {
        element.showModal();
    }
}

document.addEventListener('keydown', (event: KeyboardEvent) => {
    if (event.altKey || event.ctrlKey || event.metaKey || event.defaultPrevented || isTyping(event.target)) {
        return;
    }
    // In the open list only Escape (the dialog closes itself) and a "g" target
    const helpOpen = dialog()?.open === true;

    if (goPending) {
        cancelGo();
        if (go(event.key)) {
            event.preventDefault();
        }
        return;
    }

    switch (event.key) {
        case '?':
            event.preventDefault();
            openHelp();
            break;
        case 'g':
            event.preventDefault();
            goPending = true;
            goTimer = window.setTimeout(cancelGo, GO_TIMEOUT_MS);
            break;
        case '/':
            if (!helpOpen) {
                event.preventDefault();
                focusSearch();
            }
            break;
        case 'b': {
            const button = helpOpen ? null : currentCard()?.querySelector<HTMLElement>('[data-bookmark-button]');
            if (button) {
                event.preventDefault();
                button.click();
            }
            break;
        }
        case 's': {
            const story = helpOpen ? null : currentCard()?.querySelector<HTMLAnchorElement>('a[data-story-open]');
            if (story) {
                event.preventDefault();
                story.click();
            }
            break;
        }
        case 'v': {
            const link = helpOpen ? null : currentCard()?.querySelector<HTMLAnchorElement>('a.article-link[href]');
            if (link) {
                event.preventDefault();
                // A click, so mark-as-read.ts counts it like a click on the title
                link.click();
            }
            break;
        }
    }
});

// The account menu entry
document.addEventListener('click', (event: Event) => {
    if ((event.target as HTMLElement).closest('[data-shortcuts-open]')) {
        event.preventDefault();
        openHelp();
    }
});
