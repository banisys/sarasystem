<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Filament\Resources\Users\UserResource;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * A role has one set of permissions; its holders get them in each tenant
 * where they hold it, and nowhere else (ADR 0238).
 */
class RolePermissionsTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    public function test_a_role_grants_its_permissions_only_in_the_tenants_where_it_is_held(): void
    {
        $east = Tenant::factory()->create();
        $west = Tenant::factory()->create();
        $north = Tenant::factory()->create();
        $this->roleWithPermissions('branch_manager', ['Update:User']);
        $manager = User::factory()->create();
        $this->grantRole($manager, $east, 'branch_manager');
        $this->grantRole($manager, $west, 'branch_manager');

        $can = fn (Tenant $tenant): bool => $tenant->execute(fn (): bool => $manager->unsetRelation('roles')->can('Update:User'));

        $this->assertTrue($can($east));
        $this->assertTrue($can($west));
        $this->assertFalse($can($north));
    }

    public function test_the_form_has_no_tenant_tabs_and_saves_one_set_of_permissions(): void
    {
        $headOffice = Tenant::factory()->create();
        $headOffice->makePrimary();
        Tenant::factory()->create(['name' => 'شعبه شرق']);
        $this->actingInPanel(User::factory()->superAdmin()->create(), $headOffice);

        Livewire::test(CreateRole::class)
            ->assertFormFieldDoesNotExist('tenant_id')
            ->assertDontSee('شعبه شرق')
            ->fillForm(['name' => 'clerk', 'label' => 'منشی', 'guard_name' => 'web', UserResource::class => ['ViewAny:User', 'View:User']])
            ->call('create')
            ->assertHasNoFormErrors();

        $role = Role::query()->where('name', 'clerk')->sole();
        $this->assertNull($role->tenant_id);
        $this->assertEqualsCanonicalizing(['ViewAny:User', 'View:User'], $role->permissions->pluck('name')->all());
    }

    public function test_editing_keeps_the_permissions_the_form_does_not_list(): void
    {
        $headOffice = Tenant::factory()->create();
        $headOffice->makePrimary();
        $role = Role::create(['name' => 'clerk', 'tenant_id' => null]);
        $role->givePermissionTo([Permission::findOrCreate('ViewAny:User', 'web'), Permission::findOrCreate('Outside:Catalog', 'web')]);
        $this->actingInPanel(User::factory()->superAdmin()->create(), $headOffice);

        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->assertFormSet([UserResource::class => ['ViewAny:User']])
            ->fillForm([UserResource::class => ['Update:User']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertEqualsCanonicalizing(['Outside:Catalog', 'Update:User'], $role->fresh()->permissions->pluck('name')->all());
    }
}
