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
        Schema::create('application_setting_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('country_id')->nullable()->constrained('countries')->nullOnDelete();
            $table->enum('type', ['tracking', 'payment'])->index();
            $table->string('name');
            $table->string('code', 100)->index();
            $table->string('legacy_column', 100)->nullable();
            $table->string('legacy_date_column', 100)->nullable();
            $table->string('legacy_note_column', 100)->nullable();
            $table->boolean('has_date')->default(false);
            $table->boolean('has_note')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('application_item_statuses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('applications')->cascadeOnDelete();
            $table->foreignId('application_setting_item_id')->constrained('application_setting_items')->cascadeOnDelete();
            $table->boolean('is_checked')->default(false);
            $table->date('item_date')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['application_id', 'application_setting_item_id'], 'app_item_status_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('application_item_statuses');
        Schema::dropIfExists('application_setting_items');
    }
};
