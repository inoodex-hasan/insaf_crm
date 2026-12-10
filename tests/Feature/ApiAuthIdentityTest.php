<?php

namespace Tests\Feature;

use App\Http\Resources\v1\UserResource;
use App\Models\User;
use HasinHayder\Tyro\Models\Privilege;
use HasinHayder\Tyro\Models\Role;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

class ApiAuthIdentityTest extends TestCase
{
    public function test_login_me_and_profile_update_return_identity_metadata(): void
    {
        $this->createAuthSchema();

        $roleId = \Illuminate\Support\Facades\DB::table('roles')->insertGetId([
            'name' => 'Application',
            'slug' => 'application',
            'is_active' => true,
        ]);
        $privilegeId = \Illuminate\Support\Facades\DB::table('privileges')->insertGetId([
            'name' => 'Application',
            'slug' => '*application',
        ]);
        \Illuminate\Support\Facades\DB::table('privilege_role')->insert([
            'role_id' => $roleId,
            'privilege_id' => $privilegeId,
        ]);
        $userId = \Illuminate\Support\Facades\DB::table('users')->insertGetId([
            'name' => 'API User',
            'email' => 'api-user@example.com',
            'username' => 'api-user',
            'password' => Hash::make('password'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        \Illuminate\Support\Facades\DB::table('user_roles')->insert([
            'user_id' => $userId,
            'role_id' => $roleId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $loginResponse = $this->postJson('/api/v1/auth/login', [
            'email' => 'api-user@example.com',
            'password' => 'password',
        ])->assertOk()
            ->assertJsonPath('data.user.role_slugs', ['application'])
            ->assertJsonPath('data.user.privileges', ['*application'])
            ->assertJsonPath('data.user.is_admin', false)
            ->assertJsonPath('data.user.is_active', true);

        $token = $loginResponse->json('data.token');

        $this->withToken($token)->getJson('/api/v1/auth/me')
            ->assertOk()
            ->assertJsonPath('data.role_slugs', ['application'])
            ->assertJsonPath('data.privileges', ['*application']);

        $this->withToken($token)->putJson('/api/v1/auth/profile', [
            'name' => 'Updated API User',
            'email' => 'api-user@example.com',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Updated API User')
            ->assertJsonPath('data.role_slugs', ['application']);
    }

    public function test_user_resource_returns_role_privilege_and_account_metadata(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('profile-photos/avatar.jpg', 'photo');

        $privilege = new Privilege(['name' => 'Accounting', 'slug' => '*accountant']);
        $role = new Role(['name' => 'Administrator', 'slug' => 'admin']);
        $role->setRelation('privileges', new EloquentCollection([$privilege]));

        $user = $this->makeUser();
        $user->setAttribute('profile_photo_path', 'profile-photos/avatar.jpg');
        $user->setRelation('roles', new EloquentCollection([$role]));

        $data = (new UserResource($user))->resolve(new Request());

        $this->assertSame(['Administrator'], $data['roles']);
        $this->assertSame(['admin'], $data['role_slugs']);
        $this->assertSame(['*accountant'], $data['privileges']);
        $this->assertTrue($data['is_admin']);
        $this->assertTrue($data['is_active']);
        $this->assertStringEndsWith('/storage/profile-photos/avatar.jpg', $data['profile_photo_url']);

        $user->setAttribute('suspended_at', now());

        $this->assertFalse((new UserResource($user))->resolve(new Request())['is_active']);
    }

    public function test_profile_photo_upload_stores_file_and_returns_public_url(): void
    {
        $this->createAuthSchema();
        Storage::fake('public');
        $userId = \Illuminate\Support\Facades\DB::table('users')->insertGetId([
            'name' => 'Photo User',
            'email' => 'photo-user@example.com',
            'password' => Hash::make('password'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::findOrFail($userId);
        $response = $this->actingAs($user, 'sanctum')->post(
            '/api/v1/auth/profile/photo',
            ['photo' => UploadedFile::fake()->image('avatar.jpg')],
            ['Accept' => 'application/json']
        );
        $user->refresh();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNotNull($user->profile_photo_path);
        Storage::disk('public')->assertExists($user->profile_photo_path);
        $this->assertStringEndsWith(
            '/storage/' . $user->profile_photo_path,
            $response->json('data.profile_photo_url')
        );
    }

    public function test_profile_photo_delete_removes_file_and_clears_user_path(): void
    {
        $this->createAuthSchema();
        Storage::fake('public');
        Storage::disk('public')->put('profile-photos/avatar.jpg', 'photo');

        $userId = \Illuminate\Support\Facades\DB::table('users')->insertGetId([
            'name' => 'Photo User',
            'email' => 'photo-user@example.com',
            'password' => Hash::make('password'),
            'profile_photo_path' => 'profile-photos/avatar.jpg',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user = User::findOrFail($userId);
        $response = $this->actingAs($user, 'sanctum')
            ->deleteJson('/api/v1/auth/profile/photo');
        $user->refresh();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertNull($user->profile_photo_path);
        Storage::disk('public')->assertMissing('profile-photos/avatar.jpg');
        $this->assertNull($response->json('data.profile_photo_url'));
    }

    private function makeUser(): User
    {
        $user = new class extends User {
            public function save(array $options = []): bool
            {
                return true;
            }
        };

        $user->setRelation('roles', new EloquentCollection());

        return $user;
    }

    private function createAuthSchema(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('username')->nullable()->unique();
            $table->string('password');
            $table->string('designation')->nullable();
            $table->string('profile_photo_path')->nullable();
            $table->timestamp('suspended_at')->nullable();
            $table->string('suspension_reason')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('privileges', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->timestamps();
        });

        Schema::create('user_roles', function (Blueprint $table) {
            $table->foreignId('user_id');
            $table->foreignId('role_id');
            $table->timestamps();
        });

        Schema::create('privilege_role', function (Blueprint $table) {
            $table->foreignId('role_id');
            $table->foreignId('privilege_id');
            $table->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });
    }
}
