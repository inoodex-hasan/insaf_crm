<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\{AccountingPeriod, BankReconciliation, BankReconciliationItem, Budget, ChartOfAccount, JournalEntry, JournalEntryItem, OfficeAccount, Salary, User};
use App\Services\JournalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\Rule;

class AccountingApiController extends BaseApiController
{
    // =========================================================================
    // 1. Chart of Accounts
    // =========================================================================

    public function chartOfAccounts(Request $request): JsonResponse
    {
        $this->authorize('*accountant');

        $query = ChartOfAccount::with('parent:id,code,name')->orderBy('code');

        if ($type = $request->get('type')) {
            $query->where('type', $type);
        }

        if ($request->has('is_active')) {
            $query->where('is_active', filter_var($request->get('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($search = trim((string) $request->get('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%");
            });
        }

        return $this->sendResponse($query->get(), 'Chart of accounts retrieved successfully.');
    }

    public function storeChartOfAccount(Request $request): JsonResponse
    {
        $this->authorize('*accountant');

        $validator = Validator::make($request->all(), [
            'parent_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'code' => ['required', 'string', 'max:50', 'unique:chart_of_accounts,code'],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['asset', 'liability', 'equity', 'revenue', 'expense'])],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $data = $validator->validated();
        $data['is_active'] = $data['is_active'] ?? true;

        $account = ChartOfAccount::create($data);
        return $this->sendResponse($account, 'Chart of account created successfully.', 201);
    }

    public function updateChartOfAccount(Request $request, ChartOfAccount $account): JsonResponse
    {
        $this->authorize('*accountant');

        $validator = Validator::make($request->all(), [
            'parent_id' => ['nullable', 'exists:chart_of_accounts,id'],
            'code' => ['sometimes', 'required', 'string', 'max:50', 'unique:chart_of_accounts,code,' . $account->id],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'type' => ['sometimes', 'required', Rule::in(['asset', 'liability', 'equity', 'revenue', 'expense'])],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $account->update($validator->validated());
        return $this->sendResponse($account, 'Chart of account updated successfully.');
    }

    public function destroyChartOfAccount(ChartOfAccount $account): JsonResponse
    {
        $this->authorize('*accountant');

        if ($account->journalEntryItems()->exists()) {
            return $this->sendError('Cannot delete account with existing journal entries.', [], 400);
        }

        $account->delete();
        return $this->sendResponse(null, 'Chart of account deleted successfully.');
    }

    // =========================================================================
    // 2. Journal Entries
    // =========================================================================

    public function journalEntries(Request $request): JsonResponse
    {
        $this->authorize('*accountant');

        $query = JournalEntry::with(['items.chartOfAccount:id,code,name,type', 'period:id,name', 'creator:id,name']);

        if ($periodId = $request->get('period_id')) {
            $query->where('period_id', $periodId);
        }

        if ($startDate = $request->get('start_date')) {
            $query->whereDate('date', '>=', $startDate);
        }

        if ($endDate = $request->get('end_date')) {
            $query->whereDate('date', '<=', $endDate);
        }

        if ($search = trim((string) $request->get('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('reference_number', 'like', "%{$search}%")
                  ->orWhere('note', 'like', "%{$search}%");
            });
        }

        $perPage = max(1, min(100, (int) $request->get('per_page', 15)));
        return $this->sendPaginated($query->latest('date')->latest('id')->paginate($perPage), 'Journal entries retrieved successfully.');
    }

    public function storeJournalEntry(Request $request): JsonResponse
    {
        $this->authorize('*accountant');

        $validator = Validator::make($request->all(), [
            'date' => ['required', 'date'],
            'reference_number' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:2'],
            'items.*.chart_of_account_id' => ['required', 'exists:chart_of_accounts,id'],
            'items.*.debit' => ['nullable', 'numeric', 'min:0'],
            'items.*.credit' => ['nullable', 'numeric', 'min:0'],
            'items.*.description' => ['nullable', 'string', 'max:255'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $validated = $validator->validated();

        try {
            $entry = app(JournalService::class)->postEntry([
                'date' => $validated['date'],
                'reference_number' => $validated['reference_number'] ?? null,
                'note' => $validated['note'] ?? null,
                'created_by' => $request->user()->id,
            ], $validated['items']);

            $entry->load(['items.chartOfAccount:id,code,name,type', 'period:id,name', 'creator:id,name']);
            return $this->sendResponse($entry, 'Journal entry posted successfully.', 201);
        } catch (\Throwable $e) {
            return $this->sendError($e->getMessage(), [], 422);
        }
    }

    public function showJournalEntry(JournalEntry $journalEntry): JsonResponse
    {
        $this->authorize('*accountant');

        $journalEntry->load(['items.chartOfAccount:id,code,name,type', 'period:id,name', 'creator:id,name']);
        return $this->sendResponse($journalEntry, 'Journal entry retrieved successfully.');
    }

    public function destroyJournalEntry(JournalEntry $journalEntry): JsonResponse
    {
        $this->authorize('*accountant');

        app(JournalService::class)->deleteEntry($journalEntry->id);
        return $this->sendResponse(null, 'Journal entry deleted successfully.');
    }

    // =========================================================================
    // 3. Salaries & Accounting Periods
    // =========================================================================

    public function salaries(Request $request): JsonResponse
    {
        $this->authorize('*accountant');

        $query = Salary::with(['user:id,name,email,designation', 'creator:id,name']);

        if ($month = $request->get('month')) {
            $query->where('month', $month);
        }

        if ($status = $request->get('payment_status')) {
            $query->where('payment_status', $status);
        }

        if ($search = trim((string) $request->get('search'))) {
            $query->where('employee_name', 'like', "%{$search}%");
        }

        $summary = [
            'total_net_salary' => (float) (clone $query)->sum('net_salary'),
            'total_paid' => (float) (clone $query)->sum('paid_amount'),
            'pending_count' => (clone $query)->where('payment_status', 'pending')->count(),
        ];

        $perPage = max(1, min(100, (int) $request->get('per_page', 15)));
        return $this->sendPaginated($query->latest('id')->paginate($perPage), 'Salaries retrieved successfully.', 200, ['summary' => $summary]);
    }

    public function markSalaryPaid(Request $request, Salary $salary): JsonResponse
    {
        $this->authorize('*accountant');

        $validator = Validator::make($request->all(), [
            'payment_date' => ['required', 'date'],
            'payment_method' => ['required', Rule::in(['cash', 'bank_transfer', 'mobile_banking', 'cheque'])],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'transaction_id' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $validated = $validator->validated();

        $salary->update([
            'payment_status' => 'paid',
            'paid_amount' => $salary->net_salary,
            'payment_date' => $validated['payment_date'],
            'payment_method' => $validated['payment_method'],
            'bank_name' => $validated['bank_name'] ?? null,
            'transaction_id' => $validated['transaction_id'] ?? null,
            'notes' => $validated['notes'] ?? $salary->notes,
        ]);

        app(JournalService::class)->syncSalaryJournal($salary);

        return $this->sendResponse($salary->fresh(), 'Salary marked as paid and Journal Voucher posted.');
    }

    public function periods(): JsonResponse
    {
        $this->authorize('*accountant');

        $periods = AccountingPeriod::orderByDesc('start_date')->get();
        return $this->sendResponse($periods, 'Accounting periods retrieved successfully.');
    }

    // =========================================================================
    // 4. Financial Reports (Trial Balance & Income Statement)
    // =========================================================================

    public function trialBalance(Request $request): JsonResponse
    {
        $this->authorize('*accountant');

        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');

        $rows = JournalEntryItem::query()
            ->select(
                'chart_of_account_id',
                DB::raw('SUM(debit) as total_debit'),
                DB::raw('SUM(credit) as total_credit')
            )
            ->whereHas('journalEntry', function ($q) use ($startDate, $endDate) {
                if ($startDate) $q->whereDate('date', '>=', $startDate);
                if ($endDate) $q->whereDate('date', '<=', $endDate);
            })
            ->groupBy('chart_of_account_id')
            ->with('chartOfAccount:id,code,name,type')
            ->get()
            ->map(function ($row) {
                $debit = (float) $row->total_debit;
                $credit = (float) $row->total_credit;
                return [
                    'account_id' => $row->chart_of_account_id,
                    'code' => $row->chartOfAccount?->code,
                    'name' => $row->chartOfAccount?->name,
                    'type' => $row->chartOfAccount?->type,
                    'debit' => round($debit, 2),
                    'credit' => round($credit, 2),
                    'balance' => round($debit - $credit, 2),
                ];
            });

        return $this->sendResponse([
            'rows' => $rows,
            'totals' => [
                'debit' => round($rows->sum('debit'), 2),
                'credit' => round($rows->sum('credit'), 2),
            ],
        ], 'Trial balance retrieved successfully.');
    }

    public function incomeStatement(Request $request): JsonResponse
    {
        $this->authorize('*accountant');

        $startDate = $request->get('start_date');
        $endDate = $request->get('end_date');

        $items = JournalEntryItem::query()
            ->select(
                'chart_of_account_id',
                DB::raw('SUM(debit) as total_debit'),
                DB::raw('SUM(credit) as total_credit')
            )
            ->whereHas('journalEntry', function ($q) use ($startDate, $endDate) {
                if ($startDate) $q->whereDate('date', '>=', $startDate);
                if ($endDate) $q->whereDate('date', '<=', $endDate);
            })
            ->whereHas('chartOfAccount', fn($q) => $q->whereIn('type', ['revenue', 'expense']))
            ->groupBy('chart_of_account_id')
            ->with('chartOfAccount:id,code,name,type')
            ->get();

        $revenues = [];
        $expenses = [];
        $totalRevenue = 0.0;
        $totalExpense = 0.0;

        foreach ($items as $row) {
            $type = $row->chartOfAccount?->type;
            if ($type === 'revenue') {
                $amount = round((float) $row->total_credit - (float) $row->total_debit, 2);
                $totalRevenue += $amount;
                $revenues[] = ['code' => $row->chartOfAccount->code, 'name' => $row->chartOfAccount->name, 'amount' => $amount];
            } elseif ($type === 'expense') {
                $amount = round((float) $row->total_debit - (float) $row->total_credit, 2);
                $totalExpense += $amount;
                $expenses[] = ['code' => $row->chartOfAccount->code, 'name' => $row->chartOfAccount->name, 'amount' => $amount];
            }
        }

        return $this->sendResponse([
            'revenues' => $revenues,
            'expenses' => $expenses,
            'total_revenue' => round($totalRevenue, 2),
            'total_expense' => round($totalExpense, 2),
            'net_profit' => round($totalRevenue - $totalExpense, 2),
        ], 'Income statement retrieved successfully.');
    }

    public function toggleChartOfAccountStatus(ChartOfAccount $account): JsonResponse
    {
        $this->authorize('*accountant');
        $account->update(['is_active' => !$account->is_active]);

        return $this->sendResponse($account->fresh(), 'Chart of account status updated.');
    }

    public function balanceSheet(Request $request): JsonResponse
    {
        $this->authorize('*accountant');

        $asOf = $request->get('as_of_date', now()->toDateString());
        $items = JournalEntryItem::select(
            'chart_of_account_id',
            DB::raw('SUM(debit) as total_debit'),
            DB::raw('SUM(credit) as total_credit')
        )
            ->whereHas('journalEntry', fn ($q) => $q->whereDate('entry_date', '<=', $asOf))
            ->groupBy('chart_of_account_id')
            ->with('chartOfAccount:id,code,name,type')
            ->get();

        $assets = [];
        $liabilities = [];
        $equity = [];
        $totalAssets = 0;
        $totalLiabilities = 0;
        $totalEquity = 0;

        foreach ($items as $row) {
            $type = $row->chartOfAccount?->type;
            if ($type === 'asset') {
                $amount = round((float) $row->total_debit - (float) $row->total_credit, 2);
                $totalAssets += $amount;
                $assets[] = ['code' => $row->chartOfAccount->code, 'name' => $row->chartOfAccount->name, 'amount' => $amount];
            } elseif ($type === 'liability') {
                $amount = round((float) $row->total_credit - (float) $row->total_debit, 2);
                $totalLiabilities += $amount;
                $liabilities[] = ['code' => $row->chartOfAccount->code, 'name' => $row->chartOfAccount->name, 'amount' => $amount];
            } elseif ($type === 'equity') {
                $amount = round((float) $row->total_credit - (float) $row->total_debit, 2);
                $totalEquity += $amount;
                $equity[] = ['code' => $row->chartOfAccount->code, 'name' => $row->chartOfAccount->name, 'amount' => $amount];
            }
        }

        return $this->sendResponse([
            'as_of_date' => $asOf,
            'assets' => $assets,
            'liabilities' => $liabilities,
            'equity' => $equity,
            'total_assets' => round($totalAssets, 2),
            'total_liabilities' => round($totalLiabilities, 2),
            'total_equity' => round($totalEquity, 2),
        ], 'Balance sheet retrieved successfully.');
    }

    public function cashflowSummary(Request $request): JsonResponse
    {
        $this->authorize('*accountant');

        $from = $request->get('from_date', now()->startOfMonth()->toDateString());
        $to = $request->get('to_date', now()->toDateString());

        $totals = JournalEntryItem::whereHas('journalEntry', function ($q) use ($from, $to) {
            $q->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to);
        })
            ->whereHas('chartOfAccount', fn ($q) => $q->where('type', 'asset'))
            ->selectRaw('COALESCE(SUM(debit), 0) as inflows, COALESCE(SUM(credit), 0) as outflows')
            ->first();

        $inflows = round((float) ($totals->inflows ?? 0), 2);
        $outflows = round((float) ($totals->outflows ?? 0), 2);

        return $this->sendResponse([
            'from_date' => $from,
            'to_date' => $to,
            'inflows' => $inflows,
            'outflows' => $outflows,
            'net_cashflow' => round($inflows - $outflows, 2),
        ], 'Cashflow summary retrieved successfully.');
    }

    // =========================================================================
    // 6. Accounting Periods CRUD
    // =========================================================================

    public function storePeriod(Request $request): JsonResponse
    {
        $this->authorize('*accountant');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'status' => ['nullable', 'in:open,closed'],
        ]);

        $period = AccountingPeriod::create([
            'name' => $validated['name'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'status' => $validated['status'] ?? 'open',
        ]);

        return $this->sendResponse($period, 'Accounting period created successfully.', 201);
    }

    public function updatePeriod(Request $request, AccountingPeriod $period): JsonResponse
    {
        $this->authorize('*accountant');
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'start_date' => ['sometimes', 'required', 'date'],
            'end_date' => ['sometimes', 'required', 'date'],
            'status' => ['nullable', 'in:open,closed'],
        ]);

        $period->update($validated);

        return $this->sendResponse($period->fresh(), 'Accounting period updated successfully.');
    }

    public function destroyPeriod(AccountingPeriod $period): JsonResponse
    {
        $this->authorize('*accountant');
        $period->delete();

        return $this->sendResponse(null, 'Accounting period deleted successfully.');
    }

    // =========================================================================
    // 7. Budgets CRUD
    // =========================================================================

    public function budgets(Request $request): JsonResponse
    {
        $this->authorize('*accountant');
        $budgets = Budget::with('chartOfAccount:id,code,name,type')->latest('id')->get();

        return $this->sendResponse($budgets, 'Budgets retrieved successfully.');
    }

    public function storeBudget(Request $request): JsonResponse
    {
        $this->authorize('*accountant');
        $validated = $request->validate([
            'chart_of_account_id' => ['required', 'exists:chart_of_accounts,id'],
            'fiscal_year' => ['required', 'string', 'max:20'],
            'allocated_amount' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ]);

        $budget = Budget::create($validated);

        return $this->sendResponse($budget->load('chartOfAccount:id,code,name,type'), 'Budget created successfully.', 201);
    }

    public function updateBudget(Request $request, Budget $budget): JsonResponse
    {
        $this->authorize('*accountant');
        $validated = $request->validate([
            'chart_of_account_id' => ['sometimes', 'required', 'exists:chart_of_accounts,id'],
            'fiscal_year' => ['sometimes', 'required', 'string', 'max:20'],
            'allocated_amount' => ['sometimes', 'required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ]);

        $budget->update($validated);

        return $this->sendResponse($budget->fresh()->load('chartOfAccount:id,code,name,type'), 'Budget updated successfully.');
    }

    public function destroyBudget(Budget $budget): JsonResponse
    {
        $this->authorize('*accountant');
        $budget->delete();

        return $this->sendResponse(null, 'Budget deleted successfully.');
    }

    // =========================================================================
    // 8. Salaries CRUD & Bulk Payroll
    // =========================================================================

    public function storeSalary(Request $request): JsonResponse
    {
        $this->authorize('*accountant');
        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'month' => ['required', 'string', 'max:20'],
            'basic_salary' => ['required', 'numeric', 'min:0'],
            'allowances' => ['nullable', 'numeric', 'min:0'],
            'deductions' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ]);

        $allowances = (float) ($validated['allowances'] ?? 0);
        $deductions = (float) ($validated['deductions'] ?? 0);
        $netSalary = round((float) $validated['basic_salary'] + $allowances - $deductions, 2);

        $salary = Salary::create([
            'user_id' => $validated['user_id'],
            'month' => $validated['month'],
            'basic_salary' => $validated['basic_salary'],
            'allowances' => $allowances,
            'deductions' => $deductions,
            'net_salary' => $netSalary,
            'paid_amount' => 0,
            'payment_status' => 'unpaid',
            'notes' => $validated['notes'] ?? null,
        ]);

        return $this->sendResponse($salary->load('user:id,name,email'), 'Salary created successfully.', 201);
    }

    public function showSalary(Salary $salary): JsonResponse
    {
        $this->authorize('*accountant');

        return $this->sendResponse($salary->load('user:id,name,email'), 'Salary retrieved successfully.');
    }

    public function updateSalary(Request $request, Salary $salary): JsonResponse
    {
        $this->authorize('*accountant');
        $validated = $request->validate([
            'basic_salary' => ['sometimes', 'required', 'numeric', 'min:0'],
            'allowances' => ['nullable', 'numeric', 'min:0'],
            'deductions' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
        ]);

        $basic = (float) ($validated['basic_salary'] ?? $salary->basic_salary);
        $allowances = (float) ($validated['allowances'] ?? $salary->allowances ?? 0);
        $deductions = (float) ($validated['deductions'] ?? $salary->deductions ?? 0);

        $salary->update(array_merge($validated, [
            'net_salary' => round($basic + $allowances - $deductions, 2),
        ]));

        return $this->sendResponse($salary->fresh()->load('user:id,name,email'), 'Salary updated successfully.');
    }

    public function destroySalary(Salary $salary): JsonResponse
    {
        $this->authorize('*accountant');
        $salary->delete();

        return $this->sendResponse(null, 'Salary deleted successfully.');
    }

    public function payrollPreview(Request $request): JsonResponse
    {
        $this->authorize('*accountant');
        $month = $request->get('month', now()->format('Y-m'));

        $existingUserIds = Salary::where('month', $month)->pluck('user_id')->toArray();
        $staff = User::whereNotIn('id', $existingUserIds)
            ->select('id', 'name', 'email')
            ->orderBy('name')
            ->get();

        return $this->sendResponse([
            'month' => $month,
            'eligible_staff' => $staff,
        ], 'Payroll preview retrieved successfully.');
    }

    public function bulkStoreSalaries(Request $request): JsonResponse
    {
        $this->authorize('*accountant');
        $validated = $request->validate([
            'month' => ['required', 'string', 'max:20'],
            'salaries' => ['required', 'array', 'min:1'],
            'salaries.*.user_id' => ['required', 'exists:users,id'],
            'salaries.*.basic_salary' => ['required', 'numeric', 'min:0'],
            'salaries.*.allowances' => ['nullable', 'numeric', 'min:0'],
            'salaries.*.deductions' => ['nullable', 'numeric', 'min:0'],
        ]);

        $created = [];
        foreach ($validated['salaries'] as $row) {
            $allowances = (float) ($row['allowances'] ?? 0);
            $deductions = (float) ($row['deductions'] ?? 0);
            $created[] = Salary::create([
                'user_id' => $row['user_id'],
                'month' => $validated['month'],
                'basic_salary' => $row['basic_salary'],
                'allowances' => $allowances,
                'deductions' => $deductions,
                'net_salary' => round((float) $row['basic_salary'] + $allowances - $deductions, 2),
                'paid_amount' => 0,
                'payment_status' => 'unpaid',
            ]);
        }

        return $this->sendResponse($created, 'Bulk salaries created successfully.', 201);
    }

    public function bulkPaySalaries(Request $request): JsonResponse
    {
        $this->authorize('*accountant');
        $validated = $request->validate([
            'salary_ids' => ['required', 'array', 'min:1'],
            'salary_ids.*' => ['required', 'exists:salaries,id'],
        ]);

        $salaries = Salary::whereIn('id', $validated['salary_ids'])->get();
        foreach ($salaries as $salary) {
            $salary->update([
                'paid_amount' => $salary->net_salary,
                'payment_status' => 'paid',
            ]);
        }

        return $this->sendResponse([
            'paid_count' => $salaries->count(),
        ], 'Bulk salaries marked as paid.');
    }

    // =========================================================================
    // 9. Bank Reconciliations
    // =========================================================================

    public function reconciliations(Request $request): JsonResponse
    {
        $this->authorize('*accountant');
        $reconciliations = BankReconciliation::with('account:id,name')->latest('id')->get();

        return $this->sendResponse($reconciliations, 'Bank reconciliations retrieved successfully.');
    }

    public function storeReconciliation(Request $request): JsonResponse
    {
        $this->authorize('*accountant');
        $validated = $request->validate([
            'account_id' => ['required', 'exists:office_accounts,id'],
            'statement_date' => ['required', 'date'],
            'statement_balance' => ['required', 'numeric'],
            'notes' => ['nullable', 'string'],
        ]);

        $reconciliation = BankReconciliation::create([
            'account_id' => $validated['account_id'],
            'statement_date' => $validated['statement_date'],
            'statement_balance' => $validated['statement_balance'],
            'book_balance' => 0,
            'status' => 'open',
            'notes' => $validated['notes'] ?? null,
            'created_by' => auth()->id(),
        ]);

        return $this->sendResponse($reconciliation->load('account:id,name'), 'Bank reconciliation created successfully.', 201);
    }

    public function showReconciliation(BankReconciliation $reconciliation): JsonResponse
    {
        $this->authorize('*accountant');

        return $this->sendResponse(
            $reconciliation->load(['account:id,name', 'items']),
            'Bank reconciliation retrieved successfully.'
        );
    }

    public function destroyReconciliation(BankReconciliation $reconciliation): JsonResponse
    {
        $this->authorize('*accountant');
        $reconciliation->delete();

        return $this->sendResponse(null, 'Bank reconciliation deleted successfully.');
    }

    public function matchReconciliationItem(Request $request, BankReconciliation $reconciliation): JsonResponse
    {
        $this->authorize('*accountant');
        $validated = $request->validate([
            'item_id' => ['required', 'exists:bank_reconciliation_items,id'],
        ]);

        $item = BankReconciliationItem::where('bank_reconciliation_id', $reconciliation->id)
            ->findOrFail($validated['item_id']);
        $item->is_matched = true;
        $item->save();

        return $this->sendResponse($item->fresh(), 'Reconciliation item matched.');
    }

    public function unmatchReconciliationItem(Request $request, BankReconciliation $reconciliation): JsonResponse
    {
        $this->authorize('*accountant');
        $validated = $request->validate([
            'item_id' => ['required', 'exists:bank_reconciliation_items,id'],
        ]);

        $item = BankReconciliationItem::where('bank_reconciliation_id', $reconciliation->id)
            ->findOrFail($validated['item_id']);
        $item->is_matched = false;
        $item->save();

        return $this->sendResponse($item->fresh(), 'Reconciliation item unmatched.');
    }

    public function closeReconciliation(BankReconciliation $reconciliation): JsonResponse
    {
        $this->authorize('*accountant');
        $reconciliation->update(['status' => 'closed']);

        return $this->sendResponse($reconciliation->fresh(), 'Bank reconciliation closed.');
    }
}
