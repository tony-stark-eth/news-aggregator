/**
 * The story page and the story in the reader pane (templates/story/_story.html.twig):
 * - "Read" on a member ([data-story-member-read]) opens components/_article_content.html.twig below it and fires
 *   article:opened, so mark-as-read.ts marks the story read; "Close reader" inside closes only that member's text.
 * - "Mark story read" ([data-story-mark-read]) posts in the background, swaps in the story as the server renders it
 *   now and fires story:read, so the feed's cards of the story turn read too. Without this script the form posts
 *   and the server redirects back to the story page.
 */

function contentArea(member: HTMLElement): HTMLElement | null {
    return member.querySelector<HTMLElement>('[data-story-member-content]');
}

function closeMember(member: HTMLElement): void {
    const area = contentArea(member);
    if (area) {
        area.innerHTML = '';
    }
    const button = member.querySelector<HTMLElement>('[data-story-member-read]');
    if (button) {
        button.textContent = 'Read';
        button.setAttribute('aria-expanded', 'false');
    }
}

async function openMember(member: HTMLElement, button: HTMLElement, url: string): Promise<void> {
    const area = contentArea(member);
    if (!area) {
        return;
    }
    member.dispatchEvent(new CustomEvent('article:opened', { bubbles: true }));
    button.textContent = 'Close';
    button.setAttribute('aria-expanded', 'true');

    const response = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } });
    area.innerHTML = response.ok
        ? await response.text()
        : '<p class="text-sm text-secondary">The article could not be loaded.</p>';
}

async function markStoryRead(form: HTMLFormElement): Promise<void> {
    const story = form.closest<HTMLElement>('[data-story]');
    const response = await fetch(form.action, {
        method: 'POST',
        body: new FormData(form),
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
    });
    if (!story || !response.ok) {
        form.submit();
        return;
    }

    const storyId = story.dataset.story ?? '';
    story.outerHTML = await response.text();
    document.dispatchEvent(new CustomEvent('story:read', { detail: { storyId } }));
}

document.addEventListener('click', (event: Event) => {
    const target = event.target as HTMLElement;
    const member = target.closest<HTMLElement>('[data-story-member]');
    if (!member) {
        return;
    }

    const button = target.closest<HTMLElement>('[data-story-member-read]');
    const url = button?.dataset.storyMemberRead;
    if (button && url) {
        event.preventDefault();
        if (button.getAttribute('aria-expanded') === 'true') {
            closeMember(member);
        } else {
            void openMember(member, button, url);
        }

        return;
    }

    if (target.closest('[data-reader-close]')) {
        event.preventDefault();
        closeMember(member);
        member.querySelector<HTMLElement>('[data-story-member-read]')?.focus();
    }
});

document.addEventListener('submit', (event: Event) => {
    const form = event.target;
    if (form instanceof HTMLFormElement && form.matches('[data-story-mark-read]')) {
        event.preventDefault();
        void markStoryRead(form);
    }
});
