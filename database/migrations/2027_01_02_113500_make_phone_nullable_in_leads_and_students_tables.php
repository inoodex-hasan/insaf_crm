<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('leads') && Schema::hasColumn('leads', 'phone')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->string('phone', 255)->nullable()->change();
            });
        }

        if (Schema::hasTable('students') && Schema::hasColumn('students', 'phone')) {
            Schema::table('students', function (Blueprint $table) {
                $table->string('phone', 255)->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('leads') && Schema::hasColumn('leads', 'phone')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->string('phone', 255)->nullable(false)->change();
            });
        }

        if (Schema::hasTable('students') && Schema::hasColumn('students', 'phone')) {
            Schema::table('students', function (Blueprint $table) {
                $table->string('phone', 255)->nullable(false)->change();
            });
        }
    }
};
