<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Country;
use App\Models\Course;
use App\Models\Student;
use App\Models\University;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiProgramSearchAndMarketingDocumentsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('program_requirements');
        Schema::dropIfExists('program_levels');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('marketing_documents');
        Schema::dropIfExists('student_costing_items');
        Schema::dropIfExists('student_costings');
        Schema::dropIfExists('costing_template_items');
        Schema::dropIfExists('costing_templates');
        Schema::dropIfExists('student_activities');
        Schema::dropIfExists('applications');
        Schema::dropIfExists('students');
        Schema::dropIfExists('courses');
        Schema::dropIfExists('universities');
        Schema::dropIfExists('countries');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->boolean('is_admin')->default(false);
            $table->boolean('is_consultant')->default(false);
            $table->boolean('is_digital_marketing')->default(false);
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

        Schema::create('program_levels', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('program_requirements', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->boolean('is_active')->default(true);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('universities', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('country_id')->nullable();
            $table->string('name');
            $table->string('short_name')->nullable();
            $table->string('state_province')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('university_id')->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->string('program_level')->nullable();
            $table->string('study_area')->nullable();
            $table->string('discipline_area')->nullable();
            $table->string('duration_type')->nullable();
            $table->boolean('esl_available')->default(false);
            $table->boolean('stem_program')->default(false);
            $table->json('available_intake_months')->nullable();
            $table->json('intake_years')->nullable();
            $table->json('requirements')->nullable();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('passport_number')->nullable();
            $table->decimal('package_amount', 12, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('applications', function (Blueprint $table) {
            $table->id();
            $table->string('application_id')->nullable();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('university_id')->nullable();
            $table->unsignedBigInteger('country_id')->nullable();
            $table->unsignedBigInteger('course_id')->nullable();
            $table->string('status')->default('pending');
            $table->string('visa_status')->default('pending');
            $table->date('vfs_appointment_date')->nullable();
            $table->date('offer_letter_received_date')->nullable();
            $table->date('file_submission_date')->nullable();
            $table->boolean('invitation')->default(false);
            $table->date('invitation_date')->nullable();
            $table->boolean('interview')->default(false);
            $table->date('interview_date')->nullable();
            $table->date('visa_approval_date')->nullable();
            $table->timestamps();
        });

        Schema::create('student_activities', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('type')->default('note');
            $table->string('title');
            $table->text('description')->nullable();
            $table->json('properties')->nullable();
            $table->timestamps();
        });

        Schema::create('costing_templates', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('country_id')->nullable();
            $table->string('name')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('costing_template_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('costing_template_id');
            $table->string('title')->nullable();
            $table->timestamps();
        });

        Schema::create('student_costings', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('course_id')->nullable();
            $table->unsignedBigInteger('university_id')->nullable();
            $table->unsignedBigInteger('country_id')->nullable();
            $table->unsignedBigInteger('costing_template_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('reference_no')->nullable();
            $table->string('currency')->default('USD');
            $table->decimal('exchange_rate', 12, 4)->default(1);
            $table->decimal('tuition_fee', 12, 2)->default(0);
            $table->decimal('scholarship_amount', 12, 2)->default(0);
            $table->decimal('net_tuition_fee', 12, 2)->default(0);
            $table->decimal('application_fee', 12, 2)->default(0);
            $table->decimal('total_additional_costs', 12, 2)->default(0);
            $table->decimal('agency_fee', 12, 2)->default(0);
            $table->decimal('grand_total_bdt', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('student_costing_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_costing_id');
            $table->string('category')->nullable();
            $table->string('title')->nullable();
            $table->string('payable_to')->nullable();
            $table->string('currency')->default('USD');
            $table->decimal('foreign_amount', 12, 2)->default(0);
            $table->decimal('exchange_rate', 12, 4)->default(1);
            $table->decimal('bdt_amount', 12, 2)->default(0);
            $table->boolean('is_deduction')->default(false);
            $table->integer('sort_order')->default(1);
            $table->timestamps();
        });

        Schema::create('marketing_documents', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('application_id');
            $table->string('document_type');
            $table->string('document_name')->nullable();
            $table->string('status')->default('not_received');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Gate::before(fn (User $user, string $ability) => ($user->is_admin ?? false) ? true : null);
        Gate::define('*consultant', fn (User $user) => (bool) ($user->is_admin || $user->is_consultant));
        Gate::define('*digital_marketing', fn (User $user) => (bool) ($user->is_admin || $user->is_digital_marketing));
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

    public function test_program_search_filters_and_settings_metadata(): void
    {
        $country = Country::create(['name' => 'Malaysia', 'code' => 'MY', 'status' => 1]);
        $university = University::create([
            'country_id' => $country->id,
            'name' => 'Asia Pacific University',
            'short_name' => 'APU',
            'state_province' => 'Kuala Lumpur',
            'status' => 1,
        ]);

        Course::create([
            'university_id' => $university->id,
            'name' => 'BSc Computer Science',
            'program_level' => 'bachelor',
            'study_area' => 'Computing & IT',
            'discipline_area' => 'Computer Science',
            'duration_type' => '3_4_years',
            'esl_available' => true,
            'stem_program' => true,
            'available_intake_months' => ['Jan', 'Sep'],
            'intake_years' => ['2026'],
            'requirements' => ['ielts'],
            'status' => 1,
        ]);

        Course::create([
            'university_id' => $university->id,
            'name' => 'MBA Global Business',
            'program_level' => 'master',
            'study_area' => 'Business',
            'discipline_area' => 'Management',
            'duration_type' => '1_2_years',
            'esl_available' => false,
            'stem_program' => false,
            'available_intake_months' => ['May'],
            'intake_years' => ['2027'],
            'requirements' => ['pte'],
            'status' => 1,
        ]);

        Sanctum::actingAs($this->makeUser());

        $filtered = $this->getJson('/api/v1/search-program?keyword=Computer&country_id=' . $country->id . '&esl_available=1&stem_program=1&intake_month=Jan&intake_year=2026');
        $filtered->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'BSc Computer Science');

        $settings = $this->getJson('/api/v1/search-program/settings');
        $settings->assertStatus(200)
            ->assertJsonPath('data.countries.0.name', 'Malaysia')
            ->assertJsonPath('data.provinces.0', 'Kuala Lumpur');
    }

    public function test_save_student_costing_and_quotation_endpoints(): void
    {
        $student = Student::create([
            'first_name' => 'Costing',
            'last_name' => 'Student',
            'phone' => '01700000010',
        ]);

        $unauthorized = $this->makeUser();
        Sanctum::actingAs($unauthorized);
        $this->postJson('/api/v1/search-program/save-student-costing', [])->assertStatus(403);

        $consultant = $this->makeUser(['is_admin' => true, 'is_consultant' => true]);
        Sanctum::actingAs($consultant);

        $payload = [
            'student_id' => $student->id,
            'currency' => 'USD',
            'exchange_rate' => 120,
            'tuition_fee' => 5000,
            'scholarship_amount' => 500,
            'net_tuition_fee' => 540000,
            'application_fee' => 12000,
            'total_additional_costs' => 12000,
            'agency_fee' => 50000,
            'grand_total_bdt' => 602000,
            'sync_package_amount' => true,
            'items' => [
                [
                    'category' => 'tuition',
                    'title' => 'First Year Tuition',
                    'payable_to' => 'University',
                    'currency' => 'USD',
                    'foreign_amount' => 4500,
                    'exchange_rate' => 120,
                    'bdt_amount' => 540000,
                    'is_deduction' => false,
                ],
            ],
        ];

        $response = $this->postJson('/api/v1/search-program/save-student-costing', $payload);
        $response->assertStatus(201)
            ->assertJsonPath('data.costing.student_id', $student->id)
            ->assertJsonCount(1, 'data.costing.items');

        $this->assertEquals(50000, (float) $student->fresh()->package_amount);

        $quotation = $this->postJson('/api/v1/search-program/quotation', [
            'student_id' => $student->id,
            'grand_total_bdt' => 602000,
        ]);
        $quotation->assertStatus(200)
            ->assertJsonPath('data.student.id', $student->id)
            ->assertJsonPath('data.quotation.grand_total_bdt', 602000);
    }

    public function test_marketing_documents_listing_and_status_updates(): void
    {
        $student = Student::create([
            'first_name' => 'Doc',
            'last_name' => 'Student',
            'phone' => '01700000011',
        ]);

        $application = Application::create([
            'student_id' => $student->id,
            'status' => 'submitted',
            'visa_status' => 'pending',
        ]);

        $unauthorized = $this->makeUser();
        Sanctum::actingAs($unauthorized);
        $this->getJson('/api/v1/digital-marketing/documents')->assertStatus(403);

        $digitalMarketer = $this->makeUser(['is_digital_marketing' => true]);
        Sanctum::actingAs($digitalMarketer);

        // Validation check
        $this->postJson('/api/v1/digital-marketing/documents', [
            'application_id' => $application->id,
            'documents' => ['sop' => ['status' => 'invalid_status']],
        ])->assertStatus(422);

        // Update SOP/CV/CL statuses
        $store = $this->postJson('/api/v1/digital-marketing/documents', [
            'application_id' => $application->id,
            'documents' => [
                'sop' => ['status' => 'submitted'],
                'cv' => ['status' => 'ready'],
                'cl' => ['status' => 'received'],
            ],
        ]);
        $store->assertStatus(200)
            ->assertJsonPath('data.documents.sop.status', 'submitted')
            ->assertJsonPath('data.documents.cv.status', 'ready')
            ->assertJsonPath('data.documents.cl.status', 'received');

        // List & single application fetch
        $list = $this->getJson('/api/v1/digital-marketing/documents?sop_status=submitted');
        $list->assertStatus(200)
            ->assertJsonCount(1, 'data');

        $single = $this->getJson('/api/v1/digital-marketing/documents?application_id=' . $application->id);
        $single->assertStatus(200)
            ->assertJsonPath('data.documents.sop.status', 'submitted');
    }
}
