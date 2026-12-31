<?php

namespace Database\Seeders;

use App\Models\MobileMenu;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Database\Seeder;

class MobileMenuSeeder extends Seeder
{
    public function run(): void
    {
        $menus = [
            ['key' => 'leads', 'label' => 'Leads', 'sort_order' => 1],
            ['key' => 'editor', 'label' => 'Editor', 'sort_order' => 2],
            ['key' => 'digital_marketing', 'label' => 'Digital Mkt', 'sort_order' => 3],
            ['key' => 'documents', 'label' => 'Documents', 'sort_order' => 4],
            ['key' => 'search_student', 'label' => 'Search Student', 'sort_order' => 5],
            ['key' => 'search_program', 'label' => 'Search Program', 'sort_order' => 6],
            ['key' => 'attendance', 'label' => 'Attendance', 'sort_order' => 7],
            ['key' => 'consulting', 'label' => 'Consulting', 'sort_order' => 8],
            ['key' => 'application', 'label' => 'Application', 'sort_order' => 9],
            ['key' => 'invoice', 'label' => 'Invoice', 'sort_order' => 10],
            ['key' => 'vfs_checklist', 'label' => 'VFS Checklist', 'sort_order' => 11],
            ['key' => 'accounting', 'label' => 'Accounting', 'sort_order' => 12],
            ['key' => 'payments', 'label' => 'Payments', 'sort_order' => 13],
            ['key' => 'commissions', 'label' => 'Commissions', 'sort_order' => 14],
            ['key' => 'settings', 'label' => 'Setting', 'sort_order' => 15],
        ];

        $menuIdsByKey = [];
        foreach ($menus as $data) {
            $menu = MobileMenu::updateOrCreate(
                ['key' => $data['key']],
                [
                    'label' => $data['label'],
                    'sort_order' => $data['sort_order'],
                    'is_active' => true,
                ]
            );
            $menuIdsByKey[$menu->key] = $menu->id;
        }

        $allMenuIds = array_values($menuIdsByKey);

        $roleDefaults = [
            'admin' => array_keys($menuIdsByKey),
            'super-admin' => array_keys($menuIdsByKey),
            'consultant' => ['leads', 'documents', 'search_student', 'search_program', 'attendance', 'consulting', 'application', 'vfs_checklist'],
            'marketing' => ['leads', 'documents', 'search_student', 'search_program', 'attendance', 'consulting', 'application', 'vfs_checklist'],
            'application' => ['leads', 'documents', 'search_student', 'search_program', 'attendance', 'consulting', 'application', 'vfs_checklist'],
            'digital-marketing' => ['digital_marketing', 'attendance', 'search_program'],
            'editor' => ['editor', 'documents', 'attendance', 'search_program'],
            'accountant' => ['accounting', 'invoice', 'payments', 'commissions', 'attendance'],
            'user' => ['attendance', 'search_program'],
        ];

        foreach ($roleDefaults as $slug => $keys) {
            $role = Role::where('slug', $slug)->first();
            if (!$role) {
                continue;
            }

            $ids = in_array($slug, ['admin', 'super-admin'], true)
                ? $allMenuIds
                : array_values(array_filter(array_map(fn ($k) => $menuIdsByKey[$k] ?? null, $keys)));

            $role->belongsToMany(MobileMenu::class, 'mobile_menu_role', 'role_id', 'mobile_menu_id')->sync($ids);
        }
    }
}
