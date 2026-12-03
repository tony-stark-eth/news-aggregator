/**
 * A button with data-copy="<input id>" copies that input's value (e.g. a new API token on /api-tokens) and says so
 * for two seconds.
 */
document.addEventListener('click', (event: Event) => {
    const button = (event.target as HTMLElement).closest<HTMLButtonElement>('button[data-copy]');
    const input = button ? document.getElementById(button.dataset.copy ?? '') : null;
    if (!button || !(input instanceof HTMLInputElement)) {
        return;
    }

    const label = button.textContent;
    const done = (text: string): void => {
        button.textContent = text;
        window.setTimeout(() => {
            button.textContent = label;
        }, 2000);
    };

    input.select();
    navigator.clipboard.writeText(input.value).then(
        () => done('Copied'),
        () => done('Press Ctrl+C'),
    );
});
