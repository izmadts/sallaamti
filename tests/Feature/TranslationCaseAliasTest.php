<?php

use App\Models\Translation;
use App\Support\TranslationKeyScanner;

// Live MySQL keeps one row for "Create Account" / "Create account" (case-
// insensitive unique key); the site must still show Urdu for both spellings.
beforeEach(function () {
    Translation::where('locale', 'ur')->whereIn('key', ['Create Account', 'Create account'])->delete();
    TranslationKeyScanner::forget();
    Translation::forgetCachedTranslations('ur');
});

it('uses a row that differs only in letter case', function () {
    Translation::create(['locale' => 'ur', 'group' => 'db', 'key' => 'Create account', 'value' => 'اکاؤنٹ بنائیں']);
    Translation::forgetCachedTranslations('ur');

    app()->setLocale('ur');
    Translation::applyToTranslator('ur');

    expect(__('db.Create Account'))->toBe('اکاؤنٹ بنائیں')
        ->and(__('db.Create account'))->toBe('اکاؤنٹ بنائیں');
});

it('keeps an exact row over a case variant', function () {
    Translation::create(['locale' => 'ur', 'group' => 'db', 'key' => 'Create Account', 'value' => 'نیا اکاؤنٹ']);
    Translation::create(['locale' => 'ur', 'group' => 'db', 'key' => 'Create account', 'value' => 'اکاؤنٹ بنائیں']);
    Translation::forgetCachedTranslations('ur');

    app()->setLocale('ur');
    Translation::applyToTranslator('ur');

    expect(__('db.Create Account'))->toBe('نیا اکاؤنٹ')
        ->and(__('db.Create account'))->toBe('اکاؤنٹ بنائیں');
});

it('scans keys with apostrophes and quotes in full', function () {
    $keys = TranslationKeyScanner::scan();

    expect($keys)->toContain("You've reached the end.")
        ->and($keys)->toContain('Scroll to the "Delete Account" section and tap/click the "Delete Account" button.')
        ->and($keys)->not->toContain('Identity documents go straight into Sallaamti');
});
