<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Admin\ContentSections;
use App\Support\Admin\ValidationMessages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Les modifications en attente : les voir, les publier (le site change), ou les annuler.
 */
class DraftController extends Controller
{
    public function index(): JsonResponse
    {
        $sections = ContentSections::summary();

        return response()->json(['total' => array_sum(array_column($sections, 'count')), 'sections' => $sections]);
    }

    /**
     * Publie les modifications d'un écran ({ section: "accueil" }) ou de tous.
     */
    public function publish(Request $request): JsonResponse
    {
        $count = ContentSections::publish($this->section($request));

        return response()->json([
            'count' => $count,
            'message' => $count === 0 ? 'Rien à publier.' : ($count === 1 ? '1 modification publiée : le site est à jour.' : "{$count} modifications publiées : le site est à jour."),
        ]);
    }

    /**
     * Annule les modifications d'un écran ou de toutes.
     */
    public function discard(Request $request): JsonResponse
    {
        $count = ContentSections::discard($this->section($request));

        return response()->json([
            'count' => $count,
            'message' => $count === 0 ? 'Rien à annuler.' : ($count === 1 ? '1 modification annulée.' : "{$count} modifications annulées."),
        ]);
    }

    private function section(Request $request): ?string
    {
        return $request->validate([
            'section' => ['nullable', 'string', Rule::in(array_keys(ContentSections::SECTIONS))],
        ], ValidationMessages::FRENCH)['section'] ?? null;
    }
}
