<?php

namespace Modules\Class\Filament\Resources\FreeSessions\Tables;

use App\Filament\Support\TextFilter;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Modules\Class\Enums\SessionParticipantRole;
use Modules\Class\Enums\SessionStatus;
use Modules\Class\Filament\Actions\SessionActions;
use Modules\Class\Filament\Resources\FreeSessions\Schemas\FreeSessionForm;
use Modules\Class\Models\FreeSession;
use Modules\Class\Services\FreeSessions;
use Modules\Class\Services\SessionPlanner;

class FreeSessionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('participants.tenants:id,name')->withCount('attendances'))
            ->defaultSort('starts_at', 'desc')
            ->columns([
                TextColumn::make('title')->label('عنوان')->searchable()->wrap(),
                TextColumn::make('starts_at')
                    ->label('زمان')
                    ->formatStateUsing(fn (FreeSession $record): string => SessionActions::when($record))
                    ->sortable(),
                TextColumn::make('hosts')
                    ->label('میزبان‌ها')
                    ->state(fn (FreeSession $record): ?string => $record->participantNames(SessionParticipantRole::Host))
                    ->wrap(),
                TextColumn::make('guests')
                    ->label('مهمان‌ها')
                    ->state(fn (FreeSession $record, FreeSessions $sessions): array => $record->participants
                        ->where('pivot.role', SessionParticipantRole::Guest->value)
                        ->map(fn (User $guest): string => $sessions->guestLabel($guest))
                        ->values()
                        ->all())
                    ->listWithLineBreaks()
                    ->placeholder('—')
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('participants_count')
                    ->label('شرکت‌کنندگان')
                    ->state(fn (FreeSession $record): int => $record->participants->where('pivot.role', SessionParticipantRole::Participant->value)->count()),
                TextColumn::make('mode')->label('روش برگزاری')->badge()->state(fn (FreeSession $record) => $record->deliveryMode()),
                TextColumn::make('status')
                    ->label('وضعیت')
                    ->badge()
                    ->description(fn (FreeSession $record): ?string => $record->cancel_reason),
            ])
            ->filters([
                TextFilter::make('title')->label('عنوان'),
                Filter::make('dates')
                    ->schema([
                        DatePicker::make('from')->label('از تاریخ')->jalali(),
                        DatePicker::make('until')->label('تا تاریخ')->jalali(),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $from) => $query->whereDate('starts_at', '>=', $from))
                        ->when($data['until'] ?? null, fn (Builder $query, string $until) => $query->whereDate('starts_at', '<=', $until))),
                SelectFilter::make('status')->label('وضعیت')->options(SessionStatus::class),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('open')
                        ->label('جزئیات')
                        ->icon(Heroicon::OutlinedEye)
                        ->url(fn (FreeSession $record): string => route('my-classes.session', $record))
                        ->openUrlInNewTab()
                        ->visible(fn (FreeSession $record): bool => $record->participants->contains(auth()->user())),
                    EditAction::make()
                        ->modalWidth('3xl')
                        ->fillForm(fn (FreeSession $record): array => FreeSessionForm::fill($record))
                        ->using(function (FreeSession $record, array $data, FreeSessions $sessions): FreeSession {
                            SessionActions::attempt(fn () => $sessions->save($record, Tenant::current(), $data), 'جلسه ذخیره شد.');

                            return $record;
                        })
                        ->successNotification(null),
                    Action::make('cancelSession')
                        ->label('لغو جلسه')
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('danger')
                        ->authorize('update')
                        ->visible(fn (FreeSession $record): bool => $record->status === SessionStatus::Scheduled)
                        ->schema([Textarea::make('reason')->label('دلیل')->required()->maxLength(255)->rows(2)])
                        ->action(fn (array $data, FreeSession $record, SessionPlanner $planner) => SessionActions::attempt(
                            fn () => $planner->cancel($record, $data['reason']),
                            'جلسه لغو شد.',
                        )),
                    Action::make('restore')
                        ->label('برگرداندن جلسه')
                        ->icon(Heroicon::OutlinedArrowUturnLeft)
                        ->authorize('update')
                        ->requiresConfirmation()
                        ->visible(fn (FreeSession $record): bool => $record->status === SessionStatus::Cancelled)
                        ->action(function (FreeSession $record): void {
                            $record->update(['status' => SessionStatus::Scheduled, 'cancel_reason' => null, 'changed_by_id' => auth()->id(), 'changed_at' => now()]);
                            Notification::make()->title('جلسه برگشت.')->success()->send();
                        }),
                    DeleteAction::make()
                        ->modalDescription('جلسه با حضور و غیاب و گالری‌اش برای همیشه حذف می‌شود.'),
                ]),
            ]);
    }
}
