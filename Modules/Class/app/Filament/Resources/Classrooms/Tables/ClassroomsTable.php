<?php

namespace Modules\Class\Filament\Resources\Classrooms\Tables;

use App\Filament\Support\TextFilter;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Class\Filament\Actions\ScoreBookAction;
use Modules\Class\Filament\Resources\Classrooms\ClassroomResource;
use Modules\Class\Filament\Resources\Classrooms\Schemas\ClassroomForm;
use Modules\Class\Filament\Resources\Classrooms\Schemas\ClassroomInfolist;
use Modules\Class\Models\ClassMember;
use Modules\Class\Models\Classroom;
use Modules\Class\Models\Term;
use Modules\Class\Support\ClassroomExtensions;

class ClassroomsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query
                ->with(['term', 'parent', 'members' => fn ($members) => $members->current()->with('classRole')])
                ->withCount(['children', 'members']))
            ->columns([
                TextColumn::make('title')
                    ->label('عنوان')
                    ->description(fn (Classroom $record): ?string => $record->parent ? 'زیرکلاسِ '.$record->parent->title : null)
                    ->sortable(),
                TextColumn::make('code')
                    ->label('کد')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('term.title')
                    ->label('ترم')
                    ->placeholder('—'),
                // Columns other modules add, e.g. the grade (ADR 0031).
                ...ClassroomExtensions::components('columns'),
                TextColumn::make('attendees')
                    ->label('شرکت‌کنندگان')
                    ->state(fn (Classroom $record): string => $record->members->filter(fn (ClassMember $member): bool => $member->classRole->is_attendee)->count()
                        .($record->capacity !== null ? ' / '.$record->capacity : '')),
                IconColumn::make('is_active')
                    ->label('فعال')
                    ->boolean(),
            ])
            ->filters([
                TextFilter::make('title')->label('عنوان'),
                SelectFilter::make('term_id')
                    ->label('ترم')
                    ->options(fn (): array => Term::definedTerms()->orderByDesc('starts_on')->pluck('title', 'id')->all()),
                TernaryFilter::make('is_active')->label('فعال'),
                ...ClassroomExtensions::components('filters'),
            ])
            ->recordActions([
                Action::make('sessions')
                    ->label('تقویم کلاسی')
                    ->icon(Heroicon::OutlinedCalendarDays)
                    ->url(fn (Classroom $record): string => ClassroomResource::getUrl('sessions', ['record' => $record])),
                ViewAction::make()
                    ->label('اطلاعات')
                    ->icon(Heroicon::OutlinedInformationCircle)
                    ->modalWidth('4xl')
                    ->schema(fn (Schema $schema): Schema => ClassroomInfolist::configure($schema)),
                Action::make('members')
                    ->label('اعضا')
                    ->icon(Heroicon::OutlinedUsers)
                    ->url(fn (Classroom $record): string => ClassroomResource::getUrl('members', ['record' => $record])),
                ScoreBookAction::make(),
                ...ClassroomExtensions::components('actions'),
                EditAction::make()
                    ->modalWidth('3xl')
                    ->modalSubmitActionLabel('ذخیرهٔ تغییرات')
                    ->mutateRecordDataUsing(function (array $data, Classroom $record): array {
                        $term = $record->term;
                        $data['use_custom_dates'] = $record->starts_on?->toDateString() !== $term?->starts_on?->toDateString()
                            || $record->ends_on?->toDateString() !== $term?->ends_on?->toDateString();

                        return $data;
                    })
                    ->mutateDataUsing(ClassroomForm::resolveDateRange(...))
                    ->stickyModalFooter(),
                DeleteAction::make()
                    ->visible(fn (Classroom $record): bool => $record->members_count === 0 && $record->children_count === 0)
                    ->modalDescription('کلاسی که عضو یا زیرکلاس دارد حذف نمی‌شود؛ آن را غیرفعال کنید.'),
            ]);
    }
}
