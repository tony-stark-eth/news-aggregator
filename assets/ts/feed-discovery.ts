/**
 * Feed discovery in the source form (templates/source/_feed_preview.html.twig): "Use this feed" puts the
 * address into the feed URL field (and the page into an empty website field) and checks it, so the preview and the detected language follow as usual.
 */
document.addEventListener('click', (event: Event) => {
    const button = (event.target as HTMLElement).closest<HTMLButtonElement>('[data-use-feed]');
    const url = button?.dataset.useFeed;
    if (!button || !url) {
        return;
    }
    const form = button.closest('form') ?? document;
    const field = form.querySelector<HTMLInputElement>('input[name="feed_url"]');
    if (!field) {
        return;
    }
    field.value = url;
    // The page the feed was found on is the website of the source, unless one is given
    const website = form.querySelector<HTMLInputElement>('input[name="site_url"]');
    const pageUrl = button.closest<HTMLElement>('[data-page-url]')?.dataset.pageUrl;
    if (website && website.value.trim() === '' && pageUrl) {
        website.value = pageUrl;
    }
    field.dispatchEvent(new Event('input', { bubbles: true }));
    field.dispatchEvent(new Event('change', { bubbles: true }));
    form.querySelector<HTMLButtonElement>('[data-check-feed]')?.click();
});
