<?php

namespace App\Http\Middleware;

use App\Support\NcPresence;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Owner, 28 Dec 2026: an Online counselor who uses the app or the web panel
// is working; NcPresence::sweep() switches off the ones with nothing
// happening. Requests the app makes by itself (the activity upload, the
// unread-count poll) do not count as using it.
class TouchNcPresence
{
    private const SILENT_ROUTES = [
        'api.v1.matchmaker.activity.batch',
        'api.v1.matchmaker.notifications.unread-count',
        'api.v1.matchmaker.presence.show',
        'matchmaker.activity.batch',
        'matchmaker.presence.show',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();
        if ($user && ! in_array($request->route()?->getName(), self::SILENT_ROUTES, true)) {
            rescue(fn () => NcPresence::touch($user), null, false);
        }

        return $response;
    }
}
