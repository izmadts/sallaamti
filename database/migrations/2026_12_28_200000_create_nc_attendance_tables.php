<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner, 28 Dec 2026 (developer note, Hissa 1): Nikah Counselor attendance.
// Online / Break / Offline, light activity events, one summary row per NC
// per day, and the "Aaj mili / Aaj badli" lead filters. No foreign keys
// (the live database refuses them, errno 150): indexed ids, cleaned in code.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nc_work_profiles')) {
            Schema::create('nc_work_profiles', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->unique();
                // office (CR, in the office, basic + commission) | online (commission only).
                // Empty = worked out from the role (App\Support\NcWork::type()).
                $table->string('nc_type', 10)->nullable();
                $table->string('shift_start', 5)->nullable();
                $table->string('shift_end', 5)->nullable();
                // ISO weekdays, 1 = Monday ... 7 = Sunday, e.g. "1,2,3,4,5,6".
                $table->string('work_days', 20)->nullable();
                $table->date('probation_started_at')->nullable();
                $table->string('nc_status', 12)->nullable(); // probation | permanent
                $table->unsignedSmallInteger('daily_target')->nullable();

                $table->string('presence', 12)->default('offline'); // online | break | offline
                $table->timestamp('presence_since')->nullable();
                $table->string('break_reason', 20)->nullable();
                $table->timestamp('last_interaction_at')->nullable();
                $table->timestamp('on_call_since')->nullable();
                $table->timestamp('inactivity_reminded_at')->nullable();
                $table->timestamp('consent_at')->nullable();
                // The admin lets an office NC go Online from outside the office, until this time.
                $table->timestamp('geofence_exempt_until')->nullable();
                $table->timestamps();

                $table->index('presence');
            });
        }

        if (! Schema::hasTable('nc_activity_events')) {
            Schema::create('nc_activity_events', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('type', 24);
                $table->unsignedBigInteger('lead_id')->nullable()->index();
                $table->json('meta')->nullable();
                $table->timestamp('happened_at')->index();
                $table->timestamp('created_at')->nullable();

                $table->index(['user_id', 'happened_at']);
            });
        }

        if (! Schema::hasTable('nc_daily_summaries')) {
            Schema::create('nc_daily_summaries', function (Blueprint $table) {
                $table->id();
                $table->date('date')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->timestamp('first_online_at')->nullable();
                $table->timestamp('last_offline_at')->nullable();
                $table->unsignedInteger('active_minutes')->default(0);
                $table->unsignedInteger('on_call_minutes')->default(0);
                $table->unsignedInteger('break_minutes')->default(0);
                $table->unsignedInteger('break_count')->default(0);
                $table->unsignedInteger('leads_assigned')->default(0);
                $table->unsignedInteger('leads_touched')->default(0);
                $table->unsignedInteger('calls')->default(0);
                $table->unsignedInteger('whatsapps')->default(0);
                $table->json('status_counts')->nullable();
                $table->unsignedInteger('verified_count')->default(0);
                $table->unsignedInteger('follow_ups_set')->default(0);
                $table->unsignedInteger('follow_ups_overdue_end')->default(0);
                $table->timestamp('report_submitted_at')->nullable();
                $table->string('attendance', 8)->nullable(); // full | half | absent | leave
                $table->boolean('late')->default(false);
                $table->unsignedTinyInteger('score')->nullable();
                // Admin's change, with the reason; the computed value stays in `attendance`.
                $table->string('attendance_override', 8)->nullable();
                $table->string('override_reason', 500)->nullable();
                $table->unsignedBigInteger('override_by')->nullable();
                $table->timestamp('override_at')->nullable();
                $table->timestamps();

                $table->unique(['user_id', 'date']);
            });
        }

        Schema::table('leads', function (Blueprint $table) {
            if (! Schema::hasColumn('leads', 'assigned_at')) {
                $table->timestamp('assigned_at')->nullable()->index();
            }
            if (! Schema::hasColumn('leads', 'status_changed_at')) {
                $table->timestamp('status_changed_at')->nullable()->index();
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nc_daily_summaries');
        Schema::dropIfExists('nc_activity_events');
        Schema::dropIfExists('nc_work_profiles');
        Schema::table('leads', function (Blueprint $table) {
            foreach (['assigned_at', 'status_changed_at'] as $col) {
                if (Schema::hasColumn('leads', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
