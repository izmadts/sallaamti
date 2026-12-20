<?php

use App\Models\Translation;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner, 20 Dec 2026: a CSR (customer service) uploads a client's
// verification-fee receipt from the NC app; admin confirms it and the CSR
// earns the verified-profile commission. Against fraud we keep who uploaded
// each receipt and a fingerprint of the picture, so admin is warned when the
// same receipt or transaction ID shows up on another profile.
return new class extends Migration
{
    public const TEXT = [
        'The verification fee is collected by customer service, not by Nikah Counselors.' => 'تصدیقی فیس کسٹمر سروس وصول کرتی ہے، نکاح کونسلر نہیں۔',
        'You can upload a receipt only for a client assigned to you.' => 'آپ صرف اپنے ذمے لگائے گئے کلائنٹ کی رسید اپ لوڈ کر سکتے ہیں۔',
        'This client has no linked Nikah profile yet.' => 'اس کلائنٹ کی ابھی کوئی نکاح پروفائل منسلک نہیں۔',
        'Payment is already confirmed for this profile.' => 'اس پروفائل کی فیس پہلے ہی کنفرم ہو چکی ہے۔',
        'A receipt for this client is already waiting for admin review.' => 'اس کلائنٹ کی ایک رسید پہلے ہی ایڈمن کے پاس جانچ کے لیے موجود ہے۔',
        'No verification fee applies to this profile, nothing to submit.' => 'اس پروفائل پر کوئی تصدیقی فیس لاگو نہیں، کچھ جمع کرانے کی ضرورت نہیں۔',
        'Enter the transaction ID (TID) from the receipt.' => 'رسید سے ٹرانزیکشن آئی ڈی (TID) درج کریں۔',
    ];

    public function up(): void
    {
        Schema::table('nikah_profiles', function (Blueprint $table) {
            if (! Schema::hasColumn('nikah_profiles', 'payment_submitted_by')) {
                $table->foreignId('payment_submitted_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('payment_submitted_at')->nullable();
                $table->string('payment_screenshot_hash', 64)->nullable()->index();
            }
        });

        foreach (self::TEXT as $key => $value) {
            Translation::firstOrCreate(['locale' => 'ur', 'group' => 'db', 'key' => $key], ['value' => $value]);
        }
        Translation::forgetCachedTranslations('ur');
    }

    public function down(): void
    {
        Schema::table('nikah_profiles', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payment_submitted_by');
            $table->dropColumn(['payment_submitted_at', 'payment_screenshot_hash']);
        });
    }
};
