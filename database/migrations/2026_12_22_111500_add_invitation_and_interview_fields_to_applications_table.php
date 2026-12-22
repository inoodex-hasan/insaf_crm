<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->boolean('invitation')->default(false)->after('offer_letter_received_date');
            $table->date('invitation_date')->nullable()->after('invitation');
            $table->boolean('interview')->default(false)->after('file_submission_date');
            $table->date('interview_date')->nullable()->after('interview');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn([
                'invitation',
                'invitation_date',
                'interview',
                'interview_date',
            ]);
        });
    }
};
