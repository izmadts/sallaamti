<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner, 27 Dec 2026: a closed lead leaves the counselor's list. When the
// client gets back in touch, the counselor who held it gets it back by adding
// the number again; any other counselor's add becomes a request the admin
// approves (App\Support\LeadReopen). No foreign keys (live MySQL, errno 150).
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lead_reopen_requests')) {
            Schema::create('lead_reopen_requests', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('lead_id');
                $table->unsignedBigInteger('requested_by')->index();
                $table->text('note')->nullable();
                // pending | approved | rejected | cancelled
                $table->string('state', 20)->default('pending')->index();
                $table->unsignedBigInteger('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->text('review_note')->nullable();
                $table->timestamps();

                $table->index(['lead_id', 'state']);
            });
        }

        if (! Schema::hasTable('translations')) {
            return;
        }
        $rows = [
            'This client (lead #:id) was closed earlier. A request to reopen it for you has gone to the admin; it shows in your list once approved.' => 'یہ کلائنٹ (لیڈ #:id) پہلے بند ہو چکا ہے۔ اسے آپ کے لیے دوبارہ کھولنے کی درخواست ایڈمن کو بھیج دی گئی ہے؛ منظوری کے بعد یہ آپ کی لسٹ میں آ جائے گا۔',
            'This client was closed earlier and is open again on your list, with the old history.' => 'یہ کلائنٹ پہلے بند ہو چکا تھا، اب دوبارہ آپ کی لسٹ میں کھل گیا ہے، پرانی ہسٹری کے ساتھ۔',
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
        Schema::dropIfExists('lead_reopen_requests');
    }
};
