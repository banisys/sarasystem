<?php

namespace App\Filament\Resources\Pages;

use App\Support\CategoryTree;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\Enums\ActionStatus;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

abstract class ListCategoryTree extends Page
{
    abstract protected function categoryTree(): CategoryTree;

    abstract protected function nodeCaption(Model $record): string;

    abstract protected function linkedItemLabel(): string;

    protected function nodeDetails(Model $record): ?string
    {
        return null;
    }

    #[Url]
    public string $search = '';

    public function getTitle(): string
    {
        return static::getResource()::getTitleCasePluralModelLabel();
    }

    public function getBreadcrumb(): ?string
    {
        return __('filament-panels::resources/pages/list-records.breadcrumb');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.category-tree')
                ->viewData(function (): array {
                    $tree = $this->categoryTree();
                    $visibleIds = $tree->matchingIds(trim($this->search));

                    return [
                        'tree' => $tree,
                        'visibleIds' => $visibleIds,
                        'nodeCaption' => $this->nodeCaption(...),
                        'nodeDetails' => $this->nodeDetails(...),
                        'canCreate' => static::getResource()::canCreate(),
                        'canDrag' => $visibleIds === null,
                    ];
                }),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [$this->createAction()];
    }

    public function createAction(): CreateAction
    {
        return CreateAction::make()
            ->label(fn (array $arguments): string => isset($arguments['parent']) ? 'افزودن زیردسته' : 'افزودن دسته')
            ->icon(Heroicon::OutlinedPlus)
            ->schema(static::getResource()::form(...))
            ->mountUsing(function (Schema $schema, array $arguments): void {
                $schema->fill();

                if (isset($arguments['parent'])) {
                    $schema->fillPartially(['parent_id' => $this->categoryOrFail($arguments['parent'])->id], ['parent_id']);
                }
            })
            ->using($this->saveCategory(...));
    }

    public function editAction(): EditAction
    {
        return EditAction::make()
            ->record(fn (array $arguments): Model => $this->categoryOrFail($arguments['category'] ?? null))
            ->authorize(fn (Model $record): bool => static::getResource()::canEdit($record)
                || static::getResource()::canDelete($record))
            ->schema(fn (Schema $schema): Schema => $schema->components([
                ...static::getResource()::form($schema)->getComponents(withHidden: true),
                TextInput::make('display_position')
                    ->label('ترتیب نمایش')
                    ->helperText('عدد ۱ دسته را به ابتدای همین سطح می‌برد.')
                    ->integer()
                    ->minValue(1)
                    ->required(),
            ]))
            ->mutateRecordDataUsing(fn (array $data, Model $record): array => [
                ...$data,
                'display_position' => array_search($record->getKey(), $this->siblingIds($record, $record->parent_id), true) + 1,
            ])
            ->disabledForm(fn (Model $record): bool => ! static::getResource()::canEdit($record))
            ->modalSubmitAction(fn (Action $action, Model $record): Action|false => static::getResource()::canEdit($record) ? $action : false)
            ->extraModalFooterActions([$this->deleteCategoryAction()])
            ->before(fn (Model $record) => abort_unless(static::getResource()::canEdit($record), 403))
            ->using($this->saveCategory(...));
    }

    /** @param list<int|string> $orderedIds */
    public function moveCategory(int|string $categoryId, int|string|null $parentId, array $orderedIds): void
    {
        $category = $this->categoryOrFail($categoryId);
        abort_unless(static::getResource()::canEdit($category), 403);

        if (trim($this->search) !== '') {
            return;
        }

        $category->getConnection()->transaction(function () use ($category, $parentId, $orderedIds): void {
            $category->lockCategoryTree();
            $category = $this->categoryOrFail($category->getKey());
            $parentId = $parentId === null ? null : $this->categoryOrFail($parentId)->getKey();

            if ($parentId !== null && in_array($parentId, $this->categoryTree()->branchIds($category->getKey()), true)) {
                return;
            }

            $destination = $this->siblingIds($category, $parentId);
            if ($category->parent_id !== $parentId) {
                $destination[] = $category->getKey();
            }

            $orderedIds = array_map(fn (mixed $id): int|false => filter_var($id, FILTER_VALIDATE_INT), $orderedIds);
            $submitted = array_values($orderedIds);
            sort($submitted);
            sort($destination);

            if ($submitted !== $destination) {
                return;
            }

            $category->parent_id = $parentId;
            $category->save();
            $this->saveSiblingOrder($category, $orderedIds);
        });
    }

    private function deleteCategoryAction(): DeleteAction
    {
        return DeleteAction::make()
            ->label('حذف دسته')
            ->cancelParentActions(fn (DeleteAction $action): bool => $action->getStatus() === ActionStatus::Success)
            ->modalDescription("برای حذف، ابتدا {$this->linkedItemLabel()}‌ها و زیردسته‌های این دسته را به جای دیگری منتقل کنید.")
            ->failureNotificationTitle("دسته‌ای که {$this->linkedItemLabel()} یا زیردسته دارد قابل حذف نیست.")
            ->using(function (Model $record): ?bool {
                try {
                    return $record->getConnection()->transaction(function () use ($record): ?bool {
                        $record->lockCategoryTree();

                        return $record->delete();
                    });
                } catch (QueryException $exception) {
                    if (! in_array($exception->getCode(), ['23001', '23503'], true)) {
                        throw $exception;
                    }

                    return false;
                }
            });
    }

    private function saveCategory(Action $action, array $data, ?Model $record = null): Model
    {
        $model = $this->getModel();
        $record ??= new $model;

        try {
            return $record->getConnection()->transaction(function () use ($record, $data): Model {
                $record->lockCategoryTree();
                $record = $record->exists ? $this->categoryOrFail($record->getKey()) : $record;
                $position = isset($data['display_position']) ? (int) $data['display_position'] : null;
                unset($data['display_position']);

                $record->fill($data)->save();
                $siblings = $this->siblingIds($record, $record->parent_id);
                $currentIndex = array_search($record->getKey(), $siblings, true);
                $newIndex = min($position ?? count($siblings), count($siblings)) - 1;

                if ($currentIndex !== $newIndex) {
                    array_splice($siblings, $currentIndex, 1);
                    array_splice($siblings, $newIndex, 0, [$record->getKey()]);
                    $this->saveSiblingOrder($record, $siblings);
                }

                return $record;
            });
        } catch (ValidationException $exception) {
            $errors = [];
            foreach ($exception->errors() as $field => $messages) {
                $errors["mountedActions.{$action->getNestingIndex()}.data.{$field}"] = $messages;
            }

            throw ValidationException::withMessages($errors);
        }
    }

    /** @return list<int> */
    private function siblingIds(Model $record, ?int $parentId): array
    {
        return $record->newQuery()->where('parent_id', $parentId)
            ->orderBy('position')->orderBy('title')->orderBy('id')->pluck('id')->all();
    }

    /** @param list<int> $orderedIds */
    private function saveSiblingOrder(Model $record, array $orderedIds): void
    {
        foreach (array_values($orderedIds) as $position => $id) {
            $record->newQuery()->whereKey($id)->where('parent_id', $record->parent_id)
                ->where('position', '!=', $position)->update(['position' => $position]);
        }
    }

    private function categoryOrFail(mixed $value): Model
    {
        $id = filter_var($value, FILTER_VALIDATE_INT);
        abort_if($id === false, 404);

        return $this->getModel()::query()->findOrFail($id);
    }
}
