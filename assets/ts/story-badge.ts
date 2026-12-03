/**
 * The "N sources" badge of a story's cards (components/_article_card.html.twig, [data-card-cluster]). When an article
 * joins a story, MercurePublisherService sends a "story-updated" event on the article topic; mercure-updates.ts hands
 * it here instead of counting the article in the "N new" pill, because the story's card is on the page already.
 * Only when the event says the story was lifted does mercure-updates.ts count it, once per story.
 */
export interface StoryUpdate {
    type: 'story-updated';
    clusterId: number;
    sourceCount: number;
    articleCount: number;
    articleIds: number[];
    /** A new source lifted the story to the top of the newest-first list (StoryLift, PHP) */
    lifted: boolean;
}

const LINK_CLASS = 'group inline-flex items-center min-h-11 lg:min-h-0 rounded-full';

const BADGE_CLASS =
    'inline-flex items-center gap-1 h-6 px-2 rounded-full border border-base-300 text-xs text-secondary whitespace-nowrap group-hover:border-primary group-hover:text-base-content';

const BADGE_ICON =
    '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.75" class="w-3.5 h-3.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M4 7h9a1 1 0 011 1v8a1 1 0 01-1 1H4a1 1 0 01-1-1V8a1 1 0 011-1zM7 4h9a1 1 0 011 1v8"/></svg>';

/**
 * Updates the badge on every visible card of the story and adds it to a member's card that has none yet (the story
 * just formed, or it had one source so far). The server shows the badge from two sources on, so does this.
 * Returns the number of cards it touched.
 */
export function updateStoryBadges(update: StoryUpdate, root: ParentNode = document): number {
    if (update.sourceCount < 2) {
        return 0;
    }

    const cards = storyCards(update, root);
    for (const card of cards) {
        renderBadge(card, update);
    }

    return cards.size;
}

function storyCards(update: StoryUpdate, root: ParentNode): Set<HTMLElement> {
    const cards = new Set<HTMLElement>();
    for (const badge of root.querySelectorAll<HTMLElement>(`[data-card-cluster="${update.clusterId}"]`)) {
        const card = badge.closest<HTMLElement>('[data-article-card]');
        if (card) {
            cards.add(card);
        }
    }

    for (const articleId of update.articleIds) {
        const card = root.querySelector<HTMLElement>(`[data-article-card][data-article-id="${articleId}"]`);
        if (card) {
            cards.add(card);
        }
    }

    return cards;
}

function renderBadge(card: HTMLElement, update: StoryUpdate): void {
    const badge = card.querySelector<HTMLElement>('[data-card-cluster]') ?? addBadge(card);
    if (!badge) {
        return;
    }

    badge.dataset.cardCluster = String(update.clusterId);
    badge.setAttribute('href', `/stories/${update.clusterId}`);
    badge.title = `${update.sourceCount} sources report this story`;
    const count = badge.querySelector<HTMLElement>('[data-card-cluster-count]');
    if (count) {
        count.textContent = String(update.sourceCount);
    }
}

function addBadge(card: HTMLElement): HTMLElement | null {
    const footer = card.querySelector<HTMLElement>('[data-card-footer]');
    if (!footer) {
        return null;
    }

    // The link with the story page's URL around the chip, as components/_article_card.html.twig renders it
    const badge = document.createElement('a');
    badge.className = LINK_CLASS;
    badge.setAttribute('data-story-open', '');
    const chip = document.createElement('span');
    chip.className = BADGE_CLASS;
    // A fixed icon, no data from the event
    chip.innerHTML = BADGE_ICON;
    const count = document.createElement('span');
    count.className = 'font-mono text-base-content';
    count.setAttribute('data-card-cluster-count', '');
    chip.append(count, ' sources');
    badge.append(chip);
    footer.prepend(badge);

    return badge;
}
