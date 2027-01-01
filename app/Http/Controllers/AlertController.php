<?php

namespace App\Http\Controllers;

use App\Services\Alerts;
use App\Services\OpenedJobs;
use App\Services\SupportChat;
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
            'unread' => $alerts->badge($request->user(), $alerts->waitingFor($request->user())),
        ]);
    }

    public function feed(Request $request, Alerts $alerts, SupportDesk $desk, OpenedJobs $jobs, SupportChat $chat): JsonResponse
    {
        $user = $request->user();
        if ($request->boolean('here') && $user->isSuperAdmin()) {
            $chat->here();
        }
        $waiting = $alerts->waitingFor($user);
        // Sent once when a page opens, not by the rounds that follow.
        $page = $request->string('at')->limit(500, '')->value();
        if ($page !== '') {
            $jobs->visited($user, $page, $waiting);
            $jobs->forgetDone($user, $waiting);
        }
        $alerts->readWhatIsDone($user, $waiting);
        $newest = $user->notifications()->first();

        return response()->json([
            'badge' => $alerts->badge($user, $waiting),
            'waiting' => array_map(fn (array $item) => Arr::except($item, ['loans', 'rings']), $waiting),
            'unread' => $alerts->badge($user, $waiting),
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

    /** The jobs stay on the list until they are done; only the number goes. */
    public function readAll(Request $request, Alerts $alerts, OpenedJobs $jobs): JsonResponse|RedirectResponse
    {
        $jobs->remember($request->user(), $alerts->waitingFor($request->user()));
        $request->user()->unreadNotifications()->where(Alerts::notSupport(...))->update(['read_at' => now()]);

        return $request->expectsJson() ? response()->json(['unread' => 0]) : back();
    }
}
