<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner, 1 Jan 2027: interest only to profiles whose requirements you meet,
// a daily limit, and "requirements not met" reports (App\Support\NikahRequirements,
// NikahInterestGate, NikahInterestReports). No foreign keys (live DB, errno 150).
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('nikah_profiles', 'interest_blocked_until')) {
            Schema::table('nikah_profiles', function (Blueprint $table) {
                $table->timestamp('interest_blocked_until')->nullable();
            });
        }

        if (! Schema::hasTable('nikah_interest_reports')) {
            Schema::create('nikah_interest_reports', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('interest_id')->index();
                $table->unsignedBigInteger('reporter_profile_id')->index();
                $table->unsignedBigInteger('sender_profile_id')->index();
                $table->string('reason', 30)->default('requirements');
                $table->json('failed')->nullable();
                $table->string('note', 500)->nullable();
                $table->timestamps();
                $table->unique(['interest_id', 'reporter_profile_id']);
            });
        }

        $this->translations();
    }

    private function translations(): void
    {
        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'This profile\'s requirements don\'t match yours (:list). You can send interest only to profiles whose requirements you meet.' => 'اس پروفائل کی شرائط آپ سے نہیں ملتیں (:list)۔ آپ صرف انہی پروفائلز کو رشتہ بھیج سکتے ہیں جن کی شرائط آپ پوری کرتے ہوں۔',
            'You can send up to :n interests a day. Try again tomorrow.' => 'آپ ایک دن میں زیادہ سے زیادہ :n رشتے بھیج سکتے ہیں۔ کل دوبارہ کوشش کریں۔',
            'Sending interest is paused on your profile until :date because members reported unsuitable interests. Contact Sallaamti if you think this is a mistake.' => 'ممبرز کی رپورٹس کی وجہ سے آپ کی پروفائل سے رشتہ بھیجنا :date تک بند ہے۔ اگر یہ غلطی ہے تو سلامتی سے رابطہ کریں۔',
            'marital status' => 'ازدواجی حیثیت',
            'age' => 'عمر',
            'education' => 'تعلیم',
            'You don\'t meet this profile\'s requirements' => 'آپ اس پروفائل کی شرائط پوری نہیں کرتے',
            'Reported. The interest is declined and our team will look at it.' => 'رپورٹ ہو گئی۔ یہ رشتہ رد کر دیا گیا اور ہماری ٹیم اسے دیکھے گی۔',
            'You have already reported this interest.' => 'آپ یہ رشتہ پہلے ہی رپورٹ کر چکے ہیں۔',
            'Minimum education' => 'کم از کم تعلیم',
            'Fill in your requirements so only suitable proposals reach you.' => 'اپنی شرائط بھریں تاکہ صرف مناسب رشتے آپ تک آئیں۔',
            'Please update the Sallaamti app to keep using it.' => 'سلامتی ایپ کا نیا ورژن آ گیا ہے۔ آگے استعمال کرنے کے لیے ایپ اپڈیٹ کریں۔',
            'Please choose the minimum education (or Any).' => 'کم از کم تعلیم منتخب کریں (یا کوئی بھی)۔',
            'Meet my requirements' => 'میری شرائط والے',
            'Others' => 'باقی',
            'Does not meet your requirements' => 'آپ کی شرائط پوری نہیں کرتا',
            'Requirements not met' => 'شرائط پوری نہیں',
            'Report that this person does not meet your requirements? The interest will be declined.' => 'رپورٹ کریں کہ یہ آپ کی شرائط پوری نہیں کرتا؟ یہ رشتہ رد ہو جائے گا۔',
            'Not set yet' => 'ابھی نہیں بھرا',
            'Choose Any if something doesn\'t matter to you.' => 'جو بات آپ کے لیے اہم نہیں اس میں "کوئی بھی" چن لیں۔',
            'Fill now' => 'ابھی بھریں',
            'Later' => 'بعد میں',
            '-- Select --' => '-- منتخب کریں --',
        ];
        $have = DB::table('translations')->where('locale', 'ur')->where('group', 'db')
            ->pluck('key')->map(fn ($k) => mb_strtolower($k))->flip();
        $now = now();
        $insert = [];
        foreach ($rows as $key => $value) {
            if (! $have->has(mb_strtolower($key))) {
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
        Schema::dropIfExists('nikah_interest_reports');
        if (Schema::hasColumn('nikah_profiles', 'interest_blocked_until')) {
            Schema::table('nikah_profiles', function (Blueprint $table) {
                $table->dropColumn('interest_blocked_until');
            });
        }
    }
};
