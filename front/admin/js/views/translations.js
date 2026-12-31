/**
 * « Traductions » : toutes les traductions du site au même endroit (textes des pages, circuits, produits), une langue à
 * la fois, pour les relire, les corriger, ou les faire traduire automatiquement ; et les mots jamais traduits.
 * Une traduction enregistrée est un brouillon : elle arrive sur le site avec « Publier ».
 */
import { api, ApiError } from '../api.js';
import { el, escapeHtml, toast, withLoading, confirmDialog } from '../ui.js';
import { refreshPending, setUnsaved } from '../store.js';
import { plainText, renderRich } from '../components/rich.js';

const PAGE_SIZE = 20;

export async function render(container) {
    const data = await api('/translations');
    let entries = data.entries;
    let keptWords = data.kept_words;
    let lang = 'en';
    let shown = PAGE_SIZE;
    const dirty = new Set();

    container.append(el(`
        <div class="translations">
            <p class="intro">Quand un texte français change, les autres langues sont traduites automatiquement. Ici, vous voyez toutes les traductions du site au même endroit : relisez-les, corrigez-les, ou faites traduire ce qui manque. Rien ne change sur le site avant « Publier ».</p>

            <section class="card" data-anchor="mots">
                <div class="card-head"><div><h2><i class="fas fa-shield-halved"></i> Mots jamais traduits</h2><p>Ces mots restent tels quels dans toutes les langues, partout sur le site : noms de lieux, de personnes, de marques.</p></div></div>
                <ul class="kept-words"></ul>
                <form class="kept-form" novalidate>
                    <label class="field"><span class="sr-only">Mot à ne jamais traduire</span><input type="text" name="word" maxlength="100" placeholder="Ajouter un mot ou un nom (par exemple : Nosy Be)"></label>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-plus"></i> Ajouter</button>
                </form>
                <p class="field-hint">Le mot est reconnu entier et avec ses majuscules (« Passot » ne touche pas « Passotins »). Pour un seul passage, utilisez plutôt le bouton « Ne pas traduire » de la barre de style. Les textes déjà traduits ne changent pas : cliquez sur un mot pour retrouver les textes qui le contiennent.</p>
            </section>

            <section class="card">
                <div class="card-head"><div><h2><i class="fas fa-language"></i> Toutes les traductions</h2><p>Le français est rappelé à gauche ; la traduction se corrige à droite.</p></div></div>
                <div class="toolbar tr-toolbar">
                    <div class="lang-switch" role="tablist" aria-label="Langue">
                        ${Object.entries(data.languages).map(([code, label]) => `<button type="button" class="lang-tab" data-lang="${code}">${code.toUpperCase()} <span>${escapeHtml(label)}</span><b class="tr-count" hidden></b></button>`).join('')}
                    </div>
                    <label class="search"><i class="fas fa-search"></i><input type="search" placeholder="Chercher un texte…" aria-label="Chercher un texte"></label>
                </div>
                <div class="tr-filters">
                    <label class="field"><span>Écran</span><select name="section"><option value="">Tous les écrans</option>${Object.entries(data.sections).map(([key, label]) => `<option value="${key}">${escapeHtml(label)}</option>`).join('')}</select></label>
                    <label class="field"><span>Afficher</span><select name="status">
                        <option value="">Toutes les traductions</option>
                        <option value="missing">À traduire</option>
                        <option value="same">Identiques au français</option>
                    </select></label>
                </div>
                <div class="tr-bulk" hidden></div>
                <p class="tr-summary"></p>
                <div class="tr-rows"></div>
                <div class="tr-more" hidden><button type="button" class="btn btn-ghost">Voir plus de textes</button></div>
            </section>
        </div>`));

    const root = container.querySelector('.translations');
    const rows = root.querySelector('.tr-rows');
    const search = root.querySelector('input[type=search]');
    const sectionFilter = root.querySelector('select[name=section]');
    const statusFilter = root.querySelector('select[name=status]');
    const bulk = root.querySelector('.tr-bulk');
    const more = root.querySelector('.tr-more');

    const statusOf = (entry, code = lang) => {
        const value = entry.values[code];
        if (!value) return 'missing';
        return plainText(value).trim() === plainText(entry.fr).trim() ? 'same' : 'ok';
    };
    const searchable = (entry) => `${entry.place} ${plainText(entry.fr)} ${plainText(entry.values[lang] || '')}`.toLowerCase();

    function filtered() {
        const words = search.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
        return entries.filter((entry) =>
            (!sectionFilter.value || entry.section === sectionFilter.value)
            && (!statusFilter.value || statusOf(entry) === statusFilter.value)
            && words.every((word) => searchable(entry).includes(word)));
    }

    // ---------- Mots jamais traduits ----------

    function drawKeptWords() {
        const list = root.querySelector('.kept-words');
        list.innerHTML = keptWords.length
            ? keptWords.map((word) => `<li><button type="button" class="kept-word" data-find="${escapeHtml(word.word)}" title="Retrouver les textes qui contiennent ce mot">${escapeHtml(word.word)}</button><button type="button" class="kept-remove" data-remove="${word.id}" aria-label="Retirer « ${escapeHtml(word.word)} »" title="Retirer ce mot"><i class="fas fa-xmark"></i></button></li>`).join('')
            : '<li class="kept-empty">Aucun mot pour le moment.</li>';
    }

    root.querySelector('.kept-words').addEventListener('click', async (event) => {
        const find = event.target.closest('[data-find]');
        if (find) {
            search.value = find.dataset.find;
            statusFilter.value = '';
            sectionFilter.value = '';
            draw(true);
            search.scrollIntoView({ behavior: 'smooth', block: 'center' });
            return;
        }
        const remove = event.target.closest('[data-remove]');
        if (!remove) return;
        const word = keptWords.find((w) => String(w.id) === remove.dataset.remove);
        const ok = await confirmDialog({ title: 'Retirer ce mot ?', message: `« ${word.word} » sera de nouveau traduit quand un texte qui le contient est traduit.`, confirm: 'Retirer' });
        if (!ok) return;
        try {
            const result = await api(`/translations/kept-words/${word.id}`, { method: 'DELETE' });
            keptWords = result.kept_words;
            drawKeptWords();
            toast(result.message);
        } catch (e) {
            toast(e.message, 'error');
        }
    });

    root.querySelector('.kept-form').addEventListener('submit', async (event) => {
        event.preventDefault();
        const form = event.currentTarget;
        const input = form.elements.word;
        if (!input.value.trim()) return input.focus();
        await withLoading(form.querySelector('button[type=submit]'), async () => {
            try {
                const result = await api('/translations/kept-words', { method: 'POST', body: { word: input.value } });
                keptWords = result.kept_words;
                input.value = '';
                drawKeptWords();
                toast(result.message);
            } catch (e) {
                toast(e instanceof ApiError && e.errors?.word ? e.errors.word[0] : e.message, 'error');
            }
        });
    });

    // ---------- Les traductions ----------

    function editor(entry) {
        const value = entry.values[lang] || '';
        if (entry.format !== 'plain') {
            return `<rich-text class="tr-editor" lang="${lang}" data-links="${entry.format === 'rich' ? 1 : 0}" data-highlight="${entry.highlight ? 1 : 0}"></rich-text>`;
        }
        const long = entry.fr.length > 70 || entry.fr.includes('\n');
        return long ? `<textarea class="tr-editor input" rows="2" lang="${lang}" maxlength="${entry.max}"></textarea>` : `<input type="text" class="tr-editor input" lang="${lang}" maxlength="${entry.max}" value="${escapeHtml(value)}">`;
    }

    function row(entry) {
        const status = statusOf(entry);
        const badge = { missing: '<span class="badge badge-delete">À traduire</span>', same: '<span class="badge badge-draft">Identique au français</span>', ok: '' }[status];
        const node = el(`
            <div class="tr-row" data-ref="${escapeHtml(entry.ref)}">
                <div class="tr-place"><b>${escapeHtml(data.sections[entry.section] || entry.section)}</b> · ${escapeHtml(entry.place)} ${badge}</div>
                <div class="tr-cols">
                    <div class="tr-fr" lang="fr"></div>
                    <div class="tr-target">${editor(entry)}</div>
                </div>
                <div class="tr-actions">
                    ${data.enabled ? '<button type="button" class="btn btn-ghost" data-action="machine"><i class="fas fa-wand-magic-sparkles"></i> Traduire automatiquement</button>' : ''}
                    <button type="button" class="btn btn-primary" data-action="save" disabled><i class="fas fa-check"></i> Enregistrer</button>
                </div>
            </div>`);
        node.querySelector('.tr-fr').replaceChildren(entry.format !== 'plain' ? renderRich(entry.fr) : document.createTextNode(entry.fr));
        const input = node.querySelector('.tr-editor');
        input.value = entry.values[lang] || '';
        if (!input.placeholder) input.placeholder = 'Pas encore traduit';
        node.dataset.initial = input.value;
        if (input.tagName === 'TEXTAREA') autosize(input);
        return node;
    }

    function markDirty(node) {
        const input = node.querySelector('.tr-editor');
        const isDirty = input.value !== node.dataset.initial;
        node.querySelector('[data-action="save"]').disabled = !isDirty;
        node.classList.toggle('is-dirty', isDirty);
        const id = `tr:${node.dataset.ref}`;
        isDirty ? dirty.add(id) : dirty.delete(id);
        setUnsaved(id, isDirty);
    }

    function forgetDirty() {
        dirty.forEach((id) => setUnsaved(id, false));
        dirty.clear();
    }

    function replaceEntry(entry) {
        entries = entries.map((other) => (other.ref === entry.ref ? entry : other));
    }

    function drawCounts() {
        root.querySelectorAll('.lang-tab').forEach((tab) => {
            tab.classList.toggle('active', tab.dataset.lang === lang);
            const missing = entries.filter((entry) => statusOf(entry, tab.dataset.lang) === 'missing').length;
            const count = tab.querySelector('.tr-count');
            count.hidden = missing === 0;
            count.textContent = missing;
            count.title = `${missing} texte${missing > 1 ? 's' : ''} à traduire`;
        });
        const missing = entries.filter((entry) => statusOf(entry) === 'missing');
        bulk.hidden = !data.enabled || missing.length === 0;
        bulk.innerHTML = bulk.hidden ? '' : `<i class="fas fa-circle-exclamation"></i><span>${missing.length} texte${missing.length > 1 ? 's' : ''} pas encore traduit${missing.length > 1 ? 's' : ''} dans cette langue.</span><button type="button" class="btn btn-gold" data-action="bulk"><i class="fas fa-wand-magic-sparkles"></i> Tout traduire automatiquement</button>`;
    }

    function draw(reset = false) {
        if (reset) shown = PAGE_SIZE;
        forgetDirty();
        const list = filtered();
        drawCounts();
        root.querySelector('.tr-summary').textContent = `${list.length} texte${list.length > 1 ? 's' : ''}${list.length > shown ? ` (les ${shown} premiers sont affichés)` : ''}`;
        rows.replaceChildren(...list.slice(0, shown).map(row));
        if (!list.length) rows.innerHTML = '<div class="empty"><i class="fas fa-search"></i>Aucun texte ne correspond.</div>';
        more.hidden = list.length <= shown;
    }

    async function leaveChanges() {
        if (!dirty.size) return true;
        return confirmDialog({ title: 'Quitter sans enregistrer ?', message: 'Des traductions modifiées ne sont pas enregistrées : elles seront perdues.', confirm: 'Continuer sans enregistrer', danger: true });
    }

    root.querySelector('.lang-switch').addEventListener('click', async (event) => {
        const tab = event.target.closest('.lang-tab');
        if (!tab || tab.dataset.lang === lang || !(await leaveChanges())) return;
        lang = tab.dataset.lang;
        draw(true);
    });

    let typing;
    search.addEventListener('input', () => {
        clearTimeout(typing);
        typing = setTimeout(async () => { if (await leaveChanges()) draw(true); }, 200);
    });
    [sectionFilter, statusFilter].forEach((select) => select.addEventListener('change', async () => { if (await leaveChanges()) draw(true); }));
    more.querySelector('button').addEventListener('click', () => {
        shown += PAGE_SIZE;
        const list = filtered();
        rows.append(...list.slice(shown - PAGE_SIZE, shown).map(row));
        more.hidden = list.length <= shown;
        root.querySelector('.tr-summary').textContent = `${list.length} texte${list.length > 1 ? 's' : ''}${list.length > shown ? ` (les ${shown} premiers sont affichés)` : ''}`;
    });

    rows.addEventListener('input', (event) => {
        const node = event.target.closest('.tr-row');
        if (node) markDirty(node);
    });

    rows.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-action]');
        const node = button?.closest('.tr-row');
        if (!node) return;
        const ref = node.dataset.ref;
        const input = node.querySelector('.tr-editor');

        if (button.dataset.action === 'machine') {
            await withLoading(button, async () => {
                try {
                    const result = await api('/translations/machine', { method: 'POST', body: { ref, lang } });
                    input.value = result.value;
                    if (input.tagName === 'TEXTAREA') autosize(input);
                    markDirty(node);
                    toast(node.classList.contains('is-dirty') ? 'Traduction proposée : relisez-la, puis « Enregistrer ».' : 'La traduction automatique est la même que l\'actuelle.');
                } catch (e) {
                    toast(e instanceof ApiError && e.errors ? Object.values(e.errors)[0][0] : e.message, 'error');
                }
            });
        }

        if (button.dataset.action === 'save') {
            await withLoading(button, async () => {
                try {
                    const result = await api('/translations', { method: 'PUT', body: { ref, lang, value: input.value } });
                    replaceEntry(result.entry);
                    setUnsaved(`tr:${ref}`, false);
                    dirty.delete(`tr:${ref}`);
                    node.replaceWith(row(result.entry));
                    drawCounts();
                    refreshPending();
                    toast(result.message);
                } catch (e) {
                    toast(e instanceof ApiError && e.errors ? Object.values(e.errors)[0][0] : e.message, 'error');
                }
            });
        }
    });

    bulk.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-action="bulk"]');
        if (!button) return;
        const todo = entries.filter((entry) => statusOf(entry) === 'missing');
        const label = Object.entries(data.languages).find(([code]) => code === lang)[1].toLowerCase();
        const ok = await confirmDialog({ title: 'Tout traduire automatiquement ?', message: `${todo.length} texte${todo.length > 1 ? 's' : ''} ser${todo.length > 1 ? 'ont traduits' : 'a traduit'} en ${label}. Les traductions seront en brouillon : relisez-les avec l'aperçu, puis publiez.`, confirm: 'Traduire' });
        if (!ok) return;
        button.disabled = true;
        let failed = 0;
        for (const [index, entry] of todo.entries()) {
            button.innerHTML = `<i class="fas fa-spinner fa-spin"></i> Traduction ${index + 1} sur ${todo.length}…`;
            try {
                replaceEntry((await api('/translations/machine', { method: 'POST', body: { ref: entry.ref, lang, save: true } })).entry);
            } catch {
                failed++;
            }
        }
        draw();
        refreshPending();
        toast(failed ? `${todo.length - failed} texte(s) traduit(s), ${failed} n'ont pas pu l'être : réessayez dans un instant.` : `${todo.length} texte(s) traduit(s). Vérifiez-les avec l'aperçu, puis publiez.`, failed ? 'error' : 'success');
    });

    drawKeptWords();
    draw(true);

    return () => forgetDirty();
}

function autosize(textarea) {
    requestAnimationFrame(() => {
        textarea.style.height = 'auto';
        textarea.style.height = `${textarea.scrollHeight + 2}px`;
    });
}
