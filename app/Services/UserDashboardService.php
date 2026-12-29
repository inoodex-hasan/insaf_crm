<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentActivity;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

class UserDashboardService
{
    /**
     * Compute all 10 operational KPI metrics and task lists for a given user.
     */
    public function getUserMetrics(User $user, string $timeframe = 'today', ?string $customStart = null, ?string $customEnd = null): array
    {
        [$startDate, $endDate] = $this->resolveDateRange($timeframe, $customStart, $customEnd);

        $userId = $user->id;

        // ----------------------------------------------------
        // 1. Base Query Scopes for this specific user
        // ----------------------------------------------------

        // Leads assigned to or created by this user
        $userLeadsQuery = Lead::query()->where(function (Builder $q) use ($userId) {
            $q->where('consultant_id', $userId)
              ->orWhere('created_by', $userId);
        });

        // Students assigned to or created by this user
        $userStudentsQuery = Student::query()->where(function (Builder $q) use ($userId) {
            $q->where('assigned_consultant_id', $userId)
              ->orWhere('assigned_marketing_id', $userId)
              ->orWhere('assigned_application_id', $userId)
              ->orWhere('created_by', $userId);
        });

        // Applications created by this user for students also created by this user
        $userApplicationsQuery = Application::query()
            ->where('created_by', $userId)
            ->whereHas('student', function (Builder $sq) use ($userId) {
                $sq->where('created_by', $userId);
            });

        // ----------------------------------------------------
        // 2. Compute 10 Core Cards
        // ----------------------------------------------------

        // Card 1: New Leads (created in timeframe)
        $newLeadsCount = (clone $userLeadsQuery)
            ->when($startDate && $endDate, fn ($q) => $q->whereBetween('created_at', [$startDate, $endDate]))
            ->count();

        // Card 2: Calls Logged (contacted leads in timeframe OR student call activities)
        $leadCallsCount = (clone $userLeadsQuery)
            ->where('status', 'contacted')
            ->when($startDate && $endDate, fn ($q) => $q->whereBetween('last_contacted_at', [$startDate, $endDate]))
            ->count();
        $studentCallsCount = StudentActivity::where('user_id', $userId)
            ->where('type', 'call')
            ->when($startDate && $endDate, fn ($q) => $q->whereBetween('created_at', [$startDate, $endDate]))
            ->count();
        $totalCallsCount = $leadCallsCount + $studentCallsCount;

        // Card 3: Numbers Collected (leads with source 'Number Collected' in timeframe)
        $totalNumbersCollected = (clone $userLeadsQuery)
            ->where('source', 'Number Collected')
            ->when($startDate && $endDate, fn ($q) => $q->whereBetween('created_at', [$startDate, $endDate]))
            ->count();

        // Card 4: Follow-ups Due (scheduled within the selected timeframe)
        $followUpsDueCount = (clone $userLeadsQuery)
            ->whereNotNull('next_follow_up_at')
            ->where('status', '!=', 'rejected')
            ->when($startDate && $endDate, fn ($q) => $q->whereBetween('next_follow_up_at', [$startDate, $endDate]))
            ->count();

        // Card 5: Appointments Scheduled (Office Visit status or meeting activity)
        $appointmentsCount = (clone $userLeadsQuery)
            ->where('status', 'office_visit')
            ->when($startDate && $endDate, function (Builder $q) use ($startDate, $endDate) {
                $q->where(function (Builder $sub) use ($startDate, $endDate) {
                    $sub->whereBetween('office_visit_date', [$startDate->toDateString(), $endDate->toDateString()])
                        ->orWhere(function (Builder $fallback) use ($startDate, $endDate) {
                            $fallback->whereNull('office_visit_date')
                                     ->whereBetween('created_at', [$startDate, $endDate]);
                        });
                });
            })
            ->count();
        $meetingActivitiesCount = StudentActivity::where('user_id', $userId)
            ->where('type', 'meeting')
            ->when($startDate && $endDate, fn ($q) => $q->whereBetween('created_at', [$startDate, $endDate]))
            ->count();
        $totalAppointments = $appointmentsCount + $meetingActivitiesCount;

        // Card: Office Visit (leads with status 'office_visited' in timeframe)
        $officeVisitedCount = (clone $userLeadsQuery)
            ->where('status', 'office_visited')
            ->when($startDate && $endDate, function (Builder $q) use ($startDate, $endDate) {
                $q->where(function (Builder $sub) use ($startDate, $endDate) {
                    $sub->whereBetween('office_visit_date', [$startDate->toDateString(), $endDate->toDateString()])
                        ->orWhere(function (Builder $fallback) use ($startDate, $endDate) {
                            $fallback->whereNull('office_visit_date')
                                     ->whereBetween('created_at', [$startDate, $endDate]);
                        });
                });
            })
            ->count();

        // Closed application statuses excluded from pending processing counts
        $closedAppStatuses = ['withdrawn', 'file_withdrawn', 'rejected', 'successfully_completed'];
        $openApplicationsQuery = Application::query()
            ->where('created_by', $userId)
            ->whereNotIn('status', $closedAppStatuses);

        // Card 6: OL Pending (Offer Letter Pending) — exclude closed applications
        $olPendingCount = (clone $openApplicationsQuery)
            ->where(function (Builder $q) {
                $q->where(function ($sub) {
                    $sub->where(function ($ol) {
                        $ol->whereNull('offer_letter_received')->orWhere('offer_letter_received', false);
                    })->whereIn('status', ['pending', 'pending_application', 'applied', 'submitted', 'under_review']);
                })
                ->orWhereHas('student', function ($sq) {
                    $sq->where('remarks', 'like', '%OL Pending%')
                       ->orWhere('remarks', 'like', '%Offer Letter Pending%')
                       ->orWhere('remarks', 'like', '%Waiting for OL%');
                });
            })
            ->count();

        // Card 7: Final Files (Leads converted to students)
        $finalFilesCount = (clone $userLeadsQuery)
            ->where('status', 'converted')
            ->when($startDate && $endDate, function (Builder $q) use ($startDate, $endDate) {
                $q->where(function (Builder $sub) use ($startDate, $endDate) {
                    $sub->whereBetween('converted_at', [$startDate, $endDate])
                        ->orWhere(function (Builder $fallback) use ($startDate, $endDate) {
                            $fallback->whereNull('converted_at')
                                     ->whereBetween('created_at', [$startDate, $endDate]);
                        });
                });
            })
            ->count();

        // Card 8: Successfully Completed (Application status 'successfully_completed')
        $successfullyCompletedCount = (clone $userApplicationsQuery)
            ->where('status', 'successfully_completed')
            ->when($startDate && $endDate, fn ($q) => $q->whereBetween('updated_at', [$startDate, $endDate]))
            ->count();

        // Card 9: Payments Collected by this user
        $paymentsQuery = Payment::where('collected_by', $userId)
            ->when($startDate && $endDate, fn ($q) => $q->whereBetween('payment_date', [$startDate->toDateString(), $endDate->toDateString()]));
        $paymentsCount = (clone $paymentsQuery)->count();
        $paymentsTotalAmount = (clone $paymentsQuery)->where('payment_status', 'completed')->sum('amount');

        // Card 10: Active Assigned Students Portfolio (excluding successfully_completed & withdrawn applications)
        $activeStudentsCount = (clone $userStudentsQuery)
            ->whereDoesntHave('applications', function (Builder $q) {
                $q->whereIn('status', ['successfully_completed', 'withdrawn']);
            })
            ->count();

        // ----------------------------------------------------
        // 3. Action Queues (Urgent follow-ups & Recent Activities)
        // ----------------------------------------------------
        $todayFollowUps = (clone $userLeadsQuery)
            ->whereNotNull('next_follow_up_at')
            ->where('status', '!=', 'rejected')
            ->orderBy('next_follow_up_at', 'asc')
            ->limit(8)
            ->get();

        $recentActivities = StudentActivity::with(['student'])
            ->where('user_id', $userId)
            ->latest()
            ->limit(6)
            ->get();

        $pendingOlApplications = (clone $userApplicationsQuery)
            ->with(['student', 'university', 'course'])
            ->where(function ($sub) {
                $sub->whereNull('offer_letter_received')->orWhere('offer_letter_received', false);
            })
            ->whereIn('status', ['pending', 'applied'])
            ->latest()
            ->limit(6)
            ->get();

        return [
            'timeframe' => $timeframe,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'cards' => [
                'new_leads' => [
                    'title' => 'New Leads',
                    'count' => $newLeadsCount,
                    'subtitle' => 'Created in period',
                    'icon' => 'user-plus',
                    'color' => 'primary',
                    'route' => route('admin.marketing.leads.index', array_filter([
                        'consultant_id' => $userId,
                        'date_type' => 'created_at',
                        'from_date' => $startDate?->toDateString(),
                        'to_date' => $endDate?->toDateString(),
                    ])),
                ],
                'new_calls' => [
                    'title' => 'Calls Logged',
                    'count' => $totalCallsCount,
                    'subtitle' => 'Call contacts recorded',
                    'icon' => 'phone-call',
                    'color' => 'info',
                    'route' => route('admin.marketing.leads.index', array_filter([
                        'consultant_id' => $userId,
                        'status' => 'contacted',
                        'date_type' => 'last_contacted_at',
                        'from_date' => $startDate?->toDateString(),
                        'to_date' => $endDate?->toDateString(),
                    ])),
                ],
                'numbers_collected' => [
                    'title' => 'Numbers Collected',
                    'count' => $totalNumbersCollected,
                    'subtitle' => 'Valid contacts acquired',
                    'icon' => 'address-book',
                    'color' => 'success',
                    'route' => route('admin.marketing.leads.index', array_filter([
                        'consultant_id' => $userId,
                        'source' => 'Number Collected',
                        'date_type' => 'created_at',
                        'from_date' => $startDate?->toDateString(),
                        'to_date' => $endDate?->toDateString(),
                    ])),
                ],
                'follow_ups' => [
                    'title' => 'Follow-ups Due',
                    'count' => $followUpsDueCount,
                    'subtitle' => 'Scheduled in period',
                    'icon' => 'calendar-clock',
                    'color' => 'warning',
                    'route' => route('admin.marketing.leads.index', array_filter([
                        'consultant_id' => $userId,
                        'has_follow_up' => 1,
                        'exclude_status' => 'rejected',
                        'date_type' => 'next_follow_up_at',
                        'from_date' => $startDate?->toDateString(),
                        'to_date' => $endDate?->toDateString(),
                    ])),
                ],
                'office_visit' => [
                    'title' => 'Office Visit',
                    'count' => $officeVisitedCount,
                    'subtitle' => 'Office visited leads',
                    'icon' => 'building',
                    'color' => 'success',
                    'route' => route('admin.marketing.leads.index', array_filter([
                        'consultant_id' => $userId,
                        'status' => 'office_visited',
                        'date_type' => 'office_visit_date',
                        'from_date' => $startDate?->toDateString(),
                        'to_date' => $endDate?->toDateString(),
                    ])),
                ],
                'appointments' => [
                    'title' => 'Appointments',
                    'count' => $totalAppointments,
                    'subtitle' => 'Office visits & meetings',
                    'icon' => 'calendar-check',
                    'color' => 'secondary',
                    'route' => route('admin.marketing.leads.index', array_filter([
                        'consultant_id' => $userId,
                        'status' => 'office_visit',
                        'date_type' => 'office_visit_date',
                        'from_date' => $startDate?->toDateString(),
                        'to_date' => $endDate?->toDateString(),
                    ])),
                ],
                'ol_pending' => [
                    'title' => 'Pending Processing',
                    'count' => $olPendingCount,
                    'subtitle' => 'Pending application stages',
                    'icon' => 'file-clock',
                    'color' => 'amber',
                    'route' => route('admin.applications.index', ['tracking_status' => 'pending_offer_letter', 'app_created_by' => $userId]),
                    'breakdown' => array_merge(
                        [
                            [
                                'label' => 'Pending Visa Result',
                                'count' => (clone $openApplicationsQuery)->where('visa_status', 'pending')->count(),
                                'route' => route('admin.applications.index', ['tracking_status' => 'visa_result', 'app_created_by' => $userId]),
                            ],
                            [
                                'label' => 'Pending Interview',
                                'count' => (clone $openApplicationsQuery)->where(fn ($q) => $q->where('interview', false)->orWhereNull('interview'))->count(),
                                'route' => route('admin.applications.index', ['tracking_status' => 'pending_interview', 'app_created_by' => $userId]),
                            ],
                            [
                                'label' => 'Pending Embassy Submission',
                                'count' => (clone $openApplicationsQuery)->where(fn ($q) => $q->where('file_submission', false)->orWhereNull('file_submission'))->count(),
                                'route' => route('admin.applications.index', ['tracking_status' => 'pending_submission', 'app_created_by' => $userId]),
                            ],
                            [
                                'label' => 'Pending Slot',
                                'count' => (clone $openApplicationsQuery)->where(fn ($q) => $q->where('vfs_appointment', false)->orWhereNull('vfs_appointment'))->count(),
                                'route' => route('admin.applications.index', ['tracking_status' => 'pending_slot', 'app_created_by' => $userId]),
                            ],
                            [
                                'label' => 'Pending Invitation',
                                'count' => (clone $openApplicationsQuery)->where(fn ($q) => $q->where('invitation', false)->orWhereNull('invitation'))->count(),
                                'route' => route('admin.applications.index', ['tracking_status' => 'pending_invitation', 'app_created_by' => $userId]),
                            ],
                            [
                                'label' => 'Pending OL',
                                'count' => (clone $openApplicationsQuery)->where(fn ($q) => $q->where('offer_letter_received', false)->orWhereNull('offer_letter_received'))->count(),
                                'route' => route('admin.applications.index', ['tracking_status' => 'pending_offer_letter', 'app_created_by' => $userId]),
                            ],
                            [
                                'label' => 'Pending Application',
                                'count' => (clone $openApplicationsQuery)->whereIn('status', ['pending', 'pending_application'])->count(),
                                'route' => route('admin.applications.index', ['tracking_status' => 'pending_application', 'app_created_by' => $userId]),
                            ],
                        ],
                        $this->buildCustomPendingTrackingBreakdown($openApplicationsQuery, $userId)
                    ),
                ],
                'final_files' => [
                    'title' => 'Final Files',
                    'count' => $finalFilesCount,
                    'subtitle' => 'Converted from leads',
                    'icon' => 'folder-check',
                    'color' => 'purple',
                    'route' => route('admin.marketing.leads.index', array_filter([
                        'consultant_id' => $userId,
                        'status' => 'converted',
                        'date_type' => 'converted_at',
                        'from_date' => $startDate?->toDateString(),
                        'to_date' => $endDate?->toDateString(),
                    ])),
                ],
                'completed' => [
                    'title' => 'Successfully Completed',
                    'count' => $successfullyCompletedCount,
                    'subtitle' => 'Visas approved / flights',
                    'icon' => 'trophy',
                    'color' => 'emerald',
                    'route' => route('admin.applications.index', array_filter([
                        'status' => 'successfully_completed',
                        'created_by' => $userId,
                        'date_type' => 'updated_at',
                        'from_date' => $startDate?->toDateString(),
                        'to_date' => $endDate?->toDateString(),
                    ])),
                ],
                'payments' => [
                    'title' => 'Payments Collected',
                    'count' => 'BDT ' . number_format($paymentsTotalAmount, 0),
                    'subtitle' => "{$paymentsCount} Txns collected",
                    'icon' => 'banknotes',
                    'color' => 'rose',
                    'route' => route('admin.payments.index'),
                ],
                'active_students' => [
                    'title' => 'My Students',
                    'count' => $activeStudentsCount,
                    'subtitle' => 'In my active portfolio',
                    'icon' => 'users-group',
                    'color' => 'blue',
                    'route' => route('admin.students.index', [
                        'active_only' => 1,
                        'user_id' => $userId,
                    ]),
                ],
            ],
            'queues' => [
                'follow_ups' => $todayFollowUps,
                'activities' => $recentActivities,
                'pending_ol' => $pendingOlApplications,
            ]
        ];
    }

    /**
     * Include any active custom tracking items (without a legacy column) in the Pending Processing breakdown.
     */
    private function buildCustomPendingTrackingBreakdown($userApplicationsQuery, int $userId): array
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('application_setting_items')
            || !\Illuminate\Support\Facades\Schema::hasTable('application_item_statuses')) {
            return [];
        }

        $customItems = \App\Models\ApplicationSettingItem::active()
            ->ofType('tracking')
            ->whereNull('legacy_column')
            ->ordered()
            ->get();

        if ($customItems->isEmpty()) {
            return [];
        }

        $rows = [];
        foreach ($customItems as $item) {
            $count = (clone $userApplicationsQuery)
                ->whereDoesntHave('itemStatuses', function ($q) use ($item) {
                    $q->where('application_setting_item_id', $item->id)
                      ->where('is_checked', true);
                })
                ->count();

            $rows[] = [
                'label' => 'Pending ' . $item->name,
                'count' => $count,
                'route' => route('admin.applications.index', ['tracking_status' => 'pending_' . $item->code, 'app_created_by' => $userId]),
            ];
        }

        return $rows;
    }

    /**
     * Resolve start and end dates from timeframe keyword.
     */
    private function resolveDateRange(string $timeframe, ?string $customStart = null, ?string $customEnd = null): array
    {
        return match ($timeframe) {
            'today' => [now()->startOfDay(), now()->endOfDay()],
            'yesterday' => [now()->subDay()->startOfDay(), now()->subDay()->endOfDay()],
            'this_week' => [now()->subDays(6)->startOfDay(), now()->endOfDay()],
            'this_month' => [now()->startOfMonth(), now()->endOfMonth()],
            'all_time' => [null, null],
            'custom' => [
                $customStart ? Carbon::parse($customStart)->startOfDay() : now()->startOfMonth(),
                $customEnd ? Carbon::parse($customEnd)->endOfDay() : now()->endOfDay(),
            ],
            default => [now()->startOfDay(), now()->endOfDay()],
        };
    }
}
