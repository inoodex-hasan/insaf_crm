<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('leads') && !Schema::hasColumn('leads', 'whatsapp_username')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->string('whatsapp_username', 100)->nullable()->after('phone');
            });
        }

        if (Schema::hasTable('students') && !Schema::hasColumn('students', 'whatsapp_username')) {
            Schema::table('students', function (Blueprint $table) {
                $table->string('whatsapp_username', 100)->nullable()->after('phone');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('leads') && Schema::hasColumn('leads', 'whatsapp_username')) {
            Schema::table('leads', function (Blueprint $table) {
                $table->dropColumn('whatsapp_username');
            });
        }

        if (Schema::hasTable('students') && Schema::hasColumn('students', 'whatsapp_username')) {
            Schema::table('students', function (Blueprint $table) {
                $table->dropColumn('whatsapp_username');
            });
        }
    }
};
