<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\Application;
use App\Models\VfsChecklist;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VfsChecklistApiController extends BaseApiController
{
    /**
     * List applications with their VFS checklist summary.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('*application|*consultant');

        $query = Application::with(['student', 'university', 'vfsChecklist'])
            ->orderBy('created_at', 'desc');

        if ($search = trim((string) $request->get('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('application_id', 'like', "%{$search}%")
                    ->orWhereHas('student', function ($sq) use ($search) {
                        $sq->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%");
                    });
            });
        }

        $perPage = (int) $request->get('per_page', 15);
        $applications = $query->paginate($perPage);

        return $this->sendPaginated($applications, 'VFS checklists retrieved successfully.');
    }

    /**
     * VFS appointment overview (latest application per student with a VFS appointment date).
     */
    public function overview(Request $request): JsonResponse
    {
        $this->authorize('*application|*consultant');

        $latestVfsSubquery = Application::whereNotNull('vfs_appointment_date')
            ->selectRaw('MAX(id) as id')
            ->groupBy('student_id');

        $query = Application::with(['student', 'university.country'])
            ->whereIn('id', $latestVfsSubquery)
            ->orderBy('vfs_appointment_date', 'desc');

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

        if ($vfsResult = $request->get('vfs_result')) {
            $query->where('vfs_result', $vfsResult);
        }

        $perPage = (int) $request->get('per_page', 20);
        $applications = $query->paginate($perPage);

        return $this->sendPaginated($applications, 'VFS overview retrieved successfully.');
    }

    /**
     * Show VFS checklist items for a specific application.
     */
    public function show(Application $application): JsonResponse
    {
        $this->authorize('*application|*consultant');

        $application->load(['student', 'university.country', 'vfsChecklist']);

        return $this->sendResponse([
            'application_id' => $application->id,
            'application_code' => $application->application_id,
            'student' => $application->student,
            'university' => $application->university,
            'vfs_appointment_date' => $application->vfs_appointment_date,
            'vfs_result' => $application->vfs_result,
            'vfs_remarks' => $application->vfs_remarks,
            'checklist' => $application->vfsChecklist,
        ], 'Application VFS checklist retrieved successfully.');
    }

    /**
     * Update VFS appointment details and/or checklist items for an application.
     */
    public function update(Request $request, Application $application): JsonResponse
    {
        $this->authorize('*application|*consultant');

        $validated = $request->validate([
            'vfs_appointment_date' => ['nullable', 'date'],
            'vfs_result' => ['nullable', 'string', 'max:50'],
            'vfs_remarks' => ['nullable', 'string'],
            'items' => ['nullable', 'array'],
            'items.*.id' => ['required_with:items', 'integer', 'exists:vfs_checklists,id'],
            'items.*.is_checked' => ['required_with:items', 'boolean'],
            'items.*.notes' => ['nullable', 'string'],
        ]);

        $appUpdates = collect($validated)->only(['vfs_appointment_date', 'vfs_result', 'vfs_remarks'])->toArray();
        if (!empty($appUpdates)) {
            $application->update($appUpdates);
        }

        if (!empty($validated['items'])) {
            foreach ($validated['items'] as $item) {
                VfsChecklist::where('id', $item['id'])
                    ->where('application_id', $application->id)
                    ->update([
                        'is_checked' => $item['is_checked'],
                        'notes' => $item['notes'] ?? null,
                        'checked_by' => $item['is_checked'] ? auth()->id() : null,
                        'checked_at' => $item['is_checked'] ? now() : null,
                    ]);
            }
        }

        $application->load(['student', 'university.country', 'vfsChecklist']);

        return $this->sendResponse([
            'application_id' => $application->id,
            'vfs_appointment_date' => $application->vfs_appointment_date,
            'vfs_result' => $application->vfs_result,
            'vfs_remarks' => $application->vfs_remarks,
            'checklist' => $application->vfsChecklist,
        ], 'VFS checklist updated successfully.');
    }
}
