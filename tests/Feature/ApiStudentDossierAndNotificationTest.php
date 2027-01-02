<?php

namespace Tests\Feature;

use App\Http\Resources\v1\StudentDetailResource;
use App\Models\Application;
use App\Models\Invoice;
use App\Models\OfficeAccount;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentActivity;
use App\Models\User;
use App\Models\VfsChecklist;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class ApiStudentDossierAndNotificationTest extends TestCase
{
    public function test_student_dossier_includes_activity_invoice_payment_and_vfs_details(): void
    {
        $activity = new StudentActivity([
            'id' => 3,
            'type' => 'note',
            'title' => 'Follow up',
            'description' => 'Called applicant',
            'properties' => ['source' => 'mobile'],
        ]);
        $activity->created_at = now();
        $activityUser = new User(['name' => 'Counselor']);
        $activityUser->id = 7;
        $activity->setRelation('user', $activityUser);

        $checklist = new VfsChecklist(['is_checked' => true]);
        $incompleteChecklist = new VfsChecklist(['is_checked' => false]);
        $application = new Application(['status' => 'submitted', 'visa_status' => 'pending']);
        $application->id = 12;
        $application->setRelation('vfsChecklist', new EloquentCollection([$checklist, $incompleteChecklist]));

        $account = new OfficeAccount(['account_name' => 'Main Account', 'account_type' => 'bank']);
        $account->id = 5;
        $payment = new Payment([
            'amount' => '250.00',
            'payment_date' => now(),
            'payment_type' => 'partial',
            'payment_status' => 'completed',
            'receipt_number' => 'REC-001',
        ]);
        $payment->id = 9;
        $payment->setRelation('account', $account);

        $invoice = new Invoice([
            'invoice_number' => 'INV-001',
            'date' => now()->toDateString(),
            'due_date' => now()->addWeek()->toDateString(),
            'total_amount' => '500.00',
            'status' => 'sent',
        ]);
        $invoice->id = 6;

        $student = new class extends Student
        {
            public function getAvailableRemarksAttribute(): array
            {
                return [];
            }
        };
        $student->setRawAttributes([
            'id' => 2,
            'first_name' => 'Taylor',
            'last_name' => 'Student',
            'package_amount' => '1000.00',
            'current_status' => 'active',
            'current_stage' => 'application',
        ]);
        $student->setRelation('applications', new EloquentCollection([$application]));
        $student->setRelation('activities', new EloquentCollection([$activity]));
        $student->setRelation('payments', new EloquentCollection([$payment]));
        $student->setRelation('invoices', new EloquentCollection([$invoice]));

        $data = (new StudentDetailResource($student))->resolve(new Request());

        $this->assertSame('active', $data['current_status']);
        $this->assertSame('application', $data['current_stage']);
        $this->assertSame('in_progress', $data['vfs_status']);
        $this->assertSame('REC-001', $data['payments'][0]['receipt_number']);
        $this->assertSame('completed', $data['payments'][0]['payment_status']);
        $this->assertSame('partial', $data['payments'][0]['payment_type']);
        $this->assertSame('Main Account', $data['payments'][0]['account']['name']);
        $this->assertSame('INV-001', $data['invoices'][0]['invoice_number']);
        $this->assertSame('Follow up', $data['activities'][0]['title']);
        $this->assertSame('Counselor', $data['activities'][0]['user']['name']);
    }

    public function test_student_activity_and_notification_endpoints_are_scoped_and_paginated(): void
    {
        $this->createApiSchema();

        $userId = DB::table('users')->insertGetId([
            'name' => 'Consultant',
            'email' => 'consultant@example.com',
            'password' => 'hashed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $studentId = DB::table('students')->insertGetId([
            'first_name' => 'Jamie',
            'last_name' => 'Applicant',
            'phone' => '0123456789',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user = new class extends User
        {
            public function hasRole(string $role): bool
            {
                return $role === 'consultant';
            }
        };
        $user->forceFill(['id' => $userId, 'name' => 'Consultant']);

        $createActivity = $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/students/{$studentId}/activities", [
                'type' => 'call',
                'title' => 'Initial call',
                'description' => 'Discussed course options',
            ])
            ->assertCreated()
            ->assertJsonPath('data.student_id', $studentId)
            ->assertJsonPath('data.type', 'call')
            ->assertJsonPath('data.user.name', 'Consultant');
        $activityId = $createActivity->json('data.id');

        $this->postJson("/api/v1/students/{$studentId}/activities", [
            'type' => 'unsupported',
            'title' => 'Invalid',
        ])->assertUnprocessable();

        DB::table('notifications')->insert([
            [
                'id' => (string) Str::uuid(),
                'type' => 'App\\Notifications\\TestNotification',
                'notifiable_type' => $user->getMorphClass(),
                'notifiable_id' => $userId,
                'data' => json_encode(['message' => 'First notification']),
                'read_at' => null,
                'created_at' => now()->subMinute(),
                'updated_at' => now()->subMinute(),
            ],
            [
                'id' => (string) Str::uuid(),
                'type' => 'App\\Notifications\\TestNotification',
                'notifiable_type' => $user->getMorphClass(),
                'notifiable_id' => $userId,
                'data' => json_encode(['message' => 'Already read']),
                'read_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'id' => (string) Str::uuid(),
                'type' => 'App\\Notifications\\TestNotification',
                'notifiable_type' => $user->getMorphClass(),
                'notifiable_id' => $userId + 100,
                'data' => json_encode(['message' => 'Another user notification']),
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $this->getJson('/api/v1/notifications?per_page=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('meta.total', 2);

        $this->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.count', 1);

        $notificationId = DB::table('notifications')
            ->where('notifiable_id', $userId)
            ->whereNull('read_at')
            ->value('id');
        $this->postJson("/api/v1/notifications/{$notificationId}/read")
            ->assertOk()
            ->assertJsonPath('data.id', $notificationId);
        $foreignNotificationId = DB::table('notifications')
            ->where('notifiable_id', $userId + 100)
            ->value('id');
        $this->postJson("/api/v1/notifications/{$foreignNotificationId}/read")->assertNotFound();
        $this->getJson('/api/v1/notifications/unread-count')
            ->assertOk()
            ->assertJsonPath('data.count', 0);

        $this->postJson('/api/v1/notifications/read-all')->assertOk()->assertJsonPath('data.updated', 0);
        $this->assertDatabaseHas('notifications', [
            'id' => $foreignNotificationId,
            'read_at' => null,
        ]);

        $this->deleteJson("/api/v1/students/{$studentId}/activities/{$activityId}")
            ->assertOk();
        $this->assertDatabaseMissing('student_activities', ['id' => $activityId]);
    }

    public function test_lookups_include_only_active_student_payment_statuses(): void
    {
        $this->createApiSchema();

        DB::table('student_payment_statuses')->insert([
            [
                'name' => 'Paid',
                'code' => 'paid',
                'color' => 'success',
                'sort_order' => 1,
                'is_active' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'name' => 'Archived',
                'code' => 'archived',
                'color' => 'secondary',
                'sort_order' => 2,
                'is_active' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $userId = DB::table('users')->insertGetId([
            'name' => 'Consultant',
            'email' => 'lookup-consultant@example.com',
            'password' => 'hashed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user = new class extends User
        {
            public function hasRole(string $role): bool
            {
                return $role === 'consultant';
            }
        };
        $user->forceFill(['id' => $userId, 'name' => 'Consultant']);

        $response = $this->actingAs($user, 'sanctum')->getJson('/api/v1/lookups/all')->assertOk();

        $response->assertJsonPath('data.student_payment_statuses.0.code', 'paid');
        $this->assertCount(1, $response->json('data.student_payment_statuses'));
    }

    public function test_student_document_index_and_delete_endpoint(): void
    {
        $this->createApiSchema();
        Storage::fake('public');

        Storage::disk('public')->put('documents/students/doc0.pdf', 'pdf-0');
        Storage::disk('public')->put('documents/students/doc1.pdf', 'pdf-1');
        Storage::disk('public')->put('documents/students/translations/trans0.pdf', 'trans-0');

        $userId = DB::table('users')->insertGetId([
            'name' => 'Consultant',
            'email' => 'doc-consultant@example.com',
            'password' => 'hashed',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $studentId = DB::table('students')->insertGetId([
            'first_name' => 'Alex',
            'last_name' => 'Doc',
            'phone' => '0123456789',
            'documents' => json_encode([
                ['name' => 'First.pdf', 'path' => 'documents/students/doc0.pdf'],
                ['name' => 'Second.pdf', 'path' => 'documents/students/doc1.pdf'],
            ]),
            'translation_documents' => json_encode([
                ['name' => 'Trans.pdf', 'path' => 'documents/students/translations/trans0.pdf'],
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $student = Student::findOrFail($studentId);
        $resourceStudent = new class extends Student
        {
            public function getAvailableRemarksAttribute(): array
            {
                return [];
            }

            public function getTotalPaidAmountAttribute(): float
            {
                return 0.0;
            }
        };
        $resourceStudent->setRawAttributes($student->getAttributes());
        $resource = (new StudentDetailResource($resourceStudent))->resolve(new Request());
        $this->assertSame(0, $resource['documents'][0]['index']);
        $this->assertSame(1, $resource['documents'][1]['index']);
        $this->assertSame(0, $resource['translation_documents'][0]['index']);

        $user = new class extends User
        {
            public function hasRole(string $role): bool
            {
                return $role === 'consultant';
            }
        };
        $user->forceFill(['id' => $userId, 'name' => 'Consultant']);

        // Delete general document at index 0 -> doc1 shifts to index 0
        $this->actingAs($user, 'sanctum')
            ->deleteJson("/api/v1/students/{$studentId}/documents/0")
            ->assertOk()
            ->assertJsonPath('data.type', 'documents')
            ->assertJsonPath('data.remaining_count', 1);

        Storage::disk('public')->assertMissing('documents/students/doc0.pdf');
        Storage::disk('public')->assertExists('documents/students/doc1.pdf');

        $student->refresh();
        $this->assertCount(1, $student->documents);
        $this->assertSame('Second.pdf', $student->documents[0]['name']);

        // Delete translation document at index 0
        $this->deleteJson("/api/v1/students/{$studentId}/documents/0?type=translation_documents")
            ->assertOk()
            ->assertJsonPath('data.type', 'translation_documents')
            ->assertJsonPath('data.remaining_count', 0);

        Storage::disk('public')->assertMissing('documents/students/translations/trans0.pdf');
        $student->refresh();
        $this->assertCount(0, $student->translation_documents);
        $this->assertCount(1, $student->documents);

        // Non-existent index returns 404
        $this->deleteJson("/api/v1/students/{$studentId}/documents/99")
            ->assertNotFound();
    }

    private function createApiSchema(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('student_activities');
        Schema::dropIfExists('students');
        Schema::dropIfExists('student_payment_statuses');
        Schema::dropIfExists('currencies');
        Schema::dropIfExists('countries');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('username')->nullable();
            $table->string('password');
            $table->string('designation')->nullable();
            $table->timestamps();
        });
        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('phone');
            $table->json('documents')->nullable();
            $table->json('translation_documents')->nullable();
            $table->timestamps();
        });
        Schema::create('student_activities', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('type');
            $table->string('title');
            $table->text('description')->nullable();
            $table->json('properties')->nullable();
            $table->timestamps();
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });
        Schema::create('student_payment_statuses', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code');
            $table->string('color');
            $table->integer('sort_order');
            $table->boolean('is_active');
            $table->timestamps();
        });
        Schema::create('countries', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->nullable();
            $table->string('currency')->nullable();
            $table->string('status')->default('1');
        });
        Schema::create('currencies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code');
            $table->string('symbol');
            $table->decimal('exchange_rate', 10, 4)->default(1);
            $table->boolean('is_active')->default(true);
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug');
            $table->boolean('is_active')->default(true);
        });
        Schema::create('user_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->timestamps();
        });
    }
}
