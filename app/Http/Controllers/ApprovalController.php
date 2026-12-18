<?php

namespace App\Http\Controllers;

use App\Models\ApprovalRequest;

/** Superuser inbox of everything waiting for approval. */
class ApprovalController extends Controller
{
    public function index()
    {
        $requests = ApprovalRequest::with(['approvable', 'requester'])->where('status', 'pending')->latest()->get();
        $recent = ApprovalRequest::with(['approvable', 'requester', 'decider'])->where('status', '!=', 'pending')->latest('decided_at')->limit(20)->get();

        return view('approvals.index', compact('requests', 'recent'));
    }
}
