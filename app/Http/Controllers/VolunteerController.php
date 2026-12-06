<?php

namespace App\Http\Controllers;

use App\Models\VolunteerApplication;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class VolunteerController extends Controller
{
    public function create()
    {
        // Conditions to apply (levels plan): Level 5, the 5 daily prayers
        // challenge, and the required Quran courses. Visitors see the list
        // and a login button.
        $gate = Auth::check() ? \App\Services\VolunteerGate::check(Auth::user(), \App\Services\MemberJourney::lang()) : null;

        return view('volunteer.create', ['gate' => $gate]);
    }

    public function store(Request $request)
    {
        // Honeypot: real visitors never see or fill this field, bots that
        // auto-fill every input do. Pretend success so the bot doesn't
        // learn to skip the field next time.
        if ($request->filled('website')) {
            return back()->with('status', 'Thank you! Your volunteer application has been received.');
        }

        // A visitor must log in first; then every condition must be met.
        if (! Auth::check()) {
            return redirect()->route('login');
        }
        if (! \App\Services\VolunteerGate::check(Auth::user())['ok']) {
            return back()->withErrors(['level' => __('db.The form opens once every condition is complete.')]);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:volunteer_applications,email'],
            'phone' => ['required', 'string', 'max:30', 'unique:volunteer_applications,phone'],
            'city' => ['nullable', 'string', 'max:100'],
            'area_of_interest' => ['nullable', 'string', 'max:100'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        $validated['user_id'] = Auth::id();

        VolunteerApplication::create($validated);

        session()->flash('conversion_event', 'volunteer_registered');

        return back()->with('status', 'Thank you! Your volunteer application has been received.');
    }
}
