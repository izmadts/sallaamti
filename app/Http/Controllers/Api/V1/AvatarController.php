<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

// Deliberately more permissive than the web UserAvatarController (which
// only lets you view your own avatar, or an admin view anyone's) — a
// profile picture isn't sensitive the way a Nikah matrimonial photo is,
// and every mobile screen showing another member's name (Wall post
// authors, comment authors, counselor picker, etc.) needs to be able to
// show their avatar too. Session-auth-only on web meant no Sanctum
// request could authenticate here at all regardless of whose avatar it
// was, which is the more pressing bug this fixes.
class AvatarController extends Controller
{
    public function show(User $user): StreamedResponse
    {
        $path = $user->apiAvatarPath();
        abort_unless($path && Storage::disk('private')->exists($path), 404);

        $response = Storage::disk('private')->response($path);
        // The URL carries ?v=<file hash> (User::apiAvatarUrl), so a new
        // picture gets a new URL and the app can keep this one for a week.
        $response->headers->set('Cache-Control', 'private, max-age=604800');

        return $response;
    }
}
