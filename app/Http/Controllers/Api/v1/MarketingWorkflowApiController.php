<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\Lead;
use App\Models\MarketingBudgetRequest;
use App\Models\MarketingCampaign;
use App\Models\MarketingVideo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

class MarketingWorkflowApiController extends BaseApiController
{
    /**
     * Marketing Count Down & Team metrics.
     */
    public function countdown(Request $request): JsonResponse
    {
        $this->authorize('*marketing|*digital_marketing');

        $today = Carbon::today();
        $yesterday = Carbon::yesterday();

        $leadQuery = Lead::query();
        if ($request->filled('from_date')) {
            $leadQuery->whereDate('created_at', '>=', $request->get('from_date'));
        }
        if ($request->filled('to_date')) {
            $leadQuery->whereDate('created_at', '<=', $request->get('to_date'));
        }

        $campaignQuery = MarketingCampaign::query();
        if ($teamName = $request->get('team_name')) {
            $campaignQuery->where('team_name', $teamName);
        }

        return $this->sendResponse([
            'per_day' => Lead::whereDate('created_at', $today)->count(),
            'yesterday' => Lead::whereDate('created_at', $yesterday)->count(),
            'whole_campaign' => (clone $campaignQuery)->whereDate('start_date', '>', $today)->count(),
            'campaigns_by_team' => $campaignQuery
                ->selectRaw("COALESCE(team_name, 'Unassigned') as team_name, COUNT(*) as total_campaigns")
                ->groupBy('team_name')
                ->get(),
        ], 'Marketing countdown metrics retrieved successfully.');
    }

    /**
     * List marketing videos with workflow fields.
     */
    public function videos(Request $request): JsonResponse
    {
        $this->authorize('*marketing|*digital_marketing');

        $query = MarketingVideo::query()->latest('id');

        if ($editor = $request->get('editor_name')) {
            $query->where('editor_name', 'like', "%{$editor}%");
        }

        $videos = $query->paginate((int) $request->get('per_page', 15));

        return $this->sendPaginated($videos, 'Marketing videos retrieved successfully.');
    }

    /**
     * Store a marketing video.
     */
    public function storeVideo(Request $request): JsonResponse
    {
        $this->authorize('*marketing|*digital_marketing');

        $validated = $request->validate([
            'video_name' => ['required', 'string', 'max:255'],
            'editor_name' => ['nullable', 'string', 'max:255'],
            'upload_date' => ['nullable', 'date'],
            'working_start_date' => ['nullable', 'date'],
            'working_end_date' => ['nullable', 'date', 'after_or_equal:working_start_date'],
            'status' => ['nullable', 'string', 'max:50'],
        ]);

        $video = MarketingVideo::create($validated);

        return $this->sendResponse($video, 'Marketing video created successfully.', 201);
    }

    /**
     * Update a marketing video.
     */
    public function updateVideo(Request $request, MarketingVideo $video): JsonResponse
    {
        $this->authorize('*marketing|*digital_marketing');

        $validated = $request->validate([
            'video_name' => ['sometimes', 'required', 'string', 'max:255'],
            'editor_name' => ['nullable', 'string', 'max:255'],
            'upload_date' => ['nullable', 'date'],
            'working_start_date' => ['nullable', 'date'],
            'working_end_date' => ['nullable', 'date', 'after_or_equal:working_start_date'],
            'status' => ['nullable', 'string', 'max:50'],
        ]);

        $video->update($validated);

        return $this->sendResponse($video->fresh(), 'Marketing video updated successfully.');
    }

    /**
     * List marketing budget requests (Monthly Basis).
     */
    public function budgetRequests(Request $request): JsonResponse
    {
        $this->authorize('*marketing|*digital_marketing');

        $query = MarketingBudgetRequest::with('creator:id,name')->latest('id');

        if ($platform = $request->get('platform')) {
            $query->where('platform', $platform);
        }

        if ($month = $request->get('month')) {
            $query->where('month', $month);
        }

        $requests = $query->paginate((int) $request->get('per_page', 15));

        return $this->sendPaginated($requests, 'Marketing budget requests retrieved successfully.');
    }

    /**
     * Store a marketing budget request.
     */
    public function storeBudgetRequest(Request $request): JsonResponse
    {
        $this->authorize('*marketing|*digital_marketing');

        $validated = $request->validate([
            'platform' => ['required', 'string', 'in:' . implode(',', MarketingBudgetRequest::PLATFORMS)],
            'month' => ['required', 'date_format:Y-m'],
            'total_cost' => ['required', 'numeric', 'min:0'],
            'received_amount' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string'],
        ]);

        $validated['received_amount'] = $validated['received_amount'] ?? 0;
        $validated['status'] = $validated['status'] ?? 'pending';
        $validated['created_by'] = Auth::id();

        $budgetRequest = MarketingBudgetRequest::create($validated);

        return $this->sendResponse($budgetRequest, 'Marketing budget request created successfully.', 201);
    }

    /**
     * Update a marketing budget request.
     */
    public function updateBudgetRequest(Request $request, MarketingBudgetRequest $budgetRequest): JsonResponse
    {
        $this->authorize('*marketing|*digital_marketing');

        $validated = $request->validate([
            'platform' => ['sometimes', 'required', 'string', 'in:' . implode(',', MarketingBudgetRequest::PLATFORMS)],
            'month' => ['sometimes', 'required', 'date_format:Y-m'],
            'total_cost' => ['sometimes', 'required', 'numeric', 'min:0'],
            'received_amount' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string'],
        ]);

        $budgetRequest->update($validated);

        return $this->sendResponse($budgetRequest->fresh(), 'Marketing budget request updated successfully.');
    }
}
