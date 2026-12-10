<?php

namespace Tests\Feature;

use App\Models\AttendanceSetting;
use App\Models\BankReconciliationItem;
use App\Models\ChartOfAccount;
use App\Models\Expense;
use App\Models\OfficeAccount;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ApiAccountingPayrollAndAttendanceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('attendance_settings');
        Schema::dropIfExists('attendances');
        Schema::dropIfExists('bank_reconciliation_items');
        Schema::dropIfExists('bank_reconciliations');
        Schema::dropIfExists('office_accounts');
        Schema::dropIfExists('salaries');
        Schema::dropIfExists('budgets');
        Schema::dropIfExists('accounting_periods');
        Schema::dropIfExists('expenses');
        Schema::dropIfExists('journal_entry_items');
        Schema::dropIfExists('journal_entries');
        Schema::dropIfExists('chart_of_accounts');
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
            $table->boolean('is_accountant')->default(false);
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

        Schema::create('chart_of_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name')->nullable();
            $table->string('type')->default('asset');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->date('entry_date');
            $table->string('reference')->nullable();
            $table->timestamps();
        });

        Schema::create('journal_entry_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('journal_entry_id');
            $table->unsignedBigInteger('chart_of_account_id');
            $table->decimal('debit', 12, 2)->default(0);
            $table->decimal('credit', 12, 2)->default(0);
            $table->timestamps();
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->date('expense_date')->nullable();
            $table->string('category')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('accounting_periods', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status')->default('open');
            $table->timestamps();
        });

        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('chart_of_account_id');
            $table->string('fiscal_year')->nullable();
            $table->decimal('allocated_amount', 12, 2)->default(0);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('salaries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->string('month');
            $table->decimal('basic_salary', 12, 2)->default(0);
            $table->decimal('allowances', 12, 2)->default(0);
            $table->decimal('deductions', 12, 2)->default(0);
            $table->decimal('gross_salary', 12, 2)->default(0);
            $table->decimal('net_salary', 12, 2)->default(0);
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->string('payment_status')->default('unpaid');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('office_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->decimal('balance', 12, 2)->default(0);
            $table->unsignedBigInteger('chart_of_account_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('bank_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('account_id');
            $table->date('statement_date');
            $table->decimal('statement_balance', 12, 2)->default(0);
            $table->decimal('book_balance', 12, 2)->default(0);
            $table->string('status')->default('open');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('bank_reconciliation_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('bank_reconciliation_id')->nullable();
            $table->unsignedBigInteger('reconciliation_id')->nullable();
            $table->string('description')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->boolean('is_matched')->default(false);
            $table->timestamps();
        });

        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->date('date');
            $table->string('status')->default('present');
            $table->string('check_in_time')->nullable();
            $table->string('check_out_time')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('attendance_settings', function (Blueprint $table) {
            $table->id();
            $table->string('office_name')->default('Main Office');
            $table->decimal('office_latitude', 10, 7)->default(23.8103);
            $table->decimal('office_longitude', 10, 7)->default(90.4125);
            $table->integer('geofence_radius_meters')->default(100);
            $table->json('office_locations')->nullable();
            $table->boolean('enforce_geofence')->default(false);
            $table->string('shift_start_time')->default('09:30');
            $table->string('shift_end_time')->default('18:30');
            $table->integer('late_grace_minutes')->default(15);
            $table->string('half_day_cutoff_time')->default('13:00');
            $table->json('weekend_days')->nullable();
            $table->timestamps();
        });

        Gate::before(fn (User $user, string $ability) => ($user->is_admin ?? false) ? true : null);
        Gate::define('*accountant', fn (User $user) => (bool) ($user->is_admin || $user->is_accountant));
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

    public function test_accounting_reports_periods_budgets_and_expense_report(): void
    {
        $accountant = $this->makeUser(['is_admin' => true, 'is_accountant' => true]);
        Sanctum::actingAs($accountant);

        $coa = ChartOfAccount::create(['code' => '1001', 'name' => 'Cash', 'type' => 'asset', 'is_active' => true]);

        $this->postJson("/api/v1/accounting/chart-of-accounts/{$coa->id}/toggle-status")
            ->assertStatus(200)
            ->assertJsonPath('data.is_active', false);

        $this->getJson('/api/v1/accounting/reports/balance-sheet')->assertStatus(200);
        $this->getJson('/api/v1/accounting/reports/cashflow-summary')->assertStatus(200);

        // Periods CRUD
        $period = $this->postJson('/api/v1/accounting/periods', [
            'name' => 'FY 2026',
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
        ])->assertStatus(201);
        $periodId = $period->json('data.id');

        $this->putJson("/api/v1/accounting/periods/{$periodId}", ['status' => 'closed'])->assertStatus(200);
        $this->deleteJson("/api/v1/accounting/periods/{$periodId}")->assertStatus(200);

        // Budgets CRUD
        $budget = $this->postJson('/api/v1/accounting/budgets', [
            'chart_of_account_id' => $coa->id,
            'fiscal_year' => '2026',
            'allocated_amount' => 100000,
        ])->assertStatus(201);
        $budgetId = $budget->json('data.id');

        $this->getJson('/api/v1/accounting/budgets')->assertStatus(200)->assertJsonCount(1, 'data');
        $this->putJson("/api/v1/accounting/budgets/{$budgetId}", ['allocated_amount' => 120000])->assertStatus(200);
        $this->deleteJson("/api/v1/accounting/budgets/{$budgetId}")->assertStatus(200);

        // Expense report
        Expense::create(['amount' => 2500, 'expense_date' => now()->toDateString(), 'category' => 'Utilities']);
        $this->getJson('/api/v1/expenses/report')->assertStatus(200)->assertJsonPath('data.total_amount', 2500);
    }

    public function test_payroll_crud_bulk_actions_and_bank_reconciliation(): void
    {
        $accountant = $this->makeUser(['is_admin' => true, 'is_accountant' => true]);
        $staff = $this->makeUser();
        Sanctum::actingAs($accountant);

        // Salary CRUD
        $sal = $this->postJson('/api/v1/accounting/salaries', [
            'user_id' => $staff->id,
            'month' => '2026-12',
            'basic_salary' => 30000,
            'allowances' => 5000,
            'deductions' => 1000,
        ])->assertStatus(201)->assertJsonPath('data.net_salary', '35000.00');
        $salId = $sal->json('data.id');

        $this->getJson("/api/v1/accounting/salaries/{$salId}")->assertStatus(200);
        $this->putJson("/api/v1/accounting/salaries/{$salId}", ['basic_salary' => 32000])->assertStatus(200);

        // Bulk pay
        $this->postJson('/api/v1/accounting/salaries/bulk-pay', ['salary_ids' => [$salId]])
            ->assertStatus(200)
            ->assertJsonPath('data.paid_count', 1);

        $this->deleteJson("/api/v1/accounting/salaries/{$salId}")->assertStatus(200);

        // Payroll preview & bulk store
        $this->getJson('/api/v1/accounting/salaries/payroll-preview?month=2026-12')->assertStatus(200);
        $this->postJson('/api/v1/accounting/salaries/bulk-store', [
            'month' => '2026-12',
            'salaries' => [['user_id' => $staff->id, 'basic_salary' => 25000]],
        ])->assertStatus(201);

        // Bank Reconciliation
        $officeAccount = OfficeAccount::create(['name' => 'Main Bank', 'balance' => 50000]);
        $rec = $this->postJson('/api/v1/accounting/reconciliations', [
            'account_id' => $officeAccount->id,
            'statement_date' => '2026-12-10',
            'statement_balance' => 50000,
        ])->assertStatus(201);
        $recId = $rec->json('data.id');

        $itemId = \Illuminate\Support\Facades\DB::table('bank_reconciliation_items')->insertGetId([
            'bank_reconciliation_id' => $recId,
            'description' => 'Deposit',
            'amount' => 10000,
            'is_matched' => false,
        ]);

        $this->postJson("/api/v1/accounting/reconciliations/{$recId}/match", ['item_id' => $itemId])
            ->assertStatus(200)->assertJsonPath('data.is_matched', 1);
        $this->postJson("/api/v1/accounting/reconciliations/{$recId}/unmatch", ['item_id' => $itemId])
            ->assertStatus(200)->assertJsonPath('data.is_matched', 0);
        $this->postJson("/api/v1/accounting/reconciliations/{$recId}/close")
            ->assertStatus(200)->assertJsonPath('data.status', 'closed');
        $this->getJson("/api/v1/accounting/reconciliations/{$recId}")->assertStatus(200);
        $this->deleteJson("/api/v1/accounting/reconciliations/{$recId}")->assertStatus(200);
    }

    public function test_attendance_manual_adjust_and_settings_update(): void
    {
        $nonAdmin = $this->makeUser();
        Sanctum::actingAs($nonAdmin);
        $this->postJson('/api/v1/attendance/manual', [])->assertStatus(403);

        $admin = $this->makeUser(['is_admin' => true]);
        $roleId = \Illuminate\Support\Facades\DB::table('roles')->insertGetId([
            'name' => 'Admin',
            'slug' => 'admin',
        ]);
        \Illuminate\Support\Facades\DB::table('user_roles')->insert([
            'user_id' => $admin->id,
            'role_id' => $roleId,
        ]);
        Sanctum::actingAs($admin);

        AttendanceSetting::create(['office_name' => 'HQ']);

        $att = $this->postJson('/api/v1/attendance/manual', [
            'user_id' => $nonAdmin->id,
            'date' => '2026-12-10',
            'status' => 'present',
            'check_in_time' => '09:30',
        ])->assertStatus(201);
        $attId = $att->json('data.id');

        $this->putJson("/api/v1/attendance/{$attId}/adjust", ['status' => 'late'])
            ->assertStatus(200)->assertJsonPath('data.status', 'late');

        $this->putJson('/api/v1/attendance/settings', ['office_name' => 'Updated HQ'])
            ->assertStatus(200)->assertJsonPath('data.office_name', 'Updated HQ');
    }
}
