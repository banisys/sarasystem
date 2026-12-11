<?php

namespace Modules\Student\Tests\Feature;

use App\Authorization\DefaultRoles;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use BezhanSalleh\FilamentShield\Support\Utils;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Student\Enums\StudentStatus;
use Modules\Student\Filament\Resources\Students\Pages\ListStudents;
use Modules\Student\Filament\Resources\Students\StudentResource;
use Modules\Student\Models\Preregistration;
use Modules\Student\Models\Student;
use Tests\Concerns\InteractsWithTenants;
use Tests\TestCase;

class QuickCreateStudentActionTest extends TestCase
{
    use InteractsWithTenants, RefreshDatabase;

    public function test_quick_entry_registers_an_active_learner_in_the_current_branch(): void
    {
        $headOffice = Tenant::factory()->create(['slug' => 'head-office']);
        $headOffice->makePrimary();
        $otherBranch = Tenant::factory()->create();
        $learnerRole = Role::findOrCreate(DefaultRoles::LEARNER, 'web');
        $registrar = $this->registrar($headOffice);
        config(['madreseyeto.learner_quick_registration_label' => 'ثبت سریع دانش‌آموز']);
        $this->actingInPanel($registrar, $headOffice);

        $this->get(StudentResource::getUrl('index', tenant: $headOffice))
            ->assertOk()
            ->assertSee('ثبت سریع دانش‌آموز');

        Livewire::test(ListStudents::class)
            ->mountAction('quickCreate')
            ->assertMountedActionModalSee(['ثبت سریع دانش‌آموز', 'ثبت و بعدی'])
            ->assertActionDataSet(['role_ids' => [$learnerRole->id]])
            ->setActionData([
                'national_code' => '۰۰۱۳۵۴۲۴۱۹',
                'name' => 'علی احمدی',
                'mobile' => '۰۹۱۲۱۱۱۲۲۳۳',
                'student_code' => 'S-100',
                'enrolled_at' => '2026-09-23',
            ])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('علی احمدی ثبت شد.');

        $student = Student::withoutTenantScope()->sole();
        $this->assertSame($headOffice->id, $student->tenant_id);
        $this->assertSame(StudentStatus::Active, $student->status);
        $this->assertSame('S-100', $student->student_code);
        $this->assertSame('2026-09-23', $student->enrolled_at->toDateString());
        $this->assertSame('0013542419', $student->user->national_code);
        $this->assertSame('09121112233', $student->user->mobile);
        $this->assertNull($student->user->mobile_verified_at);
        $this->assertSame([$learnerRole->id], $student->user->roleIdsIn($headOffice));
        $this->assertSame([], $student->user->roleIdsIn($otherBranch));
        $this->assertNull($student->preregistration_id);
        $this->assertDatabaseCount(Preregistration::class, 0);
    }

    public function test_register_and_next_clears_identity_and_keeps_enrollment_defaults(): void
    {
        $branch = Tenant::factory()->create();
        $learnerRole = Role::findOrCreate(DefaultRoles::LEARNER, 'web');
        config(['madreseyeto.learner_label' => 'هنرآموز', 'madreseyeto.learner_quick_registration_label' => null]);
        $this->actingInPanel($this->registrar($branch), $branch);

        Livewire::test(ListStudents::class)
            ->mountAction('quickCreate')
            ->assertMountedActionModalSee('ثبت سریع هنرآموز')
            ->setActionData([
                'national_code' => '۱۲۳۴۵۶۷۸۹۰۱۲',
                'name' => 'سارا رضایی',
                'mobile' => '09121112233',
                'student_code' => 'S-101',
                'enrolled_at' => '2026-09-23',
            ])
            ->callMountedAction(['another' => true])
            ->assertHasNoActionErrors()
            ->assertNotified('سارا رضایی ثبت شد.')
            ->assertActionMounted('quickCreate')
            ->assertActionDataSet([
                'national_code' => null,
                'name' => null,
                'mobile' => null,
                'student_code' => null,
                'enrolled_at' => '2026-09-23',
                'role_ids' => [$learnerRole->id],
            ]);

        $this->assertSame('123456789012', Student::query()->sole()->user->national_code);
    }

    public function test_an_existing_learner_in_another_branch_can_reuse_their_account(): void
    {
        $branch = Tenant::factory()->create();
        $otherBranch = Tenant::factory()->create();
        $learner = User::factory()->create(['national_code' => '0013542419', 'name' => 'سارا رضایی', 'mobile' => '09351112233']);
        $this->grantRole($learner, $otherBranch, DefaultRoles::LEARNER);
        $otherStudent = Student::factory()->for($otherBranch)->for($learner)->create();
        $this->actingInPanel($this->registrar($branch), $branch);

        Livewire::test(ListStudents::class)
            ->mountAction('quickCreate')
            ->setActionData(['national_code' => '0013542419'])
            ->assertFormFieldHidden('name')
            ->assertFormFieldHidden('mobile')
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('حساب موجود «سارا رضایی» برای ثبت‌نام استفاده شد.')
            ->assertCanNotSeeTableRecords([$otherStudent]);

        $this->assertSame($learner->id, Student::query()->sole()->user_id);
        $this->assertSame('09351112233', $learner->refresh()->mobile);
    }

    public function test_quick_entry_refuses_duplicate_membership_in_the_same_branch(): void
    {
        $branch = Tenant::factory()->create();
        Role::findOrCreate(DefaultRoles::LEARNER, 'web');
        $learner = User::factory()->create(['national_code' => '0013542419', 'name' => 'سارا رضایی']);
        Student::factory()->for($branch)->for($learner)->create();
        $this->actingInPanel($this->registrar($branch), $branch);

        Livewire::test(ListStudents::class)
            ->callAction('quickCreate', data: ['national_code' => '0013542419'])
            ->assertNotified('سارا رضایی از قبل '.config('madreseyeto.learner_label')." {$branch->name} است.");

        $this->assertDatabaseCount(Student::class, 1);
        $this->assertSame([], $learner->roleIdsIn($branch));
    }

    public function test_a_protected_account_from_another_branch_is_not_linked(): void
    {
        $branch = Tenant::factory()->create();
        $otherBranch = Tenant::factory()->create();
        Role::findOrCreate(DefaultRoles::LEARNER, 'web');
        $this->roleWithPermissions('principal', ['Delete:Student']);
        $protected = User::factory()->create(['national_code' => '0013542419']);
        $this->grantRole($protected, $otherBranch, 'principal');
        $this->actingInPanel($this->registrar($branch), $branch);

        Livewire::test(ListStudents::class)
            ->callAction('quickCreate', data: [
                'national_code' => '0013542419',
                'name' => 'علی احمدی',
                'mobile' => '09121112233',
            ])
            ->assertNotified('شما اجازه‌ی ثبت‌نام با حساب موجود این کد ملی را ندارید.');

        $this->assertDatabaseCount(Student::class, 0);
        $this->assertSame([], $protected->roleIdsIn($branch));
    }

    public function test_quick_entry_rejects_the_admin_panel_role(): void
    {
        $branch = Tenant::factory()->create();
        $this->actingInPanel($this->registrar($branch), $branch);
        $panelRole = Role::findByName(Utils::getPanelUserRoleName(), 'web');

        Livewire::test(ListStudents::class)
            ->callAction('quickCreate', data: [
                'national_code' => '0013542419',
                'name' => 'علی احمدی',
                'mobile' => '09121112233',
                'role_ids' => [$panelRole->id],
            ])
            ->assertHasActionErrors();

        $this->assertDatabaseCount(Student::class, 0);
        $this->assertDatabaseMissing(User::class, ['national_code' => '0013542419']);
    }

    public function test_staff_without_create_permission_cannot_open_quick_entry(): void
    {
        $branch = Tenant::factory()->create();
        $this->actingInPanel($this->registrar($branch, mayCreate: false), $branch);

        Livewire::test(ListStudents::class)
            ->assertActionHidden('quickCreate')
            ->mountAction('quickCreate')
            ->assertActionNotMounted('quickCreate');
    }

    private function registrar(Tenant $branch, bool $mayCreate = true): User
    {
        $permissions = ['ViewAny:Student', ...($mayCreate ? ['Create:Student'] : [])];
        $this->roleWithPermissions('admissions', $permissions);
        $registrar = User::factory()->create();
        $this->makeStaff($registrar, $branch);
        $this->grantRole($registrar, $branch, 'admissions');

        return $registrar;
    }
}
