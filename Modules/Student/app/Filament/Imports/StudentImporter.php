<?php

namespace Modules\Student\Filament\Imports;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Rules\IranianMobile;
use App\Rules\JalaliDate;
use Filament\Actions\Imports\Exceptions\RowImportFailedException;
use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Number;
use Modules\Student\Exceptions\StudentRegistrationException;
use Modules\Student\Models\Student;
use Modules\Student\Rules\LearnerIdentifier;
use Modules\Student\Services\RegisterStudent;
use Modules\Student\Support\LearnerRegistrationRoles;

class StudentImporter extends Importer
{
    public const SAMPLE_IDENTIFIER = 'نمونه';

    protected static ?string $model = Student::class;

    protected static bool $shouldPreventFormulaInjection = true;

    public static function getColumns(): array
    {
        return [
            self::column('name', 'نام و نام خانوادگی', 'مریم نوری')->requiredMapping()->rules(['required', 'string', 'max:255']),
            self::column('national_code', 'کد ملی یا کد اتباع', self::SAMPLE_IDENTIFIER)->requiredMapping()->rules(['required', new LearnerIdentifier]),
            self::column('mobile', 'موبایل ورود', '09121234567')->requiredMapping()->rules(['required', new IranianMobile]),
            self::column('student_code', 'کد '.config('madreseyeto.learner_label'), 'L-100')->rules(['nullable', 'string', 'max:20']),
            self::column('enrolled_at', 'تاریخ ثبت‌نام', '1404/07/01')->rules(['nullable', new JalaliDate]),
            self::column('roles', 'نقش‌ها')->rules(['nullable', 'string']),
        ];
    }

    public function resolveRecord(): Student
    {
        return new Student;
    }

    protected function beforeValidate(): void
    {
        if (($this->data['national_code'] ?? null) === self::SAMPLE_IDENTIFIER) {
            throw new RowImportFailedException('ردیف نمونه را پاک کنید یا با اطلاعات واقعی جایگزین کنید.');
        }
    }

    public function fillRecord(): void {}

    public function saveRecord(): void
    {
        $actor = $this->import->user;
        $tenant = Tenant::query()->find($this->options['tenant_id'] ?? null);

        if (! $actor instanceof User || $tenant === null || ! $actor->canAccessTenant($tenant)
            || ! $tenant->execute(fn (): bool => $actor->unsetRelation('roles')->unsetRelation('permissions')->can('create', Student::class))) {
            throw new RowImportFailedException('اجازه‌ی ثبت فراگیر در این '.config('madreseyeto.tenant_label').' را ندارید.');
        }

        $roles = $this->resolveRoleIds($actor, $tenant, $this->data['roles'] ?? null);

        try {
            $this->record = app(RegisterStudent::class)->register($actor, $tenant, [
                'name' => $this->data['name'],
                'national_code' => $this->data['national_code'],
                'mobile' => $this->data['mobile'],
            ], [
                'student_code' => $this->data['student_code'] ?? null,
                'enrolled_at' => (JalaliDate::toDate($this->data['enrolled_at'] ?? null) ?? today())->toDateString(),
                'role_ids' => $roles,
            ]);
        } catch (StudentRegistrationException $exception) {
            throw new RowImportFailedException($exception->getMessage(), previous: $exception);
        } catch (UniqueConstraintViolationException $exception) {
            throw new RowImportFailedException('ثبت انجام نشد. کد ملی و کد ثبت‌نام را بررسی کنید.', previous: $exception);
        }
    }

    public static function getCompletedNotificationTitle(Import $import): string
    {
        return 'ورود '.config('madreseyeto.learner_plural_label').' از فایل تمام شد';
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        $body = Number::format($import->successful_rows).' '.config('madreseyeto.learner_label').' ثبت شد.';

        if ($failed = $import->getFailedRowsCount()) {
            $body .= ' '.Number::format($failed).' ردیف ثبت نشد. فایل این ردیف‌ها را با علت خطا دریافت کنید.';
        }

        return $body;
    }

    private static function column(string $name, string $label, string $example = ''): ImportColumn
    {
        return ImportColumn::make($name)
            ->label($label)
            ->exampleHeader($label)
            ->example($example)
            ->castStateUsing(fn (?string $state): ?string => filled($state) ? trim($state) : null);
    }

    /**
     * @return list<int>
     */
    private function resolveRoleIds(User $actor, Tenant $tenant, ?string $value): array
    {
        $assignable = LearnerRegistrationRoles::assignable($actor, $tenant);

        if (blank($value)) {
            return LearnerRegistrationRoles::defaultIds($assignable)
                ?: throw new RowImportFailedException('برای این ردیف یکی از نقش‌های مجاز را وارد کنید.');
        }

        $matches = fn (string $name): Collection => $assignable->filter(fn (Role $role): bool => $role->name === $name || $role->display_name === $name);
        $names = $matches($value)->isNotEmpty() ? [$value] : preg_split('/[,،;]/u', $value);
        $roleIds = collect($names)->map(trim(...))->filter()->map(function (string $name) use ($matches): int {
            $roles = $matches($name);

            if ($roles->count() !== 1) {
                throw new RowImportFailedException("نقش «{$name}» مشخص نیست یا اجازه‌ی دادنش را ندارید.");
            }

            return $roles->first()->getKey();
        })->unique()->values()->all();

        return $roleIds ?: throw new RowImportFailedException('برای این ردیف یکی از نقش‌های مجاز را وارد کنید.');
    }
}
