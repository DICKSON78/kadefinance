<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\Webhooks;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Other systems that work with this one: the keys they use, and the addresses that hear what happens. */
class ConnectionController extends Controller
{
    public function index(): View
    {
        return view('admin.connections', [
            'tokens' => ApiToken::with('user')->where('institution_id', $this->institutionId())->latest('id')->get(),
            'endpoints' => WebhookEndpoint::withCount(['deliveries as waiting' => fn ($query) => $query->where('status', 'Waiting'), 'deliveries as failed' => fn ($query) => $query->where('status', 'Failed')])->latest('id')->get(),
            'deliveries' => WebhookDelivery::with('endpoint')->latest('id')->paginate(20),
        ]);
    }

    public function storeToken(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], 'permissions' => ['required', 'array', 'min:1'], 'permissions.*' => [Rule::in(array_keys(ApiToken::ABILITIES))],
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'after:today'],
        ]);
        $user = $request->user();
        // The key acts as its owner, so the owner must belong here.
        abort_unless($user->institution_id === $this->institutionId(), 403, 'Only staff of the institution can make a key.');
        [$token, $key] = ApiToken::issue($user, $user->institution_id, $data['name'], $data['permissions'], isset($data['expires_on']) ? Carbon::parse($data['expires_on'])->endOfDay() : null);
        AuditLog::record('CREATE', $token, $token->hint, "Made the key {$token->name} for another system");

        return back()->with('success', 'Key made.')->with('new_key', $key);
    }

    public function revokeToken(int $token): RedirectResponse
    {
        $token = ApiToken::where('institution_id', $this->institutionId())->findOrFail($token);
        $token->update(['is_active' => false]);
        AuditLog::record('DELETE', $token, $token->hint, "Stopped the key {$token->name}");

        return back()->with('success', "The key {$token->name} no longer works.");
    }

    public function storeEndpoint(Request $request, Webhooks $webhooks): RedirectResponse
    {
        $this->institutionId();
        $data = $request->validate(['url' => ['required', 'string', 'max:500', 'url:https'], 'events' => ['required', 'array', 'min:1'], 'events.*' => [Rule::in(array_keys(Webhooks::EVENTS))]]);
        if ($webhooks->publicAddress($data['url']) === null) {
            return back()->withInput()->withErrors(['url' => 'This address cannot be reached from the internet.']);
        }
        $secret = 'fdsec_'.Str::random(40);
        $endpoint = WebhookEndpoint::create(['url' => $data['url'], 'events' => array_values($data['events']), 'secret' => $secret, 'created_by' => $request->user()->id]);
        AuditLog::record('CREATE', $endpoint, null, 'Tells '.parse_url($endpoint->url, PHP_URL_HOST).' what happens here');

        return back()->with('success', 'Address added.')->with('new_secret', $secret);
    }

    public function toggleEndpoint(WebhookEndpoint $endpoint): RedirectResponse
    {
        $endpoint->update(['is_active' => ! $endpoint->is_active]);
        AuditLog::record('UPDATE', $endpoint, null, ($endpoint->is_active ? 'Started' : 'Stopped').' telling '.parse_url($endpoint->url, PHP_URL_HOST));

        return back()->with('success', $endpoint->is_active ? 'It is told again.' : 'It is no longer told.');
    }

    public function destroyEndpoint(WebhookEndpoint $endpoint): RedirectResponse
    {
        AuditLog::record('DELETE', $endpoint, null, 'Removed the address '.parse_url($endpoint->url, PHP_URL_HOST));
        $endpoint->delete();

        return back()->with('success', 'Address removed.');
    }

    /** Try a message again, now. */
    public function resend(WebhookDelivery $delivery, Webhooks $webhooks): RedirectResponse
    {
        return $webhooks->deliver($delivery) ? back()->with('success', 'It arrived.') : back()->withErrors(['general' => $delivery->refresh()->problem]);
    }

    private function institutionId(): int
    {
        return Tenant::currentId() ?? abort(404);
    }
}
