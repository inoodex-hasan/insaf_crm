<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\{Application, Invoice, InvoiceItem};
use Illuminate\Http\JsonResponse;
use Illuminate\Http\{Request, Response};
use Illuminate\Support\Facades\{DB, Validator};
use Mpdf\Mpdf;

class InvoiceApiController extends BaseApiController
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('*consultant|*application|*accountant');

        $query = Invoice::with(['student:id,first_name,last_name,phone', 'application:id,application_id', 'university:id,name', 'items']);

        if ($search = trim((string) $request->get('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('invoice_number', 'like', "%{$search}%")
                  ->orWhereHas('student', function ($sq) use ($search) {
                      $sq->where('first_name', 'like', "%{$search}%")
                         ->orWhere('last_name', 'like', "%{$search}%");
                  });
            });
        }

        if ($studentId = $request->get('student_id')) {
            $query->where('student_id', $studentId);
        }

        if ($applicationId = $request->get('application_id')) {
            $query->where('application_id', $applicationId);
        }

        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }

        $perPage = max(1, min(100, (int) $request->get('per_page', 15)));
        $invoices = $query->latest('id')->paginate($perPage);

        return $this->sendPaginated($invoices, 'Invoices retrieved successfully.');
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('*consultant|*application|*accountant');

        $validator = Validator::make($request->all(), [
            'application_id' => ['required', 'exists:applications,id'],
            'date' => ['required', 'date'],
            'due_date' => ['required', 'date', 'after_or_equal:date'],
            'invoice_number' => ['nullable', 'string', 'max:50', 'unique:invoices,invoice_number'],
            'notes' => ['nullable', 'string'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.chart_of_account_id' => ['required', 'exists:chart_of_accounts,id'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $validated = $validator->validated();
        $application = Application::findOrFail($validated['application_id']);

        DB::beginTransaction();
        try {
            $totalAmount = collect($validated['items'])->sum(fn($i) => (float) $i['quantity'] * (float) $i['unit_price']);

            $invoiceNumber = $validated['invoice_number'] ?? $this->generateInvoiceNumber();

            $invoice = Invoice::create([
                'student_id' => $application->student_id,
                'application_id' => $validated['application_id'],
                'university_id' => $application->university_id,
                'invoice_number' => $invoiceNumber,
                'date' => $validated['date'],
                'due_date' => $validated['due_date'],
                'total_amount' => $totalAmount,
                'status' => 'draft',
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($validated['items'] as $item) {
                $subtotal = (float) $item['quantity'] * (float) $item['unit_price'];
                InvoiceItem::create([
                    'invoice_id' => $invoice->id,
                    'chart_of_account_id' => $item['chart_of_account_id'],
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'subtotal' => $subtotal,
                    'tax_amount' => 0.00,
                    'total' => $subtotal,
                ]);
            }

            if ($totalAmount > 0) {
                $journalService = app(\App\Services\JournalService::class);
                $receivableAccount = $journalService->resolveAccountByCode('1100', 'asset');

                if ($receivableAccount) {
                    $lines = [[
                        'chart_of_account_id' => $receivableAccount->id,
                        'debit' => $totalAmount,
                        'credit' => 0,
                        'description' => 'Invoice ' . $invoice->invoice_number . ' receivable',
                    ]];

                    foreach ($validated['items'] as $item) {
                        $subtotal = (float) $item['quantity'] * (float) $item['unit_price'];
                        if ($subtotal > 0) {
                            $lines[] = [
                                'chart_of_account_id' => $item['chart_of_account_id'],
                                'debit' => 0,
                                'credit' => $subtotal,
                                'description' => $item['description'],
                            ];
                        }
                    }

                    $entry = $journalService->postEntry([
                        'date' => $validated['date'],
                        'reference_number' => $invoice->invoice_number,
                        'note' => 'Auto-posted from API Invoice ' . $invoice->invoice_number,
                    ], $lines);

                    if (\Illuminate\Support\Facades\Schema::hasColumn('invoices', 'journal_entry_id')) {
                        $invoice->update(['journal_entry_id' => $entry->id]);
                    }
                }
            }

            DB::commit();

            $invoice->load(['student:id,first_name,last_name,phone', 'application:id,application_id', 'university:id,name', 'items']);

            return $this->sendResponse($invoice, 'Invoice created successfully.', 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->sendError('Failed to create invoice: ' . $e->getMessage(), [], 500);
        }
    }

    public function show(Invoice $invoice): JsonResponse
    {
        $this->authorize('*consultant|*application|*accountant');

        $invoice->load(['student:id,first_name,last_name,phone', 'application:id,application_id', 'university:id,name', 'items', 'payments']);

        return $this->sendResponse($invoice, 'Invoice details retrieved successfully.');
    }

    public function update(Request $request, Invoice $invoice): JsonResponse
    {
        $this->authorize('*consultant|*application|*accountant');

        $validator = Validator::make($request->all(), [
            'date' => ['sometimes', 'required', 'date'],
            'due_date' => ['sometimes', 'required', 'date'],
            'status' => ['sometimes', 'required', 'string', 'in:draft,sent,paid,partial,cancelled'],
            'notes' => ['nullable', 'string'],
            'items' => ['sometimes', 'required', 'array', 'min:1'],
            'items.*.chart_of_account_id' => ['required_with:items', 'exists:chart_of_accounts,id'],
            'items.*.description' => ['required_with:items', 'string', 'max:255'],
            'items.*.quantity' => ['required_with:items', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['required_with:items', 'numeric', 'min:0'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $validated = $validator->validated();

        DB::beginTransaction();
        try {
            $updateData = array_intersect_key($validated, array_flip(['date', 'due_date', 'status', 'notes']));

            if (isset($validated['items'])) {
                $updateData['total_amount'] = collect($validated['items'])->sum(fn($i) => (float) $i['quantity'] * (float) $i['unit_price']);
                $invoice->items()->delete();
                foreach ($validated['items'] as $item) {
                    $subtotal = (float) $item['quantity'] * (float) $item['unit_price'];
                    InvoiceItem::create([
                        'invoice_id' => $invoice->id,
                        'chart_of_account_id' => $item['chart_of_account_id'],
                        'description' => $item['description'],
                        'quantity' => $item['quantity'],
                        'unit_price' => $item['unit_price'],
                        'subtotal' => $subtotal,
                        'tax_amount' => 0.00,
                        'total' => $subtotal,
                    ]);
                }
            }

            $invoice->update($updateData);
            DB::commit();

            $invoice->load(['student:id,first_name,last_name,phone', 'application:id,application_id', 'university:id,name', 'items']);

            return $this->sendResponse($invoice, 'Invoice updated successfully.');
        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->sendError('Failed to update invoice: ' . $e->getMessage(), [], 500);
        }
    }

    public function destroy(Invoice $invoice): JsonResponse
    {
        $this->authorize('*consultant|*application|*accountant');

        DB::beginTransaction();
        try {
            $invoice->items()->delete();
            $invoice->delete();
            DB::commit();

            return $this->sendResponse(null, 'Invoice deleted successfully.');
        } catch (\Throwable $e) {
            DB::rollBack();
            return $this->sendError('Failed to delete invoice: ' . $e->getMessage(), [], 500);
        }
    }

    private function generateInvoiceNumber(): string
    {
        $prefix = 'INV-' . now()->format('Ymd') . '-';
        $last = Invoice::where('invoice_number', 'like', $prefix . '%')->orderByDesc('id')->value('invoice_number');
        $seq = ($last && preg_match('/-(\d+)$/', $last, $m)) ? ((int) $m[1] + 1) : 1000;

        return $prefix . $seq;
    }

    public function downloadPdf(Invoice $invoice): Response
    {
        $this->authorize('*consultant|*application|*accountant');

        $invoice->load(['student', 'university', 'university.country', 'course', 'intake', 'items']);

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_top' => 0,
            'margin_bottom' => 0,
            'margin_left' => 0,
            'margin_right' => 0,
        ]);

        $html = view('admin.accounts.invoices.pdf', compact('invoice'))->render();
        $mpdf->WriteHTML($html);

        return response($mpdf->Output('', 'S'), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="Invoice_' . $invoice->invoice_number . '.pdf"');
    }
}
