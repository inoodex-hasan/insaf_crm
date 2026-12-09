<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\{Application, Commission};
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class CommissionApiController extends BaseApiController
{
    // =========================================================================
    // Admin Commissions (/api/v1/commissions)
    // =========================================================================

    public function index(Request $request): JsonResponse
    {
        $this->authorize('*accountant');

        $query = Commission::with([
            'user:id,name,email,designation',
            'application:id,application_id,student_id,university_id',
            'application.student:id,first_name,last_name',
            'application.university:id,name',
            'reviewer:id,name',
        ]);

        if ($status = $request->get('workflow_status') ?: $request->get('status')) {
            $query->where('workflow_status', $status);
        }

        if ($userId = $request->get('user_id')) {
            $query->where('user_id', $userId);
        }

        if ($search = trim((string) $request->get('search'))) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('user', fn($uq) => $uq->where('name', 'like', "%{$search}%"))
                  ->orWhereHas('application', fn($aq) => $aq->where('application_id', 'like', "%{$search}%"));
            });
        }

        $summary = [
            'total_amount' => (float) (clone $query)->sum('amount'),
            'approved_amount' => (float) (clone $query)->where('workflow_status', Commission::STATUS_APPROVED)->sum('amount'),
            'paid_amount' => (float) (clone $query)->where('workflow_status', Commission::STATUS_PAID)->sum('amount'),
            'pending_count' => (clone $query)->whereIn('workflow_status', [Commission::STATUS_CLAIMED, Commission::STATUS_UNDER_REVIEW])->count(),
        ];

        $perPage = max(1, min(100, (int) $request->get('per_page', 15)));
        return $this->sendPaginated($query->latest('id')->paginate($perPage), 'Commissions retrieved successfully.', 200, ['summary' => $summary]);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorize('*accountant');

        $validator = Validator::make($request->all(), [
            'user_id' => ['required', 'exists:users,id'],
            'application_id' => ['nullable', 'exists:applications,id'],
            'percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $data = $validator->validated();
        $data['status'] = 'pending';
        $data['workflow_status'] = Commission::STATUS_APPROVED;
        $data['reviewed_by'] = $request->user()->id;
        $data['reviewed_at'] = now();

        $commission = Commission::create($data);
        $commission->load(['user:id,name,email', 'application:id,application_id']);

        return $this->sendResponse($commission, 'Commission created successfully.', 201);
    }

    public function show(Commission $commission): JsonResponse
    {
        $commission->load([
            'user:id,name,email,designation',
            'application:id,application_id,student_id,university_id,tuition_fee,total_fee',
            'application.student:id,first_name,last_name,phone',
            'application.university:id,name',
            'reviewer:id,name',
        ]);

        return $this->sendResponse($commission, 'Commission details retrieved successfully.');
    }

    public function approve(Request $request, Commission $commission): JsonResponse
    {
        $this->authorize('*accountant');

        $commission->update([
            'workflow_status' => Commission::STATUS_APPROVED,
            'status' => 'approved',
            'amount' => $request->input('amount', $commission->proposed_amount ?: $commission->amount),
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_notes' => $request->input('review_notes'),
        ]);

        return $this->sendResponse($commission->fresh(), 'Commission approved successfully.');
    }

    public function reject(Request $request, Commission $commission): JsonResponse
    {
        $this->authorize('*accountant');

        $commission->update([
            'workflow_status' => Commission::STATUS_REJECTED,
            'status' => 'rejected',
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
            'review_notes' => $request->input('review_notes', 'Rejected via API'),
        ]);

        return $this->sendResponse($commission->fresh(), 'Commission rejected.');
    }

    public function markPaid(Request $request, Commission $commission): JsonResponse
    {
        $this->authorize('*accountant');

        $commission->update([
            'workflow_status' => Commission::STATUS_PAID,
            'status' => 'paid',
            'reviewed_by' => $commission->reviewed_by ?? $request->user()->id,
            'reviewed_at' => $commission->reviewed_at ?? now(),
        ]);

        return $this->sendResponse($commission->fresh(), 'Commission marked as paid.');
    }

    public function destroy(Commission $commission): JsonResponse
    {
        $this->authorize('*accountant');

        $commission->delete();
        return $this->sendResponse(null, 'Commission deleted successfully.');
    }

    // =========================================================================
    // My Commissions (/api/v1/my-commissions)
    // =========================================================================

    public function myIndex(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $query = Commission::with([
            'application:id,application_id,student_id,university_id',
            'application.student:id,first_name,last_name',
            'application.university:id,name',
        ])->where('user_id', $userId);

        if ($status = $request->get('workflow_status') ?: $request->get('status')) {
            $query->where('workflow_status', $status);
        }

        $summary = [
            'total_earned' => (float) (clone $query)->where('workflow_status', Commission::STATUS_PAID)->sum('amount'),
            'approved_pending_payout' => (float) (clone $query)->where('workflow_status', Commission::STATUS_APPROVED)->sum('amount'),
            'claimed_pending' => (float) (clone $query)->whereIn('workflow_status', [Commission::STATUS_CLAIMED, Commission::STATUS_UNDER_REVIEW])->sum('proposed_amount'),
        ];

        $perPage = max(1, min(100, (int) $request->get('per_page', 15)));
        return $this->sendPaginated($query->latest('id')->paginate($perPage), 'My commissions retrieved successfully.', 200, ['summary' => $summary]);
    }

    public function claimableApplications(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $applications = Application::with(['student:id,first_name,last_name', 'university:id,name'])
            ->where(function ($q) use ($userId) {
                $q->where('created_by', $userId)
                  ->orWhereHas('student', fn($sq) => $sq->where('assigned_consultant_id', $userId)->orWhere('assigned_marketing_id', $userId)->orWhere('assigned_application_id', $userId));
            })
            ->whereDoesntHave('commissions', fn($cq) => $cq->where('user_id', $userId))
            ->latest('id')
            ->paginate(max(1, min(100, (int) $request->get('per_page', 15))));

        return $this->sendPaginated($applications, 'Claimable applications retrieved successfully.');
    }

    public function storeClaim(Request $request, Application $application): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'proposed_amount' => ['required', 'numeric', 'min:0.01'],
            'percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'claim_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $data = $validator->validated();

        $commission = Commission::create([
            'application_id' => $application->id,
            'user_id' => $request->user()->id,
            'percentage' => $data['percentage'] ?? null,
            'proposed_amount' => $data['proposed_amount'],
            'amount' => $data['proposed_amount'],
            'status' => 'pending',
            'workflow_status' => Commission::STATUS_CLAIMED,
            'claimed_at' => now(),
            'claim_notes' => $data['claim_notes'] ?? null,
        ]);

        return $this->sendResponse($commission, 'Commission claim submitted successfully.', 201);
    }

    public function cancelClaim(Request $request, Commission $commission): JsonResponse
    {
        if ($commission->user_id !== $request->user()->id) {
            return $this->sendError('Unauthorized.', [], 403);
        }

        if (!in_array($commission->workflow_status, [Commission::STATUS_DRAFT, Commission::STATUS_CLAIMED])) {
            return $this->sendError('Only draft or claimed commissions can be cancelled.', [], 400);
        }

        $commission->delete();
        return $this->sendResponse(null, 'Commission claim cancelled.');
    }
}
