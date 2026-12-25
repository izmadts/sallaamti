<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

// Data only, no schema change: profiles made by a screen that forgot the share
// token broke the admin profile page (audit 25 Dec 2026). Safe to run twice.
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('nikah_profiles', 'public_token')) {
            return;
        }

        DB::table('nikah_profiles')->whereNull('public_token')->orderBy('id')->select('id')
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('nikah_profiles')->where('id', $row->id)->update(['public_token' => Str::random(32)]);
                }
            });
    }

    public function down(): void
    {
        // Nothing to undo: tokens are harmless and links may already be shared.
    }
};
