<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserAvatarController extends Controller
{
    // Any logged-in member may see a profile picture (13 Dec 2026), the same
    // rule as the app's Api\V1\AvatarController: web pages show other
    // members' pictures (Wall comments, post authors, counselor picker), and
    // the old owner/admin-only check answered those with 403 on every page
    // view. A profile picture is not the private nikah photo.
    public function show(User $user): StreamedResponse
    {
        abort_unless($user->avatar && Storage::disk('private')->exists($user->avatar), 404);

        $response = Storage::disk('private')->response($user->avatar);
        // The URL carries ?v=<file hash> (User::avatarUrl), so a new picture
        // gets a new URL and the browser can keep this one for a week.
        $response->headers->set('Cache-Control', 'private, max-age=604800');

        return $response;
    }
}
