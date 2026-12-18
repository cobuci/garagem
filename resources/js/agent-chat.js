function element(tag, className, text) {
    const node = document.createElement(tag);

    if (className) node.className = className;
    if (text !== undefined) node.textContent = text;

    return node;
}

function createIconButton(label, className, pathData) {
    const button = element('button', className);
    const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');

    button.type = 'button';
    button.setAttribute('aria-label', label);
    button.title = label;
    icon.setAttribute('viewBox', '0 0 24 24');
    icon.setAttribute('fill', 'none');
    icon.setAttribute('stroke', 'currentColor');
    icon.setAttribute('stroke-width', '1.8');
    icon.setAttribute('stroke-linecap', 'round');
    icon.setAttribute('stroke-linejoin', 'round');
    icon.setAttribute('aria-hidden', 'true');
    icon.classList.add('h-4', 'w-4');
    path.setAttribute('d', pathData);
    icon.append(path);
    button.append(icon);

    return button;
}

function formatRelativeDate(value, fallback) {
    if (!value) return fallback;

    const date = new Date(value);

    if (Number.isNaN(date.getTime())) return fallback;

    const seconds = Math.round((date.getTime() - Date.now()) / 1000);
    const absoluteSeconds = Math.abs(seconds);
    const units = [
        { limit: 60, divisor: 1, unit: 'second' },
        { limit: 3600, divisor: 60, unit: 'minute' },
        { limit: 86400, divisor: 3600, unit: 'hour' },
        { limit: 604800, divisor: 86400, unit: 'day' },
        { limit: 2592000, divisor: 604800, unit: 'week' },
        { limit: 31536000, divisor: 2592000, unit: 'month' },
        { limit: Infinity, divisor: 31536000, unit: 'year' },
    ];
    const { divisor, unit } = units.find(({ limit }) => absoluteSeconds < limit);

    return new Intl.RelativeTimeFormat(document.documentElement.lang || 'pt-BR', {
        numeric: 'auto',
        style: 'short',
    }).format(Math.round(seconds / divisor), unit);
}

function renderInline(text) {
    const fragment = document.createDocumentFragment();
    const pattern = /\[([^\]]+)\]\((\/agent\/reports\/[0-9a-f-]{36})\)|\*\*(.+?)\*\*|__(.+?)__|`([^`]+)`/g;
    let cursor = 0;

    for (const match of text.matchAll(pattern)) {
        const index = match.index ?? 0;

        if (index > cursor) fragment.append(document.createTextNode(text.slice(cursor, index)));

        if (match[1]) {
            const url = new URL(match[2], window.location.origin);

            if (url.origin === window.location.origin && /^\/agent\/reports\/[0-9a-f-]{36}$/.test(url.pathname)) {
                const link = element('a', 'font-medium text-indigo-600 underline underline-offset-2 hover:text-indigo-500 dark:text-indigo-300 dark:hover:text-indigo-200', match[1]);
                link.href = url.pathname;
                fragment.append(link);
            } else {
                fragment.append(document.createTextNode(match[0]));
            }
        } else if (match[5]) {
            fragment.append(element('code', 'rounded bg-gray-200 px-1 py-0.5 font-mono text-[0.9em] text-indigo-700 dark:bg-gray-700 dark:text-indigo-200', match[5]));
        } else {
            fragment.append(element('strong', 'font-semibold text-gray-950 dark:text-white', match[3] ?? match[4]));
        }

        cursor = index + match[0].length;
    }

    if (cursor < text.length) fragment.append(document.createTextNode(text.slice(cursor)));

    return fragment;
}

let activeCopy = {};

function copyText(key) {
    return activeCopy[key] ?? key;
}

function renderAssistantContent(content) {
    const container = element('div', 'space-y-3 text-sm leading-6 text-gray-700 dark:text-gray-200');
    const displayValues = Object.fromEntries(['credit_card', 'debit_card', 'money', 'cash', 'pix', 'others', 'paid', 'pending', 'cancelled', 'gift'].map((key) => [key, copyText(key)]));
    const normalizedContent = content
        .replace(/\b(\d{4})-(\d{2})-(\d{2})(?:[T ](\d{2}):(\d{2})(?::\d{2})?(?:\.\d+)?(?:Z|[+-]\d{2}:?\d{2})?)?\b/g, (_match, year, month, day, hour, minute) => `${day}-${month}-${year}${hour && minute ? ` ${hour}:${minute}` : ''}`)
        .replace(/\b(credit_card|debit_card|money|cash|pix|others|paid|pending|cancelled|gift)\b/gi, (value) => displayValues[value.toLowerCase()] ?? value);
    const blocks = normalizedContent.trim().replace(/^[\t ]*(#{1,3}[\t ]+.+?)[\t ]*$/gm, '\n\n$1\n\n').split(/\n{2,}/).filter(Boolean);

    for (const block of blocks) {
        const lines = block.split('\n');
        const heading = lines.length === 1 ? lines[0].match(/^(#{1,3})\s+(.+)$/) : null;

        if (heading) {
            const title = element(heading[1].length === 1 ? 'h3' : 'h4', 'font-semibold text-gray-900 dark:text-white', '');
            title.append(renderInline(heading[2]));
            container.append(title);
            continue;
        }

        if (lines.every((line) => /^\s*[-*•]\s+/.test(line))) {
            const list = element('ul', 'list-disc space-y-1 pl-5 marker:text-indigo-500');

            for (const line of lines) {
                const item = element('li', '', '');
                item.append(renderInline(line.replace(/^\s*[-*•]\s+/, '')));
                list.append(item);
            }

            container.append(list);
            continue;
        }

        if (lines.every((line) => /^\s*\d+[.)]\s+/.test(line))) {
            const list = element('ol', 'list-decimal space-y-1 pl-5 marker:text-indigo-500');

            for (const line of lines) {
                const item = element('li', '', '');
                item.append(renderInline(line.replace(/^\s*\d+[.)]\s+/, '')));
                list.append(item);
            }

            container.append(list);
            continue;
        }

        const separatorIndex = lines.findIndex((line, index) => index > 0 && isTableSeparator(line) && lines[index - 1].includes('|'));

        if (separatorIndex > 0) {
            const preceding = lines.slice(0, separatorIndex - 1).join('\n');

            if (preceding) {
                const paragraph = element('p', '', '');
                paragraph.append(renderInline(preceding));
                container.append(paragraph);
            }

            container.append(renderTable(lines.slice(separatorIndex - 1).filter((line) => line.includes('|'))));
            continue;
        }

        const paragraph = element('p', 'whitespace-pre-line', '');
        paragraph.append(renderInline(lines.join('\n')));
        container.append(paragraph);
    }

    return container;
}

function parseTableRow(line) {
    return line.trim().replace(/^\|/, '').replace(/\|$/, '').split('|').map((cell) => cell.trim());
}

function isTableSeparator(line) {
    const cells = parseTableRow(line);

    return cells.length > 1 && cells.every((cell) => /^:?-{3,}:?$/.test(cell));
}

function renderTable(lines) {
    const rows = lines.filter((line) => !isTableSeparator(line)).map(parseTableRow);
    const table = element('div', 'max-w-full overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700');
    const tableElement = element('table', 'min-w-full border-collapse text-left text-xs');
    const head = element('thead', 'bg-indigo-50 text-indigo-900 dark:bg-indigo-500/15 dark:text-indigo-100');
    const headerRow = element('tr', '', '');

    for (const text of rows[0] ?? []) {
        const cell = element('th', 'whitespace-nowrap border-b border-r border-gray-200 px-3 py-2 font-semibold dark:border-gray-700', '');
        cell.append(renderInline(text));
        headerRow.append(cell);
    }

    head.append(headerRow);
    tableElement.append(head);

    const body = element('tbody', '', '');

    for (const [rowIndex, row] of rows.slice(1).entries()) {
        const rowElement = element('tr', rowIndex % 2 ? 'bg-gray-50 dark:bg-gray-900/40' : '', '');

        for (let index = 0; index < (rows[0] ?? []).length; index += 1) {
            const cell = element('td', 'whitespace-nowrap border-t border-r border-gray-100 px-3 py-2 dark:border-gray-800', '');
            cell.append(renderInline(row[index] ?? '—'));
            rowElement.append(cell);
        }

        body.append(rowElement);
    }

    tableElement.append(body);
    table.append(tableElement);

    return table;
}

function initializeAgentChat(root) {
    if (root.dataset.initialized === 'true') return;
    root.dataset.initialized = 'true';

    const copy = JSON.parse(root.querySelector('[data-agent-copy]')?.textContent ?? '{}');
    activeCopy = copy;
    const historyPanel = root.querySelector('[data-history-panel]');
    const historyList = root.querySelector('[data-history-list]');
    const historyMore = root.querySelector('[data-history-more]');
    const historyToggleButtons = [...root.querySelectorAll('[data-toggle-history]')];
    const historyCollapseToggle = root.querySelector('[data-toggle-history="collapse"]');
    const historyExpandToggle = root.querySelector('[data-toggle-history="expand"]');
    const conversationDialog = root.querySelector('[data-conversation-dialog]');
    const conversationDialogForm = root.querySelector('[data-conversation-dialog-form]');
    const dialogTitle = root.querySelector('[data-dialog-title]');
    const dialogDescription = root.querySelector('[data-dialog-description]');
    const dialogNameField = root.querySelector('[data-dialog-name-field]');
    const dialogInput = root.querySelector('[data-dialog-input]');
    const dialogError = root.querySelector('[data-dialog-error]');
    const dialogCancel = root.querySelector('[data-dialog-cancel]');
    const dialogConfirm = root.querySelector('[data-dialog-confirm]');
    const chatPanel = root.querySelector('[data-chat-panel]');
    const chatTitle = root.querySelector('[data-chat-title]');
    const messagesPanel = root.querySelector('[data-messages]');
    const composer = root.querySelector('[data-composer]');
    const input = root.querySelector('[data-message-input]');
    const sendButton = root.querySelector('[data-send]');
    const voiceButton = root.querySelector('[data-voice]');
    const voiceStatus = root.querySelector('[data-voice-status]');
    const voiceTranscript = root.querySelector('[data-voice-transcript]');
    const errorPanel = root.querySelector('[data-error]');
    const welcomeTemplate = root.querySelector('[data-welcome]').cloneNode(true);

    const state = {
        conversations: [],
        historyPage: 1,
        hasMoreConversations: false,
        conversation: { id: crypto.randomUUID().replaceAll('-', ''), title: copy.new_conversation_title },
        messages: [],
        messagePage: 1,
        hasOlderMessages: false,
        isLoadingOlder: false,
        sending: false,
        pending: null,
        isNew: true,
    };
    let previousScrollTop = messagesPanel.scrollTop;
    let speechRecognition = null;
    let voicePrefix = '';
    let isListening = false;
    let dialogAction = null;
    let dialogConversation = null;
    let dialogReturnFocus = null;
    let dialogSubmitting = false;
    let historyCollapsed = false;
    let isChatShowing = false;

    function replaceId(urlTemplate, id) {
        return urlTemplate.replace('__ID__', encodeURIComponent(id));
    }

    async function request(url, options = {}) {
        const response = await fetch(url, {
            credentials: 'same-origin',
            ...options,
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(options.body ? { 'Content-Type': 'application/json' } : {}),
                ...(['POST', 'PATCH', 'DELETE'].includes(options.method) ? { 'X-CSRF-TOKEN': root.dataset.csrf } : {}),
                ...options.headers,
            },
        });

        const body = await response.json().catch(() => ({}));

        if (!response.ok) {
            const error = new Error(body.message ?? 'Request failed');
            error.status = response.status;
            throw error;
        }

        return body;
    }

    function setError(message = '') {
        errorPanel.textContent = message;
        errorPanel.classList.toggle('hidden', !message);
    }

    function setVoiceListening(listening) {
        isListening = listening;
        voiceStatus.hidden = !listening;
        voiceButton.disabled = state.sending;
        voiceButton.setAttribute('aria-pressed', String(listening));
        voiceButton.setAttribute('aria-label', listening ? copy.voice_stop : copy.voice_start);
        voiceButton.title = listening ? copy.voice_stop : copy.voice_start;
        voiceButton.querySelector('[data-voice-mic-icon]').classList.toggle('hidden', listening);
        voiceButton.querySelector('[data-voice-stop-icon]').classList.toggle('hidden', !listening);
        voiceButton.classList.toggle('bg-red-600', listening);
        voiceButton.classList.toggle('text-white', listening);
        voiceButton.classList.toggle('hover:bg-red-500', listening);
        voiceButton.classList.toggle('bg-gray-100', !listening);
        voiceButton.classList.toggle('text-gray-600', !listening);
        voiceButton.classList.toggle('hover:bg-gray-200', !listening);
        voiceButton.classList.toggle('dark:bg-gray-800', !listening);
        voiceButton.classList.toggle('dark:text-gray-300', !listening);
        voiceButton.classList.toggle('dark:hover:bg-gray-700', !listening);
    }

    function stopVoiceRecognition({ abort = false } = {}) {
        if (!speechRecognition) {
            setVoiceListening(false);
            return;
        }

        const activeRecognition = speechRecognition;

        if (abort) {
            activeRecognition.onend = null;
            activeRecognition.onerror = null;
            activeRecognition.onresult = null;
            speechRecognition = null;
            setVoiceListening(false);
            activeRecognition.abort();
            return;
        }

        activeRecognition.stop();
    }

    function toggleVoiceRecognition() {
        if (isListening) {
            stopVoiceRecognition();
            return;
        }

        const SpeechRecognition = window.SpeechRecognition || window.webkitSpeechRecognition;

        if (!SpeechRecognition) {
            setError(copy.voice_unsupported);
            return;
        }

        const recognition = new SpeechRecognition();
        speechRecognition = recognition;
        voicePrefix = input.value.trim();
        voiceTranscript.textContent = copy.voice_prompt;
        setError();
        recognition.lang = 'pt-BR';
        recognition.continuous = false;
        recognition.interimResults = true;
        recognition.maxAlternatives = 1;
        recognition.onstart = () => {
            if (speechRecognition === recognition) setVoiceListening(true);
        };
        recognition.onresult = (event) => {
            if (speechRecognition !== recognition) return;

            const spokenWords = Array.from(event.results)
                .map((result) => result[0]?.transcript.trim())
                .filter(Boolean)
                .join(' ');
            const content = [voicePrefix, spokenWords].filter(Boolean).join(' ').slice(0, 4000);

            input.value = content;
            voiceTranscript.textContent = content || copy.voice_prompt;
            input.dispatchEvent(new Event('input', { bubbles: true }));
        };
        recognition.onerror = (event) => {
            if (speechRecognition !== recognition || event.error === 'aborted') return;

            const errors = {
                'not-allowed': copy.voice_permission,
                'service-not-allowed': copy.voice_permission,
                'language-not-supported': copy.voice_language_unsupported,
                'language-not-available': copy.voice_language_unsupported,
                'no-speech': copy.voice_no_speech,
                network: copy.voice_network_error,
            };

            setError(errors[event.error] ?? copy.voice_error);
        };
        recognition.onend = () => {
            if (speechRecognition !== recognition) return;

            speechRecognition = null;
            setVoiceListening(false);
        };

        try {
            recognition.start();
        } catch {
            speechRecognition = null;
            setVoiceListening(false);
            setError(copy.voice_error);
        }
    }

    function scrollToLatest() {
        requestAnimationFrame(() => {
            messagesPanel.scrollTo({ top: messagesPanel.scrollHeight, behavior: 'smooth' });
        });
    }

    function updateHistoryVisibility() {
        const isDesktop = window.matchMedia('(min-width: 1024px)').matches;
        const isMobileChatView = isChatShowing && !isDesktop;

        historyPanel.classList.toggle('hidden', isMobileChatView);
        historyPanel.classList.toggle('lg:flex', true);
        historyPanel.classList.toggle('lg:w-80', !historyCollapsed);
        historyPanel.classList.toggle('lg:w-0', historyCollapsed);
        historyPanel.classList.toggle('lg:opacity-0', historyCollapsed);
        historyPanel.classList.toggle('lg:pointer-events-none', historyCollapsed);
        historyPanel.classList.toggle('lg:border-r-0', historyCollapsed);
        historyPanel.setAttribute('aria-hidden', String(historyCollapsed || isMobileChatView));
        historyPanel.inert = historyCollapsed || isMobileChatView;

        const label = historyCollapsed ? copy.show_conversations : copy.hide_conversations;
        const chevron = historyCollapsed ? 'M10 7l5 5-5 5' : 'M14 7l-5 5 5 5';

        historyToggleButtons.forEach((button) => {
            button.setAttribute('aria-expanded', String(!historyCollapsed));
            button.setAttribute('aria-label', label);
            button.title = label;
            button.querySelector('[data-history-chevron]')?.setAttribute('d', chevron);
        });

        historyExpandToggle.classList.toggle('hidden', !historyCollapsed);
        historyExpandToggle.classList.toggle('lg:inline-flex', historyCollapsed);
    }

    function setHistoryCollapsed(collapsed) {
        historyCollapsed = collapsed;
        updateHistoryVisibility();
    }

    function showChat(show) {
        isChatShowing = show;
        updateHistoryVisibility();
        chatPanel.classList.toggle('hidden', !show);
        chatPanel.classList.toggle('flex', show);
        chatPanel.classList.toggle('lg:flex', true);
    }

    function renderHistory() {
        historyList.replaceChildren();

        if (state.conversations.length === 0) {
            historyList.append(element('p', 'px-3 py-8 text-center text-sm text-gray-500 dark:text-gray-400', copy.history_empty));
        }

        for (const conversation of state.conversations) {
            const row = element('div', 'group relative rounded-xl border p-1 transition');
            const selected = state.conversation?.id === conversation.id;
            row.classList.add(...(selected
                ? ['border-indigo-200', 'bg-indigo-50', 'dark:border-indigo-500/40', 'dark:bg-indigo-500/10']
                : ['border-transparent', 'hover:bg-gray-100', 'dark:hover:bg-gray-700/60']));
            const openButton = element('button', 'flex w-full min-w-0 items-center gap-3 rounded-lg py-2 pl-2 pr-16 text-left transition sm:pr-2 sm:group-hover:pr-16 sm:group-focus-within:pr-16', '');
            openButton.type = 'button';
            openButton.setAttribute('aria-current', selected ? 'true' : 'false');
            openButton.setAttribute('data-conversation-open', '');
            openButton.append(element('span', 'flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-indigo-500 dark:bg-gray-700 dark:text-indigo-300', '✦'));

            const details = element('span', 'min-w-0 flex-1', '');
            details.append(element('span', 'block truncate text-sm font-medium text-gray-800 dark:text-gray-100', conversation.title || copy.new_conversation_title));
            details.append(element('span', 'mt-1 block text-xs text-gray-500 dark:text-gray-400', formatRelativeDate(conversation.last_message_at || conversation.updated_at, copy.history_saved)));
            openButton.append(details);
            openButton.addEventListener('click', () => void openConversation(conversation));
            row.append(openButton);

            const actions = element('span', 'absolute right-2 top-1/2 z-10 flex -translate-y-1/2 items-center gap-1 rounded-lg bg-white dark:bg-gray-800');
            const canHover = window.matchMedia('(hover: hover)').matches;

            if (canHover) actions.classList.add('pointer-events-none', 'opacity-0', 'transition-opacity', 'group-hover:pointer-events-auto', 'group-hover:opacity-100', 'group-focus-within:pointer-events-auto', 'group-focus-within:opacity-100');

            const renameButton = createIconButton(copy.conversation_rename, 'flex h-8 w-8 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100 hover:text-indigo-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 dark:text-gray-300 dark:hover:bg-gray-700 dark:hover:text-indigo-300', 'M12 20h9 M16.5 3.5a2.12 2.12 0 0 1 3 3L8 18l-4 1 1-4Z');
            const deleteButton = createIconButton(copy.conversation_delete, 'flex h-8 w-8 items-center justify-center rounded-lg text-gray-500 hover:bg-red-50 hover:text-red-600 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500 dark:text-gray-300 dark:hover:bg-red-950/40 dark:hover:text-red-300', 'M3 6h18 M8 6V4h8v2 M19 6l-1 14H6L5 6 M10 11v5 M14 11v5');

            renameButton.addEventListener('click', () => openConversationDialog('rename', conversation, renameButton));
            deleteButton.addEventListener('click', () => openConversationDialog('delete', conversation, deleteButton));
            actions.append(renameButton, deleteButton);
            row.append(actions);
            historyList.append(row);
        }

        historyMore.classList.toggle('hidden', !state.hasMoreConversations);
    }

    function openConversationDialog(action, conversation, returnFocus) {
        dialogAction = action;
        dialogConversation = conversation;
        dialogReturnFocus = returnFocus;
        dialogError.hidden = true;
        dialogError.textContent = '';

        const isRenaming = action === 'rename';
        dialogTitle.textContent = isRenaming ? copy.conversation_rename_title : copy.conversation_delete_title;
        dialogDescription.textContent = isRenaming ? copy.conversation_rename_help : copy.conversation_delete_help;
        dialogNameField.hidden = !isRenaming;
        dialogInput.required = isRenaming;
        dialogInput.value = conversation.title || '';
        dialogConfirm.textContent = isRenaming ? copy.conversation_save : copy.conversation_delete_confirm;
        dialogConfirm.classList.toggle('bg-indigo-600', isRenaming);
        dialogConfirm.classList.toggle('hover:bg-indigo-500', isRenaming);
        dialogConfirm.classList.toggle('bg-red-600', !isRenaming);
        dialogConfirm.classList.toggle('hover:bg-red-500', !isRenaming);

        conversationDialog.showModal();
        (isRenaming ? dialogInput : dialogConfirm).focus();
    }

    async function submitConversationDialog(event) {
        event.preventDefault();

        if (!dialogAction || !dialogConversation || dialogSubmitting) return;

        if (dialogAction === 'rename') {
            const title = dialogInput.value.trim();

            if (!title) {
                dialogInput.reportValidity();
                return;
            }

            dialogSubmitting = true;
            dialogConfirm.disabled = true;

            try {
                const body = await request(replaceId(root.dataset.updateConversationUrl, dialogConversation.id), {
                    method: 'PATCH',
                    body: JSON.stringify({ title }),
                });

                state.conversations = state.conversations.map((conversation) => conversation.id === dialogConversation.id
                    ? { ...conversation, title: body.data.title }
                    : conversation);

                if (state.conversation?.id === dialogConversation.id) {
                    state.conversation.title = body.data.title;
                    chatTitle.textContent = body.data.title;
                }

                conversationDialog.close();
                renderHistory();
            } catch {
                dialogSubmitting = false;
                dialogConfirm.disabled = false;
                dialogError.textContent = copy.conversation_rename_failed;
                dialogError.hidden = false;
            }

            return;
        }

        dialogSubmitting = true;
        dialogConfirm.disabled = true;

        try {
            const deletedConversationId = dialogConversation.id;

            await request(replaceId(root.dataset.deleteConversationUrl, deletedConversationId), { method: 'DELETE' });
            state.conversations = state.conversations.filter((conversation) => conversation.id !== deletedConversationId);

            if (state.conversation?.id === deletedConversationId) {
                state.conversation = { id: crypto.randomUUID().replaceAll('-', ''), title: copy.new_conversation_title };
                state.isNew = true;
                state.messages = [];
                state.messagePage = 1;
                state.hasOlderMessages = false;
                state.isLoadingOlder = false;
                state.pending = null;
                chatTitle.textContent = copy.new_conversation_title;
                input.value = '';
                input.style.height = '';
                setError();
                renderMessages();
                showChat(false);
            }

            conversationDialog.close();
            renderHistory();
        } catch {
            dialogSubmitting = false;
            dialogConfirm.disabled = false;
            dialogError.textContent = copy.conversation_delete_failed;
            dialogError.hidden = false;
        }
    }

    function appendMessage(message) {
        const isUser = message.role === 'user';
        const row = element('div', `flex ${isUser ? 'justify-end' : 'justify-start'}`, '');
        const bubble = element('article', `max-w-[92%] rounded-2xl px-4 py-3 sm:max-w-[82%] ${isUser
            ? 'rounded-br-md bg-indigo-600 text-white'
            : 'rounded-bl-md border border-gray-200 bg-gray-50 dark:border-gray-700 dark:bg-gray-900/60'}`, '');

        if (isUser) {
            bubble.append(element('p', 'whitespace-pre-wrap break-words text-sm leading-6', message.content));
        } else if (message.content?.trim()) {
            bubble.append(renderAssistantContent(message.content));
        } else {
            bubble.append(element('p', 'text-sm text-gray-500 dark:text-gray-400', copy.empty_response));
        }

        row.append(bubble);
        messagesPanel.append(row);
    }

    function renderMessages({ scroll = true } = {}) {
        messagesPanel.replaceChildren();
        messagesPanel.classList.remove('items-center');

        if (state.isNew && state.messages.length === 0 && !state.sending) {
            const welcome = welcomeTemplate.cloneNode(true);
            welcome.classList.remove('hidden');
            welcome.classList.add('min-h-full');
            welcome.querySelectorAll('[data-quick-prompt]').forEach((button) => {
                button.addEventListener('click', () => {
                    input.value = button.dataset.quickPrompt;
                    input.dispatchEvent(new Event('input', { bubbles: true }));
                    input.focus();
                });
            });
            messagesPanel.append(welcome);
        } else {
            if (state.hasOlderMessages) {
                const older = element('button', 'mx-auto block rounded-lg px-3 py-2 text-sm font-medium text-indigo-600 hover:bg-indigo-50 disabled:cursor-wait disabled:opacity-60 dark:text-indigo-300 dark:hover:bg-indigo-500/10', state.isLoadingOlder ? copy.loading_older_messages : copy.load_older_messages);
                older.type = 'button';
                older.disabled = state.isLoadingOlder;
                older.addEventListener('click', () => void loadOlderMessages({ preserveAnchor: false }));
                messagesPanel.append(older);
            }

            for (const message of state.messages) appendMessage(message);

            if (state.sending) {
                const activity = element('div', 'flex justify-start', '');
                const bubble = element('div', 'rounded-2xl rounded-bl-md border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-500 dark:border-gray-700 dark:bg-gray-900/60 dark:text-gray-300', copy.agent_thinking);
                activity.append(bubble);
                messagesPanel.append(activity);
            }
        }

        if (scroll) scrollToLatest();
    }

    async function loadHistory({ append = false } = {}) {
        const body = await request(`${root.dataset.conversationsUrl}?page=${append ? state.historyPage + 1 : 1}`);
        state.historyPage = append ? state.historyPage + 1 : 1;
        state.conversations = append ? [...state.conversations, ...body.data] : body.data;
        state.hasMoreConversations = Boolean(body.next_page_url);
        renderHistory();
    }

    async function loadOlderMessages({ preserveAnchor = true } = {}) {
        if (!state.hasOlderMessages || state.isLoadingOlder || state.conversation === null) return;
        const conversationId = state.conversation.id;
        const initialScrollHeight = messagesPanel.scrollHeight;
        const initialScrollTop = messagesPanel.scrollTop;
        let loadedOlderMessages = false;

        state.isLoadingOlder = true;
        renderMessages({ scroll: false });

        try {
            const body = await request(`${replaceId(root.dataset.conversationUrl, conversationId)}?page=${state.messagePage + 1}`);
            if (state.conversation?.id !== conversationId) return;

            state.messagePage += 1;
            state.messages = [...body.data.reverse(), ...state.messages];
            state.hasOlderMessages = Boolean(body.next_page_url);
            loadedOlderMessages = true;
        } catch {
            if (state.conversation?.id === conversationId) setError(copy.messages_load_error);
        } finally {
            if (state.conversation?.id === conversationId) {
                state.isLoadingOlder = false;
                renderMessages({ scroll: false });

                if (loadedOlderMessages) {
                    requestAnimationFrame(() => {
                        if (state.conversation?.id !== conversationId) return;

                        if (preserveAnchor) {
                            const addedHeight = messagesPanel.scrollHeight - initialScrollHeight;
                            messagesPanel.scrollTop = initialScrollTop + addedHeight;
                        } else {
                            messagesPanel.scrollTop = 0;
                        }

                        previousScrollTop = messagesPanel.scrollTop;
                    });
                }
            }
        }
    }

    async function openConversation(conversation) {
        stopVoiceRecognition({ abort: true });
        state.conversation = conversation;
        const conversationId = conversation.id;
        state.isNew = false;
        state.pending = null;
        state.messagePage = 1;
        state.messages = [];
        state.hasOlderMessages = false;
        state.isLoadingOlder = false;
        messagesPanel.scrollTop = 0;
        previousScrollTop = 0;
        chatTitle.textContent = conversation.title || copy.new_conversation_title;
        setError();
        showChat(true);
        renderHistory();
        renderMessages();

        try {
            const body = await request(replaceId(root.dataset.conversationUrl, conversation.id));
            if (state.conversation?.id !== conversationId) return;

            state.messages = body.data.reverse();
            state.hasOlderMessages = Boolean(body.next_page_url);
            renderMessages();
        } catch {
            if (state.conversation?.id === conversationId) setError(copy.messages_load_error);
        }
    }

    function newConversation() {
        stopVoiceRecognition({ abort: true });
        state.conversation = { id: crypto.randomUUID().replaceAll('-', ''), title: copy.new_conversation_title };
        state.isNew = true;
        state.messages = [];
        state.messagePage = 1;
        state.hasOlderMessages = false;
        state.isLoadingOlder = false;
        state.pending = null;
        messagesPanel.scrollTop = 0;
        previousScrollTop = 0;
        chatTitle.textContent = copy.new_conversation_title;
        input.value = '';
        input.style.height = '';
        setError();
        showChat(true);
        renderHistory();
        renderMessages();
        input.focus();
    }

    async function send(event) {
        event.preventDefault();
        stopVoiceRecognition({ abort: true });

        const content = input.value.trim();

        if (!content || state.sending || !state.conversation) return;

        const targetConversation = state.conversation;

        if (state.pending?.content !== content) {
            state.pending = { content, requestKey: crypto.randomUUID().replaceAll('-', '') };
        }
        const requestKey = state.pending.requestKey;
        const optimisticMessageId = `pending-${requestKey}`;

        state.sending = true;
        state.isNew = false;
        setError();
        voiceButton.disabled = true;
        input.value = '';
        input.style.height = '';
        sendButton.disabled = true;
        state.messages = state.messages.filter((message) => !message.id.startsWith('pending-'));
        state.messages.push({ id: optimisticMessageId, role: 'user', content });
        renderMessages();

        try {
            const body = await request(replaceId(root.dataset.sendUrl, targetConversation.id), {
                method: 'POST',
                body: JSON.stringify({ content, request_key: requestKey }),
            });

            if (state.conversation?.id === targetConversation.id) {
                state.messages = [...state.messages.filter((message) => !message.id.startsWith('pending-')), ...body.data];
                state.conversation.title = state.conversation.title === copy.new_conversation_title
                    ? content.slice(0, 70)
                    : state.conversation.title;
                chatTitle.textContent = state.conversation.title;
                state.pending = null;
                state.isNew = false;
            }

            await loadHistory().catch(() => setError(copy.history_load_error));
        } catch (error) {
            if (state.conversation?.id === targetConversation.id) {
                state.messages = state.messages.filter((message) => message.id !== optimisticMessageId);
                input.value = content;
                input.dispatchEvent(new Event('input', { bubbles: true }));
            }
            const message = error.status === 503
                ? copy.agent_unavailable
                : error.status === 429
                    ? copy.rate_limited
                    : error.status === 409
                        ? copy.busy
                        : error.status >= 500
                            ? copy.server_error
                            : error.status
                                ? error.message
                                : copy.network_error;
            if (state.conversation?.id === targetConversation.id) setError(message);
        } finally {
            state.sending = false;
            voiceButton.disabled = false;
            sendButton.disabled = input.value.trim().length === 0;
            renderMessages();
            input.focus();
        }
    }

    root.querySelector('[data-new-chat]').addEventListener('click', newConversation);
    historyToggleButtons.forEach((button) => button.addEventListener('click', () => {
        const collapsed = !historyCollapsed;

        setHistoryCollapsed(collapsed);
        (collapsed ? historyExpandToggle : historyCollapseToggle).focus();
    }));
    window.matchMedia('(min-width: 1024px)').addEventListener('change', (event) => {
        if (!event.matches) setHistoryCollapsed(false);
    });
    root.querySelector('[data-back-to-history]').addEventListener('click', () => {
        stopVoiceRecognition({ abort: true });
        showChat(false);
    });
    historyMore.addEventListener('click', async () => {
        historyMore.disabled = true;

        try {
            await loadHistory({ append: true });
        } catch {
            setError(copy.history_load_error);
        } finally {
            historyMore.disabled = false;
        }
    });
    voiceButton.addEventListener('click', toggleVoiceRecognition);
    composer.addEventListener('submit', (event) => void send(event));
    input.addEventListener('input', () => {
        input.style.height = 'auto';
        input.style.height = `${Math.min(input.scrollHeight, 160)}px`;
        sendButton.disabled = state.sending || input.value.trim().length === 0;
    });
    input.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && !event.shiftKey) {
            event.preventDefault();
            composer.requestSubmit();
        }
    });
    dialogCancel.addEventListener('click', () => conversationDialog.close());
    conversationDialog.addEventListener('click', (event) => {
        if (event.target === conversationDialog) conversationDialog.close();
    });
    conversationDialog.addEventListener('close', () => {
        const focusTarget = dialogReturnFocus;

        dialogAction = null;
        dialogConversation = null;
        dialogReturnFocus = null;
        dialogSubmitting = false;
        dialogConfirm.disabled = false;

        if (focusTarget?.isConnected) {
            focusTarget.focus();
        } else {
            historyList.focus();
        }
    });
    conversationDialogForm.addEventListener('submit', (event) => void submitConversationDialog(event));
    messagesPanel.addEventListener('scroll', () => {
        const currentScrollTop = messagesPanel.scrollTop;
        const isScrollingUp = currentScrollTop < previousScrollTop;
        previousScrollTop = currentScrollTop;

        if (isScrollingUp && currentScrollTop <= 48 && state.hasOlderMessages) {
            void loadOlderMessages();
        }
    }, { passive: true });
    input.dispatchEvent(new Event('input', { bubbles: true }));

    loadHistory().catch(() => {
        const retry = element('button', 'mx-auto block rounded-lg px-3 py-5 text-center text-sm text-red-600 hover:bg-red-50 dark:text-red-300 dark:hover:bg-red-950/30', copy.history_load_error);
        retry.type = 'button';
        retry.addEventListener('click', () => void loadHistory().catch(() => {}));
        historyList.replaceChildren(retry);
    });
    chatTitle.textContent = state.conversation.title;
    showChat(!window.matchMedia('(min-width: 1024px)').matches);
    renderMessages();
}

export function startAgentChat() {
    document.querySelectorAll('[data-agent-chat]').forEach(initializeAgentChat);
}

document.addEventListener('DOMContentLoaded', startAgentChat);
document.addEventListener('livewire:navigated', startAgentChat);
