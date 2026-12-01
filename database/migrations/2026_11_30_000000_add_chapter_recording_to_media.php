<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('media', function (Blueprint $table) {
            $table->foreignId('chapter_recording_id')->nullable()->unique()->constrained('media')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('media')->whereNotNull('chapter_recording_id')->exists()) {
            throw new RuntimeException('Export and detach active chapter indexes before removing their database column.');
        }

        Schema::table('media', function (Blueprint $table) {
            $table->dropForeign(['chapter_recording_id']);
            $table->dropUnique(['chapter_recording_id']);
            $table->dropColumn('chapter_recording_id');
        });
    }
};
