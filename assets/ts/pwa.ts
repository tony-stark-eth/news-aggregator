/**
 * Installable app (PWA): registers public/sw.js, offers "Install app" in the account menu while the browser
 * allows it ([data-install-app], hidden until then) and shows [data-offline-notice] while the device has no
 * connection or the page is a copy the service worker kept.
 */

interface BeforeInstallPromptEvent extends Event {
    prompt(): Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

let installPrompt: BeforeInstallPromptEvent | null = null;

function installEntries(): HTMLElement[] {
    return Array.from(document.querySelectorAll<HTMLElement>('[data-install-app]'));
}

function showInstall(visible: boolean): void {
    for (const entry of installEntries()) {
        entry.hidden = !visible;
    }
}

function updateOfflineNotice(): void {
    for (const notice of document.querySelectorAll<HTMLElement>('[data-offline-notice]')) {
        // data-offline-copy: public/sw.js served a copy because the server could not be reached
        notice.hidden = navigator.onLine && !notice.hasAttribute('data-offline-copy');
    }
}

if ('serviceWorker' in navigator && window.isSecureContext) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js').catch((error: unknown) => {
            console.warn('Service worker not registered', error);
        });
    });
}

window.addEventListener('beforeinstallprompt', (event: Event) => {
    // Keep the browser's own mini bar away; the menu entry offers it instead
    event.preventDefault();
    installPrompt = event as BeforeInstallPromptEvent;
    showInstall(true);
});

window.addEventListener('appinstalled', () => {
    installPrompt = null;
    showInstall(false);
});

document.addEventListener('click', (event: Event) => {
    const trigger = (event.target as HTMLElement).closest('[data-install-app]');
    if (!trigger || !installPrompt) {
        return;
    }
    event.preventDefault();
    const prompt = installPrompt;
    installPrompt = null;
    void prompt.prompt();
    void prompt.userChoice.then(() => showInstall(false));
});

window.addEventListener('online', updateOfflineNotice);
window.addEventListener('offline', updateOfflineNotice);
document.addEventListener('DOMContentLoaded', updateOfflineNotice);
