<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\{MarketingCampaign, MarketingPoster, MarketingVideo};
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class DigitalMarketingApiController extends BaseApiController
{
    // =========================================================================
    // Campaigns
    // =========================================================================

    public function campaigns(Request $request): JsonResponse
    {
        $query = MarketingCampaign::with('creator:id,name')->latest('id');

        if ($search = trim((string) $request->get('search'))) {
            $query->where('name', 'like', "%{$search}%");
        }

        if ($status = $request->get('boosting_status')) {
            $query->where('boosting_status', $status);
        }

        $perPage = max(1, min(100, (int) $request->get('per_page', 15)));
        return $this->sendPaginated($query->paginate($perPage), 'Campaigns retrieved successfully.');
    }

    public function storeCampaign(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'team_name' => ['nullable', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'boosting_status' => ['nullable', 'string', 'in:active,paused,completed,not_started'],
            'notes' => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $data = $validator->validated();
        $data['created_by'] = $request->user()->id;
        $data['boosting_status'] = $data['boosting_status'] ?? 'active';

        $campaign = MarketingCampaign::create($data);
        $campaign->load('creator:id,name');

        return $this->sendResponse($campaign, 'Campaign created successfully.', 201);
    }

    public function updateCampaign(Request $request, MarketingCampaign $campaign): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'team_name' => ['nullable', 'string', 'max:255'],
            'start_date' => ['sometimes', 'required', 'date'],
            'end_date' => ['nullable', 'date'],
            'boosting_status' => ['nullable', 'string', 'in:active,paused,completed,not_started'],
            'notes' => ['nullable', 'string'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $campaign->update($validator->validated());
        $campaign->load('creator:id,name');

        return $this->sendResponse($campaign, 'Campaign updated successfully.');
    }

    public function destroyCampaign(MarketingCampaign $campaign): JsonResponse
    {
        $campaign->delete();
        return $this->sendResponse(null, 'Campaign deleted successfully.');
    }

    public function toggleBoosting(MarketingCampaign $campaign): JsonResponse
    {
        $campaign->boosting_status = $campaign->boosting_status === 'active' ? 'paused' : 'active';
        $campaign->save();

        return $this->sendResponse($campaign, 'Campaign boosting status updated.');
    }

    // =========================================================================
    // Posters
    // =========================================================================

    public function posters(Request $request): JsonResponse
    {
        $query = MarketingPoster::latest('id');

        if ($search = trim((string) $request->get('search'))) {
            $query->where('poster_name', 'like', "%{$search}%");
        }

        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }

        $perPage = max(1, min(100, (int) $request->get('per_page', 15)));
        return $this->sendPaginated($query->paginate($perPage), 'Posters retrieved successfully.');
    }

    public function storePoster(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'poster_name' => ['required', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:50'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $poster = MarketingPoster::create($validator->validated());
        return $this->sendResponse($poster, 'Poster created successfully.', 201);
    }

    public function updatePoster(Request $request, MarketingPoster $poster): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'poster_name' => ['sometimes', 'required', 'string', 'max:255'],
            'status' => ['nullable', 'string', 'max:50'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $poster->update($validator->validated());
        return $this->sendResponse($poster, 'Poster updated successfully.');
    }

    public function destroyPoster(MarketingPoster $poster): JsonResponse
    {
        $poster->delete();
        return $this->sendResponse(null, 'Poster deleted successfully.');
    }

    // =========================================================================
    // Videos
    // =========================================================================

    public function videos(Request $request): JsonResponse
    {
        $query = MarketingVideo::latest('id');

        if ($search = trim((string) $request->get('search'))) {
            $query->where('video_name', 'like', "%{$search}%");
        }

        if ($status = $request->get('status')) {
            $query->where('status', $status);
        }

        $perPage = max(1, min(100, (int) $request->get('per_page', 15)));
        return $this->sendPaginated($query->paginate($perPage), 'Videos retrieved successfully.');
    }

    public function storeVideo(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'video_name' => ['required', 'string', 'max:255'],
            'editor_name' => ['nullable', 'string', 'max:255'],
            'upload_date' => ['nullable', 'date'],
            'working_start_date' => ['nullable', 'date'],
            'working_end_date' => ['nullable', 'date', 'after_or_equal:working_start_date'],
            'status' => ['nullable', 'string', 'max:50'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $video = MarketingVideo::create($validator->validated());
        return $this->sendResponse($video, 'Video created successfully.', 201);
    }

    public function updateVideo(Request $request, MarketingVideo $video): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'video_name' => ['sometimes', 'required', 'string', 'max:255'],
            'editor_name' => ['nullable', 'string', 'max:255'],
            'upload_date' => ['nullable', 'date'],
            'working_start_date' => ['nullable', 'date'],
            'working_end_date' => ['nullable', 'date', 'after_or_equal:working_start_date'],
            'status' => ['nullable', 'string', 'max:50'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $video->update($validator->validated());
        return $this->sendResponse($video, 'Video updated successfully.');
    }

    public function destroyVideo(MarketingVideo $video): JsonResponse
    {
        $video->delete();
        return $this->sendResponse(null, 'Video deleted successfully.');
    }
}
