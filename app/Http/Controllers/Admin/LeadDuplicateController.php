<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Support\LeadDuplicates;
use Illuminate\Http\Request;

// Owner, 29 Dec 2026: duplicate leads from before "one lead per person".
// Each group shares a phone number (last 10 digits) or an email. The admin
// picks the lead to keep and merges the rest into it (LeadDuplicates::merge):
// their timeline, requirements, shortlist, proposals, messages and requests
// move to the kept lead, and the duplicate is closed as "Duplicate of #X".
class LeadDuplicateController extends Controller
{
    public function index()
    {
        $groups = LeadDuplicates::groups();
        $suggested = $groups->map(fn ($g) => LeadDuplicates::suggestedKeeper($g)->id);

        return view('admin.leads.duplicates', compact('groups', 'suggested'));
    }

    public function merge(Request $request)
    {
        $validated = $request->validate([
            'keep_id' => ['required', 'integer', 'exists:leads,id'],
            'lead_ids' => ['required', 'array', 'min:2'],
            'lead_ids.*' => ['integer', 'exists:leads,id'],
        ]);
        if (! in_array((int) $validated['keep_id'], array_map('intval', $validated['lead_ids']), true)) {
            return back()->with('error', __('db.Pick the lead to keep from this group.'));
        }

        $keep = Lead::findOrFail($validated['keep_id']);
        // Still in one group with the kept lead? (another admin may have changed it meanwhile)
        $groupIds = LeadDuplicates::groups()->first(fn ($g) => $g->pluck('id')->contains($keep->id))?->pluck('id')->all() ?? [];
        $merged = [];
        $notes = [];
        foreach (array_unique(array_map('intval', $validated['lead_ids'])) as $id) {
            if ($id === $keep->id) {
                continue;
            }
            $other = Lead::find($id);
            if (! $other || ! in_array($id, $groupIds, true)) {
                continue;
            }
            if ($refusal = LeadDuplicates::merge($keep->fresh(), $other, $request->user())) {
                return back()->with('error', "#{$other->id}: {$refusal}");
            }
            $merged[] = '#' . $id;
            if (LeadDuplicates::$lastNote) {
                $notes[] = LeadDuplicates::$lastNote;
            }
        }

        if (! $merged) {
            return back()->with('error', __('db.Nothing was merged: these leads no longer share a number or email.'));
        }

        $back = back()->with('status', __('db.Merged :ids into lead #:id.', ['ids' => implode(', ', $merged), 'id' => $keep->id]));

        return $notes ? $back->with('warning', implode(' ', $notes)) : $back;
    }
}
