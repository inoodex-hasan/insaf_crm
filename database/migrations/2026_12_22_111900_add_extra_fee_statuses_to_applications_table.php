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
            $table->boolean('file_opening_fee_status')->default(false)->after('emgs_payment_status');
            $table->boolean('application_fee_status')->default(false)->after('file_opening_fee_status');
            $table->boolean('docs_translation_fee_status')->default(false)->after('application_fee_status');
            $table->boolean('docs_ready_fee_status')->default(false)->after('docs_translation_fee_status');
            $table->boolean('embassy_fee_status')->default(false)->after('docs_ready_fee_status');
            $table->text('embassy_fee_note')->nullable()->after('embassy_fee_status');
            $table->boolean('others_fee_status')->default(false)->after('embassy_fee_note');
            $table->text('others_fee_note')->nullable()->after('others_fee_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn([
                'file_opening_fee_status',
                'application_fee_status',
                'docs_translation_fee_status',
                'docs_ready_fee_status',
                'embassy_fee_status',
                'embassy_fee_note',
                'others_fee_status',
                'others_fee_note',
            ]);
        });
    }
};
