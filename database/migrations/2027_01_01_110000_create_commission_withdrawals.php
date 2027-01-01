<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner, 1 Jan 2027: a counselor with at least the minimum (Admin >
// Settings, default Rs 1,000) of approved commission asks for a withdrawal;
// the admin sends the money and marks it paid, or rejects it with a reason.
// No foreign keys (live DB, errno 150).
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('commission_withdrawals')) {
            Schema::create('commission_withdrawals', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('matchmaker_id')->index();
                $table->decimal('amount', 10, 2);
                $table->json('entry_ids');
                $table->string('status', 20)->default('requested')->index(); // requested, paid, rejected
                $table->string('payout_method', 30)->nullable();
                $table->string('payout_account_title')->nullable();
                $table->string('payout_account_number')->nullable();
                $table->string('payout_bank_name')->nullable();
                $table->string('note', 500)->nullable();
                $table->string('payment_reference')->nullable();
                $table->string('reject_reason', 500)->nullable();
                $table->unsignedBigInteger('handled_by')->nullable();
                $table->timestamp('handled_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'Your withdrawal request for Rs :amount has been sent. The office will send the money soon.' => 'آپ کی :amount روپے نکلوانے کی درخواست بھیج دی گئی ہے۔ دفتر جلد رقم بھیج دے گا۔',
            'You can ask for a withdrawal once your approved commission reaches Rs :min.' => 'جب آپ کا منظور شدہ کمیشن :min روپے ہو جائے تو آپ رقم نکلوانے کی درخواست دے سکتے ہیں۔',
            'You already have a withdrawal request waiting.' => 'آپ کی ایک درخواست پہلے سے زیر غور ہے۔',
            'Please add how you want to be paid (JazzCash, EasyPaisa or bank).' => 'براہ کرم بتائیں کہ رقم کیسے لینی ہے (جاز کیش، ایزی پیسہ یا بینک)۔',
            'Rs :amount has been sent to you. Reference: :ref' => ':amount روپے آپ کو بھیج دیے گئے۔ حوالہ: :ref',
            'Your withdrawal request was not approved: :reason' => 'آپ کی رقم نکلوانے کی درخواست منظور نہیں ہوئی: :reason',
            // Delete account from the member app (Google Play account-deletion policy).
            'Enter your password to confirm.' => 'تصدیق کے لیے اپنا پاس ورڈ لکھیں۔',
            'The password is incorrect.' => 'پاس ورڈ درست نہیں ہے۔',
            'Type DELETE to confirm.' => 'تصدیق کے لیے DELETE لکھیں۔',
            'Your account has been deleted. Your data is kept safe for 30 days: log in again in that time to bring it back. After 30 days it is deleted for good.' => 'آپ کا اکاؤنٹ ڈیلیٹ ہو گیا۔ آپ کا ڈیٹا 30 دن محفوظ رہے گا: اس دوران دوبارہ لاگ اِن کریں تو اکاؤنٹ واپس آ جائے گا۔ 30 دن بعد یہ ہمیشہ کے لیے ڈیلیٹ ہو جائے گا۔',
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
        Schema::dropIfExists('commission_withdrawals');
    }
};
