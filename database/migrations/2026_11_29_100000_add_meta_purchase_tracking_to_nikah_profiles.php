<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Meta Purchase tracking (owner, 29 Nov 2026): Purchase showed 0 in the
// dataset because the server event sent at admin "confirm payment" carried no
// browser signals (user agent / IP / _fbp / _fbc), which Meta requires for a
// website event. The member's own signals are now kept from when they
// registered / submitted the fee, and the browser Pixel fires the same event
// (same event_id) on their next visit.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nikah_profiles', function (Blueprint $table) {
            if (!Schema::hasColumn('nikah_profiles', 'meta_attribution')) {
                $table->json('meta_attribution')->nullable();
            }
            if (!Schema::hasColumn('nikah_profiles', 'payment_conversion_browser_at')) {
                $table->timestamp('payment_conversion_browser_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('nikah_profiles', function (Blueprint $table) {
            $table->dropColumn(['meta_attribution', 'payment_conversion_browser_at']);
        });
    }
};
