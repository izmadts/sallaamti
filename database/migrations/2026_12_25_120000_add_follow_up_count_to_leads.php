<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner, 25 Dec 2026: a counselor gets 3 follow-ups per lead (every new
// next-call date counts). After the third, the lead has to move on or goes
// to the admin as a close request (App\Support\LeadGuard). Reset when the
// lead reaches a new stage (account created, payment, verified).
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('leads', 'follow_up_count')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->unsignedSmallInteger('follow_up_count')->default(0)->after('next_follow_up_at');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('leads', 'follow_up_count')) {
            Schema::table('leads', fn (Blueprint $table) => $table->dropColumn('follow_up_count'));
        }
    }
};
