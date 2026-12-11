<?php

namespace Modules\Student\Services;

use App\Authorization\RoleAssignment;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Identifiers;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Student\Enums\StudentStatus;
use Modules\Student\Exceptions\StudentRegistrationException;
use Modules\Student\Models\Student;

/**
 * Registers a learner's account and membership together for quick entry,
 * Excel import and workflow admission.
 */
class RegisterStudent
{
    /**
     * @param  array{name: string, national_code: string, mobile?: string|null, email?: string|null, mobile_verified_at?: CarbonInterface|null}  $person
     * @param  array{enrolled_at: string, student_code?: string|null, preregistration_id?: int|null, role_ids?: list<int|string>}  $enrollment
     *
     * @throws StudentRegistrationException
     */
    public function register(User $actor, Tenant $tenant, array $person, array $enrollment): Student
    {
        if (! $tenant->is_active) {
            throw new StudentRegistrationException("{$tenant->name} فعال نیست.");
        }

        return DB::transaction(fn (): Student => $tenant->execute(function () use ($actor, $tenant, $person, $enrollment): Student {
            $roles = $this->roles($actor, $tenant, $enrollment['role_ids'] ?? []);
            $nationalCode = Identifiers::toLatinDigits(trim($person['national_code']));
            $user = User::query()->where('national_code', $nationalCode)->first();
            $learnerLabel = config('madreseyeto.learner_label');
            $studentCode = $enrollment['student_code'] ?? null;

            if ($user !== null) {
                if (! RoleAssignment::canManage($actor, $user, $tenant)) {
                    throw new StudentRegistrationException('شما اجازه‌ی ثبت‌نام با حساب موجود این کد ملی را ندارید.');
                }

                if (Student::query()->whereBelongsTo($user)->exists()) {
                    throw new StudentRegistrationException("{$user->name} از قبل {$learnerLabel} {$tenant->name} است.");
                }
            }

            if (filled($studentCode) && Student::withoutTenantScope()->where('student_code', $studentCode)->exists()) {
                throw new StudentRegistrationException("این کد {$learnerLabel} قبلاً به شخص دیگری داده شده است.");
            }

            if ($user === null && blank($person['name'])) {
                throw new StudentRegistrationException('نام و نام خانوادگی و موبایل ورود را وارد کنید.');
            }

            $user ??= $this->newUser($person, $nationalCode);

            if ($roles !== []) {
                $user->unsetRelation('roles')->assignRole($roles);
                $user->unsetRelation('roles');
            }

            return Student::query()->create([
                'user_id' => $user->getKey(),
                'preregistration_id' => $enrollment['preregistration_id'] ?? null,
                'student_code' => filled($studentCode) ? $studentCode : null,
                'status' => StudentStatus::Active,
                'enrolled_at' => $enrollment['enrolled_at'],
            ])->setRelation('user', $user);
        }));
    }

    /**
     * @param  array{name: string, mobile?: string|null, email?: string|null, mobile_verified_at?: CarbonInterface|null}  $person
     */
    private function newUser(array $person, string $nationalCode): User
    {
        $email = $person['email'] ?? null;

        $user = new User([
            'name' => trim($person['name']),
            'national_code' => $nationalCode,
            'mobile' => $person['mobile'] ?? null,
            'email' => blank($email) || User::query()->where('email', Str::lower($email))->exists() ? null : $email,
            'password' => Str::password(32),
        ]);
        $user->forceFill(['mobile_verified_at' => $person['mobile_verified_at'] ?? null])->save();

        return $user;
    }

    /**
     * @param  list<int|string>  $roleIds
     * @return list<Role>
     */
    private function roles(User $actor, Tenant $tenant, array $roleIds): array
    {
        $assignable = RoleAssignment::assignableRoles($actor, $tenant)->keyBy('id');
        $roleIds = array_values(array_unique(array_map('intval', $roleIds)));

        foreach ($roleIds as $roleId) {
            if (! $assignable->has($roleId)) {
                throw new StudentRegistrationException('شما اجازه‌ی دادن یکی از نقش‌های انتخاب‌شده را در '.$tenant->name.' ندارید.');
            }
        }

        return $assignable->only($roleIds)->values()->all();
    }
}
