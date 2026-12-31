<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MobileMenu;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MobileMenuController extends Controller
{
    public function index()
    {
        $menus = MobileMenu::ordered()->get();
        $roles = Role::orderBy('name')->get();

        $assigned = DB::table('mobile_menu_role')
            ->get()
            ->groupBy('role_id')
            ->map(fn ($rows) => $rows->pluck('mobile_menu_id')->map(fn ($id) => (int) $id)->all())
            ->toArray();

        $adminRoleSlugs = MobileMenu::ADMIN_ROLE_SLUGS;

        return view('admin.mobile-menus.index', compact('menus', 'roles', 'assigned', 'adminRoleSlugs'));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'permissions' => 'nullable|array',
            'permissions.*' => 'nullable|array',
            'permissions.*.*' => 'integer|exists:mobile_menus,id',
        ]);

        $roles = Role::all();
        $permissions = $validated['permissions'] ?? [];

        foreach ($roles as $role) {
            if (in_array($role->slug, MobileMenu::ADMIN_ROLE_SLUGS, true)) {
                continue;
            }

            $menuIds = array_values(array_unique(array_map('intval', $permissions[$role->id] ?? [])));
            $role->belongsToMany(MobileMenu::class, 'mobile_menu_role', 'role_id', 'mobile_menu_id')->sync($menuIds);
        }

        return redirect()
            ->route('admin.mobile-menus.index')
            ->with('success', 'Mobile menu permissions updated successfully.');
    }
}
