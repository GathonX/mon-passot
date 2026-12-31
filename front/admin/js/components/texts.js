/**
 * Les textes d'un écran, rangés par bloc de la page. Une langue à la fois (le français reste affiché en modèle) ;
 * chaque bloc s'enregistre avec son bouton. Rien n'est public avant « Publier ».
 */
import { api, ApiError } from '../api.js';
import { el, escapeHtml, reveal, toast, withLoading } from '../ui.js';
import { LANGUAGES, showFieldErrors } from './form.js';
import { refreshPending, setUnsaved } from '../store.js';
import { plainText, renderRich } from './rich.js';

/**
 * @param {HTMLElement} container
 * @param {{key: string, texts: Array<object>}} section
 * @param {string} [target]  le texte à montrer (« hero_title », « hero_title:en » pour l'anglais)
 */
export function renderTexts(container, section, target = '') {
    let lang = 'fr';
    let texts = section.texts;
    const dirty = new Set();

    const root = el(`
        <div class="texts-editor">
            <div class="toolbar">
                <div class="lang-switch" role="tablist" aria-label="Langue modifiée">
                    ${LANGUAGES.map((l) => `<button type="button" class="lang-tab${l.code === 'fr' ? ' active' : ''}" data-lang="${l.code}">${l.code.toUpperCase()} <span>${l.label}</span></button>`).join('')}
                </div>
                <label class="search"><i class="fas fa-search"></i><input type="search" placeholder="Chercher un texte…" aria-label="Chercher un texte"></label>
            </div>
            <p class="translate-note"><i class="fas fa-language"></i> Quand vous modifiez un texte français, les autres langues sont traduites automatiquement à l'enregistrement, sauf celles que vous modifiez vous-même. Vous pouvez ensuite corriger chaque traduction.</p>
            <p class="lang-note" hidden></p>
            <div class="groups"></div>
            <div class="card empty no-results" hidden><i class="fas fa-search"></i>Aucun texte ne contient ces mots.</div>
        </div>`);
    container.append(root);
    const groupsEl = root.querySelector('.groups');
    const search = root.querySelector('input[type=search]');

    function draw() {
        const groups = new Map();
        texts.forEach((text) => {
            if (!groups.has(text.group)) groups.set(text.group, []);
            groups.get(text.group).push(text);
        });
        groupsEl.replaceChildren(...[...groups].map(([name, items]) => groupCard(name, items)));
        applyLanguage();
        filter();
    }

    function groupCard(name, items) {
        const card = el(`
            <section class="card text-group">
                <div class="card-head">
                    <h3>${escapeHtml(name)}</h3>
                    ${items.some((t) => t.draft) ? '<span class="badge badge-draft" title="Modifié, pas encore publié">Non publié</span>' : ''}
                </div>
                <div class="text-fields"></div>
                <div class="card-foot">
                    <span class="unsaved-note" hidden><i class="fas fa-circle"></i> Modifications non enregistrées</span>
                    <button type="button" class="btn btn-primary btn-small" disabled><i class="fas fa-save"></i> Enregistrer</button>
                </div>
            </section>`);
        const fields = card.querySelector('.text-fields');
        const button = card.querySelector('.card-foot button');
        const note = card.querySelector('.unsaved-note');

        items.forEach((text) => fields.append(textField(text)));

        const groupId = `texts:${section.key}:${name}`;
        card.addEventListener('input', () => {
            const changed = [...card.querySelectorAll('[data-key]')].some((input) => input.value !== input.dataset.initial);
            button.disabled = !changed;
            note.hidden = !changed;
            changed ? dirty.add(groupId) : dirty.delete(groupId);
            setUnsaved(groupId, changed);
        });

        button.addEventListener('click', async () => {
            const payload = {};
            card.querySelectorAll('[data-key]').forEach((input) => {
                if (input.value === input.dataset.initial) return;
                const text = texts.find((t) => t.key === input.dataset.key);
                payload[text.key] ??= { ...text.values };
                payload[text.key][input.dataset.lang] = input.value;
            });
            try {
                const response = await withLoading(button, () => api(`/sections/${section.key}/texts`, { method: 'PUT', body: { texts: payload }, timeout: 180000 }));
                texts = response.texts;
                section.texts = texts;
                setUnsaved(groupId, false);
                dirty.delete(groupId);
                toast(response.message);
                if (response.warning) toast(response.warning, 'error');
                const fresh = groupCard(name, texts.filter((t) => t.group === name));
                card.replaceWith(fresh);
                applyLanguage();
                filter();
                refreshPending();
            } catch (e) {
                if (!(e instanceof ApiError)) throw e;
                const errors = Object.fromEntries(Object.entries(e.errors).map(([k, v]) => [k.replace(/^texts\./, ''), v]));
                const unplaced = showFieldErrors(card, errors);
                toast(unplaced[0] || e.message, 'error');
            }
        });

        return card;
    }

    function textField(text) {
        const value = (code) => text.values[code] ?? '';
        const rich = text.format !== 'plain';
        const isLong = text.type === 'text' && (value('fr').length > 70 || value('fr').includes('\n'));
        const hint = text.hint || '';
        const searchable = Object.values(text.values).map((v) => (rich ? plainText(v) : v ?? '')).join(' ');
        const field = el(`
            <div class="field text-field${text.translatable ? '' : ' fr-only'}" data-path="${escapeHtml(text.key)}" data-search="${escapeHtml((text.label || '') + ' ' + searchable).toLowerCase()}">
                ${text.label ? `<label>${escapeHtml(text.label)}</label>` : ''}
                <div class="reference" hidden></div>
                ${LANGUAGES.filter((l) => text.translatable || l.code === 'fr').map((l) => (rich ? richInput(text, l.code) : input(text, l.code, isLong))).join('')}
                ${text.translatable ? '' : '<small class="field-hint same-everywhere"><i class="fas fa-globe"></i> Identique dans toutes les langues.</small>'}
                ${hint ? `<small class="field-hint">${escapeHtml(hint)}</small>` : ''}
            </div>`);
        field.querySelectorAll('[data-key]').forEach((node) => {
            node.value = value(node.dataset.lang);
            node.dataset.initial = node.value;
            node.dataset.path = `${text.key}.${node.dataset.lang}`;
            if (node.dataset.lang !== 'fr' && !node.placeholder) node.placeholder = 'Pas encore traduit';
            if (node.tagName === 'TEXTAREA') autosize(node);
        });
        if (rich) field.querySelector('.reference').replaceChildren(renderRich(value('fr')));
        else field.querySelector('.reference').textContent = value('fr');
        return field;
    }

    /** Un texte mis en forme : la barre de style (sans lien s'il est affiché dans un lien ou un bouton). */
    function richInput(text, code) {
        return `<rich-text data-key="${escapeHtml(text.key)}" data-lang="${code}" lang="${code}" data-links="${text.format === 'rich' ? 1 : 0}" data-highlight="${text.highlight ? 1 : 0}"></rich-text>`;
    }

    function input(text, code, isLong) {
        const attrs = `data-key="${escapeHtml(text.key)}" data-lang="${code}" lang="${code}"`;
        if (text.type === 'integer') return `<input type="number" min="0" step="1" inputmode="numeric" ${attrs}>`;
        if (text.type === 'url') return `<input type="url" placeholder="https://…" ${attrs}>`;
        return isLong ? `<textarea rows="2" ${attrs}></textarea>` : `<input type="text" ${attrs}>`;
    }

    function applyLanguage() {
        root.querySelectorAll('.lang-switch .lang-tab').forEach((tab) => tab.classList.toggle('active', tab.dataset.lang === lang));
        root.querySelectorAll('.text-field').forEach((field) => {
            const hasLang = !!field.querySelector(`[data-lang="${lang}"]`);
            field.querySelectorAll('[data-key]').forEach((node) => {
                node.hidden = hasLang ? node.dataset.lang !== lang : node.dataset.lang !== 'fr';
                if (!node.hidden && node.tagName === 'TEXTAREA') autosize(node);
            });
            field.querySelector('.reference').hidden = lang === 'fr' || !hasLang;
            field.classList.toggle('is-shared', lang !== 'fr' && !hasLang);
        });
        const note = root.querySelector('.lang-note');
        const label = LANGUAGES.find((l) => l.code === lang).label;
        note.hidden = lang === 'fr';
        note.innerHTML = `<i class="fas fa-language"></i> Vous modifiez la version <b>${escapeHtml(label)}</b>. Le texte français est rappelé au-dessus de chaque champ.`;
    }

    function filter() {
        const words = search.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        let visible = 0;
        groupsEl.querySelectorAll('.text-group').forEach((card) => {
            let shown = 0;
            card.querySelectorAll('.text-field').forEach((field) => {
                const match = words.every((word) => field.dataset.search.includes(word) || card.querySelector('h3').textContent.toLowerCase().includes(word));
                field.hidden = !match;
                if (match) shown++;
            });
            card.hidden = shown === 0;
            visible += shown;
        });
        root.querySelector('.no-results').hidden = visible > 0;
    }

    root.querySelectorAll('.lang-switch .lang-tab').forEach((tab) => tab.addEventListener('click', () => {
        lang = tab.dataset.lang;
        applyLanguage();
    }));
    search.addEventListener('input', filter);
    root.addEventListener('input', (event) => {
        if (event.target.tagName === 'TEXTAREA') autosize(event.target);
    });

    const [targetKey, targetLang] = target.split(':');
    if (LANGUAGES.some((l) => l.code === targetLang)) lang = targetLang;
    draw();
    if (targetKey) {
        const field = [...root.querySelectorAll('.text-field')].find((node) => node.dataset.path === targetKey);
        reveal(field, field?.querySelector('[data-key]:not([hidden])'));
    }

    return () => dirty.forEach((id) => setUnsaved(id, false));
}

function autosize(textarea) {
    requestAnimationFrame(() => {
        textarea.style.height = 'auto';
        textarea.style.height = `${textarea.scrollHeight + 2}px`;
    });
}
