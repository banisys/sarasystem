<?php

namespace Modules\Site\Filament\Resources\SiteMenus\Pages;

use App\Models\Scopes\TenantScope;
use Closure;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Url;
use Modules\Site\Filament\Resources\SiteMenus\MenuResource;
use Modules\Site\Filament\Resources\SiteMenus\Schemas\MenuItemForm;
use Modules\Site\Models\Menu;
use Modules\Site\Models\MenuItem;

/**
 * A menu's items as a tree (ADR 0012): add / edit / delete in modals, drag
 * to reorder or to move under another item. Needs Update:Menu to change.
 */
class MenuItems extends ViewRecord
{
    protected static string $resource = MenuResource::class;

    #[Url]
    public string $search = '';

    public function getTitle(): string|Htmlable
    {
        return "آیتم‌های منوی «{$this->getRecord()->title}»";
    }

    public function getBreadcrumb(): string
    {
        return 'آیتم‌ها';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('site::filament.menu-tree')
                ->viewData(function (): array {
                    $items = $this->menu()->itemTree();
                    $search = trim($this->search);
                    $canEdit = $this->canEditItems();

                    return [
                        'items' => $search === '' ? $items : $this->filterItems($items, $search),
                        'isSearching' => $search !== '',
                        'canEdit' => $canEdit,
                        'canReorder' => $canEdit && $search === '',
                    ];
                }),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [$this->addItemAction()->color('gray')];
    }

    /**
     * Arguments: `parent` (item id) to add under an item, none for the top level.
     */
    public function addItemAction(): Action
    {
        return Action::make('addItem')
            ->label(fn (array $arguments): string => isset($arguments['parent']) ? 'افزودن زیرمنو' : 'افزودن آیتم')
            ->icon(Heroicon::OutlinedPlus)
            ->visible(fn (): bool => $this->canEditItems())
            ->schema(fn (Schema $schema): Schema => MenuItemForm::configure($schema, $this->menu()))
            ->action(fn (array $data, array $arguments) => $this->updateItems(function () use ($data, $arguments): void {
                $parent = isset($arguments['parent']) ? $this->itemOrFail($arguments['parent']) : null;

                $this->menu()->items()->create([
                    ...MenuItemForm::prepareData($data),
                    'tenant_id' => $this->menu()->tenant_id,
                    'parent_id' => $parent?->id,
                    'sort' => ($this->menu()->items()->where('parent_id', $parent?->id)->max('sort') ?? -1) + 1,
                ]);
            }));
    }

    /**
     * Arguments: `item` (id).
     */
    public function editItemAction(): Action
    {
        return Action::make('editItem')
            ->label('ویرایش آیتم')
            ->visible(fn (): bool => $this->canEditItems())
            ->authorize(fn (): bool => $this->canEditItems())
            ->record(fn (array $arguments): MenuItem => $this->itemOrFail($arguments['item'] ?? null))
            ->schema(fn (Schema $schema): Schema => MenuItemForm::configure($schema, $this->menu(), withPosition: true))
            ->fillForm(fn (MenuItem $record): array => [
                ...$record->attributesToArray(),
                'position' => array_search($record->id, $this->siblingIds($record), true) + 1,
            ])
            ->action(fn (array $data, MenuItem $record) => $this->updateItems(function () use ($data, $record): void {
                $item = $this->itemOrFail($record->id);
                $position = (int) $data['position'];
                unset($data['position']);

                $item->update(MenuItemForm::prepareData($data));
                $this->setItemPosition($item, $position);
            }));
    }

    /**
     * Arguments: `item` (id). Its submenu goes with it (foreign key cascade).
     */
    public function deleteItemAction(): Action
    {
        return Action::make('deleteItem')
            ->label('حذف آیتم')
            ->color('danger')
            ->visible(fn (): bool => $this->canEditItems())
            ->requiresConfirmation()
            ->modalHeading(fn (MenuItem $record): string => "حذف «{$record->title}»")
            ->modalDescription('زیرمنوی این آیتم هم حذف می‌شود.')
            ->record(fn (array $arguments): MenuItem => $this->itemOrFail($arguments['item'] ?? null))
            ->action(fn (MenuItem $record) => $this->updateItems(fn () => $record->delete()));
    }

    private function setItemPosition(MenuItem $item, int $position): void
    {
        $orderedIds = $this->siblingIds($item);
        $currentIndex = array_search($item->id, $orderedIds, true);
        $newIndex = min($position, count($orderedIds)) - 1;

        if ($currentIndex === $newIndex) {
            return;
        }

        array_splice($orderedIds, $currentIndex, 1);
        array_splice($orderedIds, $newIndex, 0, [$item->id]);
        $this->saveItemOrder($item->parent_id, $orderedIds);
    }

    /**
     * Called by the tree (SortableJS) after a drop: the item now sits in the
     * list of $parentId (null = top level), whose items are now in the
     * order of $orderedIds. Ids from another menu are ignored.
     *
     * @param  list<int|string>  $orderedIds
     */
    public function moveItem(int|string $itemId, int|string|null $parentId, array $orderedIds): void
    {
        abort_unless($this->canEditItems(), 403);

        if (trim($this->search) !== '') {
            return;
        }

        $this->updateItems(function () use ($itemId, $parentId, $orderedIds): void {
            $item = $this->findItem($itemId);
            $parent = filled($parentId) ? $this->findItem($parentId) : null;

            if ($item === null || (filled($parentId) && $parent === null)) {
                return;
            }

            if ($parent && ($parent->id === $item->id || in_array($parent->id, $item->descendantIds(), true))) {
                return;
            }

            $item->update(['parent_id' => $parent?->id]);
            $this->saveItemOrder($parent?->id, $orderedIds);
        });
    }

    /** @param list<int|string> $orderedIds */
    private function saveItemOrder(?int $parentId, array $orderedIds): void
    {
        foreach (array_values($orderedIds) as $sort => $id) {
            $this->menu()->items()->whereKey($id)->where('parent_id', $parentId)
                ->where('sort', '!=', $sort)->update(['sort' => $sort]);
        }
    }

    /**
     * Serialize changes to the menu's sibling lists.
     *
     * @template TResult
     *
     * @param  Closure(): TResult  $update
     * @return TResult
     */
    private function updateItems(Closure $update): mixed
    {
        abort_unless($this->canEditItems(), 403);

        return $this->menu()->tenant->execute(fn (): mixed => DB::transaction(function () use ($update): mixed {
            Menu::query()->lockForUpdate()->findOrFail($this->menu()->id);

            return $update();
        }));
    }

    /** @return list<int> */
    private function siblingIds(MenuItem $item): array
    {
        return $this->itemsInMenu()->where('parent_id', $item->parent_id)
            ->orderBy('sort')->orderBy('id')->pluck('id')->all();
    }

    /**
     * Keep a matching item's full branch and show the ancestors of deeper matches.
     *
     * @param  Collection<int, MenuItem>  $items
     * @return Collection<int, MenuItem>
     */
    private function filterItems(Collection $items, string $search): Collection
    {
        return $items->filter(function (MenuItem $item) use ($search): bool {
            if (mb_stripos($item->title, $search) !== false || mb_stripos($item->targetLabel(), $search) !== false) {
                return true;
            }

            $children = $this->filterItems($item->children, $search);
            $item->setRelation('children', $children);

            return $children->isNotEmpty();
        });
    }

    private function menu(): Menu
    {
        /** @var Menu */
        return $this->getRecord();
    }

    private function findItem(mixed $id): ?MenuItem
    {
        return filled($id) ? $this->itemsInMenu()->find($id) : null;
    }

    /** @return HasMany<MenuItem, Menu> */
    private function itemsInMenu(): HasMany
    {
        $menu = $this->menu();

        return $menu->items()->withoutGlobalScope(TenantScope::class)->where('site_menu_items.tenant_id', $menu->tenant_id);
    }

    /**
     * Without a record of its own, an action would fall back to the page's
     * record (the menu itself).
     */
    private function itemOrFail(mixed $id): MenuItem
    {
        return $this->findItem($id) ?? abort(404);
    }

    private function canEditItems(): bool
    {
        return MenuResource::canEdit($this->getRecord());
    }
}
