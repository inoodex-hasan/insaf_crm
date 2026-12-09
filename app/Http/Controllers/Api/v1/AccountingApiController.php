<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\{AccountingPeriod, ChartOfAccount, JournalEntry, JournalEntryItem, Salary};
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
}
