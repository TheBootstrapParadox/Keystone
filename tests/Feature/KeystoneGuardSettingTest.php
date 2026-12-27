<?php

namespace Tests\Feature;

use App\Models\User;
use BSPDX\Keystone\Models\KeystonePermission;
use BSPDX\Keystone\Models\KeystoneRole;
use BSPDX\Keystone\Services\Contracts\PermissionServiceInterface;
use BSPDX\Keystone\Services\Contracts\RoleServiceInterface;
use BSPDX\Keystone\Services\PermissionRegistrar;
use BSPDX\Keystone\Support\DefaultGuard;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * keystone.guard sets the guard used wherever none is named, ahead of
 * auth.defaults.guard. Roles and permissions live on `web` here while the
 * application's default guard is `api`, as in an app that upgraded to rc.1.
 */
class KeystoneGuardSettingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'auth.guards.api' => ['driver' => 'session', 'provider' => 'users'],
            'auth.defaults.guard' => 'api',
            'keystone.guard' => 'web',
        ]);
    }

    #[Test]
    public function creation_without_a_guard_uses_the_setting()
    {
        KeystonePermission::create(['name' => 'via-model']);
        app(PermissionServiceInterface::class)->create('via-service');
        $this->artisan('keystone:make-permission', ['name' => 'via-command'])->assertSuccessful();
        $role = app(RoleServiceInterface::class)->create('editor');

        foreach (['via-model', 'via-service', 'via-command'] as $name) {
            $this->assertSame('web', KeystonePermission::where('name', $name)->value('guard_name'));
        }
        $this->assertSame('web', $role->guard_name);
    }

    #[Test]
    public function checks_and_name_resolution_match_rows_on_the_setting()
    {
        KeystonePermission::create(['name' => 'export']);
        KeystoneRole::create(['name' => 'editor']);
        $user = User::factory()->create();

        $user->assignRole('editor')->givePermissionTo('export');

        $this->assertTrue($user->hasRole('editor'));
        $this->assertTrue($user->hasPermissionTo('export'));
        $this->assertTrue($user->hasDirectPermission('export'));
        $this->assertTrue(app(PermissionRegistrar::class)->permissionExists('export'));
    }

    #[Test]
    public function the_super_admin_check_and_the_gate_use_the_setting()
    {
        $admin = User::factory()->create();
        $admin->assignRole(KeystoneRole::create(['name' => 'super-admin']));

        $holder = User::factory()->create();
        KeystonePermission::create(['name' => 'export']);
        $holder->givePermissionTo('export');

        $this->assertTrue($admin->fresh()->isSuperAdmin());
        $this->assertTrue(Gate::forUser($holder)->allows('export'));
    }

    #[Test]
    public function the_management_api_creates_on_the_setting_unless_a_guard_is_given()
    {
        $caller = User::factory()->create();
        $caller->assignRole(KeystoneRole::create(['name' => 'super-admin']));
        Route::middleware(['web'])->group(base_path('routes/api.php'));
        Route::getRoutes()->refreshNameLookups();

        $this->actingAs($caller)->postJson('/api/roles', ['name' => 'moderator'])->assertCreated();
        $this->actingAs($caller)->postJson('/api/roles', ['name' => 'reader', 'guard_name' => 'api'])->assertCreated();

        $this->assertSame('web', KeystoneRole::where('name', 'moderator')->value('guard_name'));
        $this->assertSame('api', KeystoneRole::where('name', 'reader')->value('guard_name'));
    }

    #[Test]
    public function an_explicit_guard_beats_the_setting()
    {
        $this->assertSame('api', DefaultGuard::resolve('api'));

        KeystonePermission::create(['name' => 'export']);
        $user = User::factory()->create()->givePermissionTo('export');

        $this->assertFalse($user->hasPermissionTo('export', 'api'));
    }

    #[Test]
    public function null_and_empty_fall_back_to_the_auth_default()
    {
        foreach ([null, ''] as $unset) {
            config(['keystone.guard' => $unset]);

            $this->assertSame('api', DefaultGuard::resolve());
        }
    }

    #[Test]
    public function a_guard_the_app_does_not_configure_is_accepted()
    {
        config(['keystone.guard' => 'legacy']);

        $permission = KeystonePermission::create(['name' => 'export']);
        $user = User::factory()->create()->givePermissionTo($permission);

        $this->assertSame('legacy', $permission->guard_name);
        $this->assertTrue($user->hasPermissionTo('export'));
    }

    #[Test]
    public function a_change_at_runtime_takes_effect_on_the_next_call()
    {
        $this->assertSame('web', DefaultGuard::resolve());

        config(['keystone.guard' => 'api']);

        $this->assertSame('api', DefaultGuard::resolve());
    }

    #[Test]
    public function the_shipped_default_is_null()
    {
        $shipped = require base_path('config/keystone.php');

        $this->assertArrayHasKey('guard', $shipped);
        $this->assertNull($shipped['guard']);
    }
}
