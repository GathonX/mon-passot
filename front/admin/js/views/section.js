/**
 * Un écran de modification (une page du site, ou « Tout le site ») : onglets Textes, Images, ses listes, et pour
 * « Tout le site » les coordonnées. L'onglet ouvert est dans l'adresse : #/s/accueil/images.
 */
import { api, ApiError } from '../api.js';
import { el, escapeHtml, toast, withLoading } from '../ui.js';
import { showFieldErrors } from '../components/form.js';
import { renderTexts } from '../components/texts.js';
import { renderImages } from '../components/images.js';
import { renderList } from '../components/list.js';
import { openPreview } from '../components/publish.js';
import { refreshPending, setUnsaved } from '../store.js';

const PAGE_DESCRIPTIONS = {
    commun: 'Ce qui apparaît sur toutes les pages : menu, pied de page, coordonnées, partenaires.',
};

export async function render(container, params, { setTitle, setActions }) {
    const section = await api(`/sections/${encodeURIComponent(params.key)}`);
    setTitle(section.label);

    const tabs = [];
    if (section.texts.length) tabs.push({ id: 'textes', label: 'Textes', icon: 'fa-font' });
    if (section.images.length) tabs.push({ id: 'images', label: 'Images', icon: 'fa-image' });
    section.lists.forEach((list) => tabs.push({ id: list.type, label: list.label, icon: 'fa-list-ul', list }));
    if (section.settings) tabs.push({ id: 'coordonnees', label: 'Coordonnées', icon: 'fa-address-card' });
    const current = tabs.find((tab) => tab.id === params.tab) || tabs[0];

    const previewButton = el(`<button type="button" class="btn btn-ghost btn-small"><i class="fas fa-eye"></i> Aperçu de cette page</button>`);
    previewButton.addEventListener('click', () => openPreview(section.page));
    setActions(previewButton);

    container.append(el(`
        <div class="section-head">
            <p class="intro">${escapeHtml(PAGE_DESCRIPTIONS[section.key] || `Page « ${section.label} » du site.`)} Les modifications enregistrées restent invisibles pour les visiteurs jusqu'à « Publier ».</p>
            <nav class="tabs">
                ${tabs.map((tab) => `<a class="tab${tab === current ? ' active' : ''}" href="#/s/${section.key}/${tab.id}"><i class="fas ${tab.icon}"></i> ${escapeHtml(tab.label)}</a>`).join('')}
            </nav>
        </div>`));
    const body = el('<div class="section-body"></div>');
    container.append(body);

    if (!current) {
        body.append(el('<div class="card empty"><i class="fas fa-check"></i>Rien à modifier sur cet écran.</div>'));
        return null;
    }
    if (current.id === 'textes') return renderTexts(body, section);
    if (current.id === 'images') return renderImages(body, section);
    if (current.id === 'coordonnees') return renderSettings(body, section.settings);
    await renderList(body, current.list.type);
    return () => setUnsaved(`list:${current.list.type}`, false);
}

const SETTINGS_FIELDS = [
    { name: 'phone', label: 'Téléphone', type: 'tel', icon: 'fa-phone', hint: 'Affiché tel quel, et utilisé pour le lien d\'appel.' },
    { name: 'email', label: 'Adresse e-mail', type: 'email', icon: 'fa-envelope', hint: 'Affichée sur le site. Les messages du formulaire de contact sont envoyés à l\'adresse réglée sur le serveur.' },
    { name: 'facebook_url', label: 'Page Facebook', type: 'url', icon: 'fa-facebook-f', brand: true, hint: 'Vide : l\'icône ne mène nulle part.' },
    { name: 'instagram_url', label: 'Compte Instagram', type: 'url', icon: 'fa-instagram', brand: true, hint: 'Vide : l\'icône ne mène nulle part.' },
];

function renderSettings(container, settings) {
    const form = el(`
        <form class="card settings-form" novalidate>
            <div class="card-head">
                <h3>Coordonnées</h3>
                ${settings.draft ? '<span class="badge badge-draft">Non publié</span>' : ''}
            </div>
            ${SETTINGS_FIELDS.map((field) => `
                <div class="field" data-path="${field.name}">
                    <label for="setting-${field.name}"><i class="${field.brand ? 'fab' : 'fas'} ${field.icon}"></i> ${escapeHtml(field.label)}</label>
                    <input id="setting-${field.name}" name="${field.name}" type="${field.type}" ${field.type === 'url' ? 'placeholder="https://…"' : ''} autocomplete="off">
                    <small class="field-hint">${escapeHtml(field.hint)}</small>
                </div>`).join('')}
            <div class="card-foot">
                <button type="submit" class="btn btn-primary" disabled><i class="fas fa-save"></i> Enregistrer</button>
            </div>
        </form>`);
    const button = form.querySelector('[type=submit]');
    let initial = { ...settings.values };
    SETTINGS_FIELDS.forEach((field) => { form.elements[field.name].value = initial[field.name] ?? ''; });

    const isChanged = () => SETTINGS_FIELDS.some((field) => form.elements[field.name].value !== (initial[field.name] ?? ''));
    form.addEventListener('input', () => {
        button.disabled = !isChanged();
        setUnsaved('settings', isChanged());
    });
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const values = Object.fromEntries(SETTINGS_FIELDS.map((field) => [field.name, form.elements[field.name].value.trim() || null]));
        try {
            const response = await withLoading(button, () => api('/settings', { method: 'PUT', body: values }));
            initial = { ...response.settings.values };
            showFieldErrors(form, {});
            setUnsaved('settings', false);
            button.disabled = true;
            form.querySelector('.card-head .badge')?.remove();
            if (response.settings.draft) form.querySelector('.card-head').append(el('<span class="badge badge-draft">Non publié</span>'));
            toast(response.message);
            refreshPending();
        } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            showFieldErrors(form, e.errors);
            toast(e.message, 'error');
        }
    });
    container.append(form);

    return () => setUnsaved('settings', false);
}
