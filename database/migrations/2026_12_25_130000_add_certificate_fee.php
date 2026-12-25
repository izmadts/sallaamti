<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Owner, 25 Dec 2026: "Certificate fee rakho, sirf Digital courses ke liye".
// A Digital Skills course (track = skills) asks for a one-time certificate fee
// (about Rs 3,000-5,000, set per course) before the final test opens; an admin
// confirms the payment screenshot, then the final test and certificate follow.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('courses', 'certificate_fee')) {
            Schema::table('courses', function (Blueprint $table) {
                // Rs; null = the site default (Course::DEFAULT_CERTIFICATE_FEE), 0 = free.
                $table->unsignedInteger('certificate_fee')->nullable()->after('track');
            });
        }

        if (! Schema::hasTable('course_fee_payments')) {
            Schema::create('course_fee_payments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('course_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('amount');
                $table->string('payment_method', 30);
                $table->string('payment_reference', 100)->nullable();
                $table->string('payment_screenshot')->nullable();
                $table->string('status', 20)->default('submitted'); // submitted / confirmed / rejected
                $table->string('rejection_reason')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'course_id']);
                $table->index('status');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('course_fee_payments');
        if (Schema::hasColumn('courses', 'certificate_fee')) {
            Schema::table('courses', function (Blueprint $table) {
                $table->dropColumn('certificate_fee');
            });
        }
    }
};
