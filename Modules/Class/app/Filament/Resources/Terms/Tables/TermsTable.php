<?php

namespace Modules\Class\Filament\Resources\Terms\Tables;

use App\Filament\Support\TextFilter;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Class\Models\Term;

class TermsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->withCount(['classrooms', 'scorePeriods']))
            ->columns([
                TextColumn::make('title')
                    ->label('عنوان'),
                TextColumn::make('starts_on')
                    ->label('شروع')
                    ->jalaliDate()
                    ->sortable(),
                TextColumn::make('ends_on')
                    ->label('پایان')
                    ->jalaliDate()
                    ->sortable(),
                IconColumn::make('is_active')
                    ->label('فعال')
                    ->boolean(),
                TextColumn::make('classrooms_count')
                    ->label('تعداد کلاس‌ها'),
            ])
            ->filters([
                TextFilter::make('title')->label('عنوان'),
                TernaryFilter::make('is_active')->label('فعال'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()
                    ->modalDescription(fn (Term $record): string => self::deletionBlocker($record) ?? 'این ترم برای همیشه حذف می‌شود. مطمئن هستید؟')
                    ->modalSubmitAction(fn (Term $record): ?bool => self::deletionBlocker($record) === null ? null : false)
                    ->using(self::delete(...))
                    ->failureNotificationTitle('این ترم در اطلاعات دیگری استفاده شده و حذف نمی‌شود؛ آن را غیرفعال کنید.'),
            ]);
    }

    private static function deletionBlocker(Term $term): ?string
    {
        $uses = array_filter([
            $term->classrooms_count > 0 ? "{$term->classrooms_count} کلاس" : null,
            $term->score_periods_count > 0 ? "{$term->score_periods_count} دوره‌ی نمره‌دهی" : null,
        ]);

        return $uses === [] ? null : 'این ترم '.implode(' و ', $uses).' دارد و حذف نمی‌شود؛ به‌جای حذف، آن را غیرفعال کنید.';
    }

    /**
     * The database refuses a term that is still used, also by another module
     * (e.g. academic records). The transaction keeps an outer one usable.
     */
    private static function delete(Term $record): bool
    {
        try {
            return DB::transaction(fn (): bool => (bool) $record->delete());
        } catch (QueryException) {
            return false;
        }
    }
}
