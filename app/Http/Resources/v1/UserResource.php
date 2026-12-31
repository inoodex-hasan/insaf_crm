<?php

namespace App\Http\Resources\v1;

use App\Models\MobileMenu;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $roles = $this->roles;
        $roles->loadMissing('privileges');
        $roleSlugs = $roles->pluck('slug')->filter()->values();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'username' => $this->username,
            'designation' => $this->designation,
            'roles' => $roles->pluck('name')->values()->all(),
            'role_slugs' => $roleSlugs->all(),
            'privileges' => $roles
                ->flatMap(fn ($role) => $role->privileges->pluck('slug'))
                ->filter()
                ->unique()
                ->values()
                ->all(),
            'is_admin' => $roleSlugs->intersect(['admin', 'administrator', 'super-admin', 'superadmin'])->isNotEmpty(),
            'is_active' => is_null($this->suspended_at),
            'mobile_menus' => MobileMenu::keysForUser($this->resource),
            'profile_photo_url' => $this->profile_photo_path
                ? Storage::disk('public')->url($this->profile_photo_path)
                : null,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
