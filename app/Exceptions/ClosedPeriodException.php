<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The books are closed for the date of a movement, so nothing may be recorded on it. */
class ClosedPeriodException extends \DomainException
{
    public function render(Request $request): JsonResponse|RedirectResponse
    {
        return $request->expectsJson()
            ? response()->json(['message' => $this->getMessage()], 422)
            : back()->withInput()->withErrors(['general' => $this->getMessage()]);
    }
}
