<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Les circuits de la page « Circuits », remplis avec les 3 circuits d'origine. Leurs textes (5 langues) quittent
     * page_texts et leurs images page_images : un circuit se modifie, s'ajoute ou se supprime d'un seul tenant.
     */
    public function up(): void
    {
        Schema::create('circuits', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 60)->unique();
            $table->string('icon', 60);
            $table->json('title');
            $table->json('subtitle');
            $table->json('description');
            $table->json('points');
            $table->json('slides');
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        $now = now();

        foreach (self::ORIGINAL_CIRCUITS as $index => $circuit) {
            DB::table('circuits')->insert([
                'slug' => $circuit['slug'],
                'icon' => $circuit['icon'],
                'title' => json_encode($circuit['title'], JSON_UNESCAPED_UNICODE),
                'subtitle' => json_encode($circuit['subtitle'], JSON_UNESCAPED_UNICODE),
                'description' => json_encode($circuit['description'], JSON_UNESCAPED_UNICODE),
                'points' => json_encode($circuit['points'], JSON_UNESCAPED_UNICODE),
                'slides' => json_encode($circuit['slides'], JSON_UNESCAPED_UNICODE),
                'position' => $index + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('page_texts')->where('page', 'circuits')->whereIn('key', ['circuit1_title', 'circuit1_sub', 'circuit1_desc', 'circuit1_li1', 'circuit1_li2', 'circuit1_li3', 'circuit1_li4', 'circuit1_li5', 'circuit1_li6', 'circuit1_li7', 'circuit1_cap1', 'circuit1_cap2', 'circuit1_cap3', 'circuit2_title', 'circuit2_sub', 'circuit2_desc', 'circuit2_li1', 'circuit2_li2', 'circuit2_li3', 'circuit2_li4', 'circuit2_li5', 'circuit2_li6', 'circuit2_li7', 'circuit2_li8', 'circuit2_cap1', 'circuit2_cap2', 'circuit2_cap3', 'circuit3_title', 'circuit3_sub', 'circuit3_desc', 'circuit3_li1', 'circuit3_li2', 'circuit3_li3', 'circuit3_li4', 'circuit3_li5', 'circuit3_li6', 'circuit3_li7', 'circuit3_li8', 'circuit3_cap1', 'circuit3_cap2', 'circuit3_cap3'])->delete();
        DB::table('page_images')->where('page', 'circuits')->whereIn('key', ['antsamanavaka_1', 'antsamanavaka_2', 'antsamanavaka_3', 'antsidihy_1', 'antsidihy_2', 'antsidihy_3', 'amparihibe_1', 'amparihibe_2', 'amparihibe_3'])->delete();
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('circuits');
    }

    /** Les circuits du site d'origine, dans l'ordre d'affichage (textes : fr, en, pl, it, de). */
    private const array ORIGINAL_CIRCUITS = [
        [
            'slug' => 'antsamanavaka',
            'icon' => 'fas fa-mountain',
            'title' => [
                'fr' => 'Circuit Antsamanavaka',
                'en' => 'Antsamanavaka Circuit',
                'pl' => 'Trasa Antsamanavaka',
                'it' => 'Circuito Antsamanavaka',
                'de' => 'Antsamanavaka-Rundweg',
            ],
            'subtitle' => [
                'fr' => 'Une aventure à travers les paysages volcaniques et la faune endémique de Nosy Be',
                'en' => 'An adventure through the volcanic landscapes and endemic fauna of Nosy Be',
                'pl' => 'Przygoda przez wulkaniczne krajobrazy i endemiczną faunę Nosy Be',
                'it' => 'Un\'avventura attraverso i paesaggi vulcanici e la fauna endemica di Nosy Be',
                'de' => 'Ein Abenteuer durch die vulkanischen Landschaften und die endemische Fauna von Nosy Be',
            ],
            'description' => [
                'fr' => 'Antsamanavaka est un site d\'une beauté exceptionnelle, offrant une vue panoramique sur l\'île de Nosy Be. C\'est un endroit idéal pour les amoureux de la nature et les photographes, avec ses paysages volcaniques et sa faune endémique. Une randonnée à travers des sentiers boisés vous emmène à des points de vue inégalés.',
                'en' => 'Antsamanavaka is a site of exceptional beauty, offering a panoramic view over the island of Nosy Be. It is an ideal place for nature lovers and photographers, with its volcanic landscapes and endemic fauna. A hike through wooded trails takes you to unmatched viewpoints.',
                'pl' => 'Antsamanavaka to miejsce o wyjątkowej urodzie, oferujące panoramiczny widok na wyspę Nosy Be. To idealne miejsce dla miłośników natury i fotografów, z wulkanicznymi krajobrazami i endemiczną fauną. Wędrówka leśnymi ścieżkami prowadzi do niezrównanych punktów widokowych.',
                'it' => 'Antsamanavaka è un sito di bellezza eccezionale, che offre una vista panoramica sull\'isola di Nosy Be. È un luogo ideale per gli amanti della natura e i fotografi, con i suoi paesaggi vulcanici e la fauna endemica. Un\'escursione attraverso sentieri boscosi ti porta a punti panoramici senza pari.',
                'de' => 'Antsamanavaka ist ein Ort von außergewöhnlicher Schönheit mit einem Panoramablick auf die Insel Nosy Be. Es ist ein idealer Ort für Naturliebhaber und Fotografen mit seinen vulkanischen Landschaften und der endemischen Fauna. Eine Wanderung durch bewaldete Wege führt Sie zu unvergleichlichen Aussichtspunkten.',
            ],
            'points' => [
                [
                    'icon' => 'fas fa-ruler-combined',
                    'text' => [
                        'fr' => 'Distance : 4 km',
                        'en' => 'Distance: 4 km',
                        'pl' => 'Dystans: 4 km',
                        'it' => 'Distanza: 4 km',
                        'de' => 'Entfernung: 4 km',
                    ],
                ],
                [
                    'icon' => 'fas fa-clock',
                    'text' => [
                        'fr' => 'Durée : 2h à 2h30 de visite',
                        'en' => 'Duration: 2h to 2h30 visit',
                        'pl' => 'Czas trwania: 2h do 2h30 zwiedzania',
                        'it' => 'Durata: 2h a 2h30 di visita',
                        'de' => 'Dauer: 2h bis 2h30 Besuch',
                    ],
                ],
                [
                    'icon' => 'fas fa-binoculars',
                    'text' => [
                        'fr' => 'Vue surplombante de l\'ouest de l\'archipel',
                        'en' => 'Overhanging view of the western archipelago',
                        'pl' => 'Widok z góry na zachodni archipelag',
                        'it' => 'Vista dominante sull\'arcipelago occidentale',
                        'de' => 'Überblick über den westlichen Archipel',
                    ],
                ],
                [
                    'icon' => 'fas fa-seedling',
                    'text' => [
                        'fr' => 'Allée des tecks et ses cultures locales',
                        'en' => 'Teak alley and local crops',
                        'pl' => 'Aleja teakowa i lokalne uprawy',
                        'it' => 'Viale di teak e colture locali',
                        'de' => 'Teakallee und lokale Kulturen',
                    ],
                ],
                [
                    'icon' => 'fas fa-dove',
                    'text' => [
                        'fr' => 'Observation de la faune endémique',
                        'en' => 'Observation of endemic fauna',
                        'pl' => 'Obserwacja endemicznej fauny',
                        'it' => 'Osservazione della fauna endemica',
                        'de' => 'Beobachtung der endemischen Fauna',
                    ],
                ],
                [
                    'icon' => 'fas fa-ticket-alt',
                    'text' => [
                        'fr' => 'Guide obligatoire',
                        'en' => 'Guide mandatory',
                        'pl' => 'Przewodnik obowiązkowy',
                        'it' => 'Guida obbligatoria',
                        'de' => 'Führer erforderlich',
                    ],
                ],
                [
                    'icon' => 'fas fa-ticket-alt',
                    'text' => [
                        'fr' => 'Tarif : 40 000 Ar / Pax',
                        'en' => 'Price: 40,000 Ar / Pax',
                        'pl' => 'Cena: 40 000 Ar / osoba',
                        'it' => 'Tariffa: 40.000 Ar / Pax',
                        'de' => 'Preis: 40.000 Ar / Person',
                    ],
                ],
            ],
            'slides' => [
                [
                    'image_path' => null,
                    'original_image' => './Follio/Img/Circuits/Crocodile.jpg',
                    'caption' => [
                        'fr' => 'Vue panoramique depuis Antsamanavaka',
                        'en' => 'Panoramic view from Antsamanavaka',
                        'pl' => 'Panoramiczny widok z Antsamanavaka',
                        'it' => 'Vista panoramica da Antsamanavaka',
                        'de' => 'Panoramablick von Antsamanavaka',
                    ],
                ],
                [
                    'image_path' => null,
                    'original_image' => './Follio/Img/Circuits/Traditionnel.jpg',
                    'caption' => [
                        'fr' => 'Sentier de randonnée à travers la végétation',
                        'en' => 'Hiking trail through the vegetation',
                        'pl' => 'Szlak turystyczny przez roślinność',
                        'it' => 'Sentiero escursionistico attraverso la vegetazione',
                        'de' => 'Wanderweg durch die Vegetation',
                    ],
                ],
                [
                    'image_path' => null,
                    'original_image' => './Follio/Img/Circuits/Vanille.jpg',
                    'caption' => [
                        'fr' => 'Orchidées en fleur le long du parcours',
                        'en' => 'Orchids in bloom along the route',
                        'pl' => 'Kwitnące orchidee na trasie',
                        'it' => 'Orchidee in fiore lungo il percorso',
                        'de' => 'Blühende Orchideen entlang der Strecke',
                    ],
                ],
            ],
        ],
        [
            'slug' => 'antsidihy',
            'icon' => 'fas fa-history',
            'title' => [
                'fr' => 'Circuit Antsidihy',
                'en' => 'Antsidihy Circuit',
                'pl' => 'Trasa Antsidihy',
                'it' => 'Circuito Antsidihy',
                'de' => 'Antsidihy-Rundweg',
            ],
            'subtitle' => [
                'fr' => 'Un voyage dans le temps à travers l\'histoire et la culture de Nosy Be',
                'en' => 'A journey through time through the history and culture of Nosy Be',
                'pl' => 'Podróż w czasie przez historię i kulturę Nosy Be',
                'it' => 'Un viaggio nel tempo attraverso la storia e la cultura di Nosy Be',
                'de' => 'Eine Zeitreise durch die Geschichte und Kultur von Nosy Be',
            ],
            'description' => [
                'fr' => 'Antsidihy est un site historique et culturel riche, où vous pouvez explorer l\'ancienne ville fortifiée, découvrir des vestiges du passé et en apprendre davantage sur l\'histoire de Nosy Be. Les visites guidées vous plongeront dans un voyage dans le temps, tout en vous offrant une vue imprenable sur la mer et les îles voisines.',
                'en' => 'Antsidihy is a rich historical and cultural site, where you can explore the ancient fortified city, discover vestiges of the past and learn more about the history of Nosy Be. Guided tours will immerse you in a journey through time, while offering a breathtaking view of the sea and neighboring islands.',
                'pl' => 'Antsidihy to bogate miejsce historyczne i kulturowe, gdzie można zwiedzić starożytne ufortyfikowane miasto, odkryć ślady przeszłości i dowiedzieć się więcej o historii Nosy Be. Wycieczki z przewodnikiem zanurzą Cię w podróży w czasie, oferując jednocześnie zapierający dech widok na morze i sąsiednie wyspy.',
                'it' => 'Antsidihy è un ricco sito storico e culturale, dove puoi esplorare l\'antica città fortificata, scoprire vestigia del passato e saperne di più sulla storia di Nosy Be. Le visite guidate ti immergeranno in un viaggio nel tempo, offrendo una vista mozzafiato sul mare e sulle isole vicine.',
                'de' => 'Antsidihy ist eine reiche historische und kulturelle Stätte, wo Sie die antike befestigte Stadt erkunden, Überreste der Vergangenheit entdecken und mehr über die Geschichte von Nosy Be erfahren können. Geführte Touren entführen Sie in eine Zeitreise und bieten gleichzeitig einen atemberaubenden Blick auf das Meer und die Nachbarinseln.',
            ],
            'points' => [
                [
                    'icon' => 'fas fa-ruler-combined',
                    'text' => [
                        'fr' => 'Distance : 5 km',
                        'en' => 'Distance: 5 km',
                        'pl' => 'Dystans: 5 km',
                        'it' => 'Distanza: 5 km',
                        'de' => 'Entfernung: 5 km',
                    ],
                ],
                [
                    'icon' => 'fas fa-clock',
                    'text' => [
                        'fr' => 'Durée : 3h à 4h de visite',
                        'en' => 'Duration: 3h to 4h visit',
                        'pl' => 'Czas trwania: 3h do 4h zwiedzania',
                        'it' => 'Durata: 3h a 4h di visita',
                        'de' => 'Dauer: 3h bis 4h Besuch',
                    ],
                ],
                [
                    'icon' => 'fas fa-water',
                    'text' => [
                        'fr' => 'Le lac sacré Antsidihy : paysage, biodiversité et histoire',
                        'en' => 'The sacred lake Antsidihy: landscape, biodiversity and history',
                        'pl' => 'Święte jezioro Antsidihy: krajobraz, bioróżnorodność i historia',
                        'it' => 'Il lago sacro Antsidihy: paesaggio, biodiversità e storia',
                        'de' => 'Der heilige See Antsidihy: Landschaft, Biodiversität und Geschichte',
                    ],
                ],
                [
                    'icon' => 'fas fa-dove',
                    'text' => [
                        'fr' => 'Observation d\'oiseaux',
                        'en' => 'Bird watching',
                        'pl' => 'Obserwacja ptaków',
                        'it' => 'Osservazione degli uccelli',
                        'de' => 'Vogelbeobachtung',
                    ],
                ],
                [
                    'icon' => 'fas fa-waterfall',
                    'text' => [
                        'fr' => 'Passage à la cascade sacrée',
                        'en' => 'Visit to the sacred waterfall',
                        'pl' => 'Wizyta przy świętym wodospadzie',
                        'it' => 'Passaggio alla cascata sacra',
                        'de' => 'Besuch des heiligen Wasserfalls',
                    ],
                ],
                [
                    'icon' => 'fas fa-archway',
                    'text' => [
                        'fr' => 'Passage sur le pont suspendu',
                        'en' => 'Crossing the suspended bridge',
                        'pl' => 'Przejście przez most wiszący',
                        'it' => 'Passaggio sul ponte sospeso',
                        'de' => 'Überquerung der Hängebrücke',
                    ],
                ],
                [
                    'icon' => 'fas fa-ticket-alt',
                    'text' => [
                        'fr' => 'Guide obligatoire',
                        'en' => 'Guide mandatory',
                        'pl' => 'Przewodnik obowiązkowy',
                        'it' => 'Guida obbligatoria',
                        'de' => 'Führer erforderlich',
                    ],
                ],
                [
                    'icon' => 'fas fa-ticket-alt',
                    'text' => [
                        'fr' => 'Tarif : 40 000 Ar / Pax',
                        'en' => 'Price: 40,000 Ar / Pax',
                        'pl' => 'Cena: 40 000 Ar / osoba',
                        'it' => 'Tariffa: 40.000 Ar / Pax',
                        'de' => 'Preis: 40.000 Ar / Person',
                    ],
                ],
            ],
            'slides' => [
                [
                    'image_path' => null,
                    'original_image' => './Follio/Img/Circuits/Vue\\ Antsidihy.jpg',
                    'caption' => [
                        'fr' => 'Le lac sacré d\'Antsidihy',
                        'en' => 'The sacred lake of Antsidihy',
                        'pl' => 'Święte jezioro Antsidihy',
                        'it' => 'Il lago sacro di Antsidihy',
                        'de' => 'Der heilige See von Antsidihy',
                    ],
                ],
                [
                    'image_path' => null,
                    'original_image' => './Follio/Img/Circuits/Pont\\ Atsidihy.jpg',
                    'caption' => [
                        'fr' => 'Vestiges historiques de la région',
                        'en' => 'Historical remains of the region',
                        'pl' => 'Historyczne pozostałości regionu',
                        'it' => 'Vestigia storiche della regione',
                        'de' => 'Historische Überreste der Region',
                    ],
                ],
                [
                    'image_path' => null,
                    'original_image' => './Follio/Img/Circuits/Cascade\\ hero.jpg',
                    'caption' => [
                        'fr' => 'Cascade sacrée d\'Antsidihy',
                        'en' => 'Sacred waterfall of Antsidihy',
                        'pl' => 'Święty wodospad Antsidihy',
                        'it' => 'Cascata sacra di Antsidihy',
                        'de' => 'Heiliger Wasserfall von Antsidihy',
                    ],
                ],
            ],
        ],
        [
            'slug' => 'amparihibe',
            'icon' => 'fas fa-tree',
            'title' => [
                'fr' => 'Circuit Amparihibe',
                'en' => 'Amparihibe Circuit',
                'pl' => 'Trasa Amparihibe',
                'it' => 'Circuito Amparihibe',
                'de' => 'Amparihibe-Rundweg',
            ],
            'subtitle' => [
                'fr' => 'Une immersion dans la nature préservée et la culture Sakalava',
                'en' => 'An immersion in preserved nature and Sakalava culture',
                'pl' => 'Zanurzenie w chronionej przyrodzie i kulturze Sakalava',
                'it' => 'Un\'immersione nella natura preservata e nella cultura Sakalava',
                'de' => 'Ein Eintauchen in die geschützte Natur und die Sakalava-Kultur',
            ],
            'description' => [
                'fr' => 'Amparihibe est un lieu tranquille offrant un cadre unique pour les visiteurs à la recherche de sérénité. En plus de ses paysages splendides, Amparihibe abrite des sites naturels exceptionnels et est parfait pour les randonnées en pleine nature. Vous pouvez y découvrir une végétation luxuriante, tout en vous relaxant dans une atmosphère paisible.',
                'en' => 'Amparihibe is a quiet place offering a unique setting for visitors seeking serenity. In addition to its splendid landscapes, Amparihibe is home to exceptional natural sites and is perfect for nature hikes. You can discover lush vegetation while relaxing in a peaceful atmosphere.',
                'pl' => 'Amparihibe to spokojne miejsce oferujące wyjątkową scenerię dla odwiedzających szukających ciszy. Oprócz wspaniałych krajobrazów Amparihibe kryje wyjątkowe miejsca przyrodnicze i jest idealne na wędrówki. Można tu odkryć bujną roślinność, relaksując się w spokojnej atmosferze.',
                'it' => 'Amparihibe è un luogo tranquillo che offre una cornice unica per i visitatori in cerca di serenità. Oltre ai suoi splendidi paesaggi, Amparihibe ospita siti naturali eccezionali ed è perfetto per escursioni nella natura. Puoi scoprire una vegetazione lussureggiante, rilassandoti in un\'atmosfera pacifica.',
                'de' => 'Amparihibe ist ein ruhiger Ort, der Besuchern auf der Suche nach Gelassenheit eine einzigartige Kulisse bietet. Neben seinen herrlichen Landschaften beherbergt Amparihibe außergewöhnliche Naturstätten und ist ideal für Wanderungen in der Natur. Sie können üppige Vegetation entdecken und sich in friedlicher Atmosphäre entspannen.',
            ],
            'points' => [
                [
                    'icon' => 'fas fa-ruler-combined',
                    'text' => [
                        'fr' => 'Distance : 5 km',
                        'en' => 'Distance: 5 km',
                        'pl' => 'Dystans: 5 km',
                        'it' => 'Distanza: 5 km',
                        'de' => 'Entfernung: 5 km',
                    ],
                ],
                [
                    'icon' => 'fas fa-clock',
                    'text' => [
                        'fr' => 'Durée : 4h à 5h de visite',
                        'en' => 'Duration: 4h to 5h visit',
                        'pl' => 'Czas trwania: 4h do 5h zwiedzania',
                        'it' => 'Durata: 4h a 5h di visita',
                        'de' => 'Dauer: 4h bis 5h Besuch',
                    ],
                ],
                [
                    'icon' => 'fas fa-tree',
                    'text' => [
                        'fr' => 'Allée de teck et ses utilisations locales',
                        'en' => 'Teak alley and its local uses',
                        'pl' => 'Aleja teakowa i jej lokalne zastosowania',
                        'it' => 'Viale di teak e suoi usi locali',
                        'de' => 'Teakallee und ihre lokalen Verwendungen',
                    ],
                ],
                [
                    'icon' => 'fas fa-leaf',
                    'text' => [
                        'fr' => 'Les plantes médicinales de Mont Passot',
                        'en' => 'The medicinal plants of Mount Passot',
                        'pl' => 'Rośliny lecznicze Mont Passot',
                        'it' => 'Le piante medicinali del Monte Passot',
                        'de' => 'Die Heilpflanzen des Mont Passot',
                    ],
                ],
                [
                    'icon' => 'fas fa-water',
                    'text' => [
                        'fr' => 'Le lac sacré : paysage, histoire, geste écologique',
                        'en' => 'The sacred lake: landscape, history, ecological gesture',
                        'pl' => 'Święte jezioro: krajobraz, historia, gest ekologiczny',
                        'it' => 'Il lago sacro: paesaggio, storia, gesto ecologico',
                        'de' => 'Der heilige See: Landschaft, Geschichte, ökologische Geste',
                    ],
                ],
                [
                    'icon' => 'fas fa-home',
                    'text' => [
                        'fr' => 'Découverte des vestiges royaux Sakalava',
                        'en' => 'Discovery of Sakalava royal remains',
                        'pl' => 'Odkrycie królewskich pozostałości Sakalava',
                        'it' => 'Scoperta delle vestigia reali Sakalava',
                        'de' => 'Entdeckung der königlichen Überreste der Sakalava',
                    ],
                ],
                [
                    'icon' => 'fas fa-ticket-alt',
                    'text' => [
                        'fr' => 'Guide obligatoire',
                        'en' => 'Guide mandatory',
                        'pl' => 'Przewodnik obowiązkowy',
                        'it' => 'Guida obbligatoria',
                        'de' => 'Führer erforderlich',
                    ],
                ],
                [
                    'icon' => 'fas fa-ticket-alt',
                    'text' => [
                        'fr' => 'Tarif : 40 000 Ar / Pax',
                        'en' => 'Price: 40,000 Ar / Pax',
                        'pl' => 'Cena: 40 000 Ar / osoba',
                        'it' => 'Tariffa: 40.000 Ar / Pax',
                        'de' => 'Preis: 40.000 Ar / Person',
                    ],
                ],
            ],
            'slides' => [
                [
                    'image_path' => null,
                    'original_image' => './Follio/Img/Circuits/Amparihibe.jpg',
                    'caption' => [
                        'fr' => 'Paysage typique d\'Amparihibe',
                        'en' => 'Typical landscape of Amparihibe',
                        'pl' => 'Typowy krajobraz Amparihibe',
                        'it' => 'Paesaggio tipico di Amparihibe',
                        'de' => 'Typische Landschaft von Amparihibe',
                    ],
                ],
                [
                    'image_path' => null,
                    'original_image' => './Follio/Img/Circuits/Amparihibe\\ espece.jpg',
                    'caption' => [
                        'fr' => 'Forêt de teck dans la région',
                        'en' => 'Teak forest in the region',
                        'pl' => 'Las teakowy w regionie',
                        'it' => 'Foresta di teak nella regione',
                        'de' => 'Teakwald in der Region',
                    ],
                ],
                [
                    'image_path' => null,
                    'original_image' => './Follio/Img/Circuits/Visite.jpg',
                    'caption' => [
                        'fr' => 'Plantes médicinales locales',
                        'en' => 'Local medicinal plants',
                        'pl' => 'Lokalne rośliny lecznicze',
                        'it' => 'Piante medicinali locali',
                        'de' => 'Lokale Heilpflanzen',
                    ],
                ],
            ],
        ],
    ];
};
