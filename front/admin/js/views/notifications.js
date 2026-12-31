/**
 * « Notifications » : ce qui est arrivé sur le site (nouveau message, e-mail qui n'a pas pu partir), et les adresses
 * qui reçoivent un e-mail à chaque nouveau message.
 */
import { api, ApiError } from '../api.js';
import { el, escapeHtml, toast, withLoading, confirmDialog } from '../ui.js';
import { refreshUnread, setUnsaved } from '../store.js';
import { notificationIcon, openNotification, when } from '../components/bell.js';

export async function render(container) {
    const [list, recipients] = await Promise.all([api('/notifications'), api('/notifications/recipients')]);
    let items = list.items;
    let emails = recipients.emails;

    container.append(el(`
        <div class="notifications">
            <section class="card">
                <div class="card-head">
                    <div><h2><i class="fas fa-bell"></i> Notifications</h2><p>Les plus récentes en premier. La cloche, en haut de l'écran, montre les nouvelles.</p></div>
                    <div class="notif-tools">
                        <button type="button" class="btn btn-ghost" data-action="read-all"><i class="fas fa-check-double"></i> Tout marquer comme lu</button>
                        <button type="button" class="btn btn-ghost" data-action="delete-all"><i class="fas fa-trash"></i> Tout supprimer</button>
                    </div>
                </div>
                <ul class="notif-items"></ul>
            </section>

            <form class="card notif-recipients" data-anchor="adresses" novalidate>
                <div class="card-head"><div><h2><i class="fas fa-envelope-open-text"></i> Qui reçoit les e-mails</h2><p>À chaque nouveau message envoyé depuis la page Contact, un e-mail part vers ces adresses (5 au maximum).</p></div></div>
                <div class="recipient-list"></div>
                <button type="button" class="btn btn-ghost" data-action="add"><i class="fas fa-plus"></i> Ajouter une adresse</button>
                <p class="field-hint recipient-fallback"></p>
                <div class="card-foot">
                    <button type="button" class="btn btn-ghost" data-action="test"><i class="fas fa-paper-plane"></i> Envoyer un e-mail d'essai</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-check"></i> Enregistrer les adresses</button>
                </div>
            </form>
        </div>`));

    const root = container.querySelector('.notifications');
    const listNode = root.querySelector('.notif-items');
    const form = root.querySelector('.notif-recipients');
    const rows = form.querySelector('.recipient-list');

    // ---------- Les notifications ----------

    function drawItems() {
        listNode.innerHTML = items.length
            ? items.map((item, index) => `
                <li class="notif-item${item.read ? '' : ' is-unread'}${item.type === 'mail_failed' ? ' is-warning' : ''}">
                    <span class="notif-icon"><i class="fas ${notificationIcon(item.type)}"></i></span>
                    <button type="button" class="notif-text" data-open="${index}">
                        <b>${escapeHtml(item.title)}</b>
                        ${item.body ? `<span>${escapeHtml(item.body)}</span>` : ''}
                        <time>${when(item.created_at)}</time>
                    </button>
                    <button type="button" class="icon-btn danger" data-delete="${index}" title="Supprimer la notification" aria-label="Supprimer la notification"><i class="fas fa-trash"></i></button>
                </li>`).join('')
            : '<li class="empty"><i class="fas fa-bell-slash"></i>Aucune notification. Elles arrivent ici quand un visiteur écrit depuis la page Contact.</li>';
        root.querySelector('[data-action="read-all"]').disabled = !items.some((item) => !item.read);
        root.querySelector('[data-action="delete-all"]').disabled = !items.length;
    }

    listNode.addEventListener('click', async (event) => {
        const open = event.target.closest('[data-open]');
        if (open) return openNotification(items[Number(open.dataset.open)]);
        const remove = event.target.closest('[data-delete]');
        if (!remove) return;
        const item = items[Number(remove.dataset.delete)];
        try {
            items = (await api(`/notifications/${item.id}`, { method: 'DELETE' })).items;
            drawItems();
            refreshUnread();
            toast(item.type === 'new_message' ? 'Notification supprimée. Le message reste dans « Messages ».' : 'Notification supprimée.');
        } catch (e) {
            toast(e.message, 'error');
        }
    });

    root.querySelector('[data-action="read-all"]').addEventListener('click', async (event) => {
        await withLoading(event.currentTarget, async () => {
            items = (await api('/notifications/read-all', { method: 'POST' })).items;
            drawItems();
            refreshUnread();
        });
    });

    root.querySelector('[data-action="delete-all"]').addEventListener('click', async (event) => {
        const ok = await confirmDialog({ title: 'Supprimer toutes les notifications ?', message: 'Les messages, eux, restent dans « Messages ».', confirm: 'Tout supprimer', danger: true });
        if (!ok) return;
        await withLoading(event.currentTarget, async () => {
            items = (await api('/notifications', { method: 'DELETE' })).items;
            drawItems();
            refreshUnread();
            toast('Notifications supprimées. Les messages restent dans « Messages ».');
        });
    });

    // ---------- Les adresses ----------

    const current = () => [...rows.querySelectorAll('input')].map((input) => input.value.trim().toLowerCase()).filter(Boolean);
    const isDirty = () => current().join('|') !== emails.join('|');

    function drawRecipients(values = emails) {
        rows.innerHTML = '';
        (values.length ? values : ['']).forEach(addRow);
        drawFallback();
    }

    function addRow(value = '') {
        const row = el(`
            <div class="recipient-row">
                <label class="field"><span class="sr-only">Adresse e-mail</span><input type="email" maxlength="150" placeholder="nom@exemple.com" autocomplete="off"></label>
                <button type="button" class="icon-btn danger" data-remove title="Retirer cette adresse" aria-label="Retirer cette adresse"><i class="fas fa-xmark"></i></button>
            </div>`);
        row.querySelector('input').value = value;
        rows.append(row);
        form.querySelector('[data-action="add"]').hidden = rows.children.length >= recipients.max;
    }

    function drawFallback() {
        const note = form.querySelector('.recipient-fallback');
        note.hidden = current().length > 0;
        note.innerHTML = recipients.default_address
            ? `<i class="fas fa-circle-info"></i> Aucune adresse ajoutée : les e-mails arrivent à l'adresse officielle du Mont Passot, <b>${escapeHtml(recipients.default_address)}</b>.`
            : '<i class="fas fa-triangle-exclamation"></i> Aucune adresse : les messages arrivent seulement dans « Messages », sans e-mail.';
    }

    function changed() {
        setUnsaved('notification-recipients', isDirty());
        drawFallback();
    }

    rows.addEventListener('input', changed);
    rows.addEventListener('click', (event) => {
        const remove = event.target.closest('[data-remove]');
        if (!remove) return;
        remove.closest('.recipient-row').remove();
        if (!rows.children.length) addRow();
        form.querySelector('[data-action="add"]').hidden = rows.children.length >= recipients.max;
        changed();
    });
    form.querySelector('[data-action="add"]').addEventListener('click', () => {
        addRow();
        rows.lastElementChild.querySelector('input').focus();
    });

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        form.querySelectorAll('.field-error').forEach((node) => node.remove());
        await withLoading(form.querySelector('button[type=submit]'), async () => {
            try {
                const result = await api('/notifications/recipients', { method: 'PUT', body: { emails: current() } });
                emails = result.emails;
                setUnsaved('notification-recipients', false);
                drawRecipients();
                toast(result.message);
            } catch (e) {
                if (!(e instanceof ApiError) || !e.errors) return toast(e.message, 'error');
                const inputs = [...rows.querySelectorAll('input')].filter((input) => input.value.trim());
                Object.entries(e.errors).forEach(([key, [message]]) => {
                    const input = inputs[Number(key.split('.')[1])];
                    const error = el(`<small class="field-error">${escapeHtml(message)}</small>`);
                    if (input) input.closest('.field').append(error);
                    else rows.after(error);
                });
                toast('Vérifiez les adresses.', 'error');
            }
        });
    });

    form.querySelector('[data-action="test"]').addEventListener('click', async (event) => {
        if (isDirty()) return toast('Enregistrez d\'abord les adresses, puis envoyez l\'essai.', 'error');
        await withLoading(event.currentTarget, async () => {
            try {
                toast((await api('/notifications/recipients/test', { method: 'POST' })).message);
            } catch (e) {
                toast(e.message, 'error');
            }
        });
    });

    drawItems();
    drawRecipients();
    refreshUnread();

    return () => setUnsaved('notification-recipients', false);
}
