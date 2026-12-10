<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\Application;
use App\Models\VfsChecklist;
use App\Models\VfsChecklistTemplate;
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

    /**
     * Add a custom checklist item to an application.
     */
    public function storeItem(Request $request, Application $application): JsonResponse
    {
        $this->authorize('*application');

        $validated = $request->validate([
            'document_name' => ['required', 'string', 'max:255'],
            'category' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
        ]);

        $maxOrder = VfsChecklist::where('application_id', $application->id)->max('sort_order') ?? 0;

        $item = VfsChecklist::create([
            'application_id' => $application->id,
            'item_name' => $validated['document_name'],
            'notes' => $validated['notes'] ?? null,
            'is_checked' => false,
            'sort_order' => $maxOrder + 1,
        ]);

        return $this->sendResponse($item, 'Custom checklist item added successfully.', 201);
    }

    /**
     * Delete a checklist item.
     */
    public function deleteItem(VfsChecklist $item): JsonResponse
    {
        $this->authorize('*application');

        $item->delete();

        return $this->sendResponse(null, 'Checklist item deleted successfully.');
    }

    /**
     * Bulk check all checklist items for an application.
     */
    public function bulkCheck(Application $application): JsonResponse
    {
        $this->authorize('*application');

        VfsChecklist::where('application_id', $application->id)->update([
            'is_checked' => true,
            'checked_by' => auth()->id(),
            'checked_at' => now(),
        ]);

        return $this->sendResponse([
            'application_id' => $application->id,
            'checklist' => $application->vfsChecklist()->orderBy('sort_order')->get(),
        ], 'All checklist items checked.');
    }

    /**
     * Bulk uncheck all checklist items for an application.
     */
    public function bulkUncheck(Application $application): JsonResponse
    {
        $this->authorize('*application');

        VfsChecklist::where('application_id', $application->id)->update([
            'is_checked' => false,
            'checked_by' => null,
            'checked_at' => null,
        ]);

        return $this->sendResponse([
            'application_id' => $application->id,
            'checklist' => $application->vfsChecklist()->orderBy('sort_order')->get(),
        ], 'All checklist items unchecked.');
    }

    /**
     * Reset application checklist to active templates.
     */
    public function resetToTemplates(Application $application): JsonResponse
    {
        $this->authorize('*application');

        VfsChecklist::where('application_id', $application->id)->delete();

        $templates = VfsChecklistTemplate::where('is_active', true)->orderBy('sort_order')->get();
        foreach ($templates as $tpl) {
            VfsChecklist::create([
                'application_id' => $application->id,
                'item_name' => $tpl->item_name,
                'is_checked' => false,
                'sort_order' => $tpl->sort_order ?? 0,
            ]);
        }

        return $this->sendResponse([
            'application_id' => $application->id,
            'checklist' => $application->vfsChecklist()->orderBy('sort_order')->get(),
        ], 'Checklist reset to templates.');
    }

    /**
     * Sync missing template items into application checklist.
     */
    public function syncWithTemplates(Application $application): JsonResponse
    {
        $this->authorize('*application');

        $existingNames = VfsChecklist::where('application_id', $application->id)
            ->pluck('item_name')
            ->toArray();

        $templates = VfsChecklistTemplate::where('is_active', true)->orderBy('sort_order')->get();
        foreach ($templates as $tpl) {
            if (!in_array($tpl->item_name, $existingNames, true)) {
                VfsChecklist::create([
                    'application_id' => $application->id,
                    'item_name' => $tpl->item_name,
                    'is_checked' => false,
                    'sort_order' => $tpl->sort_order ?? 0,
                ]);
            }
        }

        return $this->sendResponse([
            'application_id' => $application->id,
            'checklist' => $application->vfsChecklist()->orderBy('sort_order')->get(),
        ], 'Checklist synced with templates.');
    }

    /**
     * List VFS checklist templates.
     */
    public function templates(): JsonResponse
    {
        $this->authorize('*application');

        $templates = VfsChecklistTemplate::orderBy('sort_order')->orderBy('id')->get();

        return $this->sendResponse($templates, 'Checklist templates retrieved successfully.');
    }

    /**
     * Create a VFS checklist template.
     */
    public function storeTemplate(Request $request): JsonResponse
    {
        $this->authorize('*application');

        $validated = $request->validate([
            'item_name' => ['required_without:document_name', 'string', 'max:255'],
            'document_name' => ['nullable', 'string', 'max:255'],
            'country_id' => ['nullable', 'integer'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $template = VfsChecklistTemplate::create([
            'item_name' => $validated['item_name'] ?? $validated['document_name'],
            'country_id' => $validated['country_id'] ?? null,
            'sort_order' => $validated['sort_order'] ?? ((VfsChecklistTemplate::max('sort_order') ?? 0) + 1),
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return $this->sendResponse($template, 'Checklist template created successfully.', 201);
    }

    /**
     * Update a VFS checklist template.
     */
    public function updateTemplate(Request $request, VfsChecklistTemplate $template): JsonResponse
    {
        $this->authorize('*application');

        $validated = $request->validate([
            'item_name' => ['sometimes', 'required', 'string', 'max:255'],
            'document_name' => ['sometimes', 'required', 'string', 'max:255'],
            'country_id' => ['nullable', 'integer'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if (isset($validated['document_name']) && !isset($validated['item_name'])) {
            $validated['item_name'] = $validated['document_name'];
        }
        unset($validated['document_name']);

        $template->update($validated);

        return $this->sendResponse($template->fresh(), 'Checklist template updated successfully.');
    }

    /**
     * Delete a VFS checklist template.
     */
    public function deleteTemplate(VfsChecklistTemplate $template): JsonResponse
    {
        $this->authorize('*application');

        $template->delete();

        return $this->sendResponse(null, 'Checklist template deleted successfully.');
    }
}
