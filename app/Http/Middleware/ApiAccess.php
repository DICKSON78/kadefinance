<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use App\Support\Tenant;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Lets another system in with a key, as the person who made the key and inside that person's institution. */
class ApiAccess
{
    public function handle(Request $request, Closure $next, string $ability = 'read'): Response
    {
        $token = ApiToken::with('user.institution')->where('token', ApiToken::hash((string) $request->bearerToken()))->first();
        $user = $token?->user;
        // A person moved to another institution leaves the key behind.
        if (! $token?->works() || ! $user?->is_active || ! $user->institution?->is_active || $token->institution_id !== $user->institution_id) {
            return $this->refuse(401, 'The key is missing, wrong or no longer in use.');
        }
        if ($user->institution->currentSubscription()->first()?->isLapsed()) {
            return $this->refuse(403, 'The plan of this institution has ended.');
        }

        Auth::setUser($user);
        Tenant::set($user->institution_id);
        $needs = ApiToken::ABILITIES[$ability]['needs'];
        if (! in_array($ability, $token->permissions ?? [], true) || ($needs && ! $user->can($needs))) {
            return $this->refuse(403, "This key may not do that ({$ability}).");
        }

        if (! $token->last_used_at?->gt(now()->subMinute())) {
            $token->forceFill(['last_used_at' => now()])->saveQuietly();
        }
        $request->attributes->set('api_token', $token);

        return $next($request);
    }

    private function refuse(int $status, string $message): Response
    {
        return response()->json(['message' => $message], $status);
    }
}
