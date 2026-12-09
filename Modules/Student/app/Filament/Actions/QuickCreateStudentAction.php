<?php

namespace Modules\Student\Filament\Actions;

use App\Authorization\DefaultRoles;
use App\Authorization\RoleAssignment;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Rules\IranianMobile;
use App\Support\Identifiers;
use BezhanSalleh\FilamentShield\Support\Utils;
use Closure;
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
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\Rule;
use Modules\Student\Exceptions\StudentRegistrationException;
use Modules\Student\Models\Student;
use Modules\Student\Services\RegisterStudent;

class QuickCreateStudentAction
{
    public static function make(): CreateAction
    {
        $title = config('sarasystem.learner_quick_registration_label') ?: 'ثبت سریع '.config('sarasystem.learner_label');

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
                        ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                            if (! self::isValidIdentifier((string) $value)) {
                                $fail('کد ملی یا کد ۱۲ رقمی اتباع معتبر نیست.');
                            }
                        })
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
                        ->label('کد '.config('sarasystem.learner_label'))
                        ->maxLength(20)
                        ->rule(Rule::unique(Student::class, 'student_code')),
                    DatePicker::make('enrolled_at')
                        ->label('تاریخ ثبت‌نام')
                        ->jalali()
                        ->default(now())
                        ->required(),
                ]),
            Select::make('role_ids')
                ->label('نقش‌ها در این '.config('sarasystem.tenant_label'))
                ->options(fn (): array => self::assignableRoles()->mapWithKeys(fn (Role $role): array => [$role->getKey() => $role->display_name])->all())
                ->default(fn (): array => self::assignableRoles()->whereNull('tenant_id')->where('name', DefaultRoles::LEARNER)->modelKeys())
                ->multiple()
                ->searchable()
                ->validationMessages(['in' => 'شما اجازه‌ی دادن یکی از نقش‌های انتخاب‌شده را ندارید.'])
                ->required(),
        ];
    }

    private static function isValidIdentifier(string $value): bool
    {
        $value = Identifiers::toLatinDigits(trim($value));

        return Identifiers::isValidNationalCode($value) || (strlen($value) === 12 && ctype_digit($value));
    }

    private static function manageableUser(?string $nationalCode): ?User
    {
        if ($nationalCode === null || ! self::isValidIdentifier($nationalCode)) {
            return null;
        }

        $user = User::query()->where('national_code', Identifiers::toLatinDigits(trim($nationalCode)))->first();

        return $user !== null && RoleAssignment::canManage(auth()->user(), $user, Tenant::current()) ? $user : null;
    }

    /**
     * @return Collection<int, Role>
     */
    private static function assignableRoles(): Collection
    {
        return RoleAssignment::assignableRoles(auth()->user(), Tenant::current())
            ->reject(fn (Role $role): bool => in_array($role->name, [Utils::getPanelUserRoleName(), Role::SUPER_ADMIN], true));
    }
}
