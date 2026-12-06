<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Donation transparency (levels plan, owner decisions 10 and 11, 5 Dec 2026):
// funds, what was spent from each with receipts, and which donations paid for
// it ("first in, first used").
return new class extends Migration
{
    public const FUNDS = [
        // slug => [Urdu, English, sort, old "purpose" values that map here]
        'aam' => ['عام فنڈ', 'General Fund', 1, ['general', 'orphan_support', '']],
        'quran_students' => ['قرآن کے طلبہ', 'Quran Students', 2, ['quran_education']],
        'masjid_madrasa' => ['مسجد و مدرسہ', 'Masjid / Madrasa', 3, []],
        'nikah_madad' => ['نکاح مدد', 'Nikah Support', 4, ['nikah_fund']],
        'rashan' => ['راشن', 'Food (Rashan)', 5, []],
    ];

    public function up(): void
    {
        Schema::create('donation_funds', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name_ur');
            $table->string('name_en');
            $table->text('description_ur')->nullable();
            $table->text('description_en')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::table('donations', function (Blueprint $table) {
            $table->foreignId('fund_id')->nullable()->after('purpose')->constrained('donation_funds')->nullOnDelete();
        });

        Schema::create('fund_expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fund_id')->constrained('donation_funds')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('spent_on');
            $table->string('title_ur');          // what it was spent on
            $table->string('title_en')->nullable();
            $table->string('receipt_path')->nullable();     // public: receipt or bill
            $table->string('work_photo_path')->nullable();  // public: the work done, never faces or names
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['fund_id', 'spent_on']);
        });

        Schema::create('donation_allocations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('donation_id')->constrained('donations')->cascadeOnDelete();
            $table->foreignId('fund_expense_id')->constrained('fund_expenses')->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->timestamp('notified_at')->nullable();
            $table->timestamps();
            $table->index('donation_id');
            $table->index('fund_expense_id');
        });

        $now = now();
        foreach (self::FUNDS as $slug => [$ur, $en, $sort, $purposes]) {
            $id = DB::table('donation_funds')->insertGetId([
                'slug' => $slug, 'name_ur' => $ur, 'name_en' => $en, 'sort_order' => $sort,
                'is_active' => true, 'created_at' => $now, 'updated_at' => $now,
            ]);
            // Existing donations go to the fund their old "purpose" meant.
            $purposes = array_values(array_filter($purposes));
            if ($purposes) {
                DB::table('donations')->whereNull('fund_id')->whereIn('purpose', $purposes)->update(['fund_id' => $id]);
            }
        }
        // Anything else (free text) goes to the General Fund.
        $aam = DB::table('donation_funds')->where('slug', 'aam')->value('id');
        DB::table('donations')->whereNull('fund_id')->update(['fund_id' => $aam]);
    }

    public function down(): void
    {
        Schema::dropIfExists('donation_allocations');
        Schema::dropIfExists('fund_expenses');
        Schema::table('donations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('fund_id');
        });
        Schema::dropIfExists('donation_funds');
    }
};
