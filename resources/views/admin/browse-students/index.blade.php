@extends('admin.layouts.master')

@section('title', 'Browse Students')

@section('content')
<div class="space-y-6">
    <!-- Header & Breadcrumb -->
    <div class="panel flex flex-wrap items-center justify-between gap-4">
        <div>
            <h5 class="text-lg font-bold text-dark dark:text-white-light">
                @if($step === 'countries')
                    Browse Students — Select Country
                @elseif($step === 'browse')
                    {{ $selectedCountry->name }} — Browse by University, Partner Agency or Status
                @else
                    {{ $selectedCountry->name }} — Students
                @endif
            </h5>
            <p class="text-xs text-white-dark">
                @if($step === 'countries')
                    Step 1: Choose a destination country to explore universities, partner agencies, and statuses
                @elseif($step === 'browse')
                    Step 2: Tap any university, partner agency, or status to view its students
                @else
                    Showing {{ $students->count() }} of {{ $students->total() }} filtered students (Total in {{ $selectedCountry->name }}: {{ $totalCountryStudents }})
                @endif
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if($step === 'countries')
                <a href="{{ route('admin.dashboard') }}" class="btn btn-secondary gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5">
                        <line x1="19" y1="12" x2="5" y2="12"></line>
                        <polyline points="12 19 5 12 12 5"></polyline>
                    </svg>
                    Back to Dashboard
                </a>
            @endif
            @if($step === 'students')
                <a href="{{ route('admin.browse-students.index', ['country_id' => $selectedCountry->id]) }}" class="btn btn-secondary gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5">
                        <line x1="19" y1="12" x2="5" y2="12"></line>
                        <polyline points="12 19 5 12 12 5"></polyline>
                    </svg>
                    Back to {{ $selectedCountry->name }} Browse
                </a>
            @endif
            @if($step !== 'countries')
                <a href="{{ route('admin.browse-students.index') }}" class="btn btn-secondary gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5">
                        <line x1="19" y1="12" x2="5" y2="12"></line>
                        <polyline points="12 19 5 12 12 5"></polyline>
                    </svg>
                    Back to Countries
                </a>
            @endif
        </div>
    </div>

    @if($step === 'countries')
        <!-- Step 1: Country List -->
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse($countries as $country)
                @php $pct = round(($country->students_count / $maxCountryCount) * 100); @endphp
                @if($country->students_count > 0)
                    <a href="{{ route('admin.browse-students.index', ['country_id' => $country->id]) }}"
                       class="panel block transition hover:-translate-y-0.5 hover:shadow-md text-inherit">
                        <div class="flex items-center justify-between mb-2">
                            <span class="font-bold text-dark dark:text-white-light">{{ $country->name }}</span>
                            <span class="text-base font-bold text-primary">{{ $country->students_count }} →</span>
                        </div>
                        <div class="h-2 w-full rounded-full bg-[#ebedf2] dark:bg-[#1b2e4b] overflow-hidden">
                            <div class="h-full rounded-full bg-primary" style="width: {{ $pct }}%;"></div>
                        </div>
                    </a>
                @else
                    <div class="panel block opacity-60 cursor-not-allowed">
                        <div class="flex items-center justify-between mb-2">
                            <span class="font-bold text-white-dark">{{ $country->name }}</span>
                            <span class="text-base font-bold text-white-dark">0</span>
                        </div>
                        <div class="h-2 w-full rounded-full bg-[#ebedf2] dark:bg-[#1b2e4b] overflow-hidden"></div>
                    </div>
                @endif
            @empty
                <div class="panel col-span-full text-center py-8 text-white-dark">No active countries found.</div>
            @endforelse
        </div>

    @elseif($step === 'browse')
        <!-- Step 2: University / Partner Agency (Media) / Status Tabs -->
        <div x-data="{ activeTab: '{{ $tab }}' }" class="panel">
            <div class="mb-5 flex flex-wrap gap-2 border-b border-[#e0e6ed] pb-3 dark:border-[#1b2e4b]">
                <button type="button" @click="activeTab = 'university'"
                        :class="activeTab === 'university' ? 'btn-primary' : 'btn-outline-primary'"
                        class="btn btn-sm">
                    University ({{ $universitiesList->count() }})
                </button>
                <button type="button" @click="activeTab = 'media'"
                        :class="activeTab === 'media' ? 'btn-primary' : 'btn-outline-primary'"
                        class="btn btn-sm">
                    Partner Agency / Media ({{ $mediaList->count() }})
                </button>
                <button type="button" @click="activeTab = 'status'"
                        :class="activeTab === 'status' ? 'btn-primary' : 'btn-outline-primary'"
                        class="btn btn-sm">
                    Status ({{ $statusList->count() }})
                </button>
                <a href="{{ route('admin.browse-students.index', ['country_id' => $selectedCountry->id, 'view' => 'students']) }}"
                   class="btn btn-outline-secondary btn-sm ml-auto">
                    View All {{ $selectedCountry->name }} Students →
                </a>
            </div>

            <!-- University Tab -->
            <div x-show="activeTab === 'university'" class="space-y-3">
                @forelse($universitiesList as $uni)
                    @php $pct = round(($uni->students_count / $maxUniCount) * 100); @endphp
                    @if($uni->students_count > 0)
                        <a href="{{ route('admin.browse-students.index', ['country_id' => $selectedCountry->id, 'university_id' => $uni->id]) }}"
                           class="block rounded-lg border border-[#e0e6ed] p-4 transition hover:border-primary dark:border-[#1b2e4b]">
                            <div class="flex items-center justify-between mb-2">
                                <span class="font-semibold text-dark dark:text-white-light">{{ $uni->name }}</span>
                                <span class="font-bold text-primary">{{ $uni->students_count }} &rsaquo;</span>
                            </div>
                            <div class="h-2 w-full rounded-full bg-[#ebedf2] dark:bg-[#1b2e4b] overflow-hidden">
                                <div class="h-full rounded-full bg-primary" style="width: {{ $pct }}%;"></div>
                            </div>
                        </a>
                    @else
                        <div class="block rounded-lg border border-[#e0e6ed] p-4 opacity-60 cursor-not-allowed dark:border-[#1b2e4b]">
                            <div class="flex items-center justify-between mb-2">
                                <span class="font-semibold text-white-dark">{{ $uni->name }}</span>
                                <span class="font-bold text-white-dark">0</span>
                            </div>
                            <div class="h-2 w-full rounded-full bg-[#ebedf2] dark:bg-[#1b2e4b] overflow-hidden"></div>
                        </div>
                    @endif
                @empty
                    <div class="text-center py-6 text-white-dark">No universities found for {{ $selectedCountry->name }}.</div>
                @endforelse
            </div>

            <!-- Partner Agency (Media) Tab -->
            <div x-show="activeTab === 'media'" x-cloak class="space-y-3">
                @forelse($mediaList as $agency)
                    @php $pct = round(($agency->students_count / $maxMediaCount) * 100); @endphp
                    @if($agency->students_count > 0)
                        <a href="{{ route('admin.browse-students.index', ['country_id' => $selectedCountry->id, 'partner_agency_id' => $agency->id]) }}"
                           class="block rounded-lg border border-[#e0e6ed] p-4 transition hover:border-primary dark:border-[#1b2e4b]">
                            <div class="flex items-center justify-between mb-2">
                                <span class="font-semibold text-dark dark:text-white-light">{{ $agency->name }}</span>
                                <span class="font-bold text-primary">{{ $agency->students_count }} &rsaquo;</span>
                            </div>
                            <div class="h-2 w-full rounded-full bg-[#ebedf2] dark:bg-[#1b2e4b] overflow-hidden">
                                <div class="h-full rounded-full bg-primary" style="width: {{ $pct }}%;"></div>
                            </div>
                        </a>
                    @else
                        <div class="block rounded-lg border border-[#e0e6ed] p-4 opacity-60 cursor-not-allowed dark:border-[#1b2e4b]">
                            <div class="flex items-center justify-between mb-2">
                                <span class="font-semibold text-white-dark">{{ $agency->name }}</span>
                                <span class="font-bold text-white-dark">0</span>
                            </div>
                            <div class="h-2 w-full rounded-full bg-[#ebedf2] dark:bg-[#1b2e4b] overflow-hidden"></div>
                        </div>
                    @endif
                @empty
                    <div class="text-center py-6 text-white-dark">No partner agencies found.</div>
                @endforelse
            </div>

            <!-- Status Tab -->
            <div x-show="activeTab === 'status'" x-cloak class="space-y-3">
                @foreach($statusList as $st)
                    @php $pct = round(($st['count'] / $maxStatusCount) * 100); @endphp
                    @if($st['count'] > 0)
                        <a href="{{ route('admin.browse-students.index', ['country_id' => $selectedCountry->id, 'status' => $st['key']]) }}"
                           class="block rounded-lg border border-[#e0e6ed] p-4 transition hover:border-primary dark:border-[#1b2e4b]">
                            <div class="flex items-center justify-between mb-2">
                                <span class="flex items-center gap-2 font-semibold text-dark dark:text-white-light">
                                    <span class="inline-block h-2.5 w-2.5 rounded-full" style="background-color: {{ $st['color'] }};"></span>
                                    {{ $st['label'] }}
                                </span>
                                <span class="font-bold text-dark dark:text-white-light">{{ $st['count'] }} &rsaquo;</span>
                            </div>
                            <div class="h-2 w-full rounded-full bg-[#ebedf2] dark:bg-[#1b2e4b] overflow-hidden">
                                <div class="h-full rounded-full" style="width: {{ $pct }}%; background-color: {{ $st['color'] }};"></div>
                            </div>
                        </a>
                    @else
                        <div class="block rounded-lg border border-[#e0e6ed] p-4 opacity-60 cursor-not-allowed dark:border-[#1b2e4b]">
                            <div class="flex items-center justify-between mb-2">
                                <span class="flex items-center gap-2 font-semibold text-white-dark">
                                    <span class="inline-block h-2.5 w-2.5 rounded-full" style="background-color: {{ $st['color'] }};"></span>
                                    {{ $st['label'] }}
                                </span>
                                <span class="font-bold text-white-dark">0</span>
                            </div>
                            <div class="h-2 w-full rounded-full bg-[#ebedf2] dark:bg-[#1b2e4b] overflow-hidden"></div>
                        </div>
                    @endif
                @endforeach
            </div>
        </div>

    @else
        <!-- Step 3: Filtered Students List -->
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <div class="panel">
                <div class="text-xs font-semibold uppercase text-white-dark">Total Students</div>
                <div class="mt-1 text-2xl font-bold text-primary">{{ $totalCountryStudents }}</div>
            </div>
            <div class="panel">
                <div class="text-xs font-semibold uppercase text-white-dark">Pending</div>
                <div class="mt-1 text-2xl font-bold text-warning">{{ $pendingCount }}</div>
            </div>
            <div class="panel">
                <div class="text-xs font-semibold uppercase text-white-dark">No Status</div>
                <div class="mt-1 text-2xl font-bold text-danger">{{ $noStatusCount }}</div>
            </div>
            <div class="panel">
                <div class="text-xs font-semibold uppercase text-white-dark">Done / Approved</div>
                <div class="mt-1 text-2xl font-bold text-success">{{ $doneCount }}</div>
            </div>
        </div>

        <!-- Search & Filter Bar (2-Row Compact Layout) -->
        <div class="panel">
            <form method="GET" action="{{ route('admin.browse-students.index') }}" class="space-y-3">
                <input type="hidden" name="country_id" value="{{ $selectedCountry->id }}">
                <input type="hidden" name="view" value="students">

                <!-- Row 1: Search, University, Partner Agency -->
                <div style="display: flex; gap: 12px; align-items: flex-end;">
                    <div style="flex: 2; min-width: 200px;">
                        <label class="text-xs font-semibold text-white-dark">Search</label>
                        <input type="text" name="search" value="{{ request('search') }}" placeholder="Name, passport, phone..." class="form-input">
                    </div>

                    <div style="flex: 1; min-width: 160px;">
                        <label class="text-xs font-semibold text-white-dark">University</label>
                        <select name="university_id" class="form-select">
                            <option value="">All Universities</option>
                            @foreach($universities as $uni)
                                <option value="{{ $uni->id }}" @selected(request('university_id') == $uni->id)>{{ $uni->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div style="flex: 1; min-width: 160px;">
                        <label class="text-xs font-semibold text-white-dark">Partner Agency (Media)</label>
                        <select name="partner_agency_id" class="form-select">
                            <option value="">All Media</option>
                            @foreach($partnerAgencies as $agency)
                                <option value="{{ $agency->id }}" @selected(request('partner_agency_id') == $agency->id)>{{ $agency->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <!-- Row 2: Status, Consultant, Sort By, Actions -->
                <div style="display: flex; gap: 12px; align-items: flex-end;">
                    <div style="flex: 1; min-width: 150px;">
                        <label class="text-xs font-semibold text-white-dark">Status</label>
                        <select name="status" class="form-select">
                            <option value="">All Statuses</option>
                            <option value="__none__" @selected(request('status') === '__none__')>No status</option>
                            @foreach($statuses as $st)
                                @php
                                    $stName = is_array($st) ? ($st['name'] ?? '') : ($st->name ?? '');
                                    $stLabel = is_array($st) ? ($st['label'] ?? $stName) : $stName;
                                @endphp
                                <option value="{{ $stName }}" @selected(request('status') === $stName)>{{ $stLabel }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div style="flex: 1; min-width: 140px;">
                        <label class="text-xs font-semibold text-white-dark">Consultant</label>
                        <select name="consultant_id" class="form-select">
                            <option value="">All</option>
                            @foreach($consultants as $c)
                                <option value="{{ $c->id }}" @selected(request('consultant_id') == $c->id)>{{ $c->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div style="flex: 1; min-width: 130px;">
                        <label class="text-xs font-semibold text-white-dark">Sort By</label>
                        <select name="sort_by" class="form-select">
                            <option value="latest" @selected(request('sort_by', 'latest') === 'latest')>Latest</option>
                            <option value="name_asc" @selected(request('sort_by') === 'name_asc')>Name (A-Z)</option>
                            <option value="name_desc" @selected(request('sort_by') === 'name_desc')>Name (Z-A)</option>
                        </select>
                    </div>

                    <div class="flex gap-2 shrink-0">
                        <button type="submit" class="btn btn-primary">Filter</button>
                        <a href="{{ route('admin.browse-students.index', ['country_id' => $selectedCountry->id, 'view' => 'students']) }}" class="btn btn-outline-secondary">Reset</a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Student Cards -->
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @php
                $browseStatusColors = [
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
            @endphp
            @forelse($students as $student)
                @php
                    $initials = strtoupper(substr($student->first_name ?? '', 0, 1) . substr($student->last_name ?? '', 0, 1));
                    $latestApp = $student->applications->first();
                    $uniName = $latestApp?->university?->name ?? $student->university?->name ?? 'No university';
                    $derivedStatus = $latestApp && !empty($latestApp->status)
                        ? ucwords(str_replace('_', ' ', (string) $latestApp->status))
                        : 'No status';
                    $badgeColor = $browseStatusColors[$derivedStatus] ?? '#6b7280';
                    $agencyName = $student->partnerCommissions->first()?->partnerAgency?->name;
                @endphp
                <a href="{{ route('admin.students.show', $student) }}"
                   class="panel flex items-start gap-4 transition hover:-translate-y-0.5 hover:shadow-md text-inherit">
                    <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-primary text-sm font-bold text-white">
                        {{ $initials ?: 'ST' }}
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex items-center justify-between gap-2">
                            <h6 class="truncate font-bold text-dark dark:text-white-light">{{ $student->full_name }}</h6>
                            <span class="text-white-dark">&rsaquo;</span>
                        </div>
                        <div class="text-xs text-white-dark">{{ $student->passport_number ?: 'No Passport' }}</div>
                        <div class="mt-1 truncate text-xs font-medium text-dark dark:text-white-light">{{ $uniName }}</div>
                        <div class="mt-2 flex flex-wrap" style="gap: 8px;">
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
                <div class="panel col-span-full text-center py-10 text-white-dark">
                    No students match your selected filters.
                </div>
            @endforelse
        </div>

        @if($students->hasPages())
            <div class="mt-4">
                {{ $students->links() }}
            </div>
        @endif
    @endif
</div>
@endsection
