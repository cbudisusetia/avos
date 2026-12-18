<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function index(Request $request)
    {
        $logs = AuditLog::with('user')
            ->when($request->event, fn ($q, $e) => $q->where('event', $e))
            ->when($request->user_id, fn ($q, $u) => $q->where('user_id', $u))
            ->when($request->type, fn ($q, $t) => $q->where('auditable_type', 'like', "%$t%"))
            ->latest('created_at')->latest('id')->paginate(50)->withQueryString();

        return view('audit.index', compact('logs'));
    }
}
