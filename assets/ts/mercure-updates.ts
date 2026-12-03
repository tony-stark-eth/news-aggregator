import { type StoryUpdate, updateStoryBadges } from './story-badge';

const TOPIC_ARTICLES = '/articles';

interface ArticlePayload {
    type: 'created' | 'enriched';
    articleId: number;
    title: string;
    summary: string | null;
    category: string | null;
    categoryColor: string | null;
    enrichmentMethod: string | null;
    enrichmentStatus: string | null;
    score: number | null;
    keywords: string[] | null;
    translations: Record<string, { title: string; summary: string | null }> | null;
}

/** Events on the article topics (App\Article\Mercure\MercurePublisherService) */
type ArticleEvent = ArticlePayload | StoryUpdate;

let newArticleCount = 0;

/** Stories already counted in the "N new" pill because a new source lifted them */
const liftedStories = new Set<number>();

function getMercureUrl(): string | null {
    const meta = document.querySelector<HTMLMetaElement>('meta[name="mercure-url"]');
    return meta?.content || null;
}

function subscribeToArticles(hubUrl: string): void {
    // The hub URL is usually a path ("/.well-known/mercure"): resolve it against the page origin
    const url = new URL(hubUrl, window.location.origin);
    url.searchParams.append('match', TOPIC_ARTICLES);

    // Subscribe to enrichment updates for all visible articles
    const cards = document.querySelectorAll<HTMLElement>('[data-article-card][data-enrichment-status="pending"]');
    for (const card of cards) {
        const articleId = card.dataset.articleId;
        if (articleId) {
            url.searchParams.append('match', `${TOPIC_ARTICLES}/${articleId}/enriched`);
        }
    }

    const eventSource = new EventSource(url.toString());

    eventSource.onmessage = (event: MessageEvent): void => {
        try {
            const data = JSON.parse(event.data) as ArticleEvent;

            if (data.type === 'created') {
                handleArticleCreated();
            } else if (data.type === 'enriched') {
                handleEnrichmentComplete(data);
            } else if (data.type === 'story-updated') {
                // A new member of a story: its card is on the page, so no "N new" (package 15), unless a new
                // source lifted the story to the top of the list; that counts once per story
                updateStoryBadges(data);
                if (data.lifted && !liftedStories.has(data.clusterId)) {
                    liftedStories.add(data.clusterId);
                    handleArticleCreated();
                }
            }
        } catch {
            // Silently ignore unparseable messages
        }
    };
}

function handleArticleCreated(): void {
    newArticleCount++;

    const banner = document.getElementById('new-articles-banner');
    const countEl = document.getElementById('new-articles-count');

    // "N new" pill above the feed (UX-27); a click reloads the feed
    if (banner && countEl) {
        countEl.textContent = `${newArticleCount} new`;
        banner.setAttribute(
            'aria-label',
            `${newArticleCount} new ${newArticleCount === 1 ? 'article' : 'articles'}, show them`,
        );
        banner.classList.remove('hidden');
    }
}

function handleEnrichmentComplete(data: ArticlePayload): void {
    const card = document.querySelector<HTMLElement>(`[data-article-card][data-article-id="${data.articleId}"]`);
    if (!card) {
        return;
    }

    card.dataset.enrichmentStatus = 'complete';

    if (data.title) {
        updateTitle(card, data);
    }

    if (data.summary) {
        updateSummary(card, data.summary);
    }

    if (data.keywords && data.keywords.length > 0) {
        updateKeywords(card, data.keywords);
    }

    if (data.category && data.categoryColor) {
        updateCategoryBadge(card, data.category, data.categoryColor);
    }

    if (data.score !== null) {
        updateScore(card, data.score);
    }

    if (data.translations) {
        card.dataset.translations = JSON.stringify(data.translations);
    }
}

function updateTitle(card: HTMLElement, data: ArticlePayload): void {
    const titleEl = card.querySelector<HTMLElement>('[data-lang-title]');
    if (titleEl) {
        titleEl.textContent = data.title;
    }

    card.dataset.titleDefault = data.title;
}

function updateSummary(card: HTMLElement, summary: string): void {
    let summaryEl = card.querySelector<HTMLElement>('[data-lang-summary]');
    if (!summaryEl) {
        summaryEl = document.createElement('p');
        summaryEl.className = 'mt-1 text-sm leading-relaxed text-secondary line-clamp-3';
        summaryEl.setAttribute('data-lang-summary', '');
        card.querySelector('[data-card-title]')?.after(summaryEl);
    }
    summaryEl.textContent = summary;

    card.dataset.summaryDefault = summary;
}

/** At most three keywords as plain text, like components/_article_card.html.twig */
function updateKeywords(card: HTMLElement, keywords: string[]): void {
    let container = card.querySelector<HTMLElement>('[data-lang-keywords]');
    if (!container) {
        container = document.createElement('p');
        container.className = 'mt-2 text-xs text-secondary';
        container.setAttribute('data-lang-keywords', '');
        card.querySelector('[data-card-footer]')?.before(container);
    }

    const label = document.createElement('span');
    label.className = 'sr-only';
    label.textContent = 'Keywords: ';
    container.replaceChildren(label, keywords.slice(0, 3).join(' · '));
}

function updateCategoryBadge(card: HTMLElement, name: string, color: string): void {
    let category = card.querySelector<HTMLElement>('[data-card-category]');
    if (!category) {
        category = document.createElement('span');
        category.className = 'inline-flex items-center gap-1';
        category.setAttribute('data-card-category', '');
        const dot = document.createElement('span');
        dot.className = 'h-2 w-2 shrink-0 rounded-full';
        dot.setAttribute('aria-hidden', 'true');
        dot.setAttribute('data-card-category-dot', '');
        const label = document.createElement('span');
        label.setAttribute('data-card-category-name', '');
        category.append(dot, label);
        card.querySelector('[data-card-source]')?.after(category);
    }

    const dot = category.querySelector<HTMLElement>('[data-card-category-dot]');
    if (dot) {
        dot.style.backgroundColor = color;
    }
    const label = category.querySelector<HTMLElement>('[data-card-category-name]');
    if (label) {
        label.textContent = name;
    }
}

function updateScore(card: HTMLElement, score: number): void {
    const value = card.querySelector<HTMLElement>('[data-card-score] [data-score-value]');
    if (value) {
        value.textContent = String(Math.round(score * 100));
    }
}

function initBannerClick(): void {
    const banner = document.getElementById('new-articles-banner');
    if (banner) {
        banner.addEventListener('click', (): void => {
            window.location.reload();
        });
    }
}

function init(): void {
    const hubUrl = getMercureUrl();
    if (!hubUrl) {
        return;
    }

    const articleFeed = document.getElementById('article-feed');
    if (!articleFeed) {
        return;
    }

    subscribeToArticles(hubUrl);
    initBannerClick();
}

document.addEventListener('DOMContentLoaded', init);
