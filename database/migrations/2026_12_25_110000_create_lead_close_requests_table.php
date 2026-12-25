<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner, 25 Dec 2026: a Nikah Counselor cannot close a lead (Closed, Not
// Interested, Wrong Number) on their own. They give a reason, the admin
// reads it and approves or rejects. Until then the lead stays as it was.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_close_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30);
            $table->text('reason');
            // pending | approved | rejected | cancelled
            $table->string('state', 20)->default('pending')->index();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_note')->nullable();
            $table->timestamps();

            $table->index(['lead_id', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_close_requests');
    }
};
