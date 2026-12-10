<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiRouteRegistrationTest extends TestCase
{
    public function test_api_routes_do_not_contain_a_duplicate_users_prefix(): void
    {
        $apiRoutes = file_get_contents(base_path('routes/api.php'));

        $this->assertIsString($apiRoutes);
        $this->assertSame(
            1,
            substr_count($apiRoutes, "Route::prefix('users')")
        );
    }

    public function test_api_v1_user_routes_are_registered_with_expected_actions(): void
    {
        $expectedRoutes = [
            'GET|HEAD|api/v1/users' => 'App\Http\Controllers\Api\v1\UserApiController@index',
            'POST|api/v1/users' => 'App\Http\Controllers\Api\v1\UserApiController@store',
            'GET|HEAD|api/v1/users/roles' => 'App\Http\Controllers\Api\v1\UserApiController@roles',
            'GET|HEAD|api/v1/users/{user}' => 'App\Http\Controllers\Api\v1\UserApiController@show',
            'PUT|api/v1/users/{user}' => 'App\Http\Controllers\Api\v1\UserApiController@update',
            'DELETE|api/v1/users/{user}' => 'App\Http\Controllers\Api\v1\UserApiController@destroy',
            'POST|api/v1/users/{user}/toggle-status' => 'App\Http\Controllers\Api\v1\UserApiController@toggleStatus',
            'POST|api/v1/users/{user}/suspend' => 'App\Http\Controllers\Api\v1\UserApiController@suspend',
            'POST|api/v1/users/{user}/unsuspend' => 'App\Http\Controllers\Api\v1\UserApiController@unsuspend',
        ];

        $registeredRoutes = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();

            if (!str_starts_with($uri, 'api/v1/users')) {
                continue;
            }

            foreach ($route->methods() as $method) {
                if ($method === 'HEAD') {
                    continue;
                }

                $registeredRoutes[$method . '|' . $uri] = $route->getActionName();
            }
        }

        $normalizedRoutes = [];

        foreach ($registeredRoutes as $key => $action) {
            [$method, $uri] = explode('|', $key, 2);
            $normalizedRoutes[$method . '|' . $uri] = $action;
        }

        foreach ($expectedRoutes as $key => $action) {
            if (str_starts_with($key, 'GET|HEAD|')) {
                $normalizedKey = str_replace('GET|HEAD|', 'GET|', $key);
                $this->assertArrayHasKey($normalizedKey, $normalizedRoutes);
                $this->assertSame($action, $normalizedRoutes[$normalizedKey]);
                continue;
            }

            $this->assertArrayHasKey($key, $normalizedRoutes);
            $this->assertSame($action, $normalizedRoutes[$key]);
        }
    }

    public function test_profile_photo_routes_are_registered_with_expected_actions(): void
    {
        $expectedRoutes = [
            'POST|api/v1/auth/profile/photo' => 'App\Http\Controllers\Api\v1\AuthController@uploadProfilePhoto',
            'DELETE|api/v1/auth/profile/photo' => 'App\Http\Controllers\Api\v1\AuthController@deleteProfilePhoto',
        ];

        foreach (Route::getRoutes() as $route) {
            foreach ($route->methods() as $method) {
                $key = $method . '|' . $route->uri();

                if (isset($expectedRoutes[$key])) {
                    $this->assertSame($expectedRoutes[$key], $route->getActionName());
                    unset($expectedRoutes[$key]);
                }
            }
        }

        $this->assertSame([], $expectedRoutes);
    }

    public function test_student_activity_and_notification_routes_are_registered(): void
    {
        $expectedRoutes = [
            'POST|api/v1/students/{student}/activities' => 'App\Http\Controllers\Api\v1\StudentApiController@storeActivity',
            'DELETE|api/v1/students/{student}/activities/{activity}' => 'App\Http\Controllers\Api\v1\StudentApiController@destroyActivity',
            'GET|HEAD|api/v1/notifications' => 'App\Http\Controllers\Api\v1\NotificationApiController@index',
            'GET|HEAD|api/v1/notifications/unread-count' => 'App\Http\Controllers\Api\v1\NotificationApiController@unreadCount',
            'POST|api/v1/notifications/read-all' => 'App\Http\Controllers\Api\v1\NotificationApiController@markAllAsRead',
            'POST|api/v1/notifications/{id}/read' => 'App\Http\Controllers\Api\v1\NotificationApiController@markAsRead',
        ];

        foreach (Route::getRoutes() as $route) {
            foreach ($route->methods() as $method) {
                if ($method === 'HEAD') {
                    continue;
                }

                $key = $method . '|' . $route->uri();
                if (isset($expectedRoutes[$key])) {
                    $this->assertSame($expectedRoutes[$key], $route->getActionName());
                    unset($expectedRoutes[$key]);
                    continue;
                }

                $getKey = 'GET|HEAD|' . $route->uri();
                if (isset($expectedRoutes[$getKey]) && $method === 'GET') {
                    $this->assertSame($expectedRoutes[$getKey], $route->getActionName());
                    unset($expectedRoutes[$getKey]);
                }
            }
        }

        $this->assertSame([], $expectedRoutes);
    }
}
