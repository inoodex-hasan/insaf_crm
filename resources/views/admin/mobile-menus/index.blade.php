@extends('admin.layouts.master')

@section('title', 'Mobile Menu Access')

@section('content')
<div class="flex flex-wrap items-center justify-between gap-4">
    <div>
        <h2 class="text-xl font-semibold uppercase">Mobile Menu Access</h2>
        <p class="text-xs text-white-dark mt-1">Control which Quick Action menu tiles each role can see in the mobile app.</p>
    </div>
</div>

@if(session('success'))
    <div class="mt-4 rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-sm font-medium text-success">
        {{ session('success') }}
    </div>
@endif

<style>
    .mobile-menu-matrix {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
        font-size: 13px;
    }
    .mobile-menu-matrix th,
    .mobile-menu-matrix td {
        border-bottom: 1px solid #e0e6ed;
        border-right: 1px solid #eef1f5;
        padding: 11px 12px;
        vertical-align: middle;
    }
    .mobile-menu-matrix th:first-child,
    .mobile-menu-matrix td:first-child {
        border-left: 1px solid #e0e6ed;
    }
    .mobile-menu-matrix thead th {
        border-top: 1px solid #e0e6ed;
        background-color: #f6f8fa;
        font-weight: 700;
        color: #0e1726;
        white-space: nowrap;
    }
    .mobile-menu-matrix tbody tr:nth-child(even) td {
        background-color: #fafbfc;
    }
    .mobile-menu-matrix tbody tr:hover td {
        background-color: #eef4ff;
    }
    .dark .mobile-menu-matrix th,
    .dark .mobile-menu-matrix td {
        border-color: #1b2e4b;
    }
    .dark .mobile-menu-matrix thead th {
        background-color: #121e32;
        color: #e0e6ed;
    }
    .dark .mobile-menu-matrix tbody tr:nth-child(even) td {
        background-color: #0e1726;
    }
    .dark .mobile-menu-matrix tbody tr:hover td {
        background-color: #1a2941;
    }
    .mobile-menu-matrix .sticky-col {
        position: sticky;
        left: 0;
        z-index: 2;
        background-color: #ffffff;
    }
    .mobile-menu-matrix thead .sticky-col {
        z-index: 3;
        background-color: #f6f8fa;
    }
    .mobile-menu-matrix tbody tr:nth-child(even) .sticky-col {
        background-color: #fafbfc;
    }
    .mobile-menu-matrix tbody tr:hover .sticky-col {
        background-color: #eef4ff;
    }
    .dark .mobile-menu-matrix .sticky-col {
        background-color: #0e1726;
    }
    .dark .mobile-menu-matrix thead .sticky-col {
        background-color: #121e32;
    }
    .dark .mobile-menu-matrix tbody tr:hover .sticky-col {
        background-color: #1a2941;
    }
</style>

<div class="panel mt-6">
    <form action="{{ route('admin.mobile-menus.update') }}" method="POST">
        @csrf
        @method('PUT')

        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <div class="text-xs text-white-dark">
                <strong>Note:</strong> <code>admin</code> and <code>super-admin</code> always receive all active mobile menus.
            </div>
            <button type="submit" class="btn btn-primary btn-sm px-5">
                Save Changes
            </button>
        </div>

        <div class="table-responsive overflow-x-auto">
            <table class="mobile-menu-matrix">
                <thead>
                    <tr>
                        <th class="text-center" style="width: 48px;">#</th>
                        <th class="sticky-col text-left" style="min-width: 170px;">Menu Item</th>
                        <th class="text-left" style="min-width: 145px;">Key</th>
                        @foreach($roles as $role)
                            <th class="text-center" style="min-width: 112px;">
                                <div class="text-xs font-bold">{{ $role->name }}</div>
                                @if(in_array($role->slug, $adminRoleSlugs, true))
                                    <span class="badge bg-success/10 text-success text-[10px] font-semibold mt-1 inline-block">Always All</span>
                                @else
                                    <button type="button"
                                            class="text-[10px] font-semibold text-primary hover:underline mt-0.5 cursor-pointer"
                                            onclick="toggleRoleColumn({{ $role->id }})">
                                        Toggle All
                                    </button>
                                @endif
                            </th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse($menus as $index => $menu)
                        <tr>
                            <td class="text-center text-xs text-white-dark">{{ $index + 1 }}</td>
                            <td class="sticky-col font-semibold text-dark dark:text-white-light">
                                {{ $menu->label }}
                                @if(!$menu->is_active)
                                    <span class="badge bg-danger/10 text-danger text-[10px] ml-1">Inactive</span>
                                @endif
                            </td>
                            <td>
                                <code class="text-xs text-primary">{{ $menu->key }}</code>
                            </td>
                            @foreach($roles as $role)
                                @php
                                    $isAdminRole = in_array($role->slug, $adminRoleSlugs, true);
                                    $isChecked = $isAdminRole || in_array((int) $menu->id, $assigned[$role->id] ?? [], true);
                                @endphp
                                <td class="text-center">
                                    <input type="checkbox"
                                           class="form-checkbox h-4 w-4 text-primary role-col-{{ $role->id }}"
                                           style="cursor: {{ $isAdminRole ? 'not-allowed' : 'pointer' }};"
                                           @if(!$isAdminRole)
                                               name="permissions[{{ $role->id }}][]"
                                               value="{{ $menu->id }}"
                                           @else
                                               disabled
                                           @endif
                                           {{ $isChecked ? 'checked' : '' }}>
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($roles) + 3 }}" class="py-8 text-center text-white-dark">
                                No mobile menus found. Run <code>php artisan db:seed --class=MobileMenuSeeder</code>.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-5 flex justify-end border-t border-[#e0e6ed] pt-4 dark:border-[#1b2e4b]">
            <button type="submit" class="btn btn-primary px-6">
                Save Changes
            </button>
        </div>
    </form>
</div>

@push('scripts')
<script>
    function toggleRoleColumn(roleId) {
        const boxes = document.querySelectorAll('.role-col-' + roleId + ':not(:disabled)');
        const allChecked = Array.from(boxes).every(cb => cb.checked);
        boxes.forEach(cb => cb.checked = !allChecked);
    }
</script>
@endpush
@endsection
