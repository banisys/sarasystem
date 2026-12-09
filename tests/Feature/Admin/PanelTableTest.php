<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\ManageModules;
use App\Filament\Resources\Tenants\Pages\ManageTenants;
use App\Filament\Resources\Users\Pages\ListUsers;
use App\Filament\Support\PanelTable;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\ActionGroup;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Enums\RecordActionsPosition;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class PanelTableTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    public function test_row_actions_are_one_dropdown_in_the_first_column(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        foreach ([ListUsers::class, ManageTenants::class] as $page) {
            $table = Livewire::test($page)->instance()->getTable();

            $this->assertInstanceOf(PanelTable::class, $table);
            $this->assertSame(RecordActionsPosition::BeforeColumns, $table->getRecordActionsPosition());
            $this->assertCount(1, $table->getRecordActions());
            $this->assertInstanceOf(ActionGroup::class, $table->getRecordActions()[0]);
            $this->assertArrayHasKey('edit', $table->getFlatRecordActions());
            $this->assertArrayHasKey('toggleTableRowPin', $table->getFlatRecordActions());
        }
    }

    public function test_the_first_column_is_the_row_number(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        $table = Livewire::test(ListUsers::class)->instance()->getTable();

        $this->assertSame('rowNumber', array_key_first($table->getColumns()));
    }

    public function test_timestamps_are_visible_sortable_and_not_duplicated(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        foreach ([ListUsers::class, ManageTenants::class] as $page) {
            $table = Livewire::test($page)->instance()->getTable();

            foreach (['created_at', 'updated_at'] as $name) {
                $column = $table->getColumn($name);

                $this->assertTrue($column->isVisible());
                $this->assertFalse($column->isToggledHidden());
                $this->assertTrue($column->isSortable());
                $this->assertCount(1, array_filter($table->getColumnsLayout(), fn ($component): bool => $component->getName() === $name));
            }
        }
    }

    public function test_timestamps_sort_in_both_directions_without_showing_another_tenants_users(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $older = User::factory()->create(['created_at' => '2026-01-01 09:00:00', 'updated_at' => '2026-03-01 09:00:00']);
        $newer = User::factory()->create(['created_at' => '2026-02-01 09:00:00', 'updated_at' => '2026-02-01 09:00:00']);
        $outsider = User::factory()->create();
        $this->makeStaff($older, $tenant);
        $this->makeStaff($newer, $tenant);
        $this->makeStaff($outsider, Tenant::factory()->create());

        Livewire::test(ListUsers::class)
            ->sortTable('created_at', 'asc')
            ->assertCanSeeTableRecords([$older, $newer], inOrder: true)
            ->assertCanNotSeeTableRecords([$outsider])
            ->sortTable('created_at', 'desc')
            ->assertCanSeeTableRecords([$newer, $older], inOrder: true)
            ->sortTable('updated_at', 'asc')
            ->assertCanSeeTableRecords([$newer, $older], inOrder: true)
            ->sortTable('updated_at', 'desc')
            ->assertCanSeeTableRecords([$older, $newer], inOrder: true);
    }

    public function test_default_order_uses_descending_ids_even_when_timestamps_are_in_reverse_order(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $first = User::factory()->create(['name' => 'Alpha', 'created_at' => '2026-03-01 09:00:00']);
        $second = User::factory()->create(['name' => 'Zulu', 'created_at' => '2026-01-01 09:00:00']);
        $outsider = User::factory()->create();
        $this->makeStaff($first, $tenant);
        $this->makeStaff($second, $tenant);
        $this->makeStaff($outsider, Tenant::factory()->create());

        Livewire::test(ListUsers::class)
            ->assertCanSeeTableRecords([$second, $first], inOrder: true)
            ->assertCanNotSeeTableRecords([$outsider])
            ->sortTable('name', 'asc')
            ->assertCanSeeTableRecords([$first, $second], inOrder: true);
    }

    public function test_array_backed_tables_do_not_show_database_timestamps(): void
    {
        $tenant = Tenant::factory()->create(['is_primary' => true]);
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        $table = Livewire::test(ManageModules::class)->instance()->getTable();

        $this->assertFalse($table->getColumn('created_at')->isVisible());
        $this->assertFalse($table->getColumn('updated_at')->isVisible());
    }

    public function test_pins_move_records_from_later_pages_to_the_top_and_respect_sorting_and_filters(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $older = User::factory()->create(['name' => 'Pinned row']);
        $newer = User::factory()->count(10)->create(['name' => 'Other row']);
        $newer->prepend($older)->each(fn (User $user) => $this->makeStaff($user, $tenant));
        $pin = TestAction::make('toggleTableRowPin')->table($older);

        Livewire::test(ListUsers::class)
            ->set('tableRecordsPerPage', 10)
            ->assertCanNotSeeTableRecords([$older])
            ->call('setPage', 2)
            ->assertCanSeeTableRecords([$older])
            ->assertActionHasLabel($pin, 'سنجاق کردن')
            ->callAction($pin)
            ->assertCanSeeTableRecords([$older, $newer->last()], inOrder: true)
            ->assertActionHasLabel($pin, 'برداشتن سنجاق');

        Livewire::test(ListUsers::class)
            ->sortTable('name', 'asc')
            ->assertCanSeeTableRecords([$older, $newer->last()], inOrder: true)
            ->filterTable('name', ['value' => 'Other row'])
            ->assertCanNotSeeTableRecords([$older])
            ->resetTableFilters()
            ->callAction($pin)
            ->assertCanSeeTableRecords([$newer->last()])
            ->assertCanNotSeeTableRecords([$older])
            ->call('setPage', 2)
            ->assertActionHasLabel($pin, 'سنجاق کردن');

        $this->assertDatabaseCount('table_row_pins', 0);
    }

    public function test_pins_are_private_to_the_user_and_branch_and_require_an_accessible_row(): void
    {
        $tenant = Tenant::factory()->create();
        $otherBranch = Tenant::factory()->create();
        $firstViewer = User::factory()->create();
        $secondViewer = User::factory()->create();
        $shared = User::factory()->create();
        $foreign = User::factory()->create();
        $this->roleWithPermissions('user_reader', ['ViewAny:User', 'View:User']);

        foreach ([$tenant, $otherBranch] as $branch) {
            $this->makeStaff($shared, $branch);
            $this->makeStaff($firstViewer, $branch);
            $this->grantRole($firstViewer, $branch, 'user_reader');
        }

        $this->makeStaff($secondViewer, $tenant);
        $this->grantRole($secondViewer, $tenant, 'user_reader');
        $this->makeStaff($foreign, $otherBranch);
        $pin = TestAction::make('toggleTableRowPin')->table($shared);

        $this->actingInPanel($firstViewer, $tenant);
        Livewire::test(ListUsers::class)
            ->callAction($pin)
            ->assertActionHasLabel($pin, 'برداشتن سنجاق')
            ->call('mountAction', 'toggleTableRowPin', [], ['table' => true, 'recordKey' => (string) $foreign->getKey()])
            ->assertSet('mountedActions', []);
        $this->assertDatabaseCount('table_row_pins', 1);

        $this->actingInPanel($secondViewer, $tenant);
        Livewire::test(ListUsers::class)->assertActionHasLabel($pin, 'سنجاق کردن');

        $this->actingInPanel($firstViewer, $otherBranch);
        Livewire::test(ListUsers::class)->assertActionHasLabel($pin, 'سنجاق کردن');
    }

    public function test_array_backed_rows_can_be_pinned_by_their_string_keys(): void
    {
        $tenant = Tenant::factory()->create(['is_primary' => true]);
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);
        $page = Livewire::test(ManageModules::class);
        $key = $page->instance()->getTable()->getRecords()->keys()->last();
        $pin = TestAction::make('toggleTableRowPin')->table($key);

        $page->callAction($pin)->assertActionHasLabel($pin, 'برداشتن سنجاق');

        $records = Livewire::test(ManageModules::class)->instance()->getTable()->getRecords();
        $this->assertSame($key, $records->keys()->first());
    }

    public function test_clicking_a_row_does_nothing(): void
    {
        $tenant = Tenant::factory()->create();
        $admin = User::factory()->superAdmin()->create();
        $this->actingInPanel($admin, $tenant);

        $table = Livewire::test(ListUsers::class)->instance()->getTable();

        $this->assertNull($table->getRecordUrl($admin));
        $this->assertNull($table->getRecordAction($admin));
    }

    public function test_panel_wide_table_defaults_still_apply(): void
    {
        $tenant = Tenant::factory()->create();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        $table = Livewire::test(ListUsers::class)->instance()->getTable();

        $this->assertSame(FiltersLayout::BeforeContentCollapsible, $table->getFiltersLayout());
        $this->assertSame(25, $table->getDefaultPaginationPageOption());
    }

    public function test_tables_have_no_search_box(): void
    {
        $tenant = Tenant::factory()->create();
        $tenant->makePrimary();
        $this->actingInPanel(User::factory()->superAdmin()->create(), $tenant);

        foreach ([ListUsers::class, ManageTenants::class] as $page) {
            $this->assertFalse(Livewire::test($page)->instance()->getTable()->isSearchable());
        }
    }

    public function test_top_bar_has_no_global_search(): void
    {
        $this->assertNull(Filament::getPanel('admin')->getGlobalSearchProvider());
    }
}
