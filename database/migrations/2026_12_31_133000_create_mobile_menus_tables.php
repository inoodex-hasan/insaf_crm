<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mobile_menus', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('label', 100);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('mobile_menu_role', function (Blueprint $table) {
            $table->id();
            $table->foreignId('mobile_menu_id')->constrained('mobile_menus')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->unique(['mobile_menu_id', 'role_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_menu_role');
        Schema::dropIfExists('mobile_menus');
    }
};
