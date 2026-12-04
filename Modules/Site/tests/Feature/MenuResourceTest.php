<?php

namespace Modules\Site\Tests\Feature;

use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Site\Filament\Resources\SiteMenus\MenuResource;
use Modules\Site\Filament\Resources\SiteMenus\Pages\ListMenus;
use Modules\Site\Filament\Resources\SiteMenus\Pages\MenuItems;
use Modules\Site\Filament\Resources\SitePages\PageResource;
use Modules\Site\Models\Menu;
use Modules\Site\Models\MenuItem;
use Modules\Site\Models\Page;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class MenuResourceTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    private Tenant $tenant;

    private Tenant $otherTenant;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->tenant, $this->otherTenant] = Tenant::factory()->count(2)->create();

        $this->roleWithPermissions('site_editor', ['ViewAny:Menu', 'View:Menu', 'Create:Menu', 'Update:Menu', 'Delete:Menu']);

        $this->editor = User::factory()->create();
        $this->makeStaff($this->editor, $this->tenant);
        $this->grantRole($this->editor, $this->tenant, 'site_editor');
    }

    public function test_the_menu_list_uses_the_users_permissions_across_branches(): void
    {
        $own = Menu::factory()->for($this->tenant)->create(['title' => 'منوی قابل‌مدیریت']);
        $foreign = Menu::factory()->for($this->otherTenant)->create();
        MenuItem::factory()->for($own)->count(2)->create();
        $this->makeStaff($this->editor, $this->otherTenant);

        foreach ([$this->tenant, $this->otherTenant] as $selectedTenant) {
            $this->actingInPanel($this->editor, $selectedTenant);

            $this->get(MenuResource::getUrl('index', tenant: $selectedTenant))
                ->assertOk()
                ->assertSee('مستقل از شعبه');

            Livewire::test(ListMenus::class)
                ->assertCanSeeTableRecords([$own])
                ->assertCanNotSeeTableRecords([$foreign])
                ->assertTableColumnStateSet('items_count', 2, $own);
        }

        $this->get(MenuResource::getUrl('items', ['record' => $own], tenant: $this->otherTenant))
            ->assertOk()
            ->assertSee('مستقل از شعبه');

        $this->actingAs(User::factory()->superAdmin()->create())
            ->get(PageResource::getUrl('index', tenant: $this->otherTenant))
            ->assertOk()
            ->assertDontSee('مستقل از شعبه');
    }

    public function test_another_tenants_menu_cannot_be_opened(): void
    {
        $foreign = Menu::factory()->for($this->otherTenant)->create();
        $this->makeStaff($this->editor, $this->otherTenant);

        $this->actingAs($this->editor)
            ->get(MenuResource::getUrl('items', ['record' => $foreign], tenant: $this->tenant))
            ->assertNotFound();
    }

    public function test_an_editor_creates_a_menu_in_an_authorized_branch_and_goes_to_its_items(): void
    {
        $this->makeStaff($this->editor, $this->otherTenant);
        $this->actingInPanel($this->editor, $this->otherTenant);

        Livewire::test(ListMenus::class)
            ->callAction('create', ['title' => 'منوی غیرمجاز', 'tenant_id' => $this->otherTenant->id])
            ->assertHasActionErrors(['tenant_id' => 'in']);

        Livewire::test(ListMenus::class)
            ->callAction('create', ['title' => 'منوی بالا', 'tenant_id' => $this->tenant->id])
            ->assertHasNoActionErrors()
            ->assertRedirectContains('/items');

        $this->assertDatabaseHas('site_menus', ['tenant_id' => $this->tenant->id, 'title' => 'منوی بالا']);
        $this->assertDatabaseMissing('site_menus', ['title' => 'منوی غیرمجاز']);
    }

    public function test_an_editor_adds_items_and_submenus(): void
    {
        $menu = Menu::factory()->for($this->tenant)->create();
        $page = Page::factory()->for($this->tenant)->create(['title' => 'درباره', 'path' => '/about-us']);
        $this->actingInPanel($this->editor, $this->tenant);

        $component = Livewire::test(MenuItems::class, ['record' => $menu->getRouteKey()])
            ->callAction('addItem', ['title' => 'درباره‌ی ما', 'link_type' => 'page', 'page_id' => $page->id])
            ->assertHasNoActionErrors();

        $parent = $menu->items()->sole();

        $component
            ->callAction(TestAction::make('addItem')->arguments(['parent' => $parent->id]), ['title' => 'سایت قدیمی', 'link_type' => 'url', 'url' => 'https://example.com', 'open_in_new_tab' => true])
            ->assertHasNoActionErrors()
            ->callAction(TestAction::make('addItem')->arguments(['parent' => $parent->id]), ['title' => 'ورود', 'link_type' => 'url', 'url' => '/login'])
            ->assertHasNoActionErrors()
            ->assertSee(['درباره‌ی ما', 'سایت قدیمی', 'ورود']);

        $this->assertSame(['سایت قدیمی', 'ورود'], $parent->children()->pluck('title')->all());
        $this->assertDatabaseHas('site_menu_items', ['title' => 'درباره‌ی ما', 'tenant_id' => $this->tenant->id, 'page_id' => $page->id, 'url' => null, 'parent_id' => null]);
        $this->assertDatabaseHas('site_menu_items', ['title' => 'سایت قدیمی', 'parent_id' => $parent->id, 'open_in_new_tab' => true, 'sort' => 0]);
        $this->assertDatabaseHas('site_menu_items', ['title' => 'ورود', 'sort' => 1]);
    }

    public function test_the_item_editor_uses_the_menus_owner_for_changes_and_page_links(): void
    {
        $menu = Menu::factory()->for($this->tenant)->create();
        $item = MenuItem::factory()->for($menu)->create();
        $ownerPage = Page::factory()->for($this->tenant)->create();
        $otherPage = Page::factory()->for($this->otherTenant)->create();
        $this->makeStaff($this->editor, $this->otherTenant);
        $this->actingInPanel($this->editor, $this->otherTenant);
        $action = TestAction::make('editItem')->arguments(['item' => $item->id]);

        Livewire::test(MenuItems::class, ['record' => $menu->id])
            ->callAction($action, ['link_type' => 'page', 'page_id' => $otherPage->id])
            ->assertHasActionErrors(['page_id' => 'in']);

        Livewire::test(MenuItems::class, ['record' => $menu->id])
            ->callAction($action, ['link_type' => 'page', 'page_id' => $ownerPage->id])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('site_menu_items', ['id' => $item->id, 'tenant_id' => $this->tenant->id, 'page_id' => $ownerPage->id]);
    }

    public function test_unsafe_addresses_are_rejected(): void
    {
        $menu = Menu::factory()->for($this->tenant)->create();
        $this->actingInPanel($this->editor, $this->tenant);

        Livewire::test(MenuItems::class, ['record' => $menu->getRouteKey()])
            ->callAction('addItem', ['title' => 'بد', 'link_type' => 'url', 'url' => 'javascript:alert(1)'])
            ->assertHasActionErrors(['url']);

        $this->assertSame(0, $menu->items()->count());
    }

    public function test_an_editor_edits_and_deletes_an_item_with_its_submenu(): void
    {
        $menu = Menu::factory()->for($this->tenant)->create();
        $item = MenuItem::factory()->for($menu)->create(['title' => 'قدیمی']);
        $child = MenuItem::factory()->childOf($item)->create();
        $this->actingInPanel($this->editor, $this->tenant);

        Livewire::test(MenuItems::class, ['record' => $menu->getRouteKey()])
            ->callAction(TestAction::make('editItem')->arguments(['item' => $item->id]), ['title' => 'تازه', 'link_type' => 'none'])
            ->assertHasNoActionErrors();

        $this->assertDatabaseHas('site_menu_items', ['id' => $item->id, 'title' => 'تازه', 'link_type' => 'none', 'url' => null]);

        Livewire::test(MenuItems::class, ['record' => $menu->getRouteKey()])
            ->callAction(TestAction::make('deleteItem')->arguments(['item' => $item->id]));

        $this->assertDatabaseMissing('site_menu_items', ['id' => $item->id]);
        $this->assertDatabaseMissing('site_menu_items', ['id' => $child->id]);
    }

    public function test_items_are_reordered_and_moved_under_another_item(): void
    {
        $menu = Menu::factory()->for($this->tenant)->create();
        [$a, $b, $c] = MenuItem::factory()->for($menu)->count(3)->sequence(['sort' => 0], ['sort' => 1], ['sort' => 2])->create();
        $this->actingInPanel($this->editor, $this->tenant);

        $component = Livewire::test(MenuItems::class, ['record' => $menu->getRouteKey()])
            ->call('moveItem', $c->id, null, [$c->id, $a->id, $b->id]);

        $this->assertSame([$c->id, $a->id, $b->id], $menu->itemTree()->pluck('id')->all());

        $component->call('moveItem', $b->id, $a->id, [$b->id]);

        $this->assertSame($a->id, $b->fresh()->parent_id);
        $this->assertSame([$c->id, $a->id], $menu->itemTree()->pluck('id')->all());

        // Not under its own submenu.
        $component->call('moveItem', $a->id, $b->id, [$a->id]);

        $this->assertNull($a->fresh()->parent_id);
    }

    public function test_search_shows_matching_branches_and_ancestors(): void
    {
        $menu = Menu::factory()->for($this->tenant)->create();
        $schools = MenuItem::factory()->for($menu)->create(['title' => 'مدارس']);
        MenuItem::factory()->childOf($schools)->create(['title' => 'دبستان']);
        MenuItem::factory()->childOf($schools)->create(['title' => 'دبیرستان']);
        MenuItem::factory()->for($menu)->create(['title' => 'ارتباط با ما', 'link_type' => 'url', 'url' => '/contact']);
        $this->actingInPanel($this->editor, $this->tenant);

        Livewire::test(MenuItems::class, ['record' => $menu->getRouteKey()])
            ->set('search', 'دبستان')
            ->assertSee(['مدارس', 'دبستان'])
            ->assertDontSee('دبیرستان')
            ->assertDontSee('ارتباط با ما')
            ->set('search', 'مدارس')
            ->assertSee(['دبستان', 'دبیرستان'])
            ->set('search', '/contact')
            ->assertSee('ارتباط با ما')
            ->assertDontSee('مدارس')
            ->set('search', 'نام ناموجود')
            ->assertSee('آیتمی مطابق جست‌وجو پیدا نشد.');
    }

    public function test_filtered_results_cannot_be_reordered_by_dragging(): void
    {
        $menu = Menu::factory()->for($this->tenant)->create();
        [$first, $second] = MenuItem::factory()->for($menu)->count(2)->sequence(
            ['title' => 'مدارس', 'sort' => 0],
            ['title' => 'دوره‌ها', 'sort' => 1],
        )->create();
        $this->actingInPanel($this->editor, $this->tenant);

        Livewire::test(MenuItems::class, ['record' => $menu->getRouteKey()])
            ->set('search', 'دوره')
            ->assertDontSeeHtml('x-sortable-group="menu-items"')
            ->call('moveItem', $second->id, null, [$second->id])
            ->set('search', '')
            ->assertSeeHtml('x-sortable-group="menu-items"');

        $this->assertSame([$first->id, $second->id], $menu->itemTree()->pluck('id')->all());
        $this->assertSame(1, $second->fresh()->sort);
    }

    public function test_position_input_moves_an_item_among_all_its_siblings_even_during_search(): void
    {
        $menu = Menu::factory()->for($this->tenant)->create();
        $parent = MenuItem::factory()->for($menu)->create(['sort' => 8]);
        [$first, $second, $last] = MenuItem::factory()->childOf($parent)->count(3)->sequence(
            ['sort' => 3],
            ['sort' => 3],
            ['title' => 'دبیرستان', 'sort' => 11],
        )->create();
        $this->actingInPanel($this->editor, $this->tenant);

        $editLast = TestAction::make('editItem')->arguments(['item' => $last->id]);
        $editFirst = TestAction::make('editItem')->arguments(['item' => $first->id]);
        $page = Livewire::test(MenuItems::class, ['record' => $menu->getRouteKey()])
            ->set('search', 'دبیرستان')
            ->assertDontSee('ترتیب نمایش')
            ->mountAction($editLast)
            ->assertActionDataSet(['position' => 3])
            ->fillForm(['position' => '1', 'title' => 'دبیرستان جدید'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame([$last->id, $first->id, $second->id], $menu->itemTree()->sole()->children->modelKeys());
        $this->assertSame(8, $parent->fresh()->sort);
        $this->assertSame('دبیرستان جدید', $last->fresh()->title);

        $page->set('search', '')
            ->call('moveItem', $first->id, $parent->id, [$first->id, $last->id, $second->id])
            ->mountAction($editFirst)
            ->assertActionDataSet(['position' => 1])
            ->fillForm(['position' => '99'])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame([$last->id, $second->id, $first->id], $menu->itemTree()->sole()->children->modelKeys());
    }

    public function test_position_input_rejects_invalid_values_and_items_of_other_menus(): void
    {
        $menu = Menu::factory()->for($this->tenant)->create();
        $item = MenuItem::factory()->for($menu)->create(['sort' => 5]);
        $otherItem = MenuItem::factory()->for(Menu::factory()->for($this->tenant))->create(['sort' => 5]);
        $foreignItem = MenuItem::factory()->for(Menu::factory()->for($this->otherTenant))->create(['sort' => 5]);
        $this->actingInPanel($this->editor, $this->tenant);

        Livewire::test(MenuItems::class, ['record' => $menu->getRouteKey()])
            ->callAction(TestAction::make('editItem')->arguments(['item' => $item->id]), ['position' => '1.5', 'title' => 'ذخیره نشود'])
            ->assertHasActionErrors(['position']);

        foreach ([$otherItem, $foreignItem] as $unavailableItem) {
            Livewire::test(MenuItems::class, ['record' => $menu->getRouteKey()])
                ->mountAction(TestAction::make('editItem')->arguments(['item' => $unavailableItem->id]))
                ->assertNotFound();

            $this->assertDatabaseHas('site_menu_items', ['id' => $unavailableItem->id, 'sort' => 5]);
        }

        $this->assertDatabaseHas('site_menu_items', ['id' => $item->id, 'sort' => 5]);
        $this->assertSame($item->title, $item->fresh()->title);
    }

    public function test_items_of_another_menu_or_tenant_cannot_be_moved_or_changed(): void
    {
        $menu = Menu::factory()->for($this->tenant)->create();
        $own = MenuItem::factory()->for($menu)->create();
        $otherMenuItem = MenuItem::factory()->for(Menu::factory()->for($this->tenant))->create();
        $foreignItem = MenuItem::factory()->for(Menu::factory()->for($this->otherTenant))->create(['title' => 'خارجی']);
        $this->actingInPanel($this->editor, $this->tenant);

        Livewire::test(MenuItems::class, ['record' => $menu->getRouteKey()])
            ->call('moveItem', $otherMenuItem->id, $own->id, [$otherMenuItem->id])
            ->call('moveItem', $foreignItem->id, $own->id, [$foreignItem->id])
            ->call('moveItem', $own->id, $foreignItem->id, [$own->id]);

        foreach (['editItem', 'deleteItem'] as $action) {
            Livewire::test(MenuItems::class, ['record' => $menu->getRouteKey()])
                ->mountAction(TestAction::make($action)->arguments(['item' => $foreignItem->id]))
                ->assertNotFound();
        }

        $this->assertNull($otherMenuItem->fresh()->parent_id);
        $this->assertSame($foreignItem->menu_id, MenuItem::withoutTenantScope()->find($foreignItem->id)->menu_id);
        $this->assertNull(MenuItem::withoutTenantScope()->find($foreignItem->id)->parent_id);
        $this->assertNull($own->fresh()->parent_id);
        $this->assertModelExists($menu);
    }

    public function test_update_permission_in_the_selected_branch_does_not_authorize_changes_to_a_menu_in_another_branch(): void
    {
        $this->roleWithPermissions('menu_viewer', ['ViewAny:Menu', 'View:Menu']);
        $this->makeStaff($this->editor, $this->otherTenant);
        $this->grantRole($this->editor, $this->otherTenant, 'menu_viewer');
        $menu = Menu::factory()->for($this->otherTenant)->create();
        [$a, $b] = MenuItem::factory()->for($menu)->count(2)->sequence(['sort' => 0], ['sort' => 1])->create();
        $this->actingInPanel($this->editor, $this->tenant);

        Livewire::test(ListMenus::class)
            ->assertCanSeeTableRecords([$menu])
            ->assertActionHidden(TestAction::make('edit')->table($menu))
            ->assertActionHidden(TestAction::make('delete')->table($menu));

        Livewire::test(MenuItems::class, ['record' => $menu->getRouteKey()])
            ->assertActionHidden('addItem')
            ->assertDontSee('ترتیب نمایش')
            ->call('moveItem', $b->id, $a->id, [$b->id])
            ->assertForbidden();

        Livewire::test(MenuItems::class, ['record' => $menu->getRouteKey()])
            ->assertActionHidden(TestAction::make('editItem')->arguments(['item' => $b->id]));

        $this->assertNull($b->fresh()->parent_id);
        $this->assertSame(1, $b->fresh()->sort);
    }

    public function test_staff_without_menu_permissions_cannot_open_the_list(): void
    {
        $teacher = User::factory()->create();
        $this->makeStaff($teacher, $this->tenant);

        $this->actingAs($teacher)->get(MenuResource::getUrl('index', tenant: $this->tenant))->assertForbidden();
    }
}
