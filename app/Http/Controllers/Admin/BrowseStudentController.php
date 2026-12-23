<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Country;
use App\Models\CountryRemark;
use App\Models\PartnerAgency;
use App\Models\Student;
use App\Models\University;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BrowseStudentController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();
        if (!$user || (!$user->isAdminOrSuperAdmin() && !$user->hasAnyRole(['administration', 'admin', 'super-admin', 'superadmin']))) {
            abort(403, 'Unauthorized. Admin or Super Admin access is required.');
        }

        $countryId = $request->get('country_id');
        $universityId = $request->get('university_id');
        $partnerAgencyId = $request->get('partner_agency_id');
        $statusFilter = $request->get('status');
        $tab = $request->get('tab', 'university');
        $viewMode = $request->get('view'); // 'students' when drilling into students list

        // Step 1: Country Selection
        if (!$countryId) {
            $countries = Country::where('status', 1)
                ->withCount('students')
                ->orderByDesc('students_count')
                ->orderBy('name')
                ->get();

            $maxCountryCount = max(1, (int) ($countries->max('students_count') ?? 1));

            return view('admin.browse-students.index', [
                'step' => 'countries',
                'countries' => $countries,
                'maxCountryCount' => $maxCountryCount,
            ]);
        }

        $selectedCountry = Country::findOrFail($countryId);

        // Step 3: Students List (if a filter is selected or view=students)
        if ($viewMode === 'students' || $universityId || $partnerAgencyId || $statusFilter !== null && $statusFilter !== '') {
            $query = Student::with([
                'country',
                'university',
                'applications.university',
                'partnerCommissions.partnerAgency',
            ])->where('country_id', $selectedCountry->id);

            if ($search = trim((string) $request->get('search'))) {
                $query->where(function ($q) use ($search) {
                    $q->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('passport_number', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            }

            if ($universityId) {
                $query->where(function ($q) use ($universityId) {
                    $q->where('university_id', $universityId)
                      ->orWhereHas('applications', fn ($aq) => $aq->where('university_id', $universityId));
                });
            }

            if ($partnerAgencyId) {
                $query->whereHas('partnerCommissions', fn ($q) => $q->where('partner_agency_id', $partnerAgencyId));
            }

            if ($statusFilter !== null && $statusFilter !== '') {
                if ($statusFilter === '__none__') {
                    $query->whereDoesntHave('applications', fn ($q) => $q->whereNotNull('status')->where('status', '!=', ''));
                } else {
                    $query->whereHas('applications', fn ($q) => $q->where('status', $statusFilter));
                }
            }

            if ($consultantId = $request->get('consultant_id')) {
                $query->where('consultant_id', $consultantId);
            }

            $sortBy = $request->get('sort_by', 'latest');
            if ($sortBy === 'name_asc') {
                $query->orderBy('first_name')->orderBy('last_name');
            } elseif ($sortBy === 'name_desc') {
                $query->orderByDesc('first_name')->orderByDesc('last_name');
            } else {
                $query->latest('id');
            }

            $students = $query->paginate(24)->withQueryString();

            // Summary KPIs for this country
            $totalCountryStudents = Student::where('country_id', $selectedCountry->id)->count();
            $noStatusCount = Student::where('country_id', $selectedCountry->id)
                ->where(fn ($q) => $q->whereNull('current_status')->orWhere('current_status', ''))
                ->count();
            $pendingCount = Student::where('country_id', $selectedCountry->id)
                ->where('current_status', 'like', '%Pending%')
                ->count();
            $doneCount = Student::where('country_id', $selectedCountry->id)
                ->where(fn ($q) => $q->where('current_status', 'like', '%Done%')->orWhere('current_status', 'like', '%Approved%'))
                ->count();

            $universities = University::where('country_id', $selectedCountry->id)->orderBy('name')->get(['id', 'name']);
            $partnerAgencies = PartnerAgency::orderBy('name')->get(['id', 'name']);
            $consultants = User::orderBy('name')->get(['id', 'name']);
            $statuses = Application::whereHas('student', fn ($q) => $q->where('country_id', $selectedCountry->id))
                ->whereNotNull('status')
                ->where('status', '!=', '')
                ->distinct()
                ->orderBy('status')
                ->pluck('status')
                ->map(fn ($s) => ['name' => $s, 'label' => ucwords(str_replace('_', ' ', (string) $s))]);

            return view('admin.browse-students.index', [
                'step' => 'students',
                'selectedCountry' => $selectedCountry,
                'students' => $students,
                'totalCountryStudents' => $totalCountryStudents,
                'noStatusCount' => $noStatusCount,
                'pendingCount' => $pendingCount,
                'doneCount' => $doneCount,
                'universities' => $universities,
                'partnerAgencies' => $partnerAgencies,
                'consultants' => $consultants,
                'statuses' => $statuses,
                'selectedUniversity' => $universityId ? $universities->firstWhere('id', (int) $universityId) : null,
                'selectedPartnerAgency' => $partnerAgencyId ? $partnerAgencies->firstWhere('id', (int) $partnerAgencyId) : null,
                'selectedStatus' => $statusFilter,
            ]);
        }

        // Step 2: Browse by University, Partner Agency (Media), or Status
        $universitiesList = University::where('country_id', $selectedCountry->id)
            ->get()
            ->map(function ($uni) use ($selectedCountry) {
                $uni->students_count = Student::where('country_id', $selectedCountry->id)
                    ->where(function ($q) use ($uni) {
                        $q->where('university_id', $uni->id)
                          ->orWhereHas('applications', fn ($aq) => $aq->where('university_id', $uni->id));
                    })
                    ->count();
                return $uni;
            })
            ->sortBy([['students_count', 'desc'], ['name', 'asc']])
            ->values();
        $maxUniCount = max(1, (int) ($universitiesList->max('students_count') ?? 1));

        $mediaList = PartnerAgency::withCount(['commissions as students_count' => function ($q) use ($selectedCountry) {
            $q->whereHas('student', fn ($sq) => $sq->where('country_id', $selectedCountry->id))
                ->select(DB::raw('COUNT(DISTINCT student_id)'));
        }])
            ->orderByDesc('students_count')
            ->orderBy('name')
            ->get();
        $maxMediaCount = max(1, (int) ($mediaList->max('students_count') ?? 1));

        $statusCounts = [];
        $countryStudents = Student::with(['applications' => fn ($q) => $q->latest('id')])
            ->where('country_id', $selectedCountry->id)
            ->get();

        $countryStudents->each(function ($student) use (&$statusCounts) {
            $app = $student->applications->first();
            $code = ($app && !empty($app->status)) ? (string) $app->status : '__none__';
            $statusCounts[$code] = ($statusCounts[$code] ?? 0) + 1;
        });

        $palette = ['#2563eb', '#06b6d4', '#14b8a6', '#84cc16', '#eab308', '#f97316', '#ef4444', '#ec4899', '#8b5cf6', '#6366f1', '#10b981', '#0ea5e9'];
        $configuredStatuses = \App\Models\ApplicationSettingItem::active()
            ->ofType('status')
            ->forCountry($selectedCountry->id)
            ->ordered()
            ->get()
            ->unique('code')
            ->values();

        $statusList = collect();
        $seenCodes = [];
        $colorIdx = 0;

        foreach ($configuredStatuses as $item) {
            $code = (string) $item->code;
            $seenCodes[$code] = true;
            $statusList->push([
                'key' => $code,
                'label' => (string) $item->name,
                'color' => $palette[$colorIdx % count($palette)],
                'count' => (int) ($statusCounts[$code] ?? 0),
            ]);
            $colorIdx++;
        }

        // Include any unmatched status values currently used on applications in this country
        foreach ($statusCounts as $code => $count) {
            if ($code === '__none__' || isset($seenCodes[$code])) {
                continue;
            }
            $statusList->push([
                'key' => (string) $code,
                'label' => ucwords(str_replace('_', ' ', (string) $code)),
                'color' => $palette[$colorIdx % count($palette)],
                'count' => (int) $count,
            ]);
            $colorIdx++;
        }

        // Always append No status at the end
        $statusList->push([
            'key' => '__none__',
            'label' => 'No status',
            'color' => '#6b7280',
            'count' => (int) ($statusCounts['__none__'] ?? 0),
        ]);

        $maxStatusCount = max(1, (int) ($statusList->max('count') ?? 1));

        return view('admin.browse-students.index', [
            'step' => 'browse',
            'tab' => $tab,
            'selectedCountry' => $selectedCountry,
            'universitiesList' => $universitiesList,
            'maxUniCount' => $maxUniCount,
            'mediaList' => $mediaList,
            'maxMediaCount' => $maxMediaCount,
            'statusList' => $statusList,
            'maxStatusCount' => $maxStatusCount,
        ]);
    }
}
