<?php

namespace App\Http\Controllers;

use App\Models\NotificationLog;
use Illuminate\Http\Request;

class NotificationLogController extends Controller
{
    public function index(Request $request)
    {
        $query = NotificationLog::query();

        if ($ch = $request->input('channel')) {
            $query->where('channel', $ch);
        }

        if (in_array($request->input('delivery'), ['Waiting', 'Delivered', 'Lost'], true)) {
            $query->where('delivery', $request->input('delivery'));
        }

        if ($request->filled('q')) {
            $query->where(function ($q) use ($request) {
                $q->where('recipient', 'like', '%'.$request->input('q').'%')
                    ->orWhere('subject', 'like', '%'.$request->input('q').'%');
            });
        }

        $logs = $query->latest()->listing(search: false);

        return view('notifications.index', compact('logs'));
    }
}
