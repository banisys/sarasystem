<?php

namespace Modules\Student\Filament\Resources\Students\Tables;

use App\Filament\Support\PersonRecordActions;
use App\Filament\Support\TextFilter;
use App\Support\Identifiers;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Modules\Student\Enums\StudentStatus;
use Modules\Student\Filament\Resources\Students\Pages\ViewStudentRelation;
use Modules\Student\Filament\Resources\Students\StudentResource;
use Modules\Student\Models\Student;

class StudentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user'))
            ->columns([
                TextColumn::make('user.name')
                    ->label('نام'),
                TextColumn::make('user.national_code')
                    ->label('کد ملی')
                    ->copyable(),
                TextColumn::make('user.mobile')
                    ->label('موبایل')
                    ->copyable(),
                TextColumn::make('student_code')
                    ->label('کد '.config('sarasystem.learner_label'))
                    ->placeholder('—')
                    ->copyable(),
                TextColumn::make('status')
                    ->label('وضعیت')
                    ->badge(),
                TextColumn::make('enrolled_at')
                    ->label('تاریخ ثبت‌نام')
                    ->jalaliDate()
                    ->sortable(),
                TextColumn::make('left_at')
                    ->label('تاریخ خروج')
                    ->jalaliDate()
                    ->placeholder('—')
                    ->toggledHiddenByDefault(),
            ])
            ->filters([
                Filter::make('person')
                    ->schema([TextInput::make('value')->label('نام، کد ملی یا موبایل')])
                    ->query(function (Builder $query, array $data): void {
                        $value = Identifiers::toLatinDigits(trim((string) ($data['value'] ?? '')));

                        if ($value !== '') {
                            $query->whereHas('user', fn (Builder $user) => $user
                                ->whereLike('name', "%{$value}%")
                                ->orWhereLike('national_code', "%{$value}%")
                                ->orWhereLike('mobile', "%{$value}%"));
                        }
                    }),
                TextFilter::make('student_code')->label('کد '.config('sarasystem.learner_label')),
                SelectFilter::make('status')
                    ->label('وضعیت')
                    ->options(StudentStatus::class),
            ])
            ->recordActions([
                ViewAction::make()
                    ->label('اطلاعات')
                    ->icon(Heroicon::OutlinedInformationCircle)
                    ->modal()
                    ->modalHeading(fn (Student $record): string => trim('اطلاعات '.$record->user?->name)),
                ...self::relationActions(),
                EditAction::make(),
                // From other modules, e.g. the sessions of their classes (ADR 0048).
                ...PersonRecordActions::for(PersonRecordActions::LEARNER),
            ]);
    }

    /** @return list<Action> */
    private static function relationActions(): array
    {
        $actions = [];

        foreach (StudentResource::getRelations() as $manager) {
            $actions[] = Action::make('view_'.$manager::getRelationshipName())
                ->label(fn (Student $record): string => $manager::getTitle($record, ViewStudentRelation::class))
                ->icon(fn (Student $record): string|BackedEnum|Htmlable => $manager::getIcon($record, ViewStudentRelation::class) ?? Heroicon::OutlinedFolder)
                ->color('gray')
                ->visible(fn (Student $record): bool => StudentResource::canView($record)
                    && $manager::canViewForRecord($record, ViewStudentRelation::class))
                ->url(fn (Student $record): string => StudentResource::getUrl('viewRelation', [
                    'record' => $record,
                    'relationship' => Str::kebab($manager::getRelationshipName()),
                ]));
        }

        return $actions;
    }
}
