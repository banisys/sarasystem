<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Resources\Users\Schemas\UserForm;
use App\Filament\Resources\Users\UserResource;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Employee\Models\Employee;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class UserResourceTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $otherTenant;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->tenant, $this->otherTenant] = Tenant::factory()->count(2)->create();

        $this->roleWithPermissions('manager', ['ViewAny:User', 'View:User', 'Create:User', 'Update:User']);
        $this->roleWithPermissions('teacher', []);

        $this->manager = User::factory()->create();
        $this->makeStaff($this->manager, $this->tenant);
        $this->grantRole($this->manager, $this->tenant, 'manager');
    }

    public function test_the_list_shows_only_members_of_the_current_tenant(): void
    {
        $member = User::factory()->create();
        $this->grantRole($member, $this->tenant, 'teacher');
        $outsider = User::factory()->create();
        $this->grantRole($outsider, $this->otherTenant, 'teacher');

        $this->actingInPanel($this->manager, $this->tenant);

        Livewire::test(ListUsers::class)
            ->assertCanSeeTableRecords([$member, $this->manager])
            ->assertCanNotSeeTableRecords([$outsider]);
    }

    public function test_the_list_is_narrowed_by_text_filters(): void
    {
        $sara = User::factory()->create(['name' => 'Sara Ahmadi', 'mobile' => '09121234567']);
        $this->grantRole($sara, $this->tenant, 'teacher');
        $reza = User::factory()->create(['name' => 'Reza Karimi', 'mobile' => '09359876543']);
        $this->grantRole($reza, $this->tenant, 'teacher');

        $this->actingInPanel($this->manager, $this->tenant);

        Livewire::test(ListUsers::class)
            ->filterTable('name', ['value' => 'sara'])
            ->assertCanSeeTableRecords([$sara])
            ->assertCanNotSeeTableRecords([$reza]);

        Livewire::test(ListUsers::class)
            ->filterTable('mobile', ['value' => '۰۹۳۵'])
            ->assertCanSeeTableRecords([$reza])
            ->assertCanNotSeeTableRecords([$sara]);
    }

    public function test_search_results_respect_permissions_in_the_users_branch(): void
    {
        $primary = Tenant::factory()->create(['is_primary' => true]);
        $this->roleWithPermissions('manager', ['ViewAny:User', 'View:User', 'Create:User', 'Update:User']);
        $this->makeStaff($this->manager, $primary);
        $this->grantRole($this->manager, $primary, 'manager');
        $member = User::factory()->create(['name' => 'آتنا احمدی']);
        $this->grantRole($member, $primary, 'teacher');
        $outsider = User::factory()->create(['name' => 'آتنا رضوی']);
        $this->grantRole($outsider, $this->otherTenant, 'teacher');
        // The head office's permissions apply in every branch unless taken away there (ADR 0238).
        $managerPermissions = Role::findByName('manager')->permissions->modelKeys();
        $this->otherTenant->execute(fn () => $this->manager->syncDeniedPermissions($managerPermissions));
        $this->actingInPanel($this->manager, $primary);

        $list = Livewire::test(ListUsers::class)
            ->assertTableFilterVisible('all_branches')
            ->assertCanSeeTableRecords([$member])
            ->assertCanNotSeeTableRecords([$outsider])
            ->filterTable('all_branches')
            ->assertCanSeeTableRecords([$member, $outsider])
            ->filterTable('name', ['value' => 'رضوی'])
            ->assertCanSeeTableRecords([$outsider])
            ->assertSeeText($this->otherTenant->name)
            ->assertCanNotSeeTableRecords([$member]);

        $editUrl = UserResource::getUrl('edit', ['record' => $outsider], tenant: $this->otherTenant);
        $list->assertDontSee($editUrl)
            ->assertActionHidden(TestAction::make('removeFromTenant')->table($outsider))
            ->assertActionHidden(TestAction::make('delete')->table($outsider));

        $list->removeTableFilter('all_branches')->assertCanNotSeeTableRecords([$outsider]);

        $this->makeStaff($this->manager, $this->otherTenant);
        $this->grantRole($this->manager, $this->otherTenant, 'manager');
        $this->otherTenant->execute(fn () => $this->manager->syncDeniedPermissions([]));
        $restrictedBranch = Tenant::factory()->create();
        $restrictedBranch->execute(fn () => $this->manager->syncDeniedPermissions($managerPermissions));
        $this->grantRole($outsider, $restrictedBranch, 'teacher');

        Livewire::test(ListUsers::class)
            ->filterTable('all_branches')
            ->assertSee($editUrl)
            ->assertActionHidden(TestAction::make('editRoles')->table($outsider))
            ->assertActionVisible(TestAction::make('removeFromTenant')->table($outsider))
            ->assertActionHidden(TestAction::make('delete')->table($outsider))
            ->callAction(TestAction::make('removeFromTenant')->table($outsider), ['tenant_id' => $restrictedBranch->id])
            ->assertHasActionErrors(['tenant_id']);

        $this->assertSame(['teacher'], $this->roleNamesIn($outsider, $restrictedBranch));
        $this->get(UserResource::getUrl('edit', ['record' => $outsider], tenant: $primary))->assertNotFound();
        $this->get($editUrl)->assertOk();
    }

    public function test_a_super_admin_manages_cross_branch_search_results(): void
    {
        $primary = Tenant::factory()->create(['is_primary' => true]);
        $admin = User::factory()->superAdmin()->create();
        $outsider = User::factory()->create();
        $this->grantRole($outsider, $this->tenant, 'teacher');
        $this->grantRole($outsider, $this->otherTenant, 'teacher');
        $this->actingInPanel($admin, $primary);

        $list = Livewire::test(ListUsers::class)
            ->filterTable('all_branches')
            ->assertActionVisible(TestAction::make('edit')->table($outsider))
            ->assertActionVisible(TestAction::make('impersonate')->table($outsider))
            ->assertActionVisible(TestAction::make('delete')->table($outsider))
            ->callAction(TestAction::make('removeFromTenant')->table($outsider), ['tenant_id' => $this->otherTenant->id])
            ->assertHasNoActionErrors();

        $this->assertSame(['teacher'], $this->roleNamesIn($outsider, $this->tenant));
        $this->assertSame([], $this->roleNamesIn($outsider, $this->otherTenant));

        $list->callAction(TestAction::make('delete')->table($outsider));

        $this->assertModelMissing($outsider);
    }

    public function test_another_branch_cannot_enable_the_all_branches_filter(): void
    {
        $outsider = User::factory()->create();
        $this->grantRole($outsider, $this->otherTenant, 'teacher');
        $this->actingInPanel($this->manager, $this->tenant);

        Livewire::withQueryParams(['filters' => ['all_branches' => ['isActive' => true]]])
            ->test(ListUsers::class)
            ->assertSet('tableFilters.all_branches.isActive', true)
            ->assertTableFilterHidden('all_branches')
            ->assertCanSeeTableRecords([$this->manager])
            ->assertCanNotSeeTableRecords([$outsider]);
    }

    public function test_the_list_shows_the_names_and_count_of_each_users_tenants(): void
    {
        $this->tenant->update(['name' => 'Central']);
        $this->otherTenant->update(['name' => 'East']);
        $teacher = User::factory()->create();
        $this->grantRole($teacher, $this->tenant, 'teacher');
        $this->grantRole($teacher, $this->tenant, 'manager');
        $this->grantRole($teacher, $this->otherTenant, 'teacher');

        $this->actingInPanel($this->manager, $this->tenant);

        Livewire::test(ListUsers::class)
            ->assertTableColumnVisible('tenant_names')
            ->assertTableColumnStateSet('tenant_names', ['Central', 'East'], $teacher)
            ->assertTableColumnStateSet('tenant_names', ['Central'], $this->manager)
            ->assertTableColumnStateSet('tenants_count', 2, $teacher)
            ->assertTableColumnStateSet('tenants_count', 1, $this->manager)
            ->sortTable('tenants_count', 'desc')
            ->assertCanSeeTableRecords([$teacher, $this->manager], inOrder: true);
    }

    public function test_role_badges_link_to_each_role_editor_for_super_admins(): void
    {
        $user = User::factory()->create();
        $this->grantRole($user, $this->tenant, 'teacher');
        $this->grantRole($user, $this->tenant, 'manager');
        $teacher = Role::findByName('teacher', 'web');
        $manager = Role::findByName('manager', 'web');
        $this->tenant->makePrimary();
        $superAdmin = User::factory()->superAdmin()->create();
        $this->actingInPanel($superAdmin, $this->tenant);
        $teacherUrl = RoleResource::getUrl('edit', ['record' => $teacher]);
        $managerUrl = RoleResource::getUrl('edit', ['record' => $manager]);

        Livewire::test(ListUsers::class)
            ->assertSeeHtml('href="'.$teacherUrl.'"')
            ->assertSeeHtml('href="'.$managerUrl.'"');

        $this->grantRole($user, $this->otherTenant, 'teacher');
        $this->actingInPanel($superAdmin, $this->otherTenant);

        Livewire::test(ListUsers::class)
            ->assertSeeText($teacher->display_name)
            ->assertDontSeeHtml('/shield/roles/');

        $this->actingInPanel($this->manager, $this->tenant);

        Livewire::test(ListUsers::class)
            ->assertSeeText($teacher->display_name)
            ->assertDontSeeHtml('href="'.$teacherUrl.'"')
            ->assertDontSeeHtml('href="'.$managerUrl.'"');
    }

    public function test_the_edit_page_lists_the_users_tenants_and_roles_there(): void
    {
        $user = User::factory()->create();
        $this->grantRole($user, $this->tenant, 'teacher');
        $this->grantRole($user, $this->otherTenant, 'teacher');
        $this->actingInPanel($this->manager, $this->tenant);

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])
            ->assertFormFieldIsHidden('roles')
            ->assertSee($this->tenant->name.' (همین '.config('madreseyeto.tenant_label').'): Teacher')
            ->assertSee($this->otherTenant->name.': Teacher');
    }

    public function test_staff_without_the_user_permission_cannot_open_the_list(): void
    {
        $staff = User::factory()->create();
        $this->makeStaff($staff, $this->tenant);

        $this->actingAs($staff)->get("/cpadmin/{$this->tenant->slug}/users")->assertForbidden();
    }

    public function test_a_user_of_another_tenant_cannot_be_opened_by_url(): void
    {
        $outsider = User::factory()->create();
        $this->grantRole($outsider, $this->otherTenant, 'teacher');

        $this->actingAs($this->manager)->get("/cpadmin/{$this->tenant->slug}/users/{$outsider->id}/edit")->assertNotFound();
    }

    public function test_creating_a_user_gives_roles_in_the_current_tenant_only(): void
    {
        $this->actingInPanel($this->manager, $this->tenant);
        $teacher = Role::findByName('teacher', 'web');

        Livewire::test(CreateUser::class)
            ->fillForm([
                'name' => 'معلم جدید',
                'email' => 'new.teacher@example.com',
                'password' => 'secret-password',
                'roles' => [$teacher->id],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::where('email', 'new.teacher@example.com')->firstOrFail();
        $this->assertEquals([$this->tenant->id], $user->tenants()->pluck('tenants.id')->all());
        $this->assertFalse($user->isSuperAdmin());
    }

    public function test_editing_roles_leaves_the_users_roles_in_other_tenants_alone(): void
    {
        $user = User::factory()->create();
        $this->grantRole($user, $this->tenant, 'teacher');
        $this->grantRole($user, $this->otherTenant, 'teacher');
        $this->actingInPanel($this->manager, $this->tenant);
        $manager = Role::findByName('manager', 'web');

        Livewire::test(ListUsers::class)
            ->mountAction(TestAction::make('editRoles')->table($user))
            ->assertActionDataSet(['roles' => [(string) Role::findByName('teacher', 'web')->id]])
            ->setActionData(['roles' => [$manager->id]])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified();

        $this->assertSame(['manager'], $this->roleNamesIn($user, $this->tenant));
        $this->assertSame(['teacher'], $this->roleNamesIn($user, $this->otherTenant));
    }

    public function test_a_manager_cannot_edit_a_super_admin(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $this->grantRole($admin, $this->tenant, 'teacher');

        $this->actingAs($this->manager)->get("/cpadmin/{$this->tenant->slug}/users/{$admin->id}/edit")->assertForbidden();
    }

    public function test_a_manager_cannot_make_anyone_super_admin(): void
    {
        $user = User::factory()->create();
        $this->grantRole($user, $this->tenant, 'teacher');
        $this->actingInPanel($this->manager, $this->tenant);
        $superAdminRole = Role::findByName(Role::SUPER_ADMIN, 'web');

        $this->assertArrayNotHasKey($superAdminRole->id, UserForm::assignableRoleOptions());

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('editRoles')->table($user), ['roles' => [$superAdminRole->id]])
            ->assertHasFormErrors(['roles']);

        $this->assertFalse($user->fresh()->isSuperAdmin());
    }

    public function test_a_super_admin_makes_another_user_super_admin_with_the_role(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $user = User::factory()->create();
        $this->grantRole($user, $this->tenant, 'teacher');
        $this->actingInPanel($admin, $this->tenant);
        $superAdminRole = Role::findByName(Role::SUPER_ADMIN, 'web');

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('editRoles')->table($user), ['roles' => [$superAdminRole->id]])
            ->assertHasNoFormErrors();

        $this->assertTrue($user->fresh()->isSuperAdmin());
        $this->assertTrue($user->fresh()->canAccessTenant($this->otherTenant));
    }

    public function test_a_super_admin_cannot_take_super_admin_away_from_themselves(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $headOffice = $admin->superAdminTenants->first();
        $this->actingInPanel($admin, $headOffice);

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('editRoles')->table($admin), ['roles' => []])
            ->assertHasNoFormErrors();

        $this->assertTrue($admin->fresh()->isSuperAdmin());
    }

    public function test_removing_from_the_tenant_keeps_other_tenants(): void
    {
        $user = User::factory()->create();
        $this->grantRole($user, $this->tenant, 'teacher');
        $this->grantRole($user, $this->otherTenant, 'teacher');
        $this->actingInPanel($this->manager, $this->tenant);

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('removeFromTenant')->table($user));

        $this->assertSame([], $this->roleNamesIn($user, $this->tenant));
        $this->assertSame(['teacher'], $this->roleNamesIn($user, $this->otherTenant));
    }

    public function test_accounts_are_deleted_from_the_list_not_the_edit_page(): void
    {
        $this->roleWithPermissions('manager', ['ViewAny:User', 'View:User', 'Create:User', 'Update:User', 'Delete:User']);
        $user = User::factory()->create();
        $this->grantRole($user, $this->tenant, 'teacher');
        $this->actingInPanel($this->manager, $this->tenant);

        Livewire::test(EditUser::class, ['record' => $user->getRouteKey()])->assertActionDoesNotExist('delete');

        Livewire::test(ListUsers::class)
            ->assertActionHidden(TestAction::make('delete')->table($this->manager))
            ->callAction(TestAction::make('delete')->table($user));

        $this->assertModelMissing($user);
    }

    public function test_account_deletion_preserves_access_when_another_branch_has_an_employee_record(): void
    {
        $this->roleWithPermissions('manager', ['ViewAny:User', 'View:User', 'Update:User', 'Delete:User']);
        $user = User::factory()->create();
        $this->grantRole($user, $this->tenant, 'teacher');
        $this->grantRole($user, $this->otherTenant, 'teacher');
        $employee = Employee::factory()->for($user)->for($this->otherTenant)->create();
        $this->otherTenant->execute(fn () => $user->givePermissionTo('View:User'));
        $this->actingInPanel($this->manager, $this->tenant);

        Livewire::test(ListUsers::class)
            ->callAction(TestAction::make('delete')->table($user))
            ->assertNotified('این حساب به سوابق دیگری در سامانه متصل است و حذف نمی‌شود.');

        $this->assertModelExists($user);
        $this->assertModelExists($employee);
        $this->assertSame(['teacher'], $this->roleNamesIn($user, $this->tenant));
        $this->assertSame(['teacher'], $this->roleNamesIn($user, $this->otherTenant));
        $this->assertTrue($this->otherTenant->execute(fn () => $user->fresh()->hasDirectPermission('View:User')));
    }

    public function test_an_existing_user_is_added_to_the_tenant_without_a_new_account(): void
    {
        $user = User::factory()->create();
        $this->grantRole($user, $this->otherTenant, 'teacher');
        $this->actingInPanel($this->manager, $this->tenant);
        $teacher = Role::findByName('teacher', 'web');

        Livewire::test(ListUsers::class)
            ->callAction('addExistingUser', ['user_id' => $user->id, 'roles' => [$teacher->id]])
            ->assertHasNoFormErrors();

        $this->assertSame(['teacher'], $this->roleNamesIn($user, $this->tenant));
        $this->assertSame(['teacher'], $this->roleNamesIn($user, $this->otherTenant));
        $this->assertSame(1, User::where('email', $user->email)->count());
    }

    /**
     * @return list<string>
     */
    private function roleNamesIn(User $user, Tenant $tenant): array
    {
        return $tenant->execute(fn () => $user->unsetRelation('roles')->roles()->pluck('name')->sort()->values()->all());
    }
}
