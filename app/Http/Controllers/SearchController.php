<?php

namespace App\Http\Controllers;

use App\Services\SiteSearch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Answers the search box at the top while somebody types. */
class SearchController extends Controller
{
    public function __invoke(Request $request, SiteSearch $search): JsonResponse
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100']]);

        return response()->json(['found' => $search->find($request->user(), $data['search'] ?? '')]);
    }
}
