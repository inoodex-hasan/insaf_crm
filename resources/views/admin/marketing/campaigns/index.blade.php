@extends('admin.layouts.master')

@section('title', 'Marketing Campaigns')

@section('content')

<div x-data="campaignModalHandler()">

    <div class="flex flex-wrap items-center justify-between gap-4">
        <h2 class="text-xl font-semibold uppercase">Marketing Campaigns</h2>
        @can('*digital_marketing')
            <div class="flex w-full flex-wrap items-center justify-end gap-4 sm:w-auto">
                <button type="button" @click="openCreateModal()" class="btn btn-primary gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round" class="h-5 w-5">
                        <line x1="12" y1="5" x2="12" y2="19"></line>
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                    </svg>
                    New Campaign
                </button>
            </div>
        @endcan
    </div>

    <div class="panel mt-6">
        <!-- Toolbar: KPI summary & Search -->
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px; width: 100%; border-bottom: 1px solid #e0e6ed; padding-bottom: 16px; margin-bottom: 20px;" class="dark:border-[#1b2e4b]">
            <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                <span class="badge bg-primary/10 text-primary border border-primary/20 px-3 py-1.5 rounded-lg text-xs font-semibold">
                    Total: {{ $totalCount ?? $campaigns->total() }} Campaigns
                </span>
                <span class="badge bg-success/10 text-success border border-success/20 px-3 py-1.5 rounded-lg text-xs font-semibold">
                    Boosting ON: {{ $boostingOnCount ?? 0 }}
                </span>
                <span class="badge bg-info/10 text-info border border-info/20 px-3 py-1.5 rounded-lg text-xs font-semibold">
                    Per Day: {{ $perDayCount ?? 0 }}
                </span>
                <span class="badge bg-warning/10 text-warning border border-warning/20 px-3 py-1.5 rounded-lg text-xs font-semibold">
                    Yesterday: {{ $yesterdayCount ?? 0 }}
                </span>
                <span class="badge bg-secondary/10 text-secondary border border-secondary/20 px-3 py-1.5 rounded-lg text-xs font-semibold">
                    Upcoming: {{ $wholeCampaignCount ?? 0 }}
                </span>
            </div>

            <form action="{{ route('admin.marketing.campaigns.index') }}" method="GET" style="display: flex; align-items: center; gap: 8px; margin-left: auto; flex-wrap: wrap;">
                <select name="boosting_status" class="form-select text-xs" style="height: 36px; width: 140px; border-radius: 6px;" onchange="this.form.submit()">
                    <option value="">All Statuses</option>
                    <option value="on" {{ request('boosting_status') == 'on' ? 'selected' : '' }}>Boosting ON</option>
                    <option value="off" {{ request('boosting_status') == 'off' ? 'selected' : '' }}>Boosting OFF</option>
                </select>

                <div style="position: relative; width: 220px;">
                    <input type="text"
                           name="search"
                           value="{{ request('search') }}"
                           placeholder="Search campaign..."
                           class="form-input text-xs w-full"
                           style="height: 36px; padding-right: 36px; border-radius: 6px;" />
                    <button type="submit"
                            style="position: absolute; right: 8px; top: 50%; transform: translateY(-50%); background: none; border: none; padding: 0; cursor: pointer;"
                            class="text-gray-400 hover:text-primary">
                        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <circle cx="11" cy="11" r="8"></circle>
                            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
                        </svg>
                    </button>
                </div>

                @if(request('search') || request('boosting_status'))
                    <a href="{{ route('admin.marketing.campaigns.index') }}" class="btn btn-outline-danger btn-sm text-xs" style="height: 36px; display: inline-flex; align-items: center;">Reset</a>
                @endif
            </form>
        </div>

        <div class="datatable">
            <div class="table-responsive overflow-x-auto" style="min-height: 280px;">
                <table class="table-hover w-full table-auto">
                    <thead>
                        <tr>
                            <th>Campaign Name</th>
                            <th>Start Date</th>
                            <th>End Date</th>
                            <th>Created By</th>
                            <th>Boosting</th>
                            <th class="text-center">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($campaigns as $campaign)
                            <tr>
                                <td>
                                    <div class="font-bold text-lg text-primary">{{ $campaign->name }}</div>
                                    <div class="text-xs text-white-dark">Created: {{ $campaign->created_at->format('M d, Y') }}</div>
                                </td>
                                <td>
                                    <span class="text-sm">{{ $campaign->start_date?->format('M d, Y') ?? '-' }}</span>
                                    @if($campaign->start_date && $campaign->start_date->isFuture())
                                        @php $daysLeft = (int) now()->startOfDay()->diffInDays($campaign->start_date->startOfDay()); @endphp
                                        <div class="mt-1">
                                            <span class="badge bg-warning/15 text-warning text-[11px] font-semibold">
                                                Starts in {{ $daysLeft }} {{ $daysLeft === 1 ? 'day' : 'days' }}
                                            </span>
                                        </div>
                                    @endif
                                </td>
                                <td>
                                    <span class="text-sm {{ $campaign->end_date && $campaign->end_date < now() ? 'text-danger' : '' }}">
                                        {{ $campaign->end_date?->format('M d, Y') ?? '-' }}
                                    </span>
                                </td>
                                <td>
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm">{{ $campaign->creator->name ?? 'System' }}</span>
                                    </div>
                                </td>
                                <td x-data="{
                                    status: '{{ $campaign->boosting_status }}',
                                    toggle() {
                                        fetch('{{ route('admin.marketing.campaigns.toggle-boosting', $campaign->id) }}', {
                                            method: 'POST',
                                            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' }
                                        }).then(res => res.json()).then(data => {
                                            this.status = data.boosting_status;
                                        });
                                    }
                                }">
                                    <label class="relative h-6 w-12 items-center cursor-pointer">
                                        <input type="checkbox" class="peer sr-only" :checked="status === 'on'" @change="toggle()" />
                                        <span class="block h-full w-full rounded-full bg-[#ebedf2] before:absolute before:left-1 before:bottom-1 before:h-4 before:w-4 before:rounded-full before:bg-white before:transition-all before:duration-300 peer-checked:bg-primary peer-checked:before:left-7 dark:bg-dark dark:before:bg-white-dark"></span>
                                    </label>
                                    <span class="text-[10px] font-black uppercase mt-1 block" :class="status === 'on' ? 'text-primary' : 'text-slate-400'">
                                        <span x-text="status === 'on' ? 'Boosting ON' : 'OFF'"></span>
                                    </span>
                                </td>
                                <td class="text-center">
                                    <div class="dropdown flex items-center justify-center" x-data="dropdown" @click.outside="open = false">
                                        <button type="button" class="flex h-8 w-8 items-center justify-center rounded-full text-dark/70 hover:bg-gray-100 hover:text-primary dark:text-white-light/70 dark:hover:bg-dark/40 dark:hover:text-primary" @click="toggle">
                                            <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                                                <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z" />
                                            </svg>
                                        </button>
                                        <ul x-cloak x-show="open" x-transition x-transition.duration.300ms :class="openUp ? 'bottom-full mb-1' : 'top-full mt-1'" class="ltr:right-0 rtl:left-0 !z-50 whitespace-nowrap shadow-lg">
                                            <li>
                                                <a href="{{ route('admin.marketing.campaigns.show', $campaign->id) }}" @click="toggle">
                                                    <svg class="h-4 w-4 ltr:mr-2 rtl:ml-2 text-info" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                                                        <circle cx="12" cy="12" r="3"></circle>
                                                    </svg>
                                                    View
                                                </a>
                                            </li>
                                            <li>
                                                <button type="button" @click="toggle(); openEditModal({
                                                    id: {{ $campaign->id }},
                                                    name: @js($campaign->name),
                                                    start_date: @js($campaign->start_date?->format('Y-m-d') ?? ''),
                                                    end_date: @js($campaign->end_date?->format('Y-m-d') ?? ''),
                                                    boosting_status: @js($campaign->boosting_status),
                                                    notes: @js($campaign->notes ?? '')
                                                })" class="flex w-full items-center px-4 py-2 text-left hover:!bg-primary/10 hover:!text-primary">
                                                    <svg class="h-4 w-4 ltr:mr-2 rtl:ml-2 text-primary" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                                        <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                                        <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                                    </svg>
                                                    Edit
                                                </button>
                                            </li>
                                            <li>
                                                <form action="{{ route('admin.marketing.campaigns.destroy', $campaign->id) }}" method="POST"
                                                    onsubmit="return confirm('Delete this campaign and all its assets?');" class="m-0">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="flex w-full items-center px-4 py-2 text-left text-danger hover:!bg-danger/10 hover:!text-danger">
                                                        <svg class="h-4 w-4 ltr:mr-2 rtl:ml-2 text-danger" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                                            <polyline points="3 6 5 6 21 6"></polyline>
                                                            <path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path>
                                                        </svg>
                                                        Delete
                                                    </button>
                                                </form>
                                            </li>
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-10 text-white-dark">No campaigns found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">
                {{ $campaigns->links() }}
            </div>
        </div>
    </div>

    {{-- Modal --}}
    <template x-teleport="#modal-portal">
        <div x-cloak
             x-show="modalOpen"
             class="modal-overlay-full"
             style="display: none;">
            <div class="flex min-h-screen items-center justify-center px-4 py-8">
                <div @click.away="modalOpen = false"
                     x-show="modalOpen"
                     x-transition:enter="transition ease-out duration-200"
                     x-transition:enter-start="opacity-0 scale-95"
                     x-transition:enter-end="opacity-100 scale-100"
                     x-transition:leave="transition ease-in duration-150"
                     x-transition:leave-start="opacity-100 scale-100"
                     x-transition:leave-end="opacity-0 scale-95"
                     class="w-full max-w-lg rounded-xl border border-[#e0e6ed] bg-white shadow-xl dark:border-[#1b2e4b] dark:bg-[#1b2e4b] overflow-hidden">

                    {{-- Header --}}
                    <div class="flex items-center justify-between border-b border-[#e0e6ed] bg-[#fbfbfb] px-5 py-4 dark:border-[#1b2e4b] dark:bg-[#121e32]">
                        <h5 class="text-base font-bold text-dark dark:text-white-light" x-text="isEdit ? 'Edit Campaign' : 'New Campaign'"></h5>
                        <button type="button" @click="modalOpen = false" class="text-white-dark hover:text-dark dark:hover:text-white transition">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                <line x1="18" y1="6" x2="6" y2="18"></line>
                                <line x1="6" y1="6" x2="18" y2="18"></line>
                            </svg>
                        </button>
                    </div>

                    {{-- Body --}}
                    <form :action="actionUrl" method="POST">
                        @csrf
                        <input type="hidden" name="_method" :disabled="!isEdit" value="PUT">

                        <div class="p-5 space-y-4">

                            @if($errors->any())
                                <div class="alert alert-danger">
                                    <ul class="list-disc list-inside text-sm">
                                        @foreach($errors->all() as $error)
                                            <li>{{ $error }}</li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endif

                            <div class="form-group">
                                <label>Campaign Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" class="form-input" x-model="form.name" required placeholder="Enter campaign name">
                            </div>
                            <div class="grid grid-cols-2 gap-4">
                                <div class="form-group">
                                    <label>Start Date</label>
                                    <input type="date" name="start_date" class="form-input" x-model="form.start_date">
                                </div>
                                <div class="form-group">
                                    <label>End Date</label>
                                    <input type="date" name="end_date" class="form-input" x-model="form.end_date">
                                </div>
                            </div>
                            <div class="form-group">
                                <label>Boosting Status</label>
                                <select name="boosting_status" class="form-select" x-model="form.boosting_status">
                                    <option value="off">OFF</option>
                                    <option value="on">ON</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label>Notes</label>
                                <textarea name="notes" rows="3" class="form-textarea" x-model="form.notes" placeholder="Describe the campaign target audience, budget, or platforms..."></textarea>
                            </div>

                        </div>

                        {{-- Footer --}}
                        <div class="flex items-center justify-end gap-3 border-t border-[#e0e6ed] px-5 py-4 dark:border-[#1b2e4b]">
                            <button type="button" @click="modalOpen = false" class="btn btn-outline-danger">Cancel</button>
                            <button type="submit" class="btn btn-primary" x-text="isEdit ? 'Update Campaign' : 'Create Campaign'"></button>
                        </div>
                    </form>

                </div>
            </div>
        </div>
    </template>

</div>

<script>
function campaignModalHandler() {
    return {
        modalOpen: {{ (isset($errors) && $errors->any()) ? 'true' : 'false' }},
        isEdit: {{ old('_method') === 'PUT' ? 'true' : 'false' }},
        actionUrl: '{{ route('admin.marketing.campaigns.store') }}',
        form: {
            name: @js(old('name', '')),
            start_date: @js(old('start_date', '')),
            end_date: @js(old('end_date', '')),
            boosting_status: @js(old('boosting_status', 'off')),
            notes: @js(old('notes', '')),
        },
        openCreateModal() {
            this.isEdit = false;
            this.actionUrl = '{{ route('admin.marketing.campaigns.store') }}';
            this.form = { name: '', start_date: '', end_date: '', boosting_status: 'off', notes: '' };
            this.modalOpen = true;
        },
        openEditModal(item) {
            this.isEdit = true;
            this.actionUrl = '{{ url('dashboard/marketing/campaigns') }}/' + item.id;
            this.form = {
                name: item.name,
                start_date: item.start_date,
                end_date: item.end_date,
                boosting_status: item.boosting_status,
                notes: item.notes,
            };
            this.modalOpen = true;
        }
    };
}
</script>

@endsection
