<?php

namespace App\Http\Middleware;

use App\Services\SaveOnce;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SaveFormOnce
{
    public function __construct(private readonly SaveOnce $forms) {}

    public function handle(Request $request, Closure $next): Response
    {
        $form = $request->isMethodSafe() ? null : $request->input(SaveOnce::FIELD);
        $user = $request->user();
        if (! is_string($form) || $form === '' || ! $user) {
            return $next($request);
        }
        if (! $this->forms->take($form, $user->id)) {
            return back()->with('info', 'This form was already sent, so it was not saved a second time.');
        }

        $response = $next($request);
        $new = $request->session()->get('_flash.new', []);
        if ($response->getStatusCode() >= 400 || array_intersect(['errors', 'error'], $new) !== []) {
            $this->forms->release($form, $user->id);
        }

        return $response;
    }
}
