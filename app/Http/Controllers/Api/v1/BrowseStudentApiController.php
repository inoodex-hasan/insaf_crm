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

        $uniQuery = University::with('country:id,name')
            ->withCount(['applications as students_count' => function ($q) use ($countryId) {
                if ($countryId) {
                    $q->whereHas('student', fn ($sq) => $sq->where('country_id', $countryId));
                }
                $q->select(DB::raw('COUNT(DISTINCT student_id)'));
            }])
            ->orderByDesc('students_count')
            ->orderBy('name');

        if ($countryId) {
            $uniQuery->where('country_id', $countryId);
        }
        $universities = $uniQuery->get(['id', 'country_id', 'name']);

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
            'applications' => fn ($q) => $q->with('university:id,name')->latest('id'),
            'partnerCommissions.partnerAgency:id,name',
        ]);

        if ($countryId) {
            $studentQuery->where('country_id', $countryId);
        }
        if ($universityId) {
            $studentQuery->whereHas('applications', fn ($q) => $q->where('university_id', $universityId));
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

        $statusCounts = [];
        $mappedStudents = $allStudents->map(function ($student) use (&$statusCounts) {
            $latestApp = $student->applications->first();
            $derivedStatus = $latestApp ? $latestApp->derived_tracking_status : 'No status';
            $statusCounts[$derivedStatus] = ($statusCounts[$derivedStatus] ?? 0) + 1;

            return [
                'id' => $student->id,
                'full_name' => $student->full_name,
                'passport_number' => $student->passport_number,
                'phone' => $student->phone,
                'country' => $student->country?->name,
                'university' => $latestApp?->university?->name,
                'partner_agency' => $student->partnerCommissions->first()?->partnerAgency?->name,
                'status' => $derivedStatus,
                'status_color' => self::STATUS_COLORS[$derivedStatus] ?? '#6b7280',
            ];
        });

        if ($statusFilter !== null && $statusFilter !== '') {
            $targetStatus = $statusFilter === '__none__' ? 'No status' : $statusFilter;
            $mappedStudents = $mappedStudents->where('status', $targetStatus)->values();
        }

        $statuses = collect(self::STATUS_COLORS)->map(fn ($color, $label) => [
            'key' => $label === 'No status' ? '__none__' : $label,
            'label' => $label,
            'color' => $color,
            'count' => (int) ($statusCounts[$label] ?? 0),
        ])->values();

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
