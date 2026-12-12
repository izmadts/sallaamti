<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\FamilyAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * "Make a profile for my son/daughter" on the website (see FamilyAccounts).
 *
 * Switching logs the parent into the child's account and remembers the
 * parent's id in the session (set only here, by the server), which is what
 * the "switch back" banner and switchBack() trust.
 */
class FamilyController extends Controller
{
    public const SESSION_KEY = 'family_guardian_id';

    public function __construct(private FamilyAccounts $family) {}

    public function index(): View|RedirectResponse
    {
        $user = Auth::user();

        if (! $this->family->canAddChildren($user)) {
            return redirect()->route('nikah.create')->with('info', __('db.You are using a son/daughter account. Switch back to the parent account to manage profiles.'));
        }

        return view('family.index', [
            'children' => $user->wards()->with('nikahProfile')->orderBy('id')->get(),
            'maxChildren' => FamilyAccounts::MAX_CHILDREN,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $child = $this->family->createChild(Auth::user(), $request->only(['name', 'gender', 'email', 'phone']));

        return redirect()->route('family.index')->with('success', __('db.Account created for :name. Tap "Open" to make their nikah profile.', ['name' => $child->name]));
    }

    public function switch(Request $request, User $child): RedirectResponse
    {
        $guardian = Auth::user();
        abort_unless($this->family->manages($guardian, $child), 403, __('db.This account is not one of your son/daughter profiles.'));
        abort_unless($child->is_active && ! $child->deactivated_at, 403, __('db.This account has been deactivated. Please contact support.'));

        Auth::login($child);
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, $guardian->id);

        return redirect()->route('nikah.create')->with('success', __('db.You are now managing :name\'s account.', ['name' => $child->name]));
    }

    public function switchBack(Request $request): RedirectResponse
    {
        $guardianId = $request->session()->get(self::SESSION_KEY);
        $current = Auth::user();
        $guardian = $guardianId ? User::find($guardianId) : null;

        abort_unless($guardian && $this->family->manages($guardian, $current), 403);

        Auth::login($guardian);
        $request->session()->regenerate();
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('family.index')->with('success', __('db.Welcome back, :name.', ['name' => $guardian->name]));
    }
}
