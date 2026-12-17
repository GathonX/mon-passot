<?php

namespace Tests\Feature;

use App\Models\SiteVisit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\ActsAsAdmin;
use Tests\TestCase;

/**
 * « Visites du site » : chaque page publiée envoie sa visite, sans donnée personnelle, et l'admin voit les chiffres.
 */
class VisitStatsTest extends TestCase
{
    use ActsAsAdmin, RefreshDatabase;

    private const string PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Mobile/15E148 Safari/604.1';

    private const string COMPUTER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/140.0 Safari/537.36';

    public function test_a_page_view_is_counted_without_anything_personal(): void
    {
        $this->visit(['page' => 'Circuits', 'referrer' => 'https://www.google.it/search?q=nosy+be', 'lang' => 'it-IT', 'tz' => 'Europe/Rome'])
            ->assertNoContent();

        $visit = SiteVisit::query()->sole();
        $this->assertSame('Circuits', $visit->page);
        $this->assertSame('google.it', $visit->referrer);
        $this->assertSame('mobile', $visit->device);
        $this->assertSame('it', $visit->lang);
        $this->assertSame('IT', $visit->country);
        $this->assertSame(16, strlen($visit->visitor));
        $this->assertNotContains('ip', Schema::getColumnListing('site_visits'));
        $this->assertStringNotContainsString('127.0.0.1', json_encode($visit->getAttributes()));
    }

    public function test_robots_and_unknown_pages_are_not_counted(): void
    {
        $this->visit(['page' => 'Accueil'], 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')->assertNoContent();
        $this->visit(['page' => 'Accueil'], 'Mozilla/5.0 HeadlessChrome/140.0')->assertNoContent();
        $this->visit(['page' => 'admin'])->assertNoContent();

        $this->assertSame(0, SiteVisit::query()->count());
    }

    public function test_coming_from_another_page_of_the_site_is_not_a_source_and_unknown_details_stay_empty(): void
    {
        $this->visit(['page' => 'Contact', 'referrer' => 'http://localhost/Accueil.html', 'lang' => 'mg-MG', 'tz' => 'Mars/Olympus']);

        $visit = SiteVisit::query()->sole();
        $this->assertNull($visit->referrer);
        $this->assertSame('other', $visit->lang);
        $this->assertNull($visit->country);
    }

    public function test_a_person_counts_once_a_day_and_cannot_be_followed_the_next_day(): void
    {
        $this->travelTo('2026-12-10 09:00:00');
        $this->visit(['page' => 'Accueil']);
        $this->visit(['page' => 'Nous']);
        $this->travelTo('2026-12-11 09:00:00');
        $this->visit(['page' => 'Accueil']);

        $visitors = SiteVisit::query()->orderBy('id')->pluck('visitor');
        $this->assertSame($visitors[0], $visitors[1]);
        $this->assertNotSame($visitors[0], $visitors[2]);
    }

    public function test_published_pages_send_their_visit_but_the_preview_does_not(): void
    {
        $this->signIn();

        $page = $this->get('/Accueil.html')->assertOk()->getContent();
        $this->assertStringContainsString('fetch("/api/visits"', $page);
        $this->assertStringContainsString('page:"Accueil"', $page);
        $this->assertStringContainsString('page:"index"', $this->get('/')->getContent());
        $this->assertStringNotContainsString('/api/visits', $this->preview('Contact'));
    }

    public function test_the_statistics_need_a_session(): void
    {
        $this->getJson('/api/admin/visits')->assertUnauthorized();
    }

    public function test_the_statistics_count_people_pages_sources_and_countries(): void
    {
        $this->travelTo('2026-12-17 10:00:00');
        $this->signIn();
        $this->addVisit('2026-12-17', 'Accueil', 'a', 'google.fr', 'mobile', 'fr', 'FR');
        $this->addVisit('2026-12-17', 'Circuits', 'a', null, 'mobile', 'fr', 'FR');
        $this->addVisit('2026-12-16', 'Accueil', 'b', 'l.facebook.com', 'desktop', 'pl', 'PL');
        $this->addVisit('2026-12-10', 'Circuits', 'c', 'tripadvisor.com', 'desktop', 'it', 'IT');
        $this->addVisit('2026-12-15', 'Nous', 'e', null, 'desktop', 'fr', 'FR');
        $this->addVisit('2026-11-10', 'Accueil', 'd', null, 'desktop', 'fr', 'MG');

        $stats = $this->getJson('/api/admin/visits?days=30')->assertOk();

        $stats->assertJsonPath('visits', 4)
            ->assertJsonPath('views', 5)
            ->assertJsonPath('previous_visits', 1)
            ->assertJsonPath('today', 1)
            ->assertJsonPath('yesterday', 1)
            ->assertJsonPath('since', '2026-11-10')
            ->assertJsonCount(30, 'series')
            ->assertJsonPath('series.29', ['date' => '2026-12-17', 'visits' => 1, 'views' => 2])
            ->assertJsonPath('pages.0', ['label' => 'Accueil', 'views' => 2, 'visits' => 2])
            ->assertJsonPath('countries.0', ['label' => 'France', 'visits' => 2])
            ->assertJsonPath('devices', [['label' => 'Téléphone', 'views' => 2], ['label' => 'Ordinateur', 'views' => 3]])
            ->assertJsonPath('languages.0', ['label' => 'Français', 'views' => 3]);

        $sources = collect($stats->json('sources'))->keyBy('label');
        $this->assertEqualsCanonicalizing(['Google', 'Accès direct', 'Facebook', 'Tripadvisor'], $sources->keys()->all());
        $this->assertSame(1, $sources['Google']['views']);
        $this->assertStringContainsString('Moteur de recherche', $sources['Google']['hint']);
        $this->assertStringContainsString('Site de voyage', $sources['Tripadvisor']['hint']);

        $this->getJson('/api/admin/visits?days=7')->assertJsonPath('visits', 3)->assertJsonCount(7, 'series');
        $this->getJson('/api/admin/visits?days=5')->assertJsonPath('days', 30);
    }

    /**
     * @param  array<string, string>  $data
     */
    private function visit(array $data, string $agent = self::PHONE): TestResponse
    {
        return $this->postJson('/api/visits', $data, ['User-Agent' => $agent]);
    }

    private function addVisit(string $day, string $page, string $visitor, ?string $referrer, string $device, string $lang, ?string $country): void
    {
        SiteVisit::query()->create(['visited_on' => $day, 'page' => $page, 'visitor' => $visitor, 'referrer' => $referrer, 'device' => $device, 'lang' => $lang, 'country' => $country]);
    }
}
