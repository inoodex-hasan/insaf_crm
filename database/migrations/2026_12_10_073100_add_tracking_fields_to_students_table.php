<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            if (!Schema::hasColumn('students', 'current_stage')) {
                $table->string('current_stage')->nullable();
            }

            if (!Schema::hasColumn('students', 'current_status')) {
                $table->string('current_status')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $columns = array_values(array_filter(
                ['current_stage', 'current_status'],
                fn (string $column) => Schema::hasColumn('students', $column)
            ));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
