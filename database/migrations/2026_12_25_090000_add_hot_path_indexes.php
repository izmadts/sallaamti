<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// 25 Dec 2026, Cloudflare 504s on /admin/leads and /matchmaker/clients:
// every lead list, card count and the admin sidebar badge filter leads by
// status and next_follow_up_at, and the sidebar counts pending rows on
// several tables on every admin page. None of those columns had an index,
// so each count was a full table scan. Guarded so a re-run, or an index
// someone already added by hand, does not fail the deploy.
return new class extends Migration
{
    private const INDEXES = [
        'leads' => [
            'leads_status_follow_up_index' => ['status', 'next_follow_up_at'],
            'leads_assigned_status_index' => ['assigned_to', 'status'],
            'leads_package_payment_status_index' => ['package_payment_status'],
            'leads_created_at_index' => ['created_at'],
        ],
        'nikah_profiles' => [
            'nikah_profiles_payment_verification_index' => ['payment_status', 'verification_status'],
        ],
        'posts' => ['posts_status_index' => ['status']],
        'questions' => ['questions_status_index' => ['status']],
        'donations' => ['donations_payment_status_index' => ['payment_status']],
        'dua_requests' => ['dua_requests_status_index' => ['status']],
        'volunteer_applications' => ['volunteer_applications_status_index' => ['status']],
        'quran_subscriptions' => ['quran_subscriptions_payment_status_index' => ['payment_status']],
        'proposal_batches' => ['proposal_batches_status_index' => ['status']],
        'nikah_contact_requests' => ['nikah_contact_requests_status_index' => ['status']],
        'counseling_bookings' => ['counseling_bookings_status_index' => ['status']],
    ];

    public function up(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach ($indexes as $name => $columns) {
                if (!Schema::hasColumns($table, $columns) || Schema::hasIndex($table, $name)) {
                    continue;
                }
                Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
            }
        }
    }

    public function down(): void
    {
        foreach (self::INDEXES as $table => $indexes) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            foreach ($indexes as $name => $columns) {
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
                }
            }
        }
    }
};
