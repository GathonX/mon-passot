/**
 * « Aide » : trois mots à retenir, puis une explication pas à pas pour chaque chose qu'on a besoin de savoir faire.
 * #/aide/logo ouvre directement un sujet.
 */
import { el } from '../ui.js';
import { helpTopics, topicCard } from '../components/help.js';

const WORDS = [
    { icon: 'fa-save', name: 'Enregistrer', text: 'Garde votre modification dans l\'administration. Le site ne change pas encore.' },
    { icon: 'fa-eye', name: 'Aperçu', text: 'Montre le site avec vos modifications. Vous seul les voyez.' },
    { icon: 'fa-cloud-arrow-up', name: 'Publier', text: 'Met vos modifications sur le site, pour tous les visiteurs.' },
];

/** Sans accents ni majuscules, pour chercher. */
const simple = (text) => text.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '').replace(/œ/g, 'oe').replace(/’/g, '\'').replace(/e-mail/g, 'email');

export async function render(container) {
    const topics = await helpTopics();

    container.append(el(`
        <div class="help">
            <section class="card">
                <div class="card-head"><div><h2><i class="fas fa-lightbulb"></i> Trois mots à retenir</h2><p>Rien ne change pour les visiteurs avant le troisième.</p></div></div>
                <ol class="help-words">
                    ${WORDS.map((word) => `<li><i class="fas ${word.icon}"></i><div><b>${word.name}</b><span>${word.text}</span></div></li>`).join('')}
                </ol>
            </section>

            <section class="card">
                <div class="card-head">
                    <div><h2><i class="fas fa-circle-question"></i> Comment faire ?</h2><p>Cliquez sur une question pour voir les étapes.</p></div>
                    <label class="search"><i class="fas fa-search"></i><input type="search" placeholder="Chercher dans l'aide…" aria-label="Chercher dans l'aide"></label>
                </div>
                <div class="help-topics"></div>
                <div class="empty" hidden><i class="fas fa-search"></i>Aucune explication ne contient ces mots. Essayez un autre mot.</div>
            </section>
        </div>`));

    const list = container.querySelector('.help-topics');
    const cards = topics.map((topic) => ({
        node: topicCard(topic),
        text: simple([topic.title, topic.intro, ...topic.steps, ...topic.keywords].join(' ')),
    }));
    list.append(...cards.map((card) => card.node));

    container.querySelector('input[type=search]').addEventListener('input', (event) => {
        const words = simple(event.target.value).trim().split(/\s+/).filter(Boolean);
        cards.forEach((card) => { card.node.hidden = !words.every((word) => card.text.includes(word)); });
        container.querySelector('.empty').hidden = cards.some((card) => !card.node.hidden);
    });
}
