<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * A request sent twice with the same Idempotency-Key is done once and gets the same answer both times.
 * The key is kept in the same transaction as the work: either both stay or neither does.
 */
class ApiOnce
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->header('Idempotency-Key');
        if ($key === '' || strlen($key) > 100) {
            return response()->json(['message' => 'Send an Idempotency-Key header (up to 100 characters), a new one for every new request.'], 400);
        }

        $mine = ['api_token_id' => $request->attributes->get('api_token')->id, 'key' => $key];
        $hash = hash('sha256', $request->method().' '.$request->path().' '.$request->getContent());

        DB::beginTransaction();
        try {
            // A second request waits here until the first one is finished.
            DB::table('api_replies')->insert($mine + ['request_hash' => $hash, 'created_at' => now(), 'updated_at' => now()]);
            $response = $next($request);
            if ($response->getStatusCode() < 400) {
                DB::table('api_replies')->where($mine)->update(['status' => $response->getStatusCode(), 'body' => $response->getContent()]);
                DB::commit();
            } else {
                DB::rollBack();
            }

            return $response;
        } catch (UniqueConstraintViolationException $e) {
            DB::rollBack();
            $first = DB::table('api_replies')->where($mine)->first();
            if (! $first) {
                throw $e;
            }

            return $first->request_hash === $hash
                ? response($first->body, $first->status, ['Content-Type' => 'application/json', 'Idempotent-Replay' => 'true'])
                : response()->json(['message' => 'This Idempotency-Key was used for a different request.'], 422);
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }
    }
}
