<?php

namespace Modules\Student\Filament\Resources\Students\Tables;

use App\Filament\Support\PersonRecordActions;
use App\Filament\Support\TextFilter;
use App\Guardians\GuardianException;
use App\Guardians\Guardians;
use App\Models\Guardianship;
use App\Rules\IranianMobile;
use App\Support\Identifiers;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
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
            ->modifyQueryUsing(fn (Builder $query) => $query->with('user')->withExists('guardianships'))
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
                    ->label('کد '.config('madreseyeto.learner_label'))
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
                TextFilter::make('student_code')->label('کد '.config('madreseyeto.learner_label')),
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
                self::loginMobileAction(),
                EditAction::make(),
                // From other modules, e.g. the sessions of their classes (ADR 0048).
                ...PersonRecordActions::for(PersonRecordActions::LEARNER),
            ]);
    }

    private static function loginMobileAction(): Action
    {
        return Action::make('loginMobile')
            ->label('موبایل ورود '.config('madreseyeto.learner_label'))
            ->icon(Heroicon::OutlinedDevicePhoneMobile)
            ->authorize(fn (?Student $record): bool => $record !== null
                && $record->guardianships_exists
                && StudentResource::canView($record)
                && StudentResource::canEdit($record))
            ->fillForm(function (Student $record): array {
                $source = $record->guardianships()->where('provides_login_mobile', true)->value('id');

                return [
                    'source' => (string) ($source ?? 'own'),
                    'mobile' => $source === null ? $record->user->mobile : null,
                ];
            })
            ->schema([
                Radio::make('source')
                    ->label('با موبایلِ')
                    // `+`, not `...`: spreading renumbers the guardianship ids.
                    ->options(fn (Student $record): array => ['own' => 'خود '.config('madreseyeto.learner_label')]
                        + $record->guardianships()->with('guardian')->get()->mapWithKeys(fn (Guardianship $guardianship): array => [
                            $guardianship->getKey() => $guardianship->relationship->getLabel().': '.$guardianship->guardian->name.' ('.($guardianship->guardian->mobile ?? 'بدون موبایل').')',
                        ])->all())
                    ->required()
                    ->live(),
                TextInput::make('mobile')
                    ->label('موبایل '.config('madreseyeto.learner_label'))
                    ->rule(new IranianMobile)
                    ->required(fn (Get $get): bool => $get('source') === 'own')
                    ->visible(fn (Get $get): bool => $get('source') === 'own')
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? (Identifiers::normalizeMobile(Identifiers::toLatinDigits($state)) ?? $state) : null),
            ])
            ->action(function (array $data, Student $record, Guardians $guardians): void {
                $guardianship = $data['source'] === 'own' ? null : $record->guardianships()->findOrFail($data['source']);

                try {
                    $guardians->useLoginMobileOf($record->user, $guardianship, $data['mobile'] ?? null);
                } catch (GuardianException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title('موبایل ورود ذخیره شد.')->success()->send();
            });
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
