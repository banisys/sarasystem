<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\ColumnGroup;
use Filament\Tables\Columns\Layout\Component as ColumnLayoutComponent;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * The panel's table, bound in place of Filament's (AdminPanelProvider), so
 * every table behaves the same without each resource opting in:
 *
 * - Row actions sit in one dropdown in the first column. Actions a table
 *   passes ungrouped are wrapped in an ActionGroup; groups are kept as given.
 * - Clicking a row does nothing (no record URL or record action), so cell
 *   text can be selected and copied. Opening a record goes through the
 *   actions dropdown.
 * - The first data column is the row's number («ردیف»), continuing across
 *   pages. Tables built on a columns layout (stacks, splits) don't get it.
 * - Creation and update timestamps are visible, sortable Jalali date-times.
 * - Users can pin rows to the top of each table.
 */
class PanelTable extends Table
{
    use PinsTableRows;

    /**
     * @param  array<Column | ColumnLayoutComponent | ColumnGroup>  $components
     */
    public function columns(array $components): static
    {
        $hasLayout = collect($components)->contains(fn ($component): bool => $component instanceof ColumnLayoutComponent);

        parent::columns($hasLayout ? $components : [
            TextColumn::make('rowNumber')->label('ردیف')->rowIndex()->extraHeaderAttributes(['style' => 'width: 1%']),
            ...$components,
        ]);

        foreach (['created_at' => 'تاریخ ایجاد', 'updated_at' => 'آخرین ویرایش'] as $name => $label) {
            $column = $this->getColumn($name);

            if (! $column) {
                $column = TextColumn::make($name)
                    ->visible(function () use ($name): bool {
                        $modelClass = $this->getModel();

                        if (! $modelClass) {
                            return false;
                        }

                        $model = new $modelClass;

                        return $model->usesTimestamps()
                            && in_array($name, [$model->getCreatedAtColumn(), $model->getUpdatedAtColumn()], true);
                    });

                $this->pushColumns([$column]);
            }

            $column->label($label)->sortable()->toggleable(isToggledHiddenByDefault: false);

            if ($column instanceof TextColumn) {
                $column->jalaliDate()
                    ->description(fn (TextColumn $column, mixed $state): ?string => filled($state)
                        ? Carbon::parse($state)->setTimezone($column->getTimezone())->format('H:i')
                        : null)
                    ->width('1%');
            }
        }

        return $this;
    }

    /**
     * @param  array<Action | ActionGroup> | ActionGroup  $actions
     */
    public function pushRecordActions(array|ActionGroup $actions): static
    {
        $actions = Arr::wrap($actions);

        $ungrouped = array_values(array_filter($actions, fn ($action): bool => ! $action instanceof ActionGroup));

        if ($ungrouped !== []) {
            $actions = [
                ...array_filter($actions, fn ($action): bool => $action instanceof ActionGroup),
                ActionGroup::make($ungrouped),
            ];
        }

        foreach ($actions as $group) {
            $group->extraDropdownAttributes([
                'x-on:pointerenter.capture' => <<<'JS'
                    if ($event.pointerType === 'mouse' && $event.target === getTrigger() && !isOpen) {
                        open($event)
                    }
                    JS,
                'x-on:pointerleave.self.debounce.200ms' => <<<'JS'
                    if ($event.pointerType === 'mouse' && isOpen && !$el.matches(':hover') && !$refs.panel.matches(':focus-within')) {
                        close()
                    }
                    JS,
            ], merge: true);
        }

        return parent::pushRecordActions($actions);
    }

    public function getRecordActionsPosition(): RecordActionsPosition
    {
        return $this->evaluate($this->recordActionsPosition)
            ?? (($this->getContentGrid() || $this->hasColumnsLayout()) ? RecordActionsPosition::AfterContent : RecordActionsPosition::BeforeColumns);
    }

    /**
     * @param  Model | array<string, mixed>  $record
     */
    public function getRecordUrl(Model|array $record): ?string
    {
        return null;
    }

    /**
     * @param  Model | array<string, mixed>  $record
     */
    public function getRecordAction(Model|array $record): ?string
    {
        return null;
    }
}
