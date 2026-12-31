<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Admin\AdminSearch;
use App\Support\Admin\ValidationMessages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * La recherche de l'administration : ?q=... (voir AdminSearch).
 */
class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:200']], ValidationMessages::FRENCH);

        return response()->json(AdminSearch::run((string) ($validated['q'] ?? '')));
    }
}
