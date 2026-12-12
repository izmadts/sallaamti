<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\UserResource;
use App\Models\User;
use App\Services\FamilyAccounts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Make a profile for my son/daughter" in the member app (see FamilyAccounts).
 *
 * switch() hands the app a token for the child's account. The app keeps the
 * parent's own token on the phone and puts it back to switch back, so there
 * is deliberately no "switch back" endpoint: a child who later logs in on
 * their own must never be able to get a token for the parent's account.
 */
class FamilyController extends Controller
{
    public function __construct(private FamilyAccounts $family) {}

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'can_add' => $this->family->canAddChildren($user),
            'children' => $user->wards()->with('nikahProfile')->orderBy('id')->get()
                ->map(fn (User $child) => $this->family->summary($child))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $child = $this->family->createChild($request->user(), $request->only(['name', 'gender', 'email', 'phone']));

        return response()->json([
            'message' => __('db.Account created for :name.', ['name' => $child->name]),
            'child' => $this->family->summary($child),
        ], 201);
    }

    public function switch(Request $request, User $child): JsonResponse
    {
        abort_unless($this->family->manages($request->user(), $child), 403, __('db.This account is not one of your son/daughter profiles.'));
        abort_unless($child->is_active && ! $child->deactivated_at, 403, __('db.This account has been deactivated. Please contact support.'));

        return response()->json([
            'user' => new UserResource($child),
            'token' => $child->createToken('guardian-switch')->plainTextToken,
        ]);
    }
}
