<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\ListCards;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $query = AuditLog::with('user')->latest('id');

        if ($action = $request->input('action')) {
            $query->where('action', $action);
        }
        if ($entity = $request->input('entity_type')) {
            $query->where('entity_type', $entity);
        }
        if ($id = $request->input('entity_id')) {
            $query->where('entity_id', $id);
        }
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('username', 'like', "%{$search}%")
                    ->orWhere('summary', 'like', "%{$search}%")
                    ->orWhere('entity_code', 'like', "%{$search}%");
            });
        }
        if ($from = $request->input('date_from')) {
            $query->whereDate('created_at', '>=', $from);
        }
        if ($to = $request->input('date_to')) {
            $query->whereDate('created_at', '<=', $to);
        }

        return view('admin.audit_trail', ['cards' => app(ListCards::class)->audit(),
            'logs' => $query->listing(search: false),
            'actions' => AuditLog::distinct()->orderBy('action')->pluck('action'),
            'entityTypes' => AuditLog::distinct()->orderBy('entity_type')->pluck('entity_type'),
        ]);
    }

    public function show(AuditLog $log)
    {
        return view('admin.audit_trail_show', ['log' => $log]);
    }
}
