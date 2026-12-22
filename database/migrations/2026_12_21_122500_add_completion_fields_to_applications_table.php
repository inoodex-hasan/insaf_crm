<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->boolean('video_taken')->default(false)->after('status');
            $table->boolean('review_taken')->default(false)->after('video_taken');
            $table->text('referrals')->nullable()->after('review_taken');
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn(['video_taken', 'review_taken', 'referrals']);
        });
    }
};
