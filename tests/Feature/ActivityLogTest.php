<?php

namespace Tests\Feature;

use App\Enums\UserPermission;
use App\Enums\UserRole;
use App\Livewire\Admin\ActivityLogs;
use App\Models\User;
use App\Services\ActivityLog\ActivityLogContract;
use App\Services\Auth\AuthContract;
use App\Services\Profile\ProfileContract;
use App\Services\RolePermission\RolePermissionContract;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
    }

    public function test_guest_is_redirected_from_activity_logs_page(): void
    {
        $this->get(route('admin.activity-logs.index'))
            ->assertRedirect(route('admin.login'));
    }

    public function test_users_without_activity_logs_view_permission_get_forbidden(): void
    {
        $admin = User::factory()->admin()->create();
        $creator = User::factory()->creator()->create();

        $this->actingAs($admin)
            ->get(route('admin.activity-logs.index'))
            ->assertForbidden();

        $this->actingAs($creator)
            ->get(route('admin.activity-logs.index'))
            ->assertForbidden();

        $this->actingAs($admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee(route('admin.activity-logs.index'));
    }

    public function test_super_admin_and_users_with_direct_permission_can_access_activity_logs_page(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $adminWithPermission = User::factory()->admin()->create();
        $adminWithPermission->givePermissionTo(UserPermission::ViewActivityLogs->value);

        $this->actingAs($superAdmin)
            ->get(route('admin.activity-logs.index'))
            ->assertOk()
            ->assertSee('Log Aktivitas')
            ->assertSee(route('admin.activity-logs.index'));

        $this->actingAs($adminWithPermission)
            ->get(route('admin.activity-logs.index'))
            ->assertOk()
            ->assertSee('Log Aktivitas');
    }

    public function test_auth_flows_record_activity_logs_without_leaking_passwords(): void
    {
        $user = User::factory()->admin()->create([
            'email' => 'audit-admin@example.com',
            'password' => Hash::make('SecretPass123'),
        ]);

        $authService = app(AuthContract::class);

        $this->assertFalse($authService->login([
            'email' => 'audit-admin@example.com',
            'password' => 'WrongPassword123',
        ]));

        $this->assertTrue($authService->login([
            'email' => 'audit-admin@example.com',
            'password' => 'SecretPass123',
        ]));

        $this->assertTrue($authService->logout());

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'auth',
            'event' => 'login_failed',
            'causer_id' => $user->id,
        ]);

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'auth',
            'event' => 'login',
            'causer_id' => $user->id,
        ]);

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'auth',
            'event' => 'logout',
            'causer_id' => $user->id,
        ]);

        $allPayloads = Activity::query()->get()->map(fn (Activity $activity): string => json_encode([
            'properties' => $activity->properties?->toArray(),
            'changes' => $activity->attribute_changes?->toArray(),
            'description' => $activity->description,
        ]) ?: '')->implode(' ');

        $this->assertStringNotContainsString('WrongPassword123', $allPayloads);
        $this->assertStringNotContainsString('SecretPass123', $allPayloads);
    }

    public function test_profile_and_role_permission_mutations_record_diffs_safely(): void
    {
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Root User']);
        $target = User::factory()->creator()->create(['name' => 'Target Creator']);

        $this->actingAs($superAdmin);

        $profileService = app(ProfileContract::class);
        $profileService->updateProfile($superAdmin, [
            'name' => 'Root Updated',
            'email' => $superAdmin->email,
        ]);
        $profileService->updatePassword($superAdmin, 'NewSecurePass123');

        $roleService = app(RolePermissionContract::class);
        $role = $roleService->createRole('reviewer');
        $roleService->syncRolePermissions($role, [UserPermission::ViewArticles->value]);
        $roleService->updateUserAccess($superAdmin, $target, UserRole::Admin->value, [UserPermission::ViewActivityLogs->value]);
        $roleService->deleteRole($role);

        $profileUpdate = Activity::query()
            ->where('log_name', 'users')
            ->where('event', 'updated')
            ->where('subject_id', $superAdmin->id)
            ->firstOrFail();

        $this->assertSame("Updated user 'Root Updated'.", $profileUpdate->description);
        $this->assertSame('Root User', $profileUpdate->attribute_changes->get('old')['name']);
        $this->assertSame('Root Updated', $profileUpdate->attribute_changes->get('attributes')['name']);

        $passwordUpdate = Activity::query()
            ->where('log_name', 'profile')
            ->where('event', 'password_updated')
            ->firstOrFail();

        $this->assertTrue($passwordUpdate->attribute_changes->isEmpty());

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'roles',
            'event' => 'created',
            'causer_id' => $superAdmin->id,
        ]);

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'roles',
            'event' => 'permissions_synced',
            'causer_id' => $superAdmin->id,
        ]);

        $this->assertDatabaseHas('activity_log', [
            'log_name' => 'roles',
            'event' => 'deleted',
            'causer_id' => $superAdmin->id,
        ]);

        $accessUpdate = Activity::query()
            ->where('log_name', 'users')
            ->where('event', 'access_updated')
            ->firstOrFail();

        $this->assertSame(UserRole::Creator->value, $accessUpdate->attribute_changes->get('old')['role']);
        $this->assertSame(UserRole::Admin->value, $accessUpdate->attribute_changes->get('attributes')['role']);
        $this->assertSame(
            [UserPermission::ViewActivityLogs->value],
            $accessUpdate->attribute_changes->get('attributes')['direct_permissions'],
        );
    }

    public function test_global_before_logging_hook_redacts_sensitive_keys_even_on_direct_spatie_calls(): void
    {
        $user = User::factory()->superAdmin()->create();

        $activity = activity('auth')
            ->event('updated')
            ->performedOn($user)
            ->causedBy($user)
            ->withProperties([
                'email' => $user->email,
                'password' => 'should-be-removed',
                'nested' => [
                    'token' => 'secret-token',
                    'safe' => 'keep-me',
                ],
            ])
            ->withChanges([
                'old' => ['password' => 'old-hash', 'name' => 'Old'],
                'attributes' => ['password' => 'new-hash', 'name' => 'New'],
            ])
            ->log('Testing sensitive redaction');

        $this->assertNotNull($activity);
        $this->assertArrayNotHasKey('password', $activity->properties->toArray());
        $this->assertArrayNotHasKey('token', $activity->properties->get('nested'));
        $this->assertSame('keep-me', $activity->properties->get('nested')['safe']);
        $this->assertArrayNotHasKey('password', $activity->attribute_changes->get('old'));
        $this->assertArrayNotHasKey('password', $activity->attribute_changes->get('attributes'));
        $this->assertSame('New', $activity->attribute_changes->get('attributes')['name']);
        $this->assertNotEmpty($activity->properties->get('ip_address'));
    }

    public function test_user_model_logs_lifecycle_events_automatically_via_has_activity(): void
    {
        $actor = User::factory()->superAdmin()->create(['name' => 'Actor Admin']);
        $this->actingAs($actor);

        $subject = User::query()->create([
            'name' => 'Penulis Baru',
            'email' => 'penulis-baru@example.com',
            'password' => 'Password123',
        ]);

        $subject->update(['name' => 'Penulis Senior']);
        $subject->delete();

        $created = Activity::query()
            ->where('log_name', 'users')
            ->where('event', 'created')
            ->where('subject_id', $subject->id)
            ->firstOrFail();

        $updated = Activity::query()
            ->where('log_name', 'users')
            ->where('event', 'updated')
            ->where('subject_id', $subject->id)
            ->firstOrFail();

        $deleted = Activity::query()
            ->where('log_name', 'users')
            ->where('event', 'deleted')
            ->where('subject_id', $subject->id)
            ->firstOrFail();

        $this->assertSame("Created user 'Penulis Baru'.", $created->description);
        $this->assertSame($actor->id, $created->causer_id);
        $this->assertArrayNotHasKey('password', $created->attribute_changes->get('attributes'));

        $this->assertSame("Updated user 'Penulis Senior'.", $updated->description);
        $this->assertSame('Penulis Baru', $updated->attribute_changes->get('old')['name']);
        $this->assertSame('Penulis Senior', $updated->attribute_changes->get('attributes')['name']);

        $this->assertSame("Deleted user 'Penulis Senior'.", $deleted->description);
    }

    public function test_user_seeder_does_not_create_noisy_activity_logs(): void
    {
        $beforeCount = Activity::query()->count();

        $this->seed(UserSeeder::class);

        $this->assertSame($beforeCount, Activity::query()->count());
    }

    public function test_livewire_filters_and_detail_modal_work_properly(): void
    {
        $superAdmin = User::factory()->superAdmin()->create(['name' => 'Super One']);
        $otherUser = User::factory()->admin()->create(['name' => 'Editor Two']);
        $service = app(ActivityLogContract::class);

        $oldLog = $service->record(
            logName: 'auth',
            event: 'login',
            description: 'Login lama Super One',
            subject: $superAdmin,
            causer: $superAdmin,
            properties: ['ip_address' => '10.10.10.1'],
        );
        $oldLog?->forceFill(['created_at' => now()->subDays(10)])->save();

        $recentLog = $service->record(
            logName: 'users',
            event: 'access_updated',
            description: 'Perubahan akses Editor Two',
            subject: $otherUser,
            causer: $otherUser,
            properties: ['ip_address' => '192.168.1.50'],
            attributeChanges: [
                'old' => ['role' => 'creator'],
                'attributes' => ['role' => 'admin'],
            ],
        );

        $service->record(
            logName: 'auth',
            event: 'login_failed',
            description: 'Percobaan login gagal anonim',
            properties: ['email' => 'unknown@example.com', 'ip_address' => '203.0.113.9'],
            anonymous: true,
        );

        $this->actingAs($superAdmin);

        Livewire::test(ActivityLogs::class)
            ->assertSee('Login lama Super One')
            ->assertSee('Perubahan akses Editor Two')
            ->assertSee('Percobaan login gagal anonim')
            ->set('causerId', (string) $otherUser->id)
            ->assertSee('Perubahan akses Editor Two')
            ->assertDontSee('Login lama Super One')
            ->set('causerId', 'system')
            ->assertSee('Percobaan login gagal anonim')
            ->assertDontSee('Perubahan akses Editor Two')
            ->call('resetFilters')
            ->set('logName', 'auth')
            ->set('event', 'login')
            ->assertSee('Login lama Super One')
            ->assertDontSee('Percobaan login gagal anonim')
            ->call('resetFilters')
            ->set('dateFrom', now()->subDays(2)->toDateString())
            ->set('dateTo', now()->toDateString())
            ->assertSee('Perubahan akses Editor Two')
            ->assertDontSee('Login lama Super One')
            ->call('resetFilters')
            ->set('search', '192.168.1.50')
            ->assertSee('Perubahan akses Editor Two')
            ->assertDontSee('Login lama Super One')
            ->call('showDetail', $recentLog->id)
            ->assertSet('selectedActivityId', $recentLog->id)
            ->assertSee('Detail Log Aktivitas #'.$recentLog->id)
            ->assertSee('creator')
            ->assertSee('admin')
            ->call('closeDetail')
            ->assertSet('selectedActivityId', null);
    }

    public function test_livewire_blocks_revoked_permission_during_update(): void
    {
        $user = User::factory()->admin()->create();
        $user->givePermissionTo(UserPermission::ViewActivityLogs->value);

        $this->actingAs($user);

        $component = Livewire::test(ActivityLogs::class)->assertOk();

        $user->revokePermissionTo(UserPermission::ViewActivityLogs->value);
        app()->forgetInstance(PermissionRegistrar::class);

        $component->call('resetFilters')->assertForbidden();
    }

    public function test_activity_log_clean_command_deletes_old_records_only(): void
    {
        $service = app(ActivityLogContract::class);

        $old = $service->record('auth', 'login', 'Log sangat lama', anonymous: true);
        $old?->forceFill(['created_at' => now()->subDays(120)])->save();

        $recent = $service->record('auth', 'login', 'Log baru', anonymous: true);

        $this->artisan('activitylog:clean', ['--days' => 90, '--force' => true])
            ->assertSuccessful();

        $this->assertDatabaseMissing('activity_log', ['id' => $old?->id]);
        $this->assertDatabaseHas('activity_log', ['id' => $recent?->id]);
    }
}
