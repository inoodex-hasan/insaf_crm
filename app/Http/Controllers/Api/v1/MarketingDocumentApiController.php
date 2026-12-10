<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\Application;
use App\Models\MarketingDocument;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

class MarketingDocumentApiController extends BaseApiController
{
    /**
     * List applications with SOP/CV/CL document statuses, or fetch a single application's documents.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('*digital_marketing');

        if ($request->filled('application_id')) {
            $application = Application::with('student:id,first_name,last_name,phone')->findOrFail($request->input('application_id'));
            $documents = [];

            foreach (['sop', 'cv', 'cl'] as $type) {
                $documents[$type] = MarketingDocument::firstOrCreate(
                    [
                        'application_id' => $application->id,
                        'document_type' => $type,
                    ],
                    [
                        'document_name' => strtoupper($type),
                        'status' => 'not_received',
                        'created_by' => auth()->id(),
                    ]
                );
            }

            return $this->sendResponse([
                'application' => $application,
                'documents' => $documents,
            ], 'Application marketing documents retrieved successfully.');
        }

        $query = Application::with(['student:id,first_name,last_name,phone', 'documents']);

        if ($request->filled('search')) {
            $search = (string) $request->input('search');
            $query->where(function ($q) use ($search) {
                $q->where('application_id', 'like', "%{$search}%")
                    ->orWhereHas('student', function ($sq) use ($search) {
                        $sq->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%");
                    });
            });
        }

        foreach (['sop', 'cv', 'cl'] as $type) {
            $param = "{$type}_status";
            if ($request->filled($param)) {
                $status = (string) $request->input($param);
                $query->whereHas('documents', function ($q) use ($type, $status) {
                    $q->where('document_type', $type)->where('status', $status);
                });
            }
        }

        if ($request->filled('vfs_date')) {
            $query->whereDate('vfs_appointment_date', $request->input('vfs_date'));
        }

        $applications = $query->get()->map(function ($app) {
            $docs = $app->documents->pluck('status', 'document_type')->toArray();
            $isComplete = true;
            foreach (['sop', 'cv', 'cl'] as $type) {
                if (!isset($docs[$type]) || $docs[$type] !== 'submitted') {
                    $isComplete = false;
                    break;
                }
            }
            $app->is_fully_submitted = $isComplete;
            return $app;
        })->sort(function ($a, $b) {
            if ($a->is_fully_submitted !== $b->is_fully_submitted) {
                return $a->is_fully_submitted ? 1 : -1;
            }
            if ($a->vfs_appointment_date === null && $b->vfs_appointment_date !== null) {
                return 1;
            }
            if ($a->vfs_appointment_date !== null && $b->vfs_appointment_date === null) {
                return -1;
            }
            return strcmp((string) $a->vfs_appointment_date, (string) $b->vfs_appointment_date);
        })->values();

        $perPage = min(100, max(1, (int) $request->integer('per_page', 20)));
        $page = max(1, (int) $request->integer('page', 1));
        $paginated = new LengthAwarePaginator(
            $applications->forPage($page, $perPage)->values(),
            $applications->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return $this->sendPaginated($paginated, 'Marketing documents list retrieved successfully.');
    }

    /**
     * Create or update SOP, CV, and Cover Letter statuses for an application.
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('*digital_marketing');

        $validated = $request->validate([
            'application_id' => 'required|exists:applications,id',
            'documents' => 'required|array|min:1',
            'documents.*.status' => 'required|in:pending,received,not_received,ready,submitted',
        ]);

        $updated = [];
        foreach ($validated['documents'] as $type => $data) {
            $updated[$type] = MarketingDocument::updateOrCreate(
                [
                    'application_id' => $validated['application_id'],
                    'document_type' => $type,
                ],
                [
                    'document_name' => strtoupper((string) $type),
                    'status' => $data['status'],
                    'created_by' => auth()->id(),
                ]
            );
        }

        return $this->sendResponse([
            'application_id' => (int) $validated['application_id'],
            'documents' => $updated,
        ], 'Document statuses updated successfully.');
    }
}
