<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\NikahProfile;
use App\Models\Setting;
use App\Models\User;
use App\Services\ImageOptimizer;
use App\Support\HtmlSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class SettingsController extends Controller
{
    public function index()
    {
        $settings = Setting::allKeyed();
        $demoNikahProfileCount = NikahProfile::where('is_demo', true)->count();

        return view('admin.settings.index', compact('settings', 'demoNikahProfileCount'));
    }

    public function generateDemoNikahProfiles(Request $request)
    {
        $request->validate(['demo_count' => ['required', 'integer', 'min:1', 'max:50']]);

        \Illuminate\Support\Facades\Artisan::call('nikah:demo-profiles', ['count' => $request->demo_count]);

        return back()->with('status', "{$request->demo_count} demo Nikah profile(s) generated.");
    }

    public function removeDemoNikahProfiles()
    {
        // Same cascade-delete approach as the nikah:demo-profiles-remove
        // Artisan command — deleting the placeholder users cascades to their
        // nikah_profiles row and everything hanging off it.
        $userIds = NikahProfile::where('is_demo', true)->pluck('user_id');
        User::whereIn('id', $userIds)->delete();

        return back()->with('status', "{$userIds->count()} demo Nikah profile(s) removed.");
    }

    public function update(Request $request)
    {
        $request->validate([
            'site_name'             => ['required', 'string', 'max:100'],
            'site_tagline'          => ['nullable', 'string', 'max:255'],
            'site_email'            => ['nullable', 'email'],
            'site_phone'            => ['nullable', 'string', 'max:30'],
            'site_landline'         => ['nullable', 'string', 'max:30'],
            'site_address'          => ['nullable', 'string', 'max:255'],
            'about_heading'    => ['nullable', 'string', 'max:255'],
            'about_text'       => ['nullable', 'string'],
            'vision_text'      => ['nullable', 'string'],
            'mission_text'     => ['nullable', 'string'],
            'donate_goal_text' => ['nullable', 'string', 'max:50'],

            //Payment settings
            'jazzcash_number'        => ['nullable', 'string', 'max:30'],
            'jazzcash_account_title' => ['nullable', 'string', 'max:100'],
            'easypaisa_number'       => ['nullable', 'string', 'max:30'],
            'bank_account_title'     => ['nullable', 'string', 'max:100'],
            'bank_account_number'    => ['nullable', 'string', 'max:50'],
            'bank_account_iban'      => ['nullable', 'string', 'max:50'],
            'bank_name'              => ['nullable', 'string', 'max:100'],
            'nikah_verification_fee' => ['required', 'numeric', 'min:0'],
            'nikah_payment_required' => ['nullable', 'boolean'],
            'nikah_discount_marital_statuses' => ['nullable', 'array'],
            'nikah_discount_marital_statuses.*' => [\App\Support\NikahOptions::maritalStatusRule()],
            'nikah_discount_genders' => ['nullable', 'array'],
            'nikah_discount_genders.*' => ['in:male,female'],
            'nikah_discount_cities' => ['nullable', 'string', 'max:500'],
            'nikah_discount_percent' => ['nullable', 'integer', 'min:0', 'max:100'],
            'social_facebook'       => ['nullable', 'url'],
            'social_youtube'        => ['nullable', 'url'],
            'social_whatsapp'       => ['nullable', 'string', 'max:30'],
            'social_instagram'      => ['nullable', 'url'],
            'social_tiktok'         => ['nullable', 'url'],
            'challenge_whatsapp_group' => ['nullable', 'url', 'max:500'],
            'maintenance_mode'      => ['nullable', 'boolean'],
            'mobile_app_promo_enabled' => ['nullable', 'boolean'],
            'mobile_app_android_url'   => ['nullable', 'url', 'max:500'],
            'mobile_app_ios_url'       => ['nullable', 'url', 'max:500'],
            // Force-update gate — Api\V1\MetaController::appVersion() reads
            // these. Raising the number past a build's own version makes
            // every copy of the app below it show a non-dismissible "please
            // update" screen on next launch, logged in or not.
            'member_app_min_build'      => ['nullable', 'integer', 'min:1'],
            'matchmaker_app_min_build'  => ['nullable', 'integer', 'min:1'],
            // Owner, 1 Jan 2027: "what's new" lines on the update screen, and the daily interest limit.
            'member_app_update_notes_ur' => ['nullable', 'string', 'max:1000'],
            'member_app_update_notes_en' => ['nullable', 'string', 'max:1000'],
            'nikah_interest_daily_limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'nc_min_withdraw' => ['nullable', 'integer', 'min:100', 'max:1000000'],
            'matchmaker_app_android_url' => ['nullable', 'url', 'max:500'],
            'recaptcha_site_key'       => ['nullable', 'string', 'max:255'],
            'recaptcha_secret_key'     => ['nullable', 'string', 'max:255'],
            'gtm_id'                   => ['nullable', 'string', 'max:20'],
            'meta_domain_verification' => ['nullable', 'string', 'max:100'],
            // Server-side Meta Conversions API — separate from the GTM-based
            // client-side dataLayer push already in partials/gtm-body.blade.php
            // (that one needs a Meta Pixel tag configured inside the GTM
            // container itself to actually reach Meta). This pair lets
            // MetaConversionsApi send events directly from the backend,
            // which ad blockers can't stop and which can fire from actions
            // that never render a page in the member's own browser at all —
            // e.g. admin confirming a payment.
            'meta_pixel_id'              => ['nullable', 'string', 'max:30'],
            'meta_conversions_api_token' => ['nullable', 'string', 'max:500'],
            'seo_home_title'       => ['nullable', 'string', 'max:60'],
            'seo_home_description' => ['nullable', 'string', 'max:160'],
            'seo_keywords'         => ['nullable', 'string', 'max:500'],
            'seo_og_image'         => ['nullable', 'image', 'max:2048'],
            'google_verification'  => ['nullable', 'string', 'max:255'],

            'google_client_id'       => ['nullable', 'string', 'max:255'],
            'google_client_secret'   => ['nullable', 'string', 'max:255'],
            'google_login_enabled'   => ['nullable', 'boolean'],
            // The mobile apps' own Web-application OAuth client ID(s) —
            // separate from google_client_id above (the website's), since
            // Google Sign-In on Android needs its ID token's `aud` claim
            // checked against this, not the web login client. Comma-
            // separate if the counselor app ever gets its own.
            'google_mobile_client_ids' => ['nullable', 'string', 'max:1000'],
            'facebook_client_id'     => ['nullable', 'string', 'max:255'],
            'facebook_client_secret' => ['nullable', 'string', 'max:255'],
            'facebook_login_enabled' => ['nullable', 'boolean'],
            // Deliberately separate from tiktok_client_id/secret, which
            // belong to the posting-integration TikTok app configured under
            // Admin > Integrations — a different TikTok Developer app, same
            // split as facebook_client_id (login) vs facebook_posting_client_id.
            'tiktok_login_client_id'     => ['nullable', 'string', 'max:255'],
            'tiktok_login_client_secret' => ['nullable', 'string', 'max:255'],
            'tiktok_login_enabled'       => ['nullable', 'boolean'],
        ]);

        // Save each setting
        $groups = [
            'site_name'              => 'general',
            'site_tagline'           => 'general',
            'site_email'             => 'general',
            'site_phone'             => 'general',
            'site_landline'          => 'general',
            'site_address'           => 'general',
            'maintenance_mode'       => 'general',
            'mobile_app_promo_enabled' => 'general',
            'mobile_app_android_url'   => 'general',
            'mobile_app_ios_url'       => 'general',
            'member_app_min_build'      => 'general',
            'matchmaker_app_min_build'  => 'general',
            'nikah_interest_daily_limit' => 'payment',
            'nc_min_withdraw' => 'payment',
            'matchmaker_app_android_url' => 'general',
            'recaptcha_site_key'       => 'security',
            'recaptcha_secret_key'     => 'security',
            'about_heading'          => 'about',
            'about_text'             => 'about',
            'vision_text'            => 'about',
            'mission_text'           => 'about',
            'donate_goal_text'       => 'about',
            'jazzcash_number'        => 'payment',
            'jazzcash_account_title' => 'payment',
            'easypaisa_number'       => 'payment',
            'bank_account_title'     => 'payment',
            'bank_account_iban'      => 'payment',
            'bank_account_number'    => 'payment',
            'bank_name'              => 'payment',
            'nikah_verification_fee' => 'payment',
            'nikah_payment_required' => 'payment',
            'nikah_discount_percent' => 'payment',
            'social_facebook'        => 'social',
            'social_youtube'         => 'social',
            'social_whatsapp'        => 'social',
            'social_instagram'       => 'social',
            'social_tiktok'          => 'social',
            'challenge_whatsapp_group' => 'social',
            'gtm_id'                 => 'integrations',
            'meta_domain_verification' => 'integrations',
            'meta_pixel_id'              => 'integrations',
            'meta_conversions_api_token' => 'integrations',
            'seo_home_title'       => 'seo',
            'seo_home_description' => 'seo',
            'seo_keywords'         => 'seo',
            'google_verification'  => 'seo',

            'google_client_id'       => 'oauth',
            'google_client_secret'   => 'oauth',
            'google_login_enabled'   => 'oauth',
            'google_mobile_client_ids' => 'oauth',
            'facebook_client_id'     => 'oauth',
            'facebook_client_secret' => 'oauth',
            'facebook_login_enabled' => 'oauth',
            'tiktok_login_client_id'     => 'oauth',
            'tiktok_login_client_secret' => 'oauth',
            'tiktok_login_enabled'       => 'oauth',
        ];

        $checkboxKeys = ['maintenance_mode', 'nikah_payment_required', 'google_login_enabled', 'facebook_login_enabled', 'tiktok_login_enabled', 'mobile_app_promo_enabled'];

        // Required fields (validated above, so never blank here) always
        // get written. Everything else is nullable — only overwrite when a
        // real value was actually submitted, same as
        // SocialIntegrationController::updateSettings() already does.
        // Writing an empty string was silently permanent: Setting::get()
        // returns whatever's stored once a row exists, even '', so a
        // fallback default like setting('seo_home_title', 'Nice Title')
        // stopped falling back the moment ANY settings save happened with
        // that field blank — which is how seo_home_description, seo_keywords,
        // and site_tagline ended up permanently empty, breaking the site's
        // <title>/meta description on every guest page.
        $requiredKeys = ['site_name', 'nikah_verification_fee'];

        // Trix-edited on the form (about/vision/mission text) — sanitized
        // here since this loop saves from raw $request->input(), not the
        // $request->validate() result above (that call's return value is
        // never captured; it only guards format/length).
        $richTextKeys = ['about_text', 'vision_text', 'mission_text'];

        foreach ($groups as $key => $group) {
            if (in_array($key, $checkboxKeys, true)) {
                Setting::set($key, $request->has($key) ? '1' : '0', $group);
                continue;
            }

            $value = $request->input($key, '');

            if (in_array($key, $richTextKeys, true)) {
                $value = HtmlSanitizer::clean($value);
            }

            if (in_array($key, $requiredKeys, true) || filled($value)) {
                Setting::set($key, $value, $group);
            }
        }

        // Arrays of checkboxes (and the free-text cities field below), not a
        // single scalar like the rest of $groups — always written (even
        // empty) so unchecking every box, or clearing the cities list,
        // actually clears the restriction instead of the last-saved value
        // silently sticking around forever.
        // Always written, so clearing the box removes the lines.
        Setting::set('member_app_update_notes_ur', trim((string) $request->input('member_app_update_notes_ur', '')), 'general');
        Setting::set('member_app_update_notes_en', trim((string) $request->input('member_app_update_notes_en', '')), 'general');
        Setting::set('nikah_discount_marital_statuses', implode(',', $request->input('nikah_discount_marital_statuses', [])), 'payment');
        Setting::set('nikah_discount_genders', implode(',', $request->input('nikah_discount_genders', [])), 'payment');
        Setting::set('nikah_discount_cities', trim((string) $request->input('nikah_discount_cities', '')), 'payment');
        // Courses a new volunteer must pass (levels plan); see VolunteerGate.
        if ($request->has('volunteer_courses_present')) {
            Setting::set(\App\Services\VolunteerGate::SETTING, implode(',', array_filter((array) $request->input('volunteer_required_courses', []), 'is_string')), 'general');
        }

        if ($request->hasFile('seo_og_image')) {
            if (setting('seo_og_image')) {
                Storage::disk('public')->delete(setting('seo_og_image'));
            }
            $path = ImageOptimizer::store($request->file('seo_og_image'), 'settings', 'public', maxDimension: 1200, quality: 82);
            Setting::set('seo_og_image', $path, 'seo');
        }

        return back()->with('status', 'Settings saved successfully.');
    }
}
