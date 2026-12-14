<?php

namespace Tests\Feature;

use App\Models\Partner;
use App\Models\TeamMember;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * L'équipe (page « Nous ») et les partenaires (pied de page) : des listes que l'admin complète, réordonne ou réduit.
 */
class TeamAndPartnersTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_team_member_gets_the_next_card_number_and_its_links(): void
    {
        $member = TeamMember::factory()->create([
            'name' => 'RAKOTO Jean',
            'role' => 'Guide',
            'facebook_url' => 'https://www.facebook.com/rakoto',
            'email' => 'jean@exemple.mg',
        ]);

        $html = $this->get('/Nous.html')->assertOk()->getContent();

        $this->assertStringContainsString(implode("\n", [
            '',
            '            <!-- Membre 11 -->',
            '            <div class="team-card reveal reveal-delay-2" data-cursor>',
            '                <div class="team-photo">',
            '                    <span class="team-num">11</span>',
            '                    <img loading="lazy" src="'.Storage::disk('public')->url($member->photo_path).'" alt="RAKOTO Jean">',
            '                    <div class="team-socials">',
            '                        <a href="https://www.facebook.com/rakoto" aria-label="Facebook"><i class="fab fa-facebook-f"></i></a>',
            '                        <a href="#" aria-label="LinkedIn"><i class="fab fa-linkedin-in"></i></a>',
            '                        <a href="mailto:jean@exemple.mg" aria-label="Email"><i class="fas fa-envelope"></i></a>',
            '                    </div>',
            '                </div>',
            '                <div class="team-info">',
            '                    <h4>RAKOTO Jean</h4>',
            '                    <span class="team-role">Guide</span>',
            '                </div>',
            '            </div>',
            '        </div>',
        ]), $html);
    }

    public function test_the_team_follows_its_order_and_numbers_the_cards_again(): void
    {
        TeamMember::query()->where('name', 'ARISTIDE')->update(['position' => 0]);
        TeamMember::query()->where('name', 'TOMBOLAZA Nestor')->delete();

        $html = $this->get('/Nous.html')->getContent();

        $this->assertMatchesRegularExpression('/<span class="team-num">01<\/span>\s*<img [^>]*alt="ARISTIDE">/', $html);
        $this->assertStringNotContainsString('TOMBOLAZA Nestor', $html);
        $this->assertSame(9, substr_count($html, '<div class="team-card '));
        $this->assertStringNotContainsString('<!-- Membre 10 -->', $html);
    }

    public function test_the_team_is_only_on_its_page(): void
    {
        $this->get('/Accueil.html')->assertDontSee('team-card', false);
    }

    public function test_partners_change_in_the_footer_of_every_page(): void
    {
        $partner = Partner::factory()->create(['name' => 'Office du tourisme']);
        Partner::query()->where('name', 'Logo partenaire 2')->delete();

        foreach (['Accueil', 'Nous', 'Circuits', 'Produits', 'Capitaine', 'Contact'] as $page) {
            $this->get("/{$page}.html")
                ->assertSeeInOrder([
                    '<img loading="lazy" src="Follio/Logo/Commune.jpg" alt="Logo partenaire 1">',
                    '<img loading="lazy" src="Follio/Logo/CLBA.jfif" alt="Logo partenaire 3">',
                    '<img loading="lazy" src="'.Storage::disk('public')->url($partner->logo_path).'" alt="Office du tourisme">',
                ], false)
                ->assertDontSee('ORTNB.png', false);
        }
    }
}
