<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Admin\ContentSections;
use App\Support\PreviewLinks;
use Illuminate\Http\JsonResponse;

/**
 * Les pages à montrer dans la fenêtre « Aperçu » (voir PreviewLinks).
 */
class PreviewController extends Controller
{
    public function index(): JsonResponse
    {
        $links = PreviewLinks::all();
        $pages = collect(ContentSections::SECTIONS)
            ->reject(fn (array $section, string $key): bool => $key === 'commun')
            ->map(fn (array $section): array => [
                'page' => $section['page'],
                'label' => $section['label'],
                'url' => $links[$section['page']],
            ])
            ->values();

        return response()->json(['minutes' => PreviewLinks::MINUTES, 'pages' => $pages]);
    }
}
