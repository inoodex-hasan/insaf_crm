<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\Country;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CountryApiController extends BaseApiController
{
    /**
     * Store a newly created country.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('*editor');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:10'],
            'currency' => ['nullable', 'string', 'max:10'],
            'status' => ['required', 'boolean'],
        ]);

        $country = Country::create($validated);

        return $this->sendResponse(
            $country,
            'Country created successfully.',
            201
        );
    }

    /**
     * Display the specified country.
     */
    public function show(Country $country): JsonResponse
    {
        $this->authorize('*editor');

        return $this->sendResponse($country, 'Country retrieved successfully.');
    }

    /**
     * Update the specified country.
     */
    public function update(Request $request, Country $country): JsonResponse
    {
        $this->authorize('*editor');

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:10'],
            'currency' => ['nullable', 'string', 'max:10'],
            'status' => ['sometimes', 'required', 'boolean'],
        ]);

        $country->update($validated);

        return $this->sendResponse(
            $country->fresh(),
            'Country updated successfully.'
        );
    }

    /**
     * Remove the specified country.
     */
    public function destroy(Country $country): JsonResponse
    {
        $this->authorize('*editor');

        $country->delete();

        return $this->sendResponse(null, 'Country deleted successfully.');
    }
}
