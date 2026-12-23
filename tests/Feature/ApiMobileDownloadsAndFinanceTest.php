<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiMobileDownloadsAndFinanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('currencies');
        Schema::dropIfExists('user_roles');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('applications');
        Schema::dropIfExists('students');
        Schema::dropIfExists('settings');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->boolean('is_admin')->default(false);
            $table->boolean('is_accountant')->default(false);
            $table->boolean('is_consultant')->default(false);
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

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('students', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->string('passport_number')->nullable();
            $table->date('passport_validity')->nullable();
            $table->string('current_status')->nullable();
            $table->string('vfs_status')->nullable();
            $table->unsignedBigInteger('marketing_user_id')->nullable();
            $table->unsignedBigInteger('consultant_id')->nullable();
            $table->unsignedBigInteger('application_officer_id')->nullable();
            $table->unsignedBigInteger('country_id')->nullable();
            $table->unsignedBigInteger('lead_id')->nullable();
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
            $table->decimal('total_fee', 12, 2)->default(0);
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

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('application_id')->nullable();
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->unsignedBigInteger('received_by')->nullable();
            $table->unsignedBigInteger('collected_by')->nullable();
            $table->string('receipt_number')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('payment_method')->nullable();
            $table->date('payment_date')->nullable();
            $table->string('status')->default('completed');
            $table->string('payment_status')->default('completed');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number');
            $table->unsignedBigInteger('student_id')->nullable();
            $table->unsignedBigInteger('application_id')->nullable();
            $table->unsignedBigInteger('invoice_id')->nullable();
            $table->unsignedBigInteger('partner_agency_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('type')->default('student_fee');
            $table->date('date')->nullable();
            $table->date('issue_date')->nullable();
            $table->date('due_date')->nullable();
            $table->decimal('subtotal', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('tax', 12, 2)->default(0);
            $table->decimal('total_amount', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->string('status')->default('unpaid');
            $table->timestamps();
        });

        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('invoice_id');
            $table->string('description')->nullable();
            $table->integer('quantity')->default(1);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->date('expense_date')->nullable();
            $table->string('category')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->unsignedBigInteger('chart_of_account_id')->nullable();
            $table->unsignedBigInteger('account_id')->nullable();
            $table->unsignedBigInteger('staff_id')->nullable();
            $table->unsignedBigInteger('country_id')->nullable();
            $table->unsignedBigInteger('university_id')->nullable();
            $table->timestamps();
        });

        Gate::before(fn (User $user, string $ability) => ($user->is_admin ?? false) ? true : null);
        Gate::define('*admin', fn (User $user) => (bool) ($user->is_admin ?? false));
        Gate::define('*accountant', fn (User $user) => (bool) ($user->is_admin || $user->is_accountant));
        Gate::define('*invoice', fn (User $user) => (bool) ($user->is_admin || $user->is_accountant || $user->is_application));
        Gate::define('*consultant', fn (User $user) => (bool) ($user->is_admin || $user->is_consultant));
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

    public function test_payment_pdf_download_returns_pdf_and_checks_authorization(): void
    {
        $student = Student::create([
            'first_name' => 'Test',
            'last_name' => 'Student',
            'phone' => '01700000001',
        ]);

        $payment = Payment::create([
            'student_id' => $student->id,
            'receipt_number' => 'RCP-TEST-001',
            'amount' => 5000,
            'payment_method' => 'Cash',
            'payment_date' => now()->toDateString(),
            'status' => 'completed',
        ]);

        $unauthorized = $this->makeUser();
        Sanctum::actingAs($unauthorized);
        $this->getJson("/api/v1/payments/{$payment->id}/pdf")->assertStatus(403);

        $accountant = $this->makeUser(['is_admin' => true, 'is_accountant' => true]);
        Sanctum::actingAs($accountant);
        $response = $this->get("/api/v1/payments/{$payment->id}/pdf");

        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('Invoice_RCP-TEST-001.pdf', (string) $response->headers->get('content-disposition'));
    }

    public function test_invoice_pdf_download_returns_pdf_and_checks_authorization(): void
    {
        $student = Student::create([
            'first_name' => 'Invoice',
            'last_name' => 'Student',
            'phone' => '01700000002',
        ]);

        $invoice = Invoice::create([
            'invoice_number' => 'INV-TEST-001',
            'student_id' => $student->id,
            'type' => 'student_fee',
            'date' => now()->toDateString(),
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 10000,
            'discount' => 0,
            'tax' => 0,
            'total_amount' => 10000,
            'paid_amount' => 0,
            'status' => 'unpaid',
        ]);

        $unauthorized = $this->makeUser();
        Sanctum::actingAs($unauthorized);
        $this->getJson("/api/v1/invoices/{$invoice->id}/pdf")->assertStatus(403);

        $accountant = $this->makeUser(['is_admin' => true, 'is_accountant' => true]);
        Sanctum::actingAs($accountant);
        $response = $this->get("/api/v1/invoices/{$invoice->id}/pdf");

        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('Invoice_INV-TEST-001.pdf', (string) $response->headers->get('content-disposition'));
    }

    public function test_application_pdf_download_returns_pdf_and_checks_authorization(): void
    {
        $student = Student::create([
            'first_name' => 'App',
            'last_name' => 'Student',
            'phone' => '01700000003',
        ]);

        $application = Application::create([
            'student_id' => $student->id,
            'status' => 'pending',
            'visa_status' => 'pending',
            'total_fee' => 20000,
        ]);

        $unauthorized = $this->makeUser();
        Sanctum::actingAs($unauthorized);
        $this->getJson("/api/v1/applications/{$application->id}/pdf")->assertStatus(403);

        $officer = $this->makeUser(['is_admin' => true, 'is_application' => true]);
        Sanctum::actingAs($officer);
        $response = $this->get("/api/v1/applications/{$application->id}/pdf");

        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString("Application_{$application->application_id}.pdf", (string) $response->headers->get('content-disposition'));
    }

    public function test_student_pdf_download_returns_pdf_and_checks_authorization(): void
    {
        $student = Student::create([
            'first_name' => 'Dossier',
            'last_name' => 'Student',
            'phone' => '01700000004',
        ]);

        $unauthorized = $this->makeUser();
        Sanctum::actingAs($unauthorized);
        $this->getJson("/api/v1/students/{$student->id}/pdf")->assertStatus(403);

        $consultant = $this->makeUser(['is_consultant' => true]);
        Sanctum::actingAs($consultant);
        $response = $this->get("/api/v1/students/{$student->id}/pdf");

        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString("Student_Dossier_Student_{$student->id}.pdf", (string) $response->headers->get('content-disposition'));
    }

    public function test_expense_pdf_download_returns_pdf_and_checks_authorization(): void
    {
        $accountant = $this->makeUser(['is_admin' => true, 'is_accountant' => true]);

        $expense = Expense::create([
            'title' => 'Office Supplies',
            'amount' => 1500,
            'expense_date' => now()->toDateString(),
            'category' => 'Office',
            'created_by' => $accountant->id,
        ]);

        $unauthorized = $this->makeUser();
        Sanctum::actingAs($unauthorized);
        $this->getJson("/api/v1/expenses/{$expense->id}/pdf")->assertStatus(403);

        Sanctum::actingAs($accountant);
        $response = $this->get("/api/v1/expenses/{$expense->id}/pdf");

        $response->assertStatus(200);
        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString("Expense_{$expense->id}.pdf", (string) $response->headers->get('content-disposition'));
    }

    public function test_application_balance_and_linked_invoices_endpoints(): void
    {
        $student = Student::create([
            'first_name' => 'Finance',
            'last_name' => 'Student',
            'phone' => '01700000005',
        ]);

        $application = Application::create([
            'student_id' => $student->id,
            'status' => 'submitted',
            'visa_status' => 'pending',
            'total_fee' => 50000,
        ]);

        $officer = $this->makeUser(['is_admin' => true, 'is_application' => true]);
        Sanctum::actingAs($officer);

        // Empty-payment behavior
        $emptyBalance = $this->getJson("/api/v1/applications/{$application->id}/balance");
        $emptyBalance->assertStatus(200)
            ->assertJsonPath('data.application_id', $application->id)
            ->assertJsonPath('data.total_fee', 50000)
            ->assertJsonPath('data.total_paid', 0)
            ->assertJsonPath('data.balance', 50000);

        $emptyInvoices = $this->getJson("/api/v1/applications/{$application->id}/invoices");
        $emptyInvoices->assertStatus(200)
            ->assertJsonCount(0, 'data');

        // Add payment and linked invoice
        Payment::create([
            'student_id' => $student->id,
            'application_id' => $application->id,
            'receipt_number' => 'RCP-BAL-001',
            'amount' => 20000,
            'payment_method' => 'Bank',
            'payment_date' => now()->toDateString(),
            'status' => 'completed',
            'payment_status' => 'completed',
        ]);

        $invoice = Invoice::create([
            'invoice_number' => 'INV-LINK-001',
            'student_id' => $student->id,
            'application_id' => $application->id,
            'type' => 'student_fee',
            'date' => now()->toDateString(),
            'issue_date' => now()->toDateString(),
            'due_date' => now()->addDays(7)->toDateString(),
            'subtotal' => 50000,
            'discount' => 0,
            'tax' => 0,
            'total_amount' => 50000,
            'paid_amount' => 20000,
            'status' => 'partial',
        ]);

        $balance = $this->getJson("/api/v1/applications/{$application->id}/balance");
        $balance->assertStatus(200)
            ->assertJsonPath('data.total_paid', 20000)
            ->assertJsonPath('data.balance', 30000);

        $invoices = $this->getJson("/api/v1/applications/{$application->id}/invoices");
        $invoices->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $invoice->id);
    }
}
