/**
 * La barre de style des textes (comme dans fruit-mdg) : revenir en arrière, refaire, gras, italique, couleur,
 * « ne pas traduire », lien, alignement. Le texte se voit déjà avec sa mise en forme, sur le fond sombre du site.
 *
 * <rich-text> : un champ de texte mis en forme, utilisé comme un <textarea> (propriétés value et placeholder,
 * événement « input »). Sa valeur est du HTML qui ne contient que la mise en forme permise, écrite comme le serveur
 * l'écrit (même liste dans back/app/Support/Admin/RichText.php). Attributs : data-links="0" (texte affiché dans un
 * lien ou un bouton : pas de lien), data-highlight="1" (l'encadré doré du site est proposé).
 */
import { el, escapeHtml, toast } from '../ui.js';

/** Les couleurs proposées : d'abord celles du site, puis d'autres (mêmes valeurs que RichText::COLORS). */
export const COLORS = [
    { label: 'Doré', hex: '#d9a441', group: 'site' },
    { label: 'Vert', hex: '#4ade80', group: 'site' },
    { label: 'Vert clair', hex: '#86efac', group: 'site' },
    { label: 'Turquoise', hex: '#34d399', group: 'site' },
    { label: 'Vert foncé', hex: '#1f5e4a', group: 'site' },
    { label: 'Gris', hex: '#6b8d7d', group: 'site' },
    { label: 'Crème', hex: '#f0f7f3', group: 'site' },
    { label: 'Blanc', hex: '#ffffff', group: 'site' },
    { label: 'Noir', hex: '#0a1a15', group: 'site' },
    { label: 'Rouge', hex: '#ef4444', group: 'autre' },
    { label: 'Orange', hex: '#f97316', group: 'autre' },
    { label: 'Jaune', hex: '#facc15', group: 'autre' },
    { label: 'Rose', hex: '#ec4899', group: 'autre' },
    { label: 'Violet', hex: '#a78bfa', group: 'autre' },
    { label: 'Bleu', hex: '#3b82f6', group: 'autre' },
    { label: 'Bleu ciel', hex: '#38bdf8', group: 'autre' },
];

/** Dans l'éditeur seulement : deux « couleurs » repères, que l'enregistrement transforme. */
const HIGHLIGHT = '#d9a442'; // l'encadré doré du site (<span class="highlight">)
const NO_COLOR = '#010203'; // la couleur habituelle (la couleur ajoutée est retirée)

const PAGES = [
    ['Accueil.html', 'Accueil'],
    ['Nous.html', 'Qui sommes-nous'],
    ['Circuits.html', 'Circuits'],
    ['Produits.html', 'Produits'],
    ['Capitaine.html', 'Histoire (Capitaine Passot)'],
    ['Contact.html', 'Contact'],
];

const ALIGNMENTS = [
    ['left', 'fa-align-left', 'Aligner à gauche'],
    ['center', 'fa-align-center', 'Centrer'],
    ['right', 'fa-align-right', 'Aligner à droite'],
    ['justify', 'fa-align-justify', 'Justifier'],
];

const SELECT_FIRST = {
    color: 'Sélectionnez d\'abord, dans le champ, le mot ou la phrase à colorer.',
    keep: 'Sélectionnez d\'abord, dans le champ, le mot ou la phrase à ne pas traduire.',
    link: 'Sélectionnez d\'abord, dans le champ, le mot ou la phrase qui deviendra un lien.',
};

// ---------- Lire et écrire le HTML ----------

const escapeText = (text) => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

/** Une couleur écrite en #rrggbb (depuis #rgb ou rgb(r, g, b)), ou null. */
function hexOf(color) {
    const value = String(color || '').trim().toLowerCase();
    const rgb = value.match(/^rgb\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*\)$/);
    if (rgb) return `#${rgb.slice(1).map((n) => Math.min(255, Number(n)).toString(16).padStart(2, '0')).join('')}`;
    const short = value.match(/^#([0-9a-f])([0-9a-f])([0-9a-f])$/);
    if (short) return `#${short[1]}${short[1]}${short[2]}${short[2]}${short[3]}${short[3]}`;
    return /^#[0-9a-f]{6}$/.test(value) ? value : null;
}

/** Une adresse de lien permise, ou null (mêmes règles que RichText::safeHref). */
export function safeHref(href) {
    const value = String(href || '').trim();
    if (new RegExp(`^(${PAGES.map(([page]) => page.replace('.html', '')).join('|')})\\.html(#[\\w-]+)?$`).test(value)) return value;
    if (/^https?:\/\/[^\s<>"']+$/i.test(value)) {
        try { new URL(value); return value; } catch { return null; }
    }
    if (/^mailto:[^\s<>"'@]+@[^\s<>"'@]+\.[a-z]{2,}$/i.test(value)) return value;
    if (/^tel:\+?[0-9 ().-]{6,20}$/.test(value)) return value;
    return null;
}

/** Le HTML d'un texte, transformé en contenu de l'éditeur (seulement la mise en forme permise). */
function parse(html, { links = true } = {}) {
    const body = new DOMParser().parseFromString(`<!DOCTYPE html><body>${html || ''}`, 'text/html').body;
    let alignment = null;
    let nodes = [...body.childNodes];
    const meaningful = nodes.filter((node) => !(node.nodeType === Node.TEXT_NODE && !node.data.trim()));
    if (meaningful.length === 1 && meaningful[0].nodeName === 'SPAN' && meaningful[0].style.display === 'block'
        && ALIGNMENTS.some(([value]) => value === meaningful[0].style.textAlign)) {
        alignment = meaningful[0].style.textAlign;
        nodes = [...meaningful[0].childNodes];
    }
    const fragment = document.createDocumentFragment();
    nodes.forEach((node) => fragment.append(...convert(node, links)));
    return { fragment, alignment };
}

function convert(node, links) {
    if (node.nodeType === Node.TEXT_NODE) return [document.createTextNode(node.data)];
    if (node.nodeType !== Node.ELEMENT_NODE) return [];
    const tag = node.nodeName.toLowerCase();
    if (tag === 'br') return [document.createElement('br')];
    if (['script', 'style', 'template', 'iframe', 'object', 'embed', 'svg', 'math', 'textarea', 'select', 'button', 'input'].includes(tag)) return [];
    const children = () => [...node.childNodes].flatMap((child) => convert(child, links));
    const wrap = (element, inner) => { element.append(...inner); return [element]; };

    if (tag === 'strong' || tag === 'b') return wrap(document.createElement('b'), children());
    if (tag === 'em' || tag === 'i') return wrap(document.createElement('i'), children());
    if (tag === 'a') {
        const href = safeHref(node.getAttribute('href'));
        if (!links || !href) return children();
        const link = document.createElement('a');
        link.setAttribute('href', href);
        return wrap(link, children());
    }
    if (tag === 'span' || tag === 'font') {
        let inner = children();
        const color = hexOf(node.getAttribute('color') || node.style.color);
        if (color && COLORS.some((c) => c.hex === color)) {
            const font = document.createElement('font');
            font.setAttribute('color', color);
            inner = wrap(font, inner);
        }
        if (node.classList.contains('highlight')) {
            const font = document.createElement('font');
            font.setAttribute('color', HIGHLIGHT);
            inner = wrap(font, inner);
        }
        if ((node.getAttribute('translate') || '').toLowerCase() === 'no') {
            const keep = document.createElement('span');
            keep.setAttribute('translate', 'no');
            inner = wrap(keep, inner);
        }
        return inner;
    }
    if (tag === 'div' || tag === 'p') return [document.createElement('br'), ...children()];
    return children();
}

/** Le contenu de l'éditeur, écrit en HTML comme le serveur l'écrit. */
function serialize(root, { links = true, alignment = null } = {}) {
    let html = [...root.childNodes].reduce((out, node) => {
        const isBlock = node.nodeName === 'DIV' || node.nodeName === 'P';
        return out + (isBlock && out && !out.endsWith('<br>') ? '<br>' : '') + write(node, links);
    }, '');
    html = html.replace(/<br>$/, '').trim();
    return html && alignment ? `<span style="display:block;text-align:${alignment}">${html}</span>` : html;
}

function write(node, links) {
    if (node.nodeType === Node.TEXT_NODE) return escapeText(node.data);
    if (node.nodeType !== Node.ELEMENT_NODE) return '';
    const tag = node.nodeName.toLowerCase();
    if (tag === 'br') return '<br>';
    const inner = [...node.childNodes].reduce((out, child) => {
        const isBlock = child.nodeName === 'DIV' || child.nodeName === 'P';
        return out + (isBlock && out && !out.endsWith('<br>') ? '<br>' : '') + write(child, links);
    }, '');
    if (!inner.replace(/<br>/g, '').trim()) return inner;

    let result = inner;
    const style = node.style || {};
    if (tag === 'a') {
        const href = safeHref(node.getAttribute('href'));
        if (!links || !href) return inner;
        return `<a href="${escapeHtml(href)}"${href.startsWith('http') ? ' target="_blank" rel="noopener"' : ''} style="text-decoration:underline">${inner}</a>`;
    }
    if (tag === 'font' || tag === 'span') {
        const color = hexOf(node.getAttribute('color') || style.color);
        if (color === HIGHLIGHT) result = `<span class="highlight">${result}</span>`;
        else if (color && COLORS.some((c) => c.hex === color)) result = `<span style="color:${color}">${result}</span>`;
        if (node.classList?.contains('highlight')) result = `<span class="highlight">${result}</span>`;
        if (node.getAttribute('translate') === 'no') result = `<span translate="no">${result}</span>`;
        if (style.fontStyle === 'italic') result = `<em>${result}</em>`;
        if (style.fontWeight === 'bold' || Number(style.fontWeight) >= 600) result = `<strong>${result}</strong>`;
        return result;
    }
    if (tag === 'b' || tag === 'strong') return `<strong>${inner}</strong>`;
    if (tag === 'i' || tag === 'em') return `<em>${inner}</em>`;
    return inner;
}

/** Le texte sans balises (recherche, résumés). */
export function plainText(html) {
    const { fragment } = parse(String(html || '').replace(/<br\s*\/?>/gi, ' '));
    const div = document.createElement('div');
    div.append(fragment);
    return div.textContent.replace(/\s+/g, ' ').trim();
}

/** Un texte mis en forme, prêt à afficher (le modèle français au-dessus d'une traduction). */
export function renderRich(html) {
    const { fragment, alignment } = parse(html);
    const span = el('<span class="rich-preview"></span>');
    if (alignment) { span.style.display = 'block'; span.style.textAlign = alignment; }
    span.append(fragment);
    return span;
}

// ---------- Sélection : position en nombre de caractères (pour revenir en arrière) ----------

function offsetOf(root, node, offset) {
    const range = document.createRange();
    range.setStart(root, 0);
    range.setEnd(node, offset);
    return range.toString().length + range.cloneContents().querySelectorAll('br').length;
}

function pointAt(root, target) {
    let count = 0;
    const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT | NodeFilter.SHOW_ELEMENT);
    for (let node = walker.nextNode(); node; node = walker.nextNode()) {
        if (node.nodeType === Node.TEXT_NODE) {
            if (count + node.data.length >= target) return [node, target - count];
            count += node.data.length;
        } else if (node.nodeName === 'BR') {
            if (count + 1 > target) return [node.parentNode, [...node.parentNode.childNodes].indexOf(node)];
            count += 1;
        }
    }
    return [root, root.childNodes.length];
}

// ---------- Le champ ----------

class RichText extends HTMLElement {
    connectedCallback() {
        this.ensure();
        this.onSelection ??= () => {
            if (this.isConnected && this.area.contains(document.getSelection().anchorNode)) this.updateToolbar();
        };
        document.addEventListener('selectionchange', this.onSelection);
    }

    /** Construit le champ au premier besoin (avant même d'être dans la page : value peut être lu tout de suite). */
    ensure() {
        if (this.area) return;
        const links = this.dataset.links !== '0';
        const highlight = this.dataset.highlight === '1';
        this.classList.add('rich');
        this.append(el(`
            <div class="rich-toolbar" role="toolbar" aria-label="Mise en forme">
                <button type="button" class="rich-btn rich-undo" data-do="undo" title="Revenir en arrière d'une étape (Ctrl+Z)"><i class="fas fa-rotate-left"></i> <span>Revenir en arrière</span></button>
                <button type="button" class="rich-btn" data-do="redo" title="Refaire ce que vous venez d'annuler (Ctrl+Y)" aria-label="Refaire"><i class="fas fa-rotate-right"></i></button>
                <span class="rich-sep"></span>
                <button type="button" class="rich-btn" data-do="bold" title="Gras : sélectionnez un mot ou une phrase, puis cliquez (Ctrl+B)" aria-label="Gras"><i class="fas fa-bold"></i></button>
                <button type="button" class="rich-btn" data-do="italic" title="Italique : sélectionnez un mot ou une phrase, puis cliquez (Ctrl+I)" aria-label="Italique"><i class="fas fa-italic"></i></button>
                <button type="button" class="rich-btn" data-do="color" title="Couleur : sélectionnez un mot ou une phrase, puis choisissez sa couleur" aria-label="Couleur"><span class="rich-swatch"></span></button>
                <button type="button" class="rich-btn" data-do="keep" title="Ne pas traduire : sélectionnez un mot ou une phrase (nom propre...) : il restera tel quel dans les autres langues. Cliquez de nouveau pour qu'il soit traduit" aria-label="Ne pas traduire"><i class="fas fa-language"></i></button>
                ${links ? `<button type="button" class="rich-btn" data-do="link" title="Lien : sélectionnez un mot ou une phrase, puis cliquez pour en faire un lien" aria-label="Ajouter un lien"><i class="fas fa-link"></i></button>
                <button type="button" class="rich-btn" data-do="unlink" title="Enlève le lien (le texte reste, sans lien)" aria-label="Enlever le lien" hidden><i class="fas fa-link-slash"></i></button>` : ''}
                <span class="rich-sep"></span>
                ${ALIGNMENTS.map(([value, icon, label]) => `<button type="button" class="rich-btn" data-do="align" data-align="${value}" title="${label}" aria-label="${label}"><i class="fas ${icon}"></i></button>`).join('')}
                <button type="button" class="rich-btn" data-do="align" data-align="" title="Revenir à l'alignement habituel de la page" aria-label="Alignement habituel"><i class="fas fa-eraser"></i></button>
            </div>`));
        this.area = el('<div class="rich-area" contenteditable="true" role="textbox" aria-multiline="true" spellcheck="true"></div>');
        if (this.getAttribute('lang')) this.area.setAttribute('lang', this.getAttribute('lang'));
        this.append(this.area);
        this.links = links;
        this.highlight = highlight;
        this.alignment = null;
        this.history = [];
        this.index = -1;
        this.typing = null;
        this.bind();
        this.setValue('');
    }

    get value() {
        this.ensure();
        return serialize(this.area, { links: this.links, alignment: this.alignment });
    }

    set value(html) {
        this.ensure();
        this.setValue(html ?? '');
    }

    get placeholder() { return this.area?.dataset.placeholder || ''; }

    set placeholder(text) {
        this.ensure();
        this.area.dataset.placeholder = text;
    }

    focus() { this.area?.focus(); }

    setValue(html) {
        const { fragment, alignment } = parse(html, { links: this.links });
        this.area.replaceChildren(fragment);
        if (this.area.lastChild?.nodeName === 'BR') this.area.append(document.createElement('br'));
        this.setAlignment(alignment);
        clearTimeout(this.typing);
        this.typing = null;
        this.history = [this.snapshot()];
        this.index = 0;
        this.updateEmpty();
        this.updateToolbar();
    }

    // ---------- Historique du champ (revenir en arrière, refaire) ----------

    snapshot() {
        const selection = this.selectionOffsets();
        return { html: this.area.innerHTML, alignment: this.alignment, selection };
    }

    record(now = false) {
        clearTimeout(this.typing);
        this.typing = null;
        if (!now) {
            this.typing = setTimeout(() => this.record(true), 500);
            return;
        }
        const state = this.snapshot();
        const current = this.history[this.index];
        if (current && current.html === state.html && current.alignment === state.alignment) return;
        this.history.splice(this.index + 1);
        this.history.push(state);
        if (this.history.length > 200) this.history.shift();
        this.index = this.history.length - 1;
        this.updateToolbar();
    }

    undo() {
        this.record(true);
        if (this.index <= 0) return;
        this.index -= 1;
        this.restore(this.history[this.index]);
    }

    redo() {
        this.record(true);
        if (this.index >= this.history.length - 1) return;
        this.index += 1;
        this.restore(this.history[this.index]);
    }

    restore(state) {
        this.area.innerHTML = state.html;
        this.setAlignment(state.alignment);
        if (state.selection) this.selectOffsets(state.selection.start, state.selection.end);
        this.changed(false);
    }

    selectionOffsets() {
        const selection = document.getSelection();
        if (!selection.rangeCount || !this.area.contains(selection.anchorNode)) return null;
        const range = selection.getRangeAt(0);
        return { start: offsetOf(this.area, range.startContainer, range.startOffset), end: offsetOf(this.area, range.endContainer, range.endOffset) };
    }

    selectOffsets(start, end) {
        const range = document.createRange();
        range.setStart(...pointAt(this.area, start));
        range.setEnd(...pointAt(this.area, end));
        const selection = document.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
    }

    /** Après une modification faite par la barre : l'écran le sait (événement input) et l'étape est notée. */
    changed(record = true) {
        this.updateEmpty();
        if (record) this.record(true);
        this.area.dispatchEvent(new Event('input', { bubbles: true }));
        this.updateToolbar();
    }

    updateEmpty() {
        this.area.classList.toggle('is-empty', !this.area.textContent.trim() && !this.area.querySelector('br + br'));
    }

    // ---------- Les boutons ----------

    bind() {
        const toolbar = this.querySelector('.rich-toolbar');
        // Cliquer sur la barre ne doit pas faire perdre la sélection dans le champ.
        toolbar.addEventListener('mousedown', (event) => event.preventDefault());
        toolbar.addEventListener('click', (event) => {
            const button = event.target.closest('[data-do]');
            if (!button || button.disabled) return;
            this.run(button.dataset.do, button);
        });

        this.area.addEventListener('input', () => {
            this.updateEmpty();
            this.record();
            this.updateToolbar();
        });
        this.area.addEventListener('beforeinput', (event) => {
            const type = event.inputType;
            if (type === 'historyUndo') { event.preventDefault(); this.undo(); }
            else if (type === 'historyRedo') { event.preventDefault(); this.redo(); }
            else if (type === 'insertParagraph' || type === 'insertLineBreak') { event.preventDefault(); this.insertPlain('\n'); }
            else if (type === 'insertFromDrop' || (type.startsWith('format') && !['formatBold', 'formatItalic'].includes(type))) event.preventDefault();
        });
        this.area.addEventListener('keydown', (event) => {
            const key = event.key.toLowerCase();
            if (!(event.ctrlKey || event.metaKey)) return;
            if (key === 'z' && !event.shiftKey) { event.preventDefault(); this.undo(); }
            else if (key === 'y' || (key === 'z' && event.shiftKey)) { event.preventDefault(); this.redo(); }
            else if (key === 'u') event.preventDefault();
        });
        this.area.addEventListener('paste', (event) => {
            event.preventDefault();
            this.insertPlain(event.clipboardData.getData('text/plain'));
        });
        this.area.addEventListener('focus', () => this.classList.add('is-focused'));
        this.area.addEventListener('blur', () => {
            this.classList.remove('is-focused');
            if (this.typing) this.record(true);
        });
    }

    disconnectedCallback() {
        if (this.onSelection) document.removeEventListener('selectionchange', this.onSelection);
        this.closePalette?.();
    }

    run(action, button) {
        if (action === 'undo') return this.undo();
        if (action === 'redo') return this.redo();
        if (action === 'align') return this.align(button.dataset.align || null);
        this.area.focus();
        if (!this.hasSelectionInside() && this.lastRange) this.restoreRange(this.lastRange);
        if (action === 'bold' || action === 'italic') {
            document.execCommand('styleWithCSS', false, false);
            document.execCommand(action);
            return this.changed();
        }
        if (action === 'color') return this.openPalette(button);
        if (action === 'keep') return this.toggleKeep();
        if (action === 'link') return this.editLink();
        if (action === 'unlink') return this.removeLink();
        return null;
    }

    hasSelectionInside() {
        const selection = document.getSelection();
        return selection.rangeCount > 0 && this.area.contains(selection.anchorNode);
    }

    currentRange() {
        const selection = document.getSelection();
        return selection.rangeCount && this.area.contains(selection.anchorNode) ? selection.getRangeAt(0) : null;
    }

    restoreRange(range) {
        const selection = document.getSelection();
        selection.removeAllRanges();
        selection.addRange(range);
    }

    /** L'élément (dans le champ) qui contient le curseur et correspond au sélecteur. */
    around(selector) {
        const range = this.currentRange();
        if (!range) return null;
        let node = range.commonAncestorContainer;
        if (node.nodeType === Node.TEXT_NODE) node = node.parentNode;
        const found = node.closest?.(selector);
        return found && this.area.contains(found) ? found : null;
    }

    selectContents(element) {
        const range = document.createRange();
        range.selectNodeContents(element);
        this.restoreRange(range);
    }

    setAlignment(alignment) {
        this.alignment = alignment || null;
        this.area.style.textAlign = this.alignment || '';
    }

    align(alignment) {
        this.setAlignment(alignment);
        this.changed();
    }

    insertPlain(text) {
        const range = this.currentRange();
        if (!range) return;
        range.deleteContents();
        const fragment = document.createDocumentFragment();
        String(text).replace(/\r\n?/g, '\n').split('\n').forEach((line, i) => {
            if (i) fragment.append(document.createElement('br'));
            if (line) fragment.append(document.createTextNode(line));
        });
        const last = fragment.lastChild;
        if (!last) return;
        range.insertNode(fragment);
        // Une ligne vide en fin de champ a besoin d'un second <br> pour s'afficher (retiré à l'enregistrement).
        if (last.nodeName === 'BR' && !last.nextSibling) last.after(document.createElement('br'));
        const caret = document.createRange();
        caret.setStartAfter(last);
        caret.collapse(true);
        this.restoreRange(caret);
        this.changed();
    }

    // ---------- Couleur ----------

    openPalette(button) {
        this.closePalette?.();
        const range = this.currentRange();
        const colored = this.around('font[color]');
        if ((!range || range.collapsed) && !colored) {
            toast(SELECT_FIRST.color, 'info');
            return;
        }
        const saved = range && !range.collapsed ? range.cloneRange() : null;
        const current = colored ? hexOf(colored.getAttribute('color')) : null;
        const swatch = (c) => `<button type="button" class="rich-color${current === c.hex ? ' is-on' : ''}" data-color="${c.hex}" title="${escapeHtml(c.label)}" aria-label="${escapeHtml(c.label)}" style="background:${c.hex}"></button>`;
        const palette = el(`
            <div class="rich-palette" role="dialog" aria-label="Choisir une couleur">
                ${this.highlight ? `<button type="button" class="rich-palette-row${current === HIGHLIGHT ? ' is-on' : ''}" data-color="${HIGHLIGHT}"><span class="rich-highlight-sample">Abc</span> Encadré doré du site</button>` : ''}
                <b>Couleurs du site</b>
                <div class="rich-colors">${COLORS.filter((c) => c.group === 'site').map(swatch).join('')}</div>
                <b>Autres couleurs</b>
                <div class="rich-colors">${COLORS.filter((c) => c.group === 'autre').map(swatch).join('')}</div>
                <button type="button" class="rich-palette-row" data-color="${NO_COLOR}"><i class="fas fa-droplet-slash"></i> Couleur habituelle du site</button>
            </div>`);
        palette.addEventListener('mousedown', (event) => event.preventDefault());
        palette.addEventListener('click', (event) => {
            const choice = event.target.closest('[data-color]');
            if (!choice) return;
            this.area.focus();
            if (saved) this.restoreRange(saved); else this.selectContents(colored);
            this.applyColor(choice.dataset.color);
            this.closePalette();
        });
        button.closest('.rich-toolbar').append(palette);
        palette.style.left = `${Math.min(button.offsetLeft, Math.max(0, this.offsetWidth - palette.offsetWidth - 8))}px`;
        const outside = (event) => { if (!palette.contains(event.target) && event.target !== button && !button.contains(event.target)) this.closePalette(); };
        const escape = (event) => { if (event.key === 'Escape') this.closePalette(); };
        setTimeout(() => document.addEventListener('mousedown', outside));
        document.addEventListener('keydown', escape);
        this.closePalette = () => {
            palette.remove();
            document.removeEventListener('mousedown', outside);
            document.removeEventListener('keydown', escape);
            this.closePalette = null;
        };
    }

    applyColor(hex) {
        document.execCommand('styleWithCSS', false, false);
        document.execCommand('foreColor', false, hex);
        // La « couleur habituelle » ne laisse aucune trace : les repères sont retirés tout de suite.
        this.area.querySelectorAll(`font[color="${NO_COLOR}"]`).forEach((font) => font.replaceWith(...font.childNodes));
        this.area.normalize();
        this.changed();
    }

    // ---------- Ne pas traduire ----------

    toggleKeep() {
        const kept = this.around('span[translate="no"]');
        if (kept) {
            kept.replaceWith(...kept.childNodes);
            this.area.normalize();
            return this.changed();
        }
        const range = this.currentRange();
        if (!range || range.collapsed) {
            toast(SELECT_FIRST.keep, 'info');
            return null;
        }
        const contents = range.extractContents();
        contents.querySelectorAll('span[translate="no"]').forEach((span) => span.replaceWith(...span.childNodes));
        const span = document.createElement('span');
        span.setAttribute('translate', 'no');
        span.append(contents);
        range.insertNode(span);
        this.selectContents(span);
        return this.changed();
    }

    // ---------- Liens ----------

    editLink() {
        const link = this.around('a');
        const range = this.currentRange();
        if (!link && (!range || range.collapsed)) {
            toast(SELECT_FIRST.link, 'info');
            return;
        }
        if (link) this.selectContents(link);
        const saved = this.currentRange().cloneRange();
        openLinkDialog(link ? link.getAttribute('href') : '').then((href) => {
            this.area.focus();
            this.restoreRange(saved);
            if (href === null) return;
            if (href === '') { this.removeLink(); return; }
            document.execCommand('createLink', false, href);
            this.changed();
        });
    }

    removeLink() {
        const link = this.around('a');
        if (!link) return;
        link.replaceWith(...link.childNodes);
        this.area.normalize();
        this.changed();
    }

    // ---------- État des boutons ----------

    updateToolbar() {
        if (!this.area) return;
        const range = this.currentRange();
        if (range) this.lastRange = range.cloneRange();
        const set = (selector, on) => this.querySelectorAll(selector).forEach((button) => button.classList.toggle('is-on', !!on));
        const state = (command) => { try { return range ? document.queryCommandState(command) : false; } catch { return false; } };
        set('[data-do="bold"]', state('bold'));
        set('[data-do="italic"]', state('italic'));
        set('[data-do="keep"]', this.around('span[translate="no"]'));
        const link = this.around('a');
        set('[data-do="link"]', link);
        const unlink = this.querySelector('[data-do="unlink"]');
        if (unlink) unlink.hidden = !link;
        const linkButton = this.querySelector('[data-do="link"]');
        if (linkButton) linkButton.setAttribute('aria-label', link ? 'Modifier le lien' : 'Ajouter un lien');
        const colored = this.around('font[color]');
        const color = colored ? hexOf(colored.getAttribute('color')) : null;
        const swatch = this.querySelector('.rich-swatch');
        swatch.style.background = color === HIGHLIGHT ? 'rgba(217,164,65,.35)' : (color || '');
        swatch.classList.toggle('is-set', !!color);
        this.querySelectorAll('[data-do="align"]').forEach((button) => button.classList.toggle('is-on', (button.dataset.align || null) === this.alignment && !!this.alignment));
        this.querySelector('[data-do="undo"]').disabled = this.index <= 0 && this.typing === null;
        this.querySelector('[data-do="redo"]').disabled = this.index >= this.history.length - 1;
        this.querySelector('[data-do="align"][data-align=""]').disabled = !this.alignment;
    }
}

if (!customElements.get('rich-text')) customElements.define('rich-text', RichText);

// ---------- Fenêtre « Lien » ----------

/** Demande l'adresse d'un lien. Résout l'adresse, '' pour enlever le lien, ou null si la personne annule. */
function openLinkDialog(current) {
    return new Promise((resolve) => {
        const isPage = PAGES.some(([page]) => current.split('#')[0] === page);
        const modal = el(`
            <div class="modal" role="dialog" aria-modal="true">
                <form class="modal-card link-dialog" novalidate>
                    <h2><i class="fas fa-link"></i> ${current ? 'Modifier le lien' : 'Ajouter un lien'}</h2>
                    <label class="field"><span>Le lien mène vers</span>
                        <select name="kind">
                            <optgroup label="Une page du site">${PAGES.map(([page, label]) => `<option value="${page}"${current.split('#')[0] === page ? ' selected' : ''}>${escapeHtml(label)}</option>`).join('')}</optgroup>
                            <option value="other"${current && !isPage ? ' selected' : ''}>Une autre adresse (site web, e-mail, téléphone)</option>
                        </select>
                    </label>
                    <label class="field link-other"><span>Adresse</span>
                        <input type="text" name="address" placeholder="https://… , nom@exemple.com ou +261 …" autocomplete="off">
                        <small class="field-hint">Un site web s'ouvre dans un nouvel onglet. Une adresse e-mail ouvre la messagerie, un numéro de téléphone l'appel.</small>
                    </label>
                    <div class="modal-actions">
                        ${current ? '<button type="button" class="btn btn-danger" data-answer="remove"><i class="fas fa-link-slash"></i> Enlever le lien</button>' : ''}
                        <button type="button" class="btn btn-ghost" data-answer="cancel">Annuler</button>
                        <button type="submit" class="btn btn-primary">Appliquer</button>
                    </div>
                </form>
            </div>`);
        const form = modal.querySelector('form');
        const other = modal.querySelector('.link-other');
        if (current && !isPage) form.address.value = current.replace(/^mailto:|^tel:/, '');
        if (!current) form.kind.value = 'other';
        const toggle = () => { other.hidden = form.kind.value !== 'other'; };
        toggle();
        form.kind.addEventListener('change', () => { toggle(); if (!other.hidden) form.address.focus(); });

        const close = (value) => {
            document.removeEventListener('keydown', onKey);
            modal.remove();
            resolve(value);
        };
        const onKey = (event) => { if (event.key === 'Escape') close(null); };
        document.addEventListener('keydown', onKey);
        modal.addEventListener('click', (event) => {
            if (event.target === modal) close(null);
            const answer = event.target.closest('[data-answer]')?.dataset.answer;
            if (answer === 'cancel') close(null);
            if (answer === 'remove') close('');
        });
        form.addEventListener('submit', (event) => {
            event.preventDefault();
            if (form.kind.value !== 'other') return close(form.kind.value);
            const href = normalizeAddress(form.address.value);
            const field = other;
            field.querySelector('.field-error')?.remove();
            field.classList.toggle('is-invalid', !href);
            if (!href) {
                field.append(el('<small class="field-error">Adresse non reconnue : un site web (https://…), une adresse e-mail ou un numéro de téléphone.</small>'));
                form.address.focus();
                return null;
            }
            return close(href);
        });
        document.body.append(modal);
        (other.hidden ? form.kind : form.address).focus();
    });
}

/** Ce que la personne a tapé, transformé en adresse de lien (https://, mailto:, tel:), ou null. */
function normalizeAddress(value) {
    const text = value.trim();
    if (!text) return null;
    if (/^[^\s@]+@[^\s@]+\.[a-z]{2,}$/i.test(text)) return safeHref(`mailto:${text}`);
    if (/^\+?[0-9 ().-]{6,20}$/.test(text)) return safeHref(`tel:${text.replace(/[^0-9+]/g, '')}`);
    if (/^www\./i.test(text)) return safeHref(`https://${text}`);
    return safeHref(text);
}
