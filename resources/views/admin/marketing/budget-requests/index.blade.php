@extends('admin.layouts.master')

@section('title', 'Marketing Budget Requests')

@section('content')
<div x-data="{
    editOpen: false,
    editUrl: '',
    editPlatform: '',
    editMonth: '',
    editTotalCost: '',
    editReceivedAmount: '',
    editStatus: 'pending',
    openEdit(item) {
        this.editUrl = '{{ url('dashboard/marketing/budget-requests') }}/' + item.id;
        this.editPlatform = item.platform;
        this.editMonth = item.month;
        this.editTotalCost = item.total_cost;
        this.editReceivedAmount = item.received_amount;
        this.editStatus = item.status || 'pending';
        this.editOpen = true;
    }
}">
<div class="flex flex-wrap items-center justify-between gap-4">
    <h2 class="text-xl font-semibold uppercase">Marketing Budget Requests</h2>
</div>

<div class="panel mt-6">
    @if(session('success'))
        <div class="mb-4 rounded bg-success/10 p-3 text-success">{{ session('success') }}</div>
    @endif

    <!-- Toolbar: KPI summary & Filter -->
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 14px; width: 100%; border-bottom: 1px solid #e0e6ed; padding-bottom: 16px; margin-bottom: 20px;" class="dark:border-[#1b2e4b]">
        <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
            <span class="badge bg-primary/10 text-primary border border-primary/20 px-3 py-1.5 rounded-lg text-xs font-semibold">
                Total: {{ $budgetRequests->total() }} Requests
            </span>
        </div>

        <form method="GET" action="{{ route('admin.marketing.budget-requests.index') }}" style="display: flex; align-items: center; gap: 8px; margin-left: auto; flex-wrap: wrap;">
            <select name="platform" class="form-select text-xs" style="height: 36px; width: 150px; border-radius: 6px;" onchange="this.form.submit()">
                <option value="">All Platforms</option>
                @foreach($platforms as $p)
                    <option value="{{ $p }}" @selected(request('platform') === $p)>{{ $p }}</option>
                @endforeach
            </select>
            <input type="month" name="month" value="{{ request('month') }}" class="form-input text-xs" style="height: 36px; width: 155px; border-radius: 6px;" onchange="this.form.submit()">
            <button type="submit" class="btn btn-primary btn-sm" style="height: 36px;">Filter</button>
            @if(request('platform') || request('month'))
                <a href="{{ route('admin.marketing.budget-requests.index') }}" class="btn btn-outline-danger btn-sm" style="height: 36px; display: inline-flex; align-items: center;">Reset</a>
            @endif
        </form>
    </div>

    <form method="POST" action="{{ route('admin.marketing.budget-requests.store') }}" style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center;" class="mb-6 rounded border border-[#e0e6ed] p-4 dark:border-[#1b2e4b]">
        @csrf
        <select name="platform" class="form-select" style="flex: 1; min-width: 150px;" required>
            @foreach($platforms as $p)
                <option value="{{ $p }}">{{ $p }}</option>
            @endforeach
        </select>
        <input type="month" name="month" value="{{ date('Y-m') }}" class="form-input" style="flex: 1; min-width: 150px;" required>
        <input type="number" step="0.01" name="total_cost" placeholder="Total Cost" class="form-input" style="flex: 1; min-width: 140px;" required>
        <input type="number" step="0.01" name="received_amount" placeholder="Received Amount" class="form-input" style="flex: 1; min-width: 140px;">
        <button type="submit" class="btn btn-success">Add Budget Request</button>
    </form>

    <div class="table-responsive">
        <table class="table-hover">
            <thead>
                <tr>
                    <th>Platform</th>
                    <th>Month</th>
                    <th>Total Cost</th>
                    <th>Received Amount</th>
                    <th>Status</th>
                    <th>Created By</th>
                    <th class="text-center">Action</th>
                </tr>
            </thead>
            <tbody>
                @forelse($budgetRequests as $item)
                    <tr>
                        <td class="font-semibold">{{ $item->platform }}</td>
                        <td>{{ $item->month }}</td>
                        <td>৳ {{ number_format($item->total_cost, 2) }}</td>
                        <td>৳ {{ number_format($item->received_amount, 2) }}</td>
                        <td><span class="badge bg-primary/10 text-primary">{{ ucfirst($item->status) }}</span></td>
                        <td>{{ $item->creator->name ?? '-' }}</td>
                        <td class="text-center">
                            <div class="flex items-center justify-center">
                                <div class="dropdown inline-block" x-data="dropdown" @click.outside="open = false">
                                    <button type="button" class="flex h-8 w-8 items-center justify-center rounded-full text-dark/70 hover:bg-gray-100 hover:text-primary dark:text-white-light/70 dark:hover:bg-dark/40 dark:hover:text-primary" @click="toggle()">
                                        <svg xmlns="http://www.w3.org/2000/svg" class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor">
                                            <path d="M10 6a2 2 0 110-4 2 2 0 010 4zM10 12a2 2 0 110-4 2 2 0 010 4zM10 18a2 2 0 110-4 2 2 0 010 4z" />
                                        </svg>
                                    </button>
                                    <ul x-cloak x-show="open" x-transition x-transition.duration.300ms :class="openUp ? 'bottom-full mb-1' : 'top-full mt-1'" class="ltr:right-0 rtl:left-0 !z-50 whitespace-nowrap shadow-lg">
                                        <li>
                                            <button type="button"
                                                    class="flex w-full items-center px-4 py-2 text-left text-primary hover:bg-gray-100 dark:hover:bg-dark/40"
                                                    @click="toggle(); openEdit({ id: {{ $item->id }}, platform: @js($item->platform), month: @js($item->month), total_cost: {{ $item->total_cost }}, received_amount: {{ $item->received_amount }}, status: @js($item->status) })">
                                                <svg class="h-4 w-4 ltr:mr-2 rtl:ml-2 text-primary" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                                                    <path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"></path>
                                                    <path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"></path>
                                                </svg>
                                                Edit
                                            </button>
                                        </li>
                                        <li>
                                            <form method="POST" action="{{ route('admin.marketing.budget-requests.destroy', $item) }}" onsubmit="return confirm('Delete this budget request?')" class="m-0">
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
                        <td colspan="7" class="text-center text-white-dark">No budget requests found.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">
        {{ $budgetRequests->links() }}
    </div>
</div>

<template x-teleport="#modal-portal">
    <div x-cloak x-show="editOpen" class="modal-overlay-full" style="display: none;">
        <div class="flex min-h-screen items-center justify-center px-4 py-8">
            <div @click.away="editOpen = false" class="w-full max-w-lg rounded-xl border border-[#e0e6ed] bg-white shadow-xl dark:border-[#1b2e4b] dark:bg-[#1b2e4b] overflow-hidden">
                <div class="flex items-center justify-between border-b border-[#e0e6ed] bg-[#fbfbfb] px-5 py-4 dark:border-[#1b2e4b] dark:bg-[#121e32]">
                    <h5 class="text-base font-bold text-dark dark:text-white-light">Edit Budget Request</h5>
                    <button type="button" @click="editOpen = false" class="text-white-dark hover:text-dark dark:hover:text-white transition">✕</button>
                </div>
                <form :action="editUrl" method="POST" class="p-5 space-y-4">
                    @csrf
                    @method('PUT')
                    <div>
                        <label class="mb-1 block text-xs font-medium">Platform</label>
                        <select name="platform" x-model="editPlatform" class="form-select" required>
                            @foreach($platforms as $p)
                                <option value="{{ $p }}">{{ $p }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium">Month</label>
                        <input type="month" name="month" x-model="editMonth" class="form-input" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium">Total Cost</label>
                        <input type="number" step="0.01" name="total_cost" x-model="editTotalCost" class="form-input" required>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium">Received Amount</label>
                        <input type="number" step="0.01" name="received_amount" x-model="editReceivedAmount" class="form-input">
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-medium">Status</label>
                        <select name="status" x-model="editStatus" class="form-select">
                            <option value="pending">Pending</option>
                            <option value="approved">Approved</option>
                            <option value="received">Received</option>
                        </select>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="editOpen = false" class="btn btn-outline-danger">Cancel</button>
                        <button type="submit" class="btn btn-primary">Update</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</template>
</div>
@endsection
