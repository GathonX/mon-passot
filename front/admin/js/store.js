/**
 * État partagé de l'admin : les modifications en attente de publication, et ce qui n'est pas encore enregistré.
 */
import { api } from './api.js';

export const events = new EventTarget();

/** Recharge le nombre de modifications en attente (bouton « Publier », pastilles du menu). */
export async function refreshPending() {
    try {
        const drafts = await api('/drafts');
        events.dispatchEvent(new CustomEvent('pending', { detail: drafts }));
        return drafts;
    } catch {
        return null;
    }
}

/** Recharge le nombre de messages non lus (pastille « Messages ») et de notifications non lues (cloche). */
export async function refreshUnread() {
    try {
        const { unread, notifications } = await api('/messages/non-lus');
        events.dispatchEvent(new CustomEvent('unread', { detail: unread }));
        events.dispatchEvent(new CustomEvent('notifications', { detail: notifications }));
        return unread;
    } catch {
        return null;
    }
}

/** Les écrans qui ont des modifications non enregistrées (pour prévenir avant de quitter). */
const unsaved = new Set();

export function setUnsaved(id, isUnsaved) {
    isUnsaved ? unsaved.add(id) : unsaved.delete(id);
}

export function hasUnsaved() {
    return unsaved.size > 0;
}

export function clearUnsaved() {
    unsaved.clear();
}
