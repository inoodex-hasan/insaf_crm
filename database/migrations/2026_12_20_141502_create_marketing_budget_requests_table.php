<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_budget_requests', function (Blueprint $table) {
            $table->id();
            $table->string('platform'); // Facebook, Instagram, Google Ad, Website, YouTube, Others
            $table->string('month', 7); // YYYY-MM (Monthly Basis)
            $table->decimal('total_cost', 12, 2)->default(0);
            $table->decimal('received_amount', 12, 2)->default(0);
            $table->string('status')->default('pending');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_budget_requests');
    }
};
