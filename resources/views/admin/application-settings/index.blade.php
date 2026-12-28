@extends('admin.layouts.master')

@section('title', 'Application Status Settings')

@section('content')
    <div x-data="{
        createOpen: false,
        editOpen: false,
        editItem: { id: null, country_id: '', type: 'payment', name: '', has_date: false, has_note: false, sort_order: 0, is_active: true },
        openEdit(item) {
            this.editItem = {
                id: item.id,
                country_id: item.country_id ? String(item.country_id) : '',
                type: item.type,
                name: item.name,
                has_date: Boolean(item.has_date),
                has_note: Boolean(item.has_note),
                sort_order: item.sort_order ?? 0,
                is_active: Boolean(item.is_active),
            };
            this.editOpen = true;
        }
    }">
        <div class="mb-5 flex flex-wrap items-center justify-between gap-4">
            <div>
                <h5 class="text-lg font-bold dark:text-white-light">Application Status Settings</h5>
                <p class="text-xs text-white-dark mt-1">Manage dynamic tracking milestones and payment tracking items per country (or Global for all countries).</p>
            </div>
            <button type="button" @click="createOpen = true" class="btn btn-primary">
                + Add Status Item
            </button>
        </div>

        @if(session('success'))
            <div class="mb-4 rounded-lg border border-success bg-success/10 px-4 py-3 text-sm text-success">
                {{ session('success') }}
            </div>
        @endif

        <div class="panel mb-5">
            <form method="GET" action="{{ route('admin.application-settings.index') }}" style="display: flex; flex-wrap: wrap; align-items: center; gap: 12px;">
                <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                    <a href="{{ route('admin.application-settings.index', ['type' => 'all', 'country_id' => $countryId, 'search' => $search]) }}"
                       class="btn btn-sm {{ $type === 'all' ? 'btn-primary' : 'btn-outline-primary' }}">
                        All ({{ $counts['all'] }})
                    </a>
                    <a href="{{ route('admin.application-settings.index', ['type' => 'status', 'country_id' => $countryId, 'search' => $search]) }}"
                       class="btn btn-sm {{ $type === 'status' ? 'btn-primary' : 'btn-outline-primary' }}">
                        Status ({{ $counts['status'] }})
                    </a>
                    <a href="{{ route('admin.application-settings.index', ['type' => 'tracking', 'country_id' => $countryId, 'search' => $search]) }}"
                       class="btn btn-sm {{ $type === 'tracking' ? 'btn-primary' : 'btn-outline-primary' }}">
                        Tracking ({{ $counts['tracking'] }})
                    </a>
                    <a href="{{ route('admin.application-settings.index', ['type' => 'payment', 'country_id' => $countryId, 'search' => $search]) }}"
                       class="btn btn-sm {{ $type === 'payment' ? 'btn-primary' : 'btn-outline-primary' }}">
                        Payment ({{ $counts['payment'] }})
                    </a>
                </div>

                <input type="hidden" name="type" value="{{ $type }}">
                <select name="country_id" class="form-select text-xs" style="width: 200px;" onchange="this.form.submit()">
                    <option value="all" {{ $countryId === 'all' ? 'selected' : '' }}>All Scopes</option>
                    <option value="global" {{ $countryId === 'global' ? 'selected' : '' }}>Global (All Countries)</option>
                    @foreach($countries as $country)
                        <option value="{{ $country->id }}" {{ (string) $countryId === (string) $country->id ? 'selected' : '' }}>
                            {{ $country->name }}
                        </option>
                    @endforeach
                </select>

                <div style="display: flex; align-items: center; gap: 6px; margin-left: auto;">
                    <input type="text"
                           name="search"
                           value="{{ $search ?? '' }}"
                           placeholder="Search name or code..."
                           class="form-input text-xs"
                           style="width: 220px; height: 36px; border-radius: 6px;">
                    <button type="submit" class="btn btn-sm btn-primary" style="height: 36px;">Search</button>
                    @if(!empty($search) || ($countryId ?? 'all') !== 'all' || ($type ?? 'all') !== 'all')
                        <a href="{{ route('admin.application-settings.index') }}" class="btn btn-sm btn-outline-danger" style="height: 36px; display: inline-flex; align-items: center;">Reset</a>
                    @endif
                </div>
            </form>
        </div>

        <div class="panel">
            <div class="table-responsive">
                <table class="table-hover">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Type</th>
                            <th>Country</th>
                            <th>Options</th>
                            <th>Status</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($items as $item)
                            <tr>
                                <td class="font-semibold">{{ $item->name }}</td>
                                <td>
                                    <div style="display: flex; gap: 6px; flex-wrap: wrap; align-items: center;">
                                        <span class="badge {{ $item->type === 'tracking' ? 'badge-outline-info' : ($item->type === 'status' ? 'badge-outline-success' : 'badge-outline-primary') }}">
                                            {{ ucfirst($item->type) }}
                                        </span>
                                        @if($item->is_system)
                                            <span class="badge badge-outline-warning">System</span>
                                        @endif
                                    </div>
                                </td>
                                <td>{{ $item->country?->name ?? 'Global (All Countries)' }}</td>
                                <td>
                                    <div style="display: flex; gap: 6px; flex-wrap: wrap;">
                                        @if($item->has_date)
                                            <span class="badge badge-outline-warning">Date</span>
                                        @endif
                                        @if($item->has_note)
                                            <span class="badge badge-outline-secondary">Note</span>
                                        @endif
                                        @if(!$item->has_date && !$item->has_note)
                                            <span class="text-xs text-white-dark">Checkbox/Dropdown</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <span class="badge {{ $item->is_active ? 'bg-success' : 'bg-danger' }}">
                                        {{ $item->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="text-center">
                                    <div class="flex items-center justify-center">
                                        <div class="dropdown inline-block" x-data="dropdown" @click.outside="open = false">
                                            <button type="button" class="flex h-8 w-8 items-center justify-center rounded-full text-dark/70 hover:bg-gray-100 hover:text-primary dark:text-white-light/70 dark:hover:bg-dark/40 dark:hover:text-primary" @click="toggle">
                                                <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                                                    <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z" />
                                                </svg>
                                            </button>
                                            <ul x-cloak x-show="open" x-transition x-transition.duration.300ms :class="openUp ? 'bottom-full mb-1' : 'top-full mt-1'" class="ltr:right-0 rtl:left-0 !z-50 whitespace-nowrap shadow-lg">
                                                <li>
                                                    <button type="button"
                                                            class="flex w-full items-center px-4 py-2 text-left text-primary hover:bg-gray-100 dark:hover:bg-dark/40"
                                                            @click='toggle(); openEdit(@json($item))'>
                                                        <svg class="h-4 w-4 ltr:mr-2 rtl:ml-2 text-primary" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                                            <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                                            <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                                        </svg>
                                                        Edit
                                                    </button>
                                                </li>
                                                <li>
                                                    <form method="POST" action="{{ route('admin.application-settings.toggle-status', $item) }}" class="m-0">
                                                        @csrf
                                                        <button type="submit" class="flex w-full items-center px-4 py-2 text-left {{ $item->is_active ? 'text-warning hover:!bg-warning/10' : 'text-success hover:!bg-success/10' }}">
                                                            <svg class="h-4 w-4 ltr:mr-2 rtl:ml-2" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                                                <path d="M18.36 6.64a9 9 0 1 1-12.73 0"></path>
                                                                <line x1="12" y1="2" x2="12" y2="12"></line>
                                                            </svg>
                                                            {{ $item->is_active ? 'Deactivate' : 'Activate' }}
                                                        </button>
                                                    </form>
                                                </li>
                                                <li>
                                                    <form method="POST" action="{{ route('admin.application-settings.destroy', $item) }}" class="m-0" onsubmit="return confirm('Delete this item? (If already used on applications, it will be deactivated instead.)');">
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
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center py-6 text-white-dark">No status items found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- Create Modal --}}
        <template x-teleport="#modal-portal">
            <div x-cloak x-show="createOpen" class="modal-overlay-full" style="display: none;">
                <div class="flex min-h-screen items-center justify-center px-4 py-8">
                    <div @click.away="createOpen = false" class="w-full max-w-lg rounded-xl border border-[#e0e6ed] bg-white shadow-xl dark:border-[#1b2e4b] dark:bg-[#1b2e4b] overflow-hidden">
                        <div class="flex items-center justify-between border-b border-[#e0e6ed] bg-[#fbfbfb] px-5 py-4 dark:border-[#1b2e4b] dark:bg-[#121e32]">
                            <h5 class="text-base font-bold text-dark dark:text-white-light">Add Application Status Item</h5>
                            <button type="button" @click="createOpen = false" class="text-white-dark hover:text-dark dark:hover:text-white">✕</button>
                        </div>
                        <form method="POST" action="{{ route('admin.application-settings.store') }}" class="p-5 space-y-4">
                            @csrf
                            <div>
                                <label class="text-sm font-semibold">Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" class="form-input mt-1" placeholder="e.g., Embassy Fee" required>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="text-sm font-semibold">Section Type <span class="text-danger">*</span></label>
                                    <select name="type" class="form-select mt-1" required>
                                        <option value="status" {{ $type === 'status' ? 'selected' : '' }}>Application Status</option>
                                        <option value="payment" {{ $type === 'payment' ? 'selected' : '' }}>Payment Tracking</option>
                                        <option value="tracking" {{ $type === 'tracking' ? 'selected' : '' }}>Application Tracking</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="text-sm font-semibold">Country Scope</label>
                                    <select name="country_id" class="form-select mt-1">
                                        <option value="">Global (All Countries)</option>
                                        @foreach($countries as $country)
                                            <option value="{{ $country->id }}">{{ $country->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-4">
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" name="has_date" value="1" class="form-checkbox">
                                    <span class="text-sm">Include Date Field</span>
                                </label>
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" name="has_note" value="1" class="form-checkbox">
                                    <span class="text-sm">Include Note Field</span>
                                </label>
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input type="checkbox" name="is_active" value="1" class="form-checkbox" checked>
                                    <span class="text-sm">Active</span>
                                </label>
                            </div>
                            <div class="flex justify-end gap-2 pt-3 border-t border-[#e0e6ed] dark:border-[#1b2e4b]">
                                <button type="button" @click="createOpen = false" class="btn btn-outline-danger">Cancel</button>
                                <button type="submit" class="btn btn-primary">Create Item</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </template>

        {{-- Edit Modal --}}
        <template x-teleport="#modal-portal">
            <div x-cloak x-show="editOpen" class="modal-overlay-full" style="display: none;">
                <div class="flex min-h-screen items-center justify-center px-4 py-8">
                    <div @click.away="editOpen = false" class="w-full max-w-lg rounded-xl border border-[#e0e6ed] bg-white shadow-xl dark:border-[#1b2e4b] dark:bg-[#1b2e4b] overflow-hidden">
                        <div class="flex items-center justify-between border-b border-[#e0e6ed] bg-[#fbfbfb] px-5 py-4 dark:border-[#1b2e4b] dark:bg-[#121e32]">
                            <h5 class="text-base font-bold text-dark dark:text-white-light">Edit Application Status Item</h5>
                            <button type="button" @click="editOpen = false" class="text-white-dark hover:text-dark dark:hover:text-white">✕</button>
                        </div>
                        <form method="POST" :action="`{{ url('dashboard/application-settings') }}/${editItem.id}`" class="p-5 space-y-4">
                            @csrf
                            @method('PUT')
                            <div>
                                <label class="text-sm font-semibold">Name <span class="text-danger">*</span></label>
                                <input type="text" name="name" x-model="editItem.name" class="form-input mt-1" required>
                            </div>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                <div>
                                    <label class="text-sm font-semibold">Section Type <span class="text-danger">*</span></label>
                                    <select name="type" x-model="editItem.type" class="form-select mt-1" required>
                                        <option value="status">Application Status</option>
                                        <option value="payment">Payment Tracking</option>
                                        <option value="tracking">Application Tracking</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="text-sm font-semibold">Country Scope</label>
                                    <select name="country_id" x-model="editItem.country_id" class="form-select mt-1">
                                        <option value="">Global (All Countries)</option>
                                        @foreach($countries as $country)
                                            <option value="{{ $country->id }}">{{ $country->name }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-4">
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input type="hidden" name="has_date" value="0">
                                    <input type="checkbox" name="has_date" value="1" x-model="editItem.has_date" class="form-checkbox">
                                    <span class="text-sm">Include Date Field</span>
                                </label>
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input type="hidden" name="has_note" value="0">
                                    <input type="checkbox" name="has_note" value="1" x-model="editItem.has_note" class="form-checkbox">
                                    <span class="text-sm">Include Note Field</span>
                                </label>
                                <label class="inline-flex items-center gap-2 cursor-pointer">
                                    <input type="hidden" name="is_active" value="0">
                                    <input type="checkbox" name="is_active" value="1" x-model="editItem.is_active" class="form-checkbox">
                                    <span class="text-sm">Active</span>
                                </label>
                            </div>
                            <div class="flex justify-end gap-2 pt-3 border-t border-[#e0e6ed] dark:border-[#1b2e4b]">
                                <button type="button" @click="editOpen = false" class="btn btn-outline-danger">Cancel</button>
                                <button type="submit" class="btn btn-primary">Save Changes</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </template>
    </div>
@endsection
