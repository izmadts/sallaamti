<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\UserDeletionBlockedException;
use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\User;
use App\Rules\ValidPhoneNumber;
use App\Services\ImageOptimizer;
use App\Services\UserDeletionService;
use App\Support\PermissionCatalog;
use App\Support\UserFilter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Spatie\Permission\Models\Role;

class UserManagementController extends Controller
{
    public function index(Request $request)
    {
        $query = UserFilter::apply(
            User::with('roles', 'nikahProfile')->withCount(['enrollments', 'counselingBookings'])->latest(),
            $request
        );

        $users = $query->paginate(15)->withQueryString();
        $roles = Role::all();

        return view('admin.users.index', compact('users', 'roles'));
    }

    public function show(User $user)
    {
        $user->load('roles', 'nikahProfile.user');
        $roles = Role::all();
        $allRoles = Role::all();

        // Person 360 (owner, 25 Dec 2026 audit P1): everything about this
        // person on one page. Each part is wrapped so a missing table on an
        // older database can't break the page.
        $phoneTail = substr(preg_replace('/\D+/', '', (string) $user->phone), -10);
        $person = [
            'level' => rescue(fn () => \App\Services\MemberJourney::shownLevel($user), null, false),
            'lead' => rescue(fn () => \App\Models\Lead::with('assignedTo:id,name')
                ->where(function ($q) use ($user, $phoneTail) {
                    if ($user->nikahProfile) {
                        $q->orWhere('nikah_profile_id', $user->nikahProfile->id);
                    }
                    if (strlen($phoneTail) === 10) {
                        $q->orWhere('phone', 'like', '%' . $phoneTail);
                    }
                    if ($user->email) {
                        $q->orWhere('email', $user->email);
                    }
                })->latest()->first(), null, false),
            'enrollments' => rescue(fn () => $user->enrollments()->with('course:id,title,slug,track')->latest()->get(), collect(), false),
            'certificates' => rescue(fn () => $user->certificates()->with('course:id,title')->latest()->get(), collect(), false),
            'donations' => rescue(fn () => $user->donations()->latest()->limit(10)->get(), collect(), false),
            'course_fees' => rescue(fn () => \App\Models\CourseFeePayment::with('course:id,title')->where('user_id', $user->id)->latest()->get(), collect(), false),
            'counseling' => rescue(fn () => $user->counselingBookings()->latest()->limit(5)->get(), collect(), false),
            'questions' => rescue(fn () => \App\Models\Question::where('user_id', $user->id)->latest()->limit(5)->get(), collect(), false),
            'messages_unread' => rescue(fn () => $user->adminMessages()->where('is_read', false)->whereColumn('sender_id', 'user_id')->count(), 0, false),
            'quran_admissions' => rescue(fn () => \App\Models\QuranAdmission::with('course:id,title')->where('user_id', $user->id)->latest()->get(), collect(), false),
        ];

        return view('admin.users.show', compact('user', 'roles', 'allRoles', 'person'));
    }

    // Same fields/rules a member can edit on their own profile (see
    // ProfileUpdateRequest) — admin just edits them on the member's behalf,
    // e.g. fixing a typo'd email that's locking someone out.
    public function updateDetails(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'nullable', 'string', 'lowercase', 'email', 'max:255',
                Rule::unique(User::class)->ignore($user->id),
            ],
            'phone' => [
                'nullable', 'string', 'max:20', new ValidPhoneNumber(),
                Rule::unique(User::class)->ignore($user->id),
            ],
            'gender' => ['nullable', 'in:male,female'],
            'city' => ['nullable', 'string', 'max:100'],
            'avatar' => ['nullable', 'image', 'max:2048'],
            'counselor_bio' => ['nullable', 'string', 'max:500'],
            'teacher_vetting_status' => ['nullable', 'in:pending,approved,rejected'],
            'teacher_vetting_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $emailChanged = $user->email !== ($validated['email'] ?? null);

        if (isset($validated['teacher_vetting_status']) && $validated['teacher_vetting_status'] !== $user->teacher_vetting_status) {
            $validated['teacher_vetted_at'] = now();
        }

        $user->fill($validated);

        if ($request->hasFile('avatar')) {
            $user->avatar = ImageOptimizer::store($request->file('avatar'), 'avatars', 'private', maxDimension: 512);
        }

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $user->save();

        // Same both-directions-if-empty sync ProfileController uses when a
        // member edits their own city.
        if ($user->city && $nikahProfile = $user->nikahProfile) {
            if (!$nikahProfile->city) {
                $nikahProfile->update(['city' => $user->city]);
            }
        }

        return back()->with('status', 'Details updated for ' . $user->name . '.');
    }

    // Doesn't set or reveal a password directly — sends the same reset
    // email a member would trigger themselves from "Forgot your password",
    // so admin never has to know or type someone else's credential.
    public function sendPasswordReset(User $user)
    {
        if (!$user->email) {
            return back()->with('error', "{$user->name} has no email on file to send a reset link to.");
        }

        $status = Password::sendResetLink(['email' => $user->email]);

        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', "Password reset link sent to {$user->email}.")
            : back()->with('error', 'Could not send the reset link: ' . __($status));
    }

    // Super Admin only — directly sets a user's password to a value the
    // admin chooses, rather than sending a reset link/email. Exists for
    // cases the normal flow can't reach (no email on file, a member locked
    // out and unable to receive an OTP) — the Super Admin hands the new
    // password to them directly (call, WhatsApp, in person); nothing here
    // forces a change afterward, they can keep using it or change it
    // themselves anytime. Existing API tokens are revoked, same as a
    // normal self-service password reset, in case the account was the one
    // that needed resetting because it was compromised.
    public function setPassword(Request $request, User $user)
    {
        abort_unless(auth()->user()->hasRole('super_admin'), 403, 'Only a Super Admin can set a password directly.');

        $validated = $request->validate([
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'must_change_password' => true,
            'has_real_password' => true,
        ])->save();

        $user->tokens()->delete();

        return back()->with('status', "Password set for {$user->name}. Share it with them directly — they can use it right away or change it anytime.");
    }

    // A plain admin can manage every other account — including other
    // admins — but not a super_admin's. Only another super_admin (or the
    // account itself, for the self-checks already in each method below)
    // can touch a super_admin's role, active status, or existence.
    private function blockedBySuperAdminProtection(User $target): bool
    {
        return $target->hasRole('super_admin') && !auth()->user()->hasRole('super_admin');
    }

    public function updateRole(Request $request, User $user)
    {
        $request->validate([
            'roles' => ['required', 'array'],
            'roles.*' => ['exists:roles,name'],
        ]);

        if ($this->blockedBySuperAdminProtection($user)) {
            return back()->with('error', 'Only a Super Admin can change another Super Admin\'s roles.');
        }

        // Granting or revoking super_admin itself is likewise restricted to
        // existing super_admins — a plain admin could otherwise just check
        // the box and promote themselves or anyone else.
        $togglingSuperAdmin = $user->hasRole('super_admin') !== in_array('super_admin', $request->roles);
        if ($togglingSuperAdmin && !auth()->user()->hasRole('super_admin')) {
            return back()->with('error', 'Only a Super Admin can grant or revoke the Super Admin role.');
        }

        // Prevent removing your own admin/super_admin role
        if ($user->id === auth()->id()) {
            if (!in_array('admin', $request->roles)) {
                return back()->with('error', 'You cannot remove your own admin role.');
            }
            if ($user->hasRole('super_admin') && !in_array('super_admin', $request->roles)) {
                return back()->with('error', 'You cannot remove your own Super Admin role.');
            }
        }

        $user->syncRoles($request->roles);

        return back()->with('status', 'Roles updated for ' . $user->name);
    }

    public function toggleActive(User $user)
    {
        // Prevent deactivating yourself
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot deactivate your own account.');
        }

        if ($this->blockedBySuperAdminProtection($user)) {
            return back()->with('error', 'Only a Super Admin can deactivate another Super Admin.');
        }

        // update() silently no-ops here — is_active isn't in User::$fillable
        // (an auth-gate flag, not a mass-assignable profile field), so this
        // used to leave both the DB row and this in-memory value totally
        // unchanged: no actual (de)activation, and the status message below
        // read back the untouched (pre-toggle) state, so a deactivation
        // attempt on an active user reported "has been activated." Same gap
        // fixed in MatchmakerApplicationController::deactivateCounselor().
        $user->forceFill(['is_active' => !$user->is_active])->save();

        // Deactivating from this general page used to leave a matchmaker
        // role fully intact — the account couldn't log into the website
        // (EnsureUserIsActive) but kept working on the NC mobile app
        // forever (no API check existed at all; see EnsureUserIsActiveApi
        // and AuthController::tokenResponse() for that fix) and, even on
        // web, a stray certified counselor could still be picked up by
        // anything that only checks hasRole('matchmaker'). Not reinstated
        // automatically on reactivate here — this page doesn't know
        // whether that's appropriate; use the counselor's own
        // "Reactivate Counselor" action for that.
        if (!$user->is_active && $user->hasRole('matchmaker')) {
            $user->removeRole('matchmaker');
        }
        // Same gap as 'matchmaker' above, just never fixed here when
        // matchmaker_trainee was added (15 Nov 2026 trainee-access
        // addendum) — a Training/Assessed/Probation counselor deactivated
        // from this general page kept their (limited) NC app access forever.
        if (!$user->is_active && $user->hasRole('matchmaker_trainee')) {
            $user->removeRole('matchmaker_trainee');
        }

        // Owner (21 Nov 2026): same auto-unassign as
        // Admin\MatchmakerApplicationController::deactivateCounselor() —
        // a counselor deactivated from this general Users page needs their
        // leads freed back into the unassigned pool too, not just the one
        // deactivated via their own application page.
        $unassigned = !$user->is_active ? Lead::unassignAllFor($user->id, 'Unassigned — counselor account was deactivated.') : 0;

        return back()->with('status', $user->name . ' has been ' . ($user->is_active ? 'activated' : 'deactivated') . '.'
            . ($unassigned ? " {$unassigned} lead(s) have been unassigned." : ''));
    }

    public function destroy(User $user, UserDeletionService $deletionService)
    {
        if ($user->id === auth()->id()) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        if ($this->blockedBySuperAdminProtection($user)) {
            return back()->with('error', 'Only a Super Admin can delete another Super Admin.');
        }

        $name = $user->name;

        try {
            $deletionService->delete($user);
        } catch (UserDeletionBlockedException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('admin.users.index')->with('status', "{$name} and all associated data have been permanently deleted.");
    }

    public function roles()
    {
        PermissionCatalog::ensureSeeded();

        $roles = Role::withCount('users')->with('permissions')->get();

        return view('admin.users.roles', [
            'roles' => $roles,
            'resources' => PermissionCatalog::RESOURCES,
            'actions' => PermissionCatalog::ACTIONS,
        ]);
    }

    public function storeRole(Request $request)
    {
        $request->validate([
            'name' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:roles,name'],
        ]);

        Role::create(['name' => Str::lower($request->name)]);

        return back()->with('status', 'Role created.');
    }

    // The 'admin' and 'super_admin' roles are intentionally not editable
    // here — both are a full bypass for every permission check (see
    // AppServiceProvider's Gate::before), so toggling individual
    // permissions for either would look like it does something and
    // actually do nothing.
    public function updatePermissions(Request $request, Role $role)
    {
        abort_if(in_array($role->name, ['admin', 'super_admin']), 422, "This role already has full access — it can't be restricted.");

        $validated = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string', 'in:' . implode(',', PermissionCatalog::all())],
        ]);

        $role->syncPermissions($validated['permissions'] ?? []);

        return back()->with('status', "Permissions updated for {$role->name}.");
    }
}
