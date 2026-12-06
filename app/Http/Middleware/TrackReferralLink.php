<?php

namespace App\Http\Middleware;

use App\Services\Referrals;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

// A link with ?ref=CODE (a member's shared post or invite link): remember the
// code for 30 days so a sign-up is linked to that member, and count the open
// for their share stars (levels plan, 5 Dec 2026).
class TrackReferralLink
{
    public function handle(Request $request, Closure $next): Response
    {
        $code = $request->isMethod('GET') ? $request->query('ref') : null;
        $response = $next($request);
        if (! is_string($code) || $code === '' || strlen($code) > 12) {
            return $response;
        }

        try {
            $sharer = Referrals::findByCode($code);
            if ($sharer) {
                $visitor = $request->cookie(Referrals::VISITOR_COOKIE) ?: (string) Str::uuid();
                Referrals::recordOpen($sharer, $visitor, $request->user()?->id);
                $response->headers->setCookie(cookie(Referrals::VISITOR_COOKIE, $visitor, 60 * 24 * 365));
                if (! $request->user()) {
                    $response->headers->setCookie(cookie(Referrals::COOKIE, $sharer->referral_code, 60 * 24 * 30));
                }
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return $response;
    }
}
