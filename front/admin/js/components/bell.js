/**
 * La cloche de la barre du haut : le nombre de notifications non lues (nouveau message, e-mail qui n'a pas pu partir),
 * et les dernières en un clic. Le nombre arrive avec celui des messages (store.refreshUnread, toutes les 2 minutes).
 */
import { api } from '../api.js';
import { escapeHtml, toast } from '../ui.js';
import { events, refreshUnread } from '../store.js';

const ICONS = { new_message: 'fa-envelope', mail_failed: 'fa-triangle-exclamation' };
const DATE = new Intl.DateTimeFormat('fr-FR', { day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' });

export const notificationIcon = (type) => ICONS[type] || 'fa-bell';

/** « à l'instant », « il y a 5 min », « il y a 3 h », puis la date. */
export function when(iso) {
    const minutes = Math.round((Date.now() - new Date(iso).getTime()) / 60000);
    if (minutes < 1) return 'à l\'instant';
    if (minutes < 60) return `il y a ${minutes} min`;
    if (minutes < 24 * 60) return `il y a ${Math.round(minutes / 60)} h`;
    return `le ${DATE.format(new Date(iso))}`;
}

/** Ouvre une notification : elle devient lue, puis l'écran dont elle parle s'ouvre. */
export async function openNotification(item) {
    if (!item.read) {
        await api(`/notifications/${item.id}/read`, { method: 'POST' }).catch(() => {});
        refreshUnread();
    }
    location.hash = `#${item.link || '/notifications'}`;
}

export function setupBell() {
    const bell = document.getElementById('bell');
    const button = document.getElementById('bellButton');
    const panel = document.getElementById('bellPanel');
    const list = document.getElementById('bellItems');
    const readAll = document.getElementById('bellReadAll');
    const count = document.getElementById('bellCount');
    let items = [];
    let known = null;

    function close() {
        panel.hidden = true;
        button.setAttribute('aria-expanded', 'false');
    }

    function draw() {
        list.innerHTML = items.length
            ? items.map((item, index) => `
                <li><button type="button" class="bell-item${item.read ? '' : ' is-unread'}" data-index="${index}">
                    <i class="fas ${notificationIcon(item.type)}"></i>
                    <span><b>${escapeHtml(item.title)}</b>${item.body ? `<small>${escapeHtml(item.body)}</small>` : ''}<time>${when(item.created_at)}</time></span>
                </button></li>`).join('')
            : '<li class="bell-empty"><i class="fas fa-bell-slash"></i> Aucune notification.</li>';
        readAll.hidden = !items.some((item) => !item.read);
    }

    async function load() {
        try {
            items = (await api('/notifications?limit=8')).items;
        } catch {
            items = [];
        }
        draw();
    }

    button.addEventListener('click', async (event) => {
        event.stopPropagation();
        if (!panel.hidden) return close();
        panel.hidden = false;
        button.setAttribute('aria-expanded', 'true');
        list.innerHTML = '<li class="bell-empty">Chargement…</li>';
        await load();
    });

    list.addEventListener('click', async (event) => {
        const entry = event.target.closest('[data-index]');
        if (!entry) return;
        close();
        await openNotification(items[Number(entry.dataset.index)]);
    });

    readAll.addEventListener('click', async (event) => {
        event.stopPropagation();
        items = (await api('/notifications/read-all', { method: 'POST' })).items.slice(0, 8);
        draw();
        refreshUnread();
    });

    panel.addEventListener('click', (event) => {
        if (event.target.closest('.bell-all')) close();
        else event.stopPropagation();
    });
    document.addEventListener('click', () => { if (!panel.hidden) close(); });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !panel.hidden) { close(); button.focus(); } });
    window.addEventListener('hashchange', close);

    // Le nombre non lu ; une nouvelle notification arrivée depuis la dernière fois est annoncée.
    events.addEventListener('notifications', async ({ detail }) => {
        count.textContent = detail > 99 ? '99+' : detail;
        count.hidden = !detail;
        bell.classList.toggle('has-unread', detail > 0);
        if (known !== null && detail > known) {
            try {
                const [latest] = (await api('/notifications?limit=1')).items;
                if (latest && !latest.read) toast(`🔔 ${latest.title}`);
            } catch {
                // L'annonce n'est qu'un plus : la pastille suffit.
            }
        }
        known = detail;
    });

    return { reset: () => { known = null; close(); } };
}
