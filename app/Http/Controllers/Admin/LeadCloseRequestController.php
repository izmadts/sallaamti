<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LeadCloseRequest;
use App\Models\LeadReopenRequest;
use App\Support\LeadGuard;
use App\Support\LeadReopen;
use Illuminate\Http\Request;

// Owner, 25 Dec 2026: the admin reads why a counselor wants a lead closed
// and approves or rejects it (App\Support\LeadGuard).
class LeadCloseRequestController extends Controller
{
    private function authorize_(): void
    {
        $user = auth()->user();
        abort_unless($user->hasRole('admin') || $user->can('leads.manage'), 403);
    }

    public function index(Request $request)
    {
        $this->authorize_();

        $state = in_array($request->input('state'), ['pending', 'approved', 'rejected', 'cancelled'], true) ? $request->input('state') : 'pending';

        $requests = LeadCloseRequest::with(['lead.assignedTo', 'lead.nikahProfile', 'requester', 'reviewer'])
            ->where('state', $state)
            ->orderByDesc($state === 'pending' ? 'created_at' : 'reviewed_at')
            ->paginate(20)
            ->withQueryString();

        $counts = LeadCloseRequest::selectRaw('state, COUNT(*) as n')->groupBy('state')->pluck('n', 'state');

        // Owner, 27 Dec 2026: a closed lead's client got back in touch with a
        // counselor who did not hold it before (App\Support\LeadReopen).
        $reopenRequests = LeadReopenRequest::with(['lead', 'requester'])->pending()->latest()->get();

        return view('admin.lead-close-requests.index', compact('requests', 'state', 'counts', 'reopenRequests'));
    }

    public function approveReopen(Request $request, LeadReopenRequest $reopenRequest)
    {
        $this->authorize_();
        $validated = $request->validate(['review_note' => ['nullable', 'string', 'max:1000']]);
        LeadReopen::approve($reopenRequest, $validated['review_note'] ?? null);

        return back()->with('status', 'Lead #'.$reopenRequest->lead_id.' is open again and on '.($reopenRequest->requester?->name ?? 'the counselor').'\'s list.');
    }

    public function rejectReopen(Request $request, LeadReopenRequest $reopenRequest)
    {
        $this->authorize_();
        $validated = $request->validate(
            ['review_note' => ['required', 'string', 'min:5', 'max:1000']],
            ['review_note.required' => 'Write a short note: why the lead stays closed.']
        );
        LeadReopen::reject($reopenRequest, $validated['review_note']);

        return back()->with('status', 'Not reopened: lead #'.$reopenRequest->lead_id.' stays closed.');
    }

    public function approve(Request $request, LeadCloseRequest $closeRequest)
    {
        $validated = $request->validate(['review_note' => ['nullable', 'string', 'max:1000']]);
        LeadGuard::approve($closeRequest, $validated['review_note'] ?? null);

        return back()->with('status', __('db.Approved: lead #:id is now :status.', ['id' => $closeRequest->lead_id, 'status' => \App\Models\Lead::statusLabel($closeRequest->to_status)]));
    }

    public function reject(Request $request, LeadCloseRequest $closeRequest)
    {
        $validated = $request->validate(
            ['review_note' => ['required', 'string', 'min:5', 'max:1000']],
            ['review_note.required' => __('db.Write a short note for the counselor: why the lead stays open, what to do next.')]
        );
        LeadGuard::reject($closeRequest, $validated['review_note']);

        return back()->with('status', __('db.Not approved: lead #:id stays open and is back on the call list.', ['id' => $closeRequest->lead_id]));
    }
}
