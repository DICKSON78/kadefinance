<?php

namespace App\Http\Controllers;

use App\Services\Alerts;
use App\Services\SupportDesk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Arr;
use Illuminate\View\View;

/** The signed-in user's own alerts, behind the bell in the header. */
class AlertController extends Controller
{
    public function index(Request $request, Alerts $alerts): View
    {
        return view('alerts.index', [
            'alerts' => $request->user()->notifications()->where(Alerts::notSupport(...))->listing(),
            'waiting' => $alerts->waitingFor($request->user()),
            'unread' => $request->user()->unreadNotifications()->where(Alerts::notSupport(...))->count(),
        ]);
    }

    public function feed(Request $request, Alerts $alerts, SupportDesk $desk): JsonResponse
    {
        $user = $request->user();
        $waiting = $alerts->waitingFor($user);
        $newest = $user->notifications()->first();

        return response()->json([
            'badge' => $alerts->badge($user, $waiting),
            'waiting' => array_map(fn (array $item) => Arr::except($item, 'loans'), $waiting),
            'unread' => $user->unreadNotifications()->where(Alerts::notSupport(...))->count(),
            'support' => $desk->inHeader($user),
            // It rings for either icon.
            'newest' => $newest ? $this->row($newest) : null,
            'alerts' => $user->notifications()->where(Alerts::notSupport(...))->limit(3)->get()->map($this->row(...)),
        ]);
    }

    /** @return array<string, mixed> */
    private function row(DatabaseNotification $alert): array
    {
        return [
            'id' => $alert->id,
            'title' => $alert->data['title'],
            'body' => $alert->data['body'],
            'icon' => $alert->data['icon'],
            'time' => $alert->created_at->locale('en')->diffForHumans(short: true),
            'at' => $alert->created_at->timestamp,
            'read' => $alert->read_at !== null,
            'url' => route('alerts.open', $alert->id),
        ];
    }

    public function open(Request $request, string $id): RedirectResponse
    {
        $alert = $request->user()->notifications()->findOrFail($id);
        $alert->markAsRead();

        return redirect($alert->data['url']);
    }

    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        $request->user()->unreadNotifications()->where(Alerts::notSupport(...))->update(['read_at' => now()]);

        return $request->expectsJson() ? response()->json(['unread' => 0]) : back();
    }
}
