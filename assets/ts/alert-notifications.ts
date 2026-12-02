/**
 * Native notifications for alert matches. Subscribes to the Mercure topic App\Notification\Mercure\AlertMercurePublisher
 * publishes to and shows each match through the Web Notifications API. In the Tauri desktop shell the plugin
 * replaces window.Notification with a native bridge, so this code is the same there.
 * The account menu entry [data-alert-notifications] asks for the permission and shows its state; its value is the
 * topic of the signed-in user (/alerts/{id}), because alert rules belong to one user.
 */

interface AlertPayload {
    type: 'alert';
    rule: string;
    urgency: string;
    articleId: number;
    title: string;
    url: string;
}

// The Tauri bridge answers requestPermission() but may keep Notification.permission at "default", so remember the answer
let requested: NotificationPermission | null = null;

function permission(): NotificationPermission {
    return requested ?? Notification.permission;
}

type PermissionLabel = 'on' | 'blocked' | 'off';

function supported(): boolean {
    return 'Notification' in window;
}

function label(permission: NotificationPermission): PermissionLabel {
    if (permission === 'granted') {
        return 'on';
    }
    return permission === 'denied' ? 'blocked' : 'off';
}

function renderEntries(): void {
    const state = label(permission());
    for (const entry of document.querySelectorAll<HTMLElement>('[data-alert-notifications]')) {
        entry.hidden = false;
        const status = entry.querySelector<HTMLElement>('[data-alert-notifications-state]');
        if (status) {
            status.textContent = state;
        }
        const button = entry.querySelector<HTMLButtonElement>('button');
        if (button) {
            button.disabled = state === 'blocked';
        }
    }
}

function isAlert(data: unknown): data is AlertPayload {
    return typeof data === 'object' && data !== null && (data as { type?: unknown }).type === 'alert';
}

function show(alert: AlertPayload): void {
    if (permission() !== 'granted') {
        return;
    }
    const notification = new Notification(`Alert: ${alert.rule}`, {
        body: alert.title,
        tag: `alert-${alert.articleId}`,
    });
    notification.onclick = (): void => {
        window.focus();
        window.open(new URL(alert.url, window.location.origin).toString(), '_self');
        notification.close();
    };
}

function subscribe(topic: string): void {
    const hub = document.querySelector<HTMLMetaElement>('meta[name="mercure-url"]')?.content;
    if (!hub) {
        return;
    }
    const url = new URL(hub, window.location.origin);
    url.searchParams.append('match', topic);
    const source = new EventSource(url.toString());
    source.onmessage = (event: MessageEvent<string>): void => {
        try {
            const data: unknown = JSON.parse(event.data);
            if (isAlert(data)) {
                show(data);
            }
        } catch {
        }
    };
}

if (supported()) {
    document.addEventListener('DOMContentLoaded', () => {
        renderEntries();
        // Only pages with the account menu (logged in, with app chrome) take part
        const topic = document.querySelector<HTMLElement>('[data-alert-notifications]')?.dataset.alertNotifications;
        if (topic) {
            subscribe(topic);
        }
    });

    document.addEventListener('click', (event: Event) => {
        const trigger = (event.target as HTMLElement).closest('[data-alert-notifications] button');
        if (!trigger) {
            return;
        }
        void Notification.requestPermission().then((result) => {
            requested = result;
            renderEntries();
        });
    });
}
