<?php

namespace App\Http\Resources\v1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class StudentDetailResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        $latestApplication = $this->relationLoaded('applications')
            ? $this->applications->sortByDesc('id')->first()
            : null;
        $vfsChecklist = $latestApplication?->relationLoaded('vfsChecklist')
            ? $latestApplication->vfsChecklist
            : collect();
        $vfsStatus = $latestApplication
            ? ($vfsChecklist->isEmpty()
                ? 'not_started'
                : ($vfsChecklist->every(fn ($item) => $item->is_checked) ? 'completed' : 'in_progress'))
            : null;

        // Build document URLs safely
        $formatDoc = function (array $doc, string $defaultName, int|string $index, string $type): array {
            $path = $doc['path'] ?? '';
            $name = $doc['name'] ?? $defaultName;
            $ext = strtolower(pathinfo($path ?: $name, PATHINFO_EXTENSION));
            $mimeMap = [
                'pdf' => 'application/pdf',
                'doc' => 'application/msword',
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'jpg' => 'image/jpeg',
                'jpeg' => 'image/jpeg',
                'png' => 'image/png',
            ];
            $query = $type === 'translation_documents' ? '?type=translation_documents' : '';

            return [
                'index' => (int) $index,
                'name' => $name,
                'path' => $path,
                'url' => !empty($path) ? Storage::disk('public')->url($path) : null,
                'download_url' => !empty($path) ? url("/api/v1/students/{$this->id}/documents/{$index}/download{$query}") : null,
                'file_type' => $ext !== '' ? $ext : null,
                'mime_type' => $mimeMap[$ext] ?? ($ext !== '' ? 'application/octet-stream' : null),
            ];
        };

        $formattedDocuments = [];
        if (!empty($this->documents) && is_array($this->documents)) {
            foreach ($this->documents as $idx => $doc) {
                if (is_array($doc)) {
                    $formattedDocuments[] = $formatDoc($doc, 'Document', $idx, 'documents');
                }
            }
        }

        $formattedTranslationDocs = [];
        if (!empty($this->translation_documents) && is_array($this->translation_documents)) {
            foreach ($this->translation_documents as $idx => $tdoc) {
                if (is_array($tdoc)) {
                    $formattedTranslationDocs[] = $formatDoc($tdoc, 'Translation Document', $idx, 'translation_documents');
                }
            }
        }

        return [
            'id' => $this->id,
            'full_name' => $this->full_name,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'whatsapp_username' => $this->whatsapp_username,
            'whatsapp_url' => $this->whatsapp_url,
            'plain_password' => $this->plain_password,
            'passport_number' => $this->passport_number,
            'passport_validity' => $this->passport_validity?->format('Y-m-d'),
            'dob' => $this->dob?->format('Y-m-d'),
            'father_name' => $this->father_name,
            'mother_name' => $this->mother_name,
            'sponsor_phone' => $this->sponsor_phone,
            'address' => $this->address,
            'ssc_result' => $this->ssc_result,
            'hsc_result' => $this->hsc_result,
            'ielts_score' => $this->ielts_score,
            'subject' => $this->subject,
            'package_amount' => (float) $this->package_amount,
            'total_paid' => (float) $this->total_paid_amount,
            'due_balance' => (float) $this->due_balance,
            'remarks' => $this->remarks,
            'available_remarks' => $this->available_remarks,
            'notes' => $this->notes,
            'current_status' => $this->getAttribute('current_status'),
            'current_stage' => $this->getAttribute('current_stage'),
            'calculated_payment_status' => $this->calculated_payment_status,
            'vfs_status' => $vfsStatus,

            'country' => $this->whenLoaded('country', function () {
                return [
                    'id' => $this->country->id,
                    'name' => $this->country->name,
                ];
            }),
            'university' => $this->whenLoaded('university', function () {
                return [
                    'id' => $this->university->id,
                    'name' => $this->university->name,
                ];
            }),
            'course' => $this->whenLoaded('course', function () {
                return [
                    'id' => $this->course->id,
                    'name' => $this->course->name,
                ];
            }),
            'intake' => $this->whenLoaded('intake', function () {
                return [
                    'id' => $this->intake->id,
                    'name' => $this->intake->intake_name,
                ];
            }),

            'assigned_marketing' => $this->whenLoaded('marketingAssignee', function () {
                return [
                    'id' => $this->marketingAssignee->id,
                    'name' => $this->marketingAssignee->name,
                ];
            }),
            'assigned_consultant' => $this->whenLoaded('consultantAssignee', function () {
                return [
                    'id' => $this->consultantAssignee->id,
                    'name' => $this->consultantAssignee->name,
                ];
            }),
            'assigned_application' => $this->whenLoaded('applicationAssignee', function () {
                return [
                    'id' => $this->applicationAssignee->id,
                    'name' => $this->applicationAssignee->name,
                ];
            }),

            'documents' => $formattedDocuments,
            'translation_documents' => $formattedTranslationDocs,

            'applications' => $this->whenLoaded('applications', function () {
                return $this->applications->map(function ($app) {
                    return [
                        'id' => $app->id,
                        'application_id' => $app->application_id,
                        'university' => $app->university?->name,
                        'course' => $app->course?->name,
                        'status' => $app->status,
                        'visa_status' => $app->visa_status,
                        'vfs_status' => $app->vfsChecklist->isEmpty()
                            ? 'not_started'
                            : ($app->vfsChecklist->every(fn ($item) => $item->is_checked) ? 'completed' : 'in_progress'),
                        'created_at' => $app->created_at?->format('Y-m-d'),
                    ];
                });
            }),

            'invoices' => $this->whenLoaded('invoices', function () {
                return $this->invoices->map(function ($invoice) {
                    return [
                        'id' => $invoice->id,
                        'invoice_number' => $invoice->invoice_number,
                        'date' => $invoice->date?->format('Y-m-d'),
                        'due_date' => $invoice->due_date?->format('Y-m-d'),
                        'total_amount' => (float) $invoice->total_amount,
                        'status' => $invoice->status,
                        'notes' => $invoice->notes,
                    ];
                });
            }),

            'activities' => $this->whenLoaded('activities', function () {
                return $this->activities->map(function ($activity) {
                    return [
                        'id' => $activity->id,
                        'type' => $activity->type,
                        'title' => $activity->title,
                        'description' => $activity->description,
                        'properties' => $activity->properties,
                        'user' => $activity->user ? [
                            'id' => $activity->user->id,
                            'name' => $activity->user->name,
                        ] : null,
                        'created_at' => $activity->created_at?->toIso8601String(),
                    ];
                });
            }),

            'payments' => $this->whenLoaded('payments', function () {
                return $this->payments->map(function ($p) {
                    return [
                        'id' => $p->id,
                        'amount' => (float) $p->amount,
                        'payment_date' => $p->payment_date?->format('Y-m-d'),
                        'payment_method' => $p->payment_method,
                        'reference_number' => $p->reference_number,
                        'receipt_number' => $p->receipt_number,
                        'payment_status' => $p->payment_status,
                        'payment_type' => $p->payment_type,
                        'account' => $p->account ? [
                            'id' => $p->account->id,
                            'name' => $p->account->account_name,
                            'type' => $p->account->account_type,
                        ] : null,
                    ];
                });
            }),

            'creator' => $this->whenLoaded('creator', function () {
                return [
                    'id' => $this->creator->id,
                    'name' => $this->creator->name,
                ];
            }),

            'created_at' => $this->created_at?->format('Y-m-d'),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
