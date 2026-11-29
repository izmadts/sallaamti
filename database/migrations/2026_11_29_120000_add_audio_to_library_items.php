<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Audio books in the Library (owner, 29 Nov 2026): an item can carry an audio
// file, a PDF, or both — so the PDF is no longer required.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('library_items', function (Blueprint $table) {
            if (!Schema::hasColumn('library_items', 'audio_path')) {
                $table->string('audio_path')->nullable();
                $table->unsignedBigInteger('audio_size')->nullable();
            }
            $table->string('file_path')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('library_items', function (Blueprint $table) {
            $table->dropColumn(['audio_path', 'audio_size']);
        });
    }
};
