<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\City;
use App\Models\MatchmakerApplication;
use App\Support\CountryStates;
use App\Support\PakistanCities;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

// Static reference data the app needs for form dropdowns (Country/State on
// the Nikah wizard, matching the web's <x-country-state-fields> exactly) —
// no auth required, same as /faqs, since none of it is user-specific.
class MetaController extends Controller
{
    public function countryStates(): JsonResponse
    {
        return response()->json([
            'countries' => CountryStates::countries(),
            'states' => CountryStates::map(),
        ]);
    }

    // Live-search, not a preloaded list like countryStates() above — the
    // cities table has ~150k rows, too many to ship in one response. Same
    // pick-or-type combo UX as Education's <x-searchable-select> on the web
    // wizard, just backed by a real query instead of a fixed short list.
    public function cities(Request $request): JsonResponse
    {
        $query = City::query();

        if ($request->filled('country')) {
            $query->where('country', $request->string('country'));
        }
        if ($request->filled('state')) {
            $query->where('state', $request->string('state'));
        }
        if ($request->filled('search')) {
            $query->where('name', 'like', $request->string('search').'%');
        }

        $cities = $query->orderBy('name')->limit(20)->pluck('name');

        // Short forms and misspellings ("lhr", "lhre", "pindi") find the
        // right Pakistani city too (owner, 24 Dec 2026). Same response shape.
        $country = $request->string('country')->toString();
        if ($request->filled('search') && ($country === '' || $country === 'Pakistan')) {
            $extra = PakistanCities::suggest($request->string('search')->toString());
            $cities = collect($extra)->merge($cities)->unique()->values()->take(20);
        }

        // Same answer for everyone: let Cloudflare/the app cache it (audit F2,
        // 25 Dec 2026; ~330 requests a day reached the server).
        return response()->json([
            'cities' => $cities,
        ])->setPublic()->setMaxAge(3600)->setSharedMaxAge(86400);
    }

    // Checked by the app's splash screen before it routes anywhere else —
    // lets admin force a hard update (a non-dismissible "please update"
    // screen) just by raising a Settings number, without a new app release
    // of its own. No auth required: this has to run before login, for a
    // logged-out visitor too. Deliberately only a minimum build number, not
    // a "latest version" nudge — a soft "update available" banner is a
    // separate, lower-stakes feature this doesn't try to also be.
    public function appVersion(Request $request): JsonResponse
    {
        $app = $request->get('app', 'member');
        $minimumBuildNumber = setting($app.'_app_min_build');

        return response()->json([
            'minimum_build_number' => $minimumBuildNumber ? (int) $minimumBuildNumber : null,
            'update_url' => $app === 'matchmaker' ? setting('matchmaker_app_android_url') : setting('mobile_app_android_url'),
        ])->setPublic()->setMaxAge(300)->setSharedMaxAge(300); // audit F2: a forced update still applies within 5 minutes
    }

    // Drives the guest "Apply to become a Nikah Counselor" form's pickers
    // from the same source-of-truth consts the admin panel and web
    // application form already use.
    public function nikahCounselorApplicationEnums(): JsonResponse
    {
        return response()->json([
            'qualifications' => MatchmakerApplication::QUALIFICATIONS,
            'marital_statuses' => [
                'never_married' => 'Never Married',
                'divorced' => 'Divorced',
                'widowed' => 'Widowed',
                'married' => 'Married',
                'separated' => 'Separated',
            ],
            'payout_methods' => [
                'bank_transfer' => 'Bank Transfer',
                'jazzcash' => 'JazzCash',
                'easypaisa' => 'EasyPaisa',
            ],
            'cities' => PakistanCities::all(),
            'default_country' => 'Pakistan',
        ]);
    }
}
