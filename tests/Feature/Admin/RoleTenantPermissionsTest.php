<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Users\UserResource;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * A role's permissions are kept per tenant, and the role form edits them in
 * one tab per tenant (ADR 0202).
 */
class RoleTenantPermissionsTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    private Tenant $east;

    private Tenant $west;

    protected function setUp(): void
    {
        parent::setUp();

        $this->east = Tenant::factory()->create(['name' => 'شرق']);
        $this->west = Tenant::factory()->create(['name' => 'غرب']);
    }

    public function test_a_role_grants_only_the_permissions_it_has_in_the_current_tenant(): void
    {
        $role = Role::create(['name' => 'clerk', 'tenant_id' => null]);
        $this->east->execute(fn () => $role->givePermissionTo(Permission::findOrCreate('Update:User', 'web')));
        $clerk = User::factory()->create();
        $this->grantRole($clerk, $this->east, 'clerk');
        $this->grantRole($clerk, $this->west, 'clerk');

        $this->assertTrue($this->east->execute(fn (): bool => $clerk->unsetRelation('roles')->can('Update:User')));
        $this->assertFalse($this->west->execute(fn (): bool => $clerk->unsetRelation('roles')->can('Update:User')));
    }

    public function test_the_form_saves_the_permissions_chosen_in_each_tenant_tab(): void
    {
        $this->east->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $this->east);

        Livewire::test(CreateRole::class)
            ->assertFormFieldDoesNotExist('tenant_id')
            ->assertSet('permissionTenant', (string) $this->east->id)
            ->fillForm(['name' => 'clerk', 'label' => 'منشی', 'guard_name' => 'web', UserResource::class => ['ViewAny:User', 'View:User']])
            ->set('permissionTenant', (string) $this->west->id)
            ->assertFormSet([UserResource::class => []])
            ->fillForm([UserResource::class => ['Update:User']])
            ->set('permissionTenant', (string) $this->east->id)
            ->assertFormSet([UserResource::class => ['ViewAny:User', 'View:User']])
            ->call('create')
            ->assertHasNoFormErrors();

        $role = Role::query()->where('name', 'clerk')->sole();
        $this->assertNull($role->tenant_id);
        $this->assertSame([
            $this->east->id => ['View:User', 'ViewAny:User'],
            $this->west->id => ['Update:User'],
        ], $role->permissionNamesByTenant());
    }

    public function test_editing_one_tenant_leaves_the_other_tenants_permissions_alone(): void
    {
        $role = Role::create(['name' => 'clerk', 'tenant_id' => null]);
        $this->east->execute(fn () => $role->givePermissionTo(Permission::findOrCreate('ViewAny:User', 'web')));
        $this->west->execute(fn () => $role->unsetRelation('permissions')->givePermissionTo(Permission::findOrCreate('Update:User', 'web')));
        $this->west->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $this->west);

        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->assertFormSet([UserResource::class => ['Update:User']])
            ->set('permissionTenant', (string) $this->east->id)
            ->assertFormSet([UserResource::class => ['ViewAny:User']])
            ->fillForm([UserResource::class => ['ViewAny:User', 'Create:User']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([
            $this->east->id => ['Create:User', 'ViewAny:User'],
            $this->west->id => ['Update:User'],
        ], $role->permissionNamesByTenant());
    }

    public function test_the_tenant_tab_in_the_url_opens_after_a_reload(): void
    {
        $role = Role::create(['name' => 'clerk', 'tenant_id' => null]);
        $this->west->execute(fn () => $role->givePermissionTo(Permission::findOrCreate('Update:User', 'web')));
        $this->east->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $this->east);

        Livewire::withQueryParams(['branch' => (string) $this->west->id])
            ->test(EditRole::class, ['record' => $role->getRouteKey()])
            ->assertSet('permissionTenant', (string) $this->west->id)
            ->assertFormSet([UserResource::class => ['Update:User']]);
    }

    public function test_the_open_tab_copies_another_tenants_permissions_until_saved(): void
    {
        $role = Role::create(['name' => 'clerk', 'tenant_id' => null]);
        $this->east->execute(fn () => $role->givePermissionTo(Permission::findOrCreate('ViewAny:User', 'web')));
        $this->west->execute(fn () => $role->unsetRelation('permissions')->givePermissionTo(Permission::findOrCreate('Update:User', 'web')));
        $this->west->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $this->west);

        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->callAction(TestAction::make('copyPermissions')->schemaComponent('copyPermissionsActions'), ['source' => (string) $this->east->id])
            ->assertFormSet([UserResource::class => ['ViewAny:User']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEquals([
            $this->east->id => ['ViewAny:User'],
            $this->west->id => ['ViewAny:User'],
        ], $role->permissionNamesByTenant());
    }
}
