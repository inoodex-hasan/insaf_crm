<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Application extends Model
{
    protected $fillable = [
        'application_id',
        'student_id',
        'university_id',
        'course_id',
        'course_intake_id',
        'tuition_fee',
        'total_fee',
        'status',
        'video_taken',
        'review_taken',
        'referrals',
        'notes',
        'created_by',
        'offer_letter_received',
        'offer_letter_received_date',
        'invitation',
        'invitation_date',
        'vfs_appointment',
        'val_done',
        'vfs_appointment_date',
        'file_submission',
        'file_submission_date',
        'interview',
        'interview_date',
        'visa_status',
        'visa_decision_date',
        'visa_approval_date',
        'tuition_fee_status',
        'service_charge_status',
        'application_priority',
        'internal_notes',
        'documents_checklist',
        'final_status',
        'security_deposit_status',
        'cvu_fee_status',
        'admission_fee_status',
        'final_payment_status',
        'emgs_payment_status',
        'file_opening_fee_status',
        'application_fee_status',
        'docs_translation_fee_status',
        'docs_ready_fee_status',
        'embassy_fee_status',
        'embassy_fee_note',
        'others_fee_status',
        'others_fee_note',
        'emgs_score',
        'vfs_result',
        'vfs_note',
    ];

    protected $casts = [
        'tuition_fee' => 'decimal:2',
        'total_fee' => 'decimal:2',
        'offer_letter_received' => 'boolean',
        'invitation' => 'boolean',
        'vfs_appointment' => 'boolean',
        'val_done' => 'boolean',
        'file_submission' => 'boolean',
        'interview' => 'boolean',
        'security_deposit_status' => 'boolean',
        'cvu_fee_status' => 'boolean',
        'admission_fee_status' => 'boolean',
        'final_payment_status' => 'boolean',
        'emgs_payment_status' => 'boolean',
        'file_opening_fee_status' => 'boolean',
        'application_fee_status' => 'boolean',
        'docs_translation_fee_status' => 'boolean',
        'docs_ready_fee_status' => 'boolean',
        'embassy_fee_status' => 'boolean',
        'others_fee_status' => 'boolean',
        'video_taken' => 'boolean',
        'review_taken' => 'boolean',
        'offer_letter_received_date' => 'date',
        'invitation_date' => 'date',
        'vfs_appointment_date' => 'date',
        'file_submission_date' => 'date',
        'interview_date' => 'date',
        'visa_decision_date' => 'date',
        'visa_approval_date' => 'date',
        'documents_checklist' => 'array',
    ];

    protected static function booted()
    {
        static::creating(function ($application) {
            $lastApplication = static::whereYear('created_at', date('Y'))->latest('id')->first();
            $nextNumber = $lastApplication ? ((int) substr($lastApplication->application_id, -5)) + 1 : 1;
            $application->application_id = 'APP-' . date('Y') . '-' . str_pad($nextNumber, 5, '0', STR_PAD_LEFT);
        });

        static::saving(function ($application) {
            // Auto-set dates when boolean fields are toggled
            if ($application->offer_letter_received) {
                $application->offer_letter_received_date = $application->offer_letter_received_date ?? now();
            } else {
                $application->offer_letter_received_date = null;
            }

            if ($application->vfs_appointment) {
                $application->vfs_appointment_date = $application->vfs_appointment_date ?? now();
            } else {
                $application->vfs_appointment_date = null;
            }

            if ($application->file_submission) {
                $application->file_submission_date = $application->file_submission_date ?? now();
            } else {
                $application->file_submission_date = null;
            }

            if ($application->invitation) {
                $application->invitation_date = $application->invitation_date ?? now();
            } else {
                $application->invitation_date = null;
            }

            if ($application->interview) {
                $application->interview_date = $application->interview_date ?? now();
            } else {
                $application->interview_date = null;
            }

            // Auto-set visa approval date when status changes to approved
            if ($application->visa_status === 'approved' && !$application->visa_approval_date) {
                $application->visa_approval_date = now();
            }

            // Clear visa approval date if status is not approved
            if ($application->visa_status !== 'approved') {
                $application->visa_approval_date = null;
            }
        });
    }

    public function student()
    {
        return $this->belongsTo(Student::class);
    }

    public function university()
    {
        return $this->belongsTo(University::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function intake()
    {
        return $this->belongsTo(CourseIntake::class, 'course_intake_id');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function vfsChecklist()
    {
        return $this->hasMany(VfsChecklist::class);
    }

    public function commissions()
    {
        return $this->hasMany(Commission::class);
    }

    public function documents()
    {
        return $this->hasMany(MarketingDocument::class);
    }

    public function itemStatuses()
    {
        return $this->hasMany(ApplicationItemStatus::class);
    }

    /**
     * Resolve the destination country ID for this application.
     */
    public function getResolvedCountryIdAttribute(): ?int
    {
        return $this->university?->country_id
            ?? $this->student?->country_id
            ?? null;
    }

    /**
     * Sync dynamic application tracking/payment items from request input,
     * and mirror values back to legacy columns when mapped.
     */
    public function syncDynamicItems(array $submittedItems, ?int $userId = null): void
    {
        if (empty($submittedItems)) {
            return;
        }

        $settingItems = ApplicationSettingItem::whereIn('id', array_keys($submittedItems))
            ->get()
            ->keyBy('id');

        $legacyUpdates = [];

        foreach ($submittedItems as $itemId => $payload) {
            $settingItem = $settingItems->get((int) $itemId);
            if (!$settingItem) {
                continue;
            }

            $isChecked = !empty($payload['is_checked']);
            $itemDate = null;
            if ($settingItem->has_date && $isChecked) {
                $itemDate = !empty($payload['item_date']) ? $payload['item_date'] : now()->toDateString();
            }
            $note = $settingItem->has_note ? ($payload['note'] ?? null) : null;

            $this->itemStatuses()->updateOrCreate(
                ['application_setting_item_id' => $settingItem->id],
                [
                    'is_checked' => $isChecked,
                    'item_date' => $itemDate,
                    'note' => $note,
                    'updated_by' => $userId,
                ]
            );

            if ($settingItem->legacy_column && in_array($settingItem->legacy_column, $this->fillable, true)) {
                $legacyUpdates[$settingItem->legacy_column] = $isChecked;
            }
            if ($settingItem->legacy_date_column && in_array($settingItem->legacy_date_column, $this->fillable, true)) {
                $legacyUpdates[$settingItem->legacy_date_column] = $itemDate;
            }
            if ($settingItem->legacy_note_column && in_array($settingItem->legacy_note_column, $this->fillable, true)) {
                $legacyUpdates[$settingItem->legacy_note_column] = $note;
            }
        }

        if (!empty($legacyUpdates)) {
            $this->update($legacyUpdates);
        }
    }

    public function getDerivedTrackingStatusAttribute(): string
    {
        if ($this->final_status === 'cancelled') {
            return 'Withdraw';
        }
        if ($this->final_status === 'completed') {
            return 'Payment Done - Flight Done';
        }
        if ($this->val_done) {
            return 'VAL Done';
        }
        if ($this->visa_status === 'approved') {
            if ($this->final_payment_status || $this->service_charge_status === 'paid') {
                return 'Payment Done - Flight Pending';
            }
            return 'Visa Done - Payment Pending';
        }
        if (in_array($this->status, ['doc_correction', 'need_revision', 'needs_revision'], true) || $this->visa_status === 'rejected') {
            return 'Need Revision (Doc Correction)';
        }
        if ($this->emgs_payment_status) {
            if ($this->emgs_score !== null) {
                return 'EMGS Running';
            }
            return 'EMGS Paid';
        }
        if ($this->offer_letter_received) {
            return 'EMGS Pending';
        }
        if (in_array($this->service_charge_status, ['paid', 'partial'], true)) {
            return 'After Agreement';
        }

        return 'OL Pending';
    }
}
