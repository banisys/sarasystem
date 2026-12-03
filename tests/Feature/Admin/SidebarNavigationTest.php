<?php

namespace Tests\Feature\Admin;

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
}
