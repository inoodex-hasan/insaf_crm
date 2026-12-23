<?php

namespace Database\Seeders;

use App\Models\ApplicationSettingItem;
use App\Models\Country;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CountryApplicationStatusesSeeder extends Seeder
{
    /**
     * Seed country-specific application statuses for the 13 configured countries.
     * Leaves all existing global/system statuses untouched.
     * Skips countries not present in the current database (no auto-create).
     */
    public function run(): void
    {
        $countryStatuses = [
            'Malaysia' => [
                'Pending OL',
                'Pending Invitation',
                'Pending Slot',
                'Pending Submission',
                'Pending Interview',
                'Visa Result',
                'File Withdrawn',
            ],
            'Russia' => [
                'Documents Correction',
                'Pending Translation',
                'Pending Application',
                'Pending Tuition Fee',
                'Pending Invitation',
                'Pending Slot',
                'Pending Submission',
                'Pending Visa Result',
                'Visa Approved/Refused',
                'Pending Due Payment',
                'Pending Flight',
                'Flight Done',
            ],
            'Malta' => [
                'Pending Application',
                'Pending OL',
                'Pending Admin & CVU',
                'Pending Docs Payment',
                'Pending Submission',
                'Pending Visa Result',
                'Visa Approved/Refused',
                'Pending Due Payment',
                'Pending Flight',
                'Flight Done',
            ],
            'South Korea' => [
                'Pending Application',
                'Pending Docs Payment',
                'Pending OL',
                'Pending Tuition Fee',
                'Pending Due Docs Payment',
                'Pending Docs Submission',
                'Pending Visa Result',
                'Visa Approved/Refused',
                'Pending Due Payment',
                'Pending Flight',
                'Flight Done',
            ],
            'Hungary' => [
                'Pending Application Fee',
                'Pending Application',
                'Pending University Interview',
                'Pending OL',
                'Pending Tuition Fee',
                'Pending Docs Payment',
                'Pending VFS Slot',
                'Pending Submission',
                'Visa Approved/Refused',
                'Pending Due Payment',
                'Pending Flight',
                'Flight Done',
            ],
            'Cyprus' => [
                'Pending Application',
                'Pending OL',
                'Pending Tuition Fee',
                'Pending Documents Payment',
                'Pending DHL',
                'Pending Blue Paper',
                'Pending Due Payment',
                'Pending Flight',
                'Flight Done',
            ],
            'Greece' => [
                'Pending Application',
                'Pending OL',
                'Pending India Visa',
                'Pending GVCW Appointed',
                'Pending Docs Payment',
                'Pending Submission to VFS',
                'Pending Embassy Appointment',
                'Dhaka to Delhi Fly',
                'Pending Visa',
                'Visa Approved/Refused',
                'Pending Due Payment',
                'Pending Flight',
                'Flight Done',
            ],
            'Italy' => [
                'Pending Application',
                'Pending University Interview',
                'Pending OL',
                'Pending Cimea',
                'Pending Docs Payment',
                'Pending Visa Appointment',
                'Pending Visa',
                'Visa Approved/Refused',
                'Pending Flight',
                'Flight Done',
            ],
            'Lithuania' => [
                'Pending Application',
                'Pending University Interview',
                'Pending OL',
                'Pending Tuition Fee',
                'Pending Docs Payment',
                'Pending MIGRIS Application',
                'Pending VFS Appointment',
                'Pending VFS Submission',
                'Pending MIGRIS Interview',
                'Pending TRP',
                'TRP Approved or Refused',
                'Pending Flight',
                'Flight Done',
            ],
            'Canada' => [
                'Pending Application',
                'Pending OL',
                'Pending Tuition Fee',
                'Pending Docs Payment',
                'Pending IRCC Portal Submission',
                'Pending Biometrics',
                'Pending Medical',
                'Pending Passport Submission',
                'Pending Visa Result',
                'Visa Approved/Refused',
                'Pending Due Payment',
                'Pending Flight',
                'Flight Done',
            ],
            'UK' => [
                'Pending Application',
                'Pending OL',
                'Pending University Deposit',
                'Pending CAS Interview',
                'Pending Visa Apply',
                'Pending Biometrics',
                'Pending UKVI Decision',
                'Visa Approved/Refused',
                'Pending Flight',
                'Flight Done',
            ],
            'India' => [
                'Pending Application',
                'Pending OL',
                'Pending Tuition Fee',
                'Pending Visa Submission',
                'Pending Visa Result',
                'Visa Approved/Refused',
                'Pending Flight',
                'Flight Done',
            ],
            'Germany' => [
                'Pending Application',
                'Pending University Interview',
                'Pending OL',
                'Pending Tuition Fee',
                'Pending Docs Payment',
                'Pending VFS Slot',
                'Pending Submission',
                'Pending Visa Result',
                'Visa Approved/Refused',
                'Pending Due Payment',
                'Pending Flight',
                'Flight Done',
            ],
        ];

        $seededCount = 0;

        foreach ($countryStatuses as $countryName => $statuses) {
            $country = Country::whereRaw('LOWER(name) = ?', [strtolower($countryName)])->first();

            if (!$country) {
                if ($this->command) {
                    $this->command->warn("Skipped '{$countryName}': country not found in database.");
                }
                continue;
            }

            $sortOrder = 100;
            foreach ($statuses as $label) {
                $code = Str::slug($label, '_');

                ApplicationSettingItem::updateOrCreate(
                    [
                        'type' => 'status',
                        'country_id' => $country->id,
                        'code' => $code,
                    ],
                    [
                        'name' => $label,
                        'has_date' => false,
                        'has_note' => false,
                        'sort_order' => $sortOrder,
                        'is_active' => true,
                        'is_system' => false,
                    ]
                );

                $sortOrder += 10;
                $seededCount++;
            }

            if ($this->command) {
                $this->command->info("Seeded " . count($statuses) . " statuses for {$country->name}.");
            }
        }

        if ($this->command) {
            $this->command->info("Done! Total country-specific statuses seeded/updated: {$seededCount}.");
        }
    }
}
