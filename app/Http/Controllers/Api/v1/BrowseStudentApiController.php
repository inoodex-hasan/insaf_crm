<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\Country;
use App\Models\PartnerAgency;
use App\Models\Student;
use App\Models\University;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BrowseStudentApiController extends BaseApiController
{
    private const STATUS_COLORS = [
        'EMGS Pending' => '#84cc16',
        'EMGS Paid' => '#86efac',
        'EMGS Running' => '#06b6d4',
        'VAL Done' => '#3b82f6',
        'Visa Done - Payment Pending' => '#8b5cf6',
        'Payment Done - Flight Pending' => '#ec4899',
        'Payment Done - Flight Done' => '#ef4444',
        'Need Revision (Doc Correction)' => '#f97316',
        'OL Pending' => '#eab308',
        'After Agreement' => '#14b8a6',
        'Withdraw' => '#9ca3af',
        'No status' => '#6b7280',
    ];

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        if (!$user || (!$user->isAdminOrSuperAdmin() && !$user->hasAnyRole(['administration', 'administrator', 'admin', 'super-admin', 'superadmin']))) {
            return $this->sendError('Unauthorized. Admin or Super Admin access is required.', [], 403);
        }

        $countryId = $request->get('country_id');
        $universityId = $request->get('university_id');
        $partnerAgencyId = $request->get('partner_agency_id');
        $statusFilter = $request->get('status');
        $search = trim((string) $request->get('search'));

        $countries = Country::where('status', 1)
            ->withCount('students')
            ->orderByDesc('students_count')
            ->orderBy('name')
            ->get(['id', 'name']);

        $uniQuery = University::with('country:id,name');
        if ($countryId) {
            $uniQuery->where('country_id', $countryId);
        }
        $universities = $uniQuery->get(['id', 'country_id', 'name'])
            ->map(function ($uni) use ($countryId) {
                $countQuery = Student::query();
                if ($countryId) {
                    $countQuery->where('country_id', $countryId);
                }
                $uni->students_count = $countQuery->where(function ($q) use ($uni) {
                    $q->where('university_id', $uni->id)
                      ->orWhereHas('applications', fn ($aq) => $aq->where('university_id', $uni->id));
                })->count();
                return $uni;
            })
            ->sortBy([['students_count', 'desc'], ['name', 'asc']])
            ->values();

        $partnerAgencies = PartnerAgency::withCount(['commissions as students_count' => function ($q) use ($countryId) {
            if ($countryId) {
                $q->whereHas('student', fn ($sq) => $sq->where('country_id', $countryId));
            }
            $q->select(DB::raw('COUNT(DISTINCT student_id)'));
        }])
            ->orderByDesc('students_count')
            ->orderBy('name')
            ->get(['id', 'name']);

        $studentQuery = Student::with([
            'country:id,name',
            'university:id,name',
            'applications' => fn ($q) => $q->with('university:id,name')->latest('id'),
            'partnerCommissions.partnerAgency:id,name',
        ]);

        if ($countryId) {
            $studentQuery->where('country_id', $countryId);
        }
        if ($universityId) {
            $studentQuery->where(function ($q) use ($universityId) {
                $q->where('university_id', $universityId)
                  ->orWhereHas('applications', fn ($aq) => $aq->where('university_id', $universityId));
            });
        }
        if ($partnerAgencyId) {
            $studentQuery->whereHas('partnerCommissions', fn ($q) => $q->where('partner_agency_id', $partnerAgencyId));
        }
        if ($search !== '') {
            $studentQuery->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('passport_number', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        $allStudents = $studentQuery->latest('id')->get();

        $palette = ['#2563eb', '#06b6d4', '#14b8a6', '#84cc16', '#eab308', '#f97316', '#ef4444', '#ec4899', '#8b5cf6', '#6366f1', '#10b981', '#0ea5e9'];
        $configuredQuery = \App\Models\ApplicationSettingItem::active()
            ->ofType('status')
            ->ordered();
        if ($countryId) {
            $configuredQuery->forCountry((int) $countryId);
        }
        $configuredStatuses = $configuredQuery->get()->unique('code')->values();

        $statusMeta = [];
        $colorIdx = 0;
        foreach ($configuredStatuses as $item) {
            $code = (string) $item->code;
            $statusMeta[$code] = [
                'label' => (string) $item->name,
                'color' => $palette[$colorIdx % count($palette)],
            ];
            $colorIdx++;
        }

        $statusCounts = [];
        $mappedStudents = $allStudents->map(function ($student) use (&$statusCounts, &$statusMeta, $palette, &$colorIdx) {
            $latestApp = $student->applications->first();
            $code = ($latestApp && !empty($latestApp->status)) ? (string) $latestApp->status : '__none__';
            $statusCounts[$code] = ($statusCounts[$code] ?? 0) + 1;

            if ($code !== '__none__' && !isset($statusMeta[$code])) {
                $statusMeta[$code] = [
                    'label' => ucwords(str_replace('_', ' ', $code)),
                    'color' => $palette[$colorIdx % count($palette)],
                ];
                $colorIdx++;
            }

            $label = $code === '__none__' ? 'No status' : ($statusMeta[$code]['label'] ?? ucwords(str_replace('_', ' ', $code)));
            $color = $code === '__none__' ? '#6b7280' : ($statusMeta[$code]['color'] ?? '#6b7280');

            return [
                'id' => $student->id,
                'full_name' => $student->full_name,
                'passport_number' => $student->passport_number,
                'phone' => $student->phone,
                'country' => $student->country?->name,
                'university' => $latestApp?->university?->name ?? $student->university?->name,
                'partner_agency' => $student->partnerCommissions->first()?->partnerAgency?->name,
                'status_code' => $code,
                'status' => $label,
                'status_color' => $color,
            ];
        });

        if ($statusFilter !== null && $statusFilter !== '') {
            $mappedStudents = $mappedStudents->filter(function ($row) use ($statusFilter) {
                return $row['status_code'] === $statusFilter || $row['status'] === $statusFilter;
            })->values();
        }

        $statuses = collect($statusMeta)->map(fn ($meta, $code) => [
            'key' => (string) $code,
            'label' => $meta['label'],
            'color' => $meta['color'],
            'count' => (int) ($statusCounts[$code] ?? 0),
        ])->values()->push([
            'key' => '__none__',
            'label' => 'No status',
            'color' => '#6b7280',
            'count' => (int) ($statusCounts['__none__'] ?? 0),
        ]);

        $filteredStudents = $mappedStudents->values();

        return $this->sendResponse([
            'counts' => [
                'countries' => $countries->count(),
                'universities' => $universities->count(),
                'partner_agencies' => $partnerAgencies->count(),
                'statuses' => $statuses->count(),
                'students' => $filteredStudents->count(),
            ],
            'countries' => $countries,
            'universities' => $universities,
            'partner_agencies' => $partnerAgencies,
            'statuses' => $statuses,
            'students' => $filteredStudents,
        ], 'Browse students data retrieved successfully.');
    }
}
