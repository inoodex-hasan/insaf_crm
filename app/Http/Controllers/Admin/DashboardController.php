<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use App\Models\{Application, Attendance, AttendanceSetting, Country, CountryRemark, Course, CourseIntake, Currency, Lead, PartnerAgency, PartnerCommission, Payment, Salary, Student, University, User};
use App\Services\UserDashboardService;
use HasinHayder\Tyro\Models\{Privilege, Role};
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\Carbon;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        // Redirect digital marketing users to campaigns page (except admin / super-admin)
        if (auth()->check() && !auth()->user()->isAdminOrSuperAdmin() && auth()->user()->hasRole('digital-marketing')) {
            return redirect()->route('admin.marketing.campaigns.index');
        }

        // ========================================================
        // 1. Application & Admission Pipeline Intelligence Metrics
        // ========================================================
        $dateRange = trim((string) $request->get('date_range'));
        $intakeFilter = trim((string) $request->get('intake'));
        $yearFilter = trim((string) $request->get('year'));
        $countryFilter = $request->get('country_id');

        $startDate = null;
        $endDate = null;
        if (!empty($dateRange)) {
            $parts = preg_split('/\s+(?:to|-)\s+/i', $dateRange);
            if (count($parts) === 2) {
                try {
                    $startDate = Carbon::createFromFormat('d/m/Y', trim($parts[0]))->startOfDay();
                    $endDate = Carbon::createFromFormat('d/m/Y', trim($parts[1]))->endOfDay();
                } catch (\Throwable $e) {
                    try {
                        $startDate = Carbon::parse(trim($parts[0]))->startOfDay();
                        $endDate = Carbon::parse(trim($parts[1]))->endOfDay();
                    } catch (\Throwable $e2) {
                        $startDate = null;
                        $endDate = null;
                    }
                }
            } elseif (count($parts) === 1 && trim($parts[0]) !== '') {
                $single = trim($parts[0]);
                try {
                    $parsed = Carbon::createFromFormat('d/m/Y', $single);
                    $startDate = $parsed->copy()->startOfDay();
                    $endDate = $parsed->copy()->endOfDay();
                } catch (\Throwable $e) {
                    try {
                        $parsed = Carbon::parse($single);
                        $startDate = $parsed->copy()->startOfDay();
                        $endDate = $parsed->copy()->endOfDay();
                    } catch (\Throwable $e2) {
                        $startDate = null;
                        $endDate = null;
                    }
                }
            }
        }

        // Filter options for dropdowns
        $pipelineCountries = Country::where('status', '1')->orderBy('name')->get(['id', 'name']);
        $pipelineIntakes = CourseIntake::distinct()->whereNotNull('intake_name')->where('intake_name', '!=', '')->orderBy('intake_name')->pluck('intake_name');
        
        // Dynamic academic years (e.g. Next Year down to 3 years ago)
        $currentYear = (int) date('Y');
        $pipelineYears = range($currentYear + 1, $currentYear - 3);

        // Build base application query with active filters
        $pipelineBase = Application::query();

        if ($startDate && $endDate) {
            $pipelineBase->whereBetween('applications.created_at', [$startDate, $endDate]);
        } elseif (!empty($yearFilter)) {
            $pipelineBase->whereYear('applications.created_at', (int) $yearFilter);
        }

        if (!empty($countryFilter)) {
            $pipelineBase->where(function ($q) use ($countryFilter) {
                $q->whereHas('student', fn($sq) => $sq->where('country_id', $countryFilter))
                  ->orWhereHas('university', fn($uq) => $uq->where('country_id', $countryFilter));
            });
        }

        if (!empty($intakeFilter)) {
            $pipelineBase->where(function ($q) use ($intakeFilter) {
                $q->where('course_intake_id', $intakeFilter)
                  ->orWhereHas('intake', fn($iq) => $iq->where('intake_name', $intakeFilter));
            });
        }

        // Compute 8 KPI Pipeline Metrics
        $pipelineMetrics = [
            'all_applications' => (clone $pipelineBase)->count(),
            'offers' => (clone $pipelineBase)->where(function ($q) {
                $q->where('offer_letter_received', true)
                  ->orWhereIn('status', ['offer_received', 'conditional_offer', 'unconditional_offer', 'offer', 'accepted']);
            })->count(),
            'payments' => (clone $pipelineBase)->where(function ($q) {
                $q->where('final_payment_status', true)
                  ->orWhere('tuition_fee_status', 'paid')
                  ->orWhere('security_deposit_status', true)
                  ->orWhere('cvu_fee_status', true)
                  ->orWhere('admission_fee_status', true)
                  ->orWhere('emgs_payment_status', true)
                  ->orWhere('file_opening_fee_status', true)
                  ->orWhere('application_fee_status', true)
                  ->orWhere('docs_translation_fee_status', true)
                  ->orWhere('docs_ready_fee_status', true)
                  ->orWhere('embassy_fee_status', true)
                  ->orWhere('others_fee_status', true)
                  ->orWhereHas('payments', fn($p) => $p->where('payment_status', 'completed')->orWhere('amount', '>', 0));
            })->count(),
            'visa_received' => (clone $pipelineBase)->where(function ($q) {
                $q->whereIn('visa_status', ['approved', 'issued', 'granted', 'visa_approved'])
                  ->orWhereIn('final_status', ['visa_approved', 'approved'])
                  ->orWhere('vfs_result', 'approved');
            })->count(),
            'visa_rejected' => (clone $pipelineBase)->where(function ($q) {
                $q->whereIn('visa_status', ['rejected', 'refused', 'visa_rejected'])
                  ->orWhereIn('final_status', ['visa_rejected', 'rejected'])
                  ->orWhereIn('vfs_result', ['rejected', 'refused']);
            })->count(),
            'non_enrolment' => (clone $pipelineBase)->where(function ($q) {
                $q->whereIn('status', ['withdrawn', 'cancelled', 'non_enrolment', 'dropped'])
                  ->orWhereIn('final_status', ['withdrawn', 'cancelled', 'non_enrolment', 'dropout']);
            })->count(),
            'deferrals' => (clone $pipelineBase)->where(function ($q) {
                $q->whereIn('status', ['deferred', 'deferral'])
                  ->orWhereIn('final_status', ['deferred', 'deferral']);
            })->count(),
            'pending_partner' => (clone $pipelineBase)->where(function ($q) {
                $q->whereIn('status', ['pending', 'applied', 'submitted', 'under_review', 'partner_review', 'waiting'])
                  ->where(function ($sub) {
                      $sub->whereNull('offer_letter_received')->orWhere('offer_letter_received', false);
                  });
            })->count(),
        ];

        // Detailed Sub-Category Breakdown for Popover Dropdowns
        $pipelineDetails = [
            'applications' => [
                'total' => $pipelineMetrics['all_applications'],
                'pending' => (clone $pipelineBase)->where('status', 'pending')->count(),
                'applied' => (clone $pipelineBase)->whereIn('status', ['applied', 'submitted', 'under_review'])->count(),
                'cancelled' => (clone $pipelineBase)->whereIn('status', ['cancelled', 'withdrawn'])->count(),
                'rejected' => (clone $pipelineBase)->where('status', 'rejected')->count(),
            ],
            'offers' => [
                'total' => $pipelineMetrics['offers'],
                'received' => (clone $pipelineBase)->where(function ($q) {
                    $q->where('offer_letter_received', true)
                      ->orWhereIn('status', ['offer_received', 'accepted', 'offer']);
                })->count(),
                'conditional' => (clone $pipelineBase)->where('status', 'conditional_offer')->count(),
                'unconditional' => (clone $pipelineBase)->where('status', 'unconditional_offer')->count(),
                'waiting' => (clone $pipelineBase)->where(function ($q) {
                    $q->whereNull('offer_letter_received')->orWhere('offer_letter_received', false);
                })->whereIn('status', ['pending', 'applied'])->count(),
            ],
        ];

        $activeCurrencies = Currency::active()->get();

        $userModel = config('tyro-dashboard.user_model', 'App\\Models\\User');

        $stats = [
            'total_users' => class_exists($userModel) ? $userModel::count() : 0,
            'total_roles' => class_exists(Role::class) ? Role::count() : 0,
            'total_privileges' => class_exists(Privilege::class) ? Privilege::count() : 0,
            'total_students' => Student::count(),
            'total_applications' => Application::count(),
            'pending_applications' => Application::where('status', 'pending')->count(),
            'total_invoices' => class_exists(\App\Models\Invoice::class) ? \App\Models\Invoice::count() : 0,
            'total_payments' => Payment::count(),
            'pending_payments' => Payment::where('payment_status', 'pending')->count(),
            'total_revenue' => Payment::where('payment_status', 'completed')->sum('amount'),
            'total_leads' => Lead::count(),
            'total_countries' => Country::where('status', '1')->count(),
            'total_universities' => University::where('status', '1')->count(),
            'total_courses' => Course::where('status', '1')->count(),
            'total_course_intakes' => CourseIntake::where('status', '1')->count(),
            // Salary stats
            'total_salary_expense' => Salary::sum('net_salary'),
            'total_salary_paid' => Salary::where('payment_status', 'paid')->sum('paid_amount'),
            'total_salary_pending' => Salary::where('payment_status', 'pending')->sum('net_salary'),
            'total_salary_partial' => Salary::where('payment_status', 'partial')->sum(DB::raw('net_salary - paid_amount')),
        ];

        $leads = Lead::latest()->paginate(15);

        $students = Student::latest()->paginate(15);

        $applications = Application::latest()->paginate(15);

        $payments = Payment::latest()->paginate(15);

        $collectors = User::whereHas('roles', function ($q) {
            $q->whereIn('slug', ['marketing', 'consultant', 'application', 'admin', 'super-admin'])
              ->orWhereIn('name', ['Marketing', 'Consultant', 'Application', 'Admin', 'Super Admin']);
        })->orderBy('name')->get(['id', 'name']);

        $user = auth()->user();
        $todayAttendance = $user ? Attendance::where('user_id', $user->id)->where('date', now()->toDateString())->first() : null;
        $attendanceSettings = AttendanceSetting::getSettings();

        // ========================================================
        // 2. Individual User Operations Dashboard (Daily Doings)
        // ========================================================
        $isAdmin = $user && ($user->isAdminOrSuperAdmin() || $user->hasRole('admin') || $user->hasRole('super-admin') || $user->hasRole('superadmin'));
        
        // Admin user switcher inspection
        $inspectUserId = $request->get('user_id');
        $viewingUser = $user;
        $isInspectingOther = false;

        if ($isAdmin && !empty($inspectUserId)) {
            $foundUser = User::find($inspectUserId);
            if ($foundUser) {
                $viewingUser = $foundUser;
                $isInspectingOther = ($foundUser->id !== $user->id);
            }
        }

        $timeframe = $request->get('timeframe', 'today');
        $customStart = $request->get('start_date');
        $customEnd = $request->get('end_date');

        $userDashboardService = app(UserDashboardService::class);
        $userOperations = $viewingUser ? $userDashboardService->getUserMetrics($viewingUser, $timeframe, $customStart, $customEnd) : null;

        // Staff members list for Admin Switcher dropdown (Filtered to core operational roles: application, consultant, marketing)
        $staffMembers = $isAdmin
            ? User::whereHas('roles', fn($q) => $q->whereIn('slug', ['application', 'consultant', 'marketing'])->orWhereIn('name', ['application', 'consultant', 'marketing', 'Application', 'Consultant', 'Marketing']))
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'designation'])
            : collect();

        $canViewPartnerCommissionSummary = auth()->check() && (
            $isAdmin
            || auth()->user()->hasAnyRole(['administration', 'admin', 'super-admin', 'superadmin'])
        );

        $partnerCommissionSummary = null;
        $browseCountries = collect();
        $maxBrowseCountryCount = 1;
        $browseUniversities = collect();
        $maxBrowseUniCount = 1;
        $browsePartnerAgencies = collect();
        $maxBrowseAgencyCount = 1;
        $browseStatuses = collect();
        $maxBrowseStatusCount = 1;
        $browseStudents = collect();
        if ($canViewPartnerCommissionSummary) {
            $receivableTotal = (float) PartnerCommission::where('direction', 'receivable')->sum('total_amount_bdt');
            $payableTotal = (float) PartnerCommission::where('direction', 'payable')->sum('total_amount_bdt');
            $receivedTotal = (float) PartnerCommission::where('direction', 'receivable')->sum('paid_amount_bdt');
            $paidTotal = (float) PartnerCommission::where('direction', 'payable')->sum('paid_amount_bdt');
            $pendingReceivable = (float) PartnerCommission::where('direction', 'receivable')->sum('due_amount_bdt');
            $pendingPayable = (float) PartnerCommission::where('direction', 'payable')->sum('due_amount_bdt');

            $partnerCommissionSummary = [
                'total_deals' => PartnerCommission::count(),
                'receivable_total' => $receivableTotal,
                'received_total' => $receivedTotal,
                'pending_receivable' => $pendingReceivable,
                'payable_total' => $payableTotal,
                'paid_total' => $paidTotal,
                'pending_payable' => $pendingPayable,
                'net_commission' => $receivableTotal - $payableTotal,
            ];

            $browseCountries = Country::where('status', 1)
                ->withCount('students')
                ->orderByDesc('students_count')
                ->orderBy('name')
                ->get();
            $maxBrowseCountryCount = max(1, (int) ($browseCountries->max('students_count') ?? 1));

            $browseUniversities = University::with('country:id,name')
                ->get()
                ->map(function ($uni) {
                    $uni->students_count = Student::where('university_id', $uni->id)
                        ->orWhereHas('applications', fn ($aq) => $aq->where('university_id', $uni->id))
                        ->count();
                    return $uni;
                })
                ->sortBy([['students_count', 'desc'], ['name', 'asc']])
                ->values();
            $maxBrowseUniCount = max(1, (int) ($browseUniversities->max('students_count') ?? 1));

            $browsePartnerAgencies = PartnerAgency::withCount(['commissions as students_count' => fn ($q) => $q->select(DB::raw('COUNT(DISTINCT student_id)'))])
                ->orderByDesc('students_count')
                ->orderBy('name')
                ->get();
            $maxBrowseAgencyCount = max(1, (int) ($browsePartnerAgencies->max('students_count') ?? 1));

            $statusCounts = [];
            Student::with(['applications' => fn ($q) => $q->latest('id')])->get()->each(function ($student) use (&$statusCounts) {
                $app = $student->applications->first();
                $code = ($app && !empty($app->status)) ? (string) $app->status : '__none__';
                $statusCounts[$code] = ($statusCounts[$code] ?? 0) + 1;
            });

            $palette = ['#2563eb', '#06b6d4', '#14b8a6', '#84cc16', '#eab308', '#f97316', '#ef4444', '#ec4899', '#8b5cf6', '#6366f1', '#10b981', '#0ea5e9'];
            $configuredStatuses = \App\Models\ApplicationSettingItem::active()
                ->ofType('status')
                ->ordered()
                ->get()
                ->unique('code')
                ->values();

            $browseStatuses = collect();
            $seenCodes = [];
            $colorIdx = 0;

            foreach ($configuredStatuses as $item) {
                $code = (string) $item->code;
                $seenCodes[$code] = true;
                $browseStatuses->push([
                    'key' => $code,
                    'label' => (string) $item->name,
                    'color' => $palette[$colorIdx % count($palette)],
                    'count' => (int) ($statusCounts[$code] ?? 0),
                ]);
                $colorIdx++;
            }

            foreach ($statusCounts as $code => $count) {
                if ($code === '__none__' || isset($seenCodes[$code])) {
                    continue;
                }
                $browseStatuses->push([
                    'key' => (string) $code,
                    'label' => ucwords(str_replace('_', ' ', (string) $code)),
                    'color' => $palette[$colorIdx % count($palette)],
                    'count' => (int) $count,
                ]);
                $colorIdx++;
            }

            $browseStatuses->push([
                'key' => '__none__',
                'label' => 'No status',
                'color' => '#6b7280',
                'count' => (int) ($statusCounts['__none__'] ?? 0),
            ]);

            $maxBrowseStatusCount = max(1, (int) ($browseStatuses->max('count') ?? 1));

            $browseStudents = Student::with([
                'university:id,name',
                'applications' => fn ($q) => $q->with('university:id,name')->latest('id'),
                'partnerCommissions.partnerAgency:id,name',
            ])->latest('id')->limit(30)->get();
        }

        return view('admin.dashboard', compact(
            'stats',
            'leads',
            'students',
            'applications',
            'payments',
            'collectors',
            'activeCurrencies',
            'todayAttendance',
            'attendanceSettings',
            'pipelineMetrics',
            'pipelineDetails',
            'pipelineCountries',
            'pipelineIntakes',
            'pipelineYears',
            'dateRange',
            'startDate',
            'endDate',
            'intakeFilter',
            'yearFilter',
            'countryFilter',
            'viewingUser',
            'isInspectingOther',
            'isAdmin',
            'userOperations',
            'staffMembers',
            'timeframe',
            'partnerCommissionSummary',
            'browseCountries',
            'maxBrowseCountryCount',
            'browseUniversities',
            'maxBrowseUniCount',
            'browsePartnerAgencies',
            'maxBrowseAgencyCount',
            'browseStatuses',
            'maxBrowseStatusCount',
            'browseStudents'
        ));
    }
}
