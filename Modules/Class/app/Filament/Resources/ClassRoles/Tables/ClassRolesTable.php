<?php

namespace Modules\Class\Filament\Resources\ClassRoles\Tables;

use App\Models\Role;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Modules\Class\Enums\SessionKind;
use Modules\Class\Models\ClassRole;

class ClassRolesTable
{
    public static function configure(Table $table): Table
    {
        // Read once for all rows.
        $roleNames = fn (): array => once(fn (): array => Role::query()->get()->mapWithKeys(fn (Role $role): array => [$role->getKey() => $role->display_name])->all());

        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount('members'))
            ->reorderable('sort')
            ->defaultSort('sort')
            ->columns([
                TextColumn::make('title')
                    ->label('عنوان'),
                TextColumn::make('is_attendee')
                    ->label('نوع')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'شرکت‌کننده' : 'کادر کلاس')
                    ->color(fn (bool $state): string => $state ? 'gray' : 'info'),
                ...array_map(fn (SessionKind $kind): TextColumn => TextColumn::make('activities_'.$kind->value)
                    ->label($kind->classLabel())
                    ->state(fn (ClassRole $record): array => $record->activitySummary($kind))
                    ->badge()
                    ->color('gray')
                    ->limitList(3)
                    ->expandableLimitedList()
                    ->placeholder('—'), SessionKind::ofClasses()),
                TextColumn::make('allowed_role_ids')
                    ->label('فقط دارندگان')
                    ->badge()
                    ->state(fn (ClassRole $record): array => array_values(array_intersect_key($roleNames(), array_flip($record->allowed_role_ids))))
                    ->placeholder('همه'),
                TextColumn::make('members_count')
                    ->label('تعداد اعضا'),
            ])
            ->recordActions([
                EditAction::make()->modalWidth(Width::ThreeExtraLarge),
                DeleteAction::make()
                    ->visible(fn (ClassRole $record): bool => $record->members_count === 0)
                    ->modalDescription('نقشی که کسی در کلاسی دارد حذف نمی‌شود.'),
            ]);
    }
}
