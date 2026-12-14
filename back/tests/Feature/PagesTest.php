<?php

namespace Tests\Feature;

use App\Http\Controllers\PageController;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Le site doit s'afficher exactement comme le HTML d'origine de front/ : le design ne change pas.
 */
class PagesTest extends TestCase
{
    /**
     * @return array<string, array{0: string}>
     */
    public static function pages(): array
    {
        $pages = [];
        foreach (array_keys(PageController::PAGES) as $page) {
            $pages[$page] = [$page];
        }

        return $pages;
    }

    #[DataProvider('pages')]
    public function test_each_page_is_identical_to_the_original_html(string $page): void
    {
        $original = file_get_contents(base_path('../front/'.PageController::PAGES[$page].'.html'));

        $response = $this->get('/'.$page.'.html');

        $response->assertOk();
        $this->assertSame($original, $response->getContent());
    }

    public function test_the_home_page_shows_the_original_index_html(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $this->assertSame(file_get_contents(base_path('../front/index.html')), $response->getContent());
    }

    public function test_an_unknown_page_returns_404(): void
    {
        $this->get('/Inexistante.html')->assertNotFound();
    }
}
