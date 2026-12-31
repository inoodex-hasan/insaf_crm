<?php

namespace App\Models;

use HasinHayder\Tyro\Models\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class MobileMenu extends Model
{
    protected $fillable = [
        'key',
        'label',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public const ADMIN_ROLE_SLUGS = ['admin', 'administrator', 'super-admin', 'superadmin'];

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'mobile_menu_role', 'mobile_menu_id', 'role_id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Return active MobileMenu items allowed for the given user.
     */
    public static function itemsForUser($user): Collection
    {
        if (!$user || !Schema::hasTable('mobile_menus') || !Schema::hasTable('mobile_menu_role')) {
            return collect();
        }

        $roles = $user->roles ?? collect();
        $roleSlugs = $roles->pluck('slug')->filter();

        if ($roleSlugs->intersect(self::ADMIN_ROLE_SLUGS)->isNotEmpty()) {
            return self::active()->ordered()->get(['id', 'key', 'label', 'sort_order']);
        }

        $roleIds = $roles->pluck('id')->filter()->all();
        if (empty($roleIds)) {
            return collect();
        }

        return self::active()
            ->whereHas('roles', fn (Builder $q) => $q->whereIn('roles.id', $roleIds))
            ->ordered()
            ->get(['id', 'key', 'label', 'sort_order']);
    }

    /**
     * Return ordered menu key strings allowed for the given user.
     */
    public static function keysForUser($user): array
    {
        return self::itemsForUser($user)->pluck('key')->values()->all();
    }
}
