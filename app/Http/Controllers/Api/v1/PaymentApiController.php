<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\{Application, Payment, Setting};
use App\Services\JournalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\{Request, Response};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\Rule;
use Mpdf\Mpdf;

class PaymentApiController extends BaseApiController
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('*accountant');

        $query = Payment::with(['student:id,first_name,last_name,phone', 'application:id,application_id', 'invoice:id,invoice_number', 'account:id,account_name,account_type', 'collector:id,name']);

        if ($search = trim((string) $request->get('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('receipt_number', 'like', "%{$search}%")
                  ->orWhere('notes', 'like', "%{$search}%")
                  ->orWhereHas('student', function ($sq) use ($search) {
                      $sq->where('first_name', 'like', "%{$search}%")
                         ->orWhere('last_name', 'like', "%{$search}%")
                         ->orWhere('phone', 'like', "%{$search}%");
                  });
            });
        }

        if ($studentId = $request->get('student_id')) {
            $query->where('student_id', $studentId);
        }

        if ($applicationId = $request->get('application_id')) {
            $query->where('application_id', $applicationId);
        }

        if ($status = $request->get('payment_status')) {
            $query->where('payment_status', $status);
        }

        if ($type = $request->get('payment_type')) {
            $query->where('payment_type', $type);
        }

        if ($startDate = $request->get('start_date')) {
            $query->whereDate('payment_date', '>=', $startDate);
        }

        if ($endDate = $request->get('end_date')) {
            $query->whereDate('payment_date', '<=', $endDate);
        }

        $summary = [
            'total_amount' => (float) (clone $query)->sum('amount'),
            'completed_amount' => (float) (clone $query)->where('payment_status', 'completed')->sum('amount'),
            'pending_amount' => (float) (clone $query)->where('payment_status', 'pending')->sum('amount'),
        ];

        $perPage = max(1, min(100, (int) $request->get('per_page', 15)));
        $payments = $query->latest('id')->paginate($perPage);

        return $this->sendPaginated($payments, 'Payments retrieved successfully.', 200, ['summary' => $summary]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('*accountant');

        $validator = Validator::make($request->all(), [
            'application_id' => ['required', 'exists:applications,id'],
            'invoice_id' => ['nullable', 'exists:invoices,id'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'payment_type' => ['required', Rule::in(['advance', 'partial', 'final'])],
            'payment_date' => ['nullable', 'date'],
            'receipt_number' => ['nullable', 'string', 'max:50'],
            'payment_status' => ['required', Rule::in(['pending', 'completed'])],
            'office_account_id' => ['nullable', 'exists:office_accounts,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $validated = $validator->validated();
        $application = Application::findOrFail($validated['application_id']);

        $validated['student_id'] = $application->student_id;
        $validated['collected_by'] = $request->user()->id;
        $validated['payment_date'] = $validated['payment_date'] ?? now()->toDateString();

        if (empty($validated['receipt_number'])) {
            $prefix = 'REC-' . now()->format('Ymd') . '-';
            $last = Payment::where('receipt_number', 'like', $prefix . '%')->orderByDesc('id')->value('receipt_number');
            $seq = ($last && preg_match('/-(\d+)$/', $last, $m)) ? ((int) $m[1] + 1) : 1;
            $validated['receipt_number'] = $prefix . str_pad((string) $seq, 4, '0', STR_PAD_LEFT);
        }

        DB::beginTransaction();
        try {
            $payment = Payment::create($validated);
            app(JournalService::class)->syncPaymentJournal($payment);
            DB::commit();

            $payment->load(['student:id,first_name,last_name,phone', 'application:id,application_id', 'invoice:id,invoice_number', 'account:id,account_name,account_type', 'collector:id,name']);

            return $this->sendResponse($payment, 'Payment recorded successfully.', 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->sendError('Failed to record payment: ' . $e->getMessage(), [], 500);
        }
    }

    public function show(Payment $payment): JsonResponse
    {
        $this->authorize('*accountant');

        $payment->load(['student:id,first_name,last_name,phone', 'application:id,application_id', 'invoice:id,invoice_number,notes', 'account:id,account_name,account_type', 'collector:id,name']);

        return $this->sendResponse($payment, 'Payment details retrieved successfully.');
    }

    public function update(Request $request, Payment $payment): JsonResponse
    {
        $this->authorize('*accountant');

        $validator = Validator::make($request->all(), [
            'application_id' => ['sometimes', 'required', 'exists:applications,id'],
            'invoice_id' => ['nullable', 'exists:invoices,id'],
            'amount' => ['sometimes', 'required', 'numeric', 'min:0.01'],
            'payment_type' => ['sometimes', 'required', Rule::in(['advance', 'partial', 'final'])],
            'payment_date' => ['nullable', 'date'],
            'receipt_number' => ['nullable', 'string', 'max:50'],
            'payment_status' => ['sometimes', 'required', Rule::in(['pending', 'completed'])],
            'office_account_id' => ['nullable', 'exists:office_accounts,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $validated = $validator->validated();
        if (isset($validated['application_id'])) {
            $application = Application::findOrFail($validated['application_id']);
            $validated['student_id'] = $application->student_id;
        }

        DB::beginTransaction();
        try {
            $payment->update($validated);
            app(JournalService::class)->syncPaymentJournal($payment);
            DB::commit();

            $payment->load(['student:id,first_name,last_name,phone', 'application:id,application_id', 'invoice:id,invoice_number', 'account:id,account_name,account_type', 'collector:id,name']);

            return $this->sendResponse($payment, 'Payment updated successfully.');
        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->sendError('Failed to update payment: ' . $e->getMessage(), [], 500);
        }
    }

    public function destroy(Payment $payment): JsonResponse
    {
        $this->authorize('*accountant');

        DB::beginTransaction();
        try {
            app(JournalService::class)->deleteEntry($payment->journal_entry_id);
            $payment->delete();
            DB::commit();

            return $this->sendResponse(null, 'Payment deleted successfully.');
        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->sendError('Failed to delete payment: ' . $e->getMessage(), [], 500);
        }
    }

    public function downloadPdf(Payment $payment): Response
    {
        $this->authorize('*accountant');

        $payment->load(['student', 'collector', 'account', 'application.university.country', 'application.course', 'application.intake', 'invoice.payments', 'invoice.items']);
        $settings = Setting::pluck('value', 'key')->all();

        $totalPaid = $payment->invoice ? $payment->invoice->payments->sum('amount') : $payment->amount;
        $remainingBalance = $payment->invoice ? max(0, $payment->invoice->total_amount - $totalPaid) : 0;

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_top' => 0,
            'margin_right' => 0,
            'margin_bottom' => 0,
            'margin_left' => 0,
        ]);
        $mpdf->WriteHTML(view('admin.payments.invoice', compact('payment', 'settings', 'remainingBalance', 'totalPaid'))->render());

        $filename = 'Invoice_' . ($payment->receipt_number ?: $payment->id) . '.pdf';

        return response($mpdf->Output('', 'S'), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
    }
}
