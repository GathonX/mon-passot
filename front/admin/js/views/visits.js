/**
 * « Visites du site » : combien de personnes viennent sur le site, quelles pages elles lisent, d'où elles arrivent, de quel
 * pays. Rien de personnel n'est gardé (ni cookie, ni adresse IP) ; une « visite » est une personne venue un jour donné.
 */
import { api } from '../api.js';
import { escapeHtml } from '../ui.js';

const MONTHS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];
const number = (n) => Number(n).toLocaleString('fr-FR');
const plural = (n, word) => `${number(n)} ${word}${n > 1 ? 's' : ''}`;

/** « 17 déc. » (avec l'année si ce n'est pas l'année en cours). */
function day(iso) {
    const [y, m, d] = iso.split('-').map(Number);
    return `${d} ${MONTHS[m - 1]}${y !== new Date().getFullYear() ? ` ${y}` : ''}`;
}

/** « +12 % par rapport à la période d'avant » ; rien à comparer : pas de pourcentage. */
function trend(now, before) {
    if (before === 0) return { text: now === 0 ? 'Pas encore de comparaison' : 'Rien la période d\'avant', up: null };
    const change = Math.round(((now - before) / before) * 100);
    return { text: `${change > 0 ? '+' : change < 0 ? '−' : ''}${Math.abs(change)} % par rapport à la période d'avant`, up: change === 0 ? null : change > 0 };
}

function tile(label, value, hint, up = null) {
    const icon = up === null ? '' : `<i class="fas ${up ? 'fa-arrow-trend-up' : 'fa-arrow-trend-down'}"></i> `;
    return `<div class="card visit-tile"><span class="visit-tile-label">${label}</span><b>${value}</b><span class="visit-tile-hint${up === true ? ' is-up' : up === false ? ' is-down' : ''}">${icon}${escapeHtml(hint)}</span></div>`;
}

/** Une liste avec une barre proportionnelle sous chaque ligne. */
function bars(rows, empty) {
    const total = rows.reduce((sum, row) => sum + row.value, 0);
    const max = Math.max(1, ...rows.map((row) => row.value));
    if (total === 0) return `<p class="visit-empty">${empty}</p>`;

    return `<ul class="visit-bars">${rows.map((row) => `
        <li>
            <div class="visit-bar-line"><span>${escapeHtml(row.label)}</span><span><b>${number(row.value)}</b>${row.extra ? ` · ${escapeHtml(row.extra)}` : ` (${Math.round((row.value / total) * 100)} %)`}</span></div>
            ${row.hint ? `<p class="visit-bar-hint">${escapeHtml(row.hint)}</p>` : ''}
            <div class="visit-bar" aria-hidden="true"><div style="width:${Math.max(3, (row.value / max) * 100)}%"></div></div>
        </li>`).join('')}</ul>`;
}

function card(icon, title, description, body) {
    return `<section class="card"><div class="card-head"><div><h2><i class="fas ${icon}"></i> ${title}</h2><p>${description}</p></div></div>${body}</section>`;
}

function chart(stats) {
    const max = Math.max(1, ...stats.series.map((point) => point.visits));
    const columns = stats.series.map((point) => {
        const title = `${day(point.date)} : ${plural(point.visits, 'visite')}, ${plural(point.views, 'page')} vue${point.views > 1 ? 's' : ''}`;
        const height = point.visits === 0 ? '2px' : `${Math.max(4, (point.visits / max) * 100)}%`;
        return `<div class="visit-day" title="${title}"><div style="height:${height}"${point.visits === 0 ? ' class="is-zero"' : ''}></div></div>`;
    }).join('');

    return `<div class="visit-chart" role="img" aria-label="Visites par jour, du ${day(stats.from)} au ${day(stats.to)}">${columns}</div>
        <div class="visit-chart-dates"><span>${day(stats.from)}</span><span>${day(stats.to)}</span></div>`;
}

function body(stats) {
    if (stats.views === 0 && stats.previous_views === 0 && !stats.since) {
        return `<div class="card empty"><i class="fas fa-chart-line"></i><b>Pas encore de visite enregistrée</b>
            <p>Le comptage commence dès qu'un visiteur ouvre une page du site. Revenez dans quelques heures : vos propres passages, connecté à l'administration sur cet appareil, ne sont pas comptés.</p></div>`;
    }

    const visits = trend(stats.visits, stats.previous_visits);
    const views = trend(stats.views, stats.previous_views);
    const perVisit = stats.visits ? (stats.views / stats.visits).toLocaleString('fr-FR', { maximumFractionDigits: 1 }) : '—';

    return `
        <div class="visit-tiles">
            ${tile('Visites', number(stats.visits), visits.text, visits.up)}
            ${tile('Pages vues', number(stats.views), views.text, views.up)}
            ${tile('Aujourd\'hui', number(stats.today), `Hier : ${plural(stats.yesterday, 'visite')}`)}
            ${tile('Pages par visite', perVisit, 'Plus c\'est élevé, plus les visiteurs explorent')}
        </div>
        ${card('fa-chart-column', 'Visites par jour', 'Chaque barre est un jour : le nombre de personnes venues sur le site. Passez la souris dessus pour le détail.', chart(stats))}
        <div class="visit-grid">
            ${card('fa-ranking-star', 'Pages les plus vues', 'Ce que vos visiteurs lisent le plus.',
                bars(stats.pages.map((page) => ({ label: page.label, value: page.views, extra: plural(page.visits, 'visite') })), 'Aucune page vue sur cette période.'))}
            ${card('fa-earth-africa', 'Pays des visiteurs', 'D\'après l\'heure réglée sur leur appareil (pas d\'adresse IP). Chaque chiffre est un nombre de visites.',
                bars(stats.countries.map((country) => ({ label: country.label, value: country.visits })), 'Aucune donnée sur cette période.'))}
            ${card('fa-arrow-right-to-bracket', 'D\'où viennent vos visiteurs', 'Le chemin pris pour arriver sur le site : une recherche Google, un réseau social, le lien d\'un autre site… Chaque chiffre est un nombre de pages ouvertes.',
                bars(stats.sources.map((source) => ({ label: source.label, value: source.views, hint: source.hint })), 'Aucune donnée sur cette période.'))}
            <div>
                ${card('fa-mobile-screen', 'Téléphone ou ordinateur', 'L\'appareil utilisé pour lire le site (nombre de pages ouvertes).',
                    bars(stats.devices.map((device) => ({ label: device.label, value: device.views })), 'Aucune donnée sur cette période.'))}
                ${card('fa-language', 'Langue de l\'appareil', 'La langue réglée sur l\'appareil du visiteur : elle montre quelles traductions du site comptent le plus.',
                    bars(stats.languages.map((language) => ({ label: language.label, value: language.views })), 'Aucune donnée sur cette période.'))}
            </div>
        </div>
        <p class="visit-note"><i class="fas fa-shield-halved"></i> Statistiques anonymes : aucun cookie, aucune adresse IP gardée, impossible de reconnaître une personne d'un jour à l'autre. Une « visite » est une personne venue un jour donné ; une « page vue » est une page ouverte. Vos passages connecté à l'administration sur cet appareil, l'aperçu et les robots des moteurs de recherche ne sont pas comptés.${stats.since ? ` Le comptage a commencé le ${day(stats.since)}.` : ''}</p>`;
}

export async function render(container) {
    let stats = await api('/visits?days=30');

    container.innerHTML = `
        <div class="visits">
            <div class="visit-periods" role="group" aria-label="Période">
                <span>Période :</span>
                ${stats.periods.map((days) => `<button type="button" class="btn btn-ghost" data-days="${days}" aria-pressed="${days === stats.days}">${days === 365 ? '1 an' : `${days} jours`}</button>`).join('')}
            </div>
            <div class="visit-body">${body(stats)}</div>
        </div>`;

    const content = container.querySelector('.visit-body');
    container.querySelector('.visit-periods').addEventListener('click', async (event) => {
        const button = event.target.closest('[data-days]');
        if (!button || button.getAttribute('aria-pressed') === 'true') return;
        container.querySelectorAll('[data-days]').forEach((other) => other.setAttribute('aria-pressed', String(other === button)));
        content.classList.add('is-loading');
        try {
            stats = await api(`/visits?days=${button.dataset.days}`);
            content.innerHTML = body(stats);
        } catch (error) {
            content.innerHTML = `<div class="card empty"><i class="fas fa-exclamation-triangle"></i>${escapeHtml(error.message || 'Impossible de charger les statistiques.')}</div>`;
        } finally {
            content.classList.remove('is-loading');
        }
    });
}
