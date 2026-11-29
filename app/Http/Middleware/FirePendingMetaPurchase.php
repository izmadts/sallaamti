<?php

namespace App\Http\Middleware;

use App\Services\MetaConversionsApi;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Browser half of the verification-fee Purchase (owner, 29 Nov 2026). Admin
// confirms the fee when the member isn't on the site, so the Conversions API
// event goes first; the next time the member opens a page, this hands the
// same event (same event_id, value, PKR) to the dataLayer/Pixel so Meta
// counts one Purchase with full browser matching. Once per profile.
class FirePendingMetaPurchase
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && $request->isMethod('GET') && !$request->expectsJson() && !session()->has('conversion_event')) {
            $profile = $user->nikahProfile;
            if ($profile
                && $profile->payment_conversion_sent_at
                && $profile->payment_conversion_sent_at->gt(now()->subDays(7))
                && !$profile->payment_conversion_browser_at
                && (float) $profile->payment_amount > 0) {
                $profile->forceFill(['payment_conversion_browser_at' => now()])->saveQuietly();
                session()->now('conversion_event', 'Purchase');
                session()->now('conversion_event_data', [
                    'meta_event_id' => MetaConversionsApi::purchaseEventId($profile),
                    'value' => (float) $profile->payment_amount,
                    'currency' => 'PKR',
                    'content_name' => 'nikah_verification_fee',
                ]);
            }
        }

        return $next($request);
    }
}
