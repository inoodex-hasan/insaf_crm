<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\University;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UniversityApiController extends BaseApiController
{
    /**
     * Store a newly created university.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('*editor');

        $validated = $request->validate([
            'country_id' => ['required', 'exists:countries,id'],
            'state_province' => ['nullable', 'string', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'short_name' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'url'],
            'email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'status' => ['required', 'boolean'],
        ]);

        $university = University::create($validated);
        $university->load('country');

        return $this->sendResponse(
            $university,
            'University created successfully.',
            201
        );
    }

    /**
     * Display the specified university.
     */
    public function show(University $university): JsonResponse
    {
        $this->authorize('*editor');

        $university->load('country');

        return $this->sendResponse($university, 'University retrieved successfully.');
    }

    /**
     * Update the specified university.
     */
    public function update(Request $request, University $university): JsonResponse
    {
        $this->authorize('*editor');

        $validated = $request->validate([
            'country_id' => ['sometimes', 'required', 'exists:countries,id'],
            'state_province' => ['nullable', 'string', 'max:255'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'short_name' => ['nullable', 'string', 'max:255'],
            'website' => ['nullable', 'url'],
            'email' => ['nullable', 'email'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'status' => ['sometimes', 'required', 'boolean'],
        ]);

        $university->update($validated);
        $university->load('country');

        return $this->sendResponse(
            $university->fresh(['country']),
            'University updated successfully.'
        );
    }

    /**
     * Remove the specified university.
     */
    public function destroy(University $university): JsonResponse
    {
        $this->authorize('*editor');

        $university->delete();

        return $this->sendResponse(null, 'University deleted successfully.');
    }
}
