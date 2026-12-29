<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Wall safety (owner, 29 Dec 2026, W1 + W2): members report a post or a
// comment; 3 reports hide it until the admin looks. Comments from members
// below Level 3 with a link or phone number wait for the admin (pending).
// The admin can stop someone posting on the Wall for a while.
// No foreign keys (live DB, errno 150): indexed ids, cleaned up in code.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('wall_reports')) {
            Schema::create('wall_reports', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('reporter_id')->index();
                $table->string('item_type', 10); // dua | post | comment
                $table->unsignedBigInteger('item_id');
                $table->unsignedBigInteger('author_id')->nullable()->index();
                $table->string('reason', 30);
                $table->string('note', 500)->nullable();
                $table->string('status', 10)->default('open'); // open | kept | removed
                $table->unsignedBigInteger('handled_by')->nullable();
                $table->timestamp('handled_at')->nullable();
                $table->timestamps();
                $table->unique(['reporter_id', 'item_type', 'item_id']);
                $table->index(['item_type', 'item_id', 'status']);
                $table->index(['status', 'created_at']);
            });
        }

        // visible | hidden | pending (was an enum of the first two).
        Schema::table('comments', function (Blueprint $table) {
            $table->string('status', 10)->default('visible')->change();
        });

        if (! Schema::hasColumn('users', 'wall_blocked_until')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('wall_blocked_until')->nullable();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wall_reports');
        if (Schema::hasColumn('users', 'wall_blocked_until')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('wall_blocked_until');
            });
        }
    }
};
