/**
 * Administration du site Mont Passot : connexion, navigation entre les écrans, déconnexion après inactivité.
 * Chaque écran est un module de views/ qui exporte render(container, params, context).
 */
import { api, session, sharedActivity, whenSessionExpires, ApiError } from './api.js';
import { toast, withLoading, escapeHtml, confirmDialog, reveal } from './ui.js';
import { events, refreshPending, refreshUnread, hasUnsaved, clearUnsaved } from './store.js';
import { openPreview, openPublish } from './components/publish.js';
import { setupBell } from './components/bell.js';
import { setupHelp } from './components/help.js';
import { closeSearch, rememberScreen, setupSearch } from './components/search.js';

/**
 * Les écrans : chemin (après #), titre, icône, module de views/. Les écrans de modification du site sont ajoutés
 * à la connexion, d'après la liste de l'API (un par page, plus « Tout le site »).
 *
 * Certaines adresses montrent un endroit précis d'un écran (recherche, aide) : « :target », géré par l'écran, ou
 * « :anchor », la partie marquée data-anchor. L'écran ouvert, l'adresse redevient celle de l'écran (voir route()).
 */
const ROUTES = [
    { section: null, path: '/', title: 'Tableau de bord', icon: 'fa-gauge-high', view: 'dashboard' },
    { path: '/s/:key', title: 'Modifier', view: 'section', hidden: true },
    { path: '/s/:key/:tab', title: 'Modifier', view: 'section', hidden: true },
    { path: '/s/:key/:tab/:target', title: 'Modifier', view: 'section', hidden: true },
];
const BASE_ROUTES = [...ROUTES];
const INBOX_ROUTES = [
    { section: 'Échanges', path: '/messages', title: 'Messages', icon: 'fa-inbox', view: 'messages', badge: 'messages', description: 'Les messages du formulaire de contact' },
    { path: '/messages/:id', title: 'Messages', view: 'messages', hidden: true },
    { section: 'Échanges', path: '/notifications', title: 'Notifications', icon: 'fa-bell', view: 'notifications', badge: 'notifications', description: 'Ce qui est arrivé sur le site, et qui reçoit les e-mails' },
    { section: 'Échanges', path: '/visites', title: 'Visites du site', icon: 'fa-chart-line', view: 'visits', description: 'Combien de personnes viennent, quelles pages, de quels pays' },
];
const SETTINGS_ROUTES = [
    { section: 'Réglages', path: '/traductions', title: 'Traductions', icon: 'fa-language', view: 'translations', description: 'Relire et corriger les traductions, mots jamais traduits' },
    { section: 'Réglages', path: '/historique', title: 'Historique et sauvegarde', icon: 'fa-clock-rotate-left', view: 'history', description: 'Revenir en arrière après une erreur, télécharger une copie du site' },
    { section: 'Réglages', path: '/compte', title: 'Mon compte', icon: 'fa-user-gear', view: 'account', description: 'Votre nom, votre adresse e-mail, votre mot de passe' },
    { section: 'Réglages', path: '/aide', title: 'Aide', icon: 'fa-circle-question', view: 'help', description: 'Comment faire, pas à pas' },
];
/** Les parties d'un écran : #/historique/sauvegarde. */
const ANCHOR_ROUTES = [...INBOX_ROUTES, ...SETTINGS_ROUTES]
    .filter((item) => !item.hidden && item.path !== '/messages')
    .map(({ path, title, view }) => ({ path: `${path}/:anchor`, title, view, hidden: true }));

const $ = (id) => document.getElementById(id);
const state = { account: null, idleMinutes: 40, lastActivity: Date.now(), lastPing: Date.now(), lastUnread: Date.now(), cleanup: null, visit: 0 };

// ---------- Connexion ----------

function showLogin(message) {
    state.account = null;
    bell.reset();
    help.reset();
    closeSearch();
    $('app').hidden = true;
    $('login').hidden = false;
    $('idleModal').hidden = true;
    const error = $('loginError');
    error.hidden = !message;
    error.textContent = message || '';
    $('loginForm').email.focus();
}

async function showApp(account) {
    state.account = account.admin;
    state.idleMinutes = account.idle_minutes || 40;
    state.lastActivity = state.lastPing = Date.now();
    $('accountName').textContent = account.admin.name;
    $('login').hidden = true;
    $('app').hidden = false;
    await loadSections();
    renderNav();
    await route();
    refreshPending();
    refreshUnread();
}

/** Les écrans de modification du site, dans le menu sous « Le site ». */
async function loadSections() {
    const { sections } = await api('/sections');
    ROUTES.splice(0, ROUTES.length, ...BASE_ROUTES, ...sections.map((section) => ({
        section: 'Le site',
        path: `/s/${section.key}`,
        title: section.label,
        icon: section.icon,
        view: 'section',
        badge: `section-${section.key}`,
        description: section.key === 'commun' ? 'Menu, pied de page, coordonnées, partenaires' : `Page « ${section.label} »`,
        key: section.key,
        page: section.page,
        pending: section.pending,
    })), ...INBOX_ROUTES, ...SETTINGS_ROUTES, ...ANCHOR_ROUTES);
}

$('loginForm').addEventListener('submit', async (event) => {
    event.preventDefault();
    const form = event.currentTarget;
    const error = $('loginError');
    error.hidden = true;
    if (!form.email.value.trim() || !form.password.value) {
        error.textContent = 'Indiquez votre adresse e-mail et votre mot de passe.';
        error.hidden = false;
        form.classList.remove('shake'); void form.offsetWidth; form.classList.add('shake');
        return;
    }
    try {
        const account = await withLoading($('loginButton'), () => api('/login', {
            method: 'POST',
            body: { email: form.email.value.trim(), password: form.password.value },
        }));
        session.save(account.token);
        form.reset();
        await showApp(account);
        toast(`Bienvenue, ${account.admin.name} !`);
    } catch (e) {
        error.textContent = e instanceof ApiError ? (e.field('email') || e.field('password') || e.message) : 'Une erreur est survenue.';
        error.hidden = false;
        form.classList.remove('shake'); void form.offsetWidth; form.classList.add('shake');
    }
});

document.querySelector('.password-toggle').addEventListener('click', (event) => {
    const input = $('loginForm').password;
    const visible = input.type === 'text';
    input.type = visible ? 'password' : 'text';
    event.currentTarget.innerHTML = `<i class="fas ${visible ? 'fa-eye' : 'fa-eye-slash'}"></i>`;
    event.currentTarget.setAttribute('aria-label', visible ? 'Afficher le mot de passe' : 'Masquer le mot de passe');
});

$('logoutButton').addEventListener('click', async (event) => {
    if (hasUnsaved() && !(await confirmLeave())) return;
    clearUnsaved();
    await withLoading(event.currentTarget, () => api('/logout', { method: 'POST' }).catch(() => {}));
    session.clear();
    showLogin();
    toast('Vous êtes déconnecté.', 'info');
});

whenSessionExpires(() => showLogin('Votre session a expiré. Reconnectez-vous pour continuer.'));

// ---------- Navigation ----------

function renderNav() {
    let html = '';
    let section;
    for (const item of ROUTES.filter((r) => !r.hidden)) {
        if (item.section !== section) {
            section = item.section;
            if (section) html += `<div class="nav-title">${escapeHtml(section)}</div>`;
        }
        html += `<a href="#${item.path}" data-path="${item.path}"><i class="fas ${item.icon}"></i> <span>${escapeHtml(item.title)}</span>${item.badge ? `<span class="nav-badge" data-badge="${item.badge}" hidden></span>` : ''}</a>`;
    }
    $('nav').innerHTML = html;
}

/** Le chiffre affiché à côté d'un lien du menu (0 : caché). */
export function setBadge(name, count) {
    document.querySelectorAll(`[data-badge="${name}"]`).forEach((badge) => {
        badge.textContent = count;
        badge.hidden = !count;
    });
}

function match(path) {
    for (const item of ROUTES) {
        const names = [];
        const pattern = new RegExp('^' + item.path.replace(/:([a-z]+)/g, (_, name) => { names.push(name); return '([^/]+)'; }) + '$');
        const found = path.match(pattern);
        if (found) return { item, params: Object.fromEntries(names.map((name, i) => [name, decodeURIComponent(found[i + 1])])) };
    }
    return null;
}

/** Change l'adresse sans recharger l'écran (il est déjà ouvert). */
function setAddress(path) {
    history.replaceState(null, '', `#${path}`);
    currentHash = location.hash;
}

/** Retient l'écran ouvert, proposé ensuite par la recherche. */
function remember(path) {
    const [, tabPath] = path.match(/^(\/s\/[^/]+\/[^/]+)/) || [];
    const screen = ROUTES.filter((item) => !item.hidden && item.path !== '/').find((item) => path === item.path || path.startsWith(`${item.path}/`));
    if (!screen) return;
    const tab = tabPath && document.querySelector('.view .section-head .tab.active')?.textContent.trim();
    rememberScreen({ path: tab ? tabPath : screen.path, title: tab ? `${screen.title} · ${tab}` : screen.title, icon: screen.icon });
}

async function route() {
    if (!state.account) return;
    const visit = ++state.visit;
    const path = location.hash.replace(/^#/, '') || '/';
    const found = match(path) || match('/');
    state.cleanup?.();
    state.cleanup = null;
    currentHash = location.hash;
    document.querySelectorAll('#nav a').forEach((a) => a.classList.toggle('active', a.dataset.path === path || (a.dataset.path !== '/' && path.startsWith(`${a.dataset.path}/`))));
    $('sidebar').classList.remove('open');
    $('pageTitle').textContent = found.item.title;
    $('topbarActions').replaceChildren();
    const view = $('view');
    view.innerHTML = '<div class="loading">Chargement…</div>';
    window.scrollTo(0, 0);
    try {
        const module = await import(`./views/${found.item.view}.js`);
        view.replaceChildren();
        state.cleanup = await module.render(view, found.params, {
            setTitle: (title) => { $('pageTitle').textContent = title; },
            setActions: (...nodes) => $('topbarActions').replaceChildren(...nodes),
            setAddress,
            routes: ROUTES,
        }) || null;
        if (visit !== state.visit) return;
        remember(path);
        const { anchor, target } = found.params;
        if (anchor) {
            const part = view.querySelector(`[data-anchor="${CSS.escape(anchor)}"]`);
            reveal(part, part?.querySelector('input'));
        }
        // Une fois l'endroit montré, l'adresse redevient celle de l'écran : il n'est pas montré de nouveau après « Publier ».
        if (anchor || target) setAddress(path.slice(0, path.lastIndexOf('/')));
    } catch (e) {
        if (e instanceof ApiError && e.status === 401) return;
        view.innerHTML = `<div class="card empty"><i class="fas fa-exclamation-triangle"></i>${escapeHtml(e.message || 'Cet écran n\'a pas pu être chargé.')}<p><button type="button" class="btn btn-ghost" id="retry">Réessayer</button></p></div>`;
        $('retry').addEventListener('click', route);
    }
}

// ---------- Modifications non enregistrées ----------
// Changer d'écran ou fermer l'onglet avec un formulaire modifié mais pas enregistré demande confirmation.

let currentHash = location.hash;

function confirmLeave() {
    return confirmDialog({
        title: 'Quitter sans enregistrer ?',
        message: 'Des modifications de cet écran ne sont pas enregistrées : elles seront perdues.',
        confirm: 'Quitter sans enregistrer',
        danger: true,
    });
}

window.addEventListener('hashchange', async () => {
    if (location.hash === currentHash) return;
    if (hasUnsaved()) {
        const target = location.hash;
        history.replaceState(null, '', currentHash || '#/');
        if (!(await confirmLeave())) return;
        clearUnsaved();
        history.replaceState(null, '', target);
    }
    route();
});

window.addEventListener('beforeunload', (event) => {
    if (state.account && hasUnsaved()) event.preventDefault();
});

// ---------- Aperçu et publication ----------

$('previewButton').addEventListener('click', () => openPreview(currentPage()));
$('publishButton').addEventListener('click', () => openPublish());

/** La page du site de l'écran ouvert (pour ouvrir l'aperçu dessus). */
function currentPage() {
    const key = (location.hash.match(/^#\/s\/([^/]+)/) || [])[1];
    return ROUTES.find((item) => item.key && item.key === key)?.page || null;
}

events.addEventListener('unread', ({ detail }) => setBadge('messages', detail));
events.addEventListener('notifications', ({ detail }) => setBadge('notifications', detail));

const bell = setupBell();
const help = setupHelp();
setupSearch(() => !!state.account);

events.addEventListener('pending', ({ detail }) => {
    $('publishCount').textContent = detail.total;
    $('publishCount').hidden = !detail.total;
    $('publishButton').classList.toggle('has-pending', detail.total > 0);
    ROUTES.filter((item) => item.key).forEach((item) => {
        item.pending = detail.sections.find((entry) => entry.section === item.key)?.count || 0;
        setBadge(item.badge, item.pending);
    });
});

// Après une publication ou une annulation, l'écran ouvert est rechargé (sauf s'il a des modifications en cours).
window.addEventListener('admin:content-changed', () => {
    if (!hasUnsaved()) route();
});

$('menuButton').addEventListener('click', () => $('sidebar').classList.toggle('open'));

// ---------- Déconnexion après inactivité ----------
// L'activité (clics, frappe) garde la session ouverte : un appel discret toutes les 4 minutes le dit au serveur.

['pointerdown', 'keydown', 'wheel', 'touchstart'].forEach((type) => document.addEventListener(type, () => {
    state.lastActivity = Date.now();
}, { passive: true }));

$('stayButton').addEventListener('click', async (event) => {
    await withLoading(event.currentTarget, () => api('/me').catch(() => {}));
    state.lastActivity = state.lastPing = Date.now();
    $('idleModal').hidden = true;
});

setInterval(async () => {
    if (!state.account) return;
    const now = Date.now();
    state.lastActivity = Math.max(state.lastActivity, sharedActivity());
    const idle = now - state.lastActivity;
    const limit = state.idleMinutes * 60000;
    if (idle >= limit) {
        await api('/logout', { method: 'POST' }).catch(() => {});
        session.clear();
        showLogin('Vous avez été déconnecté après une longue inactivité.');
        return;
    }
    const left = limit - idle;
    $('idleModal').hidden = left > 120000;
    if (left <= 120000) {
        const seconds = Math.ceil(left / 1000);
        $('idleCountdown').textContent = `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`;
    } else if (state.lastActivity > state.lastPing && now - state.lastPing > 4 * 60000) {
        state.lastPing = now;
        api('/me').catch(() => {});
    }
    // Les nouveaux messages : vérifiés toutes les 2 minutes tant que l'admin est actif.
    if (left > 120000 && state.lastActivity > state.lastUnread && now - state.lastUnread > 2 * 60000) {
        state.lastUnread = now;
        refreshUnread();
    }
}, 1000);

// ---------- Démarrage ----------

(async () => {
    if (!session.token()) return showLogin();
    try {
        await showApp(await api('/me'));
    } catch (e) {
        if (!(e instanceof ApiError) || e.status !== 401) {
            showLogin(e.message);
        }
    }
})();
