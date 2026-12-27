<?php

namespace App\Http\Controllers\Api\v1;

use App\Http\Controllers\Api\BaseApiController;
use App\Models\User;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;

class UserApiController extends BaseApiController
{
    /**
     * List all users with filtering (no pagination).
     */
    public function index(Request $request): JsonResponse
    {
        $query = User::with(['roles:id,name,slug,is_active'])->latest('id');

        // Search by name, email, or username
        if ($search = trim((string) $request->get('search'))) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%")
                  ->orWhere('username', 'like', "%{$search}%");
            });
        }

        // Filter by role slug or role ID
        if ($role = $request->get('role')) {
            $query->whereHas('roles', function ($q) use ($role) {
                if (is_numeric($role)) {
                    $q->where('roles.id', (int) $role);
                } else {
                    $q->where('roles.slug', $role)->orWhere('roles.name', $role);
                }
            });
        }

        // Filter by status (active vs suspended)
        if ($status = $request->get('status')) {
            if ($status === 'active') {
                $query->whereNull('suspended_at');
            } elseif ($status === 'suspended') {
                $query->whereNotNull('suspended_at');
            }
        }

        // Filter by designation (senior / junior)
        if ($designation = $request->get('designation')) {
            $query->where('designation', $designation);
        }

        $users = $query->get()->map(function ($u) {
            $u->is_active = is_null($u->suspended_at);
            return $u;
        });

        $total = $users->count();

        return $this->sendResponse($users, 'Users retrieved successfully.', 200, [
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => $total,
            'total' => $total,
            'from' => $total > 0 ? 1 : null,
            'to' => $total > 0 ? $total : null,
        ]);
    }

    /**
     * List all system roles available for assignment.
     */
    public function roles(): JsonResponse
    {
        $roles = Role::where('is_active', true)->orderBy('name')->get(['id', 'name', 'slug', 'is_active']);

        return $this->sendResponse($roles, 'Roles retrieved successfully.');
    }

    /**
     * Create a new user.
     */
    public function store(Request $request): JsonResponse
    {
        // Only Admin or Super Admin can create users
        if (!$this->isCallerAdmin($request)) {
            return $this->sendError('Unauthorized. Only administrators can create users.', [], 403);
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'username' => ['required', 'string', 'max:255', 'unique:users,username'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
            'designation' => ['nullable', 'string', 'in:senior,junior'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['exists:roles,id'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $validated = $validator->validated();

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'username' => $validated['username'],
            'password' => Hash::make($validated['password']),
            'plain_password' => $validated['password'],
            'designation' => $validated['designation'] ?? null,
        ]);

        if (!empty($validated['roles'])) {
            $user->roles()->sync($validated['roles']);
        }

        $user->load(['roles:id,name,slug,is_active']);
        $user->is_active = true;

        return $this->sendResponse($user, 'User created successfully.', 201);
    }

    /**
     * Show details of a specific user.
     */
    public function show(User $user): JsonResponse
    {
        $user->load(['roles:id,name,slug,is_active']);
        $user->is_active = is_null($user->suspended_at);

        return $this->sendResponse($user, 'User details retrieved successfully.');
    }

    /**
     * Update an existing user.
     */
    public function update(Request $request, User $user): JsonResponse
    {
        // Only Admin or Super Admin can update users
        if (!$this->isCallerAdmin($request)) {
            return $this->sendError('Unauthorized. Only administrators can update users.', [], 403);
        }

        // Prevent non-superadmin from modifying a super-admin account
        if ($user->isSuperAdmin() && !$request->user()->isSuperAdmin()) {
            return $this->sendError('Forbidden. Super Admin accounts can only be modified by Super Admins.', [], 403);
        }

        $validator = Validator::make($request->all(), [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255', 'unique:users,email,' . $user->id],
            'username' => ['sometimes', 'required', 'string', 'max:255', 'unique:users,username,' . $user->id],
            'password' => ['nullable', 'string', 'min:6', 'confirmed'],
            'designation' => ['nullable', 'string', 'in:senior,junior'],
            'roles' => ['sometimes', 'array', 'min:1'],
            'roles.*' => ['exists:roles,id'],
        ]);

        if ($validator->fails()) {
            return $this->sendError('Validation failed.', $validator->errors()->toArray(), 422);
        }

        $validated = $validator->validated();

        if (isset($validated['name'])) {
            $user->name = $validated['name'];
        }
        if (isset($validated['email'])) {
            $user->email = $validated['email'];
        }
        if (isset($validated['username'])) {
            $user->username = $validated['username'];
        }
        if (array_key_exists('designation', $validated)) {
            $user->designation = $validated['designation'];
        }

        if (!empty($validated['password'])) {
            $user->password = Hash::make($validated['password']);
            $user->plain_password = $validated['password'];
        }

        $user->save();

        if (isset($validated['roles'])) {
            $user->roles()->sync($validated['roles']);
        }

        $user->load(['roles:id,name,slug,is_active']);
        $user->is_active = is_null($user->suspended_at);

        return $this->sendResponse($user, 'User updated successfully.');
    }

    /**
     * Delete a user.
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        // Only Admin or Super Admin can delete users
        if (!$this->isCallerAdmin($request)) {
            return $this->sendError('Unauthorized. Only administrators can delete users.', [], 403);
        }

        // Prevent self-deletion
        if ($request->user()->id === $user->id) {
            return $this->sendError('You cannot delete your own account.', [], 400);
        }

        // Prevent deleting super admin
        if ($user->isSuperAdmin()) {
            return $this->sendError('Super Admin accounts cannot be deleted.', [], 403);
        }

        // Check if user is in protected list
        $protectedUsers = config('tyro-dashboard.protected.users', [1]);
        if (in_array($user->id, $protectedUsers)) {
            return $this->sendError('This user is protected and cannot be deleted.', [], 403);
        }

        $user->delete();

        return $this->sendResponse(null, 'User deleted successfully.');
    }

    /**
     * Toggle active/suspended status of a user.
     */
    public function toggleStatus(Request $request, User $user): JsonResponse
    {
        if (!$this->isCallerAdmin($request)) {
            return $this->sendError('Unauthorized. Only administrators can change user status.', [], 403);
        }

        // Prevent self-suspension
        if ($request->user()->id === $user->id) {
            return $this->sendError('You cannot suspend your own account.', [], 400);
        }

        if ($user->isSuperAdmin()) {
            return $this->sendError('Super Admin accounts cannot be suspended.', [], 403);
        }

        if ($user->suspended_at) {
            $user->unsuspend();
            $message = 'User activated successfully.';
        } else {
            $reason = $request->input('reason', 'Suspended via API');
            $user->suspend($reason);
            $message = 'User suspended successfully.';
        }

        $user->refresh()->load(['roles:id,name,slug,is_active']);
        $user->is_active = is_null($user->suspended_at);

        return $this->sendResponse($user, $message);
    }

    /**
     * Suspend a user.
     */
    public function suspend(Request $request, User $user): JsonResponse
    {
        if (!$this->isCallerAdmin($request)) {
            return $this->sendError('Unauthorized. Only administrators can suspend users.', [], 403);
        }

        if ($request->user()->id === $user->id) {
            return $this->sendError('You cannot suspend your own account.', [], 400);
        }

        if ($user->isSuperAdmin()) {
            return $this->sendError('Super Admin accounts cannot be suspended.', [], 403);
        }

        $reason = $request->input('reason', 'Suspended via API');
        $user->suspend($reason);

        $user->refresh()->load(['roles:id,name,slug,is_active']);
        $user->is_active = false;

        return $this->sendResponse($user, 'User suspended successfully.');
    }

    /**
     * Unsuspend / Activate a user.
     */
    public function unsuspend(Request $request, User $user): JsonResponse
    {
        if (!$this->isCallerAdmin($request)) {
            return $this->sendError('Unauthorized. Only administrators can unsuspend users.', [], 403);
        }

        $user->unsuspend();

        $user->refresh()->load(['roles:id,name,slug,is_active']);
        $user->is_active = true;

        return $this->sendResponse($user, 'User activated successfully.');
    }

    /**
     * Check if caller is Admin or Super Admin.
     */
    protected function isCallerAdmin(Request $request): bool
    {
        $user = $request->user();
        if (!$user) {
            return false;
        }

        return $user->isAdminOrSuperAdmin() 
            || $user->hasRole('admin') 
            || $user->hasRole('super-admin') 
            || $user->hasRole('superadmin');
    }
}
