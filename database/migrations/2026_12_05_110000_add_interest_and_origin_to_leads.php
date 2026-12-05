<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Owner (5 Dec 2026): the leads table shows what each lead is for (Nikah,
// Quran, Family Counseling, Rijal al-Fajr ...) and where it was created.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            if (!Schema::hasColumn('leads', 'interest')) {
                $table->string('interest', 30)->default('nikah')->index();
                $table->string('origin', 30)->nullable()->index();
            }
        });

        // Every lead so far came through the Nikah flow. Where it came from is
        // worked out from who created it.
        $roleOf = fn (string $role) => DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', $role)
            ->pluck('model_has_roles.model_id');

        $admins = $roleOf('admin')->all();
        $counselors = $roleOf('matchmaker')->all();

        DB::table('leads')->whereNull('origin')->whereNotNull('created_by')->orderBy('id')
            ->select('leads.id', 'leads.created_by', 'leads.nikah_profile_id')
            ->chunkById(500, function ($rows) use ($admins, $counselors) {
                $owners = DB::table('nikah_profiles')->whereIn('id', $rows->pluck('nikah_profile_id')->filter())->pluck('user_id', 'id');
                foreach ($rows as $row) {
                    $origin = match (true) {
                        $row->nikah_profile_id && (int) ($owners[$row->nikah_profile_id] ?? 0) === (int) $row->created_by => 'member_self',
                        in_array($row->created_by, $admins) => 'admin_panel',
                        in_array($row->created_by, $counselors) => 'counselor',
                        default => null,
                    };
                    if ($origin) {
                        DB::table('leads')->where('id', $row->id)->update(['origin' => $origin]);
                    }
                }
            }, 'leads.id', 'id');
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn(['interest', 'origin']);
        });
    }
};
