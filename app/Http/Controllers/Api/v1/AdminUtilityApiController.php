<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\ApplicationSettingItem;
use App\Models\CountryRemark;
use App\Models\CourseIntake;
use App\Models\Currency;
use App\Models\MobileMenu;
use App\Models\ProgramLevel;
use App\Models\ProgramRequirement;
use App\Models\Setting;
use App\Models\StudentPaymentStatus;
use App\Models\User;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AdminUtilityApiController extends BaseApiController
{
    // =========================================================================
    // 1. Course Intakes CRUD
    // =========================================================================

    public function courseIntakes(): JsonResponse
    {
        $this->authorize('*admin');
        return $this->sendResponse(CourseIntake::latest('id')->get(), 'Course intakes retrieved successfully.');
    }

    public function storeCourseIntake(Request $request): JsonResponse
    {
        $this->authorize('*admin');
        $validated = $request->validate([
            'course_id' => ['required', 'integer'],
            'intake_name' => ['required', 'string', 'max:255'],
            'start_date' => ['nullable', 'date'],
            'deadline' => ['nullable', 'date'],
            'status' => ['nullable', 'boolean'],
        ]);

        $intake = CourseIntake::create($validated);
        return $this->sendResponse($intake, 'Course intake created successfully.', 201);
    }

    public function updateCourseIntake(Request $request, CourseIntake $intake): JsonResponse
    {
        $this->authorize('*admin');
        $validated = $request->validate([
            'intake_name' => ['sometimes', 'required', 'string', 'max:255'],
            'start_date' => ['nullable', 'date'],
            'deadline' => ['nullable', 'date'],
            'status' => ['nullable', 'boolean'],
        ]);

        $intake->update($validated);
        return $this->sendResponse($intake->fresh(), 'Course intake updated successfully.');
    }

    public function destroyCourseIntake(CourseIntake $intake): JsonResponse
    {
        $this->authorize('*admin');
        $intake->delete();
        return $this->sendResponse(null, 'Course intake deleted successfully.');
    }

    // =========================================================================
    // 2. Roles & Privileges Management
    // =========================================================================

    public function roles(): JsonResponse
    {
        $this->authorize('*admin');
        return $this->sendResponse(Role::with('privileges')->get(), 'Roles retrieved successfully.');
    }

    public function storeRole(Request $request): JsonResponse
    {
        $this->authorize('*admin');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['required', 'string', 'max:255', 'unique:roles,slug'],
            'privilege_ids' => ['nullable', 'array'],
        ]);

        $role = Role::create([
            'name' => $validated['name'],
            'slug' => $validated['slug'],
        ]);

        if (!empty($validated['privilege_ids'])) {
            $role->privileges()->sync($validated['privilege_ids']);
        }

        return $this->sendResponse($role->load('privileges'), 'Role created successfully.', 201);
    }

    public function updateRole(Request $request, Role $role): JsonResponse
    {
        $this->authorize('*admin');
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'privilege_ids' => ['nullable', 'array'],
        ]);

        if (isset($validated['name'])) {
            $role->update(['name' => $validated['name']]);
        }

        if (array_key_exists('privilege_ids', $validated)) {
            $role->privileges()->sync($validated['privilege_ids'] ?? []);
        }

        return $this->sendResponse($role->fresh()->load('privileges'), 'Role updated successfully.');
    }

    public function destroyRole(Role $role): JsonResponse
    {
        $this->authorize('*admin');
        $role->delete();
        return $this->sendResponse(null, 'Role deleted successfully.');
    }

    public function privileges(): JsonResponse
    {
        $this->authorize('*admin');
        return $this->sendResponse(Privilege::all(), 'Privileges retrieved successfully.');
    }

    // =========================================================================
    // 3. Currencies CRUD
    // =========================================================================

    public function currencies(): JsonResponse
    {
        $this->authorize('*admin');
        return $this->sendResponse(Currency::orderBy('id')->get(), 'Currencies retrieved successfully.');
    }

    public function storeCurrency(Request $request): JsonResponse
    {
        $this->authorize('*admin');
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:10', 'unique:currencies,code'],
            'symbol' => ['required', 'string', 'max:10'],
            'exchange_rate' => ['required', 'numeric', 'min:0.0001'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $currency = Currency::create($validated);
        return $this->sendResponse($currency, 'Currency created successfully.', 201);
    }

    public function updateCurrency(Request $request, Currency $currency): JsonResponse
    {
        $this->authorize('*admin');
        $validated = $request->validate([
            'symbol' => ['sometimes', 'required', 'string', 'max:10'],
            'exchange_rate' => ['sometimes', 'required', 'numeric', 'min:0.0001'],
            'is_active' => ['nullable', 'boolean'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        $currency->update($validated);
        return $this->sendResponse($currency->fresh(), 'Currency updated successfully.');
    }

    public function destroyCurrency(Currency $currency): JsonResponse
    {
        $this->authorize('*admin');
        $currency->delete();
        return $this->sendResponse(null, 'Currency deleted successfully.');
    }

    // =========================================================================
    // 4. Country Remarks CRUD & Status Toggle
    // =========================================================================

    public function countryRemarks(): JsonResponse
    {
        $this->authorize('*admin');
        return $this->sendResponse(CountryRemark::orderBy('sort_order')->orderBy('id')->get(), 'Country remarks retrieved successfully.');
    }

    public function storeCountryRemark(Request $request): JsonResponse
    {
        $this->authorize('*admin');
        $validated = $request->validate([
            'country_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:50'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $remark = CountryRemark::create($validated);
        return $this->sendResponse($remark, 'Country remark created successfully.', 201);
    }

    public function updateCountryRemark(Request $request, CountryRemark $countryRemark): JsonResponse
    {
        $this->authorize('*admin');
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:50'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $countryRemark->update($validated);
        return $this->sendResponse($countryRemark->fresh(), 'Country remark updated successfully.');
    }

    public function destroyCountryRemark(CountryRemark $countryRemark): JsonResponse
    {
        $this->authorize('*admin');
        $countryRemark->delete();
        return $this->sendResponse(null, 'Country remark deleted successfully.');
    }

    public function toggleCountryRemarkStatus(CountryRemark $countryRemark): JsonResponse
    {
        $this->authorize('*admin');
        $countryRemark->update(['is_active' => !$countryRemark->is_active]);
        return $this->sendResponse($countryRemark->fresh(), 'Country remark status updated.');
    }

    // =========================================================================
    // 5. Student Payment Statuses CRUD & Status Toggle
    // =========================================================================

    public function studentPaymentStatuses(): JsonResponse
    {
        $this->authorize('*admin');
        return $this->sendResponse(StudentPaymentStatus::orderBy('sort_order')->orderBy('id')->get(), 'Student payment statuses retrieved successfully.');
    }

    public function storeStudentPaymentStatus(Request $request): JsonResponse
    {
        $this->authorize('*admin');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:50'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $status = StudentPaymentStatus::create($validated);
        return $this->sendResponse($status, 'Student payment status created successfully.', 201);
    }

    public function updateStudentPaymentStatus(Request $request, StudentPaymentStatus $studentPaymentStatus): JsonResponse
    {
        $this->authorize('*admin');
        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'color' => ['nullable', 'string', 'max:50'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $studentPaymentStatus->update($validated);
        return $this->sendResponse($studentPaymentStatus->fresh(), 'Student payment status updated successfully.');
    }

    public function destroyStudentPaymentStatus(StudentPaymentStatus $studentPaymentStatus): JsonResponse
    {
        $this->authorize('*admin');
        $studentPaymentStatus->delete();
        return $this->sendResponse(null, 'Student payment status deleted successfully.');
    }

    public function toggleStudentPaymentStatus(StudentPaymentStatus $studentPaymentStatus): JsonResponse
    {
        $this->authorize('*admin');
        $studentPaymentStatus->update(['is_active' => !$studentPaymentStatus->is_active]);
        return $this->sendResponse($studentPaymentStatus->fresh(), 'Student payment status updated.');
    }

    // =========================================================================
    // 6. Program Levels & Requirements
    // =========================================================================

    public function programLevels(): JsonResponse
    {
        $this->authorize('*admin');
        return $this->sendResponse(ProgramLevel::orderBy('sort_order')->orderBy('name')->get(), 'Program levels retrieved successfully.');
    }

    public function storeProgramLevel(Request $request): JsonResponse
    {
        $this->authorize('*admin');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:100', 'unique:program_levels,code'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $level = ProgramLevel::create($validated);
        return $this->sendResponse($level, 'Program level created successfully.', 201);
    }

    public function destroyProgramLevel(ProgramLevel $programLevel): JsonResponse
    {
        $this->authorize('*admin');
        $programLevel->delete();
        return $this->sendResponse(null, 'Program level deleted successfully.');
    }

    public function programRequirements(): JsonResponse
    {
        $this->authorize('*admin');
        return $this->sendResponse(ProgramRequirement::orderBy('sort_order')->orderBy('name')->get(), 'Program requirements retrieved successfully.');
    }

    public function storeProgramRequirement(Request $request): JsonResponse
    {
        $this->authorize('*admin');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:100', 'unique:program_requirements,code'],
            'sort_order' => ['nullable', 'integer'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $req = ProgramRequirement::create($validated);
        return $this->sendResponse($req, 'Program requirement created successfully.', 201);
    }

    public function destroyProgramRequirement(ProgramRequirement $programRequirement): JsonResponse
    {
        $this->authorize('*admin');
        $programRequirement->delete();
        return $this->sendResponse(null, 'Program requirement deleted successfully.');
    }

    // =========================================================================
    // 7. System Settings Read / Update
    // =========================================================================

    public function settings(): JsonResponse
    {
        $this->authorize('*admin');
        return $this->sendResponse(Setting::pluck('value', 'key'), 'System settings retrieved successfully.');
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $this->authorize('*admin');
        $validated = $request->validate([
            'settings' => ['required', 'array', 'min:1'],
        ]);

        foreach ($validated['settings'] as $key => $value) {
            Setting::updateOrCreate(['key' => (string) $key], ['value' => $value]);
        }

        return $this->sendResponse(Setting::pluck('value', 'key'), 'System settings updated successfully.');
    }

    // =========================================================================
    // 8. Audit Logs & User 2FA Reset
    // =========================================================================

    public function auditLogs(Request $request): JsonResponse
    {
        $this->authorize('*admin');

        if (!Schema::hasTable('audit_logs')) {
            return $this->sendResponse([], 'Audit logs retrieved successfully.');
        }

        $perPage = min(100, max(1, (int) $request->integer('per_page', 20)));
        $logs = DB::table('audit_logs')->orderByDesc('id')->paginate($perPage);

        return $this->sendPaginated($logs, 'Audit logs retrieved successfully.');
    }

    public function resetUserTwoFactor(User $user): JsonResponse
    {
        $this->authorize('*admin');

        $updates = [];
        foreach (['two_factor_secret', 'two_factor_recovery_codes', 'two_factor_confirmed_at'] as $col) {
            if (Schema::hasColumn('users', $col)) {
                $updates[$col] = null;
            }
        }

        if (!empty($updates)) {
            DB::table('users')->where('id', $user->id)->update($updates);
        }

        return $this->sendResponse(['user_id' => $user->id], 'User 2FA reset successfully.');
    }

    // =========================================================================
    // 8. Dynamic Application Status Settings (status, tracking, payment)
    // =========================================================================

    public function applicationSettings(Request $request): JsonResponse
    {
        $this->authorize('*admin|*editor|*application');

        $query = ApplicationSettingItem::with('country:id,name')->orderBy('type')->ordered();

        if ($type = $request->query('type')) {
            if (in_array($type, ['status', 'tracking', 'payment'], true)) {
                $query->where('type', $type);
            }
        }

        if ($request->filled('country_id')) {
            if ($request->query('country_id') === 'global') {
                $query->whereNull('country_id');
            } else {
                $query->forCountry((int) $request->query('country_id'));
            }
        }

        if ($request->has('is_active')) {
            $query->where('is_active', filter_var($request->query('is_active'), FILTER_VALIDATE_BOOLEAN));
        }

        return $this->sendResponse($query->get(), 'Application setting items retrieved successfully.');
    }

    public function storeApplicationSetting(Request $request): JsonResponse
    {
        $this->authorize('*admin|*editor|*application');

        $validated = $request->validate([
            'country_id' => ['nullable', 'exists:countries,id'],
            'type' => ['required', 'in:status,tracking,payment'],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:100'],
            'has_date' => ['nullable', 'boolean'],
            'has_note' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $code = $validated['code']
            ?? ($validated['type'] === 'status'
                ? Str::slug($validated['name'], '_')
                : Str::slug($validated['name'], '_') . '_' . Str::lower(Str::random(4)));

        $item = ApplicationSettingItem::create([
            'country_id' => $validated['country_id'] ?? null,
            'type' => $validated['type'],
            'name' => trim($validated['name']),
            'code' => $code,
            'has_date' => $validated['type'] === 'status' ? false : (bool) ($validated['has_date'] ?? false),
            'has_note' => $validated['type'] === 'status' ? false : (bool) ($validated['has_note'] ?? false),
            'sort_order' => (int) ($validated['sort_order'] ?? ((ApplicationSettingItem::where('type', $validated['type'])->max('sort_order') ?? 0) + 10)),
            'is_active' => array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : true,
        ]);

        return $this->sendResponse($item->load('country:id,name'), 'Application setting item created successfully.', 201);
    }

    public function updateApplicationSetting(Request $request, ApplicationSettingItem $item): JsonResponse
    {
        $this->authorize('*admin|*editor|*application');

        $validated = $request->validate([
            'country_id' => ['nullable', 'exists:countries,id'],
            'type' => ['sometimes', 'required', 'in:status,tracking,payment'],
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'has_date' => ['nullable', 'boolean'],
            'has_note' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $type = $item->is_system ? $item->type : ($validated['type'] ?? $item->type);

        $item->update([
            'country_id' => array_key_exists('country_id', $validated) ? ($validated['country_id'] ?: null) : $item->country_id,
            'type' => $type,
            'name' => isset($validated['name']) ? trim($validated['name']) : $item->name,
            'has_date' => $type === 'status' ? false : (array_key_exists('has_date', $validated) ? (bool) $validated['has_date'] : $item->has_date),
            'has_note' => $type === 'status' ? false : (array_key_exists('has_note', $validated) ? (bool) $validated['has_note'] : $item->has_note),
            'sort_order' => array_key_exists('sort_order', $validated) && $validated['sort_order'] !== null ? (int) $validated['sort_order'] : $item->sort_order,
            'is_active' => $item->is_system ? true : (array_key_exists('is_active', $validated) ? (bool) $validated['is_active'] : $item->is_active),
        ]);

        return $this->sendResponse($item->fresh()->load('country:id,name'), 'Application setting item updated successfully.');
    }

    public function toggleApplicationSettingStatus(ApplicationSettingItem $item): JsonResponse
    {
        $this->authorize('*admin|*editor|*application');

        if ($item->is_system && $item->is_active) {
            return $this->sendError('System status cannot be deactivated.', [], 422);
        }

        $item->update(['is_active' => !$item->is_active]);

        return $this->sendResponse($item->fresh()->load('country:id,name'), 'Application setting item status updated.');
    }

    public function destroyApplicationSetting(ApplicationSettingItem $item): JsonResponse
    {
        $this->authorize('*admin|*editor|*application');

        if ($item->is_system) {
            return $this->sendError('System status cannot be deleted.', [], 422);
        }

        if ($item->statuses()->exists()) {
            $item->update(['is_active' => false]);
            return $this->sendResponse(['deactivated' => true, 'item' => $item->fresh()], 'Item has existing application records, so it was deactivated instead of deleted.');
        }

        $item->delete();

        return $this->sendResponse(null, 'Application setting item deleted successfully.');
    }

    // =========================================================================
    // Mobile App Menu Access (Role-Based)
    // =========================================================================

    /**
     * Return active mobile menu items allowed for the authenticated user.
     */
    public function myMobileMenus(Request $request): JsonResponse
    {
        $items = MobileMenu::itemsForUser($request->user())
            ->map(fn (MobileMenu $menu) => [
                'id' => $menu->id,
                'key' => $menu->key,
                'label' => $menu->label,
                'sort_order' => $menu->sort_order,
            ])
            ->values();

        return $this->sendResponse($items, 'Mobile menus retrieved successfully.');
    }

    /**
     * Return all mobile menus with assignment status for a specific role.
     */
    public function roleMobileMenus(Role $role): JsonResponse
    {
        $this->authorize('*admin');

        $isAdminRole = in_array($role->slug, MobileMenu::ADMIN_ROLE_SLUGS, true);
        $assignedIds = DB::table('mobile_menu_role')
            ->where('role_id', $role->id)
            ->pluck('mobile_menu_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $menus = MobileMenu::ordered()->get()->map(fn (MobileMenu $menu) => [
            'id' => $menu->id,
            'key' => $menu->key,
            'label' => $menu->label,
            'sort_order' => $menu->sort_order,
            'is_active' => $menu->is_active,
            'allowed' => $isAdminRole || in_array((int) $menu->id, $assignedIds, true),
        ])->values();

        return $this->sendResponse([
            'role' => [
                'id' => $role->id,
                'name' => $role->name,
                'slug' => $role->slug,
                'always_all' => $isAdminRole,
            ],
            'menus' => $menus,
        ], 'Role mobile menus retrieved successfully.');
    }

    /**
     * Sync allowed mobile menus for a specific role.
     * Body: { "menu_keys": ["leads", "search_program", ...] } OR { "menu_ids": [1, 6, ...] }
     */
    public function updateRoleMobileMenus(Request $request, Role $role): JsonResponse
    {
        $this->authorize('*admin');

        if (in_array($role->slug, MobileMenu::ADMIN_ROLE_SLUGS, true)) {
            return $this->sendError('Admin and Super Admin roles always receive all active mobile menus.', [], 422);
        }

        $validated = $request->validate([
            'menu_keys' => ['nullable', 'array'],
            'menu_keys.*' => ['string', 'exists:mobile_menus,key'],
            'menu_ids' => ['nullable', 'array'],
            'menu_ids.*' => ['integer', 'exists:mobile_menus,id'],
        ]);

        if (array_key_exists('menu_keys', $validated)) {
            $menuIds = MobileMenu::whereIn('key', $validated['menu_keys'] ?? [])->pluck('id')->all();
        } else {
            $menuIds = $validated['menu_ids'] ?? [];
        }

        $role->belongsToMany(MobileMenu::class, 'mobile_menu_role', 'role_id', 'mobile_menu_id')
            ->sync($menuIds);

        return $this->roleMobileMenus($role);
    }
}
