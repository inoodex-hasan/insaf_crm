<?php

namespace Tests\Feature;

use App\Models\ApplicationSettingItem;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiApplicationSettingsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('application_item_statuses');
        Schema::dropIfExists('application_setting_items');
        Schema::dropIfExists('applications');
        Schema::dropIfExists('countries');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->timestamps();
        });

        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->string('application_id')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();
        });

        Schema::create('application_setting_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('country_id')->nullable();
            $table->string('type');
            $table->string('name');
            $table->string('code');
            $table->string('legacy_column')->nullable();
            $table->string('legacy_date_column')->nullable();
            $table->string('legacy_note_column')->nullable();
            $table->boolean('has_date')->default(false);
            $table->boolean('has_note')->default(false);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_system')->default(false);
            $table->timestamps();
        });

        Schema::create('application_item_statuses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('application_id');
            $table->unsignedBigInteger('application_setting_item_id');
            $table->boolean('is_checked')->default(false);
            $table->date('item_date')->nullable();
            $table->text('note')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function test_application_settings_crud_filters_and_system_guards(): void
    {
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin-settings@example.com',
            'password' => 'hashed',
        ]);
        Gate::before(fn () => true);
        Sanctum::actingAs($admin);

        $countryId = DB::table('countries')->insertGetId([
            'name' => 'Malaysia',
            'status' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Create a custom country-scoped payment item
        $created = $this->postJson('/api/v1/admin/application-settings', [
            'country_id' => $countryId,
            'type' => 'payment',
            'name' => 'Medical Fee',
            'has_note' => true,
        ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Medical Fee')
            ->assertJsonPath('data.type', 'payment')
            ->assertJsonPath('data.has_note', true)
            ->assertJsonPath('data.country.name', 'Malaysia');

        $itemId = $created->json('data.id');

        // Filter by type and country
        $this->getJson("/api/v1/admin/application-settings?type=payment&country_id={$countryId}")
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $itemId);

        // Update item
        $this->putJson("/api/v1/admin/application-settings/{$itemId}", [
            'name' => 'Medical Checkup Fee',
            'has_date' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.name', 'Medical Checkup Fee')
            ->assertJsonPath('data.has_date', true);

        // Toggle inactive / active
        $this->postJson("/api/v1/admin/application-settings/{$itemId}/toggle-status")
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->postJson("/api/v1/admin/application-settings/{$itemId}/toggle-status")
            ->assertOk()
            ->assertJsonPath('data.is_active', true);

        // Referenced item should deactivate instead of hard delete
        $appId = DB::table('applications')->insertGetId([
            'application_id' => 'APP-2026-00001',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('application_item_statuses')->insert([
            'application_id' => $appId,
            'application_setting_item_id' => $itemId,
            'is_checked' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->deleteJson("/api/v1/admin/application-settings/{$itemId}")
            ->assertOk()
            ->assertJsonPath('data.deactivated', true);
        $this->assertDatabaseHas('application_setting_items', ['id' => $itemId, 'is_active' => 0]);

        // Unreferenced item deletes cleanly
        $tempItem = ApplicationSettingItem::create([
            'type' => 'tracking',
            'name' => 'Temp Milestone',
            'code' => 'temp_milestone',
            'is_active' => true,
        ]);
        $this->deleteJson("/api/v1/admin/application-settings/{$tempItem->id}")->assertOk();
        $this->assertDatabaseMissing('application_setting_items', ['id' => $tempItem->id]);

        // System status cannot be deactivated or deleted
        $systemItem = ApplicationSettingItem::create([
            'type' => 'status',
            'name' => 'Pending',
            'code' => 'pending',
            'is_active' => true,
            'is_system' => true,
        ]);

        $this->postJson("/api/v1/admin/application-settings/{$systemItem->id}/toggle-status")
            ->assertUnprocessable();
        $this->deleteJson("/api/v1/admin/application-settings/{$systemItem->id}")
            ->assertUnprocessable();
        $this->assertDatabaseHas('application_setting_items', ['id' => $systemItem->id, 'is_active' => 1]);
    }
}
