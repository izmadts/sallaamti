<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner, 1 Jan 2027: before going Offline a counselor submits a daily
// report: the day's figures filled in by the app plus one line of their own.
// No foreign keys (live DB, errno 150).
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('nc_daily_reports')) {
            Schema::create('nc_daily_reports', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id')->index();
                $table->date('work_date')->index();
                $table->json('figures')->nullable();
                $table->text('note');
                $table->timestamp('submitted_at')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'work_date']);
            });
        }

        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'Please send today\'s report before going Offline.' => 'آف لائن ہونے سے پہلے آج کی رپورٹ بھیجیں۔',
            'Report sent. Thank you for today\'s work!' => 'رپورٹ بھیج دی گئی۔ آج کے کام کا شکریہ!',
            'Write one line about your day.' => 'اپنے دن کے بارے میں ایک لائن لکھیں۔',
            'Minutes online' => 'آن لائن منٹ',
        ];
        $now = now();
        $have = DB::table('translations')->where('locale', 'ur')->where('group', 'db')->whereIn('key', array_keys($rows))->pluck('key')->flip();
        $insert = [];
        foreach ($rows as $key => $value) {
            if (! isset($have[$key])) {
                $insert[] = ['locale' => 'ur', 'group' => 'db', 'key' => $key, 'value' => $value, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        if ($insert) {
            DB::table('translations')->insertOrIgnore($insert);
        }
        rescue(fn () => \App\Models\Translation::forgetCachedTranslations('ur'), null, false);
    }

    public function down(): void
    {
        Schema::dropIfExists('nc_daily_reports');
    }
};
