<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Admin\ContentSections;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\URL;

/**
 * Les liens d'aperçu : chaque page du site avec les brouillons appliqués (voir PageController), valables 30 minutes.
 */
class PreviewController extends Controller
{
    /** Durée de validité d'un lien d'aperçu, en minutes. */
    private const int MINUTES = 30;

    public function index(): JsonResponse
    {
        $pages = collect(ContentSections::SECTIONS)
            ->reject(fn (array $section, string $key): bool => $key === 'commun')
            ->map(fn (array $section): array => [
                'page' => $section['page'],
                'label' => $section['label'],
                'url' => URL::temporarySignedRoute('page', now()->addMinutes(self::MINUTES), ['page' => $section['page'], 'apercu' => 1], absolute: false),
            ])
            ->values();

        return response()->json(['minutes' => self::MINUTES, 'pages' => $pages]);
    }
}
