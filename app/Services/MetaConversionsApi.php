<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\NikahProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

// Server-side counterpart to the client-side dataLayer push already in
// partials/gtm-body.blade.php (session('conversion_event') → GTM → whatever
// Pixel tag is configured in the GTM container itself). That path only ever
// fires from a page load in the member's own browser, right after they took
// the action — it can't reach an event that happens later from somewhere
// else entirely, e.g. an admin confirming a payment days after the member
// left the site, and it's invisible to anyone running an ad blocker. This
// calls Meta's Graph API directly instead, with hashed user data for
// Advanced Matching, same event names Meta's standard-events set expects
// (CompleteRegistration, Purchase, ...) so both paths attribute to the same
// conversion in Ads Manager.
class MetaConversionsApi
{
    private const API_VERSION = 'v21.0';

    // One id per profile for the verification-fee Purchase, so the server
    // event, the browser Pixel (FirePendingMetaPurchase) and the app SDK all
    // send the same event_id and Meta counts the purchase once.
    public static function purchaseEventId(NikahProfile $profile): string
    {
        return 'nikah_fee_' . $profile->id;
    }

    // Keeps the member's own match signals (cookies, IP, browser) from a
    // moment they were actually present — registering or sending the fee —
    // for the Purchase that admin's "confirm payment" sends later on.
    public static function rememberAttribution(?NikahProfile $profile, Request $request, string $source): void
    {
        if (!$profile) {
            return;
        }
        $data = array_filter([
            'source' => $source, // 'web' | 'app'
            'ip' => $request->ip(),
            'ua' => $request->userAgent(),
            'fbp' => $request->cookie('_fbp'),
            'fbc' => $request->cookie('_fbc'),
            'url' => $source === 'web' ? $request->fullUrl() : null,
            'at' => now()->timestamp,
        ]);
        try {
            $profile->forceFill(['meta_attribution' => array_merge((array) $profile->meta_attribution, $data)])->saveQuietly();
        } catch (\Throwable $e) {
            Log::warning('MetaConversionsApi: could not keep attribution — ' . $e->getMessage());
        }
    }

    // The fee was confirmed (admin, customer service, offline record):
    // Purchase, value = fee, PKR. A website member's stored browser signals
    // make it a full "website" event; app members and anyone without a
    // stored browser go as "system_generated", which Meta accepts without a
    // user agent (a "website" event without one is rejected — the reason
    // Purchase showed 0).
    public function sendPurchase(NikahProfile $profile): string
    {
        $attr = (array) $profile->meta_attribution;
        $isWeb = ($attr['source'] ?? null) === 'web' && !empty($attr['ua']);

        return $this->send('Purchase', $profile->user, [
            'value' => (float) $profile->payment_amount,
            'currency' => 'PKR',
            'content_name' => 'nikah_verification_fee',
        ], null, self::purchaseEventId($profile), $isWeb ? 'website' : 'system_generated', $attr);
    }

    /**
     * @param array<string, mixed> $customData e.g. ['value' => 500, 'currency' => 'PKR']
     * @param string|null $eventId SEO Agent backlog #7 (15 Nov 2026): pass the
     *        SAME id to the browser Pixel's eventID option (fbq('track', ...,
     *        {eventID: ...})) for the same user action, so Meta dedupes the
     *        two instead of double-counting a conversion that fired from
     *        both the member's own browser and this server call. Omit it
     *        (e.g. the admin-confirms-payment-days-later Purchase call,
     *        which has no browser counterpart at all) and one is generated
     *        anyway — Meta requires every event to have one, dedup or not.
     * @return string the event_id actually sent, so the caller can pass the
     *         same one to session('conversion_event_data') for the GTM
     *         dataLayer push in partials/gtm-body.blade.php to pick up.
     */
    public function send(string $eventName, ?User $user = null, array $customData = [], ?Request $request = null, ?string $eventId = null, string $actionSource = 'website', array $attribution = []): string
    {
        $eventId ??= (string) Str::uuid();

        $pixelId = setting('meta_pixel_id');
        $accessToken = setting('meta_conversions_api_token');

        // Silently a no-op until admin fills both Settings fields in —
        // every call site treats this the same as any other optional
        // ad-attribution signal, never a hard dependency.
        if (!$pixelId || !$accessToken) {
            return $eventId;
        }

        $userData = [];
        if ($user?->email) {
            $userData['em'] = [$this->hash($user->email)];
        }
        if ($user?->phone) {
            $userData['ph'] = [$this->hash($this->normalizePhone($user->phone))];
        }
        if ($user) {
            $userData['external_id'] = [$this->hash((string) $user->id)];
            $userData['country'] = [$this->hash('pk')];
        }
        // Stored signals (see rememberAttribution()) for an event sent when
        // the member isn't the one making this request.
        if (!$request && $attribution) {
            foreach (['ip' => 'client_ip_address', 'ua' => 'client_user_agent', 'fbp' => 'fbp', 'fbc' => 'fbc'] as $from => $to) {
                if (!empty($attribution[$from])) {
                    $userData[$to] = $attribution[$from];
                }
            }
        }
        if ($request) {
            $userData['client_ip_address'] = $request->ip();
            $userData['client_user_agent'] = $request->userAgent();
            // Meta's own browser-set cookies — present when the visitor
            // arrived with the client-side Pixel already loaded (e.g. via
            // GTM on an earlier page), and the single strongest match
            // signal available short of a login identifier.
            if ($request->cookie('_fbp')) {
                $userData['fbp'] = $request->cookie('_fbp');
            }
            if ($request->cookie('_fbc')) {
                $userData['fbc'] = $request->cookie('_fbc');
            }
        }

        $payload = [
            'data' => [[
                'event_name' => $eventName,
                'event_id' => $eventId,
                'event_time' => now()->timestamp,
                'action_source' => $actionSource,
                'event_source_url' => $request?->fullUrl() ?? ($attribution['url'] ?? url('/')),
                'user_data' => $userData,
                'custom_data' => $customData,
            ]],
            'access_token' => $accessToken,
        ];

        try {
            $response = Http::timeout(5)->asJson()
                ->post("https://graph.facebook.com/" . self::API_VERSION . "/{$pixelId}/events", $payload);

            if ($response->failed()) {
                Log::warning('MetaConversionsApi: ' . $eventName . ' failed — ' . $response->body());
            }
        } catch (\Throwable $e) {
            // Ad attribution must never break the real action it's attached
            // to (a payment confirm, a profile submit) — same reasoning as
            // every notify() call in this codebase being wrapped the same way.
            Log::warning('MetaConversionsApi: ' . $eventName . ' threw — ' . $e->getMessage());
        }

        return $eventId;
    }

    /**
     * Conversions API for CRM (owner, 21 Dec 2026): tells Meta that a
     * Facebook lead-form lead reached a stage in our admin ("Contacted",
     * "Profile Created", "Verified" ...), matched by Meta's own lead id, so
     * the ads can aim at people who go on to make a profile rather than at
     * anyone who fills the form. Sent to the same dataset as the Pixel.
     *
     * @return bool true when Meta accepted the event (the caller then marks
     *              the stage as sent); false when not configured or refused.
     */
    public function sendLeadStage(Lead $lead, string $stage): bool
    {
        $pixelId = setting('meta_pixel_id');
        $accessToken = setting('meta_conversions_api_token');
        $metaLeadId = preg_replace('/\D/', '', (string) $lead->meta_lead_id);

        if (! $pixelId || ! $accessToken || $metaLeadId === '') {
            return false;
        }

        $userData = ['lead_id' => (int) $metaLeadId];
        if ($lead->email) {
            $userData['em'] = [$this->hash($lead->email)];
        }
        if ($phone = $this->pakistanPhone($lead->phone)) {
            $userData['ph'] = [$this->hash($phone)];
        }

        $payload = [
            'data' => [[
                'event_name' => $stage,
                'event_time' => now()->timestamp,
                'action_source' => 'system_generated',
                'user_data' => $userData,
                'custom_data' => [
                    'event_source' => 'crm',
                    'lead_event_source' => 'Sallaamti Admin',
                ],
            ]],
            'access_token' => $accessToken,
        ];

        try {
            $response = Http::timeout(5)->asJson()
                ->post("https://graph.facebook.com/" . self::API_VERSION . "/{$pixelId}/events", $payload);

            if ($response->failed()) {
                Log::warning('MetaConversionsApi: CRM stage ' . $stage . ' for lead ' . $lead->id . ' failed — ' . $response->body());

                return false;
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('MetaConversionsApi: CRM stage ' . $stage . ' for lead ' . $lead->id . ' threw — ' . $e->getMessage());

            return false;
        }
    }

    // 0300-1234567 / +92 300 1234567 / 3001234567 -> 923001234567 (E.164
    // digits, as Meta expects before hashing). Null when too short.
    private function pakistanPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', (string) $phone) ?? '';
        $len = strlen($digits);
        if ($len < 10) {
            return null;
        }

        return match (true) {
            str_starts_with($digits, '92') && $len === 12 => $digits,
            str_starts_with($digits, '03') && $len === 11 => '92'.substr($digits, 1),
            str_starts_with($digits, '3') && $len === 10 => '92'.$digits,
            str_starts_with($digits, '00') => substr($digits, 2), // 0044... abroad
            default => $digits,
        };
    }

    private function hash(string $value): string
    {
        return hash('sha256', strtolower(trim($value)));
    }

    // Matches WhatsappNotifier's own normalizePhone() — Meta expects E.164
    // digits (country code, no '+', no formatting) before hashing, same
    // "known gap for a purely local-format number" caveat applies here too.
    private function normalizePhone(string $phone): string
    {
        return preg_replace('/\D/', '', $phone) ?? $phone;
    }
}
