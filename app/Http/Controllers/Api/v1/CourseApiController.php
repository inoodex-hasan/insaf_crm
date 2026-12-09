<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\Course;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CourseApiController extends BaseApiController
{
    /**
     * Store a newly created course.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('*editor');

        $validated = $this->validateCourse($request);
        $validated['esl_available'] = $request->boolean('esl_available');
        $validated['stem_program'] = $request->boolean('stem_program');

        $course = Course::create($validated);
        $course->load('university.country');

        return $this->sendResponse(
            $course,
            'Course created successfully.',
            201
        );
    }

    /**
     * Display the specified course.
     */
    public function show(Course $course): JsonResponse
    {
        $this->authorize('*editor');

        $course->load('university.country', 'intakes');

        return $this->sendResponse($course, 'Course retrieved successfully.');
    }

    /**
     * Update the specified course.
     */
    public function update(Request $request, Course $course): JsonResponse
    {
        $this->authorize('*editor');

        $validated = $this->validateCourse($request, true);

        if ($request->has('esl_available')) {
            $validated['esl_available'] = $request->boolean('esl_available');
        }
        if ($request->has('stem_program')) {
            $validated['stem_program'] = $request->boolean('stem_program');
        }

        $course->update($validated);
        $course->load('university.country');

        return $this->sendResponse(
            $course->fresh(['university.country']),
            'Course updated successfully.'
        );
    }

    /**
     * Remove the specified course.
     */
    public function destroy(Course $course): JsonResponse
    {
        $this->authorize('*editor');

        $course->delete();

        return $this->sendResponse(null, 'Course deleted successfully.');
    }

    private function validateCourse(Request $request, bool $isUpdate = false): array
    {
        $req = $isUpdate ? ['sometimes', 'required'] : ['required'];

        return $request->validate([
            'university_id' => [...$req, 'exists:universities,id'],
            'name' => [...$req, 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'degree_level' => ['nullable', 'string', 'max:100'],
            'program_level' => ['nullable', 'string', 'max:50'],
            'study_area' => ['nullable', 'string', 'max:255'],
            'discipline_area' => ['nullable', 'string', 'max:255'],
            'duration' => ['nullable', 'string', 'max:100'],
            'duration_type' => ['nullable', 'string', 'max:50'],
            'tuition_fee' => ['nullable', 'string', 'max:255'],
            'fee_period' => ['nullable', 'string', 'max:30'],
            'admission_fee' => ['nullable', 'string', 'max:255'],
            'living_cost' => ['nullable', 'string', 'max:255'],
            'additional_cost' => ['nullable', 'string', 'max:255'],
            'scholarship_amount' => ['nullable', 'string', 'max:255'],
            'currency' => ['nullable', 'string', 'max:10'],
            'requirements' => ['nullable', 'array'],
            'available_intake_months' => ['nullable', 'array'],
            'intake_years' => ['nullable', 'array'],
            'esl_available' => ['nullable', 'boolean'],
            'stem_program' => ['nullable', 'boolean'],
            'status' => [...$req, 'boolean'],
        ]);
    }
}
