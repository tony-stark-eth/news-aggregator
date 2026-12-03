/**
 * The chat page (templates/chat/index.html.twig, #339): sends a question to /chat/stream, shows the answer while its
 * tokens arrive over Mercure (`/chat/<conversationId>`) and swaps in the HTML the server rendered from its Markdown
 * (`done` event, `ChatMarkdownRenderer`). History reloads a conversation with the same HTML and sources.
 */

interface CitedArticle {
    id: number;
    title: string;
    summary: string | null;
    url: string;
    searchSource?: string | null;
}

interface HistoryMessage {
    role: 'user' | 'assistant';
    content: string;
    html?: string;
    citedArticles?: CitedArticle[];
}

interface ConversationSummary {
    conversationId: string;
    lastMessageAt: number;
    preview: string;
}

type Role = 'user' | 'assistant';

const SOURCE_BADGES: Record<string, string> = {
    keyword: 'badge-info',
    semantic: 'badge-secondary',
    hybrid: 'badge-accent',
};

const MAX_INPUT_HEIGHT = 120;

function parseChatEvent<T>(event: Event): T {
    return JSON.parse((event as MessageEvent<string>).data) as T;
}

function initChat(form: HTMLFormElement): void {
    const messagesEl = document.getElementById('chat-messages');
    const emptyEl = document.getElementById('chat-empty');
    const input = document.getElementById('chat-input');
    const submitBtn = document.getElementById('chat-submit');
    const sendIcon = submitBtn?.querySelector<SVGElement>('[data-chat-send-icon]');
    const newBtn = document.getElementById('chat-new');
    const historyBtn = document.getElementById('chat-history-btn');
    const historyList = document.getElementById('chat-history-list');
    if (
        !messagesEl || !emptyEl || !(input instanceof HTMLTextAreaElement) || !(submitBtn instanceof HTMLButtonElement)
        || !sendIcon || !newBtn || !historyBtn || !historyList
    ) {
        return;
    }

    let conversationId: string | null = null;
    let isStreaming = false;

    const scrollToBottom = (): void => {
        messagesEl.scrollTop = messagesEl.scrollHeight;
    };

    const autoResizeInput = (): void => {
        input.style.height = 'auto';
        input.style.height = `${Math.min(input.scrollHeight, MAX_INPUT_HEIGHT)}px`;
    };

    const clearMessages = (): void => {
        messagesEl.replaceChildren(emptyEl);
    };

    const createBubble = (role: Role, text: string): { wrapper: HTMLDivElement; bubble: HTMLDivElement } => {
        emptyEl.hidden = true;
        const wrapper = document.createElement('div');
        wrapper.className = role === 'user' ? 'chat chat-end' : 'chat chat-start';
        wrapper.dataset['chatRole'] = role;

        const header = document.createElement('div');
        header.className = 'chat-header text-xs opacity-60 mb-0.5';
        header.textContent = role === 'user' ? 'You' : 'Assistant';

        const bubble = document.createElement('div');
        bubble.className = role === 'user'
            ? 'chat-bubble chat-bubble-primary whitespace-pre-wrap break-words'
            : 'chat-bubble chat-bubble-secondary whitespace-pre-wrap break-words';
        bubble.textContent = text;

        wrapper.append(header, bubble);
        messagesEl.appendChild(wrapper);
        scrollToBottom();

        return { wrapper, bubble };
    };

    /** Replaces the plain text of an answer with the server's HTML (escaped and link-checked there). */
    const showHtml = (bubble: HTMLElement, html: string): void => {
        if (html === '') {
            return;
        }
        bubble.classList.remove('whitespace-pre-wrap');
        bubble.classList.add('chat-markdown');
        bubble.innerHTML = html;
    };

    const renderCitedArticles = (articles: CitedArticle[], wrapper: HTMLElement): void => {
        if (articles.length === 0) {
            return;
        }

        const container = document.createElement('div');
        container.className = 'mt-2 space-y-1';
        container.dataset['chatSources'] = '';

        const label = document.createElement('div');
        label.className = 'text-xs opacity-60 mb-1';
        label.textContent = 'Sources:';
        container.appendChild(label);

        for (const article of articles) {
            const card = document.createElement('a');
            card.href = article.url;
            card.target = '_blank';
            card.rel = 'noopener noreferrer';
            card.className = 'block p-2 bg-base-100 rounded-lg hover:bg-base-300 transition-colors text-sm';

            const titleRow = document.createElement('div');
            titleRow.className = 'flex items-center gap-1.5';

            const title = document.createElement('span');
            title.className = 'font-medium text-xs link link-hover truncate';
            title.textContent = article.title;
            titleRow.appendChild(title);

            if (article.searchSource) {
                const badge = document.createElement('span');
                badge.className = `badge badge-xs shrink-0 ${SOURCE_BADGES[article.searchSource] ?? 'badge-ghost'}`;
                badge.textContent = article.searchSource;
                titleRow.appendChild(badge);
            }
            card.appendChild(titleRow);

            if (article.summary) {
                const summary = document.createElement('div');
                summary.className = 'text-xs opacity-70 line-clamp-2 mt-0.5';
                summary.textContent = article.summary;
                card.appendChild(summary);
            }

            container.appendChild(card);
        }

        wrapper.appendChild(container);
    };

    const createTypingIndicator = (): void => {
        const { wrapper, bubble } = createBubble('assistant', '');
        wrapper.id = 'typing-indicator';
        const dots = document.createElement('span');
        dots.className = 'loading loading-dots loading-sm';
        const status = document.createElement('span');
        status.id = 'typing-status';
        status.className = 'text-xs opacity-70 ml-1';
        bubble.append(dots, status);
    };

    const updateTypingStatus = (text: string): void => {
        const status = document.getElementById('typing-status');
        if (status) {
            status.textContent = text;
        }
    };

    const removeTypingIndicator = (): void => {
        document.getElementById('typing-indicator')?.remove();
    };

    const spinner = document.createElement('span');
    spinner.className = 'loading loading-spinner loading-sm';

    const setLoading = (loading: boolean): void => {
        isStreaming = loading;
        submitBtn.disabled = loading;
        submitBtn.replaceChildren(loading ? spinner : sendIcon);
    };

    const finish = (): void => {
        setLoading(false);
        input.focus();
    };

    const sendMessage = async (message: string): Promise<void> => {
        createBubble('user', message);
        setLoading(true);
        createTypingIndicator();

        conversationId ??= crypto.randomUUID().replace(/-/g, '');

        // Subscribe before the POST, so no early event is missed; the hub runs on the same host.
        const hubUrl = new URL('/.well-known/mercure', window.location.origin);
        hubUrl.searchParams.append('match', `/chat/${conversationId}`);
        const eventSource = new EventSource(hubUrl.toString());

        let fullText = '';
        let answer: { wrapper: HTMLDivElement; bubble: HTMLDivElement } | null = null;

        const answerBubble = (): { wrapper: HTMLDivElement; bubble: HTMLDivElement } => {
            if (!answer) {
                removeTypingIndicator();
                answer = createBubble('assistant', '');
            }

            return answer;
        };

        const fail = (text: string): void => {
            eventSource.close();
            removeTypingIndicator();
            if (answer) {
                answer.bubble.textContent = text;
            } else {
                createBubble('assistant', text);
            }
            finish();
        };

        eventSource.addEventListener('status', (event) => {
            updateTypingStatus(parseChatEvent<{ text?: string }>(event).text ?? '');
            scrollToBottom();
        });

        eventSource.addEventListener('token', (event) => {
            fullText += parseChatEvent<{ text: string }>(event).text;
            answerBubble().bubble.textContent = fullText;
            scrollToBottom();
        });

        eventSource.addEventListener('done', (event) => {
            const data = parseChatEvent<{ citedArticles?: CitedArticle[]; html?: string }>(event);
            eventSource.close();

            const { wrapper, bubble } = answerBubble();
            if (fullText === '') {
                bubble.textContent = 'No response received.';
            } else {
                showHtml(bubble, data.html ?? '');
            }
            renderCitedArticles(data.citedArticles ?? [], wrapper);
            scrollToBottom();
            finish();
        });

        eventSource.addEventListener('stream_error', (event) => {
            fail(`Error: ${parseChatEvent<{ message?: string }>(event).message ?? 'Stream failed'}`);
        });

        // Give the subscription a moment to be established.
        await new Promise((resolve) => setTimeout(resolve, 100));

        try {
            // Blocks server-side while the tokens go out over Mercure.
            const response = await fetch('/chat/stream', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ message, conversationId }),
            });
            if (!response.ok) {
                const error = await response.json().catch(() => ({})) as { error?: string };
                fail(`Error: ${error.error ?? 'Something went wrong'}`);
            }
        } catch {
            fail('Error: Connection failed. Please try again.');
        }
    };

    const formatTimestamp = (seconds: number): string => {
        const minutes = Math.floor((Date.now() - seconds * 1000) / 60000);
        if (minutes < 60) {
            return `${minutes}m ago`;
        }
        const hours = Math.floor(minutes / 60);

        return hours < 24 ? `${hours}h ago` : `${Math.floor(hours / 24)}d ago`;
    };

    const historyNote = (text: string): void => {
        const li = document.createElement('li');
        li.className = 'text-base-content/70 text-center text-sm p-2';
        li.textContent = text;
        historyList.replaceChildren(li);
    };

    const loadConversation = async (id: string): Promise<void> => {
        if (isStreaming) {
            return;
        }
        try {
            const response = await fetch(`/chat/history/${encodeURIComponent(id)}`);
            const data = await response.json() as { conversationId: string; messages?: HistoryMessage[] };
            conversationId = data.conversationId;
            clearMessages();
            const messages = data.messages ?? [];
            emptyEl.hidden = messages.length > 0;
            for (const message of messages) {
                const { wrapper, bubble } = createBubble(message.role, message.content);
                if (message.role === 'assistant') {
                    showHtml(bubble, message.html ?? '');
                    renderCitedArticles(message.citedArticles ?? [], wrapper);
                }
            }
            input.focus();
        } catch {
            // Keep the current conversation on screen.
        }
    };

    const loadConversations = async (): Promise<void> => {
        historyNote('Loading...');
        try {
            const response = await fetch('/chat/conversations');
            const data: unknown = await response.json();
            if (!Array.isArray(data) || data.length === 0) {
                historyNote('No conversations yet');

                return;
            }

            historyList.replaceChildren(...(data as ConversationSummary[]).map((conversation) => {
                const li = document.createElement('li');
                const link = document.createElement('a');
                link.className = 'flex flex-col gap-0.5 py-1.5';
                const preview = document.createElement('span');
                preview.className = 'text-sm truncate';
                preview.textContent = conversation.preview || '(empty)';
                const time = document.createElement('span');
                time.className = 'text-xs opacity-60';
                time.textContent = formatTimestamp(conversation.lastMessageAt);
                link.append(preview, time);
                link.addEventListener('click', () => {
                    void loadConversation(conversation.conversationId);
                    (document.activeElement as HTMLElement | null)?.blur();
                });
                li.appendChild(link);

                return li;
            }));
        } catch {
            historyNote('Failed to load');
        }
    };

    input.addEventListener('input', autoResizeInput);

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        const message = input.value.trim();
        if (message === '' || isStreaming) {
            return;
        }
        input.value = '';
        autoResizeInput();
        void sendMessage(message);
    });

    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            form.requestSubmit();
        }
    });

    newBtn.addEventListener('click', () => {
        if (isStreaming) {
            return;
        }
        conversationId = null;
        clearMessages();
        emptyEl.hidden = false;
        input.focus();
    });

    historyBtn.addEventListener('click', () => {
        void loadConversations();
    });

    input.focus();
}

const chatForm = document.getElementById('chat-form');
if (chatForm instanceof HTMLFormElement) {
    initChat(chatForm);
}
