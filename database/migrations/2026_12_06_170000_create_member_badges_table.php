<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Badges after Level 100 (levels plan, owner 5 Dec 2026): badges given by the
// Sallaamti administration, and the donor's antique badges.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 8);   // admin | donor
            $table->string('code', 40);  // khadim, ustad, safeer, custom ... / dirham, dinar ...
            $table->string('title_ur');
            $table->string('title_en');
            $table->text('reason')->nullable();
            $table->date('awarded_on');
            $table->foreignId('awarded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['user_id', 'kind']);
        });

        Schema::table('users', function (Blueprint $table) {
            // The last level announced on the Wall (automatic posts).
            $table->unsignedSmallInteger('announced_level')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_badges');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('announced_level');
        });
    }
};
