<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Instagram and Threads publish in two steps: upload a "container", wait for
// it to finish processing, then publish it. The container id is kept on the
// dispatch so a later check or an admin retry continues with the same upload
// instead of creating a second one (a duplicate post). Owner, 25 Dec 2026.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('social_post_dispatches', 'container_id')) {
            Schema::table('social_post_dispatches', function (Blueprint $table) {
                $table->string('container_id', 64)->nullable()->after('external_post_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('social_post_dispatches', 'container_id')) {
            Schema::table('social_post_dispatches', fn (Blueprint $table) => $table->dropColumn('container_id'));
        }
    }
};
