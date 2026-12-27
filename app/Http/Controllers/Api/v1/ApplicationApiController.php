<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Http\Resources\v1\ApplicationResource;
use App\Models\Application;
use App\Models\Invoice;
use App\Models\User;
use App\Notifications\NewApplicationNotification;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\{Request, Response};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Mpdf\Mpdf;

class ApplicationApiController extends BaseApiController
{
    /**
     * Display a paginated listing of student applications with filters.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('*application');

        $query = Application::with(['student', 'university', 'course', 'intake', 'creator']);

        if ($search = trim((string) $request->get('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('application_id', 'like', "%{$search}%")
                    ->orWhereHas('student', function ($sq) use ($search) {
                        $sq->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('passport_number', 'like', "%{$search}%");
                    });
            });
        }

        $status = strtolower(trim((string) $request->get('status')));
        $trackingStatus = strtolower(trim((string) $request->get('tracking_status')));

        $applyStatusFilter = function ($q) use ($status) {
            $statusAliasMap = [
                'pending_application' => ['pending', 'pending_application'],
                'need_revision' => ['need_revision', 'documents_correction'],
                'docs_correction' => ['need_revision', 'documents_correction'],
                'documents_correction' => ['need_revision', 'documents_correction'],
                'file_withdrawn' => ['withdrawn', 'file_withdrawn'],
                'file_withdraw' => ['withdrawn', 'file_withdrawn'],
                'withdrawn' => ['withdrawn', 'file_withdrawn'],
                'offer_issued' => ['offer_issued', 'offer_received'],
                'pending_ol' => ['pending_ol', 'pending_offer_letter'],
            ];

            if (isset($statusAliasMap[$status])) {
                $q->whereIn('status', $statusAliasMap[$status]);
            } elseif ($status === 'visa_result') {
                $q->where(function ($sub) {
                    $sub->where('visa_status', 'pending')
                        ->orWhereIn('status', ['visa_result', 'pending_visa_result'])
                        ->orWhereHas('itemStatuses', function ($iq) {
                            $iq->where('is_checked', true)
                                ->whereHas('settingItem', fn ($sq) => $sq->whereIn('type', ['status', 'tracking'])->whereIn('code', ['visa_result', 'pending_visa_result']));
                        });
                });
            } else {
                $q->where(function ($sub) use ($status) {
                    $sub->where('status', $status)
                        ->orWhereHas('itemStatuses', function ($iq) use ($status) {
                            $iq->where('is_checked', true)
                                ->whereHas('settingItem', fn ($sq) => $sq->where('type', 'status')->where('code', $status));
                        });
                });
            }
        };

        $applyTrackingFilter = function ($q) use ($trackingStatus) {
            match ($trackingStatus) {
                'pending_application' => $q->whereIn('status', ['pending', 'pending_application']),
                'pending_offer_letter' => $q->where(fn ($sub) => $sub->where('offer_letter_received', false)->orWhereNull('offer_letter_received')),
                'pending_invitation' => $q->where(fn ($sub) => $sub->where('invitation', false)->orWhereNull('invitation')),
                'pending_slot' => $q->where(fn ($sub) => $sub->where('vfs_appointment', false)->orWhereNull('vfs_appointment')),
                'pending_submission' => $q->where(fn ($sub) => $sub->where('file_submission', false)->orWhereNull('file_submission')),
                'pending_interview' => $q->where(fn ($sub) => $sub->where('interview', false)->orWhereNull('interview')),
                'docs_correction' => $q->whereIn('status', ['need_revision', 'documents_correction']),
                'visa_result' => $q->where(function ($sub) {
                    $sub->where('visa_status', 'pending')
                        ->orWhereIn('status', ['visa_result', 'pending_visa_result'])
                        ->orWhereHas('itemStatuses', function ($iq) {
                            $iq->where('is_checked', true)
                                ->whereHas('settingItem', fn ($sq) => $sq->whereIn('type', ['status', 'tracking'])->whereIn('code', ['visa_result', 'pending_visa_result']));
                        });
                }),
                'file_withdraw' => $q->where(fn ($sub) => $sub->whereIn('status', ['withdrawn', 'file_withdrawn'])->orWhere('final_status', 'cancelled')),
                default => $q->whereHas('itemStatuses', function ($iq) use ($trackingStatus) {
                    $iq->where('is_checked', true)
                        ->whereHas('settingItem', fn ($sq) => $sq->where('type', 'tracking')->where('code', $trackingStatus));
                }),
            };
        };

        // Match either status OR tracking_status when both are provided
        if ($status !== '' && $trackingStatus !== '') {
            $query->where(function ($q) use ($applyStatusFilter, $applyTrackingFilter) {
                $q->where($applyStatusFilter)
                    ->orWhere($applyTrackingFilter);
            });
        } elseif ($status !== '') {
            $applyStatusFilter($query);
        } elseif ($trackingStatus !== '') {
            $applyTrackingFilter($query);
        }

        if ($request->has('offer_letter')) {
            $query->where('offer_letter_received', $request->boolean('offer_letter'));
        }

        if ($visaStatus = $request->get('visa_status')) {
            $query->where('visa_status', $visaStatus);
        }

        if ($studentId = $request->get('student_id')) {
            $query->where('student_id', $studentId);
        }

        if ($universityId = $request->get('university_id')) {
            $query->where('university_id', $universityId);
        }

        if ($emgsScore = $request->get('emgs_score')) {
            $query->where('emgs_score', $emgsScore);
        }

        if ($request->has('security_deposit')) {
            $query->where('security_deposit_status', $request->boolean('security_deposit'));
        }

        if ($request->has('cvu_fee')) {
            $query->where('cvu_fee_status', $request->boolean('cvu_fee'));
        }

        if ($request->has('final_payment')) {
            $query->where('final_payment_status', $request->boolean('final_payment'));
        }



        // Dynamic / mobile-friendly payment_status filter (+ optional payment_state=paid|pending, default paid)
        if ($paymentStatus = strtolower(trim((string) $request->get('payment_status')))) {
            $isPending = strtolower(trim((string) $request->get('payment_state', 'paid'))) === 'pending';

            $feeColumnMap = [
                'emgs_fee' => 'emgs_payment_status',
                'emgs_payment_status' => 'emgs_payment_status',
                'file_opening_fee' => 'file_opening_fee_status',
                'file_opening_fee_status' => 'file_opening_fee_status',
                'application_fee' => 'application_fee_status',
                'application_fee_status' => 'application_fee_status',
                'docs_translation_fee' => 'docs_translation_fee_status',
                'docs_translation_fee_status' => 'docs_translation_fee_status',
                'docs_ready_fee' => 'docs_ready_fee_status',
                'docs_ready_fee_status' => 'docs_ready_fee_status',
                'embassy_fee' => 'embassy_fee_status',
                'embassy_fee_status' => 'embassy_fee_status',
                'others_fee' => 'others_fee_status',
                'others_fee_status' => 'others_fee_status',
                'security_deposit' => 'security_deposit_status',
                'security_deposit_status' => 'security_deposit_status',
                'cvu_fee' => 'cvu_fee_status',
                'cvu_fee_status' => 'cvu_fee_status',
                'admission_fee' => 'admission_fee_status',
                'admission_fee_status' => 'admission_fee_status',
                'final_payment' => 'final_payment_status',
                'final_payment_status' => 'final_payment_status',
            ];

            if (in_array($paymentStatus, ['tuition_fee', 'tuition_fee_status'], true)) {
                if ($isPending) {
                    $query->where(fn ($q) => $q->where('tuition_fee_status', '!=', 'paid')->orWhereNull('tuition_fee_status'));
                } else {
                    $query->where('tuition_fee_status', 'paid');
                }
            } elseif (in_array($paymentStatus, ['service_charge', 'service_charge_status'], true)) {
                if ($isPending) {
                    $query->where(fn ($q) => $q->where('service_charge_status', '!=', 'paid')->orWhereNull('service_charge_status'));
                } else {
                    $query->where('service_charge_status', 'paid');
                }
            } elseif (isset($feeColumnMap[$paymentStatus])) {
                $col = $feeColumnMap[$paymentStatus];
                if ($isPending) {
                    $query->where(fn ($q) => $q->where($col, false)->orWhereNull($col));
                } else {
                    $query->where($col, true);
                }
            } else {
                if ($isPending) {
                    $query->whereDoesntHave('itemStatuses', function ($q) use ($paymentStatus) {
                        $q->where('is_checked', true)
                            ->whereHas('settingItem', fn ($sq) => $sq->where('type', 'payment')->where('code', $paymentStatus));
                    });
                } else {
                    $query->whereHas('itemStatuses', function ($q) use ($paymentStatus) {
                        $q->where('is_checked', true)
                            ->whereHas('settingItem', fn ($sq) => $sq->where('type', 'payment')->where('code', $paymentStatus));
                    });
                }
            }
        }

        // Date Range filter (created_at or updated_at)
        $dateType = in_array($request->input('date_type'), ['created_at', 'updated_at'], true)
            ? $request->input('date_type')
            : 'created_at';
        if ($fromDate = $request->get('from_date')) {
            $query->whereDate($dateType, '>=', $fromDate);
        }
        if ($toDate = $request->get('to_date')) {
            $query->whereDate($dateType, '<=', $toDate);
        }

        // Filter by creator / collector
        if ($creatorId = $request->get('created_by', $request->get('collected_by'))) {
            $query->where(function ($q) use ($creatorId) {
                $q->where('created_by', $creatorId)
                  ->orWhereHas('student', function ($sq) use ($creatorId) {
                      $sq->where('created_by', $creatorId);
                  });
            });
        }

        $perPage = (int) $request->get('per_page', 15);
        $user = $request->user();
        if ($user && !$user->isAdminOrSuperAdmin() && !$user->hasAnyRole(['administration', 'administrator', 'admin', 'super-admin', 'superadmin'])) {
            $query->where(function ($q) use ($user) {
                $q->where('created_by', $user->id)
                    ->orWhereHas('student', function ($sq) use ($user) {
                        $sq->where('created_by', $user->id)
                            ->orWhere('assigned_marketing_id', $user->id)
                            ->orWhere('assigned_consultant_id', $user->id)
                            ->orWhere('assigned_application_id', $user->id);
                    });
            });
        }

        $applications = $query->latest('id')->paginate($perPage);

        return $this->sendPaginated(
            ApplicationResource::collection($applications),
            'Applications retrieved successfully.'
        );
    }

    /**
     * Country-wise student applications summary report.
     */
    public function countryWiseReport(Request $request): JsonResponse
    {
        $this->authorize('*application');

        $query = DB::table('applications')
            ->join('universities', 'applications.university_id', '=', 'universities.id')
            ->join('countries', 'universities.country_id', '=', 'countries.id');

        if ($countryId = $request->get('country_id')) {
            $query->where('countries.id', $countryId);
        }

        if ($status = $request->get('status')) {
            $query->where('applications.status', $status);
        }

        if ($visaStatus = $request->get('visa_status')) {
            $query->where('applications.visa_status', $visaStatus);
        }

        if ($fromDate = $request->get('from_date')) {
            $query->whereDate('applications.created_at', '>=', $fromDate);
        }

        if ($toDate = $request->get('to_date')) {
            $query->whereDate('applications.created_at', '<=', $toDate);
        }

        $rows = $query
            ->select(
                'countries.id as country_id',
                'countries.name as country_name',
                'countries.code as country_code',
                DB::raw('COUNT(applications.id) as total_applications'),
                DB::raw('COUNT(DISTINCT applications.student_id) as total_students'),
                DB::raw('SUM(CASE WHEN applications.offer_letter_received = 1 THEN 1 ELSE 0 END) as offer_letters_received'),
                DB::raw("SUM(CASE WHEN applications.visa_status = 'approved' THEN 1 ELSE 0 END) as visa_approved"),
                DB::raw("SUM(CASE WHEN applications.visa_status = 'rejected' THEN 1 ELSE 0 END) as visa_rejected")
            )
            ->groupBy('countries.id', 'countries.name', 'countries.code')
            ->orderByDesc('total_applications')
            ->get();

        return $this->sendResponse([
            'summary' => [
                'total_countries' => $rows->count(),
                'total_applications' => (int) $rows->sum('total_applications'),
                'total_students' => (int) $rows->sum('total_students'),
                'offer_letters_received' => (int) $rows->sum('offer_letters_received'),
                'visa_approved' => (int) $rows->sum('visa_approved'),
                'visa_rejected' => (int) $rows->sum('visa_rejected'),
            ],
            'countries' => $rows,
        ], 'Country-wise student applications report retrieved successfully.');
    }

    /**
     * Store a newly created application.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('*application');

        $validated = $this->validateApplication($request);
        $dynamicItems = $validated['dynamic_items'] ?? [];
        unset($validated['dynamic_items']);
        $validated['created_by'] = auth()->id();

        $application = Application::create($validated);
        $application->syncDynamicItems($dynamicItems, auth()->id());

        // Notify Application & Operational Team
        $applicationTeam = User::whereHas('roles', function ($q) {
            $q->whereIn('slug', ['application', 'consultant', 'marketing'])
              ->orWhereIn('name', ['Application', 'Consultant', 'Marketing']);
        })->get();

        if ($applicationTeam->isNotEmpty()) {
            Notification::send($applicationTeam, new NewApplicationNotification($application));
        }

        $application->load(['student', 'university', 'course', 'intake', 'creator', 'itemStatuses.settingItem']);

        return $this->sendResponse(
            new ApplicationResource($application),
            'Application lodged successfully.',
            201
        );
    }

    /**
     * Display the specified application details.
     */
    public function show(Application $application): JsonResponse
    {
        $this->authorize('*application');

        $application->load(['student', 'university.country', 'course', 'intake', 'creator', 'payments.collector', 'itemStatuses.settingItem']);

        return $this->sendResponse(
            new ApplicationResource($application),
            'Application details retrieved successfully.'
        );
    }

    /**
     * Update the specified application.
     */
    public function update(Request $request, Application $application): JsonResponse
    {
        $this->authorize('*application');

        $validated = $this->validateApplication($request, true);
        $dynamicItems = $validated['dynamic_items'] ?? [];
        unset($validated['dynamic_items']);

        $application->update($validated);
        $application->syncDynamicItems($dynamicItems, auth()->id());
        $application->load(['student', 'university.country', 'course', 'intake', 'creator', 'payments.collector', 'itemStatuses.settingItem']);

        return $this->sendResponse(
            new ApplicationResource($application),
            'Application updated successfully.'
        );
    }

    /**
     * Remove the specified application.
     */
    public function destroy(Application $application): JsonResponse
    {
        $this->authorize('*application');

        try {
            $application->delete();
            return $this->sendResponse(null, 'Application deleted successfully.');
        } catch (QueryException $e) {
            if ($e->getCode() == 23000 || str_contains($e->getMessage(), 'foreign key constraint')) {
                return $this->sendError('Cannot delete this application because it has associated payments or commissions.', [], 422);
            }
            throw $e;
        }
    }

    /**
     * Retrieve invoice data for the application.
     */
    public function invoiceData(Application $application): JsonResponse
    {
        $this->authorize('*invoice');

        $application->load(['student', 'university', 'course', 'intake', 'payments']);

        return $this->sendResponse([
            'id' => $application->id,
            'application_id' => $application->application_id,
            'student' => [
                'id' => $application->student?->id,
                'name' => $application->student?->full_name,
                'phone' => $application->student?->phone,
                'passport_number' => $application->student?->passport_number,
            ],
            'university' => $application->university?->name ?? '-',
            'course' => $application->course?->name ?? '-',
            'intake' => $application->intake?->intake_name ?? '-',
            'tuition_fee' => (float) ($application->tuition_fee ?? 0),
            'total_fee' => (float) ($application->total_fee ?? 0),
            'tuition_fee_status' => $application->tuition_fee_status,
            'service_charge_status' => $application->service_charge_status,
            'payments' => $application->payments->map(fn($p) => [
                'id' => $p->id,
                'amount' => (float) $p->amount,
                'payment_date' => $p->payment_date?->format('Y-m-d'),
                'payment_method' => $p->payment_method,
            ]),
        ], 'Invoice data retrieved successfully.');
    }

    /**
     * Download Application summary PDF.
     */
    public function downloadPdf(Application $application): Response
    {
        $this->authorize('*application');

        $application->load(['student', 'university', 'university.country', 'course', 'intake']);

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4',
            'margin_top' => 10,
            'margin_bottom' => 10,
        ]);

        $html = view('admin.applications.pdf', compact('application'))->render();
        $mpdf->WriteHTML($html);

        return response($mpdf->Output('', 'S'), 200)
            ->header('Content-Type', 'application/pdf')
            ->header('Content-Disposition', 'attachment; filename="Application_' . $application->application_id . '.pdf"');
    }

    /**
     * Get application balance (total_fee, total_paid, balance).
     */
    public function balance(Application $application): JsonResponse
    {
        $this->authorize('*accountant|*application|*consultant');

        $totalPaid = (float) $application->payments()
            ->whereIn('payment_status', ['pending', 'completed'])
            ->sum('amount');

        $totalFee = (float) ($application->total_fee ?? 0);

        return $this->sendResponse([
            'application_id' => $application->id,
            'total_fee' => $totalFee,
            'total_paid' => $totalPaid,
            'balance' => round($totalFee - $totalPaid, 2),
        ], 'Application balance retrieved successfully.');
    }

    /**
     * Get linked invoices for an application.
     */
    public function linkedInvoices(Application $application): JsonResponse
    {
        $this->authorize('*accountant|*application|*consultant');

        $invoices = Invoice::where('application_id', $application->id)
            ->with(['payments' => fn($q) => $q->whereIn('payment_status', ['pending', 'completed'])])
            ->latest('id')
            ->get()
            ->map(function ($inv) {
                $paid = (float) $inv->payments->sum('amount');
                return [
                    'id' => $inv->id,
                    'invoice_number' => $inv->invoice_number,
                    'date' => $inv->date?->format('Y-m-d'),
                    'due_date' => $inv->due_date?->format('Y-m-d'),
                    'total_amount' => (float) $inv->total_amount,
                    'paid_amount' => $paid,
                    'due_amount' => round(max(0, (float) $inv->total_amount - $paid), 2),
                    'status' => $inv->status,
                ];
            });

        return $this->sendResponse($invoices, 'Application invoices retrieved successfully.');
    }

    /**
     * Validation rules for application payload.
     */
    private function validateApplication(Request $request, bool $isUpdate = false): array
    {
        $rules = [
            'student_id' => $isUpdate ? 'nullable|exists:students,id' : 'required|exists:students,id',
            'university_id' => 'nullable|exists:universities,id',
            'course_id' => 'nullable|exists:courses,id',
            'course_intake_id' => 'nullable|exists:course_intakes,id',
            'status' => 'required|string',
            'video_taken' => 'nullable|boolean',
            'review_taken' => 'nullable|boolean',
            'referrals' => 'nullable|string',
            'notes' => 'nullable|string',
            'internal_notes' => 'nullable|string',
            'application_priority' => 'nullable|in:normal,priority,vip',
            'offer_letter_received' => 'nullable|boolean',
            'invitation' => 'nullable|boolean',
            'invitation_date' => 'nullable|date',
            'vfs_appointment' => 'nullable|boolean',
            'val_done' => 'nullable|boolean',
            'vfs_appointment_date' => 'nullable|date',
            'file_submission' => 'nullable|boolean',
            'file_submission_date' => 'nullable|date',
            'interview' => 'nullable|boolean',
            'interview_date' => 'nullable|date',
            'visa_status' => 'nullable|in:not_applied,pending,approved,rejected',
            'visa_decision_date' => 'nullable|date',
            'visa_approval_date' => 'nullable|date',
            'tuition_fee' => 'nullable|numeric|min:0',
            'total_fee' => 'nullable|numeric|min:0',
            'tuition_fee_status' => 'nullable|in:pending,paid,partial',
            'service_charge_status' => 'nullable|in:pending,paid,partial',
            'security_deposit_status' => 'nullable|boolean',
            'cvu_fee_status' => 'nullable|boolean',
            'admission_fee_status' => 'nullable|boolean',
            'final_payment_status' => 'nullable|boolean',
            'emgs_payment_status' => 'nullable|boolean',
            'file_opening_fee_status' => 'nullable|boolean',
            'application_fee_status' => 'nullable|boolean',
            'docs_translation_fee_status' => 'nullable|boolean',
            'docs_ready_fee_status' => 'nullable|boolean',
            'embassy_fee_status' => 'nullable|boolean',
            'embassy_fee_note' => 'nullable|string',
            'others_fee_status' => 'nullable|boolean',
            'others_fee_note' => 'nullable|string',
            'emgs_score' => 'nullable|integer|min:0|max:100',
            'final_status' => 'nullable|in:pending,in_progress,completed,cancelled',
            'documents_checklist' => 'nullable|array',
            'dynamic_items' => 'nullable|array',
            'dynamic_items.*.is_checked' => 'nullable|boolean',
            'dynamic_items.*.item_date' => 'nullable|date',
            'dynamic_items.*.note' => 'nullable|string',
        ];

        return $request->validate($rules);
    }
}
