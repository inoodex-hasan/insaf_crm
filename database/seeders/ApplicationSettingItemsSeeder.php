<?php

namespace Database\Seeders;

use App\Models\Application;
use App\Models\ApplicationItemStatus;
use App\Models\ApplicationSettingItem;
use App\Models\Country;
use Illuminate\Database\Seeder;

class ApplicationSettingItemsSeeder extends Seeder
{
    /**
     * Seed default tracking & payment items and backfill existing applications.
     */
    public function run(): void
    {
        $malaysia = Country::where('name', 'like', '%Malaysia%')->first();

        $defaults = [
            // Tracking Milestones
            [
                'country_id' => null,
                'type' => 'tracking',
                'name' => 'Offer Letter Received',
                'code' => 'offer_letter_received',
                'legacy_column' => 'offer_letter_received',
                'legacy_date_column' => 'offer_letter_received_date',
                'legacy_note_column' => null,
                'has_date' => true,
                'has_note' => false,
                'sort_order' => 10,
                'is_active' => true,
            ],
            [
                'country_id' => null,
                'type' => 'tracking',
                'name' => 'VFS Appointment / Slot',
                'code' => 'vfs_appointment',
                'legacy_column' => 'vfs_appointment',
                'legacy_date_column' => 'vfs_appointment_date',
                'legacy_note_column' => null,
                'has_date' => true,
                'has_note' => false,
                'sort_order' => 20,
                'is_active' => true,
            ],
            [
                'country_id' => null,
                'type' => 'tracking',
                'name' => 'File Submission',
                'code' => 'file_submission',
                'legacy_column' => 'file_submission',
                'legacy_date_column' => 'file_submission_date',
                'legacy_note_column' => null,
                'has_date' => true,
                'has_note' => false,
                'sort_order' => 30,
                'is_active' => true,
            ],
            [
                'country_id' => null,
                'type' => 'tracking',
                'name' => 'Invitation',
                'code' => 'invitation',
                'legacy_column' => 'invitation',
                'legacy_date_column' => 'invitation_date',
                'legacy_note_column' => null,
                'has_date' => true,
                'has_note' => false,
                'sort_order' => 40,
                'is_active' => true,
            ],
            [
                'country_id' => null,
                'type' => 'tracking',
                'name' => 'Interview',
                'code' => 'interview',
                'legacy_column' => 'interview',
                'legacy_date_column' => 'interview_date',
                'legacy_note_column' => null,
                'has_date' => true,
                'has_note' => false,
                'sort_order' => 50,
                'is_active' => true,
            ],
            [
                'country_id' => $malaysia?->id,
                'type' => 'tracking',
                'name' => 'VAL Done',
                'code' => 'val_done',
                'legacy_column' => 'val_done',
                'legacy_date_column' => null,
                'legacy_note_column' => null,
                'has_date' => false,
                'has_note' => false,
                'sort_order' => 60,
                'is_active' => true,
            ],

            // Payment Tracking Items
            [
                'country_id' => null,
                'type' => 'payment',
                'name' => 'Security Deposit',
                'code' => 'security_deposit_status',
                'legacy_column' => 'security_deposit_status',
                'legacy_date_column' => null,
                'legacy_note_column' => null,
                'has_date' => false,
                'has_note' => false,
                'sort_order' => 10,
                'is_active' => true,
            ],
            [
                'country_id' => null,
                'type' => 'payment',
                'name' => 'CVU Fee',
                'code' => 'cvu_fee_status',
                'legacy_column' => 'cvu_fee_status',
                'legacy_date_column' => null,
                'legacy_note_column' => null,
                'has_date' => false,
                'has_note' => false,
                'sort_order' => 20,
                'is_active' => true,
            ],
            [
                'country_id' => null,
                'type' => 'payment',
                'name' => 'Admission Fee',
                'code' => 'admission_fee_status',
                'legacy_column' => 'admission_fee_status',
                'legacy_date_column' => null,
                'legacy_note_column' => null,
                'has_date' => false,
                'has_note' => false,
                'sort_order' => 30,
                'is_active' => true,
            ],
            [
                'country_id' => null,
                'type' => 'payment',
                'name' => 'Final Payment',
                'code' => 'final_payment_status',
                'legacy_column' => 'final_payment_status',
                'legacy_date_column' => null,
                'legacy_note_column' => null,
                'has_date' => false,
                'has_note' => false,
                'sort_order' => 40,
                'is_active' => true,
            ],
            [
                'country_id' => null,
                'type' => 'payment',
                'name' => 'EMGS Payment',
                'code' => 'emgs_payment_status',
                'legacy_column' => 'emgs_payment_status',
                'legacy_date_column' => null,
                'legacy_note_column' => null,
                'has_date' => false,
                'has_note' => false,
                'sort_order' => 50,
                'is_active' => true,
            ],
            [
                'country_id' => null,
                'type' => 'payment',
                'name' => 'File Opening Fee',
                'code' => 'file_opening_fee_status',
                'legacy_column' => 'file_opening_fee_status',
                'legacy_date_column' => null,
                'legacy_note_column' => null,
                'has_date' => false,
                'has_note' => false,
                'sort_order' => 60,
                'is_active' => true,
            ],
            [
                'country_id' => null,
                'type' => 'payment',
                'name' => 'Application Fee',
                'code' => 'application_fee_status',
                'legacy_column' => 'application_fee_status',
                'legacy_date_column' => null,
                'legacy_note_column' => null,
                'has_date' => false,
                'has_note' => false,
                'sort_order' => 70,
                'is_active' => true,
            ],
            [
                'country_id' => null,
                'type' => 'payment',
                'name' => 'Docs Translation Fee',
                'code' => 'docs_translation_fee_status',
                'legacy_column' => 'docs_translation_fee_status',
                'legacy_date_column' => null,
                'legacy_note_column' => null,
                'has_date' => false,
                'has_note' => false,
                'sort_order' => 80,
                'is_active' => true,
            ],
            [
                'country_id' => null,
                'type' => 'payment',
                'name' => 'Docs Ready Fee',
                'code' => 'docs_ready_fee_status',
                'legacy_column' => 'docs_ready_fee_status',
                'legacy_date_column' => null,
                'legacy_note_column' => null,
                'has_date' => false,
                'has_note' => false,
                'sort_order' => 90,
                'is_active' => true,
            ],
            [
                'country_id' => null,
                'type' => 'payment',
                'name' => 'Embassy Fee',
                'code' => 'embassy_fee_status',
                'legacy_column' => 'embassy_fee_status',
                'legacy_date_column' => null,
                'legacy_note_column' => 'embassy_fee_note',
                'has_date' => false,
                'has_note' => true,
                'sort_order' => 100,
                'is_active' => true,
            ],
            [
                'country_id' => null,
                'type' => 'payment',
                'name' => 'Others Fee',
                'code' => 'others_fee_status',
                'legacy_column' => 'others_fee_status',
                'legacy_date_column' => null,
                'legacy_note_column' => 'others_fee_note',
                'has_date' => false,
                'has_note' => true,
                'sort_order' => 110,
                'is_active' => true,
            ],

            // Application Status Dropdown Values (single source of truth)
            ['country_id' => null, 'type' => 'status', 'name' => 'Pending', 'code' => 'pending', 'has_date' => false, 'has_note' => false, 'sort_order' => 10, 'is_active' => true, 'is_system' => true],
            ['country_id' => null, 'type' => 'status', 'name' => 'Need Revision (Doc Correction)', 'code' => 'need_revision', 'has_date' => false, 'has_note' => false, 'sort_order' => 20, 'is_active' => true, 'is_system' => true],
            ['country_id' => null, 'type' => 'status', 'name' => 'Ready For Apply', 'code' => 'ready_for_apply', 'has_date' => false, 'has_note' => false, 'sort_order' => 30, 'is_active' => true, 'is_system' => false],
            ['country_id' => null, 'type' => 'status', 'name' => 'Applied', 'code' => 'applied', 'has_date' => false, 'has_note' => false, 'sort_order' => 40, 'is_active' => true, 'is_system' => false],
            ['country_id' => null, 'type' => 'status', 'name' => 'Under Review', 'code' => 'under_review', 'has_date' => false, 'has_note' => false, 'sort_order' => 50, 'is_active' => true, 'is_system' => false],
            ['country_id' => null, 'type' => 'status', 'name' => 'Offer Issued', 'code' => 'offer_issued', 'has_date' => false, 'has_note' => false, 'sort_order' => 60, 'is_active' => true, 'is_system' => false],
            ['country_id' => null, 'type' => 'status', 'name' => 'Conditional Offer', 'code' => 'conditional_offer', 'has_date' => false, 'has_note' => false, 'sort_order' => 70, 'is_active' => true, 'is_system' => false],
            ['country_id' => null, 'type' => 'status', 'name' => 'Unconditional Offer', 'code' => 'unconditional_offer', 'has_date' => false, 'has_note' => false, 'sort_order' => 80, 'is_active' => true, 'is_system' => false],
            ['country_id' => null, 'type' => 'status', 'name' => 'Rejected', 'code' => 'rejected', 'has_date' => false, 'has_note' => false, 'sort_order' => 90, 'is_active' => true, 'is_system' => false],
            ['country_id' => null, 'type' => 'status', 'name' => 'Withdrawn', 'code' => 'withdrawn', 'has_date' => false, 'has_note' => false, 'sort_order' => 100, 'is_active' => true, 'is_system' => true],
            ['country_id' => null, 'type' => 'status', 'name' => 'Visa Processing', 'code' => 'visa_processing', 'has_date' => false, 'has_note' => false, 'sort_order' => 110, 'is_active' => true, 'is_system' => false],
            ['country_id' => null, 'type' => 'status', 'name' => 'Enrolled', 'code' => 'enrolled', 'has_date' => false, 'has_note' => false, 'sort_order' => 120, 'is_active' => true, 'is_system' => false],
            ['country_id' => null, 'type' => 'status', 'name' => 'Successfully Completed', 'code' => 'successfully_completed', 'has_date' => false, 'has_note' => false, 'sort_order' => 130, 'is_active' => true, 'is_system' => true],
        ];

        $seededItems = collect();

        foreach ($defaults as $data) {
            $item = ApplicationSettingItem::updateOrCreate(
                [
                    'type' => $data['type'],
                    'code' => $data['code'],
                    'country_id' => $data['country_id'],
                ],
                $data
            );
            $seededItems->push($item);
        }

        // Backfill existing applications into application_item_statuses
        Application::chunkById(100, function ($applications) use ($seededItems) {
            foreach ($applications as $application) {
                foreach ($seededItems as $item) {
                    if (!$item->legacy_column) {
                        continue;
                    }

                    $isChecked = (bool) $application->{$item->legacy_column};
                    $itemDate = $item->legacy_date_column ? $application->{$item->legacy_date_column} : null;
                    $note = $item->legacy_note_column ? $application->{$item->legacy_note_column} : null;

                    if (!$isChecked && !$itemDate && empty($note)) {
                        continue;
                    }

                    ApplicationItemStatus::updateOrCreate(
                        [
                            'application_id' => $application->id,
                            'application_setting_item_id' => $item->id,
                        ],
                        [
                            'is_checked' => $isChecked,
                            'item_date' => $itemDate,
                            'note' => $note,
                        ]
                    );
                }
            }
        });
    }
}
