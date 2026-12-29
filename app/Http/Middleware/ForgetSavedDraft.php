<?php

namespace App\Http\Middleware;

use App\Models\FormDraft;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Once the form itself is saved, the draft it was written in is not needed any more. */
class ForgetSavedDraft
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $draft = $request->isMethod('POST') && ! $request->routeIs('drafts.*') ? $request->input('_draft') : null;
        if (! is_numeric($draft) || ! $request->user() || ! $response->isRedirection()) {
            return $response;
        }
        if (array_intersect(['errors', 'error'], $request->session()->get('_flash.new', [])) === []) {
            FormDraft::mine()->whereKey((int) $draft)->delete();
        }

        return $response;
    }
}
