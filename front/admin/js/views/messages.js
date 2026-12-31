/**
 * Messagerie : les messages du formulaire de la page Contact (ils arrivent aussi par e-mail).
 * Liste à gauche, message ouvert à droite (l'un après l'autre sur téléphone). Ouvrir un message le marque comme lu.
 * « Indésirables » (#/messages/indesirables) : les messages suspects, gardés à part sans e-mail ni notification.
 */
import { api, ApiError } from '../api.js';
import { el, escapeHtml, toast, withLoading, confirmDialog } from '../ui.js';
import { LANGUAGES } from '../components/form.js';
import { events } from '../store.js';

const DAY = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short' });
const DAY_YEAR = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' });
const TIME = new Intl.DateTimeFormat('fr-FR', { hour: '2-digit', minute: '2-digit' });
const FULL = new Intl.DateTimeFormat('fr-FR', { dateStyle: 'full', timeStyle: 'short' });

function shortDate(iso) {
    const date = new Date(iso);
    const now = new Date();
    if (date.toDateString() === now.toDateString()) return TIME.format(date);
    return (date.getFullYear() === now.getFullYear() ? DAY : DAY_YEAR).format(date);
}

function announceUnread(count) {
    events.dispatchEvent(new CustomEvent('unread', { detail: count }));
}

const SPAM = 'indesirables';

export async function render(container, params, { setAddress }) {
    const inSpam = params.id === SPAM;
    const state = { filter: inSpam ? SPAM : 'tous', search: '', page: 1, data: null, openId: params.id && !inSpam ? Number(params.id) : null };

    container.append(el(`
        <div class="inbox${state.openId ? ' is-reading' : ''}">
            <div class="inbox-toolbar">
                <div class="tabs">
                    <button type="button" class="tab" data-filter="tous">Tous</button>
                    <button type="button" class="tab" data-filter="non-lus">Non lus <span class="tab-count" data-count="unread" hidden></span></button>
                    <button type="button" class="tab" data-filter="${SPAM}">Indésirables <span class="tab-count is-quiet" data-count="spam_unread" hidden></span></button>
                </div>
                <label class="search"><i class="fas fa-search"></i><input type="search" placeholder="Chercher (nom, e-mail, sujet, texte)…" aria-label="Chercher un message"></label>
            </div>
            <div class="inbox-layout">
                <section class="card inbox-list"><div class="loading">Chargement…</div></section>
                <section class="card inbox-reader"></section>
            </div>
        </div>`));
    const root = container.querySelector('.inbox');
    const listEl = root.querySelector('.inbox-list');
    const reader = root.querySelector('.inbox-reader');

    async function load() {
        const query = new URLSearchParams({ filtre: state.filter, page: String(state.page) });
        if (state.search) query.set('recherche', state.search);
        try {
            state.data = await api(`/messages?${query}`);
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            listEl.innerHTML = `<div class="empty"><i class="fas fa-exclamation-triangle"></i>${escapeHtml(e.message)}</div>`;
            return;
        }
        if (state.page > state.data.last_page && state.data.last_page > 0) {
            state.page = state.data.last_page;
            return load();
        }
        drawList();
        setCounts(state.data);
    }

    /** Les non lus : seuls ceux de la messagerie comptent dans le menu. */
    function setCounts(counts) {
        root.querySelectorAll('.tab-count').forEach((badge) => {
            badge.textContent = counts[badge.dataset.count];
            badge.hidden = !counts[badge.dataset.count];
        });
        announceUnread(counts.unread);
    }

    function selectFilter(filter) {
        state.filter = filter;
        state.page = 1;
        root.querySelectorAll('[data-filter]').forEach((tab) => tab.classList.toggle('active', tab.dataset.filter === filter));
    }

    function emptyText() {
        if (state.search) return state.filter === SPAM ? 'Aucun indésirable ne correspond à cette recherche.' : 'Aucun message ne correspond à cette recherche. Regardez aussi dans « Indésirables ».';
        if (state.filter === SPAM) return 'Aucun indésirable. Les publicités envoyées par des robots seront rangées ici.';
        return state.filter === 'non-lus' ? 'Aucun message non lu.' : 'Aucun message pour le moment. Les messages du formulaire de contact arriveront ici.';
    }

    function drawList() {
        const { messages, page, last_page: lastPage, total } = state.data;
        if (!messages.length) {
            listEl.innerHTML = `<div class="empty"><i class="fas fa-inbox"></i>${emptyText()}</div>`;
            return;
        }
        listEl.innerHTML = `
            ${state.filter === SPAM ? `
                <div class="inbox-note">
                    <p>Messages suspects : ni e-mail, ni cloche. Regardez de temps en temps si un vrai message s'y trouve.</p>
                    ${state.search ? '' : '<button type="button" class="btn btn-danger btn-small" data-action="empty-spam"><i class="fas fa-trash"></i> Vider le dossier</button>'}
                </div>` : ''}
            <ul class="inbox-items">
                ${messages.map((message) => `
                    <li>
                        <button type="button" class="inbox-item${message.read ? '' : ' is-unread'}${message.id === state.openId ? ' active' : ''}" data-id="${message.id}">
                            <span class="inbox-line"><b>${escapeHtml(message.name)}</b><time datetime="${escapeHtml(message.received_at)}">${shortDate(message.received_at)}</time></span>
                            <span class="inbox-subject">${escapeHtml(message.subject)}</span>
                            <span class="inbox-excerpt">${escapeHtml(message.excerpt)}</span>
                        </button>
                    </li>`).join('')}
            </ul>
            ${lastPage > 1 ? `
                <div class="inbox-pages">
                    <button type="button" class="btn btn-ghost btn-small" data-page="${page - 1}"${page <= 1 ? ' disabled' : ''}><i class="fas fa-chevron-left"></i> Plus récents</button>
                    <span>Page ${page} sur ${lastPage} · ${total} messages</span>
                    <button type="button" class="btn btn-ghost btn-small" data-page="${page + 1}"${page >= lastPage ? ' disabled' : ''}>Plus anciens <i class="fas fa-chevron-right"></i></button>
                </div>` : ''}`;
    }

    function drawEmptyReader() {
        reader.innerHTML = '<div class="empty"><i class="fas fa-envelope-open-text"></i>Choisissez un message pour le lire.</div>';
    }

    async function open(id) {
        state.openId = id;
        setAddress(`/messages/${id}`);
        root.classList.add('is-reading');
        listEl.querySelectorAll('.inbox-item').forEach((item) => item.classList.toggle('active', Number(item.dataset.id) === id));
        reader.innerHTML = '<div class="loading">Chargement…</div>';
        let response;
        try {
            response = await api(`/messages/${id}`);
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            reader.innerHTML = `<div class="empty"><i class="fas fa-exclamation-triangle"></i>${escapeHtml(e.message)}</div>`;
            return;
        }
        if (state.openId !== id) return;
        const { message } = response;
        const isSpam = message.spam !== null;
        if (isSpam !== (state.filter === SPAM)) {
            // Ouvert par la recherche ou une notification : la liste montre le dossier où il est rangé.
            selectFilter(isSpam ? SPAM : 'tous');
            await load();
            if (state.openId !== id) return;
        }
        setCounts(response);
        const item = listEl.querySelector(`.inbox-item[data-id="${id}"]`);
        item?.classList.remove('is-unread');
        const summary = state.data?.messages.find((entry) => entry.id === id);
        if (summary) summary.read = true;

        const language = LANGUAGES.find((lang) => lang.code === message.lang);
        const reply = `mailto:${message.email}?subject=${encodeURIComponent(`Re: ${message.subject}`)}`;
        reader.innerHTML = `
            <button type="button" class="btn btn-ghost btn-small inbox-back"><i class="fas fa-arrow-left"></i> ${isSpam ? 'Indésirables' : 'Tous les messages'}</button>
            <h2 class="reader-subject"></h2>
            <div class="reader-meta">
                <div><b class="reader-name"></b> <${isSpam ? 'span' : 'a'} class="reader-email"></${isSpam ? 'span' : 'a'}></div>
                <time></time>
                ${language ? `<span class="badge badge-new"><i class="fas fa-language"></i> Écrit depuis la version ${escapeHtml(language.label)} du site</span>` : ''}
            </div>
            ${isSpam ? `
                <div class="reader-spam">
                    <i class="fas fa-ban"></i>
                    <p><b>Message suspect.</b> ${escapeHtml(message.spam)} Si c'est une publicité, n'y répondez pas et n'ouvrez pas ses liens.</p>
                </div>` : ''}
            <div class="reader-body"></div>
            <div class="reader-actions">
                ${isSpam ? `
                    <button type="button" class="btn btn-primary" data-action="restore"><i class="fas fa-inbox"></i> Ce n'est pas un indésirable</button>` : `
                    <a class="btn btn-primary" href="${escapeHtml(reply)}"><i class="fas fa-reply"></i> Répondre par e-mail</a>
                    <button type="button" class="btn btn-ghost" data-action="unread"><i class="fas fa-envelope"></i> Marquer comme non lu</button>
                    <button type="button" class="btn btn-ghost" data-action="spam"><i class="fas fa-ban"></i> Indésirable</button>`}
                <button type="button" class="btn btn-danger" data-action="delete"><i class="fas fa-trash"></i> Supprimer</button>
            </div>`;
        reader.querySelector('.reader-subject').textContent = message.subject;
        reader.querySelector('.reader-name').textContent = message.name;
        const email = reader.querySelector('.reader-email');
        email.textContent = `<${message.email}>`;
        if (!isSpam) email.href = `mailto:${message.email}`;
        const time = reader.querySelector('time');
        time.dateTime = message.received_at;
        time.textContent = FULL.format(new Date(message.received_at));
        reader.querySelector('.reader-body').textContent = message.body;

        reader.querySelector('.inbox-back').addEventListener('click', closeReader);
        const change = (action, body, then) => reader.querySelector(`[data-action="${action}"]`)?.addEventListener('click', async (event) => {
            try {
                const result = await withLoading(event.currentTarget, () => api(`/messages/${id}`, { method: 'PATCH', body }));
                toast(result.notice, 'info');
                await then();
            } catch (e) {
                if (!(e instanceof ApiError)) throw e;
                toast(e.message, 'error');
            }
        });
        const backToList = () => {
            closeReader();
            return load();
        };
        change('unread', { read: false }, backToList);
        change('spam', { spam: true }, backToList);
        // Remis avec les autres, il reste ouvert : on peut y répondre tout de suite.
        change('restore', { spam: false }, () => open(id));
        reader.querySelector('[data-action="delete"]').addEventListener('click', async (event) => {
            const ok = await confirmDialog({
                title: 'Supprimer ce message ?',
                message: isSpam
                    ? `Le message de ${message.name} sera supprimé pour toujours.`
                    : `Le message de ${message.name} sera supprimé de la messagerie. S'il est aussi arrivé par e-mail, il reste dans cette boîte.`,
                confirm: 'Supprimer',
                danger: true,
            });
            if (!ok) return;
            try {
                const result = await withLoading(event.currentTarget, () => api(`/messages/${id}`, { method: 'DELETE' }));
                toast(result.notice);
                await backToList();
            } catch (e) {
                if (!(e instanceof ApiError)) throw e;
                toast(e.message, 'error');
            }
        });
    }

    async function emptySpam() {
        // Un message arrivé depuis l'ouverture de l'écran doit être vu avant d'être supprimé.
        await load();
        const { total } = state.data;
        if (!total) return;
        const ok = await confirmDialog({
            title: 'Vider le dossier « Indésirables » ?',
            message: total > 1 ? `Les ${total} messages de ce dossier seront supprimés pour toujours.` : 'Le message de ce dossier sera supprimé pour toujours.',
            confirm: 'Vider le dossier',
            danger: true,
        });
        if (!ok) return;
        try {
            const result = await withLoading(listEl.querySelector('[data-action="empty-spam"]'), () => api(`/messages/${SPAM}`, { method: 'DELETE' }));
            toast(result.notice);
            closeReader();
            await load();
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            toast(e.message, 'error');
        }
    }

    function closeReader() {
        state.openId = null;
        setAddress(state.filter === SPAM ? `/messages/${SPAM}` : '/messages');
        root.classList.remove('is-reading');
        listEl.querySelectorAll('.inbox-item.active').forEach((item) => item.classList.remove('active'));
        drawEmptyReader();
    }

    listEl.addEventListener('click', (event) => {
        const item = event.target.closest('.inbox-item');
        if (item) return open(Number(item.dataset.id));
        const emptyButton = event.target.closest('[data-action="empty-spam"]');
        if (emptyButton) return emptySpam();
        const pageButton = event.target.closest('[data-page]');
        if (pageButton) {
            state.page = Number(pageButton.dataset.page);
            load().then(() => listEl.scrollIntoView({ block: 'start' }));
        }
    });
    root.querySelectorAll('[data-filter]').forEach((tab) => tab.addEventListener('click', () => {
        const changesFolder = (tab.dataset.filter === SPAM) !== (state.filter === SPAM);
        selectFilter(tab.dataset.filter);
        if (changesFolder) closeReader();
        load();
    }));
    let timer;
    root.querySelector('input[type=search]').addEventListener('input', (event) => {
        clearTimeout(timer);
        timer = setTimeout(() => {
            state.search = event.target.value.trim();
            state.page = 1;
            load();
        }, 300);
    });

    selectFilter(state.filter);
    drawEmptyReader();
    await load();
    if (state.openId) await open(state.openId);

    return () => clearTimeout(timer);
}
