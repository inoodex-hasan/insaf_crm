<?php

namespace Tests\Feature;

use App\Models\AgreementTemplate;
use App\Models\Application;
use App\Models\Student;
use App\Models\User;
use App\Models\VfsChecklistTemplate;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiVfsAndAgreementsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('currencies');
        Schema::dropIfExists('agreement_clearance_templates');
        Schema::dropIfExists('vfs_checklists');
        Schema::dropIfExists('vfs_checklist_templates');
        Schema::dropIfExists('applications');
        Schema::dropIfExists('students');
        Schema::dropIfExists('countries');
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
            $table->boolean('is_application')->default(false);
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

        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('code')->default('BDT');
            $table->string('symbol')->default('৳');
            $table->decimal('exchange_rate', 12, 4)->default(1);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('phone')->nullable();
            $table->timestamps();
        });

        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->string('application_id')->nullable();
            $table->unsignedBigInteger('student_id');
            $table->string('status')->default('pending');
            $table->string('visa_status')->default('pending');
            $table->date('offer_letter_received_date')->nullable();
            $table->date('vfs_appointment_date')->nullable();
            $table->date('file_submission_date')->nullable();
            $table->boolean('invitation')->default(false);
            $table->date('invitation_date')->nullable();
            $table->boolean('interview')->default(false);
            $table->date('interview_date')->nullable();
            $table->date('visa_approval_date')->nullable();
            $table->timestamps();
        });

        Schema::create('vfs_checklist_templates', function (Blueprint $table) {
            $table->id();
            $table->string('item_name')->nullable();
            $table->unsignedBigInteger('country_id')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('vfs_checklists', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('application_id');
            $table->string('item_name')->nullable();
            $table->boolean('is_checked')->default(false);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('checked_by')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('agreement_clearance_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('country_id')->nullable();
            $table->string('title');
            $table->string('type')->default('agreement');
            $table->string('layout_type')->default('pad');
            $table->integer('header_space_mm')->default(0);
            $table->longText('content')->nullable();
            $table->integer('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Gate::before(fn (User $user, string $ability) => ($user->is_admin ?? false) ? true : null);
        Gate::define('*application', fn (User $user) => (bool) ($user->is_admin || $user->is_application));
    }

    private function makeUser(array $flags = []): User
    {
        $user = User::create([
            'name' => 'Test User',
            'email' => uniqid('user_', true) . '@example.com',
            'password' => bcrypt('password'),
        ]);
        foreach ($flags as $key => $value) {
            $user->{$key} = $value;
        }

        return $user;
    }

    public function test_vfs_template_crud_and_checklist_operations(): void
    {
        $student = Student::create(['first_name' => 'VFS', 'last_name' => 'Student']);
        $application = Application::create([
            'student_id' => $student->id,
            'status' => 'submitted',
            'visa_status' => 'pending',
        ]);

        $unauthorized = $this->makeUser();
        Sanctum::actingAs($unauthorized);
        $this->getJson('/api/v1/vfs-checklists/templates')->assertStatus(403);

        $officer = $this->makeUser(['is_application' => true]);
        Sanctum::actingAs($officer);

        // Template CRUD
        $tplRes = $this->postJson('/api/v1/vfs-checklists/templates', [
            'document_name' => 'Valid Passport',
            'category' => 'Identity',
        ]);
        $tplRes->assertStatus(201)->assertJsonPath('data.item_name', 'Valid Passport');
        $tplId = $tplRes->json('data.id');

        $this->getJson('/api/v1/vfs-checklists/templates')->assertStatus(200)->assertJsonCount(1, 'data');

        $this->putJson("/api/v1/vfs-checklists/templates/{$tplId}", [
            'document_name' => 'Original Passport',
        ])->assertStatus(200)->assertJsonPath('data.item_name', 'Original Passport');

        // Sync templates -> creates Original Passport
        $this->postJson("/api/v1/vfs-checklists/{$application->id}/sync-templates")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.checklist');

        // Add custom item
        $customRes = $this->postJson("/api/v1/vfs-checklists/{$application->id}/items", [
            'document_name' => 'Sponsor Bank Statement',
            'category' => 'Financial',
        ]);
        $customRes->assertStatus(201);
        $customId = $customRes->json('data.id');

        // Bulk check & uncheck
        $this->postJson("/api/v1/vfs-checklists/{$application->id}/bulk-check")
            ->assertStatus(200)
            ->assertJsonPath('data.checklist.0.is_checked', true)
            ->assertJsonPath('data.checklist.1.is_checked', true);

        $this->postJson("/api/v1/vfs-checklists/{$application->id}/bulk-uncheck")
            ->assertStatus(200)
            ->assertJsonPath('data.checklist.0.is_checked', false);

        // Delete custom item
        $this->deleteJson("/api/v1/vfs-checklists/items/{$customId}")->assertStatus(200);

        // Reset to templates
        $this->postJson("/api/v1/vfs-checklists/{$application->id}/reset-templates")
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.checklist');

        // Delete template
        $this->deleteJson("/api/v1/vfs-checklists/templates/{$tplId}")->assertStatus(200);
    }

    public function test_agreement_templates_listing_and_pdf_docx_generation(): void
    {
        $template = AgreementTemplate::create([
            'title' => 'Malta Study Agreement',
            'type' => 'agreement',
            'layout_type' => 'pad',
            'header_space_mm' => 0,
            'content' => '<p>Agreement for [APPLICANT_NAME] dated [DATE].</p>',
            'is_active' => true,
        ]);

        Sanctum::actingAs($this->makeUser());

        $this->getJson('/api/v1/documents/agreement-templates?type=agreement')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.title', 'Malta Study Agreement');

        $pdf = $this->post('/api/v1/documents/generate-agreement', [
            'template_id' => $template->id,
            'action_type' => 'pdf',
            'applicant_name' => 'John Doe',
            'date' => '2026-12-10',
        ]);
        $pdf->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));

        $docx = $this->post('/api/v1/documents/generate-agreement', [
            'template_id' => $template->id,
            'action_type' => 'docx',
            'applicant_name' => 'John Doe',
            'date' => '2026-12-10',
        ]);
        $docx->assertStatus(200);
        $this->assertStringContainsString('wordprocessingml.document', (string) $docx->headers->get('content-type'));
    }
}
