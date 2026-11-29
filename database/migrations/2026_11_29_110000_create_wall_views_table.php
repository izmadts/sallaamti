<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Wall views (owner, 29 Nov 2026): how many people saw a post / dua. One row
// per member per item (unique), with a cached views_count on each item.
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('wall_views')) {
            Schema::create('wall_views', function (Blueprint $table) {
                $table->id();
                $table->string('viewable_type');
                $table->unsignedBigInteger('viewable_id');
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->timestamp('created_at')->nullable();
                $table->unique(['viewable_type', 'viewable_id', 'user_id']);
            });
        }
        foreach (['community_posts', 'dua_requests'] as $t) {
            if (!Schema::hasColumn($t, 'views_count')) {
                Schema::table($t, function (Blueprint $table) {
                    $table->unsignedInteger('views_count')->default(0);
                });
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('wall_views');
        foreach (['community_posts', 'dua_requests'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->dropColumn('views_count');
            });
        }
    }
};
