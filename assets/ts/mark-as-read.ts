/**
 * Read state of the feed. A card counts as read after 2 s in view, when its reader opens (article:opened) or when
 * its link is followed. Opening an article of a story (a card with the "N sources" badge, or a member on the story
 * page) marks every member of the story the user can see (`?story=1`, ReadStateController); scrolling past does not.
 */
const DWELL_TIME_MS = 2000;
const VISIBILITY_THRESHOLD = 0.5;
const READABLE = '[data-article-card], [data-story-member]';

function markAsRead(articleId: string, card: Element, storyId: string | null = null): void {
    const query = storyId === null ? '' : '?story=1';
    void fetch(`/articles/${articleId}/read${query}`, {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
        },
    });

    applyReadStyle(card);
    if (storyId !== null) {
        applyStoryReadStyle(storyId);
    }
}

function applyReadStyle(card: Element): void {
    card.classList.remove('article-unread');
    card.classList.add('article-read');
}

function isAlreadyRead(card: Element): boolean {
    return card.classList.contains('article-read');
}

/** The story of a card (its badge) or of a member of the story page. */
function storyOf(card: HTMLElement): string | null {
    return card.dataset.storyId
        ?? card.querySelector<HTMLElement>('[data-card-cluster]')?.dataset.cardCluster
        ?? null;
}

/** Every card and story member of the story on the page. */
function applyStoryReadStyle(storyId: string): void {
    const id = CSS.escape(storyId);
    for (const badge of document.querySelectorAll<HTMLElement>(`[data-card-cluster="${id}"]`)) {
        const card = badge.closest('[data-article-card]');
        if (card) {
            applyReadStyle(card);
        }
    }
    for (const member of document.querySelectorAll(`[data-story-member][data-story-id="${id}"]`)) {
        applyReadStyle(member);
    }
}

// --- Opening the article (link) or its reader (article-reader.ts, story-page.ts) ---

document.addEventListener('article:opened', (event: Event) => {
    const card = event.target as HTMLElement;
    const articleId = card.dataset.articleId;
    const storyId = storyOf(card);
    // A read card of a story may still have unread members
    if (articleId && (storyId !== null || !isAlreadyRead(card))) {
        markAsRead(articleId, card, storyId);
    }
});

document.addEventListener('click', (event: Event) => {
    const target = event.target as HTMLElement;
    const link = target.closest<HTMLAnchorElement>('.article-link');
    const card = link?.closest<HTMLElement>(READABLE);
    if (link?.dataset.articleId && card) {
        markAsRead(link.dataset.articleId, card, storyOf(card));
    }
});

// "Mark story read" on the story page (story-page.ts)
document.addEventListener('story:read', ((event: CustomEvent<{ storyId: string }>) => {
    applyStoryReadStyle(event.detail.storyId);
}) as EventListener);

// --- Scroll-based auto-mark with dwell timer ---

const dwellTimers = new Map<string, ReturnType<typeof setTimeout>>();

function handleIntersection(entries: IntersectionObserverEntry[]): void {
    for (const entry of entries) {
        const card = entry.target;
        const articleId = card.getAttribute('data-article-id');
        if (!articleId) continue;

        if (entry.isIntersecting) {
            if (isAlreadyRead(card) || dwellTimers.has(articleId)) continue;

            const timer = setTimeout(() => {
                dwellTimers.delete(articleId);
                if (isAlreadyRead(card)) return;

                markAsRead(articleId, card);
                scrollObserver.unobserve(card);
            }, DWELL_TIME_MS);

            dwellTimers.set(articleId, timer);
        } else {
            const existing = dwellTimers.get(articleId);
            if (existing !== undefined) {
                clearTimeout(existing);
                dwellTimers.delete(articleId);
            }
        }
    }
}

const scrollObserver = new IntersectionObserver(handleIntersection, {
    threshold: VISIBILITY_THRESHOLD,
});

function observeArticleCards(): void {
    const cards = document.querySelectorAll<HTMLElement>('[data-article-card]');
    for (const card of cards) {
        if (!isAlreadyRead(card)) {
            scrollObserver.observe(card);
        }
    }
}

// Observe initial cards
observeArticleCards();

// Re-observe when htmx or Mercure adds new cards to the feed
const feed = document.querySelector<HTMLElement>('#article-feed');
if (feed) {
    const mutationObserver = new MutationObserver((mutations) => {
        for (const mutation of mutations) {
            for (const node of mutation.addedNodes) {
                if (node instanceof HTMLElement && node.hasAttribute('data-article-card')) {
                    if (!isAlreadyRead(node)) {
                        scrollObserver.observe(node);
                    }
                }
            }
        }
    });

    mutationObserver.observe(feed, { childList: true });
}
