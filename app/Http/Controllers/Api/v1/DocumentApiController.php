<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\AgreementTemplate;
use App\Models\LearningResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Storage, Validator};

class DocumentApiController extends BaseApiController
{
    public function index(Request $request): JsonResponse
    {
        $query = LearningResource::with(['country:id,name', 'creator:id,name'])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->latest('id');

        if ($countryId = $request->get('country_id')) {
            $query->where('country_id', $countryId);
        }

        if ($category = $request->get('category')) {
            $query->where('category', $category);
        }

        if ($search = trim((string) $request->get('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('description', 'like', "%{$search}%")
                  ->orWhere('file_name', 'like', "%{$search}%");
            });
        }

        $perPage = max(1, min(100, (int) $request->get('per_page', 15)));
        $documents = $query->paginate($perPage);

        $documents->getCollection()->transform(function ($doc) {
            $doc->file_url = $doc->file_path ? Storage::disk('public')->url($doc->file_path) : null;
            return $doc;
        });

        return $this->sendPaginated($documents, 'Documents retrieved successfully.');
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => ['required', 'string', 'max:255'],
            'country_id' => ['nullable', 'exists:countries,id'],
            'category' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string'],
            'file' => ['nullable', 'file', 'max:20480'],
            'external_link' => ['nullable', 'url'],
            'video_url' => ['nullable', 'url'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $data = $validator->validated();
        $data['created_by'] = $request->user()->id;
        $data['is_active'] = true;

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $path = $file->store('learning-resources', 'public');
            $data['file_path'] = $path;
            $data['file_name'] = $file->getClientOriginalName();
            $data['file_type'] = $file->getClientOriginalExtension();
            $data['file_size'] = $file->getSize();
        }

        unset($data['file']);
        $document = LearningResource::create($data);
        $document->load(['country:id,name', 'creator:id,name']);
        $document->file_url = $document->file_path ? Storage::disk('public')->url($document->file_path) : null;

        return $this->sendResponse($document, 'Document uploaded successfully.', 201);
    }

    public function show(LearningResource $document): JsonResponse
    {
        $document->load(['country:id,name', 'creator:id,name']);
        $document->file_url = $document->file_path ? Storage::disk('public')->url($document->file_path) : null;

        return $this->sendResponse($document, 'Document details retrieved successfully.');
    }

    public function destroy(LearningResource $document): JsonResponse
    {
        if ($document->file_path && Storage::disk('public')->exists($document->file_path)) {
            Storage::disk('public')->delete($document->file_path);
        }

        $document->delete();
        return $this->sendResponse(null, 'Document deleted successfully.');
    }

    /**
     * List active agreement, clearance, and declaration templates.
     */
    public function agreementTemplates(Request $request): JsonResponse
    {
        $query = AgreementTemplate::with('country:id,name')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($type = $request->get('type')) {
            $query->where('type', $type);
        }

        if ($countryId = $request->get('country_id')) {
            $query->where('country_id', $countryId);
        }

        return $this->sendResponse($query->get(), 'Agreement templates retrieved successfully.');
    }

    /**
     * Generate agreement, clearance, or declaration as PDF or DOCX.
     */
    public function generateAgreement(Request $request)
    {
        return app(\App\Http\Controllers\Admin\LearningResourceController::class)->generateAgreement($request);
    }
}
