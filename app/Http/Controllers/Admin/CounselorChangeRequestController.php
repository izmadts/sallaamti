<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CounselorChangeRequest;
use App\Support\CounselorSwitch;
use Illuminate\Http\Request;

// Owner, 25 Dec 2026: a member whose lead the office gave to a counselor
// can't move to another counselor without the admin (App\Support\CounselorSwitch).
class CounselorChangeRequestController extends Controller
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

        $requests = CounselorChangeRequest::with(['lead.nikahProfile', 'member', 'fromCounselor', 'toCounselor', 'reviewer'])
            ->where('state', $state)
            ->orderByDesc($state === 'pending' ? 'created_at' : 'reviewed_at')
            ->paginate(20)
            ->withQueryString();

        $counts = CounselorChangeRequest::selectRaw('state, COUNT(*) as n')->groupBy('state')->pluck('n', 'state');

        return view('admin.counselor-change-requests.index', compact('requests', 'state', 'counts'));
    }

    public function approve(Request $request, CounselorChangeRequest $changeRequest)
    {
        $this->authorize_();
        $validated = $request->validate(['review_note' => ['nullable', 'string', 'max:1000']]);
        CounselorSwitch::approve($changeRequest, $validated['review_note'] ?? null);

        return back()->with('status', 'Approved: lead #'.$changeRequest->lead_id.' is now with '.($changeRequest->toCounselor?->name ?? 'nobody (self-service)').'.');
    }

    public function reject(Request $request, CounselorChangeRequest $changeRequest)
    {
        $this->authorize_();
        $validated = $request->validate(
            ['review_note' => ['required', 'string', 'min:5', 'max:1000']],
            ['review_note.required' => 'Write a short note for the member: why the counselor stays.']
        );
        CounselorSwitch::reject($changeRequest, $validated['review_note']);

        return back()->with('status', 'Not approved: lead #'.$changeRequest->lead_id.' stays with '.($changeRequest->fromCounselor?->name ?? 'its counselor').'.');
    }
}
