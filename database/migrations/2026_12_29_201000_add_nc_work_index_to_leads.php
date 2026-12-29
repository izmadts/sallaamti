<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Bad Gateway, 29 Dec 2026: every counselor page asks "my leads in this
// status, by call date". One index for that (no foreign key: live DB rule).
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('leads') || $this->exists()) {
            return;
        }
        Schema::table('leads', function (Blueprint $table) {
            $table->index(['assigned_to', 'status', 'next_follow_up_at'], 'leads_nc_work_index');
        });
    }

    public function down(): void
    {
        if ($this->exists()) {
            Schema::table('leads', fn (Blueprint $table) => $table->dropIndex('leads_nc_work_index'));
        }
    }

    private function exists(): bool
    {
        return collect(Schema::getIndexes('leads'))->contains(fn ($i) => $i['name'] === 'leads_nc_work_index');
    }
};
