<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Users\Pages\EditUserPermissions;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\UserResource;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class UserPermissionsTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    public function test_super_admin_opens_the_users_permission_editor_from_the_list(): void
    {
        $tenant = Tenant::factory()->create(['name' => 'شعبه نمونه']);
        $user = User::factory()->create(['name' => 'کاربر نمونه']);
        $this->grantRole($user, $tenant, 'teacher');
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $url = "/cpadmin/{$tenant->slug}/users/{$user->id}/permissions";

        Livewire::test(ListUsers::class)
            ->assertActionHasUrl(TestAction::make('directPermissions')->table($user), url($url));

        $this->get($url)->assertOk()
            ->assertSeeLivewire(EditUserPermissions::class)
            ->assertSee('دسترسی‌های مستقیم کاربر نمونه')
            ->assertSee('شعبه نمونه');
    }

    public function test_direct_permissions_are_saved_and_revoked_only_for_the_selected_user_and_branch(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $user = User::factory()->create();
        $peer = User::factory()->create();
        $role = $this->roleWithPermissions('teacher', ['ViewAny:User']);
        $this->grantRole($user, $tenant, 'teacher');
        $this->grantRole($user, $other, 'teacher');
        $this->grantRole($peer, $tenant, 'teacher');
        $permission = Permission::findOrCreate('Update:User', 'web');

        $other->execute(fn () => $user->givePermissionTo($permission));
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        // The role's permission is shown ticked but is never saved as a direct grant.
        Livewire::test(EditUserPermissions::class, ['record' => $user->id])
            ->assertSchemaStateSet([UserResource::class => ['ViewAny:User']])
            ->assertSet('rolePermissionNames', ['ViewAny:User'])
            ->fillForm([UserResource::class => ['ViewAny:User', $permission->name]])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $this->assertSame([$permission->name], $this->directPermissionsIn($user, $tenant));
        $this->assertSame([], $this->directPermissionsIn($peer, $tenant));

        Livewire::test(EditUserPermissions::class, ['record' => $user->id])
            ->assertSchemaStateSet([UserResource::class => ['ViewAny:User', $permission->name]])
            ->fillForm([UserResource::class => ['ViewAny:User']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([], $this->directPermissionsIn($user, $tenant));
        $this->assertSame([$permission->name], $this->directPermissionsIn($user, $other));
        $this->assertSame(['ViewAny:User'], $role->fresh()->permissions->pluck('name')->all());
    }

    public function test_a_head_office_member_has_their_head_office_permissions_in_another_branch_without_membership(): void
    {
        $source = Tenant::factory()->create();
        $source->makePrimary();
        $target = Tenant::factory()->create(['name' => 'شعبه مقصد']);
        $user = User::factory()->create();
        $this->makeStaff($user, $source);
        $this->roleWithPermissions('clerk', ['Update:User']);
        $this->grantRole($user, $source, 'clerk');
        $view = Permission::findOrCreate('ViewAny:User', 'web');
        $update = Permission::findOrCreate('Update:User', 'web');
        $source->execute(fn () => $user->givePermissionTo($view));
        $this->actingInPanel(User::factory()->superAdmin()->create(), $source);

        $this->get("/cpadmin/{$source->slug}/users/{$user->id}/permissions?permission_branch={$target->slug}")->assertOk()->assertSee('شعبه مقصد');

        // Shown as given; unticking one takes it away in this branch only.
        Livewire::withQueryParams(['permission_branch' => $target->slug])
            ->test(EditUserPermissions::class, ['record' => $user->id])
            ->assertSet('rolePermissionNames', [$update->name, $view->name])
            ->fillForm([UserResource::class => [$view->name]])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $can = fn (Tenant $tenant, Permission $permission): bool => $tenant->execute(fn (): bool => $user->fresh()->hasPermissionTo($permission));
        $this->assertTrue($can($target, $view));
        $this->assertFalse($can($target, $update));
        $this->assertTrue($can($source, $update));
        $this->assertSame([], $this->directPermissionsIn($user, $target));
        $this->assertFalse($user->belongsToTenant($target));
        $this->assertTrue($user->fresh()->canAccessTenant($target));
    }

    public function test_permission_branch_must_be_active(): void
    {
        $source = Tenant::factory()->create();
        $inactive = Tenant::factory()->create(['is_active' => false]);
        $user = User::factory()->create();
        $this->makeStaff($user, $source);
        $this->actingInPanel(User::factory()->superAdmin()->create(), $source);

        $this->get("/cpadmin/{$source->slug}/users/{$user->id}/permissions?permission_branch={$inactive->slug}")
            ->assertNotFound();
    }

    public function test_permission_editor_requires_super_admin_and_current_branch_membership(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $manager = User::factory()->create();
        $user = User::factory()->create();
        $outsider = User::factory()->create();
        $this->roleWithPermissions('branch_manager', ['ViewAny:User', 'Update:User']);
        $this->makeStaff($manager, $tenant);
        $this->grantRole($manager, $tenant, 'branch_manager');
        $this->grantRole($user, $tenant, 'teacher');
        $this->grantRole($outsider, $other, 'teacher');

        $this->actingInPanel($manager, $tenant);
        Livewire::test(ListUsers::class)
            ->assertActionHidden(TestAction::make('directPermissions')->table($user));
        $this->get("/cpadmin/{$tenant->slug}/users/{$user->id}/permissions")->assertForbidden();

        $this->actingAs(User::factory()->superAdmin()->create());
        $this->get("/cpadmin/{$tenant->slug}/users/{$outsider->id}/permissions")->assertNotFound();
    }

    public function test_removing_a_branch_membership_revokes_its_direct_permissions(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $user = User::factory()->create();
        $this->grantRole($user, $tenant, 'teacher');
        $this->grantRole($user, $other, 'teacher');
        $permission = Permission::findOrCreate('Update:User', 'web');
        $tenant->execute(fn () => $user->givePermissionTo($permission));
        $other->execute(fn () => $user->unsetRelation('permissions')->givePermissionTo($permission));
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('removeFromTenant')->table($user))
            ->assertHasNoActionErrors();

        $this->assertSame([], $this->directPermissionsIn($user, $tenant));
        $this->assertSame([$permission->name], $this->directPermissionsIn($user, $other));
    }

    public function test_direct_permissions_in_another_branch_protect_the_account_from_a_weaker_editor(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $manager = User::factory()->create();
        $user = User::factory()->create();
        $this->roleWithPermissions('branch_manager', ['ViewAny:User', 'Update:User']);
        $this->makeStaff($manager, $tenant);
        $this->grantRole($manager, $tenant, 'branch_manager');
        $this->grantRole($user, $tenant, 'teacher');
        $this->grantRole($user, $other, 'teacher');
        $permission = Permission::findOrCreate('Delete:User', 'web');
        $other->execute(fn () => $user->givePermissionTo($permission));

        $this->actingAs($manager)->get("/cpadmin/{$tenant->slug}/users/{$user->id}/edit")->assertForbidden();
    }

    public function test_branch_tabs_keep_each_branchs_changes_until_saved(): void
    {
        $source = Tenant::factory()->create();
        $target = Tenant::factory()->create();
        $user = User::factory()->create();
        $this->makeStaff($user, $source);
        $this->makeStaff($user, $target);
        $sourcePermission = Permission::findOrCreate('ViewAny:User', 'web');
        $targetPermission = Permission::findOrCreate('Update:User', 'web');
        $this->actingInPanel(User::factory()->superAdmin()->create(), $source);

        Livewire::test(EditUserPermissions::class, ['record' => $user->id])
            ->assertSet('permissionBranchSlug', $source->slug)
            ->fillForm([UserResource::class => [$sourcePermission->name]])
            ->set('permissionBranchSlug', $target->slug)
            ->assertSchemaStateSet([UserResource::class => []])
            ->fillForm([UserResource::class => [$targetPermission->name]])
            ->set('permissionBranchSlug', $source->slug)
            ->assertSchemaStateSet([UserResource::class => [$sourcePermission->name]])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([$sourcePermission->name], $this->directPermissionsIn($user, $source));
        $this->assertSame([$targetPermission->name], $this->directPermissionsIn($user, $target));
    }

    public function test_a_role_permission_can_be_taken_away_from_one_account_in_one_branch(): void
    {
        $tenant = Tenant::factory()->create();
        $other = Tenant::factory()->create();
        $this->roleWithPermissions('teacher', ['ViewAny:User', 'View:User']);
        $user = User::factory()->create();
        $peer = User::factory()->create();
        foreach ([$user, $peer] as $member) {
            $this->grantRole($member, $tenant, 'teacher');
            $this->grantRole($member, $other, 'teacher');
        }
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        Livewire::test(EditUserPermissions::class, ['record' => $user->id])
            ->assertSchemaStateSet([UserResource::class => ['ViewAny:User', 'View:User']])
            ->fillForm([UserResource::class => ['View:User']])
            ->call('save')
            ->assertHasNoFormErrors();

        $can = fn (User $member, Tenant $branch): bool => $branch->execute(fn (): bool => User::query()->findOrFail($member->id)->can('ViewAny:User'));
        $this->assertFalse($can($user, $tenant));
        $this->assertTrue($can($user, $other), 'Only the branch edited loses the permission.');
        $this->assertTrue($can($peer, $tenant), 'The role itself is unchanged.');
        $this->assertSame([], $this->directPermissionsIn($user, $tenant), 'Taking away is not a direct grant.');

        Livewire::test(EditUserPermissions::class, ['record' => $user->id])
            ->assertSchemaStateSet([UserResource::class => ['View:User']])
            ->fillForm([UserResource::class => ['ViewAny:User', 'View:User']])
            ->call('save');

        $this->assertTrue($can($user, $tenant), 'Ticking it again gives it back.');
        $this->assertSame([], $this->directPermissionsIn($user, $tenant));
    }

    public function test_removing_a_branch_membership_clears_its_taken_away_permissions(): void
    {
        $tenant = Tenant::factory()->create();
        $this->roleWithPermissions('teacher', ['ViewAny:User']);
        $user = User::factory()->create();
        $this->grantRole($user, $tenant, 'teacher');
        $tenant->execute(fn () => $user->syncDeniedPermissions([Permission::findOrCreate('ViewAny:User', 'web')->id]));
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('removeFromTenant')->table($user))
            ->assertHasNoActionErrors();

        $this->assertDatabaseMissing('user_permission_denials', ['user_id' => $user->id]);
    }

    /** @return list<string> */
    public function test_a_user_outside_the_head_office_gets_tabs_and_access_only_in_their_own_branches(): void
    {
        $headOffice = Tenant::factory()->create(['name' => 'ستاد']);
        $headOffice->makePrimary();
        $branch = Tenant::factory()->create(['name' => 'شعبه خودش']);
        $other = Tenant::factory()->create(['name' => 'شعبه دیگر']);
        $user = User::factory()->create();
        $this->makeStaff($user, $branch);
        $permission = Permission::findOrCreate('Update:User', 'web');
        $other->execute(fn () => $user->givePermissionTo($permission));
        $this->actingInPanel(User::factory()->superAdmin()->create(), $branch);

        Livewire::test(EditUserPermissions::class, ['record' => $user->id])
            ->assertSet('permissionBranchSlug', $branch->slug)
            ->assertSee('شعبه خودش')
            ->assertDontSee('شعبه دیگر');
        $this->get("/cpadmin/{$branch->slug}/users/{$user->id}/permissions?permission_branch={$other->slug}")->assertNotFound();

        $this->assertFalse($other->execute(fn (): bool => $user->fresh()->hasPermissionTo($permission)));
        $this->assertFalse($user->fresh()->canAccessTenant($other));
    }

    public function test_a_head_office_member_has_in_every_branch_what_they_have_in_the_head_office_and_nothing_more(): void
    {
        $headOffice = Tenant::factory()->create();
        $headOffice->makePrimary();
        $branch = Tenant::factory()->create();
        $user = User::factory()->create();
        $this->makeStaff($user, $headOffice);
        $this->roleWithPermissions('supervisor', ['ViewAny:SchoolClass', 'Update:SchoolClass']);
        $this->grantRole($user, $headOffice, 'supervisor');
        $view = Permission::findOrCreate('ViewAny:SchoolClass', 'web');
        $update = Permission::findOrCreate('Update:SchoolClass', 'web');
        $delete = Permission::findOrCreate('Delete:SchoolClass', 'web');
        // A grant beyond the head office's permissions doesn't count where they hold no role.
        $branch->execute(fn () => $user->givePermissionTo($delete));

        $can = fn (Permission $permission): bool => $branch->execute(fn (): bool => $user->fresh()->hasPermissionTo($permission));
        $this->assertTrue($can($view));
        $this->assertTrue($can($update));
        $this->assertFalse($can($delete));
        $this->assertTrue($user->fresh()->canAccessTenant($branch));

        // Taken away in the head office, it goes elsewhere too.
        $headOffice->execute(fn () => $user->syncDeniedPermissions([$update->id]));
        $this->assertFalse($can($update));
        $this->assertTrue($can($view));
    }

    public function test_the_editor_offers_a_head_office_member_elsewhere_only_what_they_have_in_the_head_office(): void
    {
        $headOffice = Tenant::factory()->create();
        $headOffice->makePrimary();
        $branch = Tenant::factory()->create();
        $user = User::factory()->create();
        $this->makeStaff($user, $headOffice);
        $this->roleWithPermissions('clerk', ['ViewAny:User']);
        $this->grantRole($user, $headOffice, 'clerk');
        Permission::findOrCreate('Delete:User', 'web');
        $this->actingInPanel(User::factory()->superAdmin()->create(), $headOffice);

        Livewire::withQueryParams(['permission_branch' => $branch->slug])
            ->test(EditUserPermissions::class, ['record' => $user->id])
            ->assertSet('grantablePermissionNames', ['ViewAny:User'])
            ->assertSchemaStateSet([UserResource::class => ['ViewAny:User']])
            ->assertSee('دسترسی‌های ستاد را خودکار دارد')
            ->fillForm(['select_all' => true])
            ->assertSchemaStateSet([UserResource::class => ['ViewAny:User']])
            ->fillForm([UserResource::class => ['ViewAny:User', 'Delete:User']])
            ->call('save')
            ->assertHasFormErrors()
            ->fillForm([UserResource::class => []])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([], $this->directPermissionsIn($user, $branch));
        $this->assertFalse($branch->execute(fn (): bool => $user->fresh()->can('ViewAny:User')));
        $this->assertTrue($headOffice->execute(fn (): bool => $user->fresh()->can('ViewAny:User')));
    }

    private function directPermissionsIn(User $user, Tenant $tenant): array
    {
        return $tenant->execute(fn (): array => $user->permissions()->pluck('name')->all());
    }
}
