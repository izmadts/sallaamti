<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Owner, 1 Jan 2027: an app build below the minimum in Admin > Settings gets
 * 426 Upgrade Required on every API call, with the message in Urdu and
 * English together. Old builds without an update screen show the message;
 * new builds open their update screen on a 426.
 *
 * Member app: member_app_min_build. Nikah Counselor app: matchmaker_app_min_build.
 * Both apps share some endpoints (login, me) and older builds send the same
 * Dart User-Agent, so when the app can't be told apart the call goes
 * through. Any error here lets the call through too (fail open).
 */
class RequireMinAppBuild
{
    public function handle(Request $request, Closure $next): Response
    {
        $stop = rescue(fn () => $this->blocked($request), null, false);
        if ($stop) {
            return response()->json([
                'code' => 'update_required',
                'message' => "سلامتی ایپ کا نیا ورژن آ گیا ہے۔ آگے استعمال کرنے کے لیے ایپ اپڈیٹ کریں۔\nPlease update the Sallaamti app to keep using it.",
                'update_url' => $stop['url'],
                'minimum_build_number' => $stop['min'],
            ], 426);
        }

        return $next($request);
    }

    /** null, or ['min' => int, 'url' => ?string]. */
    private function blocked(Request $request): ?array
    {
        $build = (int) $request->header('X-App-Build');
        if ($build <= 0 || $request->is('api/v1/meta/*')) {
            return null;
        }

        $app = $this->whichApp($request);
        if (! $app) {
            return null;
        }

        $min = (int) setting($app === 'matchmaker' ? 'matchmaker_app_min_build' : 'member_app_min_build');
        if ($min <= 0 || $build >= $min) {
            return null;
        }

        return ['min' => $min, 'url' => setting($app === 'matchmaker' ? 'matchmaker_app_android_url' : 'mobile_app_android_url')];
    }

    private function whichApp(Request $request): ?string
    {
        $agent = (string) $request->userAgent();
        if (str_starts_with($agent, 'SallaamtiNikahCounselor/') || $request->is('api/v1/matchmaker/*')) {
            return 'matchmaker';
        }
        if (str_starts_with($agent, 'SallaamtiApp/')) {
            return 'member';
        }

        // Older builds (Dart User-Agent): a signed-in plain member is the member app.
        $user = $request->user('sanctum');
        if ($user && ! $user->hasAnyRole(['matchmaker', 'matchmaker_trainee', 'admin'])) {
            return 'member';
        }

        return null;
    }
}
