/**
 * Petits outils d'interface : notifications, boutons occupés, confirmations, échappement HTML.
 */

/** Échappe un texte avant de l'insérer dans du HTML. */
export function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' })[c]);
}

/** Un élément créé à partir de HTML (un seul élément racine). Ses éléments personnalisés (<rich-text>) sont prêts aussitôt. */
export function el(html) {
    const template = document.createElement('template');
    template.innerHTML = html.trim();
    const node = document.adoptNode(template.content.firstElementChild);
    customElements.upgrade(node);
    return node;
}

/** Une notification en bas de l'écran. */
export function toast(message, type = 'success') {
    const icons = { success: 'fa-check-circle', error: 'fa-exclamation-circle', info: 'fa-info-circle' };
    const item = el(`<div class="toast toast-${type}" role="status"><i class="fas ${icons[type] || icons.info}"></i><span></span></div>`);
    item.querySelector('span').textContent = message;
    document.getElementById('toasts').append(item);
    setTimeout(() => {
        item.classList.add('is-leaving');
        setTimeout(() => item.remove(), 300);
    }, type === 'error' ? 6000 : 3500);
}

/** Pendant une tâche, le bouton tourne et ne peut pas être cliqué une seconde fois. */
export async function withLoading(button, task) {
    if (!button) return task();
    button.classList.add('is-loading');
    button.disabled = true;
    try {
        return await task();
    } finally {
        button.classList.remove('is-loading');
        button.disabled = false;
    }
}

/**
 * Une fenêtre de confirmation. Résout true si la personne confirme.
 * @param {{title: string, message: string, confirm?: string, danger?: boolean}} options
 */
export function confirmDialog({ title, message, confirm = 'Confirmer', danger = false }) {
    return new Promise((resolve) => {
        const modal = el(`
            <div class="modal" role="dialog" aria-modal="true">
                <div class="modal-card">
                    <h2><i class="fas ${danger ? 'fa-exclamation-triangle' : 'fa-question-circle'}"></i> <span></span></h2>
                    <p></p>
                    <div class="modal-actions">
                        <button type="button" class="btn btn-ghost" data-answer="no">Annuler</button>
                        <button type="button" class="btn ${danger ? 'btn-danger' : 'btn-primary'}" data-answer="yes"></button>
                    </div>
                </div>
            </div>`);
        modal.querySelector('h2 span').textContent = title;
        modal.querySelector('p').textContent = message;
        modal.querySelector('[data-answer="yes"]').textContent = confirm;
        const close = (answer) => {
            modal.remove();
            document.removeEventListener('keydown', onKey);
            resolve(answer);
        };
        const onKey = (event) => event.key === 'Escape' && close(false);
        modal.addEventListener('click', (event) => {
            if (event.target === modal) close(false);
            const answer = event.target.closest('[data-answer]')?.dataset.answer;
            if (answer) close(answer === 'yes');
        });
        document.addEventListener('keydown', onKey);
        document.body.append(modal);
        modal.querySelector('[data-answer="yes"]').focus();
    });
}

/**
 * Une fenêtre au-dessus de l'écran : se ferme avec Échap, un clic à côté ou un bouton [data-close].
 * @returns {{modal: HTMLElement, close: () => void}}
 */
export function openModal(html, { onClose } = {}) {
    const modal = el(`<div class="modal" role="dialog" aria-modal="true">${html}</div>`);
    const close = () => {
        modal.remove();
        document.removeEventListener('keydown', onKey);
        onClose?.();
    };
    const onKey = (event) => {
        if (event.key === 'Escape' && document.body.lastElementChild === modal) close();
    };
    modal.addEventListener('mousedown', (event) => { if (event.target === modal) close(); });
    modal.addEventListener('click', (event) => { if (event.target.closest('[data-close]')) close(); });
    document.addEventListener('keydown', onKey);
    document.body.append(modal);
    return { modal, close };
}

/**
 * Montre un endroit de l'écran, demandé depuis la recherche ou l'aide : il vient au milieu et reste entouré un instant.
 * Le curseur va dans son champ, sauf sur téléphone (le clavier cacherait la moitié de l'écran).
 */
export function reveal(node, input = null) {
    if (!node) return;
    if (node.tagName === 'DETAILS') node.open = true;
    const show = () => {
        node.scrollIntoView({ block: node.offsetHeight > window.innerHeight * 0.6 ? 'start' : 'center' });
        if (matchMedia('(hover: hover)').matches) input?.focus({ preventScroll: true });
    };
    // Après la mise à la bonne hauteur des champs (voir autosize), qui déplace la suite de l'écran.
    requestAnimationFrame(() => requestAnimationFrame(show));
    node.classList.add('is-found');
    setTimeout(() => node.classList.remove('is-found'), 3500);
}

/** Affiche les erreurs d'un formulaire renvoyées par l'API (erreurs par champ, sinon un message général). */
export function showErrors(form, error) {
    form.querySelectorAll('.is-invalid').forEach((node) => node.classList.remove('is-invalid'));
    form.querySelectorAll('.field-error[data-generated]').forEach((node) => node.remove());
    let shown = false;
    for (const [name, messages] of Object.entries(error.errors || {})) {
        const input = form.querySelector(`[name="${CSS.escape(name)}"]`);
        const field = input?.closest('.field');
        if (!field) continue;
        field.classList.add('is-invalid');
        const message = el('<small class="field-error" data-generated></small>');
        message.textContent = Array.isArray(messages) ? messages[0] : messages;
        field.append(message);
        shown = true;
    }
    if (!shown) toast(error.message, 'error');
}
