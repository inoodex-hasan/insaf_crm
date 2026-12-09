<?php

namespace App\Services;

use App\Models\{AccountingPeriod, ChartOfAccount, Expense, JournalEntry, JournalEntryItem, OfficeAccount, Payment, Salary};
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class JournalService
{
    /**
     * Post a balanced double-entry Journal Voucher.
     *
     * @param array $header ['date', 'note', 'reference_number'?, 'application_id'?, 'created_by'?, 'status'?]
     * @param array $lines  [['chart_of_account_id', 'debit', 'credit', 'description'?], ...]
     */
    public function postEntry(array $header, array $lines): JournalEntry
    {
        $this->validateLines($lines);

        return DB::transaction(function () use ($header, $lines) {
            $date = Carbon::parse($header['date'] ?? now())->toDateString();
            $periodId = $header['period_id'] ?? $this->resolvePeriodId($date);
            $referenceNumber = $header['reference_number'] ?? $this->generateReferenceNumber($date);

            $entry = JournalEntry::create([
                'period_id' => $periodId,
                'application_id' => $header['application_id'] ?? null,
                'date' => $date,
                'reference_number' => $referenceNumber,
                'note' => $header['note'] ?? null,
                'status' => $header['status'] ?? 'posted',
                'created_by' => $header['created_by'] ?? auth()->id(),
            ]);

            foreach ($lines as $line) {
                JournalEntryItem::create([
                    'journal_entry_id' => $entry->id,
                    'chart_of_account_id' => $line['chart_of_account_id'],
                    'debit' => round((float) ($line['debit'] ?? 0), 2),
                    'credit' => round((float) ($line['credit'] ?? 0), 2),
                    'description' => $line['description'] ?? null,
                ]);
            }

            return $entry->load('items');
        });
    }

    /**
     * Update an existing Journal Voucher's header and replace its lines, or create a new one if missing.
     */
    public function updateOrReplaceEntry(?int $existingEntryId, array $header, array $lines): JournalEntry
    {
        $this->validateLines($lines);

        return DB::transaction(function () use ($existingEntryId, $header, $lines) {
            $entry = $existingEntryId ? JournalEntry::find($existingEntryId) : null;

            if (!$entry) {
                return $this->postEntry($header, $lines);
            }

            $date = Carbon::parse($header['date'] ?? $entry->date)->toDateString();
            $periodId = $header['period_id'] ?? $this->resolvePeriodId($date) ?? $entry->period_id;

            $entry->update([
                'period_id' => $periodId,
                'application_id' => $header['application_id'] ?? $entry->application_id,
                'date' => $date,
                'note' => $header['note'] ?? $entry->note,
                'status' => $header['status'] ?? $entry->status,
            ]);

            $entry->items()->delete();

            foreach ($lines as $line) {
                JournalEntryItem::create([
                    'journal_entry_id' => $entry->id,
                    'chart_of_account_id' => $line['chart_of_account_id'],
                    'debit' => round((float) ($line['debit'] ?? 0), 2),
                    'credit' => round((float) ($line['credit'] ?? 0), 2),
                    'description' => $line['description'] ?? null,
                ]);
            }

            return $entry->load('items');
        });
    }

    /**
     * Delete a Journal Voucher and its line items safely.
     */
    public function deleteEntry(?int $journalEntryId): void
    {
        if (!$journalEntryId) {
            return;
        }

        DB::transaction(function () use ($journalEntryId) {
            $entry = JournalEntry::find($journalEntryId);
            if ($entry) {
                $entry->items()->delete();
                $entry->delete();
            }
        });
    }

    /**
     * Automatically create or update the Journal Voucher for an Expense.
     */
    public function syncExpenseJournal(Expense $expense): ?JournalEntry
    {
        $amount = (float) $expense->amount;
        if ($amount <= 0) {
            return null;
        }

        $expenseCoaId = $expense->chart_of_account_id
            ?? $this->resolveAccountByCode('51005', 'expense')?->id;

        $assetCoa = $this->resolveAssetAccount($expense->office_account_id);

        if (!$expenseCoaId || !$assetCoa) {
            return null;
        }

        $description = $expense->title ?: ($expense->description ?: "Expense #{$expense->id}");

        $entry = $this->updateOrReplaceEntry(
            $expense->journal_entry_id,
            [
                'date' => $expense->expense_date ?? now(),
                'note' => "Auto-JV: Expense - {$description}",
                'created_by' => $expense->created_by ?? auth()->id(),
            ],
            [
                [
                    'chart_of_account_id' => $expenseCoaId,
                    'debit' => $amount,
                    'credit' => 0,
                    'description' => $description,
                ],
                [
                    'chart_of_account_id' => $assetCoa->id,
                    'debit' => 0,
                    'credit' => $amount,
                    'description' => "Paid via {$assetCoa->name}",
                ],
            ]
        );

        if ($expense->journal_entry_id !== $entry->id) {
            $expense->update(['journal_entry_id' => $entry->id]);
        }

        return $entry;
    }

    /**
     * Automatically create or update the Journal Voucher for a direct Salary payment.
     */
    public function syncSalaryJournal(Salary $salary): ?JournalEntry
    {
        $amount = (float) $salary->paid_amount;
        if ($amount <= 0 || !in_array($salary->payment_status, ['paid', 'partial'])) {
            return null;
        }

        $salaryCoa = $this->resolveAccountByCode('51003', 'expense');
        $assetCoa = $this->resolveAssetAccount(null);

        if (!$salaryCoa || !$assetCoa) {
            return null;
        }

        $description = "Salary Payment - {$salary->employee_name} ({$salary->month})";

        $entry = $this->updateOrReplaceEntry(
            $salary->journal_entry_id,
            [
                'date' => $salary->payment_date ?? now(),
                'note' => "Auto-JV: {$description}",
                'created_by' => $salary->created_by ?? auth()->id(),
            ],
            [
                [
                    'chart_of_account_id' => $salaryCoa->id,
                    'debit' => $amount,
                    'credit' => 0,
                    'description' => $description,
                ],
                [
                    'chart_of_account_id' => $assetCoa->id,
                    'debit' => 0,
                    'credit' => $amount,
                    'description' => "Paid via {$assetCoa->name}",
                ],
            ]
        );

        if ($salary->journal_entry_id !== $entry->id) {
            $salary->update(['journal_entry_id' => $entry->id]);
        }

        return $entry;
    }

    /**
     * Automatically create or update the Journal Voucher for a Student Payment.
     */
    public function syncPaymentJournal(Payment $payment): ?JournalEntry
    {
        $amount = (float) $payment->amount;
        if ($amount <= 0 || $payment->payment_status !== 'completed') {
            if ($payment->journal_entry_id) {
                $this->deleteEntry($payment->journal_entry_id);
                $payment->update(['journal_entry_id' => null]);
            }
            return null;
        }

        $assetCoa = $this->resolveAssetAccount($payment->office_account_id);
        $incomeCoa = $this->resolveAccountByCode('41001', 'revenue');

        if (!$assetCoa || !$incomeCoa) {
            return null;
        }

        $studentName = $payment->student?->full_name ?? 'Student';
        $receipt = $payment->receipt_number ?: "#{$payment->id}";

        $entry = $this->updateOrReplaceEntry(
            $payment->journal_entry_id,
            [
                'application_id' => $payment->application_id,
                'date' => $payment->payment_date ?? now(),
                'note' => "Auto-JV: Student Payment {$receipt} ({$studentName})",
                'created_by' => $payment->collected_by ?? auth()->id(),
            ],
            [
                [
                    'chart_of_account_id' => $assetCoa->id,
                    'debit' => $amount,
                    'credit' => 0,
                    'description' => "Payment received in {$assetCoa->name} ({$receipt})",
                ],
                [
                    'chart_of_account_id' => $incomeCoa->id,
                    'debit' => 0,
                    'credit' => $amount,
                    'description' => "Student Fee Income: {$studentName}",
                ],
            ]
        );

        if ($payment->journal_entry_id !== $entry->id) {
            $payment->update(['journal_entry_id' => $entry->id]);
        }

        return $entry;
    }

    /**
     * Resolve the Asset Chart of Account for a given OfficeAccount (falls back to 10001 Office Cash).
     */
    public function resolveAssetAccount(?int $officeAccountId = null): ?ChartOfAccount
    {
        if ($officeAccountId) {
            $officeAccount = OfficeAccount::find($officeAccountId);
            if ($officeAccount && $officeAccount->chart_of_account_id) {
                $coa = ChartOfAccount::find($officeAccount->chart_of_account_id);
                if ($coa) {
                    return $coa;
                }
            }
        }

        return ChartOfAccount::where('code', '10001')->first()
            ?? ChartOfAccount::where('type', 'asset')->where('is_active', true)->first();
    }

    /**
     * Resolve a Chart of Account by its code, with a type fallback.
     */
    public function resolveAccountByCode(string $code, string $fallbackType = 'expense'): ?ChartOfAccount
    {
        return ChartOfAccount::where('code', $code)->first()
            ?? ChartOfAccount::where('type', $fallbackType)->where('is_active', true)->first();
    }

    /**
     * Resolve the open AccountingPeriod for a given date.
     */
    protected function resolvePeriodId(string $date): ?int
    {
        $period = AccountingPeriod::where('status', 'open')
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->first();

        if (!$period) {
            $period = AccountingPeriod::where('status', 'open')->latest('start_date')->first();
        }

        return $period?->id;
    }

    /**
     * Generate a unique sequential reference number (JV-YYYYMM-XXXX).
     */
    protected function generateReferenceNumber(string $date): string
    {
        $prefix = 'JV-' . Carbon::parse($date)->format('Ym') . '-';
        $latest = JournalEntry::where('reference_number', 'like', $prefix . '%')
            ->orderByDesc('id')
            ->value('reference_number');

        $nextSeq = 1;
        if ($latest && preg_match('/-(\d+)$/', $latest, $matches)) {
            $nextSeq = ((int) $matches[1]) + 1;
        }

        return $prefix . str_pad((string) $nextSeq, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Ensure double-entry lines are balanced and positive.
     */
    protected function validateLines(array $lines): void
    {
        if (count($lines) < 2) {
            throw new InvalidArgumentException('A journal entry must have at least 2 lines.');
        }

        $totalDebit = 0.0;
        $totalCredit = 0.0;

        foreach ($lines as $line) {
            $totalDebit += round((float) ($line['debit'] ?? 0), 2);
            $totalCredit += round((float) ($line['credit'] ?? 0), 2);
        }

        if ($totalDebit <= 0 || abs($totalDebit - $totalCredit) > 0.01) {
            throw new InvalidArgumentException("Journal entry is unbalanced (Debit: {$totalDebit}, Credit: {$totalCredit}).");
        }
    }
}
