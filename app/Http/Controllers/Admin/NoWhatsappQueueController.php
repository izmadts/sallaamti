<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\User;
use App\Support\NoWhatsappQueue;
use Illuminate\Http\Request;

// Owner, 30 Dec 2026: Admin > Leads > No WhatsApp queue (App\Support\NoWhatsappQueue).
class NoWhatsappQueueController extends Controller
{
    private function authorize_(): void
    {
        $user = auth()->user();
        abort_unless($user->hasRole('admin') || $user->can('leads.manage'), 403);
    }

    public function index(Request $request)
    {
        $this->authorize_();

        $part = in_array($request->input('part'), ['all', 'closed', 'open'], true) ? $request->input('part') : 'closed';

        $query = NoWhatsappQueue::query($part)->with(['assignedTo:id,name', 'previousAssignee:id,name']);
        \App\Support\LeadSearch::apply($query, $request->input('search'));
        if ($request->filled('city')) {
            $query->where('city', $request->input('city'));
        }
        if ($request->filled('interest')) {
            $query->where('interest', $request->input('interest'));
        }
        if ($request->input('holder') === 'none') {
            $query->whereNull('assigned_to');
        }

        $leads = $query->orderByDesc('status_changed_at')->orderByDesc('id')->paginate(30)->withQueryString();

        $counts = [
            'closed' => NoWhatsappQueue::query('closed')->count(),
            'open' => NoWhatsappQueue::query('open')->count(),
        ];
        $counts['all'] = $counts['closed'] + $counts['open'];

        $cities = NoWhatsappQueue::query($part)->whereNotNull('city')->where('city', '!=', '')
            ->distinct()->orderBy('city')->pluck('city');
        $counselors = NoWhatsappQueue::counselors();

        return view('admin.leads.no-whatsapp', compact('leads', 'part', 'counts', 'cities', 'counselors'));
    }

    public function assign(Request $request)
    {
        $this->authorize_();

        $validated = $request->validate([
            'lead_ids' => ['required', 'array', 'min:1', 'max:' . NoWhatsappQueue::MAX_BATCH],
            'lead_ids.*' => ['integer'],
            'counselor_id' => ['required', 'integer', 'exists:users,id'],
        ], [
            'lead_ids.required' => 'Tick at least one lead first.',
            'lead_ids.max' => 'At most ' . NoWhatsappQueue::MAX_BATCH . ' leads at a time.',
            'counselor_id.required' => 'Pick the CR / NC who will call these leads.',
        ]);

        $counselor = User::findOrFail($validated['counselor_id']);
        $result = NoWhatsappQueue::assign(array_map('intval', $validated['lead_ids']), $counselor);

        if ($result['given'] === 0) {
            return back()->with('error', 'No lead was given. ' . ($result['reason'] ?? ''));
        }

        return back()->with('status', "{$result['given']} lead(s) given to {$counselor->name}. They are on their list as No WhatsApp, with a call due tomorrow."
            . ($result['skipped'] ? " {$result['skipped']} skipped: " . ($result['reason'] ?? '') : ''));
    }
}
