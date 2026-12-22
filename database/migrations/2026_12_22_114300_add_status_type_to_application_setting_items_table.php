<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE application_setting_items MODIFY COLUMN type ENUM('tracking', 'payment', 'status') NOT NULL");
        }

        Schema::table('application_setting_items', function (Blueprint $table) {
            if (!Schema::hasColumn('application_setting_items', 'is_system')) {
                $table->boolean('is_system')->default(false)->after('is_active');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('application_setting_items', function (Blueprint $table) {
            if (Schema::hasColumn('application_setting_items', 'is_system')) {
                $table->dropColumn('is_system');
            }
        });

        if (DB::getDriverName() === 'mysql') {
            DB::table('application_setting_items')->where('type', 'status')->delete();
            DB::statement("ALTER TABLE application_setting_items MODIFY COLUMN type ENUM('tracking', 'payment') NOT NULL");
        }
    }
};
