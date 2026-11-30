<?php

namespace Modules\Class\Filament\Actions;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Modules\Class\Enums\DescriptiveLevel;
use Modules\Class\Enums\ScoreScale;
use Modules\Class\Models\Classroom;
use Modules\Class\Models\ScorePeriod;
use Modules\Class\Services\ScoreBook;
use Modules\Class\Services\ScoreBookException;

/**
 * «دفتر نمره» on a class: pick a score period and a subject, then enter a
 * score or level and a note per learner.
 */
class ScoreBookAction
{
    public static function make(): Action
    {
        return Action::make('scoreBook')
            ->label('دفتر نمره')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->visible(fn (Classroom $record): bool => self::mayOpen($record))
            ->modalWidth('4xl')
            ->modalSubmitActionLabel('ذخیره‌ی نمره‌ها')
            ->schema(fn (Classroom $record, ScoreBook $book): array => [
                Select::make('period_id')
                    ->label('دوره‌ی نمره‌دهی')
                    ->options($book->periodsOf($record)->pluck('title', 'id')->all())
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::fillRows($record, $get, $set)),
                Select::make('subject_id')
                    ->label('درس')
                    ->options($book->profileOf($record)->subjects->pluck('title', 'id')->all())
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::fillRows($record, $get, $set)),
                Repeater::make('rows')
                    ->hiddenLabel()
                    ->addable(false)
                    ->deletable(false)
                    ->reorderable(false)
                    ->columns(12)
                    ->visible(fn (Get $get): bool => filled($get('period_id')) && filled($get('subject_id')))
                    ->schema([
                        Hidden::make('user_id'),
                        TextInput::make('name')->hiddenLabel()->disabled()->dehydrated(false)->columnSpan(4),
                        $book->profileOf($record)->scale === ScoreScale::Numeric
                            ? TextInput::make('score')->hiddenLabel()->placeholder('نمره از ۲۰')->numeric()->minValue(0)->maxValue(ScoreBook::MAX_SCORE)->step(0.25)->columnSpan(2)
                            : Select::make('level')->hiddenLabel()->placeholder('ارزشیابی')->options(DescriptiveLevel::class)->columnSpan(3),
                        TextInput::make('note')->hiddenLabel()->placeholder('توضیح')->maxLength(255)->columnSpan(5),
                    ]),
            ])
            ->action(function (array $data, Classroom $record, ScoreBook $book): void {
                /** @var User $user */
                $user = auth()->user();
                $rows = collect($data['rows'] ?? [])->keyBy(fn (array $row): int => (int) $row['user_id'])->all();

                try {
                    $book->record($record, ScorePeriod::definedPeriods()->where('term_id', $record->term_id)->findOrFail($data['period_id']), (int) $data['subject_id'], $rows, $user);
                } catch (ScoreBookException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title('نمره‌ها ذخیره شد.')->success()->send();
            });
    }

    private static function mayOpen(Classroom $classroom): bool
    {
        $user = auth()->user();

        if (! $user instanceof User || $classroom->term_id === null) {
            return false;
        }

        $book = app(ScoreBook::class);
        $subjects = $book->profileOf($classroom)->subjects;

        return $subjects->isNotEmpty() && ($user->can('update', $classroom)
            || $subjects->contains(fn (array $subject): bool => $book->teaches($user, $classroom, $subject['id'])));
    }

    private static function fillRows(Classroom $classroom, Get $get, Set $set): void
    {
        $user = auth()->user();
        $book = app(ScoreBook::class);
        $period = filled($get('period_id')) ? ScorePeriod::definedPeriods()->where('term_id', $classroom->term_id)->find($get('period_id')) : null;
        $subjectId = (int) $get('subject_id');

        if (! $user instanceof User || $period === null || ! $book->profileOf($classroom)->subjects->contains('id', $subjectId)
            || (! $user->can('update', $classroom) && ! $book->teaches($user, $classroom, $subjectId))) {
            $set('rows', []);

            return;
        }

        $scores = $book->scores($classroom, $period, $subjectId);

        $set('rows', $book->learners($classroom)->map(fn (User $learner): array => [
            'user_id' => $learner->getKey(),
            'name' => $learner->name,
            'score' => $scores->get($learner->getKey())?->score,
            'level' => $scores->get($learner->getKey())?->level?->value,
            'note' => $scores->get($learner->getKey())?->note,
        ])->values()->all());
    }
}
