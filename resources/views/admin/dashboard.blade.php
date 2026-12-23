@extends('admin.layouts.master')

@section('title', 'Dashboard')

@section('content')
    <!-- Staff Attendance Tracking Widget (Visible for regular staff, hidden for Super Admin) -->
    @if(auth()->check() && !auth()->user()->isAdminOrSuperAdmin() && !auth()->user()->hasAnyRole(['administration', 'admin', 'super-admin', 'superadmin']))
        @include('admin.attendance.partials.dashboard-widget')
    @endif

    {{-- Individual User Daily Operations Dashboard (Accessible for application, consultant, marketing, admin, super-admin) --}}
    @php
        $authUser = auth()->user();
        $isOperationalStaff = $authUser && (
            $authUser->hasRole('application') ||
            $authUser->hasRole('consultant') ||
            $authUser->hasRole('marketing')
        );
        $isAdminUser = $authUser && ($authUser->isAdminOrSuperAdmin() || $authUser->hasRole('admin') || $authUser->hasRole('super-admin') || $authUser->hasRole('superadmin'));
    @endphp

    {{-- For application, consultant, and marketing roles (operational staff), show at the top --}}
    @if(!empty($userOperations) && $isOperationalStaff && !$isAdminUser)
        @include('admin.dashboard.partials.user-operations-widget')
    @endif

    {{-- For Admin / Super Admin: If inspecting a staff member, show their Operations Dashboard right at the top --}}
    @if(!empty($userOperations) && $isAdminUser && !empty($isInspectingOther))
        @include('admin.dashboard.partials.user-operations-widget')
    @endif

    {{-- Browse Students (Top Tabbed Widget for Admin / Super Admin / Administration) --}}
    @if(($isAdminUser || ($authUser && $authUser->hasRole('administration'))) && isset($browseCountries))
        <div x-data="{ browseTab: '{{ request('tab', 'country') }}', statusFilter: @js(request('status', '')) }" class="panel mb-6">
            <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h5 class="text-base font-bold text-dark dark:text-white-light">Browse Students</h5>
                    <p class="text-xs text-white-dark">Group by country, university, partner agency, or status</p>
                </div>
                <a href="{{ route('admin.browse-students.index') }}" class="btn btn-outline-primary btn-sm">Open Full Browser</a>
            </div>

            <div class="mb-4 flex flex-wrap gap-2 border-b border-[#e0e6ed] pb-3 dark:border-[#1b2e4b]">
                <button type="button" @click="browseTab = 'country'"
                        style="border: 1.5px solid #4361ee; color: #4361ee; background: transparent; box-shadow: none;"
                        class="btn btn-sm">Country ({{ $browseCountries->count() }})</button>
                <button type="button" @click="browseTab = 'university'"
                        style="border: 1.5px solid #805dca; color: #805dca; background: transparent; box-shadow: none;"
                        class="btn btn-sm">University ({{ $browseUniversities->count() }})</button>
                <button type="button" @click="browseTab = 'agency'"
                        style="border: 1.5px solid #06b6d4; color: #06b6d4; background: transparent; box-shadow: none;"
                        class="btn btn-sm">Partner Agency ({{ $browsePartnerAgencies->count() }})</button>
                <button type="button" @click="browseTab = 'status'"
                        style="border: 1.5px solid #e2a03f; color: #e2a03f; background: transparent; box-shadow: none;"
                        class="btn btn-sm">Status ({{ $browseStatuses->count() }})</button>
                <button type="button" @click="browseTab = 'students'"
                        style="border: 1.5px solid #00ab55; color: #00ab55; background: transparent; box-shadow: none;"
                        class="btn btn-sm">Students ({{ $browseStudents->count() }})</button>
            </div>

            <!-- Country Tab -->
            <div x-show="browseTab === 'country'" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @forelse($browseCountries as $country)
                    @php $pct = round(($country->students_count / $maxBrowseCountryCount) * 100); @endphp
                    @if($country->students_count > 0)
                        <a href="{{ route('admin.browse-students.index', ['country_id' => $country->id]) }}"
                           class="block rounded-lg border border-[#e0e6ed] p-3.5 transition hover:border-primary dark:border-[#1b2e4b] text-inherit">
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="font-bold text-dark dark:text-white-light">{{ $country->name }}</span>
                                <span class="font-bold text-primary">{{ $country->students_count }} &rarr;</span>
                            </div>
                            <div class="h-1.5 w-full rounded-full bg-[#ebedf2] dark:bg-[#1b2e4b] overflow-hidden">
                                <div class="h-full rounded-full bg-primary" style="width: {{ $pct }}%;"></div>
                            </div>
                        </a>
                    @else
                        <div class="block rounded-lg border border-[#e0e6ed] p-3.5 opacity-60 cursor-not-allowed dark:border-[#1b2e4b]">
                            <div class="flex items-center justify-between mb-1.5">
                                <span class="font-bold text-white-dark">{{ $country->name }}</span>
                                <span class="font-bold text-white-dark">0</span>
                            </div>
                            <div class="h-1.5 w-full rounded-full bg-[#ebedf2] dark:bg-[#1b2e4b] overflow-hidden"></div>
                        </div>
                    @endif
                @empty
                    <div class="col-span-full py-6 text-center text-sm text-white-dark">No data found.</div>
                @endforelse
            </div>

            <!-- University Tab -->
            <div x-show="browseTab === 'university'" x-cloak class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @forelse($browseUniversities as $uni)
                    @php $pct = round(($uni->students_count / $maxBrowseUniCount) * 100); @endphp
                    @if($uni->students_count > 0)
                        <a href="{{ route('admin.browse-students.index', ['country_id' => $uni->country_id, 'university_id' => $uni->id]) }}"
                           class="block rounded-lg border border-[#e0e6ed] p-3.5 transition hover:border-primary dark:border-[#1b2e4b] text-inherit">
                            <div class="flex items-center justify-between mb-1.5 gap-2">
                                <span class="truncate font-semibold text-dark dark:text-white-light">{{ $uni->name }}</span>
                                <span class="shrink-0 font-bold text-primary">{{ $uni->students_count }} &rarr;</span>
                            </div>
                            <div class="h-1.5 w-full rounded-full bg-[#ebedf2] dark:bg-[#1b2e4b] overflow-hidden">
                                <div class="h-full rounded-full bg-primary" style="width: {{ $pct }}%;"></div>
                            </div>
                        </a>
                    @else
                        <div class="block rounded-lg border border-[#e0e6ed] p-3.5 opacity-60 cursor-not-allowed dark:border-[#1b2e4b]">
                            <div class="flex items-center justify-between mb-1.5 gap-2">
                                <span class="truncate font-semibold text-white-dark">{{ $uni->name }}</span>
                                <span class="shrink-0 font-bold text-white-dark">0</span>
                            </div>
                            <div class="h-1.5 w-full rounded-full bg-[#ebedf2] dark:bg-[#1b2e4b] overflow-hidden"></div>
                        </div>
                    @endif
                @empty
                    <div class="col-span-full py-6 text-center text-sm text-white-dark">No data found.</div>
                @endforelse
            </div>

            <!-- Partner Agency Tab -->
            <div x-show="browseTab === 'agency'" x-cloak class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @forelse($browsePartnerAgencies as $agency)
                    @php $pct = round(($agency->students_count / $maxBrowseAgencyCount) * 100); @endphp
                    @if($agency->students_count > 0)
                        <a href="{{ route('admin.partner-commissions.index', ['partner_agency_id' => $agency->id]) }}"
                           class="block rounded-lg border border-[#e0e6ed] p-3.5 transition hover:border-primary dark:border-[#1b2e4b] text-inherit">
                            <div class="flex items-center justify-between mb-1.5 gap-2">
                                <span class="truncate font-semibold text-dark dark:text-white-light">{{ $agency->name }}</span>
                                <span class="shrink-0 font-bold text-primary">{{ $agency->students_count }} &rarr;</span>
                            </div>
                            <div class="h-1.5 w-full rounded-full bg-[#ebedf2] dark:bg-[#1b2e4b] overflow-hidden">
                                <div class="h-full rounded-full bg-primary" style="width: {{ $pct }}%;"></div>
                            </div>
                        </a>
                    @else
                        <div class="block rounded-lg border border-[#e0e6ed] p-3.5 opacity-60 cursor-not-allowed dark:border-[#1b2e4b]">
                            <div class="flex items-center justify-between mb-1.5 gap-2">
                                <span class="truncate font-semibold text-white-dark">{{ $agency->name }}</span>
                                <span class="shrink-0 font-bold text-white-dark">0</span>
                            </div>
                            <div class="h-1.5 w-full rounded-full bg-[#ebedf2] dark:bg-[#1b2e4b] overflow-hidden"></div>
                        </div>
                    @endif
                @empty
                    <div class="col-span-full py-6 text-center text-sm text-white-dark">No data found.</div>
                @endforelse
            </div>

            <!-- Status Tab -->
            <div x-show="browseTab === 'status'" x-cloak class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach($browseStatuses as $st)
                    @php $pct = round(($st['count'] / $maxBrowseStatusCount) * 100); @endphp
                    @if($st['count'] > 0)
                        <a href="{{ route('admin.dashboard', ['tab' => 'students', 'status' => $st['label']]) }}"
                           class="block rounded-lg border border-[#e0e6ed] p-3.5 transition hover:border-primary dark:border-[#1b2e4b] text-inherit">
                            <div class="flex items-center justify-between mb-1.5 gap-2">
                                <span class="flex items-center gap-2 truncate font-semibold text-dark dark:text-white-light">
                                    <span class="inline-block h-2.5 w-2.5 shrink-0 rounded-full" style="background-color: {{ $st['color'] }};"></span>
                                    {{ $st['label'] }}
                                </span>
                                <span class="shrink-0 font-bold text-dark dark:text-white-light">{{ $st['count'] }} &rarr;</span>
                            </div>
                            <div class="h-1.5 w-full rounded-full bg-[#ebedf2] dark:bg-[#1b2e4b] overflow-hidden">
                                <div class="h-full rounded-full" style="width: {{ $pct }}%; background-color: {{ $st['color'] }};"></div>
                            </div>
                        </a>
                    @else
                        <div class="block rounded-lg border border-[#e0e6ed] p-3.5 opacity-60 cursor-not-allowed dark:border-[#1b2e4b]">
                            <div class="flex items-center justify-between mb-1.5 gap-2">
                                <span class="flex items-center gap-2 truncate font-semibold text-white-dark">
                                    <span class="inline-block h-2.5 w-2.5 shrink-0 rounded-full" style="background-color: {{ $st['color'] }};"></span>
                                    {{ $st['label'] }}
                                </span>
                                <span class="shrink-0 font-bold text-white-dark">0</span>
                            </div>
                            <div class="h-1.5 w-full rounded-full bg-[#ebedf2] dark:bg-[#1b2e4b] overflow-hidden"></div>
                        </div>
                    @endif
                @endforeach
            </div>

            <!-- Students Tab -->
            @php
                $studentStatusMeta = $browseStatuses->keyBy('key');
            @endphp
            <div x-show="browseTab === 'students'" x-cloak>
                <div x-show="statusFilter" class="mb-3 flex items-center gap-2">
                    <span class="text-xs text-white-dark">Filtered by status:</span>
                    <span class="badge badge-outline-primary text-xs" x-text="statusFilter"></span>
                    <a href="{{ route('admin.dashboard', ['tab' => 'students']) }}" class="text-xs text-danger underline">Clear</a>
                </div>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @forelse($browseStudents as $st)
                    @php
                        $initials = strtoupper(substr($st->first_name ?? '', 0, 1) . substr($st->last_name ?? '', 0, 1));
                        $latestApp = $st->applications->first();
                        $uniName = $latestApp?->university?->name ?? $st->university?->name ?? 'No university';
                        $stCode = ($latestApp && !empty($latestApp->status)) ? (string) $latestApp->status : '__none__';
                        $stMeta = $studentStatusMeta->get($stCode);
                        $derivedStatus = $stMeta['label'] ?? ($stCode === '__none__' ? 'No status' : ucwords(str_replace('_', ' ', $stCode)));
                        $badgeColor = $stMeta['color'] ?? '#6b7280';
                        $agencyName = $st->partnerCommissions->first()?->partnerAgency?->name;
                    @endphp
                    <a href="{{ route('admin.students.show', $st) }}"
                       x-show="!statusFilter || statusFilter === '{{ addslashes($derivedStatus) }}'"
                       class="flex items-start gap-3 rounded-lg border border-[#e0e6ed] p-3.5 transition hover:border-primary dark:border-[#1b2e4b] text-inherit">
                        <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary text-xs font-bold text-white">
                            {{ $initials ?: 'ST' }}
                        </div>
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <span class="truncate font-bold text-dark dark:text-white-light">{{ $st->full_name }}</span>
                                <span class="text-white-dark">&rsaquo;</span>
                            </div>
                            <div class="text-xs text-white-dark">{{ $st->passport_number ?: 'No Passport' }}</div>
                            <div class="mt-0.5 truncate text-xs text-dark dark:text-white-light">{{ $uniName }}</div>
                            <div class="mt-2 flex flex-wrap" style="gap: 6px;">
                                <span class="badge text-[11px]" style="color: {{ $badgeColor }}; border: 1px solid {{ $badgeColor }}; background-color: {{ $badgeColor }}15;">
                                    {{ $derivedStatus }}
                                </span>
                                @if($agencyName)
                                    <span class="badge badge-outline-info text-[11px]">{{ $agencyName }}</span>
                                @endif
                            </div>
                        </div>
                    </a>
                @empty
                    <div class="col-span-full py-6 text-center text-sm text-white-dark">No data found.</div>
                @endforelse
                </div>
            </div>
        </div>
    @endif

    <!-- Application & Admission Pipeline Intelligence Filter Widget -->
    @include('admin.dashboard.partials.pipeline-filter-widget')

    @if(($isAdminUser || ($authUser && $authUser->hasRole('administration'))) && !empty($partnerCommissionSummary))
        <div class="panel mb-6">
            <div class="mb-4 flex items-center justify-between">
                <div>
                    <h5 class="text-base font-bold text-dark dark:text-white-light">Partner Commission Overview</h5>
                    <p class="text-xs text-white-dark">Overall receivable, payable, and net partner commission summary ({{ $partnerCommissionSummary['total_deals'] }} deals)</p>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('admin.browse-students.index') }}" class="btn btn-primary btn-sm">Browse Students</a>
                    <a href="{{ route('admin.partner-commissions.index') }}" class="btn btn-outline-primary btn-sm">View All Deals</a>
                </div>
            </div>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div class="rounded-lg border border-[#e0e6ed] p-4 dark:border-[#1b2e4b]">
                    <div class="text-xs font-semibold uppercase text-white-dark">Total Receivable</div>
                    <div class="mt-1 text-xl font-bold text-success">&#2547;{{ number_format($partnerCommissionSummary['receivable_total'], 2) }}</div>
                    <div class="mt-1 text-xs text-white-dark">Received: &#2547;{{ number_format($partnerCommissionSummary['received_total'], 2) }}</div>
                </div>
                <div class="rounded-lg border border-[#e0e6ed] p-4 dark:border-[#1b2e4b]">
                    <div class="text-xs font-semibold uppercase text-white-dark">Pending Receivable</div>
                    <div class="mt-1 text-xl font-bold text-warning">&#2547;{{ number_format($partnerCommissionSummary['pending_receivable'], 2) }}</div>
                    <div class="mt-1 text-xs text-white-dark">Awaiting partner settlement</div>
                </div>
                <div class="rounded-lg border border-[#e0e6ed] p-4 dark:border-[#1b2e4b]">
                    <div class="text-xs font-semibold uppercase text-white-dark">Total Payable</div>
                    <div class="mt-1 text-xl font-bold text-danger">&#2547;{{ number_format($partnerCommissionSummary['payable_total'], 2) }}</div>
                    <div class="mt-1 text-xs text-white-dark">Paid: &#2547;{{ number_format($partnerCommissionSummary['paid_total'], 2) }}</div>
                </div>
                <div class="rounded-lg border border-[#e0e6ed] p-4 dark:border-[#1b2e4b]">
                    <div class="text-xs font-semibold uppercase text-white-dark">Net Partner Commission</div>
                    <div class="mt-1 text-xl font-bold text-primary">&#2547;{{ number_format($partnerCommissionSummary['net_commission'], 2) }}</div>
                    <div class="mt-1 text-xs text-white-dark">Pending Payable: &#2547;{{ number_format($partnerCommissionSummary['pending_payable'], 2) }}</div>
                </div>
            </div>
        </div>
    @endif


    {{-- For admin and super admin, show User Operations Dashboard at the bottom when not in inspection mode --}}
    @if(!empty($userOperations) && $isAdminUser && empty($isInspectingOther))
        <div class="mt-8">
            @include('admin.dashboard.partials.user-operations-widget')
        </div>
    @endif
@endsection

@push('styles')
<style>
@media (min-width: 1024px) {
    .dashboard-grid-4 {
        display: grid !important;
        grid-template-columns: repeat(4, minmax(0, 1fr)) !important;
    }
}
</style>
@endpush
