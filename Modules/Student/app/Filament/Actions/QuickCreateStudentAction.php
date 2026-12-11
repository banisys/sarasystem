<?php

namespace Modules\Student\Filament\Actions;

use App\Authorization\RoleAssignment;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Rules\IranianMobile;
use App\Support\Identifiers;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\Rule;
use Modules\Student\Exceptions\StudentRegistrationException;
use Modules\Student\Models\Student;
use Modules\Student\Rules\LearnerIdentifier;
use Modules\Student\Services\RegisterStudent;
use Modules\Student\Support\LearnerRegistrationRoles;

class QuickCreateStudentAction
{
    public static function make(): CreateAction
    {
        $title = config('madreseyeto.learner_quick_registration_label') ?: 'ثبت سریع '.config('madreseyeto.learner_label');

        return CreateAction::make('quickCreate')
            ->label($title)
            ->icon(Heroicon::OutlinedBolt)
            ->modalHeading($title)
            ->stickyModalFooter()
            ->modalSubmitActionLabel('ثبت')
            ->createAnotherAction(fn (Action $action): Action => $action->label('ثبت و بعدی'))
            ->preserveFormDataWhenCreatingAnother(['enrolled_at', 'role_ids'])
            ->schema(fn (Schema $schema): Schema => $schema->components(self::fields())->columns(1)->dense())
            ->using(function (array $data, Action $action): Student {
                try {
                    return app(RegisterStudent::class)->register(auth()->user(), Tenant::current(), [
                        'national_code' => $data['national_code'],
                        'name' => $data['name'] ?? '',
                        'mobile' => $data['mobile'] ?? null,
                    ], [
                        'student_code' => $data['student_code'] ?? null,
                        'enrolled_at' => $data['enrolled_at'],
                        'role_ids' => $data['role_ids'],
                    ]);
                } catch (StudentRegistrationException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();
                    $action->halt();
                } catch (UniqueConstraintViolationException) {
                    Notification::make()->title('ثبت انجام نشد. کد ملی و کد ثبت‌نام را بررسی کنید و دوباره تلاش کنید.')->danger()->send();
                    $action->halt();
                }
            })
            ->successNotificationTitle(fn (Student $record): string => $record->user->wasRecentlyCreated
                ? "{$record->user->name} ثبت شد."
                : "حساب موجود «{$record->user->name}» برای ثبت‌نام استفاده شد.");
    }

    /**
     * @return list<Grid|Select>
     */
    private static function fields(): array
    {
        $needsIdentity = fn (Get $get): bool => self::manageableUser($get('national_code')) === null;

        return [
            Grid::make()
                ->dense()
                ->gridContainer()
                ->columns(['@xl' => 3])
                ->schema([
                    TextInput::make('national_code')
                        ->label('کد ملی یا کد اتباع')
                        ->required()
                        ->maxLength(12)
                        ->rule(new LearnerIdentifier)
                        ->live(onBlur: true)
                        ->helperText(fn (?string $state): ?string => ($user = self::manageableUser($state)) !== null
                            ? "حساب موجود «{$user->name}» برای ثبت‌نام استفاده می‌شود."
                            : null)
                        ->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'numeric']),
                    TextInput::make('name')
                        ->label('نام و نام خانوادگی')
                        ->required($needsIdentity)
                        ->visible($needsIdentity)
                        ->maxLength(255),
                    TextInput::make('mobile')
                        ->label('موبایل ورود')
                        ->required($needsIdentity)
                        ->visible($needsIdentity)
                        ->rule(new IranianMobile)
                        ->helperText('کد ورود به این شماره ارسال می‌شود.')
                        ->extraInputAttributes(['dir' => 'ltr', 'inputmode' => 'tel']),
                ]),
            Grid::make()
                ->dense()
                ->gridContainer()
                ->columns(['@md' => 2])
                ->schema([
                    TextInput::make('student_code')
                        ->label('کد '.config('madreseyeto.learner_label'))
                        ->maxLength(20)
                        ->rule(Rule::unique(Student::class, 'student_code')),
                    DatePicker::make('enrolled_at')
                        ->label('تاریخ ثبت‌نام')
                        ->jalali()
                        ->default(now())
                        ->required(),
                ]),
            Select::make('role_ids')
                ->label('نقش‌ها در این '.config('madreseyeto.tenant_label'))
                ->options(fn (): array => LearnerRegistrationRoles::assignable(auth()->user(), Tenant::current())->mapWithKeys(fn (Role $role): array => [$role->getKey() => $role->display_name])->all())
                ->default(fn (): array => LearnerRegistrationRoles::defaultIds(LearnerRegistrationRoles::assignable(auth()->user(), Tenant::current())))
                ->multiple()
                ->searchable()
                ->validationMessages(['in' => 'شما اجازه‌ی دادن یکی از نقش‌های انتخاب‌شده را ندارید.'])
                ->required(),
        ];
    }

    private static function manageableUser(?string $nationalCode): ?User
    {
        if ($nationalCode === null || ! LearnerIdentifier::isValid($nationalCode)) {
            return null;
        }

        $user = User::query()->where('national_code', Identifiers::toLatinDigits(trim($nationalCode)))->first();

        return $user !== null && RoleAssignment::canManage(auth()->user(), $user, Tenant::current()) ? $user : null;
    }
}
