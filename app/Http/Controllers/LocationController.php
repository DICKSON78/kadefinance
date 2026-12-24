<?php

namespace App\Http\Controllers;

use App\Support\Locations;
use Illuminate\Http\JsonResponse;

/** The districts, wards or streets inside a place. Open to guests, who need them to register. */
class LocationController extends Controller
{
    public function __invoke(string $level, int $parent): JsonResponse
    {
        return response()->json(Locations::options($level, $parent))->header('Cache-Control', 'public, max-age=3600');
    }
}
