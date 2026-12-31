/**
 * « Mon compte » : le nom affiché, l'adresse e-mail de connexion et le mot de passe. Le mot de passe actuel est
 * demandé pour enregistrer quoi que ce soit.
 */
import { api, ApiError } from '../api.js';
import { el, escapeHtml, toast, withLoading, showErrors } from '../ui.js';
import { setUnsaved } from '../store.js';

const PASSWORD_TOGGLE = '<button type="button" class="password-toggle" aria-label="Afficher le mot de passe"><i class="fas fa-eye"></i></button>';

export async function render(container) {
    const { admin } = await api('/me');

    const form = el(`
        <form class="account-form" novalidate>
            <section class="card">
                <div class="card-head"><div><h2><i class="fas fa-id-card"></i> Mes informations</h2><p>Votre nom s'affiche en haut de l'administration.</p></div></div>
                <label class="field"><span>Nom</span><input type="text" name="name" maxlength="100" autocomplete="name" required value="${escapeHtml(admin.name)}"></label>
                <label class="field"><span>Adresse e-mail</span><input type="email" name="email" maxlength="150" autocomplete="username" required value="${escapeHtml(admin.email)}">
                    <small class="field-hint">C'est l'adresse à taper pour vous connecter.</small></label>
            </section>

            <section class="card" data-anchor="mot-de-passe">
                <div class="card-head"><div><h2><i class="fas fa-key"></i> Mot de passe</h2><p>Laissez vide pour garder votre mot de passe actuel.</p></div></div>
                <label class="field"><span>Nouveau mot de passe</span><span class="password"><input type="password" name="password" minlength="10" autocomplete="new-password">${PASSWORD_TOGGLE}</span>
                    <small class="field-hint">10 caractères au moins. Les autres sessions ouvertes (autre ordinateur, téléphone) seront fermées.</small></label>
                <label class="field"><span>Nouveau mot de passe, une seconde fois</span><span class="password"><input type="password" name="password_confirmation" autocomplete="new-password">${PASSWORD_TOGGLE}</span></label>
            </section>

            <section class="card confirm-card">
                <div class="card-head"><div><h2><i class="fas fa-shield-halved"></i> Confirmer les changements</h2><p>Par sécurité, votre mot de passe actuel est demandé pour enregistrer.</p></div></div>
                <label class="field"><span>Mot de passe actuel</span><span class="password"><input type="password" name="current_password" autocomplete="current-password" required>${PASSWORD_TOGGLE}</span></label>
                <div class="card-foot">
                    <span class="unsaved-note" hidden><i class="fas fa-circle"></i> Pas encore enregistré</span>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-check"></i> Enregistrer</button>
                </div>
            </section>
        </form>`);
    container.append(form);

    const initial = () => ({ name: admin.name, email: admin.email, password: '', password_confirmation: '' });
    const isDirty = () => Object.entries(initial()).some(([name, value]) => form.elements[name].value !== value);
    const update = () => {
        const dirty = isDirty();
        form.querySelector('.unsaved-note').hidden = !dirty;
        setUnsaved('account', dirty);
    };
    form.addEventListener('input', update);

    form.addEventListener('click', (event) => {
        const toggle = event.target.closest('.password-toggle');
        if (!toggle) return;
        const input = toggle.previousElementSibling;
        const visible = input.type === 'text';
        input.type = visible ? 'password' : 'text';
        toggle.innerHTML = `<i class="fas ${visible ? 'fa-eye' : 'fa-eye-slash'}"></i>`;
        toggle.setAttribute('aria-label', visible ? 'Afficher le mot de passe' : 'Masquer le mot de passe');
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        const values = Object.fromEntries(['name', 'email', 'password', 'password_confirmation', 'current_password'].map((name) => [name, form.elements[name].value]));
        try {
            const response = await withLoading(form.querySelector('[type="submit"]'), () => api('/account', { method: 'PUT', body: values }));
            form.querySelectorAll('.is-invalid').forEach((node) => node.classList.remove('is-invalid'));
            form.querySelectorAll('.field-error[data-generated]').forEach((node) => node.remove());
            Object.assign(admin, response.admin);
            ['password', 'password_confirmation', 'current_password'].forEach((name) => { form.elements[name].value = ''; });
            form.elements.name.value = admin.name;
            form.elements.email.value = admin.email;
            document.getElementById('accountName').textContent = admin.name;
            update();
            toast(response.message);
        } catch (e) {
            if (e instanceof ApiError && e.status === 422) {
                showErrors(form, e);
                form.querySelector('.is-invalid input')?.focus();
            } else {
                toast(e.message, 'error');
            }
        }
    });

    return () => setUnsaved('account', false);
}
