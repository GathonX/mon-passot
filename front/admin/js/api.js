/**
 * Appels à l'API de l'administration (/api/admin/...), avec le jeton de connexion.
 */
const TOKEN_KEY = 'passot-admin-token';

export const session = {
    token: () => localStorage.getItem(TOKEN_KEY),
    save: (token) => localStorage.setItem(TOKEN_KEY, token),
    clear: () => localStorage.removeItem(TOKEN_KEY),
};

const ACTIVITY_KEY = 'passot-admin-activity';
let lastShared = 0;

/** L'administrateur vient d'agir sur le site public (site.js) : l'admin ouvert dans un autre onglet le sait. */
export function shareActivity() {
    if (Date.now() - lastShared < 3000) return;
    lastShared = Date.now();
    try { localStorage.setItem(ACTIVITY_KEY, String(lastShared)); } catch { /* pas de stockage : chaque onglet compte seul */ }
}

export const sharedActivity = () => Number(localStorage.getItem(ACTIVITY_KEY)) || 0;

/** Erreur d'un appel : `status` (0 si le serveur n'a pas répondu), `message` lisible, `errors` par champ. */
export class ApiError extends Error {
    constructor(status, data = {}) {
        super(data.message || ApiError.defaultMessage(status));
        this.status = status;
        this.errors = data.errors || {};
        this.data = data;
    }

    static defaultMessage(status) {
        if (status === 0) return 'Le serveur ne répond pas. Vérifiez votre connexion internet et réessayez.';
        if (status === 401) return 'Votre session a expiré. Reconnectez-vous.';
        if (status === 403) return 'Action non autorisée.';
        if (status === 404) return 'Élément introuvable : il a peut-être été supprimé.';
        if (status === 413) return 'Fichier trop lourd.';
        if (status === 422) return 'Certaines informations sont à corriger.';
        if (status === 429) return 'Trop de tentatives. Patientez une minute avant de réessayer.';
        return 'Une erreur est survenue. Réessayez dans un instant.';
    }

    /** Le premier message d'erreur d'un champ. */
    field(name) {
        const messages = this.errors[name];
        return Array.isArray(messages) ? messages[0] : messages;
    }
}

let onExpired = () => {};

/** Ce qu'il faut faire quand la session a expiré (retour à l'écran de connexion). */
export function whenSessionExpires(callback) {
    onExpired = callback;
}

/**
 * @param {string} path  chemin après /api/admin (ex. « /me »)
 * @param {{method?: string, body?: object, form?: FormData, timeout?: number}} options
 */
export async function api(path, { method = 'GET', body, form, timeout = 30000 } = {}) {
    const headers = { Accept: 'application/json' };
    const token = session.token();
    if (token) headers.Authorization = `Bearer ${token}`;

    let payload;
    if (form) {
        payload = form;
    } else if (body !== undefined) {
        headers['Content-Type'] = 'application/json';
        payload = JSON.stringify(body);
    }

    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), timeout);
    let response;
    try {
        response = await fetch(`/api/admin${path}`, { method, headers, body: payload, signal: controller.signal });
    } catch {
        throw new ApiError(0);
    } finally {
        clearTimeout(timer);
    }

    const data = await response.json().catch(() => ({}));
    if (response.status === 401 && path !== '/login') {
        session.clear();
        onExpired();
    }
    if (!response.ok) throw new ApiError(response.status, data);

    return data;
}
