<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketing_videos', function (Blueprint $table) {
            $table->string('editor_name')->nullable()->after('video_name');
            $table->date('upload_date')->nullable()->after('editor_name');
            $table->date('working_start_date')->nullable()->after('upload_date');
            $table->date('working_end_date')->nullable()->after('working_start_date');
        });
    }

    public function down(): void
    {
        Schema::table('marketing_videos', function (Blueprint $table) {
            $table->dropColumn(['editor_name', 'upload_date', 'working_start_date', 'working_end_date']);
        });
    }
};
