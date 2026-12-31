/**
 * La recherche de l'administration : un grand champ sur le tableau de bord, et une fenêtre (bouton « Rechercher » de la
 * barre du haut, ou Ctrl+K). Les résultats viennent de l'API (App\Support\Admin\AdminSearch) : un clic ouvre le bon
 * champ. Champ vide : les derniers écrans ouverts sur cet ordinateur.
 */
import { api } from '../api.js';
import { el, escapeHtml, openModal } from '../ui.js';

const RECENT_KEY = 'passot-admin-recents';
const RECENT_MAX = 5;
const WAIT = 200;

let uid = 0;

// ---------- Derniers écrans ouverts ----------

/** Les derniers écrans ouverts (`[{ path, title, icon }]`), le plus récent d'abord. */
function recentScreens() {
    try {
        const items = JSON.parse(localStorage.getItem(RECENT_KEY) || '[]');
        return Array.isArray(items) ? items.filter((item) => item && typeof item.path === 'string' && typeof item.title === 'string') : [];
    } catch {
        return [];
    }
}

/** Retient un écran ouvert. */
export function rememberScreen({ path, title, icon }) {
    try {
        const items = [{ path, title, icon }, ...recentScreens().filter((item) => item.path !== path)];
        // Un de plus que le nombre montré : l'écran ouvert n'est pas proposé.
        localStorage.setItem(RECENT_KEY, JSON.stringify(items.slice(0, RECENT_MAX + 1)));
    } catch {
        // Pas de stockage sur cet appareil : la recherche marche sans.
    }
}

// ---------- Mots en valeur ----------

/** Les lettres d'un texte sans accents ni majuscules (« É » → « e », « œ » → « oe »), avec la place de chacune dans le texte. */
function simplify(text) {
    let simple = '';
    const places = [];
    [...text].reduce((index, char) => {
        const letters = char.toLowerCase().replace('œ', 'oe').replace('æ', 'ae').replace('ß', 'ss').replace('ł', 'l').normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        for (const letter of letters) {
            simple += letter;
            places.push(index);
        }
        return index + char.length;
    }, 0);
    places.push(text.length);
    return { simple, places };
}

/** Le texte échappé, avec les mots cherchés dans <mark>. */
export function markWords(text, words) {
    const { simple, places } = simplify(text);
    const found = new Array(text.length).fill(false);
    words.flatMap((word) => (word.startsWith('email') ? [word, word.replace('email', 'e-mail')] : [word])).forEach((word) => {
        // Le début d'un mot, puis le mot entier.
        const pattern = new RegExp(`(^|[^a-z0-9])(${word.replace(/[.*+?^${}()|[\]\\/]/g, '\\$&')}[a-z0-9]*)`, 'g');
        for (const match of simple.matchAll(pattern)) {
            const start = match.index + match[1].length;
            found.fill(true, places[start], places[start + match[2].length]);
        }
    });

    let html = '';
    for (let start = 0; start < text.length;) {
        let end = start + 1;
        while (end < text.length && found[end] === found[start]) end++;
        const part = escapeHtml(text.slice(start, end));
        html += found[start] ? `<mark>${part}</mark>` : part;
        start = end;
    }
    return html;
}

// ---------- Le champ et ses résultats ----------

/**
 * @param {{large?: boolean, onPick?: () => void}} options  `onPick` : un résultat a été choisi
 */
export function searchBox({ large = false, onPick = () => {} } = {}) {
    const id = `finder-${++uid}`;
    const element = el(`
        <div class="finder${large ? ' finder-large' : ''}">
            <label class="finder-field">
                <i class="fas fa-search"></i>
                <span class="sr-only">Rechercher dans l'administration</span>
                <input type="search" maxlength="200" autocomplete="off" spellcheck="false" placeholder="Un mot, un nom, une phrase du site…" role="combobox" aria-autocomplete="list" aria-expanded="false" aria-controls="${id}">
                <kbd title="Ctrl et K ouvrent la recherche depuis n'importe quel écran">Ctrl K</kbd>
            </label>
            <div class="finder-panel" hidden>
                <div class="finder-results" id="${id}" role="listbox" aria-label="Résultats"></div>
                <p class="finder-note" role="status"></p>
            </div>
        </div>`);
    const input = element.querySelector('input');
    const panel = element.querySelector('.finder-panel');
    const results = element.querySelector('.finder-results');
    const note = element.querySelector('.finder-note');
    let timer = null;
    let asked = 0;
    let shown = null;
    let active = -1;

    const options = () => [...results.querySelectorAll('[role="option"]')];

    function setOpen(open) {
        panel.hidden = !open;
        input.setAttribute('aria-expanded', String(open));
        if (!open) setActive(-1);
    }

    function setActive(index) {
        const items = options();
        active = items.length ? Math.max(-1, Math.min(index, items.length - 1)) : -1;
        items.forEach((item, i) => {
            item.classList.toggle('is-active', i === active);
            item.setAttribute('aria-selected', String(i === active));
        });
        if (active >= 0) {
            input.setAttribute('aria-activedescendant', items[active].id);
            items[active].scrollIntoView({ block: 'nearest' });
        } else {
            input.removeAttribute('aria-activedescendant');
        }
    }

    function show(groups, words, message) {
        let index = 0;
        results.innerHTML = groups.map((group) => `
            <div class="finder-group" role="group" aria-label="${escapeHtml(group.label)}">
                <div class="finder-title"><b>${escapeHtml(group.label)}</b>${group.total > group.items.length ? `<span>${group.items.length} sur ${group.total}</span>` : ''}</div>
                ${group.items.map((item) => `
                    <a href="#${escapeHtml(item.path)}" class="finder-item" role="option" id="${id}-${index++}" aria-selected="false" tabindex="-1">
                        <i class="${escapeHtml(item.icon)}"></i>
                        <span>
                            <b>${markWords(item.label, words)}</b>
                            ${item.excerpt ? `<em>${markWords(item.excerpt, words)}</em>` : ''}
                            ${item.place ? `<small>${escapeHtml(item.place)}</small>` : ''}
                        </span>
                        ${item.draft ? '<span class="badge badge-draft">Non publié</span>' : ''}
                    </a>`).join('')}
            </div>`).join('');
        results.hidden = !groups.length;
        note.innerHTML = message;
        note.hidden = !message;
        element.classList.remove('is-loading');
        setOpen(true);
        results.scrollTop = 0;
        setActive(0);
    }

    /** Champ vide : les derniers écrans ouverts, ou des exemples. */
    function showStart() {
        const here = location.hash.replace(/^#/, '') || '/';
        const recent = recentScreens().filter((item) => item.path !== here).slice(0, RECENT_MAX);
        const examples = 'Par exemple : téléphone, logo, photo, anglais, ou quelques mots d\'un texte du site.';
        if (large && !recent.length) return setOpen(false);
        show(recent.length ? [{ label: 'Derniers écrans ouverts', total: 0, items: recent.map((item) => ({ path: item.path, label: item.title, icon: `fas ${item.icon || 'fa-pen'}` })) }] : [], [], examples);
        setActive(-1);
    }

    async function search() {
        clearTimeout(timer);
        const query = input.value.trim();
        const request = ++asked;
        if (!query) {
            shown = null;
            element.classList.remove('is-loading');
            return showStart();
        }
        if (query.length < 2) {
            shown = null;
            return show([], [], 'Tapez au moins 2 lettres.');
        }
        element.classList.add('is-loading');
        try {
            const { groups, words } = await api(`/search?q=${encodeURIComponent(query)}`);
            if (request !== asked) return;
            const cut = groups.some((group) => group.total > group.items.length);
            show(groups, words, groups.length
                ? (cut ? 'Ajoutez un mot pour préciser la recherche.' : '')
                : `Rien trouvé pour « ${escapeHtml(query)} ». Essayez un autre mot, ou un seul mot. <a href="#/aide">Voir l'aide</a>`);
            shown = query;
        } catch (e) {
            if (request !== asked || e.status === 401) return;
            shown = null;
            show([], [], escapeHtml(e.message));
        }
    }

    input.addEventListener('input', () => {
        clearTimeout(timer);
        timer = setTimeout(search, input.value.trim() ? WAIT : 0);
    });
    input.addEventListener('focus', () => {
        if (!input.value.trim()) showStart();
        else if (shown === input.value.trim()) setOpen(true);
        else search();
    });

    input.addEventListener('keydown', async (event) => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (panel.hidden) return search();
            const count = options().length;
            if (count) setActive(event.key === 'ArrowDown' ? (active + 1) % count : (active <= 0 ? count : active) - 1);
        } else if (event.key === 'Enter') {
            event.preventDefault();
            // Entrée tapée avant l'arrivée des résultats : on les attend.
            if (input.value.trim() && shown !== input.value.trim()) await search();
            options()[Math.max(active, input.value.trim() ? 0 : -1)]?.click();
        } else if (event.key === 'Escape' && large) {
            if (panel.hidden && !input.value) return;
            event.preventDefault();
            input.value = '';
            shown = null;
            clearTimeout(timer);
            asked++;
            setOpen(false);
        }
    });

    // Un clic garde le champ actif ; le lien change l'adresse, donc l'écran.
    panel.addEventListener('mousedown', (event) => event.preventDefault());
    panel.addEventListener('click', (event) => {
        if (!event.target.closest('a') || event.ctrlKey || event.metaKey || event.shiftKey) return;
        if (large) setOpen(false);
        input.blur();
        onPick();
    });
    if (large) {
        element.addEventListener('focusout', (event) => { if (!element.contains(event.relatedTarget)) setOpen(false); });
    }

    return { element, focus: () => input.focus(), start: showStart };
}

// ---------- La fenêtre ----------

/** Ferme la fenêtre de recherche, si elle est ouverte. */
export let closeSearch = () => {};

/** Le champ du tableau de bord s'il est à l'écran, sinon la fenêtre de recherche. */
export function openSearch() {
    const inline = document.querySelector('.view .finder-large input');
    if (inline) {
        inline.scrollIntoView({ block: 'center' });
        inline.focus();
        inline.select();
        return;
    }
    const { modal, close } = openModal(`
        <div class="modal-card finder-card">
            <div class="finder-head">
                <h2><i class="fas fa-search"></i> Rechercher</h2>
                <button type="button" class="icon-btn" data-close title="Fermer" aria-label="Fermer"><i class="fas fa-times"></i></button>
            </div>
        </div>`, { onClose: () => window.removeEventListener('hashchange', onLeave) });
    const onLeave = () => close();
    window.addEventListener('hashchange', onLeave);
    closeSearch = close;
    modal.classList.add('finder-modal');
    modal.setAttribute('aria-label', 'Rechercher dans l\'administration');
    const box = searchBox({ onPick: close });
    modal.querySelector('.finder-card').append(box.element);
    box.focus();
}

/** Ctrl+K (⌘K sur Mac), sauf si une fenêtre est déjà ouverte. */
export function setupSearch(isReady) {
    document.getElementById('searchButton').addEventListener('click', openSearch);
    document.addEventListener('keydown', (event) => {
        if (!(event.ctrlKey || event.metaKey) || event.altKey || event.shiftKey || event.key.toLowerCase() !== 'k' || !isReady()) return;
        event.preventDefault();
        if (!document.querySelector('.modal:not([hidden])')) openSearch();
    });
}
