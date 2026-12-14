@extends('admin.layouts.master')

@section('title', 'Commission Management')

@section('content')
    <div class="panel">
        <div class="mb-5 flex items-center justify-between">
            <h5 class="text-lg font-semibold dark:text-white-light">Commission Management</h5>
        </div>

        <div class="mb-5">
            <form method="GET" class="flex flex-col md:flex-row gap-4 mb-4">
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Search by employee, student, application..."
                    class="form-input flex-1" />
                <select name="status" class="form-select w-full md:w-40">
                    <option value="">All Status</option>
                    <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Pending</option>
                    <option value="paid" {{ request('status') === 'paid' ? 'selected' : '' }}>Paid</option>
                </select>
                <button type="submit" class="btn btn-primary whitespace-nowrap">Search</button>
            </form>

            <div class="table-responsive">
                <table class="table-hover">
                    <thead>
                        <tr>
                            <th>Application</th>
                            <th>Student</th>
                            <th>Employee</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Date</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($commissions as $commission)
                            <tr>
                                <td>{{ $commission->application->application_id ?? '-' }}</td>
                                <td>{{ $commission->application->student->full_name ?? '-' }}</td>
                                <td>{{ $commission->user->name ?? '-' }}</td>
                                <td>BDT {{ number_format($commission->amount, 2) }}</td>
                                <td>
                                    <span class="badge {{ $commission->status === 'paid' ? 'badge-outline-success' : 'badge-outline-warning' }}">
                                        {{ ucfirst($commission->status) }}
                                    </span>
                                </td>
                                <td>{{ $commission->created_at->format('M d, Y') }}</td>
                                <td>
                                    <div class="dropdown" x-data="dropdown" @click.outside="open = false">
                                        <button type="button" class="btn btn-outline-primary btn-sm dropdown-toggle" @click="toggle()">
                                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                <circle cx="12" cy="5" r="1"></circle>
                                                <circle cx="12" cy="12" r="1"></circle>
                                                <circle cx="12" cy="19" r="1"></circle>
                                            </svg>
                                        </button>
                                        <ul x-cloak x-show="open" x-transition x-transition.duration.300ms class="ltr:right-0 rtl:left-0 whitespace-nowrap">
                                            <li>
                                                <button type="button" @click="open = false; toggleStatus({{ $commission->id }}, '{{ $commission->status }}')">
                                                    {{ $commission->status === 'pending' ? 'Mark Paid' : 'Mark Pending' }}
                                                </button>
                                            </li>
                                            <li>
                                                <form action="{{ route('admin.commissions.destroy', $commission) }}" method="POST"
                                                    onsubmit="return confirm('Delete this commission?')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="text-danger w-full text-left">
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
                                <td colspan="8" class="text-center py-4 text-gray-500">No commissions found.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">
                {{ $commissions->links() }}
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        function toggleStatus(commissionId, currentStatus) {
            const newStatus = currentStatus === 'pending' ? 'paid' : 'pending';

            fetch(`{{ url('dashboard/commissions') }}/${commissionId}/update-status`, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({ status: newStatus })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    window.location.reload();
                }
            });
        }
    </script>
@endpush
