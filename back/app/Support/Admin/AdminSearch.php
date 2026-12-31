<?php

namespace App\Support\Admin;

use App\Models\ContactMessage;
use App\Models\KeptWord;
use App\Models\PageImage;
use App\Models\PageText;
use App\Models\Setting;
use App\Support\PageImages;
use App\Support\PageTexts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * La recherche de l'administration : des mots tapés par l'admin aux endroits où les modifier (écrans, textes dans les
 * 5 langues, listes, images, messages, aide). Chaque résultat a un chemin de l'admin qui ouvre le bon champ.
 *
 * Sans accents ni majuscules, dans n'importe quel ordre ; tous les mots doivent être trouvés, sauf les petits mots
 * (« le », « de »...) et les verbes d'action (« changer le téléphone » trouve « Téléphone »). Le contenu est celui que
 * voit l'admin : brouillons appliqués. Une adresse du site collée donne les écrans qui modifient cette page.
 */
final class AdminSearch
{
    /** Les groupes de résultats, dans leur ordre habituel, et le nombre de résultats montrés dans chacun. */
    private const array GROUPS = [
        'screens' => ['label' => 'Écrans et réglages', 'limit' => 8],
        'texts' => ['label' => 'Textes du site', 'limit' => 8],
        'lists' => ['label' => 'Listes', 'limit' => 6],
        'images' => ['label' => 'Images', 'limit' => 5],
        'messages' => ['label' => 'Messages', 'limit' => 5],
        'help' => ['label' => 'Aide', 'limit' => 4],
    ];

    /** Les écrans qui ne modifient pas une page, et leurs parties : chemin => nom, écran, icône, mots que l'admin peut taper. */
    private const array SCREENS = [
        '/' => ['label' => 'Tableau de bord', 'place' => 'Administration', 'icon' => 'fa-gauge-high', 'keywords' => 'accueil de l\'administration, début, résumé'],
        '/messages' => ['label' => 'Messages', 'place' => 'Échanges', 'icon' => 'fa-inbox', 'keywords' => 'courrier, boîte de réception, formulaire de contact, clients, visiteurs, réservation'],
        '/messages/indesirables' => ['label' => 'Indésirables', 'place' => 'Messages', 'icon' => 'fa-ban', 'keywords' => 'spam, publicité, pub, robot, message suspect, courrier indésirable'],
        '/notifications' => ['label' => 'Notifications', 'place' => 'Échanges', 'icon' => 'fa-bell', 'keywords' => 'cloche, alertes'],
        '/notifications/adresses' => ['label' => 'Qui reçoit les e-mails', 'place' => 'Notifications', 'icon' => 'fa-envelope-open-text', 'keywords' => 'adresse de réception, destinataires, recevoir les messages, e-mail d\'essai, mail'],
        '/visites' => ['label' => 'Visites du site', 'place' => 'Échanges', 'icon' => 'fa-chart-line', 'keywords' => 'statistiques, visiteurs, pays, pages vues, audience, trafic'],
        '/traductions' => ['label' => 'Traductions', 'place' => 'Réglages', 'icon' => 'fa-language', 'keywords' => 'langues, anglais, polonais, italien, allemand, traduire'],
        '/traductions/mots' => ['label' => 'Mots jamais traduits', 'place' => 'Traductions', 'icon' => 'fa-shield-halved', 'keywords' => 'noms propres, marques, lieux, ne pas traduire'],
        '/historique' => ['label' => 'Historique et sauvegarde', 'place' => 'Réglages', 'icon' => 'fa-clock-rotate-left', 'keywords' => 'revenir en arrière, annuler, restaurer, erreur, récupérer'],
        '/historique/sauvegarde' => ['label' => 'Sauvegarde', 'place' => 'Historique et sauvegarde', 'icon' => 'fa-download', 'keywords' => 'télécharger une copie, zip, backup, exporter'],
        '/historique/point' => ['label' => 'Point de restauration', 'place' => 'Historique et sauvegarde', 'icon' => 'fa-bookmark', 'keywords' => 'garder l\'état actuel'],
        '/compte' => ['label' => 'Mon compte', 'place' => 'Réglages', 'icon' => 'fa-user-gear', 'keywords' => 'mon nom, adresse de connexion, identifiant, profil'],
        '/compte/mot-de-passe' => ['label' => 'Mot de passe', 'place' => 'Mon compte', 'icon' => 'fa-key', 'keywords' => 'sécurité, connexion'],
        '/aide' => ['label' => 'Aide', 'place' => 'Réglages', 'icon' => 'fa-circle-question', 'keywords' => 'mode d\'emploi, comment faire, explications, questions'],
        '/s/commun/images/logo' => ['label' => 'Logo du site', 'place' => 'Tout le site · Images', 'icon' => 'fa-star', 'keywords' => 'icône, marque'],
        '/s/accueil/textes/video_url' => ['label' => 'Vidéo de l\'Accueil', 'place' => 'Accueil · Textes', 'icon' => 'fa-circle-play', 'keywords' => 'youtube, film'],
    ];

    /** Mots que l'admin peut taper pour chaque écran du site, en plus de son nom. */
    private const array SECTION_KEYWORDS = [
        'commun' => 'menu, pied de page, footer, en-tête, toutes les pages, bas de page',
        'index' => 'carte, map, page d\'entrée, 3d, île, première page',
        'accueil' => 'page principale, home, musée, stations, galerie',
        'nous' => 'à propos, équipe, association, histoire de l\'équipe',
        'circuits' => 'randonnée, excursions, visites guidées, tours',
        'produits' => 'artisanat, boutique, vente, prix',
        'capitaine' => 'histoire, passot, capitaine',
        'contact' => 'formulaire, écrire, horaires, adresse',
    ];

    /** Les coordonnées : nom du champ à l'écran, icône, mots. */
    private const array SETTINGS = [
        'phone' => ['label' => 'Téléphone', 'icon' => 'fas fa-phone', 'keywords' => 'numéro, portable, whatsapp, appeler'],
        'email' => ['label' => 'Adresse e-mail', 'icon' => 'fas fa-envelope', 'keywords' => 'mail, adresse affichée sur le site'],
        'facebook_url' => ['label' => 'Page Facebook', 'icon' => 'fab fa-facebook-f', 'keywords' => 'réseaux sociaux'],
        'instagram_url' => ['label' => 'Compte Instagram', 'icon' => 'fab fa-instagram', 'keywords' => 'réseaux sociaux, insta'],
    ];

    /** Petits mots ignorés quand il reste d'autres mots. */
    private const array SMALL_WORDS = ['a', 'ai', 'au', 'aux', 'avec', 'c', 'ce', 'ces', 'cet', 'cette', 'comment', 'd', 'dans', 'de', 'des', 'du', 'en', 'est', 'et', 'il', 'j', 'je', 'l', 'la', 'le', 'les', 'ma', 'me', 'mes', 'mon', 'n', 'ne', 'ou', 'par', 'pas', 'pour', 'que', 'quel', 'quelle', 'qui', 's', 'se', 'sur', 'un', 'une', 'veux', 'y'];

    /** Verbes d'action : un résultat peut ne pas les contenir. */
    private const array ACTION_WORDS = ['ajouter', 'changer', 'chercher', 'corriger', 'enlever', 'faire', 'mettre', 'modifier', 'nouveau', 'nouvelle', 'remplacer', 'retirer', 'supprimer', 'trouver', 'voir'];

    /** Les messages les plus récents dans lesquels on cherche (l'écran « Messages » cherche dans tous). */
    private const int MESSAGES_SEARCHED = 500;

    private const int EXCERPT_LENGTH = 110;

    /** Ce qui est cherché, écrit comme les contenus comparés (voir normalize). */
    private readonly string $phrase;

    /** @var list<string> les mots à trouver, tous */
    private readonly array $words;

    /** @var array<string, list<array{label: string, place: string, excerpt: string|null, icon: string, path: string, draft: bool, score: int}>> */
    private array $results = [];

    private function __construct(private readonly string $query)
    {
        $this->phrase = self::normalize($query);

        $words = collect(explode(' ', $this->phrase))->filter(fn (string $word): bool => $word !== '')->unique();
        $useful = $words->diff(self::SMALL_WORDS);
        $precise = $useful->diff(self::ACTION_WORDS);
        $this->words = collect([$precise, $useful, $words])
            ->first(fn (Collection $list): bool => $list->isNotEmpty(), collect())
            ->map(self::singular(...))
            ->values()
            ->all();
    }

    /**
     * Les résultats, le groupe le plus pertinent d'abord. `words` : les mots à mettre en valeur dans les résultats.
     *
     * @return array{words: list<string>, groups: list<array{key: string, label: string, total: int, items: list<array{label: string, place: string, excerpt: string|null, icon: string, path: string, draft: bool}>}>}
     */
    public static function run(string $query): array
    {
        $search = new self($query);

        if (strlen($search->phrase) < 2) {
            return ['words' => [], 'groups' => []];
        }

        $section = $search->pastedPage();

        if ($section !== null) {
            $search->addPage($section);
        } else {
            $search->addEverything();
        }

        return ['words' => $section === null ? $search->words : [], 'groups' => $search->groups()];
    }

    /** Un texte sans accents, majuscules ni ponctuation : « L'Équipe : e-mail » devient « l equipe email ». */
    public static function normalize(string $text): string
    {
        $text = strtolower(Str::ascii(str_replace(["\u{00A0}", "\u{202F}"], ' ', $text)));
        $text = trim(preg_replace('/[^a-z0-9@.\/+_]+/', ' ', $text) ?? '', ' .');

        return preg_replace('/\be mail/', 'email', $text) ?? '';
    }

    /** Un mot sans le « s » du pluriel : « circuits » trouve aussi « circuit ». */
    private static function singular(string $word): string
    {
        return strlen($word) > 3 && str_ends_with($word, 's') ? substr($word, 0, -1) : $word;
    }

    /**
     * @return list<array{key: string, label: string, total: int, items: list<array{label: string, place: string, excerpt: string|null, icon: string, path: string, draft: bool}>}>
     */
    private function groups(): array
    {
        $screens = array_column($this->results['screens'] ?? [], 'path');

        return collect($this->results)
            // Un endroit déjà dans « Écrans et réglages » (le logo, la vidéo) n'est pas montré une seconde fois.
            ->map(fn (array $results, string $key): Collection => collect($results)
                ->reject(fn (array $result): bool => $key !== 'screens' && in_array($result['path'], $screens, true))
                ->sortByDesc('score')
                ->unique('path'))
            ->reject(fn (Collection $results): bool => $results->isEmpty())
            ->map(function (Collection $sorted, string $key): array {
                return [
                    'key' => $key,
                    'label' => self::GROUPS[$key]['label'],
                    // À pertinence proche, l'endroit où aller passe avant un texte qui contient le mot.
                    'best' => $sorted->first()['score'] + ($key === 'screens' ? 15 : 0),
                    'total' => $sorted->count(),
                    'items' => $sorted->take(self::GROUPS[$key]['limit'])->map(fn (array $result): array => array_diff_key($result, ['score' => true]))->values()->all(),
                ];
            })
            ->sortBy([['best', 'desc'], fn (array $a, array $b): int => array_search($a['key'], array_keys(self::GROUPS), true) <=> array_search($b['key'], array_keys(self::GROUPS), true)])
            ->map(fn (array $group): array => array_diff_key($group, ['best' => true]))
            ->values()
            ->all();
    }

    private function add(string $group, int $score, string $label, string $place, string $icon, string $path, ?string $excerpt = null, bool $draft = false): void
    {
        if ($score <= 0) {
            return;
        }

        $this->results[$group][] = [
            'label' => $label,
            'place' => $place,
            'excerpt' => $excerpt,
            'icon' => str_contains($icon, ' ') ? $icon : "fas {$icon}",
            'path' => $path,
            'draft' => $draft,
            'score' => $score,
        ];
    }

    // ---------- Pertinence ----------

    /** Ce que vaut un résultat, de 0 (rien à voir) à 100 (exactement ce nom). */
    private function score(string $label, string $place = '', string $keywords = ''): int
    {
        $label = self::normalize($label);

        if ($label === $this->phrase) {
            return 100;
        }

        $names = array_map(self::normalize(...), explode(',', $keywords));

        return max($this->textScore($label), match (true) {
            in_array(self::singular($this->phrase), array_map(self::singular(...), $names), true) => 78,
            $this->containsPhrase(implode(' , ', $names)) => 60,
            $this->containsWords($label.' '.self::normalize($place).' '.implode(' ', $names)) => 45,
            default => 0,
        });
    }

    /** Ce que vaut un texte déjà normalisé : la recherche entière au début, plus loin, ou ses mots dans un autre ordre. */
    private function textScore(string $normalized): int
    {
        if ($normalized === '') {
            return 0;
        }

        $starts = str_starts_with($normalized, $this->phrase);

        return match (true) {
            $starts && $this->containsPhrase($normalized, whole: true) => 95,
            $this->containsPhrase($normalized, whole: true) => 85,
            $starts => 80,
            $this->containsPhrase($normalized) => 72,
            $this->containsWords($normalized) => 65,
            default => 0,
        };
    }

    /** Toute la recherche, telle quelle, au début d'un mot (`whole` : le dernier mot est entier, au pluriel près). */
    private function containsPhrase(string $normalized, bool $whole = false): bool
    {
        return preg_match('/(?<![a-z0-9])'.preg_quote($this->phrase, '/').($whole ? 's?(?![a-z0-9])' : '').'/', $normalized) === 1;
    }

    /** Tous les mots, dans n'importe quel ordre, chacun au début d'un mot (« phare » ne trouve pas « Atmosphäre »). */
    private function containsWords(string $normalized): bool
    {
        return $this->words !== [] && array_all(
            $this->words,
            fn (string $word): bool => preg_match('/(?<![a-z0-9])'.preg_quote($word, '/').'/', $normalized) === 1,
        );
    }

    /** Un passage du texte autour de ce qui a été trouvé. */
    private function excerpt(string $text): string
    {
        if (mb_strlen($text) <= self::EXCERPT_LENGTH) {
            return $text;
        }

        $words = explode(' ', $text);
        $found = null;

        foreach (array_keys($words) as $index) {
            $following = self::normalize(implode(' ', array_slice($words, $index, 12)));

            if (str_starts_with($following, $this->phrase)) {
                $found = $index;
                break;
            }

            if ($found === null && array_any($this->words, fn (string $word): bool => str_starts_with($following, $word))) {
                $found = $index;
            }
        }

        $start = max(0, ($found ?? 0) - 4);

        return ($start > 0 ? '… ' : '').Str::limit(implode(' ', array_slice($words, $start)), self::EXCERPT_LENGTH, ' …', preserveWords: true);
    }

    // ---------- Une adresse du site collée ----------

    /** L'écran de la page dont l'adresse est cherchée (« /Contact.html », « https://montpassotnosybe.com/ »), ou null. */
    private function pastedPage(): ?string
    {
        $address = trim($this->query);
        $pages = array_column(array_diff_key(ContentSections::SECTIONS, ['commun' => true]), 'page');

        if (preg_match('#(?:^|/)('.implode('|', $pages).')\.html(?:[?\#]\S*)?$#i', $address, $match)) {
            return $this->sectionOfPage($match[1]);
        }

        $host = Str::of($address)->lower()->replaceMatches('#^https?://#', '')->replaceMatches('#[/?\#].*$#', '')->toString();
        $hosts = [parse_url((string) config('app.url'), PHP_URL_HOST), request()->getHttpHost()];
        $isRoot = preg_match('#^(https?://)?[^/\s]+/?([?\#]\S*)?$#i', $address) === 1;

        return $isRoot && in_array(preg_replace('/^www\./', '', $host), array_filter($hosts), true) ? $this->sectionOfPage('index') : null;
    }

    private function sectionOfPage(string $page): ?string
    {
        return array_find_key(
            array_diff_key(ContentSections::SECTIONS, ['commun' => true]),
            fn (array $section): bool => strcasecmp($section['page'], $page) === 0,
        );
    }

    /** Tout ce qui modifie une page : ses textes, ses images, ses listes, puis ce qui est commun à toutes les pages. */
    private function addPage(string $section): void
    {
        foreach ([$section => 100, 'commun' => 50] as $key => $score) {
            $label = ContentSections::SECTIONS[$key]['label'];
            foreach (self::tabs($key) as $id => $tab) {
                $this->add('screens', $score, $tab['label'], $key === 'commun' ? "{$label} (sur toutes les pages)" : $label, $tab['icon'], "/s/{$key}/{$id}");
            }
        }
    }

    // ---------- Où chercher ----------

    private function addEverything(): void
    {
        $this->addScreens();
        $this->addSettings();
        $this->addTexts();
        $this->addLists();
        $this->addImages();
        $this->addMessages();
        $this->addHelp();
    }

    /**
     * Les onglets d'un écran du site (comme components/tabs.js).
     *
     * @return array<string, array{label: string, icon: string, keywords: string}>
     */
    private static function tabs(string $section): array
    {
        $tabs = [];

        if (PageTexts::defaults($section) !== []) {
            $tabs['textes'] = ['label' => 'Textes', 'icon' => 'fa-font', 'keywords' => 'titres, phrases'];
        }
        if (PageImages::defaults($section) !== []) {
            $tabs['images'] = ['label' => 'Images', 'icon' => 'fa-image', 'keywords' => 'photos, fond'];
        }
        foreach (ListTypes::forSection($section) as $type => $list) {
            $tabs[$type] = ['label' => $list['label'], 'icon' => 'fa-list-ul', 'keywords' => $list['description']];
        }
        if ($section === 'commun') {
            $tabs['coordonnees'] = ['label' => 'Coordonnées', 'icon' => 'fa-address-card', 'keywords' => 'téléphone, e-mail, réseaux sociaux'];
        }

        return $tabs;
    }

    private function addScreens(): void
    {
        foreach (self::SCREENS as $path => $screen) {
            $this->add('screens', $this->score($screen['label'], $screen['place'], $screen['keywords']), $screen['label'], $screen['place'], $screen['icon'], $path);
        }

        foreach (ContentSections::SECTIONS as $key => $section) {
            $this->add('screens', $this->score($section['label'], 'Le site', self::SECTION_KEYWORDS[$key]), $section['label'], 'Le site', $section['icon'], "/s/{$key}");

            foreach (self::tabs($key) as $id => $tab) {
                $this->add('screens', $this->score($tab['label'], $section['label'], $tab['keywords']), $tab['label'], $section['label'], $tab['icon'], "/s/{$key}/{$id}");
            }

            foreach (ListTypes::forSection($key) as $type => $list) {
                $label = 'Ajouter '.ListTypes::withArticle($list);
                $this->add('screens', $this->score($label, $section['label'], "nouveau {$list['item']}, nouvelle {$list['item']}"), $label, "{$section['label']} · {$list['label']}", 'fa-plus', "/s/{$key}/{$type}/nouveau");
            }
        }

        foreach (KeptWord::words() as $word) {
            $this->add('screens', $this->textScore(self::normalize($word)) - 20, $word, 'Traductions · Mots jamais traduits', 'fa-shield-halved', '/traductions/mots');
        }
    }

    private function addSettings(): void
    {
        $setting = Setting::current();
        $current = $setting->withDraft();

        foreach (self::SETTINGS as $name => $field) {
            $value = (string) $current->getAttribute($name);
            // Un numéro se tape de plusieurs façons : « +261 32 03 316 56 », « 032 03 316 56 », « 0320331656 ».
            $local = $name === 'phone' ? preg_replace('/^\s*(\+|00)\s?261\s?/', '0', $value) : '';
            $keywords = implode(', ', array_filter([$field['keywords'], $value, $local, preg_replace('/\D/', '', (string) $local)]));

            $this->add('screens', $this->score($field['label'], 'Coordonnées', $keywords), $field['label'], 'Tout le site · Coordonnées', $field['icon'], "/s/commun/coordonnees/{$name}", $value ?: null, isset($setting->draft[$name]));
        }
    }

    private function addTexts(): void
    {
        $rows = PageText::query()->get()->groupBy('page');

        foreach (ContentSections::SECTIONS as $section => $info) {
            $pageRows = $rows->get($section)?->keyBy('key');

            foreach (PageTexts::defaults($section) as $key => $definition) {
                $row = $pageRows?->get($key);
                $current = $row?->withDraft();
                $values = [];
                foreach (PageTexts::isTranslatable($definition) ? PageTexts::LANGUAGES : ['fr'] as $lang) {
                    $values[$lang] = $current ? $current->getAttribute(PageText::column($lang)) : ($definition[$lang] ?? null);
                }

                $place = implode(' · ', array_filter([$info['label'], $definition['group'] ?? null, $definition['label'] ?? null]));
                $match = $this->bestLanguage($values);
                $french = RichText::plain($values['fr']);

                if ($match !== null) {
                    $this->add('texts', $match['score'], $match['excerpt'], $place.$match['language'], 'fa-font', "/s/{$section}/textes/{$key}".($match['lang'] === 'fr' ? '' : ":{$match['lang']}"), draft: $row?->draft !== null);
                } elseif ($french !== '' && $this->containsWords(self::normalize($place))) {
                    // « titre accueil » : le nom de l'endroit, pas les mots du texte.
                    $this->add('texts', 40, Str::limit($french, self::EXCERPT_LENGTH, ' …', preserveWords: true), $place, 'fa-font', "/s/{$section}/textes/{$key}", draft: $row?->draft !== null);
                }
            }
        }
    }

    /**
     * La langue d'un texte où la recherche se trouve le mieux (le français d'abord).
     *
     * @param  array<string, string|null>  $values  langue => texte
     * @return array{lang: string, language: string, score: int, excerpt: string}|null
     */
    private function bestLanguage(array $values): ?array
    {
        $best = null;

        foreach (PageTexts::LANGUAGES as $lang) {
            $plain = RichText::plain($values[$lang] ?? null);
            $score = $this->textScore(self::normalize($plain));
            $score -= $lang !== 'fr' && $score > 0 ? 10 : 0;

            if ($score > ($best['score'] ?? 0)) {
                $best = [
                    'lang' => $lang,
                    'language' => $lang === 'fr' ? '' : ' ('.mb_strtolower(TranslationEntries::LANGUAGES[$lang]).')',
                    'score' => $score,
                    'excerpt' => $this->excerpt($plain),
                ];
            }
        }

        return $best;
    }

    private function addLists(): void
    {
        foreach (ListTypes::all() as $type => $list) {
            $place = ContentSections::SECTIONS[$list['section']]['label'].' · '.$list['label'];

            foreach ($list['model']::query()->ordered()->get()->values() as $index => $item) {
                $current = $item->withDraft();
                $title = $current->getAttribute($list['title']);
                $title = RichText::plain(is_array($title) ? ($title['fr'] ?? '') : (string) $title);
                $name = $title !== '' ? $title : ucfirst($list['item']).' n° '.($index + 1);
                $path = "/s/{$list['section']}/{$type}/{$item->getKey()}";
                $match = $this->bestField($list['fields'], $current);
                $fromName = $this->score($name, $place);

                if ($match === null || $fromName >= $match['score']) {
                    $this->add('lists', $fromName, $name, $place, 'fa-list-ul', $path, draft: $item->hasPendingChanges());
                } else {
                    $this->add('lists', $match['score'], $name, "{$place} · {$match['label']}", 'fa-list-ul', "{$path}:{$match['path']}", $match['excerpt'], $item->hasPendingChanges());
                }
            }
        }
    }

    /**
     * Le champ d'un élément de liste où la recherche se trouve le mieux.
     *
     * @param  list<array<string, mixed>>  $fields
     * @return array{score: int, label: string, path: string, excerpt: string}|null
     */
    private function bestField(array $fields, Model $item): ?array
    {
        $best = null;
        $try = function (array $field, mixed $value, string $path, string $label) use (&$best): void {
            if (! in_array($field['type'], ['text', 'textarea', 'url', 'email', 'translated'], true)) {
                return;
            }

            $match = $this->bestLanguage($field['type'] === 'translated' ? (array) $value : ['fr' => (string) $value]);

            // Un peu moins qu'un nom : « Phare » donne d'abord le circuit « Phare », puis ceux qui en parlent.
            if ($match !== null && $match['score'] - 10 > ($best['score'] ?? 0)) {
                $best = [
                    'score' => $match['score'] - 10,
                    'label' => $label.$match['language'],
                    'path' => $path.($match['lang'] === 'fr' ? '' : ":{$match['lang']}"),
                    'excerpt' => $match['excerpt'],
                ];
            }
        };

        foreach ($fields as $field) {
            $value = $item->getAttribute($field['name']);

            if ($field['type'] !== 'repeater') {
                $try($field, $value, $field['name'], $field['label']);

                continue;
            }

            foreach (array_values((array) $value) as $index => $row) {
                foreach ($field['fields'] as $subfield) {
                    $try($subfield, $row[$subfield['name']] ?? null, "{$field['name']}.{$index}.{$subfield['name']}", "{$field['label']} n° ".($index + 1));
                }
            }
        }

        return $best;
    }

    private function addImages(): void
    {
        $rows = PageImage::query()->get()->groupBy('page');

        foreach (ContentSections::SECTIONS as $section => $info) {
            $pageRows = $rows->get($section)?->keyBy('key');

            foreach (PageImages::defaults($section) as $key => $definition) {
                $row = $pageRows?->get($key);
                $alt = (string) ($row ? $row->withDraft()->alt : $definition['alt']);

                $this->add('images', $this->score($definition['label'], "{$info['label']} {$definition['group']} image photo", str_replace(',', ' ', $alt)), $definition['label'], "{$info['label']} · {$definition['group']}", 'fa-image', "/s/{$section}/images/{$key}", $alt ?: null, $row?->draft !== null);
            }
        }
    }

    private function addMessages(): void
    {
        $messages = ContactMessage::query()
            ->select(['id', 'name', 'email', 'subject', 'message', 'spam_reason', 'created_at'])
            ->latest()
            ->orderByDesc('id')
            ->limit(self::MESSAGES_SEARCHED)
            ->get();

        foreach ($messages as $message) {
            $score = max(
                $this->score($message->name),
                $this->score($message->subject),
                $this->textScore(self::normalize($message->email)),
                $this->textScore(self::normalize($message->message)) - 10,
                $this->containsWords(self::normalize("{$message->name} {$message->email} {$message->subject} {$message->message}")) ? 45 : 0,
            );

            // Un indésirable reste trouvable (« je vous ai écrit »), après les vrais messages.
            $score -= $message->isSpam() && $score > 0 ? 30 : 0;

            $this->add('messages', $score, "{$message->name} : {$message->subject}", $message->email.' · '.$message->created_at->format('d/m/Y').($message->isSpam() ? ' · Indésirables' : ''), 'fa-envelope', "/messages/{$message->id}", $this->excerpt(RichText::plain($message->message)));
        }
    }

    private function addHelp(): void
    {
        $topics = collect(config('admin_help.topics'));
        $scores = $topics->map(fn (array $topic): int => $this->score($topic['title'], '', implode(', ', $topic['keywords'])));

        // Aucun sujet n'en parle dans son titre ou ses mots : ceux dont les étapes en parlent.
        if ($scores->max() === 0) {
            $scores = $topics->map(fn (array $topic): int => $this->containsWords(self::normalize(implode(' ', [$topic['title'], $topic['intro'], ...$topic['steps']]))) ? 35 : 0);
        }

        // Après l'endroit lui-même, quand les deux correspondent aussi bien.
        foreach ($topics as $index => $topic) {
            $this->add('help', $scores[$index] - 15, $topic['title'], '', $topic['icon'], "/aide/{$topic['id']}", $topic['intro']);
        }
    }
}
