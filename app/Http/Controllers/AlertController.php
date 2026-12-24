<?php

namespace App\Http\Controllers;

use App\Services\Alerts;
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
            'alerts' => $request->user()->notifications()->paginate(25),
            'waiting' => $alerts->waitingFor($request->user()),
            'unread' => $request->user()->unreadNotifications()->count(),
        ]);
    }

    public function feed(Request $request, Alerts $alerts): JsonResponse
    {
        $user = $request->user();
        $waiting = $alerts->waitingFor($user);

        return response()->json([
            'badge' => $alerts->badge($user, $waiting),
            'waiting' => array_map(fn (array $item) => Arr::except($item, 'loans'), $waiting),
            'unread' => $user->unreadNotifications()->count(),
            'alerts' => $user->notifications()->limit(8)->get()->map(fn (DatabaseNotification $alert) => [
                'id' => $alert->id,
                'title' => $alert->data['title'],
                'body' => $alert->data['body'],
                'icon' => $alert->data['icon'],
                'time' => $alert->created_at->locale('en')->diffForHumans(short: true),
                'at' => $alert->created_at->timestamp,
                'read' => $alert->read_at !== null,
                'url' => route('alerts.open', $alert->id),
            ]),
        ]);
    }

    public function open(Request $request, string $id): RedirectResponse
    {
        $alert = $request->user()->notifications()->findOrFail($id);
        $alert->markAsRead();

        return redirect($alert->data['url']);
    }

    public function readAll(Request $request): JsonResponse|RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return $request->expectsJson() ? response()->json(['unread' => 0]) : back();
    }
}
