<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SiteVisit;
use App\Support\Visits;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Compte une page vue du site public. Rien de personnel n'est gardé : ni adresse IP, ni cookie ; le visiteur n'est qu'une empreinte
 * qui change chaque jour (adresse + navigateur + jour + clé de l'application, puis coupée), donc impossible à suivre d'un jour à
 * l'autre. Le pays vient du fuseau horaire de l'appareil (pas de l'adresse IP). Les robots ne sont pas comptés.
 */
class VisitController extends Controller
{
    private const string BOTS = '/bot|crawl|spider|slurp|facebookexternalhit|preview|lighthouse|headless|monitor|uptime|pingdom|gtmetrix|curl|wget|python|java\/|go-http|okhttp|axios|node-fetch|scrapy|httpclient|libwww|postman/i';

    public function store(Request $request): Response
    {
        $agent = (string) $request->userAgent();
        $page = (string) $request->input('page', '');

        // Un robot ou une page inconnue : rien à compter (et rien à dire au visiteur).
        if (! isset(Visits::PAGES[$page]) || $agent === '' || preg_match(self::BOTS, $agent) === 1) {
            return response()->noContent();
        }

        $day = now(Visits::TIMEZONE)->toDateString();

        SiteVisit::query()->create([
            'visited_on' => $day,
            'page' => $page,
            'visitor' => substr(hash('sha256', $request->ip().'|'.$agent.'|'.$day.'|'.config('app.key')), 0, 16),
            'referrer' => $this->referrer((string) $request->input('referrer', ''), $request->getHost()),
            'device' => $this->device($agent),
            'lang' => $this->language((string) $request->input('lang', '')),
            'country' => Visits::countryOf(mb_substr((string) $request->input('tz', ''), 0, 64)),
        ]);

        // Ménage de temps en temps : on ne garde que 2 ans de visites.
        if (random_int(1, 500) === 1) {
            SiteVisit::query()->where('visited_on', '<', now(Visits::TIMEZONE)->subDays(Visits::KEEP_DAYS)->toDateString())->delete();
        }

        return response()->noContent();
    }

    /** Le nom de domaine du site d'où vient le visiteur ; vide pour un accès direct ou depuis le site lui-même. */
    private function referrer(string $value, string $ownHost): ?string
    {
        $host = strtolower((string) parse_url($value, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?? $host;
        $own = array_map(
            fn (string $name): string => preg_replace('/^www\./', '', strtolower($name)) ?? $name,
            [$ownHost, (string) parse_url((string) config('app.url'), PHP_URL_HOST)],
        );

        if ($host === '') {
            return null;
        }

        foreach (array_filter($own) as $mine) {
            if ($host === $mine || str_ends_with($host, '.'.$mine)) {
                return null;
            }
        }

        return mb_substr($host, 0, 120);
    }

    private function device(string $agent): string
    {
        return match (true) {
            preg_match('/iPad|Tablet|Kindle|Silk/i', $agent) === 1 => 'tablet',
            preg_match('/Mobi|Android|iPhone|iPod|Windows Phone/i', $agent) === 1 => 'mobile',
            default => 'desktop',
        };
    }

    /** « fr-FR » => « fr » ; une langue que le site ne propose pas => « other ». */
    private function language(string $value): string
    {
        $language = strtolower(substr(trim($value), 0, 2));

        return isset(Visits::LANGUAGES[$language]) && $language !== 'other' ? $language : 'other';
    }
}
