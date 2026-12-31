<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

/**
 * L'aide de l'administration : les explications de config/admin_help.php.
 */
class HelpController extends Controller
{
    public function __invoke(): JsonResponse
    {
        return response()->json(['topics' => config('admin_help.topics')]);
    }
}
