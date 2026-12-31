/**
 * Les onglets d'un écran de modification, d'après ce qu'il contient (réponse de /sections/{key}). Partagé par l'écran
 * lui-même (views/section.js) et par le bouton « Modifier » du site public (site.js).
 */
export function sectionTabs(section) {
    const tabs = [];
    if (section.texts.length) tabs.push({ id: 'textes', label: 'Textes', icon: 'fa-font' });
    if (section.images.length) tabs.push({ id: 'images', label: 'Images', icon: 'fa-image' });
    section.lists.forEach((list) => tabs.push({ id: list.type, label: list.label, icon: 'fa-list-ul', list }));
    if (section.settings) tabs.push({ id: 'coordonnees', label: 'Coordonnées', icon: 'fa-address-card' });
    return tabs;
}
