<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SiteVisit;
use App\Support\Visits;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Les visites du site public pour l'admin : combien de personnes, quelles pages, d'où elles viennent, de quel pays.
 * Voir Api\VisitController (aucune donnée personnelle n'est gardée). « Visite » = une personne venue un jour donné ;
 * « page vue » = une page ouverte.
 */
class VisitStatsController extends Controller
{
    private const array PERIODS = [7, 30, 90, 365];

    /** Les sites d'où l'on vient, nommés simplement (début du nom de domaine => [nom, genre]). Les plus précis d'abord. */
    private const array SOURCES = [
        'mail.google.' => ['Gmail', 'mail'], 'outlook.' => ['Outlook', 'mail'], 'mail.yahoo.' => ['Yahoo Mail', 'mail'],
        'google.' => ['Google', 'search'], 'bing.' => ['Bing', 'search'], 'duckduckgo.' => ['DuckDuckGo', 'search'], 'yahoo.' => ['Yahoo', 'search'], 'ecosia.' => ['Ecosia', 'search'], 'qwant.' => ['Qwant', 'search'],
        'facebook.' => ['Facebook', 'social'], 'fb.' => ['Facebook', 'social'], 'instagram.' => ['Instagram', 'social'], 'linkedin.' => ['LinkedIn', 'social'], 'lnkd.in' => ['LinkedIn', 'social'],
        'whatsapp.' => ['WhatsApp', 'social'], 'wa.me' => ['WhatsApp', 'social'], 't.co' => ['X (Twitter)', 'social'], 'twitter.' => ['X (Twitter)', 'social'], 'x.com' => ['X (Twitter)', 'social'],
        'youtube.' => ['YouTube', 'social'], 'tiktok.' => ['TikTok', 'social'], 'pinterest.' => ['Pinterest', 'social'],
        'tripadvisor.' => ['Tripadvisor', 'travel'], 'booking.' => ['Booking.com', 'travel'], 'airbnb.' => ['Airbnb', 'travel'], 'getyourguide.' => ['GetYourGuide', 'travel'], 'viator.' => ['Viator', 'travel'],
    ];

    /** Ce que chaque genre de provenance veut dire, en mots simples (affiché sous chaque ligne). */
    private const array HINTS = [
        'direct' => 'La personne a tapé l\'adresse du site, l\'a ouverte depuis ses favoris, ou a cliqué sur un lien reçu dans un message (WhatsApp, SMS) : dans ces cas, on ne peut pas savoir d\'où elle vient.',
        'search' => 'Moteur de recherche : la personne a cherché sur internet, puis a cliqué sur votre site dans les résultats.',
        'social' => 'Réseau social : la personne a cliqué sur un lien vers votre site publié là.',
        'mail' => 'E-mail : la personne a cliqué sur un lien vers votre site reçu dans un e-mail.',
        'travel' => 'Site de voyage : la personne a cliqué sur un lien vers votre site depuis une page de voyage ou d\'avis.',
        'site' => 'Un autre site internet contient un lien vers le vôtre : la personne a cliqué dessus pour arriver chez vous.',
    ];

    private const array DEVICES = ['mobile' => 'Téléphone', 'tablet' => 'Tablette', 'desktop' => 'Ordinateur'];

    public function index(Request $request): JsonResponse
    {
        $days = in_array($request->integer('days', 30), self::PERIODS, true) ? $request->integer('days', 30) : 30;
        $today = CarbonImmutable::now(Visits::TIMEZONE)->startOfDay();
        $from = $today->subDays($days - 1);
        $previousFrom = $from->subDays($days);

        $current = fn (): Builder => SiteVisit::query()->whereBetween('visited_on', [$from->toDateString(), $today->toDateString()]);
        $previous = fn (): Builder => SiteVisit::query()->whereBetween('visited_on', [$previousFrom->toDateString(), $from->subDay()->toDateString()]);

        return response()->json([
            'days' => $days,
            'periods' => self::PERIODS,
            'from' => $from->toDateString(),
            'to' => $today->toDateString(),
            'visits' => $this->visits($current()),
            'previous_visits' => $this->visits($previous()),
            'views' => $current()->count(),
            'previous_views' => $previous()->count(),
            'today' => $this->visits(SiteVisit::query()->where('visited_on', $today->toDateString())),
            'yesterday' => $this->visits(SiteVisit::query()->where('visited_on', $today->subDay()->toDateString())),
            'since' => SiteVisit::query()->min('visited_on'),
            'series' => $this->series($from, $today),
            'pages' => $this->pages($current()),
            'sources' => $this->sources($current()),
            'countries' => $this->countries($current()),
            'devices' => $this->share($current(), 'device', self::DEVICES),
            'languages' => $this->share($current(), 'lang', Visits::LANGUAGES),
        ]);
    }

    /** Nombre de visites : une personne venue un jour compte pour une, même si elle a ouvert dix pages. */
    private function visits(Builder $query): int
    {
        return DB::query()->fromSub($query->select('visited_on', 'visitor')->distinct(), 'v')->count();
    }

    /**
     * Visites et pages vues de chaque jour de la période (les jours sans visite comptent zéro).
     *
     * @return list<array{date: string, visits: int, views: int}>
     */
    private function series(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $rows = SiteVisit::query()
            ->whereBetween('visited_on', [$from->toDateString(), $to->toDateString()])
            ->groupBy('visited_on')
            ->selectRaw('visited_on, count(distinct visitor) as visits, count(*) as views')
            ->get()
            ->keyBy(fn (SiteVisit $row): string => substr((string) $row->visited_on, 0, 10));

        $series = [];
        for ($day = $from; $day <= $to; $day = $day->addDay()) {
            $row = $rows->get($day->toDateString());
            $series[] = ['date' => $day->toDateString(), 'visits' => (int) ($row->visits ?? 0), 'views' => (int) ($row->views ?? 0)];
        }

        return $series;
    }

    /**
     * @return list<array{label: string, views: int, visits: int}>
     */
    private function pages(Builder $query): array
    {
        $visits = DB::query()->fromSub((clone $query)->select('page', 'visited_on', 'visitor')->distinct(), 'v')
            ->groupBy('page')->selectRaw('page, count(*) as visits')->pluck('visits', 'page');

        return $query->groupBy('page')->selectRaw('page, count(*) as views')->orderByDesc('views')->orderBy('page')->get()
            ->map(fn (SiteVisit $row): array => [
                'label' => Visits::PAGES[$row->page] ?? $row->page,
                'views' => (int) $row->views,
                'visits' => (int) ($visits[$row->page] ?? 0),
            ])->all();
    }

    /**
     * D'où viennent les visiteurs, avec ce que cela veut dire.
     *
     * @return list<array{label: string, views: int, hint: string}>
     */
    private function sources(Builder $query): array
    {
        $counts = [];
        $kinds = [];

        foreach ($query->groupBy('referrer')->selectRaw('referrer, count(*) as views')->get() as $row) {
            [$label, $kind] = $row->referrer === null ? ['Accès direct', 'direct'] : $this->sourceName($row->referrer);
            $counts[$label] = ($counts[$label] ?? 0) + (int) $row->views;
            $kinds[$label] = $kind;
        }

        arsort($counts);

        return collect($counts)->take(8)
            ->map(fn (int $views, string $label): array => ['label' => $label, 'views' => $views, 'hint' => self::HINTS[$kinds[$label]]])
            ->values()->all();
    }

    /**
     * Le nom à montrer et le genre de provenance (search, social, mail, travel, site).
     *
     * @return array{0: string, 1: string}
     */
    private function sourceName(string $host): array
    {
        foreach (self::SOURCES as $start => $known) {
            if (str_starts_with($host, $start) || str_contains($host, '.'.$start)) {
                return $known;
            }
        }

        return [$host, 'site'];
    }

    /**
     * Les pays des visiteurs (les 10 premiers), en visites.
     *
     * @return list<array{label: string, visits: int}>
     */
    private function countries(Builder $query): array
    {
        return DB::query()->fromSub($query->select('country', 'visited_on', 'visitor')->distinct(), 'v')
            ->groupBy('country')->selectRaw('country, count(*) as visits')->orderByDesc('visits')->orderBy('country')->limit(10)->get()
            ->map(fn (object $row): array => ['label' => Visits::countryName($row->country), 'visits' => (int) $row->visits])
            ->all();
    }

    /**
     * @param  array<string, string>  $labels
     * @return list<array{label: string, views: int}>
     */
    private function share(Builder $query, string $column, array $labels): array
    {
        $rows = $query->groupBy($column)->selectRaw("{$column} as value, count(*) as views")->pluck('views', 'value');

        return collect($labels)
            ->map(fn (string $label, string $key): array => ['label' => $label, 'views' => (int) ($rows[$key] ?? 0)])
            ->filter(fn (array $row): bool => $row['views'] > 0)
            ->values()->all();
    }
}
