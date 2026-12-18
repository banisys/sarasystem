<?php

namespace Tests\Feature\Admin;

use App\Authorization\DefaultRoles;
use App\Filament\Resources\Roles\Pages\CreateRole;
use App\Filament\Resources\Roles\Pages\EditRole;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

/**
 * Admin panel entry is a switch on each role (ADR 0237).
 */
class RoleAdminPanelEntryTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    public function test_a_role_with_panel_entry_opens_the_admin_panel_of_its_tenant_only(): void
    {
        [$branch, $otherBranch] = Tenant::factory()->count(2)->create();
        Role::create(['name' => 'clerk', 'grants_admin_panel' => true]);
        Role::create(['name' => 'student']);
        $clerk = User::factory()->create();
        $student = User::factory()->create();
        $this->grantRole($clerk, $branch, 'clerk');
        $this->grantRole($student, $branch, 'student');

        $this->assertTrue($clerk->canAccessPanel(Filament::getPanel('admin')));
        $this->assertTrue($clerk->canAccessTenant($branch));
        $this->assertFalse($clerk->canAccessTenant($otherBranch));
        $this->assertFalse($student->canAccessPanel(Filament::getPanel('admin')));
    }

    public function test_the_role_form_switches_panel_entry(): void
    {
        $tenant = Tenant::factory()->create(['is_primary' => true]);
        $role = Role::create(['name' => 'clerk']);
        $holder = User::factory()->create();
        $this->grantRole($holder, $tenant, 'clerk');
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->assertFormSet(['grants_admin_panel' => false])
            ->fillForm(['grants_admin_panel' => true])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertTrue($role->fresh()->grants_admin_panel);
        $this->assertTrue($holder->fresh()->canAccessTenant($tenant));

        Livewire::test(CreateRole::class)
            ->fillForm(['name' => 'guard', 'label' => 'نگهبان', 'grants_admin_panel' => true])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertTrue(Role::findByName('guard')->grants_admin_panel);
    }

    public function test_the_super_admin_role_always_shows_panel_entry(): void
    {
        $tenant = Tenant::factory()->create(['is_primary' => true]);
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $role = Role::findByName(Role::SUPER_ADMIN, 'web');

        Livewire::test(EditRole::class, ['record' => $role->getRouteKey()])
            ->assertFormSet(['grants_admin_panel' => true])
            ->assertFormFieldIsDisabled('grants_admin_panel');
    }

    public function test_default_staff_roles_open_the_panel_and_learners_do_not(): void
    {
        app(DefaultRoles::class)->install();

        $entry = Role::query()->whereNull('tenant_id')->pluck('grants_admin_panel', 'name');
        $this->assertTrue($entry[DefaultRoles::TENANT_MANAGER]);
        $this->assertTrue($entry[DefaultRoles::STAFF]);
        $this->assertFalse($entry[DefaultRoles::INSTRUCTOR]);
        $this->assertFalse($entry[DefaultRoles::LEARNER]);
        $this->assertFalse($entry[config('madreseyeto.guardian_role')]);
    }
}
