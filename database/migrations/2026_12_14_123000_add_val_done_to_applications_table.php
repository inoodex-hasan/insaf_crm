<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('applications', 'val_done')) {
            Schema::table('applications', function (Blueprint $table) {
                $table->boolean('val_done')->default(false)->after('vfs_appointment');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('applications', 'val_done')) {
            Schema::table('applications', function (Blueprint $table) {
                $table->dropColumn('val_done');
            });
        }
    }
};
