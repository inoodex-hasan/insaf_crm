<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiAdminUtilitiesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('tyro_audit_logs');
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('program_requirements');
        Schema::dropIfExists('program_levels');
        Schema::dropIfExists('student_payment_statuses');
        Schema::dropIfExists('country_remarks');
        Schema::dropIfExists('currencies');
        Schema::dropIfExists('course_intakes');
        Schema::dropIfExists('privilege_role');
        Schema::dropIfExists('privileges');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->boolean('is_admin')->default(false);
            $table->text('two_factor_secret')->nullable();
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

        Schema::create('privileges', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('privilege_role', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('privilege_id');
            $table->unsignedBigInteger('role_id');
            $table->timestamps();
        });

        Schema::create('course_intakes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('course_id');
            $table->string('intake_name');
            $table->date('start_date')->nullable();
            $table->date('deadline')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('symbol');
            $table->decimal('exchange_rate', 12, 4)->default(1);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('country_remarks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('country_id');
            $table->string('name');
            $table->string('color')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('student_payment_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('color')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('program_levels', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('program_requirements', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('tyro_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('event');
            $table->string('auditable_type')->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->json('old_values')->nullable();
            $table->json('new_values')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action');
            $table->timestamps();
        });

        Gate::before(fn (User $user, string $ability) => ($user->is_admin ?? false) ? true : null);
        Gate::define('*admin', fn (User $user) => (bool) ($user->is_admin ?? false));
    }

    private function makeUser(bool $isAdmin = false): User
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => uniqid('user_', true) . '@example.com',
            'password' => bcrypt('password'),
        ]);
        $user->is_admin = $isAdmin;

        return $user;
    }

    public function test_non_admin_is_forbidden_from_admin_utilities(): void
    {
        Sanctum::actingAs($this->makeUser(false));
        $this->getJson('/api/v1/admin/course-intakes')->assertStatus(403);
        $this->getJson('/api/v1/admin/roles')->assertStatus(403);
        $this->getJson('/api/v1/admin/currencies')->assertStatus(403);
        $this->getJson('/api/v1/admin/settings')->assertStatus(403);
    }

    public function test_admin_utilities_crud_and_toggles(): void
    {
        $admin = $this->makeUser(true);
        Sanctum::actingAs($admin);

        // Course Intakes
        $intake = $this->postJson('/api/v1/admin/course-intakes', [
            'course_id' => 1,
            'intake_name' => 'Fall 2026',
        ])->assertStatus(201);
        $intakeId = $intake->json('data.id');
        $this->getJson('/api/v1/admin/course-intakes')->assertStatus(200)->assertJsonCount(1, 'data');
        $this->putJson("/api/v1/admin/course-intakes/{$intakeId}", ['intake_name' => 'Fall 2027'])->assertStatus(200);
        $this->deleteJson("/api/v1/admin/course-intakes/{$intakeId}")->assertStatus(200);

        // Roles & Privileges
        $role = $this->postJson('/api/v1/admin/roles', ['name' => 'Auditor', 'slug' => 'auditor'])->assertStatus(201);
        $roleId = $role->json('data.id');
        $this->getJson('/api/v1/admin/roles')->assertStatus(200);
        $this->getJson('/api/v1/admin/privileges')->assertStatus(200);
        $this->putJson("/api/v1/admin/roles/{$roleId}", ['name' => 'Senior Auditor'])->assertStatus(200);
        $this->deleteJson("/api/v1/admin/roles/{$roleId}")->assertStatus(200);

        // Currencies
        $curr = $this->postJson('/api/v1/admin/currencies', [
            'code' => 'EUR',
            'symbol' => '€',
            'exchange_rate' => 130.5,
        ])->assertStatus(201);
        $currId = $curr->json('data.id');
        $this->getJson('/api/v1/admin/currencies')->assertStatus(200);
        $this->putJson("/api/v1/admin/currencies/{$currId}", ['exchange_rate' => 131.0])->assertStatus(200);
        $this->deleteJson("/api/v1/admin/currencies/{$currId}")->assertStatus(200);

        // Country Remarks
        $remark = $this->postJson('/api/v1/admin/country-remarks', [
            'country_id' => 1,
            'name' => 'Offer Pending',
            'is_active' => true,
        ])->assertStatus(201);
        $remarkId = $remark->json('data.id');
        $this->postJson("/api/v1/admin/country-remarks/{$remarkId}/toggle-status")
            ->assertStatus(200)->assertJsonPath('data.is_active', false);
        $this->deleteJson("/api/v1/admin/country-remarks/{$remarkId}")->assertStatus(200);

        // Student Payment Statuses
        $payStatus = $this->postJson('/api/v1/admin/student-payment-statuses', [
            'name' => 'Partial',
            'is_active' => true,
        ])->assertStatus(201);
        $payStatusId = $payStatus->json('data.id');
        $this->postJson("/api/v1/admin/student-payment-statuses/{$payStatusId}/toggle-status")
            ->assertStatus(200)->assertJsonPath('data.is_active', false);
        $this->deleteJson("/api/v1/admin/student-payment-statuses/{$payStatusId}")->assertStatus(200);

        // Program Levels & Requirements
        $lvl = $this->postJson('/api/v1/admin/program-levels', ['name' => 'PhD', 'code' => 'phd'])->assertStatus(201);
        $this->deleteJson('/api/v1/admin/program-levels/' . $lvl->json('data.id'))->assertStatus(200);

        $req = $this->postJson('/api/v1/admin/program-requirements', ['name' => 'IELTS', 'code' => 'ielts'])->assertStatus(201);
        $this->deleteJson('/api/v1/admin/program-requirements/' . $req->json('data.id'))->assertStatus(200);

        // Settings
        $this->putJson('/api/v1/admin/settings', ['settings' => ['company_name' => 'Insaf CRM']])
            ->assertStatus(200)->assertJsonPath('data.company_name', 'Insaf CRM');
        $this->getJson('/api/v1/admin/settings')->assertStatus(200)->assertJsonPath('data.company_name', 'Insaf CRM');

        // Audit Logs & 2FA Reset
        DB::table('audit_logs')->insert(['user_id' => $admin->id, 'action' => 'login']);
        $this->getJson('/api/v1/admin/audit-logs')->assertStatus(200)->assertJsonCount(1, 'data');

        $target = $this->makeUser(false);
        $this->postJson("/api/v1/admin/users/{$target->id}/reset-2fa")->assertStatus(200);
    }
}
