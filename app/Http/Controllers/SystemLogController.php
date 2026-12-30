<?php

namespace App\Http\Controllers;

use App\Models\SystemLog;
use Illuminate\Http\Request;

class SystemLogController extends Controller
{
    public function index(Request $request)
    {
        $query = SystemLog::with('user')->latest('id');

        if ($user = $request->input('user')) {
            $query->where('username', 'like', "%{$user}%");
        }
        if ($activity = $request->input('activity')) {
            $query->where('activity', 'like', "%{$activity}%");
        }
        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }
        if ($from = $request->input('date_from')) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->input('date_to')) {
            $query->whereDate('created_at', '<=', $to);
        }

        return view('admin.system_logs', [
            'logs' => $query->listing(search: false),
            'total' => SystemLog::count(),
            'todayCount' => SystemLog::whereDate('created_at', today())->count(),
            'weekCount' => SystemLog::whereDate('created_at', '>', today()->subDays(7))->count(),
            'usersLog' => SystemLog::distinct()->orderBy('username')->pluck('username'),
        ]);
    }
}
