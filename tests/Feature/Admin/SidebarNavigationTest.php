<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\AccessMap;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Users\UserResource;
use App\Models\Tenant;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Dashboard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class SidebarNavigationTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    public function test_dashboard_is_the_only_ungrouped_admin_navigation_item(): void
    {
        $this->actingInPanel(User::factory()->superAdmin()->create(), Tenant::factory()->create());

        $navigation = collect(Filament::getNavigation());

        $standaloneItems = $navigation
            ->filter(fn (NavigationGroup $group): bool => blank($group->getLabel()))
            ->flatMap(fn (NavigationGroup $group): iterable => $group->getItems())
            ->map(fn (NavigationItem $item): string => $item->getKey());

        $this->assertSame([Dashboard::class], $standaloneItems->all());
    }

    public function test_user_management_groups_users_roles_and_the_access_map_for_super_admins(): void
    {
        app()->setLocale('fa');
        $this->actingInPanel(User::factory()->superAdmin()->create(), Tenant::factory()->create(['is_primary' => true]));

        $group = collect(Filament::getNavigation())
            ->first(fn (NavigationGroup $group): bool => $group->getLabel() === 'مدیریت کاربران');

        $this->assertInstanceOf(NavigationGroup::class, $group);
        $items = collect($group->getItems())->map(fn (NavigationItem $item): string => $item->getKey());
        $this->assertContains(UserResource::class, $items);
        $this->assertContains(RoleResource::class, $items);
        $this->assertContains(AccessMap::class, $items);
    }
}
